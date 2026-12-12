=== eCommerce SaaS Manager ===
Contributors: myecommercey
Tags: multisite, woocommerce, saas, subscriptions, ecommerce
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Network-activated SaaS manager for a WordPress Multisite + WooCommerce eCommerce platform.

== Description ==

eCommerce SaaS Manager turns a single WordPress Multisite installation into a
subscription-based eCommerce website builder, similar to Shopify but built on
WordPress and WooCommerce.

Business owners register, buy a subscription plan, and get an independent
eCommerce website (subdomain or custom domain) with its own products,
customers, orders, payment gateways and settings. The Super Admin manages
everything from one network-level dashboard.

Phase 1 (this release) provides the core architecture only:

* Network-activated plugin bootstrap with a PSR-4 autoloader.
* Versioned database migration system and the core network tables
  (plans, plan versions, stores, subscriptions, payments, settings,
  audit logs, system logs).
* Central tenant context (current site / store lookup, switch and restore).
* Server-side capability and permission helpers.
* Security helpers (nonces, sanitization, credential encryption).
* Centralized logging with secret redaction.
* Network admin menu (eCommerce SaaS Manager) with a live Dashboard
  and placeholders for the later-phase modules.

Plans, Stripe billing, automatic website provisioning, themes, plugins,
customers, authentication, SMTP, notifications, domains, APIs and the
remaining modules arrive in later phases.

== Installation ==

1. This plugin requires a WordPress Multisite installation. Single-site
   WordPress is not supported; activation will stop with an explanation.
2. Copy the plugin folder into `wp-content/plugins/` (or install from the
   repository) and run `composer install` from the plugin folder
   (optional — a PSR-4 fallback autoloader is included).
3. From Network Admin > Plugins, choose **Network Activate**.
4. Activation runs the database migrations and seeds the default
   platform settings. Open Network Admin > eCommerce SaaS Manager
   to see the Dashboard.

== Frequently Asked Questions ==

= Does deactivating the plugin delete my stores or customers? =

No. Deactivation never deletes business or customer data. Uninstalling
only removes data when the network option
`ecommerce_saas_manager_delete_data_on_uninstall` is explicitly set to
`yes` first.

= Which tables does the plugin create? =

Network tables prefixed with your base prefix, for example `wp_saas_plans`,
`wp_saas_plan_versions`, `wp_saas_stores`, `wp_saas_subscriptions`,
`wp_saas_payments`, `wp_saas_settings`, `wp_saas_audit_logs` and
`wp_saas_system_logs`.

= Where do I configure plans and subscriptions? =

Plan management (Phase 2) and subscription billing (Phase 3) are not in
this release. Their menu entries are present as placeholders.

== Changelog ==

= 1.0.0 =
* Phase 1: core architecture scaffold — bootstrap, migrations, tenant
  context, capabilities, security helpers, logging, network admin menu.
