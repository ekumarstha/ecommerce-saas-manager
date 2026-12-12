<?php
/**
 * Store wp-admin dashboard cleanup (v1.15.2).
 *
 * User directive: when a store owner enters their site admin, show
 * ONLY the WooCommerce Status widget — remove everything else
 * (WooCommerce Setup, WooCommerce Recent Reviews, At a Glance,
 * Activity, Quick Draft, WordPress Events and News, the Welcome
 * panel, and any other registered dashboard meta box).
 *
 * Scope: store subsites only. The main site (blog_id 1) and super
 * admins are never touched, so the platform dashboard on
 * myecommercey.com stays exactly as it is.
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
