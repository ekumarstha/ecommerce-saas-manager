<?php
/**
 * Plan repository: all database access for plans, prices, features,
 * limits, plan themes/plugins and plan versions.
 *
 * Every query is prepared; table names come from $wpdb->base_prefix
 * plus a fixed suffix, never from user input.
 *
 * @package EcommerceSaasManager\Modules\Plans
 */

namespace EcommerceSaasManager\Modules\Plans;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plan repository.
 */
class PlanRepository {

	/**
	 * Network table name for a suffix (e.g. 'plans' => wp_saas_plans).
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

	// -----------------------------------------------------------------
	// Plans.
	// -----------------------------------------------------------------

	/**
	 * List plans ordered for display.
	 *
	 * @param bool $public_only Only public plans.
	 * @param bool $active_only Only active plans.
	 * @return object[] Plan rows.
	 */
	public function get_plans( $public_only = false, $active_only = false ) {
		global $wpdb;

		$where  = array( '1 = 1' );
		$params = array();

		if ( $public_only ) {
			$where[] = 'is_public = %d';
			$params[] = 1;
		}
		if ( $active_only ) {
			$where[] = 'status = %s';
			$params[] = 'active';
		}

		$sql = "SELECT * FROM {$this->table( 'plans' )} WHERE " . implode( ' AND ', $where ) . ' ORDER BY display_order ASC, id ASC';

		if ( $params ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above, values prepared here.
			$sql = $wpdb->prepare( $sql, $params );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above when params exist.
		$rows = $wpdb->get_results( $sql );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get one plan by ID.
	 *
	 * @param int $plan_id Plan ID.
	 * @return object|null
	 */
	public function get_plan( $plan_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'plans' )} WHERE id = %d", absint( $plan_id ) )
		);

		return $row ? $row : null;
	}

	/**
	 * Get one plan by slug.
	 *
	 * @param string $slug Plan slug.
	 * @return object|null
	 */
	public function get_plan_by_slug( $slug ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'plans' )} WHERE slug = %s", sanitize_title( $slug ) )
		);

		return $row ? $row : null;
	}

	/**
	 * Insert a plan row.
	 *
	 * @param array $data Column => value.
	 * @return int|false New plan ID or false.
	 */
	public function insert_plan( $data ) {
		global $wpdb;

		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();

		$ok = $wpdb->insert( $this->table( 'plans' ), $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update a plan row.
	 *
	 * @param int   $plan_id Plan ID.
	 * @param array $data    Column => value.
	 * @return bool
	 */
	public function update_plan( $plan_id, $data ) {
		global $wpdb;

		$data['updated_at'] = $this->now();

		// $wpdb->update returns 0 when nothing changed; that is not an error.
		return false !== $wpdb->update( $this->table( 'plans' ), $data, array( 'id' => absint( $plan_id ) ) );
	}

	/**
	 * Delete a plan and its prices, features, limits, themes, plugins
	 * and versions. The service layer refuses this while subscriptions
	 * reference the plan.
	 *
	 * @param int $plan_id Plan ID.
	 * @return bool
	 */
	public function delete_plan( $plan_id ) {
		global $wpdb;

		$plan_id = absint( $plan_id );

		foreach ( array( 'plan_prices', 'plan_features', 'plan_limits', 'plan_themes', 'plan_plugins', 'plan_versions' ) as $suffix ) {
			$wpdb->delete( $this->table( $suffix ), array( 'plan_id' => $plan_id ), array( '%d' ) );
		}

		return false !== $wpdb->delete( $this->table( 'plans' ), array( 'id' => $plan_id ), array( '%d' ) );
	}

	/**
	 * Count subscriptions referencing a plan.
	 *
	 * @param int $plan_id Plan ID.
	 * @return int
	 */
	public function count_subscriptions_for_plan( $plan_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$this->table( 'subscriptions' )} WHERE plan_id = %d", absint( $plan_id ) )
		);
	}

	/**
	 * Count websites assigned to a plan (creation-time plan_id).
	 *
	 * @param int $plan_id Plan ID.
	 * @return int
	 */
	public function count_stores_for_plan( $plan_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$this->table( 'stores' )} WHERE plan_id = %d", absint( $plan_id ) )
		);
	}

	/**
	 * Plan usage: subscriptions + websites already on this plan.
	 * A plan in use must never be deleted (v1.20.104).
	 *
	 * @param int $plan_id Plan ID.
	 * @return array{subscriptions:int,stores:int,in_use:bool}
	 */
	public function get_plan_usage( $plan_id ) {
		$subscriptions = $this->count_subscriptions_for_plan( $plan_id );
		$stores        = $this->count_stores_for_plan( $plan_id );
		return array(
			'subscriptions' => $subscriptions,
			'stores'        => $stores,
			'in_use'        => $subscriptions > 0 || $stores > 0,
		);
	}

	// -----------------------------------------------------------------
	// Prices.
	// -----------------------------------------------------------------

	/**
	 * Get all price rows for a plan, keyed by billing cycle.
	 *
	 * @param int $plan_id Plan ID.
	 * @return array<string,object> Cycle => price row.
	 */
	public function get_prices( $plan_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'plan_prices' )} WHERE plan_id = %d ORDER BY id ASC",
				absint( $plan_id )
			)
		);

		$prices = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$prices[ $row->billing_cycle ] = $row;
			}
		}
		return $prices;
	}

	/**
	 * Store the payment-provider price ID for a plan price row
	 * (Stripe price mirroring, Phase 3).
	 *
	 * @param int    $price_id Plan price row ID.
	 * @param string $provider_price_id Provider price ID.
	 * @return bool
	 */
	public function update_price_provider_id( $price_id, $provider_price_id ) {
		global $wpdb;

		return false !== $wpdb->update(
			$this->table( 'plan_prices' ),
			array(
				'provider_price_id' => sanitize_text_field( $provider_price_id ),
				'updated_at'        => $this->now(),
			),
			array( 'id' => absint( $price_id ) )
		);
	}

	/**
	 * Replace a plan's prices with the given set (cycle => price data).
	 * Cycles absent from the set are removed.
	 *
	 * @param int   $plan_id Plan ID.
	 * @param array $prices  Cycle => column => value.
	 * @return bool
	 */
	public function replace_prices( $plan_id, $prices ) {
		global $wpdb;

		$plan_id = absint( $plan_id );
		$table   = $this->table( 'plan_prices' );

		$existing = $this->get_prices( $plan_id );
		foreach ( $existing as $cycle => $row ) {
			if ( ! isset( $prices[ $cycle ] ) ) {
				$wpdb->delete( $table, array( 'id' => (int) $row->id ), array( '%d' ) );
			}
		}

		foreach ( $prices as $cycle => $data ) {
			$data['plan_id']       = $plan_id;
			$data['billing_cycle'] = $cycle;
			$data['updated_at']    = $this->now();

			if ( isset( $existing[ $cycle ] ) ) {
				if ( false === $wpdb->update( $table, $data, array( 'id' => (int) $existing[ $cycle ]->id ) ) ) {
					return false;
				}
			} else {
				$data['created_at'] = $this->now();
				if ( false === $wpdb->insert( $table, $data ) ) {
					return false;
				}
			}
		}

		return true;
	}

	// -----------------------------------------------------------------
	// Feature catalog + plan features.
	// -----------------------------------------------------------------

	/**
	 * Get the feature catalog (active features, display order).
	 *
	 * @return object[] Feature rows.
	 */
	public function get_features() {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'features' )} WHERE is_active = %d ORDER BY display_order ASC, id ASC",
				1
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Insert or update one catalog feature by key.
	 *
	 * @param array $definition feature_key, name, category, display_order.
	 * @return int|false Feature ID or false.
	 */
	public function upsert_feature( $definition ) {
		global $wpdb;

		$table = $this->table( 'features' );
		$key   = sanitize_key( $definition['feature_key'] );

		$existing = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE feature_key = %s", $key )
		);

		$data = array(
			'feature_key'   => $key,
			'name'          => sanitize_text_field( $definition['name'] ),
			'category'      => sanitize_key( $definition['category'] ),
			'display_order' => absint( $definition['display_order'] ),
			'is_active'     => 1,
			'updated_at'    => $this->now(),
		);

		if ( $existing ) {
			// Keep admin-edited name/category: only refresh ordering.
			$wpdb->update(
				$table,
				array(
					'display_order' => $data['display_order'],
					'updated_at'    => $data['updated_at'],
				),
				array( 'id' => (int) $existing )
			);
			return (int) $existing;
		}

		$data['created_at'] = $this->now();
		$ok = $wpdb->insert( $table, $data );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Enabled feature keys for a plan.
	 *
	 * @param int $plan_id Plan ID.
	 * @return string[]
	 */
	public function get_enabled_feature_keys( $plan_id ) {
		global $wpdb;

		$keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT f.feature_key FROM {$this->table( 'plan_features' )} pf
				 INNER JOIN {$this->table( 'features' )} f ON f.id = pf.feature_id
				 WHERE pf.plan_id = %d AND pf.is_enabled = %d AND f.is_active = %d
				 ORDER BY f.display_order ASC",
				absint( $plan_id ),
				1,
				1
			)
		);

		return is_array( $keys ) ? $keys : array();
	}

	/**
	 * Whether one feature is enabled for a plan (server-side check).
	 *
	 * @param int    $plan_id     Plan ID.
	 * @param string $feature_key Feature key.
	 * @return bool
	 */
	public function is_feature_enabled( $plan_id, $feature_key ) {
		global $wpdb;

		$enabled = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT pf.is_enabled FROM {$this->table( 'plan_features' )} pf
				 INNER JOIN {$this->table( 'features' )} f ON f.id = pf.feature_id
				 WHERE pf.plan_id = %d AND f.feature_key = %s AND f.is_active = %d",
				absint( $plan_id ),
				sanitize_key( $feature_key ),
				1
			)
		);

		return null !== $enabled && 1 === (int) $enabled;
	}

	/**
	 * Set a plan's enabled features. Every catalog feature gets a row
	 * so an explicit disable is recorded, not just an absence.
	 *
	 * @param int      $plan_id      Plan ID.
	 * @param string[] $enabled_keys Feature keys to enable.
	 * @return bool
	 */
	public function set_plan_features( $plan_id, $enabled_keys ) {
		global $wpdb;

		$plan_id       = absint( $plan_id );
		$enabled_keys  = array_map( 'sanitize_key', (array) $enabled_keys );
		$table         = $this->table( 'plan_features' );

		foreach ( $this->get_features() as $feature ) {
			$is_enabled = in_array( $feature->feature_key, $enabled_keys, true ) ? 1 : 0;

			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE plan_id = %d AND feature_id = %d",
					$plan_id,
					(int) $feature->id
				)
			);

			$data = array(
				'plan_id'    => $plan_id,
				'feature_id' => (int) $feature->id,
				'is_enabled' => $is_enabled,
				'updated_at' => $this->now(),
			);

			if ( $existing ) {
				if ( false === $wpdb->update( $table, $data, array( 'id' => (int) $existing ) ) ) {
					return false;
				}
			} else {
				$data['created_at'] = $this->now();
				if ( false === $wpdb->insert( $table, $data ) ) {
					return false;
				}
			}
		}

		return true;
	}

	// -----------------------------------------------------------------
	// Limits.
	// -----------------------------------------------------------------

	/**
	 * Plan limits keyed by limit key. Missing keys are unlimited.
	 *
	 * @param int $plan_id Plan ID.
	 * @return array<string,array{value:int|null,unlimited:bool,unit:string}>
	 */
	public function get_plan_limits( $plan_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'plan_limits' )} WHERE plan_id = %d",
				absint( $plan_id )
			)
		);

		$limits = array();
		foreach ( PlanCatalog::limits() as $key => $definition ) {
			$limits[ $key ] = array(
				'value'     => null,
				'unlimited' => true,
				'unit'      => $definition['unit'],
			);
		}

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( ! isset( $limits[ $row->limit_key ] ) ) {
					continue;
				}
				$unlimited = 1 === (int) $row->is_unlimited;
				$limits[ $row->limit_key ] = array(
					'value'     => $unlimited ? null : (int) $row->limit_value,
					'unlimited' => $unlimited,
					'unit'      => $row->unit ? $row->unit : $limits[ $row->limit_key ]['unit'],
				);
			}
		}

		return $limits;
	}

	/**
	 * Set plan limits. Input: limit key => int value, or null for
	 * unlimited. Keys absent from the input become unlimited.
	 *
	 * @param int   $plan_id Plan ID.
	 * @param array $limits  Limit key => int|null.
	 * @return bool
	 */
	public function set_plan_limits( $plan_id, $limits ) {
		global $wpdb;

		$plan_id = absint( $plan_id );
		$table   = $this->table( 'plan_limits' );

		foreach ( PlanCatalog::limits() as $key => $definition ) {
			$value     = array_key_exists( $key, $limits ) ? $limits[ $key ] : null;
			$unlimited = null === $value;

			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE plan_id = %d AND limit_key = %s",
					$plan_id,
					$key
				)
			);

			$data = array(
				'plan_id'      => $plan_id,
				'limit_key'    => $key,
				'limit_value'  => $unlimited ? null : (int) $value,
				'is_unlimited' => $unlimited ? 1 : 0,
				'unit'         => $definition['unit'],
				'updated_at'   => $this->now(),
			);

			if ( $existing ) {
				if ( false === $wpdb->update( $table, $data, array( 'id' => (int) $existing ) ) ) {
					return false;
				}
			} else {
				$data['created_at'] = $this->now();
				if ( false === $wpdb->insert( $table, $data ) ) {
					return false;
				}
			}
		}

		return true;
	}

	// -----------------------------------------------------------------
	// Plan themes / plugins.
	// -----------------------------------------------------------------

	/**
	 * Allowed theme slugs for a plan.
	 *
	 * @param int $plan_id Plan ID.
	 * @return string[]
	 */
	public function get_plan_themes( $plan_id ) {
		return $this->get_plan_slugs( 'plan_themes', 'theme_slug', $plan_id );
	}

	/**
	 * Allowed plugin slugs for a plan.
	 *
	 * @param int $plan_id Plan ID.
	 * @return string[]
	 */
	public function get_plan_plugins( $plan_id ) {
		return $this->get_plan_slugs( 'plan_plugins', 'plugin_slug', $plan_id );
	}

	/**
	 * Replace a plan's allowed theme slugs.
	 *
	 * @param int      $plan_id Plan ID.
	 * @param string[] $slugs   Theme slugs.
	 * @return bool
	 */
	public function set_plan_themes( $plan_id, $slugs ) {
		return $this->set_plan_slugs( 'plan_themes', 'theme_slug', $plan_id, $slugs );
	}

	/**
	 * Replace a plan's allowed plugin slugs.
	 *
	 * @param int      $plan_id Plan ID.
	 * @param string[] $slugs   Plugin slugs.
	 * @return bool
	 */
	public function set_plan_plugins( $plan_id, $slugs ) {
		return $this->set_plan_slugs( 'plan_plugins', 'plugin_slug', $plan_id, $slugs );
	}

	/**
	 * Allowed template slugs for a plan (v1.3.0; empty = unrestricted).
	 *
	 * @param int $plan_id Plan ID.
	 * @return string[]
	 */
	public function get_plan_templates( $plan_id ) {
		return $this->get_plan_slugs( 'plan_templates', 'template_slug', $plan_id );
	}

	/**
	 * Allowed block names for a plan (v1.3.0; empty = unrestricted).
	 *
	 * @param int $plan_id Plan ID.
	 * @return string[]
	 */
	public function get_plan_blocks( $plan_id ) {
		return $this->get_plan_slugs( 'plan_blocks', 'block_name', $plan_id );
	}

	/**
	 * Replace a plan's allowed template slugs.
	 *
	 * @param int      $plan_id Plan ID.
	 * @param string[] $slugs Template slugs.
	 * @return bool
	 */
	public function set_plan_templates( $plan_id, $slugs ) {
		return $this->set_plan_slugs( 'plan_templates', 'template_slug', $plan_id, $slugs );
	}

	/**
	 * Replace a plan's allowed block names.
	 *
	 * @param int      $plan_id Plan ID.
	 * @param string[] $names Block names.
	 * @return bool
	 */
	public function set_plan_blocks( $plan_id, $names ) {
		return $this->set_plan_slugs( 'plan_blocks', 'block_name', $plan_id, $names );
	}

	/**
	 * Shared slug-list reader for plan themes/plugins.
	 *
	 * @param string $suffix Table suffix (fixed internal value).
	 * @param string $column Slug column (fixed internal value).
	 * @param int    $plan_id Plan ID.
	 * @return string[]
	 */
	private function get_plan_slugs( $suffix, $column, $plan_id ) {
		global $wpdb;

		$slugs = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT {$column} FROM {$this->table( $suffix )} WHERE plan_id = %d AND is_allowed = %d ORDER BY {$column} ASC",
				absint( $plan_id ),
				1
			)
		);

		return is_array( $slugs ) ? $slugs : array();
	}

	/**
	 * Shared slug-list writer for plan themes/plugins.
	 *
	 * @param string   $suffix  Table suffix (fixed internal value).
	 * @param string   $column  Slug column (fixed internal value).
	 * @param int      $plan_id Plan ID.
	 * @param string[] $slugs   Slugs to allow.
	 * @return bool
	 */
	private function set_plan_slugs( $suffix, $column, $plan_id, $slugs ) {
		global $wpdb;

		$plan_id = absint( $plan_id );
		$table   = $this->table( $suffix );

		$clean = array();
		foreach ( (array) $slugs as $slug ) {
			$slug = sanitize_text_field( $slug );
			if ( '' !== $slug ) {
				$clean[ $slug ] = $slug;
			}
		}

		$wpdb->delete( $table, array( 'plan_id' => $plan_id ), array( '%d' ) );

		foreach ( $clean as $slug ) {
			$ok = $wpdb->insert(
				$table,
				array(
					'plan_id'    => $plan_id,
					$column      => $slug,
					'is_allowed' => 1,
					'created_at' => $this->now(),
					'updated_at' => $this->now(),
				)
			);
			if ( false === $ok ) {
				return false;
			}
		}

		return true;
	}

	// -----------------------------------------------------------------
	// Plan versions.
	// -----------------------------------------------------------------

	/**
	 * Insert a plan version snapshot.
	 *
	 * @param int    $plan_id  Plan ID.
	 * @param string $version  Version label (e.g. '1', '2').
	 * @param array  $snapshot Full plan aggregate snapshot.
	 * @param int    $user_id  Author user ID.
	 * @return int|false Version row ID or false.
	 */
	public function insert_version( $plan_id, $version, $snapshot, $user_id = 0 ) {
		global $wpdb;

		$ok = $wpdb->insert(
			$this->table( 'plan_versions' ),
			array(
				'plan_id'       => absint( $plan_id ),
				'version'       => sanitize_text_field( $version ),
				'pricing_json'  => isset( $snapshot['prices'] ) ? wp_json_encode( $snapshot['prices'] ) : null,
				'features_json' => isset( $snapshot['features'] ) ? wp_json_encode( $snapshot['features'] ) : null,
				'limits_json'   => isset( $snapshot['limits'] ) ? wp_json_encode( $snapshot['limits'] ) : null,
				'snapshot_json' => wp_json_encode( $snapshot ),
				'created_by'    => absint( $user_id ),
				'created_at'    => $this->now(),
			)
		);

		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Latest version row for a plan.
	 *
	 * @param int $plan_id Plan ID.
	 * @return object|null
	 */
	public function get_latest_version( $plan_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'plan_versions' )} WHERE plan_id = %d ORDER BY id DESC LIMIT 1",
				absint( $plan_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * One version row by ID.
	 *
	 * @param int $version_id Version row ID.
	 * @return object|null
	 */
	public function get_version( $version_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'plan_versions' )} WHERE id = %d",
				absint( $version_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Count versions for a plan (next version number = count + 1).
	 *
	 * @param int $plan_id Plan ID.
	 * @return int
	 */
	public function count_versions( $plan_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table( 'plan_versions' )} WHERE plan_id = %d",
				absint( $plan_id )
			)
		);
	}

	// -----------------------------------------------------------------
	// Stores / subscriptions (read side, for the entitlement engine).
	// -----------------------------------------------------------------

	/**
	 * Store row by blog ID.
	 *
	 * @param int $blog_id Site ID.
	 * @return object|null
	 */
	public function get_store_by_blog_id( $blog_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'stores' )} WHERE blog_id = %d",
				absint( $blog_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Subscription row by ID.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return object|null
	 */
	public function get_subscription( $subscription_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'subscriptions' )} WHERE id = %d",
				absint( $subscription_id )
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Latest subscription for a store (by store row ID), any status.
	 *
	 * @param int $store_id Store row ID.
	 * @return object|null
	 */
	public function get_latest_subscription_for_store( $store_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'subscriptions' )} WHERE store_id = %d ORDER BY id DESC LIMIT 1",
				absint( $store_id )
			)
		);

		return $row ? $row : null;
	}
}
