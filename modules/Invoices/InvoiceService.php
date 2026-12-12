<?php
/**
 * Invoice service: platform subscription invoices (spec 31).
 *
 * Invoices are generated on payment/subscription events, numbered
 * sequentially, and tracked through paid / unpaid / overdue /
 * refunded. PDF rendering and email templates arrive with the
 * communication phase; the email-invoice event hook is recorded now.
 *
 * @package EcommerceSaasManager\Modules\Invoices
 */

namespace EcommerceSaasManager\Modules\Invoices;

use EcommerceSaasManager\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invoice service.
 */
class InvoiceService {

	/**
	 * Repository.
	 *
	 * @var InvoiceRepository
	 */
	private $repository;

	/**
	 * Logger (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param InvoiceRepository $repository Invoice repository.
	 * @param Logger|null       $logger Logger service.
	 */
	public function __construct( InvoiceRepository $repository, $logger = null ) {
		$this->repository = $repository;
		$this->logger     = $logger;
	}

	/**
	 * Repository accessor.
	 *
	 * @return InvoiceRepository
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Create an invoice for a subscription.
	 *
	 * @param object $subscription Subscription row.
	 * @param array  $items Line items: description, amount, quantity,
	 *                      unit_amount, item_type, reference_id,
	 *                      period_start, period_end.
	 * @param array  $args status, discount_amount, tax_amount, provider,
	 *                     provider_invoice_id, payment_id, due_days,
	 *                     amount_paid, notes, metadata.
	 * @return int|WP_Error Invoice ID or error.
	 */
	public function create_for_subscription( $subscription, $items, $args = array() ) {
		$owner = get_userdata( (int) $subscription->owner_id );

		$subtotal = 0.0;
		$rows     = array();
		foreach ( (array) $items as $item ) {
			$quantity    = isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1;
			$unit_amount = isset( $item['unit_amount'] ) ? (float) $item['unit_amount'] : ( isset( $item['amount'] ) ? (float) $item['amount'] : 0.0 );
			$amount      = isset( $item['amount'] ) ? (float) $item['amount'] : $unit_amount * $quantity;
			$subtotal   += $amount;
			$rows[]      = array(
				'item_type'       => isset( $item['item_type'] ) ? sanitize_key( $item['item_type'] ) : 'plan',
				'reference_id'    => isset( $item['reference_id'] ) ? absint( $item['reference_id'] ) : null,
				'description'     => sanitize_text_field( isset( $item['description'] ) ? $item['description'] : '' ),
				'quantity'        => $quantity,
				'unit_amount'     => round( $unit_amount, 2 ),
				'amount'          => round( $amount, 2 ),
				'discount_amount' => isset( $item['discount_amount'] ) ? round( (float) $item['discount_amount'], 2 ) : 0.00,
				'tax_amount'      => isset( $item['tax_amount'] ) ? round( (float) $item['tax_amount'], 2 ) : 0.00,
				'period_start'    => isset( $item['period_start'] ) ? $item['period_start'] : null,
				'period_end'      => isset( $item['period_end'] ) ? $item['period_end'] : null,
				'metadata_json'   => isset( $item['metadata'] ) ? wp_json_encode( $item['metadata'] ) : null,
			);
		}

		$discount = isset( $args['discount_amount'] ) ? round( (float) $args['discount_amount'], 2 ) : 0.00;
		$tax      = isset( $args['tax_amount'] ) ? round( (float) $args['tax_amount'], 2 ) : 0.00;
		$tax_inclusive = ! empty( $args['tax_inclusive'] );
		$total    = $tax_inclusive
			? max( 0.0, round( $subtotal - $discount, 2 ) )
			: max( 0.0, round( $subtotal - $discount + $tax, 2 ) );

		$status      = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : 'unpaid';
		$amount_paid = isset( $args['amount_paid'] ) ? round( (float) $args['amount_paid'], 2 ) : ( 'paid' === $status ? $total : 0.00 );
		$due_days    = isset( $args['due_days'] ) ? absint( $args['due_days'] ) : 7;

		$invoice_id = $this->repository->insert(
			array(
				'owner_id'            => (int) $subscription->owner_id,
				'subscription_id'     => (int) $subscription->id,
				'payment_id'          => isset( $args['payment_id'] ) ? absint( $args['payment_id'] ) : null,
				'provider'            => isset( $args['provider'] ) ? sanitize_key( $args['provider'] ) : $subscription->provider,
				'provider_invoice_id' => isset( $args['provider_invoice_id'] ) ? sanitize_text_field( $args['provider_invoice_id'] ) : null,
				'status'              => $status,
				'currency'            => strtoupper( sanitize_text_field( $subscription->currency ) ),
				'subtotal'            => round( $subtotal, 2 ),
				'discount_amount'     => $discount,
				'tax_amount'          => $tax,
				'total'               => $total,
				'amount_paid'         => $amount_paid,
				'amount_due'          => max( 0.0, round( $total - $amount_paid, 2 ) ),
				'billing_name'        => $owner ? $owner->display_name : null,
				'billing_email'       => $owner ? $owner->user_email : null,
				'notes'               => isset( $args['notes'] ) ? sanitize_textarea_field( $args['notes'] ) : null,
				'metadata_json'       => isset( $args['metadata'] ) ? wp_json_encode( $args['metadata'] ) : null,
				'issued_at'           => current_time( 'mysql' ),
				'due_at'              => 'paid' === $status ? null : gmdate( 'Y-m-d H:i:s', time() + ( $due_days * DAY_IN_SECONDS ) ),
				'paid_at'             => 'paid' === $status ? current_time( 'mysql' ) : null,
			)
		);

		if ( ! $invoice_id ) {
			return new \WP_Error( 'esm_invoice_create_failed', __( 'Could not create the invoice.', 'ecommerce-saas-manager' ) );
		}

		$this->repository->replace_items( $invoice_id, $rows );

		/**
		 * Fires after a platform invoice is generated.
		 *
		 * @param int    $invoice_id Invoice ID.
		 * @param object $subscription Subscription row.
		 */
		do_action( 'ecommerce_saas_manager_invoice_created', $invoice_id, $subscription );

		return $invoice_id;
	}

	/**
	 * Mark an invoice paid.
	 *
	 * @param int      $invoice_id Invoice ID.
	 * @param int      $payment_id Payment ID (0 to keep).
	 * @param float|null $amount_paid Amount paid (null = full total).
	 * @return bool
	 */
	public function mark_paid( $invoice_id, $payment_id = 0, $amount_paid = null ) {
		$invoice = $this->repository->get( $invoice_id );
		if ( ! $invoice ) {
			return false;
		}

		$paid = null === $amount_paid ? (float) $invoice->total : round( (float) $amount_paid, 2 );

		return $this->repository->update(
			$invoice_id,
			array(
				'status'      => 'paid',
				'amount_paid' => $paid,
				'amount_due'  => max( 0.0, round( (float) $invoice->total - $paid, 2 ) ),
				'payment_id'  => $payment_id ? absint( $payment_id ) : $invoice->payment_id,
				'paid_at'     => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Mark an invoice refunded (full) or record a partial refund.
	 *
	 * @param int   $invoice_id Invoice ID.
	 * @param float $refund_amount Refunded amount.
	 * @return bool
	 */
	public function mark_refunded( $invoice_id, $refund_amount ) {
		$invoice = $this->repository->get( $invoice_id );
		if ( ! $invoice ) {
			return false;
		}

		$new_paid = max( 0.0, round( (float) $invoice->amount_paid - (float) $refund_amount, 2 ) );
		$is_full  = (float) $invoice->total > 0 && $new_paid <= 0.005;

		return $this->repository->update(
			$invoice_id,
			array(
				'status'      => $is_full ? 'refunded' : $invoice->status,
				'amount_paid' => $new_paid,
			)
		);
	}

	/**
	 * Flip unpaid invoices past their due date to overdue.
	 *
	 * @return int Rows updated.
	 */
	public function mark_overdue_invoices() {
		global $wpdb;

		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->base_prefix}saas_invoices SET status = 'overdue', updated_at = %s
				WHERE status = 'unpaid' AND due_at IS NOT NULL AND due_at < %s",
				current_time( 'mysql' ),
				current_time( 'mysql' )
			)
		);

		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Request that an invoice be emailed to the owner.
	 *
	 * Email templates/queue arrive in Phase 8; for now this records
	 * the event (hook + log) so nothing is silently lost.
	 *
	 * @param int $invoice_id Invoice ID.
	 * @return bool|WP_Error
	 */
	public function email_invoice( $invoice_id ) {
		$invoice = $this->repository->get( $invoice_id );
		if ( ! $invoice ) {
			return new \WP_Error( 'esm_invoice_not_found', __( 'Invoice not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		/**
		 * Fires when an invoice email is requested. Phase 8 hooks the
		 * template/queue sender here.
		 *
		 * @param object $invoice Invoice row.
		 */
		do_action( 'ecommerce_saas_manager_invoice_email_requested', $invoice );

		if ( $this->logger ) {
			$this->logger->audit(
				'invoice.email_requested',
				'Invoice email requested (sender arrives in Phase 8).',
				array( 'invoice_id' => (int) $invoice->id, 'owner_id' => (int) $invoice->owner_id )
			);
		}

		return true;
	}

	/**
	 * REST representation of an invoice (owner-safe fields only).
	 *
	 * @param object $invoice Invoice row.
	 * @param bool   $with_items Include line items.
	 * @return array
	 */
	public function format_for_rest( $invoice, $with_items = false ) {
		$data = array(
			'id'              => (int) $invoice->id,
			'invoice_number'  => $invoice->invoice_number,
			'subscription_id' => $invoice->subscription_id ? (int) $invoice->subscription_id : null,
			'status'          => $invoice->status,
			'currency'        => $invoice->currency,
			'subtotal'        => (float) $invoice->subtotal,
			'discount_amount' => (float) $invoice->discount_amount,
			'tax_amount'      => (float) $invoice->tax_amount,
			'total'           => (float) $invoice->total,
			'amount_paid'     => (float) $invoice->amount_paid,
			'amount_due'      => (float) $invoice->amount_due,
			'issued_at'       => $invoice->issued_at,
			'due_at'          => $invoice->due_at,
			'paid_at'         => $invoice->paid_at,
			'hosted_url'      => isset( $invoice->provider_hosted_url ) ? $invoice->provider_hosted_url : null,
			'pdf_url'         => isset( $invoice->provider_pdf_url ) ? $invoice->provider_pdf_url : null,
		);

		if ( $with_items ) {
			$data['items'] = array();
			foreach ( $this->repository->get_items( $invoice->id ) as $item ) {
				$data['items'][] = array(
					'description' => $item->description,
					'quantity'    => (int) $item->quantity,
					'unit_amount' => (float) $item->unit_amount,
					'amount'      => (float) $item->amount,
				);
			}
		}

		return $data;
	}
}
