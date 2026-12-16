# Shopeyai dev environment — test on dev, then live

User directive 2026-12-15: `dev.shopeyai.com` is a full copy of the
live code, connected to the git **`dev`** branch. Test all work on
dev first; only after it works there, put the same code live
(merge `dev` → `main`, deploy `main` to shopeyai.com).

Dev is **private**: no public pages, hidden from search engines.
Manager 1.20.159+ enforces this in code (`DevEnvironment`):
logged-out visitors get a private login page, `robots.txt`
disallows everything, every response sends
`X-Robots-Tag: noindex`, `blog_public` reads as 0, sitemaps are
off, outgoing mail is held, Stripe is forced to test mode, and
cloud image uploads are off so dev cannot overwrite live CDN
images. Detection: host `dev.shopeyai.com` / `*.dev.shopeyai.com`,
or `SHOPEYAI_ENV=dev`, or `WP_ENVIRONMENT_TYPE=development|staging`.

## One-time server setup (parent/hosting, not code)

1. **DNS + SSL (Cloudflare):** `dev` A record → VPS `179.236.86.215`,
   proxied. If dev stores need subdomains, also `*.dev` and a
   certificate covering `dev.shopeyai.com` + `*.dev.shopeyai.com`.
   Do not touch live `@`/`www`/`*`, mail, or the DKIM record.
2. **Separate copy, separate database:** clone the live docroot to
   its own vhost/docroot for `dev.shopeyai.com` with its **own**
   database (never share the live DB). Copy uploads too, or dev
   images fall back to local files (cloud upload is off on dev).
3. **Search-replace** `shopeyai.com` → `dev.shopeyai.com` in the dev
   DB (WP-CLI `search-replace --network`, skip GUIDs), and set
   `DOMAIN_CURRENT_SITE` to `dev.shopeyai.com` in dev `wp-config.php`.
4. **wp-config.php (dev only):**
   ```php
   define( 'SHOPEYAI_ENV', 'dev' );
   define( 'WP_ENVIRONMENT_TYPE', 'development' );
   define( 'DISALLOW_FILE_EDIT', true );
   // Optional, only when a test really needs it:
   // define( 'SHOPEYAI_DEV_ALLOW_MAIL', true );   // mail goes out, [DEV] prefixed
   // define( 'SHOPEYAI_DEV_ALLOW_CLOUD', true );  // R2 uploads from dev
   ```
   Use **different salts/keys** from live. Keep real cron off or
   pointed only at dev (`DISABLE_WP_CRON` + a dev-only cron hit).
5. **Git `dev` branch:** in each Shopeyai repo on the dev server
   (Manager, main theme, Storefront, Blocks, Merchant, QuickBooks,
   Inline Editor, Customizer, Import, Sports, Templates), check out
   the `dev` branch. Deploy to dev = `git pull origin dev` (or the
   same ZIP-upload flow with a dev-branch package). Never deploy
   `dev` code to live, never deploy untested code to live.
6. **Third-party safety on the copy:** Stripe stays test mode
   (enforced), Google Merchant / QuickBooks must use test/sandbox
   accounts only, webhooks must point at dev URLs or be disabled,
   and copied API keys must not write to live services.

## Workflow for every change

1. Build on `dev`, push `dev`, deploy to `dev.shopeyai.com`.
2. Test on dev as owner + guest: the changed flow, login, and that
   logged-out dev shows only the private page.
3. Works on dev → merge `dev` → `main`, push `main`, deploy the
   same package to live, verify live.
4. Broken on dev → fix on `dev`; live is untouched.

## Verify dev privacy after setup

- Logged out: `https://dev.shopeyai.com/` and any deep URL show
  only “Private development site” + Log in (401, noindex).
- `https://dev.shopeyai.com/robots.txt` → `Disallow: /`.
- Response headers contain `X-Robots-Tag: noindex`.
- Logged in: full site works, amber **DEV** badge in admin bar,
  DEV notice in wp-admin.
- A test email is held (error log), Stripe shows test mode.
