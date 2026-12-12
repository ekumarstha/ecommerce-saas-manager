# Modules

One directory per spec module (section 52). In Phase 1 these are stubs:
each module is implemented in its own phase and registers itself through
the core services (tenant context, capabilities, logger, migrator).

Module / phase map:

- Dashboard — Phase 9 (Super Admin dashboard; Phase 1 ships the network
  Dashboard page with live counts only).
- Provisioning — v1.5.0 (implemented: 28-step idempotent website
  generation jobs with locking/progress/retry, WooCommerce config
  mapping, bundled category templates, sample products, preview/
  publish checklist, Websites admin page, stores REST API).
  Websites directory remains a stub (admin UI lives in Provisioning).
- BusinessOwners — Phase 1 (ownership checks live in
  `includes/Permissions/Capabilities.php`); full management UI in Phase 9.
- Plans, Features — Phase 2 (implemented: plan CRUD/versioning/seeding,
  feature/limit entitlement engine). Limits checks live in the Features
  engine; the Limits directory remains a stub.
- Subscriptions, Payments (Stripe + Manual implemented; PayPal/Square
  later), Invoices, Coupons — Phase 3 (implemented: lifecycle,
  proration, Stripe Billing + signed webhooks, manual payments,
  invoices, coupons, billing admin UI, owner-scoped REST).
- WebsiteTypes, Onboarding — v1.3.0 (implemented: 20 seeded website
  types, business categories/subcategories, dynamic onboarding question
  engine with conditional rules, sessions, builder admin UI, REST API).
- Themes, Plugins — Phase 5.
- Customers — v1.4.0 (implemented: per-site customer tables Option A,
  auth service with sessions/lockout/tokens, WooCommerce order bridge,
  per-site customer settings, customer REST API, Customers admin page).
- OwnerAuth — v1.6.0 (implemented: business-owner registration/login
  REST API + [saas_get_started] onboarding wizard shortcode; trial
  subscription + background provisioning on signup).
- Authentication (Email, Google, Apple, OTP) — Phase 7 (customer
  email/password auth + social linking storage shipped in v1.4.0;
  OAuth/OTP/2FA flows later).
- SMTP, Email, EmailTemplates, Notifications, NotificationTemplates —
  Phase 8.
- API, Integrations, Webhooks, Addons, Domains — Phase 10.
- Reports — Phases 9 and 11.
- Support, Backup, Storage, Security, Logs, ScheduledJobs, Settings —
  Phases 9 and 11.

Rules: modules must not modify WordPress core, WooCommerce core, or
third-party plugin files. Use actions/filters, the central tenant
context, and server-side capability checks.
