<?php
/**
 * Per-site customer account settings (builder spec section 15).
 *
 * Stored as one site option per store so onboarding/provisioning can
 * write the owner's answers and every customer feature can read them
 * through one defaults helper. Unknown keys are dropped on save.
 *
 * `identity_mode` records the customer identity architecture:
 * `custom_tables` (Option A, current) keeps customers only in the
 * per-site tables; `shadow_accounts` (Option B) is reserved for a
 * future adapter and is not implemented yet.
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

use EcommerceSaasManager\Modules\Provisioning\DemoSite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer settings store.
 */
class CustomerSettings {

	/**
	 * Per-site option name.
	 */
	const OPTION = 'ecommerce_saas_manager_customer_settings';

	/** Identity mode: customers only in per-site tables (Option A). */
	const IDENTITY_CUSTOM_TABLES = 'custom_tables';

	/** Identity mode: reserved for the future shadow-account adapter. */
	const IDENTITY_SHADOW_ACCOUNTS = 'shadow_accounts';

	/**
	 * Default settings (pure; no WordPress dependency).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Spec section 15 owner choices.
			'allow_registration'         => true,
			'guest_checkout'             => true,
			'require_email_verification' => false,
			'google_login'               => false,
			'apple_login'                => false,
			'saved_addresses'            => true,
			'order_history'              => true,
			'wishlist'                   => false,
			'reviews'                    => true,
			'loyalty'                    => false,
			'account_deletion'           => true,
			// Session / password / lockout policy.
			'session_lifetime_days'      => 30,
			'password_min_length'        => 8,
			'max_login_attempts'         => 5,
			'lockout_minutes'            => 15,
			// Architecture (Option A now, Option B adapter later).
			'identity_mode'              => self::IDENTITY_CUSTOM_TABLES,
		);
	}

	/**
	 * Validate + merge raw input over the defaults (pure).
	 *
	 * Only known keys survive; booleans are cast, numeric policy values
	 * are clamped to sane ranges, identity_mode is allow-listed.
	 *
	 * @param array $input Raw settings input.
	 * @return array Complete settings array.
	 */
	public static function sanitize( $input ) {
		$settings = self::defaults();
		if ( ! is_array( $input ) ) {
			return $settings;
		}

		$boolean_keys = array(
			'allow_registration',
			'guest_checkout',
			'require_email_verification',
			'google_login',
			'apple_login',
			'saved_addresses',
			'order_history',
			'wishlist',
			'reviews',
			'loyalty',
			'account_deletion',
		);
		foreach ( $boolean_keys as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$settings[ $key ] = (bool) $input[ $key ];
			}
		}

		$ranges = array(
			'session_lifetime_days' => array( 1, 365 ),
			'password_min_length'   => array( 6, 64 ),
			'max_login_attempts'    => array( 3, 20 ),
			'lockout_minutes'       => array( 1, 1440 ),
		);
		foreach ( $ranges as $key => $range ) {
			if ( array_key_exists( $key, $input ) && is_numeric( $input[ $key ] ) ) {
				$settings[ $key ] = max( $range[0], min( $range[1], (int) $input[ $key ] ) );
			}
		}

		if ( isset( $input['identity_mode'] )
			&& in_array( $input['identity_mode'], array( self::IDENTITY_CUSTOM_TABLES, self::IDENTITY_SHADOW_ACCOUNTS ), true )
		) {
			$settings['identity_mode'] = $input['identity_mode'];
		}

		return $settings;
	}

	/**
	 * Settings for a site (defaults merged with stored values).
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return array
	 */
	public static function get( $blog_id = 0 ) {
		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			$blog_id = get_current_blog_id();
		}

		$stored   = get_blog_option( $blog_id, self::OPTION, array() );
		$settings = self::sanitize( is_array( $stored ) ? $stored : array() );

		// Registration policy (v1.20.111): live user stores keep
		// customer registration (captcha popup), template demo
		// sites have it disabled — whatever was stored before.
		$main_blog_id = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 1;
		if ( $blog_id !== $main_blog_id ) {
			$settings['allow_registration'] = DemoSite::registration_allowed_for_blog(
				$blog_id,
				$main_blog_id,
				DemoSite::is_demo_blog( $blog_id )
			);
		}

		return $settings;
	}

	/**
	 * One setting value for a site.
	 *
	 * @param string $key Setting key.
	 * @param int    $blog_id Site ID (0 = current site).
	 * @return mixed
	 */
	public static function value( $key, $blog_id = 0 ) {
		$settings = self::get( $blog_id );
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : null;
	}

	/**
	 * Whether a boolean setting is enabled for a site.
	 *
	 * @param string $key Setting key.
	 * @param int    $blog_id Site ID (0 = current site).
	 * @return bool
	 */
	public static function is_enabled( $key, $blog_id = 0 ) {
		return (bool) self::value( $key, $blog_id );
	}

	/**
	 * Save settings for a site (validated; unknown keys dropped).
	 *
	 * Onboarding/provisioning write the owner's answers through here.
	 *
	 * @param int   $blog_id Site ID (0 = current site).
	 * @param array $settings Raw settings input.
	 * @return array The saved settings.
	 */
	public static function update( $blog_id, $settings ) {
		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			$blog_id = get_current_blog_id();
		}

		$clean = self::sanitize( is_array( $settings ) ? $settings : array() );
		update_blog_option( $blog_id, self::OPTION, $clean );

		return $clean;
	}
}
