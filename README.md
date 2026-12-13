# eCommerce SaaS Manager

Network-activated WordPress plugin that turns a single **WordPress Multisite +
WooCommerce** installation into a subscription-based eCommerce website builder
(Shopify-style, built on WordPress). Platform domain: **myecommercey.com** —
the main site is the store front; each business owner gets an independent store
(`store1.myecommercey.com`, or a custom domain) with its own products,
customers, orders, payment gateways and settings.

## Status: Get Started — Owner Registration + Onboarding Wizard (v1.6.0)

Phase 1 provided the foundation, Phase 2 added plan management, Phase 3
added subscriptions and payments, v1.3.0 added website types, business
categories and the dynamic onboarding question engine, v1.4.0 added
the independent per-store customer database and authentication, and
v1.5.0 adds the website provisioning engine (builder spec sections
04, 09-16, 36-45, 49, 56, 58; first spec sections 06 and 21), and
v1.6.0 adds the public Get Started experience: owner registration /
login API plus the `[saas_get_started]` onboarding wizard shortcode.
No OAuth flows, SMTP, notifications, custom domains or template
switching yet.

> **Provisioning prerequisites:** WooCommerce and the
> `saas-ecommerce-blocks` plugin must be installed on the network and
> the `saas-storefront` theme installed (provisioning network-enables
> it and activates WooCommerce + blocks per store; the manager stays
> network-active). The engine has not yet run against a live network —
> deploy, let migration 005 run, then generate a disposable test
> store and verify preview/publish before relying on it.

What v1.5.0 adds:

- **Migration 005** (`database/migrations/005-provisioning.php`) —
  `saas_provisioning_jobs` + `saas_provisioning_steps`; `saas_stores`
  extended (nullable `blog_id`, website type/category/subcategory,
  template, onboarding session, provisioning idempotency key,
  lifecycle timestamps, wider status).
- **Provisioning service** (`modules/Provisioning/`) — 28 discrete
  idempotent steps with persisted job/step state, progress percent,
  atomic locking, retry/resume without duplicates (check-before-create
  by slug/SKU/meta), audit/system logging, and background execution
  via Action Scheduler or WP-Cron plus a synchronous admin fallback.
  Steps validate owner/subscription/plan website quota/type/template,
  reserve the subdomain (format, reserved names, uniqueness), create
  the multisite site, initialize customer tables, activate the
  `saas-storefront` theme and required plugins, initialize WooCommerce
  with HPOS, map onboarding answers to native WooCommerce options
  (store settings, selling/shipping locations, shipping zones/methods,
  tax settings + manual rates, COD/bank-transfer only — unverified
  live gateways are recorded as pending connection, never activated,
  and secrets never come from answers), write customer-account
  settings, import template global styles as per-site overrides,
  create categories, import draft/non-purchasable sample products
  (marked `_saas_sample_product`, plan product limit respected),
  generate homepage/20 default pages (legal = draft)/navigation/
  header-footer parts, assign WooCommerce pages + front page, make
  the owner site administrator, record plan restrictions, set
  noindex preview state, run health checks, mark preview-ready and
  fire notification hooks.
- **Bundled templates** (`templates/`) — copies of the ten template
  packages (general-modern, general-classic, restaurant-modern,
  restaurant-traditional, indian-restaurant, pizza-restaurant,
  fashion-modern, fashion-luxury, grocery-modern, digital-modern),
  six sample datasets and `registry.json`, so provisioning needs no
  external fetches. **The `saas-templates` repository is the source
  of truth — re-sync these bundled copies whenever a package changes
  there.** When no template is chosen, the category template
  auto-applies (pizza/Indian categories get their own designs).
- **Preview/publish** — preview = coming-soon + noindex + public
  checkout blocked (owner/admin/signed-link can view); publish runs
  the section 58 checklist (catalog-only waivers supported) and
  flips indexing on; unpublish returns to preview.
- **Websites admin** (Network Admin → Websites) — All Websites list
  with Active/Trial/Suspended/Expired/Archived/Failed views, Add
  Website, detail with job progress + steps, and nonce/capability
  protected publish/unpublish/suspend/reactivate/archive/retry/
  remove-sample-products/delete (Super Admin only) actions.
- **Stores REST API** — `GET/POST /wp-json/saas/v1/stores`,
  `GET/PUT /stores/{id}`, `POST /stores/{id}/generate`,
  `GET /provisioning/{job_id}` (section 44 shape),
  `GET /stores/{id}/preview`, `POST /stores/{id}/publish`,
  `POST /stores/{id}/unpublish`, `GET /stores/{id}/health`,
  `POST /stores/{id}/remove-sample-products`. Authenticated and
  owner-scoped (platform admins see all); quota/subscription
  enforced server-side.

> **Stripe note:** the Stripe integration is code-complete but has not been
> tested against Stripe yet — no Stripe test keys are available. Configure
> test keys + the webhook signing secret under Network Admin → eCommerce
> SaaS Manager → Payments, add the webhook endpoint
> (`/wp-json/saas/v1/webhooks/stripe`) in the Stripe Dashboard, and run a
> test-mode checkout before relying on card billing.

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

What Phase 3 adds:

- **Billing tables** (`database/migrations/003-subscriptions.php`) —
  `saas_subscription_items`, `saas_subscription_history`, `saas_invoices`,
  `saas_invoice_items`, `saas_refunds`, `saas_coupons`, `saas_coupon_usage`,
  `saas_payment_gateways`, `saas_webhook_events`; `saas_subscriptions` /
  `saas_payments` extended (amounts, coupon, provider IDs, trial/period/
  renewal/expiry/grace/cancel dates, transaction/tax/discount/refund fields).
- **Subscriptions module** (`modules/Subscriptions/`) — create (trial/paid),
  lifecycle (pending → trialing → active → past_due → suspended →
  cancelled/expired), upgrade/downgrade with proration, cancel/resume/extend,
  cycle changes, coupon application, grace-period handling, daily due
  transitions, history on every change. Expiration disables entitlements
  after grace (FeatureLimitEngine date gating) and preserves all data.
- **Stripe** (`modules/Payments/Stripe/`) — Billing via the Stripe HTTP API
  (`wp_remote_request`, no SDK dependency): customers/products/prices
  mirrored from plans, Checkout sessions, Customer Portal, refunds,
  plan changes with configured proration. Settings (enable, test/live mode,
  publishable + secret keys, webhook secret, currency, trial/card,
  proration/cancel behavior) live in `saas_payment_gateways`; secrets are
  AES-256-CBC encrypted at rest and masked in the UI. Webhook endpoint
  `POST /wp-json/saas/v1/webhooks/stripe` verifies HMAC signatures with
  timestamp tolerance, deduplicates via `saas_webhook_events`, re-fetches
  fresh subscription/invoice state to tolerate out-of-order delivery, and
  only verified events activate paid subscriptions.
- **Manual payments** (`modules/Payments/PaymentService.php`) — admins record
  bank-transfer/cash payments to activate or extend a subscription; refunds
  (Stripe or local credit-note records) included.
- **Invoices & coupons** (`modules/Invoices/`, `modules/Coupons/`) — invoice
  generation on payment events with sequential numbering, line items,
  subtotal/discount/tax/total, paid/unpaid/overdue/refunded statuses, and an
  email-request hook (template sending arrives in Phase 8); platform coupons
  with fixed/percentage discounts, plan/cycle restrictions, first-payment vs
  recurring duration, dates, usage caps and new-customer rules, separate
  from WooCommerce store coupons.
- **Billing admin UI** — real Subscriptions (filters, detail + history,
  lifecycle actions), Payments (list, manual payment, refunds, Stripe
  settings), Invoices (list/detail) and Coupons (CRUD) pages.
- **REST billing endpoints** — authenticated, owner-scoped
  `GET /saas/v1/subscriptions/current`, `POST /saas/v1/subscriptions/create`
  (returns a Stripe Checkout URL when Stripe is selected),
  `/upgrade`, `/downgrade`, `/cancel`, `/resume`, `GET /saas/v1/invoices`,
  `GET /saas/v1/payments`.

What v1.3.0 adds:

- **Builder tables** (`database/migrations/004-website-types-onboarding.php`)
  — `saas_website_types`, `saas_business_categories`,
  `saas_business_subcategories`, `saas_onboarding_questions`,
  `saas_onboarding_rules`, `saas_onboarding_sessions`,
  `saas_onboarding_answers`, `saas_templates` (registry),
  `saas_plan_templates`, `saas_plan_blocks`.
- **Website Types module** (`modules/WebsiteTypes/`) — the 20 default
  website types and the seeded Restaurant/Fashion/Grocery/Electronics
  business categories (with determination defaults: template category,
  sample dataset, homepage sections, navigation, colors, card style,
  recommended plugins/payments/shipping), CRUD admin pages, idempotent
  seeding that never overwrites admin edits, and the template registry
  (general-modern, restaurant-modern, fashion-modern).
- **Onboarding module** (`modules/Onboarding/`) — dynamic question engine:
  26 field types, question groups, type/category/subcategory scoping,
  conditional show/hide rules (e.g. restaurant hours, digital-store
  download limits with shipping hidden, flat-rate/free-shipping fields,
  Stripe/PayPal/Square choices), WooCommerce/WordPress/custom field
  mapping, default answers, wizard settings, and a seeded default
  question set covering business information through domain selection.
  Answers are validated server-side; payment secrets/passwords are never
  accepted or stored. Sessions save progress automatically and can be
  resumed; completion validates all required visible questions.
- **Builder admin UI** — Website Types (All/Add/Business Categories/
  Subcategories) and Onboarding Wizard (All Questions/Add Question/
  Question Groups/Conditional Questions/Website Type Mapping/WooCommerce
  Field Mapping/Default Answers/Wizard Settings) network submenus.
- **REST onboarding API** — public `GET /saas/v1/website-types`,
  `GET /saas/v1/website-types/{id}/categories`,
  `GET /saas/v1/onboarding/questions` (conditional evaluation against
  supplied answers), `GET /saas/v1/onboarding/templates`,
  `POST /saas/v1/onboarding/validate`; authenticated owner-scoped
  `POST /saas/v1/onboarding/session`,
  `PUT /saas/v1/onboarding/session/{id}`,
  `POST /saas/v1/onboarding/complete`.
- **Plan templates/blocks** — plans can allow specific templates and
  Gutenberg blocks (`saas_plan_templates` / `saas_plan_blocks`), exposed
  in the plan aggregate + public plan REST; onboarding template listing
  filters by plan allowances when recorded.

What v1.4.0 adds:

- **Customer identity decision — Option A primary.** Store customers live
  ONLY in per-site custom tables; no customer records are created in the
  shared `wp_users` / `wp_usermeta` tables (those remain for platform
  staff, business owners and employees). The same email can register on
  many stores with a different password, profile, addresses, sessions
  and orders on each, and a session from one store never authenticates
  another. The code is structured so an Option B "shadow account"
  adapter can be added later behind the `identity_mode` customer
  setting (`custom_tables` now, `shadow_accounts` reserved) without
  changing the schema — shadow accounts are not built yet.
- **Per-site customer tables** (`modules/Customers/CustomerTables.php`) —
  seven tables per store using the real DB prefix + blog ID
  (`wp_2_saas_customers`, `wp_2_saas_customer_meta`,
  `wp_2_saas_customer_addresses`, `wp_2_saas_customer_sessions`,
  `wp_2_saas_customer_tokens`, `wp_2_saas_customer_social_accounts`,
  `wp_2_saas_customer_order_map`) with unique email-per-site, unique
  token hashes, unique provider accounts and unique order mapping.
  Idempotent `dbDelta` installer, versioned per site; callable during
  provisioning or lazily on first customer use.
- **Customer auth service** (`modules/Customers/`) — register, login
  (timing-safe failures, dummy-hash verification for unknown emails,
  lockout after repeated failures), logout, host-only HttpOnly
  SameSite=Lax session cookies (name includes the blog ID, tokens
  stored hashed), single-use expiring email-verification and
  password-reset tokens, profile update, saved-address CRUD, change
  password, account deletion, and social-account linking storage +
  rules (Google/Apple/Facebook/Microsoft; never link or create from an
  unverified provider email — OAuth flows arrive in Phase 7). Token
  delivery fires actions
  (`ecommerce_saas_manager_customer_verification_token`,
  `ecommerce_saas_manager_customer_password_reset_token`) for the
  email phase.
- **WooCommerce bridge** (`modules/Customers/WooCommerceBridge.php`) —
  checkout orders (classic + Checkout Blocks/Store API) are linked to
  the signed-in custom customer via the order map + `_saas_customer_id`
  order meta; orders stay guest orders and a custom customer ID is
  never written where a WordPress user ID belongs. Order history uses
  HPOS-compatible WooCommerce CRUD (`wc_get_orders` meta query with
  order-map fallback) and every order is ownership-verified before
  exposure. Saved addresses prefill checkout; account deletion removes
  the customer meta from past orders. Fully guarded when WooCommerce
  is inactive.
- **Customer settings** (`modules/Customers/CustomerSettings.php`) —
  per-site owner choices (registration, guest checkout, email
  verification, Google/Apple toggles, saved addresses, order history,
  wishlist, reviews, loyalty, account deletion) plus session/password/
  lockout policy, stored as a site option onboarding can write.
- **Customer REST API** — resolved against the current store site:
  `POST /saas/v1/auth/register|login|logout|forgot-password|`
  `reset-password|verify-email|resend-verification`,
  `GET /saas/v1/auth/session`, and session-authenticated
  `GET|PUT|DELETE /saas/v1/customer/profile`,
  `POST /saas/v1/customer/change-password`,
  `GET /saas/v1/customer/orders`,
  `GET|POST /saas/v1/customer/addresses`,
  `PUT|DELETE /saas/v1/customer/addresses/{id}`. Auth endpoints are
  rate-limited with generic, enumeration-safe errors; mutations
  require the SDK `X-SaaS-CSRF` header. The platform main site does
  not accept customer accounts.
- **Customers admin page** — Network Admin per-site customer counts
  plus a searchable customer list per store (status, verified, order
  count) with deactivate/reactivate actions.

## Get Started page (v1.6.0)

Create a page on the main site (e.g. `/get-started/`) containing the
`[saas_get_started]` shortcode. It renders a left info panel (benefits
+ plan prices) and a right form card:

- **Log in** tab for existing business owners (redirects to their
  store dashboard).
- **Create account** tab: 4-step wizard — Account (name, email,
  password), Website (business name, website type, category, design
  template with category auto-apply, store subdomain with live
  availability check, country/city/phone), Plan (monthly/yearly cards
  with trial badges), Review + Create. Store generation runs in the
  background with a live progress bar.
- Supports `?plan=<slug>` preselection and the `#login` hash.

Owner auth REST API (`modules/OwnerAuth/`):

- `GET /saas/v1/owner/options` — public plans, website types with
  categories, templates, subdomain suffix (no provider IDs/secrets).
- `GET /saas/v1/owner/subdomain-check?subdomain=` — availability
  (format/reserved/taken), rate-limited.
- `POST /saas/v1/owner/register` — creates the owner (WordPress user,
  subscriber role, `ecommerce_saas_manager_is_owner` meta, no default
  WP emails), a subscription (trialing when the plan offers a trial,
  mirroring the admin manual flow), and queues provisioning with
  sample content. Plans without a trial start **pending**: the
  response carries `next_step: payment_required` and no store is
  generated until payment activates the subscription. Validation
  errors return HTTP 422 with `data.fields` for inline display.
- `POST /saas/v1/owner/login` — email or username + password,
  generic errors, rate-limited.
- `POST /saas/v1/owner/logout`, `GET /saas/v1/owner/me` —
  authenticated owner payload (user, stores, subscription,
  dashboard URL).

Register/login set the WordPress auth cookie and return a fresh
`rest_nonce`, so the page can immediately poll
`GET /saas/v1/provisioning/{job_id}` (owner-scoped) for progress.

## Product imports (v1.20.37 — standalone plugin)

Store admins use **Products → Import**. CSV, BigCommerce, Shopify,
Wix, Squarespace and Magento each open their own clean Bootstrap page
with **Connect / Config**, **Import / Sync** and **Logs** tabs.
CSV links to the inbuilt WooCommerce importer; BigCommerce saves an
encrypted per-store API token and imports categories/products with
duplicate-SKU updates; the other platforms show coming-soon CSV export
instructions. Import logs support search, type filter, pagination
(12/page), clear, and auto-delete retention (default 30 days). Since v1.20.37 this is the standalone **MyEcommercey Product Import** plugin (`ekumarstha/myecommercey-product-import`); when it is network-active the Manager does not register its own duplicate Import menu.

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
- Tests: `vendor/bin/phpunit` (PHPUnit 9). Pure unit tests (Logger
  redaction, plan/onboarding catalogs, billing math, customer auth
  token/session/lockout logic, provisioning subdomain/progress/
  checklist/template logic) run without WordPress.

## Network Admin menu (v1.20.38)

Settings live inside **System Manager** only: platform **Settings**
(General | Payments | Email & SMTP | API | Authentication) and
**Network Settings** (the native WordPress network settings screen)
are both System Manager submenus. The duplicate top-level WordPress
Settings menu is hidden; the native screen stays reachable from the
submenu.

## Roadmap (spec phases)

1. ✅ Core Architecture
2. ✅ Plan Management — dynamic plans, features, limits, plan themes/plugins
3. ✅ Subscription & Payment — Stripe Billing, lifecycle, invoices, coupons
3.5. ✅ Website Types, Categories & Onboarding Engine
4. ✅ Website Provisioning — auto site creation, WooCommerce init, templates (v1.5.0)
5. Themes & Plugins — catalog, plan-based availability, activation
6. ✅ Customer Management — per-site customer tables, auth, Woo bridge (v1.4.0)
7. Authentication — Google, Apple, OTP, 2FA
8. Communication — SMTP, email/notification templates, queues
9. Dashboards — Super Admin, owner, customer, usage, reports
10. Integrations — custom domains, SSL, APIs, webhooks, add-ons
11. Security & Maintenance — testing, backups, logs, jobs, performance
12. Production Launch — staging, sandbox testing, pilot sites, docs

## License

GPLv2 or later.
