<?php
/**
 * Subscription repository: subscriptions, items and history.
 *
 * Every query is prepared; table names are the network base prefix
 * plus a fixed suffix, never user input.
 *
 * @package EcommerceSaasManager\Modules\Subscriptions
 */

namespace EcommerceSaasManager\Modules\Subscriptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subscription repository.
 */
class SubscriptionRepository {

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
	 * Current MySQL datetime.
	 *
	 * @return string
	 */
	private function now() {
		return current_time( 'mysql' );
	}

	/**
	 * Get one subscription by ID.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return object|null
	 */
	public function get( $subscription_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'subscriptions' )} WHERE id = %d", absint( $subscription_id ) )
		);

		return $row ? $row : null;
	}

	/**
	 * Get one subscription by provider subscription ID.
	 *
	 * @param string $provider Provider key (e.g. stripe).
	 * @param string $provider_subscription_id Provider subscription ID.
	 * @return object|null
	 */
	public function get_by_provider_id( $provider, $provider_subscription_id ) {
		global $wpdb;

		if ( '' === (string) $provider_subscription_id ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'subscriptions' )} WHERE provider = %s AND provider_subscription_id = %s ORDER BY id DESC LIMIT 1",
				sanitize_key( $provider ),
				sanitize_text_field( $provider_subscription_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Current subscription for an owner: the newest live-ish record,
	 * falling back to the newest record of any status.
	 *
	 * @param int $owner_id WordPress user ID.
	 * @return object|null
	 */
	public function get_current_for_owner( $owner_id ) {
		global $wpdb;

		$owner_id = absint( $owner_id );
		$row      = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'subscriptions' )}
				WHERE owner_id = %d AND status IN ('trialing','active','past_due','pending','suspended')
				ORDER BY FIELD(status,'active','trialing','past_due','suspended','pending'), id DESC LIMIT 1",
				$owner_id
			)
		);
		if ( $row ) {
			return $row;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'subscriptions' )} WHERE owner_id = %d ORDER BY id DESC LIMIT 1",
				$owner_id
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Trial websites an owner has used (max-trial cap).
	 *
	 * The cap is on trial *websites*, not on every trial
	 * subscription row ever created: blank leftover rows and
	 * websites deleted by Network Admin (hidden from the owner)
	 * must not block the Start trial button on a pending-payment
	 * plan. Count each existing website whose subscription ever
	 * trialed, plus a trialing subscription whose saved onboarding
	 * website is still waiting to generate (a reserved slot).
	 *
	 * @param int $owner_id Owner ID.
	 * @return int
	 */
	public function count_trial_subscriptions_for_owner( $owner_id ) {
		global $wpdb;
		$owner_id = absint( $owner_id );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM (
					SELECT st.id AS trial_key
					FROM {$this->table( 'stores' )} st
					INNER JOIN {$this->table( 'subscriptions' )} s ON s.id = st.subscription_id
					LEFT JOIN {$wpdb->blogs} b ON b.blog_id = st.blog_id
					WHERE st.owner_id = %d AND s.owner_id = %d
						AND ( s.status = 'trialing' OR s.trial_started_at IS NOT NULL OR s.trial_ends_at IS NOT NULL )
						AND st.status <> 'deleted'
						AND ( st.blog_id IS NULL OR st.blog_id = 0 OR b.blog_id IS NOT NULL )
						AND COALESCE( st.metadata_json, '' ) NOT LIKE %s
						AND COALESCE( st.metadata_json, '' ) NOT LIKE %s
						AND COALESCE( st.metadata_json, '' ) NOT LIKE %s
					UNION
					SELECT -s.id AS trial_key
					FROM {$this->table( 'subscriptions' )} s
					WHERE s.owner_id = %d AND s.status = 'trialing'
						AND COALESCE( s.metadata_json, '' ) LIKE %s
						AND NOT EXISTS (
							SELECT 1 FROM {$this->table( 'stores' )} st2 WHERE st2.subscription_id = s.id
						)
				) trial_websites",
				$owner_id,
				$owner_id,
				'%network_deleted_at%',
				'%admin_deleted_at%',
				'%"soft_deleted_via":"network_admin"%',
				$owner_id,
				'%pending_onboarding%'
			)
		);
	}

	/**
	 * List subscriptions with optional filters.
	 *
	 * @param array $args status, provider, owner_id, plan_id, renewals_within_days, limit, offset.
	 * @return object[]
	 */
	public function list_subscriptions( $args = array() ) {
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
		if ( ! empty( $args['plan_id'] ) ) {
			$where[]  = 'plan_id = %d';
			$params[] = absint( $args['plan_id'] );
		}
		if ( ! empty( $args['renewals_within_days'] ) ) {
			$where[]  = "status IN ('trialing','active','past_due') AND next_renewal_at IS NOT NULL AND next_renewal_at <= %s";
			$params[] = gmdate( 'Y-m-d H:i:s', time() + ( absint( $args['renewals_within_days'] ) * DAY_IN_SECONDS ) );
		}

		$limit  = isset( $args['limit'] ) ? max( 1, min( 500, absint( $args['limit'] ) ) ) : 100;
		$offset = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;

		$sql = "SELECT * FROM {$this->table( 'subscriptions' )} WHERE " . implode( ' AND ', $where )
			. ' ORDER BY id DESC LIMIT %d OFFSET %d';
		$params[] = $limit;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above, values prepared here.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Stripe subscriptions needing payment reconciliation:
	 * pending/past-due, or carrying pending renewal/onboarding.
	 */
	public function list_stripe_reconcile_candidates( $owner_id = 0, $limit = 20 ) {
		global $wpdb;
		$where = array( "(status IN ('pending','past_due') OR metadata_json LIKE %s OR metadata_json LIKE %s)" );
		$params = array( '%pending_renewal%', '%pending_onboarding%' );
		if ( $owner_id > 0 ) { $where[] = 'owner_id = %d'; $params[] = absint( $owner_id ); }
		$params[] = max( 1, min( 50, absint( $limit ) ) );
		$sql = "SELECT * FROM {$this->table( 'subscriptions' )} WHERE " . implode( ' AND ', $where ) . ' ORDER BY updated_at DESC, id DESC LIMIT %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count subscriptions by status.
	 *
	 * @return array<string,int>
	 */
	public function count_by_status() {
		global $wpdb;

		$rows   = $wpdb->get_results(
			"SELECT status, COUNT(*) AS total FROM {$this->table( 'subscriptions' )} GROUP BY status" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed table name only.
		);
		$counts = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$counts[ $row->status ] = (int) $row->total;
			}
		}

		return $counts;
	}

	/**
	 * Insert a subscription row.
	 *
	 * @param array $data Column => value.
	 * @return int|false New ID or false.
	 */
	public function insert( $data ) {
		global $wpdb;

		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();

		$ok = $wpdb->insert( $this->table( 'subscriptions' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a subscription row.
	 *
	 * @param int   $subscription_id Subscription ID.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public function update( $subscription_id, $data ) {
		global $wpdb;

		$data['updated_at'] = $this->now();

		return false !== $wpdb->update(
			$this->table( 'subscriptions' ),
			$data,
			array( 'id' => absint( $subscription_id ) )
		);
	}

	/**
	 * Replace the items for a subscription.
	 *
	 * @param int   $subscription_id Subscription ID.
	 * @param array $items Item rows (column => value).
	 * @return bool
	 */
	public function replace_items( $subscription_id, $items ) {
		global $wpdb;

		$subscription_id = absint( $subscription_id );
		$wpdb->delete( $this->table( 'subscription_items' ), array( 'subscription_id' => $subscription_id ), array( '%d' ) );

		foreach ( (array) $items as $item ) {
			$item['subscription_id'] = $subscription_id;
			$item['created_at']      = $this->now();
			$item['updated_at']      = $this->now();
			if ( false === $wpdb->insert( $this->table( 'subscription_items' ), $item ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Items for a subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return object[]
	 */
	public function get_items( $subscription_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'subscription_items' )} WHERE subscription_id = %d ORDER BY id ASC",
				absint( $subscription_id )
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Record a history event. Every lifecycle change goes through here.
	 *
	 * @param array $data Column => value.
	 * @return int|false
	 */
	public function insert_history( $data ) {
		global $wpdb;

		$data['created_at'] = $this->now();
		if ( isset( $data['context'] ) && is_array( $data['context'] ) ) {
			$data['context_json'] = wp_json_encode( $data['context'] );
			unset( $data['context'] );
		}

		$ok = $wpdb->insert( $this->table( 'subscription_history' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * History for a subscription, newest first.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @param int $limit Max rows.
	 * @return object[]
	 */
	public function get_history( $subscription_id, $limit = 100 ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'subscription_history' )} WHERE subscription_id = %d ORDER BY id DESC LIMIT %d",
				absint( $subscription_id ),
				max( 1, min( 500, absint( $limit ) ) )
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Subscriptions that may need a lifecycle transition now.
	 *
	 * @param int $limit Max rows.
	 * @return object[]
	 */
	public function get_due_for_transition( $limit = 200 ) {
		global $wpdb;

		$now  = $this->now();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'subscriptions' )}
				WHERE (status = 'trialing' AND trial_ends_at IS NOT NULL AND trial_ends_at <= %s)
				   OR (status = 'active' AND current_period_end IS NOT NULL AND current_period_end <= %s)
				   OR (status = 'past_due' AND grace_period_ends_at IS NOT NULL AND grace_period_ends_at <= %s)
				   OR (status = 'suspended' AND expires_at IS NOT NULL AND expires_at <= %s)
				   OR (status = 'pending' AND created_at <= %s)
				ORDER BY id ASC LIMIT %d",
				$now,
				$now,
				$now,
				$now,
				gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) ),
				max( 1, min( 500, absint( $limit ) ) )
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Whether an owner has ever had a paid/active subscription other
	 * than the given one (new-customer coupon checks).
	 *
	 * @param int $owner_id Owner user ID.
	 * @param int $exclude_subscription_id Subscription to ignore.
	 * @return bool
	 */
	public function owner_has_prior_subscription( $owner_id, $exclude_subscription_id = 0 ) {
		global $wpdb;

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table( 'subscriptions' )}
				WHERE owner_id = %d AND id != %d AND status IN ('trialing','active','past_due','suspended','cancelled','expired')",
				absint( $owner_id ),
				absint( $exclude_subscription_id )
			)
		);

		return $count > 0;
	}
}
