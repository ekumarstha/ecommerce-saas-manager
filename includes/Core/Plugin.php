<?php
/**
 * Plugin bootstrap: singleton that wires the core services together.
 *
 * @package EcommerceSaasManager\Core
 */

namespace EcommerceSaasManager\Core;

use EcommerceSaasManager\Database\Migrator;
use EcommerceSaasManager\Modules\Coupons\CouponRepository;
use EcommerceSaasManager\Modules\Coupons\CouponService;
use EcommerceSaasManager\Modules\Coupons\CouponsAdminPage;
use EcommerceSaasManager\Modules\Customers\CustomerAuthService;
use EcommerceSaasManager\Modules\Customers\CustomerRestController;
use EcommerceSaasManager\Modules\Customers\CustomersAdminPage;
use EcommerceSaasManager\Modules\Customers\WooCommerceBridge;
use EcommerceSaasManager\Modules\Dashboard\OwnerDashboardShortcode;
use EcommerceSaasManager\Modules\Dashboard\StoreDashboardWidgets;
use EcommerceSaasManager\Modules\Design\ColorPatterns;
use EcommerceSaasManager\Modules\Features\FeatureLimitEngine;
use EcommerceSaasManager\Modules\Invoices\InvoiceRepository;
use EcommerceSaasManager\Modules\Invoices\InvoiceService;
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
use EcommerceSaasManager\Modules\Payments\Stripe\StripeService;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeSettings;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeWebhookController;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Plans\PlansAdminPage;
use EcommerceSaasManager\Modules\Plans\PlanService;
use EcommerceSaasManager\Modules\Provisioning\ProvisioningRepository;
use EcommerceSaasManager\Modules\Provisioning\ProvisioningRestController;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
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
	 * Owner dashboard shortcode (v1.11.0).
	 *
	 * @var OwnerDashboardShortcode
	 */
	private $owner_dashboard;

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

		$this->billing_admin_pages = array(
			'subscriptions' => new SubscriptionsAdminPage( $this->subscription_service, $plan_repository, $this->stripe_service ),
			'payments'      => new PaymentsAdminPage( $this->payment_service, $this->stripe_settings ),
			'invoices'      => new InvoicesAdminPage( $this->invoice_service, $this->subscription_service ),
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
		$this->customer_rest   = new CustomerRestController( $this->customer_auth, $this->customer_bridge, $this->tenant );
		$this->customers_admin = new CustomersAdminPage( $this->customer_auth, $this->capabilities );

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
		$this->provisioning_rest = new ProvisioningRestController( $this->provisioning );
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
		$this->owner_rest  = new OwnerRestController( $this->owner_auth );
		$this->get_started = new GetStartedShortcode();
		$this->get_started->register();

		// Owner dashboard (v1.11.0): [saas_owner_dashboard] on
		// /dashboard/ — own websites, subscription, usage, account.
		$this->owner_dashboard = new OwnerDashboardShortcode(
			$this->provisioning,
			$subscription_repository,
			$this->subscription_service,
			$plan_repository,
			$this->invoice_service,
			$this->security
		);
		$this->owner_dashboard->register();

		// Store admin dashboard (v1.15.2): owners entering their
		// store wp-admin see only the WooCommerce Status widget;
		// all other widgets + Welcome panel removed. Main site
		// and super admins untouched.
		$this->store_dashboard_widgets = new StoreDashboardWidgets();
		$this->store_dashboard_widgets->register();

		$this->admin_menu = new AdminMenu( $this, $this->plans_admin, $this->billing_admin_pages, $this->builder_admin_pages, $this->customers_admin, $this->websites_admin );
		$this->rest       = new RestController( $this );

		// Color pattern enforcement for already-provisioned stores:
		// appends preset-variable + search/footer rules to the
		// storefront template CSS when the store chose a pattern
		// but its provisioning predates those rules (v1.14.1).
		add_filter( 'saas_storefront_template_css', array( $this, 'pattern_template_css' ) );

		add_action( 'network_admin_menu', array( $this->admin_menu, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this->admin_menu, 'enqueue_assets' ) );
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

		// Daily subscription lifecycle transitions (trial/period/grace
		// expiry). Scheduled once on the main site only so subsites do
		// not duplicate the job.
		add_action( 'ecommerce_saas_manager_daily_billing', array( $this, 'run_daily_billing' ) );
		if ( is_main_site() && ! wp_next_scheduled( 'ecommerce_saas_manager_daily_billing' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ecommerce_saas_manager_daily_billing' );
		}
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
				if ( ColorPatterns::exists( $answer ) ) {
					$pattern = $answer;
				}
			}
			update_option( 'ecommerce_saas_manager_color_pattern', $pattern );
		}
		if ( ! ColorPatterns::exists( $pattern ) ) {
			return $css;
		}

		$template_id = sanitize_html_class( (string) get_option( 'saas_storefront_template_id', '' ) );
		if ( '' !== $template_id ) {
			$scope = 'body.saas-template-' . $template_id;
		} elseif ( '' !== $marker_scope ) {
			$scope = $marker_scope;
		} else {
			$scope = 'body';
		}
		$enforcement = ColorPatterns::enforcement_css( ColorPatterns::palette_hex( $pattern ), $scope );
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
	 * Daily billing cron: process due subscription transitions and
	 * overdue invoices. Data is always preserved (spec section 13).
	 */
	public function run_daily_billing() {
		if ( $this->subscription_service ) {
			$this->subscription_service->process_due_transitions();
		}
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
