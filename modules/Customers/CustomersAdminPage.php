<?php
/**
 * Customers admin page (Network Admin > eCommerce SaaS Manager >
 * Customers).
 *
 * Per-site customer counts across the network, plus a searchable
 * customer list for a selected store with deactivate/reactivate
 * actions. Customers live in each store's own tables (Option A);
 * this page only reads the selected site's tables.
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

use EcommerceSaasManager\Modules\Payments\BillingAdminTrait;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customers admin page.
 */
class CustomersAdminPage {

	use BillingAdminTrait;

	const PAGE_SLUG = 'saas-customers';

	/**
	 * Auth service.
	 *
	 * @var CustomerAuthService
	 */
	private $auth;

	/**
	 * Capabilities service.
	 *
	 * @var Capabilities
	 */
	private $capabilities;

	/**
	 * Constructor.
	 *
	 * @param CustomerAuthService $auth Auth service.
	 * @param Capabilities        $capabilities Capabilities service.
	 */
	public function __construct( CustomerAuthService $auth, Capabilities $capabilities ) {
		$this->auth         = $auth;
		$this->capabilities = $capabilities;
	}

	/**
	 * Admin URL for this page.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg(
			array_merge( array( 'page' => self::PAGE_SLUG ), $args ),
			network_admin_url( 'admin.php' )
		);
	}

	/**
	 * Whether the current user may manage customers network-wide.
	 *
	 * @return bool
	 */
	private function current_user_can_manage() {
		return current_user_can( 'manage_network' )
			|| $this->capabilities->can_manage_platform()
			|| current_user_can( Capabilities::MANAGE_OWNERS );
	}

	/**
	 * Die unless the current user may manage customers.
	 */
	private function require_manager() {
		if ( ! $this->current_user_can_manage() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage customers.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Handle deactivate/reactivate POST actions on admin_init.
	 */
	public function handle_actions() {
		if ( ! isset( $_REQUEST['page'] ) || self::PAGE_SLUG !== sanitize_key( wp_unslash( $_REQUEST['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
			return;
		}
		if ( empty( $_POST['esm_customer_action'] ) ) {
			return;
		}
		$this->require_manager();

		$action      = sanitize_key( wp_unslash( $_POST['esm_customer_action'] ) );
		$blog_id     = isset( $_POST['blog_id'] ) ? absint( $_POST['blog_id'] ) : 0;
		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;

		if ( ! in_array( $action, array( 'deactivate', 'reactivate' ), true ) || $blog_id <= 0 || $customer_id <= 0 ) {
			return;
		}

		check_admin_referer( 'esm_customer_status_' . $blog_id . '_' . $customer_id );

		$status = 'deactivate' === $action ? 'inactive' : 'active';
		$result = $this->auth->set_customer_status( $blog_id, $customer_id, $status );

		$back = array( 'blog_id' => $blog_id );
		foreach ( array( 'search', 'status', 'paged' ) as $key ) {
			if ( ! empty( $_POST[ 'return_' . $key ] ) ) {
				$back[ $key ] = sanitize_text_field( wp_unslash( $_POST[ 'return_' . $key ] ) );
			}
		}

		$this->redirect_with_notice(
			self::url( $back ),
			is_wp_error( $result ),
			is_wp_error( $result )
				? $result->get_error_message()
				: ( 'inactive' === $status
					? __( 'Customer deactivated. Their sessions were revoked.', 'ecommerce-saas-manager' )
					: __( 'Customer reactivated.', 'ecommerce-saas-manager' ) )
		);
	}

	/**
	 * Render site counts + selected site's customers.
	 */
	public function render() {
		$this->require_manager();

		$selected_blog_id = isset( $_GET['blog_id'] ) ? absint( $_GET['blog_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.

		echo '<div class="wrap esm-customers" data-esm-noun="websites">';
		echo '<h1>' . esc_html__( 'Customers', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_notice();
		echo '<p class="description">' . esc_html__( 'Each store has its own independent customer database. The same email can be a customer of many stores with different passwords and orders.', 'ecommerce-saas-manager' ) . '</p>';

		$this->render_sites_table( $selected_blog_id );

		if ( $selected_blog_id > 0 ) {
			$this->render_customers_table( $selected_blog_id );
		}

		echo '</div>';
	}

	/**
	 * Per-site customer counts.
	 *
	 * @param int $selected_blog_id Currently selected site.
	 */
	private function render_sites_table( $selected_blog_id ) {
		$sites = get_sites( array( 'number' => 200 ) );

		echo '<h2>' . esc_html__( 'Customers by Website', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Website', 'Domain', 'Site ID', 'Customers', 'Active', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( empty( $sites ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No websites yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}

		foreach ( $sites as $site ) {
			$blog_id    = (int) $site->blog_id;
			$name       = get_blog_option( $blog_id, 'blogname', '' );
			$installed  = CustomerTables::is_installed( $blog_id );
			$repository = $this->auth->repository( $blog_id );

			echo '<tr' . ( $blog_id === $selected_blog_id ? ' class="esm-selected-row"' : '' ) . '>';
			echo '<td><strong>' . esc_html( $name ? $name : $site->domain ) . '</strong>'
				. ( is_main_site( $blog_id ) ? ' <span class="description">(' . esc_html__( 'main site', 'ecommerce-saas-manager' ) . ')</span>' : '' )
				. '</td>';
			echo '<td>' . esc_html( $site->domain . $site->path ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $blog_id ) ) . '</td>';
			if ( $installed ) {
				echo '<td>' . esc_html( number_format_i18n( $repository->count_customers() ) ) . '</td>';
				echo '<td>' . esc_html( number_format_i18n( $repository->count_customers( array( 'status' => 'active' ) ) ) ) . '</td>';
			} else {
				echo '<td colspan="2"><span class="description">' . esc_html__( 'Customer tables not installed yet', 'ecommerce-saas-manager' ) . '</span></td>';
			}
			echo '<td><a class="button button-secondary" href="' . esc_url( self::url( array( 'blog_id' => $blog_id ) ) ) . '">'
				. esc_html__( 'View Customers', 'ecommerce-saas-manager' ) . '</a></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		if ( count( $sites ) >= 200 ) {
			echo '<p class="description">' . esc_html__( 'Showing the first 200 websites.', 'ecommerce-saas-manager' ) . '</p>';
		}
	}

	/**
	 * Searchable customer list for one site.
	 *
	 * @param int $blog_id Site ID.
	 */
	private function render_customers_table( $blog_id ) {
		$name = get_blog_option( $blog_id, 'blogname', '' );
		echo '<h2>' . esc_html(
			sprintf(
				/* translators: %s: website name. */
				__( 'Customers — %s', 'ecommerce-saas-manager' ),
				$name ? $name : (string) $blog_id
			)
		) . '</h2>';

		if ( ! CustomerTables::is_installed( $blog_id ) ) {
			echo '<p>' . esc_html__( 'Customer tables are not installed for this website yet. They are created during provisioning or on first customer sign-up.', 'ecommerce-saas-manager' ) . '</p>';
			return;
		}

		$search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$per_page = 50;

		$args = array(
			'search' => $search,
			'status' => in_array( $status, array( 'active', 'inactive' ), true ) ? $status : '',
			'limit'  => $per_page,
			'offset' => ( $paged - 1 ) * $per_page,
		);

		$repository = $this->auth->repository( $blog_id );
		$total      = $repository->count_customers( $args );
		$customers  = $repository->list_customers( $args );

		// Search / filter form.
		echo '<form method="get" action="' . esc_url( network_admin_url( 'admin.php' ) ) . '" class="esm-filter-form">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE_SLUG ) . '">';
		echo '<input type="hidden" name="blog_id" value="' . esc_attr( $blog_id ) . '">';
		echo '<input type="search" name="search" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search email, name or phone', 'ecommerce-saas-manager' ) . '">';
		echo '<select name="status">';
		foreach ( array(
			''         => __( 'All statuses', 'ecommerce-saas-manager' ),
			'active'   => __( 'Active', 'ecommerce-saas-manager' ),
			'inactive' => __( 'Inactive', 'ecommerce-saas-manager' ),
		) as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				selected( $status, $value, false ),
				esc_html( $label )
			);
		}
		echo '</select> ';
		submit_button( __( 'Filter', 'ecommerce-saas-manager' ), 'secondary', 'submit', false );
		echo '</form>';

		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: number of customers. */
				__( '%s customer(s) found.', 'ecommerce-saas-manager' ),
				number_format_i18n( $total )
			)
		) . '</p>';

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'ID', 'Email', 'Name', 'Phone', 'Status', 'Email Verified', 'Orders', 'Last Login', 'Registered', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( empty( $customers ) ) {
			echo '<tr><td colspan="10">' . esc_html__( 'No customers found.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}

		foreach ( $customers as $customer ) {
			$full_name = trim( $customer->first_name . ' ' . $customer->last_name );
			if ( '' === $full_name ) {
				$full_name = $customer->display_name;
			}

			echo '<tr>';
			echo '<td>' . esc_html( number_format_i18n( (int) $customer->id ) ) . '</td>';
			echo '<td><strong>' . esc_html( $customer->email ) . '</strong></td>';
			echo '<td>' . esc_html( $full_name ) . '</td>';
			echo '<td>' . esc_html( $customer->phone ) . '</td>';
			echo '<td>' . $this->status_label( $customer->status ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . ( $customer->email_verified_at
				? esc_html__( 'Yes', 'ecommerce-saas-manager' ) . ' <span class="description">(' . esc_html( $customer->email_verified_at ) . ')</span>'
				: esc_html__( 'No', 'ecommerce-saas-manager' ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( isset( $customer->orders_count ) ? (int) $customer->orders_count : 0 ) ) . '</td>';
			echo '<td>' . $this->date_label( $customer->last_login_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->date_label( $customer->created_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>';
			$action = 'active' === $customer->status ? 'deactivate' : 'reactivate';
			echo '<form method="post" action="' . esc_url( self::url() ) . '" class="esm-inline-form">';
			wp_nonce_field( 'esm_customer_status_' . $blog_id . '_' . (int) $customer->id );
			echo '<input type="hidden" name="esm_customer_action" value="' . esc_attr( $action ) . '">';
			echo '<input type="hidden" name="blog_id" value="' . esc_attr( $blog_id ) . '">';
			echo '<input type="hidden" name="customer_id" value="' . esc_attr( (int) $customer->id ) . '">';
			echo '<input type="hidden" name="return_search" value="' . esc_attr( $search ) . '">';
			echo '<input type="hidden" name="return_status" value="' . esc_attr( $status ) . '">';
			echo '<input type="hidden" name="return_paged" value="' . esc_attr( $paged ) . '">';
			submit_button(
				'deactivate' === $action
					? __( 'Deactivate', 'ecommerce-saas-manager' )
					: __( 'Reactivate', 'ecommerce-saas-manager' ),
				'secondary small',
				'submit',
				false
			);
			echo '</form></td></tr>';
		}

		echo '</tbody></table>';

		// Pagination.
		$total_pages = (int) ceil( $total / $per_page );
		if ( $total_pages > 1 ) {
			echo '<p class="esm-pagination">';
			for ( $page = 1; $page <= $total_pages; $page++ ) {
				$url = self::url(
					array(
						'blog_id' => $blog_id,
						'search'  => $search,
						'status'  => $status,
						'paged'   => $page,
					)
				);
				if ( $page === $paged ) {
					echo '<strong>' . esc_html( number_format_i18n( $page ) ) . '</strong> ';
				} else {
					echo '<a href="' . esc_url( $url ) . '">' . esc_html( number_format_i18n( $page ) ) . '</a> ';
				}
			}
			echo '</p>';
		}
	}
}
