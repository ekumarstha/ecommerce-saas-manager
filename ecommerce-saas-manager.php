<?php
/**
 * Plugin Name: Shopeyai Manager
 * Plugin URI: https://shopeyai.com/
 * Description: Network-activated SaaS manager for the Shopeyai WordPress Multisite + WooCommerce platform. Central plans, subscriptions, websites, tenants, payments, domains and platform administration.
 * Version: 1.20.255
 * Author: Shopeyai
 * Author URI: https://shopeyai.com/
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

define( 'ECOMMERCE_SAAS_MANAGER_VERSION', '1.20.255' );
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

/*
 * Dev copy guard (v1.20.159): dev.shopeyai.com runs the git
 * `dev` branch as a private test copy — never public, never
 * indexed, mail held, Stripe test mode. Registered at plugin
 * load; a no-op on live hosts. Test on dev, then merge
 * dev -> main to put the same code live.
 */
\EcommerceSaasManager\Core\DevEnvironment::register();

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

/*
 * WooCommerce Extensions must never register on a store site
 * (user directive 2026-12-13, root fix v1.20.52). Current
 * WooCommerce builds the visible "Extensions" item from its
 * Marketplace class as a wc-admin React route
 * (admin.php?page=wc-admin&path=/extensions), NOT the legacy
 * wc-addons slug — so every wc-addons-only menu removal missed
 * it live. WooCommerce's own switch is the
 * woocommerce_show_addons_page filter, evaluated when
 * WC_Admin_Menus is constructed; it must be registered at
 * plugin-load time, before plugins_loaded, or it is too late.
 * Returning false also stops the Marketplace class (and the
 * hidden wc-addons subscriptions page) from registering at
 * all. Main site keeps Extensions; stores never get it,
 * super admins included.
 */
add_filter(
	'woocommerce_show_addons_page',
	function ( $show ) {
		return ( function_exists( 'is_multisite' ) && is_multisite()
			&& function_exists( 'get_current_blog_id' ) && get_current_blog_id() > 1 )
			? false
			: $show;
	},
	PHP_INT_MAX
);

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

/**
 * Shopeyai.com Facebook Page as the main site's social link
 * (user 2026-12-15). Fills the main theme's Facebook social
 * theme_mod when it is empty or a '#' placeholder, so the top
 * bar, footer and schema sameAs always link to the Page. A
 * different URL set in Customizer > Shopeyai Social Media wins.
 * Main site only; store sites keep their own social links.
 */
function esm_default_facebook_url( $url ) {
	if ( function_exists( 'is_multisite' ) && is_multisite()
		&& function_exists( 'is_main_site' ) && ! is_main_site() ) {
		return $url;
	}
	return ( ! $url || '#' === $url )
		? 'https://www.facebook.com/profile.php?id=61597581602997'
		: $url;
}
add_filter( 'theme_mod_myecommercey_social_facebook', 'esm_default_facebook_url' );

/**
 * Active AI provider config for other plugins (v1.20.196,
 * server-side only; the key must never reach the frontend).
 *
 * No argument: DeepSeek first when enabled with a key saved
 * in Network Admin > Settings > AI Integrations, else the
 * first other enabled provider, else null. With a slug
 * ('deepseek'|'gemini'|'claude'|'openai'): that provider
 * only, when enabled with a key saved.
 *
 * @param string|null $provider Provider slug or null.
 * @return array|null {provider, name, model, api_key}
 */
function shopeyai_ai_provider_config( $provider = null ) {
	$integrations = new \EcommerceSaasManager\Modules\Integrations\AiIntegrations();
	return $integrations->provider_config( $provider );
}
