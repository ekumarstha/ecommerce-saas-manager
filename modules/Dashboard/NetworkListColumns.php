<?php
/**
 * SaaS columns on the native Network Admin Sites/Users lists.
 *
 * The native WordPress Sites and Users menus stay the management
 * screens (v1.18.1/v1.18.2 hide the duplicate SaaS Websites/
 * Business Owners/Customers submenu entries), so plan/owner
 * information is surfaced here instead:
 *
 * - Sites list: SaaS Plan (links to the subscription manage screen
 *   where the plan can be updated), Subscription Status, Owner,
 *   plus a Filter by owner dropdown so sites (and their customers)
 *   are filtered by site user.
 * - Users list: Plan / Websites for business owners, linking to
 *   the owner-filtered Sites list.
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Native network list columns.
 */
class NetworkListColumns {

	/**
	 * Store rows keyed by blog_id (lazy, one query per request).
	 *
	 * @var array|null
	 */
	private $stores_by_blog;

	/**
	 * Store rows grouped by owner_id (lazy, one query per request).
	 *
	 * @var array|null
	 */
	private $stores_by_owner;

	/**
	 * Register hooks.
	 */
	public function register() {
		add_filter( 'wpmu_blogs_columns', array( $this, 'sites_columns' ) );
		add_action( 'manage_sites_custom_column', array( $this, 'sites_column_content' ), 10, 2 );
		add_action( 'restrict_manage_sites', array( $this, 'sites_owner_filter' ) );
		add_filter( 'ms_sites_list_table_query_args', array( $this, 'sites_owner_query_args' ) );
		add_filter( 'wpmu_users_columns', array( $this, 'users_columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'users_column_content' ), 10, 3 );
	}

	/**
	 * Add SaaS columns to the native Sites list.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function sites_columns( $columns ) {
		if ( ! current_user_can( 'manage_network' ) ) {
			return $columns;
		}

		$saas = array(
			'saas_plan'                => __( 'SaaS Plan', 'ecommerce-saas-manager' ),
			'saas_subscription_status' => __( 'Subscription Status', 'ecommerce-saas-manager' ),
			'saas_owner'               => __( 'Owner', 'ecommerce-saas-manager' ),
		);

		// Insert before Last Updated when present, else append.
		if ( ! isset( $columns['lastupdated'] ) ) {
			return array_merge( $columns, $saas );
		}

		$result = array();
		foreach ( $columns as $key => $label ) {
			if ( 'lastupdated' === $key ) {
				$result = array_merge( $result, $saas );
			}
			$result[ $key ] = $label;
		}

		return $result;
	}

	/**
	 * Render a SaaS column cell on the native Sites list.
	 *
	 * @param string $column  Column key.
	 * @param int    $blog_id Site ID.
	 */
	public function sites_column_content( $column, $blog_id ) {
		if ( ! in_array( $column, array( 'saas_plan', 'saas_subscription_status', 'saas_owner' ), true ) ) {
			return;
		}

		$this->load_stores();
		$store = isset( $this->stores_by_blog[ (int) $blog_id ] ) ? $this->stores_by_blog[ (int) $blog_id ] : null;

		if ( ! $store ) {
			echo '—';
			return;
		}

		if ( 'saas_plan' === $column ) {
			echo $this->plan_link( $store ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		} elseif ( 'saas_subscription_status' === $column ) {
			echo esc_html( $store->subscription_status ? $this->status_label( $store->subscription_status ) : '—' );
		} else {
			echo $this->owner_label( (int) $store->owner_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		}
	}

	/**
	 * Owner filter dropdown above the native Sites list.
	 *
	 * Rendered by core inside the list table form; core adds the
	 * Filter submit button when this outputs anything. Filtering
	 * by owner replaces the separate Customers screen: pick a
	 * site user to see only their websites.
	 *
	 * @param string $which Table nav position ('top'|'bottom').
	 */
	public function sites_owner_filter( $which ) {
		if ( 'top' !== $which || ! current_user_can( 'manage_network' ) ) {
			return;
		}

		$this->load_stores();
		if ( empty( $this->stores_by_owner ) ) {
			return;
		}

		$owners = get_users(
			array(
				'include' => array_map( 'intval', array_keys( $this->stores_by_owner ) ),
				'orderby' => 'display_name',
				'order'   => 'ASC',
			)
		);
		if ( empty( $owners ) ) {
			return;
		}

		$selected = $this->selected_owner_id();
		?>
		<label class="screen-reader-text" for="saas-owner-filter"><?php esc_html_e( 'Filter by owner', 'ecommerce-saas-manager' ); ?></label>
		<select name="saas_owner_id" id="saas-owner-filter">
			<option value="0"><?php esc_html_e( 'All owners', 'ecommerce-saas-manager' ); ?></option>
			<?php foreach ( $owners as $owner ) : ?>
				<?php
				$count = isset( $this->stores_by_owner[ (int) $owner->ID ] ) ? count( $this->stores_by_owner[ (int) $owner->ID ] ) : 0;
				$label = sprintf(
					/* translators: 1: owner name, 2: owner email, 3: website count. */
					__( '%1$s (%2$s) — %3$d', 'ecommerce-saas-manager' ),
					$owner->display_name,
					$owner->user_email,
					$count
				);
				?>
				<option value="<?php echo esc_attr( $owner->ID ); ?>" <?php selected( $selected, (int) $owner->ID ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Limit the native Sites list query to the selected owner.
	 *
	 * @param array $args get_sites() arguments from core.
	 * @return array
	 */
	public function sites_owner_query_args( $args ) {
		$owner_id = $this->selected_owner_id();
		if ( ! $owner_id || ! current_user_can( 'manage_network' ) ) {
			return $args;
		}

		$this->load_stores();
		$blog_ids = array();
		if ( isset( $this->stores_by_owner[ $owner_id ] ) ) {
			foreach ( $this->stores_by_owner[ $owner_id ] as $store ) {
				if ( $store->blog_id ) {
					$blog_ids[] = (int) $store->blog_id;
				}
			}
		}

		// No websites for this owner: match nothing, not everything.
		$args['site__in'] = $blog_ids ? $blog_ids : array( 0 );

		return $args;
	}

	/**
	 * Owner ID selected in the Sites list filter (0 = all owners).
	 *
	 * @return int
	 */
	private function selected_owner_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, capability checked by callers.
		return isset( $_GET['saas_owner_id'] ) ? absint( wp_unslash( $_GET['saas_owner_id'] ) ) : 0;
	}

	/**
	 * Native Sites list URL filtered to one owner.
	 *
	 * @param int $owner_id Owner user ID.
	 * @return string
	 */
	private function owner_sites_url( $owner_id ) {
		return add_query_arg( 'saas_owner_id', (int) $owner_id, network_admin_url( 'sites.php' ) );
	}

	/**
	 * Add the Plan / Websites column to the native Users list.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function users_columns( $columns ) {
		if ( ! current_user_can( 'manage_network' ) ) {
			return $columns;
		}

		$columns['saas_plan_websites'] = __( 'Plan / Websites', 'ecommerce-saas-manager' );

		return $columns;
	}

	/**
	 * Render the Plan / Websites cell on the native Users list.
	 *
	 * @param string $output  Existing output.
	 * @param string $column  Column key.
	 * @param int    $user_id User ID.
	 * @return string
	 */
	public function users_column_content( $output, $column, $user_id ) {
		if ( 'saas_plan_websites' !== $column ) {
			return $output;
		}

		$this->load_stores();
		$stores = isset( $this->stores_by_owner[ (int) $user_id ] ) ? $this->stores_by_owner[ (int) $user_id ] : array();

		if ( empty( $stores ) ) {
			return '—';
		}

		// One plan link per distinct subscription (a subscription can
		// cover several websites), then the website count/names.
		$plans = array();
		$names = array();
		foreach ( $stores as $store ) {
			$key = $store->subscription_id ? 'sub-' . (int) $store->subscription_id : 'store-' . (int) $store->id;
			if ( ! isset( $plans[ $key ] ) ) {
				$plans[ $key ] = $this->plan_link( $store );
			}
			$names[] = $store->name;
		}

		$count_label = sprintf(
			/* translators: %d: number of websites. */
			_n( '%d website', '%d websites', count( $stores ), 'ecommerce-saas-manager' ),
			count( $stores )
		);

		return implode( ', ', $plans )
			. '<br><span class="description">' . esc_html( $count_label . ': ' . implode( ', ', $names ) ) . '</span>'
			. '<br><a href="' . esc_url( $this->owner_sites_url( (int) $user_id ) ) . '">'
			. esc_html__( 'View sites', 'ecommerce-saas-manager' ) . '</a>';
	}

	/**
	 * Plan name linked to where the plan can be updated.
	 *
	 * With a subscription, the link opens the subscription manage
	 * screen (Change Plan / Cycle form). Without one, it opens the
	 * website manage screen. No plan recorded shows a dash.
	 *
	 * @param object $store Store row with plan/subscription fields.
	 * @return string Escaped HTML.
	 */
	private function plan_link( $store ) {
		$plan_name = $store->plan_name ? $store->plan_name : $store->subscription_plan_name;

		if ( ! $plan_name ) {
			return '—';
		}

		if ( $store->subscription_id ) {
			$url = add_query_arg(
				array(
					'page'            => 'saas-subscriptions',
					'subscription_id' => (int) $store->subscription_id,
				),
				network_admin_url( 'admin.php' )
			);
		} else {
			$url = add_query_arg(
				array(
					'page'     => 'saas-websites',
					'view'     => 'detail',
					'store_id' => (int) $store->id,
				),
				network_admin_url( 'admin.php' )
			);
		}

		return sprintf(
			'<a href="%s" title="%s">%s</a>',
			esc_url( $url ),
			esc_attr__( 'Update plan', 'ecommerce-saas-manager' ),
			esc_html( $plan_name )
		);
	}

	/**
	 * Owner display name + email, linked to the network user edit.
	 *
	 * @param int $owner_id Owner user ID.
	 * @return string Escaped HTML.
	 */
	private function owner_label( $owner_id ) {
		$owner = $owner_id > 0 ? get_userdata( $owner_id ) : false;

		if ( ! $owner ) {
			return '—';
		}

		$url = add_query_arg( 'user_id', $owner_id, network_admin_url( 'user-edit.php' ) );

		return sprintf(
			'<a href="%s">%s</a><br><span class="description">%s</span><br><a href="%s">%s</a>',
			esc_url( $url ),
			esc_html( $owner->display_name ),
			esc_html( $owner->user_email ),
			esc_url( $this->owner_sites_url( $owner_id ) ),
			esc_html__( 'Filter sites by this owner', 'ecommerce-saas-manager' )
		);
	}

	/**
	 * Human label for a subscription status.
	 *
	 * @param string $status Raw status.
	 * @return string
	 */
	private function status_label( $status ) {
		$labels = array(
			'pending'   => __( 'Pending', 'ecommerce-saas-manager' ),
			'trialing'  => __( 'Trialing', 'ecommerce-saas-manager' ),
			'active'    => __( 'Active', 'ecommerce-saas-manager' ),
			'past_due'  => __( 'Past Due', 'ecommerce-saas-manager' ),
			'suspended' => __( 'Suspended', 'ecommerce-saas-manager' ),
			'cancelled' => __( 'Cancelled', 'ecommerce-saas-manager' ),
			'expired'   => __( 'Expired', 'ecommerce-saas-manager' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucwords( str_replace( '_', ' ', $status ) );
	}

	/**
	 * Load all store rows with plan/subscription names in one query.
	 */
	private function load_stores() {
		if ( null !== $this->stores_by_blog ) {
			return;
		}

		$this->stores_by_blog  = array();
		$this->stores_by_owner = array();

		global $wpdb;
		$base = $wpdb->base_prefix;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- network tables, one query per list screen.
		$rows = $wpdb->get_results(
			"SELECT s.id, s.blog_id, s.owner_id, s.name, s.plan_id, s.subscription_id,
				p.name AS plan_name,
				sub.status AS subscription_status,
				sp.name AS subscription_plan_name
			FROM {$base}saas_stores s
			LEFT JOIN {$base}saas_plans p ON p.id = s.plan_id
			LEFT JOIN {$base}saas_subscriptions sub ON sub.id = s.subscription_id
			LEFT JOIN {$base}saas_plans sp ON sp.id = sub.plan_id"
		);

		if ( ! $rows ) {
			return;
		}

		foreach ( $rows as $row ) {
			if ( $row->blog_id ) {
				$this->stores_by_blog[ (int) $row->blog_id ] = $row;
			}
			$this->stores_by_owner[ (int) $row->owner_id ][] = $row;
		}
	}
}
