#!/usr/bin/env python3
"""Shopeyai custom-domain VPS worker.

Polls the Manager signed queue, creates each verified custom
domain as a CyberPanel alias of the platform website (apex +
www, visible in CyberPanel -> Websites -> master -> Domain
Alias), issues Let's Encrypt SSL through CyberPanel, verifies
HTTPS reaches the right store, and posts the signed result.
Manager then marks Connected and auto-publishes Live.

Config: /etc/shopeyai/custom-domain-worker.json (mode 600)
  {
    "base_url": "https://shopeyai.com",
    "secret": "<worker secret from Network Admin > Settings > Custom Domains>",
    "master_domain": "myecommercey.com",
    "ssl_path": "/home/myecommercey.com/public_html",
    "admin_email": "info@shopeyai.com",
    "website_owner": "<CyberPanel username that owns master_domain>",
    "server_ip": "179.236.86.215"
  }

Run by cron every 2 minutes as root (see installer). Stdlib
only. Idempotent: existing alias/SSL is reused, HTTPS verify
is the ground truth. Logs to /var/log/shopeyai-custom-domain-worker.log
and stdout. The secret is never logged.
"""
import fcntl
import hashlib
import hmac
import json
import os
import re
import socket
import ssl
import subprocess
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone

CONFIG_PATH = os.environ.get("ESM_WORKER_CONFIG", "/etc/shopeyai/custom-domain-worker.json")
LOG_PATH = os.environ.get("ESM_WORKER_LOG", "/var/log/shopeyai-custom-domain-worker.log")
def _lock_path():
    # Per-environment lock: dev and live workers (separate
    # configs) must never block each other.
    override = os.environ.get("ESM_WORKER_LOCK")
    if override:
        return override
    stem = os.path.splitext(os.path.basename(CONFIG_PATH))[0]
    stem = re.sub(r"[^A-Za-z0-9_.-]+", "-", stem).strip("-.") or "custom-domain-worker"
    return "/tmp/shopeyai-%s.lock" % stem


LOCK_PATH = _lock_path()
DOMAIN_RE = re.compile(r"^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+(?:[a-z]{2,}|xn--[a-z0-9-]+)$")
BLOCKED = ("shopeyai.com", "myecommercey.com", "localhost")


def log(msg):
    line = "%s %s" % (datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S UTC"), msg)
    print(line, flush=True)
    try:
        with open(LOG_PATH, "a") as fh:
            fh.write(line + "\n")
    except OSError:
        pass


def valid_domain(domain):
    if not domain or len(domain) > 253 or not DOMAIN_RE.match(domain):
        return False
    return not any(domain == b or domain.endswith("." + b) for b in BLOCKED)


def signed_request(cfg, method, route, payload=None):
    body = b"" if payload is None else json.dumps(payload).encode()
    ts = str(int(time.time()))
    sig = hmac.new(
        cfg["secret"].encode(),
        ("%s.%s.%s.%s" % (ts, method, route, hashlib.sha256(body).hexdigest())).encode(),
        hashlib.sha256,
    ).hexdigest()
    req = urllib.request.Request(
        cfg["base_url"].rstrip("/") + "/wp-json" + route,
        data=body if method != "GET" else None,
        method=method,
        headers={
            "Content-Type": "application/json",
            "X-ESM-Timestamp": ts,
            "X-ESM-Signature": sig,
            "User-Agent": "Shopeyai-CustomDomain-Worker/1.0",
        },
    )
    with urllib.request.urlopen(req, timeout=30) as resp:
        return json.loads(resp.read().decode() or "{}")


def dns_points_here(host, server_ip):
    try:
        infos = socket.getaddrinfo(host, 443, socket.AF_INET, socket.SOCK_STREAM)
    except OSError:
        return False
    return any(info[4][0] == server_ip for info in infos)


def cyberpanel_cmd(cfg, function, extra):
    """Run a CyberPanel alias function via the cyberpanel CLI,
    falling back to virtualHostUtilities.py directly."""
    attempts = []
    cli = ["cyberpanel", function] + extra
    attempts.append(cli)
    py = "/usr/local/CyberCP/bin/python"
    util = "/usr/local/CyberCP/plogical/virtualHostUtilities.py"
    if os.path.exists(py) and os.path.exists(util):
        attempts.append([py, util, function] + extra)
    last = ""
    for cmd in attempts:
        try:
            proc = subprocess.run(cmd, capture_output=True, text=True, timeout=600)
            out = (proc.stdout or "") + (proc.stderr or "")
            last = out.strip()[-500:]
            log("cyberpanel %s rc=%s out=%s" % (function, proc.returncode, last.replace("\n", " | ")[:300]))
            if proc.returncode == 0:
                return True, last
        except (OSError, subprocess.TimeoutExpired) as exc:
            last = str(exc)
            log("cyberpanel %s failed to run: %s" % (function, exc))
    return False, last


def alias_args(cfg, alias, with_ssl):
    return [
        "--masterDomain", cfg["master_domain"],
        "--aliasDomain", alias,
        "--ssl", "1" if with_ssl else "0",
        "--sslPath", cfg["ssl_path"],
        "--administratorEmail", cfg["admin_email"],
        "--websiteOwner", cfg["website_owner"],
    ]


def ensure_alias(cfg, alias):
    """Create CyberPanel alias + SSL. Existing alias -> re-issue
    SSL. Returns (ok, detail). HTTPS verify decides final ok."""
    ok, out = cyberpanel_cmd(cfg, "createAlias", alias_args(cfg, alias, True))
    if ok:
        return True, "alias created"
    low = out.lower()
    if "already" in low or "exists" in low:
        ok2, out2 = cyberpanel_cmd(cfg, "issueAliasSSL", [
            "--masterDomain", cfg["master_domain"],
            "--aliasDomain", alias,
            "--sslPath", cfg["ssl_path"],
            "--administratorEmail", cfg["admin_email"],
        ])
        return True, "alias existed; ssl re-issue rc ok=%s" % ok2
    return False, out


def verify_https(host, markers):
    """Valid cert (default context), final host apex/www, and
    body marker (store name / subdomain / domain). Draft
    coming-soon (503) with marker counts: publish happens
    after Manager marks Connected."""
    url = "https://%s/" % host
    req = urllib.request.Request(url, headers={"User-Agent": "Shopeyai-CustomDomain-Worker/1.0"})
    try:
        with urllib.request.urlopen(req, timeout=20, context=ssl.create_default_context()) as resp:
            status, final, body = resp.status, resp.geturl(), resp.read(200000).decode("utf-8", "ignore")
    except urllib.error.HTTPError as exc:
        status, final = exc.code, exc.geturl()
        body = exc.read(200000).decode("utf-8", "ignore") if exc.fp else ""
    except Exception as exc:  # cert error, timeout, refused
        return False, "https %s failed: %s" % (host, exc)
    final_host = re.sub(r"^https?://", "", final).split("/")[0].split(":")[0].lower()
    apex = host[4:] if host.startswith("www.") else host
    if final_host not in (apex, "www." + apex):
        return False, "https %s redirected to %s (mapping not ready)" % (host, final_host)
    if status not in (200, 301, 302, 503):
        return False, "https %s status %s" % (host, status)
    low = body.lower()
    if markers and not any(m and m.lower() in low for m in markers):
        return False, "https %s reached server but store marker not found (status %s)" % (host, status)
    return True, "https %s ok status %s" % (host, status)


def report(cfg, payload):
    try:
        res = signed_request(cfg, "POST", "/saas/v1/custom-domain-worker/result", payload)
        log("result store=%s domain=%s status=%s -> %s" % (
            payload.get("store_id"), payload.get("domain"), payload.get("status"), res))
    except Exception as exc:
        log("result post failed store=%s domain=%s: %s" % (payload.get("store_id"), payload.get("domain"), exc))


def do_connect(cfg, job):
    domain = (job.get("domain") or "").lower()
    base = {"action": "connect", "store_id": job.get("store_id"), "domain": domain}
    if not valid_domain(domain):
        report(cfg, dict(base, status="failed", detail="invalid domain"))
        return
    server_ip = job.get("server_ip") or cfg.get("server_ip", "")
    for host in (domain, "www." + domain):
        if server_ip and not dns_points_here(host, server_ip):
            report(cfg, dict(base, status="failed",
                             detail="DNS for %s does not point to %s yet" % (host, server_ip)))
            return
    details = []
    for alias in (domain, "www." + domain):
        ok, detail = ensure_alias(cfg, alias)
        details.append("%s: %s" % (alias, detail))
        if not ok:
            # Alias may exist from a partial earlier run; HTTPS
            # verify below is the ground truth, so continue.
            log("alias %s create reported failure, verifying https anyway: %s" % (alias, detail))
    markers = [job.get("store_name") or "", job.get("subdomain_host") or "", domain]
    for host in (domain, "www." + domain):
        ok, detail = verify_https(host, markers)
        details.append(detail)
        if not ok:
            report(cfg, dict(base, status="failed", detail=detail))
            return
    report(cfg, dict(base, status="active", alias=domain, ssl="letsencrypt",
                     detail="; ".join(details)[:500]))


def do_remove(cfg, job):
    domain = (job.get("domain") or "").lower()
    base = {"action": "remove", "store_id": job.get("store_id"), "domain": domain}
    if not valid_domain(domain):
        report(cfg, dict(base, status="removed", detail="invalid domain, nothing to remove"))
        return
    errors = []
    for alias in ("www." + domain, domain):
        ok, out = cyberpanel_cmd(cfg, "deleteAlias", [
            "--masterDomain", cfg["master_domain"],
            "--aliasDomain", alias,
        ])
        if not ok and "exist" not in out.lower() and "not found" not in out.lower():
            errors.append("%s: %s" % (alias, out))
    if errors:
        report(cfg, dict(base, status="failed", detail="; ".join(errors)[:500]))
    else:
        report(cfg, dict(base, status="removed", detail="CyberPanel alias deleted"))


def main():
    dry = "--dry-run" in sys.argv
    try:
        with open(CONFIG_PATH) as fh:
            cfg = json.load(fh)
    except Exception as exc:
        log("cannot read config %s: %s" % (CONFIG_PATH, exc))
        return 2
    for key in ("base_url", "secret", "master_domain", "ssl_path", "admin_email", "website_owner"):
        if not cfg.get(key):
            log("config missing %s" % key)
            return 2
    lock = open(LOCK_PATH, "w")
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        log("another worker run is active (%s); exiting" % LOCK_PATH)
        return 0
    try:
        queue = signed_request(cfg, "GET", "/saas/v1/custom-domain-worker/queue")
    except Exception as exc:
        log("queue fetch failed: %s" % exc)
        return 1
    jobs = queue.get("jobs") or []
    log("queue: %d job(s)" % len(jobs))
    for job in jobs:
        log("job %s store=%s domain=%s attempt=%s" % (
            job.get("action"), job.get("store_id"), job.get("domain"), job.get("attempt")))
        if dry:
            continue
        if job.get("action") == "remove":
            do_remove(cfg, job)
        else:
            do_connect(cfg, job)
    return 0


if __name__ == "__main__":
    sys.exit(main())
