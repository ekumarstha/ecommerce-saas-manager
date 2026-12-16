<?php
/**
 * Store Apps (v1.20.172): Appearance > Apps (right under
 * Themes) lists the platform apps a store owner can use —
 * Google Merchant, QuickBooks Sync, Product Customizer,
 * Product Import, Shop Inline Editor, Newsletter, Contact Form,
 * SEO (v1.20.181).
 *
 * The network admin decides per app (System Manager >
 * Settings > Apps tab): allowed for store owners or hidden,
 * and free or a monthly subscription price. Owners only see
 * allowed apps. Free apps open straight away; paid apps show
 * "Subscribe $X/month" and go through Stripe Checkout
 * (recurring monthly, platform Stripe keys — test keys on
 * dev). A paid app's own admin screens stay hidden/blocked
 * for that store until its subscription is active.
 * Everything defaults to allowed + free, so existing stores
 * do not change on deploy. Super admins are never gated.
 *
 * The owner Apps page has search + pagination (v1.20.173)
 * because the app list will keep growing. The network
 * Settings > Apps tab has the same search + pagination
 * (v1.20.183, client-side like the plan Themes/Plugins
 * pickers): every app row stays in the one save form, so
 * apps on other pages keep their allowed/price settings
 * when saving. Without JS all rows show.
 *
 * App detail is two columns (v1.20.174): info on the left,
 * plan + status + activate/deactivate on the right. An app
 * activated at network level cannot be deactivated by a
 * store owner (button disabled, with a note); site-level
 * and built-in apps can be deactivated for that store only
 * and activated again from the same page.
 *
 * @package EcommerceSaasManager\Modules\Apps
 */

namespace EcommerceSaasManager\Modules\Apps;

use EcommerceSaasManager\Modules\Payments\Stripe\StripeClient;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Apps catalog + owner page + network admin control.
 */
final class StoreApps {

	const PAGE_SLUG       = 'esm-apps';
	const NETWORK_OPTION  = 'esm_apps_catalog_settings';
	const STORE_OPTION    = 'esm_store_apps';
	const APPS_PER_PAGE   = 9;

	/**
	 * @var StripeSettings|null
	 */
	private $stripe_settings;

	/**
	 * @var StripeClient|null
	 */
	private $stripe_client;

	/**
	 * @param StripeSettings|null $stripe_settings Platform Stripe settings.
	 * @param StripeClient|null   $stripe_client   Platform Stripe client.
	 */
	public function __construct( $stripe_settings = null, $stripe_client = null ) {
		$this->stripe_settings = $stripe_settings;
		$this->stripe_client   = $stripe_client;
	}

	/**
	 * App catalog: key => definition. 'plugin' is the plugin
	 * basename used to tell whether the app is installed and
	 * active ('' = built into the Manager). 'open' is the
	 * store-admin path the Open button goes to. 'pages' are
	 * the app's own admin page slugs, gated when the admin
	 * hides the app or makes it paid and the store has not
	 * subscribed.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function catalog() {
		return array(
			'google-merchant' => array(
				'name'   => 'Google Merchant',
				'desc'   => 'Connect your own Google account and sync products to Google Merchant Center so they can show on Google Shopping.',
				'features' => array( 'Connect your own Google account', 'Sync products to Merchant Center', 'Product sync status and error logs' ),
				'icon'   => 'dashicons-google',
				'plugin' => 'myecommercey-google-merchant/myecommercey-google-merchant.php',
				'open'   => 'admin.php?page=mgm-google-merchant',
				'pages'  => array( 'mgm-google-merchant' ),
			),
			'quickbooks'      => array(
				'name'   => 'QuickBooks Sync',
				'desc'   => 'Connect your QuickBooks company: orders go to QuickBooks and inventory quantities sync back to your store by SKU.',
				'features' => array( 'Orders go to QuickBooks automatically', 'Inventory quantity syncs back by SKU', 'Connect your own QuickBooks company' ),
				'icon'   => 'dashicons-calculator',
				'plugin' => 'myecommercey-quickbooks-sync/myecommercey-quickbooks-sync.php',
				'open'   => 'admin.php?page=mqbs-quickbooks-sync',
				'pages'  => array( 'mqbs-quickbooks-sync' ),
			),
			'product-customizer' => array(
				'name'   => 'Product Customizer',
				'desc'   => 'Let customers personalize products with name, number, logo and team list options, with your own prices.',
				'features' => array( 'Name, number, logo and sponsor options', 'Team list with sizes', 'Your own customization prices' ),
				'icon'   => 'dashicons-art',
				'plugin' => 'myecommercey-product-customizer/myecommercey-product-customizer.php',
				'open'   => 'admin.php?page=mpc-settings',
				'pages'  => array( 'mpc-settings' ),
			),
			'product-import'  => array(
				'name'   => 'Product Import',
				'desc'   => 'Import products from CSV or BigCommerce, updating existing products by SKU instead of duplicating them.',
				'features' => array( 'Import products from CSV', 'Import from BigCommerce', 'Updates existing products by SKU' ),
				'icon'   => 'dashicons-upload',
				'plugin' => 'myecommercey-product-import/myecommercey-product-import.php',
				'open'   => 'admin.php?page=esm-product-import',
				'pages'  => array( 'esm-product-import' ),
			),
			'shop-inline-editor' => array(
				'name'   => 'Shop Inline Editor',
				'desc'   => 'Edit product title, SKU, price and categories inline on the Products list — changes save automatically.',
				'features' => array( 'Edit title, SKU and price inline', 'Change categories without opening the product', 'Changes save automatically' ),
				'icon'   => 'dashicons-edit',
				'plugin' => 'shopeyai-shop-inline-editor/shopeyai-shop-inline-editor.php',
				'open'   => 'edit.php?post_type=product',
				'pages'  => array(),
			),
			'contact-form'    => array(
				'name'   => 'Contact Form',
				'desc'   => 'Contact form messages saved as CRM leads, with thank-you settings and custom fields you can add or remove.',
				'features' => array( 'CRM Leads menu with search and CSV export', 'Thank-you popup and email settings', 'Add or remove custom form fields' ),
				'icon'   => 'dashicons-groups',
				'plugin' => 'shopeyai-contact-form/shopeyai-contact-form.php',
				'open'   => 'admin.php?page=esm-crm-leads',
				'pages'  => array( 'esm-crm-leads' ),
			),
			'seo'             => array(
				'name'   => 'SEO',
				'desc'   => 'Built-in SEO for your store: SEO titles and meta descriptions, social cards, schema and an XML sitemap for Google — no extra SEO plugin needed.',
				'features' => array( 'SEO title and description for every page and product', 'XML sitemap with products and categories', 'Schema and social share cards for Google and Facebook' ),
				'icon'   => 'dashicons-chart-line',
				'plugin' => 'shopeyai-seo/shopeyai-seo.php',
				'open'   => 'admin.php?page=esm-seo',
				'pages'  => array( 'esm-seo' ),
			),
			'newsletter'      => array(
				'name'   => 'Newsletter',
				'desc'   => 'Collect subscribers from your store footer and send them a branded thank-you email automatically.',
				'features' => array( 'Collect subscribers from your store footer', 'Branded thank-you email', 'Subscriber list and CSV export' ),
				'icon'   => 'dashicons-email-alt',
				'plugin' => 'shopeyai-newsletter/shopeyai-newsletter.php',
				'open'   => 'admin.php?page=esm-newsletter',
				'pages'  => array( 'esm-newsletter' ),
			),
		);
	}

	/**
	 * Sanitize network catalog settings: per app
	 * {allowed:0/1, price:float}. Defaults allowed + free.
	 *
	 * @param mixed $raw Raw stored/posted value.
	 * @return array<string,array{allowed:int,price:float}>
	 */
	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( self::catalog() as $key => $app ) {
			$row   = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
			$price = isset( $row['price'] ) ? (float) $row['price'] : 0.0;
			$out[ $key ] = array(
				// A saved row with no allowed flag (checkbox
				// unticked posts nothing) means hidden; a
				// never-saved app defaults to allowed.
				'allowed' => array_key_exists( $key, $raw ) ? ( ! empty( $row['allowed'] ) ? 1 : 0 ) : 1,
				'price'   => max( 0.0, min( 999.0, round( $price, 2 ) ) ),
			);
		}
		return $out;
	}

	/**
	 * Current network catalog settings.
	 *
	 * @return array<string,array{allowed:int,price:float}>
	 */
	public static function settings() {
		return self::sanitize_settings( get_site_option( self::NETWORK_OPTION, array() ) );
	}

	/**
	 * Price label: Free, or $X/month.
	 *
	 * @param float $price Monthly price.
	 * @return string
	 */
	public static function price_label( $price ) {
		$price = (float) $price;
		if ( $price <= 0 ) {
			return 'Free';
		}
		return '$' . number_format( $price, 2 ) . '/month';
	}

	/**
	 * Whether a store app state is an active subscription.
	 *
	 * @param mixed $state Stored per-app state.
	 * @param int   $now   Unix time.
	 * @return bool
	 */
	public static function is_subscribed( $state, $now ) {
		if ( ! is_array( $state ) || empty( $state['subscribed'] ) ) {
			return false;
		}
		$expires = isset( $state['expires'] ) ? (int) $state['expires'] : 0;
		return $expires > (int) $now;
	}

	/**
	 * Activation level of an app: 'builtin' (part of the
	 * Manager), 'network' (network-activated plugin — a
	 * store owner cannot deactivate it), 'site'
	 * (site-activated plugin), 'inactive' (installed but
	 * not active) or 'missing' (not installed).
	 *
	 * @param bool $has_plugin     App is a separate plugin.
	 * @param bool $network_active Plugin is network-activated.
	 * @param bool $site_active    Plugin is site-activated.
	 * @param bool $plugin_exists  Plugin file is installed.
	 * @return string
	 */
	public static function activation_level_for( $has_plugin, $network_active, $site_active, $plugin_exists ) {
		if ( ! $has_plugin ) {
			return 'builtin';
		}
		if ( $network_active ) {
			return 'network';
		}
		if ( $site_active ) {
			return 'site';
		}
		return $plugin_exists ? 'inactive' : 'missing';
	}

	/**
	 * Whether a store owner may deactivate an app at this
	 * activation level. Network-activated apps stay active
	 * for every store until the network admin changes them.
	 *
	 * @param string $level Activation level.
	 * @return bool
	 */
	public static function can_deactivate_level( $level ) {
		return 'site' === $level || 'builtin' === $level;
	}

	/**
	 * Whether the owner deactivated this app for their store.
	 *
	 * @param mixed $state Stored per-app state.
	 * @return bool
	 */
	public static function is_deactivated( $state ) {
		return is_array( $state ) && ! empty( $state['deactivated'] );
	}

	/**
	 * Filter apps by a search query. Every word must match
	 * the app key, name or description (case-insensitive),
	 * so "google sync" and "quickbooks" both work as the
	 * catalog grows.
	 *
	 * @param array<string,array<string,mixed>> $apps  Apps to filter.
	 * @param string                            $query Search text.
	 * @return array<string,array<string,mixed>>
	 */
	public static function filter_apps( $apps, $query ) {
		$query = trim( (string) $query );
		if ( '' === $query ) {
			return $apps;
		}
		$words = preg_split( '/\s+/', function_exists( 'mb_strtolower' ) ? mb_strtolower( $query ) : strtolower( $query ) );
		$out   = array();
		foreach ( $apps as $key => $app ) {
			$haystack = $key . ' ' . ( isset( $app['name'] ) ? $app['name'] : '' ) . ' ' . ( isset( $app['desc'] ) ? $app['desc'] : '' );
			$haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack ) : strtolower( $haystack );
			$match    = true;
			foreach ( $words as $word ) {
				if ( '' !== $word && false === strpos( $haystack, $word ) ) {
					$match = false;
					break;
				}
			}
			if ( $match ) {
				$out[ $key ] = $app;
			}
		}
		return $out;
	}

	/**
	 * One page of apps plus pagination facts. The page is
	 * clamped into range, so a stale bookmark past the end
	 * lands on the last page instead of an empty grid.
	 *
	 * @param array<string,array<string,mixed>> $apps     Filtered apps.
	 * @param int                               $page     Requested page (1-based).
	 * @param int                               $per_page Apps per page.
	 * @return array{items:array,total:int,total_pages:int,page:int,per_page:int,from:int,to:int}
	 */
	public static function paginate_apps( $apps, $page, $per_page = self::APPS_PER_PAGE ) {
		$total       = count( $apps );
		$per_page    = max( 1, (int) $per_page );
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$page        = max( 1, min( $total_pages, (int) $page ) );
		$items       = array_slice( $apps, ( $page - 1 ) * $per_page, $per_page, true );
		return array(
			'items'       => $items,
			'total'       => $total,
			'total_pages' => $total_pages,
			'page'        => $page,
			'per_page'    => $per_page,
			'from'        => $total > 0 ? ( $page - 1 ) * $per_page + 1 : 0,
			'to'          => $total > 0 ? ( $page - 1 ) * $per_page + count( $items ) : 0,
		);
	}

	/**
	 * Wire hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 99 );
		add_action( 'admin_init', array( $this, 'handle_actions' ), 5 );
		// Network Settings > Apps tab (rendered by
		// PlatformAdminPages through this hook, like Cloud R2).
		add_action( 'esm_settings_apps_tab', array( $this, 'render_network_tab' ) );
		// Deactivated / gated apps really stop working, not
		// just hide their menu: inline editor pencils and
		// the newsletter form check these filters.
		add_filter( 'ssie_inline_editor_enabled', array( $this, 'filter_inline_editor_enabled' ) );
		add_filter( 'esm_newsletter_app_enabled', array( $this, 'filter_newsletter_enabled' ) );
		add_filter( 'esm_contact_app_enabled', array( $this, 'filter_contact_enabled' ) );
		add_filter( 'esm_seo_app_enabled', array( $this, 'filter_seo_enabled' ) );
	}

	/**
	 * Inline editor only while its app is usable here.
	 *
	 * @param bool $enabled Incoming value.
	 * @return bool
	 */
	public function filter_inline_editor_enabled( $enabled ) {
		if ( ! $enabled || ! $this->is_store() ) {
			return $enabled;
		}
		$gated = $this->gated_apps();
		return empty( $gated['shop-inline-editor'] );
	}

	/**
	 * Newsletter form only while its app is usable here.
	 *
	 * @param bool $enabled Incoming value.
	 * @return bool
	 */
	public function filter_newsletter_enabled( $enabled ) {
		if ( ! $enabled || ! $this->is_store() ) {
			return $enabled;
		}
		$gated = $this->gated_apps();
		return empty( $gated['newsletter'] );
	}

	/**
	 * Contact form / CRM leads only while its app is usable here.
	 *
	 * @param bool $enabled Incoming value.
	 * @return bool
	 */
	public function filter_contact_enabled( $enabled ) {
		if ( ! $enabled || ! $this->is_store() ) {
			return $enabled;
		}
		$gated = $this->gated_apps();
		return empty( $gated['contact-form'] );
	}

	/**
	 * SEO output only while its app is usable here. Demo
	 * and Draft sites stay noindex inside the SEO plugin
	 * itself, whatever this filter says.
	 *
	 * @param bool $enabled Incoming value.
	 * @return bool
	 */
	public function filter_seo_enabled( $enabled ) {
		if ( ! $enabled || ! $this->is_store() ) {
			return $enabled;
		}
		$gated = $this->gated_apps();
		return empty( $gated['seo'] );
	}

	/**
	 * True on store subsites (not main site / network admin).
	 *
	 * @return bool
	 */
	private function is_store() {
		return ! is_network_admin() && ! is_main_site();
	}

	/**
	 * Appearance > Apps, right under Themes; also hide the
	 * own-menu entries of apps this store may not use yet.
	 */
	public function register_menu() {
		if ( ! $this->is_store() ) {
			return;
		}
		add_submenu_page(
			'themes.php',
			__( 'Apps', 'ecommerce-saas-manager' ),
			__( 'Apps', 'ecommerce-saas-manager' ),
			'edit_theme_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		global $submenu;
		if ( isset( $submenu['themes.php'] ) && is_array( $submenu['themes.php'] ) ) {
			// Move Apps directly under Themes (first entry).
			$apps_item = null;
			foreach ( $submenu['themes.php'] as $position => $item ) {
				if ( is_array( $item ) && isset( $item[2] ) && self::PAGE_SLUG === $item[2] ) {
					$apps_item = $item;
					unset( $submenu['themes.php'][ $position ] );
					break;
				}
			}
			if ( null !== $apps_item ) {
				$items = array_values( $submenu['themes.php'] );
				array_splice( $items, 1, 0, array( $apps_item ) );
				$submenu['themes.php'] = $items;
			}
		}
		$this->hide_gated_app_menus();
	}

	/**
	 * Apps this store cannot use right now: hidden by the
	 * network admin, or paid and not subscribed.
	 *
	 * @return array<string,bool> app key => true
	 */
	private function gated_apps() {
		if ( is_super_admin() ) {
			return array();
		}
		$settings = self::settings();
		$state    = $this->store_state();
		$gated    = array();
		foreach ( self::catalog() as $key => $app ) {
			$app_state = isset( $state[ $key ] ) ? $state[ $key ] : array();
			if ( empty( $settings[ $key ]['allowed'] ) ) {
				$gated[ $key ] = true;
			} elseif ( $settings[ $key ]['price'] > 0 && ! self::is_subscribed( $app_state, time() ) ) {
				$gated[ $key ] = true;
			} elseif ( self::is_deactivated( $app_state ) && self::can_deactivate_level( $this->activation_level( $app ) ) ) {
				// Owner deactivated it for this store. A
				// network-activated app ignores the flag:
				// only the network admin can turn it off.
				$gated[ $key ] = true;
			}
		}
		return $gated;
	}

	/**
	 * Remove gated apps' own submenu entries everywhere.
	 */
	private function hide_gated_app_menus() {
		$gated = $this->gated_apps();
		if ( empty( $gated ) ) {
			return;
		}
		global $submenu, $menu;
		$pages = array();
		foreach ( array_keys( $gated ) as $key ) {
			foreach ( self::catalog()[ $key ]['pages'] as $page ) {
				$pages[] = $page;
			}
		}
		if ( is_array( $submenu ) ) {
			foreach ( $submenu as $parent => $items ) {
				if ( ! is_array( $items ) ) {
					continue;
				}
				foreach ( $items as $position => $item ) {
					if ( is_array( $item ) && isset( $item[2] ) && in_array( $item[2], $pages, true ) ) {
						unset( $submenu[ $parent ][ $position ] );
					}
				}
			}
		}
		if ( is_array( $menu ) ) {
			foreach ( $menu as $position => $item ) {
				if ( is_array( $item ) && isset( $item[2] ) && in_array( $item[2], $pages, true ) ) {
					unset( $menu[ $position ] );
				}
			}
		}
	}

	/**
	 * Per-store app state.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function store_state() {
		$state = get_option( self::STORE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Activation level of an app on this store.
	 *
	 * @param array $app Catalog definition.
	 * @return string builtin|network|site|inactive|missing
	 */
	private function activation_level( $app ) {
		if ( empty( $app['plugin'] ) ) {
			return self::activation_level_for( false, false, false, true );
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$exists = defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . $app['plugin'] );
		return self::activation_level_for(
			true,
			is_plugin_active_for_network( $app['plugin'] ),
			is_plugin_active( $app['plugin'] ),
			$exists
		);
	}

	/**
	 * Whether an app plugin is installed and active.
	 *
	 * @param array $app Catalog definition.
	 * @return bool
	 */
	private function app_active( $app ) {
		return in_array( $this->activation_level( $app ), array( 'builtin', 'network', 'site' ), true );
	}

	/**
	 * POST actions: network settings save, owner subscribe /
	 * cancel, Stripe return verification, gated-page guard.
	 */
	public function handle_actions() {
		// Network admin saving the Apps tab.
		if ( is_network_admin() && isset( $_POST['esm_apps_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
			if ( ! current_user_can( 'manage_network_options' ) ) {
				return;
			}
			check_admin_referer( 'esm_apps_save' );
			$posted = isset( $_POST['esm_apps'] ) && is_array( $_POST['esm_apps'] ) ? wp_unslash( $_POST['esm_apps'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in sanitize_settings().
			update_site_option( self::NETWORK_OPTION, self::sanitize_settings( $posted ) );
			// Keep the admin's search + page across the save,
			// like the owner Apps page keeps its list state.
			$redirect = array(
				'page'           => 'saas-settings',
				'tab'            => 'apps',
				'esm_apps_saved' => 1,
			);
			if ( isset( $_POST['esm_apps_return_q'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above; display state only.
				$query = sanitize_text_field( wp_unslash( $_POST['esm_apps_return_q'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
				if ( '' !== $query ) {
					$redirect['esm_apps_q'] = $query;
				}
			}
			if ( isset( $_POST['esm_apps_return_paged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above; display state only.
				$paged = absint( $_POST['esm_apps_return_paged'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
				if ( $paged > 1 ) {
					$redirect['esm_apps_paged'] = $paged;
				}
			}
			wp_safe_redirect( add_query_arg( $redirect, network_admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( ! $this->is_store() ) {
			return;
		}

		// Stripe return: verify and activate the subscription.
		if ( isset( $_GET['page'], $_GET['rt'] ) && self::PAGE_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- return token verified server-side.
			$this->handle_stripe_return( sanitize_text_field( wp_unslash( $_GET['rt'] ) ) );
		}

		if ( isset( $_POST['esm_app_subscribe'] ) || isset( $_POST['esm_app_cancel'] ) || isset( $_POST['esm_app_activate'] ) || isset( $_POST['esm_app_deactivate'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
			if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'edit_theme_options' ) ) {
				return;
			}
			check_admin_referer( 'esm_app_action' );
			$key = isset( $_POST['esm_app'] ) ? sanitize_key( wp_unslash( $_POST['esm_app'] ) ) : '';
			if ( isset( $_POST['esm_app_subscribe'] ) ) {
				$this->start_subscription( $key );
			} elseif ( isset( $_POST['esm_app_cancel'] ) ) {
				$this->cancel_subscription( $key );
			} else {
				$this->toggle_app( $key, isset( $_POST['esm_app_activate'] ) );
			}
			return;
		}

		// Direct visit to a gated app page lands on Apps.
		if ( isset( $_GET['page'] ) && ! is_super_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing guard.
			$page = sanitize_key( wp_unslash( $_GET['page'] ) );
			foreach ( array_keys( $this->gated_apps() ) as $key ) {
				if ( in_array( $page, self::catalog()[ $key ]['pages'], true ) ) {
					wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&esm_app_locked=' . $key ) );
					exit;
				}
			}
		}
	}

	/**
	 * Apps page URL keeping the owner's search + page, so
	 * subscribe/cancel returns to the same filtered list.
	 *
	 * @return string
	 */
	private function back_url() {
		$args = array( 'page' => self::PAGE_SLUG );
		if ( isset( $_POST['esm_app_return_q'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller; display state only.
			$query = sanitize_text_field( wp_unslash( $_POST['esm_app_return_q'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( '' !== $query ) {
				$args['esm_app_q'] = $query;
			}
		}
		if ( isset( $_POST['esm_app_return_paged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller; display state only.
			$paged = absint( $_POST['esm_app_return_paged'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $paged > 1 ) {
				$args['esm_app_paged'] = $paged;
			}
		}
		if ( isset( $_POST['esm_app_return_detail'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller; display state only.
			$detail = sanitize_key( wp_unslash( $_POST['esm_app_return_detail'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( isset( self::catalog()[ $detail ] ) ) {
				$args['esm_app_detail'] = $detail;
			}
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Activate / deactivate an app for this store only.
	 * Network-activated apps cannot be deactivated by the
	 * owner; site-level and built-in apps toggle a per-store
	 * flag that gates their menus, screens and features.
	 * An installed-but-inactive plugin is activated on this
	 * store for real.
	 *
	 * @param string $key      App key.
	 * @param bool   $activate True to activate, false to deactivate.
	 */
	private function toggle_app( $key, $activate ) {
		$catalog  = self::catalog();
		$settings = self::settings();
		$back     = $this->back_url();
		if ( ! isset( $catalog[ $key ] ) || ( empty( $settings[ $key ]['allowed'] ) && ! is_super_admin() ) ) {
			wp_safe_redirect( $back );
			exit;
		}
		$app   = $catalog[ $key ];
		$level = $this->activation_level( $app );
		$state = $this->store_state();
		if ( ! $activate && 'network' === $level ) {
			wp_safe_redirect( add_query_arg( 'esm_app_network', $key, $back ) );
			exit;
		}
		if ( $activate ) {
			$subscribed = self::is_subscribed( isset( $state[ $key ] ) ? $state[ $key ] : array(), time() );
			if ( $settings[ $key ]['price'] > 0 && ! $subscribed && ! is_super_admin() ) {
				wp_safe_redirect( add_query_arg( 'esm_app_locked', $key, $back ) );
				exit;
			}
			if ( 'missing' === $level ) {
				wp_safe_redirect( add_query_arg( 'esm_app_error', 'missing', $back ) );
				exit;
			}
			if ( 'inactive' === $level ) {
				if ( ! function_exists( 'activate_plugin' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$result = activate_plugin( $app['plugin'] );
				if ( is_wp_error( $result ) ) {
					wp_safe_redirect( add_query_arg( 'esm_app_error', 'activate', $back ) );
					exit;
				}
			}
		}
		if ( ! isset( $state[ $key ] ) || ! is_array( $state[ $key ] ) ) {
			$state[ $key ] = array();
		}
		$state[ $key ]['deactivated'] = $activate ? 0 : 1;
		update_option( self::STORE_OPTION, $state );
		wp_safe_redirect( add_query_arg( $activate ? 'esm_app_activated' : 'esm_app_deactivated', $key, $back ) );
		exit;
	}

	/**
	 * Start a monthly Stripe Checkout for one app.
	 *
	 * @param string $key App key.
	 */
	private function start_subscription( $key ) {
		$catalog  = self::catalog();
		$settings = self::settings();
		$back     = $this->back_url();
		if ( ! isset( $catalog[ $key ] ) || empty( $settings[ $key ]['allowed'] ) || $settings[ $key ]['price'] <= 0 ) {
			wp_safe_redirect( $back );
			exit;
		}
		if ( ! $this->stripe_settings || ! $this->stripe_client || ! $this->stripe_settings->is_configured() ) {
			wp_safe_redirect( add_query_arg( 'esm_app_error', 'stripe', $back ) );
			exit;
		}
		$price    = (float) $settings[ $key ]['price'];
		$currency = 'USD';
		$stripe   = $this->stripe_settings->get_settings();
		if ( ! empty( $stripe['currency'] ) ) {
			$currency = strtoupper( (string) $stripe['currency'] );
		}
		$return_token = wp_generate_password( 32, false );
		$metadata     = array(
			'esm_app'   => $key,
			'blog_id'   => (string) get_current_blog_id(),
			'owner_id'  => (string) get_current_user_id(),
			'return_token' => $return_token,
		);
		$user    = wp_get_current_user();
		$session = $this->stripe_client->post(
			'checkout/sessions',
			array(
				'mode'                => 'subscription',
				'customer_email'      => $user ? $user->user_email : '',
				'line_items'          => array(
					array(
						'price_data' => array(
							'currency'     => strtolower( $currency ),
							'unit_amount'  => StripeClient::to_minor_units( $price, $currency ),
							'recurring'    => array( 'interval' => 'month' ),
							'product_data' => array(
								'name' => sprintf( 'Shopeyai App: %s (%s)', $catalog[ $key ]['name'], wp_parse_url( home_url(), PHP_URL_HOST ) ),
							),
						),
						'quantity'   => 1,
					),
				),
				'success_url'         => add_query_arg( 'rt', $return_token, $back ),
				'cancel_url'          => $back,
				'client_reference_id' => 'app-' . $key . '-' . get_current_blog_id(),
				'metadata'            => $metadata,
				'subscription_data'   => array( 'metadata' => $metadata ),
			),
			'esm-app-' . $key . '-' . get_current_blog_id() . '-' . wp_generate_uuid4()
		);
		if ( is_wp_error( $session ) || empty( $session['url'] ) ) {
			wp_safe_redirect( add_query_arg( 'esm_app_error', 'checkout', $back ) );
			exit;
		}
		set_site_transient(
			'esm_app_rt_' . hash( 'sha256', $return_token ),
			array(
				'app'        => $key,
				'blog_id'    => get_current_blog_id(),
				'session_id' => isset( $session['id'] ) ? $session['id'] : '',
			),
			DAY_IN_SECONDS
		);
		// Stripe-hosted checkout is an external redirect by design.
		wp_redirect( $session['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Verify the Stripe return and mark the app subscribed.
	 *
	 * @param string $return_token Return token from the URL.
	 */
	private function handle_stripe_return( $return_token ) {
		if ( '' === $return_token || ! $this->stripe_client ) {
			return;
		}
		$map = get_site_transient( 'esm_app_rt_' . hash( 'sha256', $return_token ) );
		if ( ! is_array( $map ) || empty( $map['session_id'] ) || (int) $map['blog_id'] !== get_current_blog_id() ) {
			return;
		}
		$session = $this->stripe_client->get( 'checkout/sessions/' . rawurlencode( $map['session_id'] ) );
		if ( is_wp_error( $session ) ) {
			return;
		}
		$paid = ( isset( $session['status'] ) && 'complete' === $session['status'] )
			|| ( isset( $session['payment_status'] ) && 'paid' === $session['payment_status'] );
		$meta = isset( $session['metadata'] ) && is_array( $session['metadata'] ) ? $session['metadata'] : array();
		if ( ! $paid || ! isset( $meta['esm_app'] ) || $meta['esm_app'] !== $map['app'] ) {
			return;
		}
		$expires         = time() + 31 * DAY_IN_SECONDS;
		$subscription_id = isset( $session['subscription'] ) ? (string) $session['subscription'] : '';
		if ( '' !== $subscription_id ) {
			$sub = $this->stripe_client->get( 'subscriptions/' . rawurlencode( $subscription_id ) );
			if ( ! is_wp_error( $sub ) && ! empty( $sub['current_period_end'] ) ) {
				$expires = (int) $sub['current_period_end'];
			}
		}
		$state = $this->store_state();
		$state[ $map['app'] ] = array(
			'subscribed'             => 1,
			'expires'                => $expires,
			'stripe_subscription_id' => $subscription_id,
			'stripe_customer_id'     => isset( $session['customer'] ) ? (string) $session['customer'] : '',
			'cancel_at_period_end'   => 0,
		);
		update_option( self::STORE_OPTION, $state );
		delete_site_transient( 'esm_app_rt_' . hash( 'sha256', $return_token ) );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&esm_app_active=' . $map['app'] ) );
		exit;
	}

	/**
	 * Cancel at period end; the app stays usable until then.
	 *
	 * @param string $key App key.
	 */
	private function cancel_subscription( $key ) {
		$back  = $this->back_url();
		$state = $this->store_state();
		if ( isset( $state[ $key ]['stripe_subscription_id'] ) && '' !== $state[ $key ]['stripe_subscription_id'] && $this->stripe_client ) {
			$this->stripe_client->post(
				'subscriptions/' . rawurlencode( $state[ $key ]['stripe_subscription_id'] ),
				array( 'cancel_at_period_end' => 'true' )
			);
			$state[ $key ]['cancel_at_period_end'] = 1;
			update_option( self::STORE_OPTION, $state );
		}
		wp_safe_redirect( add_query_arg( 'esm_app_cancelled', $key, $back ) );
		exit;
	}

	/**
	 * Refresh a subscription near expiry from Stripe so a
	 * renewed month extends access without a webhook.
	 *
	 * @param string $key   App key.
	 * @param array  $state Store state (by reference, saved when changed).
	 */
	private function maybe_refresh_subscription( $key, &$state ) {
		if ( ! $this->stripe_client || empty( $state[ $key ]['stripe_subscription_id'] ) ) {
			return;
		}
		$expires = isset( $state[ $key ]['expires'] ) ? (int) $state[ $key ]['expires'] : 0;
		if ( $expires > time() + 3 * DAY_IN_SECONDS ) {
			return;
		}
		$throttle = 'esm_app_refresh_' . get_current_blog_id() . '_' . $key;
		if ( get_transient( $throttle ) ) {
			return;
		}
		set_transient( $throttle, 1, HOUR_IN_SECONDS );
		$sub = $this->stripe_client->get( 'subscriptions/' . rawurlencode( $state[ $key ]['stripe_subscription_id'] ) );
		if ( is_wp_error( $sub ) ) {
			return;
		}
		if ( ! empty( $sub['current_period_end'] ) ) {
			$state[ $key ]['expires'] = (int) $sub['current_period_end'];
		}
		if ( isset( $sub['status'] ) && in_array( $sub['status'], array( 'canceled', 'unpaid', 'incomplete_expired' ), true ) ) {
			$state[ $key ]['subscribed'] = 0;
		}
		update_option( self::STORE_OPTION, $state );
	}

	/**
	 * Shared Apps notices (listing + detail).
	 */
	private function render_app_notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- notice flags only.
		if ( isset( $_GET['esm_app_active'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Subscription active — the app is ready to use.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['esm_app_activated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'App activated for your store.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['esm_app_deactivated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'App deactivated for your store. You can activate it again anytime.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['esm_app_network'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'This app is activated at network level by the platform admin, so it cannot be deactivated for one store.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['esm_app_cancelled'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Subscription will cancel at the end of the current month. The app stays active until then.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['esm_app_locked'] ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Subscribe to this app to use it in your store.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['esm_app_error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Something went wrong. Please try again, or contact support if it keeps happening.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Owner Apps page: only admin-allowed apps, with search
	 * + pagination because the app list will keep growing.
	 */
	public function render_page() {
		$settings = self::settings();
		$state    = $this->store_state();
		$catalog  = self::catalog();
		foreach ( array_keys( $catalog ) as $key ) {
			if ( ! empty( $state[ $key ]['subscribed'] ) ) {
				$this->maybe_refresh_subscription( $key, $state );
			}
		}
		$visible = array();
		foreach ( $catalog as $key => $app ) {
			if ( ! empty( $settings[ $key ]['allowed'] ) || is_super_admin() ) {
				$visible[ $key ] = $app;
			}
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search/pagination state.
		$query = isset( $_GET['esm_app_q'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['esm_app_q'] ) ), 0, 100 ) : '';
		$paged = isset( $_GET['esm_app_paged'] ) ? absint( $_GET['esm_app_paged'] ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$listing  = self::paginate_apps( self::filter_apps( $visible, $query ), $paged );
		$apps_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$page_url = function ( $page ) use ( $apps_url, $query ) {
			$args = array();
			if ( '' !== $query ) {
				$args['esm_app_q'] = $query;
			}
			if ( $page > 1 ) {
				$args['esm_app_paged'] = $page;
			}
			return $args ? add_query_arg( $args, $apps_url ) : $apps_url;
		};
		// App detail page: same slug, ?esm_app_detail=<key>.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$detail_key = isset( $_GET['esm_app_detail'] ) ? sanitize_key( wp_unslash( $_GET['esm_app_detail'] ) ) : '';
		if ( '' !== $detail_key ) {
			$this->render_detail( $detail_key, $visible, $settings, $state, $page_url( $listing['page'] ), $query, $listing['page'] );
			return;
		}
		?>
		<div class="wrap esm-apps-wrap">
			<h1><?php esc_html_e( 'Apps', 'ecommerce-saas-manager' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Apps for your store. Free apps are included in your plan; paid apps are a monthly subscription you can cancel anytime.', 'ecommerce-saas-manager' ); ?></p>
			<?php $this->render_app_notices(); ?>
			<form method="get" class="esm-apps-toolbar" role="search">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
				<label class="screen-reader-text" for="esm-apps-search"><?php esc_html_e( 'Search apps', 'ecommerce-saas-manager' ); ?></label>
				<input type="search" id="esm-apps-search" name="esm_app_q" value="<?php echo esc_attr( $query ); ?>" placeholder="<?php esc_attr_e( 'Search apps…', 'ecommerce-saas-manager' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Search', 'ecommerce-saas-manager' ); ?></button>
				<?php if ( '' !== $query ) : ?>
					<a class="button" href="<?php echo esc_url( $apps_url ); ?>"><?php esc_html_e( 'Clear', 'ecommerce-saas-manager' ); ?></a>
				<?php endif; ?>
				<span class="esm-apps-count">
					<?php
					printf(
						/* translators: 1: first app number, 2: last app number, 3: total apps */
						esc_html__( 'Showing %1$d–%2$d of %3$d apps', 'ecommerce-saas-manager' ),
						(int) $listing['from'],
						(int) $listing['to'],
						(int) $listing['total']
					);
					?>
				</span>
			</form>
			<div class="esm-apps-grid">
				<?php
				$shown = 0;
				foreach ( $listing['items'] as $key => $app ) :
					$shown++;
					$price      = (float) $settings[ $key ]['price'];
					$level      = $this->activation_level( $app );
					$active     = in_array( $level, array( 'builtin', 'network', 'site' ), true );
					$subscribed = self::is_subscribed( isset( $state[ $key ] ) ? $state[ $key ] : array(), time() );
					$deactivated = self::is_deactivated( isset( $state[ $key ] ) ? $state[ $key ] : array() ) && self::can_deactivate_level( $level );
					$detail_url = add_query_arg( 'esm_app_detail', $key, $page_url( $listing['page'] ) );
					?>
					<section class="esm-app-card">
						<div class="esm-app-head">
							<span class="dashicons <?php echo esc_attr( $app['icon'] ); ?>" aria-hidden="true"></span>
							<h2><a href="<?php echo esc_url( $detail_url ); ?>"><?php echo esc_html( $app['name'] ); ?></a></h2>
							<span class="esm-app-badge<?php echo $price > 0 ? ' is-paid' : ''; ?>"><?php echo esc_html( self::price_label( $price ) ); ?></span>
						</div>
						<p><?php echo esc_html( $app['desc'] ); ?></p>
						<?php $this->render_app_actions( $key, $app, $price, $active, $subscribed, $state, $query, $listing['page'], '', $level, $deactivated ); ?>
						<p class="esm-app-details-link"><a href="<?php echo esc_url( $detail_url ); ?>"><?php esc_html_e( 'View details', 'ecommerce-saas-manager' ); ?> &rsaquo;</a></p>
					</section>
				<?php endforeach; ?>
				<?php if ( 0 === $shown && '' !== $query ) : ?>
					<p>
						<?php
						printf(
							/* translators: %s: search text */
							esc_html__( 'No apps match “%s”.', 'ecommerce-saas-manager' ),
							esc_html( $query )
						);
						?>
						<a href="<?php echo esc_url( $apps_url ); ?>"><?php esc_html_e( 'Show all apps', 'ecommerce-saas-manager' ); ?></a>
					</p>
				<?php elseif ( 0 === $shown ) : ?>
					<p><?php esc_html_e( 'No apps are available for your store yet.', 'ecommerce-saas-manager' ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( $listing['total_pages'] > 1 ) : ?>
				<nav class="esm-apps-pagination" aria-label="<?php esc_attr_e( 'Apps pages', 'ecommerce-saas-manager' ); ?>">
					<?php if ( $listing['page'] > 1 ) : ?>
						<a class="button" href="<?php echo esc_url( $page_url( $listing['page'] - 1 ) ); ?>">&lsaquo; <?php esc_html_e( 'Prev', 'ecommerce-saas-manager' ); ?></a>
					<?php else : ?>
						<span class="button disabled" aria-disabled="true">&lsaquo; <?php esc_html_e( 'Prev', 'ecommerce-saas-manager' ); ?></span>
					<?php endif; ?>
					<?php
					$window = array();
					for ( $p = 1; $p <= $listing['total_pages']; $p++ ) {
						if ( 1 === $p || $listing['total_pages'] === $p || abs( $p - $listing['page'] ) <= 2 ) {
							$window[] = $p;
						}
					}
					$previous = 0;
					foreach ( $window as $p ) :
						if ( $previous && $p > $previous + 1 ) :
							?>
							<span class="esm-apps-ellipsis" aria-hidden="true">&hellip;</span>
							<?php
						endif;
						$previous = $p;
						if ( $p === $listing['page'] ) :
							?>
							<span class="button button-primary" aria-current="page"><?php echo esc_html( $p ); ?></span>
							<?php
						else :
							?>
							<a class="button" href="<?php echo esc_url( $page_url( $p ) ); ?>"><?php echo esc_html( $p ); ?></a>
							<?php
						endif;
					endforeach;
					?>
					<?php if ( $listing['page'] < $listing['total_pages'] ) : ?>
						<a class="button" href="<?php echo esc_url( $page_url( $listing['page'] + 1 ) ); ?>"><?php esc_html_e( 'Next', 'ecommerce-saas-manager' ); ?> &rsaquo;</a>
					<?php else : ?>
						<span class="button disabled" aria-disabled="true"><?php esc_html_e( 'Next', 'ecommerce-saas-manager' ); ?> &rsaquo;</span>
					<?php endif; ?>
				</nav>
			<?php endif; ?>
			<?php $this->render_apps_style(); ?>
		</div>
		<?php
	}

	/**
	 * Hidden return-state fields for app action forms.
	 *
	 * @param string $query         Search text to return to.
	 * @param int    $paged         Listing page to return to.
	 * @param string $return_detail App key when returning to its detail page.
	 */
	private function render_return_fields( $query, $paged, $return_detail ) {
		?>
		<input type="hidden" name="esm_app_return_q" value="<?php echo esc_attr( $query ); ?>" />
		<input type="hidden" name="esm_app_return_paged" value="<?php echo esc_attr( $paged ); ?>" />
		<?php if ( '' !== $return_detail ) : ?><input type="hidden" name="esm_app_return_detail" value="<?php echo esc_attr( $return_detail ); ?>" /><?php endif; ?>
		<?php
	}

	/**
	 * One app action form button (subscribe / cancel /
	 * activate / deactivate).
	 *
	 * @param string $key           App key.
	 * @param string $field         POST field name.
	 * @param string $label         Button label.
	 * @param string $class         Button CSS class.
	 * @param string $query         Search text to return to.
	 * @param int    $paged         Listing page to return to.
	 * @param string $return_detail App key when returning to its detail page.
	 * @param string $confirm       Optional confirm() message.
	 */
	private function render_action_button( $key, $field, $label, $class, $query, $paged, $return_detail, $confirm = '' ) {
		?>
		<form method="post" class="esm-app-action-form"<?php echo '' !== $confirm ? ' onsubmit="return confirm(\'' . esc_js( $confirm ) . '\')"' : ''; ?>>
			<?php wp_nonce_field( 'esm_app_action' ); ?>
			<input type="hidden" name="esm_app" value="<?php echo esc_attr( $key ); ?>" />
			<?php $this->render_return_fields( $query, $paged, $return_detail ); ?>
			<button type="submit" name="<?php echo esc_attr( $field ); ?>" value="1" class="button <?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Open / Subscribe / Activate / Deactivate / Cancel
	 * actions, shared by the app card and the detail page
	 * right column. A network-activated app shows a disabled
	 * Deactivate button: only the network admin can turn it
	 * off. Site-level and built-in apps can be deactivated
	 * for this store and activated again.
	 *
	 * @param string $key           App key.
	 * @param array  $app           Catalog definition.
	 * @param float  $price         Monthly price (0 = free).
	 * @param bool   $active        Plugin installed and active.
	 * @param bool   $subscribed    Store subscription active.
	 * @param array  $state         Per-store app state.
	 * @param string $query         Search text to return to.
	 * @param int    $paged         Listing page to return to.
	 * @param string $return_detail App key when returning to its detail page.
	 * @param string $level         Activation level.
	 * @param bool   $deactivated   Owner deactivated it for this store.
	 */
	private function render_app_actions( $key, $app, $price, $active, $subscribed, $state, $query, $paged, $return_detail = '', $level = 'site', $deactivated = false ) {
		$paid_locked = $price > 0 && ! $subscribed && ! is_super_admin();
		?>
			<div class="esm-app-actions">
				<?php if ( 'missing' === $level ) : ?>
					<span class="esm-app-status"><?php esc_html_e( 'Not available yet', 'ecommerce-saas-manager' ); ?></span>
				<?php elseif ( $paid_locked ) : ?>
					<?php
					$this->render_action_button(
						$key,
						'esm_app_subscribe',
						sprintf(
							/* translators: %s: price label like $9.99/month */
							__( 'Subscribe %s', 'ecommerce-saas-manager' ),
							self::price_label( $price )
						),
						'button-primary',
						$query,
						$paged,
						$return_detail
					);
					?>
					<span class="esm-app-status"><?php esc_html_e( 'Pay by Stripe, cancel anytime', 'ecommerce-saas-manager' ); ?></span>
				<?php elseif ( $deactivated || 'inactive' === $level ) : ?>
					<?php $this->render_action_button( $key, 'esm_app_activate', __( 'Activate', 'ecommerce-saas-manager' ), 'button-primary', $query, $paged, $return_detail ); ?>
					<span class="esm-app-status"><?php echo esc_html( $deactivated ? __( 'Deactivated for your store', 'ecommerce-saas-manager' ) : __( 'Installed, not active yet', 'ecommerce-saas-manager' ) ); ?></span>
				<?php else : ?>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( $app['open'] ) ); ?>"><?php esc_html_e( 'Open app', 'ecommerce-saas-manager' ); ?></a>
					<?php if ( $subscribed ) : ?>
						<span class="esm-app-status">
							<?php
							printf(
								/* translators: %s: date */
								esc_html__( 'Active until %s', 'ecommerce-saas-manager' ),
								esc_html( date_i18n( get_option( 'date_format' ), (int) $state[ $key ]['expires'] ) )
							);
							?>
						</span>
						<?php if ( empty( $state[ $key ]['cancel_at_period_end'] ) ) : ?>
							<?php $this->render_action_button( $key, 'esm_app_cancel', __( 'Cancel subscription', 'ecommerce-saas-manager' ), '', $query, $paged, $return_detail, __( 'Cancel this app subscription at the end of the month?', 'ecommerce-saas-manager' ) ); ?>
						<?php endif; ?>
					<?php elseif ( $price <= 0 ) : ?>
						<span class="esm-app-status"><?php esc_html_e( 'Included free', 'ecommerce-saas-manager' ); ?></span>
					<?php endif; ?>
					<?php if ( 'network' === $level ) : ?>
						<button type="button" class="button" disabled aria-disabled="true" title="<?php esc_attr_e( 'Activated at network level by the platform admin', 'ecommerce-saas-manager' ); ?>"><?php esc_html_e( 'Deactivate', 'ecommerce-saas-manager' ); ?></button>
						<span class="esm-app-status"><?php esc_html_e( 'Network activated — only the platform admin can deactivate it.', 'ecommerce-saas-manager' ); ?></span>
					<?php elseif ( self::can_deactivate_level( $level ) ) : ?>
						<?php $this->render_action_button( $key, 'esm_app_deactivate', __( 'Deactivate', 'ecommerce-saas-manager' ), '', $query, $paged, $return_detail, __( 'Deactivate this app for your store? You can activate it again anytime.', 'ecommerce-saas-manager' ) ); ?>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		<?php
	}

	/**
	 * Human label for an activation level.
	 *
	 * @param string $level Activation level.
	 * @return string
	 */
	private function activation_label( $level ) {
		switch ( $level ) {
			case 'network':
				return __( 'Network activated', 'ecommerce-saas-manager' );
			case 'site':
				return __( 'Activated for this store', 'ecommerce-saas-manager' );
			case 'builtin':
				return __( 'Built in', 'ecommerce-saas-manager' );
			case 'inactive':
				return __( 'Installed, not active', 'ecommerce-saas-manager' );
			default:
				return __( 'Not installed', 'ecommerce-saas-manager' );
		}
	}

	/**
	 * App detail page, two columns: left info (description +
	 * what it does), right plan / status / activate /
	 * deactivate. Hidden apps stay hidden; a paid app can be
	 * viewed before subscribing. A network-activated app
	 * shows Deactivate disabled — only the platform admin
	 * can turn it off.
	 *
	 * @param string $key      App key.
	 * @param array  $visible  Apps this owner may see.
	 * @param array  $settings Network catalog settings.
	 * @param array  $state    Per-store app state.
	 * @param string $back_url Apps listing URL (search/page kept).
	 * @param string $query    Search text to return to.
	 * @param int    $paged    Listing page to return to.
	 */
	private function render_detail( $key, $visible, $settings, $state, $back_url, $query, $paged ) {
		?>
		<div class="wrap esm-apps-wrap">
			<p><a href="<?php echo esc_url( $back_url ); ?>">&lsaquo; <?php esc_html_e( 'Back to Apps', 'ecommerce-saas-manager' ); ?></a></p>
			<?php $this->render_app_notices(); ?>
			<?php if ( ! isset( $visible[ $key ] ) ) : ?>
				<h1><?php esc_html_e( 'App not available', 'ecommerce-saas-manager' ); ?></h1>
				<p><?php esc_html_e( 'This app is not available for your store.', 'ecommerce-saas-manager' ); ?></p>
			<?php else : ?>
				<?php
				$app         = $visible[ $key ];
				$price       = (float) $settings[ $key ]['price'];
				$level       = $this->activation_level( $app );
				$active      = in_array( $level, array( 'builtin', 'network', 'site' ), true );
				$subscribed  = self::is_subscribed( isset( $state[ $key ] ) ? $state[ $key ] : array(), time() );
				$deactivated = self::is_deactivated( isset( $state[ $key ] ) ? $state[ $key ] : array() ) && self::can_deactivate_level( $level );
				if ( 'missing' === $level ) {
					$status = __( 'Not available yet', 'ecommerce-saas-manager' );
				} elseif ( $deactivated ) {
					$status = __( 'Deactivated', 'ecommerce-saas-manager' );
				} elseif ( 'inactive' === $level ) {
					$status = __( 'Not active', 'ecommerce-saas-manager' );
				} elseif ( $price > 0 && ! $subscribed && ! is_super_admin() ) {
					$status = __( 'Not subscribed yet', 'ecommerce-saas-manager' );
				} else {
					$status = __( 'Active', 'ecommerce-saas-manager' );
				}
				$status_active = $active && ! $deactivated && ! ( $price > 0 && ! $subscribed && ! is_super_admin() );
				?>
				<div class="esm-app-detail-layout">
					<section class="esm-app-card esm-app-detail-main">
						<div class="esm-app-head">
							<span class="dashicons <?php echo esc_attr( $app['icon'] ); ?>" aria-hidden="true"></span>
							<h1><?php echo esc_html( $app['name'] ); ?></h1>
							<span class="esm-app-badge<?php echo $price > 0 ? ' is-paid' : ''; ?>"><?php echo esc_html( self::price_label( $price ) ); ?></span>
						</div>
						<p class="esm-app-detail-desc"><?php echo esc_html( $app['desc'] ); ?></p>
						<?php if ( ! empty( $app['features'] ) && is_array( $app['features'] ) ) : ?>
							<h2><?php esc_html_e( 'What it does', 'ecommerce-saas-manager' ); ?></h2>
							<ul class="esm-app-features">
								<?php foreach ( $app['features'] as $feature ) : ?>
									<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php echo esc_html( $feature ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</section>
					<aside class="esm-app-card esm-app-detail-side">
						<h2><?php esc_html_e( 'Plan', 'ecommerce-saas-manager' ); ?></h2>
						<p class="esm-app-plan-price"><?php echo esc_html( self::price_label( $price ) ); ?></p>
						<p class="esm-app-plan-note">
							<?php
							echo esc_html(
								$price > 0
									? __( 'Monthly subscription, pay by Stripe, cancel anytime.', 'ecommerce-saas-manager' )
									: __( 'Free — included in your plan.', 'ecommerce-saas-manager' )
							);
							?>
						</p>
						<table class="esm-app-detail-meta">
							<tr>
								<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
								<td><span class="esm-app-status-pill<?php echo $status_active ? ' is-active' : ''; ?>"><?php echo esc_html( $status ); ?></span></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Activation', 'ecommerce-saas-manager' ); ?></th>
								<td><?php echo esc_html( $this->activation_label( $level ) ); ?></td>
							</tr>
							<?php if ( $subscribed ) : ?>
								<tr>
									<th><?php esc_html_e( 'Active until', 'ecommerce-saas-manager' ); ?></th>
									<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), (int) $state[ $key ]['expires'] ) ); ?></td>
								</tr>
							<?php endif; ?>
						</table>
						<?php $this->render_app_actions( $key, $app, $price, $active, $subscribed, $state, $query, $paged, $key, $level, $deactivated ); ?>
					</aside>
				</div>
			<?php endif; ?>
			<?php $this->render_apps_style(); ?>
		</div>
		<?php
	}

	/**
	 * Shared Apps listing/detail styles.
	 */
	private function render_apps_style() {
		?>
		<style>
.esm-apps-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;margin-top:16px;max-width:1180px}
.esm-app-card{background:#fff;border:1px solid #dbe2ee;border-radius:12px;padding:20px;box-shadow:0 2px 10px rgba(9,40,93,.06)}
.esm-app-head{display:flex;align-items:center;gap:10px}
.esm-app-head .dashicons{font-size:28px;width:28px;height:28px;color:#0866f5}
.esm-app-head h2{margin:0;font-size:17px;color:#09285d;flex:1}
.esm-app-badge{background:#e7f6ec;color:#137333;font-weight:700;font-size:12px;padding:3px 10px;border-radius:999px;white-space:nowrap}
.esm-app-badge.is-paid{background:#eef3ff;color:#0866f5}
.esm-app-card p{color:#3c4a63;line-height:1.55;min-height:66px}
.esm-app-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.esm-app-status{color:#5b6b85;font-size:13px}
@media(max-width:782px){.esm-app-card p{min-height:0}}
.esm-apps-toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:16px;max-width:1180px}
.esm-apps-toolbar input[type=search]{min-width:260px;padding:6px 10px;border:1px solid #c3cddc;border-radius:8px}
.esm-apps-count{color:#5b6b85;font-size:13px;margin-left:auto}
.esm-apps-pagination{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:18px}
.esm-apps-ellipsis{color:#5b6b85;padding:0 2px}
.esm-app-head h2 a{color:#09285d;text-decoration:none}
.esm-app-head h2 a:hover{color:#0866f5;text-decoration:underline}
.esm-app-details-link{margin:12px 0 0;min-height:0}
.esm-app-detail-layout{display:grid;grid-template-columns:minmax(0,1fr) 330px;gap:16px;align-items:start;max-width:1180px;margin-top:8px}
.esm-app-detail-main .esm-app-head .dashicons{font-size:40px;width:40px;height:40px}
.esm-app-detail-main .esm-app-head h1{margin:0;font-size:26px;color:#09285d;flex:1;padding:0}
.esm-app-detail-desc{font-size:15px;min-height:0}
.esm-app-detail-main h2{font-size:16px;color:#09285d;margin:20px 0 8px}
.esm-app-detail-side{position:sticky;top:46px}
.esm-app-detail-side h2{font-size:16px;color:#09285d;margin:0 0 6px}
.esm-app-plan-price{font-size:28px;font-weight:700;color:#09285d;margin:0;min-height:0;line-height:1.2}
.esm-app-plan-note{margin:4px 0 0;min-height:0}
.esm-app-detail-side .esm-app-detail-meta{width:100%;margin:16px 0}
.esm-app-detail-side .esm-app-detail-meta td{text-align:right;padding-right:0}
.esm-app-detail-side .esm-app-actions{flex-direction:column;align-items:stretch}
.esm-app-detail-side .esm-app-actions .button{width:100%;text-align:center;box-sizing:border-box}
.esm-app-detail-side .esm-app-action-form{margin:0}
.esm-app-detail-side .esm-app-action-form .button{width:100%}
.esm-app-detail-side .esm-app-status{text-align:center}
.esm-app-status-pill{background:#eef1f7;color:#5b6b85;font-weight:700;font-size:12px;padding:3px 10px;border-radius:999px;white-space:nowrap}
.esm-app-status-pill.is-active{background:#e7f6ec;color:#137333}
@media(max-width:900px){.esm-app-detail-layout{grid-template-columns:minmax(0,1fr)}.esm-app-detail-side{position:static}}
.esm-app-features{margin:0;padding:0;list-style:none}
.esm-app-features li{display:flex;align-items:center;gap:8px;padding:5px 0;color:#3c4a63}
.esm-app-features .dashicons{color:#137333}
.esm-app-detail-meta{border-collapse:collapse;margin:20px 0}
.esm-app-detail-meta th,.esm-app-detail-meta td{text-align:left;padding:7px 28px 7px 0;border-bottom:1px solid #eef1f7;color:#3c4a63}
.esm-app-detail-meta th{color:#09285d}
@media(max-width:782px){.esm-apps-toolbar input[type=search]{min-width:0;flex:1}.esm-apps-count{margin-left:0;width:100%}}
		</style>
		<?php
	}

	/**
	 * Network Settings > Apps tab: allow/hide each app and
	 * set free or monthly price. Search + pagination
	 * (v1.20.183) run client-side in admin.js, like the
	 * plan Themes/Plugins pickers: every row stays in the
	 * one save form (hidden rows still post), so saving
	 * from any page keeps the other apps' settings.
	 * Without JS all rows show and the toolbar stays hidden.
	 */
	public function render_network_tab() {
		$settings = self::settings();
		$catalog  = self::catalog();
		// Search + page kept across save (display state only).
		$query = isset( $_GET['esm_apps_q'] ) ? sanitize_text_field( wp_unslash( $_GET['esm_apps_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display state only.
		$paged = isset( $_GET['esm_apps_paged'] ) ? max( 1, absint( $_GET['esm_apps_paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display state only.
		?>
		<?php if ( isset( $_GET['esm_apps_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice only. ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Apps settings saved.', 'ecommerce-saas-manager' ); ?></p></div>
		<?php endif; ?>
		<p class="description" style="max-width:760px">
			<?php esc_html_e( 'Choose which apps store owners see under Appearance > Apps. Leave the price at 0 for a free app, or set a monthly price — owners then subscribe by Stripe before they can use that app. Hidden apps do not show to owners at all.', 'ecommerce-saas-manager' ); ?>
		</p>
		<form method="post">
			<?php wp_nonce_field( 'esm_apps_save' ); ?>
			<div class="esm-apps-settings" data-esm-apps-settings data-esm-per-page="10" data-esm-initial-page="<?php echo esc_attr( $paged ); ?>">
				<input type="hidden" name="esm_apps_return_q" value="<?php echo esc_attr( $query ); ?>" data-esm-apps-return-q />
				<input type="hidden" name="esm_apps_return_paged" value="<?php echo esc_attr( $paged ); ?>" data-esm-apps-return-paged />
				<div class="esm-apps-settings-toolbar">
					<input type="search" class="regular-text esm-apps-settings-search" data-esm-apps-search
						value="<?php echo esc_attr( $query ); ?>"
						placeholder="<?php esc_attr_e( 'Search apps…', 'ecommerce-saas-manager' ); ?>"
						aria-label="<?php esc_attr_e( 'Search apps', 'ecommerce-saas-manager' ); ?>" />
					<button type="button" class="button" data-esm-apps-clear<?php echo '' === $query ? ' hidden' : ''; ?>><?php esc_html_e( 'Clear', 'ecommerce-saas-manager' ); ?></button>
					<span class="esm-apps-settings-count" data-esm-apps-count aria-live="polite">
						<?php
						printf(
							/* translators: %d: total app count. */
							esc_html__( 'Showing all %d apps', 'ecommerce-saas-manager' ),
							count( $catalog )
						);
						?>
					</span>
				</div>
				<table class="widefat striped" style="max-width:860px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'App', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Show to store owners', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Monthly price (USD)', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Plan shown to owners', 'ecommerce-saas-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $catalog as $key => $app ) : ?>
							<tr data-esm-apps-row data-esm-search="<?php echo esc_attr( strtolower( $key . ' ' . $app['name'] . ' ' . $app['desc'] . ' ' . self::price_label( $settings[ $key ]['price'] ) ) ); ?>">
								<td><strong><?php echo esc_html( $app['name'] ); ?></strong><br /><span class="description"><?php echo esc_html( $app['desc'] ); ?></span></td>
								<td>
									<label>
										<input type="checkbox" name="esm_apps[<?php echo esc_attr( $key ); ?>][allowed]" value="1" <?php checked( ! empty( $settings[ $key ]['allowed'] ) ); ?> />
										<?php esc_html_e( 'Allowed', 'ecommerce-saas-manager' ); ?>
									</label>
								</td>
								<td>
									<input type="number" class="esm-apps-price" data-esm-apps-price name="esm_apps[<?php echo esc_attr( $key ); ?>][price]" value="<?php echo esc_attr( number_format( (float) $settings[ $key ]['price'], 2, '.', '' ) ); ?>" min="0" max="999" step="0.01" style="width:110px" />
									<span class="description"><?php esc_html_e( '0 = free', 'ecommerce-saas-manager' ); ?></span>
								</td>
								<td><span data-esm-apps-plan><?php echo esc_html( self::price_label( $settings[ $key ]['price'] ) ); ?></span></td>
							</tr>
						<?php endforeach; ?>
						<tr data-esm-apps-empty hidden>
							<td colspan="4"><?php esc_html_e( 'No apps match your search. Clear the search to see all apps.', 'ecommerce-saas-manager' ); ?></td>
						</tr>
					</tbody>
				</table>
				<nav class="esm-apps-settings-pagination" data-esm-apps-pagination aria-label="<?php esc_attr_e( 'Apps pages', 'ecommerce-saas-manager' ); ?>"></nav>
			</div>
			<p>
				<button type="submit" name="esm_apps_save" value="1" class="button button-primary"><?php esc_html_e( 'Save Apps Settings', 'ecommerce-saas-manager' ); ?></button>
			</p>
		</form>
		<?php
	}
}
