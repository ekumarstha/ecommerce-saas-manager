=== eCommerce SaaS Manager ===
Contributors: myecommercey
Tags: multisite, woocommerce, saas, subscriptions, ecommerce
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.20.193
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

Phase 1 provides the core architecture, Phase 2 adds plan
management, Phase 3 adds subscriptions and payments, v1.3.0 adds
website types, business categories and the dynamic onboarding
question engine, v1.4.0 added the independent per-store customer
database and authentication, and v1.5.0 (this release) adds the
website provisioning engine:

* Network-activated plugin bootstrap with a PSR-4 autoloader.
* Versioned database migration system and the core network tables
  (plans, plan versions, stores, subscriptions, payments, settings,
  audit logs, system logs).
* Central tenant context (current site / store lookup, switch and restore).
* Server-side capability and permission helpers.
* Security helpers (nonces, sanitization, credential encryption).
* Centralized logging with secret redaction.
* Network admin menu (System Manager) with a live Dashboard
  and placeholders for the later-phase modules.

Phase 2 adds:

* Plan tables (prices, feature catalog, plan features, plan limits,
  plan themes, plan plugins) via migration 002.
* The four default plans (Starter, Business, Professional, Enterprise)
  seeded once and fully editable afterwards.
* Plans admin page: list, create and edit plans with general settings,
  per-cycle pricing (free/monthly/quarterly/six-month/yearly/one-time,
  promo price, setup fee, discount, tax, trial, auto-renew), resource
  limits (numeric or unlimited) and feature toggles.
* Plan versioning: edits that change the terms record a new version
  snapshot, preserving historical subscription terms.
* Feature/limit entitlement engine: centralized server-side checks
  (custom domain, premium theme/plugin, product/employee creation,
  storage, API, email) reading the plan tables / subscribed version
  snapshot, with an upgrade/add-on signal when blocked.
* Public REST endpoints GET /wp-json/saas/v1/plans and
  GET /wp-json/saas/v1/plans/{id} (public active plans only).

Phase 3 adds:

* Billing tables (subscription items/history, invoices, invoice
  items, refunds, coupons, coupon usage, payment gateways, webhook
  events) via migration 003, plus extended subscription/payment
  columns.
* Subscription lifecycle (pending, trialing, active, past due,
  suspended, cancelled, expired) with upgrade/downgrade proration,
  cancel/resume/extend, billing-cycle changes, coupon discounts,
  grace periods and expiration rules that preserve all data.
* Stripe Billing through the Stripe HTTP API (no SDK dependency):
  customers, products, prices, Checkout sessions, Customer Portal,
  refunds, and a signature-verified, idempotent webhook endpoint
  (POST /wp-json/saas/v1/webhooks/stripe). Secret keys are stored
  encrypted and never displayed in full.
* Manual/bank-transfer payments recorded by an admin to activate or
  extend a subscription.
* Invoices with numbering, line items and paid/unpaid/overdue/
  refunded statuses, plus platform coupons (fixed/percentage,
  plan/cycle restrictions, duration, usage caps) kept separate from
  WooCommerce store coupons.
* Real Subscriptions, Payments, Invoices and Coupons admin pages,
  and owner-scoped REST endpoints for subscriptions, invoices and
  payments.

v1.3.0 adds:

* Builder tables (website types, business categories/subcategories,
  onboarding questions/rules/sessions/answers, template registry,
  plan templates/blocks) via migration 004.
* The 20 default website types and seeded Restaurant/Fashion/
  Grocery/Electronics business categories with determination
  defaults, fully editable in Network Admin.
* Dynamic onboarding question engine: 26 field types, question
  groups, type/category scoping, conditional show/hide rules,
  WooCommerce/WordPress/custom field mapping, default answers and
  wizard settings, with a seeded default question set. Payment
  secrets are never stored in answers.
* Onboarding sessions with automatic progress saving, resume and
  completion validation, plus the onboarding REST API
  (website-types, categories, questions, templates, validate,
  session create/update, complete).

v1.4.0 adds:

* Independent customer database (Option A): customers live only in
  per-site custom tables (customers, meta, addresses, sessions,
  tokens, social accounts, order map) — never in the shared
  WordPress user tables. The same email can register on many stores
  with different passwords, profiles and orders; sessions never
  cross stores.
* Customer authentication: register, login with lockout and
  timing-safe generic errors, host-only session cookies, single-use
  email-verification and password-reset tokens, profile and saved
  addresses, change password, account deletion, and social-account
  linking rules (never from an unverified provider email; Google/
  Apple OAuth flows arrive in a later phase).
* WooCommerce bridge: checkout orders link to the signed-in custom
  customer (order map + order meta) while staying guest orders;
  HPOS-compatible order history with ownership checks; saved
  addresses prefill checkout.
* Per-site customer account settings (registration, guest checkout,
  verification, Google/Apple toggles, saved addresses, order
  history, wishlist, reviews, deletion) for onboarding to write.
* Customer REST API resolved against the current store
  (auth/register, login, logout, forgot/reset password, verify
  email, session, customer profile/orders/addresses), rate-limited
  and enumeration-safe, plus a Network Admin Customers page with
  per-site counts, search and deactivate/reactivate.

v1.5.0 adds:

* Website provisioning engine: one store = one multisite site,
  generated by a persisted 28-step idempotent job (validate,
  reserve subdomain, create site, customer tables, theme/plugins,
  WooCommerce + HPOS, business/store/selling/shipping/tax/payment/
  customer-account configuration from onboarding answers, template
  global styles, categories, draft sample products, homepage, 20
  default pages, navigation, header/footer, page assignment, owner
  permissions, plan restrictions, SEO preview, health checks) with
  progress percent, atomic job locking, retry/resume without
  duplicates, and audit/system logging. Background execution via
  Action Scheduler or WP-Cron, with a synchronous admin fallback.
* Category template auto-apply: ten bundled template packages
  (general/restaurant/fashion/grocery/digital + category designs)
  and six sample datasets ship inside the plugin under templates/;
  the saas-templates repository is the source of truth and bundled
  copies must be re-synced when packages change.
* Preview/publish: preview stores are coming-soon + noindex with
  public checkout blocked; signed short-lived preview links;
  publishing runs the section 58 checklist before going live.
* Websites Network Admin page (list with status views, Add Website,
  detail with job progress/steps, publish/unpublish/suspend/
  reactivate/archive/retry/remove-sample-products/delete actions)
  and the owner-scoped stores REST API (create/list/get/update,
  generate, provisioning progress, preview, publish, health,
  remove-sample-products). Sample-product removal only deletes
  products marked as generated samples.
* Requires WooCommerce and the saas-ecommerce-blocks plugin
  installed on the network and the saas-storefront theme installed
  (provisioning network-enables it). Unverified live payment
  gateways are never activated from onboarding answers.

Themes, plugins, OAuth sign-in,
SMTP, notifications, domains and the remaining modules arrive in
later phases. Stripe needs test/live keys and a webhook signing
secret configured under Payments before card billing can run.

== Installation ==

1. This plugin requires a WordPress Multisite installation. Single-site
   WordPress is not supported; activation will stop with an explanation.
2. Copy the plugin folder into `wp-content/plugins/` (or install from the
   repository) and run `composer install` from the plugin folder
   (optional — a PSR-4 fallback autoloader is included).
3. From Network Admin > Plugins, choose **Network Activate**.
4. Activation runs the database migrations and seeds the default
   platform settings. Open Network Admin > System Manager
   to see the Dashboard.

== Frequently Asked Questions ==

= Does deactivating the plugin delete my stores or customers? =

No. Deactivation never deletes business or customer data. Uninstalling
only removes data when the network option
`ecommerce_saas_manager_delete_data_on_uninstall` is explicitly set to
`yes` first.

= Which tables does the plugin create? =

Network tables prefixed with your base prefix, for example `wp_saas_plans`,
`wp_saas_plan_versions`, `wp_saas_plan_prices`, `wp_saas_features`,
`wp_saas_plan_features`, `wp_saas_plan_limits`, `wp_saas_plan_themes`,
`wp_saas_plan_plugins`, `wp_saas_stores`, `wp_saas_subscriptions`,
`wp_saas_subscription_items`, `wp_saas_subscription_history`,
`wp_saas_payments`, `wp_saas_invoices`, `wp_saas_invoice_items`,
`wp_saas_refunds`, `wp_saas_coupons`, `wp_saas_coupon_usage`,
`wp_saas_payment_gateways`, `wp_saas_webhook_events`,
`wp_saas_settings`, `wp_saas_audit_logs` and `wp_saas_system_logs`.
Each store additionally gets its own customer tables with the
site prefix, for example `wp_2_saas_customers`,
`wp_2_saas_customer_addresses`, `wp_2_saas_customer_sessions` and
`wp_2_saas_customer_order_map`.

= Where do I configure plans and subscriptions? =

Plans, Subscriptions, Payments (including Stripe settings),
Invoices are managed in Network Admin > System Manager.

== Changelog ==

= 1.20.193 =
* Assigned header design now reaches the store: provisioning injects is-style-header-XX (manifest header_style, else the assignment map) into the header group class when the template package header part is copied into the DB part (block comment + serialized div, stale is-style-header-* replaced, other classes/content preserved, idempotent; an existing DB part on a resumed job is aligned the same way). Demo refresh aligns the demo's DB header part class too, so existing demos show their assigned header instead of the default. No DB header part = left alone (the theme part carries the class).
* Editor Global tab Header group gains a Header style dropdown (Template default + Header design 01-50) with live canvas preview; saving in "Choose my own" mode writes the Storefront option saas_storefront_header_style (Template default clears it), the same option Storefront Settings > General uses, and the tab opens on the currently rendered design.

= 1.20.192 =
* Bundled templates synced to saas-templates 1.8.3: 45 hero styles, 50 header styles and 15 product-grid styles assigned so every template carries a unique hero/header/product combination (on top of its FAQ/contact pair). Demo refresh aligns hero-banner/image-slider and all product-grid block styles; the assigned header style is recorded per site (saas_template_header_style) on demo refresh and provisioning.
* Template previews: preview image prefers the bundled screenshot (assets/screenshots/screenshot.png) and falls back to the hero image; template registry rows are seeded with screenshot_url + preview_url (live demo), and REST/onboarding data carries preview_image + demo_url.
* Get Started design picker: preview cards for the chosen website type (screenshot, Preview link to the live demo in a new tab, clear Selected state, mobile-safe) synced with the design select; all 3 designs per type stay listed (luxury/organic/courses no longer hide current templates) and the ?template= preselect/current selection are exempt from the subtype specialty filter (fashion-luxury, grocery-fresh, digital-creator preselect correctly again).
* Template demo sites show a persistent top notice bar ("Demo template — orders cannot be placed or fulfilled here" + Build website with this template button). Demo sites only: real stores, the main site and admin/editor screens are unaffected.

= 1.20.79 =
* Public template catalog for the main site /templates/ page (filter shopeyai_template_catalog): all 16 bundled templates from the registry with name, type/category, premium flag, preview banner image (each template's homepage hero image) and live demo URL (<template-name>.shopeyai.com). Get Started honors ?template=<slug> deep links from the catalog Use Template buttons, preselecting the website type and design.

= 1.20.79 =
* Template Demo Sites (System Manager > Template Demo Sites): one public demo store per bundled template at <template-slug-without-hyphens>.shopeyai.com (fashionmodern, sportsmodern, indianrestaurant, ...), business/site name from the template (Fashion Modern), matching title/footer contact/copyright (© year <Template Name>. All rights reserved. Powered by Shopeyai.com - Your eCommerce Website Builder with AI), About/Contact/policies and sample products/banner/testimonials/FAQ/newsletter loaded through normal provisioning. Idempotent seeder: Create/update all queues background provisioning, per-row button runs one immediately; existing demos only get name/info refreshed, a subdomain owned by another store is reported as conflict and left untouched, existing templatetest untouched. Demos carry no subscription/quota. Footer copyright placeholder now substitutes real year + business name on every provisioned store.

= 1.20.77 =
* Ready-to-go templates: rich About per website type, testimonials + FAQ on every homepage, realistic sample product descriptions, real per-type FAQ page content; bundled templates synced to Templates 1.6.11.

= 1.20.76 =
* Custom domain in owner dashboard: My Websites row shows Custom Domain / Add custom domain under the subdomain, opening a single left-info/right-form page. Check domain (RDAP registrar lookup; not-registered domains get register-at-any-registrar guidance), exact DNS table (A @ and A www to 179.236.86.215, copy buttons, www CNAME alternative), Add saves Pending DNS, Verify DNS checks A/CNAME records, Remove clears it. Safety: pending/unverified domains live only in store metadata — the default subdomain stays live/primary with no redirect and never breaks if DNS is not pointed; DNS-verified domains queue for server mapping + SSL and only become primary/active after that setup is marked ready. Network Admin Domains list shows the queue/status.

= 1.20.75 =
* WooCommerce Settings menu shown for store owners again (Orders/Customers/Coupons/Settings) so owners can set up general/products/shipping/payments/tax/emails themselves; owner caps already include manage_woocommerce + manage_options so settings open and save. WooCommerce Home and Status stay hidden.

= 1.20.74 =
* Google login still-showing-login fix: customers linked to Google before 1.20.73 had email_verified_at NULL, so the bridge self-heal skipped them (header avatar, My Account login form). Social sign-in now backfills verification, the bridge treats a linked Google account as provider-verified, and My Account gets a second-chance bridge at template_redirect with a one-time cache-busting redirect to the dashboard (loop-guarded) plus a clear notice/logged reason if bridging is ever blocked.

= 1.20.73 =
* Google sign-in on store My Account fixed: SaaS customer session now bridges to a WP/Woo session on that store (existing user by Google subject/verified email, owner/admin role kept; otherwise WP customer created), so My Account shows the dashboard instead of bouncing back to the login form. Verified customer sessions self-heal on page load.

= 1.20.72 =
* Network Admin Sites search WAF fix: plain terms containing e.g. "test" (site_q=slicetest) still 403 on LiteSpeed, so the toolbar now submits the term base64url-encoded as site_qe (decoded server-side); status tabs and pagination links carry the encoded form. Status/owner/search/pagination preserved; legacy plain site_q/?s= still read.

= 1.20.70 =
* Network Admin Sites: Store Status, SaaS Plan and Subscription Status merged into one Status / Plan column, all three stacked with small labels/badges in the same cell (plan link kept). Owner column, status/owner filters and search unchanged.

= 1.20.69 =
* Network Admin Sites toolbar fixed: Filter button inline in the same row as status + owner + search; owner filter now submits (moved into the GET toolbar form); search renamed to WAF-safe site_q param handled server-side (no more LiteSpeed 403 on ?s=/action=blogs). Status/owner/search/pagination preserved.

= 1.20.68 =
* Bundled Sports template top bar: Login | Register removed, Free Shipping text only.
* Network Admin Sites: status filter, owner filter, Filter button and search now one clean inline toolbar row (same height/alignment, responsive wrap on mobile). Filtering, search and pagination params unchanged.

= 1.20.66 =
* All block names/categories and template names/descriptions now Shopeyai; slugs unchanged.

= 1.20.65 =
* All auth domains now shopeyai.com: Google sign-in callback https://shopeyai.com/?esm_google_callback=1, authorized JavaScript origin/domain shopeyai.com, Stripe webhook https://shopeyai.com/wp-json/saas/v1/webhooks/stripe. Legacy myecommercey.com callback/webhook handlers kept working during domain move. Email templates/wrapper/logo/sender all Shopeyai (info@shopeyai.com, shopeyai.com links).

= 1.20.64 =
* All visible legacy brand/domain text replaced with Shopeyai/shopeyai.com (info@shopeyai.com, yourstore.shopeyai.com onboarding).


= 1.20.63 =
* Rebrand: visible name and logo now Shopeyai (shopeyai.com) across platform, dashboard, emails and plugin/theme display names. Slugs, options, data and functional URLs unchanged.


= 1.20.62 =
* Hide WordPress admin toolbar on store frontends (mobile top no longer clipped); wp-admin unchanged, html margin removed.

= 1.20.61 =
* Main wp-admin owner redirect loop fix (ERR_TOO_MANY_REDIRECTS after login): wp_safe_redirect() rejected the store-subdomain target host and silently fell back to main-site admin_url(), re-firing the 1.20.60 main-dashboard redirect forever. The store host is now explicitly allowed for that single trusted internal redirect, with host guard (target equal to current host+path refused), site guard (store must exist, be active, non-main, owner must be a member), and once guard (marker arg + 30s network transient, cleared when a store dashboard loads; a bounce-back renders instead of looping).

= 1.20.60 =
* Store admin menu root fix: owner saw only Dashboard/Profile + Activity/Comments. Store administrator role/user core capabilities (edit_posts/pages, upload_files, switch_themes, list_users, manage_options etc.) are now repaired alongside WooCommerce caps, current stripped admin/shop_manager healed even when owner record differs, repair version bumped to re-sweep all stores, and owners landing on main-site wp-admin (subscriber there) redirect to their own store admin with full Products/WooCommerce/Marketing menu. Store dashboard keeps only WooCommerce Status widget.

= 1.20.59 =
* Marketing page clean: removed Products, Customers, Analytics and Emails cards (orders etc. is not marketing). Only Google Merchant, Coupons and Coupon Performance cards remain; those features stay in their own menus/pages.

= 1.20.58 =
* Owner Google sign-in root fix: wp-login.php now shows "Continue with Google" on the main site and every store. A store owner signing in with Google gets a real WordPress admin session on that store (auth cookie set on the store host via the one-time completion token) and lands in wp-admin, honoring a same-host wp-admin redirect_to. Previously Google sign-in on a store subdomain only created a per-store customer session, so wp-admin and Google Merchant Connect could not work as the owner. The store My Account Google button now also establishes the WP session when the verified Google account is the store owner / administrator / shop manager. Super admins still sign in through Network Admin. Pair with Shopeyai Google Merchant 1.1.0, which re-registers the Google wc-admin pages the Marketing menu cleanup had unregistered ("The requested page does not exist." for owners).

= 1.20.56 =
* Store owner permissions root fix: Google Merchant worked for the super admin but was "not allowed" for the store owner (Google login) — super admins bypass capability checks, so missing WooCommerce capabilities on a store only break owners. A self-healing repair now runs on init (wp-admin and REST, so the Google setup screen's endpoints pass) for every store: administrator and shop_manager roles get the full WooCommerce capability set (manage_woocommerce, view_woocommerce_reports, orders, products, coupons, product terms, manage_options), and the store owner is ensured as a member with the administrator role plus the same caps granted directly on the user, so a stripped role can never lock an owner out again. A one-time sweep repairs all existing stores on super admin visit, provisioning grants the caps up front for new stores, and the current-user object is refreshed so the repair applies without re-login. No network capabilities are granted; main site untouched.

= 1.20.53 =
* Analytics nice clean mobile: tabs are one compact horizontal-scroll row (active tab auto-scrolled into view, no 4-row wrap), date-range picker stays on one line with short "7 Days / 30 Days / 90 Days / 365 Days" labels, and stat cards are compact 2-column with smaller padding/numbers and single-line labels. Desktop tabs wrap cleanly with pill styling.

= 1.20.52 =
* Extensions removal root fix: current WooCommerce builds the visible WooCommerce > Extensions item from its Marketplace class as a wc-admin React route (admin.php?page=wc-admin&path=/extensions), not the legacy wc-addons slug, so every wc-addons-only removal missed it live. The canonical woocommerce_show_addons_page filter now returns false on every store subsite and is registered at plugin-load time (before plugins_loaded, when WC_Admin_Menus evaluates it), so Extensions/Marketplace never registers on stores, super admins included; main site keeps it. Menu scan, menu-order filters, CSS/JS visual guard and direct-URL redirect now also match the Marketplace route and the Extensions title under WooCommerce. Matcher covered by a new unit test.

= 1.20.51 =
* Critical-error fix for store Analytics/Customers: all rendering, aggregation, menu replacement and actions are now wrapped in runtime guards (Throwable caught, clean notice instead of a critical error), request values are scalar-safe, and WooCommerce item/order/product method calls are existence-checked (including removing a call to the non-existent WC_Order_Item_Tax::get_rate_code()). Duplicate Payments/Marketing fixed: native menu items are now matched by every slug spelling (woocommerce-marketing, woocommerce-payments, wc-admin routes) plus title, our own items are de-duplicated, and Payments uses its own slug redirecting to WooCommerce Settings > Payments. Extensions removal strengthened: every submenu parent and the top-level menu are scanned, with CSS/JS visual removal as final guard, on all stores including super admins.

= 1.20.50 =
* Store Analytics now works: native wc-admin Analytics/Marketing/Payments menu routes (which do not load reliably on stores) are replaced on store subsites with working pages — a Bootstrap Analytics dashboard (sales/orders/products/customers charts) with Overview, Products, Revenue, Orders, Variations, Categories, Coupons, Taxes, Downloads, Stock and Settings tabs, a Marketing page linking Coupons/Products/Customers/Analytics, and Payments opening the classic WooCommerce Settings > Payments screen. Native wc-admin analytics/marketing/payments URLs redirect to the working pages. WooCommerce Extensions removal hardened (max-priority menu strip, menu-order filters, CSS hide, direct-URL redirect) so it no longer shows for super admins on stores.

= 1.20.49 =
* Store WooCommerce > Customers now works: the native wc-admin Customers screen (backed by wp_users) is replaced on store subsites with a per-store Customers page listing that store's SaaS customers with search, status filter, pagination, customer detail/addresses, their orders and deactivate/reactivate. Native wc-admin customers URLs redirect to the new page. No wp_users data is queried or exposed.

= 1.20.37 =
* Products Import moved to standalone Shopeyai Product Import plugin; Manager hides its duplicate Import menu when that plugin is active.

= 1.20.35 =
* Store-admin Products > Import menu: Bootstrap cards for CSV (inbuilt WooCommerce importer), BigCommerce API import (per-store encrypted Store Hash + Access Token, test connection, categories + products with images/stock, duplicate SKU updates, batch progress/result/log), and Shopify/Wix/Squarespace/Magento listed as coming soon.

= 1.20.29 =
* Email sender name changed from WordPress to the platform name Shopeyai on all platform/wp_mail email network-wide, even before SMTP is configured. The SMTP From name/email settings win when set (default From email is the network admin email, info@shopeyai.com); on stores, a configured WooCommerce sender name/address wins, and explicit custom From headers are preserved.

= 1.20.28 =
* Onboarding each-step clean flow: every step has a header/description card (address in its own sub-card), stepper shows progress bar and checkmarks, and completed steps are clickable to jump back.
* Answers are preserved on Back and page reload via session storage (passwords and CSV files are never stored); saved state clears when creation/payment starts.
* Current-step validation and server field errors focus the first invalid field and map every field (including full address/phone, store setup, plan/start mode) to its step.
* Review is grouped (Account/Website/Store setup/Plan) with Edit links that jump to that step without losing answers; mobile stepper labels, sticky nav buttons, and clean success state.

= 1.20.27 =
* Onboarding Website step now asks for the full business address: street address, city, state/province, ZIP/postal code, country, and required validated phone, in a clean responsive layout with inline errors and review summary.
* Address answers are saved with onboarding and provisioning sets WooCommerce store address/city/state/postcode/country plus contact phone/address; full US state names normalize to WooCommerce state codes. Existing stores and pending onboarding without the new fields are unaffected.

= 1.20.26 =
* My Websites Plan column (and store plan everywhere) now derives from the linked subscription, so a plan change/renewal shows immediately instead of the stale creation-time plan.
* Email wrapper header now always shows the actual platform logo image: main site custom logo, else main theme logo file (assets/images/logo.png), else a bundled copy of the platform logo shipped with the plugin. No more text-only header when no custom logo is set.

= 1.20.25 =
* Stripe success return uses short random token (no cs_test_/cs_live_ session ID in URL, LiteSpeed WAF-safe), mapped server-side and verified via Stripe API.
* Reconcile pending Stripe subscriptions hourly cron + throttled dashboard/network-admin load: paid checkout sessions/invoices by customer/metadata applied idempotently, pending store created.

= 1.20.24 =
* Stripe recording fix: Checkout success return now carries session_id and the server verifies the session via the Stripe API, then records the pending renewal plan change, subscription activation, invoice and payment, and queues pending-onboarding store creation — no longer dependent on the webhook secret being set. Idempotent with the webhook in either order.
* Webhook URL audit: canonical endpoint is POST /wp-json/saas/v1/webhooks/stripe (as shown in Settings); ?saas_stripe_webhook=1 and legacy ?esm_stripe_webhook=1 now alias to the same signature-verified handler.

= 1.20.23 =
* Email Templates Add/Edit now open their own clean page instead of a popup: left info card (channel/group/key/status/placeholders), right form, with a live email preview. Saving returns to the template page.
* General branded email wrapper for all outgoing email: platform logo header, subject heading, body, button and footer (dashboard/support links). Template emails, SMTP test and WordPress core/store plain-text emails all use it; WooCommerce order emails keep their store template.

= 1.20.22 =
* Settings > Authentication: clicking a method now opens its own clean settings page (Google form/setup steps, Email + password info, Apple/OTP coming-soon) with a back link to the methods list, instead of expanding a form under the list. Saving Google settings returns to that method page.
* Settings pages use a clean two-column layout: left info/status card, right config form, stacking on mobile (Authentication method pages, Email & SMTP). Settings > Payments now lists payment methods (Stripe, Manual payments); clicking one opens its page with left info/status and the config form on the right. Saving Stripe settings returns to the Stripe page.

= 1.20.21 =
* All Network Admin SaaS list filter tabs (Payments, Invoices, Logs, Email Templates channel/group, Websites, native Sites status) are now select dropdowns inline with search, same as Subscriptions.

= 1.20.20 =
* Network Admin Subscriptions: status filter tab row replaced with a select dropdown (All/Active/Trial/Pending/Past Due/Suspended/Cancelled/Expired with counts, plus Manual and Renewals 30 days) sitting inline with the search box in the same toolbar row; choosing a filter reloads the list filtered. Mobile keeps dropdown + search on one row with the count below.

= 1.20.19 =
* Owner dashboard Settings: Email (SMTP) tab/page removed (old ?sub=smtp links fall back to Profile). Settings now: Profile, Account & Security, Notifications. Platform Email & SMTP in Network Admin System Manager Settings is unchanged.

= 1.20.18 =
* Owner dashboard Settings: API Settings, Google Auth and App Settings tabs/pages removed (old ?sub=api/google/app links fall back to Profile). Settings now: Profile, Account & Security, Notifications, Email (SMTP).

= 1.20.17 =
* Billing > Payment Methods "Choose a plan" now opens the dashboard Plans page (with the owner's subscription when available) instead of Add Website. Same fix for the Subscriptions "See plans" empty state, the My Websites Renew fallback, and unpaid-invoice "Pay Now" (now Plans page for that invoice's subscription).

= 1.20.16 =
* Renew no longer opens a popup: Renew / Manage Plan opens the dashboard Plans page (new sidebar section), where the owner selects a plan (monthly/yearly, current plan marked) and clicks Pay by Stripe there. Multiple subscriptions first pick the website; cancel/failure returns to the Plans page.

= 1.20.15 =
* Critical fix: escape quotes in the fallback footer policy-links string (unescaped href quotes in ContentSetupTrait caused a PHP parse error / critical error on load in 1.20.13–1.20.14). Full PHP syntax audit of all 91 plugin files passes.

= 1.20.14 =
* Dashboard Renew opens a Plans popup (Monthly/Yearly toggle, current plan marked and preselected). Select a plan and confirm Pay by Stripe: selection is saved as a pending renewal and Stripe Checkout opens for the chosen plan/cycle (trial only if the subscription never had one); current plan stays unchanged on cancel. On Stripe webhook payment confirmation the pending plan/cycle/amount is applied to the subscription record and invoice + payment records sync as usual.

= 1.20.13 =
* Footer Help links add Refund Policy, Terms and Conditions and Privacy Policy in all 15 bundled template packages (library v1.5.4) and the fallback footer; existing stores get the three links inserted into their footer template part by a one-time upgrade. Contact page duplicate info card removed: the same upgrade strips duplicate contact-info/business-hours blocks from the contact page content, keeping one info + hours left and the form right.

= 1.20.12 =
* Owner dashboard My Websites actions: Go to Dashboard is small/compact, the edit icon is removed, and each website gets Renew and Delete buttons. Renew goes straight to the Stripe pay/renew flow when payment is due (otherwise to Subscriptions). Delete asks for confirmation, then unpublishes the website and keeps it as Draft (status badge shows Draft, Active count drops) — never permanently deleted. Draft websites no longer show Delete.

= 1.20.11 =
* Standard default policy pages auto-generated on onboarding: Shipping Policy, Return Policy, Refund Policy, Terms and Conditions, and Privacy Policy are published with real standard content personalized with the store name, contact email, city, and country from onboarding — plain Gutenberg heading/paragraph/list blocks the owner can edit. Existing stores get a one-time upgrade on first visit: missing policy pages are created, old one-line placeholder pages are replaced and published, owner-written policy content is never overwritten. WordPress privacy page and WooCommerce terms page options point at the generated pages. Contact page always includes a real contact form (info/hours left, form right): bundled contact patterns that only had a newsletter block gained the form, provisioning guarantees it, and existing stores without any form get it added before the newsletter block in the same one-time upgrade.

= 1.20.10 =
* Bundled templates library v1.5.3: generated navigation URLs point at real destinations (Men/Women product-category archives, New Arrivals shop by date, Sale/Offers/Menu/Order Online shop, Categories/About/Contact generated pages) instead of 404 paths, and generic package headers include account + cart icons grouped right before search. All 15 packages patch-bumped.

= 1.20.9 =
* Owner dashboard Add Website onboarding card no longer overlaps the sidebar: the embedded wizard cancels the public Get Started 1280px breakout (width/left/transform) and stays inside the dashboard content column; all dashboard sections are guarded against breakout overflow.

= 1.20.8 =
* Owner dashboard stat cards (Total Websites / Active / Expired) are small inline compact one-row cards: icon + label + number on one line, less height/padding on desktop and mobile.

= 1.20.7 =
* Owner dashboard flush to the top of the viewport (admin-bar top margin removed) and recolored red + blue: red primary buttons/logo mark, blue active nav/tabs/avatar/accents, navy sidebar unchanged. Purple removed.

= 1.20.6 =
* Get Started Google-only card is wider on desktop (1280px wide container) and the left navy panel heading/brand/subtitle are forced white for clear contrast against theme heading colors.

= 1.20.5 =
* Trial expiry pay flow: when the 7-day trial ends unpaid the subscription goes past due with an unpaid renewal invoice record, the owner dashboard shows a payment-due banner + Pay now button (also for suspended/expired and trial-expired-before-cron), and Pay opens Stripe Checkout. Checkout never grants a second trial or re-charges the setup fee on renewal; the webhook marks the same invoice paid, records the payment and reactivates the subscription. Email Pay links are signed (14 days, no login needed).
* Branded HTML emails, editable in Email Templates (empty body = built-in copy, inactive = not sent, placeholders for name/site/plan/dates/links/invoice): account created (Google sign-up), website created, trial started, trial expiring soon (daily cron, 3 days), trial expired renew with Pay link, plan finishing renew reminder, plan expired, thank-you-for-payment with invoice details/link, invoice issued, payment failed. Duplicate sends prevented per subscription/invoice.
* Sitewide SMTP settings in Settings > Email & SMTP: host, port, encryption (TLS/SSL/none), username, password (encrypted, never shown), from name/email, enable toggle and Send test email. When enabled, phpmailer_init sends all network email through this server — WP Mail SMTP plugin no longer needed (deactivate it after saving + testing here).
* System Manager > Logs: activity + email log (sent/failed with to/subject/template/time/error, account/website/trial/payment activity), category filters, search, pagination, Resend button on failed emails, per-row delete, delete older than 30 days and clear all with confirmation. Logs auto-delete after 30 days on the daily cron.

= 1.20.4 =
* Get Started page is now Google sign-in only (anti-spam): left info panel, right card with only the big "Continue with Google" button — username/password login and register forms and sign-up/log-in/forgot-password links removed. After Google sign-in owners land on the dashboard, or Add Website onboarding when they have no store yet. If Google sign-in is disabled/unconfigured the page shows an honest unavailable notice with no password fallback.
* Public owner email/password REST endpoints POST /saas/v1/owner/register and /owner/login are disabled (403 owner_password_auth_disabled). Super-admin wp-login.php is untouched, and the signed-in dashboard Add Website onboarding is unchanged.

= 1.20.3 =
* Native Network Admin Sites status tabs (All | Active | Draft | Pending | Suspended) stay on one line on mobile and scroll horizontally, no wrap.

= 1.20.2 =
* Native Network Admin Sites list: All | Active | Draft | Pending | Suspended status filter tabs with counts, filtering by SaaS store status (Active = published/active/trial, Draft = preview, Pending = provisioning, Suspended = suspended), plus a Store Status column. Owner filter, search and pagination keep working and combine with the tabs.

= 1.20.1 =
* Settings General tab cleaned: Payments & Stripe and Wizard Settings shortcut cards removed, empty settings search/table removed; clean Platform / Owner access / Network info cards only.
* Dedicated Stripe Payment Settings in Settings > Payments tab: status list, enable toggle, active mode Test/Live, separate Test keys and Live keys sections (publishable key, secret key, webhook signing secret each), webhook URL, default currency. Secrets encrypted and masked; same storage as the Payments page form so both stay in sync. Webhook secret is now per-mode (legacy single secret still works until a mode secret is saved).
* Trial or Paid choice in onboarding/dashboard Add Website plan step: Start free trial (no card, subscription trialing, store generates) or Pay now (Stripe Checkout with active-mode keys, subscription pending until the webhook confirms payment, then active and the saved onboarding store generates automatically). Pay now is honestly disabled when Stripe is not configured; trial still works. Dashboard shows checkout success/cancel/failure notices and a Pay now retry on pending subscriptions; subscription/invoice/payment records come from the existing Stripe webhook sync.
* Settings > Authentication: Google form hidden first; click the Google sign-in row or the Google sign-in settings button to show it (reopens after save).

= 1.20.0 =
* Google (Gmail) authentication works end-to-end. Settings > Authentication: Google Client ID + Client Secret (encrypted, never shown), enable toggle, exact authorized redirect URI + JavaScript origin, and Google Cloud setup steps. OAuth 2.0 authorization-code flow with PKCE, state cookie + server-side state, nonce, and verified-email ID-token checks; secrets/tokens are never logged or stored.
* Owners: "Continue with Google" on Get Started login/register. Existing owner (Google subject or verified email) is linked and signed in; a new Google owner is created and lands directly on dashboard Add Site onboarding, while owners with a store land on /dashboard/.
* Store customers: "Continue with Google" on WooCommerce My Account. One main-site callback hands a one-time encrypted completion token to the store, which links/creates the per-store customer and sets its host-only session cookie — customer accounts stay independent per store.

= 1.19.19 =
* Settings tabs mobile fix: one-line horizontal-scroll pills, no wrap/big block (applies to all tab rows). Email Templates restored in the left menu as its own page and removed from Settings tabs (Settings: General | Email & SMTP | API | Authentication); old Settings Email Templates tab URL and Notifications/Notification Templates URLs redirect to the Email Templates page, template CRUD/groups/+ Template unchanged.

= 1.19.18 =
* Duplicate System Manager submenu item removed (WordPress auto-adds it when no submenu matches the parent slug); the top System Manager menu opens the Dashboard.

= 1.19.17 =
* Webhooks submenu item removed; old saas-webhooks URL redirects to the Settings API tab.

= 1.19.16 =
* Website Type Mapping and WooCommerce Field Mapping submenu items removed; both are now buttons/tabs at the top of the Wizard Settings page (Wizard Settings | Website Type Mapping | WooCommerce Field Mapping) with the same mapping tables inside. Old saas-onboarding-type-mapping/saas-onboarding-woo-mapping URLs redirect to the matching Wizard Settings section.

= 1.19.15 =
* Authentication and Email Templates moved under Settings as tabs (General | Email & SMTP | API | Authentication | Email Templates); their submenu items removed and old saas-authentication/saas-email-templates URLs redirect to the matching Settings tab (old Email Templates tab=notification|email becomes channel=...). Template CRUD, Email|Notification tabs, groups, search/pagination and popups stay inside the Settings tab. Coupons submenu item and page removed (old saas-coupons URL redirects to the Dashboard; coupon backend service unchanged). Dashboard submenu removed — the top System Manager menu opens the Dashboard.

= 1.19.14 =
* Top Network Admin menu and Dashboard page title renamed from eCommerce SaaS Manager to System Manager; menu slug unchanged.

= 1.19.13 =
* Description text hidden on the inbuilt Network Themes and Plugins list pages (scoped admin CSS); theme/plugin name, version, author and actions stay visible.

= 1.19.12 =
* System Status, System Logs and Scheduled Jobs submenu items and pages removed. Old saas-status URL redirects to Settings, saas-logs/saas-jobs to the SaaS Dashboard; Dashboard quick action now opens Settings.

= 1.19.11 =
* Support and Security submenu items and pages removed. Old saas-support URL redirects to the SaaS Dashboard, saas-security to Settings.

= 1.19.10 =
* Email & SMTP and API Settings moved under Settings as tabs (General | Email & SMTP | API); their submenu items removed and old saas-email-smtp/saas-api URLs redirect to the matching Settings tab. Same cards/table content, no forms changed.

= 1.19.9 =
* Reports submenu item and page removed. Old saas-reports URL redirects to the SaaS Dashboard.

= 1.19.8 =
* Backup & Restore submenu item and page removed (backups are managed at server level). Old saas-backup URL redirects to the SaaS Dashboard.

= 1.19.7 =
* Email Templates is the only template menu: Notifications and Notification Templates merged into it as Email | Notification tabs, their submenu items removed and old URLs redirect to the Notification tab. + Template button top right opens the form popup; templates are grouped (Account, Subscriptions, Notification, Orders, Payments, Support, General) with group badge + group filter in the list, search, pagination (12/page), Edit popup and Delete confirm modal. Templates are stored for real in a network option (seeded with the planned set), saved/deleted with nonce + manage_network checks.

= 1.19.6 =
* SaaS Domains and Login & Signup submenu items removed; use the inbuilt Sites/Users screens. Old saas-domains/saas-login-signup URLs redirect to native sites.php/users.php.

= 1.19.5 =
* SaaS Website Templates and Add-ons submenu items removed; use the inbuilt theme. Old saas-templates URL redirects to native themes.php, saas-addons to Website Types.

= 1.19.4 =
* SaaS Themes and Plugins submenu items removed; use the inbuilt Network Admin Themes/Plugins screens. Old saas-themes/saas-plugins URLs redirect to native themes.php/plugins.php.

= 1.19.3 =
* Subscriptions/Payments/Invoices mobile: small "+ Sub" / "+ Pay" header buttons fit, Owner name bold with small truncated email below, invoice number fully visible in first column, Plan/Status/Renew columns reachable by sideways scroll from first column, status pills scroll in one row; + button fit applied to all admin headers.

= 1.19.2 =
* Default Answers submenu removed; its form is now a section on the Wizard Settings page (prefills wizard fields), same action/nonce, old URL opens Wizard Settings.
* Page intro paragraphs removed at source on Plans, Dashboard, Payments, Coupons, Customers and Conditional Questions; admin design script now also skips title-action/header-rule when removing intros, so none can remain below the header.

= 1.19.1 =
* Admin: intro/description text removed from all hero headers and the Conditional tab; compact header (title left, + buttons right only).

= 1.19.0 =
* Same admin design layout on all remaining SaaS Manager pages: navy hero/header, small + Add button top right opening the form in a popup, simple table with proper columns, search, pagination (12/page), Edit/detail popup, Delete confirm modal, mobile one row per item with sideways scroll. Applied to Dashboard, Plans (+ Plan / Edit popup), Subscriptions (+ Subscription popup, detail popup), Payments (+ Payment popup, Stripe Settings popup), Invoices (detail popup), Coupons (+ Coupon / Edit popup), Websites (+ Website popup, Manage popup), Customers, Website Type Mapping, WooCommerce Field Mapping, Default Answers and Wizard Settings (grouped setting cards).
* Placeholder pages replaced with designed real-data pages: Themes, Plugins, Website Templates, Add-ons, Domains, Webhooks, System Logs, Scheduled Jobs and Settings are searchable/paginated tables; Login & Signup, Authentication, Email & SMTP, Email/Notification Templates, Notifications, API Settings, Reports, Support, Security, Backup & Restore and System Status are grouped cards/tables with current values and honest pending status. No fake save forms; existing forms, actions and nonces unchanged.


= 1.18.19 =
* Onboarding Questions page tabs: General | Conditional. Conditional tab lists rules in the same table style (Question | Rule | Condition | Logic | Actions) with search, Show/Hide filter, pagination (12/page), + Rule button top right, Add/Edit popup and Delete confirm modal. Conditional Questions submenu removed (old URL opens the Conditional tab). Includes 1.18.18: + Group button/popup, group badge, Question Groups submenu removed.

= 1.18.19 =
* Onboarding Questions: small "+ Group" button beside + Qn (top right) opens the Question Groups popup — group list with question counts, Edit per group, Add Group form (label, key auto from label, order; key locked when editing). Group column in the question list now shows a clear group badge; group filter unchanged.
* Question Groups submenu removed from the SaaS menu (page still reachable by direct URL); groups are managed from the + Group popup.

= 1.18.19 =
* Onboarding Question Add/Edit form popup modern design: navy header with icon/subtitle, grouped fields (Question basics, Display & help, Options & validation, Scope & rules, Mapping & order), clean labels/inputs/selects, Required switch toggle, sticky footer Cancel/Save buttons, mobile full-screen sheet with 16px inputs. All fields/function kept. Onboarding Questions table pagination verified: 12/page, Prev/Next + page numbers, Showing count, search/group-filter aware.

= 1.18.16 =
* Onboarding Questions Add button label is now "+ Qn" (top-right, opens Add/Edit question popup; Add Question submenu stays hidden).

= 1.18.15 =
* Onboarding Questions admin made nice like Website Types: simple table list (Question | Type | Group | Actions only, no field/order/status clutter columns; those stay editable in the popup), search, group filter, pagination (12/page), small "+ Question" button top-right, Add/Edit popup and Delete confirm modal. Mobile keeps one row per question with sideways scroll, each value in its related column. Add Question submenu removed (popup instead; page still reachable by direct URL).

= 1.18.14 =
* Business type and category are the same: Business Categories and Business Subcategories submenu items removed (pages still reachable by direct URL, data kept). Get Started and dashboard Add Website no longer ask for a separate business category; the stored category is auto-derived from the selected website type server-side. Explicit category input via REST still supported, existing stores untouched, template auto-apply unchanged.

= 1.18.13 =
* WordPress admin footer credit line ("Thank you for creating with WordPress" + version) removed for everyone in Network Admin, main site admin and store admin (super admin included); empty footer bar hidden.

= 1.18.12 =
* Website Types Add button label changed from small + only to small "+ Type" button in the top-right corner (tooltip/aria-label "Add Website Type" unchanged). Table, search, pagination and popups unchanged.

= 1.18.11 =
* Website Types mobile: forced real table row per type with horizontal scroll (Name | Template | Sample Data | Actions each in its column, small inline Edit/Delete); removed wp-list-table class so WordPress responsive stacking no longer applies. Small + button top-right, search, pagination and popups unchanged.

= 1.18.10 =
* Website Types Add button is now only a small + button in the top-right corner (tooltip/aria-label "Add Website Type"). Table stays Name | Template | Sample Data | Actions with compact mobile rows, search, pagination and Add/Edit/Delete popups.

= 1.18.9 =
* Website Types table proper columns only: Name | Template | Sample Data | Actions (Slug, Order and Status columns removed from the list, still editable in the Add/Edit popup; hero count stats removed). Small Add button top-right corner. Mobile keeps a real compact table (columns aligned, small row height, small inline Edit/Delete buttons instead of stacked full-width rows). Search, pagination and Add/Edit/Delete popups unchanged.

= 1.18.8 =
* Website Types table proper columns only: Name | Template | Sample Data | Status | Actions, each value aligned in its column (Slug column removed; slug still editable in the Add/Edit popup). Small Add button top-right, search, pagination and Edit/Delete popups unchanged.

= 1.18.7 =
* Website Types table: Order number column removed (display order still editable in the Add/Edit popup); + Add Website Type is now a small button in the top-right corner of the page header instead of a big hero button. Search, filters, pagination and Edit/Delete popups unchanged.

= 1.18.6 =
* Website Types table list pagination set to 12 per page.

= 1.18.5 =
* Website Types: simple table list (Name/Slug/Template Category/Sample Dataset/Order/Status/Actions) instead of card grid; Add/Edit popup, search, filters, delete confirm kept; pagination 10 per page.

= 1.18.4 =
* Website Types admin: pagination added (12 cards per page, Prev/Next + page numbers with ellipsis, works with search/status/template-category filters and resets to page 1 on filter change; toolbar count shows "Showing X–Y of Z types"). Delete now opens an in-page modal confirm (type name, Cancel/Delete, backdrop/Esc to cancel, focus returns to the Delete button) instead of the native browser confirm; the delete form, nonce and action are unchanged.

= 1.18.3 =
* Website Types admin redesigned like a store: modern navy hero with type/active counts and Add button, searchable/filterable card grid (search + status + template-category filters with live count), each card shows preview-image banner (or gradient icon banner), icon tile, name, slug chip, description, template category, sample dataset, order, status badge and Edit/Delete actions (delete confirms). Add Website Type and Edit open the form in a popup modal (close X/Cancel/backdrop/Esc, per-type nonce, direct type_id link auto-opens it; Add Website Type submenu entry hidden, its page by direct URL keeps the inline form); mobile shows compact single-column cards, near-full-screen popup and full-width 16px filter/form fields instead of the broken wide table.

= 1.18.2 =
* Customers submenu hidden too (page still reachable by direct URL admin.php?page=saas-customers); native Sites/Users menus stay. Native Sites list gains a Filter by owner dropdown (all store owners with website counts) so sites/customers are filtered by site user; Owner column and Users list Plan / Websites column link to the owner-filtered Sites list.

= 1.18.1 =
* Network Admin duplicate menus cleanup: native WordPress Sites/Users menus stay as the management screens; the duplicate SaaS Manager submenu entries Websites + Business Owners are hidden (pages still reachable by direct URL for links elsewhere, e.g. SaaS Dashboard "Manage websites"). Native Sites list gains SaaS Plan (plan name links to the subscription manage screen where the plan can be updated), Subscription Status and Owner columns; native Users list gains a Plan / Websites column for business owners (plan links + website count/names). Non-SaaS sites/users show a dash.

= 1.18.0 =
* Dashboard Add Website: logged-in owner clicks + Add Website and the onboarding wizard (Website, Store Setup, Plan, Create — Account step skipped, owner prefilled) opens directly in the dashboard content area with sidebar/topbar staying, not the frontend /get-started/ page. New authenticated POST /saas/v1/owner/websites reuses the register flow with no new user: current entitled subscription on the selected plan with website quota left is reused, otherwise a new subscription is created like register (trial when offered, payment_required when not) after checking the plan website limit covers existing websites. Success polls provisioning, redirects to the new store admin, My Websites refreshes. Plan step shows current-plan/usage context and disables plans without enough websites. Overview/My Websites/Subscriptions/Billing plan buttons now open the dashboard wizard.

= 1.17.7 =
* Tenant login isolation: WP user with no role on a store is a guest on that storefront (account icon logged-out, My Account login/register + notice, endpoints blocked); super admin and site members exempt, per-store SaaS customer session unaffected.

= 1.17.6 =
* Header account icon: expose signed-in SaaS customer (name/email) via saas_blocks_current_customer filter for avatar/name/dropdown state.

= 1.17.5 =
* Bundled templates library v1.5.2: all 15 packages homepage newsletter bar variant (inline Subscribe), footer divider wide + copyright centered, header sticky class. Existing stores covered by storefront 1.3.12 + blocks 1.3.5 CSS.

= 1.17.4 =
* Button text contrast in pattern enforcement: link-color rule no longer applies to filled buttons (cart Proceed to Checkout was navy-on-navy invisible); Woo cart/checkout/place-order/add-to-cart buttons forced white text on primary; sale badge dark text on accent.

= 1.17.3 =
* Duplicate page headings removed at source: bundled templates library v1.5.1 (all 15 templates: leading H1 removed from shop/category/about/contact patterns, Browse Categories grid heading removed); provisioning strips any leading heading repeating the page title and no longer adds duplicate FAQ/legal headings. Existing stores fixed by storefront 1.3.7 render filter.

= 1.17.2 =
* One-time per-store upgrade sideloads demo photos as real featured images for sample products lacking one (shop block collection/related/cart/admin thumbnails), batched+time-boxed, owner images never overwritten. Requires blocks 1.3.3.

= 1.17.1 =
* Sample products published + visible (demo store alive logged-out), every 3rd on sale; remove-samples unchanged.
* One-time per-store upgrade publishes existing sample-marked drafts on first visit after update.
* Demo image sideload fixed for extension-less Unsplash URLs; remote thumbnail meta fallback.

= 1.17.0 =
* Rich demo storefront: provisioning sideloads demo product/category images and creates 3 sample blog posts with featured images; header navigation injection fixed (full menu, not only Sale); pattern enforcement keeps newsletter Subscribe accent and footer text readable; bundled templates library v1.5.0 / general-modern v1.4.0 (coherent fashion/lifestyle general dataset with demo images). Requires blocks 1.3.0 + storefront 1.3.0.

= 1.16.5 =
* Bundled templates: product source "latest" renamed to "recent" in all patterns (LiteSpeed WAF blocked editor previews); hero script accent text accent-colored in pattern enforcement. Requires blocks 1.2.4.

= 1.16.4 =
* Owner dashboard mobile clean pass, all pages: Total/Active/Expired stat cards one row, three small compact columns; consistent headings/spacing/card padding+radius, full-width action buttons, full-width search/filters, billing tabs horizontal scroll, tables clean horizontal scroll with readable cells, 16px form inputs (no iOS zoom), no page overflow. Desktop sample design unchanged; Settings horizontal tabs + drawer intact.

= 1.16.3 =
* Defensive: pattern_template_css() wrapped in try/catch (\Throwable) returning unmodified template CSS on any error, so pattern CSS generation can never fatal a store page. Requires blocks 1.2.3 (critical product-grid parse-error fix).

= 1.16.2 =
* StyleWear frontend deep fix: pattern enforcement CSS is regenerated from the current palette on every request (stored stale enforcement block stripped), so existing stores pick up palette/rule changes automatically — hero Shop Now yellow + Everyone accent on frontend, not only editor. Owner dashboard Settings sub-menu is horizontal scrollable tabs on mobile (desktop left menu unchanged). Requires blocks 1.2.2.

= 1.16.1 =
* StyleWear live fixes: default pattern navy/yellow (accent #ffc61a), pattern enforcement keeps StyleWear hero CTA/script accent in accent color and Sale link red, generated navigation carries saas-menu-sale class, bundled general-modern v1.3.1 synced. Requires blocks 1.2.1 + storefront 1.2.1.

= 1.16.0 =
* Default template redesign (StyleWear): bundled general-modern template v1.3.0 + registry v1.4.0 synced from saas-templates — navy/yellow default palette, block-composed header (search pill, account/wishlist/cart), menu with Sale link, hero/trust/categories/New Arrivals/Featured/sale banner/blog/FAQ/contact/newsletter homepage, dark footer. Requires saas-ecommerce-blocks 1.2.0 + saas-storefront 1.2.0. Owner color patterns still override the palette.

= 1.15.11 =
* Owner dashboard mobile menu: hamburger now slides the sidebar in from the left as an overlay drawer (backdrop, close button, Esc/backdrop/link click to close, body scroll lock) instead of dropping down and pushing content. Desktop unchanged.

= 1.15.10 =
* Admin bar: "User Dashboard" link added to the profile dropdown (between Edit Profile and Log Out) for non-super-admins on every site, front end included, pointing to the owner dashboard (/dashboard/). Super admins skipped.

= 1.15.9 =
* WooCommerce menu cleanup: Home submenu item also removed from store owners' wp-admin menu (non-super-admins on subsites). Orders, Customers, Coupons and Extensions stay. Super admins keep Home.

= 1.15.8 =
* Dashboard menu cleanup: the leftover Dashboard > My Sites sidebar submenu link removed for non-super-admins (admin-bar My Sites already removed, my-sites.php already redirects to the owner dashboard). Super admins keep it.

= 1.15.7 =
* WooCommerce menu cleanup: Status and Settings submenu items removed from store owners' wp-admin menu (non-super-admins on subsites). Menu only — direct URL access still works. Super admins keep both.

= 1.15.6 =
* My Sites redirect: non-super-admins landing on wp-admin My Sites (my-sites.php) are sent to the owner dashboard (/dashboard/) instead — owners never see the Primary Site picker listing the main site. Super admins keep the normal My Sites page.

= 1.15.5 =
* Admin footer cleanup: "Thank you for creating with WordPress" text and the WordPress version string removed from wp-admin for non-super-admins — store owners see no WordPress branding/version in their store admin. Super admins keep the default footer.

= 1.15.4 =
* Dashboard logout fix: sidebar + topbar Logout are now plain nonce-protected wp_logout_url links — the old REST-endpoint button could fail silently (stale nonce) and redirect home with the session still alive. Get Started wizard: one automatic retry without the stale REST nonce after a logout/login switch ("Cookie check failed").

= 1.15.3 =
* Admin bar cleanup: "My Sites" network menu removed for non-super-admins on every site — store owners only see their own site, never the network/main-site switcher. Super admins keep My Sites; site-name, profile and logout nodes untouched.

= 1.15.2 =
* Store wp-admin dashboard cleanup: store owners entering their site admin see only the WooCommerce Status widget — WooCommerce Setup, Recent Reviews, At a Glance, Activity, Quick Draft, Events and News, Welcome panel and all other dashboard widgets removed. Main site and super admins untouched.

= 1.15.1 =
* Dashboard completion: Email (SMTP) settings form stored encrypted (sending not yet connected), real invoice Download for paid invoices, Domains block in App Settings, profile avatar badge.

= 1.15.0 =
* Owner dashboard redesign (screenshot spec): dark navy sidebar,
  purple accent, top bar bell + user menu, My Websites stats/
  search/table, Subscriptions table, Billing & Invoices tabs
  with real invoices + payment-method state, Settings sub-menu
  (Profile, Account & Security, Notifications real; SMTP/API/
  Google/App honest coming-soon panels).

= 1.14.1 =
* Fix: header search button and footer stayed platform blue/navy
  on color-pattern stores (Royal Purple store verified live).
  Preset variables on generated stores resolve to theme.json
  defaults, so preset-dependent elements ignored the pattern
  while explicit-hex enforcement rules (hero, top bar, buttons)
  worked. Enforcement CSS now also redefines the
  --wp--preset--color--* variables on the store body scope with
  pattern hex values and adds explicit search-button and footer
  template-part rules (ColorPatterns::enforcement_css, shared by
  provisioning and runtime).
* Existing pattern stores are fixed by updating the plugin, no
  re-provisioning: a saas_storefront_template_css filter appends
  the enforcement CSS when the store chose a pattern but its
  provisioning predates it (pattern slug backfilled once from
  the store record and cached per-site). Pattern-less stores and
  the main site are unchanged.

= 1.14.0 =
* Template library complete (saas-templates v1.3.0): 15 templates.
  Five new styles bundled and seeded into the template registry
  (seed re-runs on version change; visit Network Admin once after
  updating): General Bold (free), Elegant Restaurant (premium),
  Fashion Minimal (free), Fresh Market Grocery (free), and
  Creator Digital (free). They appear in the Get Started design
  template list filtered by website type, reuse the existing
  sample datasets, and follow the homepage section discipline
  with preset palette colors only.
* All 15 template homepages now alternate saas-section /
  saas-section-alt classes on top-level sections after the hero,
  so the storefront color-pattern section tint applies instead
  of plain white sections. Existing templates version-bumped;
  already-generated stores keep their current homepage content.

= 1.13.1 =
* Fix: onboarding color pattern now actually recolors the store.
  Palette presets were written, but hero/announcement blocks
  rendered inline default navy backgrounds and buttons were
  hardcoded blue, so a Royal Purple store still looked blue.
  Provisioning now also prints explicit pattern colors (top bar,
  hero gradient, buttons, links, headings, footer, badges,
  section alt) scoped to the template body class. Precedence:
  explicit user branding > color pattern > template palette.
* Fix: dashboard white-pill buttons (Log out, View website,
  Manage websites) rendered white text on white. Button colors
  are now explicit in all states, not Bootstrap vars only.

= 1.13.0 =
* Owner dashboard rebuilt as a complete separate app layout,
  visible only when logged in (no marketing theme header/footer):
  own top bar (site name, owner avatar/name, Log out), left
  sidebar menu with owner profile (Dashboard, My Websites,
  My Profile, Domains, Subscription, Usage, Settings, Log out)
  and a right content area switched by ?section= (server-rendered,
  bookmarkable). The dashboard page (slug "dashboard", filterable
  via esm_owner_dashboard_slug) renders standalone via
  template_redirect;
  the shortcode still renders the same shell inline elsewhere.
  Logged-out visitors see only a login prompt card.
* New sections: Dashboard overview (welcome, website/plan/usage
  summaries, quick actions), My Profile (display-name edit and
  password change with nonce + current-password check + the
  registration strength rule), Domains (store address, custom
  domain status; connect-domain is a clearly labelled coming-soon
  placeholder — verification/SSL is a later phase), Settings
  (account facts and links only, no fake toggles). My Websites,
  Subscription and Usage keep the v1.11.0 content and strict
  owner scoping. Sidebar collapses behind a menu button on mobile.
* Includes all v1.12.0 color-pattern changes (same branch).

= 1.12.0 =
* Color pattern choice in onboarding: Get Started Step 2 (beside
  the design template) now shows 8 preset color patterns as
  swatch cards (Ocean Blue default, Royal Purple, Emerald Green,
  Sunset Orange, Rose Pink, Teal, Crimson Red, Charcoal & Gold).
  The review step shows the chosen pattern; the register endpoint
  validates the slug against the preset allowlist (invalid or
  missing falls back to Ocean Blue) and stores it in the store
  answers.
* Provisioning applies the chosen pattern as per-site Global
  Styles palette overrides (primary, secondary, accent,
  background, surface, text, muted, border), so the storefront
  top bar, header, hero, sections, footer and buttons recolor
  together; root/link/button styles point at the palette presets.
  No pattern chosen (e.g. admin-created stores without a
  selection) keeps the template palette. Websites > Add Website
  gained the same optional color pattern select.
* Provisioning now also sets the storefront hand-off options
  saas_storefront_template_id (always) and
  saas_storefront_template_css (only when the template package
  manifest declares custom_css; read from the bundled package,
  </style stripped, capped at 100KB, removed when absent).

= 1.11.1 =
* General templates (general-modern / general-classic v1.1.0,
  saas-templates v1.2.0) use the minimum default homepage:
  hero banner, Latest Products, Featured Products, From Our
  Blog (core Latest Posts), Frequently Asked Questions,
  Contact Us form - under the theme top bar + logo/menu header
  and above the footer. All sections are ordinary unlocked
  Gutenberg blocks owners can reorder, edit, or add to.
* New stores: WooCommerce coming-soon mode is turned off at
  provisioning (woocommerce_coming_soon=no). Fresh WooCommerce
  installs default it on for store pages, which hid /shop/
  behind Woo's holding page on auto-activated live stores.
  Existing stores keep their current option until updated.

= 1.11.0 =
* Owner dashboard: new [saas_owner_dashboard] shortcode for a
  /dashboard/ page. Logged-in owners see My Websites (status,
  plan, type/category, template, View website + Go to store
  admin), their subscription (plan, status, price/cycle, trial
  end / next renewal, Upgrade plan link), usage vs plan limits
  (websites, storage when tracked) and account basics with log
  out (existing /owner/logout endpoint). Strictly owner-scoped
  server-side; empty state links to /get-started/, logged-out
  state links to /get-started/#login. Server-rendered Bootstrap
  5.3.3 (jsDelivr CDN, dashboard page only) + small custom CSS
  for the navy/blue brand colours. No new payment flows.
* New stores: customers choose their own username + password at
  registration (woocommerce_registration_generate_username /
  _generate_password = 'no') instead of WooCommerce emailing a
  generated password, which cannot be relied on until platform
  SMTP is configured. Existing stores keep their current options
  until updated.

= 1.10.0 =
* Stores auto-activate after sign-up: live and indexable as
  soon as generation completes (no coming-soon preview step).

= 1.9.0 =
* CSV product import in wizard: downloadable format, upload,
  column mapping (Name/Category/Price required, Description/
  SKU/Stock optional), preview; products + categories created
  in WooCommerce during generation (max 200).

= 1.8.0 =
* Wizard asks products choice (sample / import later / create
  first product now) and owner product category names, auto-
  created in WooCommerce. First product created in the store.

= 1.7.0 =
* Get Started wizard asks shipping + payment (WooCommerce
  methods): free shipping / flat rate / local pickup and cash on
  delivery / bank transfer / Stripe / PayPal, selling countries
  (only my country / specific / worldwide) and tax (later /
  charge rate / exempt). Defaults: free shipping + cash on
  delivery. All saved into the store WooCommerce settings.

= 1.6.3 =
* After sign up, auto-redirect to the new store admin when
  generation completes (login already redirects there).

= 1.6.2 =
* Get Started wording: "store" -> "ecommerce website" in headings,
  button and progress text.

= 1.6.1 =
* Get Started: removed Create account / Log in tabs. Register page
  shows directly; login via "Already have an account? Log in" link
  (and #login). Form headings added.

= 1.6.0 =
* Get Started: owner registration/login/logout/me, subdomain-check
  and public options REST endpoints (rate-limited, field-level
  validation errors, fresh REST nonce on auth). Trial plans start
  trialing and queue background store generation with category
  template auto-apply; no-trial plans start pending with
  next_step=payment_required. New [saas_get_started] shortcode:
  left info panel, right form card, Login tab and 4-step register
  wizard (Account, Website, Plan, Create) with live subdomain
  check and provisioning progress polling. Supports ?plan=<slug>
  and #login.

= 1.5.2 =
* Fix: sample-products step result used a numeric 'skipped' count
  that the job runner treated as a skipped step. Renamed to
  skipped_count; runner now only treats a string reason as skipped.

= 1.5.1 =
* Fix: migration 006 explicitly alters saas_stores.blog_id to
  nullable (dbDelta in 005 did not change existing column
  nullability, so creating a website record failed). Store insert
  failures now log the database error.

= 1.5.0 =
* Website provisioning engine — migration 005 (provisioning jobs/
  steps, extended stores), 28-step idempotent generation with
  locking/progress/retry, WooCommerce configuration mapping from
  onboarding answers, ten bundled category template packages + six
  sample datasets with category auto-apply, draft sample products,
  homepage/pages/navigation/template parts generation, preview/
  publish with the section 58 checklist and signed preview links,
  Websites admin page, owner-scoped stores REST API, and
  remove-sample-products. Seeded template registry expanded to the
  ten bundled packages (re-seeds idempotently on version change).

= 1.4.0 =
* Independent customer database and authentication — seven per-site
  customer tables (Option A: no customers in shared wp_users),
  register/login/logout with lockout and host-only sessions,
  verification/reset tokens, profile/addresses, account deletion,
  social linking rules, WooCommerce order bridge, per-site customer
  settings, customer REST API and Network Admin Customers page.

= 1.3.0 =
* Website types, business categories and dynamic onboarding
  question engine — migration 004 builder tables, 20 seeded
  website types, seeded categories, conditional questions,
  onboarding sessions with saved progress, builder admin pages
  and onboarding REST API. Plan template/block allowances.

= 1.2.0 =
* Phase 3: subscriptions and payments — migration 003 billing
  tables, subscription lifecycle with proration/grace/expiration,
  Stripe Billing via HTTP API with signed idempotent webhooks,
  manual payments, invoices, coupons, billing admin pages and
  owner-scoped REST endpoints.

= 1.1.0 =
* Phase 2: plan management — migration 002 (plan prices, features,
  plan features/limits/themes/plugins), seeded default plans, plan
  CRUD with versioning, Plans admin UI, feature/limit entitlement
  engine, public REST plan endpoints.

= 1.0.0 =
* Phase 1: core architecture scaffold — bootstrap, migrations, tenant
  context, capabilities, security helpers, logging, network admin menu.
