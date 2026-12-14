<?php
/**
 * Store WooCommerce > Customers page.
 *
 * WooCommerce's native Customers screen is a WooCommerce Admin
 * (React) page backed by wp_users / the WooCommerce customer lookup
 * table. MyEcommercey shoppers deliberately never become wp_users:
 * each store keeps its customers in that store's own
 * {prefix}saas_customers tables (Option A). The native screen
 * therefore cannot show them (and its wc-admin link was reported
 * not loading on stores), so on store subsites this page replaces
 * the native Customers submenu item and redirects the native
 * wc-admin customers URL here.
 *
 * Everything is bound to the current store: the repository is
 * constructed for get_current_blog_id() only, orders are read
 * through the per-store order map and ownership-verified, and no
 * wp_users data is queried or exposed.
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-store Customers admin page (WooCommerce > Customers).
 */
class StoreCustomersAdminPage {

	const PAGE_SLUG = 'esm-store-customers';

	/**
	 * Auth service.
	 *
	 * @var CustomerAuthService
	 */
	private $auth;

	/**
	 * WooCommerce bridge (order ownership checks).
	 *
	 * @var WooCommerceBridge
	 */
	private $bridge;

	/**
	 * Constructor.
	 *
	 * @param CustomerAuthService $auth Auth service.
	 * @param WooCommerceBridge   $bridge WooCommerce bridge.
	 */
	public function __construct( CustomerAuthService $auth, WooCommerceBridge $bridge ) {
		$this->auth   = $auth;
		$this->bridge = $bridge;
	}

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		// Replace the native Customers submenu item on stores.
		// Priority 1000 runs after WooCommerce has registered its
		// submenu and after the other store-admin menu cleanup.
		add_action( 'admin_menu', array( $this, 'replace_customers_menu' ), 1000 );
		// Old/native wc-admin customers links land here instead.
		add_action( 'admin_init', array( $this, 'redirect_native_customers_url' ), 1 );
		// Deactivate/reactivate actions.
		add_action( 'admin_init', array( $this, 'handle_actions' ), 20 );
	}

	/**
	 * Whether this page applies: a store subsite (never the main
	 * site) with WooCommerce active.
	 *
	 * @return bool
	 */
	private function applies() {
		return is_multisite()
			&& get_current_blog_id() > 1
			&& WooCommerceBridge::is_woocommerce_active();
	}

	/**
	 * Whether the current user may view/manage this store's
	 * customers. Store owners (administrator/shop manager on their
	 * own store) and super admins qualify; the check is against
	 * the current store only, so another store's owner gets
	 * nothing here.
	 *
	 * @return bool
	 */
	private function current_user_can_manage() {
		return is_user_logged_in()
			&& ( current_user_can( 'manage_woocommerce' )
				|| current_user_can( 'view_woocommerce_reports' )
				|| current_user_can( 'edit_shop_orders' ) );
	}

	/**
	 * Admin URL for this page on the current store.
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
	 * Swap WooCommerce's native Customers submenu item for this
	 * page, keeping its position (after Orders, before Coupons).
	 */
	public function replace_customers_menu() {
		if ( ! $this->applies() || ! $this->current_user_can_manage() ) {
			return;
		}

		global $submenu;

		if ( empty( $submenu['woocommerce'] ) || ! is_array( $submenu['woocommerce'] ) ) {
			return;
		}

		// Drop every native Customers entry. WooCommerce registers
		// it as the wc-admin React route; slug spellings vary by
		// version/encoding, so match on the route, not one string.
		foreach ( $submenu['woocommerce'] as $position => $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( $this->is_native_customers_slug( $slug ) ) {
				unset( $submenu['woocommerce'][ $position ] );
			}
		}

		add_submenu_page(
			'woocommerce',
			__( 'Customers', 'ecommerce-saas-manager' ),
			__( 'Customers', 'ecommerce-saas-manager' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);

		$this->move_menu_item_after_orders();
	}

	/**
	 * Whether a WooCommerce submenu slug is the native Customers
	 * (wc-admin) route.
	 *
	 * @param string $slug Submenu slug.
	 * @return bool
	 */
	private function is_native_customers_slug( $slug ) {
		$decoded = rawurldecode( (string) $slug );
		return false !== strpos( $decoded, 'wc-admin' )
			&& false !== strpos( $decoded, 'path=/customers' );
	}

	/**
	 * Reposition our submenu item directly after Orders (falling
	 * back to before Coupons) so the menu order stays familiar:
	 * Orders, Customers, Coupons.
	 */
	private function move_menu_item_after_orders() {
		global $submenu;

		if ( empty( $submenu['woocommerce'] ) || ! is_array( $submenu['woocommerce'] ) ) {
			return;
		}

		$ours = null;
		foreach ( $submenu['woocommerce'] as $position => $item ) {
			if ( isset( $item[2] ) && self::PAGE_SLUG === $item[2] ) {
				$ours = $item;
				unset( $submenu['woocommerce'][ $position ] );
				break;
			}
		}
		if ( null === $ours ) {
			return;
		}

		$items    = array_values( $submenu['woocommerce'] );
		$insert_at = count( $items );
		foreach ( $items as $index => $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( 'wc-orders' === $slug || 'edit.php?post_type=shop_order' === $slug ) {
				$insert_at = $index + 1;
				break;
			}
			if ( 'edit.php?post_type=shop_coupon' === $slug ) {
				$insert_at = $index;
				break;
			}
		}

		array_splice( $items, $insert_at, 0, array( $ours ) );
		$submenu['woocommerce'] = $items;
	}

	/**
	 * Redirect the native WooCommerce Admin customers URL
	 * (admin.php?page=wc-admin&path=/customers...) to this page on
	 * stores, so old links/bookmarks and any menu that still
	 * points there load a working Customers page.
	 */
	public function redirect_native_customers_url() {
		if ( ! $this->applies() || ! $this->current_user_can_manage() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$path = isset( $_GET['path'] ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'wc-admin' !== $page ) {
			return;
		}

		$path = '/' . ltrim( $path, '/' );
		if ( '/customers' !== $path && 0 !== strpos( $path, '/customers/' ) ) {
			return;
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Handle deactivate/reactivate POST actions.
	 */
	public function handle_actions() {
		if ( empty( $_POST['esm_store_customer_action'] ) ) {
			return;
		}
		if ( ! $this->applies() || ! $this->current_user_can_manage() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage customers.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}

		$action      = sanitize_key( wp_unslash( $_POST['esm_store_customer_action'] ) );
		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;

		if ( ! in_array( $action, array( 'deactivate', 'reactivate' ), true ) || $customer_id <= 0 ) {
			return;
		}

		check_admin_referer( 'esm_store_customer_status_' . get_current_blog_id() . '_' . $customer_id );

		$status = 'deactivate' === $action ? 'inactive' : 'active';
		$result = $this->auth->set_customer_status( get_current_blog_id(), $customer_id, $status );

		$back = array( 'customer_id' => $customer_id );
		$back['esm_notice'] = is_wp_error( $result ) ? 'error' : $status;

		wp_safe_redirect( self::url( $back ) );
		exit;
	}

	/**
	 * Render the list, or one customer's detail + orders.
	 */
	public function render() {
		if ( ! $this->applies() || ! $this->current_user_can_manage() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage customers.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}

		$blog_id = get_current_blog_id();

		echo '<div class="wrap esm-store-customers">';
		echo '<h1>' . esc_html__( 'Customers', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_notice();

		if ( ! CustomerTables::is_installed( $blog_id ) ) {
			echo '<p>' . esc_html__( 'No customer accounts yet. Customers appear here when shoppers create an account on this store.', 'ecommerce-saas-manager' ) . '</p>';
			echo '</div>';
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$customer_id = isset( $_GET['customer_id'] ) ? absint( $_GET['customer_id'] ) : 0;

		if ( $customer_id > 0 ) {
			$this->render_customer_detail( $blog_id, $customer_id );
		} else {
			$this->render_customers_list( $blog_id );
		}

		echo '</div>';
	}

	/**
	 * Success/error notice after a status action.
	 */
	private function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
		$notice = isset( $_GET['esm_notice'] ) ? sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) : '';
		$messages = array(
			'inactive' => __( 'Customer deactivated. Their sessions were revoked.', 'ecommerce-saas-manager' ),
			'active'   => __( 'Customer reactivated.', 'ecommerce-saas-manager' ),
			'error'    => __( 'The customer could not be updated.', 'ecommerce-saas-manager' ),
		);
		if ( isset( $messages[ $notice ] ) ) {
			echo '<div class="notice notice-' . esc_attr( 'error' === $notice ? 'error' : 'success' ) . ' is-dismissible"><p>'
				. esc_html( $messages[ $notice ] ) . '</p></div>';
		}
	}

	/**
	 * Searchable, paginated list of this store's customers.
	 *
	 * @param int $blog_id Current store ID.
	 */
	private function render_customers_list( $blog_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$search = isset( $_GET['esm_q'] ) ? sanitize_text_field( wp_unslash( $_GET['esm_q'] ) ) : '';
		$status = isset( $_GET['esm_status'] ) ? sanitize_key( wp_unslash( $_GET['esm_status'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$status   = in_array( $status, array( 'active', 'inactive' ), true ) ? $status : '';
		$per_page = 20;

		$args = array(
			'search' => $search,
			'status' => $status,
			'limit'  => $per_page,
			'offset' => ( $paged - 1 ) * $per_page,
		);

		$repository = $this->auth->repository( $blog_id );
		$total      = $repository->count_customers( $args );
		$customers  = $repository->list_customers( $args );

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE_SLUG ) . '">';
		echo '<input type="search" name="esm_q" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search email, name or phone', 'ecommerce-saas-manager' ) . '" style="min-width:260px">';
		echo '<select name="esm_status">';
		foreach ( array(
			''         => __( 'All statuses', 'ecommerce-saas-manager' ),
			'active'   => __( 'Active', 'ecommerce-saas-manager' ),
			'inactive' => __( 'Inactive', 'ecommerce-saas-manager' ),
		) as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				selected( $status, $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		submit_button( __( 'Search', 'ecommerce-saas-manager' ), 'secondary', 'submit', false );
		if ( '' !== $search || '' !== $status ) {
			echo '<a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Clear', 'ecommerce-saas-manager' ) . '</a>';
		}
		echo '</form>';

		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: number of customers. */
				__( '%s customer(s) on this store.', 'ecommerce-saas-manager' ),
				number_format_i18n( $total )
			)
		) . '</p>';

		echo '<div style="overflow-x:auto"><table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Customer', 'Phone', 'Status', 'Orders', 'Last Login', 'Registered', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( empty( $customers ) ) {
			echo '<tr><td colspan="7">' . esc_html(
				'' !== $search || '' !== $status
					? __( 'No customers match your search.', 'ecommerce-saas-manager' )
					: __( 'No customer accounts yet. Customers appear here when shoppers create an account on this store.', 'ecommerce-saas-manager' )
			) . '</td></tr>';
		}

		foreach ( $customers as $customer ) {
			$detail_url = self::url( array( 'customer_id' => (int) $customer->id ) );
			echo '<tr>';
			echo '<td><strong><a href="' . esc_url( $detail_url ) . '">' . esc_html( $this->customer_name( $customer ) ) . '</a></strong>'
				. '<br><span class="description">' . esc_html( $customer->email ) . '</span></td>';
			echo '<td>' . esc_html( $customer->phone ? $customer->phone : '—' ) . '</td>';
			echo '<td>' . esc_html( ucfirst( (string) $customer->status ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( isset( $customer->orders_count ) ? (int) $customer->orders_count : 0 ) ) . '</td>';
			echo '<td>' . esc_html( $this->date_label( $customer->last_login_at ) ) . '</td>';
			echo '<td>' . esc_html( $this->date_label( $customer->created_at ) ) . '</td>';
			echo '<td><a class="button button-secondary" href="' . esc_url( $detail_url ) . '">'
				. esc_html__( 'View Orders', 'ecommerce-saas-manager' ) . '</a></td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';

		$total_pages = (int) ceil( $total / $per_page );
		if ( $total_pages > 1 ) {
			echo '<p style="margin-top:12px">';
			for ( $page = 1; $page <= $total_pages; $page++ ) {
				$url = self::url(
					array(
						'esm_q'      => $search,
						'esm_status' => $status,
						'paged'      => $page,
					)
				);
				if ( $page === $paged ) {
					echo '<strong>' . esc_html( number_format_i18n( $page ) ) . '</strong> ';
				} else {
					echo '<a href="' . esc_url( $url ) . '">' . esc_html( number_format_i18n( $page ) ) . '</a> ';
				}
			}
			echo '</p>';
		}
	}

	/**
	 * One customer: profile, addresses and their orders on this
	 * store.
	 *
	 * @param int $blog_id Current store ID.
	 * @param int $customer_id Customer ID (this store's table).
	 */
	private function render_customer_detail( $blog_id, $customer_id ) {
		$repository = $this->auth->repository( $blog_id );
		$customer   = $repository->get_customer( $customer_id );

		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All Customers', 'ecommerce-saas-manager' ) . '</a></p>';

		if ( ! $customer ) {
			echo '<p>' . esc_html__( 'Customer not found on this store.', 'ecommerce-saas-manager' ) . '</p>';
			return;
		}

		echo '<h2>' . esc_html( $this->customer_name( $customer ) ) . '</h2>';

		echo '<table class="form-table" role="presentation"><tbody>';
		$rows = array(
			__( 'Email', 'ecommerce-saas-manager' )          => $customer->email,
			__( 'Phone', 'ecommerce-saas-manager' )          => $customer->phone ? $customer->phone : '—',
			__( 'Status', 'ecommerce-saas-manager' )         => ucfirst( (string) $customer->status ),
			__( 'Email Verified', 'ecommerce-saas-manager' ) => $customer->email_verified_at
				? sprintf(
					/* translators: %s: verification date. */
					__( 'Yes (%s)', 'ecommerce-saas-manager' ),
					$this->date_label( $customer->email_verified_at )
				)
				: __( 'No', 'ecommerce-saas-manager' ),
			__( 'Registered', 'ecommerce-saas-manager' )     => $this->date_label( $customer->created_at ),
			__( 'Last Login', 'ecommerce-saas-manager' )     => $this->date_label( $customer->last_login_at ),
		);
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';

		// Deactivate / reactivate.
		$action = 'active' === $customer->status ? 'deactivate' : 'reactivate';
		echo '<form method="post" action="' . esc_url( self::url() ) . '" style="margin:8px 0 20px">';
		wp_nonce_field( 'esm_store_customer_status_' . $blog_id . '_' . (int) $customer->id );
		echo '<input type="hidden" name="esm_store_customer_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="customer_id" value="' . esc_attr( (int) $customer->id ) . '">';
		submit_button(
			'deactivate' === $action
				? __( 'Deactivate Customer', 'ecommerce-saas-manager' )
				: __( 'Reactivate Customer', 'ecommerce-saas-manager' ),
			'secondary',
			'submit',
			false
		);
		echo '</form>';

		$this->render_addresses( $repository, (int) $customer->id );
		$this->render_orders( $blog_id, $repository, (int) $customer->id );
	}

	/**
	 * Saved billing/shipping addresses.
	 *
	 * @param CustomerRepository $repository Store repository.
	 * @param int                $customer_id Customer ID.
	 */
	private function render_addresses( $repository, $customer_id ) {
		$addresses = $repository->list_addresses( $customer_id );
		if ( empty( $addresses ) ) {
			return;
		}

		echo '<h2>' . esc_html__( 'Addresses', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<div style="overflow-x:auto"><table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Type', 'Name', 'Address', 'City', 'State', 'Postcode', 'Country', 'Phone' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $addresses as $address ) {
			$street = trim( $address->address_1 . ( $address->address_2 ? ', ' . $address->address_2 : '' ) );
			echo '<tr>';
			echo '<td>' . esc_html( ucfirst( (string) $address->type ) ) . ( ! empty( $address->is_default ) ? ' (' . esc_html__( 'default', 'ecommerce-saas-manager' ) . ')' : '' ) . '</td>';
			echo '<td>' . esc_html( trim( $address->first_name . ' ' . $address->last_name ) ) . '</td>';
			echo '<td>' . esc_html( $street ) . '</td>';
			echo '<td>' . esc_html( $address->city ) . '</td>';
			echo '<td>' . esc_html( $address->state ) . '</td>';
			echo '<td>' . esc_html( $address->postcode ) . '</td>';
			echo '<td>' . esc_html( $address->country ) . '</td>';
			echo '<td>' . esc_html( $address->phone ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * The customer's orders on this store, read through the
	 * per-store order map and ownership-verified before display.
	 *
	 * @param int                $blog_id Current store ID.
	 * @param CustomerRepository $repository Store repository.
	 * @param int                $customer_id Customer ID.
	 */
	private function render_orders( $blog_id, $repository, $customer_id ) {
		echo '<h2>' . esc_html__( 'Orders', 'ecommerce-saas-manager' ) . '</h2>';

		$order_ids = $repository->list_customer_order_ids( $customer_id, 100, 0 );
		$orders    = array();
		foreach ( $order_ids as $order_id ) {
			if ( ! $this->bridge->customer_owns_order( $blog_id, $customer_id, $order_id ) ) {
				continue;
			}
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
			if ( $order ) {
				$orders[] = $order;
			}
		}

		if ( empty( $orders ) ) {
			echo '<p>' . esc_html__( 'No orders yet on this store.', 'ecommerce-saas-manager' ) . '</p>';
			return;
		}

		$total_spent = 0.0;
		echo '<div style="overflow-x:auto"><table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Order', 'Date', 'Status', 'Items', 'Total', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $orders as $order ) {
			$status = method_exists( $order, 'get_status' ) ? (string) $order->get_status() : '';
			if ( ! in_array( $status, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
				$total_spent += (float) $order->get_total();
			}

			$date = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
			$items = 0;
			if ( method_exists( $order, 'get_item_count' ) ) {
				$items = (int) $order->get_item_count();
			} elseif ( method_exists( $order, 'get_items' ) ) {
				$items = count( $order->get_items() );
			}

			$edit_url = method_exists( $order, 'get_edit_order_url' ) ? $order->get_edit_order_url() : '';

			echo '<tr>';
			echo '<td><strong>#' . esc_html( method_exists( $order, 'get_order_number' ) ? $order->get_order_number() : $order->get_id() ) . '</strong></td>';
			echo '<td>' . esc_html( $date && method_exists( $date, 'date_i18n' ) ? $date->date_i18n( get_option( 'date_format' ) ) : '—' ) . '</td>';
			echo '<td>' . esc_html( function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $status ) : ucfirst( $status ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $items ) ) . '</td>';
			echo '<td>' . wp_kses_post( function_exists( 'wc_price' ) ? wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) : esc_html( $order->get_total() ) ) . '</td>';
			echo '<td>' . ( $edit_url
				? '<a class="button button-secondary" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'View Order', 'ecommerce-saas-manager' ) . '</a>'
				: '—' ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: total spent amount. */
				__( 'Total spent (excluding cancelled/refunded/failed): %s', 'ecommerce-saas-manager' ),
				function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( $total_spent ) ) : number_format_i18n( $total_spent, 2 )
			)
		) . '</p>';
	}

	/**
	 * Display name for a customer row.
	 *
	 * @param object $customer Customer row.
	 * @return string
	 */
	private function customer_name( $customer ) {
		$name = trim( (string) $customer->first_name . ' ' . (string) $customer->last_name );
		if ( '' === $name ) {
			$name = trim( (string) $customer->display_name );
		}
		return '' !== $name ? $name : (string) $customer->email;
	}

	/**
	 * Short date label for a MySQL datetime.
	 *
	 * @param string|null $datetime MySQL datetime.
	 * @return string
	 */
	private function date_label( $datetime ) {
		if ( ! $datetime ) {
			return '—';
		}
		$timestamp = strtotime( (string) $datetime );
		return $timestamp ? date_i18n( get_option( 'date_format' ), $timestamp ) : (string) $datetime;
	}
}
