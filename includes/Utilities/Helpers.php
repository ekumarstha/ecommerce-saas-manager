<?php
/**
 * Small shared helpers.
 *
 * @package EcommerceSaasManager\Utilities
 */

namespace EcommerceSaasManager\Utilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helpers.
 */
class Helpers {

	/**
	 * Whether the installation is WordPress Multisite.
	 *
	 * @return bool
	 */
	public static function is_multisite() {
		return (bool) is_multisite();
	}

	/**
	 * Get a network table name with the base prefix.
	 *
	 * Example: Helpers::network_table( 'plans' ) returns `wp_saas_plans`
	 * on a default install.
	 *
	 * @param string $name Table suffix without prefix (e.g. 'plans').
	 * @return string Full table name.
	 */
	public static function network_table( $name ) {
		global $wpdb;
		return $wpdb->base_prefix . 'saas_' . sanitize_key( $name );
	}

	/**
	 * Current MySQL datetime string in the site timezone.
	 *
	 * @return string
	 */
	public static function now() {
		return current_time( 'mysql' );
	}

	/**
	 * Whether the current site is the network main site.
	 *
	 * @return bool
	 */
	public static function is_main_site() {
		if ( ! is_multisite() ) {
			return true;
		}
		return (bool) is_main_site();
	}
}
