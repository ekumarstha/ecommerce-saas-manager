<?php
/**
 * Activation / deactivation handling.
 *
 * Activation requires WordPress Multisite and runs the database
 * migrations plus default settings seeding. Deactivation never deletes
 * business or customer data (see uninstall.php for the explicit
 * opt-in removal path).
 *
 * @package EcommerceSaasManager\Installer
 */

namespace EcommerceSaasManager\Installer;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Database\Migrator;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Onboarding\OnboardingRepository;
use EcommerceSaasManager\Modules\Onboarding\OnboardingService;
use EcommerceSaasManager\Modules\Plans\PlanService;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeRepository;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeService;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installer service.
 */
class Installer {

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		if ( ! is_multisite() ) {
			deactivate_plugins( plugin_basename( ECOMMERCE_SAAS_MANAGER_PLUGIN_FILE ) );
			wp_die(
				esc_html__( 'Shopeyai Manager requires WordPress Multisite. Please convert this installation to Multisite first, then network-activate the plugin.', 'ecommerce-saas-manager' ),
				esc_html__( 'Multisite required', 'ecommerce-saas-manager' ),
				array( 'back_link' => true )
			);
		}

		$migrator = new Migrator();
		$result   = $migrator->run();

		if ( null !== $result['failed'] ) {
			wp_die(
				sprintf(
					/* translators: %s: migration version. */
					esc_html__( 'Shopeyai Manager could not finish its database setup (migration %s failed). Please check the system logs and try again.', 'ecommerce-saas-manager' ),
					esc_html( $result['failed'] )
				),
				esc_html__( 'Database setup failed', 'ecommerce-saas-manager' ),
				array( 'back_link' => true )
			);
		}

		self::seed_default_settings();

		// Seed the feature catalog + default plans once (Phase 2,
		// idempotent; also runs after migrations on admin_init).
		$plan_service = new PlanService( new PlanRepository(), new Capabilities(), new Logger() );
		$plan_service->seed_defaults();

		// Seed website types/categories/templates + onboarding
		// questions (v1.3.0, idempotent).
		$capabilities          = new Capabilities();
		$logger                = new Logger();
		$website_type_repo     = new WebsiteTypeRepository();
		$website_type_service  = new WebsiteTypeService( $website_type_repo, $capabilities, $logger );
		$website_type_service->seed_defaults();
		$onboarding_service = new OnboardingService( new OnboardingRepository(), $website_type_repo, $capabilities, $logger );
		$onboarding_service->seed_defaults();
	}

	/**
	 * Run on plugin deactivation. Deliberately removes nothing.
	 */
	public static function deactivate() {
		// No data is deleted on deactivation, by design (spec section 53).
		$timestamp = wp_next_scheduled( 'ecommerce_saas_manager_daily_billing' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'ecommerce_saas_manager_daily_billing' );
		}
	}

	/**
	 * Seed the default network settings (only when not already set).
	 */
	private static function seed_default_settings() {
		$defaults = array(
			'platform_name'    => ( 'myecommercey' === strtolower( trim( (string) get_site_option( 'site_name', '' ) ) ) || '' === trim( (string) get_site_option( 'site_name', '' ) ) ) ? 'Shopeyai' : get_site_option( 'site_name', 'Shopeyai' ),
			'default_currency' => 'USD',
			'default_language' => get_locale(),
			'default_timezone' => 'UTC',
		);

		$existing = get_site_option( 'ecommerce_saas_manager_settings', array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		update_site_option( 'ecommerce_saas_manager_settings', array_merge( $defaults, $existing ) );
	}
}
