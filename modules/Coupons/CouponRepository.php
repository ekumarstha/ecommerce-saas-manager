<?php
/**
 * Coupon repository: platform subscription coupons and usage.
 *
 * These coupons are for SaaS subscription billing only and are kept
 * completely separate from WooCommerce store coupons (spec 32).
 *
 * @package EcommerceSaasManager\Modules\Coupons
 */

namespace EcommerceSaasManager\Modules\Coupons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coupon repository.
 */
class CouponRepository {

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
	 * Get one coupon by ID.
	 *
	 * @param int $coupon_id Coupon ID.
	 * @return object|null
	 */
	public function get( $coupon_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'coupons' )} WHERE id = %d", absint( $coupon_id ) )
		);

		return $row ? $row : null;
	}

	/**
	 * Get one coupon by code (case-insensitive storage is uppercase).
	 *
	 * @param string $code Coupon code.
	 * @return object|null
	 */
	public function get_by_code( $code ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'coupons' )} WHERE code = %s",
				strtoupper( sanitize_text_field( (string) $code ) )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * List coupons, newest first.
	 *
	 * @param bool|null $active_only True = active only, false = inactive only, null = all.
	 * @return object[]
	 */
	public function list_coupons( $active_only = null ) {
		global $wpdb;

		if ( null === $active_only ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed table name only.
			$rows = $wpdb->get_results( "SELECT * FROM {$this->table( 'coupons' )} ORDER BY id DESC LIMIT 500" );
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->table( 'coupons' )} WHERE is_active = %d ORDER BY id DESC LIMIT 500",
					$active_only ? 1 : 0
				)
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Insert a coupon.
	 *
	 * @param array $data Column => value.
	 * @return int|false
	 */
	public function insert( $data ) {
		global $wpdb;

		$data['created_at'] = current_time( 'mysql' );
		$data['updated_at'] = current_time( 'mysql' );

		$ok = $wpdb->insert( $this->table( 'coupons' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a coupon.
	 *
	 * @param int   $coupon_id Coupon ID.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public function update( $coupon_id, $data ) {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql' );

		return false !== $wpdb->update( $this->table( 'coupons' ), $data, array( 'id' => absint( $coupon_id ) ) );
	}

	/**
	 * Delete a coupon. Usage rows are kept for audit history.
	 *
	 * @param int $coupon_id Coupon ID.
	 * @return bool
	 */
	public function delete( $coupon_id ) {
		global $wpdb;

		return false !== $wpdb->delete( $this->table( 'coupons' ), array( 'id' => absint( $coupon_id ) ), array( '%d' ) );
	}

	/**
	 * How many times an owner has redeemed a coupon.
	 *
	 * @param int $coupon_id Coupon ID.
	 * @param int $owner_id Owner user ID.
	 * @return int
	 */
	public function count_usage_for_owner( $coupon_id, $owner_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table( 'coupon_usage' )} WHERE coupon_id = %d AND owner_id = %d",
				absint( $coupon_id ),
				absint( $owner_id )
			)
		);
	}

	/**
	 * Record a redemption. Idempotent when a usage key is supplied:
	 * a duplicate key returns the existing row ID without counting
	 * the coupon twice.
	 *
	 * @param array $data Column => value (usage_key optional).
	 * @return int|false Usage row ID or false.
	 */
	public function insert_usage( $data ) {
		global $wpdb;

		if ( ! empty( $data['usage_key'] ) ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$this->table( 'coupon_usage' )} WHERE usage_key = %s",
					sanitize_text_field( $data['usage_key'] )
				)
			);
			if ( $existing ) {
				return (int) $existing;
			}
		}

		$data['used_at'] = current_time( 'mysql' );
		$ok              = $wpdb->insert( $this->table( 'coupon_usage' ), $data );
		if ( ! $ok ) {
			return false;
		}

		$usage_id = (int) $wpdb->insert_id;

		// Keep the denormalized counter in step with the usage rows.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table( 'coupons' )} SET used_count = used_count + 1, updated_at = %s WHERE id = %d",
				current_time( 'mysql' ),
				absint( $data['coupon_id'] )
			)
		);

		return $usage_id;
	}

	/**
	 * Usage rows for a coupon, newest first.
	 *
	 * @param int $coupon_id Coupon ID.
	 * @param int $limit Max rows.
	 * @return object[]
	 */
	public function list_usage( $coupon_id, $limit = 100 ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'coupon_usage' )} WHERE coupon_id = %d ORDER BY id DESC LIMIT %d",
				absint( $coupon_id ),
				max( 1, min( 500, absint( $limit ) ) )
			)
		);

		return is_array( $rows ) ? $rows : array();
	}
}
