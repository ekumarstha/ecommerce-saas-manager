# Shopeyai mu-plugins

## shopeyai-store-admin-menu.php (v1.0.3)

Grouped store-owner admin menu + Shopeyai navy/blue/red admin colours.

Menu (store owners on store subsites only; super admins unchanged):

- Dashboard
- **SHOP MANAGEMENT:** Orders, Products, Customers, Analytics, Marketing, Coupons, Shop Settings (WooCommerce Settings, `wc-settings`)
- **WEBSITE MANAGEMENT:** Pages, Posts, Media, Comments
- **ADMINISTRATION:** Users, Subscription, Billing & Invoices, Settings (Appearance last in its submenu), Tools, Help & Support
- View site

Existing submenus/pages keep working; Payments and Appearance (last) sit inside Administration
Settings submenu. Unknown plugin top-level items stay reachable after Help & Support.

### Deploy

Copy `shopeyai-store-admin-menu.php` to `wp-content/mu-plugins/`
(create the folder if missing). No activation needed — must-use plugins
load automatically on every site, and plugin/theme updates cannot
override it. Delete the file to revert instantly.

Package `shopeyai-store-admin-menu-mu-1.0.3.zip` contains
`mu-plugins/shopeyai-store-admin-menu.php` — extract it inside
`wp-content/` so the file lands in `wp-content/mu-plugins/`.
Do **not** install it via Plugins > Add New.
