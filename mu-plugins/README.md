# Shopeyai mu-plugins

## shopeyai-login-layout.php (v1.2.0)

Shopeyai wp-admin login at **`/manage/`** on the main site and every store
(e.g. `https://shopeyai.com/manage/`, `https://arriba.shopeyai.com/manage/`),
with the left-info / right-form split layout inside the content wrapper.
Every generated login/register/lost-password/logout/password-reset URL and
the login form action point to `/manage/`, which serves the real WordPress
login (Google button, register security popup, all actions unchanged).
Hacking-safe: direct `wp-login.php` (GET or POST, any action) and
logged-out `wp-admin` **redirect to the home page** before authentication,
never revealing `/manage/`. Logged-in `wp-admin` works as normal;
`admin-ajax.php`/`admin-post.php`/asset loaders are never redirected.

Deploy: copy the single file to `wp-content/mu-plugins/` (overwrite),
no activation needed; delete the file to revert instantly to `wp-login.php`.
Package `shopeyai-login-layout-mu-1.2.0.zip` contains the single file at
its root. Do **not** install it via Plugins > Add New.

## shopeyai-store-admin-menu.php (v1.0.7)

Grouped store-owner admin menu + Shopeyai navy/blue/red admin colours.

Menu (store owners on store subsites only; super admins unchanged):

- Dashboard
- **SHOP MANAGEMENT:** Orders, Products, Customers, Analytics, Marketing, Coupons, Shop Settings (WooCommerce Settings, `wc-settings`)
- **WEBSITE MANAGEMENT:** Appearance, Pages, Posts, Media, Comments
- **ADMINISTRATION:** Users, Subscription, Billing & Invoices, Settings, Tools, Help & Support
- View site

Existing submenus/pages keep working; Payments sits inside Administration
Settings submenu. Clicking a menu item opens its submenu as a clear
right-side flyout (no overlap over the main menu); clicking again navigates. Help & Support opens the Manager contact form (info left, form right, My Requests tab); unknown plugin top-level items stay reachable after it. Dashboard status widget is renamed **Shop Status**, and every visible WooCommerce label in store admin reads **Shop** (menu, settings, notices, React screens; main/Network Admin untouched).

### Deploy

Copy `shopeyai-store-admin-menu.php` to `wp-content/mu-plugins/`
(create the folder if missing). No activation needed — must-use plugins
load automatically on every site, and plugin/theme updates cannot
override it. Delete the file to revert instantly.

Package `shopeyai-store-admin-menu-mu-1.0.7.zip` contains
`mu-plugins/shopeyai-store-admin-menu.php` — extract it inside
`wp-content/` so the file lands in `wp-content/mu-plugins/`.
Do **not** install it via Plugins > Add New.

## shopeyai-variation-filter.php (v1.0.2)

Search + attribute filter toolbar on the WooCommerce product
**Variations** tab: search by variation #ID, attribute value or SKU
(every word must match), one dropdown per variation attribute
(Size, Colour, …; "Any" variations match every choice), a
"Showing X of Y variations" count and Clear. First filter use loads
all variations (up to 500) through WooCommerce's own
`woocommerce_load_variations` AJAX, because WooCommerce otherwise
pages them 15 at a time; with unsaved variation changes it filters
the loaded page only and says so, so edits are never thrown away.
Update-safe: hooks + WooCommerce APIs/AJAX only, no WooCommerce
files or templates touched; saving is unchanged.

Deploy: copy `shopeyai-variation-filter.php` to
`wp-content/mu-plugins/` (create the folder if missing). No
activation needed — must-use plugins load automatically on every
site, and plugin/theme updates cannot override it. Delete the file
to revert instantly. Package `shopeyai-variation-filter-mu-1.0.2.zip`
contains the single file at its root. Do **not** install it via
Plugins > Add New.
