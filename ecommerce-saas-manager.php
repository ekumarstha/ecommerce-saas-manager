<?php
/**
 * Plugin Name: eCommerce SaaS Manager
 * Plugin URI: https://myecommercey.com/
 * Description: Network-activated SaaS manager for the MyEcommercey WordPress Multisite + WooCommerce platform. Central plans, subscriptions, websites, tenants, payments, domains and platform administration.
 * Version: 1.20.43
 * Author: MyEcommercey
 * Author URI: https://myecommercey.com/
 * Text Domain: ecommerce-saas-manager
 * Domain Path: /languages
 * Network: true
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package EcommerceSaasManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECOMMERCE_SAAS_MANAGER_VERSION', '1.20.43' );
define( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_FILE', __FILE__ );
define( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ECOMMERCE_SAAS_MANAGER_TEXT_DOMAIN', 'ecommerce-saas-manager' );

/*
 * Autoloading: prefer the Composer autoloader when `composer install`
 * has been run. Fall back to a small PSR-4 autoloader so the plugin
 * still loads on servers without a vendor/ directory.
 */
$esm_autoload = ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'vendor/autoload.php';
if ( file_exists( $esm_autoload ) ) {
	require_once $esm_autoload;
} else {
	spl_autoload_register(
		function ( $class ) {
			$prefix = 'EcommerceSaasManager\\';
			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}
			$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
			if ( 0 === strpos( $relative, 'Modules/' ) ) {
				$file = ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'modules/' . substr( $relative, strlen( 'Modules/' ) ) . '.php';
			} else {
				$file = ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'includes/' . $relative . '.php';
			}
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( 'EcommerceSaasManager\Core\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'EcommerceSaasManager\Core\Plugin', 'deactivate' ) );

/**
 * Get the plugin singleton instance.
 *
 * @return \EcommerceSaasManager\Core\Plugin
 */
function ecommerce_saas_manager() {
	return \EcommerceSaasManager\Core\Plugin::instance();
}

add_action( 'plugins_loaded', array( ecommerce_saas_manager(), 'init' ) );

/**
 * Default platform favicon (bundled square logo crop) for the main
 * site, dashboard/admin/login and every store. An owner-set site
 * icon always wins: we only fill in when WordPress has none.
 */
function esm_default_favicon_url() {
	return ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/images/favicon.png';
}
function esm_default_site_icon_url( $url ) {
	return $url ? $url : esm_default_favicon_url();
}
add_filter( 'get_site_icon_url', 'esm_default_site_icon_url' );
function esm_default_favicon_tags() {
	if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
		return; // Owner custom site icon wins.
	}
	$url = esc_url( esm_default_favicon_url() );
	echo '<link rel="icon" type="image/png" sizes="512x512" href="' . $url . '">' . "\n";
	echo '<link rel="icon" type="image/png" sizes="192x192" href="' . $url . '">' . "\n";
	echo '<link rel="icon" type="image/png" sizes="32x32" href="' . $url . '">' . "\n";
	echo '<link rel="apple-touch-icon" href="' . $url . '">' . "\n";
}
add_action( 'wp_head', 'esm_default_favicon_tags', 5 );
add_action( 'admin_head', 'esm_default_favicon_tags', 5 );
add_action( 'login_head', 'esm_default_favicon_tags', 5 );
