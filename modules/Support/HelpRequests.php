<?php
/**
 * Help & Support requests (v1.20.97).
 *
 * Store admin > Help & Support opens a contact page (support
 * information on the left, contact form on the right). Sending
 * the form saves the request in one network-wide table and
 * emails the platform support inbox. The store owner can see
 * their own requests in the My Requests tab (paginated).
 *
 * Network Admin > System Manager > Help Requests shows every
 * store request for the super admin with All / New /
 * In Progress / Resolved tabs, search and pagination, and
 * status updates. The owner dashboard Help & Support section
 * (v1.20.225) reuses the same table/form for the signed-in
 * owner, scoped to their own user_id.
 *
 * @package EcommerceSaasManager\Modules\Support
 */

namespace EcommerceSaasManager\Modules\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Help request form, storage and admin lists.
 */
class HelpRequests {

	const STORE_SLUG   = 'esm-help-support';
	const PAGE_SLUG    = 'saas-help-requests';
	const TABLE_SUFFIX = 'saas_help_requests';
	const PER_PAGE     = 20;

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_store_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'handle_store_submit' ), 20 );
		add_action( 'admin_init', array( $this, 'handle_network_actions' ), 20 );
	}

	/* ---------------------------------------------------------------
	 * Pure helpers (unit-tested)
	 * ------------------------------------------------------------- */

	/**
	 * Request statuses: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function statuses() {
		return array(
			'new'         => 'New',
			'in-progress' => 'In Progress',
			'resolved'    => 'Resolved',
		);
	}

	/**
	 * Help categories: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function categories() {
		return array(
			'general'   => 'General Question',
			'store'     => 'Store Setup',
			'products'  => 'Products & Orders',
			'payments'  => 'Payments & Billing',
			'domain'    => 'Domain',
			'technical' => 'Technical Issue',
			'other'     => 'Other',
		);
	}

	/**
	 * Whitelist a status (unknown becomes "new").
	 *
	 * @param mixed $status Raw status.
	 * @return string
	 */
	public static function sanitize_status( $status ) {
		$status = is_scalar( $status ) ? strtolower( trim( (string) $status ) ) : '';
		return isset( self::statuses()[ $status ] ) ? $status : 'new';
	}

	/**
	 * Whitelist a list tab (all + every status).
	 *
	 * @param mixed $tab Raw tab.
	 * @return string
	 */
	public static function sanitize_tab( $tab ) {
		$tab = is_scalar( $tab ) ? strtolower( trim( (string) $tab ) ) : '';
		return ( 'all' === $tab || isset( self::statuses()[ $tab ] ) ) ? $tab : 'all';
	}

	/**
	 * Clamp pagination values.
	 *
	 * @param int $total    Total rows.
	 * @param int $page     Requested page.
	 * @param int $per_page Rows per page.
	 * @return array{page:int,pages:int,offset:int,per_page:int}
	 */
	public static function pagination( $total, $page, $per_page = self::PER_PAGE ) {
		$per_page = max( 1, (int) $per_page );
		$pages    = max( 1, (int) ceil( max( 0, (int) $total ) / $per_page ) );
		$page     = min( $pages, max( 1, (int) $page ) );
		return array(
			'page'     => $page,
			'pages'    => $pages,
			'offset'   => ( $page - 1 ) * $per_page,
			'per_page' => $per_page,
		);
	}

	/* ---------------------------------------------------------------
	 * Storage (one network-wide table)
	 * ------------------------------------------------------------- */

	/**
	 * Network table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->base_prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Create the requests table when missing (idempotent).
	 */
	public static function ensure_table() {
		global $wpdb;
		static $done = false;
		if ( $done ) {
			return;
		}
		$done  = true;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
				store_name varchar(190) NOT NULL DEFAULT '',
				store_url varchar(255) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(120) NOT NULL DEFAULT '',
				email varchar(190) NOT NULL DEFAULT '',
				phone varchar(40) NOT NULL DEFAULT '',
				category varchar(40) NOT NULL DEFAULT 'general',
				subject varchar(190) NOT NULL DEFAULT '',
				message text NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'new',
				admin_note text NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY blog_id (blog_id),
				KEY status (status),
				KEY created_at (created_at)
			) {$charset};"
		);
	}

	/**
	 * Query requests with tab/search/blog filters + pagination.
	 *
	 * @param string $tab     all|new|in-progress|resolved.
	 * @param string $search  Search text.
	 * @param int    $page    Requested page.
	 * @param int    $blog_id Limit to one store (0 = all stores).
	 * @param int    $user_id Limit to one owner (0 = all owners).
	 * @param int    $per_page Rows per page.
	 * @return array{rows:array,total:int,page:int,pages:int}
	 */
	private function query_requests( $tab, $search, $page, $blog_id = 0, $user_id = 0, $per_page = self::PER_PAGE ) {
		global $wpdb;
		self::ensure_table();
		$table = self::table_name();
		$where = array( '1=1' );
		$args  = array();
		if ( 'all' !== $tab ) {
			$where[] = 'status = %s';
			$args[]  = $tab;
		}
		if ( $blog_id > 0 ) {
			$where[] = 'blog_id = %d';
			$args[]  = $blog_id;
		}
		if ( $user_id > 0 ) {
			$where[] = 'user_id = %d';
			$args[]  = $user_id;
		}
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(store_name LIKE %s OR name LIKE %s OR email LIKE %s OR subject LIKE %s OR message LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like, $like, $like ) );
		}
		$where_sql = implode( ' AND ', $where );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name/where.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $args ) );
		$p     = self::pagination( $total, $page, $per_page );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name/where.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $p['per_page'], $p['offset'] ) ) ) );
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'page'  => $p['page'],
			'pages' => $p['pages'],
		);
	}

	/**
	 * Request counts per status (optionally one store).
	 *
	 * @param int $blog_id Limit to one store (0 = all stores).
	 * @param int $user_id Limit to one owner (0 = all owners).
	 * @return array<string,int> all + each status.
	 */
	private function counts( $blog_id = 0, $user_id = 0 ) {
		global $wpdb;
		self::ensure_table();
		$table  = self::table_name();
		$counts = array( 'all' => 0, 'new' => 0, 'in-progress' => 0, 'resolved' => 0 );
		if ( $blog_id > 0 || $user_id > 0 ) {
			$where = array();
			$args  = array();
			if ( $blog_id > 0 ) {
				$where[] = 'blog_id = %d';
				$args[]  = $blog_id;
			}
			if ( $user_id > 0 ) {
				$where[] = 'user_id = %d';
				$args[]  = $user_id;
			}
			$where_sql = implode( ' AND ', $where );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name/where.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS total FROM {$table} WHERE {$where_sql} GROUP BY status", $args ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name.
			$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status" );
		}
		foreach ( (array) $rows as $row ) {
			$status = self::sanitize_status( $row->status );
			$counts[ $status ] += (int) $row->total;
			$counts['all']     += (int) $row->total;
		}
		return $counts;
	}

	/* ---------------------------------------------------------------
	 * Owner dashboard: Help & Support (same table, own requests)
	 * ------------------------------------------------------------- */

	/**
	 * One owner's requests (dashboard My Requests tab).
	 *
	 * @param int    $user_id Owner user ID.
	 * @param string $tab     all|new|in-progress|resolved.
	 * @param string $search  Search text.
	 * @param int    $page    Requested page.
	 * @return array{rows:array,total:int,page:int,pages:int}
	 */
	public function requests_for_user( $user_id, $tab, $search, $page ) {
		return $this->query_requests( self::sanitize_tab( $tab ), (string) $search, (int) $page, 0, (int) $user_id, 10 );
	}

	/**
	 * One owner's request counts per status.
	 *
	 * @param int $user_id Owner user ID.
	 * @return array<string,int>
	 */
	public function counts_for_user( $user_id ) {
		return $this->counts( 0, (int) $user_id );
	}

	/**
	 * Save a help request sent from the owner dashboard.
	 * Ownership of the optional store is checked by the caller;
	 * $store is null for a general (no-website) request.
	 *
	 * @param WP_User     $user  Signed-in owner.
	 * @param array       $data  Raw form data (name/email/phone/category/subject/message/website honeypot).
	 * @param object|null $store Owned store row or null.
	 * @return int|WP_Error Request ID or error.
	 */
	public function submit_owner_request( $user, $data, $store = null ) {
		$data = array(
			'name'     => mb_substr( sanitize_text_field( isset( $data['name'] ) ? $data['name'] : '' ), 0, 120 ),
			'email'    => sanitize_email( isset( $data['email'] ) ? $data['email'] : '' ),
			'phone'    => mb_substr( sanitize_text_field( isset( $data['phone'] ) ? $data['phone'] : '' ), 0, 40 ),
			'category' => sanitize_key( isset( $data['category'] ) ? $data['category'] : 'general' ),
			'subject'  => mb_substr( sanitize_text_field( isset( $data['subject'] ) ? $data['subject'] : '' ), 0, 190 ),
			'message'  => mb_substr( sanitize_textarea_field( isset( $data['message'] ) ? $data['message'] : '' ), 0, 5000 ),
		);
		if ( ! isset( self::categories()[ $data['category'] ] ) ) {
			$data['category'] = 'general';
		}
		if ( '' === $data['name'] || '' === $data['subject'] || '' === $data['message'] ) {
			return new \WP_Error( 'esm_help_incomplete', __( 'Please fill your name, subject and message.', 'ecommerce-saas-manager' ) );
		}
		if ( ! is_email( $data['email'] ) ) {
			return new \WP_Error( 'esm_help_email', __( 'Please enter a real email address so we can reply.', 'ecommerce-saas-manager' ) );
		}
		$rate_key = 'esm_help_rate_dashboard_' . (int) $user->ID;
		$sent     = (int) get_transient( $rate_key );
		if ( $sent >= 10 ) {
			return new \WP_Error( 'esm_help_rate', __( 'You sent many requests in a short time. Please wait a little and try again.', 'ecommerce-saas-manager' ) );
		}
		$blog_id    = $store && ! empty( $store->blog_id ) ? (int) $store->blog_id : 0;
		$store_name = $store && ! empty( $store->name ) ? (string) $store->name : __( 'General (no website selected)', 'ecommerce-saas-manager' );
		$store_url  = $blog_id > 0 ? get_blog_option( $blog_id, 'siteurl' ) : home_url( '/' );
		global $wpdb;
		self::ensure_table();
		$now = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$wpdb->insert(
			self::table_name(),
			array(
				'blog_id'    => $blog_id,
				'store_name' => $store_name,
				'store_url'  => $store_url ? $store_url : home_url( '/' ),
				'user_id'    => (int) $user->ID,
				'name'       => $data['name'],
				'email'      => $data['email'],
				'phone'      => $data['phone'],
				'category'   => $data['category'],
				'subject'    => $data['subject'],
				'message'    => $data['message'],
				'status'     => 'new',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$request_id = (int) $wpdb->insert_id;
		if ( $request_id <= 0 ) {
			return new \WP_Error( 'esm_help_failed', __( 'Your request could not be sent. Please try again.', 'ecommerce-saas-manager' ) );
		}
		set_transient( $rate_key, $sent + 1, HOUR_IN_SECONDS );
		$this->notify_support( $request_id, $data, $user, $store_name, $store_url ? $store_url : home_url( '/' ) );
		return $request_id;
	}

	/* ---------------------------------------------------------------
	 * Store admin: Help & Support (info left, contact form right)
	 * ------------------------------------------------------------- */

	/**
	 * Register the store Help & Support menu (store subsites).
	 */
	public function register_store_menu() {
		if ( is_network_admin() || get_current_blog_id() <= 1 ) {
			return;
		}
		add_menu_page(
			__( 'Help & Support', 'ecommerce-saas-manager' ),
			__( 'Help & Support', 'ecommerce-saas-manager' ),
			'esm_manage_store', // Render enforces manage_woocommerce/manage_options.
			self::STORE_SLUG,
			array( $this, 'render_store_page' ),
			'dashicons-sos',
			59
		);
	}

	/**
	 * Handle the store contact form send.
	 */
	public function handle_store_submit() {
		if ( empty( $_POST['esm_help_action'] ) || is_network_admin() || get_current_blog_id() <= 1 ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'esm_help_support' );
		$user    = wp_get_current_user();
		$blog_id = get_current_blog_id();
		$old_key = 'esm_help_old_' . $blog_id . '_' . get_current_user_id();
		$data    = array(
			'name'     => isset( $_POST['help_name'] ) ? sanitize_text_field( wp_unslash( $_POST['help_name'] ) ) : '',
			'email'    => isset( $_POST['help_email'] ) ? sanitize_email( wp_unslash( $_POST['help_email'] ) ) : '',
			'phone'    => isset( $_POST['help_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['help_phone'] ) ) : '',
			'category' => isset( $_POST['help_category'] ) ? sanitize_key( wp_unslash( $_POST['help_category'] ) ) : 'general',
			'subject'  => isset( $_POST['help_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['help_subject'] ) ) : '',
			'message'  => isset( $_POST['help_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['help_message'] ) ) : '',
		);
		if ( ! isset( self::categories()[ $data['category'] ] ) ) {
			$data['category'] = 'general';
		}
		$data['name']    = mb_substr( $data['name'], 0, 120 );
		$data['phone']   = mb_substr( $data['phone'], 0, 40 );
		$data['subject'] = mb_substr( $data['subject'], 0, 190 );
		$data['message'] = mb_substr( $data['message'], 0, 5000 );

		$error = '';
		if ( '' === $data['name'] || '' === $data['subject'] || '' === $data['message'] ) {
			$error = __( 'Please fill your name, subject and message.', 'ecommerce-saas-manager' );
		} elseif ( ! is_email( $data['email'] ) ) {
			$error = __( 'Please enter a real email address so we can reply.', 'ecommerce-saas-manager' );
		}
		// Honeypot + simple per-user rate limit (spam guard).
		if ( '' === $error && ! empty( $_POST['help_website'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- honeypot presence only.
			$error = __( 'Your request could not be sent. Please try again.', 'ecommerce-saas-manager' );
		}
		$rate_key = 'esm_help_rate_' . $blog_id . '_' . get_current_user_id();
		$sent     = (int) get_transient( $rate_key );
		if ( '' === $error && $sent >= 10 ) {
			$error = __( 'You sent many requests in a short time. Please wait a little and try again.', 'ecommerce-saas-manager' );
		}
		if ( '' !== $error ) {
			set_transient( $old_key, array_merge( $data, array( 'error' => $error ) ), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::STORE_SLUG . '&tab=contact' ) );
			exit;
		}

		global $wpdb;
		self::ensure_table();
		$now = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$wpdb->insert(
			self::table_name(),
			array(
				'blog_id'    => $blog_id,
				'store_name' => get_bloginfo( 'name' ),
				'store_url'  => home_url( '/' ),
				'user_id'    => get_current_user_id(),
				'name'       => $data['name'],
				'email'      => $data['email'],
				'phone'      => $data['phone'],
				'category'   => $data['category'],
				'subject'    => $data['subject'],
				'message'    => $data['message'],
				'status'     => 'new',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$request_id = (int) $wpdb->insert_id;
		set_transient( $rate_key, $sent + 1, HOUR_IN_SECONDS );
		delete_transient( $old_key );
		$this->notify_support( $request_id, $data, $user );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::STORE_SLUG . '&tab=requests&sent=1' ) );
		exit;
	}

	/**
	 * Email the platform support inbox + confirm to the sender.
	 *
	 * @param int     $request_id Saved request ID.
	 * @param array   $data       Form data.
	 * @param WP_User $user       Sender account.
	 * @param string  $store_name Store name (dashboard sends; default current blog).
	 * @param string  $store_url  Store URL (dashboard sends; default current blog).
	 */
	private function notify_support( $request_id, $data, $user, $store_name = '', $store_url = '' ) {
		$to = apply_filters( 'esm_help_request_recipient', 'info@shopeyai.com' );
		if ( ! is_email( $to ) ) {
			$to = get_site_option( 'admin_email' );
		}
		$category = isset( self::categories()[ $data['category'] ] ) ? self::categories()[ $data['category'] ] : $data['category'];
		$body     = sprintf(
			"New help request #%d\n\nStore: %s\nStore URL: %s\nName: %s\nEmail: %s\nPhone: %s\nCategory: %s\nSubject: %s\n\nMessage:\n%s\n\nOpen in Network Admin:\n%s\n",
			$request_id,
			'' !== $store_name ? $store_name : get_bloginfo( 'name' ),
			'' !== $store_url ? $store_url : home_url( '/' ),
			$data['name'],
			$data['email'],
			'' !== $data['phone'] ? $data['phone'] : '-',
			$category,
			$data['subject'],
			$data['message'],
			network_admin_url( 'admin.php?page=' . self::PAGE_SLUG )
		);
		if ( is_email( $to ) ) {
			wp_mail(
				$to,
				sprintf( /* translators: 1: request id 2: subject */ __( '[Help Request #%1$d] %2$s', 'ecommerce-saas-manager' ), $request_id, $data['subject'] ),
				$body,
				array( 'Reply-To: ' . $data['name'] . ' <' . $data['email'] . '>' )
			);
		}
		wp_mail(
			$data['email'],
			sprintf( /* translators: %d: request id */ __( 'We received your help request #%d', 'ecommerce-saas-manager' ), $request_id ),
			sprintf(
				/* translators: 1: name 2: subject */
				__( "Hi %1\$s,\n\nThank you for contacting Shopeyai support. We received your request \"%2\$s\" and will reply to this email soon.\n\nShopeyai Support\nhttps://shopeyai.com/", 'ecommerce-saas-manager' ),
				$data['name'],
				$data['subject']
			)
		);
	}

	/**
	 * Render the store Help & Support page.
	 */
	public function render_store_page() {
		if ( ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) || get_current_blog_id() <= 1 ) {
			wp_die( esc_html__( 'Not allowed.', 'ecommerce-saas-manager' ) );
		}
		$user     = wp_get_current_user();
		$blog_id  = get_current_blog_id();
		$base_url = admin_url( 'admin.php?page=' . self::STORE_SLUG );
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'contact'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
		if ( ! in_array( $tab, array( 'contact', 'requests' ), true ) ) {
			$tab = 'contact';
		}
		$counts = $this->counts( $blog_id );
		$old    = get_transient( 'esm_help_old_' . $blog_id . '_' . get_current_user_id() );
		$old    = is_array( $old ) ? $old : array();
		$value  = function ( $key, $fallback = '' ) use ( $old ) {
			return isset( $old[ $key ] ) ? $old[ $key ] : $fallback;
		};
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Help & Support', 'ecommerce-saas-manager' ); ?></h1>
			<?php if ( ! empty( $_GET['sent'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Thank you! Your help request was sent. We will reply to your email soon.', 'ecommerce-saas-manager' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! empty( $old['error'] ) ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $old['error'] ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper" style="margin:16px 0;">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'contact', $base_url ) ); ?>" class="nav-tab <?php echo 'contact' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Contact Form', 'ecommerce-saas-manager' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'requests', $base_url ) ); ?>" class="nav-tab <?php echo 'requests' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'My Requests', 'ecommerce-saas-manager' ); ?> (<?php echo esc_html( number_format_i18n( $counts['all'] ) ); ?>)</a>
			</nav>
			<?php if ( 'contact' === $tab ) : ?>
			<style>
				.esm-help-grid{display:grid;grid-template-columns:minmax(240px,1fr) minmax(320px,1.5fr);gap:20px;align-items:start;max-width:1100px}
				.esm-help-card{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:22px}
				.esm-help-info{background:linear-gradient(160deg,#09285d,#0866f5);color:#fff;border:0}
				.esm-help-info h2{color:#fff;margin-top:0}
				.esm-help-info a{color:#fff;font-weight:600}
				.esm-help-card label{display:block;font-weight:600;margin:14px 0 6px}
				.esm-help-card input[type=text],.esm-help-card input[type=email],.esm-help-card input[type=tel],.esm-help-card select,.esm-help-card textarea{width:100%;max-width:none;min-height:44px;border-radius:8px}
				.esm-help-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
				@media(max-width:782px){.esm-help-grid,.esm-help-row{grid-template-columns:1fr}}
			</style>
			<div class="esm-help-grid">
				<div class="esm-help-card esm-help-info">
					<h2><?php esc_html_e( 'Contact Information', 'ecommerce-saas-manager' ); ?></h2>
					<p><?php esc_html_e( 'Need help with your store? Send the form and our support team will reply to your email.', 'ecommerce-saas-manager' ); ?></p>
					<p><strong><?php esc_html_e( 'Store:', 'ecommerce-saas-manager' ); ?></strong><br><?php echo esc_html( get_bloginfo( 'name' ) ); ?><br><a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( home_url( '/' ) ); ?></a></p>
					<p><strong><?php esc_html_e( 'Company:', 'ecommerce-saas-manager' ); ?></strong><br>eSoftTech Inc</p>
					<p><strong><?php esc_html_e( 'Website:', 'ecommerce-saas-manager' ); ?></strong><br><a href="https://shopeyai.com/" target="_blank" rel="noopener">shopeyai.com</a></p>
					<p><strong><?php esc_html_e( 'Email:', 'ecommerce-saas-manager' ); ?></strong><br><a href="mailto:info@shopeyai.com">info@shopeyai.com</a></p>
					<p><strong><?php esc_html_e( 'Phone:', 'ecommerce-saas-manager' ); ?></strong><br><a href="tel:+16266791860">(626) 679-1860</a></p>
				</div>
				<div class="esm-help-card">
					<h2 style="margin-top:0;"><?php esc_html_e( 'Send Help Request', 'ecommerce-saas-manager' ); ?></h2>
					<form method="post" action="<?php echo esc_url( add_query_arg( 'tab', 'contact', $base_url ) ); ?>">
						<?php wp_nonce_field( 'esm_help_support' ); ?>
						<input type="hidden" name="esm_help_action" value="send">
						<input type="text" name="help_website" value="" tabindex="-1" autocomplete="off" style="display:none!important" aria-hidden="true">
						<div class="esm-help-row">
							<div><label for="esm-help-name"><?php esc_html_e( 'Your Name *', 'ecommerce-saas-manager' ); ?></label>
							<input id="esm-help-name" name="help_name" type="text" required maxlength="120" value="<?php echo esc_attr( $value( 'name', $user->display_name ) ); ?>"></div>
							<div><label for="esm-help-email"><?php esc_html_e( 'Email *', 'ecommerce-saas-manager' ); ?></label>
							<input id="esm-help-email" name="help_email" type="email" required value="<?php echo esc_attr( $value( 'email', $user->user_email ) ); ?>"></div>
						</div>
						<div class="esm-help-row">
							<div><label for="esm-help-phone"><?php esc_html_e( 'Phone', 'ecommerce-saas-manager' ); ?></label>
							<input id="esm-help-phone" name="help_phone" type="tel" maxlength="40" value="<?php echo esc_attr( $value( 'phone' ) ); ?>"></div>
							<div><label for="esm-help-category"><?php esc_html_e( 'Category', 'ecommerce-saas-manager' ); ?></label>
							<select id="esm-help-category" name="help_category">
								<?php foreach ( self::categories() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value( 'category', 'general' ), $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select></div>
						</div>
						<label for="esm-help-subject"><?php esc_html_e( 'Subject *', 'ecommerce-saas-manager' ); ?></label>
						<input id="esm-help-subject" name="help_subject" type="text" required maxlength="190" value="<?php echo esc_attr( $value( 'subject' ) ); ?>" placeholder="<?php esc_attr_e( 'How can we help?', 'ecommerce-saas-manager' ); ?>">
						<label for="esm-help-message"><?php esc_html_e( 'Message *', 'ecommerce-saas-manager' ); ?></label>
						<textarea id="esm-help-message" name="help_message" rows="7" required maxlength="5000" placeholder="<?php esc_attr_e( 'Write your question or problem in detail…', 'ecommerce-saas-manager' ); ?>"><?php echo esc_textarea( $value( 'message' ) ); ?></textarea>
						<p style="margin-top:18px;"><button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Send Request', 'ecommerce-saas-manager' ); ?></button></p>
					</form>
				</div>
			</div>
			<?php else : ?>
				<?php $this->render_request_list( $base_url, $blog_id, false ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------
	 * Network admin: System Manager > Help Requests
	 * ------------------------------------------------------------- */

	/**
	 * Handle super-admin status update / delete.
	 */
	public function handle_network_actions() {
		if ( empty( $_POST['esm_help_network_action'] ) || ! is_network_admin() ) {
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			return;
		}
		check_admin_referer( 'esm_help_network' );
		global $wpdb;
		self::ensure_table();
		$action = sanitize_key( wp_unslash( $_POST['esm_help_network_action'] ) );
		$id     = isset( $_POST['request_id'] ) ? (int) $_POST['request_id'] : 0;
		if ( $id > 0 && 'update' === $action ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->update(
				self::table_name(),
				array(
					'status'     => self::sanitize_status( isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'new' ),
					'admin_note' => isset( $_POST['admin_note'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['admin_note'] ) ), 0, 2000 ) : '',
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => $id )
			);
			$notice = 'updated';
		} elseif ( $id > 0 && 'delete' === $action ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->delete( self::table_name(), array( 'id' => $id ) );
			$notice = 'deleted';
		} else {
			return;
		}
		$args = array(
			'page'   => self::PAGE_SLUG,
			'tab'    => self::sanitize_tab( isset( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'all' ),
			'paged'  => isset( $_POST['return_paged'] ) ? max( 1, (int) $_POST['return_paged'] ) : 1,
			'notice' => $notice,
		);
		if ( ! empty( $_POST['return_search'] ) ) {
			$args['s'] = sanitize_text_field( wp_unslash( $_POST['return_search'] ) );
		}
		wp_safe_redirect( add_query_arg( $args, network_admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render Network Admin Help Requests (super admin).
	 */
	public function render_network_page() {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ecommerce-saas-manager' ) );
		}
		$base_url = network_admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Help Requests', 'ecommerce-saas-manager' ); ?></h1>
			<p><?php esc_html_e( 'Help requests sent from every store admin Help & Support contact form.', 'ecommerce-saas-manager' ); ?></p>
			<?php if ( ! empty( $_GET['notice'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only. ?>
				<div class="notice notice-success is-dismissible"><p><?php echo 'deleted' === sanitize_key( wp_unslash( $_GET['notice'] ) ) ? esc_html__( 'Help request deleted.', 'ecommerce-saas-manager' ) : esc_html__( 'Help request updated.', 'ecommerce-saas-manager' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only. ?></p></div>
			<?php endif; ?>
			<?php $this->render_request_list( $base_url, 0, true ); ?>
		</div>
		<?php
	}

	/**
	 * Shared request list: status tabs + search + pagination.
	 *
	 * @param string $base_url   Page URL (with page slug).
	 * @param int    $blog_id    Limit to one store (0 = all).
	 * @param bool   $is_network Super-admin controls when true.
	 */
	private function render_request_list( $base_url, $blog_id, $is_network ) {
		$tab    = self::sanitize_tab( isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
		if ( $is_network && isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
			$tab = self::sanitize_tab( sanitize_key( wp_unslash( $_GET['tab'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$result = $this->query_requests( $tab, $search, $paged, $blog_id );
		$counts = $this->counts( $blog_id );
		$labels = array_merge( array( 'all' => __( 'All Requests', 'ecommerce-saas-manager' ) ), self::statuses() );
		$colors = array( 'new' => '#ef233c', 'in-progress' => '#b45309', 'resolved' => '#15803d' );
		$list_args = $is_network ? array() : array( 'tab' => 'requests' );
		?>
		<nav class="nav-tab-wrapper" style="margin:16px 0;">
			<?php foreach ( $labels as $key => $label ) : ?>
				<a href="<?php echo esc_url( add_query_arg( array_merge( $list_args, array( 'status' => $key ) ), $base_url ) ); ?>" class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?> (<?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?>)</a>
			<?php endforeach; ?>
		</nav>
		<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;">
			<input type="hidden" name="page" value="<?php echo esc_attr( $is_network ? self::PAGE_SLUG : self::STORE_SLUG ); ?>">
			<?php if ( ! $is_network ) : ?><input type="hidden" name="tab" value="requests"><?php endif; ?>
			<input type="hidden" name="status" value="<?php echo esc_attr( $tab ); ?>">
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search store, name, email, subject…', 'ecommerce-saas-manager' ); ?>" style="min-width:min(340px,80vw);">
			<?php submit_button( __( 'Search', 'ecommerce-saas-manager' ), 'secondary', '', false ); ?>
			<?php if ( '' !== $search ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $list_args, array( 'status' => $tab ) ), $base_url ) ); ?>"><?php esc_html_e( 'Clear', 'ecommerce-saas-manager' ); ?></a><?php endif; ?>
		</form>
		<div style="overflow-x:auto;">
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Request', 'ecommerce-saas-manager' ); ?></th>
				<?php if ( $is_network ) : ?><th><?php esc_html_e( 'Store', 'ecommerce-saas-manager' ); ?></th><?php endif; ?>
				<th><?php esc_html_e( 'From', 'ecommerce-saas-manager' ); ?></th>
				<th><?php esc_html_e( 'Category', 'ecommerce-saas-manager' ); ?></th>
				<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
				<th><?php esc_html_e( 'Date', 'ecommerce-saas-manager' ); ?></th>
				<?php if ( $is_network ) : ?><th><?php esc_html_e( 'Action', 'ecommerce-saas-manager' ); ?></th><?php endif; ?>
			</tr></thead>
			<tbody>
			<?php if ( empty( $result['rows'] ) ) : ?>
				<tr><td colspan="<?php echo $is_network ? 7 : 5; ?>"><?php esc_html_e( 'No help requests found.', 'ecommerce-saas-manager' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $result['rows'] as $row ) : ?>
				<?php $status = self::sanitize_status( $row->status ); ?>
				<tr>
					<td style="min-width:220px;">
						<strong>#<?php echo esc_html( $row->id ); ?> <?php echo esc_html( $row->subject ); ?></strong>
						<details style="margin-top:6px;"><summary style="cursor:pointer;"><?php esc_html_e( 'View message', 'ecommerce-saas-manager' ); ?></summary>
							<div style="white-space:pre-wrap;margin-top:8px;"><?php echo esc_html( $row->message ); ?></div>
							<?php if ( ! empty( $row->admin_note ) ) : ?><p><strong><?php esc_html_e( 'Support note:', 'ecommerce-saas-manager' ); ?></strong><br><?php echo esc_html( $row->admin_note ); ?></p><?php endif; ?>
						</details>
					</td>
					<?php if ( $is_network ) : ?>
					<td><strong><?php echo esc_html( $row->store_name ); ?></strong><br><a href="<?php echo esc_url( $row->store_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $row->store_url ); ?></a></td>
					<?php endif; ?>
					<td><?php echo esc_html( $row->name ); ?><br><a href="mailto:<?php echo esc_attr( $row->email ); ?>"><?php echo esc_html( $row->email ); ?></a><?php if ( '' !== $row->phone ) : ?><br><?php echo esc_html( $row->phone ); ?><?php endif; ?></td>
					<td><?php echo esc_html( isset( self::categories()[ $row->category ] ) ? self::categories()[ $row->category ] : $row->category ); ?></td>
					<td><span style="display:inline-block;padding:3px 10px;border-radius:999px;color:#fff;font-weight:600;background:<?php echo esc_attr( $colors[ $status ] ); ?>;"><?php echo esc_html( self::statuses()[ $status ] ); ?></span></td>
					<td style="white-space:nowrap;"><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row->created_at ) ); ?></td>
					<?php if ( $is_network ) : ?>
					<td style="min-width:190px;">
						<form method="post" action="<?php echo esc_url( $base_url ); ?>">
							<?php wp_nonce_field( 'esm_help_network' ); ?>
							<input type="hidden" name="request_id" value="<?php echo esc_attr( $row->id ); ?>">
							<input type="hidden" name="return_tab" value="<?php echo esc_attr( $tab ); ?>">
							<input type="hidden" name="return_paged" value="<?php echo esc_attr( $result['page'] ); ?>">
							<input type="hidden" name="return_search" value="<?php echo esc_attr( $search ); ?>">
							<select name="status" style="width:100%;margin-bottom:6px;">
								<?php foreach ( self::statuses() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<textarea name="admin_note" rows="2" style="width:100%;" placeholder="<?php esc_attr_e( 'Support note (optional)', 'ecommerce-saas-manager' ); ?>"><?php echo esc_textarea( (string) $row->admin_note ); ?></textarea>
							<button type="submit" name="esm_help_network_action" value="update" class="button button-primary button-small" style="margin-top:6px;"><?php esc_html_e( 'Update', 'ecommerce-saas-manager' ); ?></button>
							<a class="button button-small" style="margin-top:6px;" href="mailto:<?php echo esc_attr( $row->email ); ?>?subject=<?php echo esc_attr( rawurlencode( 'Re: ' . $row->subject ) ); ?>"><?php esc_html_e( 'Reply Email', 'ecommerce-saas-manager' ); ?></a>
						</form>
						<form method="post" action="<?php echo esc_url( $base_url ); ?>" class="esm-help-delete-form" style="margin-top:6px;">
							<?php wp_nonce_field( 'esm_help_network' ); ?>
							<input type="hidden" name="request_id" value="<?php echo esc_attr( $row->id ); ?>">
							<input type="hidden" name="return_tab" value="<?php echo esc_attr( $tab ); ?>">
							<input type="hidden" name="return_paged" value="<?php echo esc_attr( $result['page'] ); ?>">
							<input type="hidden" name="return_search" value="<?php echo esc_attr( $search ); ?>">
							<button type="submit" name="esm_help_network_action" value="delete" class="button button-small button-link-delete esm-help-delete-open" aria-haspopup="dialog" aria-controls="esm-help-delete-modal" data-request-label="<?php echo esc_attr( '#' . $row->id . ' ' . $row->subject ); ?>"><?php esc_html_e( 'Delete', 'ecommerce-saas-manager' ); ?></button>
						</form>
					</td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php if ( $result['pages'] > 1 || $result['total'] > 0 ) : ?>
		<div class="tablenav bottom"><div class="tablenav-pages">
			<span class="displaying-num"><?php echo esc_html( sprintf( /* translators: %s: request count. */ __( '%s requests', 'ecommerce-saas-manager' ), number_format_i18n( $result['total'] ) ) ); ?></span>
			<?php
			$page_args = array_merge( $list_args, array( 'status' => $tab ) );
			if ( '' !== $search ) {
				$page_args['s'] = $search;
			}
			if ( $result['page'] > 1 ) :
				?>
				<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $page_args, array( 'paged' => $result['page'] - 1 ) ), $base_url ) ); ?>">&lsaquo; <?php esc_html_e( 'Previous', 'ecommerce-saas-manager' ); ?></a>
			<?php endif; ?>
			<span class="paging-input"><?php echo esc_html( $result['page'] ); ?> <?php esc_html_e( 'of', 'ecommerce-saas-manager' ); ?> <?php echo esc_html( $result['pages'] ); ?></span>
			<?php if ( $result['page'] < $result['pages'] ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $page_args, array( 'paged' => $result['page'] + 1 ) ), $base_url ) ); ?>"><?php esc_html_e( 'Next', 'ecommerce-saas-manager' ); ?> &rsaquo;</a>
			<?php endif; ?>
		</div></div>
		<?php endif; ?>
		<?php if ( $is_network ) : ?>
		<div id="esm-help-delete-modal" class="esm-help-delete-modal" hidden>
			<div class="esm-help-delete-modal__backdrop" data-esm-help-delete-cancel></div>
			<div class="esm-help-delete-modal__card" role="dialog" aria-modal="true" aria-labelledby="esm-help-delete-modal-title" aria-describedby="esm-help-delete-modal-message">
				<h2 id="esm-help-delete-modal-title"><?php esc_html_e( 'Delete help request?', 'ecommerce-saas-manager' ); ?></h2>
				<p id="esm-help-delete-modal-message"><?php esc_html_e( 'Delete this help request?', 'ecommerce-saas-manager' ); ?></p>
				<div class="esm-help-delete-modal__actions">
					<button type="button" class="button" data-esm-help-delete-cancel><?php esc_html_e( 'Cancel', 'ecommerce-saas-manager' ); ?></button>
					<button type="button" class="button button-primary esm-help-delete-confirm"><?php esc_html_e( 'Delete', 'ecommerce-saas-manager' ); ?></button>
				</div>
			</div>
		</div>
		<?php endif; ?>
		<?php
	}
}
