<?php
/**
 * Provisioning persistence: stores, jobs and steps.
 *
 * All SQL is prepared; table names come only from the fixed network
 * prefix. Job locking is an atomic conditional UPDATE so two workers
 * can never run the same job at once.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store / provisioning job repository.
 */
class ProvisioningRepository {

	/**
	 * Network table name.
	 *
	 * @param string $suffix Fixed internal suffix.
	 * @return string
	 */
	private function table( $suffix ) {
		global $wpdb;
		return $wpdb->base_prefix . 'saas_' . $suffix;
	}

	/**
	 * Current UTC timestamp for MySQL.
	 *
	 * @return string
	 */
	private function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	// -----------------------------------------------------------------
	// Stores.
	// -----------------------------------------------------------------

	/**
	 * Insert a store record. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_store( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		$result             = $wpdb->insert( $this->table( 'stores' ), $data );
		if ( false === $result ) {
			// Surface the database error in the PHP log; the admin UI
			// only shows a generic message.
			error_log( '[ecommerce-saas-manager] insert_store failed: ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return 0;
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a store record.
	 *
	 * @param int   $store_id Store ID.
	 * @param array $data Column data.
	 * @return bool
	 */
	public function update_store( $store_id, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'stores' ), $data, array( 'id' => absint( $store_id ) ) );
	}

	/**
	 * Delete a store record (super-admin delete flow only).
	 *
	 * @param int $store_id Store ID.
	 * @return bool
	 */
	public function delete_store( $store_id ) {
		global $wpdb;
		return false !== $wpdb->delete( $this->table( 'stores' ), array( 'id' => absint( $store_id ) ), array( '%d' ) );
	}

	/**
	 * One store by ID.
	 *
	 * @param int $store_id Store ID.
	 * @return object|null
	 */
	public function get_store( $store_id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'stores' )} WHERE id = %d", absint( $store_id ) )
		);
		return $row ? $row : null;
	}

	/**
	 * One store by blog ID.
	 *
	 * @param int $blog_id Blog ID.
	 * @return object|null
	 */
	public function get_store_by_blog_id( $blog_id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'stores' )} WHERE blog_id = %d", absint( $blog_id ) )
		);
		return $row ? $row : null;
	}

	/**
	 * One store by subdomain label or full host.
	 *
	 * @param string $subdomain Subdomain label.
	 * @return object|null
	 */
	public function get_store_by_subdomain( $subdomain ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'stores' )} WHERE subdomain = %s LIMIT 1",
				strtolower( trim( (string) $subdomain ) )
			)
		);
		return $row ? $row : null;
	}

	/**
	 * One store by idempotency key.
	 *
	 * @param string $key Provisioning key.
	 * @return object|null
	 */
	public function get_store_by_provisioning_key( $key ) {
		global $wpdb;
		if ( '' === trim( (string) $key ) ) {
			return null;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'stores' )} WHERE provisioning_key = %s LIMIT 1",
				(string) $key
			)
		);
		return $row ? $row : null;
	}

	/**
	 * List stores with optional owner/status filters.
	 *
	 * @param array $args owner_id, statuses (array), status, search, limit, offset.
	 * @return object[]
	 */
	public function list_stores( $args = array() ) {
		global $wpdb;

		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['owner_id'] ) ) {
			$where[]  = 'owner_id = %d';
			$params[] = absint( $args['owner_id'] );
		}
		$statuses = array();
		if ( ! empty( $args['statuses'] ) && is_array( $args['statuses'] ) ) {
			$statuses = array_map( 'sanitize_key', $args['statuses'] );
		} elseif ( ! empty( $args['status'] ) ) {
			$statuses = array( sanitize_key( $args['status'] ) );
		}
		if ( $statuses ) {
			$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			$where[]      = "status IN ({$placeholders})";
			$params       = array_merge( $params, $statuses );
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
			$where[]  = '(name LIKE %s OR subdomain LIKE %s OR custom_domain LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$limit    = isset( $args['limit'] ) ? max( 1, min( 500, absint( $args['limit'] ) ) ) : 100;
		$offset   = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;
		$params[] = $limit;
		$params[] = $offset;

		$sql  = "SELECT * FROM {$this->table( 'stores' )} WHERE " . implode( ' AND ', $where )
			. ' ORDER BY id DESC LIMIT %d OFFSET %d';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count stores, optionally for one owner / status set.
	 *
	 * @param int   $owner_id Owner ID (0 = all).
	 * @param array $statuses Status filter (empty = all).
	 * @return int
	 */
	public function count_stores( $owner_id = 0, $statuses = array() ) {
		global $wpdb;

		$where  = array( '1 = 1' );
		$params = array();
		if ( $owner_id > 0 ) {
			$where[]  = 'owner_id = %d';
			$params[] = absint( $owner_id );
		}
		if ( $statuses ) {
			$statuses     = array_map( 'sanitize_key', $statuses );
			$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			$where[]      = "status IN ({$placeholders})";
			$params       = array_merge( $params, $statuses );
		}

		$sql = "SELECT COUNT(*) FROM {$this->table( 'stores' )} WHERE " . implode( ' AND ', $where );
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above when params exist.
	}

	/**
	 * Stores linked to one subscription (each plan covers its own
	 * website(s); owners may hold many subscriptions).
	 *
	 * @param int   $subscription_id Subscription ID.
	 * @param array $statuses        Statuses to count.
	 * @return int
	 */
	public function count_stores_for_subscription( $subscription_id, $statuses = array() ) {
		global $wpdb;
		$where  = array( 'subscription_id = %d' );
		$params = array( absint( $subscription_id ) );
		if ( $statuses ) {
			$statuses     = array_map( 'sanitize_key', $statuses );
			$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			$where[]      = "status IN ({$placeholders})";
			$params       = array_merge( $params, $statuses );
		}
		$sql = "SELECT COUNT(*) FROM {$this->table( 'stores' )} WHERE " . implode( ' AND ', $where );
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
	}

	/**
	 * Store counts grouped by status.
	 *
	 * @param int $owner_id Owner ID (0 = all).
	 * @return array<string,int>
	 */
	public function count_stores_by_status( $owner_id = 0 ) {
		global $wpdb;
		if ( $owner_id > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT status, COUNT(*) AS total FROM {$this->table( 'stores' )} WHERE owner_id = %d GROUP BY status",
					absint( $owner_id )
				)
			);
		} else {
			$rows = $wpdb->get_results(
				"SELECT status, COUNT(*) AS total FROM {$this->table( 'stores' )} GROUP BY status" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed table name only.
			);
		}
		$counts = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$counts[ $row->status ] = (int) $row->total;
			}
		}
		return $counts;
	}

	// -----------------------------------------------------------------
	// Jobs.
	// -----------------------------------------------------------------

	/**
	 * Insert a provisioning job. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_job( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		if ( empty( $data['queued_at'] ) ) {
			$data['queued_at'] = $this->now();
		}
		return false === $wpdb->insert( $this->table( 'provisioning_jobs' ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Update a job.
	 *
	 * @param int   $job_id Job ID.
	 * @param array $data Column data.
	 * @return bool
	 */
	public function update_job( $job_id, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'provisioning_jobs' ), $data, array( 'id' => absint( $job_id ) ) );
	}

	/**
	 * One job by ID.
	 *
	 * @param int $job_id Job ID.
	 * @return object|null
	 */
	public function get_job( $job_id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'provisioning_jobs' )} WHERE id = %d", absint( $job_id ) )
		);
		return $row ? $row : null;
	}

	/**
	 * Latest job for a store.
	 *
	 * @param int $store_id Store ID.
	 * @return object|null
	 */
	public function get_latest_job_for_store( $store_id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'provisioning_jobs' )} WHERE store_id = %d ORDER BY id DESC LIMIT 1",
				absint( $store_id )
			)
		);
		return $row ? $row : null;
	}

	/**
	 * Jobs for a store, newest first.
	 *
	 * @param int $store_id Store ID.
	 * @param int $limit Max rows.
	 * @return object[]
	 */
	public function list_jobs_for_store( $store_id, $limit = 20 ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'provisioning_jobs' )} WHERE store_id = %d ORDER BY id DESC LIMIT %d",
				absint( $store_id ),
				max( 1, min( 100, absint( $limit ) ) )
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete all jobs (and their steps) for a store.
	 *
	 * @param int $store_id Store ID.
	 */
	public function delete_jobs_for_store( $store_id ) {
		global $wpdb;
		$job_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$this->table( 'provisioning_jobs' )} WHERE store_id = %d",
				absint( $store_id )
			)
		);
		if ( is_array( $job_ids ) ) {
			foreach ( $job_ids as $job_id ) {
				$wpdb->delete( $this->table( 'provisioning_steps' ), array( 'job_id' => absint( $job_id ) ), array( '%d' ) );
			}
		}
		$wpdb->delete( $this->table( 'provisioning_jobs' ), array( 'store_id' => absint( $store_id ) ), array( '%d' ) );
	}

	/**
	 * Atomically claim a job lock.
	 *
	 * Succeeds only when the job is unlocked or its lock is older than
	 * the stale window (a crashed worker), so concurrent runs of the
	 * same job are impossible.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $token Lock token for this worker.
	 * @param int    $stale_seconds Lock age after which it may be stolen.
	 * @return bool True when this worker owns the lock.
	 */
	public function claim_job_lock( $job_id, $token, $stale_seconds = 900 ) {
		global $wpdb;
		$now   = $this->now();
		$stale = gmdate( 'Y-m-d H:i:s', time() - max( 60, (int) $stale_seconds ) );
		$rows  = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table( 'provisioning_jobs' )}
				SET lock_token = %s, locked_at = %s, heartbeat_at = %s, updated_at = %s
				WHERE id = %d AND (lock_token IS NULL OR lock_token = '' OR locked_at IS NULL OR locked_at <= %s)",
				(string) $token,
				$now,
				$now,
				$now,
				absint( $job_id ),
				$stale
			)
		);
		return 1 === (int) $rows;
	}

	/**
	 * Atomically clear a stale job lock (crashed/killed worker).
	 *
	 * Only clears when the lock's last heartbeat (or lock time) is
	 * older than the stale window, so a live worker is never stolen.
	 *
	 * @param int $job_id Job ID.
	 * @param int $stale_seconds Heartbeat age after which lock is stale.
	 * @return bool True when a stale lock was cleared.
	 */
	public function clear_stale_job_lock( $job_id, $stale_seconds = 180 ) {
		global $wpdb;
		$stale = gmdate( 'Y-m-d H:i:s', time() - max( 60, (int) $stale_seconds ) );
		$rows  = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table( 'provisioning_jobs' )} SET lock_token = NULL, locked_at = NULL, updated_at = %s WHERE id = %d AND status IN ('queued','running') AND lock_token IS NOT NULL AND lock_token <> '' AND COALESCE(heartbeat_at, locked_at) <= %s",
				$this->now(),
				absint( $job_id ),
				$stale
			)
		);
		return 1 === (int) $rows;
	}

	/**
	 * Refresh the heartbeat for a lock this worker owns.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $token Lock token.
	 * @return bool
	 */
	public function heartbeat_job( $job_id, $token ) {
		global $wpdb;
		$now  = $this->now();
		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table( 'provisioning_jobs' )} SET heartbeat_at = %s, locked_at = %s, updated_at = %s WHERE id = %d AND lock_token = %s",
				$now,
				$now,
				$now,
				absint( $job_id ),
				(string) $token
			)
		);
		return false !== $rows;
	}

	/**
	 * Release a lock this worker owns.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $token Lock token.
	 * @return bool
	 */
	public function release_job_lock( $job_id, $token ) {
		global $wpdb;
		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table( 'provisioning_jobs' )} SET lock_token = NULL, locked_at = NULL, updated_at = %s WHERE id = %d AND lock_token = %s",
				$this->now(),
				absint( $job_id ),
				(string) $token
			)
		);
		return false !== $rows;
	}

	// -----------------------------------------------------------------
	// Steps.
	// -----------------------------------------------------------------

	/**
	 * Ensure step rows exist for a job (idempotent upsert by key).
	 *
	 * @param int   $job_id Job ID.
	 * @param array $steps Ordered map step_key => label.
	 */
	public function ensure_steps( $job_id, $steps ) {
		global $wpdb;
		$order = 0;
		foreach ( $steps as $step_key => $label ) {
			$order += 10;
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$this->table( 'provisioning_steps' )} WHERE job_id = %d AND step_key = %s",
					absint( $job_id ),
					(string) $step_key
				)
			);
			if ( ! $exists ) {
				$wpdb->insert(
					$this->table( 'provisioning_steps' ),
					array(
						'job_id'     => absint( $job_id ),
						'step_key'   => (string) $step_key,
						'label'      => (string) $label,
						'status'     => 'pending',
						'sort_order' => $order,
						'created_at' => $this->now(),
						'updated_at' => $this->now(),
					)
				);
			}
		}
	}

	/**
	 * Steps for a job in run order.
	 *
	 * @param int $job_id Job ID.
	 * @return object[]
	 */
	public function list_steps( $job_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'provisioning_steps' )} WHERE job_id = %d ORDER BY sort_order ASC, id ASC",
				absint( $job_id )
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Update one step by job + key.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $step_key Step key.
	 * @param array  $data Column data.
	 * @return bool
	 */
	public function update_step( $job_id, $step_key, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update(
			$this->table( 'provisioning_steps' ),
			$data,
			array(
				'job_id'   => absint( $job_id ),
				'step_key' => (string) $step_key,
			)
		);
	}

	/**
	 * Reset failed/running steps back to pending for a retry.
	 * Completed and skipped steps keep their state, which is what makes
	 * resume duplicate-free.
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	public function reset_incomplete_steps( $job_id ) {
		global $wpdb;
		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table( 'provisioning_steps' )}
				SET status = 'pending', message = NULL, started_at = NULL, completed_at = NULL, updated_at = %s
				WHERE job_id = %d AND status IN ('failed','running')",
				$this->now(),
				absint( $job_id )
			)
		);
		return false !== $rows;
	}
}
