<?php
/**
 * Payment service: manual/bank-transfer payments and refunds for
 * platform subscriptions (spec section 27, System A).
 *
 * Stripe payments are recorded by the Stripe webhook sync; this
 * service covers admin-recorded manual payments and refund records.
 * Raw card numbers/CVV are never accepted or stored.
 *
 * @package EcommerceSaasManager\Modules\Payments
 */

namespace EcommerceSaasManager\Modules\Payments;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\Coupons\CouponService;
use EcommerceSaasManager\Modules\Invoices\InvoiceService;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payment service.
 */
class PaymentService {

	/**
	 * Repository.
	 *
	 * @var PaymentRepository
	 */
	private $repository;

	/**
	 * Subscription service.
	 *
	 * @var SubscriptionService
	 */
	private $subscriptions;

	/**
	 * Invoice service.
	 *
	 * @var InvoiceService
	 */
	private $invoices;

	/**
	 * Coupon service.
	 *
	 * @var CouponService
	 */
	private $coupons;

	/**
	 * Capabilities service.
	 *
	 * @var Capabilities
	 */
	private $capabilities;

	/**
	 * Logger (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Optional Stripe adapter for provider refunds.
	 *
	 * @var object|null
	 */
	private $stripe;

	/**
	 * Constructor.
	 *
	 * @param PaymentRepository   $repository Payment repository.
	 * @param SubscriptionService $subscriptions Subscription service.
	 * @param InvoiceService      $invoices Invoice service.
	 * @param CouponService       $coupons Coupon service.
	 * @param Capabilities        $capabilities Capabilities service.
	 * @param Logger|null         $logger Logger service.
	 */
	public function __construct( PaymentRepository $repository, SubscriptionService $subscriptions, InvoiceService $invoices, CouponService $coupons, Capabilities $capabilities, $logger = null ) {
		$this->repository    = $repository;
		$this->subscriptions = $subscriptions;
		$this->invoices      = $invoices;
		$this->coupons       = $coupons;
		$this->capabilities  = $capabilities;
		$this->logger        = $logger;
	}

	/**
	 * Inject the Stripe adapter.
	 *
	 * @param object $stripe Stripe service.
	 */
	public function set_stripe_service( $stripe ) {
		$this->stripe = $stripe;
	}

	/**
	 * Repository accessor.
	 *
	 * @return PaymentRepository
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Whether the current user may manage billing.
	 *
	 * @return bool
	 */
	public function current_user_can_manage_billing() {
		return $this->subscriptions->current_user_can_manage_billing();
	}

	/**
	 * Record a manual / bank-transfer payment and activate or extend
	 * the subscription (admin only).
	 *
	 * Input: subscription_id, amount, currency, method
	 * (bank_transfer|cash|manual), reference, paid_at, note,
	 * extend_days (0 = activate for the current period only).
	 *
	 * @param array $input Raw input.
	 * @return array|WP_Error {payment_id, invoice_id, subscription}
	 */
	public function record_manual_payment( $input ) {
		if ( ! $this->current_user_can_manage_billing() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot record payments.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$subscription_id = isset( $input['subscription_id'] ) ? absint( $input['subscription_id'] ) : 0;
		$subscription    = $this->subscriptions->repository()->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$amount = isset( $input['amount'] ) && '' !== (string) $input['amount']
			? round( (float) $input['amount'], 2 )
			: round( (float) $subscription->amount + (float) $subscription->setup_fee, 2 );
		if ( $amount < 0 ) {
			return new \WP_Error( 'esm_payment_amount_invalid', __( 'Enter a valid payment amount.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$method = isset( $input['method'] ) ? sanitize_key( $input['method'] ) : 'bank_transfer';
		if ( ! in_array( $method, array( 'bank_transfer', 'cash', 'manual' ), true ) ) {
			$method = 'manual';
		}

		$paid_at = current_time( 'mysql' );
		if ( ! empty( $input['paid_at'] ) ) {
			$timestamp = strtotime( sanitize_text_field( $input['paid_at'] ) );
			if ( false !== $timestamp ) {
				$paid_at = gmdate( 'Y-m-d H:i:s', $timestamp );
			}
		}

		$invoice = $this->invoices->repository()->get_open_for_subscription( $subscription_id );

		$payment_id = $this->repository->insert(
			array(
				'owner_id'           => (int) $subscription->owner_id,
				'subscription_id'    => $subscription_id,
				'invoice_id'         => $invoice ? (int) $invoice->id : null,
				'provider'           => 'manual',
				'provider_reference' => ! empty( $input['reference'] ) ? sanitize_text_field( $input['reference'] ) : null,
				'transaction_id'     => ! empty( $input['reference'] ) ? sanitize_text_field( $input['reference'] ) : null,
				'payment_method'     => $method,
				'description'        => isset( $input['note'] ) ? sanitize_text_field( $input['note'] ) : __( 'Manual payment', 'ecommerce-saas-manager' ),
				'amount'             => $amount,
				'currency'           => strtoupper( sanitize_text_field( isset( $input['currency'] ) && '' !== $input['currency'] ? $input['currency'] : $subscription->currency ) ),
				'tax_amount'         => (float) $subscription->tax_amount,
				'discount_amount'    => (float) $subscription->discount_amount,
				'status'             => 'completed',
				'paid_at'            => $paid_at,
				'metadata_json'      => wp_json_encode( array( 'recorded_by' => get_current_user_id() ) ),
			)
		);

		if ( ! $payment_id ) {
			return new \WP_Error( 'esm_payment_create_failed', __( 'Could not record the payment.', 'ecommerce-saas-manager' ) );
		}

		if ( $invoice ) {
			$this->invoices->mark_paid( $invoice->id, $payment_id, $amount );
			$invoice_id = (int) $invoice->id;
		} else {
			$invoice_id = $this->invoices->create_for_subscription(
				$subscription,
				array(
					array(
						'item_type'    => 'plan',
						'reference_id' => (int) $subscription->plan_id,
						'description'  => __( 'Manual subscription payment', 'ecommerce-saas-manager' ),
						'amount'       => $amount,
					),
				),
				array(
					'status'     => 'paid',
					'provider'   => 'manual',
					'payment_id' => $payment_id,
				)
			);
			$invoice_id = is_wp_error( $invoice_id ) ? null : $invoice_id;
			if ( $invoice_id ) {
				$this->repository->update( $payment_id, array( 'invoice_id' => $invoice_id ) );
			}
		}

		$extend_days = isset( $input['extend_days'] ) ? absint( $input['extend_days'] ) : 0;
		if ( $extend_days > 0 ) {
			$updated = $this->subscriptions->extend( $subscription_id, $extend_days );
		} else {
			$updated = $this->subscriptions->activate(
				$subscription_id,
				array( 'provider' => 'manual' === $subscription->provider ? 'manual' : $subscription->provider ),
				array(
					'payment_received' => true,
					'payment_id'       => $payment_id,
					'invoice_id'       => $invoice_id,
					'method'           => $method,
				)
			);
		}

		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		if ( $this->logger ) {
			$this->logger->audit(
				'payment.manual_recorded',
				'Manual subscription payment recorded.',
				array(
					'payment_id'      => $payment_id,
					'subscription_id' => $subscription_id,
					'owner_id'        => (int) $subscription->owner_id,
					'amount'          => $amount,
				)
			);
		}

		/**
		 * Fires after a manual payment is recorded.
		 *
		 * @param int    $payment_id Payment ID.
		 * @param object $updated Subscription row.
		 */
		do_action( 'ecommerce_saas_manager_manual_payment_recorded', $payment_id, $updated );

		return array(
			'payment_id'   => $payment_id,
			'invoice_id'   => $invoice_id,
			'subscription' => $updated,
		);
	}

	/**
	 * Refund a payment (admin). Stripe payments refund through
	 * Stripe; the local record is finalized by the webhook, with a
	 * pending refund row created immediately. Manual payments refund
	 * locally as a credit-note record.
	 *
	 * @param int    $payment_id Payment ID.
	 * @param float  $amount Amount to refund (0 = remaining balance).
	 * @param string $reason Refund reason.
	 * @return array|WP_Error {refund_id, status}
	 */
	public function refund_payment( $payment_id, $amount = 0, $reason = '' ) {
		if ( ! $this->current_user_can_manage_billing() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot refund payments.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$payment = $this->repository->get( $payment_id );
		if ( ! $payment ) {
			return new \WP_Error( 'esm_payment_not_found', __( 'Payment not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $payment->status, array( 'completed', 'partially_refunded' ), true ) ) {
			return new \WP_Error( 'esm_payment_not_refundable', __( 'Only completed payments can be refunded.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}

		$remaining = round( (float) $payment->amount - (float) $payment->refund_amount, 2 );
		$amount    = $amount > 0 ? round( (float) $amount, 2 ) : $remaining;
		if ( $amount <= 0 || $amount > $remaining + 0.005 ) {
			return new \WP_Error( 'esm_refund_amount_invalid', __( 'Enter a refund amount up to the remaining paid balance.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$provider_refund_id = null;
		$status             = 'completed';

		if ( 'stripe' === $payment->provider ) {
			if ( ! $this->stripe ) {
				return new \WP_Error( 'esm_stripe_unavailable', __( 'Stripe is not configured.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
			}
			$result = $this->stripe->create_refund( $payment, $amount, $reason );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$provider_refund_id = isset( $result['id'] ) ? $result['id'] : null;
			$status             = isset( $result['status'] ) && 'succeeded' === $result['status'] ? 'completed' : 'pending';
		}

		$refund_id = $this->repository->insert_refund(
			array(
				'payment_id'         => (int) $payment->id,
				'invoice_id'         => $payment->invoice_id ? (int) $payment->invoice_id : null,
				'subscription_id'    => $payment->subscription_id ? (int) $payment->subscription_id : null,
				'owner_id'           => (int) $payment->owner_id,
				'provider'           => $payment->provider,
				'provider_refund_id' => $provider_refund_id,
				'amount'             => $amount,
				'currency'           => $payment->currency,
				'status'             => $status,
				'reason'             => sanitize_text_field( (string) $reason ),
				'created_by'         => get_current_user_id(),
				'processed_at'       => 'completed' === $status ? current_time( 'mysql' ) : null,
			)
		);

		if ( ! $refund_id ) {
			return new \WP_Error( 'esm_refund_create_failed', __( 'Could not record the refund.', 'ecommerce-saas-manager' ) );
		}

		if ( 'completed' === $status ) {
			$this->apply_refund_to_payment( $payment, $amount );
		}

		if ( $this->logger ) {
			$this->logger->audit(
				'payment.refund_created',
				'Subscription payment refund created.',
				array(
					'payment_id' => (int) $payment->id,
					'refund_id'  => $refund_id,
					'amount'     => $amount,
					'provider'   => $payment->provider,
				)
			);
		}

		return array(
			'refund_id' => $refund_id,
			'status'    => $status,
		);
	}

	/**
	 * Apply a completed refund amount to its payment + invoice.
	 *
	 * @param object $payment Payment row.
	 * @param float  $amount Refund amount just completed.
	 */
	public function apply_refund_to_payment( $payment, $amount ) {
		$total_refunded = round( (float) $payment->refund_amount + (float) $amount, 2 );
		$is_full        = $total_refunded >= (float) $payment->amount - 0.005;

		$this->repository->update(
			$payment->id,
			array(
				'refund_amount' => $total_refunded,
				'status'        => $is_full ? 'refunded' : 'partially_refunded',
			)
		);

		if ( ! empty( $payment->invoice_id ) ) {
			$this->invoices->mark_refunded( $payment->invoice_id, $amount );
		}
	}

	/**
	 * REST representation of a payment (owner-safe).
	 *
	 * @param object $payment Payment row.
	 * @return array
	 */
	public function format_for_rest( $payment ) {
		return array(
			'id'              => (int) $payment->id,
			'subscription_id' => $payment->subscription_id ? (int) $payment->subscription_id : null,
			'invoice_id'      => $payment->invoice_id ? (int) $payment->invoice_id : null,
			'provider'        => $payment->provider,
			'payment_method'  => isset( $payment->payment_method ) ? $payment->payment_method : null,
			'amount'          => (float) $payment->amount,
			'currency'        => $payment->currency,
			'tax_amount'      => isset( $payment->tax_amount ) ? (float) $payment->tax_amount : 0.0,
			'discount_amount' => isset( $payment->discount_amount ) ? (float) $payment->discount_amount : 0.0,
			'refund_amount'   => isset( $payment->refund_amount ) ? (float) $payment->refund_amount : 0.0,
			'status'          => $payment->status,
			'paid_at'         => $payment->paid_at,
			'created_at'      => $payment->created_at,
		);
	}
}
