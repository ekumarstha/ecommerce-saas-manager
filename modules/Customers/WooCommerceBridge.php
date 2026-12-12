<?php
/**
 * WooCommerce bridge for independent customer accounts (Option A).
 *
 * Customers exist only in the per-site custom tables. WooCommerce
 * orders stay guest orders (order customer ID 0 — a custom customer
 * ID is NEVER written where a WordPress user ID belongs) and are
 * linked to the custom customer through:
 *   - the saas_customer_order_map table (source of truth), and
 *   - order meta `_saas_customer_id` (HPOS-compatible querying).
 *
 * Everything is guarded so the plugin never fatals on sites without
 * WooCommerce. Order reads use WooCommerce CRUD (wc_get_orders /
 * wc_get_order), which is HPOS-compatible; ownership is always
 * verified before an order is exposed.
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

use EcommerceSaasManager\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce bridge.
 */
class WooCommerceBridge {

	/**
	 * Order meta key holding the custom customer ID.
	 */
	const ORDER_META_KEY = '_saas_customer_id';

	/**
	 * Auth service.
	 *
	 * @var CustomerAuthService
	 */
	private $auth;

	/**
	 * Logger (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Per-request checkout address cache.
	 *
	 * @var array|null
	 */
	private $checkout_addresses = null;

	/**
	 * Constructor.
	 *
	 * @param CustomerAuthService $auth Auth service.
	 * @param Logger|null         $logger Logger service.
	 */
	public function __construct( CustomerAuthService $auth, $logger = null ) {
		$this->auth   = $auth;
		$this->logger = $logger;
	}

	/**
	 * Whether WooCommerce is active on the current site.
	 *
	 * @return bool
	 */
	public static function is_woocommerce_active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' );
	}

	/**
	 * Register WooCommerce + platform hooks.
	 *
	 * Hooks are registered unconditionally; each handler re-checks
	 * WooCommerce/customer state so sites without WooCommerce or
	 * without customer tables are untouched.
	 */
	public function register_hooks() {
		// Classic checkout.
		add_action( 'woocommerce_checkout_create_order', array( $this, 'link_checkout_order' ), 10, 2 );
		// Checkout Blocks / Store API.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'link_store_api_order' ), 10, 2 );
		// Saved-address prefill at checkout.
		add_filter( 'woocommerce_checkout_get_value', array( $this, 'checkout_address_value' ), 10, 2 );
		// Header account icon (saas/account-icon block) customer state.
		add_filter( 'saas_blocks_current_customer', array( $this, 'current_customer_for_blocks' ) );
		// Privacy cleanup when an account is deleted.
		add_action( 'ecommerce_saas_manager_customer_deleted', array( $this, 'on_customer_deleted' ), 10, 3 );
	}

	/**
	 * Signed-in SaaS customer for the blocks header account icon.
	 *
	 * Returns a small public shape (name/email) or null for guests.
	 * Never throws: header rendering must not fatal on any site.
	 *
	 * @param mixed $value Incoming filter value (ignored).
	 * @return array|null
	 */
	public function current_customer_for_blocks( $value = null ) {
		unset( $value );
		try {
			if ( is_main_site() ) {
				return null;
			}
			$customer = $this->auth->current_customer( get_current_blog_id() );
			if ( ! $customer ) {
				return null;
			}
			$formatted = $this->auth->format_customer( $customer );
			$name      = trim( (string) ( $formatted['display_name'] ?? '' ) );
			if ( '' === $name ) {
				$name = trim( (string) ( $formatted['first_name'] ?? '' ) . ' ' . (string) ( $formatted['last_name'] ?? '' ) );
			}
			return array(
				'name'  => $name,
				'email' => (string) ( $formatted['email'] ?? '' ),
			);
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Classic checkout: link the new order to the signed-in customer.
	 *
	 * @param object $order WC_Order being created.
	 * @param array  $data Checkout data (unused).
	 */
	public function link_checkout_order( $order, $data = array() ) {
		unset( $data );
		$this->link_current_customer_order( $order );
	}

	/**
	 * Store API checkout: link the order to the signed-in customer.
	 *
	 * @param object $order WC_Order being updated.
	 * @param object $request Store API request (unused).
	 */
	public function link_store_api_order( $order, $request = null ) {
		unset( $request );
		$this->link_current_customer_order( $order );
	}

	/**
	 * Link an order to the currently signed-in customer, if any.
	 *
	 * @param object $order WC_Order.
	 */
	private function link_current_customer_order( $order ) {
		if ( ! self::is_woocommerce_active() || ! is_object( $order ) || ! method_exists( $order, 'get_id' ) ) {
			return;
		}

		$blog_id  = get_current_blog_id();
		$customer = $this->auth->current_customer( $blog_id );
		if ( ! $customer ) {
			return; // Guest checkout: order stays unmapped.
		}

		$this->link_order( $blog_id, (int) $customer->id, $order );
	}

	/**
	 * Link an order to a custom customer (map row + order meta).
	 *
	 * Idempotent. The first mapping wins: an order already mapped to
	 * a different customer is never reassigned. The WooCommerce
	 * order's customer ID (WordPress user) is deliberately untouched.
	 *
	 * @param int        $blog_id Site ID.
	 * @param int        $customer_id Custom customer ID.
	 * @param object|int $order WC_Order or order ID.
	 * @return bool True when the order is linked to this customer.
	 */
	public function link_order( $blog_id, $customer_id, $order ) {
		if ( ! CustomerTables::is_installed( $blog_id ) ) {
			return false;
		}

		$order_id = is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : absint( $order );
		if ( $order_id <= 0 || absint( $customer_id ) <= 0 ) {
			return false;
		}

		$repository = $this->auth->repository( $blog_id );
		if ( ! $repository->map_order( $customer_id, $order_id ) ) {
			return false;
		}

		if ( self::is_woocommerce_active() ) {
			$wc_order = is_object( $order ) ? $order : wc_get_order( $order_id );
			if ( $wc_order && method_exists( $wc_order, 'update_meta_data' ) ) {
				$wc_order->update_meta_data( self::ORDER_META_KEY, (int) $customer_id );
				$wc_order->save();
			}
		}

		if ( $this->logger ) {
			$this->logger->info(
				'customer.order_linked',
				'Order linked to custom customer.',
				array(
					'customer_id' => (int) $customer_id,
					'order_id'    => $order_id,
				),
				absint( $blog_id )
			);
		}

		return true;
	}

	/**
	 * Whether an order belongs to a custom customer.
	 *
	 * Checks the order map first (source of truth), then order meta.
	 *
	 * @param int $blog_id Site ID.
	 * @param int $customer_id Custom customer ID.
	 * @param int $order_id WooCommerce order ID.
	 * @return bool
	 */
	public function customer_owns_order( $blog_id, $customer_id, $order_id ) {
		if ( ! CustomerTables::is_installed( $blog_id ) ) {
			return false;
		}

		$mapped = $this->auth->repository( $blog_id )->get_order_customer_id( $order_id );
		if ( $mapped > 0 ) {
			return $mapped === absint( $customer_id );
		}

		if ( self::is_woocommerce_active() && absint( $blog_id ) === get_current_blog_id() ) {
			$order = wc_get_order( absint( $order_id ) );
			if ( $order && method_exists( $order, 'get_meta' ) ) {
				return (int) $order->get_meta( self::ORDER_META_KEY ) === absint( $customer_id );
			}
		}

		return false;
	}

	/**
	 * Order history for a customer (current site, WooCommerce CRUD).
	 *
	 * Primary query is wc_get_orders() with a meta query on
	 * _saas_customer_id (HPOS-compatible). If that returns nothing
	 * but the order map has rows (e.g. meta not yet synced), orders
	 * are loaded by ID through wc_get_order(). Every returned order
	 * is ownership-verified.
	 *
	 * @param int $blog_id Site ID (must be the current site for Woo reads).
	 * @param int $customer_id Custom customer ID.
	 * @param int $limit Max orders.
	 * @param int $offset Offset.
	 * @return object[] WC_Order objects, newest first.
	 */
	public function get_customer_orders( $blog_id, $customer_id, $limit = 20, $offset = 0 ) {
		if ( ! self::is_woocommerce_active() || absint( $blog_id ) !== get_current_blog_id() ) {
			return array();
		}
		if ( ! CustomerSettings::is_enabled( 'order_history', $blog_id ) ) {
			return array();
		}

		$limit  = max( 1, min( 100, absint( $limit ) ) );
		$offset = absint( $offset );

		$orders = wc_get_orders(
			array(
				'limit'      => $limit,
				'offset'     => $offset,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'status'     => 'any',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- indexed order meta, HPOS table.
					array(
						'key'     => self::ORDER_META_KEY,
						'value'   => (string) absint( $customer_id ),
						'compare' => '=',
					),
				),
			)
		);
		$orders = is_array( $orders ) ? $orders : array();

		if ( empty( $orders ) && CustomerTables::is_installed( $blog_id ) ) {
			$ids = $this->auth->repository( $blog_id )->list_customer_order_ids( $customer_id, $limit, $offset );
			foreach ( $ids as $order_id ) {
				$order = wc_get_order( $order_id );
				if ( $order ) {
					$orders[] = $order;
				}
			}
		}

		// Ownership verification on every order before exposure.
		$verified = array();
		foreach ( $orders as $order ) {
			if ( is_object( $order ) && method_exists( $order, 'get_id' )
				&& $this->customer_owns_order( $blog_id, $customer_id, $order->get_id() )
			) {
				$verified[] = $order;
			}
		}

		return $verified;
	}

	/**
	 * Public order shape for customer APIs (no internal meta, no
	 * payment details beyond the method title).
	 *
	 * @param object $order WC_Order.
	 * @return array
	 */
	public function format_order( $order ) {
		$items = array();
		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( $order->get_items() as $item ) {
				$items[] = array(
					'name'     => method_exists( $item, 'get_name' ) ? $item->get_name() : '',
					'quantity' => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0,
					'total'    => method_exists( $item, 'get_total' ) ? (string) $item->get_total() : '0',
				);
			}
		}

		$date_created = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;

		return array(
			'id'                   => (int) $order->get_id(),
			'number'               => method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order->get_id(),
			'status'               => method_exists( $order, 'get_status' ) ? $order->get_status() : '',
			'status_label'         => function_exists( 'wc_get_order_status_name' ) && method_exists( $order, 'get_status' )
				? wc_get_order_status_name( $order->get_status() )
				: '',
			'total'                => method_exists( $order, 'get_total' ) ? (string) $order->get_total() : '0',
			'currency'             => method_exists( $order, 'get_currency' ) ? $order->get_currency() : '',
			'date_created'         => $date_created && method_exists( $date_created, 'date' ) ? $date_created->date( 'c' ) : null,
			'payment_method_title' => method_exists( $order, 'get_payment_method_title' ) ? $order->get_payment_method_title() : '',
			'items'                => $items,
		);
	}

	/**
	 * Prefill checkout fields from the customer's default saved
	 * addresses. Existing values (typed input, session) always win.
	 *
	 * @param mixed  $value Current field value.
	 * @param string $input Checkout field key, e.g. billing_first_name.
	 * @return mixed
	 */
	public function checkout_address_value( $value, $input ) {
		if ( '' !== (string) $value || ! self::is_woocommerce_active() ) {
			return $value;
		}

		$blog_id = get_current_blog_id();
		if ( ! CustomerSettings::is_enabled( 'saved_addresses', $blog_id ) ) {
			return $value;
		}

		if ( null === $this->checkout_addresses ) {
			$this->checkout_addresses = array();
			$customer                 = $this->auth->current_customer( $blog_id );
			if ( $customer ) {
				$repository = $this->auth->repository( $blog_id );
				foreach ( array( 'billing', 'shipping' ) as $type ) {
					$address = $repository->get_default_address( $customer->id, $type );
					if ( $address ) {
						foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone', 'email' ) as $field ) {
							$this->checkout_addresses[ $type . '_' . $field ] = $address->$field;
						}
					}
				}
				// Billing email/phone fall back to the account profile.
				if ( empty( $this->checkout_addresses['billing_email'] ) ) {
					$this->checkout_addresses['billing_email'] = $customer->email;
				}
				if ( empty( $this->checkout_addresses['billing_phone'] ) && '' !== $customer->phone ) {
					$this->checkout_addresses['billing_phone'] = $customer->phone;
				}
			}
		}

		return isset( $this->checkout_addresses[ $input ] ) ? $this->checkout_addresses[ $input ] : $value;
	}

	/**
	 * Privacy cleanup after account deletion: remove the customer
	 * meta from the customer's past orders (orders stay as guest
	 * orders for the store's records).
	 *
	 * @param int   $blog_id Site ID.
	 * @param int   $customer_id Deleted customer ID.
	 * @param int[] $order_ids Previously mapped order IDs.
	 */
	public function on_customer_deleted( $blog_id, $customer_id, $order_ids ) {
		unset( $customer_id );

		if ( ! is_array( $order_ids ) || empty( $order_ids ) ) {
			return;
		}

		$switched = false;
		if ( absint( $blog_id ) !== get_current_blog_id() && is_multisite() ) {
			switch_to_blog( absint( $blog_id ) );
			$switched = true;
		}

		if ( self::is_woocommerce_active() ) {
			foreach ( $order_ids as $order_id ) {
				$order = wc_get_order( absint( $order_id ) );
				if ( $order && method_exists( $order, 'delete_meta_data' ) ) {
					$order->delete_meta_data( self::ORDER_META_KEY );
					$order->save();
				}
			}
		}

		if ( $switched ) {
			restore_current_blog();
		}
	}
}
