<?php
/**
 * Website provisioning engine (builder spec sections 04, 09-16,
 * 36-45, 49, 56, 58; first spec sections 06 and 21).
 *
 * One store = one multisite site. Provisioning runs as a persisted
 * job of discrete idempotent steps with progress, locking, retry and
 * resume: completed steps are skipped on re-run and every step
 * checks before creating, so failures never duplicate websites,
 * pages, categories or products.
 *
 * Background execution uses Action Scheduler when available, else a
 * WP-Cron single event; admin-triggered runs may execute immediately
 * as a synchronous fallback.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\Features\FeatureLimitEngine;
use EcommerceSaasManager\Modules\Onboarding\OnboardingRepository;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeRepository;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provisioning service.
 */
class WebsiteProvisioningService {

	use StoreSetupTrait;
	use ContentSetupTrait;

	/** Background hook name. */
	const JOB_HOOK = 'ecommerce_saas_manager_provision_store';

	/** Cookie that keeps a password-preview visitor viewing a Draft site. */
	const PREVIEW_PASSWORD_COOKIE = 'esm_preview_password';

	/** Store statuses that consume a plan website slot. */
	private static $quota_statuses = array( 'provisioning', 'preview', 'published', 'active', 'trial', 'suspended' );

	/** @var ProvisioningRepository */
	private $repository;

	/** @var PlanRepository */
	private $plans;

	/** @var FeatureLimitEngine */
	private $entitlements;

	/** @var WebsiteTypeRepository */
	private $website_types;

	/** @var OnboardingRepository */
	private $onboarding;

	/** @var SubscriptionRepository */
	private $subscriptions;

	/** @var Capabilities */
	private $capabilities;

	/** @var Logger|null */
	private $logger;

	/** @var bool Demo notice bar already printed (wp_body_open). */
	private $demo_notice_bar_printed = false;

	/**
	 * Constructor.
	 *
	 * @param ProvisioningRepository $repository Store/job repository.
	 * @param PlanRepository         $plans Plan repository.
	 * @param FeatureLimitEngine     $entitlements Entitlement engine.
	 * @param WebsiteTypeRepository  $website_types Type/template registry.
	 * @param OnboardingRepository   $onboarding Sessions/answers.
	 * @param SubscriptionRepository $subscriptions Subscriptions.
	 * @param Capabilities           $capabilities Capability checks.
	 * @param Logger|null            $logger Logger.
	 */
	public function __construct(
		ProvisioningRepository $repository,
		PlanRepository $plans,
		FeatureLimitEngine $entitlements,
		WebsiteTypeRepository $website_types,
		OnboardingRepository $onboarding,
		SubscriptionRepository $subscriptions,
		Capabilities $capabilities,
		$logger = null
	) {
		$this->repository    = $repository;
		$this->plans         = $plans;
		$this->entitlements  = $entitlements;
		$this->website_types = $website_types;
		$this->onboarding    = $onboarding;
		$this->subscriptions = $subscriptions;
		$this->capabilities  = $capabilities;
		$this->logger        = $logger;
	}

	/**
	 * Repository accessor.
	 *
	 * @return ProvisioningRepository
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Register background + storefront guard hooks.
	 */
	public function register_hooks() {
		add_action( self::JOB_HOOK, array( $this, 'run_scheduled_job' ), 10, 1 );
		// Permanent Network Admin delete: mark the store record
		// deleted so it never shows in the owner's dashboard.
		add_action( 'wp_delete_site', array( $this, 'mark_network_deleted_store' ) );
		add_action( 'template_redirect', array( $this, 'guard_preview_storefront' ), 1 );
		// Share-with-password option on Shop Settings > Site
		// visibility (user directive 2026-12-15): a random
		// default password the owner can view/copy/regenerate
		// or replace with their own. WooCommerce's React screen
		// has no settings-field filter, so our card is injected
		// with hooks only — WooCommerce files stay untouched.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_preview_password_settings' ) );
		add_action( 'wp_ajax_esm_preview_password_save', array( $this, 'ajax_save_preview_password' ) );
		// Live custom domain is a safe redirect host for this store.
		add_filter( 'allowed_redirect_hosts', array( $this, 'filter_allowed_redirect_hosts' ) );
		// WooCommerce's default Coming soon design renders the
		// public page; this exclusion lets the same visitors the
		// Manager guard allows (owner/staff/Network Admin, signed
		// preview link, WooCommerce private share link) preview.
		add_filter( 'woocommerce_coming_soon_exclude', array( $this, 'exclude_from_coming_soon' ) );
		// Shop Settings Site visibility sync (user directive
		// 2026-12-15): Coming soon = Draft status, Live = Live
		// status, whichever side the owner changes.
		add_action( 'update_option_woocommerce_coming_soon', array( $this, 'sync_status_from_coming_soon' ), 10, 2 );
		add_action( 'add_option_woocommerce_coming_soon', array( $this, 'sync_status_from_coming_soon_add' ), 10, 2 );
		// Manual only (user directive 2026-12-15 "dont switch
		// auto live to draft"): opening wp-admin never switches
		// a Live website to Draft by itself. The owner opens
		// Shop Settings > Site visibility, chooses Live /
		// Coming soon and saves; only that save changes the
		// status (the option hooks above, plus this after-save
		// sync for a save that keeps the same value).
		add_action( 'woocommerce_settings_saved', array( $this, 'sync_status_from_visibility_save' ) );
		// Draft/preview sites stay hidden on every public surface,
		// not only the HTML storefront: REST (WP + Woo Store API),
		// admin-ajax and XML-RPC get the same owner/admin-only gate.
		// Default (published/active/trial) stores stay public.
		add_filter( 'rest_pre_dispatch', array( $this, 'block_non_public_rest' ), 1, 3 );
		add_action( 'admin_init', array( $this, 'guard_non_public_ajax' ), 1 );
		add_filter( 'xmlrpc_enabled', array( $this, 'filter_xmlrpc_enabled' ) );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ) );
		add_filter( 'woocommerce_is_purchasable', array( $this, 'filter_purchasable' ), 20, 2 );
		add_action( 'woocommerce_checkout_process', array( $this, 'block_preview_checkout' ) );
		// Template demo sites: browsing/cart stay open, ordering is blocked.
		add_action( 'woocommerce_checkout_process', array( $this, 'block_demo_checkout' ), 1 );
		add_filter( 'rest_pre_dispatch', array( $this, 'block_demo_store_api_checkout' ), 10, 3 );
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'disable_demo_payment_gateways' ) );
		add_action( 'wp_footer', array( $this, 'render_demo_checkout_notice' ), 20 );
		// Template demo sites (v1.20.111): registration, newsletter
		// and contact submissions disabled. Forms stay visible for
		// the template showcase; the server refuses every submit.
		add_filter( 'rest_pre_dispatch', array( $this, 'block_demo_form_submissions' ), 10, 3 );
		add_action( 'wp_footer', array( $this, 'render_demo_disabled_forms' ), 20 );
		// Template demo sites: persistent top notice bar above the
		// header (demo only; real stores/main site/admin unaffected).
		add_action( 'wp_body_open', array( $this, 'render_demo_notice_bar' ), 1 );
		add_action( 'wp_footer', array( $this, 'render_demo_notice_bar_fallback' ), 5 );
	}

	// -----------------------------------------------------------------
	// Pure helpers (unit-tested without WordPress).
	// -----------------------------------------------------------------

	/**
	 * Reserved subdomain labels that can never be store addresses.
	 *
	 * @return string[]
	 */
	public static function reserved_subdomains() {
		return array(
			'www', 'admin', 'administrator', 'api', 'app', 'apps', 'auth', 'billing',
			'blog', 'cdn', 'checkout', 'cpanel', 'dashboard', 'dev', 'docs', 'ftp',
			'help', 'hosting', 'login', 'mail', 'myecommercey', 'network', 'ns1',
			'ns2', 'panel', 'platform', 'pricing', 'register', 'root', 'shop',
			'signup', 'smtp', 'staging', 'static', 'store', 'support', 'system',
			'test', 'webmail', 'wp', 'wp-admin', 'wp-content', 'wp-includes',
			'wordpress', 'xmlrpc',
		);
	}

	/**
	 * Validate a requested subdomain label (pure).
	 *
	 * @param string $subdomain Raw label (a full host is reduced to its label).
	 * @return array {valid: bool, subdomain: string, error: string}
	 */
	public static function validate_subdomain( $subdomain ) {
		$label = strtolower( trim( (string) $subdomain ) );
		$label = preg_replace( '#^https?://#', '', $label );
		$label = explode( '/', $label )[0];
		$label = explode( '.', $label )[0];
		$label = trim( $label, '-' );

		if ( '' === $label ) {
			return array( 'valid' => false, 'subdomain' => '', 'error' => 'empty' );
		}
		if ( strlen( $label ) < 3 ) {
			return array( 'valid' => false, 'subdomain' => $label, 'error' => 'too_short' );
		}
		if ( strlen( $label ) > 63 ) {
			return array( 'valid' => false, 'subdomain' => $label, 'error' => 'too_long' );
		}
		if ( ! preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label ) ) {
			return array( 'valid' => false, 'subdomain' => $label, 'error' => 'invalid_characters' );
		}
		if ( in_array( $label, self::reserved_subdomains(), true ) ) {
			return array( 'valid' => false, 'subdomain' => $label, 'error' => 'reserved' );
		}
		return array( 'valid' => true, 'subdomain' => $label, 'error' => '' );
	}

	/**
	 * Progress percentage from step counts (pure).
	 *
	 * @param int $completed Completed (or skipped) steps.
	 * @param int $total Total steps.
	 * @return int 0-100.
	 */
	public static function progress_percent( $completed, $total ) {
		$total = (int) $total;
		if ( $total <= 0 ) {
			return 0;
		}
		$completed = max( 0, min( $total, (int) $completed ) );
		return (int) round( ( $completed / $total ) * 100 );
	}

	/**
	 * Status a newly built website finishes in (pure).
	 *
	 * User directive 2026-12-15: a new website comes as Draft
	 * by default (trial or paid). It stays preview/Draft —
	 * coming-soon + noindex, owner / staff / Network Admin
	 * login only — until the owner clicks Publish Live in My
	 * Websites, which makes it public with status Live.
	 * Template demo websites are the only exception: they are
	 * public showcases and finish published.
	 *
	 * @param string $subscription_status Subscription status at build end (kept for callers; Draft is the default either way).
	 * @param bool   $is_demo             Template demo site.
	 * @return string preview|published
	 */
	public static function built_store_status( $subscription_status, $is_demo = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- default Draft for trial and paid alike.
		return $is_demo ? 'published' : 'preview';
	}

	/**
	 * Whether store metadata marks a built-as-Draft website
	 * that has not been published live yet (pure). The legacy
	 * trial_draft_at key is recognised too.
	 *
	 * @param array $metadata Store metadata.
	 * @return bool
	 */
	public static function is_trial_draft_metadata( $metadata ) {
		return is_array( $metadata ) && ( ! empty( $metadata['built_draft_at'] ) || ! empty( $metadata['trial_draft_at'] ) );
	}

	/**
	 * Publishing checklist evaluation (spec section 58, pure).
	 *
	 * Catalog-only mode waives the product/price/stock/payment items.
	 *
	 * @param array $facts Fact key => bool (see publishing_facts()).
	 * @return array {ready: bool, items: array<string,array>}
	 */
	public static function checklist_evaluate( $facts ) {
		$labels = array(
			'business_name'       => 'Business name exists',
			'contact_information' => 'Business contact information exists',
			'domain_valid'        => 'Website domain is valid',
			'ssl_configured'      => 'SSL is configured',
			'homepage'            => 'Homepage exists',
			'shop_page'           => 'Shop page exists',
			'cart_page'           => 'Cart page exists',
			'checkout_page'       => 'Checkout page exists',
			'account_page'        => 'Customer account page exists',
			'real_product'        => 'At least one approved real product exists',
			'prices_confirmed'    => 'Product prices are confirmed',
			'stock_confirmed'     => 'Product stock is confirmed',
			'sample_reviewed'     => 'Sample products are reviewed or removed',
			'shipping_configured' => 'Shipping methods are configured',
			'tax_confirmed'       => 'Tax configuration is confirmed',
			'payment_method'      => 'At least one valid payment method exists',
			'legal_reviewed'      => 'Legal policies are reviewed',
			'subscription_active' => 'Subscription is active or eligible trial',
			'required_plugins'    => 'Required plugins are active',
			'required_blocks'     => 'Required Gutenberg blocks are available',
			'health_check'        => 'Website health check passes',
		);
		$catalog_waived = array( 'real_product', 'prices_confirmed', 'stock_confirmed', 'payment_method' );
		$catalog_only   = ! empty( $facts['catalog_only'] );

		$items = array();
		$ready = true;
		foreach ( $labels as $key => $label ) {
			$passed = ! empty( $facts[ $key ] );
			$waived = $catalog_only && in_array( $key, $catalog_waived, true );
			if ( ! $passed && ! $waived ) {
				$ready = false;
			}
			$items[ $key ] = array(
				'label'  => $label,
				'passed' => $passed,
				'waived' => $waived,
			);
		}

		return array(
			'ready'        => $ready,
			'catalog_only' => $catalog_only,
			'items'        => $items,
		);
	}

	/**
	 * Ordered provisioning steps: key => label (spec section 42).
	 *
	 * @return array<string,string>
	 */
	public static function steps() {
		return array(
			'validate_request'           => 'Validating owner, subscription and quota',
			'reserve_subdomain'          => 'Reserving website address',
			'create_site'                => 'Creating website',
			'initialize_customer_tables' => 'Creating customer database',
			'activate_theme'             => 'Applying website theme',
			'activate_plugins'           => 'Activating required plugins',
			'initialize_woocommerce'     => 'Configuring shop',
			'apply_business_information' => 'Setting up store information',
			'configure_store_settings'   => 'Configuring store settings',
			'configure_selling_locations' => 'Configuring selling areas',
			'configure_shipping'         => 'Configuring shipping',
			'configure_taxes'            => 'Configuring taxes',
			'configure_payments'         => 'Configuring payments',
			'configure_customer_accounts' => 'Configuring customer accounts',
			'import_global_styles'       => 'Applying branding and styles',
			'create_categories'          => 'Creating product categories',
			'import_sample_products'     => 'Creating sample products',
			'generate_homepage'          => 'Generating homepage',
			'generate_pages'             => 'Creating website pages',
			'generate_navigation'        => 'Creating navigation',
			'generate_template_parts'    => 'Creating header and footer',
			'assign_woocommerce_pages'   => 'Assigning store pages',
			'assign_owner_permissions'   => 'Assigning owner permissions',
			'apply_plan_restrictions'    => 'Applying plan restrictions',
			'configure_seo_preview'      => 'Preparing website preview',
			'health_checks'              => 'Running health checks',
			'mark_preview_ready'         => 'Finishing your website',
			'send_notifications'         => 'Sending website notification',
		);
	}

	// -----------------------------------------------------------------
	// Access control.
	// -----------------------------------------------------------------

	/**
	 * Whether the current user is a platform administrator.
	 *
	 * @return bool
	 */
	public function current_user_is_platform_admin() {
		return current_user_can( 'manage_network' ) || $this->capabilities->can_manage_platform();
	}

	/**
	 * Whether the current user may access a store record.
	 *
	 * @param object $store Store row.
	 * @return bool
	 */
	public function current_user_can_access_store( $store ) {
		if ( ! $store ) {
			return false;
		}
		return $this->current_user_is_platform_admin()
			|| (int) $store->owner_id === get_current_user_id();
	}

	/**
	 * Fetch a store the current user may access, else null.
	 *
	 * @param int $store_id Store ID.
	 * @return object|null
	 */
	public function get_store_for_current_user( $store_id ) {
		$store = $this->repository->get_store( $store_id );
		return $this->current_user_can_access_store( $store ) ? $store : null;
	}

	/**
	 * Default bundled template for a website type/category (pure).
	 *
	 * Unknown or removed types (restaurant, bakery, custom business,
	 * service business, wholesale; removed 2026-12-18) fall back to
	 * the general storefront
	 * so existing stores on those types never break.
	 *
	 * @param string $type_slug Website type slug.
	 * @param string $category_slug Business category slug.
	 * @return string Template slug.
	 */
	public static function default_template_for( $type_slug, $category_slug = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- kept for caller compatibility.
		switch ( strtolower( (string) $type_slug ) ) {
			case 'fashion':
				return 'fashion-modern';
			case 'electronics':
				return 'electronics-modern';
			case 'beauty':
				return 'beauty-modern';
			case 'jewelry':
				return 'jewelry-modern';
			case 'furniture':
				return 'furniture-modern';
			case 'pet-supplies':
				return 'pet-modern';
			case 'health-wellness':
				return 'health-modern';
			case 'gift':
				return 'gift-modern';
			case 'home-garden':
				return 'home-modern';
			case 'book':
				return 'book-modern';
			case 'auto-parts':
				return 'auto-modern';
			case 'grocery':
				return 'grocery-modern';
			case 'sports-fitness':
			case 'sports':
				return 'sports-modern';
			case 'digital-products':
			case 'digital':
				return 'digital-modern';
			default:
				return 'general-modern';
		}
	}

	/**
	 * Stores visible to the current user (owner-scoped; platform
	 * admins see all).
	 *
	 * @param array $args status, statuses, search, limit, offset, owner_id (admins only).
	 * @return array {stores: array[], total: int}
	 */
	public function list_stores_for_current_user( $args = array() ) {
		$args = is_array( $args ) ? $args : array();
		if ( $this->current_user_is_platform_admin() ) {
			$owner_id = isset( $args['owner_id'] ) ? absint( $args['owner_id'] ) : 0;
		} else {
			$owner_id = get_current_user_id();
		}
		$statuses = array();
		if ( ! empty( $args['statuses'] ) && is_array( $args['statuses'] ) ) {
			$statuses = array_map( 'sanitize_key', $args['statuses'] );
		} elseif ( ! empty( $args['status'] ) ) {
			$statuses = array( sanitize_key( $args['status'] ) );
		}
		$rows = $this->repository->list_stores(
			array(
				'owner_id' => $owner_id,
				'statuses' => $statuses,
				'search'   => isset( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '',
				'limit'    => isset( $args['limit'] ) ? absint( $args['limit'] ) : 100,
				'offset'   => isset( $args['offset'] ) ? absint( $args['offset'] ) : 0,
			)
		);
		$is_admin = $this->current_user_is_platform_admin();
		$stores   = array();
		foreach ( $rows as $row ) {
			$row   = $this->reconcile_store_job( $row );
			$store = $this->format_store( $row );
			// Admin/network-deleted websites never show to the
			// owner (their own Draft deletes still do, for Restore).
			if ( ! $is_admin && ! empty( $store['hidden_from_owner'] ) ) {
				continue;
			}
			$stores[] = $store;
		}
		return array(
			'stores' => $stores,
			'total'  => $is_admin ? $this->repository->count_stores( $owner_id, $statuses ) : count( $stores ),
		);
	}

	/**
	 * One provisioning job the current user may access, formatted
	 * with its steps (spec section 44 shape).
	 *
	 * @param int $job_id Job ID.
	 * @return array|WP_Error
	 */
	public function get_job_for_current_user( $job_id ) {
		$job = $this->repository->get_job( $job_id );
		if ( ! $job ) {
			return new \WP_Error( 'esm_job_not_found', __( 'Provisioning job not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$store = $this->repository->get_store( (int) $job->store_id );
		if ( ! $this->current_user_can_access_store( $store ) ) {
			return new \WP_Error( 'esm_job_forbidden', __( 'You cannot view this provisioning job.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		// Progress polling doubles as the self-heal trigger: a
		// queued/stale job is kicked/resumed here instead of
		// reporting 0% forever.
		$job = $this->reconcile_job( $job );
		return $this->format_job( $job, true );
	}

	// -----------------------------------------------------------------
	// Store creation.
	// -----------------------------------------------------------------

	/**
	 * Recursively strip secret-looking keys from answers/payloads.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	private function strip_secrets( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$clean = array();
		foreach ( $value as $key => $item ) {
			$lower = strtolower( (string) $key );
			if ( preg_match( '/password|passwd|secret|token|private[_-]?key|api[_-]?key|credential|cvv|card[_-]?number/', $lower ) ) {
				continue;
			}
			$clean[ $key ] = $this->strip_secrets( $item );
		}
		return $clean;
	}

	/**
	 * Plan limit value for a store's plan (null = unlimited).
	 * Honors the subscribed plan-version snapshot when present.
	 *
	 * @param object $store Store row.
	 * @param string $limit_key Limit key.
	 * @return int|null
	 */
	private function plan_limit_value( $store, $limit_key ) {
		$subscription = ! empty( $store->subscription_id )
			? $this->subscriptions->get( (int) $store->subscription_id )
			: null;
		if ( $subscription && ! empty( $subscription->plan_version_id ) ) {
			$version = $this->plans->get_version( (int) $subscription->plan_version_id );
			if ( $version && ! empty( $version->snapshot_json ) ) {
				$snapshot = json_decode( $version->snapshot_json, true );
				if ( is_array( $snapshot ) && isset( $snapshot['limits'] ) && is_array( $snapshot['limits'] )
					&& array_key_exists( $limit_key, $snapshot['limits'] )
				) {
					$value = $snapshot['limits'][ $limit_key ];
					if ( is_array( $value ) ) {
						return ! empty( $value['unlimited'] ) || null === $value['value'] ? null : (int) $value['value'];
					}
					return null === $value ? null : (int) $value;
				}
			}
		}
		$plan_id = $subscription ? (int) $subscription->plan_id : (int) $store->plan_id;
		if ( $plan_id <= 0 ) {
			return null;
		}
		$limits = $this->plans->get_plan_limits( $plan_id );
		if ( ! isset( $limits[ $limit_key ] ) || ! empty( $limits[ $limit_key ]['unlimited'] ) ) {
			return null;
		}
		return (int) $limits[ $limit_key ]['value'];
	}

	/**
	 * Whether a plan enables a feature (snapshot-aware).
	 *
	 * @param object $subscription Subscription row.
	 * @param string $feature_key Feature key.
	 * @return bool
	 */
	private function plan_has_feature( $subscription, $feature_key ) {
		if ( $subscription && ! empty( $subscription->plan_version_id ) ) {
			$version = $this->plans->get_version( (int) $subscription->plan_version_id );
			if ( $version && ! empty( $version->snapshot_json ) ) {
				$snapshot = json_decode( $version->snapshot_json, true );
				if ( is_array( $snapshot ) && isset( $snapshot['features'] ) && is_array( $snapshot['features'] ) && in_array( $feature_key, $snapshot['features'], true ) ) {
					return true;
				}
				// Fall through to live plan: stale snapshots must not
				// block a feature the current plan (shown in UI) includes.
			}
		}
		return $subscription
			? $this->plans->is_feature_enabled( (int) $subscription->plan_id, $feature_key )
			: false;
	}

	/**
	 * Create a store record + provisioning job and queue generation.
	 *
	 * Input may carry an onboarding_session_id (answers, type,
	 * category, plan and template are read from the session) and/or a
	 * direct payload. Quota, subscription, template and subdomain are
	 * all enforced server-side before anything is created.
	 *
	 * @param array $input owner_id, subscription_id, plan_id,
	 *                     onboarding_session_id, website_type_id/slug,
	 *                     business_category_id, business_subcategory_id,
	 *                     template_slug, subdomain, business_name,
	 *                     answers, client_request_id, run_immediately.
	 * @return array|WP_Error {store, job} formatted records.
	 */
	public function create_store( $input ) {
		$input = is_array( $input ) ? $input : array();

		// Idempotent replay: same client request returns the same store.
		$provisioning_key = isset( $input['client_request_id'] )
			? sanitize_text_field( (string) $input['client_request_id'] )
			: '';
		if ( '' !== $provisioning_key ) {
			$existing = $this->repository->get_store_by_provisioning_key( $provisioning_key );
			if ( $existing && $this->current_user_can_access_store( $existing ) ) {
				return array(
					'store' => $this->format_store( $existing ),
					'job'   => $this->format_job( $this->repository->get_latest_job_for_store( (int) $existing->id ) ),
				);
			}
		}

		// Resolve onboarding session.
		$session = null;
		$answers = isset( $input['answers'] ) && is_array( $input['answers'] ) ? $input['answers'] : array();
		if ( ! empty( $input['onboarding_session_id'] ) ) {
			$session = $this->onboarding->get_session( absint( $input['onboarding_session_id'] ) );
			if ( ! $session ) {
				return new \WP_Error( 'esm_session_not_found', __( 'Onboarding session not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
			}
			if ( (int) $session->owner_id !== get_current_user_id() && ! $this->current_user_is_platform_admin() ) {
				return new \WP_Error( 'esm_session_forbidden', __( 'You cannot use this onboarding session.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
			}
			$answers = array_merge( $this->onboarding->get_answers( (int) $session->id ), $answers );
		}
		$answers = $this->strip_secrets( $answers );

		// Owner: platform admins may create for another owner.
		$owner_id = get_current_user_id();
		if ( ! empty( $input['owner_id'] ) && $this->current_user_is_platform_admin() ) {
			$owner_id = absint( $input['owner_id'] );
		} elseif ( $session ) {
			$owner_id = (int) $session->owner_id;
		}
		$owner = $owner_id > 0 ? get_userdata( $owner_id ) : null;
		if ( ! $owner ) {
			return new \WP_Error( 'esm_owner_required', __( 'A valid business owner account is required.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		// Subscription must exist, belong to the owner, and be entitled.
		$subscription = null;
		if ( ! empty( $input['subscription_id'] ) ) {
			$subscription = $this->subscriptions->get( absint( $input['subscription_id'] ) );
		}
		if ( ! $subscription ) {
			$subscription = $this->subscriptions->get_current_for_owner( $owner_id );
		}
		if ( ! $subscription || (int) $subscription->owner_id !== $owner_id ) {
			return new \WP_Error( 'esm_subscription_required', __( 'An active subscription is required before creating a website.', 'ecommerce-saas-manager' ), array( 'status' => 402 ) );
		}
		if ( ! $this->entitlements->subscription_is_entitled( $subscription ) ) {
			return new \WP_Error( 'esm_subscription_inactive', __( 'The subscription is not active. Renew it before creating a website.', 'ecommerce-saas-manager' ), array( 'status' => 402 ) );
		}
		$plan_id = (int) $subscription->plan_id;
		if ( ! empty( $input['plan_id'] ) && absint( $input['plan_id'] ) !== $plan_id && ! $this->current_user_is_platform_admin() ) {
			return new \WP_Error( 'esm_plan_mismatch', __( 'The selected plan does not match the subscription.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		// Website quota from the plan (FeatureLimitEngine limit key).
		$probe_store = (object) array(
			'plan_id'         => $plan_id,
			'subscription_id' => (int) $subscription->id,
		);
		$website_limit = $this->plan_limit_value( $probe_store, 'websites' );
		$current_count = $this->repository->count_stores_for_subscription( (int) $subscription->id, self::$quota_statuses );
		if ( null !== $website_limit && $current_count >= $website_limit ) {
			return new \WP_Error(
				'esm_website_limit_reached',
				__( 'This plan already covers its website. Add another website with its own plan.', 'ecommerce-saas-manager' ),
				array(
					'status' => 403,
					'action' => 'upgrade_or_purchase_addon',
					'limit'  => $website_limit,
					'usage'  => $current_count,
				)
			);
		}

		// Website type / category.
		$type = null;
		if ( ! empty( $input['website_type_id'] ) ) {
			$type = $this->website_types->get_type( absint( $input['website_type_id'] ) );
		} elseif ( ! empty( $input['website_type_slug'] ) || ! empty( $input['website_type'] ) ) {
			$type = $this->website_types->get_type_by_slug(
				sanitize_title( isset( $input['website_type_slug'] ) ? $input['website_type_slug'] : $input['website_type'] )
			);
		} elseif ( $session && ! empty( $session->website_type_id ) ) {
			$type = $this->website_types->get_type( (int) $session->website_type_id );
		}
		// "Other" custom type text from chat onboarding: stored
		// with the website (answers + metadata); General templates.
		$custom_website_type = '';
		if ( ! empty( $input['custom_website_type'] ) ) {
			$custom_website_type = substr( sanitize_text_field( (string) $input['custom_website_type'] ), 0, 100 );
		} elseif ( ! empty( $answers['custom_website_type'] ) ) {
			$custom_website_type = substr( sanitize_text_field( (string) $answers['custom_website_type'] ), 0, 100 );
		}
		if ( '' !== $custom_website_type && ! $type ) {
			$type = $this->website_types->get_type_by_slug( 'general-ecommerce' );
		}
		if ( $type && 'active' !== $type->status ) {
			return new \WP_Error( 'esm_website_type_inactive', __( 'The selected website type is not available.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$category_id    = ! empty( $input['business_category_id'] )
			? absint( $input['business_category_id'] )
			: ( $session && ! empty( $session->business_category_id ) ? (int) $session->business_category_id : null );
		$subcategory_id = ! empty( $input['business_subcategory_id'] )
			? absint( $input['business_subcategory_id'] )
			: ( $session && ! empty( $session->business_subcategory_id ) ? (int) $session->business_subcategory_id : null );
		if ( $category_id ) {
			$category = $this->website_types->get_category( $category_id );
			if ( ! $category || ( $type && (int) $category->website_type_id !== (int) $type->id ) ) {
				return new \WP_Error( 'esm_category_mismatch', __( 'The selected business category does not belong to the website type.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
			}
		}

		// Template must exist in the registry AND be bundled.
		$template_slug = '';
		if ( ! empty( $input['template_slug'] ) ) {
			$template_slug = sanitize_title( (string) $input['template_slug'] );
		} elseif ( ! empty( $answers['template_slug'] ) ) {
			$template_slug = sanitize_title( (string) $answers['template_slug'] );
		} elseif ( $session && ! empty( $session->template_slug ) ) {
			$template_slug = sanitize_title( (string) $session->template_slug );
		}
		if ( '' === $template_slug ) {
			// Category-based auto-apply: the website type/category picks
			// its bundled template unless the owner chose one.
			$category_slug = '';
			if ( $category_id ) {
				$category_row  = $this->website_types->get_category( $category_id );
				$category_slug = $category_row ? $category_row->slug : '';
			}
			$template_slug = self::default_template_for( $type ? $type->slug : '', $category_slug );
		}
		$template = $this->website_types->get_template_by_slug( $template_slug );
		if ( ! $template || 'active' !== $template->status || ! TemplatePackage::exists( $template_slug ) ) {
			return new \WP_Error( 'esm_template_unavailable', __( 'The selected website template is not available.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$allowed_templates = $this->website_types->get_plan_templates( $plan_id );
		if ( $allowed_templates && ! in_array( $template_slug, $allowed_templates, true ) ) {
			return new \WP_Error(
				'esm_template_not_in_plan',
				__( 'This template is not included in your plan. Choose an eligible plan, or choose a free template. Your entered details are preserved.', 'ecommerce-saas-manager' ),
				array( 'status' => 403, 'action' => 'choose_eligible_plan_or_free_template', 'step' => 4, 'fields' => array( 'template_slug' => __( 'Choose a free template or an eligible plan.', 'ecommerce-saas-manager' ), 'plan_slug' => __( 'Choose an eligible plan for this premium template.', 'ecommerce-saas-manager' ) ) )
			);
		}
		if ( ! empty( $template->is_premium ) && ! $this->plan_has_feature( $subscription, 'premium_themes' ) ) {
			return new \WP_Error(
				'esm_template_premium',
				__( 'This is a premium template. Choose an eligible plan, or choose a free template. Your entered details are preserved.', 'ecommerce-saas-manager' ),
				array( 'status' => 403, 'action' => 'choose_eligible_plan_or_free_template', 'step' => 4, 'fields' => array( 'template_slug' => __( 'Choose a free template or an eligible plan.', 'ecommerce-saas-manager' ), 'plan_slug' => __( 'Choose an eligible plan for this premium template.', 'ecommerce-saas-manager' ) ) )
			);
		}

		// Subdomain: format, reserved names, uniqueness.
		$raw_subdomain = '';
		if ( ! empty( $input['subdomain'] ) ) {
			$raw_subdomain = (string) $input['subdomain'];
		} elseif ( ! empty( $answers['subdomain'] ) ) {
			$raw_subdomain = (string) $answers['subdomain'];
		}
		$business_name = sanitize_text_field(
			(string) ( ! empty( $input['business_name'] )
				? $input['business_name']
				: ( ! empty( $answers['business_name'] ) ? $answers['business_name'] : $owner->display_name ) )
		);
		if ( '' === $raw_subdomain ) {
			$raw_subdomain = sanitize_title( $business_name );
		}
		$check = self::validate_subdomain( $raw_subdomain );
		if ( ! $check['valid'] ) {
			return new \WP_Error(
				'esm_subdomain_invalid',
				__( 'Please choose a valid website address (at least 3 letters, numbers or hyphens, not a reserved name).', 'ecommerce-saas-manager' ),
				array( 'status' => 400, 'reason' => $check['error'] )
			);
		}
		$subdomain = $check['subdomain'];
		if ( $this->repository->get_store_by_subdomain( $subdomain ) || $this->subdomain_taken_by_site( $subdomain ) ) {
			return new \WP_Error( 'esm_subdomain_taken', __( 'That website address is already taken. Please choose another.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}

		if ( empty( $answers['business_name'] ) ) {
			$answers['business_name'] = $business_name;
		}
		$answers['subdomain']     = $subdomain;
		$answers['template_slug'] = $template_slug;
		if ( '' !== $custom_website_type ) {
			$answers['custom_website_type'] = $custom_website_type;
		}

		$store_id = $this->repository->insert_store(
			array(
				'blog_id'                 => null,
				'owner_id'                => $owner_id,
				'name'                    => $business_name,
				'subdomain'               => $subdomain,
				'plan_id'                 => $plan_id,
				'subscription_id'         => (int) $subscription->id,
				'website_type_id'         => $type ? (int) $type->id : null,
				'business_category_id'    => $category_id ? $category_id : null,
				'business_subcategory_id' => $subcategory_id ? $subcategory_id : null,
				'template_slug'           => $template_slug,
				'onboarding_session_id'   => $session ? (int) $session->id : null,
				'provisioning_key'        => '' !== $provisioning_key ? $provisioning_key : null,
				'status'                  => 'provisioning',
				'metadata_json'           => wp_json_encode(
					array(
						'created_via' => $session ? 'onboarding_session' : 'direct',
						'custom_website_type' => $custom_website_type,
						'answers'     => $answers,
					)
				),
			)
		);
		if ( ! $store_id ) {
			return new \WP_Error( 'esm_store_create_failed', __( 'The website record could not be created.', 'ecommerce-saas-manager' ), array( 'status' => 500 ) );
		}

		// Link the subscription to its first store when unset.
		if ( empty( $subscription->store_id ) ) {
			$this->subscriptions->update( (int) $subscription->id, array( 'store_id' => $store_id ) );
		}

		$job = $this->queue_job( $store_id, $answers, $session ? (int) $session->id : null );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		if ( $this->logger ) {
			$this->logger->audit(
				'website.provisioning_queued',
				'Website provisioning queued.',
				array(
					'store_id'  => $store_id,
					'job_id'    => (int) $job->id,
					'owner_id'  => $owner_id,
					'subdomain' => $subdomain,
					'template'  => $template_slug,
				)
			);
		}
		do_action( 'ecommerce_saas_manager_website_provisioning_queued', $store_id, (int) $job->id );

		if ( ! empty( $input['run_immediately'] ) ) {
			$result = $this->process_job( (int) $job->id );
			if ( is_wp_error( $result ) ) {
				// The store + job exist; surface the failure with IDs.
				$result->add_data(
					array(
						'status'   => 500,
						'store_id' => $store_id,
						'job_id'   => (int) $job->id,
					)
				);
				return $result;
			}
			$job = $this->repository->get_job( (int) $job->id );
		} else {
			$this->schedule_job( (int) $job->id );
		}

		return array(
			'store' => $this->format_store( $this->repository->get_store( $store_id ) ),
			'job'   => $this->format_job( $job ),
		);
	}

	/**
	 * Whether a store record is a platform template demo (no
	 * subscription; seeded from System Manager > Template Demo Sites).
	 *
	 * @param object $store Store row.
	 * @return bool
	 */
	public static function is_demo_store( $store ) {
		if ( ! $store || empty( $store->metadata_json ) ) {
			return false;
		}
		$metadata = json_decode( (string) $store->metadata_json, true );
		return is_array( $metadata ) && ! empty( $metadata['demo_template'] );
	}

	/**
	 * Demo template slug from the per-site marker option and/or the
	 * store metadata (pure). Either marker alone is enough, so demos
	 * seeded before one of them existed are still recognised.
	 *
	 * @param string      $marker        saas_demo_template option value.
	 * @param string|null $metadata_json Store metadata JSON.
	 * @return string Template slug, or '' for a real store.
	 */
	public static function demo_template_slug_from( $marker, $metadata_json = null ) {
		$marker = trim( (string) $marker );
		if ( '' !== $marker ) {
			return $marker;
		}
		$metadata = $metadata_json ? json_decode( (string) $metadata_json, true ) : null;
		return is_array( $metadata ) && ! empty( $metadata['demo_template'] )
			? trim( (string) $metadata['demo_template'] )
			: '';
	}

	/**
	 * Whether a REST route is a WooCommerce Store API checkout
	 * submission (Blocks checkout). Pure logic for tests.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  REST route.
	 * @return bool
	 */
	public static function is_store_api_checkout_request( $method, $route ) {
		if ( 'POST' !== strtoupper( (string) $method ) ) {
			return false;
		}
		$route = '/' . trim( (string) $route, '/' );
		return (bool) preg_match( '#^/wc/store(?:/v\d+)?/checkout(?:/|$)#', $route );
	}

	/**
	 * Whether a queued/running job is orphaned: no lock at all, or a
	 * lock whose heartbeat stopped longer than the stale window
	 * (worker killed mid-run, e.g. plugin replaced during seeding).
	 * Pure logic for tests.
	 *
	 * @param object|null $job Job row.
	 * @param int|null    $now_ts Current unix time (defaults to time()).
	 * @param int         $stale_seconds Heartbeat age treated as stale.
	 * @return bool
	 */
	public static function job_lock_is_stale( $job, $now_ts = null, $stale_seconds = 180 ) {
		if ( ! $job || ! in_array( $job->status, array( 'queued', 'running' ), true ) ) {
			return false;
		}
		if ( empty( $job->lock_token ) ) {
			return 'running' === $job->status;
		}
		$beat = ! empty( $job->heartbeat_at ) ? $job->heartbeat_at : ( isset( $job->locked_at ) ? $job->locked_at : null );
		if ( ! $beat ) {
			return true;
		}
		$beat_ts = strtotime( (string) $beat . ' UTC' );
		if ( false === $beat_ts ) {
			return true;
		}
		$now_ts = null === $now_ts ? time() : (int) $now_ts;
		return $beat_ts <= $now_ts - max( 60, (int) $stale_seconds );
	}

	/**
	 * Create (or re-queue) a template demo store. Platform admins
	 * only; demos carry the top plan for display but no subscription,
	 * so they never consume quota or billing. Reuses the normal
	 * provisioning job, so sample products/banner/pages/policies all
	 * load exactly like a customer store.
	 *
	 * @param array $definition Demo definition (DemoSitesAdminPage).
	 * @param array $answers    Provisioning answers.
	 * @param bool  $run_now    Run the job synchronously.
	 * @return array|WP_Error {store, job}
	 */
	public function create_demo_store( $definition, $answers, $run_now = false ) {
		if ( ! $this->current_user_is_platform_admin() ) {
			return new \WP_Error( 'esm_demo_forbidden', __( 'Only a platform admin can seed demo sites.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		$template_slug = sanitize_title( (string) $definition['template_slug'] );
		$subdomain     = sanitize_title( (string) $definition['subdomain'] );
		$check         = self::validate_subdomain( $subdomain );
		if ( ! $check['valid'] || ! TemplatePackage::exists( $template_slug ) ) {
			return new \WP_Error( 'esm_demo_invalid', __( 'Demo template or subdomain is not valid.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$answers = $this->strip_secrets( is_array( $answers ) ? $answers : array() );

		$store = $this->repository->get_store_by_subdomain( $subdomain );
		if ( $store && $store->blog_id && get_site( (int) $store->blog_id )
			&& in_array( $store->status, array( 'published', 'active', 'preview' ), true ) ) {
			// Already live: caller refreshes name/info only.
			return array(
				'store' => $this->format_store( $store ),
				'job'   => $this->format_job( $this->repository->get_latest_job_for_store( (int) $store->id ) ),
			);
		}
		if ( ! $store && $this->subdomain_taken_by_site( $subdomain ) ) {
			return new \WP_Error( 'esm_subdomain_taken', __( 'That website address is already taken.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}

		$type    = ! empty( $definition['type_slug'] ) ? $this->website_types->get_type_by_slug( $definition['type_slug'] ) : null;
		$plan_id = null;
		foreach ( $this->plans->get_plans( false, true ) as $plan ) {
			$plan_id = (int) $plan->id; // Last active plan = top tier, display only.
		}
		$metadata = array(
			'created_via'   => 'demo_seeder',
			'demo_template' => $template_slug,
			'answers'       => $answers,
		);
		if ( $store ) {
			$this->repository->update_store(
				(int) $store->id,
				array(
					'name'            => $definition['business_name'],
					'template_slug'   => $template_slug,
					'website_type_id' => $type ? (int) $type->id : $store->website_type_id,
					'plan_id'         => $plan_id,
					'status'          => 'provisioning',
					'metadata_json'   => wp_json_encode( $metadata ),
				)
			);
			$store_id = (int) $store->id;
		} else {
			$store_id = $this->repository->insert_store(
				array(
					'blog_id'            => null,
					'owner_id'           => get_current_user_id(),
					'name'               => $definition['business_name'],
					'subdomain'          => $subdomain,
					'plan_id'            => $plan_id,
					'subscription_id'    => null,
					'website_type_id'    => $type ? (int) $type->id : null,
					'template_slug'      => $template_slug,
					'provisioning_key'   => 'demo-' . $template_slug,
					'status'             => 'provisioning',
					'metadata_json'      => wp_json_encode( $metadata ),
				)
			);
			if ( ! $store_id ) {
				return new \WP_Error( 'esm_store_create_failed', __( 'The website record could not be created.', 'ecommerce-saas-manager' ), array( 'status' => 500 ) );
			}
		}

		// Idempotent retry: a previous seeding run may have died
		// holding the job lock ("already being generated" forever).
		// Clear a stale lock and retry the same job (completed steps
		// are kept); a fresh lock means a live worker, so return the
		// in-flight job instead of erroring.
		$latest = $this->repository->get_latest_job_for_store( $store_id );
		if ( $latest && in_array( $latest->status, array( 'queued', 'running' ), true ) ) {
			if ( self::job_lock_is_stale( $latest ) ) {
				$cleared = empty( $latest->lock_token ) || $this->repository->clear_stale_job_lock( (int) $latest->id );
				if ( $cleared ) {
					$retried = $this->retry_job( (int) $latest->id, $run_now );
					if ( ! is_wp_error( $retried ) ) {
						return array(
							'store' => $this->format_store( $this->repository->get_store( $store_id ) ),
							'job'   => $retried,
						);
					}
				}
			}
			if ( ! empty( $latest->lock_token ) ) {
				return array(
					'store' => $this->format_store( $this->repository->get_store( $store_id ) ),
					'job'   => $this->format_job( $latest ),
				);
			}
		}

		$job = $this->queue_job( $store_id, $answers );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		if ( $run_now ) {
			$result = $this->process_job( (int) $job->id );
			if ( is_wp_error( $result ) && 'esm_job_locked' !== $result->get_error_code() ) {
				return $result;
			}
			$job = $this->repository->get_job( (int) $job->id );
		} else {
			$this->schedule_job( (int) $job->id );
		}
		if ( $this->logger ) {
			$this->logger->audit(
				'website.demo_seeded',
				'Template demo site seeding queued.',
				array(
					'store_id'  => $store_id,
					'job_id'    => (int) $job->id,
					'subdomain' => $subdomain,
					'template'  => $template_slug,
				)
			);
		}
		return array(
			'store' => $this->format_store( $this->repository->get_store( $store_id ) ),
			'job'   => $this->format_job( $job ),
		);
	}

	/**
	 * Adopt an existing site (no store row) as a template demo
	 * record. Content is not reprovisioned; caller refreshes info.
	 *
	 * @param array $definition Demo definition.
	 * @param int   $blog_id    Existing site ID.
	 * @param array $answers    Provisioning answers.
	 * @return array|WP_Error {store, job}
	 */
	public function adopt_demo_site( $definition, $blog_id, $answers ) {
		if ( ! $this->current_user_is_platform_admin() ) {
			return new \WP_Error( 'esm_demo_forbidden', __( 'Only a platform admin can seed demo sites.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		$existing = $this->repository->get_store_by_blog_id( (int) $blog_id );
		if ( $existing ) {
			return array( 'store' => $this->format_store( $existing ), 'job' => null );
		}
		$type     = ! empty( $definition['type_slug'] ) ? $this->website_types->get_type_by_slug( $definition['type_slug'] ) : null;
		$store_id = $this->repository->insert_store(
			array(
				'blog_id'          => (int) $blog_id,
				'owner_id'         => get_current_user_id(),
				'name'             => $definition['business_name'],
				'subdomain'        => $definition['subdomain'],
				'plan_id'          => null,
				'subscription_id'  => null,
				'website_type_id'  => $type ? (int) $type->id : null,
				'template_slug'    => $definition['template_slug'],
				'provisioning_key' => 'demo-' . $definition['template_slug'],
				'status'           => 'published',
				'published_at'     => gmdate( 'Y-m-d H:i:s' ),
				'metadata_json'    => wp_json_encode(
					array(
						'created_via'   => 'demo_seeder_adopted',
						'demo_template' => $definition['template_slug'],
						'answers'       => $this->strip_secrets( is_array( $answers ) ? $answers : array() ),
					)
				),
			)
		);
		if ( ! $store_id ) {
			return new \WP_Error( 'esm_store_create_failed', __( 'The website record could not be created.', 'ecommerce-saas-manager' ), array( 'status' => 500 ) );
		}
		return array(
			'store' => $this->format_store( $this->repository->get_store( $store_id ) ),
			'job'   => null,
		);
	}

	/**
	 * Whether a subdomain already maps to a multisite site.
	 *
	 * @param string $subdomain Label.
	 * @return bool
	 */
	private function subdomain_taken_by_site( $subdomain ) {
		if ( ! is_multisite() ) {
			return false;
		}
		$network = get_network();
		$domain  = $subdomain . '.' . $network->domain;
		return (bool) get_site_by_path( $domain, '/' );
	}

	/**
	 * Create (or reuse the active) provisioning job for a store.
	 *
	 * @param int        $store_id Store ID.
	 * @param array|null $answers Answer snapshot (defaults to stored).
	 * @param int|null   $session_id Onboarding session ID.
	 * @return object|WP_Error Job row.
	 */
	public function queue_job( $store_id, $answers = null, $session_id = null ) {
		$store = $this->repository->get_store( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$latest = $this->repository->get_latest_job_for_store( $store_id );
		if ( $latest && in_array( $latest->status, array( 'queued', 'running' ), true ) ) {
			return $latest;
		}

		if ( null === $answers ) {
			$metadata = json_decode( (string) $store->metadata_json, true );
			$answers  = isset( $metadata['answers'] ) && is_array( $metadata['answers'] ) ? $metadata['answers'] : array();
		}

		$steps  = self::steps();
		$job_id = $this->repository->insert_job(
			array(
				'store_id'              => (int) $store->id,
				'owner_id'              => (int) $store->owner_id,
				'onboarding_session_id' => $session_id ? $session_id : ( $store->onboarding_session_id ? (int) $store->onboarding_session_id : null ),
				'status'                => 'queued',
				'total_steps'           => count( $steps ),
				'payload_json'          => wp_json_encode(
					array(
						'answers'       => $this->strip_secrets( $answers ),
						'template_slug' => $store->template_slug,
						'subdomain'     => $store->subdomain,
					)
				),
			)
		);
		if ( ! $job_id ) {
			return new \WP_Error( 'esm_job_create_failed', __( 'The provisioning job could not be created.', 'ecommerce-saas-manager' ), array( 'status' => 500 ) );
		}
		$this->repository->ensure_steps( $job_id, $steps );

		return $this->repository->get_job( $job_id );
	}

	/**
	 * Schedule a job in the background.
	 *
	 * Action Scheduler when available, else a WP-Cron single event.
	 *
	 * @param int $job_id Job ID.
	 * @return string Scheduler used: action_scheduler|wp_cron.
	 */
	public function schedule_job( $job_id ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::JOB_HOOK, array( (int) $job_id ), 'ecommerce-saas-manager' );
			$scheduler = 'action_scheduler';
		} else {
			if ( ! wp_next_scheduled( self::JOB_HOOK, array( (int) $job_id ) ) ) {
				wp_schedule_single_event( time() + 5, self::JOB_HOOK, array( (int) $job_id ) );
			}
			$scheduler = 'wp_cron';
		}
		// Kick cron now: Action Scheduler / WP-Cron otherwise wait
		// for the next loopback or system-cron hit, which left
		// creation sitting at 0% ("queued") for minutes while the
		// owner watched a frozen progress bar (2026-12-26).
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
		return $scheduler;
	}

	/**
	 * Reconcile a job/store pair whose worker never ran, died
	 * mid-build, or finished without flipping the store status.
	 *
	 * Called from the progress poll and the owner dashboard so a
	 * store can never sit in "Building…" forever:
	 * - completed job + provisioning store -> finalize Draft/Live.
	 * - failed job + provisioning store -> mark setup failed.
	 * - all steps done but job not completed (worker died after
	 *   the last step) -> finalize + complete the job at 100%.
	 * - queued >15s (scheduler never fired) -> re-schedule + kick
	 *   cron, throttled to once per 30s per job.
	 * - running with a stale lock (worker killed/timed out) ->
	 *   clear the lock and retry; completed steps are skipped on
	 *   resume, so the build continues where it stopped.
	 *
	 * @param object|null $job Job row.
	 * @return object|null Fresh job row.
	 */
	public function reconcile_job( $job ) {
		if ( ! $job ) {
			return $job;
		}
		$store = $this->repository->get_store( (int) $job->store_id );
		if ( 'completed' === $job->status ) {
			if ( $store && 'provisioning' === $store->status ) {
				$this->finalize_built_store_status( $store );
			}
			return $this->repository->get_job( (int) $job->id );
		}
		if ( 'failed' === $job->status ) {
			if ( $store && 'provisioning' === $store->status ) {
				$this->repository->update_store( (int) $store->id, array( 'status' => 'failed' ) );
			}
			return $job;
		}
		if ( ! in_array( $job->status, array( 'queued', 'running' ), true ) ) {
			return $job;
		}

		// Worker died after the final step but before completing
		// the job row: the website is built, finish the paperwork.
		$steps = $this->repository->list_steps( (int) $job->id );
		if ( $steps ) {
			$all_done = true;
			foreach ( $steps as $step ) {
				if ( ! in_array( $step->status, array( 'completed', 'skipped' ), true ) ) {
					$all_done = false;
					break;
				}
			}
			if ( $all_done ) {
				if ( $store ) {
					$this->finalize_built_store_status( $store );
				}
				$this->repository->update_job(
					(int) $job->id,
					array(
						'status'           => 'completed',
						'current_step'     => null,
						'completed_steps'  => count( $steps ),
						'progress_percent' => 100,
						'completed_at'     => gmdate( 'Y-m-d H:i:s' ),
						'lock_token'       => null,
						'locked_at'        => null,
					)
				);
				return $this->repository->get_job( (int) $job->id );
			}
		}

		$queued_age = ! empty( $job->queued_at )
			? time() - (int) strtotime( (string) $job->queued_at . ' UTC' )
			: PHP_INT_MAX;
		$needs_kick = ( 'queued' === $job->status && $queued_age > 15 )
			|| ( 'running' === $job->status && self::job_lock_is_stale( $job ) );
		if ( $needs_kick ) {
			$throttle = 'esm_job_kick_' . (int) $job->id;
			if ( ! get_transient( $throttle ) ) {
				set_transient( $throttle, 1, 30 );
				if ( 'running' === $job->status ) {
					// Stale lock: resume the same job (completed
					// steps skip). retry_job re-queues + schedules.
					$this->retry_job( (int) $job->id, false );
				} else {
					$this->schedule_job( (int) $job->id );
				}
			}
		}
		return $this->repository->get_job( (int) $job->id );
	}

	/**
	 * Reconcile the latest job of a provisioning store and return
	 * the fresh store row (dashboard "Building…" self-heal).
	 *
	 * @param object|null $store Store row.
	 * @return object|null Fresh store row.
	 */
	public function reconcile_store_job( $store ) {
		if ( ! $store || 'provisioning' !== $store->status ) {
			return $store;
		}
		$job = $this->repository->get_latest_job_for_store( (int) $store->id );
		if ( $job ) {
			$this->reconcile_job( $job );
		}
		$fresh = $this->repository->get_store( (int) $store->id );
		return $fresh ? $fresh : $store;
	}

	/**
	 * Background worker entry point.
	 *
	 * @param int $job_id Job ID.
	 */
	public function run_scheduled_job( $job_id ) {
		$this->process_job( (int) $job_id );
	}

	/**
	 * Retry a failed (or stale) job: reset incomplete steps, requeue.
	 *
	 * @param int  $job_id Job ID.
	 * @param bool $run_immediately Run synchronously (admin fallback).
	 * @return array|WP_Error Formatted job.
	 */
	public function retry_job( $job_id, $run_immediately = false ) {
		$job = $this->repository->get_job( $job_id );
		if ( ! $job ) {
			return new \WP_Error( 'esm_job_not_found', __( 'Provisioning job not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$store = $this->repository->get_store( (int) $job->store_id );
		if ( ! $this->current_user_can_access_store( $store ) ) {
			return new \WP_Error( 'esm_job_forbidden', __( 'You cannot retry this job.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		if ( 'completed' === $job->status ) {
			return $this->format_job( $job );
		}

		$this->repository->reset_incomplete_steps( $job_id );
		$this->repository->update_job(
			$job_id,
			array(
				'status'        => 'queued',
				'error_code'    => null,
				'error_message' => null,
				'lock_token'    => null,
				'locked_at'     => null,
				'queued_at'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		if ( $store && in_array( $store->status, array( 'failed', 'provisioning' ), true ) ) {
			$this->repository->update_store( (int) $store->id, array( 'status' => 'provisioning' ) );
		}

		if ( $run_immediately ) {
			$result = $this->process_job( $job_id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} else {
			$this->schedule_job( $job_id );
		}

		return $this->format_job( $this->repository->get_job( $job_id ) );
	}

	/**
	 * Generate (or resume generation of) an existing store.
	 *
	 * @param int  $store_id Store ID.
	 * @param bool $run_immediately Run synchronously.
	 * @return array|WP_Error {store, job}.
	 */
	public function generate_store( $store_id, $run_immediately = false ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$latest = $this->repository->get_latest_job_for_store( $store_id );
		if ( $latest && 'completed' === $latest->status ) {
			return array(
				'store' => $this->format_store( $store ),
				'job'   => $this->format_job( $latest ),
			);
		}
		if ( $latest && 'failed' === $latest->status ) {
			$job = $this->retry_job( (int) $latest->id, $run_immediately );
			if ( is_wp_error( $job ) ) {
				return $job;
			}
			return array(
				'store' => $this->format_store( $this->repository->get_store( $store_id ) ),
				'job'   => $job,
			);
		}
		$job = $this->queue_job( $store_id );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		if ( $run_immediately ) {
			$result = $this->process_job( (int) $job->id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$job = $this->repository->get_job( (int) $job->id );
		} else {
			$this->schedule_job( (int) $job->id );
		}
		return array(
			'store' => $this->format_store( $this->repository->get_store( $store_id ) ),
			'job'   => $this->format_job( $job ),
		);
	}

	// -----------------------------------------------------------------
	// Job execution.
	// -----------------------------------------------------------------

	/**
	 * Run a provisioning job to completion (or first failure).
	 *
	 * @param int $job_id Job ID.
	 * @return array|WP_Error Formatted job on success.
	 */
	public function process_job( $job_id ) {
		$job = $this->repository->get_job( $job_id );
		if ( ! $job ) {
			return new \WP_Error( 'esm_job_not_found', __( 'Provisioning job not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( 'completed' === $job->status ) {
			return $this->format_job( $job );
		}

		$token = function_exists( 'wp_generate_password' )
			? wp_generate_password( 32, false )
			: bin2hex( random_bytes( 16 ) );
		if ( ! $this->repository->claim_job_lock( $job_id, $token ) ) {
			return new \WP_Error( 'esm_job_locked', __( 'This website is already being generated.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}

		$store = $this->repository->get_store( (int) $job->store_id );
		if ( ! $store ) {
			$this->repository->release_job_lock( $job_id, $token );
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$payload = json_decode( (string) $job->payload_json, true );
		$payload = is_array( $payload ) ? $payload : array();
		$answers = isset( $payload['answers'] ) && is_array( $payload['answers'] ) ? $payload['answers'] : array();

		$ctx = array(
			'job'              => $job,
			'store'            => $store,
			'payload'          => $payload,
			'answers'          => $answers,
			'manifest'         => TemplatePackage::manifest( $store->template_slug ),
			'package_settings' => TemplatePackage::package_json( $store->template_slug, 'data/settings.json' ),
			'blog_id'          => $store->blog_id ? (int) $store->blog_id : 0,
			'page_ids'         => array(),
			'category_ids'     => array(),
			'navigation_ids'   => array(),
			'health'           => null,
		);

		$steps = self::steps();
		$this->repository->ensure_steps( $job_id, $steps );
		$this->repository->update_job(
			$job_id,
			array(
				'status'      => 'running',
				'attempts'    => (int) $job->attempts + 1,
				'started_at'  => $job->started_at ? $job->started_at : gmdate( 'Y-m-d H:i:s' ),
				'total_steps' => count( $steps ),
			)
		);
		$this->repository->update_store( (int) $store->id, array( 'status' => 'provisioning' ) );

		$step_states = array();
		foreach ( $this->repository->list_steps( $job_id ) as $row ) {
			$step_states[ $row->step_key ] = $row->status;
		}

		$completed = 0;
		foreach ( $steps as $step_key => $label ) {
			if ( isset( $step_states[ $step_key ] ) && in_array( $step_states[ $step_key ], array( 'completed', 'skipped' ), true ) ) {
				$completed++;
				// Rehydrate context a skipped step would have produced.
				if ( 'create_site' === $step_key && ! $ctx['blog_id'] ) {
					$fresh = $this->repository->get_store( (int) $store->id );
					if ( $fresh && $fresh->blog_id ) {
						$ctx['store']   = $fresh;
						$ctx['blog_id'] = (int) $fresh->blog_id;
					}
				}
				continue;
			}

			$this->repository->heartbeat_job( $job_id, $token );
			$this->repository->update_job(
				$job_id,
				array(
					'current_step'     => $step_key,
					'completed_steps'  => $completed,
					'progress_percent' => self::progress_percent( $completed, count( $steps ) ),
				)
			);
			$step_row = null;
			foreach ( $this->repository->list_steps( $job_id ) as $row ) {
				if ( $row->step_key === $step_key ) {
					$step_row = $row;
					break;
				}
			}
			$this->repository->update_step(
				$job_id,
				$step_key,
				array(
					'status'     => 'running',
					'attempts'   => ( $step_row ? (int) $step_row->attempts : 0 ) + 1,
					'started_at' => gmdate( 'Y-m-d H:i:s' ),
					'message'    => $label,
				)
			);

			try {
				$result = $this->run_step( $step_key, $ctx );
			} catch ( \Throwable $error ) {
				$this->repository->update_step(
					$job_id,
					$step_key,
					array(
						'status'       => 'failed',
						'message'      => $error->getMessage(),
						'completed_at' => gmdate( 'Y-m-d H:i:s' ),
					)
				);
				$this->repository->update_job(
					$job_id,
					array(
						'status'           => 'failed',
						'current_step'     => $step_key,
						'completed_steps'  => $completed,
						'progress_percent' => self::progress_percent( $completed, count( $steps ) ),
						'error_code'       => 'step_failed:' . $step_key,
						'error_message'    => $error->getMessage(),
					)
				);
				$this->repository->update_store( (int) $store->id, array( 'status' => 'failed' ) );
				$this->repository->release_job_lock( $job_id, $token );
				if ( $this->logger ) {
					$this->logger->error(
						'website.provisioning_failed',
						'Website provisioning step failed.',
						array(
							'store_id' => (int) $store->id,
							'job_id'   => (int) $job_id,
							'step'     => $step_key,
							'error'    => $error->getMessage(),
						),
						(int) $ctx['blog_id']
					);
				}
				do_action( 'ecommerce_saas_manager_website_provisioning_failed', (int) $store->id, (int) $job_id, $step_key, $error );
				return new \WP_Error(
					'esm_provisioning_failed',
					$error->getMessage(),
					array(
						'status'   => 500,
						'step'     => $step_key,
						'store_id' => (int) $store->id,
						'job_id'   => (int) $job_id,
					)
				);
			}

			// A step reports itself skipped only with a string reason;
			// numeric counts (e.g. skipped products) are normal results.
			$skipped = is_array( $result ) && isset( $result['skipped'] ) && is_string( $result['skipped'] );
			$this->repository->update_step(
				$job_id,
				$step_key,
				array(
					'status'       => $skipped ? 'skipped' : 'completed',
					'message'      => $skipped ? (string) $result['skipped'] : $label,
					'context_json' => wp_json_encode( is_array( $result ) ? $result : array() ),
					'completed_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			$completed++;
			$this->repository->update_job(
				$job_id,
				array(
					'completed_steps'  => $completed,
					'progress_percent' => self::progress_percent( $completed, count( $steps ) ),
				)
			);
		}

		// Reconcile the finished status even for a build that was
		// already in flight when default-Draft shipped: a new
		// website must not end public just because its publish
		// step ran before the deploy.
		$this->finalize_built_store_status( $this->repository->get_store( (int) $store->id ) );
		$store = $this->repository->get_store( (int) $store->id );
		$this->repository->update_job(
			$job_id,
			array(
				'status'           => 'completed',
				'current_step'     => null,
				'completed_steps'  => count( $steps ),
				'progress_percent' => 100,
				'completed_at'     => gmdate( 'Y-m-d H:i:s' ),
				'result_json'      => wp_json_encode(
					array(
						'store_id'    => (int) $store->id,
						'site_id'     => $store->blog_id ? (int) $store->blog_id : null,
						'preview_url' => $this->store_url( $store ),
						'healthy'     => isset( $ctx['health']['healthy'] ) ? (bool) $ctx['health']['healthy'] : null,
					)
				),
			)
		);
		$this->repository->release_job_lock( $job_id, $token );

		if ( $this->logger ) {
			$this->logger->audit(
				'website.provisioning_completed',
				'Website provisioning completed; store status is ' . $store->status . '.',
				array(
					'store_id'  => (int) $store->id,
					'job_id'    => (int) $job_id,
					'blog_id'   => $store->blog_id ? (int) $store->blog_id : 0,
					'subdomain' => $store->subdomain,
				),
				$store->blog_id ? (int) $store->blog_id : 0
			);
		}
		do_action( 'ecommerce_saas_manager_website_provisioned', (int) $store->id, (int) $job_id );

		return $this->format_job( $this->repository->get_job( $job_id ) );
	}

	/**
	 * Dispatch one step. Site-scoped steps run inside switch_to_blog
	 * with try/finally restore.
	 *
	 * @param string $step_key Step key.
	 * @param array  $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException On step failure.
	 */
	private function run_step( $step_key, &$ctx ) {
		$network_steps = array(
			'validate_request'   => 'step_validate_request',
			'reserve_subdomain'  => 'step_reserve_subdomain',
			'create_site'        => 'step_create_site',
			'mark_preview_ready' => 'step_mark_preview_ready',
			'send_notifications' => 'step_send_notifications',
		);
		if ( isset( $network_steps[ $step_key ] ) ) {
			$method = $network_steps[ $step_key ];
			return $this->$method( $ctx );
		}

		if ( ! $ctx['blog_id'] ) {
			throw new \RuntimeException( __( 'The website has not been created yet.', 'ecommerce-saas-manager' ) );
		}
		$method = 'step_' . $step_key;
		if ( ! method_exists( $this, $method ) ) {
			throw new \RuntimeException(
				sprintf(
					/* translators: %s: step key. */
					__( 'Unknown provisioning step "%s".', 'ecommerce-saas-manager' ),
					$step_key
				)
			);
		}

		switch_to_blog( (int) $ctx['blog_id'] );
		try {
			return $this->$method( $ctx );
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Step: re-validate owner/subscription/quota/type/template.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When validation fails.
	 */
	private function step_validate_request( &$ctx ) {
		$store = $ctx['store'];
		if ( ! get_userdata( (int) $store->owner_id ) ) {
			throw new \RuntimeException( __( 'The business owner account no longer exists.', 'ecommerce-saas-manager' ) );
		}
		// Template demo sites are platform showcases with no
		// subscription: skip entitlement + quota for them only.
		$is_demo      = self::is_demo_store( $store );
		$subscription = $store->subscription_id ? $this->subscriptions->get( (int) $store->subscription_id ) : null;
		if ( ! $is_demo && ( ! $subscription || ! $this->entitlements->subscription_is_entitled( $subscription ) ) ) {
			throw new \RuntimeException( __( 'The subscription is not active. Renew it before generating the website.', 'ecommerce-saas-manager' ) );
		}
		$limit = $is_demo ? null : $this->plan_limit_value( $store, 'websites' );
		$count = $store->subscription_id ? $this->repository->count_stores_for_subscription( (int) $store->subscription_id, self::$quota_statuses ) : 0;
		if ( null !== $limit && $count > $limit ) {
			throw new \RuntimeException( __( 'This plan already covers its website. Add another website with its own plan.', 'ecommerce-saas-manager' ) );
		}
		if ( $store->website_type_id ) {
			$type = $this->website_types->get_type( (int) $store->website_type_id );
			if ( ! $type || 'active' !== $type->status ) {
				throw new \RuntimeException( __( 'The selected website type is not available.', 'ecommerce-saas-manager' ) );
			}
		}
		$template = $this->website_types->get_template_by_slug( $store->template_slug );
		if ( ! $template || 'active' !== $template->status || ! TemplatePackage::exists( $store->template_slug ) ) {
			throw new \RuntimeException( __( 'The selected website template is not available.', 'ecommerce-saas-manager' ) );
		}
		$ctx['manifest'] = TemplatePackage::manifest( $store->template_slug );
		return array(
			'owner_id'        => (int) $store->owner_id,
			'subscription_id' => $subscription ? (int) $subscription->id : null,
			'demo'            => $is_demo,
			'website_limit'   => $limit,
			'website_count'   => $count,
		);
	}

	/**
	 * Step: reserve/confirm the subdomain.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When the subdomain is unusable.
	 */
	private function step_reserve_subdomain( &$ctx ) {
		$check = self::validate_subdomain( $ctx['store']->subdomain );
		if ( ! $check['valid'] ) {
			throw new \RuntimeException( __( 'The website address is not valid.', 'ecommerce-saas-manager' ) );
		}
		$other = $this->repository->get_store_by_subdomain( $check['subdomain'] );
		if ( $other && (int) $other->id !== (int) $ctx['store']->id ) {
			throw new \RuntimeException( __( 'That website address is already taken.', 'ecommerce-saas-manager' ) );
		}
		if ( ! $ctx['store']->blog_id && $this->subdomain_taken_by_site( $check['subdomain'] ) ) {
			throw new \RuntimeException( __( 'That website address is already taken.', 'ecommerce-saas-manager' ) );
		}
		return array( 'subdomain' => $check['subdomain'] );
	}

	/**
	 * Step: create the multisite site (idempotent by subdomain).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When site creation fails.
	 */
	private function step_create_site( &$ctx ) {
		$store = $ctx['store'];
		if ( $store->blog_id && get_site( (int) $store->blog_id ) ) {
			$ctx['blog_id'] = (int) $store->blog_id;
			return array( 'site_id' => $ctx['blog_id'], 'existing' => true );
		}
		if ( ! is_multisite() ) {
			throw new \RuntimeException( __( 'WordPress Multisite is required to generate websites.', 'ecommerce-saas-manager' ) );
		}
		if ( ! function_exists( 'wpmu_create_blog' ) ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
		}

		$network = get_network();
		$domain  = $store->subdomain . '.' . $network->domain;
		$path    = $network->path ? $network->path : '/';

		$existing = get_site_by_path( $domain, $path );
		if ( $existing ) {
			$blog_id = (int) $existing->blog_id;
		} else {
			$blog_id = wpmu_create_blog(
				$domain,
				$path,
				$store->name,
				(int) $store->owner_id,
				array( 'public' => 0 ),
				(int) $network->id
			);
			if ( is_wp_error( $blog_id ) ) {
				throw new \RuntimeException( $blog_id->get_error_message() );
			}
			$blog_id = (int) $blog_id;
		}

		$this->repository->update_store( (int) $store->id, array( 'blog_id' => $blog_id ) );
		$ctx['store']   = $this->repository->get_store( (int) $store->id );
		$ctx['blog_id'] = $blog_id;

		return array( 'site_id' => $blog_id, 'domain' => $domain );
	}

	/**
	 * Finished status for a store being built right now.
	 *
	 * @param object|null $store Store row.
	 * @return string preview|published
	 */
	private function built_status_for_store( $store ) {
		if ( ! $store ) {
			return 'preview';
		}
		if ( self::is_demo_store( $store ) ) {
			return 'published';
		}
		$subscription = ! empty( $store->subscription_id )
			? $this->subscriptions->get( (int) $store->subscription_id )
			: null;
		return self::built_store_status( $subscription ? (string) $subscription->status : '' );
	}

	/**
	 * Apply the finished built status to a store: new customer builds
	 * stay Draft (preview, blog_public 0, noindex, owner/staff/
	 * Network Admin only) until the owner clicks Publish Live;
	 * only template demos go live automatically. The built-
	 * draft marker records that it has never been published.
	 *
	 * @param object|null $store Store row.
	 * @return object|null Fresh store row.
	 */
	private function finalize_built_store_status( $store ) {
		if ( ! $store ) {
			return null;
		}
		$metadata = json_decode( (string) ( $store->metadata_json ?? '' ), true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		// A deleted Draft stays deleted; never resurrect it here.
		if ( ! empty( $metadata['soft_deleted_at'] ) || ! empty( $metadata['network_deleted_at'] ) ) {
			return $store;
		}
		$status = $this->built_status_for_store( $store );
		$now    = gmdate( 'Y-m-d H:i:s' );
		if ( 'preview' === $status ) {
			if ( empty( $metadata['built_draft_at'] ) && empty( $metadata['trial_draft_at'] ) ) {
				$metadata['built_draft_at'] = $now;
			}
		} else {
			unset( $metadata['built_draft_at'], $metadata['trial_draft_at'] );
		}
		$this->repository->update_store(
			(int) $store->id,
			array(
				'status'           => $status,
				'published_at'     => 'published' === $status
					? ( ! empty( $store->published_at ) ? $store->published_at : $now )
					: null,
				'last_activity_at' => $now,
				'metadata_json'    => wp_json_encode( $metadata ),
			)
		);
		if ( ! empty( $store->blog_id ) ) {
			update_blog_option( (int) $store->blog_id, 'blog_public', 'published' === $status ? 1 : 0 );
			update_blog_option( (int) $store->blog_id, 'ecommerce_saas_manager_store_status', $status );
			$this->sync_visibility_options( (int) $store->blog_id, $status );
			$this->purge_blog_page_cache( (int) $store->blog_id );
		}
		return $this->repository->get_store( (int) $store->id );
	}

	/**
	 * Step: finish the built website as Draft by default;
	 * the owner clicks Publish Live to make it public.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_mark_preview_ready( &$ctx ) {
		$ctx['store'] = $this->finalize_built_store_status( $ctx['store'] );
		return array(
			'status'      => $ctx['store'] ? (string) $ctx['store']->status : 'preview',
			'draft'       => $ctx['store'] && 'preview' === $ctx['store']->status,
			'preview_url' => $this->store_url( $ctx['store'] ),
		);
	}

	/**
	 * Step: fire notification hooks (email system arrives later).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_send_notifications( &$ctx ) {
		do_action(
			'ecommerce_saas_manager_notification',
			'website_generation_completed',
			array(
				'store_id'    => (int) $ctx['store']->id,
				'owner_id'    => (int) $ctx['store']->owner_id,
				'website_url' => $this->store_url( $ctx['store'] ),
				'preview_url' => $this->preview_link( $ctx['store'] ),
			)
		);
		return array( 'notification' => 'website_generation_completed' );
	}

	// -----------------------------------------------------------------
	// Preview / publish / lifecycle.
	// -----------------------------------------------------------------

	/**
	 * Live custom domain for a store, or '' when the custom
	 * domain is still pending DNS/server setup. Only an
	 * active (server-ready) custom domain counts as live;
	 * pending domains keep the Shopeyai subdomain primary
	 * so nothing breaks before DNS/vhost/SSL are ready.
	 *
	 * @param object|null $store Store row.
	 * @return string Apex domain, e.g. yourstore.com.
	 */
	public static function live_custom_domain( $store ) {
		if ( ! $store ) {
			return '';
		}
		$metadata = json_decode( is_scalar( $store->metadata_json ?? '' ) ? (string) $store->metadata_json : '', true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$state    = isset( $metadata['custom_domain_state'] ) && is_array( $metadata['custom_domain_state'] )
			? $metadata['custom_domain_state'] : array();
		$domain   = '';
		if ( ! empty( $state['domain'] ) ) {
			if ( 'active' !== ( isset( $state['status'] ) ? (string) $state['status'] : '' ) ) {
				return '';
			}
			$domain = (string) $state['domain'];
		} elseif ( ! empty( $store->custom_domain ) ) {
			// Legacy column-only domain counts as active.
			$domain = (string) $store->custom_domain;
		}
		$domain = strtolower( trim( $domain ) );
		$domain = preg_replace( '#^https?://#', '', $domain );
		$domain = preg_replace( '~[/?#].*$~', '', $domain );
		$domain = preg_replace( '#:\d+$#', '', $domain );
		if ( 0 === strpos( $domain, 'www.' ) ) {
			$domain = substr( $domain, 4 );
		}
		if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+(?:[a-z]{2,}|xn--[a-z0-9-]+)$/', $domain ) ) {
			return '';
		}
		return $domain;
	}

	/**
	 * Custom-domain page URL for a store (dashboard section).
	 *
	 * @param int $store_id Store ID.
	 * @return string
	 */
	public static function custom_domain_page_url( $store_id ) {
		$slug = function_exists( 'apply_filters' ) ? apply_filters( 'esm_owner_dashboard_slug', 'dashboard' ) : 'dashboard';
		return add_query_arg(
			array(
				'section'  => 'custom-domain',
				'store_id' => (int) $store_id,
				'from'     => 'publish',
			),
			home_url( '/' . $slug . '/' )
		);
	}

	/**
	 * Custom domain is mandatory to go Live (owner rule
	 * 2026-12-18): no subdomain publish, no skip. Only an
	 * active/connected custom domain lets a real store
	 * publish. Template demos and platform admins are
	 * exempt (demos stay live on their subdomain).
	 *
	 * @param object $store Store row.
	 * @return \WP_Error|null Error when publish is blocked.
	 */
	public function publish_custom_domain_gate( $store ) {
		if ( ! $store || self::is_demo_store( $store ) || $this->current_user_is_platform_admin() ) {
			return null;
		}
		if ( '' !== self::live_custom_domain( $store ) ) {
			return null;
		}
		return new \WP_Error(
			'esm_custom_domain_required',
			__( 'Connect your custom domain first — a custom domain is required to publish your website live. Your website stays Draft on its subdomain until your custom domain is connected.', 'ecommerce-saas-manager' ),
			array(
				'status'            => 409,
				'custom_domain_url' => self::custom_domain_page_url( (int) $store->id ),
			)
		);
	}

	/**
	 * Public URL of a store. A live (active/server-ready)
	 * custom domain is the primary live address; otherwise
	 * the Shopeyai subdomain is.
	 *
	 * @param object $store Store row.
	 * @return string
	 */
	public function store_url( $store ) {
		$custom_domain = self::live_custom_domain( $store );
		if ( '' !== $custom_domain ) {
			return 'https://' . $custom_domain . '/';
		}
		if ( $store && ! empty( $store->blog_id ) ) {
			return get_site_url( (int) $store->blog_id, '/' );
		}
		if ( $store && ! empty( $store->subdomain ) && is_multisite() ) {
			$network = get_network();
			return 'https://' . $store->subdomain . '.' . $network->domain . '/';
		}
		return home_url( '/' );
	}

	/**
	 * Signed, short-lived preview link for a store.
	 *
	 * @param object $store Store row.
	 * @param int    $ttl_seconds Link lifetime.
	 * @return string
	 */
	public function preview_link( $store, $ttl_seconds = 86400 ) {
		$expiry = time() + max( 300, (int) $ttl_seconds );
		$token  = $expiry . '.' . hash_hmac(
			'sha256',
			(int) $store->id . '|' . (int) $store->blog_id . '|' . $expiry,
			wp_salt()
		);
		return add_query_arg( 'saas_preview_token', $token, $this->store_url( $store ) );
	}

	/**
	 * Validate a signed preview token for a store.
	 *
	 * @param object $store Store row.
	 * @param string $token Token from the request.
	 * @return bool
	 */
	public function preview_token_is_valid( $store, $token ) {
		$parts = explode( '.', (string) $token, 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return false;
		}
		$expiry = (int) $parts[0];
		if ( $expiry < time() ) {
			return false;
		}
		$expected = hash_hmac(
			'sha256',
			(int) $store->id . '|' . (int) $store->blog_id . '|' . $expiry,
			wp_salt()
		);
		return hash_equals( $expected, $parts[1] );
	}

	/**
	 * Preview details for a store the current user may access.
	 *
	 * @param int $store_id Store ID.
	 * @return array|WP_Error
	 */
	public function preview_store( $store_id ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		return array(
			'store'        => $this->format_store( $store ),
			'preview_url'  => $this->preview_link( $store ),
			'website_url'  => $this->store_url( $store ),
			'dashboard_url' => $store->blog_id ? get_admin_url( (int) $store->blog_id ) : null,
		);
	}

	/**
	 * Health report for a store the current user may access.
	 *
	 * @param int $store_id Store ID.
	 * @return array|WP_Error
	 */
	public function health_store( $store_id ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $store->blog_id ) {
			return array(
				'healthy' => false,
				'checks'  => array(
					'site_exists' => array(
						'passed' => false,
						'label'  => __( 'Website exists', 'ecommerce-saas-manager' ),
					),
				),
			);
		}
		switch_to_blog( (int) $store->blog_id );
		try {
			return $this->run_health_checks( $store );
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Keep WooCommerce Site visibility in step with Manager
	 * status: Draft/preview = Coming soon (whole site), Live/
	 * published = Live. The top-bar button then reads Draft
	 * for Coming soon and Live for Live, like before.
	 *
	 * @param int    $blog_id Blog ID.
	 * @param string $status Manager store status.
	 */
	private function sync_visibility_options( $blog_id, $status ) {
		if ( ! $blog_id ) {
			return;
		}
		$draft = in_array( $status, array( 'preview', 'draft', 'provisioning', 'suspended', 'archived', 'failed', 'deleted' ), true );
		update_blog_option( (int) $blog_id, 'woocommerce_coming_soon', $draft ? 'yes' : 'no' );
		update_blog_option( (int) $blog_id, 'woocommerce_store_pages_only', 'no' );
	}

	/** Same sync for the current blog (inside switch_to_blog). */
	private function sync_visibility_options_current( $status ) {
		$draft = in_array( $status, array( 'preview', 'draft', 'provisioning', 'suspended', 'archived', 'failed', 'deleted' ), true );
		update_option( 'woocommerce_coming_soon', $draft ? 'yes' : 'no' );
		update_option( 'woocommerce_store_pages_only', 'no' );
	}

	/**
	 * Owner changed Site visibility in Shop Settings:
	 * Coming soon makes the website Draft, Live publishes it
	 * Live. Guarded against loops from our own sync writes
	 * and never resurrects a deleted website.
	 *
	 * @param mixed $old_value Old option value.
	 * @param mixed $value New option value.
	 */
	public function sync_status_from_coming_soon( $old_value, $value ) {
		static $syncing = false;
		if ( $syncing || ! is_multisite() || is_main_site() ) {
			return;
		}
		$store = $this->repository->get_store_by_blog_id( get_current_blog_id() );
		if ( ! $store ) {
			return;
		}
		$metadata = json_decode( (string) ( $store->metadata_json ?? '' ), true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( ! empty( $metadata['soft_deleted_at'] ) || ! empty( $metadata['network_deleted_at'] ) || 'deleted' === $store->status ) {
			return;
		}
		$draft = 'yes' === $value;
		if ( ! $draft && 'published' !== $store->status && $this->publish_custom_domain_gate( $store ) ) {
			// Custom domain mandatory for Live: keep Draft,
			// force Coming soon back on (no subdomain publish).
			$syncing = true;
			try {
				update_option( 'woocommerce_coming_soon', 'yes' );
				update_option( 'blog_public', 0 );
				update_option( 'ecommerce_saas_manager_store_status', 'preview' );
			} finally {
				$syncing = false;
			}
			return;
		}
		$status = $draft ? 'preview' : 'published';
		if ( $status === $store->status
			&& (string) get_option( 'ecommerce_saas_manager_store_status', '' ) === $status ) {
			return;
		}
		$syncing = true;
		try {
			$now = gmdate( 'Y-m-d H:i:s' );
			if ( $draft ) {
				$metadata['moved_to_draft_at'] = $now;
			} else {
				unset( $metadata['built_draft_at'], $metadata['trial_draft_at'], $metadata['moved_to_draft_at'] );
				$metadata['published_live_at'] = $now;
			}
			$this->repository->update_store(
				(int) $store->id,
				array(
					'status'           => $status,
					'published_at'     => $draft ? $store->published_at : ( ! empty( $store->published_at ) ? $store->published_at : $now ),
					'last_activity_at' => $now,
					'metadata_json'    => wp_json_encode( $metadata ),
				)
			);
			update_option( 'blog_public', $draft ? 0 : 1 );
			update_option( 'ecommerce_saas_manager_store_status', $status );
			update_option( 'woocommerce_store_pages_only', 'no' );
			$this->purge_blog_page_cache( get_current_blog_id() );
			if ( $this->logger ) {
				$this->logger->audit( $draft ? 'website.moved_to_draft' : 'website.published_live', $draft ? 'Coming soon selected: website is Draft.' : 'Live selected: website is Live.', array( 'store_id' => (int) $store->id ), get_current_blog_id() );
			}
		} catch ( \Throwable $e ) {
			error_log( 'Shopeyai coming-soon sync: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- failure visibility.
		} finally {
			$syncing = false;
		}
	}

	/**
	 * First save of the coming-soon option (add_option form).
	 *
	 * @param string $option Option name.
	 * @param mixed  $value New option value.
	 */
	public function sync_status_from_coming_soon_add( $option, $value ) {
		$this->sync_status_from_coming_soon( '', $value );
	}

	/**
	 * Owner saved Shop Settings > Site visibility: apply the
	 * choice they just saved (Live = Live status, Coming
	 * soon = Draft), even when the saved value equals the
	 * stored one and the option-change hook did not fire.
	 * Restricted to that tab so saving any other settings
	 * page can never auto-switch Live to Draft.
	 */
	public function sync_status_from_visibility_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce verified its settings nonce before this save hook.
		$tab = isset( $_REQUEST['tab'] ) ? sanitize_key( wp_unslash( $_REQUEST['tab'] ) ) : '';
		if ( 'site-visibility' !== $tab || ! is_multisite() || is_main_site() ) {
			return;
		}
		$value = get_option( 'woocommerce_coming_soon', 'no' );
		$this->sync_status_from_coming_soon( '', is_scalar( $value ) ? (string) $value : 'no' );
	}

	/**
	 * Owner clicked Publish Live: make a Draft website public
	 * in one click (status Live/published, indexable, cache
	 * purged). This is the explicit go-live action for the
	 * default-Draft build; no checklist blocks it, but the
	 * subscription must still be entitled (trial or paid) and
	 * a soft-deleted/network-deleted site can never go live
	 * this way. Platform admins may publish a demo/no-sub store.
	 *
	 * @param int $store_id Store ID.
	 * @return array|WP_Error Formatted store.
	 */
	public function publish_live_store( $store_id ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $store->blog_id ) {
			return new \WP_Error( 'esm_store_not_generated', __( 'Generate the website before publishing it.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		$metadata = json_decode( (string) ( $store->metadata_json ?? '' ), true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( ! empty( $metadata['soft_deleted_at'] ) || ! empty( $metadata['network_deleted_at'] ) ) {
			return new \WP_Error( 'esm_store_deleted', __( 'Restore this website before publishing it live.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		if ( 'published' === $store->status ) {
			return $this->format_store( $store );
		}
		if ( ! in_array( $store->status, array( 'preview', 'draft', 'active', 'trial' ), true ) ) {
			return new \WP_Error( 'esm_store_not_publishable', __( 'Only a Draft website can be published live.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		$domain_gate = $this->publish_custom_domain_gate( $store );
		if ( $domain_gate ) {
			return $domain_gate;
		}
		if ( ! self::is_demo_store( $store ) && ! $this->current_user_is_platform_admin() ) {
			$subscription = ! empty( $store->subscription_id ) ? $this->subscriptions->get( (int) $store->subscription_id ) : null;
			if ( ! $subscription || ! $this->entitlements->subscription_is_entitled( $subscription ) ) {
				return new \WP_Error( 'esm_subscription_inactive', __( 'Renew your plan before publishing this website live.', 'ecommerce-saas-manager' ), array( 'status' => 402 ) );
			}
		}
		return $this->do_publish_live( $store, $metadata, 'Draft website published live by owner click.' );
	}

	/**
	 * System auto-publish (v1.20.227): called by the custom
	 * domain automation after CyberPanel alias + SSL + HTTPS
	 * are verified and the domain is Connected. No current
	 * user; safety gates still apply — blog exists, not
	 * deleted, publishable status, active custom domain
	 * required for real stores, subscription entitled unless
	 * demo. Owner/admin do nothing.
	 *
	 * @param int $store_id Store ID.
	 * @return array|WP_Error Formatted store.
	 */
	public function publish_live_store_system( $store_id ) {
		$store = $this->repository->get_store( (int) $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $store->blog_id ) {
			return new \WP_Error( 'esm_store_not_generated', __( 'Generate the website before publishing it.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		$metadata = json_decode( (string) ( $store->metadata_json ?? '' ), true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( ! empty( $metadata['soft_deleted_at'] ) || ! empty( $metadata['network_deleted_at'] ) ) {
			return new \WP_Error( 'esm_store_deleted', __( 'Restore this website before publishing it live.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		if ( 'published' === $store->status ) {
			return $this->format_store( $store );
		}
		if ( ! in_array( $store->status, array( 'preview', 'draft', 'active', 'trial' ), true ) ) {
			return new \WP_Error( 'esm_store_not_publishable', __( 'Only a Draft website can be published live.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		if ( ! self::is_demo_store( $store ) && '' === self::live_custom_domain( $store ) ) {
			return new \WP_Error(
				'esm_custom_domain_required',
				__( 'Connect your custom domain first — a custom domain is required to publish your website live.', 'ecommerce-saas-manager' ),
				array( 'status' => 409, 'custom_domain_url' => self::custom_domain_page_url( (int) $store->id ) )
			);
		}
		if ( ! self::is_demo_store( $store ) ) {
			$subscription = ! empty( $store->subscription_id ) ? $this->subscriptions->get( (int) $store->subscription_id ) : null;
			if ( ! $subscription || ! $this->entitlements->subscription_is_entitled( $subscription ) ) {
				return new \WP_Error( 'esm_subscription_inactive', __( 'Renew your plan before publishing this website live.', 'ecommerce-saas-manager' ), array( 'status' => 402 ) );
			}
		}
		return $this->do_publish_live( $store, $metadata, 'Website auto-published Live after custom domain connected (CyberPanel alias + SSL verified).' );
	}

	/**
	 * Shared publish steps for owner click + system auto-publish.
	 *
	 * @param object $store         Store row.
	 * @param array  $metadata      Decoded store metadata.
	 * @param string $audit_message Audit log message.
	 * @return array Formatted store.
	 */
	private function do_publish_live( $store, $metadata, $audit_message ) {
		$now = gmdate( 'Y-m-d H:i:s' );
		unset( $metadata['built_draft_at'], $metadata['trial_draft_at'] );
		$metadata['published_live_at'] = $now;
		$this->repository->update_store(
			(int) $store->id,
			array(
				'status'           => 'published',
				'published_at'     => ! empty( $store->published_at ) ? $store->published_at : $now,
				'last_activity_at' => $now,
				'metadata_json'    => wp_json_encode( $metadata ),
			)
		);
		update_blog_option( (int) $store->blog_id, 'blog_public', 1 );
		update_blog_option( (int) $store->blog_id, 'ecommerce_saas_manager_store_status', 'published' );
		$this->sync_visibility_options( (int) $store->blog_id, 'published' );
		$this->purge_blog_page_cache( (int) $store->blog_id );
		if ( $this->logger ) {
			$this->logger->audit( 'website.published_live', $audit_message, array( 'store_id' => (int) $store->id ), (int) $store->blog_id );
		}
		do_action( 'ecommerce_saas_manager_notification', 'website_published', array( 'store_id' => (int) $store->id, 'owner_id' => (int) $store->owner_id, 'website_url' => $this->store_url( $store ) ) );
		do_action( 'ecommerce_saas_manager_website_published', (int) $store->id );
		return $this->format_store( $this->repository->get_store( (int) $store->id ) );
	}

	/**
	 * Publish a preview store after the section 58 checklist passes.
	 *
	 * @param int   $store_id Store ID.
	 * @param array $confirmations Owner confirmations (prices_confirmed,
	 *                             stock_confirmed, sample_products_reviewed,
	 *                             tax_confirmed, legal_reviewed, catalog_only).
	 * @return array|WP_Error {store, checklist}
	 */
	public function publish_store( $store_id, $confirmations = array() ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $store->blog_id ) {
			return new \WP_Error( 'esm_store_not_generated', __( 'Generate the website before publishing it.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		if ( 'published' === $store->status ) {
			return array( 'store' => $this->format_store( $store ), 'checklist' => null );
		}
		if ( ! in_array( $store->status, array( 'preview', 'active', 'trial' ), true ) ) {
			return new \WP_Error( 'esm_store_not_publishable', __( 'Only a preview website can be published.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		$domain_gate = $this->publish_custom_domain_gate( $store );
		if ( $domain_gate ) {
			return $domain_gate;
		}

		$confirmations = $this->strip_secrets( is_array( $confirmations ) ? $confirmations : array() );
		switch_to_blog( (int) $store->blog_id );
		try {
			$facts     = $this->publishing_facts( $store, $confirmations );
			$checklist = self::checklist_evaluate( $facts );
			if ( ! $checklist['ready'] ) {
				return new \WP_Error(
					'esm_publish_checklist_failed',
					__( 'The publishing checklist is not complete yet.', 'ecommerce-saas-manager' ),
					array(
						'status'    => 422,
						'checklist' => $checklist,
					)
				);
			}
			// Persist owner confirmations for later publishes.
			if ( ! empty( $confirmations['prices_confirmed'] ) ) {
				update_option( 'ecommerce_saas_manager_prices_confirmed', 'yes' );
			}
			if ( ! empty( $confirmations['stock_confirmed'] ) ) {
				update_option( 'ecommerce_saas_manager_stock_confirmed', 'yes' );
			}
			if ( ! empty( $confirmations['sample_products_reviewed'] ) ) {
				update_option( 'ecommerce_saas_manager_sample_reviewed', 'yes' );
			}
			if ( ! empty( $confirmations['tax_confirmed'] ) ) {
				update_option( 'ecommerce_saas_manager_tax_confirmed', 'yes' );
			}
			update_option( 'blog_public', 1 );
			update_option( 'ecommerce_saas_manager_store_status', 'published' );
			$this->sync_visibility_options_current( 'published' );
			if ( function_exists( 'wp_cache_flush' ) ) {
				wp_cache_flush();
			}
		} finally {
			restore_current_blog();
		}

		$store_metadata = json_decode( (string) ( $store->metadata_json ?? '' ), true );
		$store_metadata = is_array( $store_metadata ) ? $store_metadata : array();
		unset( $store_metadata['built_draft_at'], $store_metadata['trial_draft_at'] );
		$this->repository->update_store(
			(int) $store->id,
			array(
				'status'           => 'published',
				'published_at'     => gmdate( 'Y-m-d H:i:s' ),
				'last_activity_at' => gmdate( 'Y-m-d H:i:s' ),
				'metadata_json'    => wp_json_encode( $store_metadata ),
			)
		);
		$this->purge_blog_page_cache( (int) $store->blog_id );
		if ( $this->logger ) {
			$this->logger->audit( 'website.published', 'Website published.', array( 'store_id' => (int) $store->id ), (int) $store->blog_id );
		}
		do_action( 'ecommerce_saas_manager_notification', 'website_published', array( 'store_id' => (int) $store->id, 'owner_id' => (int) $store->owner_id, 'website_url' => $this->store_url( $store ) ) );
		do_action( 'ecommerce_saas_manager_website_published', (int) $store->id );

		return array(
			'store'     => $this->format_store( $this->repository->get_store( $store_id ) ),
			'checklist' => $checklist,
		);
	}

	/**
	 * Move a published store back to preview (coming-soon + noindex).
	 *
	 * @param int $store_id Store ID.
	 * @return array|WP_Error Formatted store.
	 */
	public function unpublish_store( $store_id ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( $store->blog_id ) {
			switch_to_blog( (int) $store->blog_id );
			try {
				update_option( 'blog_public', 0 );
				update_option( 'ecommerce_saas_manager_store_status', 'preview' );
				$this->sync_visibility_options_current( 'preview' );
			} finally {
				restore_current_blog();
			}
		}
		$this->repository->update_store( (int) $store->id, array( 'status' => 'preview' ) );
		$this->purge_blog_page_cache( (int) $store->blog_id );
		return $this->format_store( $this->repository->get_store( $store_id ) );
	}

	/**
	 * Soft-delete metadata (pure): mark deleted, remember the
	 * status to restore to. Backend site/data are kept.
	 *
	 * @param array  $metadata Existing metadata.
	 * @param string $status Current store status.
	 * @param int    $user_id Actor user ID.
	 * @param string $now UTC datetime.
	 * @param string $via owner|network_admin (who deleted it).
	 * @return array
	 */
	public static function soft_delete_metadata( $metadata, $status, $user_id, $now, $via = 'owner' ) {
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( empty( $metadata['soft_deleted_at'] ) ) {
			$metadata['status_before_soft_delete'] = (string) $status;
		}
		$metadata['soft_deleted_at']  = (string) $now;
		$metadata['soft_deleted_by']  = (int) $user_id;
		$metadata['soft_deleted_via'] = in_array( $via, array( 'network_admin', 'admin' ), true ) ? 'network_admin' : 'owner';
		return $metadata;
	}

	/**
	 * Whether a store must be hidden from its owner's dashboard
	 * (pure). Admin/network deletes are hidden; the owner's own
	 * soft delete stays visible as Draft so they can restore it.
	 * A store whose blog was permanently deleted from Network
	 * Admin (blog gone) is always hidden.
	 *
	 * @param array  $metadata Store metadata.
	 * @param int    $owner_id Store owner user ID.
	 * @param string $status Store status.
	 * @param bool   $blog_exists False when the blog no longer exists.
	 * @return bool
	 */
	public static function store_hidden_from_owner( $metadata, $owner_id, $status = '', $blog_exists = true ) {
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( ! $blog_exists || 'deleted' === (string) $status ) {
			return true;
		}
		if ( ! empty( $metadata['network_deleted_at'] ) || ! empty( $metadata['admin_deleted_at'] ) ) {
			return true;
		}
		if ( empty( $metadata['soft_deleted_at'] ) ) {
			return false;
		}
		if ( isset( $metadata['soft_deleted_via'] ) && 'network_admin' === $metadata['soft_deleted_via'] ) {
			return true;
		}
		// Legacy rows (no via): deleted by someone other than
		// the owner = admin delete, hide it.
		$by = isset( $metadata['soft_deleted_by'] ) ? (int) $metadata['soft_deleted_by'] : 0;
		return $by > 0 && $by !== (int) $owner_id;
	}

	/**
	 * Whether a store is public/live (pure).
	 *
	 * Default stores are public: published, active and trial
	 * stores (and a site with no store record / no status yet)
	 * stay live for everyone — they are never made Draft by
	 * default. Only a site the owner/admin moved to Draft
	 * (preview/draft status, soft-delete marker, or the site's
	 * own preview/soft-deleted options) and other non-live
	 * states (provisioning, suspended, archived, failed,
	 * deleted) are hidden from the public; the owner, store
	 * staff and Network Admin can still view them logged in.
	 *
	 * @param string $status Store row status.
	 * @param array  $metadata Store metadata.
	 * @param string $site_status Site option status mirror.
	 * @param string $soft_deleted_at Site option soft-delete marker.
	 * @return bool
	 */
	public static function store_is_public( $status, $metadata = array(), $site_status = '', $soft_deleted_at = '' ) {
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( ! empty( $metadata['soft_deleted_at'] )
			|| ! empty( $metadata['network_deleted_at'] )
			|| ! empty( $metadata['admin_deleted_at'] )
			|| '' !== trim( (string) $soft_deleted_at ) ) {
			return false;
		}
		$site_status = strtolower( trim( (string) $site_status ) );
		if ( in_array( $site_status, array( 'preview', 'draft', 'provisioning', 'suspended', 'archived', 'failed', 'deleted' ), true ) ) {
			return false;
		}
		$status = strtolower( trim( (string) $status ) );
		if ( '' === $status ) {
			// Default site with no lifecycle status: public.
			return true;
		}
		return in_array( $status, array( 'published', 'active', 'trial' ), true );
	}

	/**
	 * Purge a store blog's page cache after a live/Draft
	 * transition, so a cached live homepage can never keep
	 * serving a Draft site to the public (and vice versa).
	 *
	 * @param int $blog_id Blog ID.
	 */
	private function purge_blog_page_cache( $blog_id ) {
		if ( ! $blog_id ) {
			return;
		}
		switch_to_blog( (int) $blog_id );
		try {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed hook.
			do_action( 'saas_purge_page_cache' );
			if ( function_exists( 'wp_cache_flush' ) ) {
				wp_cache_flush();
			}
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Status a soft-deleted store returns to on restore (pure).
	 *
	 * @param array       $metadata Store metadata.
	 * @param string|null $published_at Published datetime.
	 * @return string
	 */
	public static function restore_status_from_metadata( $metadata, $published_at = null ) {
		$previous = is_array( $metadata ) && ! empty( $metadata['status_before_soft_delete'] )
			? (string) $metadata['status_before_soft_delete'] : '';
		if ( in_array( $previous, array( 'published', 'active', 'trial', 'preview' ), true ) ) {
			return $previous;
		}
		return $published_at ? 'published' : 'preview';
	}

	/**
	 * Store record for a blog ID (null when none).
	 *
	 * @param int $blog_id Blog ID.
	 * @return object|null
	 */
	public function store_for_blog( $blog_id ) {
		return $this->repository->get_store_by_blog_id( (int) $blog_id );
	}

	/**
	 * Delete = soft delete only (user directive 2026-12-15):
	 * the site, products, orders and customers stay in the
	 * backend; the store is kept as Draft (preview status,
	 * coming-soon + noindex) so the owner can restore it live
	 * later. Never drops tables or the store record.
	 *
	 * @param int    $store_id Store ID.
	 * @param string $deleted_via owner|network_admin.
	 * @return array|WP_Error Formatted store.
	 */
	public function soft_delete_store( $store_id, $deleted_via = 'owner' ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$metadata = json_decode( (string) $store->metadata_json, true );
		$metadata = self::soft_delete_metadata(
			is_array( $metadata ) ? $metadata : array(),
			(string) $store->status,
			get_current_user_id(),
			gmdate( 'Y-m-d H:i:s' ),
			$deleted_via
		);
		if ( $store->blog_id ) {
			switch_to_blog( (int) $store->blog_id );
			try {
				update_option( 'blog_public', 0 );
				update_option( 'ecommerce_saas_manager_store_status', 'preview' );
				update_option( 'ecommerce_saas_manager_soft_deleted_at', $metadata['soft_deleted_at'] );
				$this->sync_visibility_options_current( 'preview' );
			} finally {
				restore_current_blog();
			}
		}
		$this->repository->update_store(
			(int) $store->id,
			array(
				'status'        => 'preview',
				'metadata_json' => wp_json_encode( $metadata ),
			)
		);
		$this->purge_blog_page_cache( (int) $store->blog_id );
		if ( $this->logger ) {
			$this->logger->audit( 'website.soft_deleted', 'Website soft-deleted to Draft (backend kept).', array( 'store_id' => (int) $store_id ), $store->blog_id ? (int) $store->blog_id : 0 );
		}
		return $this->format_store( $this->repository->get_store( $store_id ) );
	}

	/**
	 * Permanent delete from Network Admin (wp_delete_site):
	 * mark the store record deleted so it never shows in the
	 * owner's dashboard. The record itself is kept for admin
	 * history/billing; cloud-image cleanup runs separately.
	 *
	 * @param object|int $site WP_Site being deleted (or blog ID).
	 */
	public function mark_network_deleted_store( $site ) {
		$blog_id = is_object( $site ) ? (int) $site->blog_id : (int) $site;
		if ( $blog_id <= 1 ) {
			return;
		}
		$store = $this->repository->get_store_by_blog_id( $blog_id );
		if ( ! $store ) {
			return;
		}
		$metadata = json_decode( (string) $store->metadata_json, true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$metadata['network_deleted_at']  = gmdate( 'Y-m-d H:i:s' );
		$metadata['network_deleted_by']  = get_current_user_id();
		$metadata['network_deleted_via'] = 'network_admin';
		$this->repository->update_store(
			(int) $store->id,
			array(
				'status'        => 'deleted',
				'metadata_json' => wp_json_encode( $metadata ),
			)
		);
		if ( $this->logger ) {
			$this->logger->audit( 'website.network_deleted', 'Website permanently deleted from Network Admin; hidden from owner dashboard.', array( 'store_id' => (int) $store->id ), $blog_id );
		}
	}

	/**
	 * Restore a soft-deleted (Draft) store back live: previous
	 * status, indexable again, soft-delete marker cleared.
	 *
	 * @param int $store_id Store ID.
	 * @return array|WP_Error Formatted store.
	 */
	public function restore_store( $store_id ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$metadata = json_decode( (string) $store->metadata_json, true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( empty( $metadata['soft_deleted_at'] ) ) {
			return new \WP_Error( 'esm_store_not_soft_deleted', __( 'This website is not in deleted Draft state.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		// Admin/network-deleted websites are hidden from the
		// owner and only an admin can restore them.
		if ( self::store_hidden_from_owner( $metadata, (int) $store->owner_id, (string) $store->status )
			&& ! $this->current_user_is_platform_admin() ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$status = self::restore_status_from_metadata( $metadata, $store->published_at );
		unset( $metadata['soft_deleted_at'], $metadata['soft_deleted_by'], $metadata['soft_deleted_via'], $metadata['status_before_soft_delete'] );
		$metadata['restored_at'] = gmdate( 'Y-m-d H:i:s' );
		$metadata['restored_by'] = get_current_user_id();
		if ( $store->blog_id ) {
			switch_to_blog( (int) $store->blog_id );
			try {
				update_option( 'blog_public', in_array( $status, array( 'published', 'active', 'trial' ), true ) ? 1 : 0 );
				update_option( 'ecommerce_saas_manager_store_status', $status );
				delete_option( 'ecommerce_saas_manager_soft_deleted_at' );
				$this->sync_visibility_options_current( $status );
				if ( function_exists( 'wp_cache_flush' ) ) {
					wp_cache_flush();
				}
			} finally {
				restore_current_blog();
			}
		}
		$this->repository->update_store(
			(int) $store->id,
			array(
				'status'           => $status,
				'metadata_json'    => wp_json_encode( $metadata ),
				'last_activity_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$this->purge_blog_page_cache( (int) $store->blog_id );
		if ( $this->logger ) {
			$this->logger->audit( 'website.restored', 'Soft-deleted website restored live.', array( 'store_id' => (int) $store_id, 'status' => $status ), $store->blog_id ? (int) $store->blog_id : 0 );
		}
		return $this->format_store( $this->repository->get_store( $store_id ) );
	}

	/**
	 * Suspend or reactivate a store (platform admin / owner).
	 *
	 * @param int    $store_id Store ID.
	 * @param string $action suspend|reactivate|archive.
	 * @return array|WP_Error Formatted store.
	 */
	public function change_store_status( $store_id, $action ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		if ( 'suspend' === $action ) {
			$metadata = json_decode( (string) $store->metadata_json, true );
			$metadata = is_array( $metadata ) ? $metadata : array();
			$metadata['status_before_suspend'] = $store->status;
			$this->repository->update_store(
				(int) $store->id,
				array(
					'status'        => 'suspended',
					'suspended_at'  => gmdate( 'Y-m-d H:i:s' ),
					'metadata_json' => wp_json_encode( $metadata ),
				)
			);
		} elseif ( 'reactivate' === $action ) {
			$metadata = json_decode( (string) $store->metadata_json, true );
			$previous = is_array( $metadata ) && ! empty( $metadata['status_before_suspend'] )
				? $metadata['status_before_suspend']
				: ( $store->published_at ? 'published' : 'preview' );
			if ( ! in_array( $previous, array( 'preview', 'published', 'active', 'trial' ), true ) ) {
				$previous = 'preview';
			}
			$this->repository->update_store(
				(int) $store->id,
				array(
					'status'       => $previous,
					'suspended_at' => null,
				)
			);
		} elseif ( 'archive' === $action ) {
			$this->repository->update_store(
				(int) $store->id,
				array(
					'status'      => 'archived',
					'archived_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
		} else {
			return new \WP_Error( 'esm_store_action_invalid', __( 'Unknown website action.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$fresh = $this->repository->get_store( $store_id );
		if ( $fresh->blog_id ) {
			update_blog_option( (int) $fresh->blog_id, 'ecommerce_saas_manager_store_status', $fresh->status );
			update_blog_option( (int) $fresh->blog_id, 'blog_public', 'published' === $fresh->status ? 1 : 0 );
			$this->sync_visibility_options( (int) $fresh->blog_id, $fresh->status );
		}
		if ( $this->logger ) {
			$this->logger->audit( 'website.' . $action, 'Website status changed.', array( 'store_id' => (int) $store_id, 'status' => $fresh->status ), $fresh->blog_id ? (int) $fresh->blog_id : 0 );
		}
		return $this->format_store( $fresh );
	}

	/**
	 * Update editable store fields (name / business info).
	 *
	 * @param int   $store_id Store ID.
	 * @param array $input name, answers (business info updates).
	 * @return array|WP_Error Formatted store.
	 */
	public function update_store( $store_id, $input ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$input = is_array( $input ) ? $input : array();
		$data  = array();
		if ( ! empty( $input['name'] ) ) {
			$data['name'] = sanitize_text_field( (string) $input['name'] );
		}
		if ( isset( $input['answers'] ) && is_array( $input['answers'] ) ) {
			$metadata = json_decode( (string) $store->metadata_json, true );
			$metadata = is_array( $metadata ) ? $metadata : array();
			$existing = isset( $metadata['answers'] ) && is_array( $metadata['answers'] ) ? $metadata['answers'] : array();
			$metadata['answers'] = array_merge( $existing, $this->strip_secrets( $input['answers'] ) );
			$data['metadata_json'] = wp_json_encode( $metadata );
		}
		if ( $data ) {
			$this->repository->update_store( (int) $store->id, $data );
		}
		return $this->format_store( $this->repository->get_store( $store_id ) );
	}

	/**
	 * Delete a store = soft delete to Draft only. The backend
	 * site/data are never deleted here (user directive
	 * 2026-12-15), so the owner can restore it live later.
	 *
	 * @param int $store_id Store ID.
	 * @return array|WP_Error Formatted store.
	 */
	public function delete_store( $store_id ) {
		return $this->soft_delete_store( $store_id );
	}

	/**
	 * Remove generated sample products from a store.
	 *
	 * @param int $store_id Store ID.
	 * @return array|WP_Error {removed: int}
	 */
	public function remove_sample_products( $store_id ) {
		$store = $this->get_store_for_current_user( $store_id );
		if ( ! $store ) {
			return new \WP_Error( 'esm_store_not_found', __( 'Website not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $store->blog_id ) {
			return array( 'removed' => 0 );
		}
		switch_to_blog( (int) $store->blog_id );
		try {
			$removed = $this->remove_sample_products_in_context();
			update_option( 'ecommerce_saas_manager_sample_reviewed', 'yes' );
		} finally {
			restore_current_blog();
		}
		if ( $this->logger ) {
			$this->logger->audit( 'website.sample_products_removed', 'Sample products removed.', array( 'store_id' => (int) $store_id, 'removed' => $removed ), (int) $store->blog_id );
		}
		return array( 'removed' => $removed );
	}

	// -----------------------------------------------------------------
	// Storefront guard (preview / suspended / archived).
	// -----------------------------------------------------------------

	/**
	 * Option value as a string, never a fatal: a corrupted or
	 * legacy array/object option value reads as the default
	 * instead of raising "Array to string conversion" (which
	 * strict error handlers surface as a critical error).
	 *
	 * @param string $key Option name.
	 * @param string $default Default when missing/non-scalar.
	 * @return string
	 */
	private static function option_string( $key, $default = '' ) {
		$value = get_option( $key, $default );
		return is_scalar( $value ) ? (string) $value : $default;
	}

	/**
	 * Current site's store record when it is not public, else null.
	 *
	 * @return object|null
	 */
	private function current_non_public_store() {
		if ( ! is_multisite() || is_main_site() ) {
			return null;
		}
		$store       = $this->repository->get_store_by_blog_id( get_current_blog_id() );
		$metadata    = $store ? json_decode( is_scalar( $store->metadata_json ?? '' ) ? (string) $store->metadata_json : '', true ) : array();
		$site_status = self::option_string( 'ecommerce_saas_manager_store_status' );
		$soft_at     = self::option_string( 'ecommerce_saas_manager_soft_deleted_at' );
		if ( self::store_is_public( $store ? (string) $store->status : '', is_array( $metadata ) ? $metadata : array(), $site_status, $soft_at ) ) {
			// Default/live store: public for everyone.
			return null;
		}
		if ( ! $store ) {
			// Draft marker on the site itself, no store row:
			// still hidden from the public.
			$store = (object) array(
				'id'       => 0,
				'blog_id'  => get_current_blog_id(),
				'owner_id' => 0,
				'name'     => get_bloginfo( 'name' ),
				'status'   => '' !== $site_status ? $site_status : 'preview',
			);
		}
		return $store;
	}

	/**
	 * Whether the current visitor may view a non-public store.
	 *
	 * @param object $store Store row.
	 * @return bool
	 */
	private function visitor_can_preview( $store ) {
		// Network Admin / platform admin login: always.
		if ( is_super_admin() || $this->capabilities->can_manage_platform() ) {
			return true;
		}
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			// Store owner login: always.
			if ( (int) $store->owner_id === $user_id ) {
				return true;
			}
			// Store staff login (shop manager / editor / admin
			// of this store). Customers and other logged-in
			// users do not count.
			if ( function_exists( 'is_user_member_of_blog' )
				&& is_user_member_of_blog( $user_id, get_current_blog_id() )
				&& current_user_can( 'edit_posts' ) ) {
				return true;
			}
		}
		$token = isset( $_GET['saas_preview_token'] ) ? sanitize_text_field( wp_unslash( $_GET['saas_preview_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed preview link.
		if ( '' !== $token && ! empty( $store->id ) && $this->preview_token_is_valid( $store, $token ) ) {
			return true;
		}
		// WooCommerce private share link (Shop Settings > Site
		// visibility > "Share your site with a private link"):
		// ?woo-share=<key> previews the Draft site, and the
		// woo-share cookie WooCommerce sets keeps previewing
		// while navigating. Turning the private link off, or
		// regenerating the key, revokes both immediately.
		if ( $this->woo_share_token_is_valid() ) {
			return true;
		}
		// Share-with-password preview: a visitor who entered
		// the store password on the Coming soon page carries
		// a signed cookie and can preview the Draft site.
		return $this->preview_password_applies( $store )
			&& $this->preview_password_cookie_is_valid();
	}

	/**
	 * Whether the request carries WooCommerce's private share
	 * token (query string or persisted cookie) for this store.
	 *
	 * @return bool
	 */
	private function woo_share_token_is_valid() {
		if ( 'yes' !== get_option( 'woocommerce_private_link', 'no' ) ) {
			return false;
		}
		$share_key = self::option_string( 'woocommerce_share_key' );
		if ( '' === $share_key ) {
			return false;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- private share link token.
		$candidates = array();
		if ( isset( $_GET['woo-share'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( $_GET['woo-share'] ) );
		}
		if ( isset( $_COOKIE['woo-share'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( $_COOKIE['woo-share'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		foreach ( $candidates as $candidate ) {
			if ( '' !== $candidate && hash_equals( $share_key, $candidate ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Persist a valid ?woo-share= token as the 90-day cookie
	 * (same name/lifetime WooCommerce uses) so preview keeps
	 * working across pages, REST and AJAX after the first hit.
	 */
	private function persist_woo_share_cookie() {
		if ( headers_sent() || ! isset( $_GET['woo-share'] ) || ! $this->woo_share_token_is_valid() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- private share link token.
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['woo-share'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- private share link token.
		if ( isset( $_COOKIE['woo-share'] ) && hash_equals( $token, sanitize_text_field( wp_unslash( $_COOKIE['woo-share'] ) ) ) ) {
			return;
		}
		setcookie(
			'woo-share',
			$token,
			array(
				'expires'  => time() + 90 * DAY_IN_SECONDS,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => '', // Host-only: works on subdomain and live custom domain alike.
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE['woo-share'] = $token;
	}

	// -----------------------------------------------------------------
	// Share with password (user directive 2026-12-15).
	//
	// Shop Settings > Site visibility gets a "Share your site
	// with a password" option: ON by default with a random
	// generated password the owner can view/copy/regenerate,
	// or replace with their own password. A visitor who is
	// given the password enters it on the Coming soon page
	// and can then preview the Draft site in that browser.
	// Turning the option off, or changing the password,
	// revokes every password-preview cookie immediately.
	// -----------------------------------------------------------------

	/** Whether share-with-password is on for this store (default on). */
	private function preview_password_enabled() {
		return 'no' !== self::option_string( 'esm_preview_password_enabled', 'yes' );
	}

	/**
	 * Random share password: 12 unambiguous uppercase/digit
	 * characters grouped XXXX-XXXX-XXXX, easy to read out,
	 * copy and type on a phone.
	 *
	 * @return string
	 */
	public static function generate_preview_password() {
		$alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
		$max      = strlen( $alphabet ) - 1;
		$groups   = array();
		for ( $g = 0; $g < 3; $g++ ) {
			$group = '';
			for ( $i = 0; $i < 4; $i++ ) {
				$index  = function_exists( 'random_int' ) ? random_int( 0, $max ) : wp_rand( 0, $max );
				$group .= $alphabet[ $index ];
			}
			$groups[] = $group;
		}
		return implode( '-', $groups );
	}

	/**
	 * The store share password, generating and saving the
	 * random default the first time it is needed so the
	 * owner always finds the same password in settings.
	 *
	 * @return string
	 */
	private function ensure_preview_password() {
		$password = trim( self::option_string( 'esm_preview_password' ) );
		if ( '' === $password ) {
			$password = self::generate_preview_password();
			update_option( 'esm_preview_password', $password );
			add_option( 'esm_preview_password_enabled', 'yes' );
		}
		return $password;
	}

	/**
	 * Whether password preview applies to this store: option
	 * on, website Draft/Coming soon, never a deleted or
	 * suspended site.
	 *
	 * @param object|null $store Store row.
	 * @return bool
	 */
	private function preview_password_applies( $store ) {
		if ( ! $store || ! $this->preview_password_enabled() ) {
			return false;
		}
		if ( ! in_array( (string) ( $store->status ?? '' ), array( 'preview', 'draft' ), true ) ) {
			return false;
		}
		$metadata = json_decode( is_scalar( $store->metadata_json ?? '' ) ? (string) $store->metadata_json : '', true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( ! empty( $metadata['soft_deleted_at'] ) || ! empty( $metadata['network_deleted_at'] ) ) {
			return false;
		}
		return '' === self::option_string( 'ecommerce_saas_manager_soft_deleted_at' );
	}

	/** Signed cookie value for a password-preview visitor. */
	private function preview_password_cookie_value( $expires ) {
		$password = trim( self::option_string( 'esm_preview_password' ) );
		$payload  = get_current_blog_id() . '|' . (int) $expires . '|' . hash( 'sha256', strtolower( $password ) );
		return hash_hmac( 'sha256', $payload, wp_salt() ) . '.' . (int) $expires;
	}

	/** Whether this browser already entered the correct password. */
	private function preview_password_cookie_is_valid() {
		if ( ! isset( $_COOKIE[ self::PREVIEW_PASSWORD_COOKIE ] ) ) {
			return false;
		}
		$cookie = sanitize_text_field( wp_unslash( $_COOKIE[ self::PREVIEW_PASSWORD_COOKIE ] ) );
		$parts  = explode( '.', $cookie );
		if ( 2 !== count( $parts ) ) {
			return false;
		}
		$expires = (int) $parts[1];
		if ( $expires < time() || $expires > time() + 31 * DAY_IN_SECONDS ) {
			return false;
		}
		if ( '' === trim( self::option_string( 'esm_preview_password' ) ) ) {
			return false;
		}
		return hash_equals( $this->preview_password_cookie_value( $expires ), $cookie );
	}

	/** Remember a correct password entry in this browser for 30 days. */
	private function set_preview_password_cookie() {
		$expires = time() + 30 * DAY_IN_SECONDS;
		$value   = $this->preview_password_cookie_value( $expires );
		if ( ! headers_sent() ) {
			setcookie(
				self::PREVIEW_PASSWORD_COOKIE,
				$value,
				array(
					'expires'  => $expires,
					'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => '', // Host-only: works on subdomain and live custom domain alike.
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		$_COOKIE[ self::PREVIEW_PASSWORD_COOKIE ] = $value;
	}

	/** Rate-limit transient key for password attempts from this IP. */
	private function preview_password_attempt_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return 'esm_preview_pw_' . md5( get_current_blog_id() . '|' . $ip );
	}

	/**
	 * Hosts this store may be viewed on: its Shopeyai
	 * subdomain plus its live custom domain (apex + www).
	 *
	 * @return string[]
	 */
	private function preview_allowed_hosts() {
		$hosts = array();
		$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( $home_host ) {
			$hosts[] = strtolower( (string) $home_host );
		}
		$store = $this->repository->get_store_by_blog_id( get_current_blog_id() );
		$custom = self::live_custom_domain( $store );
		if ( '' !== $custom ) {
			$hosts[] = $custom;
			$hosts[] = 'www.' . $custom;
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Allow redirects to this store's live custom domain
	 * (apex + www) as well as its Shopeyai subdomain, so
	 * password-preview and Coming soon redirects stay on
	 * the custom domain instead of bouncing to wp-admin.
	 *
	 * @param string[] $hosts Allowed hosts so far.
	 * @return string[]
	 */
	public function filter_allowed_redirect_hosts( $hosts ) {
		if ( ! is_multisite() || is_main_site() ) {
			return $hosts;
		}
		try {
			return array_values( array_unique( array_merge( (array) $hosts, $this->preview_allowed_hosts() ) ) );
		} catch ( \Throwable $e ) {
			return $hosts;
		}
	}

	/**
	 * Site home URL on the host the visitor is using, so
	 * the Coming soon / password page and its cookie stay
	 * on the live custom domain when they arrived there,
	 * and on the subdomain otherwise.
	 *
	 * @return string
	 */
	private function preview_home_url() {
		$home = home_url( '/' );
		$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';
		$host = preg_replace( '#:\d+$#', '', $host );
		if ( '' === $host || ! in_array( $host, $this->preview_allowed_hosts(), true ) ) {
			return $home;
		}
		$path = (string) wp_parse_url( $home, PHP_URL_PATH );
		return ( is_ssl() ? 'https://' : 'http://' ) . $host . ( '' !== $path ? $path : '/' );
	}

	/**
	 * Safe same-site redirect target after a correct
	 * password: the page the visitor first asked for, or
	 * the site home. Admin/login targets never count.
	 *
	 * @param string $raw Raw target (path or same-host URL).
	 * @return string
	 */
	private function preview_password_redirect_target( $raw ) {
		$home = $this->preview_home_url();
		$raw  = trim( (string) $raw );
		if ( '' === $raw || '/' === $raw ) {
			return $home;
		}
		$host = wp_parse_url( $raw, PHP_URL_HOST );
		if ( $host && ! in_array( strtolower( (string) $host ), $this->preview_allowed_hosts(), true ) ) {
			return $home;
		}
		$path = (string) wp_parse_url( $raw, PHP_URL_PATH );
		if ( '' === $path || '/' !== $path[0] || 0 === strpos( $path, '//' ) || false !== strpos( $path, '\\' ) ) {
			return $home;
		}
		if ( preg_match( '#^/(wp-admin|wp-login\.php|manage)(/|$)#', $path ) ) {
			return $home;
		}
		$query = (string) wp_parse_url( $raw, PHP_URL_QUERY );
		$home_path = (string) wp_parse_url( $home, PHP_URL_PATH );
		if ( '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
			$path = '/' . ltrim( substr( $path, strlen( $home_path ) ), '/' );
		}
		$base = rtrim( $home, '/' );
		return $base . $path . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * Handle a password entry from the Coming soon page.
	 * Correct password: set the preview cookie and open the
	 * site. Wrong password: return an error to show on the
	 * password page. Attempts are rate limited per IP.
	 *
	 * @return string Error message, or '' after redirecting.
	 */
	private function handle_preview_password_submit() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified below.
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'esm_preview_password' ) ) {
			return __( 'Please try again.', 'ecommerce-saas-manager' );
		}
		$attempt_key = $this->preview_password_attempt_key();
		$attempts    = (int) get_transient( $attempt_key );
		if ( $attempts >= 20 ) {
			return __( 'Too many wrong attempts. Please wait 15 minutes and try again.', 'ecommerce-saas-manager' );
		}
		$entered = isset( $_POST['esm_preview_password'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['esm_preview_password'] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $entered ) {
			return __( 'Please enter the password.', 'ecommerce-saas-manager' );
		}
		$password = $this->ensure_preview_password();
		// Case-insensitive so a shared password typed on a
		// phone (autocapitalise) still opens the preview.
		if ( ! hash_equals( strtolower( $password ), strtolower( $entered ) ) ) {
			set_transient( $attempt_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
			return __( 'That password is not correct. Please check it and try again.', 'ecommerce-saas-manager' );
		}
		delete_transient( $attempt_key );
		$this->set_preview_password_cookie();
		$redirect = isset( $_POST['esm_preview_redirect'] ) ? sanitize_text_field( wp_unslash( $_POST['esm_preview_redirect'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		wp_safe_redirect( $this->preview_password_redirect_target( $redirect ), 302 );
		exit;
	}

	/**
	 * Save the share-with-password option from the Site
	 * visibility card (owner/shop manager only).
	 */
	public function ajax_save_preview_password() {
		check_ajax_referer( 'esm_preview_password_settings' );
		if ( ! is_multisite() || is_main_site()
			|| ! ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change this setting.', 'ecommerce-saas-manager' ) ), 403 );
		}
		$enabled  = isset( $_POST['enabled'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['enabled'] ) ) ? 'yes' : 'no';
		$password = isset( $_POST['password'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['password'] ) ) ) : '';
		if ( isset( $_POST['regenerate'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['regenerate'] ) ) ) {
			$password = self::generate_preview_password();
		}
		if ( '' === $password ) {
			$password = self::generate_preview_password();
		}
		if ( strlen( $password ) < 6 ) {
			wp_send_json_error( array( 'message' => __( 'Password must be at least 6 characters.', 'ecommerce-saas-manager' ) ), 400 );
		}
		if ( strlen( $password ) > 64 ) {
			wp_send_json_error( array( 'message' => __( 'Password must be 64 characters or less.', 'ecommerce-saas-manager' ) ), 400 );
		}
		update_option( 'esm_preview_password_enabled', $enabled );
		update_option( 'esm_preview_password', $password );
		if ( $this->logger ) {
			$this->logger->audit( 'website.preview_password_updated', 'Share-with-password setting updated.', array( 'enabled' => $enabled ), get_current_blog_id() );
		}
		wp_send_json_success(
			array(
				'enabled'  => 'yes' === $enabled,
				'password' => $password,
				'message'  => __( 'Password saved. Share your site address and this password — visitors enter it to preview your site.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * Load the share-with-password card on Shop Settings >
	 * Site visibility. Also hides WooCommerce's "Display
	 * site visibility badge in admin bar" option there
	 * (user directive 2026-12-15) — the Draft/Live top-bar
	 * button always shows, so that toggle is not needed.
	 */
	public function enqueue_preview_password_settings() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'wc-settings' !== $page || 'site-visibility' !== $tab
			|| ! is_multisite() || is_main_site()
			|| ! ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) {
			return;
		}
		wp_register_script( 'esm-preview-password-settings', '', array(), ECOMMERCE_SAAS_MANAGER_VERSION, true );
		wp_enqueue_script( 'esm-preview-password-settings' );
		wp_localize_script(
			'esm-preview-password-settings',
			'esmPreviewPassword',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'esm_preview_password_settings' ),
				'enabled'  => $this->preview_password_enabled(),
				'password' => $this->ensure_preview_password(),
				'siteUrl'  => $this->store_url( $this->repository->get_store_by_blog_id( get_current_blog_id() ) ),
			)
		);
		wp_add_inline_script( 'esm-preview-password-settings', $this->preview_password_settings_js() );
		wp_register_style( 'esm-preview-password-settings', '', array(), ECOMMERCE_SAAS_MANAGER_VERSION );
		wp_enqueue_style( 'esm-preview-password-settings' );
		wp_add_inline_style( 'esm-preview-password-settings', $this->preview_password_settings_css() );
	}

	/** Card styling for the Site visibility password option. */
	private function preview_password_settings_css() {
		return '.esm-pw-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:22px 24px;margin:18px 0 22px 34px;max-width:860px}'
			. '@media(max-width:782px){.esm-pw-card{margin-left:0;padding:18px}}'
			. '.esm-pw-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;flex-wrap:wrap}'
			. '.esm-pw-card h3{margin:0 0 6px;font-size:16px;color:#09285d}'
			. '.esm-pw-card p{margin:0;color:#50575e;line-height:1.55;max-width:620px}'
			. '.esm-pw-switch{position:relative;display:inline-block;width:52px;height:30px;flex:0 0 auto}'
			. '.esm-pw-switch input{opacity:0;width:0;height:0}'
			. '.esm-pw-slider{position:absolute;inset:0;background:#c3c4c7;border-radius:999px;cursor:pointer;transition:.2s}'
			. '.esm-pw-slider:before{content:"";position:absolute;width:24px;height:24px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.2s;box-shadow:0 1px 4px rgba(0,0,0,.25)}'
			. '.esm-pw-switch input:checked + .esm-pw-slider{background:#0866f5}'
			. '.esm-pw-switch input:checked + .esm-pw-slider:before{transform:translateX(22px)}'
			. '.esm-pw-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:18px}'
			. '.esm-pw-row label{font-weight:700;color:#09285d;width:100%}'
			. '.esm-pw-field{position:relative;flex:1 1 260px;min-width:min(320px,100%)}'
			. '.esm-pw-input{box-sizing:border-box;width:100%;font-size:17px;font-weight:700;letter-spacing:.06em;padding:10px 46px 10px 14px;border:1px solid #8c8f94;border-radius:8px}'
			. '.esm-pw-input:focus{border-color:#0866f5;box-shadow:0 0 0 3px rgba(8,102,245,.18);outline:none}'
			. '.esm-pw-eye{position:absolute;top:50%;right:6px;transform:translateY(-50%);display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;padding:0;border:0;border-radius:8px;background:transparent;color:#50575e;cursor:pointer}'
			. '.esm-pw-eye:hover{background:#eef5ff;color:#0866f5}'
			. '.esm-pw-eye:focus-visible{outline:2px solid #0866f5;outline-offset:1px}'
			. '.esm-pw-eye svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}'
			. '.esm-pw-eye .esm-pw-eye-off{display:none}'
			. '.esm-pw-eye.is-showing .esm-pw-eye-on{display:none}'
			. '.esm-pw-eye.is-showing .esm-pw-eye-off{display:block}'
			. '.esm-pw-eye:disabled{opacity:.45;cursor:not-allowed}'
			. '.esm-pw-btn{min-height:42px;padding:0 16px;border-radius:8px;border:1px solid #0866f5;background:#fff;color:#0866f5;font-weight:700;cursor:pointer}'
			. '.esm-pw-btn:hover{background:#eef5ff}'
			. '.esm-pw-save{background:#16a34a;border-color:#16a34a;color:#fff}'
			. '.esm-pw-save:hover{background:#128a3e}'
			. '.esm-pw-btn:disabled,.esm-pw-input:disabled{opacity:.45;cursor:not-allowed}'
			. '.esm-pw-note{margin-top:14px!important;font-size:13px}'
			. '.esm-pw-status{margin-top:12px!important;font-weight:700;color:#128a3e;min-height:20px}'
			. '.esm-pw-status.is-error{color:#b32d2e}';
	}

	/** Card behaviour: insert, generate, copy, save, hide badge option. */
	private function preview_password_settings_js() {
		return <<<'JS'
(function(){
  var cfg = window.esmPreviewPassword || {};

  function smallestTextMatch(phrase){
    var nodes = document.querySelectorAll('#wpbody-content *');
    var best = null;
    for (var i = 0; i < nodes.length; i++) {
      var el = nodes[i];
      if (el.id === 'esm-preview-password-card' || (el.closest && el.closest('#esm-preview-password-card'))) {
        continue;
      }
      var text = (el.textContent || '').replace(/\s+/g, ' ').trim();
      if (text.indexOf(phrase) !== -1 && (!best || text.length < best.text.length)) {
        best = {el: el, text: text};
      }
    }
    return best ? best.el : null;
  }

  function optionRow(phrase, forbidden){
    var el = smallestTextMatch(phrase);
    if (!el) {
      return null;
    }
    var row = el;
    for (var up = 0; up < 10 && row.parentElement; up++) {
      var parent = row.parentElement;
      var text = parent.textContent || '';
      var blocked = false;
      for (var f = 0; f < forbidden.length; f++) {
        if (text.indexOf(forbidden[f]) !== -1) {
          blocked = true;
          break;
        }
      }
      if (blocked || parent.id === 'wpbody-content') {
        break;
      }
      row = parent;
    }
    return row;
  }

  function hideBadgeOption(){
    var row = optionRow('Display site visibility badge in admin bar', [
      'Share your site with a private link',
      'Apply to store pages only',
      'Share your site with a password',
      'Your entire site is visible to everyone',
      'Your site is hidden from visitors'
    ]);
    if (row && row.id !== 'esm-preview-password-card' && row.style.display !== 'none') {
      row.style.display = 'none';
      row.setAttribute('data-esm-badge-option-hidden', '1');
    }
  }

  function liveRadioRow(){
    var radios = document.querySelectorAll('#wpbody-content input[type="radio"]');
    var live = null;
    for (var i = 0; i < radios.length; i++) {
      var radio = radios[i];
      var label = radio.closest ? radio.closest('label') : null;
      var labelText = label ? (label.textContent || '').replace(/\s+/g, ' ').trim() : '';
      var value = (radio.value || '').toLowerCase();
      var id = (radio.id || '').toLowerCase();
      if (labelText === 'Live' || value === 'live' || id.indexOf('live') !== -1) {
        live = radio;
        break;
      }
    }
    if (!live) {
      return optionRow('Your entire site is visible to everyone', [
        'Share your site with a private link',
        'Apply to store pages only',
        'Share your site with a password',
        'Your site is hidden from visitors'
      ]);
    }
    var row = live;
    for (var up = 0; up < 10 && row.parentElement; up++) {
      var parent = row.parentElement;
      var text = parent.textContent || '';
      if (text.indexOf('Share your site with a private link') !== -1
          || text.indexOf('Apply to store pages only') !== -1
          || text.indexOf('Your site is hidden from visitors') !== -1
          || parent.id === 'wpbody-content') {
        break;
      }
      row = parent;
      if (text.indexOf('Your entire site is visible to everyone') !== -1
          && text.indexOf('Display site visibility badge in admin bar') === -1) {
        // Keep climbing only while this is still just the Live
        // radio row; stop before a wrapper that also holds the
        // badge toggle or the Coming soon group above it.
        var grand = row.parentElement;
        if (!grand || (grand.textContent || '').indexOf('Display site visibility badge in admin bar') !== -1) {
          break;
        }
      }
    }
    return row;
  }

  function placeCard(card){
    // User directive 2026-12-15: password card sits under the
    // Coming soon radio group (after "Share your site with a
    // private link"), before the Live radio — not down by
    // Save changes.
    var anchor = liveRadioRow();
    if (anchor && anchor.parentElement && anchor !== card && card.nextElementSibling !== anchor) {
      anchor.parentElement.insertBefore(card, anchor);
      return true;
    }
    return !!anchor;
  }

  function randomPassword(){
    var alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    var groups = [];
    for (var g = 0; g < 3; g++) {
      var group = '';
      var bytes = new Uint32Array(4);
      if (window.crypto && window.crypto.getRandomValues) {
        window.crypto.getRandomValues(bytes);
      }
      for (var i = 0; i < 4; i++) {
        var n = bytes[i] || Math.floor(Math.random() * 4294967296);
        group += alphabet[n % alphabet.length];
      }
      groups.push(group);
    }
    return groups.join('-');
  }

  function insertCard(){
    hideBadgeOption();
    var existing = document.getElementById('esm-preview-password-card');
    if (existing) {
      placeCard(existing);
      return true;
    }
    var form = document.getElementById('mainform') || document.querySelector('form[action*="wc-settings"]');
    var wrap = document.querySelector('#wpbody-content .wrap') || document.getElementById('wpbody-content');
    if (!form && !wrap) {
      return false;
    }
    var card = document.createElement('section');
    card.id = 'esm-preview-password-card';
    card.className = 'esm-pw-card';
    card.innerHTML =
      '<div class="esm-pw-head"><div>' +
      '<h3>Share your site with a password</h3>' +
      '<p>Share your site address and this password with anyone. They enter the password on the Coming soon page and can preview your site — no account needed. Use the random password, generate a new one, or type your own.</p>' +
      '</div>' +
      '<label class="esm-pw-switch" title="Share with password on/off">' +
      '<input type="checkbox" class="esm-pw-enabled" aria-label="Share your site with a password">' +
      '<span class="esm-pw-slider"></span></label></div>' +
      '<div class="esm-pw-row">' +
      '<label for="esm-pw-password">Password</label>' +
      '<span class="esm-pw-field">' +
      '<input id="esm-pw-password" class="esm-pw-input" type="password" autocomplete="off" autocapitalize="characters" spellcheck="false">' +
      '<button type="button" class="esm-pw-eye" aria-label="Show password" aria-pressed="false" title="Show password">' +
      '<svg class="esm-pw-eye-on" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>' +
      '<svg class="esm-pw-eye-off" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.2A9.8 9.8 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 3.9M6.6 6.9C3.4 8.8 2 12 2 12s3.5 7 10 7c1.5 0 2.9-.4 4.1-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>' +
      '</button></span>' +
      '<button type="button" class="esm-pw-btn esm-pw-generate">Generate new</button>' +
      '<button type="button" class="esm-pw-btn esm-pw-copy">Copy</button>' +
      '<button type="button" class="esm-pw-btn esm-pw-save">Save password</button>' +
      '</div>' +
      '<p class="esm-pw-note">Site address: <strong class="esm-pw-site"></strong> — changing the password or turning this off stops old password previews right away.</p>' +
      '<p class="esm-pw-status" role="status" aria-live="polite"></p>';

    if (!placeCard(card)) {
      var saveBtn = null;
      var buttons = document.querySelectorAll('#wpbody-content button');
      for (var b = 0; b < buttons.length; b++) {
        if (buttons[b].textContent.trim() === 'Save changes') {
          saveBtn = buttons[b];
          break;
        }
      }
      if (form && saveBtn && form.contains(saveBtn)) {
        var before = saveBtn.closest('.submit') || saveBtn.parentElement || saveBtn;
        if (before === form) {
          before = saveBtn;
        }
        before.parentElement.insertBefore(card, before);
      } else if (form) {
        form.appendChild(card);
      } else {
        wrap.appendChild(card);
      }
    }

    var enabled = card.querySelector('.esm-pw-enabled');
    var input = card.querySelector('.esm-pw-input');
    var eye = card.querySelector('.esm-pw-eye');
    var generate = card.querySelector('.esm-pw-generate');
    var copy = card.querySelector('.esm-pw-copy');
    var save = card.querySelector('.esm-pw-save');
    var status = card.querySelector('.esm-pw-status');
    card.querySelector('.esm-pw-site').textContent = cfg.siteUrl || '';
    enabled.checked = !!cfg.enabled;
    input.value = cfg.password || '';

    function syncDisabled(){
      var off = !enabled.checked;
      input.disabled = off;
      eye.disabled = off;
      generate.disabled = off;
      copy.disabled = off;
    }
    eye.addEventListener('click', function(){
      var showing = input.type === 'password';
      input.type = showing ? 'text' : 'password';
      eye.classList.toggle('is-showing', showing);
      eye.setAttribute('aria-pressed', showing ? 'true' : 'false');
      eye.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
      eye.title = showing ? 'Hide password' : 'Show password';
      input.focus();
    });
    function setStatus(message, isError){
      status.textContent = message || '';
      status.className = 'esm-pw-status' + (isError ? ' is-error' : '');
    }
    enabled.addEventListener('change', function(){
      syncDisabled();
      setStatus(enabled.checked ? 'Password sharing on — click Save password to apply.' : 'Password sharing off — click Save password to apply.');
    });
    generate.addEventListener('click', function(){
      input.value = randomPassword();
      setStatus('New random password generated — click Save password to use it.');
      input.focus();
      input.select();
    });
    copy.addEventListener('click', function(){
      function done(){ setStatus('Password copied. Share it with your site address.'); }
      function fallbackCopy(){
        var wasHidden = input.type === 'password';
        if (wasHidden) {
          input.type = 'text';
        }
        input.select();
        document.execCommand('copy');
        if (wasHidden) {
          input.type = 'password';
        }
        done();
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(input.value).then(done).catch(fallbackCopy);
      } else {
        fallbackCopy();
      }
    });
    function savePassword(){
      save.disabled = true;
      setStatus('Saving…');
      var body = new FormData();
      body.append('action', 'esm_preview_password_save');
      body.append('_wpnonce', cfg.nonce || '');
      body.append('enabled', enabled.checked ? 'yes' : 'no');
      body.append('password', input.value.trim());
      fetch(cfg.ajaxUrl, {method:'POST', credentials:'same-origin', body:body})
        .then(function(r){ return r.json(); })
        .then(function(res){
          save.disabled = false;
          if (res && res.success && res.data) {
            input.value = res.data.password || input.value;
            enabled.checked = !!res.data.enabled;
            syncDisabled();
            setStatus(res.data.message || 'Password saved.');
          } else {
            setStatus((res && res.data && res.data.message) || 'Could not save. Please try again.', true);
          }
        })
        .catch(function(){
          save.disabled = false;
          setStatus('Could not save. Please try again.', true);
        });
    }
    save.addEventListener('click', savePassword);
    input.addEventListener('keydown', function(event){
      if (event.key === 'Enter') {
        event.preventDefault();
        savePassword();
      }
    });
    syncDisabled();
    return true;
  }

  var tries = 0;
  var timer = setInterval(function(){
    tries++;
    if (insertCard() && tries > 4) {
      clearInterval(timer);
    }
    if (tries >= 40) {
      clearInterval(timer);
    }
  }, 400);
  if (window.MutationObserver) {
    var observer = new MutationObserver(function(){
      hideBadgeOption();
      var card = document.getElementById('esm-preview-password-card');
      if (!card) {
        insertCard();
      } else {
        placeCard(card);
      }
    });
    observer.observe(document.body, {childList:true, subtree:true});
  }
  document.addEventListener('DOMContentLoaded', insertCard);
})();
JS;
	}

	/**
	 * WooCommerce coming-soon exclusion: whoever may preview
	 * the Draft site here also bypasses WooCommerce's default
	 * Coming soon design.
	 *
	 * @param bool $excluded Excluded so far.
	 * @return bool
	 */
	public function exclude_from_coming_soon( $excluded ) {
		if ( $excluded || is_admin() ) {
			return $excluded;
		}
		try {
			$store = $this->current_non_public_store();
			return $store ? $this->visitor_can_preview( $store ) : $excluded;
		} catch ( \Throwable $e ) {
			// Fail closed: WooCommerce Coming soon still shows.
			return $excluded;
		}
	}

	/**
	 * Non-public store lookup that never fatals a filter:
	 * any unexpected failure reads as "public" for filters
	 * (the storefront gate itself fails closed separately).
	 *
	 * @return object|null
	 */
	private function safe_non_public_store() {
		try {
			return $this->current_non_public_store();
		} catch ( \Throwable $e ) {
			error_log( 'Shopeyai non-public store check: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- failure visibility.
			return null;
		}
	}

	/**
	 * Never let a Draft/preview page be page-cached: an owner
	 * preview must not become a cached public page.
	 */
	private function prevent_non_public_caching() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- page-cache convention.
		}
		nocache_headers();
	}

	/**
	 * Coming-soon gate for preview/suspended/archived stores.
	 *
	 * With a valid share/preview token (or owner/staff/Network
	 * Admin login) the Draft site previews normally. Everyone
	 * else is redirected to the site home, where the Manager
	 * default Coming soon design shows (centered store contact
	 * info + Shopeyai banner at the bottom). Draft content
	 * never renders.
	 */
	public function guard_preview_storefront() {
		// Never a critical error on a Draft site (user report
		// 2026-12-15): any unexpected failure in the gate still
		// shows the Coming soon page instead of a fatal, and
		// Draft content still never renders.
		try {
			$this->guard_preview_storefront_inner();
		} catch ( \Throwable $e ) {
			error_log( 'Shopeyai coming-soon gate: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- failure visibility.
			if ( ! is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
				&& is_multisite() && ! is_main_site()
				&& 'yes' === self::option_string( 'woocommerce_coming_soon', 'no' ) ) {
				try {
					$this->render_default_coming_soon( null );
				} catch ( \Throwable $render_error ) {
					if ( ! headers_sent() ) {
						status_header( 503 );
						header( 'Content-Type: text/html; charset=UTF-8' );
					}
					echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="robots" content="noindex, nofollow"><title>Coming Soon</title></head><body style="font-family:sans-serif;text-align:center;padding:60px 20px"><h1>Coming Soon</h1><p>This website is getting ready. Please check back shortly.</p><p>Powered by <a href="https://shopeyai.com/">Shopeyai.com</a></p></body></html>';
					exit;
				}
			}
		}
	}

	/** Coming-soon gate implementation (see wrapper above). */
	private function guard_preview_storefront_inner() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$store = $this->current_non_public_store();
		if ( ! $store ) {
			return;
		}
		$this->prevent_non_public_caching();
		if ( $this->visitor_can_preview( $store ) ) {
			$this->persist_woo_share_cookie();
			return;
		}
		// Share-with-password entry from the Coming soon page:
		// correct password opens the Draft site preview in
		// this browser; wrong password re-shows the nice
		// password page with an error.
		$password_error = '';
		if ( $this->preview_password_applies( $store )
			&& isset( $_POST['esm_preview_password_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handler.
			$password_error = $this->handle_preview_password_submit();
			$this->render_default_coming_soon( $store, $password_error );
		}
		// Redirect every Draft URL to the coming-soon page
		// (site home on the host the visitor used — subdomain
		// or live custom domain), dropping any invalid share
		// token but remembering the page they asked for so a
		// correct password opens that page.
		$home_url     = $this->preview_home_url();
		$home_path    = (string) wp_parse_url( $home_url, PHP_URL_PATH );
		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path/query only, validated on use.
		$request_path = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( untrailingslashit( $request_path ) !== untrailingslashit( $home_path ) ) {
			$target = $home_url;
			if ( $this->preview_password_applies( $store ) ) {
				$query_args = array();
				parse_str( (string) wp_parse_url( $request_uri, PHP_URL_QUERY ), $query_args );
				unset( $query_args['woo-share'], $query_args['saas_preview_token'], $query_args['esm_preview_redirect'] );
				$wanted = $request_path . ( $query_args ? '?' . http_build_query( $query_args ) : '' );
				$target = add_query_arg( 'esm_preview_redirect', $wanted, $home_url );
			}
			wp_safe_redirect( $target, 302 );
			exit;
		}
		// Manager default Coming soon design always shows for a
		// Draft site (user directive 2026-12-15): nice centered
		// design with the store contact info and the Shopeyai
		// banner at the bottom, instead of WooCommerce's plain
		// coming-soon template. Preview visitors were already
		// let through above, so Draft content never renders.
		$this->render_default_coming_soon( $store );
	}

	/**
	 * Manager default Coming soon design for every Draft site
	 * (user directive 2026-12-15): store name/logo centered,
	 * contact info (email, phone, address, hours) in the
	 * center, and a bottom banner inviting visitors to build
	 * their own free website with Shopeyai.com. Self-contained,
	 * no theme needed.
	 *
	 * @param object $store Store row.
	 */
	private function render_default_coming_soon( $store, $password_error = '' ) {
		if ( ! headers_sent() ) {
			status_header( 503 );
			header( 'Retry-After: 3600' );
			header( 'Content-Type: text/html; charset=UTF-8' );
		}
		$name    = $store && ! empty( $store->name ) && is_scalar( $store->name ) ? (string) $store->name : get_bloginfo( 'name' );
		$tagline = (string) get_bloginfo( 'description' );
		$logo    = '';
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( $logo_id ) {
			$logo = (string) wp_get_attachment_image_url( $logo_id, 'medium' );
		}
		if ( '' === $logo && function_exists( 'get_site_icon_url' ) ) {
			$logo = (string) get_site_icon_url( 128 );
		}
		// Store contact info shown in the center of the page.
		$email = sanitize_email( self::option_string( 'saas_business_email' ) );
		if ( '' === $email ) {
			$email = sanitize_email( self::option_string( 'woocommerce_email_from_address' ) );
		}
		if ( '' === $email || 0 === stripos( $email, 'wordpress@' ) ) {
			$email = sanitize_email( self::option_string( 'admin_email' ) );
		}
		if ( 0 === stripos( $email, 'wordpress@' ) ) {
			$email = '';
		}
		$phone   = sanitize_text_field( self::option_string( 'saas_business_phone' ) );
		$hours   = sanitize_textarea_field( self::option_string( 'saas_business_hours' ) );
		$address = array_filter(
			array(
				sanitize_text_field( self::option_string( 'woocommerce_store_address' ) ),
				sanitize_text_field( self::option_string( 'woocommerce_store_address_2' ) ),
				trim(
					implode(
						', ',
						array_filter(
							array(
								sanitize_text_field( self::option_string( 'woocommerce_store_city' ) ),
								trim(
									sanitize_text_field( self::option_string( 'woocommerce_default_country' ) ) . ' ' . sanitize_text_field( self::option_string( 'woocommerce_store_postcode' ) )
								),
							)
						)
				),
			)
		));
		// WooCommerce country option is "US:CA" — show state only.
		$address = array_map(
			function ( $line ) {
				return preg_replace( '/\b[A-Z]{2}:([A-Z]{2})\b/', '$1', $line );
			},
			$address
		);
		$tel_href = '' !== $phone ? 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) : '';
		// Share-with-password form (nice password page design):
		// shown on the Coming soon card when the option is on
		// for this Draft store. Entering the correct password
		// opens the site preview in this browser.
		$show_password = $store && $this->preview_password_applies( $store );
		if ( $show_password ) {
			$this->ensure_preview_password();
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- redirect target only, validated below.
		$redirect_raw = '';
		if ( isset( $_POST['esm_preview_redirect'] ) ) {
			$redirect_raw = sanitize_text_field( wp_unslash( $_POST['esm_preview_redirect'] ) );
		} elseif ( isset( $_GET['esm_preview_redirect'] ) ) {
			$redirect_raw = sanitize_text_field( wp_unslash( $_GET['esm_preview_redirect'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$password_home   = $this->preview_home_url();
		$password_target = $this->preview_password_redirect_target( $redirect_raw );
		$owner_login_url = wp_login_url( $password_home );
		// Brand palette: store custom primary (e.g. maroon) drives
		// the Coming soon page instead of platform blue/green.
		$custom_colors = get_option( 'ecommerce_saas_manager_custom_colors', array() );
		$brand_primary = isset( $custom_colors['primary'] ) ? sanitize_hex_color( (string) $custom_colors['primary'] ) : '';
		if ( ! $brand_primary ) { $brand_primary = '#8E2A3C'; }
		$brand_deep = '#6E1F2E';
		if ( '#8E2A3C' !== strtoupper( $brand_primary ) ) {
			$brand_deep = $brand_primary;
		}
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( sprintf( __( '%s — Coming Soon', 'ecommerce-saas-manager' ), $name ) ); ?></title>
<style>
:root{--esm-primary:<?php echo esc_html( $brand_primary ); ?>;--esm-deep:<?php echo esc_html( $brand_deep ); ?>}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;flex-direction:column;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;background:linear-gradient(160deg,var(--esm-deep) 0%,var(--esm-primary) 60%,var(--esm-deep) 100%);color:#2B2320}
.esm-coming-wrap{flex:1;display:flex;align-items:center;justify-content:center;padding:40px 20px}
.esm-coming-card{background:#fff;border-top:6px solid #C9A227;border-radius:24px;box-shadow:0 24px 60px rgba(0,0,0,.30);max-width:620px;width:100%;padding:52px 44px 44px;text-align:center}
.esm-coming-logo{max-width:220px;max-height:96px;object-fit:contain;margin:0 auto 22px;display:block}
.esm-coming-badge{display:inline-block;background:#FAF1F2;color:var(--esm-deep);font-weight:700;font-size:12px;letter-spacing:.14em;text-transform:uppercase;border-radius:999px;padding:7px 16px;margin-bottom:20px}
.esm-coming-card h1{margin:0 0 10px;font-size:44px;line-height:1.1;color:var(--esm-deep)}
.esm-coming-store{margin:0 0 10px;font-size:22px;font-weight:800;color:var(--esm-primary)}
.esm-coming-card p{margin:0 auto 14px;color:#6B5D58;font-size:16px;line-height:1.65;max-width:460px}
.esm-coming-contact{margin:26px auto 0;padding:24px 20px 6px;border-top:1px solid #E3D5D8;max-width:460px}
.esm-coming-contact h2{margin:0 0 16px;font-size:14px;letter-spacing:.12em;text-transform:uppercase;color:var(--esm-deep)}
.esm-coming-contact ul{list-style:none;margin:0;padding:0}
.esm-coming-contact li{margin:0 0 12px;font-size:16px;color:#2B2320;line-height:1.55;word-break:break-word}
.esm-coming-contact a{color:var(--esm-primary);text-decoration:none;font-weight:700}
.esm-coming-contact a:hover{text-decoration:underline}
.esm-coming-ico{display:inline-block;width:22px;text-align:center;margin-right:6px}
.esm-coming-banner{background:var(--esm-deep);color:#fff;text-align:center;padding:22px 20px 26px}
.esm-coming-banner p{margin:0 auto 14px;font-size:18px;line-height:1.5;max-width:760px}
.esm-coming-banner strong{color:#C9A227}
.esm-coming-banner a.esm-coming-cta{display:inline-block;background:#C9A227;color:var(--esm-deep);font-weight:800;font-size:16px;text-decoration:none;border-radius:999px;padding:13px 30px;box-shadow:0 10px 24px rgba(0,0,0,.30)}
.esm-coming-banner a.esm-coming-cta:hover{background:#FFFFFF}
.esm-coming-powered{margin:16px 0 0;font-size:13px;color:#F7ECEE}.esm-coming-powered a{color:#fff;text-decoration:none;font-weight:700}
.esm-coming-password{margin:28px auto 0;padding:26px 24px 22px;background:linear-gradient(180deg,#FAF1F2,#FFFFFF);border:1px solid #E3D5D8;border-radius:18px;max-width:480px}
.esm-coming-lock{width:54px;height:54px;margin:0 auto 14px;border-radius:50%;background:var(--esm-deep);color:#C9A227;display:flex;align-items:center;justify-content:center;box-shadow:0 10px 22px rgba(110,31,46,.28)}
.esm-coming-lock svg{width:26px;height:26px}
.esm-coming-password h2{margin:0 0 8px;font-size:22px;color:var(--esm-deep)}
.esm-coming-password p{font-size:15px;margin-bottom:18px}
.esm-coming-error{background:#fdecec;border:1px solid #f3b8b8;color:#8f1d1d;border-radius:10px;padding:11px 14px;font-weight:700;font-size:14px;margin:0 auto 14px;max-width:420px}
.esm-coming-form{display:flex;gap:14px;justify-content:center;flex-wrap:wrap}
.esm-coming-input-wrap{position:relative;display:block;flex:1 1 240px;max-width:320px}
.esm-coming-input{width:100%;font-size:17px;font-weight:700;letter-spacing:.08em;text-align:center;padding:14px 46px 14px 16px;border:2px solid #E3D5D8;border-radius:12px;color:var(--esm-deep);background:#fff}
.esm-coming-input:focus{border-color:var(--esm-primary);box-shadow:0 0 0 4px rgba(8,102,245,.18);outline:none}
.esm-coming-show{position:absolute;right:6px;top:50%;transform:translateY(-50%);display:flex;align-items:center;justify-content:center;width:38px;height:38px;border:0;border-radius:9px;background:transparent;color:var(--esm-primary);cursor:pointer;padding:0}
.esm-coming-show:hover{background:#FAF1F2}
.esm-coming-show svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.esm-coming-show .esm-eye-off{display:none}
.esm-coming-show.is-showing .esm-eye-on{display:none}
.esm-coming-show.is-showing .esm-eye-off{display:block}
.esm-coming-submit{border:0;background:var(--esm-primary);color:#fff;font-weight:800;font-size:16px;border-radius:12px;padding:14px 26px;cursor:pointer;box-shadow:0 10px 22px rgba(110,31,46,.32)}
.esm-coming-submit:hover{background:var(--esm-deep)}
.esm-coming-password .esm-coming-note{font-size:13px;color:#6B5D58;margin:14px auto 0}
.esm-coming-owner{margin:16px auto 0!important;font-size:14px}
.esm-coming-owner a{color:var(--esm-primary);font-weight:700;text-decoration:none}
.esm-coming-owner a:hover{text-decoration:underline}
@media(max-width:560px){.esm-coming-card{padding:38px 24px 32px}.esm-coming-card h1{font-size:34px}.esm-coming-banner p{font-size:16px}.esm-coming-form{flex-direction:column;align-items:stretch;gap:14px}.esm-coming-input-wrap{flex:none;width:100%;max-width:none}.esm-coming-submit{width:100%}}
</style>
</head>
<body>
<div class="esm-coming-wrap">
<main class="esm-coming-card">
<?php if ( '' !== $logo ) : ?>
<img class="esm-coming-logo" src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $name ); ?>">
<?php endif; ?>
<span class="esm-coming-badge"><?php esc_html_e( 'Coming Soon', 'ecommerce-saas-manager' ); ?></span>
<h1><?php echo esc_html( sprintf( __( '%s is coming soon', 'ecommerce-saas-manager' ), $name ) ); ?></h1>
<?php if ( '' !== $tagline ) : ?>
<p class="esm-coming-store"><?php echo esc_html( $tagline ); ?></p>
<?php endif; ?>
<p><?php esc_html_e( 'Our new website is getting ready. Please check back shortly — we would love to hear from you in the meantime.', 'ecommerce-saas-manager' ); ?></p>
<?php if ( $show_password ) : ?>
<section class="esm-coming-password" aria-labelledby="esm-coming-password-title">
<div class="esm-coming-lock" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path><circle cx="12" cy="15" r="1.6" fill="currentColor" stroke="none"></circle></svg></div>
<h2 id="esm-coming-password-title"><?php esc_html_e( 'Enter password to preview', 'ecommerce-saas-manager' ); ?></h2>
<p><?php esc_html_e( 'This website is password protected while we get ready. Enter the password shared with you and the site will open for you.', 'ecommerce-saas-manager' ); ?></p>
<?php if ( '' !== $password_error ) : ?>
<div class="esm-coming-error" role="alert"><?php echo esc_html( $password_error ); ?></div>
<?php endif; ?>
<form class="esm-coming-form" method="post" action="<?php echo esc_url( $password_home ); ?>">
<?php wp_nonce_field( 'esm_preview_password' ); ?>
<input type="hidden" name="esm_preview_password_submit" value="1">
<input type="hidden" name="esm_preview_redirect" value="<?php echo esc_attr( $password_target ); ?>">
<span class="esm-coming-input-wrap">
<input class="esm-coming-input" type="password" name="esm_preview_password" placeholder="<?php esc_attr_e( 'Password', 'ecommerce-saas-manager' ); ?>" aria-label="<?php esc_attr_e( 'Password', 'ecommerce-saas-manager' ); ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" required<?php echo '' !== $password_error ? ' autofocus' : ''; ?>>
<button class="esm-coming-show" type="button" aria-label="<?php esc_attr_e( 'Show password', 'ecommerce-saas-manager' ); ?>" aria-pressed="false" title="<?php esc_attr_e( 'Show password', 'ecommerce-saas-manager' ); ?>"><svg class="esm-eye-on" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="esm-eye-off" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.2A9.8 9.8 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.2 3.9M6.6 6.9C3.4 8.8 2 12 2 12s3.5 7 10 7c1.5 0 2.9-.4 4.1-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg></button>
</span>
<button class="esm-coming-submit" type="submit"><?php esc_html_e( 'View Site', 'ecommerce-saas-manager' ); ?></button>
</form>
<p class="esm-coming-note"><?php esc_html_e( 'Correct password opens the preview in this browser for 30 days.', 'ecommerce-saas-manager' ); ?></p>
<p class="esm-coming-owner"><?php esc_html_e( 'Store owner?', 'ecommerce-saas-manager' ); ?> <a href="<?php echo esc_url( $owner_login_url ); ?>"><?php esc_html_e( 'Log in', 'ecommerce-saas-manager' ); ?></a></p>
</section>
<script>
(function(){var b=document.querySelector('.esm-coming-show'),i=document.querySelector('.esm-coming-input');if(!b||!i)return;b.addEventListener('click',function(){var show=i.type==='password';i.type=show?'text':'password';b.classList.toggle('is-showing',show);b.setAttribute('aria-pressed',show?'true':'false');b.setAttribute('aria-label',show?'Hide password':'Show password');b.title=show?'Hide password':'Show password';i.focus();});})();
</script>
<?php endif; ?>
<?php if ( '' !== $email || '' !== $phone || ! empty( $address ) || '' !== $hours ) : ?>
<section class="esm-coming-contact">
<h2><?php esc_html_e( 'Contact Us', 'ecommerce-saas-manager' ); ?></h2>
<ul>
<?php if ( '' !== $email ) : ?>
<li><span class="esm-coming-ico" aria-hidden="true">&#9993;</span><a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a></li>
<?php endif; ?>
<?php if ( '' !== $phone ) : ?>
<li><span class="esm-coming-ico" aria-hidden="true">&#9742;</span><a href="<?php echo esc_url( $tel_href ); ?>"><?php echo esc_html( $phone ); ?></a></li>
<?php endif; ?>
<?php if ( ! empty( $address ) ) : ?>
<li><span class="esm-coming-ico" aria-hidden="true">&#9873;</span><?php echo esc_html( implode( ', ', $address ) ); ?></li>
<?php endif; ?>
<?php if ( '' !== $hours ) : ?>
<li><span class="esm-coming-ico" aria-hidden="true">&#9719;</span><?php echo nl2br( esc_html( $hours ) ); ?></li>
<?php endif; ?>
</ul>
</section>
<?php endif; ?>
</main>
</div>
<footer class="esm-coming-banner">
<p><?php echo wp_kses_post( __( 'Want a website like this? <strong>Build your free eCommerce website with AI</strong> at Shopeyai.com — 1 month free trial, no card required.', 'ecommerce-saas-manager' ) ); ?></p>
<a class="esm-coming-cta" href="https://shopeyai.com/get-started/"><?php esc_html_e( 'Build My Free Website', 'ecommerce-saas-manager' ); ?></a>
<p class="esm-coming-powered"><?php echo wp_kses_post( sprintf( __( 'Powered by %s - Your eCommerce Website Builder with AI', 'ecommerce-saas-manager' ), '<a href="https://shopeyai.com/">Shopeyai.com</a>' ) ); ?></p>
</footer>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Draft/preview gate for REST: WP REST and the WooCommerce
	 * Store API must not expose a Draft site's pages/products
	 * to the public. Owner/staff/Network Admin (authenticated)
	 * and signed preview links still work.
	 *
	 * @param mixed $result Dispatch result so far.
	 * @param mixed $server REST server.
	 * @param mixed $request REST request.
	 * @return mixed
	 */
	public function block_non_public_rest( $result, $server = null, $request = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- filter signature.
		if ( null !== $result ) {
			return $result;
		}
		$store = $this->safe_non_public_store();
		if ( ! $store || $this->visitor_can_preview( $store ) ) {
			return $result;
		}
		return new \WP_Error(
			'esm_site_not_live',
			__( 'This website is not live yet.', 'ecommerce-saas-manager' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Draft/preview gate for admin-ajax public actions.
	 */
	public function guard_non_public_ajax() {
		if ( ! wp_doing_ajax() ) {
			return;
		}
		$store = $this->safe_non_public_store();
		if ( ! $store || $this->visitor_can_preview( $store ) ) {
			return;
		}
		status_header( 503 );
		nocache_headers();
		wp_die(
			esc_html__( 'This website is not live yet.', 'ecommerce-saas-manager' ),
			esc_html( $store->name ),
			array( 'response' => 503 )
		);
	}

	/**
	 * Draft/preview gate for XML-RPC.
	 *
	 * @param bool $enabled Whether XML-RPC is enabled.
	 * @return bool
	 */
	public function filter_xmlrpc_enabled( $enabled ) {
		$store = $this->safe_non_public_store();
		if ( $store && ! $this->visitor_can_preview( $store ) ) {
			return false;
		}
		return $enabled;
	}

	/**
	 * Noindex non-public stores.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public function filter_robots( $robots ) {
		if ( ! is_array( $robots ) ) {
			$robots = array();
		}
		if ( $this->safe_non_public_store() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/**
	 * Whether this visitor may buy from a non-public store
	 * (v1.20.252): a Draft/Coming soon store stays hidden from
	 * the public, but whoever was let in to preview it — the
	 * share-password cookie, a signed/private preview link,
	 * owner/staff/Network Admin login — and any logged-in
	 * visitor (e.g. a customer who logged in at checkout after
	 * unlocking the preview) can add to cart and check out.
	 * Public visitors without the password still get Coming
	 * soon and cannot purchase. Suspended/archived/deleted
	 * stores stay blocked for everyone.
	 *
	 * @param object|null $store Non-public store row (null = public).
	 * @return bool
	 */
	private function visitor_can_purchase( $store ) {
		if ( ! $store ) {
			return true;
		}
		$status      = strtolower( trim( (string) ( $store->status ?? '' ) ) );
		$site_status = strtolower( trim( self::option_string( 'ecommerce_saas_manager_store_status' ) ) );
		$draft       = in_array( $status, array( 'preview', 'draft' ), true )
			|| in_array( $site_status, array( 'preview', 'draft' ), true );
		if ( ! $draft ) {
			return false;
		}
		$metadata = json_decode( is_scalar( $store->metadata_json ?? '' ) ? (string) $store->metadata_json : '', true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( ! empty( $metadata['soft_deleted_at'] ) || ! empty( $metadata['network_deleted_at'] )
			|| '' !== self::option_string( 'ecommerce_saas_manager_soft_deleted_at' ) ) {
			return false;
		}
		return $this->visitor_can_preview( $store )
			|| ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() );
	}

	/**
	 * Block purchases on a non-public store for visitors who
	 * may not preview it (section 45, v1.20.252). Preview-
	 * unlocked and logged-in visitors keep normal WooCommerce
	 * purchasability, so the add-to-cart button, ?add-to-cart=
	 * links and product grids work during a Draft preview.
	 *
	 * @param bool   $purchasable Current value.
	 * @param object $product Product.
	 * @return bool
	 */
	public function filter_purchasable( $purchasable, $product ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- filter signature.
		$store = $this->safe_non_public_store();
		return ( ! $store || $this->visitor_can_purchase( $store ) ) ? $purchasable : false;
	}

	/**
	 * Block checkout submission on a non-public store for
	 * visitors who may not preview it; preview-unlocked and
	 * logged-in visitors can check out (v1.20.252).
	 */
	public function block_preview_checkout() {
		$store = $this->safe_non_public_store();
		if ( $store && ! $this->visitor_can_purchase( $store ) && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice(
				__( 'This store is not published yet, so checkout is unavailable.', 'ecommerce-saas-manager' ),
				'error'
			);
		}
	}

	/**
	 * Template slug when the current site is a template demo site,
	 * else ''. Real stores (no marker) are never affected.
	 *
	 * @return string
	 */
	private function current_demo_template_slug() {
		return DemoSite::slug_for_blog( get_current_blog_id() );
	}

	/**
	 * Build-with-this-template CTA URL for a demo site.
	 *
	 * @param string $template_slug Demo template slug.
	 * @return string
	 */
	private function demo_build_url( $template_slug ) {
		$url = network_site_url( '/get-started/' );
		return '' !== $template_slug ? add_query_arg( 'template', $template_slug, $url ) : $url;
	}

	/**
	 * Server block: classic checkout submission on a demo site.
	 */
	public function block_demo_checkout() {
		if ( '' !== $this->current_demo_template_slug() && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice(
				__( 'This is a demo site. Orders cannot be placed.', 'ecommerce-saas-manager' ),
				'error'
			);
		}
	}

	/**
	 * Server block: WooCommerce Blocks / Store API checkout POST on
	 * a demo site, rejected before any order is created.
	 *
	 * @param mixed            $result  Short-circuit result.
	 * @param \WP_REST_Server  $server  REST server (unused).
	 * @param \WP_REST_Request $request REST request.
	 * @return mixed WP_Error on a demo checkout, else $result.
	 */
	public function block_demo_store_api_checkout( $result, $server, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- filter signature.
		if ( null !== $result || ! $request || ! self::is_store_api_checkout_request( $request->get_method(), $request->get_route() ) ) {
			return $result;
		}
		if ( '' === $this->current_demo_template_slug() ) {
			return $result;
		}
		return new \WP_Error(
			'esm_demo_checkout_blocked',
			__( 'This is a demo site. Orders cannot be placed.', 'ecommerce-saas-manager' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * No payment methods on a demo site, so Place Order can never
	 * complete even if the button is re-enabled in the browser.
	 *
	 * @param array $gateways Available gateways.
	 * @return array
	 */
	public function disable_demo_payment_gateways( $gateways ) {
		if ( is_admin() ) {
			return $gateways;
		}
		return '' !== $this->current_demo_template_slug() ? array() : $gateways;
	}

	/**
	 * Demo template slug when the notice bar should show on this
	 * request, else '' (real stores, main site, admin/editor).
	 *
	 * @return string
	 */
	private function demo_notice_bar_slug() {
		$slug = $this->current_demo_template_slug();
		$main = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 1;
		$show = DemoSite::notice_bar_should_show(
			get_current_blog_id(),
			$main,
			$slug,
			is_admin(),
			function_exists( 'is_customize_preview' ) && is_customize_preview()
		);
		return $show ? $slug : '';
	}

	/**
	 * Persistent top notice bar on template demo sites only:
	 * "Demo template — orders cannot be placed or fulfilled here"
	 * + Build website with this template CTA. Static bar above
	 * the header (wp_body_open), own scoped CSS class, so none of
	 * the header designs change; sticky headers stick below it
	 * once it scrolls away.
	 */
	public function render_demo_notice_bar() {
		$slug = $this->demo_notice_bar_slug();
		if ( '' === $slug || $this->demo_notice_bar_printed ) {
			return;
		}
		$this->demo_notice_bar_printed = true;
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- DemoSite::notice_bar_html escapes; CSS is a fixed scoped string.
		echo '<style id="esm-demo-notice-bar-style">' . DemoSite::notice_bar_css() . '</style>'
			. DemoSite::notice_bar_html( $slug, $this->demo_build_url( $slug ) );
	}

	/**
	 * Fallback for themes without wp_body_open: insert the same
	 * bar as the first body child. No-op when wp_body_open
	 * already printed it, and on non-demo sites.
	 */
	public function render_demo_notice_bar_fallback() {
		if ( $this->demo_notice_bar_printed ) {
			return;
		}
		$slug = $this->demo_notice_bar_slug();
		if ( '' === $slug ) {
			return;
		}
		?>
		<script id="esm-demo-notice-bar-script">
		(function(){
			if(document.querySelector('.esm-demo-notice-bar')||!document.body){return;}
			var style=document.createElement('style');style.id='esm-demo-notice-bar-style';
			style.textContent=<?php echo wp_json_encode( DemoSite::notice_bar_css() ); ?>;
			document.head.appendChild(style);
			var bar=document.createElement('div');bar.className='esm-demo-notice-bar';bar.setAttribute('role','note');
			bar.setAttribute('data-esm-demo-template',<?php echo wp_json_encode( $slug ); ?>);
			var text=document.createElement('span');text.className='esm-demo-notice-bar-text';
			text.textContent=<?php echo wp_json_encode( DemoSite::notice_bar_text() ); ?>;
			var cta=document.createElement('a');cta.className='esm-demo-notice-bar-cta';
			cta.href=<?php echo wp_json_encode( $this->demo_build_url( $slug ) ); ?>;
			cta.textContent='Build website with this template';
			bar.appendChild(text);bar.appendChild(cta);
			document.body.insertBefore(bar,document.body.firstChild);
		})();
		</script>
		<?php
	}

	/**
	 * Cart/checkout UI on a demo site: hide/remove Place Order (Blocks +
	 * classic, checkout only) and show the demo notice with the build CTA. The
	 * server blocks above enforce it; this only presents it.
	 */
	public function render_demo_checkout_notice() {
		$on_cart     = function_exists( 'is_cart' ) && is_cart();
		$on_checkout = function_exists( 'is_checkout' ) && is_checkout()
			&& ! ( function_exists( 'is_order_received_page' ) && is_order_received_page() );
		if ( is_admin() || ( ! $on_cart && ! $on_checkout ) ) {
			return;
		}
		$template_slug = $this->current_demo_template_slug();
		if ( '' === $template_slug ) {
			return;
		}
		$notice = __( 'This is a demo site. Orders cannot be placed.', 'ecommerce-saas-manager' );
		$cta    = __( 'Build website with this template', 'ecommerce-saas-manager' );
		$url    = $this->demo_build_url( $template_slug );
		?>
		<style id="esm-demo-checkout-style">
		.wc-block-components-checkout-place-order-button,#place_order{display:none!important}
		.esm-demo-checkout-notice{max-width:1200px;margin:16px auto;padding:16px 20px;border:1px solid #f3c2cb;background:#fff5f7;color:#102344;border-radius:12px;text-align:center;font-weight:600}
		.esm-demo-checkout-notice a{display:inline-block;margin-top:10px;padding:10px 18px;border-radius:999px;background:#ef233c;color:#fff!important;text-decoration:none;font-weight:700}
		</style>
		<script id="esm-demo-checkout-script">
		(function(){
			var notice=<?php echo wp_json_encode( $notice ); ?>,cta=<?php echo wp_json_encode( $cta ); ?>,url=<?php echo wp_json_encode( $url ); ?>;
			function apply(){
				document.querySelectorAll('.wc-block-components-checkout-place-order-button,#place_order').forEach(function(b){b.remove();});
				if(document.querySelector('.esm-demo-checkout-notice')){return;}
				var box=document.createElement('div');box.className='esm-demo-checkout-notice';box.setAttribute('role','alert');
				box.appendChild(document.createTextNode(notice));box.appendChild(document.createElement('br'));
				var a=document.createElement('a');a.href=url;a.textContent=cta;box.appendChild(a);
				var target=document.querySelector('.wp-block-woocommerce-checkout,form.checkout,.woocommerce-checkout,.wp-block-woocommerce-cart,form.woocommerce-cart-form,.woocommerce-cart-form');
				if(target&&target.parentNode){target.parentNode.insertBefore(box,target);}
			}
			apply();
			new MutationObserver(apply).observe(document.body,{childList:true,subtree:true});
		})();
		</script>
		<?php
	}

	/**
	 * Server block: newsletter / contact submissions on a template
	 * demo site, rejected before anything is saved or emailed.
	 * Live user stores and the main site are never affected.
	 *
	 * @param mixed            $result  Short-circuit result.
	 * @param \WP_REST_Server  $server  REST server (unused).
	 * @param \WP_REST_Request $request REST request.
	 * @return mixed WP_Error on a demo form submission, else $result.
	 */
	public function block_demo_form_submissions( $result, $server, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- filter signature.
		if ( null !== $result || ! $request || ! DemoSite::is_form_submission_request( $request->get_method(), $request->get_route() ) ) {
			return $result;
		}
		if ( '' === $this->current_demo_template_slug() ) {
			return $result;
		}
		return new \WP_Error(
			'esm_demo_form_disabled',
			__( 'This is a demo site. Newsletter signup and contact messages are disabled.', 'ecommerce-saas-manager' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Demo-site form UI: register form/switch removed (login stays),
	 * newsletter + contact forms visible but disabled with a demo
	 * notice. The server blocks above enforce it; this presents it.
	 */
	public function render_demo_disabled_forms() {
		if ( is_admin() || '' === $this->current_demo_template_slug() ) {
			return;
		}
		$notice = __( 'This is a demo site. Newsletter signup and contact messages are disabled.', 'ecommerce-saas-manager' );
		?>
		<style id="esm-demo-forms-style">
		#customer_login .u-column2,#customer_login form.woocommerce-form-register,#customer_login form.register,.saas-customer-register,[data-saas-auth-show="register"]{display:none!important}
		#customer_login .u-column1,#customer_login.saas-auth-show-register .u-column1{display:block!important}
		.saas-newsletter__form[data-esm-demo-disabled] .saas-newsletter__message,.saas-contact-form__form[data-esm-demo-disabled] .saas-contact-form__message{display:block;margin-top:10px;font-weight:600}
		</style>
		<script id="esm-demo-forms-script">
		(function(){
			var notice=<?php echo wp_json_encode( $notice ); ?>;
			function apply(){
				document.querySelectorAll('#customer_login .u-column2,#customer_login form.woocommerce-form-register,#customer_login form.register,.saas-customer-register,[data-saas-auth-show="register"]').forEach(function(el){el.remove();});
				document.querySelectorAll('#customer_login .u-column1,.saas-customer-login').forEach(function(el){el.hidden=false;el.removeAttribute('aria-hidden');});
				document.querySelectorAll('.saas-newsletter__form,.saas-contact-form__form').forEach(function(form){
					if(form.dataset.esmDemoDisabled)return;
					form.dataset.esmDemoDisabled='1';
					form.setAttribute('aria-disabled','true');
					form.querySelectorAll('input,textarea,select,button').forEach(function(el){el.disabled=true;});
					var msg=form.querySelector('.saas-newsletter__message,.saas-contact-form__message');
					if(msg){msg.textContent=notice;}
				});
			}
			document.addEventListener('submit',function(e){
				if(e.target&&e.target.matches&&e.target.matches('.saas-newsletter__form,.saas-contact-form__form,form.woocommerce-form-register,form.register')){e.preventDefault();e.stopPropagation();}
			},true);
			apply();
			new MutationObserver(apply).observe(document.body,{childList:true,subtree:true});
		})();
		</script>
		<?php
	}

	// -----------------------------------------------------------------
	// Formatting.
	// -----------------------------------------------------------------

	/**
	 * REST/admin representation of a store.
	 *
	 * @param object|null $store Store row.
	 * @return array|null
	 */
	public function format_store( $store ) {
		if ( ! $store ) {
			return null;
		}
		$type     = $store->website_type_id ? $this->website_types->get_type( (int) $store->website_type_id ) : null;
		$category = $store->business_category_id ? $this->website_types->get_category( (int) $store->business_category_id ) : null;
		// Plan comes from the linked subscription (source of
		// truth after renewals/plan changes); the store row's
		// plan_id is only the plan at creation and goes stale.
		$subscription = $store->subscription_id ? $this->subscriptions->get( (int) $store->subscription_id ) : null;
		$plan_id      = $subscription ? (int) $subscription->plan_id : ( $store->plan_id ? (int) $store->plan_id : null );
		$plan         = $plan_id ? $this->plans->get_plan( $plan_id ) : null;
		$owner        = get_userdata( (int) $store->owner_id );
		$metadata     = json_decode( (string) ( $store->metadata_json ?? '' ), true );
		$metadata     = is_array( $metadata ) ? $metadata : array();
		// A blog permanently deleted from Network Admin leaves
		// the store row behind; treat it as deleted/hidden.
		$blog_exists  = ! $store->blog_id || ! function_exists( 'get_site' ) || (bool) get_site( (int) $store->blog_id );

		return array(
			'id'                      => (int) $store->id,
			'blog_id'                 => $store->blog_id ? (int) $store->blog_id : null,
			'site_id'                 => $store->blog_id ? (int) $store->blog_id : null,
			'owner_id'                => (int) $store->owner_id,
			'owner_name'              => $owner ? $owner->display_name : null,
			'owner_email'             => $owner ? $owner->user_email : null,
			'name'                    => $store->name,
			'subdomain'               => $store->subdomain,
			'custom_domain'           => $store->custom_domain,
			'custom_domain_live'      => '' !== self::live_custom_domain( $store ),
			'custom_domain_url'       => '' !== self::live_custom_domain( $store ) ? 'https://' . self::live_custom_domain( $store ) . '/' : null,
			'subdomain_url'           => $store->blog_id ? get_site_url( (int) $store->blog_id, '/' ) : null,
			'url'                     => $this->store_url( $store ),
			'dashboard_url'           => $store->blog_id ? get_admin_url( (int) $store->blog_id ) : null,
			'plan_id'                 => $plan_id,
			'plan_name'               => $plan ? $plan->name : null,
			'subscription_id'         => $store->subscription_id ? (int) $store->subscription_id : null,
			'website_type_id'         => $store->website_type_id ? (int) $store->website_type_id : null,
			'website_type'            => $type ? $type->name : null,
			'website_type_slug'       => $type ? $type->slug : null,
			'business_category_id'    => $store->business_category_id ? (int) $store->business_category_id : null,
			'business_category'       => $category ? $category->name : null,
			'business_subcategory_id' => $store->business_subcategory_id ? (int) $store->business_subcategory_id : null,
			'template_slug'           => $store->template_slug,
			'onboarding_session_id'   => $store->onboarding_session_id ? (int) $store->onboarding_session_id : null,
			'status'                  => $store->status,
			'is_built_draft'          => self::is_trial_draft_metadata( $metadata ),
			'is_trial_draft'          => self::is_trial_draft_metadata( $metadata ),
			'is_soft_deleted'         => ! empty( $metadata['soft_deleted_at'] ),
			'soft_deleted_at'         => ! empty( $metadata['soft_deleted_at'] ) ? $metadata['soft_deleted_at'] : null,
			'soft_deleted_by'         => ! empty( $metadata['soft_deleted_by'] ) ? (int) $metadata['soft_deleted_by'] : null,
			'soft_deleted_via'        => ! empty( $metadata['soft_deleted_via'] ) ? $metadata['soft_deleted_via'] : null,
			'network_deleted_at'      => ! empty( $metadata['network_deleted_at'] ) ? $metadata['network_deleted_at'] : null,
			'blog_exists'             => $blog_exists,
			'hidden_from_owner'       => self::store_hidden_from_owner( $metadata, (int) $store->owner_id, (string) $store->status, $blog_exists ),
			'created_at'              => $store->created_at,
			'published_at'            => $store->published_at,
			'expires_at'              => $store->expires_at,
		);
	}

	/**
	 * REST/admin representation of a job (spec section 44 shape).
	 *
	 * @param object|null $job Job row.
	 * @param bool        $with_steps Include step rows.
	 * @return array|null
	 */
	public function format_job( $job, $with_steps = false ) {
		if ( ! $job ) {
			return null;
		}
		$store  = $this->repository->get_store( (int) $job->store_id );
		$labels = self::steps();
		$data   = array(
			'job_id'          => (int) $job->id,
			'id'              => (int) $job->id,
			'store_id'        => (int) $job->store_id,
			'status'          => $job->status,
			'progress'        => (int) $job->progress_percent,
			'progress_percent' => (int) $job->progress_percent,
			'current_step'    => $job->current_step
				? ( isset( $labels[ $job->current_step ] ) ? $labels[ $job->current_step ] : $job->current_step )
				: null,
			'current_step_key' => $job->current_step,
			'completed_steps' => (int) $job->completed_steps,
			'total_steps'     => (int) $job->total_steps,
			'attempts'        => (int) $job->attempts,
			'error_code'      => $job->error_code,
			'error_message'   => $job->error_message,
			'site_id'         => $store && $store->blog_id ? (int) $store->blog_id : null,
			'preview_url'     => $store ? $this->store_url( $store ) : null,
			'dashboard_url'   => $store && $store->blog_id ? get_admin_url( (int) $store->blog_id ) : null,
			'queued_at'       => $job->queued_at,
			'started_at'      => $job->started_at,
			'completed_at'    => $job->completed_at,
			'heartbeat_at'    => isset( $job->heartbeat_at ) ? $job->heartbeat_at : null,
			'store_status'    => $store ? $store->status : null,
		);
		if ( $with_steps ) {
			$data['steps'] = array();
			foreach ( $this->repository->list_steps( (int) $job->id ) as $step ) {
				$data['steps'][] = array(
					'step_key'     => $step->step_key,
					'label'        => $step->label,
					'status'       => $step->status,
					'attempts'     => (int) $step->attempts,
					'message'      => $step->message,
					'started_at'   => $step->started_at,
					'completed_at' => $step->completed_at,
				);
			}
		}
		return $data;
	}
}
