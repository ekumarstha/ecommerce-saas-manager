<?php
/**
 * Store wp-admin dashboard cleanup (v1.15.2, admin bar v1.15.3).
 *
 * User directive: when a store owner enters their site admin, show
 * ONLY the WooCommerce Status widget — remove everything else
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
 * Scope: dashboard widgets — store subsites only; the main site
 * (blog_id 1) dashboard is never touched. Admin bar — every site
 * where a non-super-admin sees it. Super admins always keep both
 * the full dashboard and My Sites (they need network access).
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

class StoreDashboardWidgets {

	/**
	 * The one widget that stays: native WooCommerce Status
	 * (sales / orders / stock overview).
	 */
	const KEEP_WIDGET_ID = 'woocommerce_dashboard_status';

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		// Late priority so every plugin/theme widget is already
		// registered before we strip them.
		add_action( 'wp_dashboard_setup', array( $this, 'setup' ), 999 );
		// Remove the Welcome panel before the dashboard renders.
		add_action( 'admin_init', array( $this, 'remove_welcome_panel' ) );
		// Late priority: core adds "My Sites" at priority 20, so
		// strip it after every node is registered.
		add_action( 'admin_bar_menu', array( $this, 'remove_my_sites_menu' ), 999 );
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
		if ( ! is_multisite() || ! is_user_logged_in() || is_super_admin() ) {
			return;
		}

		// Removing the parent drops its whole subtree (Network
		// Admin link and the per-site switcher entries).
		$wp_admin_bar->remove_node( 'my-sites' );
		$wp_admin_bar->remove_node( 'my-sites-super-admin' );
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
	 * Remove every dashboard widget except WooCommerce Status.
	 */
	public function setup() {
		if ( ! $this->applies() ) {
			return;
		}

		remove_action( 'welcome_panel', 'wp_welcome_panel' );

		global $wp_meta_boxes;

		if ( empty( $wp_meta_boxes['dashboard'] ) || ! is_array( $wp_meta_boxes['dashboard'] ) ) {
			return;
		}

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
