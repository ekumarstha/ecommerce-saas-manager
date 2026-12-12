<?php
/**
 * Plugin bootstrap: singleton that wires the core services together.
 *
 * @package EcommerceSaasManager\Core
 */

namespace EcommerceSaasManager\Core;

use EcommerceSaasManager\Database\Migrator;
use EcommerceSaasManager\Modules\Features\FeatureLimitEngine;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Plans\PlansAdminPage;
use EcommerceSaasManager\Modules\Plans\PlanService;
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

		$this->admin_menu = new AdminMenu( $this, $this->plans_admin );
		$this->rest       = new RestController( $this );

		add_action( 'network_admin_menu', array( $this->admin_menu, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this->admin_menu, 'enqueue_assets' ) );
		add_action( 'rest_api_init', array( $this->rest, 'register_routes' ) );
		add_action( 'admin_init', array( $this, 'maybe_run_migrations' ) );
		// After migrations/seeding (priority 10), before any output.
		add_action( 'admin_init', array( $this->plans_admin, 'handle_actions' ), 20 );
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
}
