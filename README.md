# eCommerce SaaS Manager

Network-activated WordPress plugin that turns a single **WordPress Multisite +
WooCommerce** installation into a subscription-based eCommerce website builder
(Shopify-style, built on WordPress). Platform domain: **myecommercey.com** —
the main site is the store front; each business owner gets an independent store
(`store1.myecommercey.com`, or a custom domain) with its own products,
customers, orders, payment gateways and settings.

## Status: Phase 2 — Plan Management (v1.1.0)

Phase 1 provided the foundation; Phase 2 adds plan management. No billing,
provisioning, themes, customers, auth providers, SMTP, notifications or
domains yet — their module directories exist as stubs and their admin menu
entries render placeholders.

What Phase 1 includes:

- **Bootstrap** (`ecommerce-saas-manager.php`) — plugin header (`Network: true`),
  constants, Composer autoloader with a PSR-4 fallback, activation/deactivation
  hooks.
- **Versioned migrations** (`includes/Database/Migrator.php`) — migrations in
  `database/migrations/` run in order; applied versions are tracked in the
  network option `ecommerce_saas_manager_db_version`.
- **Core network tables** (`database/migrations/001-initial.php`) — `saas_plans`,
  `saas_plan_versions`, `saas_stores`, `saas_subscriptions`, `saas_payments`,
  `saas_settings`, `saas_audit_logs`, `saas_system_logs` (created with
  `dbDelta()`, using `$wpdb->base_prefix`).
- **Tenant context** (`includes/Tenant/TenantContext.php`) — current site/store
  lookup by blog ID or domain, `switch_to_blog()` / restore helpers.
- **Permissions** (`includes/Permissions/Capabilities.php`) — super admin,
  platform admin and business-owner checks, server-side enforcement helpers.
- **Security** (`includes/Security/Security.php`) — nonce, sanitization and
  escaping helpers, OpenSSL credential encryption (key from the
  `ECOMMERCE_SAAS_MANAGER_ENCRYPTION_KEY` wp-config constant, or a generated
  network option).
- **Logging** (`includes/Core/Logger.php`) — centralized severity-level logging
  to the system/audit tables; passwords, secrets, tokens and card data are
  never logged.
- **Network admin menu** (`includes/Core/AdminMenu.php`) — “eCommerce SaaS
  Manager” menu with the full submenu structure; the Dashboard renders real
  counts from the tables (zeros on a fresh install).
- **REST** (`includes/REST/RestController.php`) — `saas/v1/status` endpoint
  (network admins only).

What Phase 2 adds:

- **Plan tables** (`database/migrations/002-plans.php`) — `saas_plan_prices`,
  `saas_features`, `saas_plan_features`, `saas_plan_limits`,
  `saas_plan_themes`, `saas_plan_plugins`; `saas_plans` / `saas_plan_versions`
  extended (short description, icon, color, badge; version snapshot).
- **Plans module** (`modules/Plans/`) — catalog (features, limits, billing
  cycles, default plans), repository (prepared SQL), service (validation,
  CRUD, versioning, idempotent seeding of Starter/Business/Professional/
  Enterprise), and the Plans admin page (list + create/edit form).
- **Entitlement engine** (`modules/Features/FeatureLimitEngine.php`) —
  centralized server-side feature/limit checks from the plan tables or the
  subscribed plan-version snapshot, with an upgrade/add-on signal.
- **REST plans** — public `GET /wp-json/saas/v1/plans` and
  `GET /wp-json/saas/v1/plans/{id}` (public active plans only).
- **Uninstall** (`uninstall.php`) — deletes nothing unless the network option
  `ecommerce_saas_manager_delete_data_on_uninstall` is explicitly set to `yes`.

## Requirements

- WordPress 6.0+ running as **Multisite** (subdomain install for
  `store.myecommercey.com` auto-subdomains). Single-site WordPress is refused
  at activation.
- PHP 7.4+
- WooCommerce is required from Phase 4 (provisioning) onward, not for Phase 1.
- Composer (optional — a PSR-4 fallback autoloader is bundled).

## Installation

1. Clone this repository into `wp-content/plugins/ecommerce-saas-manager`.
2. Optional: `composer install` (enables the optimized autoloader and PHPUnit).
3. Network Admin → Plugins → **Network Activate** eCommerce SaaS Manager.
4. Activation runs the migrations and seeds default platform settings.
5. Network Admin → **eCommerce SaaS Manager** → Dashboard.

## Development

- Namespace: `EcommerceSaasManager\`, PSR-4 mapped to `includes/`;
  `EcommerceSaasManager\Modules\` mapped to `modules/`.
- New database changes go in `database/migrations/` as `NNN-name.php` files
  returning `['version' => 'x.y.z', 'description' => '…', 'up' => callable]`.
  Never edit an applied migration; add a new one. See
  `includes/Migrations/README.md`.
- All restrictions are enforced server-side (capabilities + tenant checks),
  never by hiding menu items alone.
- All user-facing strings use the `ecommerce-saas-manager` text domain.
- Tests: `vendor/bin/phpunit` (PHPUnit 9). `tests/Unit/LoggerTest.php` covers
  secret redaction without needing WordPress.

## Roadmap (spec phases)

1. ✅ Core Architecture
2. ✅ Plan Management (this release) — dynamic plans, features, limits, plan themes/plugins
3. Subscription & Payment — Stripe Billing, lifecycle, invoices, coupons
4. Website Provisioning — auto site creation, WooCommerce init, templates
5. Themes & Plugins — catalog, plan-based availability, activation
6. Customer Management — per-site customer tables, auth, Woo bridge
7. Authentication — Google, Apple, OTP, 2FA
8. Communication — SMTP, email/notification templates, queues
9. Dashboards — Super Admin, owner, customer, usage, reports
10. Integrations — custom domains, SSL, APIs, webhooks, add-ons
11. Security & Maintenance — testing, backups, logs, jobs, performance
12. Production Launch — staging, sandbox testing, pilot sites, docs

## License

GPLv2 or later.
