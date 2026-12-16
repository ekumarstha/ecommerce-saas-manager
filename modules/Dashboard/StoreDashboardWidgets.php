<?php
/**
 * Store wp-admin dashboard cleanup (v1.15.2, admin bar v1.15.3).
 *
 * User directive: when a store owner enters their site admin, show
 * ONLY the Shop Status widget (native WooCommerce Status, renamed) — remove everything else
 * (WooCommerce Setup, WooCommerce Recent Reviews, At a Glance,
 * Activity, Quick Draft, WordPress Events and News, the Welcome
 * panel, and any other registered dashboard meta box).
 *
 * User directive (v1.15.3): "Only show user site, don't show
 * network site" — remove the admin-bar "My Sites" menu for
 * non-super-admins so owners only ever see their own site, never
 * the network/main-site switcher. Owners hold a subscriber role
 * on the main site, so without this the My Sites menu would list
 * the main site alongside their store.
 *
 * User directive (v1.15.5): "Remove" — strip the wp-admin
 * footer ("Thank you for creating with WordPress. Version x.y")
 * for non-super-admins so store owners never see WordPress
 * branding/version in their store admin.
 *
 * User directive (v1.15.6): "Send to user dashboard" — the
 * wp-admin My Sites page (my-sites.php, Primary Site picker
 * listing the main site + their store) must never show for
 * owners; redirect non-super-admins to the owner dashboard
 * (/dashboard/ on the main site) instead.
 *
 * User directive (v1.15.7): "Remove status and setting" —
 * hide the WooCommerce Status (wc-status) submenu item from
 * store owners. Superseded for Settings (v1.20.75): "show
 * setting menu show user can setup their setup" — WooCommerce
 * Settings (wc-settings) is shown again so owners can set up
 * general/products/shipping/payments/tax/emails themselves.
 * Owner caps already include manage_woocommerce +
 * manage_options (StoreOwnerPermissions), so the screen opens
 * and saves. Status and Home stay hidden.
 *
 * User directive (v1.15.9): "Remove home also in woocommerce"
 * — hide the WooCommerce Home (wc-admin) submenu item from
 * store owners too. Orders/Customers/Coupons stay.
 *
 * User directive (2026-12-13): "Remove extension" — remove
 * WooCommerce Extensions (wc-addons) on every store site,
 * super admins included; the main site keeps it if needed.
 *
 * User directive (v1.15.10): "Add there menu user dashboard /
 * Link" — add a "User Dashboard" link in the admin-bar
 * profile dropdown (between Edit Profile and Log Out) pointing
 * to the owner dashboard (/dashboard/ on the main site), so
 * owners can get back to it from any site, front end included.
 * Skipped for super admins to keep their menu clean.
 *
 * Live verify (v1.15.8): the Dashboard left-sidebar submenu
 * still showed a "My Sites" text link under Home for owners
 * (admin-bar icon already removed in v1.15.3, my-sites.php
 * redirects in v1.15.6) — remove that submenu item too.
 *
 * Scope: dashboard widgets — store subsites only; the main site
 * (blog_id 1) dashboard is never touched. Admin bar — every site
 * where a non-super-admin sees it; super admins keep the full
 * dashboard and My Sites. Admin footer credit — removed for
 * everyone (v1.18.13 user directive: also Network Admin and
 * main site admin, super admin included).
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

class StoreDashboardWidgets {

	/**
	 * The one widget that stays: native WooCommerce Status
	 * (sales / orders / stock overview), shown to owners
	 * as "Shop Status" (user directive 2026-12-15).
	 */
	const KEEP_WIDGET_ID = 'woocommerce_dashboard_status';

	/** Display title for the kept status widget. */
	const KEEP_WIDGET_TITLE = 'Shop Status';

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		// Late priority so every plugin/theme widget is already
		// registered before we strip them.
		add_action( 'wp_dashboard_setup', array( $this, 'setup' ), PHP_INT_MAX );
		// Remove the Welcome panel before the dashboard renders.
		add_action( 'admin_init', array( $this, 'remove_welcome_panel' ) );
		// Latest possible priority: core adds "My Sites" at
		// priority 20 and the "W" logo at priority 10, and
		// other plugins/themes may re-add either afterwards —
		// strip both after every node is registered so a user
		// (non-super-admin) login never sees them (user
		// directive 2026-12-15 "hide those for user login",
		// screenshot still showed both at priority 999).
		add_action( 'admin_bar_menu', array( $this, 'remove_my_sites_menu' ), PHP_INT_MAX );
		// Remove the WordPress "W" icon from the admin bar
		// (user directive 2026-12-15) — white-label admin.
		add_action( 'admin_bar_menu', array( $this, 'remove_wp_logo' ), PHP_INT_MAX );
		// CSS backstop: even if a node is re-added after the
		// admin_bar_menu pass, it never renders for users.
		add_action( 'admin_head', array( $this, 'hide_wp_logo_my_sites_css' ), PHP_INT_MAX );
		add_action( 'wp_head', array( $this, 'hide_wp_logo_my_sites_css' ), PHP_INT_MAX );
		// One top-bar status button like before (user directive
		// 2026-12-15): Draft or Live; clicking it switches to
		// the other. Priority 32 sits right after the site name,
		// where WooCommerce's badge used to show. The late pass
		// re-asserts the button if anything removed it (or
		// added WooCommerce's badge after us), so it always
		// show in the store admin top bar.
		add_action( 'admin_bar_menu', array( $this, 'add_site_status_badge' ), 32 );
		add_action( 'admin_bar_menu', array( $this, 'ensure_site_status_badge' ), PHP_INT_MAX );
		add_action( 'admin_head', array( $this, 'site_status_badge_css' ) );
		add_action( 'wp_head', array( $this, 'site_status_badge_css' ) );
		add_action( 'admin_post_esm_site_visibility', array( $this, 'handle_site_visibility_toggle' ) );
		// Same late priority: core account menu already built, so
		// we can slot User Dashboard in before Log Out.
		add_action( 'admin_bar_menu', array( $this, 'add_user_dashboard_menu' ), 999 );
		// Late priority so no other plugin/theme footer text wins.
		add_filter( 'admin_footer_text', array( $this, 'remove_admin_footer_text' ), 999 );
		add_filter( 'update_footer', array( $this, 'remove_admin_footer_text' ), 999 );
		// Hide the now-empty footer bar entirely (all admins).
		add_action( 'admin_footer', array( $this, 'hide_admin_footer_bar' ) );
		// My Sites page: owners go to the owner dashboard instead.
		add_action( 'load-my-sites.php', array( $this, 'redirect_my_sites_to_dashboard' ) );
		// Owners landing on main-site wp-admin see only
		// Dashboard/Profile + Activity (subscriber there);
		// send them to their own store admin instead.
		add_action( 'load-index.php', array( $this, 'redirect_main_dashboard_to_store' ) );
		// Main site is the platform, not a store: its WooCommerce
		// My Account page must never be the landing page (e.g.
		// after QuickBooks Connect). Owners go to the owner
		// dashboard to open their store; guests to Get Started.
		add_action( 'template_redirect', array( $this, 'redirect_main_my_account_to_dashboard' ), 2 );
		// Late priority so WooCommerce has registered its submenu.
		add_action( 'admin_menu', array( $this, 'remove_woocommerce_status_settings_menu' ), 999 );
		// wc-admin is the router for Google Merchant and other Woo pages.
		// Leave it registered while WordPress resolves access; hide Home
		// only when the admin header renders, as WooCommerce itself does.
		add_action( 'admin_head', array( $this, 'hide_woocommerce_home_menu' ), 21 );
		// Extensions removed on all stores, super admins included.
		// Root fix (v1.20.52): the visible item is WooCommerce's
		// Marketplace React route (wc-admin&path=/extensions),
		// not legacy wc-addons — the canonical
		// woocommerce_show_addons_page filter (registered early
		// in the plugin bootstrap, repeated here) stops it
		// registering; the scans below match route + title too.
		add_filter( 'woocommerce_show_addons_page', array( $this, 'show_addons_page' ), PHP_INT_MAX );
		add_action( 'admin_menu', array( $this, 'remove_woocommerce_extensions_menu' ), PHP_INT_MAX );
		add_filter( 'custom_menu_order', array( $this, 'strip_extensions_from_menu_order' ), PHP_INT_MAX );
		add_filter( 'menu_order', array( $this, 'strip_extensions_from_menu_order' ), PHP_INT_MAX );
		add_action( 'admin_head', array( $this, 'hide_extensions_menu_css' ), PHP_INT_MAX );
		add_action( 'admin_init', array( $this, 'redirect_extensions_page' ), 1 );
		// Late priority so core has registered Dashboard > My Sites.
		add_action( 'admin_menu', array( $this, 'remove_dashboard_my_sites_submenu' ), 999 );
		// No WordPress admin toolbar on store frontends (mobile top
		// clipped under it); wp-admin keeps its toolbar.
		add_filter( 'show_admin_bar', array( $this, 'hide_frontend_admin_bar' ), PHP_INT_MAX );
		add_action( 'wp_head', array( $this, 'frontend_admin_bar_css' ), PHP_INT_MAX );
		// Shop-owner admin branding: every visible
		// "WooCommerce" label reads "Shop" on store subsites
		// (menu, settings, notices, dashboard). Main site and
		// Network Admin keep the real name.
		add_filter( 'gettext', array( $this, 'shop_label_gettext' ), PHP_INT_MAX );
		add_filter( 'gettext_with_context', array( $this, 'shop_label_gettext' ), PHP_INT_MAX );
		add_filter( 'ngettext', array( $this, 'shop_label_gettext' ), PHP_INT_MAX );
		add_filter( 'admin_title', array( $this, 'shop_label_admin_title' ), PHP_INT_MAX );
		add_action( 'admin_menu', array( $this, 'rename_woocommerce_menu_labels' ), PHP_INT_MAX );
	}

	/** Store frontend only: hide WP toolbar, keep wp-admin. */
	public function hide_frontend_admin_bar( $show ) {
		if ( is_admin() || ! is_multisite() || is_main_site() ) {
			return $show;
		}
		return false;
	}

	/** Kill core html margin-top the toolbar would have added. */
	public function frontend_admin_bar_css() {
		if ( is_admin() || ! is_multisite() || is_main_site() ) {
			return;
		}
		echo '<style id="esm-no-frontend-admin-bar">html{margin-top:0!important}#wpadminbar{display:none!important}body.admin-bar{margin-top:0!important}</style>' . "\n";
	}

	/**
	 * Remove the Dashboard > My Sites submenu item for
	 * non-super-admins (every site). The admin-bar My Sites
	 * menu is already removed and my-sites.php redirects to
	 * the owner dashboard; this drops the leftover sidebar
	 * text link under Home. Super admins keep it.
	 */
	public function remove_dashboard_my_sites_submenu() {
		if ( ! is_multisite() || ! is_user_logged_in() || is_super_admin() ) {
			return;
		}

		remove_submenu_page( 'index.php', 'my-sites.php' );
	}

	/**
	 * Hide WooCommerce Status for store owners; Settings
	 * (wc-settings) stays visible (v1.20.75) so owners can set
	 * up their store (general/products/shipping/payments/tax/
	 * emails). Leave the wc-admin router alone during menu
	 * registration.
	 */
	public function remove_woocommerce_status_settings_menu() {
		if ( ! $this->applies() ) {
			return;
		}

		remove_submenu_page( 'woocommerce', 'wc-status' );
	}

	/**
	 * Hide the Home menu only after WordPress dispatches the admin page.
	 * This keeps the wc-admin entry available for route and access checks.
	 */
	public function hide_woocommerce_home_menu() {
		if ( $this->applies() ) {
			remove_submenu_page( 'woocommerce', 'wc-admin' );
		}
	}

	/**
	 * WooCommerce's own switch for the Extensions/Marketplace
	 * menu: false on every store subsite, untouched on main.
	 *
	 * @param bool $show Whether WooCommerce would show it.
	 * @return bool
	 */
	public function show_addons_page( $show ) {
		return $this->is_store_site() ? false : $show;
	}

	/**
	 * Whether a menu item is WooCommerce Extensions, in any
	 * spelling WooCommerce has used: legacy wc-addons slug,
	 * Marketplace React route (wc-admin&path=/extensions or
	 * tab=extensions), or an "Extensions" title under the
	 * WooCommerce parent (count badge stripped by caller
	 * normalization here). Pure logic, unit-tested.
	 *
	 * @param string $parent Parent menu slug ('' for top level).
	 * @param string $title  Menu title, tags already stripped.
	 * @param string $slug   Menu slug / route.
	 * @return bool
	 */
	public static function is_extensions_menu_item( $parent, $title, $slug ) {
		$slug  = strtolower( rawurldecode( (string) $slug ) );
		$title = strtolower( trim( preg_replace( '/\s+/', ' ', (string) $title ) ) );
		if ( false !== strpos( $slug, 'wc-addons' )
			|| false !== strpos( $slug, 'path=/extensions' )
			|| false !== strpos( $slug, 'tab=extensions' )
			|| false !== strpos( $slug, 'woocommerce-marketplace' ) ) {
			return true;
		}
		return 'woocommerce' === (string) $parent
			&& ( 'extensions' === $title || 0 === strpos( $title, 'extensions ' ) );
	}

	/**
	 * Remove WooCommerce > Extensions on every store subsite
	 * for everyone, super admins included (user directive
	 * 2026-12-13). The main site (blog_id 1) keeps it.
	 */
	public function remove_woocommerce_extensions_menu() {
		if ( ! $this->is_store_site() ) {
			return;
		}

		remove_submenu_page( 'woocommerce', 'wc-addons' );
		remove_submenu_page( 'woocommerce', 'wc-admin&path=/extensions' );
		remove_menu_page( 'wc-addons' );

		// Belt and braces: scan EVERY submenu parent and the
		// top-level menu — whatever slug spelling, parent or
		// late registration WooCommerce used, Extensions goes.
		global $menu, $submenu;
		if ( is_array( $submenu ) ) {
			foreach ( $submenu as $parent => $items ) {
				if ( ! is_array( $items ) ) {
					continue;
				}
				foreach ( $items as $position => $item ) {
					$slug  = isset( $item[2] ) ? (string) $item[2] : '';
					$title = isset( $item[0] ) ? wp_strip_all_tags( (string) $item[0] ) : '';
					if ( self::is_extensions_menu_item( (string) $parent, $title, $slug ) ) {
						unset( $submenu[ $parent ][ $position ] );
					}
				}
			}
		}
		if ( is_array( $menu ) ) {
			foreach ( $menu as $position => $item ) {
				$slug  = isset( $item[2] ) ? (string) $item[2] : '';
				$title = isset( $item[0] ) ? wp_strip_all_tags( (string) $item[0] ) : '';
				if ( self::is_extensions_menu_item( '', $title, $slug ) ) {
					unset( $menu[ $position ] );
				}
			}
		}
	}

	/**
	 * Whether the current site is a store subsite.
	 *
	 * @return bool
	 */
	private function is_store_site() {
		return is_multisite() && get_current_blog_id() > 1;
	}

	/**
	 * Strip Extensions from any custom menu order on stores.
	 *
	 * @param array|bool $menu_order Menu order list.
	 * @return array|bool
	 */
	public function strip_extensions_from_menu_order( $menu_order ) {
		if ( ! $this->is_store_site() || ! is_array( $menu_order ) ) {
			return $menu_order;
		}
		return array_values(
			array_filter(
				$menu_order,
				function ( $slug ) {
					return ! StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', '', (string) $slug );
				}
			)
		);
	}

	/**
	 * Last-resort CSS hide for the Extensions menu link on
	 * stores (everyone, super admins included).
	 */
	public function hide_extensions_menu_css() {
		if ( ! $this->is_store_site() ) {
			return;
		}
		echo '<style>#adminmenu a[href*="wc-addons"],#adminmenu a[href*="path=%2Fextensions"],#adminmenu a[href*="path=/extensions"],#adminmenu a[href*="tab=extensions"]{display:none!important}</style>';
		// Final visual guard: remove any Extensions link that
		// still rendered (Marketplace route or title match
		// inside the WooCommerce submenu).
		echo '<script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("#adminmenu a").forEach(function(a){var h="";try{h=decodeURIComponent(a.getAttribute("href")||"");}catch(e){h=a.getAttribute("href")||"";}var t=(a.textContent||"").trim().toLowerCase();var top=a.closest("li.menu-top");var inWoo=!!(top&&top.querySelector("a.menu-top")&&(top.querySelector("a.menu-top").textContent||"").trim().toLowerCase().indexOf("woocommerce")===0);if(h.indexOf("wc-addons")>-1||h.indexOf("path=/extensions")>-1||h.indexOf("tab=extensions")>-1||(inWoo&&(t==="extensions"||t.indexOf("extensions ")===0))){var li=a.closest("li");if(li){li.remove();}else{a.remove();}}});});</script>';
	}

	/**
	 * Direct Extensions URL on a store redirects to Orders.
	 */
	public function redirect_extensions_page() {
		if ( ! $this->is_store_site() || ! is_user_logged_in() ) {
			return;
		}
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
		$path = isset( $_GET['path'] ) && is_scalar( $_GET['path'] ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
		$tab  = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
		if ( 'wc-addons' === $page
			|| ( 'wc-admin' === $page && ( 0 === strpos( $path, '/extensions' ) || 'extensions' === $tab ) ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wc-orders' ) );
			exit;
		}
	}

	/**
	 * Where main-site My Account sends people (pure logic).
	 *
	 * @param bool $logged_in Whether a user is signed in.
	 * @return string Path on the main site.
	 */
	public static function main_my_account_redirect_path( $logged_in ) {
		return $logged_in ? '/dashboard/?section=websites' : '/get-started/#login';
	}

	/**
	 * Main-site My Account -> owner dashboard (logged in) or
	 * Get Started login (guest). Store My Account pages are
	 * untouched — customers/owners use those normally, and
	 * QuickBooks Connect returns to the store's own QuickBooks
	 * Sync page. Super admins included: the main site is not a
	 * store. Escape hatch ?esm_my_account=1 for debugging.
	 */
	public function redirect_main_my_account_to_dashboard() {
		if ( ! is_multisite() || ! is_main_site() || is_admin() ) {
			return;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			return;
		}
		if ( isset( $_GET['esm_my_account'] ) || isset( $_GET['mqbs_oauth_callback'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing guards.
			return;
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] )
			&& 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			return;
		}
		$is_account = function_exists( 'is_account_page' ) && is_account_page();
		if ( ! $is_account && function_exists( 'is_page' ) ) {
			$is_account = is_page( 'my-account' );
		}
		if ( ! $is_account ) {
			return;
		}
		wp_safe_redirect( network_site_url( self::main_my_account_redirect_path( is_user_logged_in() ) ) );
		exit;
	}

	/**
	 * Redirect non-super-admins who land on wp-admin My Sites
	 * (my-sites.php on the main site or any store) to the owner
	 * dashboard on the main site. Super admins keep the normal
	 * My Sites page.
	 */
	public function redirect_my_sites_to_dashboard() {
		if ( ! is_multisite() || ! is_user_logged_in() || is_super_admin() ) {
			return;
		}

		wp_safe_redirect( network_site_url( '/dashboard/' ) );
		exit;
	}


	/**
	 * Normalize a host for comparison: lowercase, no port,
	 * no trailing dot. Pure logic, unit-tested.
	 *
	 * @param string $host Raw host (may include :port).
	 * @return string
	 */
	public static function normalize_host( $host ) {
		$host = strtolower( trim( (string) $host ) );
		$host = preg_replace( '/:\d+$/', '', $host );
		return rtrim( (string) $host, '.' );
	}

	/**
	 * Would redirecting to $target_url bounce straight back to
	 * the page being served? True when the target has no host,
	 * a non-http(s) scheme, or the same host AND same path as
	 * the current request — the ERR_TOO_MANY_REDIRECTS shape.
	 * Pure logic, unit-tested.
	 *
	 * @param string $target_url   Candidate redirect target.
	 * @param string $current_host Current request host.
	 * @param string $current_path Current request path.
	 * @return bool
	 */
	public static function is_redirect_loop_target( $target_url, $current_host, $current_path ) {
		$parts = parse_url( (string) $target_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper, no WP dependency.
		if ( ! is_array( $parts ) || empty( $parts['host'] )
			|| ! in_array( isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '', array( 'http', 'https' ), true ) ) {
			return true;
		}
		if ( self::normalize_host( $parts['host'] ) !== self::normalize_host( $current_host ) ) {
			return false;
		}
		$target_path  = '/' . trim( isset( $parts['path'] ) ? $parts['path'] : '/', '/' ) . '/';
		$current_path = '/' . trim( (string) $current_path, '/' ) . '/';
		// /wp-admin/ and /wp-admin/index.php are the same screen.
		$target_path  = str_replace( '/index.php/', '/', $target_path );
		$current_path = str_replace( '/index.php/', '/', $current_path );
		return $target_path === $current_path;
	}

	/**
	 * Main-site wp-admin dashboard for a store owner: they are a
	 * subscriber on blog 1, so the menu is Dashboard/Profile
	 * only and widgets are Activity/Comments — the screenshot
	 * regression. Redirect to their first owned store's
	 * wp-admin (full Products/WooCommerce/Marketing menu), or
	 * the owner dashboard when they have no store yet.
	 *
	 * Loop guards (ERR_TOO_MANY_REDIRECTS after login,
	 * 2026-12-14): wp_safe_redirect() only allows the current
	 * host by default, so a store-subdomain target was rejected
	 * and silently fell back to main-site admin_url() — this
	 * same screen — forever. Now: (host) the target host is
	 * explicitly allowed for this one redirect and a target
	 * equal to the current host+path is refused; (site) the
	 * store must exist, be active, not be the main site, and
	 * the owner must be a member of it (a non-member store
	 * admin bounces back to the main site); (once) a marker
	 * arg plus a short network transient mean a bounce-back
	 * renders the dashboard instead of redirecting again. The
	 * transient clears when a store dashboard actually loads.
	 */
	public function redirect_main_dashboard_to_store() {
		static $done = false;
		if ( $done || ! is_multisite() || ! is_user_logged_in() || is_super_admin() ) {
			return;
		}
		$user_id    = get_current_user_id();
		$once_key   = 'esm_main_rd_' . $user_id;
		$main_id    = get_main_site_id();
		$current_id = get_current_blog_id();

		if ( $current_id !== $main_id ) {
			// A store dashboard loaded: the redirect worked,
			// clear the once-guard for the next main visit.
			delete_site_transient( $once_key );
			return;
		}
		// Only redirect users who cannot administer the main site.
		if ( current_user_can( 'edit_posts' ) ) {
			return;
		}
		// Once-guard: already redirected (marker survived) or a
		// redirect was attempted seconds ago and bounced back.
		if ( isset( $_GET['esm_main_rd'] ) || get_site_transient( $once_key ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only loop marker.
			return;
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] )
			&& 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
			return;
		}

		$current_host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$current_path = isset( $_SERVER['REQUEST_URI'] )
			? (string) parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- path only.
			: '/wp-admin/';

		global $wpdb;
		$blog_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- owner store lookup.
			$wpdb->prepare(
				"SELECT blog_id FROM {$wpdb->base_prefix}saas_stores WHERE owner_id = %d AND blog_id > 1 ORDER BY id ASC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from base_prefix.
				$user_id
			)
		);

		$target = '';
		foreach ( (array) $blog_ids as $candidate ) {
			$blog_id = (int) $candidate;
			// Site guard: real, active, non-main store the
			// owner actually belongs to.
			if ( $blog_id <= 1 || $blog_id === $main_id ) {
				continue;
			}
			$site = get_site( $blog_id );
			if ( ! $site || empty( $site->domain )
				|| ! empty( $site->archived ) || ! empty( $site->deleted ) || ! empty( $site->spam ) ) {
				continue;
			}
			if ( ! is_user_member_of_blog( $user_id, $blog_id ) ) {
				continue;
			}
			$url = get_admin_url( $blog_id );
			// Host guard: never redirect onto this same screen
			// (misconfigured store domain = main domain).
			if ( self::is_redirect_loop_target( $url, $current_host, $current_path ) ) {
				continue;
			}
			$target = $url;
			break;
		}
		if ( '' === $target ) {
			$target = network_site_url( '/dashboard/' );
			if ( self::is_redirect_loop_target( $target, $current_host, $current_path ) ) {
				return;
			}
		}

		$done   = true;
		$target = add_query_arg( 'esm_main_rd', 1, $target );
		set_site_transient( $once_key, 1, 30 );

		// Host guard (root cause): allow the store subdomain
		// for this single trusted internal redirect, otherwise
		// wp_safe_redirect() falls back to main admin_url()
		// and this hook loops.
		$target_host = self::normalize_host( (string) parse_url( $target, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- host only.
		$allow_host  = function ( $hosts ) use ( $target_host ) {
			if ( '' !== $target_host && ! in_array( $target_host, (array) $hosts, true ) ) {
				$hosts[] = $target_host;
			}
			return $hosts;
		};
		add_filter( 'allowed_redirect_hosts', $allow_host );
		$redirected = wp_safe_redirect( $target );
		remove_filter( 'allowed_redirect_hosts', $allow_host );
		if ( ! $redirected ) {
			// Render the dashboard rather than loop/exit blank.
			delete_site_transient( $once_key );
			return;
		}
		exit;
	}

	/**
	 * Remove the wp-admin footer text ("Thank you for creating
	 * with WordPress.") and the version string ("Version x.y")
	 * for everyone, on every admin screen — store admin, main
	 * site admin and Network Admin, super admin included
	 * (v1.18.13 user directive).
	 *
	 * @param string $text Default footer text / version string.
	 * @return string Always empty.
	 */
	public function remove_admin_footer_text( $text ) {
		return '';
	}

	/**
	 * Hide the empty wp-admin footer bar so no blank credit
	 * line remains at the bottom of any admin screen.
	 */
	public function hide_admin_footer_bar() {
		echo '<style>#wpfooter{display:none!important}</style>';
	}

	/**
	 * Remove the admin-bar "My Sites" network menu for
	 * non-super-admins, on every site (store admin, main site,
	 * front end). The site-name/home node, profile and logout
	 * nodes are left untouched. Super admins keep My Sites.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function remove_my_sites_menu( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) || ! is_multisite() || ! is_user_logged_in() || is_super_admin() ) {
			return;
		}

		// Removing the parent drops its whole subtree (Network
		// Admin link and the per-site switcher entries). Also
		// drop every child explicitly in case another hook
		// re-parented or re-added part of the subtree.
		$this->remove_admin_bar_subtree( $wp_admin_bar, array( 'my-sites', 'my-sites-super-admin' ) );
	}

	/**
	 * Remove the WordPress "W" logo node (and its About /
	 * WordPress.org submenu) from the admin bar for everyone,
	 * on every site. Site-name, profile and logout nodes stay.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function remove_wp_logo( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) ) {
			return;
		}
		$this->remove_admin_bar_subtree( $wp_admin_bar, array( 'wp-logo' ) );
	}

	/**
	 * Remove the given admin-bar root nodes plus every node
	 * parented under them (children first, roots last).
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @param string[]      $roots        Root node IDs to remove.
	 */
	private function remove_admin_bar_subtree( $wp_admin_bar, $roots ) {
		if ( method_exists( $wp_admin_bar, 'get_nodes' ) ) {
			$nodes = $wp_admin_bar->get_nodes();
			if ( is_array( $nodes ) ) {
				foreach ( $nodes as $node ) {
					$parent = is_object( $node ) && isset( $node->parent ) ? (string) $node->parent : '';
					$id     = is_object( $node ) && isset( $node->id ) ? (string) $node->id : '';
					if ( '' !== $id && in_array( $parent, $roots, true ) ) {
						$wp_admin_bar->remove_node( $id );
					}
				}
			}
		}
		foreach ( $roots as $root ) {
			$wp_admin_bar->remove_node( $root );
		}
	}

	/**
	 * CSS backstop for the hidden admin-bar nodes: the "W"
	 * logo never renders for anyone, and "My Sites" never
	 * renders for a user (non-super-admin) login, even if a
	 * later hook re-adds the nodes after our removal pass.
	 * Super admins keep My Sites for Network Admin access.
	 */
	public function hide_wp_logo_my_sites_css() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$css = '#wp-admin-bar-wp-logo{display:none!important}';
		if ( is_multisite() && ! is_super_admin() ) {
			$css .= '#wp-admin-bar-my-sites,#wp-admin-bar-my-sites-super-admin{display:none!important}';
		}
		echo '<style id="esm-hide-wp-logo-my-sites">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
	}

	/**
	 * Is this store Draft (Coming soon) right now?
	 *
	 * Coming soon in Shop Settings, a Draft/preview Manager
	 * status, or a soft-delete marker all mean Draft. Anything
	 * else is Live.
	 *
	 * @return bool
	 */
	public static function site_is_draft() {
		// Scalar-safe option reads: a corrupted array/object
		// option value must never fatal the admin bar.
		$option = static function ( $key, $default = '' ) {
			$value = get_option( $key, $default );
			return is_scalar( $value ) ? (string) $value : $default;
		};
		if ( 'yes' === $option( 'woocommerce_coming_soon', 'no' ) ) {
			return true;
		}
		if ( '' !== $option( 'ecommerce_saas_manager_soft_deleted_at' ) ) {
			return true;
		}
		return in_array(
			$option( 'ecommerce_saas_manager_store_status' ),
			array( 'preview', 'draft', 'provisioning', 'suspended', 'archived', 'failed', 'deleted' ),
			true
		);
	}

	/**
	 * One top-bar status button next to the site name, like
	 * the old Live badge. It shows the current status only:
	 * Draft (amber, Coming soon / not public) or Live (green,
	 * public). Clicking Draft publishes Live; clicking Live
	 * moves the site back to Draft. Replaces WooCommerce's
	 * own badge so only this one button shows. Store
	 * subsites only. Always shown (user directive
	 * 2026-12-15 "i did not see"): never gated on
	 * WooCommerce's Display-badge toggle / feature-flag
	 * options — a stored "no" there previously removed
	 * WooCommerce's badge and then hid this button too,
	 * leaving no status in the top bar at all.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_site_status_badge( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) || ! is_multisite() || is_main_site() || ! is_user_logged_in() ) {
			return;
		}
		$wp_admin_bar->remove_node( 'woocommerce-site-visibility-badge' );
		// Drop the old two-button nodes if an earlier hook or a
		// cached admin-bar build added them.
		$wp_admin_bar->remove_node( 'esm-site-status-draft' );
		$wp_admin_bar->remove_node( 'esm-site-status-live' );
		$draft = self::site_is_draft();
		$key   = $draft ? 'draft' : 'live';
		$to    = $draft ? 'live' : 'draft';
		$wp_admin_bar->add_node(
			array(
				'id'     => 'esm-site-status',
				'parent' => false,
				'title'  => $draft ? __( 'Draft', 'ecommerce-saas-manager' ) : __( 'Live', 'ecommerce-saas-manager' ),
				'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=esm_site_visibility&to=' . $to ), 'esm_site_visibility_' . get_current_blog_id() ),
				'meta'   => array(
					'class' => 'esm-site-status-btn esm-site-status-' . $key . ' esm-site-status-active',
					'title' => $draft
						? __( 'Draft — Coming soon, not public yet. Click to publish Live.', 'ecommerce-saas-manager' )
						: __( 'Live — public to everyone. Click to move to Draft.', 'ecommerce-saas-manager' ),
				),
			)
		);
	}

	/**
	 * Late top-bar pass: drop WooCommerce's badge if it was
	 * added after priority 32, and re-add the one Draft/Live
	 * button if any later hook removed it, so the status
	 * button always shows for the store owner.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function ensure_site_status_badge( $wp_admin_bar ) {
		if ( ! is_object( $wp_admin_bar ) || ! is_multisite() || is_main_site() || ! is_user_logged_in() ) {
			return;
		}
		$wp_admin_bar->remove_node( 'woocommerce-site-visibility-badge' );
		if ( ! $wp_admin_bar->get_node( 'esm-site-status' ) ) {
			$this->add_site_status_badge( $wp_admin_bar );
		}
	}

	/**
	 * Draft/Live top-bar button click: switch Site visibility
	 * (Coming soon = Draft, Live = public) and Manager status
	 * together, then return to the same admin screen.
	 */
	public function handle_site_visibility_toggle() {
		if ( ! is_multisite() || is_main_site() || ! is_user_logged_in()
			|| ! ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'You cannot change this website status.', 'ecommerce-saas-manager' ) );
		}
		check_admin_referer( 'esm_site_visibility_' . get_current_blog_id() );
		$to    = isset( $_GET['to'] ) ? sanitize_key( wp_unslash( $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above.
		$draft = 'draft' === $to;
		if ( ! $draft && 'live' !== $to ) {
			wp_die( esc_html__( 'Unknown website status.', 'ecommerce-saas-manager' ) );
		}
		$deleted_value = get_option( 'ecommerce_saas_manager_soft_deleted_at', '' );
		$deleted = is_scalar( $deleted_value ) && '' !== (string) $deleted_value;
		if ( ! $draft && $deleted ) {
			wp_safe_redirect( add_query_arg( 'esm_visibility', 'deleted', wp_get_referer() ? wp_get_referer() : admin_url() ) );
			exit;
		}
		$status = $draft ? 'preview' : 'published';
		// Flip through the opposite value when needed so the
		// coming-soon sync hook always runs and the Manager
		// store record, blog_public and status option agree.
		if ( get_option( 'woocommerce_coming_soon', 'no' ) === ( $draft ? 'yes' : 'no' ) ) {
			update_option( 'woocommerce_coming_soon', $draft ? 'no' : 'yes' );
		}
		update_option( 'woocommerce_coming_soon', $draft ? 'yes' : 'no' );
		update_option( 'woocommerce_store_pages_only', 'no' );
		update_option( 'blog_public', $draft ? 0 : 1 );
		update_option( 'ecommerce_saas_manager_store_status', $status );
		wp_safe_redirect( add_query_arg( 'esm_visibility', $to, wp_get_referer() ? wp_get_referer() : admin_url() ) );
		exit;
	}

	/** Pill styling for the one Draft/Live top-bar status button. */
	public function site_status_badge_css() {
		if ( ! is_multisite() || is_main_site() || ! is_user_logged_in() ) {
			return;
		}
		echo '<style id="esm-site-status-badge">'
			. '#wpadminbar .quicklinks .esm-site-status-btn{display:block!important;visibility:visible!important;opacity:1!important;padding:7px 0}'
			. '#wpadminbar .quicklinks .esm-site-status-btn a.ab-item{display:block!important;height:18px!important;line-height:18px!important;padding:0 10px!important;margin:0 1px;border-radius:999px;font-size:12px;font-weight:700;background:rgba(255,255,255,.14)!important;color:#cbd5e1!important}'
			. '#wpadminbar .quicklinks .esm-site-status-btn a.ab-item:hover{background:rgba(255,255,255,.28)!important;color:#fff!important}'
			. '#wpadminbar .quicklinks .esm-site-status-live.esm-site-status-active a.ab-item{background:#d9f7e3!important;color:#0b6e2f!important}'
			. '#wpadminbar .quicklinks .esm-site-status-draft.esm-site-status-active a.ab-item{background:#fdeec9!important;color:#8a5a00!important}'
			. '</style>' . "\n";
	}

	/**
	 * Add a "User Dashboard" link to the admin-bar profile
	 * dropdown for non-super-admins, on every site (store
	 * admin, main site, front end), pointing to the owner
	 * dashboard on the main site. Super admins are skipped to
	 * keep their menu clean.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_user_dashboard_menu( $wp_admin_bar ) {
		if ( ! is_multisite() || ! is_user_logged_in() || is_super_admin() ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'     => 'esm-user-dashboard',
				'parent' => 'user-actions',
				'title'  => __( 'User Dashboard', 'ecommerce-saas-manager' ),
				'href'   => network_site_url( '/dashboard/' ),
			)
		);

		// Children render in add order and core added Log Out
		// long before this late hook, so re-add Log Out after
		// our link to land User Dashboard between Edit Profile
		// and Log Out.
		$logout = $wp_admin_bar->get_node( 'logout' );
		if ( $logout ) {
			$wp_admin_bar->remove_node( 'logout' );
			$wp_admin_bar->add_node( (array) $logout );
		}
	}

	/**
	 * Only clean up store subsite dashboards for non-super-admins.
	 *
	 * @return bool
	 */
	private function applies() {
		return is_multisite()
			&& get_current_blog_id() > 1
			&& is_user_logged_in()
			&& ! is_super_admin();
	}

	/**
	 * Hide the Welcome panel for store owners.
	 */
	public function remove_welcome_panel() {
		if ( $this->applies() ) {
			remove_action( 'welcome_panel', 'wp_welcome_panel' );
		}
	}

	/**
	 * Shop-owner label: "WooCommerce" reads "Shop" anywhere
	 * in store admin (WooCommerce Status -> Shop Status,
	 * WooCommerce settings -> Shop settings). The domain
	 * WooCommerce.com is left alone. Pure logic, unit-tested.
	 *
	 * @param string $text Label text.
	 * @return string
	 */
	public static function shop_label( $text ) {
		$text = (string) $text;
		if ( false === strpos( $text, 'WooCommerce' ) ) {
			return $text;
		}
		$text = str_replace( 'WooCommerce.com', "\x00WC_DOMAIN\x00", $text );
		$text = str_replace( 'WooCommerce', 'Shop', $text );
		return str_replace( "\x00WC_DOMAIN\x00", 'WooCommerce.com', $text );
	}

	/**
	 * gettext/ngettext filter: Shop labels on store subsite
	 * admin only (main site / Network Admin untouched).
	 *
	 * @param string $translated Translated string.
	 * @return string
	 */
	public function shop_label_gettext( $translated ) {
		if ( ! is_admin() || ! $this->is_store_site() ) {
			return $translated;
		}
		return self::shop_label( $translated );
	}

	/**
	 * Browser tab title on store admin: Shop, not WooCommerce.
	 *
	 * @param string $title Admin page title.
	 * @return string
	 */
	public function shop_label_admin_title( $title ) {
		return $this->is_store_site() ? self::shop_label( $title ) : $title;
	}

	/**
	 * Menu/submenu titles already registered (not all pass
	 * through gettext at render): rename in place on stores.
	 */
	public function rename_woocommerce_menu_labels() {
		if ( ! $this->is_store_site() ) {
			return;
		}
		global $menu, $submenu;
		if ( is_array( $menu ) ) {
			foreach ( $menu as $position => $item ) {
				foreach ( array( 0, 3 ) as $index ) {
					if ( isset( $item[ $index ] ) && is_string( $item[ $index ] ) ) {
						$menu[ $position ][ $index ] = self::shop_label( $item[ $index ] );
					}
				}
			}
		}
		if ( is_array( $submenu ) ) {
			foreach ( $submenu as $parent => $items ) {
				if ( ! is_array( $items ) ) {
					continue;
				}
				foreach ( $items as $position => $item ) {
					foreach ( array( 0, 3 ) as $index ) {
						if ( isset( $item[ $index ] ) && is_string( $item[ $index ] ) ) {
							$submenu[ $parent ][ $position ][ $index ] = self::shop_label( $item[ $index ] );
						}
					}
				}
			}
		}
	}

	/**
	 * Rename the native WooCommerce Status widget title to
	 * "Shop Status" wherever it sits in the dashboard boxes.
	 * Pure logic, unit-tested.
	 *
	 * @param array $boxes $wp_meta_boxes['dashboard'] value.
	 * @return array
	 */
	public static function rename_status_widget( $boxes ) {
		if ( ! is_array( $boxes ) ) {
			return $boxes;
		}
		foreach ( $boxes as $context => $priorities ) {
			if ( ! is_array( $priorities ) ) {
				continue;
			}
			foreach ( $priorities as $priority => $widgets ) {
				if ( isset( $widgets[ self::KEEP_WIDGET_ID ] ) && is_array( $widgets[ self::KEEP_WIDGET_ID ] ) ) {
					$boxes[ $context ][ $priority ][ self::KEEP_WIDGET_ID ]['title'] = self::KEEP_WIDGET_TITLE;
				}
			}
		}
		return $boxes;
	}

	/**
	 * Remove every dashboard widget except Shop Status
	 * (native WooCommerce Status, renamed). The rename runs
	 * on every store subsite dashboard, super admins
	 * included; stripping other widgets stays owner-only.
	 */
	public function setup() {
		if ( ! $this->is_store_site() ) {
			return;
		}

		global $wp_meta_boxes;

		if ( empty( $wp_meta_boxes['dashboard'] ) || ! is_array( $wp_meta_boxes['dashboard'] ) ) {
			return;
		}

		$wp_meta_boxes['dashboard'] = self::rename_status_widget( $wp_meta_boxes['dashboard'] );

		if ( ! $this->applies() ) {
			return;
		}

		remove_action( 'welcome_panel', 'wp_welcome_panel' );

		foreach ( $wp_meta_boxes['dashboard'] as $context => $priorities ) {
			if ( ! is_array( $priorities ) ) {
				continue;
			}
			foreach ( $priorities as $priority => $widgets ) {
				if ( ! is_array( $widgets ) ) {
					continue;
				}
				foreach ( array_keys( $widgets ) as $widget_id ) {
					if ( self::KEEP_WIDGET_ID !== $widget_id ) {
						unset( $wp_meta_boxes['dashboard'][ $context ][ $priority ][ $widget_id ] );
					}
				}
			}
		}
	}
}
