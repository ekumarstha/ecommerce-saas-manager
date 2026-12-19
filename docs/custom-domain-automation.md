# Automatic custom domain setup (CyberPanel alias + SSL)

Owner flow: add domain in dashboard → add DNS `A @` and
`A www` → `179.236.86.215` at registrar → **Verify DNS**.
After that nobody does anything: the VPS worker creates the
domain as a **CyberPanel alias** of the platform website
(apex + www — visible in CyberPanel → Websites → master
website → Domain Alias, not a hidden manual vhost), issues
Let's Encrypt SSL through CyberPanel, verifies HTTPS reaches
the right store, Manager marks **Connected** and
**auto-publishes the store Live**.

If DNS is pointed after adding, an hourly Manager re-check
queues setup automatically even without clicking Verify again.

## Pieces

- Manager `CustomDomainAutomation`: signed queue/result REST
  (`/wp-json/saas/v1/custom-domain-worker/queue|result`,
  HMAC-SHA256, 5-minute window), job claim lease, retry
  backoff, heartbeat, Network Admin → Settings → **Custom
  Domains** tab (secret generate, queue, per-domain status),
  custom-host URL swap, auto Publish Live
  (`publish_live_store_system`, subscription gate kept).
- `server/custom-domain-worker.py`: root cron worker (stdlib
  Python). DNS re-check → `cyberpanel createAlias` apex+www
  with SSL (fallback `virtualHostUtilities.py createAlias`;
  existing alias → `issueAliasSSL`) → HTTPS verify (valid
  cert, final host apex/www, store marker; Draft coming-soon
  503 with marker counts) → signed result. Removal jobs call
  `deleteAlias`. Log: `/var/log/shopeyai-custom-domain-worker.log`.
- `server/sunrise.php`: installed to `wp-content/sunrise.php`
  (+ `SUNRISE` define). Maps active custom host (apex/www)
  to the store blog via `pre_get_site_by_path`; subdomain
  keeps working. Pending domains never map.
- `server/install-custom-domain-worker.sh`: root installer,
  idempotent, `--dry-run` checks first, refuses to overwrite
  a foreign `sunrise.php`, backs up `wp-config.php`.

## Install — dev first

1. Deploy Manager ≥1.20.227 to dev.
2. Network Admin (dev) → Settings → Custom Domains →
   **Generate worker secret** (shown once).
3. On VPS root console, from the plugin `server/` folder:

   ```bash
   sudo bash install-custom-domain-worker.sh --dry-run \
     --base-url https://dev.shopeyai.com \
     --master-domain dev.shopeyai.com \
     --docroot /home/dev.shopeyai.com/public_html \
     --admin-email info@shopeyai.com \
     --website-owner <cyberpanel-user-owning-dev-website> \
     --config /etc/shopeyai/custom-domain-worker-dev.json \
     --name dev
   # then same command without --dry-run; paste secret at prompt
   ```

   Verify the master domain + owner in CyberPanel first
   (Websites list). Dev master/docroot assumed
   `dev.shopeyai.com` / `/home/dev.shopeyai.com/public_html`.
4. Test with a real test domain pointed at `179.236.86.215`
   (A @ + A www): add it to a dev test store, Verify DNS,
   wait ≤2 min, confirm in CyberPanel Domain Alias list
   (apex + www), `https://domain` + `https://www.domain`
   load the store with valid SSL, dashboard shows Connected,
   store is Live, subdomain still loads. Then Remove domain
   and confirm alias disappears from CyberPanel.

## Install — live (only after dev passes)

Same steps with live values. Master website is expected to
be `myecommercey.com` (docroot
`/home/myecommercey.com/public_html`, shopeyai.com already an
alias of it) — **verify in CyberPanel** and use the exact
master domain + owning CyberPanel username:

```bash
sudo bash install-custom-domain-worker.sh \
  --base-url https://shopeyai.com \
  --master-domain myecommercey.com \
  --docroot /home/myecommercey.com/public_html \
  --admin-email info@shopeyai.com \
  --website-owner <cyberpanel-user-owning-myecommercey>
```

Use a **different secret** for live (generate on live).
Optional stronger storage: define
`ESM_CUSTOM_DOMAIN_WORKER_SECRET` in wp-config instead of
the encrypted DB option.

## Failure / retry behaviour

- DNS not pointing, alias/SSL error, HTTPS mismatch → job
  retries with backoff (2m → 6h cap, 40 attempts), owner UI
  shows "automatic setup running / retrying", admin tab
  shows attempts + last error, worker log has CyberPanel
  output. Store stays on subdomain meanwhile; nothing breaks.
- Subscription not entitled → domain still Connected,
  publish blocked with clear status; owner renews, then
  Publish Live button on the custom-domain page works.
- Worker heartbeat in Settings → Custom Domains shows
  whether cron is alive.

## Rollback

Remove cron file(s) in `/etc/cron.d/shopeyai-custom-domain-worker*`
(setup stops queueing to server; domains stay Pending/
Connected as-is), delete `wp-content/sunrise.php` + SUNRISE
define to stop custom-host routing (subdomains unaffected),
delete aliases in CyberPanel if needed.
