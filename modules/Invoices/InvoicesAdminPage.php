<?php
/**
 * Invoices admin page (Network Admin > eCommerce SaaS Manager >
 * Invoices), spec section 31.
 *
 * Invoice list with status filters and a detail view with line
 * items and totals. Emailing records the
 * ecommerce_saas_manager_invoice_email_requested hook; template
 * sending arrives in Phase 8.
 *
 * @package EcommerceSaasManager\Modules\Invoices
 */

namespace EcommerceSaasManager\Modules\Invoices;

use EcommerceSaasManager\Modules\Payments\BillingAdminTrait;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invoices admin page.
 */
class InvoicesAdminPage {

	use BillingAdminTrait;

	const PAGE_SLUG = 'saas-invoices';

	/**
	 * Invoice service.
	 *
	 * @var InvoiceService
	 */
	private $service;

	/**
	 * Subscription service (capability checks).
	 *
	 * @var SubscriptionService
	 */
	private $subscriptions;

	/**
	 * Constructor.
	 *
	 * @param InvoiceService      $service Invoice service.
	 * @param SubscriptionService $subscriptions Subscription service.
	 */
	public function __construct( InvoiceService $service, SubscriptionService $subscriptions ) {
		$this->service       = $service;
		$this->subscriptions = $subscriptions;
	}

	/**
	 * Admin URL for this page.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		// Invoices is a tab on the Subscriptions page, not a
		// left-menu page (v1.20.108); every link/form/filter
		// lands on that tab.
		return add_query_arg(
			array_merge(
				array(
					'page' => 'saas-subscriptions',
					'tab'  => 'invoices',
				),
				$args
			),
			network_admin_url( 'admin.php' )
		);
	}

	/**
	 * Handle invoice POST actions on admin_init.
	 */
	public function handle_actions() {
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		if ( self::PAGE_SLUG !== $page && 'saas-subscriptions' !== $page ) {
			return;
		}
		if ( empty( $_POST['esm_invoice_action'] ) ) {
			return;
		}
		$this->require_billing_manager();

		$action     = sanitize_key( wp_unslash( $_POST['esm_invoice_action'] ) );
		$invoice_id = isset( $_POST['invoice_id'] ) ? absint( $_POST['invoice_id'] ) : 0;
		check_admin_referer( 'esm_invoice_' . $action . '_' . $invoice_id );

		if ( 'email' === $action ) {
			$result = $this->service->email_invoice( $invoice_id );
			$this->redirect_with_notice(
				self::url( array( 'invoice_id' => $invoice_id ) ),
				is_wp_error( $result ),
				is_wp_error( $result )
					? $result->get_error_message()
					: __( 'Invoice email requested. Template sending arrives in Phase 8; the request was recorded.', 'ecommerce-saas-manager' )
			);
		}

		if ( 'mark_paid' === $action ) {
			$result = $this->service->mark_paid( $invoice_id );
			$this->redirect_with_notice(
				self::url( array( 'invoice_id' => $invoice_id ) ),
				is_wp_error( $result ) || false === $result,
				is_wp_error( $result ) ? $result->get_error_message() : __( 'Invoice marked paid.', 'ecommerce-saas-manager' )
			);
		}

		if ( 'void' === $action ) {
			$result = $this->service->repository()->update(
				$invoice_id,
				array(
					'status'    => 'void',
					'voided_at' => current_time( 'mysql' ),
				)
			);
			$this->redirect_with_notice(
				self::url( array( 'invoice_id' => $invoice_id ) ),
				false === $result,
				__( 'Invoice voided.', 'ecommerce-saas-manager' )
			);
		}
	}

	/**
	 * Render list or detail.
	 */
	public function render() {
		$this->require_billing_manager();
		echo '<div class="wrap esm-invoices" data-esm-noun="invoices">';
		echo '<h1>' . esc_html__( 'Invoices', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_notice();
		$this->render_tab();
		echo '</div>';
	}

	/**
	 * Render inside the Subscriptions > Invoices tab
	 * (v1.20.108): no wrap/heading/notice of its own.
	 */
	public function render_tab() {
		$this->require_billing_manager();

		$invoice_id = isset( $_GET['invoice_id'] ) ? absint( $_GET['invoice_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( $invoice_id > 0 ) {
			$this->render_detail( $invoice_id );
			return;
		}
		$this->render_list();
	}

	/**
	 * Invoice list with status filters.
	 */
	private function render_list() {
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$args = array( 'limit' => 200 );
		if ( in_array( $status, array( 'paid', 'unpaid', 'overdue', 'refunded', 'void' ), true ) ) {
			$args['status'] = $status;
		}
		$invoices = $this->service->repository()->list_invoices( $args );

		echo '<label class="esm-design-filter-select"><span class="screen-reader-text">' . esc_html__( 'Filter invoices', 'ecommerce-saas-manager' ) . '</span>';
		echo '<select id="esm-invoice-filter" aria-label="' . esc_attr__( 'Filter invoices', 'ecommerce-saas-manager' ) . '">';
		$filters = array(
			''         => __( 'All', 'ecommerce-saas-manager' ),
			'paid'     => __( 'Paid', 'ecommerce-saas-manager' ),
			'unpaid'   => __( 'Unpaid', 'ecommerce-saas-manager' ),
			'overdue'  => __( 'Overdue', 'ecommerce-saas-manager' ),
			'refunded' => __( 'Refunded', 'ecommerce-saas-manager' ),
			'void'     => __( 'Void', 'ecommerce-saas-manager' ),
		);
		foreach ( $filters as $key => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_url( self::url( '' === $key ? array() : array( 'status' => $key ) ) ),
				$status === $key ? ' selected' : '',
				esc_html( $label )
			);
		}
		echo '</select></label>';

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Number', 'Owner', 'Subscription', 'Total', 'Paid', 'Due', 'Status', 'Provider', 'Issued', 'Due Date' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $invoices ) ) {
			echo '<tr><td colspan="10">' . esc_html__( 'No invoices found.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $invoices as $invoice ) {
			echo '<tr>';
			printf(
				'<td><strong><a href="%s">%s</a></strong></td>',
				esc_url( self::url( array( 'invoice_id' => (int) $invoice->id ) ) ),
				esc_html( $invoice->invoice_number )
			);
			echo '<td>' . $this->owner_label( $invoice->owner_id ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . ( $invoice->subscription_id ? '#' . esc_html( number_format_i18n( (int) $invoice->subscription_id ) ) : '—' ) . '</td>';
			echo '<td>' . $this->money( $invoice->total, $invoice->currency ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->money( $invoice->amount_paid, $invoice->currency ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->money( $invoice->amount_due, $invoice->currency ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->status_label( $invoice->status ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . esc_html( $invoice->provider ) . '</td>';
			echo '<td>' . $this->date_label( $invoice->issued_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->date_label( $invoice->due_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Invoice detail with line items and totals.
	 *
	 * @param int $invoice_id Invoice ID.
	 */
	private function render_detail( $invoice_id ) {
		$invoice = $this->service->repository()->get( $invoice_id );
		if ( ! $invoice ) {
			wp_die(
				esc_html__( 'Invoice not found.', 'ecommerce-saas-manager' ),
				esc_html__( 'Not found', 'ecommerce-saas-manager' ),
				array( 'response' => 404 )
			);
		}
		$items = $this->service->repository()->get_items( $invoice_id );

		printf(
			'<h2>%s %s</h2>',
			esc_html__( 'Invoice', 'ecommerce-saas-manager' ),
			esc_html( $invoice->invoice_number )
		);
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All invoices', 'ecommerce-saas-manager' ) . '</a></p>';

		echo '<table class="form-table"><tbody>';
		$rows = array(
			__( 'Owner', 'ecommerce-saas-manager' )        => $this->owner_label( $invoice->owner_id ),
			__( 'Subscription', 'ecommerce-saas-manager' ) => $invoice->subscription_id ? '#' . esc_html( number_format_i18n( (int) $invoice->subscription_id ) ) : '—',
			__( 'Status', 'ecommerce-saas-manager' )       => $this->status_label( $invoice->status ),
			__( 'Provider', 'ecommerce-saas-manager' )     => esc_html( $invoice->provider ),
			__( 'Billing email', 'ecommerce-saas-manager' ) => esc_html( $invoice->billing_email ),
			__( 'Issued', 'ecommerce-saas-manager' )       => $this->date_label( $invoice->issued_at ),
			__( 'Due', 'ecommerce-saas-manager' )          => $this->date_label( $invoice->due_at ),
			__( 'Paid', 'ecommerce-saas-manager' )         => $this->date_label( $invoice->paid_at ),
		);
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values escaped above.
		}
		if ( ! empty( $invoice->provider_hosted_url ) ) {
			printf(
				'<tr><th scope="row">%s</th><td><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></td></tr>',
				esc_html__( 'Hosted invoice', 'ecommerce-saas-manager' ),
				esc_url( $invoice->provider_hosted_url ),
				esc_html__( 'View at provider', 'ecommerce-saas-manager' )
			);
		}
		if ( ! empty( $invoice->provider_pdf_url ) ) {
			printf(
				'<tr><th scope="row">%s</th><td><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></td></tr>',
				esc_html__( 'Invoice PDF', 'ecommerce-saas-manager' ),
				esc_url( $invoice->provider_pdf_url ),
				esc_html__( 'Download PDF', 'ecommerce-saas-manager' )
			);
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Line Items', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>' . esc_html__( 'Description', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Quantity', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Unit Amount', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Amount', 'ecommerce-saas-manager' ) . '</th></tr></thead><tbody>';
		if ( empty( $items ) ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No line items.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $items as $item ) {
			echo '<tr><td>' . esc_html( $item->description ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $item->quantity ) ) . '</td>';
			echo '<td>' . $this->money( $item->unit_amount, $invoice->currency ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->money( $item->amount, $invoice->currency ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		}
		echo '</tbody></table>';

		echo '<table class="form-table"><tbody>';
		$totals = array(
			__( 'Subtotal', 'ecommerce-saas-manager' )    => $invoice->subtotal,
			__( 'Discount', 'ecommerce-saas-manager' )    => $invoice->discount_amount,
			__( 'Tax', 'ecommerce-saas-manager' )         => $invoice->tax_amount,
			__( 'Total', 'ecommerce-saas-manager' )       => $invoice->total,
			__( 'Amount paid', 'ecommerce-saas-manager' ) => $invoice->amount_paid,
			__( 'Amount due', 'ecommerce-saas-manager' )  => $invoice->amount_due,
		);
		foreach ( $totals as $label => $amount ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $this->money( $amount, $invoice->currency ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Actions', 'ecommerce-saas-manager' ) . '</h2>';
		$this->action_form( $invoice_id, 'email', __( 'Email Invoice', 'ecommerce-saas-manager' ) );
		if ( in_array( $invoice->status, array( 'unpaid', 'overdue' ), true ) ) {
			$this->action_form( $invoice_id, 'mark_paid', __( 'Mark Paid', 'ecommerce-saas-manager' ) );
			$this->action_form( $invoice_id, 'void', __( 'Void Invoice', 'ecommerce-saas-manager' ) );
		}
		echo '<p class="description">' . esc_html__( 'Email template sending arrives in Phase 8; Email Invoice records the request hook now.', 'ecommerce-saas-manager' ) . '</p>';
	}

	/**
	 * Small single-button action form.
	 *
	 * @param int    $invoice_id Invoice ID.
	 * @param string $action Action key.
	 * @param string $label Button label.
	 */
	private function action_form( $invoice_id, $action, $label ) {
		echo '<form method="post" action="' . esc_url( self::url() ) . '" class="esm-inline-form">';
		wp_nonce_field( 'esm_invoice_' . $action . '_' . $invoice_id );
		echo '<input type="hidden" name="esm_invoice_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="invoice_id" value="' . esc_attr( $invoice_id ) . '">';
		submit_button( $label, 'secondary', 'submit', false );
		echo '</form> ';
	}

	/**
	 * Die unless the current user manages billing.
	 */
	private function require_billing_manager() {
		if ( ! $this->subscriptions->current_user_can_manage_billing() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage invoices.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
	}
}
