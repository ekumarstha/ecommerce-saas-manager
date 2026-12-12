<?php
/**
 * Customer repository: all per-site customer database access.
 *
 * Every instance is bound to ONE site (blog ID) and only ever queries
 * that site's tables — tenant isolation is structural, not a filter
 * that can be forgotten. Prepared SQL everywhere; emails are stored
 * normalized (lowercase) so the per-site unique key is reliable.
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer repository (one site).
 */
class CustomerRepository {

	/**
	 * Site (blog) ID this repository is bound to.
	 *
	 * @var int
	 */
	private $blog_id;

	/**
	 * Constructor.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 */
	public function __construct( $blog_id = 0 ) {
		$blog_id       = absint( $blog_id );
		$this->blog_id = $blog_id > 0 ? $blog_id : get_current_blog_id();
	}

	/**
	 * Site ID this repository queries.
	 *
	 * @return int
	 */
	public function blog_id() {
		return $this->blog_id;
	}

	/**
	 * Full table name for a suffix on this site.
	 *
	 * @param string $suffix Table suffix.
	 * @return string
	 */
	public function table( $suffix ) {
		return CustomerTables::table_name( $suffix, $this->blog_id );
	}

	/**
	 * Whether this site's customer tables are installed.
	 *
	 * @return bool
	 */
	public function tables_installed() {
		return CustomerTables::is_installed( $this->blog_id );
	}

	// -----------------------------------------------------------------
	// Customers
	// -----------------------------------------------------------------

	/**
	 * One customer by ID.
	 *
	 * @param int $customer_id Customer ID.
	 * @return object|null
	 */
	public function get_customer( $customer_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'saas_customers' )} WHERE id = %d", absint( $customer_id ) )
		);

		return $row ? $row : null;
	}

	/**
	 * One customer by email (normalized before lookup).
	 *
	 * @param string $email Email address.
	 * @return object|null
	 */
	public function get_customer_by_email( $email ) {
		global $wpdb;

		$email = CustomerAuthService::normalize_email( $email );
		if ( '' === $email ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'saas_customers' )} WHERE email = %s", $email )
		);

		return $row ? $row : null;
	}

	/**
	 * Insert a customer.
	 *
	 * @param array $data Column => value (email normalized here).
	 * @return int|false New customer ID or false.
	 */
	public function insert_customer( $data ) {
		global $wpdb;

		if ( isset( $data['email'] ) ) {
			$data['email'] = CustomerAuthService::normalize_email( $data['email'] );
		}
		$data['created_at'] = current_time( 'mysql' );
		$data['updated_at'] = current_time( 'mysql' );

		$ok = $wpdb->insert( $this->table( 'saas_customers' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a customer.
	 *
	 * @param int   $customer_id Customer ID.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public function update_customer( $customer_id, $data ) {
		global $wpdb;

		if ( isset( $data['email'] ) ) {
			$data['email'] = CustomerAuthService::normalize_email( $data['email'] );
		}
		$data['updated_at'] = current_time( 'mysql' );

		return false !== $wpdb->update(
			$this->table( 'saas_customers' ),
			$data,
			array( 'id' => absint( $customer_id ) )
		);
	}

	/**
	 * Delete a customer and every dependent row on this site.
	 *
	 * Order-map rows are deleted too, so past orders become plain
	 * guest orders. The orders themselves are never deleted.
	 *
	 * @param int $customer_id Customer ID.
	 * @return bool
	 */
	public function delete_customer( $customer_id ) {
		global $wpdb;

		$customer_id = absint( $customer_id );
		if ( $customer_id <= 0 ) {
			return false;
		}

		foreach ( array(
			'saas_customer_meta',
			'saas_customer_addresses',
			'saas_customer_sessions',
			'saas_customer_tokens',
			'saas_customer_social_accounts',
			'saas_customer_order_map',
		) as $suffix ) {
			$wpdb->delete( $this->table( $suffix ), array( 'customer_id' => $customer_id ), array( '%d' ) );
		}

		return false !== $wpdb->delete(
			$this->table( 'saas_customers' ),
			array( 'id' => $customer_id ),
			array( '%d' )
		);
	}

	/**
	 * Count customers, optionally filtered.
	 *
	 * @param array $args {search, status}
	 * @return int
	 */
	public function count_customers( $args = array() ) {
		global $wpdb;

		if ( ! $this->tables_installed() ) {
			return 0;
		}

		list( $where, $params ) = $this->customer_where( $args );
		$sql = "SELECT COUNT(*) FROM {$this->table( 'saas_customers' )} c {$where}";

		return (int) $wpdb->get_var( $params ? $wpdb->prepare( $sql, $params ) : $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above when params exist.
	}

	/**
	 * List customers, newest first, with order counts.
	 *
	 * @param array $args {search, status, limit, offset}
	 * @return object[]
	 */
	public function list_customers( $args = array() ) {
		global $wpdb;

		if ( ! $this->tables_installed() ) {
			return array();
		}

		$limit  = isset( $args['limit'] ) ? max( 1, min( 200, absint( $args['limit'] ) ) ) : 50;
		$offset = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;

		list( $where, $params ) = $this->customer_where( $args );
		$params[] = $limit;
		$params[] = $offset;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.*, (SELECT COUNT(*) FROM {$this->table( 'saas_customer_order_map' )} m WHERE m.customer_id = c.id) AS orders_count
				FROM {$this->table( 'saas_customers' )} c {$where}
				ORDER BY c.id DESC LIMIT %d OFFSET %d",
				$params
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * WHERE clause + params for customer list/count filters.
	 *
	 * @param array $args {search, status}
	 * @return array {string $where, array $params}
	 */
	private function customer_where( $args ) {
		global $wpdb;

		$clauses = array();
		$params  = array();

		if ( ! empty( $args['status'] ) && in_array( $args['status'], array( 'active', 'inactive' ), true ) ) {
			$clauses[] = 'c.status = %s';
			$params[]  = $args['status'];
		}

		if ( ! empty( $args['search'] ) ) {
			$like      = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$clauses[] = '(c.email LIKE %s OR c.first_name LIKE %s OR c.last_name LIKE %s OR c.display_name LIKE %s OR c.phone LIKE %s)';
			$params    = array_merge( $params, array( $like, $like, $like, $like, $like ) );
		}

		$where = $clauses ? 'WHERE ' . implode( ' AND ', $clauses ) : '';

		return array( $where, $params );
	}

	// -----------------------------------------------------------------
	// Meta
	// -----------------------------------------------------------------

	/**
	 * One meta value (unserialized).
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $meta_key Meta key.
	 * @param mixed  $default Default when missing.
	 * @return mixed
	 */
	public function get_meta( $customer_id, $meta_key, $default = null ) {
		global $wpdb;

		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta_value FROM {$this->table( 'saas_customer_meta' )} WHERE customer_id = %d AND meta_key = %s ORDER BY id ASC LIMIT 1",
				absint( $customer_id ),
				sanitize_key( $meta_key )
			)
		);

		return null === $value ? $default : maybe_unserialize( $value );
	}

	/**
	 * Set one meta value (insert or update the single row).
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $meta_key Meta key.
	 * @param mixed  $meta_value Value (serialized when needed).
	 * @return bool
	 */
	public function update_meta( $customer_id, $meta_key, $meta_value ) {
		global $wpdb;

		$customer_id = absint( $customer_id );
		$meta_key    = sanitize_key( $meta_key );
		$serialized  = maybe_serialize( $meta_value );

		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$this->table( 'saas_customer_meta' )} WHERE customer_id = %d AND meta_key = %s ORDER BY id ASC LIMIT 1",
				$customer_id,
				$meta_key
			)
		);

		if ( $existing_id ) {
			return false !== $wpdb->update(
				$this->table( 'saas_customer_meta' ),
				array( 'meta_value' => $serialized ),
				array( 'id' => (int) $existing_id )
			);
		}

		return false !== $wpdb->insert(
			$this->table( 'saas_customer_meta' ),
			array(
				'customer_id' => $customer_id,
				'meta_key'    => $meta_key,
				'meta_value'  => $serialized,
			)
		);
	}

	/**
	 * Delete one meta key for a customer.
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $meta_key Meta key.
	 * @return bool
	 */
	public function delete_meta( $customer_id, $meta_key ) {
		global $wpdb;

		return false !== $wpdb->delete(
			$this->table( 'saas_customer_meta' ),
			array(
				'customer_id' => absint( $customer_id ),
				'meta_key'    => sanitize_key( $meta_key ),
			),
			array( '%d', '%s' )
		);
	}

	// -----------------------------------------------------------------
	// Addresses
	// -----------------------------------------------------------------

	/**
	 * Addresses for a customer, defaults first.
	 *
	 * @param int         $customer_id Customer ID.
	 * @param string|null $type billing|shipping|null (all).
	 * @return object[]
	 */
	public function list_addresses( $customer_id, $type = null ) {
		global $wpdb;

		if ( null !== $type && in_array( $type, array( 'billing', 'shipping' ), true ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->table( 'saas_customer_addresses' )} WHERE customer_id = %d AND type = %s ORDER BY is_default DESC, id ASC",
					absint( $customer_id ),
					$type
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->table( 'saas_customer_addresses' )} WHERE customer_id = %d ORDER BY type ASC, is_default DESC, id ASC",
					absint( $customer_id )
				)
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One address, only when it belongs to the customer.
	 *
	 * @param int $customer_id Customer ID.
	 * @param int $address_id Address ID.
	 * @return object|null
	 */
	public function get_address( $customer_id, $address_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'saas_customer_addresses' )} WHERE id = %d AND customer_id = %d",
				absint( $address_id ),
				absint( $customer_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Default address of a type (or the first of that type).
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $type billing|shipping.
	 * @return object|null
	 */
	public function get_default_address( $customer_id, $type ) {
		$addresses = $this->list_addresses( $customer_id, $type );
		return $addresses ? $addresses[0] : null;
	}

	/**
	 * Insert an address. When marked default, other defaults of the
	 * same type are cleared first.
	 *
	 * @param array $data Column => value (customer_id required).
	 * @return int|false
	 */
	public function insert_address( $data ) {
		global $wpdb;

		$data['created_at'] = current_time( 'mysql' );
		$data['updated_at'] = current_time( 'mysql' );

		if ( ! empty( $data['is_default'] ) ) {
			$this->clear_default_addresses( $data['customer_id'], $data['type'] );
		}

		$ok = $wpdb->insert( $this->table( 'saas_customer_addresses' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update an address owned by the customer.
	 *
	 * @param int   $customer_id Customer ID.
	 * @param int   $address_id Address ID.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public function update_address( $customer_id, $address_id, $data ) {
		global $wpdb;

		$existing = $this->get_address( $customer_id, $address_id );
		if ( ! $existing ) {
			return false;
		}

		unset( $data['customer_id'] );
		$data['updated_at'] = current_time( 'mysql' );

		if ( ! empty( $data['is_default'] ) ) {
			$type = isset( $data['type'] ) ? $data['type'] : $existing->type;
			$this->clear_default_addresses( $customer_id, $type, $address_id );
		}

		return false !== $wpdb->update(
			$this->table( 'saas_customer_addresses' ),
			$data,
			array(
				'id'          => absint( $address_id ),
				'customer_id' => absint( $customer_id ),
			)
		);
	}

	/**
	 * Delete an address owned by the customer.
	 *
	 * @param int $customer_id Customer ID.
	 * @param int $address_id Address ID.
	 * @return bool
	 */
	public function delete_address( $customer_id, $address_id ) {
		global $wpdb;

		return false !== $wpdb->delete(
			$this->table( 'saas_customer_addresses' ),
			array(
				'id'          => absint( $address_id ),
				'customer_id' => absint( $customer_id ),
			),
			array( '%d', '%d' )
		);
	}

	/**
	 * Clear the default flag for a customer's addresses of one type.
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $type billing|shipping.
	 * @param int    $except_id Address ID to leave untouched.
	 */
	private function clear_default_addresses( $customer_id, $type, $except_id = 0 ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table( 'saas_customer_addresses' )} SET is_default = 0 WHERE customer_id = %d AND type = %s AND id != %d",
				absint( $customer_id ),
				in_array( $type, array( 'billing', 'shipping' ), true ) ? $type : 'billing',
				absint( $except_id )
			)
		);
	}

	// -----------------------------------------------------------------
	// Sessions
	// -----------------------------------------------------------------

	/**
	 * Insert a session row (token stored hashed only).
	 *
	 * @param array $data Column => value.
	 * @return int|false
	 */
	public function insert_session( $data ) {
		global $wpdb;

		$data['created_at']     = current_time( 'mysql' );
		$data['last_active_at'] = current_time( 'mysql' );

		$ok = $wpdb->insert( $this->table( 'saas_customer_sessions' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Session row by token hash.
	 *
	 * @param string $token_hash SHA-256 hex of the plain token.
	 * @return object|null
	 */
	public function get_session_by_token_hash( $token_hash ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'saas_customer_sessions' )} WHERE token_hash = %s",
				sanitize_text_field( (string) $token_hash )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Touch a session's last-active time.
	 *
	 * @param int $session_id Session ID.
	 * @return bool
	 */
	public function touch_session( $session_id ) {
		global $wpdb;

		return false !== $wpdb->update(
			$this->table( 'saas_customer_sessions' ),
			array( 'last_active_at' => current_time( 'mysql' ) ),
			array( 'id' => absint( $session_id ) )
		);
	}

	/**
	 * Delete one session by token hash.
	 *
	 * @param string $token_hash Token hash.
	 * @return bool
	 */
	public function delete_session_by_token_hash( $token_hash ) {
		global $wpdb;

		return false !== $wpdb->delete(
			$this->table( 'saas_customer_sessions' ),
			array( 'token_hash' => sanitize_text_field( (string) $token_hash ) ),
			array( '%s' )
		);
	}

	/**
	 * Delete every session for a customer (password reset/change,
	 * deactivation, account deletion). Optionally keep one session.
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $except_token_hash Token hash to keep ('' = none).
	 * @return bool
	 */
	public function delete_customer_sessions( $customer_id, $except_token_hash = '' ) {
		global $wpdb;

		if ( '' !== $except_token_hash ) {
			return false !== $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$this->table( 'saas_customer_sessions' )} WHERE customer_id = %d AND token_hash != %s",
					absint( $customer_id ),
					sanitize_text_field( $except_token_hash )
				)
			);
		}

		return false !== $wpdb->delete(
			$this->table( 'saas_customer_sessions' ),
			array( 'customer_id' => absint( $customer_id ) ),
			array( '%d' )
		);
	}

	/**
	 * Delete expired sessions for this site.
	 *
	 * @return int Rows deleted.
	 */
	public function delete_expired_sessions() {
		global $wpdb;

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->table( 'saas_customer_sessions' )} WHERE expires_at < %s",
				current_time( 'mysql' )
			)
		);

		return false === $deleted ? 0 : (int) $deleted;
	}

	// -----------------------------------------------------------------
	// Tokens (email verification / password reset)
	// -----------------------------------------------------------------

	/**
	 * Insert a single-use token row (token stored hashed only).
	 *
	 * @param array $data Column => value.
	 * @return int|false
	 */
	public function insert_token( $data ) {
		global $wpdb;

		$data['created_at'] = current_time( 'mysql' );

		$ok = $wpdb->insert( $this->table( 'saas_customer_tokens' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Token row by hash + purpose.
	 *
	 * @param string $token_hash Token hash.
	 * @param string $purpose verify_email|reset_password.
	 * @return object|null
	 */
	public function get_token_by_hash( $token_hash, $purpose ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'saas_customer_tokens' )} WHERE token_hash = %s AND purpose = %s",
				sanitize_text_field( (string) $token_hash ),
				sanitize_key( $purpose )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Mark a token used (single-use enforcement).
	 *
	 * @param int $token_id Token ID.
	 * @return bool
	 */
	public function mark_token_used( $token_id ) {
		global $wpdb;

		return false !== $wpdb->update(
			$this->table( 'saas_customer_tokens' ),
			array( 'used_at' => current_time( 'mysql' ) ),
			array( 'id' => absint( $token_id ) )
		);
	}

	/**
	 * Delete all tokens of one purpose for a customer (a fresh token
	 * invalidates older ones).
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $purpose Token purpose.
	 * @return bool
	 */
	public function delete_tokens_for( $customer_id, $purpose ) {
		global $wpdb;

		return false !== $wpdb->delete(
			$this->table( 'saas_customer_tokens' ),
			array(
				'customer_id' => absint( $customer_id ),
				'purpose'     => sanitize_key( $purpose ),
			),
			array( '%d', '%s' )
		);
	}

	// -----------------------------------------------------------------
	// Social accounts
	// -----------------------------------------------------------------

	/**
	 * Social account by provider + provider user ID.
	 *
	 * @param string $provider google|apple|facebook|microsoft.
	 * @param string $provider_user_id Provider-side user ID.
	 * @return object|null
	 */
	public function get_social_account( $provider, $provider_user_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'saas_customer_social_accounts' )} WHERE provider = %s AND provider_user_id = %s",
				sanitize_key( $provider ),
				sanitize_text_field( (string) $provider_user_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Social accounts linked to a customer.
	 *
	 * @param int $customer_id Customer ID.
	 * @return object[]
	 */
	public function list_social_accounts( $customer_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'saas_customer_social_accounts' )} WHERE customer_id = %d ORDER BY id ASC",
				absint( $customer_id )
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Insert a social account link.
	 *
	 * @param array $data Column => value.
	 * @return int|false
	 */
	public function insert_social_account( $data ) {
		global $wpdb;

		$data['created_at'] = current_time( 'mysql' );
		$data['updated_at'] = current_time( 'mysql' );

		$ok = $wpdb->insert( $this->table( 'saas_customer_social_accounts' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Remove a social account link owned by the customer.
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $provider Provider key.
	 * @return bool
	 */
	public function delete_social_account( $customer_id, $provider ) {
		global $wpdb;

		return false !== $wpdb->delete(
			$this->table( 'saas_customer_social_accounts' ),
			array(
				'customer_id' => absint( $customer_id ),
				'provider'    => sanitize_key( $provider ),
			),
			array( '%d', '%s' )
		);
	}

	// -----------------------------------------------------------------
	// Order map (WooCommerce bridge)
	// -----------------------------------------------------------------

	/**
	 * Link an order to a customer. Idempotent: an order maps to at
	 * most one customer (unique key), re-linking returns the existing
	 * mapping without error.
	 *
	 * @param int $customer_id Customer ID.
	 * @param int $order_id WooCommerce order ID.
	 * @return bool
	 */
	public function map_order( $customer_id, $order_id ) {
		global $wpdb;

		$customer_id = absint( $customer_id );
		$order_id    = absint( $order_id );
		if ( $customer_id <= 0 || $order_id <= 0 ) {
			return false;
		}

		$existing = $this->get_order_customer_id( $order_id );
		if ( $existing > 0 ) {
			return $existing === $customer_id;
		}

		return false !== $wpdb->insert(
			$this->table( 'saas_customer_order_map' ),
			array(
				'customer_id' => $customer_id,
				'order_id'    => $order_id,
				'created_at'  => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Customer ID an order belongs to (0 = guest/unmapped).
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return int
	 */
	public function get_order_customer_id( $order_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT customer_id FROM {$this->table( 'saas_customer_order_map' )} WHERE order_id = %d",
				absint( $order_id )
			)
		);
	}

	/**
	 * Order IDs for a customer, newest mapping first.
	 *
	 * @param int $customer_id Customer ID.
	 * @param int $limit Max rows.
	 * @param int $offset Offset.
	 * @return int[]
	 */
	public function list_customer_order_ids( $customer_id, $limit = 20, $offset = 0 ) {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT order_id FROM {$this->table( 'saas_customer_order_map' )} WHERE customer_id = %d ORDER BY id DESC LIMIT %d OFFSET %d",
				absint( $customer_id ),
				max( 1, min( 200, absint( $limit ) ) ),
				absint( $offset )
			)
		);

		return is_array( $ids ) ? array_map( 'absint', $ids ) : array();
	}

	/**
	 * How many orders a customer has on this site.
	 *
	 * @param int $customer_id Customer ID.
	 * @return int
	 */
	public function count_customer_orders( $customer_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table( 'saas_customer_order_map' )} WHERE customer_id = %d",
				absint( $customer_id )
			)
		);
	}
}
