<?php
/**
 * Payment repository: platform subscription payments and refunds.
 *
 * System A only (business owners paying the platform, spec 27).
 * Store customer payments (System B) are WooCommerce's and are never
 * written here. Raw card numbers/CVV are never stored.
 *
 * @package EcommerceSaasManager\Modules\Payments
 */

namespace EcommerceSaasManager\Modules\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payment repository.
 */
class PaymentRepository {

	/**
	 * Network table name for a suffix.
	 *
	 * @param string $suffix Table suffix without prefix.
	 * @return string
	 */
	private function table( $suffix ) {
		global $wpdb;
		return $wpdb->base_prefix . 'saas_' . $suffix;
	}

	/**
	 * Get one payment by ID.
	 *
	 * @param int $payment_id Payment ID.
	 * @return object|null
	 */
	public function get( $payment_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'payments' )} WHERE id = %d", absint( $payment_id ) )
		);

		return $row ? $row : null;
	}

	/**
	 * Find a payment by provider + reference (payment intent, invoice
	 * or charge ID, depending on the event that created it).
	 *
	 * @param string $provider Provider key.
	 * @param string $reference Provider reference.
	 * @return object|null
	 */
	public function find_by_reference( $provider, $reference ) {
		global $wpdb;

		if ( '' === (string) $reference ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'payments' )}
				WHERE provider = %s AND (provider_reference = %s OR transaction_id = %s OR provider_charge_id = %s OR provider_invoice_id = %s)
				ORDER BY id DESC LIMIT 1",
				sanitize_key( $provider ),
				sanitize_text_field( $reference ),
				sanitize_text_field( $reference ),
				sanitize_text_field( $reference ),
				sanitize_text_field( $reference )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * List payments with optional filters.
	 *
	 * @param array $args status, provider, owner_id, subscription_id, limit, offset.
	 * @return object[]
	 */
	public function list_payments( $args = array() ) {
		global $wpdb;

		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
		}
		if ( ! empty( $args['provider'] ) ) {
			$where[]  = 'provider = %s';
			$params[] = sanitize_key( $args['provider'] );
		}
		if ( ! empty( $args['owner_id'] ) ) {
			$where[]  = 'owner_id = %d';
			$params[] = absint( $args['owner_id'] );
		}
		if ( ! empty( $args['subscription_id'] ) ) {
			$where[]  = 'subscription_id = %d';
			$params[] = absint( $args['subscription_id'] );
		}

		$limit    = isset( $args['limit'] ) ? max( 1, min( 500, absint( $args['limit'] ) ) ) : 100;
		$offset   = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;
		$params[] = $limit;
		$params[] = $offset;

		$sql = "SELECT * FROM {$this->table( 'payments' )} WHERE " . implode( ' AND ', $where )
			. ' ORDER BY id DESC LIMIT %d OFFSET %d';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above, values prepared here.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Insert a payment.
	 *
	 * @param array $data Column => value.
	 * @return int|false
	 */
	public function insert( $data ) {
		global $wpdb;

		$data['created_at'] = current_time( 'mysql' );
		$data['updated_at'] = current_time( 'mysql' );

		$ok = $wpdb->insert( $this->table( 'payments' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a payment.
	 *
	 * @param int   $payment_id Payment ID.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public function update( $payment_id, $data ) {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql' );

		return false !== $wpdb->update( $this->table( 'payments' ), $data, array( 'id' => absint( $payment_id ) ) );
	}

	/**
	 * Get a refund by provider refund ID.
	 *
	 * @param string $provider Provider key.
	 * @param string $provider_refund_id Provider refund ID.
	 * @return object|null
	 */
	public function get_refund_by_provider_id( $provider, $provider_refund_id ) {
		global $wpdb;

		if ( '' === (string) $provider_refund_id ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'refunds' )} WHERE provider = %s AND provider_refund_id = %s ORDER BY id DESC LIMIT 1",
				sanitize_key( $provider ),
				sanitize_text_field( $provider_refund_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Insert a refund / credit-note record.
	 *
	 * @param array $data Column => value.
	 * @return int|false
	 */
	public function insert_refund( $data ) {
		global $wpdb;

		$data['created_at'] = current_time( 'mysql' );
		$data['updated_at'] = current_time( 'mysql' );

		$ok = $wpdb->insert( $this->table( 'refunds' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a refund record.
	 *
	 * @param int   $refund_id Refund ID.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public function update_refund( $refund_id, $data ) {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql' );

		return false !== $wpdb->update( $this->table( 'refunds' ), $data, array( 'id' => absint( $refund_id ) ) );
	}

	/**
	 * Refunds for a payment.
	 *
	 * @param int $payment_id Payment ID.
	 * @return object[]
	 */
	public function list_refunds_for_payment( $payment_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'refunds' )} WHERE payment_id = %d ORDER BY id DESC",
				absint( $payment_id )
			)
		);

		return is_array( $rows ) ? $rows : array();
	}
}
