# Auto Pull Deploy (GitHub → live/dev)

User directive 2026-12-26: "Keep all in repo" + "And auto pull".
Zip uploads through the browser are no longer the deploy path.
Push to GitHub and the server pulls it.

## How it works

| Install | Branch | What pulls |
|---|---|---|
| shopeyai.com (live) | `main` | Manager (newer version only) + child themes |
| dev.shopeyai.com | `dev` | Manager (newer version only) + child themes |

- 15-minute WP-Cron check on the main site (`esm_auto_pull_check`),
  plus **Network Admin → System Manager → Auto Pull → Check / pull now**.
- Manager (`ekumarstha/ecommerce-saas-manager`): installs only when
  the repo `Version:` header is **higher** than the running version.
  Every deploy push must bump the version (header + constant) —
  the existing release discipline. Same/older version = no install,
  never a downgrade.
- Child themes (`ekumarstha/shopeyai-child-themes`): when the branch
  commit changes, every `shopeyai-*` folder with
  `Template: saas-storefront` syncs into `wp-content/themes`.
  New themes are **network-enabled automatically** (option, default
  on) so they show in template selection for all users. Themes are
  never deleted automatically; removing an old theme stays a manual
  Network Admin action. `tools/`, `assets/` etc. never sync.

## One-time bootstrap (last zip upload)

1. Upload `ecommerce-saas-manager-1.20.247.zip` once via
   Network Admin → Plugins → Add New → Upload → Replace current.
2. Create a GitHub **fine-grained personal access token**:
   GitHub → Settings → Developer settings → Fine-grained tokens →
   repository access = only `ecommerce-saas-manager` +
   `shopeyai-child-themes`, permission **Contents: Read-only**.
   (Both repos are private; without a token GitHub returns 404.)
3. Give the server the token, either way:
   - Preferred, `wp-config.php`:
     `define( 'SHOPEYAI_GITHUB_TOKEN', 'github_pat_...' );`
   - Or paste it in Network Admin → System Manager → Auto Pull
     settings (masked, never shown back, never logged).
4. Click **Check / pull now** on the Auto Pull page. Expected:
   Manager reports its version/commit, themes sync (first run
   installs anything missing, e.g. `shopeyai-book-org`, and
   network-enables it), log shows ✅ lines.
5. Repeat on dev.shopeyai.com (same token works; dev follows `dev`).

After bootstrap: bump version → commit → push `main` (live) /
`dev` (dev) → deployed within 15 minutes, or instantly via
Check / pull now. Child-theme pushes need no version bump; the
commit change triggers the sync.

## Safety

- Main site only; subsites never pull.
- Kill switch: `define( 'SHOPEYAI_AUTO_PULL', false );` in
  wp-config, the settings toggle, or `DISALLOW_FILE_MODS`.
- Single-flight lock; staged extract under
  `wp-content/.esm-auto-pull/` (web-denied); archive path-traversal
  rejected; package header/structure validated; **every staged
  `.php` file token-parsed before anything is swapped**.
- Backup before swap (`backup-manager-<version>-<time>`,
  `backup-theme-<slug>-<time>`, newest 3 kept), atomic rename
  swap, automatic rollback if the swap move fails, manual
  **Roll back Manager** button on the Auto Pull page, opcache reset.
- Active themes are copied over in place, never renamed away.
- Log: Auto Pull page (last 30) + system log (`auto_pull.*`).
  Failure shows a Network Admin notice for 24h.
- Token is sent only as an `Authorization: Bearer` header to
  `api.github.com`; never logged or rendered.

## Rollback

Auto Pull page → **Roll back Manager to newest backup**.
Disable auto pull (or fix/bump the repo) first, or the next
scheduled check pulls the newer version again. Theme backups live
beside the Manager backups in `wp-content/.esm-auto-pull/`;
restore by copying the folder back over `wp-content/themes/<slug>`.

## Release zips (bootstrap / manual fallback)

Reproducible from the repos, no hand-zipping:

```bash
# Manager zip (version read from the plugin header)
python3 tools/package.py

# One child theme zip
python3 tools/package.py --theme ~/workspace/shopeyai-child-themes/shopeyai-book-org
```

Output lands in the current directory as
`ecommerce-saas-manager-<version>.zip` /
`<theme-slug>-<version>.zip`, matching the historical layout
(single top folder, no `.git`, no nested zips).
