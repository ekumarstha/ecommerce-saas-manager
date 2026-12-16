<?php
/**
 * Invoice repository: platform subscription invoices and items.
 *
 * @package EcommerceSaasManager\Modules\Invoices
 */

namespace EcommerceSaasManager\Modules\Invoices;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invoice repository.
 */
class InvoiceRepository {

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
	 * Get one invoice by ID.
	 *
	 * @param int $invoice_id Invoice ID.
	 * @return object|null
	 */
	public function get( $invoice_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'invoices' )} WHERE id = %d", absint( $invoice_id ) )
		);

		return $row ? $row : null;
	}

	/**
	 * Get one invoice by provider invoice ID.
	 *
	 * @param string $provider Provider key.
	 * @param string $provider_invoice_id Provider invoice ID.
	 * @return object|null
	 */
	public function get_by_provider_id( $provider, $provider_invoice_id ) {
		global $wpdb;

		if ( '' === (string) $provider_invoice_id ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'invoices' )} WHERE provider = %s AND provider_invoice_id = %s ORDER BY id DESC LIMIT 1",
				sanitize_key( $provider ),
				sanitize_text_field( $provider_invoice_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Latest unpaid/overdue invoice for a subscription, if any.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return object|null
	 */
	public function get_open_for_subscription( $subscription_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'invoices' )}
				WHERE subscription_id = %d AND status IN ('unpaid','overdue')
				ORDER BY id DESC LIMIT 1",
				absint( $subscription_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Latest invoice for a subscription, any status.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return object|null
	 */
	public function get_latest_for_subscription( $subscription_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'invoices' )}
				WHERE subscription_id = %d
				ORDER BY id DESC LIMIT 1",
				absint( $subscription_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * List invoices with optional filters.
	 *
	 * @param array $args status, owner_id, subscription_id, limit, offset.
	 * @return object[]
	 */
	public function list_invoices( $args = array() ) {
		global $wpdb;

		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( $args['status'] );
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

		$sql = "SELECT * FROM {$this->table( 'invoices' )} WHERE " . implode( ' AND ', $where )
			. ' ORDER BY id DESC LIMIT %d OFFSET %d';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above, values prepared here.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Insert an invoice. A placeholder number is used first, then the
	 * final sequential number is written from the row ID.
	 *
	 * @param array $data Column => value.
	 * @return int|false
	 */
	public function insert( $data ) {
		global $wpdb;

		$data['created_at'] = current_time( 'mysql' );
		$data['updated_at'] = current_time( 'mysql' );
		if ( empty( $data['invoice_number'] ) ) {
			$data['invoice_number'] = 'PENDING-' . wp_generate_uuid4();
		}

		$ok = $wpdb->insert( $this->table( 'invoices' ), $data );
		if ( ! $ok ) {
			return false;
		}

		$invoice_id = (int) $wpdb->insert_id;
		if ( 0 === strpos( (string) $data['invoice_number'], 'PENDING-' ) ) {
			$wpdb->update(
				$this->table( 'invoices' ),
				array( 'invoice_number' => sprintf( 'INV-%s-%06d', gmdate( 'Y' ), $invoice_id ) ),
				array( 'id' => $invoice_id )
			);
		}

		return $invoice_id;
	}

	/**
	 * Update an invoice.
	 *
	 * @param int   $invoice_id Invoice ID.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public function update( $invoice_id, $data ) {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql' );

		return false !== $wpdb->update( $this->table( 'invoices' ), $data, array( 'id' => absint( $invoice_id ) ) );
	}

	/**
	 * Replace invoice line items.
	 *
	 * @param int   $invoice_id Invoice ID.
	 * @param array $items Item rows.
	 * @return bool
	 */
	public function replace_items( $invoice_id, $items ) {
		global $wpdb;

		$invoice_id = absint( $invoice_id );
		$wpdb->delete( $this->table( 'invoice_items' ), array( 'invoice_id' => $invoice_id ), array( '%d' ) );

		foreach ( (array) $items as $item ) {
			$item['invoice_id'] = $invoice_id;
			$item['created_at'] = current_time( 'mysql' );
			if ( false === $wpdb->insert( $this->table( 'invoice_items' ), $item ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Invoice line items.
	 *
	 * @param int $invoice_id Invoice ID.
	 * @return object[]
	 */
	public function get_items( $invoice_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'invoice_items' )} WHERE invoice_id = %d ORDER BY id ASC",
				absint( $invoice_id )
			)
		);

		return is_array( $rows ) ? $rows : array();
	}
}
