# Shopeyai mu-plugins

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
