<?php
/**
 * Activity / email Logs admin page (Network Admin > System
 * Manager > Logs, v1.20.5).
 *
 * One list over the existing network log tables
 * (saas_system_logs + saas_audit_logs): email sent/failed with
 * to/subject/template/time/error, plus key activity — account
 * created, website created, trial started/expired, payment
 * success/failed, invoices, SMTP settings. Category filter
 * pills (All | Email | Account | Website | Trial | Payment),
 * search, server-side pagination, shared admin design.
 *
 * Failed emails get a Resend button (re-renders the current
 * template with the logged placeholders + a fresh signed Pay
 * link; the token itself is never logged). Logs auto-delete
 * after 30 days on the daily billing cron; manual Delete
 * (per row), Delete older than 30 days and Clear all buttons
 * ask for confirmation first.
 *
 * @package EcommerceSaasManager\Modules\Logs
 */

namespace EcommerceSaasManager\Modules\Logs;

use EcommerceSaasManager\Modules\Email\BillingNotifier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logs admin page.
 */
class LogsAdminPage {

	const PAGE_SLUG = 'saas-logs';

	/**
	 * Retention: logs older than this are auto-deleted daily.
	 */
	const RETENTION_DAYS = 30;

	/**
	 * Rows per page.
	 */
	const PER_PAGE = 20;

	/**
	 * Email notifier (resend failed emails).
	 *
	 * @var BillingNotifier|null
	 */
	private $notifier;

	/**
	 * Constructor.
	 *
	 * @param BillingNotifier|null $notifier Email notifier.
	 */
	public function __construct( $notifier = null ) {
		$this->notifier = $notifier;
	}

	/**
	 * Category filters: slug => [label, event_type LIKE patterns].
	 *
	 * @return array
	 */
	public static function categories() {
		return array(
			'all'     => array( __( 'All', 'ecommerce-saas-manager' ), array() ),
			'email'   => array( __( 'Email', 'ecommerce-saas-manager' ), array( 'email.%' ) ),
			'account' => array( __( 'Account', 'ecommerce-saas-manager' ), array( 'owner.%' ) ),
			'website' => array( __( 'Website', 'ecommerce-saas-manager' ), array( 'website.%', 'provisioning.%', 'store.%' ) ),
			'trial'   => array( __( 'Trial', 'ecommerce-saas-manager' ), array( 'subscription.trial%', 'subscription.created' ) ),
			'payment' => array(
				__( 'Payment', 'ecommerce-saas-manager' ),
				array( 'subscription.payment%', 'subscription.activated', 'subscription.suspended%', 'subscription.expired', 'invoice.%', 'payment.%', 'stripe.%', 'manual_payment%' ),
			),
		);
	}

	/**
	 * Delete logs older than the retention window (daily cron).
	 *
	 * @return int Rows deleted.
	 */
	public static function prune_old_logs() {
		global $wpdb;
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - ( self::RETENTION_DAYS * DAY_IN_SECONDS ) );
		$deleted = 0;
		foreach ( array( 'saas_system_logs', 'saas_audit_logs' ) as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table names only.
			$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->base_prefix}{$table} WHERE created_at < %s", $cutoff ) );
			$deleted += false === $result ? 0 : (int) $result;
		}
		return $deleted;
	}

	/**
	 * Handle Resend / Delete / Clear POST actions. admin_init.
	 */
	public function handle_actions() {
		if ( empty( $_POST['esm_log_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['esm_log_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
		if ( ! in_array( $action, array( 'resend', 'delete', 'delete_old', 'clear_all' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage logs.', 'ecommerce-saas-manager' ) );
		}
		global $wpdb;

		$back_args = array( 'page' => self::PAGE_SLUG );
		foreach ( array( 'category', 's' ) as $key ) {
			if ( isset( $_POST[ 'esm_log_' . $key ] ) ) {
				$back_args[ $key ] = sanitize_text_field( wp_unslash( $_POST[ 'esm_log_' . $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below; display filter only.
			}
		}
		$back = add_query_arg( $back_args, network_admin_url( 'admin.php' ) );

		if ( 'clear_all' === $action ) {
			check_admin_referer( 'esm_logs_clear_all' );
			$wpdb->query( "DELETE FROM {$wpdb->base_prefix}saas_system_logs" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed table name only.
			$wpdb->query( "DELETE FROM {$wpdb->base_prefix}saas_audit_logs" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed table name only.
			wp_safe_redirect( add_query_arg( 'esm_log_notice', 'cleared', $back ) );
			exit;
		}
		if ( 'delete_old' === $action ) {
			check_admin_referer( 'esm_logs_delete_old' );
			self::prune_old_logs();
			wp_safe_redirect( add_query_arg( 'esm_log_notice', 'old_deleted', $back ) );
			exit;
		}

		$source = isset( $_POST['esm_log_source'] ) ? sanitize_key( wp_unslash( $_POST['esm_log_source'] ) ) : '';
		$log_id = isset( $_POST['esm_log_id'] ) ? absint( $_POST['esm_log_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
		$table  = 'audit' === $source ? 'saas_audit_logs' : 'saas_system_logs';

		if ( 'delete' === $action ) {
			check_admin_referer( 'esm_log_delete_' . $source . '_' . $log_id );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name only.
			$wpdb->delete( $wpdb->base_prefix . $table, array( 'id' => $log_id ), array( '%d' ) );
			wp_safe_redirect( add_query_arg( 'esm_log_notice', 'deleted', $back ) );
			exit;
		}

		// Resend a failed email.
		check_admin_referer( 'esm_log_resend_' . $source . '_' . $log_id );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name only.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->base_prefix}{$table} WHERE id = %d", $log_id ) );
		$context = $row && ! empty( $row->context_json ) ? json_decode( $row->context_json, true ) : null;
		$sent    = $this->notifier && is_array( $context )
			? $this->notifier->resend_from_log( $context ) : false;
		wp_safe_redirect( add_query_arg( 'esm_log_notice', $sent ? 'resent' : 'resend_failed', $back ) );
		exit;
	}

	/**
	 * Render the Logs page.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to view logs.', 'ecommerce-saas-manager' ) );
		}
		global $wpdb;

		$categories = self::categories();
		$category   = isset( $_GET['category'] ) ? sanitize_key( wp_unslash( $_GET['category'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		if ( ! isset( $categories[ $category ] ) ) {
			$category = 'all';
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint sanitizes.

		list( $where, $params ) = $this->build_where( $category, $search );

		$union = "(SELECT 'system' AS source, id, event_type, severity, message, context_json, created_at FROM {$wpdb->base_prefix}saas_system_logs {$where})"
			. " UNION ALL (SELECT 'audit' AS source, id, event_type, severity, message, context_json, created_at FROM {$wpdb->base_prefix}saas_audit_logs {$where})";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built in build_where(), values prepared here.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ({$union}) AS esm_logs", array_merge( $params, $params ) ) );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( $paged, $pages );

		$query_params   = array_merge( $params, $params );
		$query_params[] = self::PER_PAGE;
		$query_params[] = ( $paged - 1 ) * self::PER_PAGE;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built in build_where(), values prepared here.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM ({$union}) AS esm_logs ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				$query_params
			)
		);
		$rows = is_array( $rows ) ? $rows : array();

		echo '<div class="wrap esm-design-page esm-logs" data-esm-noun="logs">';
		echo '<h1>' . esc_html__( 'Logs', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_notice();

		// Search + retention actions.
		echo '<div class="esm-design-toolbar esm-logs-toolbar" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 12px;">';
		echo '<label class="esm-design-filter-select"><span class="screen-reader-text">' . esc_html__( 'Filter logs', 'ecommerce-saas-manager' ) . '</span>';
		echo '<select id="esm-log-filter" aria-label="' . esc_attr__( 'Filter logs', 'ecommerce-saas-manager' ) . '">';
		foreach ( $categories as $slug => $definition ) {
			$url = add_query_arg(
				array_filter(
					array(
						'page'     => self::PAGE_SLUG,
						'category' => 'all' === $slug ? '' : $slug,
						's'        => $search,
					)
				),
				network_admin_url( 'admin.php' )
			);
			printf(
				'<option value="%s"%s>%s</option>',
				esc_url( $url ),
				$slug === $category ? ' selected' : '',
				esc_html( $definition[0] )
			);
		}
		echo '</select></label>';
		echo '<form method="get" action="' . esc_url( network_admin_url( 'admin.php' ) ) . '" style="display:flex;gap:6px;">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE_SLUG ) . '">';
		if ( 'all' !== $category ) {
			echo '<input type="hidden" name="category" value="' . esc_attr( $category ) . '">';
		}
		printf(
			'<input type="search" name="s" value="%s" placeholder="%s">',
			esc_attr( $search ),
			esc_attr__( 'Search email, event, message…', 'ecommerce-saas-manager' )
		);
		echo '<button type="submit" class="button">' . esc_html__( 'Search', 'ecommerce-saas-manager' ) . '</button></form>';
		printf(
			'<span class="description">%s</span>',
			esc_html(
				sprintf(
					/* translators: 1: log count, 2: retention days. */
					__( '%1$s logs · auto-delete after %2$d days', 'ecommerce-saas-manager' ),
					number_format_i18n( $total ),
					self::RETENTION_DAYS
				)
			)
		);
		echo '<span style="margin-left:auto;display:flex;gap:6px;">';
		$this->action_button( 'delete_old', 'esm_logs_delete_old', __( 'Delete older than 30 days', 'ecommerce-saas-manager' ), __( 'Delete all logs older than 30 days?', 'ecommerce-saas-manager' ), $category, $search );
		$this->action_button( 'clear_all', 'esm_logs_clear_all', __( 'Clear all logs', 'ecommerce-saas-manager' ), __( 'Clear ALL logs? This cannot be undone.', 'ecommerce-saas-manager' ), $category, $search );
		echo '</span></div>';

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Time', 'Event', 'Detail', 'Status', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No logs yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$this->render_row( $row, $category, $search );
		}
		echo '</tbody></table>';

		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg(
							array_filter(
								array(
									'page'     => self::PAGE_SLUG,
									'category' => 'all' === $category ? '' : $category,
									's'        => $search,
								)
							),
							network_admin_url( 'admin.php' )
						) . '&paged=%#%',
						'format'    => '',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => '‹',
						'next_text' => '›',
					)
				)
			);
			echo '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * WHERE clause + params shared by both log tables.
	 *
	 * @param string $category Category slug.
	 * @param string $search Search text.
	 * @return array{0:string,1:array}
	 */
	private function build_where( $category, $search ) {
		global $wpdb;
		$conditions = array();
		$params     = array();

		$patterns = self::categories()[ $category ][1];
		if ( $patterns ) {
			$likes = array();
			foreach ( $patterns as $pattern ) {
				$likes[]  = 'event_type LIKE %s';
				$params[] = $pattern;
			}
			$conditions[] = '(' . implode( ' OR ', $likes ) . ')';
		}
		if ( '' !== $search ) {
			$like         = '%' . $wpdb->esc_like( $search ) . '%';
			$conditions[] = '(event_type LIKE %s OR message LIKE %s OR context_json LIKE %s)';
			$params[]     = $like;
			$params[]     = $like;
			$params[]     = $like;
		}
		$where = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';
		return array( $where, $params );
	}

	/**
	 * One log row.
	 *
	 * @param object $row Log row.
	 * @param string $category Current filter (kept after actions).
	 * @param string $search Current search.
	 */
	private function render_row( $row, $category, $search ) {
		$context = ! empty( $row->context_json ) ? json_decode( $row->context_json, true ) : array();
		$context = is_array( $context ) ? $context : array();
		$is_email = 0 === strpos( (string) $row->event_type, 'email.' );
		$failed   = 'email.failed' === $row->event_type
			|| in_array( $row->severity, array( 'error', 'critical' ), true );

		echo '<tr>';
		echo '<td>' . esc_html( $row->created_at ) . '</td>';
		echo '<td><strong>' . esc_html( $row->event_type ) . '</strong></td>';
		echo '<td>';
		if ( $is_email ) {
			if ( ! empty( $context['to'] ) ) {
				echo '<strong>' . esc_html( $context['to'] ) . '</strong><br>';
			}
			echo esc_html( ! empty( $context['subject'] ) ? $context['subject'] : $row->message );
			if ( ! empty( $context['template'] ) ) {
				echo '<br><code>' . esc_html( $context['template'] ) . '</code>';
			}
			if ( ! empty( $context['error'] ) ) {
				echo '<br><span style="color:#b32d2e;">' . esc_html( $context['error'] ) . '</span>';
			}
		} else {
			echo esc_html( $row->message );
			$detail = array();
			foreach ( array( 'owner_id', 'user_id', 'store_id', 'subscription_id', 'payment_id', 'invoice_id', 'plan_id' ) as $key ) {
				if ( ! empty( $context[ $key ] ) ) {
					$detail[] = $key . ' ' . (int) $context[ $key ];
				}
			}
			if ( $detail ) {
				echo '<br><span class="description">' . esc_html( implode( ' · ', $detail ) ) . '</span>';
			}
		}
		echo '</td>';
		echo '<td><span class="esm-design-badge ' . ( $failed ? 'is-off' : 'is-on' ) . '">'
			. esc_html( $is_email ? ( $failed ? __( 'Failed', 'ecommerce-saas-manager' ) : __( 'Sent', 'ecommerce-saas-manager' ) ) : ucfirst( $row->severity ) )
			. '</span></td>';
		echo '<td>';
		if ( 'email.failed' === $row->event_type && $this->notifier ) {
			$this->row_button( 'resend', $row, __( 'Resend', 'ecommerce-saas-manager' ), '', $category, $search, true );
			echo ' ';
		}
		$this->row_button( 'delete', $row, __( 'Delete', 'ecommerce-saas-manager' ), __( 'Delete this log entry?', 'ecommerce-saas-manager' ), $category, $search, false );
		echo '</td></tr>';
	}

	/**
	 * Per-row action form button.
	 *
	 * @param string $action resend|delete.
	 * @param object $row Log row.
	 * @param string $label Button label.
	 * @param string $confirm Confirm text ('' = none).
	 * @param string $category Current filter.
	 * @param string $search Current search.
	 * @param bool   $primary Primary styling.
	 */
	private function row_button( $action, $row, $label, $confirm, $category, $search, $primary ) {
		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '" class="esm-inline-form" style="display:inline;">';
		wp_nonce_field( 'esm_log_' . $action . '_' . $row->source . '_' . (int) $row->id );
		echo '<input type="hidden" name="esm_log_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="esm_log_source" value="' . esc_attr( $row->source ) . '">';
		echo '<input type="hidden" name="esm_log_id" value="' . esc_attr( (int) $row->id ) . '">';
		echo '<input type="hidden" name="esm_log_category" value="' . esc_attr( $category ) . '">';
		echo '<input type="hidden" name="esm_log_s" value="' . esc_attr( $search ) . '">';
		printf(
			'<button type="submit" class="button button-small%s"%s>%s</button>',
			$primary ? ' button-primary' : '',
			'' !== $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '',
			esc_html( $label )
		);
		echo '</form>';
	}

	/**
	 * Toolbar action form button (delete old / clear all).
	 *
	 * @param string $action delete_old|clear_all.
	 * @param string $nonce Nonce action.
	 * @param string $label Button label.
	 * @param string $confirm Confirm text.
	 * @param string $category Current filter.
	 * @param string $search Current search.
	 */
	private function action_button( $action, $nonce, $label, $confirm, $category, $search ) {
		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '" class="esm-inline-form" style="display:inline;">';
		wp_nonce_field( $nonce );
		echo '<input type="hidden" name="esm_log_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="esm_log_category" value="' . esc_attr( $category ) . '">';
		echo '<input type="hidden" name="esm_log_s" value="' . esc_attr( $search ) . '">';
		printf(
			'<button type="submit" class="button button-small" data-confirm="%s">%s</button>',
			esc_attr( $confirm ),
			esc_html( $label )
		);
		echo '</form>';
	}

	/**
	 * Action result notice.
	 */
	private function render_notice() {
		$notice = isset( $_GET['esm_log_notice'] ) ? sanitize_key( wp_unslash( $_GET['esm_log_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
		$map    = array(
			'resent'        => array( 'success', __( 'Email resent. Check the newest log entry for the result.', 'ecommerce-saas-manager' ) ),
			'resend_failed' => array( 'error', __( 'Resend failed. Check SMTP settings and the newest log entry error.', 'ecommerce-saas-manager' ) ),
			'deleted'       => array( 'success', __( 'Log entry deleted.', 'ecommerce-saas-manager' ) ),
			'old_deleted'   => array( 'success', __( 'Logs older than 30 days deleted.', 'ecommerce-saas-manager' ) ),
			'cleared'       => array( 'success', __( 'All logs cleared.', 'ecommerce-saas-manager' ) ),
		);
		if ( isset( $map[ $notice ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $map[ $notice ][0] ) . ' is-dismissible"><p>'
				. esc_html( $map[ $notice ][1] ) . '</p></div>';
		}
	}
}
