<?php
/**
 * SaaS columns on the native Network Admin Sites/Users lists.
 *
 * The native WordPress Sites and Users menus stay the management
 * screens (v1.18.1/v1.18.2 hide the duplicate SaaS Websites/
 * Business Owners/Customers submenu entries), so plan/owner
 * information is surfaced here instead:
 *
 * - Sites list: All | Active | Draft | Pending | Suspended status
 *   filter tabs with counts (v1.20.2, by SaaS store status),
 *   one Status / Plan column stacking Store Status, SaaS Plan
 *   (links to the subscription manage screen where the plan can
 *   be updated) and Subscription Status, plus Owner and a
 *   Filter by owner dropdown so sites (and their
 *   customers) are filtered by site user.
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
		add_filter( 'ms_sites_list_table_query_args', array( $this, 'sites_query_args' ) );
		add_filter( 'views_sites-network', array( $this, 'sites_status_views' ) );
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
			'saas_status_plan' => __( 'Status / Plan', 'ecommerce-saas-manager' ),
			'saas_owner'       => __( 'Owner', 'ecommerce-saas-manager' ),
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
		if ( ! in_array( $column, array( 'saas_status_plan', 'saas_owner' ), true ) ) {
			return;
		}

		$this->load_stores();
		$store = isset( $this->stores_by_blog[ (int) $blog_id ] ) ? $this->stores_by_blog[ (int) $blog_id ] : null;

		if ( ! $store ) {
			echo '—';
			return;
		}

		if ( 'saas_status_plan' === $column ) {
			echo $this->status_plan_cell( $store ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		} else {
			echo $this->owner_label( (int) $store->owner_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		}
	}

	/**
	 * One stacked Status / Plan cell: Store Status, SaaS Plan
	 * (linked, to update the plan) and Subscription Status,
	 * each on its own row with a small label, so the Sites list
	 * needs one column instead of three.
	 *
	 * @param object $store Store row with plan/subscription fields.
	 * @return string Escaped HTML.
	 */
	private function status_plan_cell( $store ) {
		$rows = array(
			array(
				__( 'Store', 'ecommerce-saas-manager' ),
				$this->status_badge( $store->status, $this->store_status_label( $store->status ) ),
			),
			array(
				__( 'Plan', 'ecommerce-saas-manager' ),
				$this->plan_link( $store ),
			),
			array(
				__( 'Subscription', 'ecommerce-saas-manager' ),
				$store->subscription_status
					? $this->status_badge( $store->subscription_status, $this->status_label( $store->subscription_status ) )
					: '—',
			),
		);

		$html = '<span class="esm-site-status-plan">';
		foreach ( $rows as $row ) {
			$html .= '<span class="esm-site-status-row">'
				. '<span class="esm-site-status-label">' . esc_html( $row[0] ) . '</span>'
				. '<span class="esm-site-status-value">' . $row[1] . '</span>'
				. '</span>';
		}
		$html .= '</span>';

		return $html;
	}

	/**
	 * Small status badge, coloured by status group.
	 *
	 * @param string $status Raw status slug.
	 * @param string $label  Human label.
	 * @return string Escaped HTML.
	 */
	private function status_badge( $status, $label ) {
		$groups = array(
			'is-active'  => array( 'published', 'active', 'trial', 'trialing' ),
			'is-pending' => array( 'preview', 'draft', 'provisioning', 'pending', 'past_due' ),
			'is-off'     => array( 'suspended', 'cancelled', 'expired', 'failed', 'archived' ),
		);
		$class = 'is-neutral';
		foreach ( $groups as $group => $slugs ) {
			if ( in_array( (string) $status, $slugs, true ) ) {
				$class = $group;
				break;
			}
		}

		return '<span class="esm-site-status-badge ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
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
		$status   = $this->selected_status();
		$search   = $this->selected_search();
		?>
		<?php if ( $status ) : ?>
			<input type="hidden" name="saas_status" value="<?php echo esc_attr( $status ); ?>">
		<?php endif; ?>
		<?php if ( '' !== $search ) : ?>
			<input type="hidden" name="site_qe" value="<?php echo esc_attr( $this->encode_search( $search ) ); ?>">
		<?php endif; ?>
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
	 * Status filter tabs above the native Sites list (v1.20.2).
	 *
	 * Replaces the core All/Public views with SaaS store-status
	 * tabs: All | Active | Draft | Pending | Suspended, each with
	 * a count. Active = published/active/trial stores, Draft =
	 * preview (not yet live), Pending = provisioning (building),
	 * Suspended = suspended. All counts every site in the network
	 * (main site included); the other counts are stores with a
	 * site. Owner filter and search are preserved in tab links.
	 *
	 * @param array $views Core list-table views.
	 * @return array
	 */
	public function sites_status_views( $views ) {
		if ( ! current_user_can( 'manage_network' ) ) {
			return $views;
		}

		$this->load_stores();
		$counts  = $this->status_counts();
		$current = $this->selected_status();
		$tabs    = array(
			''          => __( 'All', 'ecommerce-saas-manager' ),
			'active'    => __( 'Active', 'ecommerce-saas-manager' ),
			'draft'     => __( 'Draft', 'ecommerce-saas-manager' ),
			'pending'   => __( 'Pending', 'ecommerce-saas-manager' ),
			'suspended' => __( 'Suspended', 'ecommerce-saas-manager' ),
		);

		$result = array();
		foreach ( $tabs as $key => $label ) {
			$args = array();
			if ( $key ) {
				$args['saas_status'] = $key;
			}
			$owner_id = $this->selected_owner_id();
			if ( $owner_id ) {
				$args['saas_owner_id'] = $owner_id;
			}
			$search = $this->selected_search();
			if ( '' !== $search ) {
				// WAF-safe: term base64url-encoded (site_qe); plain
				// ?s=/site_q with e.g. "test" 403s on LiteSpeed.
				$args['site_qe'] = $this->encode_search( $search );
			}
			$url = $args ? add_query_arg( $args, network_admin_url( 'sites.php' ) ) : network_admin_url( 'sites.php' );

			$result[ $key ? 'saas_' . $key : 'all' ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( $url ),
				$current === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 ) )
			);
		}

		return $result;
	}

	/**
	 * Limit the native Sites list query to the selected owner
	 * and/or store-status tab. Both filters intersect; search
	 * and pagination stay with core.
	 *
	 * @param array $args get_sites() arguments from core.
	 * @return array
	 */
	public function sites_query_args( $args ) {
		if ( ! current_user_can( 'manage_network' ) ) {
			return $args;
		}

		$owner_id = $this->selected_owner_id();
		$status   = $this->selected_status();
		$search   = $this->selected_search();
		if ( '' !== $search ) {
			// Core only searches on ?s=, which the WAF blocks here;
			// encoded site_qe is handled server-side instead.
			$args['search'] = '*' . $search . '*';
		}
		if ( ! $owner_id && ! $status ) {
			return $args;
		}

		$this->load_stores();
		$blog_ids = null;

		if ( $owner_id ) {
			$blog_ids = array();
			if ( isset( $this->stores_by_owner[ $owner_id ] ) ) {
				foreach ( $this->stores_by_owner[ $owner_id ] as $store ) {
					if ( $store->blog_id ) {
						$blog_ids[] = (int) $store->blog_id;
					}
				}
			}
		}

		if ( $status ) {
			$status_ids = $this->blog_ids_for_status( $status );
			$blog_ids   = null === $blog_ids ? $status_ids : array_values( array_intersect( $blog_ids, $status_ids ) );
		}

		// No matching websites: match nothing, not everything.
		$args['site__in'] = $blog_ids ? $blog_ids : array( 0 );

		return $args;
	}

	/**
	 * Store-status tab selected in the Sites list ('' = All).
	 *
	 * @return string
	 */
	private function selected_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, capability checked by callers.
		$status = isset( $_REQUEST['saas_status'] ) ? sanitize_key( wp_unslash( $_REQUEST['saas_status'] ) ) : '';
		return in_array( $status, array( 'active', 'draft', 'pending', 'suspended' ), true ) ? $status : '';
	}

	/**
	 * Raw store statuses behind each filter tab.
	 *
	 * @return array Tab key => raw status slugs.
	 */
	private function status_map() {
		return array(
			'active'    => array( 'published', 'active', 'trial' ),
			'draft'     => array( 'preview', 'draft' ),
			'pending'   => array( 'provisioning', 'pending' ),
			'suspended' => array( 'suspended' ),
		);
	}

	/**
	 * Tab key for a raw store status ('' when no tab covers it,
	 * e.g. archived/failed/expired — those show under All only).
	 *
	 * @param string $status Raw store status.
	 * @return string
	 */
	private function status_tab( $status ) {
		foreach ( $this->status_map() as $tab => $raw ) {
			if ( in_array( (string) $status, $raw, true ) ) {
				return $tab;
			}
		}
		return '';
	}

	/**
	 * Site IDs of stores in one status tab.
	 *
	 * @param string $tab Tab key.
	 * @return int[]
	 */
	private function blog_ids_for_status( $tab ) {
		$ids = array();
		foreach ( $this->stores_by_blog as $blog_id => $store ) {
			if ( $tab === $this->status_tab( $store->status ) ) {
				$ids[] = (int) $blog_id;
			}
		}
		return $ids;
	}

	/**
	 * Counts for the status tabs. All = every network site;
	 * the rest = stores with a site in that tab.
	 *
	 * @return array Tab key => count ('' = All).
	 */
	private function status_counts() {
		$counts = array(
			''          => function_exists( 'get_sites' ) ? (int) get_sites( array( 'count' => true ) ) : count( $this->stores_by_blog ),
			'active'    => 0,
			'draft'     => 0,
			'pending'   => 0,
			'suspended' => 0,
		);
		foreach ( $this->stores_by_blog as $store ) {
			$tab = $this->status_tab( $store->status );
			if ( $tab && isset( $counts[ $tab ] ) ) {
				$counts[ $tab ]++;
			}
		}
		return $counts;
	}

	/**
	 * Human label for a store status, matching the filter tabs.
	 *
	 * @param string $status Raw store status.
	 * @return string
	 */
	private function store_status_label( $status ) {
		$tab = $this->status_tab( $status );
		if ( $tab ) {
			$labels = array(
				'active'    => __( 'Active', 'ecommerce-saas-manager' ),
				'draft'     => __( 'Draft', 'ecommerce-saas-manager' ),
				'pending'   => __( 'Pending', 'ecommerce-saas-manager' ),
				'suspended' => __( 'Suspended', 'ecommerce-saas-manager' ),
			);
			return $labels[ $tab ];
		}
		return $status ? ucwords( str_replace( '_', ' ', (string) $status ) ) : '—';
	}

	/**
	 * Owner ID selected in the Sites list filter (0 = all owners).
	 *
	 * @return int
	 */
	private function selected_owner_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, capability checked by callers.
		return isset( $_REQUEST['saas_owner_id'] ) ? absint( wp_unslash( $_REQUEST['saas_owner_id'] ) ) : 0;
	}

	/**
	 * Search term selected in the Sites list ('' = no search).
	 *
	 * LiteSpeed WAF 403s plain terms containing e.g. "test"
	 * (?s=slicetest and ?site_q=slicetest both blocked), so the
	 * toolbar submits the term base64url-encoded as site_qe and
	 * every generated link (status tabs, pagination) carries the
	 * encoded form. Legacy plain site_q / ?s= still read.
	 *
	 * @return string
	 */
	private function selected_search() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, capability checked by callers.
		if ( isset( $_REQUEST['site_qe'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, capability checked by callers.
			$decoded = $this->decode_search( sanitize_text_field( wp_unslash( $_REQUEST['site_qe'] ) ) );
			if ( '' !== $decoded ) {
				return $decoded;
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, capability checked by callers.
		if ( isset( $_REQUEST['site_q'] ) ) {
			return sanitize_text_field( wp_unslash( $_REQUEST['site_q'] ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, capability checked by callers.
		return isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
	}

	/**
	 * Base64url-encode a search term for WAF-safe URLs.
	 *
	 * @param string $term Plain term.
	 * @return string
	 */
	private function encode_search( $term ) {
		return rtrim( strtr( base64_encode( (string) $term ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WAF-safe transport encoding only.
	}

	/**
	 * Decode a base64url search term ('' when invalid).
	 *
	 * @param string $encoded Encoded term.
	 * @return string
	 */
	private function decode_search( $encoded ) {
		$encoded = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $encoded );
		if ( '' === $encoded ) {
			return '';
		}
		$padded  = strtr( $encoded, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $encoded ) % 4 ) % 4 );
		$decoded = base64_decode( $padded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- WAF-safe transport encoding only.
		return false === $decoded ? '' : sanitize_text_field( $decoded );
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
		// Subscription plan wins: store plan_id is creation-time
		// only and goes stale after a plan change/renewal.
		$plan_name = $store->subscription_plan_name ? $store->subscription_plan_name : $store->plan_name;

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
			"SELECT s.id, s.blog_id, s.owner_id, s.name, s.status, s.plan_id, s.subscription_id,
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
