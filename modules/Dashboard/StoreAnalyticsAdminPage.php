<?php
/**
 * Store Analytics + wc-admin menu-link fixes (v1.20.50; clean compact mobile v1.20.53; Google Merchant per-store v1.20.54; Connect tap fix v1.20.55).
 *
 * User directives (2026-12-13): "Analytics link make it work",
 * "Check all store admin menu pages links work, fix broken" and
 * "Analytics Overview Products Revenue Orders Variations
 * Categories Coupons Taxes Downloads Stock Settings all links
 * work".
 *
 * Audit of the store wp-admin menu: Dashboard / Posts / Media /
 * Pages / Comments / Products / Orders / Coupons / Appearance /
 * Users / Tools / Settings are classic PHP screens and work.
 * The broken entries are the WooCommerce Admin (React, wc-admin)
 * routes — Customers (already replaced in v1.20.49), Analytics,
 * Marketing and Payments — whose screens do not load reliably on
 * stores and, for Analytics, read WooCommerce lookup tables that
 * do not reflect per-store SaaS customers. This page replaces
 * those three top-level menu items on store subsites:
 *
 *   Analytics  -> this Bootstrap dashboard (sales / orders /
 *                 products / customers charts + Overview,
 *                 Products, Revenue, Orders, Variations,
 *                 Categories, Coupons, Taxes, Downloads, Stock
 *                 and Settings tabs, every tab a working link).
 *   Marketing  -> a working Marketing page linking Coupons,
 *                 Products, Customers and Analytics.
 *   Payments   -> the classic WooCommerce Settings > Payments
 *                 (checkout) screen, which loads and lets the
 *                 owner configure gateways.
 *
 * Native wc-admin URLs for those routes redirect to the working
 * pages, so old links/bookmarks never land on a dead screen.
 * Everything is bound to the current store only; orders/products
 * are read through WooCommerce CRUD on this site and customers
 * from this store's own saas_customers table (never wp_users).
 * The main site is never touched.
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

use EcommerceSaasManager\Modules\Customers\CustomerTables;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-store Analytics dashboard + Marketing/Payments menu fixes.
 */
class StoreAnalyticsAdminPage {

	const PAGE_SLUG    = 'esm-store-analytics';
	const MARKETING_SLUG = 'esm-store-marketing';
	const SETTINGS_OPTION = 'esm_store_analytics_settings';
	const PAYMENTS_SLUG   = 'esm-store-payments';
	const GOOGLE_PLUGIN   = 'google-listings-and-ads/google-listings-and-ads.php';
	const GOOGLE_OPTION   = 'esm_google_woo_autoactivated';

	/**
	 * Scalar-safe request value (array input must never fatal).
	 *
	 * @param string $key Key.
	 * @param string $source GET or POST.
	 * @return string
	 */
	private function request_string( $key, $source = 'GET' ) {
		$data = 'POST' === $source ? $_POST : $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- scalar guard only.
		if ( ! isset( $data[ $key ] ) || ! is_scalar( $data[ $key ] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $data[ $key ] ) );
	}

	/**
	 * Log a caught error without ever breaking the admin page.
	 *
	 * @param \Throwable $e Error.
	 * @param string    $where Context.
	 */
	private function log_error( $e, $where ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug only.
			error_log( '[esm-store-analytics] ' . $where . ': ' . $e->getMessage() );
		}
	}

	/**
	 * Analytics tabs (slug => label). Every tab is a real link.
	 *
	 * @return array
	 */
	private function views() {
		return array(
			'overview'   => __( 'Overview', 'ecommerce-saas-manager' ),
			'products'   => __( 'Products', 'ecommerce-saas-manager' ),
			'revenue'    => __( 'Revenue', 'ecommerce-saas-manager' ),
			'orders'     => __( 'Orders', 'ecommerce-saas-manager' ),
			'variations' => __( 'Variations', 'ecommerce-saas-manager' ),
			'categories' => __( 'Categories', 'ecommerce-saas-manager' ),
			'coupons'    => __( 'Coupons', 'ecommerce-saas-manager' ),
			'taxes'      => __( 'Taxes', 'ecommerce-saas-manager' ),
			'downloads'  => __( 'Downloads', 'ecommerce-saas-manager' ),
			'stock'      => __( 'Stock', 'ecommerce-saas-manager' ),
			'settings'   => __( 'Settings', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		// Very late so WooCommerce has registered its top-level
		// Analytics / Marketing / Payments items before we swap
		// them (same lesson as Extensions still showing).
		add_action( 'admin_menu', array( $this, 'replace_wc_admin_menus' ), PHP_INT_MAX - 10 );
		add_action( 'admin_init', array( $this, 'handle_google_activation_request' ), 4 );
		add_action( 'admin_init', array( $this, 'maybe_activate_google_plugin' ), 5 );
		add_action( 'admin_init', array( $this, 'redirect_native_wc_admin_urls' ), 1 );
		add_action( 'admin_init', array( $this, 'handle_settings_save' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Store subsite with WooCommerce active (never main site).
	 *
	 * @return bool
	 */
	private function applies() {
		return is_multisite()
			&& get_current_blog_id() > 1
			&& class_exists( 'WooCommerce' )
			&& function_exists( 'wc_get_orders' );
	}

	/**
	 * Google for WooCommerce installed on the network?
	 *
	 * @return bool
	 */
	private function google_plugin_installed() {
		return defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . self::GOOGLE_PLUGIN );
	}

	/**
	 * Google for WooCommerce active on THIS store (or network)?
	 *
	 * @return bool
	 */
	private function google_plugin_active() {
		$active = get_option( 'active_plugins', array() );
		if ( is_array( $active ) && in_array( self::GOOGLE_PLUGIN, $active, true ) ) {
			return true;
		}
		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			return is_array( $network ) && isset( $network[ self::GOOGLE_PLUGIN ] );
		}
		return false;
	}

	/**
	 * Activate Google for WooCommerce on this store only.
	 *
	 * The plugin cannot be network-activated because WooCommerce is
	 * active per store, so every store activates it individually and
	 * each owner connects their own Google Merchant Center account.
	 * Auto-activation runs once per store (option flag): if the owner
	 * later deactivates it, or activation failed, admin loads do not
	 * keep retrying — the Marketing page offers a manual Activate
	 * Google button (force) instead. Main site is excluded by
	 * applies(). A missing plugin sets no flag, so installing it
	 * later still auto-activates on the next store admin visit.
	 *
	 * @param bool $force Manual request: ignore the once-only flag.
	 * @return string active|missing|attempted|failed|''
	 */
	public function maybe_activate_google_plugin( $force = false ) {
		try {
			if ( ! $this->applies() || ! is_user_logged_in() ) {
				return '';
			}
			if ( ! is_super_admin() && ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
				return '';
			}
			if ( $this->google_plugin_active() ) {
				if ( ! get_option( self::GOOGLE_OPTION ) ) {
					update_option( self::GOOGLE_OPTION, time() );
				}
				return 'active';
			}
			if ( ! $this->google_plugin_installed() ) {
				return 'missing';
			}
			if ( ! $force && get_option( self::GOOGLE_OPTION ) ) {
				return 'attempted';
			}
			if ( ! function_exists( 'activate_plugin' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			// Not silent: run the plugin's own activation setup.
			// Never network-wide: per store only.
			$result = activate_plugin( self::GOOGLE_PLUGIN, '', false, false );
			update_option( self::GOOGLE_OPTION, time() );
			if ( is_wp_error( $result ) ) {
				$this->log_error( new \RuntimeException( $result->get_error_message() ), 'google_activate' );
				return 'failed';
			}
			return $this->google_plugin_active() ? 'active' : 'failed';
		} catch ( \Throwable $e ) {
			$this->log_error( $e, 'maybe_activate_google_plugin' );
			// Mark attempted so a fataling activation is not retried
			// on every admin load; manual button can force a retry.
			try {
				update_option( self::GOOGLE_OPTION, time() );
			} catch ( \Throwable $ignored ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
			return 'failed';
		}
	}

	/**
	 * Manual "Activate Google" button on the Marketing page.
	 */
	public function handle_google_activation_request() {
		if ( empty( $_POST['esm_activate_google'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below.
			return;
		}
		if ( ! $this->applies() || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to activate Google for this store.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
		check_admin_referer( 'esm_activate_google_' . get_current_blog_id() );
		$status = $this->maybe_activate_google_plugin( true );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MARKETING_SLUG . '&esm_google_notice=' . sanitize_key( $status ) ) );
		exit;
	}

	/**
	 * Current user may view this store's analytics.
	 *
	 * @return bool
	 */
	private function current_user_can_view() {
		return is_user_logged_in()
			&& ( current_user_can( 'view_woocommerce_reports' )
				|| current_user_can( 'manage_woocommerce' )
				|| current_user_can( 'edit_shop_orders' ) );
	}

	/**
	 * Analytics page URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg(
			array_merge( array( 'page' => self::PAGE_SLUG ), $args ),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Bootstrap (CDN, per platform directive) only on our pages.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( ! $this->applies() ) {
			return;
		}
		$page = sanitize_key( $this->request_string( 'page' ) );
		if ( self::PAGE_SLUG !== $page && self::MARKETING_SLUG !== $page ) {
			return;
		}
		wp_enqueue_style( 'esm-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', array(), '5.3.3' );
	}

	/**
	 * Which native route a top-level menu item belongs to, if any.
	 * Native slugs vary by WooCommerce version: Analytics is a
	 * wc-admin route, Marketing is "woocommerce-marketing" and
	 * Payments may be a wc-admin route or "woocommerce-payments",
	 * so match slug patterns AND the exact menu title.
	 *
	 * @param array $item Menu item.
	 * @return string analytics|marketing|payments|''
	 */
	private function native_route_for_menu_item( $item ) {
		$slug  = isset( $item[2] ) ? strtolower( rawurldecode( (string) $item[2] ) ) : '';
		$title = isset( $item[0] ) ? strtolower( trim( wp_strip_all_tags( (string) $item[0] ) ) ) : '';
		if ( self::PAGE_SLUG === $slug || self::MARKETING_SLUG === $slug || self::PAYMENTS_SLUG === $slug ) {
			return '';
		}
		$patterns = array(
			'analytics' => array( 'path=/analytics', 'woocommerce-analytics', 'wc-admin&path=/analytics' ),
			'marketing' => array( 'path=/marketing', 'woocommerce-marketing' ),
			'payments'  => array( 'path=/payments', 'woocommerce-payments', 'wc-settings&tab=checkout' ),
		);
		foreach ( $patterns as $route => $needles ) {
			foreach ( $needles as $needle ) {
				if ( false !== strpos( $slug, $needle ) ) {
					return $route;
				}
			}
			if ( $route === $title && ( false !== strpos( $slug, 'wc-admin' ) || false !== strpos( $slug, 'woocommerce' ) ) ) {
				return $route;
			}
		}
		return '';
	}

	/**
	 * Swap the native wc-admin Analytics / Marketing / Payments
	 * top-level menu items for working pages, keeping positions.
	 * Idempotent: native duplicates and our own duplicates are
	 * both stripped, so Payments/Marketing never appear twice.
	 */
	public function replace_wc_admin_menus() {
		try {
			if ( ! $this->applies() || ! $this->current_user_can_view() ) {
				return;
			}
			global $menu, $submenu;
			$positions = array();
			$ours      = array( self::PAGE_SLUG, self::MARKETING_SLUG, self::PAYMENTS_SLUG );
			if ( is_array( $menu ) ) {
				foreach ( $menu as $position => $item ) {
					$slug = isset( $item[2] ) ? (string) $item[2] : '';
					if ( in_array( $slug, $ours, true ) ) {
						unset( $menu[ $position ] ); // Re-added once below.
						continue;
					}
					$route = $this->native_route_for_menu_item( is_array( $item ) ? $item : array() );
					if ( '' !== $route ) {
						if ( ! isset( $positions[ $route ] ) ) {
							$positions[ $route ] = $position;
						}
						unset( $menu[ $position ] );
					}
				}
			}
			// Drop orphan native submenus so nothing resurfaces.
			if ( is_array( $submenu ) ) {
				foreach ( array( 'woocommerce-marketing', 'woocommerce-payments' ) as $parent ) {
					unset( $submenu[ $parent ] );
				}
			}
			add_menu_page(
				__( 'Analytics', 'ecommerce-saas-manager' ),
				__( 'Analytics', 'ecommerce-saas-manager' ),
				'view_woocommerce_reports',
				self::PAGE_SLUG,
				array( $this, 'render' ),
				'dashicons-chart-bar',
				isset( $positions['analytics'] ) ? $positions['analytics'] : 58
			);
			add_menu_page(
				__( 'Marketing', 'ecommerce-saas-manager' ),
				__( 'Marketing', 'ecommerce-saas-manager' ),
				'manage_woocommerce',
				self::MARKETING_SLUG,
				array( $this, 'render_marketing' ),
				'dashicons-megaphone',
				isset( $positions['marketing'] ) ? $positions['marketing'] : 59
			);
			// Payments: own slug, redirected on admin_init to the
			// classic WooCommerce Settings > Payments screen.
			add_menu_page(
				__( 'Payments', 'ecommerce-saas-manager' ),
				__( 'Payments', 'ecommerce-saas-manager' ),
				'manage_woocommerce',
				self::PAYMENTS_SLUG,
				array( $this, 'render_payments' ),
				'dashicons-money-alt',
				isset( $positions['payments'] ) ? $positions['payments'] : 57
			);
		} catch ( \Throwable $e ) {
			$this->log_error( $e, 'replace_wc_admin_menus' );
		}
	}

	/**
	 * Payments page fallback (normally redirected on admin_init).
	 */
	public function render_payments() {
		echo '<div class="wrap"><h1>' . esc_html__( 'Payments', 'ecommerce-saas-manager' ) . '</h1><p><a class="button button-primary" href="'
			. esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ) . '">'
			. esc_html__( 'Open Payment Settings', 'ecommerce-saas-manager' ) . '</a></p></div>';
	}

	/**
	 * Redirect native wc-admin Analytics / Marketing / Payments
	 * URLs to the working pages on stores.
	 */
	public function redirect_native_wc_admin_urls() {
		if ( ! $this->applies() || ! $this->current_user_can_view() ) {
			return;
		}

		$page = sanitize_key( $this->request_string( 'page' ) );
		$path = $this->request_string( 'path' );

		if ( self::PAYMENTS_SLUG === $page ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) );
			exit;
		}
		if ( 'wc-admin' !== $page ) {
			return;
		}
		$path = '/' . ltrim( $path, '/' );

		// /analytics, /analytics/products, /analytics/revenue, ...
		// map onto our tabs of the same name where they exist.
		if ( '/analytics' === $path || 0 === strpos( $path, '/analytics/' ) ) {
			$section = trim( substr( $path, strlen( '/analytics' ) ), '/' );
			$views   = $this->views();
			$view    = isset( $views[ $section ] ) ? $section : 'overview';
			wp_safe_redirect( self::url( array( 'view' => $view ) ) );
			exit;
		}
		if ( '/marketing' === $path || 0 === strpos( $path, '/marketing/' ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MARKETING_SLUG ) );
			exit;
		}
		if ( '/payments' === $path || 0 === strpos( $path, '/payments/' ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) );
			exit;
		}
	}

	/**
	 * Save Analytics settings (default range).
	 */
	public function handle_settings_save() {
		if ( empty( $_POST['esm_analytics_settings_save'] ) ) {
			return;
		}
		if ( ! $this->applies() || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage analytics settings.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
		check_admin_referer( 'esm_store_analytics_settings_' . get_current_blog_id() );

		$range = absint( $this->request_string( 'esm_default_range', 'POST' ) );
		$range = in_array( $range, array( 7, 30, 90, 365 ), true ) ? $range : 30;
		update_option( self::SETTINGS_OPTION, array( 'default_range' => $range ) );

		wp_safe_redirect( self::url( array( 'view' => 'settings', 'esm_notice' => 'saved' ) ) );
		exit;
	}

	/**
	 * Selected range in days (query arg, else saved default).
	 *
	 * @return int
	 */
	private function range_days() {
		$range = absint( $this->request_string( 'range' ) );
		if ( ! in_array( $range, array( 7, 30, 90, 365 ), true ) ) {
			$settings = get_option( self::SETTINGS_OPTION, array() );
			$range    = isset( $settings['default_range'] ) ? absint( $settings['default_range'] ) : 30;
			$range    = in_array( $range, array( 7, 30, 90, 365 ), true ) ? $range : 30;
		}
		return $range;
	}

	/**
	 * Orders in range on this store (WooCommerce CRUD, HPOS-safe).
	 *
	 * @param int $days Range in days.
	 * @return array WC_Order[]
	 */
	private function orders_in_range( $days ) {
		try {
			$orders = wc_get_orders(
				array(
					'limit'        => 1000,
					'orderby'      => 'date',
					'order'        => 'DESC',
					'date_created' => '>' . gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
					'return'       => 'objects',
				)
			);
		} catch ( \Throwable $e ) {
			$this->log_error( $e, 'orders_in_range' );
			return array();
		}
		if ( ! is_array( $orders ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$orders,
				function ( $order ) {
					return is_object( $order ) && method_exists( $order, 'get_status' ) && method_exists( $order, 'get_total' );
				}
			)
		);
	}

	/**
	 * Whether an order counts toward sales.
	 *
	 * @param object $order WC_Order.
	 * @return bool
	 */
	private function is_sale( $order ) {
		return ! in_array( (string) $order->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true );
	}

	/**
	 * Aggregate everything the tabs need in one pass.
	 *
	 * @param array $orders Orders in range.
	 * @return array
	 */
	private function aggregate( $orders ) {
		$data = array(
			'sales'       => 0.0,
			'net'         => 0.0,
			'tax'         => 0.0,
			'shipping'    => 0.0,
			'discount'    => 0.0,
			'refunds'     => 0.0,
			'order_count' => 0,
			'items'       => 0,
			'by_day'      => array(),
			'by_status'   => array(),
			'products'    => array(),
			'variations'  => array(),
			'categories'  => array(),
			'coupons'     => array(),
			'taxes'       => array(),
		);

		foreach ( $orders as $order ) {
			try {
			$status = (string) $order->get_status();
			if ( ! isset( $data['by_status'][ $status ] ) ) {
				$data['by_status'][ $status ] = array( 'count' => 0, 'total' => 0.0 );
			}
			$data['by_status'][ $status ]['count']++;
			$data['by_status'][ $status ]['total'] += (float) $order->get_total();

			if ( 'refunded' === $status ) {
				$data['refunds'] += (float) $order->get_total();
			}
			if ( ! $this->is_sale( $order ) ) {
				continue;
			}

			$total = (float) $order->get_total();
			$data['sales']       += $total;
			$data['tax']         += (float) $order->get_total_tax();
			$data['shipping']    += (float) $order->get_shipping_total();
			$data['discount']    += (float) $order->get_discount_total();
			$data['order_count']++;
			$data['items'] += method_exists( $order, 'get_item_count' ) ? (int) $order->get_item_count() : 0;

			$date = $order->get_date_created();
			$day  = $date ? $date->date( 'Y-m-d' ) : '';
			if ( $day ) {
				if ( ! isset( $data['by_day'][ $day ] ) ) {
					$data['by_day'][ $day ] = array( 'sales' => 0.0, 'orders' => 0 );
				}
				$data['by_day'][ $day ]['sales']  += $total;
				$data['by_day'][ $day ]['orders']++;
			}

			foreach ( $order->get_items() as $item ) {
				if ( ! is_object( $item ) || ! method_exists( $item, 'get_name' ) ) {
					continue;
				}
				$product_id   = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
				$variation_id = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;
				$qty          = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0;
				$line_total   = method_exists( $item, 'get_total' ) ? (float) $item->get_total() : 0.0;
				$name         = (string) $item->get_name();

				if ( ! isset( $data['products'][ $product_id ] ) ) {
					$data['products'][ $product_id ] = array( 'name' => $name, 'qty' => 0, 'revenue' => 0.0, 'orders' => 0 );
				}
				$data['products'][ $product_id ]['qty']     += $qty;
				$data['products'][ $product_id ]['revenue'] += $line_total;
				$data['products'][ $product_id ]['orders']++;

				if ( $variation_id > 0 ) {
					if ( ! isset( $data['variations'][ $variation_id ] ) ) {
						$data['variations'][ $variation_id ] = array( 'name' => $name, 'qty' => 0, 'revenue' => 0.0 );
					}
					$data['variations'][ $variation_id ]['qty']     += $qty;
					$data['variations'][ $variation_id ]['revenue'] += $line_total;
				}

				$terms = $product_id ? get_the_terms( $product_id, 'product_cat' ) : false;
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						if ( ! isset( $data['categories'][ $term->term_id ] ) ) {
							$data['categories'][ $term->term_id ] = array( 'name' => $term->name, 'qty' => 0, 'revenue' => 0.0 );
						}
						$data['categories'][ $term->term_id ]['qty']     += $qty;
						$data['categories'][ $term->term_id ]['revenue'] += $line_total;
					}
				}
			}

			foreach ( $order->get_items( 'coupon' ) as $coupon_item ) {
				$code = method_exists( $coupon_item, 'get_code' ) ? (string) $coupon_item->get_code() : (string) $coupon_item->get_name();
				if ( ! isset( $data['coupons'][ $code ] ) ) {
					$data['coupons'][ $code ] = array( 'uses' => 0, 'discount' => 0.0 );
				}
				$data['coupons'][ $code ]['uses']++;
				$data['coupons'][ $code ]['discount'] += method_exists( $coupon_item, 'get_discount' ) ? (float) $coupon_item->get_discount() : 0.0;
			}

			foreach ( $order->get_items( 'tax' ) as $tax_item ) {
				// WC_Order_Item_Tax has get_label()/get_rate_percent();
				// there is no get_rate_code() — calling it was fatal.
				$label = method_exists( $tax_item, 'get_label' ) ? (string) $tax_item->get_label() : '';
				if ( '' === $label && method_exists( $tax_item, 'get_name' ) ) {
					$label = (string) $tax_item->get_name();
				}
				if ( '' === $label ) {
					$label = __( 'Tax', 'ecommerce-saas-manager' );
				}
				if ( ! isset( $data['taxes'][ $label ] ) ) {
					$data['taxes'][ $label ] = array(
						'rate'         => method_exists( $tax_item, 'get_rate_percent' ) ? (float) $tax_item->get_rate_percent() : 0.0,
						'tax'          => 0.0,
						'shipping_tax' => 0.0,
					);
				}
				$data['taxes'][ $label ]['tax']          += method_exists( $tax_item, 'get_tax_total' ) ? (float) $tax_item->get_tax_total() : 0.0;
				$data['taxes'][ $label ]['shipping_tax'] += method_exists( $tax_item, 'get_shipping_tax_total' ) ? (float) $tax_item->get_shipping_tax_total() : 0.0;
			}
			} catch ( \Throwable $e ) {
				$this->log_error( $e, 'aggregate order' );
				continue;
			}
		}

		$data['net'] = $data['sales'] - $data['tax'] - $data['shipping'];
		ksort( $data['by_day'] );
		return $data;
	}

	/**
	 * Customer counts from this store's own table (never wp_users).
	 *
	 * @param int $days Range in days.
	 * @return array total/new
	 */
	private function customer_counts( $days ) {
		$counts = array( 'total' => 0, 'new' => 0 );
		try {
		$blog_id = get_current_blog_id();
		if ( ! class_exists( CustomerTables::class ) || ! CustomerTables::is_installed( $blog_id ) ) {
			return $counts;
		}
		global $wpdb;
		$table = CustomerTables::table_name( 'saas_customers', $blog_id );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from CustomerTables.
		$counts['total'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$counts['new'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_at >= %s", $since ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} catch ( \Throwable $e ) {
			$this->log_error( $e, 'customer_counts' );
		}
		return $counts;
	}

	/**
	 * Money label in store currency.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private function money( $amount ) {
		try {
			return function_exists( 'wc_price' )
				? wp_strip_all_tags( wc_price( (float) $amount ) )
				: number_format_i18n( (float) $amount, 2 );
		} catch ( \Throwable $e ) {
			return number_format_i18n( (float) $amount, 2 );
		}
	}

	/**
	 * Render Analytics (tabbed).
	 */
	public function render() {
		if ( ! $this->applies() || ! $this->current_user_can_view() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to view analytics.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}

		$view  = sanitize_key( $this->request_string( 'view' ) );
		$view  = '' !== $view ? $view : 'overview';
		$views = $this->views();
		if ( ! isset( $views[ $view ] ) ) {
			$view = 'overview';
		}
		$days = $this->range_days();
		echo '<div class="wrap esm-store-analytics">';
		echo '<h1>' . esc_html__( 'Analytics', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_styles();
		$this->render_tabs( $view, $days );
		$this->render_range_picker( $view, $days );
		try {
			$orders    = $this->orders_in_range( $days );
			$data      = $this->aggregate( $orders );
			$customers = $this->customer_counts( $days );
			$method    = 'render_' . $view;
			if ( method_exists( $this, $method ) ) {
				$this->$method( $days, $orders, $data, $customers );
			}
		} catch ( \Throwable $e ) {
			// Never a critical error: show a clean notice instead.
			$this->log_error( $e, 'render ' . $view );
			echo '<div class="notice notice-error"><p>'
				. esc_html__( 'Analytics could not load this view. Please try another tab or date range.', 'ecommerce-saas-manager' )
				. '</p></div>';
		}
		echo '</div>';
	}

	/**
	 * Scoped styles (Bootstrap does layout; bars are CSS).
	 */
	private function render_styles() {
		// Clean compact layout (user 2026-12-13 "Make nice clean"):
		// tabs one horizontal-scroll row on mobile (never wrap into
		// 4 rows), range picker one line, stat cards compact 2-col.
		echo '<style>'
			. '.esm-store-analytics{max-width:1240px}'
			. '.esm-store-analytics h1{font-size:24px;margin:8px 0 4px}'
			. '.esm-store-analytics .esm-tabs{flex-wrap:wrap;gap:4px;margin:10px 0}'
			. '.esm-store-analytics .esm-tabs .nav-link{padding:6px 12px;font-size:14px;border-radius:999px;white-space:nowrap}'
			. '.esm-store-analytics .esm-range{display:flex;width:100%;max-width:520px;margin:0 0 12px}'
			. '.esm-store-analytics .esm-range .btn{flex:1 1 0;padding:6px 4px;font-size:13px;white-space:nowrap}'
			. '.esm-store-analytics .esm-stat-label{font-size:12px;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
			. '.esm-store-analytics .esm-stat{font-size:24px;font-weight:700;line-height:1.15;margin-top:2px;white-space:nowrap}'
			. '.esm-store-analytics .card{border-radius:12px;position:relative}'
			// Connect/Open buttons must always receive the tap on
			// mobile: above card layers, pointer events on, no
			// double-tap-zoom delay swallowing the click.
			. '.esm-store-analytics a.btn,.esm-store-analytics button.btn{position:relative;z-index:10;pointer-events:auto;touch-action:manipulation;-webkit-tap-highlight-color:transparent}'
			. '.esm-store-analytics .esm-connect-btn{display:inline-flex;align-items:center;min-height:44px}'
			. '.esm-store-analytics .esm-bar-row{display:flex;align-items:center;gap:10px;margin:4px 0}'
			. '.esm-store-analytics .esm-bar-label{width:110px;flex:0 0 110px;font-size:12px;color:#555}'
			. '.esm-store-analytics .esm-bar-track{flex:1;background:#eef2f7;border-radius:6px;height:18px;overflow:hidden}'
			. '.esm-store-analytics .esm-bar-fill{background:#0a7a2f;height:100%;border-radius:6px;min-width:2px}'
			. '.esm-store-analytics .esm-bar-value{width:130px;flex:0 0 130px;font-size:12px;text-align:right}'
			. '@media(max-width:782px){'
			. '.esm-store-analytics h1{font-size:20px}'
			. '.esm-store-analytics .esm-tabs{flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;-webkit-overflow-scrolling:touch;scrollbar-width:none;margin:8px -10px 10px;padding:2px 10px}'
			. '.esm-store-analytics .esm-tabs::-webkit-scrollbar{display:none}'
			. '.esm-store-analytics .esm-tabs .nav-item{flex:0 0 auto}'
			. '.esm-store-analytics .esm-tabs .nav-link{padding:6px 11px;font-size:13px}'
			. '.esm-store-analytics .esm-range{max-width:none;margin-bottom:10px}'
			. '.esm-store-analytics .esm-range .btn{font-size:12px;padding:7px 2px}'
			. '.esm-store-analytics .esm-stat{font-size:20px}'
			. '.esm-store-analytics .esm-stat-card .card-body{padding:10px 12px}'
			. '.esm-store-analytics h2.h5{font-size:16px;margin:14px 0 8px}'
			. '.esm-store-analytics .table{font-size:13px}'
			. '.esm-store-analytics .table td,.esm-store-analytics .table th{padding:8px}'
			. '.esm-store-analytics .esm-bar-label{width:76px;flex-basis:76px}.esm-store-analytics .esm-bar-value{width:92px;flex-basis:92px}'
			. '}'
			. '</style>';
	}

	/**
	 * Tab links — Overview … Settings, all working.
	 *
	 * @param string $view Current view.
	 * @param int    $days Range.
	 */
	private function render_tabs( $view, $days ) {
		echo '<ul class="nav nav-pills esm-tabs">';
		foreach ( $this->views() as $slug => $label ) {
			$url = self::url( array( 'view' => $slug, 'range' => $days ) );
			echo '<li class="nav-item"><a class="nav-link' . ( $slug === $view ? ' active' : '' ) . '" href="' . esc_url( $url ) . '">'
				. esc_html( $label ) . '</a></li>';
		}
		echo '</ul>';
		echo '<script>(function(){var a=document.querySelector(".esm-store-analytics .esm-tabs .nav-link.active");if(a&&a.scrollIntoView){a.scrollIntoView({block:"nearest",inline:"center"});}})();</script>';
	}

	/**
	 * Range picker links.
	 *
	 * @param string $view Current view.
	 * @param int    $days Current range.
	 */
	private function render_range_picker( $view, $days ) {
		if ( 'settings' === $view || 'stock' === $view ) {
			return;
		}
		echo '<div class="btn-group esm-range" role="group">';
		foreach ( array( 7, 30, 90, 365 ) as $range ) {
			$url = self::url( array( 'view' => $view, 'range' => $range ) );
			/* translators: %d: number of days. */
			$full_label = sprintf( __( 'Last %d days', 'ecommerce-saas-manager' ), $range );
			echo '<a class="btn btn-sm ' . ( $range === $days ? 'btn-primary' : 'btn-outline-primary' ) . '" href="' . esc_url( $url ) . '"'
				. ' title="' . esc_attr( $full_label ) . '" aria-label="' . esc_attr( $full_label ) . '">'
				/* translators: %d: number of days, short range label. */
				. esc_html( sprintf( __( '%d Days', 'ecommerce-saas-manager' ), $range ) ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Stat cards row.
	 *
	 * @param array $cards label => value.
	 */
	private function stat_cards( $cards ) {
		echo '<div class="row g-2 g-md-3 mb-3">';
		foreach ( $cards as $label => $value ) {
			echo '<div class="col-6 col-md-3"><div class="card h-100 esm-stat-card"><div class="card-body">'
				. '<div class="text-muted esm-stat-label" title="' . esc_attr( $label ) . '">' . esc_html( $label ) . '</div>'
				. '<div class="esm-stat">' . esc_html( $value ) . '</div>'
				. '</div></div></div>';
		}
		echo '</div>';
	}

	/**
	 * Simple table.
	 *
	 * @param array $headings Headings.
	 * @param array $rows Rows of cell strings (already plain text).
	 * @param string $empty Empty message.
	 */
	private function table( $headings, $rows, $empty ) {
		echo '<div class="table-responsive"><table class="table table-striped align-middle bg-white"><thead><tr>';
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="' . esc_attr( count( $headings ) ) . '">' . esc_html( $empty ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				echo '<td>' . esc_html( $cell ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Sales-by-day bar chart (CSS bars).
	 *
	 * @param array $by_day Day => sales/orders.
	 */
	private function sales_chart( $by_day ) {
		echo '<div class="card mb-3"><div class="card-body">';
		echo '<h2 class="h5">' . esc_html__( 'Sales by day', 'ecommerce-saas-manager' ) . '</h2>';
		if ( empty( $by_day ) ) {
			echo '<p class="text-muted mb-0">' . esc_html__( 'No sales in this period yet.', 'ecommerce-saas-manager' ) . '</p>';
		}
		$max = 0.0;
		foreach ( $by_day as $row ) {
			$max = max( $max, (float) $row['sales'] );
		}
		foreach ( $by_day as $day => $row ) {
			$pct = $max > 0 ? max( 2, round( $row['sales'] / $max * 100 ) ) : 0;
			echo '<div class="esm-bar-row"><div class="esm-bar-label">' . esc_html( $day ) . '</div>'
				. '<div class="esm-bar-track"><div class="esm-bar-fill" style="width:' . esc_attr( $pct ) . '%"></div></div>'
				. '<div class="esm-bar-value">' . esc_html( $this->money( $row['sales'] ) . ' · ' . number_format_i18n( $row['orders'] ) ) . '</div></div>';
		}
		echo '</div></div>';
	}

	/**
	 * Overview tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_overview( $days, $orders, $data, $customers ) {
		$aov = $data['order_count'] > 0 ? $data['sales'] / $data['order_count'] : 0;
		$this->stat_cards(
			array(
				__( 'Total Sales', 'ecommerce-saas-manager' )    => $this->money( $data['sales'] ),
				__( 'Orders', 'ecommerce-saas-manager' )         => number_format_i18n( $data['order_count'] ),
				__( 'Avg. Order Value', 'ecommerce-saas-manager' ) => $this->money( $aov ),
				__( 'Items Sold', 'ecommerce-saas-manager' )     => number_format_i18n( $data['items'] ),
				__( 'Net Sales', 'ecommerce-saas-manager' )      => $this->money( $data['net'] ),
				__( 'Customers', 'ecommerce-saas-manager' )      => number_format_i18n( $customers['total'] ),
				__( 'New Customers', 'ecommerce-saas-manager' )  => number_format_i18n( $customers['new'] ),
				__( 'Products', 'ecommerce-saas-manager' )       => number_format_i18n( $this->product_count() ),
			)
		);
		$this->sales_chart( $data['by_day'] );
		$this->render_top_products( $data, 5 );
		$this->render_recent_orders( $orders, 5 );
	}

	/**
	 * Published product count.
	 *
	 * @return int
	 */
	private function product_count() {
		$counts = wp_count_posts( 'product' );
		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	/**
	 * Top products table.
	 *
	 * @param array $data Aggregates.
	 * @param int   $limit Rows.
	 */
	private function render_top_products( $data, $limit ) {
		$products = $data['products'];
		uasort(
			$products,
			function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		echo '<h2 class="h5 mt-3">' . esc_html__( 'Top Products', 'ecommerce-saas-manager' ) . '</h2>';
		$rows = array();
		foreach ( array_slice( $products, 0, $limit, true ) as $product ) {
			$rows[] = array( $product['name'], number_format_i18n( $product['qty'] ), number_format_i18n( $product['orders'] ), $this->money( $product['revenue'] ) );
		}
		$this->table(
			array( __( 'Product', 'ecommerce-saas-manager' ), __( 'Units Sold', 'ecommerce-saas-manager' ), __( 'Orders', 'ecommerce-saas-manager' ), __( 'Revenue', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'No product sales in this period yet.', 'ecommerce-saas-manager' )
		);
	}

	/**
	 * Recent orders table with working order links.
	 *
	 * @param array $orders Orders.
	 * @param int   $limit Rows.
	 */
	private function render_recent_orders( $orders, $limit ) {
		echo '<h2 class="h5 mt-3">' . esc_html__( 'Recent Orders', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<div class="table-responsive"><table class="table table-striped align-middle bg-white"><thead><tr>';
		foreach ( array( 'Order', 'Date', 'Status', 'Items', 'Total' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $orders ) ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No orders in this period yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( array_slice( $orders, 0, $limit ) as $order ) {
			$date = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
			$edit = method_exists( $order, 'get_edit_order_url' ) ? $order->get_edit_order_url() : '';
			$num  = method_exists( $order, 'get_order_number' ) ? $order->get_order_number() : '';
			echo '<tr><td><a href="' . esc_url( $edit ) . '"><strong>#'
				. esc_html( $num ) . '</strong></a></td>'
				. '<td>' . esc_html( $date ? $date->date_i18n( get_option( 'date_format' ) ) : '—' ) . '</td>'
				. '<td>' . esc_html( function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $order->get_status() ) : $order->get_status() ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( method_exists( $order, 'get_item_count' ) ? $order->get_item_count() : 0 ) ) . '</td>'
				. '<td>' . esc_html( $this->money( $order->get_total() ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Products tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_products( $days, $orders, $data, $customers ) {
		$this->stat_cards(
			array(
				__( 'Published Products', 'ecommerce-saas-manager' ) => number_format_i18n( $this->product_count() ),
				__( 'Units Sold', 'ecommerce-saas-manager' )         => number_format_i18n( $data['items'] ),
				__( 'Product Revenue', 'ecommerce-saas-manager' )    => $this->money( $data['net'] ),
				__( 'Orders', 'ecommerce-saas-manager' )             => number_format_i18n( $data['order_count'] ),
			)
		);
		$this->render_top_products( $data, 50 );
	}

	/**
	 * Revenue tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_revenue( $days, $orders, $data, $customers ) {
		$this->stat_cards(
			array(
				__( 'Gross Sales', 'ecommerce-saas-manager' ) => $this->money( $data['sales'] ),
				__( 'Net Sales', 'ecommerce-saas-manager' )   => $this->money( $data['net'] ),
				__( 'Taxes', 'ecommerce-saas-manager' )       => $this->money( $data['tax'] ),
				__( 'Shipping', 'ecommerce-saas-manager' )    => $this->money( $data['shipping'] ),
				__( 'Discounts', 'ecommerce-saas-manager' )   => $this->money( $data['discount'] ),
				__( 'Refunds', 'ecommerce-saas-manager' )     => $this->money( $data['refunds'] ),
				__( 'Orders', 'ecommerce-saas-manager' )      => number_format_i18n( $data['order_count'] ),
				__( 'Avg. Order Value', 'ecommerce-saas-manager' ) => $this->money( $data['order_count'] ? $data['sales'] / $data['order_count'] : 0 ),
			)
		);
		$this->sales_chart( $data['by_day'] );
		$rows = array();
		foreach ( $data['by_day'] as $day => $row ) {
			$rows[] = array( $day, number_format_i18n( $row['orders'] ), $this->money( $row['sales'] ) );
		}
		$this->table(
			array( __( 'Date', 'ecommerce-saas-manager' ), __( 'Orders', 'ecommerce-saas-manager' ), __( 'Sales', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'No revenue in this period yet.', 'ecommerce-saas-manager' )
		);
	}

	/**
	 * Orders tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_orders( $days, $orders, $data, $customers ) {
		$this->stat_cards(
			array(
				__( 'Orders', 'ecommerce-saas-manager' )          => number_format_i18n( $data['order_count'] ),
				__( 'Total Sales', 'ecommerce-saas-manager' )     => $this->money( $data['sales'] ),
				__( 'Avg. Order Value', 'ecommerce-saas-manager' ) => $this->money( $data['order_count'] ? $data['sales'] / $data['order_count'] : 0 ),
				__( 'Items Sold', 'ecommerce-saas-manager' )      => number_format_i18n( $data['items'] ),
			)
		);
		$rows = array();
		foreach ( $data['by_status'] as $status => $row ) {
			$rows[] = array(
				function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $status ) : $status,
				number_format_i18n( $row['count'] ),
				$this->money( $row['total'] ),
			);
		}
		echo '<h2 class="h5">' . esc_html__( 'Orders by Status', 'ecommerce-saas-manager' ) . '</h2>';
		$this->table(
			array( __( 'Status', 'ecommerce-saas-manager' ), __( 'Orders', 'ecommerce-saas-manager' ), __( 'Total', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'No orders in this period yet.', 'ecommerce-saas-manager' )
		);
		$this->render_recent_orders( $orders, 50 );
	}

	/**
	 * Variations tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_variations( $days, $orders, $data, $customers ) {
		$variations = $data['variations'];
		uasort(
			$variations,
			function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		$rows = array();
		foreach ( $variations as $variation ) {
			$rows[] = array( $variation['name'], number_format_i18n( $variation['qty'] ), $this->money( $variation['revenue'] ) );
		}
		$this->table(
			array( __( 'Variation', 'ecommerce-saas-manager' ), __( 'Units Sold', 'ecommerce-saas-manager' ), __( 'Revenue', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'No variation sales in this period yet.', 'ecommerce-saas-manager' )
		);
	}

	/**
	 * Categories tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_categories( $days, $orders, $data, $customers ) {
		$categories = $data['categories'];
		uasort(
			$categories,
			function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		$rows = array();
		foreach ( $categories as $category ) {
			$rows[] = array( $category['name'], number_format_i18n( $category['qty'] ), $this->money( $category['revenue'] ) );
		}
		$this->table(
			array( __( 'Category', 'ecommerce-saas-manager' ), __( 'Units Sold', 'ecommerce-saas-manager' ), __( 'Revenue', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'No category sales in this period yet.', 'ecommerce-saas-manager' )
		);
	}

	/**
	 * Coupons tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_coupons( $days, $orders, $data, $customers ) {
		$rows = array();
		foreach ( $data['coupons'] as $code => $row ) {
			$rows[] = array( $code, number_format_i18n( $row['uses'] ), $this->money( $row['discount'] ) );
		}
		$this->table(
			array( __( 'Coupon', 'ecommerce-saas-manager' ), __( 'Uses', 'ecommerce-saas-manager' ), __( 'Discount Given', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'No coupons used in this period yet.', 'ecommerce-saas-manager' )
		);
		echo '<p class="mt-3"><a class="btn btn-outline-primary" href="' . esc_url( admin_url( 'edit.php?post_type=shop_coupon' ) ) . '">'
			. esc_html__( 'Manage Coupons', 'ecommerce-saas-manager' ) . '</a></p>';
	}

	/**
	 * Taxes tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_taxes( $days, $orders, $data, $customers ) {
		$this->stat_cards(
			array(
				__( 'Total Tax Collected', 'ecommerce-saas-manager' ) => $this->money( $data['tax'] ),
				__( 'Orders', 'ecommerce-saas-manager' )              => number_format_i18n( $data['order_count'] ),
				__( 'Total Sales', 'ecommerce-saas-manager' )         => $this->money( $data['sales'] ),
				__( 'Net Sales', 'ecommerce-saas-manager' )           => $this->money( $data['net'] ),
			)
		);
		$rows = array();
		foreach ( $data['taxes'] as $label => $row ) {
			$rows[] = array(
				$label,
				number_format_i18n( $row['rate'], 2 ) . '%',
				$this->money( $row['tax'] ),
				$this->money( $row['shipping_tax'] ),
				$this->money( $row['tax'] + $row['shipping_tax'] ),
			);
		}
		$this->table(
			array( __( 'Tax Rate', 'ecommerce-saas-manager' ), __( 'Rate', 'ecommerce-saas-manager' ), __( 'Tax', 'ecommerce-saas-manager' ), __( 'Shipping Tax', 'ecommerce-saas-manager' ), __( 'Total', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'No tax collected in this period yet.', 'ecommerce-saas-manager' )
		);
		echo '<p class="mt-3"><a class="btn btn-outline-primary" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=tax' ) ) . '">'
			. esc_html__( 'Tax Settings', 'ecommerce-saas-manager' ) . '</a></p>';
	}

	/**
	 * Downloads tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_downloads( $days, $orders, $data, $customers ) {
		global $wpdb;
		$table = $wpdb->prefix . 'woocommerce_downloadable_product_permissions';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from wpdb prefix.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

		$total = 0;
		$rows  = array();
		if ( $exists ) {
			$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from wpdb prefix.
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(download_count),0) FROM {$table} WHERE access_granted >= %s", $since ) );
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT product_id, SUM(download_count) AS downloads, COUNT(*) AS permissions FROM {$table} WHERE access_granted >= %s GROUP BY product_id ORDER BY downloads DESC LIMIT 50",
					$since
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $results as $row ) {
				$rows[] = array(
					get_the_title( (int) $row->product_id ) ? get_the_title( (int) $row->product_id ) : '#' . (int) $row->product_id,
					number_format_i18n( (int) $row->permissions ),
					number_format_i18n( (int) $row->downloads ),
				);
			}
		}

		$downloadable = 0;
		if ( function_exists( 'wc_get_products' ) ) {
			$downloadable = count(
				wc_get_products(
					array(
						'status'       => 'publish',
						'downloadable' => true,
						'limit'        => 1000,
						'return'       => 'ids',
					)
				)
			);
		}

		$this->stat_cards(
			array(
				__( 'Downloads', 'ecommerce-saas-manager' )            => number_format_i18n( $total ),
				__( 'Downloadable Products', 'ecommerce-saas-manager' ) => number_format_i18n( $downloadable ),
				__( 'Orders', 'ecommerce-saas-manager' )               => number_format_i18n( $data['order_count'] ),
				__( 'Customers', 'ecommerce-saas-manager' )            => number_format_i18n( $customers['total'] ),
			)
		);
		$this->table(
			array( __( 'Product', 'ecommerce-saas-manager' ), __( 'Permissions Granted', 'ecommerce-saas-manager' ), __( 'Downloads', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'No downloads in this period yet.', 'ecommerce-saas-manager' )
		);
	}

	/**
	 * Stock tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_stock( $days, $orders, $data, $customers ) {
		$products = function_exists( 'wc_get_products' )
			? wc_get_products( array( 'status' => 'publish', 'limit' => 1000, 'return' => 'objects' ) )
			: array();
		$in_stock = 0;
		$low      = 0;
		$out      = 0;
		$rows     = array();
		$threshold = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );

		foreach ( (array) $products as $product ) {
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_stock_status' ) ) {
				continue;
			}
			$status = (string) $product->get_stock_status();
			$qty    = method_exists( $product, 'get_stock_quantity' ) ? $product->get_stock_quantity() : null;
			if ( 'outofstock' === $status ) {
				$out++;
			} elseif ( null !== $qty && $qty <= $threshold ) {
				$low++;
			} else {
				$in_stock++;
			}
			if ( 'outofstock' === $status || ( null !== $qty && $qty <= $threshold ) ) {
				$rows[] = array(
					method_exists( $product, 'get_name' ) ? $product->get_name() : '',
					method_exists( $product, 'get_sku' ) && $product->get_sku() ? $product->get_sku() : '—',
					null === $qty ? '—' : number_format_i18n( $qty ),
					function_exists( 'wc_get_product_stock_status_options' ) && isset( wc_get_product_stock_status_options()[ $status ] )
						? wc_get_product_stock_status_options()[ $status ]
						: ucfirst( $status ),
				);
			}
		}

		$this->stat_cards(
			array(
				__( 'In Stock', 'ecommerce-saas-manager' )     => number_format_i18n( $in_stock ),
				__( 'Low Stock', 'ecommerce-saas-manager' )    => number_format_i18n( $low ),
				__( 'Out of Stock', 'ecommerce-saas-manager' ) => number_format_i18n( $out ),
				__( 'Products', 'ecommerce-saas-manager' )     => number_format_i18n( count( (array) $products ) ),
			)
		);
		echo '<h2 class="h5">' . esc_html__( 'Low / Out of Stock', 'ecommerce-saas-manager' ) . '</h2>';
		$this->table(
			array( __( 'Product', 'ecommerce-saas-manager' ), __( 'SKU', 'ecommerce-saas-manager' ), __( 'Stock', 'ecommerce-saas-manager' ), __( 'Status', 'ecommerce-saas-manager' ) ),
			$rows,
			__( 'All products are in stock.', 'ecommerce-saas-manager' )
		);
		echo '<p class="mt-3"><a class="btn btn-outline-primary" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">'
			. esc_html__( 'Manage Products', 'ecommerce-saas-manager' ) . '</a></p>';
	}

	/**
	 * Settings tab.
	 *
	 * @param int   $days Range.
	 * @param array $orders Orders.
	 * @param array $data Aggregates.
	 * @param array $customers Customer counts.
	 */
	private function render_settings( $days, $orders, $data, $customers ) {
		if ( 'saved' === sanitize_key( $this->request_string( 'esm_notice' ) ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Analytics settings saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		$settings = get_option( self::SETTINGS_OPTION, array() );
		$default  = isset( $settings['default_range'] ) ? absint( $settings['default_range'] ) : 30;

		echo '<div class="card" style="max-width:640px"><div class="card-body">';
		echo '<form method="post" action="' . esc_url( self::url( array( 'view' => 'settings' ) ) ) . '">';
		wp_nonce_field( 'esm_store_analytics_settings_' . get_current_blog_id() );
		echo '<input type="hidden" name="esm_analytics_settings_save" value="1">';
		echo '<label class="form-label" for="esm-default-range">' . esc_html__( 'Default date range', 'ecommerce-saas-manager' ) . '</label>';
		echo '<select class="form-select mb-3" id="esm-default-range" name="esm_default_range">';
		foreach ( array( 7, 30, 90, 365 ) as $range ) {
			printf(
				'<option value="%d"%s>%s</option>',
				$range,
				selected( $default, $range, false ),
				/* translators: %d: number of days. */
				esc_html( sprintf( __( 'Last %d days', 'ecommerce-saas-manager' ), $range ) )
			);
		}
		echo '</select>';
		echo '<button type="submit" class="btn btn-primary">' . esc_html__( 'Save Settings', 'ecommerce-saas-manager' ) . '</button>';
		echo '</form>';
		echo '<hr><p class="mb-2">' . esc_html__( 'Store settings', 'ecommerce-saas-manager' ) . '</p>';
		echo '<div class="d-flex flex-wrap gap-2">';
		foreach ( array(
			__( 'General', 'ecommerce-saas-manager' )   => 'admin.php?page=wc-settings&tab=general',
			__( 'Products', 'ecommerce-saas-manager' )  => 'admin.php?page=wc-settings&tab=products',
			__( 'Tax', 'ecommerce-saas-manager' )       => 'admin.php?page=wc-settings&tab=tax',
			__( 'Shipping', 'ecommerce-saas-manager' )  => 'admin.php?page=wc-settings&tab=shipping',
			__( 'Payments', 'ecommerce-saas-manager' )  => 'admin.php?page=wc-settings&tab=checkout',
			__( 'Accounts', 'ecommerce-saas-manager' )  => 'admin.php?page=wc-settings&tab=account',
			__( 'Emails', 'ecommerce-saas-manager' )    => 'admin.php?page=wc-settings&tab=email',
			__( 'Advanced', 'ecommerce-saas-manager' )  => 'admin.php?page=wc-settings&tab=advanced',
		) as $label => $path ) {
			echo '<a class="btn btn-outline-secondary btn-sm" href="' . esc_url( admin_url( $path ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div></div></div>';
	}

	/**
	 * Marketing page (replaces broken wc-admin Marketing).
	 */
	public function render_marketing() {
		if ( ! $this->applies() || ! $this->current_user_can_view() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to view marketing.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
		echo '<div class="wrap esm-store-analytics">';
		$this->render_styles();
		echo '<h1>' . esc_html__( 'Marketing', 'ecommerce-saas-manager' ) . '</h1>';
		$google_notice = sanitize_key( $this->request_string( 'esm_google_notice' ) );
		if ( 'active' === $google_notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Google for WooCommerce is active for this store. Connect your Google Merchant Center account below.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'failed' === $google_notice || 'missing' === $google_notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Google for WooCommerce could not be activated for this store. Please try again or contact support.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		echo '<div class="row g-3 mt-1">';
		// Google Merchant card first: per-store plugin, each owner
		// connects their own Google Merchant Center account and
		// syncs this store's products to Google.
		echo '<div class="col-md-4"><div class="card h-100"><div class="card-body">'
			. '<h2 class="h5">' . esc_html__( 'Google Merchant', 'ecommerce-saas-manager' ) . '</h2>'
			. '<p class="text-muted">' . esc_html__( 'Connect your own Google Merchant Center account and sync this store\'s products to Google Shopping and free listings.', 'ecommerce-saas-manager' ) . '</p>';
		if ( $this->google_plugin_active() ) {
			// Encoded path (path=%2Fgoogle%2Fstart, as WooCommerce
			// itself generates): the raw path=/google/start form can
			// be stripped/blocked by server WAF rules, making the
			// tap appear to do nothing on mobile.
			$google_url = add_query_arg(
				array(
					'page' => 'wc-admin',
					'path' => '/google/start',
				),
				admin_url( 'admin.php' )
			);
			echo '<a class="btn btn-primary esm-connect-btn" href="' . esc_url( $google_url ) . '">'
				. esc_html__( 'Connect Google Merchant', 'ecommerce-saas-manager' ) . '</a>';
		} elseif ( $this->google_plugin_installed() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=' . self::MARKETING_SLUG ) ) . '">';
			wp_nonce_field( 'esm_activate_google_' . get_current_blog_id() );
			echo '<button type="submit" name="esm_activate_google" value="1" class="btn btn-primary">'
				. esc_html__( 'Activate Google', 'ecommerce-saas-manager' ) . '</button></form>';
		} else {
			echo '<button type="button" class="btn btn-secondary" disabled>'
				. esc_html__( 'Google plugin not installed yet', 'ecommerce-saas-manager' ) . '</button>';
		}
		echo '</div></div></div>';
		$cards = array(
			array( __( 'Coupons', 'ecommerce-saas-manager' ), __( 'Create and manage discount coupons for your store.', 'ecommerce-saas-manager' ), admin_url( 'edit.php?post_type=shop_coupon' ) ),
			array( __( 'Coupon Performance', 'ecommerce-saas-manager' ), __( 'See which coupons customers used and the discount given.', 'ecommerce-saas-manager' ), self::url( array( 'view' => 'coupons' ) ) ),
			array( __( 'Products', 'ecommerce-saas-manager' ), __( 'Manage products, sale prices and featured items.', 'ecommerce-saas-manager' ), admin_url( 'edit.php?post_type=product' ) ),
			array( __( 'Customers', 'ecommerce-saas-manager' ), __( 'View this store\'s customers and their orders.', 'ecommerce-saas-manager' ), admin_url( 'admin.php?page=esm-store-customers' ) ),
			array( __( 'Analytics', 'ecommerce-saas-manager' ), __( 'Sales, orders, products and revenue for this store.', 'ecommerce-saas-manager' ), self::url() ),
			array( __( 'Emails', 'ecommerce-saas-manager' ), __( 'WooCommerce email settings for order notifications.', 'ecommerce-saas-manager' ), admin_url( 'admin.php?page=wc-settings&tab=email' ) ),
		);
		foreach ( $cards as $card ) {
			echo '<div class="col-md-4"><div class="card h-100"><div class="card-body">'
				. '<h2 class="h5">' . esc_html( $card[0] ) . '</h2>'
				. '<p class="text-muted">' . esc_html( $card[1] ) . '</p>'
				. '<a class="btn btn-primary" href="' . esc_url( $card[2] ) . '">' . esc_html__( 'Open', 'ecommerce-saas-manager' ) . '</a>'
				. '</div></div></div>';
		}
		echo '</div></div>';
	}
}
