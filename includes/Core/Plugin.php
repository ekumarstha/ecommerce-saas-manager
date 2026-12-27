<?php
/**
 * Plugin bootstrap: singleton that wires the core services together.
 *
 * @package EcommerceSaasManager\Core
 */

namespace EcommerceSaasManager\Core;

use EcommerceSaasManager\Database\Migrator;
use EcommerceSaasManager\Modules\Authentication\Google\GoogleAuthService;
use EcommerceSaasManager\Modules\Authentication\Google\GoogleSettings;
use EcommerceSaasManager\Modules\Coupons\CouponRepository;
use EcommerceSaasManager\Modules\Coupons\CouponService;
use EcommerceSaasManager\Modules\Coupons\CouponsAdminPage;
use EcommerceSaasManager\Modules\Customers\CustomerAuthService;
use EcommerceSaasManager\Modules\Customers\CustomerRestController;
use EcommerceSaasManager\Modules\Customers\CustomersAdminPage;
use EcommerceSaasManager\Modules\Customers\StoreCustomersAdminPage;
use EcommerceSaasManager\Modules\Customers\TenantLoginGuard;
use EcommerceSaasManager\Modules\Customize\ProductCustomizer;
use EcommerceSaasManager\Modules\Customers\WooCommerceBridge;
use EcommerceSaasManager\Modules\Dashboard\CustomDomainAutomation;
use EcommerceSaasManager\Modules\Dashboard\NetworkListColumns;
use EcommerceSaasManager\Modules\Dashboard\OwnerDashboardShortcode;
use EcommerceSaasManager\Modules\Dashboard\StoreAnalyticsAdminPage;
use EcommerceSaasManager\Modules\Dashboard\StoreDashboardWidgets;
use EcommerceSaasManager\Modules\Dashboard\StoreOwnerPermissions;
use EcommerceSaasManager\Modules\Design\ColorPatterns;
use EcommerceSaasManager\Modules\Apps\StoreApps;
use EcommerceSaasManager\Modules\Design\FontSettings;
use EcommerceSaasManager\Modules\Email\BillingNotifier;
use EcommerceSaasManager\Modules\Email\EmailWrapper;
use EcommerceSaasManager\Modules\Email\SmtpService;
use EcommerceSaasManager\Modules\EmailTemplates\EmailTemplatesAdminPage;
use EcommerceSaasManager\Modules\Logs\LogsAdminPage;
use EcommerceSaasManager\Modules\Security\MathChallenge;
use EcommerceSaasManager\Modules\Security\RegisterGuard;
use EcommerceSaasManager\Modules\Security\ProductCompliance;
use EcommerceSaasManager\Modules\Cloud\CloudStorage;
use EcommerceSaasManager\Modules\Integrations\AiIntegrations;
use EcommerceSaasManager\Modules\Support\HelpRequests;
use EcommerceSaasManager\Modules\Users\ShopManagerInvite;
use EcommerceSaasManager\Modules\Themes\ThemeDemoButton;
use EcommerceSaasManager\Modules\Blocks\VideoWidgetBlock;
use EcommerceSaasManager\Modules\Blocks\TestimonialWidgetBlock;
use EcommerceSaasManager\Modules\Blocks\ReviewCardsBlock;
use EcommerceSaasManager\Modules\Blocks\ContentGridBlock;
use EcommerceSaasManager\Modules\Blocks\ProductGridCount;
use EcommerceSaasManager\Modules\Blocks\CategoryGridThumbnails;
use EcommerceSaasManager\Modules\Blocks\StorefrontDesignFixes;
use EcommerceSaasManager\Modules\Updates\GitHubAutoPull;
use EcommerceSaasManager\Modules\Features\FeatureLimitEngine;
use EcommerceSaasManager\Modules\Invoices\InvoiceRepository;
use EcommerceSaasManager\Modules\Invoices\InvoiceService;
use EcommerceSaasManager\Modules\Imports\ProductImportAdminPage;
use EcommerceSaasManager\Modules\Invoices\InvoicesAdminPage;
use EcommerceSaasManager\Modules\Onboarding\OnboardingAdminPage;
use EcommerceSaasManager\Modules\Onboarding\OnboardingRepository;
use EcommerceSaasManager\Modules\Onboarding\OnboardingService;
use EcommerceSaasManager\Modules\OwnerAuth\GetStartedShortcode;
use EcommerceSaasManager\Modules\OwnerAuth\OwnerAuthService;
use EcommerceSaasManager\Modules\OwnerAuth\OwnerRestController;
use EcommerceSaasManager\Modules\Payments\PaymentRepository;
use EcommerceSaasManager\Modules\Payments\PaymentService;
use EcommerceSaasManager\Modules\Payments\PaymentsAdminPage;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeClient;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeEmailVerification;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeService;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeSettings;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeWebhookController;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Plans\PlansAdminPage;
use EcommerceSaasManager\Modules\Plans\PlanService;
use EcommerceSaasManager\Modules\Provisioning\PolicyPages;
use EcommerceSaasManager\Modules\Provisioning\ProvisioningRepository;
use EcommerceSaasManager\Modules\Provisioning\SampleVariations;
use EcommerceSaasManager\Modules\Provisioning\TemplatePackage;
use EcommerceSaasManager\Modules\Provisioning\ProvisioningRestController;
use EcommerceSaasManager\Modules\Provisioning\SoftDeleteSitePage;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use EcommerceSaasManager\Modules\Provisioning\DemoSitesAdminPage;
use EcommerceSaasManager\Modules\Provisioning\WebsitesAdminPage;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionsAdminPage;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeRepository;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeService;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypesAdminPage;
use EcommerceSaasManager\Installer\Installer;
use EcommerceSaasManager\Permissions\Capabilities;
use EcommerceSaasManager\REST\RestController;
use EcommerceSaasManager\Security\Security;
use EcommerceSaasManager\Tenant\TenantContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Logger service.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Migrator service.
	 *
	 * @var Migrator
	 */
	private $migrator;

	/**
	 * Tenant context service.
	 *
	 * @var TenantContext
	 */
	private $tenant;

	/**
	 * Capabilities service.
	 *
	 * @var Capabilities
	 */
	private $capabilities;

	/**
	 * Security service.
	 *
	 * @var Security
	 */
	private $security;

	/**
	 * Network admin menu.
	 *
	 * @var AdminMenu
	 */
	private $admin_menu;

	/**
	 * REST controller.
	 *
	 * @var RestController
	 */
	private $rest;

	/**
	 * Plan service (Phase 2).
	 *
	 * @var PlanService
	 */
	private $plan_service;

	/**
	 * Plans admin page (Phase 2).
	 *
	 * @var PlansAdminPage
	 */
	private $plans_admin;

	/**
	 * Feature/limit entitlement engine (Phase 2).
	 *
	 * @var FeatureLimitEngine
	 */
	private $entitlements;

	/**
	 * Subscription service (Phase 3).
	 *
	 * @var SubscriptionService
	 */
	private $subscription_service;

	/**
	 * Payment service (Phase 3).
	 *
	 * @var PaymentService
	 */
	private $payment_service;

	/**
	 * Invoice service (Phase 3).
	 *
	 * @var InvoiceService
	 */
	private $invoice_service;

	/**
	 * Coupon service (Phase 3).
	 *
	 * @var CouponService
	 */
	private $coupon_service;

	/**
	 * Stripe settings (Phase 3).
	 *
	 * @var StripeSettings
	 */
	private $stripe_settings;

	/**
	 * Stripe service (Phase 3).
	 *
	 * @var StripeService
	 */
	private $stripe_service;

	/**
	 * Stripe webhook controller (Phase 3).
	 *
	 * @var StripeWebhookController
	 */
	private $stripe_webhook;

	/**
	 * Billing admin pages (Phase 3).
	 *
	 * @var object[]
	 */
	private $billing_admin_pages = array();

	/**
	 * Website type service (v1.3.0).
	 *
	 * @var WebsiteTypeService
	 */
	private $website_type_service;

	/**
	 * Onboarding service (v1.3.0).
	 *
	 * @var OnboardingService
	 */
	private $onboarding_service;

	/**
	 * Builder admin pages by key (v1.3.0).
	 *
	 * @var object[]
	 */
	private $builder_admin_pages = array();

	/**
	 * Customer auth service (v1.4.0).
	 *
	 * @var CustomerAuthService
	 */
	private $customer_auth;

	/**
	 * WooCommerce customer bridge (v1.4.0).
	 *
	 * @var WooCommerceBridge
	 */
	private $customer_bridge;

	/**
	 * Customer REST controller (v1.4.0).
	 *
	 * @var CustomerRestController
	 */
	private $customer_rest;

	/**
	 * Customers admin page (v1.4.0).
	 *
	 * @var CustomersAdminPage
	 */
	private $customers_admin;

	/**
	 * Website provisioning engine (v1.5.0).
	 *
	 * @var WebsiteProvisioningService
	 */
	private $provisioning;

	/**
	 * Provisioning REST controller (v1.5.0).
	 *
	 * @var ProvisioningRestController
	 */
	private $provisioning_rest;

	/**
	 * Websites admin page (v1.5.0).
	 *
	 * @var WebsitesAdminPage
	 */
	private $websites_admin;

	/**
	 * Owner auth service (v1.6.0).
	 *
	 * @var OwnerAuthService
	 */
	private $owner_auth;

	/**
	 * Owner auth REST controller (v1.6.0).
	 *
	 * @var OwnerRestController
	 */
	private $owner_rest;

	/**
	 * Get Started shortcode (v1.6.0).
	 *
	 * @var GetStartedShortcode
	 */
	private $get_started;

	/**
	 * Google (Gmail) authentication (v1.20.0).
	 *
	 * @var GoogleAuthService
	 */
	private $google_auth;

	/**
	 * Owner dashboard shortcode (v1.11.0).
	 *
	 * @var OwnerDashboardShortcode
	 */
	private $owner_dashboard;

	/**
	 * Sitewide SMTP + email notifications + logs (v1.20.5).
	 *
	 * @var SmtpService
	 */
	private $smtp_service;

	/**
	 * Email notifier (v1.20.5).
	 *
	 * @var BillingNotifier
	 */
	private $billing_notifier;

	/**
	 * Store wp-admin dashboard cleanup (v1.15.2).
	 *
	 * @var StoreDashboardWidgets
	 */
	private $store_dashboard_widgets;

	/**
	 * Private constructor enforces the singleton.
	 */
	private function __construct() {
	}

	/**
	 * Get the singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Activation callback (register_activation_hook).
	 */
	public static function activate() {
		Installer::activate();
	}

	/**
	 * Deactivation callback (register_deactivation_hook).
	 *
	 * Never deletes business or customer data.
	 */
	public static function deactivate() {
		Installer::deactivate();
	}

	/**
	 * Initialize services and hooks. Runs on `plugins_loaded`.
	 */
	public function init() {
		load_plugin_textdomain(
			ECOMMERCE_SAAS_MANAGER_TEXT_DOMAIN,
			false,
			dirname( plugin_basename( ECOMMERCE_SAAS_MANAGER_PLUGIN_FILE ) ) . '/languages'
		);

		$this->logger       = new Logger();
		$this->migrator     = new Migrator();
		$this->tenant       = new TenantContext();
		$this->capabilities = new Capabilities();
		$this->security     = new Security();

		$plan_repository    = new PlanRepository();
		$this->plan_service = new PlanService( $plan_repository, $this->capabilities, $this->logger );
		$this->plans_admin  = new PlansAdminPage( $this->plan_service );
		$this->entitlements = new FeatureLimitEngine( $plan_repository );

		// Phase 3: subscriptions, payments, invoices, coupons, Stripe.
		$subscription_repository = new SubscriptionRepository();
		$coupon_repository       = new CouponRepository();
		$invoice_repository      = new InvoiceRepository();
		$payment_repository      = new PaymentRepository();

		$this->coupon_service       = new CouponService( $coupon_repository, $subscription_repository, $this->capabilities, $this->logger );
		$this->invoice_service      = new InvoiceService( $invoice_repository, $this->logger );
		$this->subscription_service = new SubscriptionService(
			$subscription_repository,
			$plan_repository,
			$this->coupon_service,
			$this->invoice_service,
			$this->capabilities,
			$this->logger
		);
		$this->payment_service = new PaymentService(
			$payment_repository,
			$this->subscription_service,
			$this->invoice_service,
			$this->coupon_service,
			$this->capabilities,
			$this->logger
		);

		$this->stripe_settings = new StripeSettings( $this->security );
		$stripe_client         = new StripeClient( $this->stripe_settings, $this->logger );
		$this->stripe_service  = new StripeService(
			$this->stripe_settings,
			$stripe_client,
			$this->subscription_service,
			$payment_repository,
			$this->invoice_service,
			$this->coupon_service,
			$plan_repository,
			$this->logger
		);
		$this->subscription_service->set_stripe_service( $this->stripe_service );
		$this->payment_service->set_stripe_service( $this->stripe_service );
		$this->stripe_webhook = new StripeWebhookController( $this->stripe_settings, $this->stripe_service, $this->logger );

		$payments_admin = new PaymentsAdminPage( $this->payment_service, $this->stripe_settings );
		$invoices_admin = new InvoicesAdminPage( $this->invoice_service, $this->subscription_service );
		$this->billing_admin_pages = array(
			// Payments/Invoices/Plans render as tabs on
			// Subscriptions (v1.20.108/v1.20.112), so the page
			// gets all three tab pages.
			'subscriptions' => new SubscriptionsAdminPage( $this->subscription_service, $plan_repository, $this->stripe_service, $payments_admin, $invoices_admin, $this->plans_admin ),
			'payments'      => $payments_admin,
			'invoices'      => $invoices_admin,
			'coupons'       => new CouponsAdminPage( $this->coupon_service, $plan_repository ),
		);

		// Website types, categories and onboarding engine (v1.3.0).
		$website_type_repository    = new WebsiteTypeRepository();
		$this->website_type_service = new WebsiteTypeService( $website_type_repository, $this->capabilities, $this->logger );
		$this->onboarding_service   = new OnboardingService( new OnboardingRepository(), $website_type_repository, $this->capabilities, $this->logger );
		$this->builder_admin_pages  = array(
			'website_types' => new WebsiteTypesAdminPage( $this->website_type_service ),
			'onboarding'    => new OnboardingAdminPage( $this->onboarding_service, $this->website_type_service ),
		);

		// Independent customer database + authentication (v1.4.0).
		$this->customer_auth   = new CustomerAuthService( $this->logger );
		$this->customer_bridge = new WooCommerceBridge( $this->customer_auth, $this->logger );
		$this->customer_bridge->register_hooks();
		// Tenant login isolation (v1.17.7): a WP user from another
		// store is a guest on this storefront (network cookie).
		$tenant_login_guard = new TenantLoginGuard();
		$tenant_login_guard->register();
		// Separate Shopeyai Product Customizer plugin owns the builder
		// when active; Manager copy is fallback only (no duplicate UI).
		if ( ! defined( 'MPC_VERSION' ) ) {
			$product_customizer = new ProductCustomizer();
			$product_customizer->register();
		}
		$this->customer_rest   = new CustomerRestController( $this->customer_auth, $this->customer_bridge, $this->tenant );
		$this->customers_admin = new CustomersAdminPage( $this->customer_auth, $this->capabilities );
		// Store WooCommerce > Customers (v1.20.49): native wc-admin
		// Customers reads wp_users, so it can never show per-store
		// SaaS customers; replace it on stores with a page backed
		// by the current store's own customer tables.
		try {
			$store_customers_admin = new StoreCustomersAdminPage( $this->customer_auth, $this->customer_bridge );
			$store_customers_admin->register();
		} catch ( \Throwable $e ) {
			$this->logger->error( 'store_customers_admin', 'Register failed: ' . $e->getMessage() );
		}
		// Store Analytics (v1.20.50): native wc-admin Analytics /
		// Marketing / Payments routes do not load reliably on
		// stores; replace them with working pages (Bootstrap
		// analytics dashboard with Overview/Products/Revenue/
		// Orders/Variations/Categories/Coupons/Taxes/Downloads/
		// Stock/Settings tabs) and redirect the native URLs.
		try {
			$store_analytics_admin = new StoreAnalyticsAdminPage();
			$store_analytics_admin->register();
		} catch ( \Throwable $e ) {
			$this->logger->error( 'store_analytics_admin', 'Register failed: ' . $e->getMessage() );
		}
		// Store owner permissions (v1.20.56): Google Merchant worked
		// for the super admin but "not allowed" for the owner —
		// super admins bypass capability checks, so missing
		// manage_woocommerce etc. on the store administrator/
		// shop_manager roles or the owner user only breaks owners.
		// Self-healing repair on init (admin + REST) per store,
		// one-time sweep of all stores on super admin visit.
		try {
			$store_owner_permissions = new StoreOwnerPermissions();
			$store_owner_permissions->register();
		} catch ( \Throwable $e ) {
			$this->logger->error( 'store_owner_permissions', 'Register failed: ' . $e->getMessage() );
		}

		// Website provisioning engine (v1.5.0): idempotent generation
		// jobs, preview/publish, Websites admin, stores REST API.
		$this->provisioning = new WebsiteProvisioningService(
			new ProvisioningRepository(),
			$plan_repository,
			$this->entitlements,
			$website_type_repository,
			new OnboardingRepository(),
			$subscription_repository,
			$this->capabilities,
			$this->logger
		);
		$this->provisioning->register_hooks();
		// Delete Site = soft delete to Draft, backend kept,
		// restorable live (v1.20.99). Core permanent delete
		// page is intercepted on every store subsite.
		$soft_delete_site = new SoftDeleteSitePage( $this->provisioning );
		$soft_delete_site->register();
		$this->provisioning_rest = new ProvisioningRestController( $this->provisioning );
		// Automatic custom domain setup (v1.20.227): signed VPS
		// worker queue -> CyberPanel alias (apex+www) + Let's
		// Encrypt SSL -> Connected -> auto Publish Live. Settings
		// > Custom Domains shows worker status/secret.
		$custom_domain_automation = new CustomDomainAutomation( $this->provisioning, $this->security, $this->logger );
		$custom_domain_automation->register();
		$this->websites_admin    = new WebsitesAdminPage(
			$this->provisioning,
			$website_type_repository,
			$subscription_repository,
			$plan_repository,
			$this->capabilities
		);

		// Owner registration/login + Get Started page (v1.6.0).
		$this->owner_auth = new OwnerAuthService(
			$plan_repository,
			$this->plan_service,
			$this->subscription_service,
			$subscription_repository,
			$website_type_repository,
			$this->website_type_service,
			$this->provisioning,
			$this->logger
		);
		$this->owner_auth->set_stripe( $this->stripe_settings, $this->stripe_service );
		$this->owner_rest  = new OwnerRestController( $this->owner_auth );
		// Pay-now onboarding: generate the store when the Stripe
		// webhook (or manual activation) entitles the subscription.
		add_action( 'ecommerce_saas_manager_subscription_status_changed', array( $this->owner_auth, 'maybe_provision_pending_onboarding' ), 10, 3 );
		add_action( 'template_redirect', array( $this->owner_auth, 'maybe_handle_pay_now' ) );
		add_action( 'template_redirect', array( $this->owner_auth, 'maybe_handle_checkout_success' ), 9 );
		// Webhook alias: ?saas_stripe_webhook=1 (and legacy
		// ?esm_stripe_webhook=1) reach the same signature-
		// verified handler as POST /wp-json/saas/v1/webhooks/stripe,
		// so either URL configured in Stripe works.
		add_action( 'init', array( $this->stripe_webhook, 'maybe_handle_query_webhook' ), 1 );

		// Google (Gmail) sign-in (v1.20.0): owners on Get Started,
		// per-store customers on My Account. One network OAuth
		// client + callback; settings in Settings > Authentication.
		$google_settings   = new GoogleSettings( $this->security );
		$this->google_auth = new GoogleAuthService( $google_settings, $this->security, $this->owner_auth, $this->customer_auth, $this->logger );
		$this->google_auth->register();

		// Sitewide SMTP (Settings > Email & SMTP) + branded HTML
		// email notifications + activity/email Logs (v1.20.5).
		// phpmailer_init makes every wp_mail() on the network use
		// the SMTP settings, replacing the WP Mail SMTP plugin.
		$this->smtp_service     = new SmtpService( $this->security, $this->logger );
		$this->smtp_service->register();
		// General branded wrapper (logo header/body/footer) on
		// every outgoing email that is not already templated.
		EmailWrapper::register();
		$this->billing_notifier = new BillingNotifier(
			$subscription_repository,
			$plan_repository,
			$invoice_repository,
			new ProvisioningRepository(),
			$this->logger
		);
		$this->billing_notifier->register();
		$logs_admin = new LogsAdminPage( $this->billing_notifier );
		$logs_admin->register();
		add_action( 'admin_init', array( $logs_admin, 'handle_actions' ), 20 );

		$this->get_started = new GetStartedShortcode( $this->owner_auth, $this->google_auth );
		$this->get_started->register();

		// Owner dashboard (v1.11.0): [saas_owner_dashboard] on
		// /dashboard/ — own websites, subscription, usage, account.
		$this->owner_dashboard = new OwnerDashboardShortcode(
			$this->provisioning,
			$subscription_repository,
			$this->subscription_service,
			$plan_repository,
			$this->invoice_service,
			$this->security,
			$this->get_started
		);
		$this->owner_dashboard->set_stripe( $this->stripe_settings, $this->stripe_service );
		$this->owner_dashboard->register();

		// Store admin dashboard (v1.15.2): owners entering their
		// store wp-admin see only the WooCommerce Status widget;
		// all other widgets + Welcome panel removed. Main site
		// and super admins untouched.
		$this->store_dashboard_widgets = new StoreDashboardWidgets();
		$this->store_dashboard_widgets->register();

		// Store-admin Products > Import (v1.20.36): CSV link to the
		// inbuilt WooCommerce importer + per-store BigCommerce API
		// import (categories/products, duplicate SKU updates).
		// Since v1.20.37 this lives in the standalone Shopeyai
		// Product Import plugin; when that plugin is active it owns
		// the menu/pages, so the Manager copy stays off to avoid a
		// duplicate Products > Import menu.
		if ( ! defined( 'MPI_VERSION' ) && ! class_exists( 'MyEcommerceyProductImport\ProductImportAdminPage', false ) ) {
			$product_import = new ProductImportAdminPage( $this->security );
			$product_import->register();
		}

		// Native Network Admin lists (v1.18.1): Sites list gains
		// one Status / Plan column (store status, plan link and
		// subscription status stacked) + Owner column (plan
		// links to the subscription screen to update the plan) and
		// Users list gains Plan / Websites for owners. Native
		// Sites/Users menus stay; duplicate SaaS submenu entries
		// are hidden in AdminMenu.
		$network_list_columns = new NetworkListColumns();
		$network_list_columns->register();

		$email_templates_admin = new EmailTemplatesAdminPage();
		// Newsletter (v1.20.175) is the standalone Shopeyai
		// Newsletter network plugin (shopeyai-newsletter): it owns
		// platform/store settings, subscribers, join forms and
		// thank-you mail, reusing the same options/tables/hooks.
		// Contact Form (v1.20.176) is likewise the standalone
		// Shopeyai Contact Form network plugin
		// (shopeyai-contact-form): CRM Leads menu, lead storage,
		// owner + thank-you email, custom fields. Install +
		// Network Activate it BEFORE this Manager update.
		// Contact/register math stays here so those forms never
		// depend on either app.
		$math_challenge = new MathChallenge();
		$math_challenge->register();
		// Register guard (v1.20.87, policy v1.20.111): live user
		// stores register behind the math captcha popup; template
		// demo sites have registration disabled. Spam email/
		// username block on all register pages.
		$register_guard = new RegisterGuard();
		$register_guard->register();
		// Product compliance security flags (v1.20.224): restricted/
		// regulated detection on publish/import -> auto Draft + flag
		// + owner email/notice + appeal; Settings > Security Flags.
		$product_compliance = new ProductCompliance();
		$product_compliance->register();
		// Store fonts (v1.20.96): Appearance > Fonts opens a
		// settings form that applies to the store theme;
		// Appearance > Editor opens the Home page in the
		// Gutenberg page (block) editor.
		$font_settings = new FontSettings();
		$font_settings->register();
		// Store Apps (v1.20.172): Appearance > Apps under
		// Themes; network admin allows/hides each app and
		// sets free or monthly price (Settings > Apps tab);
		// paid apps subscribe by Stripe monthly Checkout.
		$store_apps = new StoreApps( $this->stripe_settings, new StripeClient( $this->stripe_settings, $this->logger ) );
		$store_apps->register();
		// Help & Support (v1.20.97): store contact form (info
		// left, form right) saves requests + emails support;
		// Network System Manager > Help Requests lists them
		// with status tabs, search and pagination.
		$help_requests = new HelpRequests();
		$help_requests->register();
		// Cloud Settings (v1.20.100): Network Admin Cloudflare R2
		// + CDN image URL; all admin/store image uploads auto-copy
		// to R2 and serve from the CDN URL.
		$cloud_storage = new CloudStorage( $this->security );
		$cloud_storage->register();
		// AI Integrations (v1.20.196): Settings > AI Integrations
		// (DeepSeek default, Gemini, Claude, OpenAI; keys encrypted).
		// AI is optional: chat onboarding is structured/keyword
		// driven and only calls the AI when a provider is enabled
		// with a key, with fallback on any error.
		$ai_integrations = new AiIntegrations( $this->security );
		$ai_integrations->register();
		// Sensitive settings email verification (v1.20.101): saving
		// or changing Stripe setup, REST API keys, or Webhooks asks
		// for a code
		// emailed to the owner (popup); each change re-verifies.
		$stripe_email_verification = new StripeEmailVerification();
		$stripe_email_verification->register();
		// Shop Manager invite (v1.20.102): store Users page gets
		// an Invite Shop Manager button; email adds them to
		// this store only as shop_manager + sign-in link email.
		$shop_manager_invite = new ShopManagerInvite();
		$shop_manager_invite->register();
		// Themes screens (v1.20.187): View Template button (live
		// demo, new tab) in the theme details modal + grid cards,
		// category filter and pagination above the grid — Network
		// Admin and store Appearance > Themes.
		$theme_demo_button = new ThemeDemoButton();
		$theme_demo_button->register();
		// GitHub auto-pull deploy (v1.20.247): hourly pull of
		// Manager (newer version only) + shopeyai-* child themes
		// from GitHub — live follows main, dev follows dev.
		// Main site only; kill switch SHOPEYAI_AUTO_PULL.
		$github_auto_pull = new GitHubAutoPull();
		$github_auto_pull->register();
		// Video Widget block (v1.20.250): generic Gutenberg block,
		// paste YouTube/Vimeo/MP4 link -> video shows, no API key.
		$video_widget_block = new VideoWidgetBlock();
		$video_widget_block->register();
		// Testimonial + Content Grid blocks (v1.20.251): generic
		// Gutenberg card-grid blocks, owner add/modify items.
		$testimonial_widget_block = new TestimonialWidgetBlock();
		$testimonial_widget_block->register();
		$review_cards_block = new ReviewCardsBlock();
		$review_cards_block->register();
		$content_grid_block = new ContentGridBlock();
		$content_grid_block->register();
		// Product Grid count (v1.20.252): honour productCount
		// above the blocks plugin's fixed 8 (e.g. grids set to
		// 12 show 12) by topping up the rendered grid.
		$product_grid_count = new ProductGridCount();
		$product_grid_count->register();
		// Category grid thumbnails + testimonial palette
		// (v1.20.253): category cards use each term's own
		// Woo thumbnail_id (product image only as fallback),
		// and the older testimonials block's blue label/avatars
		// are forced to the maroon/gold store palette.
		$category_grid_thumbnails = new CategoryGridThumbnails();
		$category_grid_thumbnails->register();
		// Storefront design fixes (v1.20.254, Arriba): View All
		// Posts bottom padding, testimonials as a separate
		// tinted band with distinct cards, and a category
		// filter dropdown beside Default sorting on Shop /
		// category archives. Ships from Manager because the
		// parent theme is not auto-pulled.
		$storefront_design_fixes = new StorefrontDesignFixes();
		$storefront_design_fixes->register();
		$demo_sites_admin = new DemoSitesAdminPage( $this->provisioning );
		add_action( 'admin_init', array( $demo_sites_admin, 'handle_actions' ), 20 );
		// Public catalog for the main site /templates/ page: all 16
		// bundled templates with preview image + demo store URL.
		add_filter( 'shopeyai_template_catalog', array( DemoSitesAdminPage::class, 'catalog' ) );
		$this->admin_menu = new AdminMenu( $this, $this->plans_admin, $this->billing_admin_pages, $this->builder_admin_pages, $this->customers_admin, $this->websites_admin, $email_templates_admin, $logs_admin, $demo_sites_admin, $help_requests, $cloud_storage );
		$this->rest       = new RestController( $this );

		// Color pattern enforcement for already-provisioned stores:
		// appends preset-variable + search/footer rules to the
		// storefront template CSS when the store chose a pattern
		// but its provisioning predates those rules (v1.14.1).
		add_filter( 'saas_storefront_template_css', array( $this, 'pattern_template_css' ) );

		add_action( 'network_admin_menu', array( $this->admin_menu, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this->admin_menu, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this->admin_menu, 'maybe_redirect_native_pages' ) );
		add_action( 'rest_api_init', array( $this->rest, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this->customer_rest, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this->provisioning_rest, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this->owner_rest, 'register_routes' ) );
		add_action( 'admin_init', array( $this, 'maybe_run_migrations' ) );
		// One-time per-store upgrade: publish sample demo products
		// provisioned as drafts before v1.17.1 so existing stores
		// (styletest/demotest) come alive logged-out on first visit
		// after update, no admin visit needed.
		add_action( 'init', array( $this, 'maybe_publish_sample_products' ), 20 );
		// One-time per-store upgrade (v1.17.2): sideload demo
		// photos as REAL featured images for sample products that
		// lack one. The Woo shop archive uses the block product
		// collection (woocommerce/product-image), which ignores
		// the classic woocommerce_product_get_image filter, so
		// shop/related/cart kept showing the grey placeholder
		// while homepage cards showed demo photos.
		add_action( 'init', array( $this, 'maybe_sideload_sample_product_images' ), 21 );
		// One-time per-store upgrade: sample sports/fashion products
		// become real variable products (color/size variations with
		// stock + images) for the swatch / Size & Quantity pattern.
		add_action( 'init', array( $this, 'maybe_upgrade_sample_variable_products' ), 23 );
		// One-time per-store upgrade (v1.20.11): standard default
		// Shipping/Return/Refund/Terms/Privacy policy content for
		// existing stores — missing pages created published,
		// placeholder pages replaced, owner content untouched.
		add_action( 'init', array( PolicyPages::class, 'maybe_upgrade_existing_store' ), 22 );
		// After migrations/seeding (priority 10), before any output.
		add_action( 'admin_init', array( $this->plans_admin, 'handle_actions' ), 20 );
		foreach ( $this->billing_admin_pages as $billing_page ) {
			add_action( 'admin_init', array( $billing_page, 'handle_actions' ), 20 );
		}
		foreach ( $this->builder_admin_pages as $builder_page ) {
			add_action( 'admin_init', array( $builder_page, 'handle_actions' ), 20 );
		}
		add_action( 'admin_init', array( $this->customers_admin, 'handle_actions' ), 20 );
		add_action( 'admin_init', array( $this->websites_admin, 'handle_actions' ), 20 );
		add_action( 'admin_init', array( $email_templates_admin, 'handle_actions' ), 20 );

		// Daily subscription lifecycle transitions (trial/period/grace
		// expiry). Scheduled once on the main site only so subsites do
		// not duplicate the job.
		add_action( 'ecommerce_saas_manager_daily_billing', array( $this, 'run_daily_billing' ) );
		if ( is_main_site() && ! wp_next_scheduled( 'ecommerce_saas_manager_daily_billing' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ecommerce_saas_manager_daily_billing' );
		}
		add_action( 'ecommerce_saas_manager_stripe_reconcile', array( $this, 'run_stripe_reconcile' ) );
		if ( is_main_site() && ! wp_next_scheduled( 'ecommerce_saas_manager_stripe_reconcile' ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', 'ecommerce_saas_manager_stripe_reconcile' );
		}
		add_action( 'template_redirect', array( $this, 'maybe_reconcile_on_dashboard' ), 8 );
		add_action( 'admin_init', array( $this, 'maybe_reconcile_on_admin' ), 25 );
	}

	/**
	 * Regenerate color-pattern enforcement CSS for a store.
	 *
	 * ROOT CAUSE of the StyleWear frontend bug (styletest, Dec 2026):
	 * provisioning appends enforcement CSS to the
	 * saas_storefront_template_css option behind the marker comment
	 * below, and this filter used to return the option unchanged
	 * whenever the marker was present. When the default pattern
	 * palette changed (ocean-blue primary #0866f5 / accent #ef233c
	 * became navy #102e63 / yellow #ffc61a in v1.16.1) and new
	 * hero accent/CTA rules were added, existing stores kept
	 * serving the STALE stored CSS on the frontend: preset vars
	 * redefined to the old blue/red, and
	 * "body.saas-template-* .saas-button{background:#0866f5!important}"
	 * out-specifying the block stylesheet's
	 * ".saas-hero-banner--stylewear .saas-hero-banner__button"
	 * yellow rule. The editor canvas never loads this option, so
	 * it correctly showed yellow from theme.json — frontend only.
	 *
	 * Fix: never trust the stored enforcement block. Strip
	 * everything from the marker to the end of the option
	 * (provisioning and this filter both append enforcement last,
	 * so template package CSS before the marker is preserved)
	 * and append enforcement regenerated from the CURRENT
	 * ColorPatterns palette + rules on every request. Palette or
	 * rule changes therefore reach existing stores automatically
	 * on plugin update — no re-provisioning, no option migration.
	 * The per-site Global Styles post may still hold the old
	 * palette, but the regenerated vars are redefined with
	 * !important on the body scope and the hero CTA/accent get
	 * explicit !important rules, so they win regardless.
	 *
	 * Pattern slug resolution: per-site option written at
	 * provisioning, then the slug recorded in the stored marker,
	 * then backfill from the store record's onboarding answers
	 * (cached in the option, 'none' when no pattern was chosen).
	 * Main site is returned unchanged; a stale enforcement block
	 * is stripped even when no pattern resolves.
	 *
	 * @param string $css Template CSS from the storefront theme.
	 * @return string CSS with fresh pattern enforcement appended.
	 */
	public function pattern_template_css( $css ) {
		try {
			return $this->pattern_template_css_inner( $css );
		} catch ( \Throwable $e ) {
			// Never let pattern CSS generation fatal a store page:
			// fall back to the unmodified template CSS.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Degrade, never break storefront.
			error_log( 'SaaS pattern_template_css failed: ' . $e->getMessage() );
			return is_string( $css ) ? $css : '';
		}
	}

	/**
	 * @param string $css Template CSS from the storefront theme.
	 * @return string CSS with fresh pattern enforcement appended.
	 */
	private function pattern_template_css_inner( $css ) {
		$css = is_string( $css ) ? $css : '';
		if ( is_main_site() ) {
			return $css;
		}

		// Strip any previously stored enforcement block and remember
		// the pattern slug + body scope it recorded, as fallbacks.
		$marker_pattern = '';
		$marker_scope   = '';
		$marker_pos     = strpos( $css, '/* Color pattern vars:' );
		if ( false !== $marker_pos ) {
			$stored = substr( $css, $marker_pos );
			if ( preg_match( '#/\* Color pattern vars:\s*([a-z0-9_-]+)#', $stored, $m ) ) {
				$marker_pattern = sanitize_key( $m[1] );
			}
			if ( preg_match( '/(body\.saas-template-[a-z0-9_-]+)/', $stored, $m ) ) {
				$marker_scope = $m[1];
			}
			$css = rtrim( substr( $css, 0, $marker_pos ) );
		}

		$pattern = sanitize_key( (string) get_option( 'ecommerce_saas_manager_color_pattern', '' ) );
		if ( ! ColorPatterns::exists( $pattern ) && ColorPatterns::exists( $marker_pattern ) ) {
			$pattern = $marker_pattern;
			update_option( 'ecommerce_saas_manager_color_pattern', $pattern );
		}
		if ( '' === $pattern ) {
			$pattern = 'none';
			$store   = ( new ProvisioningRepository() )->get_store_by_blog_id( get_current_blog_id() );
			if ( $store && ! empty( $store->metadata_json ) ) {
				$metadata = json_decode( (string) $store->metadata_json, true );
				$answer   = isset( $metadata['answers']['color_pattern'] ) ? sanitize_key( (string) $metadata['answers']['color_pattern'] ) : '';
				if ( ColorPatterns::exists( $answer ) || ColorPatterns::is_custom( $answer ) ) {
					$pattern = $answer;
				}
			}
			update_option( 'ecommerce_saas_manager_color_pattern', $pattern );
		}
		$demo_template = sanitize_title( (string) get_option( 'saas_demo_template', '' ) );
		$template_id   = sanitize_html_class( (string) get_option( 'saas_storefront_template_id', '' ) );
		if ( '' === $template_id && '' !== $demo_template ) {
			$template_id = sanitize_html_class( $demo_template );
		}
		// Template demos always wear their own template palette, and
		// stores with no chosen color pattern fall back to it too:
		// preset vars alone resolved to theme.json navy/blue, so
		// every demo looked the same (user audit 2026-12-15).
		if ( '' !== $demo_template || ( ! ColorPatterns::exists( $pattern ) && ! ColorPatterns::is_custom( $pattern ) ) ) {
			$slug = '' !== $demo_template ? $demo_template : $template_id;
			$hex  = '' !== $slug ? TemplatePackage::palette_hex( $slug ) : array();
			if ( ! $hex ) {
				return $css;
			}
			$scope       = '' !== $template_id ? 'body.saas-template-' . $template_id : 'body';
			$enforcement = ColorPatterns::enforcement_css( $hex, $scope );
			if ( '' === $enforcement ) {
				return $css;
			}
			return trim( $css . "\n/* Color pattern vars: template-" . $slug . " */\n" . $enforcement );
		}

		if ( '' !== $template_id ) {
			$scope = 'body.saas-template-' . $template_id;
		} elseif ( '' !== $marker_scope ) {
			$scope = $marker_scope;
		} else {
			$scope = 'body';
		}
		$custom_colors = get_option( 'ecommerce_saas_manager_custom_colors', array() );
		if ( ColorPatterns::is_custom( $pattern ) && ( empty( $custom_colors['primary'] ) || empty( $custom_colors['secondary'] ) ) ) {
			$store = ( new ProvisioningRepository() )->get_store_by_blog_id( get_current_blog_id() );
			if ( $store && ! empty( $store->metadata_json ) ) {
				$metadata = json_decode( (string) $store->metadata_json, true );
				$custom_colors = array(
					'primary' => isset( $metadata['answers']['primary_color'] ) ? $metadata['answers']['primary_color'] : '',
					'secondary' => isset( $metadata['answers']['secondary_color'] ) ? $metadata['answers']['secondary_color'] : '',
				);
			}
		}
		$pattern_hex = ColorPatterns::is_custom( $pattern )
			? ColorPatterns::custom_palette_hex( isset( $custom_colors['primary'] ) ? $custom_colors['primary'] : '', isset( $custom_colors['secondary'] ) ? $custom_colors['secondary'] : '' )
			: ColorPatterns::palette_hex( $pattern );
		$enforcement = ColorPatterns::enforcement_css( $pattern_hex, $scope );
		if ( '' === $enforcement ) {
			return $css;
		}

		return trim( $css . "\n/* Color pattern vars: " . $pattern . " */\n" . $enforcement );
	}

	/**
	 * One-time upgrade (v1.17.1): sample products used to be
	 * provisioned draft+hidden, so homepage product/category
	 * sections and the shop archive were empty for logged-out
	 * visitors. Publish sample-marked products once per store
	 * (guarded by option flag; only _saas_sample_product meta,
	 * owner products untouched; remove-samples still works).
	 * Also records remote demo thumbnails for sample blog posts
	 * whose image sideload failed (extension-less Unsplash URLs).
	 */
	public function maybe_publish_sample_products() {
		try {
			if ( is_main_site() || get_option( 'ecommerce_saas_manager_sample_publish_v1' ) ) {
				return;
			}
			// Set the flag first: never loop on a partial failure.
			update_option( 'ecommerce_saas_manager_sample_publish_v1', 1 );
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'draft', 'private', 'pending' ),
					'posts_per_page' => 200,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time upgrade, sample meta only.
						array(
							'key'   => '_saas_sample_product',
							'value' => 'yes',
						),
					),
				)
			);
			$index = 0;
			foreach ( (array) $ids as $product_id ) {
				if ( function_exists( 'wc_get_product' ) ) {
					$product = wc_get_product( $product_id );
					if ( $product ) {
						$product->set_status( 'publish' );
						$product->set_catalog_visibility( 'visible' );
						if ( ! $product->get_sale_price() && (float) $product->get_regular_price() > 0 && 0 === ( $index % 3 ) ) {
							$product->set_sale_price( (string) round( (float) $product->get_regular_price() * 0.8, 2 ) );
						}
						$product->save();
					}
				} else {
					wp_update_post(
						array(
							'ID'          => (int) $product_id,
							'post_status' => 'publish',
						)
					);
				}
				$index++;
			}
			// Sample blog posts without a featured image: record the
			// remote demo thumbnail the blocks plugin renders.
			$blog_demo = array(
				'new-season-styles-you-will-love' => 'https://images.unsplash.com/photo-1445205170230-053b83016050?w=800&q=80&auto=format&fit=crop',
				'how-to-choose-the-perfect-gift'  => 'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?w=800&q=80&auto=format&fit=crop',
				'behind-the-store-quality-first'  => 'https://images.unsplash.com/photo-1523381210434-271e8be1f52b?w=800&q=80&auto=format&fit=crop',
			);
			foreach ( $blog_demo as $slug => $url ) {
				$post = get_page_by_path( $slug, OBJECT, 'post' );
				if ( $post && ! has_post_thumbnail( $post->ID ) && ! get_post_meta( $post->ID, '_saas_demo_image_url', true ) ) {
					update_post_meta( $post->ID, '_saas_demo_image_url', esc_url_raw( $url ) );
				}
			}
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Degrade, never break storefront.
			error_log( 'SaaS sample publish upgrade failed: ' . $e->getMessage() );
		}
	}


	/**
	 * One-time upgrade: convert sample-marked sports/fashion demo
	 * products to variable products with color/size variations
	 * (stock, price, color image per variation) matching the bundled
	 * dataset. Sample meta only; owner products untouched.
	 */
	public function maybe_upgrade_sample_variable_products() {
		try {
			if ( is_main_site() || get_option( 'ecommerce_saas_manager_sample_variations_v1' ) || ! function_exists( 'wc_get_product' ) ) {
				return;
			}
			update_option( 'ecommerce_saas_manager_sample_variations_v1', 1 );
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
					'posts_per_page' => 200,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time upgrade, sample meta only.
						array(
							'key'   => '_saas_sample_product',
							'value' => 'yes',
						),
					),
				)
			);
			$datasets = array();
			foreach ( (array) $ids as $product_id ) {
				$product = wc_get_product( $product_id );
				if ( ! $product || ! $product->get_sku() ) {
					continue;
				}
				$dataset_id = sanitize_key( (string) get_post_meta( $product_id, '_saas_sample_dataset', true ) );
				if ( ! $dataset_id ) {
					continue;
				}
				if ( ! isset( $datasets[ $dataset_id ] ) ) {
					$dataset = TemplatePackage::dataset( $dataset_id );
					$map     = array();
					foreach ( isset( $dataset['products'] ) && is_array( $dataset['products'] ) ? $dataset['products'] : array() as $item ) {
						if ( ! empty( $item['sku'] ) ) {
							$map[ (string) $item['sku'] ] = $item;
						}
					}
					$datasets[ $dataset_id ] = $map;
				}
				$item = isset( $datasets[ $dataset_id ][ $product->get_sku() ] ) ? $datasets[ $dataset_id ][ $product->get_sku() ] : null;
				if ( $item && SampleVariations::is_variable_item( $item ) ) {
					SampleVariations::ensure_variable_product( (int) $product_id, $item );
				}
			}
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Degrade, never break storefront.
			error_log( 'SaaS sample variations upgrade failed: ' . $e->getMessage() );
		}
	}

	/**
	 * One-time upgrade (v1.17.2): give sample-marked products a
	 * real featured image by sideloading their demo photo
	 * (_saas_demo_image_url meta, else slug/category Unsplash
	 * map). A featured image is the only thing every surface
	 * honors — block product collection on /shop/, related
	 * products, cart, admin — unlike render filters. Owner
	 * featured images are never overwritten (only products with
	 * no thumbnail are touched, sample meta only). Batched and
	 * time-boxed per request; the flag is set only when no
	 * eligible product remains, failed downloads retry on a
	 * later visit up to 3 attempts per product.
	 */
	public function maybe_sideload_sample_product_images() {
		try {
			if ( is_main_site() || get_option( 'ecommerce_saas_manager_sample_images_v1' ) ) {
				return;
			}
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time upgrade, sample meta only.
						'relation' => 'AND',
						array(
							'key'   => '_saas_sample_product',
							'value' => 'yes',
						),
						array(
							'key'     => '_thumbnail_id',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
			$pending = array();
			foreach ( (array) $ids as $product_id ) {
				if ( (int) get_post_meta( $product_id, '_saas_demo_image_attempts', true ) < 3 ) {
					$pending[] = (int) $product_id;
				}
			}
			if ( ! $pending ) {
				update_option( 'ecommerce_saas_manager_sample_images_v1', 1 );
				return;
			}
			$started   = time();
			$processed = 0;
			foreach ( $pending as $product_id ) {
				// Time-box: ~16 sample products normally finish in
				// one visit; anything left continues next request.
				if ( $processed >= 20 || ( $processed > 0 && time() - $started >= 25 ) ) {
					return;
				}
				$processed++;
				if ( has_post_thumbnail( $product_id ) ) {
					continue;
				}
				$url = $this->sample_product_demo_image_url( $product_id );
				if ( '' === $url ) {
					update_post_meta( $product_id, '_saas_demo_image_attempts', 3 );
					continue;
				}
				if ( ! get_post_meta( $product_id, '_saas_demo_image_url', true ) ) {
					update_post_meta( $product_id, '_saas_demo_image_url', esc_url_raw( $url ) );
				}
				$attachment_id = $this->sideload_sample_demo_image( $url, get_the_title( $product_id ), $product_id );
				if ( $attachment_id ) {
					set_post_thumbnail( $product_id, $attachment_id );
				} else {
					update_post_meta( $product_id, '_saas_demo_image_attempts', (int) get_post_meta( $product_id, '_saas_demo_image_attempts', true ) + 1 );
				}
			}
			// All eligible products handled this request; flag done
			// unless some still lack a thumbnail and may retry.
			foreach ( $pending as $product_id ) {
				if ( ! has_post_thumbnail( $product_id ) && (int) get_post_meta( $product_id, '_saas_demo_image_attempts', true ) < 3 ) {
					return;
				}
			}
			update_option( 'ecommerce_saas_manager_sample_images_v1', 1 );
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Degrade, never break storefront.
			error_log( 'SaaS sample image upgrade failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Demo photo URL for a sample product: recorded meta first,
	 * then product slug map, then category photo, then generic
	 * retail photo. Free-license Unsplash only; mirrors the
	 * blocks plugin map so shop and homepage show the same photo.
	 *
	 * @param int $product_id Product post ID.
	 * @return string
	 */
	private function sample_product_demo_image_url( $product_id ) {
		$remote = (string) get_post_meta( $product_id, '_saas_demo_image_url', true );
		$remote = html_entity_decode( $remote, ENT_QUOTES, 'UTF-8' );
		if ( 0 === strpos( $remote, 'http' ) ) {
			return esc_url_raw( $remote );
		}
		$map = array(
			'wireless-headphones' => 'photo-1505740420928-5e560c06d30e',
			'bluetooth-speaker' => 'photo-1608043152269-423dbba4e7e1',
			'usb-c-charging-cable' => 'photo-1583863788434-e58a36330cf0',
			'smart-watch' => 'photo-1523275335684-37898b6baf30',
			'stainless-steel-water-bottle' => 'photo-1602143407151-7111542de6e8',
			'non-stick-frying-pan' => 'photo-1585515320310-259814833e62',
			'led-desk-lamp' => 'photo-1507473885765-e6ed057f782c',
			'ceramic-coffee-mug-set' => 'photo-1514228742587-6b1558fcca3d',
			'ceramic-mug' => 'photo-1514228742587-6b1558fcca3d',
			'moisturizing-face-cream' => 'photo-1620916566398-39f1143ab7be',
			'face-cream' => 'photo-1620916566398-39f1143ab7be',
			'organic-shampoo' => 'photo-1556228720-195a672e8a03',
			'shampoo' => 'photo-1556228720-195a672e8a03',
			'yoga-mat' => 'photo-1601925260368-ae2f83cf8b7f',
			'resistance-bands-set' => 'photo-1598289431512-b97b0917affc',
			'building-blocks-set' => 'photo-1587654780291-39c9404d746b',
			'plush-teddy-bear' => 'photo-1559454403-b8fb88521f11',
			'notebook-3-pack' => 'photo-1531346878377-a5be20888e57',
			'gel-pens-12-pack' => 'photo-1586075010923-2dd4570fb338',
			'classic-t-shirt' => 'photo-1523381210434-271e8be1f52b',
			'casual-shirt' => 'photo-1488161628813-04466f872be2',
			'denim-jeans' => 'photo-1542272604-787c3835535d',
			'summer-dress' => 'photo-1490481651871-ab68de25d43d',
			'women-blouse' => 'photo-1487412720507-e7ab37603c6f',
			'kids-hoodie' => 'photo-1519238263530-99bdd11df2ea',
			'kids-t-shirt' => 'photo-1519238263530-99bdd11df2ea',
			'sneakers' => 'photo-1549298916-b41d501d3772',
			'running-shoes' => 'photo-1549298916-b41d501d3772',
			'handbag' => 'photo-1584917865442-de89df76afd3',
			'sunglasses' => 'photo-1511499767150-a48a237f0083',
			'leather-belt' => 'photo-1624222247344-550fb60583dc',
			'wool-scarf' => 'photo-1520903920243-00d872a2d1c9',
			'summer-shorts' => 'photo-1591195853828-11db59a44f6b',
			'evening-gown' => 'photo-1490481651871-ab68de25d43d',
			'kids-sneakers' => 'photo-1514989940723-e8e51635b782',
			'denim-jacket' => 'photo-1551537482-f2075a1d41f2',
		);
		$slug = sanitize_title( (string) get_post_field( 'post_name', $product_id ) );
		if ( ! isset( $map[ $slug ] ) ) {
			$slug = sanitize_title( (string) get_the_title( $product_id ) );
		}
		if ( isset( $map[ $slug ] ) ) {
			return 'https://images.unsplash.com/' . $map[ $slug ] . '?w=800&q=80&auto=format&fit=crop';
		}
		$categories = array(
			'beauty' => 'photo-1596462502278-27bfdc403348',
			'electronics' => 'photo-1550009158-9ebf69173e03',
			'home-and-kitchen' => 'photo-1556911220-bff31c812dba',
			'home-kitchen' => 'photo-1556911220-bff31c812dba',
			'office' => 'photo-1497366216548-37526070297c',
			'sports' => 'photo-1517836357463-d25dfeac3438',
			'toys' => 'photo-1587654780291-39c9404d746b',
			'men' => 'photo-1488161628813-04466f872be2',
			'women' => 'photo-1487412720507-e7ab37603c6f',
			'kids' => 'photo-1519238263530-99bdd11df2ea',
			'shoes' => 'photo-1549298916-b41d501d3772',
			'accessories' => 'photo-1511499767150-a48a237f0083',
			'home-and-living' => 'photo-1586023492125-27b2c045efd7',
			'home' => 'photo-1586023492125-27b2c045efd7',
			'grocery' => 'photo-1542838132-92c53300491e',
			'food' => 'photo-1504674900247-0877df9cc836',
		);
		$terms = get_the_terms( $product_id, 'product_cat' );
		if ( $terms && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( isset( $categories[ $term->slug ] ) ) {
					return 'https://images.unsplash.com/' . $categories[ $term->slug ] . '?w=800&q=80&auto=format&fit=crop';
				}
			}
		}
		return 'https://images.unsplash.com/photo-1472851294608-062f824d29cc?w=800&q=80&auto=format&fit=crop';
	}

	/**
	 * Sideload a demo photo into the media library (extension-less
	 * Unsplash URLs need downloaded bytes + a .jpg name, same as
	 * provisioning). Reuses an earlier sideload of the same URL.
	 * Returns attachment ID or 0, never fatal.
	 *
	 * @param string $url Remote image URL.
	 * @param string $title Attachment title.
	 * @param int    $parent_id Product post ID.
	 * @return int
	 */
	private function sideload_sample_demo_image( $url, $title, $parent_id ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url || 0 !== strpos( $url, 'http' ) ) {
			return 0;
		}
		$existing = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time upgrade dedupe.
					array(
						'key'   => '_saas_demo_source_url',
						'value' => $url,
					),
				),
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 0;
		}
		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return 0;
		}
		$tmp = wp_tempnam( 'saas-demo' );
		if ( ! $tmp || false === file_put_contents( $tmp, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temp file for sideload.
			return 0;
		}
		$name          = sanitize_title( (string) $title );
		$file_array    = array(
			'name'     => ( '' !== $name ? $name : 'demo-image' ) . '.jpg',
			'tmp_name' => $tmp,
		);
		$attachment_id = media_handle_sideload( $file_array, (int) $parent_id, sanitize_text_field( (string) $title ) );
		if ( is_wp_error( $attachment_id ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Temp cleanup.
			return 0;
		}
		update_post_meta( (int) $attachment_id, '_saas_demo_source_url', $url );
		return (int) $attachment_id;
	}

	/**
	 * Daily billing cron: process due subscription transitions and
	 * overdue invoices. Data is always preserved (spec section 13).
	 */
	public function run_stripe_reconcile() {
		if ( $this->stripe_service ) {
			$this->stripe_service->reconcile_pending_subscriptions( 0, 50 );
		}
	}

	/** Throttled reconcile when owner opens dashboard. */
	public function maybe_reconcile_on_dashboard() {
		if ( ! is_main_site() || ! is_user_logged_in() || is_super_admin() || ! $this->stripe_service ) { return; }
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path only.
		if ( false === strpos( $path, '/dashboard' ) ) { return; }
		$key = 'esm_stripe_reconcile_owner_' . get_current_user_id();
		if ( get_site_transient( $key ) ) { return; }
		set_site_transient( $key, 1, 5 * MINUTE_IN_SECONDS );
		$this->stripe_service->reconcile_pending_subscriptions( get_current_user_id(), 20 );
	}

	/** Throttled reconcile on SaaS network-admin pages. */
	public function maybe_reconcile_on_admin() {
		if ( ! is_network_admin() || ! current_user_can( 'manage_network' ) || ! $this->stripe_service ) { return; }
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		if ( 0 !== strpos( $page, 'saas-' ) && 0 !== strpos( $page, 'ecommerce-saas' ) ) { return; }
		if ( get_site_transient( 'esm_stripe_reconcile_admin' ) ) { return; }
		set_site_transient( 'esm_stripe_reconcile_admin', 1, 5 * MINUTE_IN_SECONDS );
		$this->stripe_service->reconcile_pending_subscriptions( 0, 50 );
	}

	public function run_daily_billing() {
		if ( $this->subscription_service ) {
			$this->subscription_service->process_due_transitions();
		}
		// Trial/plan finishing reminders + expiry catch-up emails,
		// then auto-delete logs older than 30 days (v1.20.5).
		if ( $this->billing_notifier ) {
			$this->billing_notifier->run_daily_checks();
		}
		LogsAdminPage::prune_old_logs();
	}

	/**
	 * Run pending migrations for network admins. Safe to call on every
	 * admin request: the migrator no-ops when nothing is pending.
	 */
	public function maybe_run_migrations() {
		if ( ! is_multisite() || ! current_user_can( 'manage_network' ) ) {
			return;
		}
		$this->migrator->run();

		// Seed the feature catalog + default plans once (idempotent).
		$this->plan_service->seed_defaults();

		// Seed website types/categories/templates, then onboarding
		// questions (order matters: questions scope to types).
		$this->website_type_service->seed_defaults();
		$this->onboarding_service->seed_defaults();
	}

	/**
	 * Get the logger service.
	 *
	 * @return Logger
	 */
	public function logger() {
		return $this->logger;
	}

	/**
	 * Get the migrator service.
	 *
	 * @return Migrator
	 */
	public function migrator() {
		return $this->migrator;
	}

	/**
	 * Get the tenant context service.
	 *
	 * @return TenantContext
	 */
	public function tenant() {
		return $this->tenant;
	}

	/**
	 * Get the capabilities service.
	 *
	 * @return Capabilities
	 */
	public function capabilities() {
		return $this->capabilities;
	}

	/**
	 * Get the security service.
	 *
	 * @return Security
	 */
	public function security() {
		return $this->security;
	}

	/**
	 * Get the plan service (Phase 2).
	 *
	 * @return PlanService
	 */
	public function plans() {
		return $this->plan_service;
	}

	/**
	 * Get the feature/limit entitlement engine (Phase 2).
	 *
	 * @return FeatureLimitEngine
	 */
	public function entitlements() {
		return $this->entitlements;
	}

	/**
	 * Get the subscription service (Phase 3).
	 *
	 * @return SubscriptionService
	 */
	public function subscriptions() {
		return $this->subscription_service;
	}

	/**
	 * Get the payment service (Phase 3).
	 *
	 * @return PaymentService
	 */
	public function payments() {
		return $this->payment_service;
	}

	/**
	 * Get the invoice service (Phase 3).
	 *
	 * @return InvoiceService
	 */
	public function invoices() {
		return $this->invoice_service;
	}

	/**
	 * Get the coupon service (Phase 3).
	 *
	 * @return CouponService
	 */
	public function coupons() {
		return $this->coupon_service;
	}

	/**
	 * Get the Stripe settings store (Phase 3).
	 *
	 * @return StripeSettings
	 */
	public function stripe_settings() {
		return $this->stripe_settings;
	}

	/**
	 * Get the Stripe service (Phase 3).
	 *
	 * @return StripeService
	 */
	public function stripe() {
		return $this->stripe_service;
	}

	/**
	 * Get the website type service (v1.3.0).
	 *
	 * @return WebsiteTypeService
	 */
	public function website_types() {
		return $this->website_type_service;
	}

	/**
	 * Get the onboarding service (v1.3.0).
	 *
	 * @return OnboardingService
	 */
	public function onboarding() {
		return $this->onboarding_service;
	}

	/**
	 * Get the Stripe webhook controller (Phase 3).
	 *
	 * @return StripeWebhookController
	 */
	public function stripe_webhook() {
		return $this->stripe_webhook;
	}

	/**
	 * Get the customer auth service (v1.4.0).
	 *
	 * @return CustomerAuthService
	 */
	public function customers() {
		return $this->customer_auth;
	}

	/**
	 * Get the WooCommerce customer bridge (v1.4.0).
	 *
	 * @return WooCommerceBridge
	 */
	public function customer_bridge() {
		return $this->customer_bridge;
	}

	/**
	 * Get the website provisioning service (v1.5.0).
	 *
	 * @return WebsiteProvisioningService
	 */
	public function provisioning() {
		return $this->provisioning;
	}

	/**
	 * Get the Websites admin page (v1.5.0).
	 *
	 * @return WebsitesAdminPage
	 */
	public function websites() {
		return $this->websites_admin;
	}

	/**
	 * Get the owner auth service (v1.6.0).
	 *
	 * @return OwnerAuthService
	 */
	public function owner_auth() {
		return $this->owner_auth;
	}
}
