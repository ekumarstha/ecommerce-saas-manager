#!/usr/bin/env bash
# Shopeyai automatic custom-domain worker installer (root, once
# per environment: dev first, then live).
#
# Installs:
#   /usr/local/sbin/shopeyai-custom-domain-worker   (polls Manager queue)
#   /etc/shopeyai/custom-domain-worker.json         (mode 600, secret)
#   /etc/cron.d/shopeyai-custom-domain-worker       (every 2 minutes)
#   <docroot>/wp-content/sunrise.php                (domain mapping)
#   define('SUNRISE', true) in <docroot>/wp-config.php (backup kept)
#
# The worker creates each verified custom domain as a
# CyberPanel alias of the master website (apex + www, visible
# in CyberPanel -> Websites -> master -> Domain Alias) and
# issues Let's Encrypt SSL through CyberPanel. No hidden
# manual vhost.
#
# Usage (live example):
#   sudo bash install-custom-domain-worker.sh \
#     --base-url https://shopeyai.com \
#     --master-domain myecommercey.com \
#     --docroot /home/myecommercey.com/public_html \
#     --admin-email info@shopeyai.com \
#     --website-owner <cyberpanel-username-owning-master>
#   # secret is prompted (hidden) unless --secret-file given.
#
# Dev example: --base-url https://dev.shopeyai.com
#   --master-domain dev.shopeyai.com
#   --docroot /home/dev.shopeyai.com/public_html ...
#   (dev and live need separate configs/secrets; use
#    --config /etc/shopeyai/custom-domain-worker-dev.json and a
#    second cron file name via --name dev)
#
# Options: --dry-run (check only), --secret-file <path>,
#          --config <path>, --name <suffix>, --server-ip <ip>
set -euo pipefail

BASE_URL="" MASTER_DOMAIN="" DOCROOT="" ADMIN_EMAIL="" WEBSITE_OWNER=""
SECRET_FILE="" CONFIG="/etc/shopeyai/custom-domain-worker.json"
NAME="" SERVER_IP="179.236.86.215" DRY_RUN=0
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

while [ $# -gt 0 ]; do
  case "$1" in
    --base-url) BASE_URL="$2"; shift 2;;
    --master-domain) MASTER_DOMAIN="$2"; shift 2;;
    --docroot) DOCROOT="$2"; shift 2;;
    --admin-email) ADMIN_EMAIL="$2"; shift 2;;
    --website-owner) WEBSITE_OWNER="$2"; shift 2;;
    --secret-file) SECRET_FILE="$2"; shift 2;;
    --config) CONFIG="$2"; shift 2;;
    --name) NAME="$2"; shift 2;;
    --server-ip) SERVER_IP="$2"; shift 2;;
    --dry-run) DRY_RUN=1; shift;;
    *) echo "Unknown option: $1" >&2; exit 2;;
  esac
done

fail() { echo "ERROR: $*" >&2; exit 1; }
[ "$(id -u)" = "0" ] || fail "run as root (sudo)"
for v in BASE_URL MASTER_DOMAIN DOCROOT ADMIN_EMAIL WEBSITE_OWNER; do
  [ -n "${!v}" ] || fail "missing --$(echo "$v" | tr 'A-Z_' 'a-z-')"
done
[ -f "$DOCROOT/wp-config.php" ] || fail "no wp-config.php in $DOCROOT"
[ -d "$DOCROOT/wp-content" ] || fail "no wp-content in $DOCROOT"
[ -f "$SCRIPT_DIR/custom-domain-worker.py" ] || fail "custom-domain-worker.py not next to installer"
[ -f "$SCRIPT_DIR/sunrise.php" ] || fail "sunrise.php not next to installer"
command -v python3 >/dev/null || fail "python3 not found"

# CyberPanel checks: alias must be created through CyberPanel
# so it is visible/manageable in the panel.
if command -v cyberpanel >/dev/null; then
  echo "cyberpanel CLI: $(command -v cyberpanel)"
  if cyberpanel listWebsitesJson --help >/dev/null 2>&1 || true; then :; fi
  # Best-effort master website check (output format varies).
  if OUT="$(cyberpanel listWebsitesJson 2>/dev/null || true)" && [ -n "$OUT" ]; then
    echo "$OUT" | grep -q "$MASTER_DOMAIN" \
      && echo "master website $MASTER_DOMAIN found in CyberPanel" \
      || echo "WARNING: $MASTER_DOMAIN not seen in listWebsitesJson output; verify master domain/owner in CyberPanel before first job"
  fi
else
  echo "WARNING: cyberpanel CLI not on PATH"
fi
[ -f /usr/local/CyberCP/plogical/virtualHostUtilities.py ] \
  && echo "virtualHostUtilities.py found" \
  || echo "WARNING: /usr/local/CyberCP/plogical/virtualHostUtilities.py not found; check CyberPanel install path"
grep -q "createAlias" /usr/local/CyberCP/plogical/virtualHostUtilities.py 2>/dev/null \
  && echo "createAlias available" \
  || echo "WARNING: createAlias not found in virtualHostUtilities.py; worker will report failures and retry"

# Existing sunrise: only replace our own file.
SUNRISE="$DOCROOT/wp-content/sunrise.php"
if [ -f "$SUNRISE" ] && ! grep -q "shopeyai-domain-mapping-sunrise" "$SUNRISE"; then
  fail "existing $SUNRISE is not ours; merge manually, not overwriting"
fi

if [ "$DRY_RUN" = "1" ]; then
  echo "DRY RUN ok: base=$BASE_URL master=$MASTER_DOMAIN docroot=$DOCROOT config=$CONFIG"
  exit 0
fi

# Secret: file or hidden prompt. Never echoed/logged.
if [ -n "$SECRET_FILE" ]; then
  SECRET="$(tr -d ' \n\r' < "$SECRET_FILE")"
else
  read -r -s -p "Worker secret (Network Admin > Settings > Custom Domains): " SECRET; echo
fi
[ -n "$SECRET" ] || fail "empty secret"

install -m 755 "$SCRIPT_DIR/custom-domain-worker.py" /usr/local/sbin/shopeyai-custom-domain-worker
mkdir -p "$(dirname "$CONFIG")" /var/log
umask 077
python3 - "$CONFIG" "$BASE_URL" "$SECRET" "$MASTER_DOMAIN" "$DOCROOT" "$ADMIN_EMAIL" "$WEBSITE_OWNER" "$SERVER_IP" <<'PY'
import json, sys
path, base, secret, master, docroot, email, owner, ip = sys.argv[1:9]
cfg = {"base_url": base, "secret": secret, "master_domain": master,
       "ssl_path": docroot, "admin_email": email,
       "website_owner": owner, "server_ip": ip}
with open(path, "w") as fh:
    json.dump(cfg, fh, indent=2)
PY
chmod 600 "$CONFIG"
unset SECRET

CRON="/etc/cron.d/shopeyai-custom-domain-worker${NAME:+-$NAME}"
# Stagger environments so dev/live never collide: dev (and
# unnamed) on even minutes, live on odd minutes; other names
# by checksum parity. Lock is also per-environment.
case "$NAME" in
  live) SCHEDULE="1-59/2 * * * *" ;;
  dev|"") SCHEDULE="*/2 * * * *" ;;
  *) if [ $(( $(printf %s "$NAME" | cksum | cut -d' ' -f1) % 2 )) -eq 1 ]; then SCHEDULE="1-59/2 * * * *"; else SCHEDULE="*/2 * * * *"; fi ;;
esac
LOCK="/tmp/shopeyai-custom-domain-worker${NAME:+-$NAME}.lock"
cat > "$CRON" <<EOF
# Shopeyai automatic custom domains (CyberPanel alias + SSL).
$SCHEDULE root ESM_WORKER_CONFIG=$CONFIG ESM_WORKER_LOCK=$LOCK /usr/local/sbin/shopeyai-custom-domain-worker >> /var/log/shopeyai-custom-domain-worker.log 2>&1
EOF
chmod 644 "$CRON"
touch /var/log/shopeyai-custom-domain-worker.log

# Sunrise domain mapping + SUNRISE define (idempotent, backup).
cp "$SCRIPT_DIR/sunrise.php" "$SUNRISE"
if ! grep -q "define( *'SUNRISE'" "$DOCROOT/wp-config.php"; then
  cp "$DOCROOT/wp-config.php" "$DOCROOT/wp-config.php.bak-shopeyai-sunrise"
  python3 - "$DOCROOT/wp-config.php" <<'PY'
import sys
path = sys.argv[1]
src = open(path).read()
line = "define( 'SUNRISE', true ); // Shopeyai custom-domain mapping.\n"
marker = "/* That's all, stop editing!"
if marker in src:
    src = src.replace(marker, line + marker, 1)
else:
    src = src.rstrip() + "\n" + line
open(path, "w").write(src)
PY
  echo "SUNRISE define added (backup: wp-config.php.bak-shopeyai-sunrise)"
else
  echo "SUNRISE define already present"
fi

echo "Installed. Test run (queue fetch only):"
ESM_WORKER_CONFIG="$CONFIG" /usr/local/sbin/shopeyai-custom-domain-worker --dry-run || \
  echo "WARNING: test queue fetch failed; check base URL + secret in $CONFIG and Manager Settings > Custom Domains"
echo "Done. Cron: $CRON  Log: /var/log/shopeyai-custom-domain-worker.log"
echo "Aliases will appear in CyberPanel -> Websites -> $MASTER_DOMAIN -> Domain Alias."
