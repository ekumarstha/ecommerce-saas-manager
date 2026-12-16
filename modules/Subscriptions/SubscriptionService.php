<?php
/**
 * Subscription service: lifecycle, plan changes, coupons, grace
 * periods and expiration (spec section 13).
 *
 * Subscriptions attach to existing WordPress users as business
 * owners. Provider sync (Stripe) is delegated to an optional adapter
 * injected after construction to avoid a circular dependency; local
 * records stay the source of truth and only verified provider events
 * activate paid subscriptions.
 *
 * @package EcommerceSaasManager\Modules\Subscriptions
 */

namespace EcommerceSaasManager\Modules\Subscriptions;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\Coupons\CouponService;
use EcommerceSaasManager\Modules\Invoices\InvoiceService;
use EcommerceSaasManager\Modules\Plans\PlanCatalog;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subscription service.
 */
class SubscriptionService {

	const STATUS_PENDING   = 'pending';
	const STATUS_TRIALING  = 'trialing';
	const STATUS_ACTIVE    = 'active';
	const STATUS_PAST_DUE  = 'past_due';
	const STATUS_SUSPENDED = 'suspended';
	const STATUS_CANCELLED = 'cancelled';
	const STATUS_EXPIRED   = 'expired';

	/**
	 * Max trial websites/subscriptions per owner. Paid websites
	 * are unlimited; every plan covers one website.
	 */
	const MAX_TRIAL_WEBSITES = 3;

	/**
	 * Repository.
	 *
	 * @var SubscriptionRepository
	 */
	private $repository;

	/**
	 * Plan repository.
	 *
	 * @var PlanRepository
	 */
	private $plans;

	/**
	 * Coupon service.
	 *
	 * @var CouponService
	 */
	private $coupons;

	/**
	 * Invoice service.
	 *
	 * @var InvoiceService
	 */
	private $invoices;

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
	 * Optional Stripe adapter (Modules\Payments\Stripe\StripeService).
	 *
	 * @var object|null
	 */
	private $stripe;

	/**
	 * Constructor.
	 *
	 * @param SubscriptionRepository $repository Subscription repository.
	 * @param PlanRepository         $plans Plan repository.
	 * @param CouponService          $coupons Coupon service.
	 * @param InvoiceService         $invoices Invoice service.
	 * @param Capabilities           $capabilities Capabilities service.
	 * @param Logger|null            $logger Logger service.
	 */
	public function __construct( SubscriptionRepository $repository, PlanRepository $plans, CouponService $coupons, InvoiceService $invoices, Capabilities $capabilities, $logger = null ) {
		$this->repository   = $repository;
		$this->plans        = $plans;
		$this->coupons      = $coupons;
		$this->invoices     = $invoices;
		$this->capabilities = $capabilities;
		$this->logger       = $logger;
	}

	/**
	 * Inject the Stripe adapter (avoids a circular dependency).
	 *
	 * @param object $stripe Stripe service.
	 */
	public function set_stripe_service( $stripe ) {
		$this->stripe = $stripe;
	}

	/**
	 * Repository accessor.
	 *
	 * @return SubscriptionRepository
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * All lifecycle statuses.
	 *
	 * @return string[]
	 */
	public static function statuses() {
		return array(
			self::STATUS_PENDING,
			self::STATUS_TRIALING,
			self::STATUS_ACTIVE,
			self::STATUS_PAST_DUE,
			self::STATUS_SUSPENDED,
			self::STATUS_CANCELLED,
			self::STATUS_EXPIRED,
		);
	}

	/**
	 * Whether the current user may manage billing for everyone.
	 *
	 * @return bool
	 */
	public function current_user_can_manage_billing() {
		if ( $this->capabilities->can_manage_platform() ) {
			return true;
		}
		$user_id = get_current_user_id();
		return $user_id > 0 && user_can( $user_id, Capabilities::MANAGE_BILLING );
	}

	/**
	 * Whether the current user may act on a subscription (owner or
	 * billing manager).
	 *
	 * @param object $subscription Subscription row.
	 * @return bool
	 */
	public function current_user_can_access( $subscription ) {
		if ( $this->current_user_can_manage_billing() ) {
			return true;
		}
		return get_current_user_id() > 0 && get_current_user_id() === (int) $subscription->owner_id;
	}

	/**
	 * Pure proration calculation (unit-testable).
	 *
	 * Credit = unused part of the old amount; charge = new amount for
	 * the remaining part of the period (or the full new amount when
	 * the cycle also changes). Net > 0 is due now, net < 0 is credit.
	 *
	 * @param float $old_amount Current recurring amount.
	 * @param float $new_amount New recurring amount.
	 * @param int   $period_start Period start timestamp.
	 * @param int   $period_end Period end timestamp.
	 * @param int   $now Current timestamp.
	 * @param bool  $cycle_changes Whether the billing cycle changes too.
	 * @return array{credit:float,charge:float,net:float,remaining_ratio:float}
	 */
	public static function calculate_proration( $old_amount, $new_amount, $period_start, $period_end, $now, $cycle_changes = false ) {
		$total     = max( 1, (int) $period_end - (int) $period_start );
		$remaining = max( 0, min( $total, (int) $period_end - (int) $now ) );
		$ratio     = $remaining / $total;

		$credit = round( (float) $old_amount * $ratio, 2 );
		$charge = $cycle_changes ? round( (float) $new_amount, 2 ) : round( (float) $new_amount * $ratio, 2 );

		return array(
			'credit'          => $credit,
			'charge'          => $charge,
			'net'             => round( $charge - $credit, 2 ),
			'remaining_ratio' => round( $ratio, 6 ),
		);
	}

	/**
	 * Account credit balance stored on a subscription (money left
	 * over from a downgrade, auto-applied to the next renewal).
	 *
	 * @param object $subscription Subscription row.
	 * @return float
	 */
	public static function credit_balance( $subscription ) {
		$metadata = isset( $subscription->metadata_json ) ? json_decode( (string) $subscription->metadata_json, true ) : null;
		return is_array( $metadata ) && isset( $metadata['credit_balance'] )
			? max( 0.0, round( (float) $metadata['credit_balance'], 2 ) ) : 0.0;
	}

	/**
	 * Quote a plan switch / renewal with credit (pure, testable).
	 *
	 * Rules the owner asked for:
	 * - Trial switch: free, trial end unchanged (no Stripe needed).
	 * - Downgrade mid-period: switch now; the unused money from
	 *   the old plan (minus the new plan for the remaining time)
	 *   becomes account credit for the next month/year renewal.
	 * - Upgrade mid-period: pay only the extra for the remaining
	 *   time (sent to Stripe); period end unchanged.
	 * - Cycle change mid-period: full new cycle price minus the
	 *   unused old money and any credit balance.
	 * - Renewal: credit balance is used first; only the rest is
	 *   due (nothing due when credit covers the whole renewal).
	 *
	 * @param object   $subscription Current subscription row.
	 * @param int      $new_plan_id Selected plan ID.
	 * @param string   $new_cycle Selected billing cycle.
	 * @param float    $new_amount Full selected plan amount (with tax).
	 * @param int|null $now Timestamp (default now).
	 * @return array{kind:string,due_now:float,credit_used:float,new_credit_balance:float,unused_credit:float,prorated_charge:float,immediate:bool,period_start:int|null,period_end:int|null}
	 */
	public static function switch_quote( $subscription, $new_plan_id, $new_cycle, $new_amount, $now = null ) {
		$now       = null === $now ? time() : (int) $now;
		$balance   = self::credit_balance( $subscription );
		$new_amount = round( max( 0.0, (float) $new_amount ), 2 );
		$same      = (int) $new_plan_id === (int) $subscription->plan_id
			&& strtolower( trim( (string) $new_cycle ) ) === strtolower( trim( (string) $subscription->billing_cycle ) );
		$period_end   = ! empty( $subscription->current_period_end ) ? strtotime( (string) $subscription->current_period_end ) : 0;
		$period_start = ! empty( $subscription->current_period_start ) ? strtotime( (string) $subscription->current_period_start ) : 0;
		if ( $period_end > $now && ( ! $period_start || $period_start >= $period_end ) ) {
			$period_start = strtotime( 'yearly' === $subscription->billing_cycle ? '-1 year' : '-1 month', $period_end );
		}
		$trialing = self::STATUS_TRIALING === $subscription->status
			&& ( ( ! empty( $subscription->trial_ends_at ) && strtotime( (string) $subscription->trial_ends_at ) > $now ) || $period_end > $now );
		$paid_remaining = ! $trialing
			&& in_array( $subscription->status, array( self::STATUS_ACTIVE, self::STATUS_PAST_DUE ), true )
			&& ! empty( $subscription->last_payment_at )
			&& $period_end > $now
			&& (float) $subscription->amount > 0;
		$ratio  = $paid_remaining ? max( 0.0, min( 1.0, ( $period_end - $now ) / max( 1, $period_end - $period_start ) ) ) : 0.0;
		$unused = $paid_remaining ? round( (float) $subscription->amount * $ratio, 2 ) : 0.0;

		$quote = array(
			'kind'               => 'renewal',
			'due_now'            => $new_amount,
			'credit_used'        => 0.0,
			'new_credit_balance' => $balance,
			'unused_credit'      => $unused,
			'prorated_charge'    => $new_amount,
			'immediate'          => false,
			'period_start'       => null,
			'period_end'         => null,
		);

		if ( $same ) {
			$used                      = min( $balance, $new_amount );
			$quote['credit_used']        = round( $used, 2 );
			$quote['due_now']            = round( $new_amount - $used, 2 );
			$quote['new_credit_balance'] = round( $balance - $used, 2 );
			$quote['immediate']          = $quote['due_now'] <= 0.005 && $balance > 0;
			if ( $quote['immediate'] || $balance > 0 ) {
				$quote['period_start'] = $paid_remaining ? $period_end : $now;
				$quote['period_end']   = self::period_end_timestamp( $new_cycle, $quote['period_start'] );
			}
			return $quote;
		}

		if ( $trialing ) {
			$quote['kind']      = 'trial_switch';
			$quote['due_now']   = 0.0;
			$quote['immediate'] = true;
			return $quote;
		}

		if ( $paid_remaining ) {
			$cycle_changes             = strtolower( trim( (string) $new_cycle ) ) !== strtolower( trim( (string) $subscription->billing_cycle ) );
			$charge                    = $cycle_changes ? $new_amount : round( $new_amount * $ratio, 2 );
			$net                       = round( $charge - $unused - $balance, 2 );
			$quote['kind']               = $net > 0.005 ? 'upgrade' : 'downgrade';
			$quote['prorated_charge']    = $charge;
			$quote['credit_used']        = round( min( $balance, max( 0.0, $charge - $unused ) ), 2 );
			$quote['due_now']            = round( max( 0.0, $net ), 2 );
			$quote['new_credit_balance'] = round( max( 0.0, -$net ), 2 );
			$quote['immediate']          = $quote['due_now'] <= 0.005;
			if ( $cycle_changes ) {
				$quote['period_start'] = $now;
				$quote['period_end']   = self::period_end_timestamp( $new_cycle, $now );
			}
			return $quote;
		}

		// Expired / pending / never paid: full new plan, credit first.
		$used                      = min( $balance, $new_amount );
		$quote['kind']               = 'switch';
		$quote['credit_used']        = round( $used, 2 );
		$quote['due_now']            = round( $new_amount - $used, 2 );
		$quote['new_credit_balance'] = round( $balance - $used, 2 );
		$quote['immediate']          = $quote['due_now'] <= 0.005 && $balance > 0;
		if ( $quote['immediate'] || $balance > 0 ) {
			$quote['period_start'] = $now;
			$quote['period_end']   = self::period_end_timestamp( $new_cycle, $now );
		}
		return $quote;
	}

	/**
	 * Apply a plan switch / credit renewal locally (no Stripe
	 * charge): downgrade credit, trial switch, or a renewal fully
	 * covered by credit. Also used after a paid extra-amount
	 * Stripe checkout confirms.
	 *
	 * @param int   $subscription_id Subscription ID.
	 * @param int   $plan_id New plan ID.
	 * @param string $cycle New billing cycle.
	 * @param array $priced From price_selection().
	 * @param float $amount Full new plan amount (with tax).
	 * @param float $tax Tax amount.
	 * @param array $quote From switch_quote().
	 * @return object|WP_Error Updated subscription row.
	 */
	public function apply_switch( $subscription_id, $plan_id, $cycle, $priced, $amount, $tax, $quote ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$metadata = json_decode( (string) $subscription->metadata_json, true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		unset( $metadata['pending_renewal'] );
		$metadata['credit_balance'] = round( max( 0.0, (float) $quote['new_credit_balance'] ), 2 );
		$metadata['credit_updated_at'] = current_time( 'mysql' );

		$version = $this->plans->get_latest_version( $plan_id );
		$fields  = array(
			'plan_id'         => (int) $plan_id,
			'plan_version_id' => $version ? (int) $version->id : $subscription->plan_version_id,
			'billing_cycle'   => sanitize_key( (string) $cycle ),
			'amount'          => round( (float) $amount, 2 ),
			'currency'        => $priced['currency'],
			'subtotal_amount' => $priced['subtotal'],
			'discount_amount' => 0,
			'tax_amount'      => round( (float) $tax, 2 ),
			'metadata_json'   => wp_json_encode( $metadata ),
		);
		if ( 'trial_switch' !== $quote['kind'] ) {
			$fields['status'] = self::STATUS_ACTIVE;
		}
		if ( ! empty( $quote['period_end'] ) ) {
			$fields['current_period_start'] = gmdate( 'Y-m-d H:i:s', (int) $quote['period_start'] );
			$fields['current_period_end']   = gmdate( 'Y-m-d H:i:s', (int) $quote['period_end'] );
			$fields['next_renewal_at']      = gmdate( 'Y-m-d H:i:s', (int) $quote['period_end'] );
			$fields['expires_at']           = gmdate( 'Y-m-d H:i:s', (int) $quote['period_end'] );
		}
		$this->repository->update( $subscription_id, $fields );
		$updated = $this->repository->get( $subscription_id );
		$this->sync_items(
			$subscription_id,
			$priced['plan'],
			$cycle,
			$priced,
			0,
			! empty( $quote['period_start'] ) ? (int) $quote['period_start'] : time(),
			! empty( $quote['period_end'] ) ? (int) $quote['period_end'] : ( $updated->current_period_end ? strtotime( $updated->current_period_end ) : null )
		);

		// Paid $0 record so Billing shows the credit movement.
		if ( $quote['new_credit_balance'] > 0.005 || $quote['credit_used'] > 0.005 || 'trial_switch' !== $quote['kind'] ) {
			$credit_note = $quote['new_credit_balance'] > 0.005
				? sprintf(
					/* translators: 1: credit amount, 2: currency. */
					__( 'Plan switched. %1$s %2$s credit saved — it will be used automatically on your next renewal.', 'ecommerce-saas-manager' ),
					number_format_i18n( (float) $quote['new_credit_balance'], 2 ),
					$priced['currency']
				)
				: __( 'Plan switched / renewed using account credit.', 'ecommerce-saas-manager' );
			$this->invoices->create_for_subscription(
				$updated,
				array(
					array(
						'item_type'    => 'proration',
						'reference_id' => (int) $plan_id,
						'description'  => sprintf(
							/* translators: %s: plan name. */
							__( '%s plan switch (credit applied)', 'ecommerce-saas-manager' ),
							$priced['plan']->name
						),
						'amount'       => 0,
					),
				),
				array(
					'status'   => 'paid',
					'provider' => $subscription->provider,
					'notes'    => $credit_note,
					'metadata' => array( 'switch_quote' => $quote ),
				)
			);
		}

		$this->repository->insert_history(
			array(
				'subscription_id' => $subscription_id,
				'owner_id'        => (int) $subscription->owner_id,
				'event_type'      => 'subscription.plan_switch',
				'from_status'     => $subscription->status,
				'to_status'       => $updated->status,
				'from_plan_id'    => (int) $subscription->plan_id,
				'to_plan_id'      => (int) $plan_id,
				'amount'          => round( (float) $quote['due_now'], 2 ),
				'currency'        => $priced['currency'],
				'actor_user_id'   => get_current_user_id(),
				'provider'        => $subscription->provider,
				'message'         => sprintf(
					/* translators: 1: switch kind, 2: credit balance, 3: currency. */
					__( 'Plan switch (%1$s). Credit balance now %2$s %3$s for next renewal.', 'ecommerce-saas-manager' ),
					$quote['kind'],
					number_format_i18n( (float) $quote['new_credit_balance'], 2 ),
					$priced['currency']
				),
				'context'         => array( 'switch_quote' => $quote ),
			)
		);
		return $updated;
	}

	/**
	 * Period end for a billing cycle starting at a timestamp.
	 *
	 * @param string $billing_cycle Cycle key.
	 * @param int    $start_timestamp Start timestamp.
	 * @return int|null End timestamp, null for one-time/free-forever.
	 */
	public static function period_end_timestamp( $billing_cycle, $start_timestamp ) {
		switch ( $billing_cycle ) {
			case 'monthly':
			case 'free':
				return strtotime( '+1 month', $start_timestamp );
			case 'quarterly':
				return strtotime( '+3 months', $start_timestamp );
			case 'six_month':
				return strtotime( '+6 months', $start_timestamp );
			case 'yearly':
				return strtotime( '+1 year', $start_timestamp );
			default:
				return null;
		}
	}

	/**
	 * Price a plan/cycle selection (promo price, setup fee, tax).
	 *
	 * @param int    $plan_id Plan ID.
	 * @param string $billing_cycle Cycle key.
	 * @return array|WP_Error {plan, price_row, subtotal, setup_fee, tax_rate, tax_inclusive, currency}
	 */
	public function price_selection( $plan_id, $billing_cycle ) {
		$plan = $this->plans->get_plan( $plan_id );
		if ( ! $plan ) {
			return new \WP_Error( 'esm_plan_not_found', __( 'Plan not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$prices = $this->plans->get_prices( $plan_id );
		if ( ! isset( $prices[ $billing_cycle ] ) || empty( $prices[ $billing_cycle ]->is_active ) ) {
			return new \WP_Error( 'esm_plan_cycle_unavailable', __( 'That billing cycle is not available for the selected plan.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$row      = $prices[ $billing_cycle ];
		$subtotal = null !== $row->promo_price ? (float) $row->promo_price : (float) $row->price;
		if ( null !== $row->discount_percent && null === $row->promo_price ) {
			$subtotal = round( $subtotal * ( 100 - min( 100.0, (float) $row->discount_percent ) ) / 100, 2 );
		}

		return array(
			'plan'          => $plan,
			'price_row'     => $row,
			'subtotal'      => round( $subtotal, 2 ),
			'setup_fee'     => round( (float) $row->setup_fee, 2 ),
			'tax_rate'      => (float) $row->tax_rate,
			'tax_inclusive' => ! empty( $row->tax_inclusive ),
			'currency'      => strtoupper( (string) $row->currency ),
		);
	}

	/**
	 * Create a subscription for an existing WordPress user.
	 *
	 * Input: owner_id, plan_id, billing_cycle, provider
	 * (manual|stripe|free), coupon_code, store_id, use_trial,
	 * grace_period_days, require_public_plan.
	 *
	 * Paid Stripe subscriptions start pending and only activate on a
	 * verified webhook event. Manual paid subscriptions start pending
	 * until a payment is recorded. Trials and free plans start live.
	 *
	 * @param array $input Raw input.
	 * @return object|WP_Error Subscription row or error.
	 */
	public function create_subscription( $input ) {
		$owner_id = isset( $input['owner_id'] ) ? absint( $input['owner_id'] ) : get_current_user_id();
		if ( $owner_id <= 0 || ! get_userdata( $owner_id ) ) {
			return new \WP_Error( 'esm_owner_not_found', __( 'Business owner not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( $owner_id !== get_current_user_id() && ! $this->current_user_can_manage_billing() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot create a subscription for another owner.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$plan_id       = isset( $input['plan_id'] ) ? absint( $input['plan_id'] ) : 0;
		$billing_cycle = isset( $input['billing_cycle'] ) ? sanitize_key( $input['billing_cycle'] ) : 'monthly';
		if ( ! array_key_exists( $billing_cycle, PlanCatalog::billing_cycles() ) ) {
			return new \WP_Error( 'esm_cycle_invalid', __( 'Invalid billing cycle.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$priced = $this->price_selection( $plan_id, $billing_cycle );
		if ( is_wp_error( $priced ) ) {
			return $priced;
		}
		$plan = $priced['plan'];
		$row  = $priced['price_row'];

		if ( 'active' !== $plan->status ) {
			return new \WP_Error( 'esm_plan_inactive', __( 'That plan is not available.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		if ( ! empty( $input['require_public_plan'] ) && empty( $plan->is_public ) && ! $this->current_user_can_manage_billing() ) {
			return new \WP_Error( 'esm_plan_not_public', __( 'That plan is not available.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$provider = isset( $input['provider'] ) ? sanitize_key( $input['provider'] ) : 'manual';
		if ( ! in_array( $provider, array( 'manual', 'stripe', 'free' ), true ) ) {
			$provider = 'manual';
		}
		if ( 'free' === $billing_cycle || 0.0 === $priced['subtotal'] ) {
			$provider = 'free';
		}

		$discount = 0.00;
		$coupon   = null;
		if ( ! empty( $input['coupon_code'] ) ) {
			$validated = $this->coupons->validate_for(
				$input['coupon_code'],
				$owner_id,
				$plan_id,
				$billing_cycle,
				$priced['subtotal'],
				$priced['currency']
			);
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			$coupon   = $validated['coupon'];
			$discount = $validated['discount_amount'];
		}

		$taxable = max( 0.0, $priced['subtotal'] - $discount );
		$tax     = $priced['tax_inclusive']
			? round( $taxable - ( $taxable / ( 1 + $priced['tax_rate'] / 100 ) ), 2 )
			: round( $taxable * $priced['tax_rate'] / 100, 2 );
		$amount  = $priced['tax_inclusive'] ? $taxable : round( $taxable + $tax, 2 );

		$use_trial   = ! isset( $input['use_trial'] ) || ! empty( $input['use_trial'] );
		$trial_days  = $use_trial && ! empty( $row->trial_enabled ) ? (int) $row->trial_days : 0;
		$now         = time();
		$period_from = $trial_days > 0 ? strtotime( '+' . $trial_days . ' days', $now ) : $now;
		$period_end  = self::period_end_timestamp( $billing_cycle, $period_from );

		if ( 'free' === $provider ) {
			$status = self::STATUS_ACTIVE;
		} elseif ( $trial_days > 0 && 'stripe' !== $provider ) {
			$status = self::STATUS_TRIALING;
		} else {
			// Stripe trials also start pending: checkout + webhook confirm.
			$status = self::STATUS_PENDING;
		}

		$version = $this->plans->get_latest_version( $plan_id );

		$subscription_id = $this->repository->insert(
			array(
				'owner_id'            => $owner_id,
				'plan_id'             => $plan_id,
				'plan_version_id'     => $version ? (int) $version->id : null,
				'store_id'            => ! empty( $input['store_id'] ) ? absint( $input['store_id'] ) : null,
				'billing_cycle'       => $billing_cycle,
				'amount'              => $amount,
				'currency'            => $priced['currency'],
				'subtotal_amount'     => $priced['subtotal'],
				'discount_amount'     => $discount,
				'tax_amount'          => $tax,
				'setup_fee'           => $priced['setup_fee'],
				'coupon_id'           => $coupon ? (int) $coupon->id : null,
				'provider'            => $provider,
				'status'              => $status,
				'auto_renew'          => ! empty( $row->auto_renew ) ? 1 : 0,
				'started_at'          => gmdate( 'Y-m-d H:i:s', $now ),
				'trial_started_at'    => $trial_days > 0 ? gmdate( 'Y-m-d H:i:s', $now ) : null,
				'trial_ends_at'       => $trial_days > 0 ? gmdate( 'Y-m-d H:i:s', $period_from ) : null,
				'current_period_start' => gmdate( 'Y-m-d H:i:s', $period_from ),
				'current_period_end'  => $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : null,
				'next_renewal_at'     => $period_end && 'one_time' !== $billing_cycle ? gmdate( 'Y-m-d H:i:s', $period_end ) : null,
				'expires_at'          => 'one_time' === $billing_cycle ? null : ( $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : null ),
				'grace_period_days'   => isset( $input['grace_period_days'] ) ? absint( $input['grace_period_days'] ) : 7,
				'metadata_json'       => wp_json_encode(
					array(
						'trial_days'        => $trial_days,
						'trial_card_required' => ! empty( $row->trial_card_required ),
						'coupon_code'       => $coupon ? $coupon->code : null,
						'coupon_duration'   => $coupon ? $coupon->duration_type : null,
						'tax_rate'          => $priced['tax_rate'],
						'tax_inclusive'     => $priced['tax_inclusive'],
					)
				),
			)
		);

		if ( ! $subscription_id ) {
			return new \WP_Error( 'esm_subscription_create_failed', __( 'Could not create the subscription.', 'ecommerce-saas-manager' ) );
		}

		$this->sync_items( $subscription_id, $plan, $billing_cycle, $priced, $discount, $period_from, $period_end );
		$subscription = $this->repository->get( $subscription_id );

		$this->record_history( $subscription, 'subscription.created', null, $status, array( 'provider' => $provider ) );

		// First invoice: setup fee + first period (trial period is free).
		if ( 'free' !== $provider ) {
			$items = array();
			if ( $priced['setup_fee'] > 0 ) {
				$items[] = array(
					'item_type'   => 'setup_fee',
					'description' => __( 'Setup fee', 'ecommerce-saas-manager' ),
					'amount'      => $priced['setup_fee'],
				);
			}
			$items[] = array(
				'item_type'    => 'plan',
				'reference_id' => $plan_id,
				'description'  => sprintf(
					/* translators: 1: plan name, 2: billing cycle. */
					__( '%1$s plan (%2$s)', 'ecommerce-saas-manager' ),
					$plan->name,
					$billing_cycle
				),
				'amount'       => $trial_days > 0 ? 0.00 : $priced['subtotal'],
				'period_start' => gmdate( 'Y-m-d H:i:s', $period_from ),
				'period_end'   => $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : null,
			);

			$this->invoices->create_for_subscription(
				$subscription,
				$items,
				array(
					'status'          => ( $trial_days > 0 && 0.0 === $priced['setup_fee'] ) ? 'paid' : 'unpaid',
					'discount_amount' => $trial_days > 0 ? 0.00 : $discount,
					'tax_amount'      => $trial_days > 0 ? 0.00 : $tax,
					'tax_inclusive'   => $priced['tax_inclusive'],
					'provider'        => $provider,
				)
			);
		}

		// Consume the coupon now only when no payment confirmation is
		// outstanding; pending Stripe/manual checkouts record usage on
		// verified payment instead.
		if ( $coupon && in_array( $status, array( self::STATUS_ACTIVE, self::STATUS_TRIALING ), true ) ) {
			$this->coupons->record_usage(
				$coupon,
				$owner_id,
				$subscription_id,
				$discount,
				$priced['currency'],
				0,
				0,
				'coupon-' . $coupon->id . '-sub-' . $subscription_id . '-initial'
			);
		}

		/**
		 * Fires after a subscription is created.
		 *
		 * @param object $subscription Subscription row.
		 */
		do_action( 'ecommerce_saas_manager_subscription_created', $subscription );

		return $this->repository->get( $subscription_id );
	}

	/**
	 * Transition a subscription to a new status with history + hooks.
	 *
	 * @param int    $subscription_id Subscription ID.
	 * @param string $new_status Target status.
	 * @param string $event_type History event type.
	 * @param array  $fields Extra column updates.
	 * @param array  $context History context.
	 * @param bool   $force Skip transition-map validation (webhooks).
	 * @return object|WP_Error
	 */
	public function transition( $subscription_id, $new_status, $event_type, $fields = array(), $context = array(), $force = false ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $new_status, self::statuses(), true ) ) {
			return new \WP_Error( 'esm_status_invalid', __( 'Invalid subscription status.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		if ( ! $force && $subscription->status !== $new_status && ! $this->is_transition_allowed( $subscription->status, $new_status ) ) {
			return new \WP_Error(
				'esm_transition_invalid',
				sprintf(
					/* translators: 1: current status, 2: target status. */
					__( 'Cannot move a subscription from %1$s to %2$s.', 'ecommerce-saas-manager' ),
					$subscription->status,
					$new_status
				),
				array( 'status' => 409 )
			);
		}

		$fields['status'] = $new_status;
		$this->repository->update( $subscription_id, $fields );
		$updated = $this->repository->get( $subscription_id );

		$this->record_history( $updated, $event_type, $subscription->status, $new_status, $context );

		/**
		 * Fires on every subscription status change.
		 *
		 * @param object $updated Subscription row after the change.
		 * @param string $from_status Previous status.
		 * @param string $new_status New status.
		 */
		do_action( 'ecommerce_saas_manager_subscription_status_changed', $updated, $subscription->status, $new_status );

		return $updated;
	}

	/**
	 * Allowed lifecycle transitions.
	 *
	 * @param string $from Current status.
	 * @param string $to Target status.
	 * @return bool
	 */
	private function is_transition_allowed( $from, $to ) {
		$map = array(
			self::STATUS_PENDING   => array( self::STATUS_TRIALING, self::STATUS_ACTIVE, self::STATUS_CANCELLED, self::STATUS_EXPIRED ),
			self::STATUS_TRIALING  => array( self::STATUS_ACTIVE, self::STATUS_PAST_DUE, self::STATUS_SUSPENDED, self::STATUS_CANCELLED, self::STATUS_EXPIRED ),
			self::STATUS_ACTIVE    => array( self::STATUS_PAST_DUE, self::STATUS_SUSPENDED, self::STATUS_CANCELLED, self::STATUS_EXPIRED, self::STATUS_TRIALING ),
			self::STATUS_PAST_DUE  => array( self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_CANCELLED, self::STATUS_EXPIRED ),
			self::STATUS_SUSPENDED => array( self::STATUS_ACTIVE, self::STATUS_TRIALING, self::STATUS_CANCELLED, self::STATUS_EXPIRED ),
			self::STATUS_CANCELLED => array( self::STATUS_ACTIVE, self::STATUS_TRIALING, self::STATUS_EXPIRED ),
			self::STATUS_EXPIRED   => array( self::STATUS_ACTIVE, self::STATUS_TRIALING, self::STATUS_PENDING ),
		);

		return isset( $map[ $from ] ) && in_array( $to, $map[ $from ], true );
	}

	/**
	 * Activate (or re-activate) after verified payment/manual record.
	 *
	 * @param int   $subscription_id Subscription ID.
	 * @param array $fields Extra updates (provider IDs, period dates).
	 * @param array $context History context.
	 * @return object|WP_Error
	 */
	public function activate( $subscription_id, $fields = array(), $context = array() ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$in_trial = ! empty( $subscription->trial_ends_at ) && strtotime( $subscription->trial_ends_at ) > time()
			&& empty( $context['force_active'] );
		$status   = $in_trial ? self::STATUS_TRIALING : self::STATUS_ACTIVE;

		$fields = array_merge(
			array(
				'cancel_at_period_end' => 0,
				'cancelled_at'         => null,
				'grace_period_ends_at' => null,
				'failed_payment_count' => 0,
			),
			$fields
		);
		if ( ! empty( $context['payment_received'] ) ) {
			$fields['last_payment_at'] = current_time( 'mysql' );
		}

		$updated = $this->transition( $subscription_id, $status, 'subscription.activated', $fields, $context, true );

		if ( ! is_wp_error( $updated ) && ! empty( $updated->coupon_id ) ) {
			$coupon = $this->coupons->repository()->get( $updated->coupon_id );
			if ( $coupon ) {
				$this->coupons->record_usage(
					$coupon,
					$updated->owner_id,
					$updated->id,
					$updated->discount_amount,
					$updated->currency,
					isset( $context['payment_id'] ) ? absint( $context['payment_id'] ) : 0,
					isset( $context['invoice_id'] ) ? absint( $context['invoice_id'] ) : 0,
					'coupon-' . $coupon->id . '-sub-' . $updated->id . '-initial'
				);
			}
		}

		return $updated;
	}

	/**
	 * Whether a pending-payment subscription may instead start
	 * the plan's free trial (pure, unit-testable).
	 *
	 * Only an unpaid first checkout qualifies: no payment yet, no
	 * trial already used on this subscription, no provider
	 * subscription/pending renewal to conflict with, the plan
	 * price offers a no-card trial, and the owner is under the
	 * max trial websites cap.
	 *
	 * @param object|null $subscription Subscription row.
	 * @param object|null $price_row    Plan price row for its cycle.
	 * @param int         $trial_used   Trial subscriptions owner ever started.
	 * @return bool
	 */
	public static function pending_trial_eligible( $subscription, $price_row, $trial_used ) {
		if ( ! $subscription || ! $price_row || (int) $trial_used >= self::MAX_TRIAL_WEBSITES ) {
			return false;
		}
		$metadata = isset( $subscription->metadata_json ) ? json_decode( (string) $subscription->metadata_json, true ) : null;
		$metadata = is_array( $metadata ) ? $metadata : array();

		return self::STATUS_PENDING === $subscription->status
			&& (float) $subscription->amount > 0
			&& ! in_array( (string) $subscription->billing_cycle, array( 'free', 'one_time' ), true )
			&& empty( $subscription->last_payment_at )
			&& empty( $subscription->trial_started_at )
			&& empty( $subscription->trial_ends_at )
			&& empty( $subscription->provider_subscription_id )
			&& empty( $metadata['pending_renewal'] )
			&& ! empty( $price_row->trial_enabled )
			&& (int) $price_row->trial_days > 0
			&& empty( $price_row->trial_card_required );
	}

	/**
	 * Free-trial days available to a pending subscription, or 0
	 * when Start free trial should not be offered.
	 *
	 * @param object|null $subscription Subscription row.
	 * @return int
	 */
	public function pending_trial_days( $subscription ) {
		if ( ! $subscription || self::STATUS_PENDING !== $subscription->status ) {
			return 0;
		}
		$plan = $this->plans->get_plan( (int) $subscription->plan_id );
		if ( ! $plan || 'active' !== $plan->status ) {
			return 0;
		}
		$prices    = $this->plans->get_prices( (int) $subscription->plan_id );
		$price_row = isset( $prices[ $subscription->billing_cycle ] ) && ! empty( $prices[ $subscription->billing_cycle ]->is_active )
			? $prices[ $subscription->billing_cycle ] : null;
		$trial_used = $this->repository->count_trial_subscriptions_for_owner( (int) $subscription->owner_id );
		if ( ! self::pending_trial_eligible( $subscription, $price_row, $trial_used ) ) {
			return 0;
		}
		// An open provider invoice must be settled/cancelled with
		// the provider first; never silently void it locally.
		foreach ( $this->invoices->repository()->list_invoices( array( 'subscription_id' => (int) $subscription->id, 'limit' => 100 ) ) as $invoice ) {
			if ( in_array( $invoice->status, array( 'unpaid', 'overdue' ), true ) && ! empty( $invoice->provider_invoice_id ) ) {
				return 0;
			}
		}
		return (int) $price_row->trial_days;
	}

	/**
	 * Start the free trial on a pending-payment subscription
	 * instead of paying now (owner choice from Subscriptions).
	 *
	 * The same subscription converts to trialing for the plan's
	 * trial days (1 month on current plans), the unpaid first
	 * invoice is voided and replaced with the $0 trial invoice
	 * (a setup fee, if the plan has one, stays due), and the
	 * status-change hook generates the saved pending-onboarding
	 * website exactly as a confirmed payment would. Trial cap
	 * (max 3 trial websites) is enforced here, not only in UI.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @param int $owner_id        Expected owner ID (0 = any caller
	 *                             with billing access).
	 * @return object|WP_Error Updated subscription row.
	 */
	public function start_trial_from_pending( $subscription_id, $owner_id = 0 ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ( $owner_id && (int) $subscription->owner_id !== (int) $owner_id )
			|| ( get_current_user_id() > 0 && ! $this->current_user_can_access( $subscription ) ) ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot start a trial for another owner.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$priced = $this->price_selection( (int) $subscription->plan_id, (string) $subscription->billing_cycle );
		if ( is_wp_error( $priced ) ) {
			return $priced;
		}
		if ( 'active' !== $priced['plan']->status ) {
			return new \WP_Error( 'esm_plan_inactive', __( 'That plan is not available.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$trial_used = $this->repository->count_trial_subscriptions_for_owner( (int) $subscription->owner_id );
		if ( ! self::pending_trial_eligible( $subscription, $priced['price_row'], $trial_used ) ) {
			return new \WP_Error(
				'esm_trial_not_available',
				$trial_used >= self::MAX_TRIAL_WEBSITES
					? sprintf(
						/* translators: %d: max trial websites. */
						__( 'You have used your %d trial websites. Please pay now to activate this plan — paid websites have no limit.', 'ecommerce-saas-manager' ),
						self::MAX_TRIAL_WEBSITES
					)
					: __( 'A free trial is not available for this subscription. Please pay now to activate this plan.', 'ecommerce-saas-manager' ),
				array( 'status' => 409 )
			);
		}

		$invoices       = $this->invoices->repository()->list_invoices( array( 'subscription_id' => (int) $subscription->id, 'limit' => 100 ) );
		$trial_invoice  = null;
		foreach ( $invoices as $invoice ) {
			if ( in_array( $invoice->status, array( 'unpaid', 'overdue' ), true ) && ! empty( $invoice->provider_invoice_id ) ) {
				return new \WP_Error( 'esm_trial_provider_invoice', __( 'A provider invoice is already open for this plan. Please pay now, or contact support to cancel it before starting a trial.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
			}
			$invoice_metadata = ! empty( $invoice->metadata_json ) ? json_decode( (string) $invoice->metadata_json, true ) : null;
			if ( is_array( $invoice_metadata ) && ! empty( $invoice_metadata['trial_started_from_pending'] ) ) {
				$trial_invoice = $invoice;
			}
		}

		$trial_days  = (int) $priced['price_row']->trial_days;
		$now         = time();
		$trial_end   = strtotime( '+' . $trial_days . ' days', $now );
		$period_end  = self::period_end_timestamp( (string) $subscription->billing_cycle, $trial_end );
		$setup_fee   = round( (float) $subscription->setup_fee, 2 );

		if ( ! $trial_invoice ) {
			$items = array();
			if ( $setup_fee > 0 ) {
				$items[] = array(
					'item_type'   => 'setup_fee',
					'description' => __( 'Setup fee', 'ecommerce-saas-manager' ),
					'amount'      => $setup_fee,
				);
			}
			$items[] = array(
				'item_type'    => 'plan',
				'reference_id' => (int) $subscription->plan_id,
				'description'  => sprintf(
					/* translators: 1: plan name, 2: billing cycle. */
					__( '%1$s plan (%2$s) — free trial', 'ecommerce-saas-manager' ),
					$priced['plan']->name,
					$subscription->billing_cycle
				),
				'amount'       => 0.00,
				'period_start' => gmdate( 'Y-m-d H:i:s', $trial_end ),
				'period_end'   => $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : null,
			);
			$trial_invoice_id = $this->invoices->create_for_subscription(
				$subscription,
				$items,
				array(
					'status'   => $setup_fee > 0 ? 'unpaid' : 'paid',
					'provider' => 'manual',
					'notes'    => __( 'Free trial started instead of paying now. No payment required during the trial.', 'ecommerce-saas-manager' ),
					'metadata' => array(
						'trial_started_from_pending' => true,
						'trial_days'                 => $trial_days,
					),
				)
			);
			if ( is_wp_error( $trial_invoice_id ) ) {
				return $trial_invoice_id;
			}
			$trial_invoice = $this->invoices->repository()->get( (int) $trial_invoice_id );
		}

		// Void the unpaid pay-now invoice(s): the trial replaces
		// them, so Billing never shows the plan price as due.
		foreach ( $invoices as $invoice ) {
			if ( $trial_invoice && (int) $invoice->id === (int) $trial_invoice->id ) {
				continue;
			}
			if ( ! in_array( $invoice->status, array( 'unpaid', 'overdue' ), true ) ) {
				continue;
			}
			$note = trim( (string) $invoice->notes );
			$note = ( '' !== $note ? $note . ' ' : '' ) . __( 'Voided — owner started the free trial instead of paying now.', 'ecommerce-saas-manager' );
			if ( ! $this->invoices->repository()->update(
				(int) $invoice->id,
				array(
					'status'     => 'void',
					'amount_due' => 0,
					'notes'      => $note,
				)
			) ) {
				return new \WP_Error( 'esm_trial_invoice_void_failed', __( 'We could not update the pending invoice. Please try again or contact support.', 'ecommerce-saas-manager' ), array( 'status' => 500 ) );
			}
		}

		$metadata = ! empty( $subscription->metadata_json ) ? json_decode( (string) $subscription->metadata_json, true ) : array();
		$metadata = is_array( $metadata ) ? $metadata : array();
		// pending_onboarding stays: the status-change hook uses
		// it to generate the saved website on trial start.
		$metadata['trial_days']                    = $trial_days;
		$metadata['trial_card_required']           = false;
		$metadata['trial_started_from_pending_at'] = current_time( 'mysql' );
		$metadata['trial_invoice_id']              = $trial_invoice ? (int) $trial_invoice->id : 0;

		$updated = $this->transition(
			(int) $subscription->id,
			self::STATUS_TRIALING,
			'subscription.trial_started',
			array(
				'provider'              => 'manual',
				'auto_renew'            => 0,
				'started_at'            => gmdate( 'Y-m-d H:i:s', $now ),
				'trial_started_at'      => gmdate( 'Y-m-d H:i:s', $now ),
				'trial_ends_at'         => gmdate( 'Y-m-d H:i:s', $trial_end ),
				'current_period_start'  => gmdate( 'Y-m-d H:i:s', $trial_end ),
				'current_period_end'    => $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : null,
				'next_renewal_at'       => $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : null,
				'expires_at'            => $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : null,
				'cancel_at_period_end'  => 0,
				'cancelled_at'          => null,
				'grace_period_ends_at'  => null,
				'failed_payment_count'  => 0,
				'metadata_json'         => wp_json_encode( $metadata ),
			),
			array(
				'source'     => 'pending_payment',
				'trial_days' => $trial_days,
				'invoice_id' => $trial_invoice ? (int) $trial_invoice->id : 0,
			)
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		if ( ! empty( $updated->coupon_id ) ) {
			$coupon = $this->coupons->repository()->get( $updated->coupon_id );
			if ( $coupon ) {
				$this->coupons->record_usage(
					$coupon,
					$updated->owner_id,
					$updated->id,
					$updated->discount_amount,
					$updated->currency,
					0,
					$trial_invoice ? (int) $trial_invoice->id : 0,
					'coupon-' . $coupon->id . '-sub-' . $updated->id . '-initial'
				);
			}
		}

		return $updated;
	}

	/**
	 * Mark past due and start the grace period (payment failure).
	 *
	 * @param int   $subscription_id Subscription ID.
	 * @param array $context History context.
	 * @return object|WP_Error
	 */
	public function mark_past_due( $subscription_id, $context = array() ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$grace_days = isset( $subscription->grace_period_days ) ? (int) $subscription->grace_period_days : 7;
		$grace_end  = ! empty( $subscription->grace_period_ends_at ) && self::STATUS_PAST_DUE === $subscription->status
			? $subscription->grace_period_ends_at
			: gmdate( 'Y-m-d H:i:s', time() + ( $grace_days * DAY_IN_SECONDS ) );

		$updated = $this->transition(
			$subscription_id,
			self::STATUS_PAST_DUE,
			'subscription.payment_failed',
			array(
				'grace_period_ends_at' => $grace_end,
				'failed_payment_count' => (int) $subscription->failed_payment_count + 1,
			),
			$context,
			true
		);

		if ( ! is_wp_error( $updated ) ) {
			/**
			 * Fires when a subscription payment fails (notify owner).
			 *
			 * @param object $updated Subscription row.
			 */
			do_action( 'ecommerce_saas_manager_subscription_payment_failed', $updated, $context );
		}

		return $updated;
	}

	/**
	 * Cancel a subscription (now or at period end).
	 *
	 * @param int  $subscription_id Subscription ID.
	 * @param bool $at_period_end Cancel at period end instead of now.
	 * @param bool $sync_provider Also cancel at Stripe.
	 * @return object|WP_Error
	 */
	public function cancel( $subscription_id, $at_period_end = false, $sync_provider = true ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $this->current_user_can_access( $subscription ) ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot manage that subscription.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		if ( $sync_provider && 'stripe' === $subscription->provider && ! empty( $subscription->provider_subscription_id ) && $this->stripe ) {
			$result = $this->stripe->cancel_subscription( $subscription, $at_period_end );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( $at_period_end && in_array( $subscription->status, array( self::STATUS_ACTIVE, self::STATUS_TRIALING ), true ) ) {
			$this->repository->update(
				$subscription_id,
				array(
					'cancel_at_period_end' => 1,
					'auto_renew'           => 0,
				)
			);
			$updated = $this->repository->get( $subscription_id );
			$this->record_history( $updated, 'subscription.cancel_scheduled', $subscription->status, $subscription->status, array( 'at_period_end' => true ) );
			return $updated;
		}

		return $this->transition(
			$subscription_id,
			self::STATUS_CANCELLED,
			'subscription.cancelled',
			array(
				'cancelled_at'         => current_time( 'mysql' ),
				'cancel_at_period_end' => 0,
				'auto_renew'           => 0,
				'next_renewal_at'      => null,
			)
		);
	}

	/**
	 * Resume a subscription (undo scheduled cancel, or reactivate a
	 * cancelled/suspended subscription whose period is still open).
	 *
	 * @param int  $subscription_id Subscription ID.
	 * @param bool $sync_provider Also resume at Stripe.
	 * @return object|WP_Error
	 */
	public function resume( $subscription_id, $sync_provider = true ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $this->current_user_can_access( $subscription ) ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot manage that subscription.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		if ( $sync_provider && 'stripe' === $subscription->provider && ! empty( $subscription->provider_subscription_id ) && $this->stripe ) {
			$result = $this->stripe->resume_subscription( $subscription );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( ! empty( $subscription->cancel_at_period_end ) ) {
			$this->repository->update(
				$subscription_id,
				array(
					'cancel_at_period_end' => 0,
					'auto_renew'           => 1,
					'next_renewal_at'      => $subscription->current_period_end,
				)
			);
			$updated = $this->repository->get( $subscription_id );
			$this->record_history( $updated, 'subscription.resumed', $subscription->status, $subscription->status, array() );
			return $updated;
		}

		$period_open = empty( $subscription->current_period_end ) || strtotime( $subscription->current_period_end ) > time();
		if ( in_array( $subscription->status, array( self::STATUS_CANCELLED, self::STATUS_SUSPENDED ), true ) && $period_open ) {
			return $this->transition(
				$subscription_id,
				self::STATUS_ACTIVE,
				'subscription.resumed',
				array(
					'cancelled_at'         => null,
					'grace_period_ends_at' => null,
					'auto_renew'           => 1,
					'next_renewal_at'      => $subscription->current_period_end,
				)
			);
		}

		return new \WP_Error(
			'esm_resume_requires_payment',
			__( 'This subscription cannot be resumed without a new payment. Please renew or subscribe again.', 'ecommerce-saas-manager' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Extend a subscription by days (admin/manual renewal).
	 *
	 * @param int $subscription_id Subscription ID.
	 * @param int $days Days to add to the period end.
	 * @return object|WP_Error
	 */
	public function extend( $subscription_id, $days ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $this->current_user_can_manage_billing() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot extend subscriptions.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$days = absint( $days );
		if ( $days <= 0 ) {
			return new \WP_Error( 'esm_extend_days_invalid', __( 'Enter a positive number of days.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$base       = ! empty( $subscription->current_period_end ) && strtotime( $subscription->current_period_end ) > time()
			? strtotime( $subscription->current_period_end )
			: time();
		$new_end    = strtotime( '+' . $days . ' days', $base );
		$new_status = in_array( $subscription->status, array( self::STATUS_TRIALING ), true )
			? self::STATUS_TRIALING
			: self::STATUS_ACTIVE;

		return $this->transition(
			$subscription_id,
			$new_status,
			'subscription.extended',
			array(
				'current_period_end'   => gmdate( 'Y-m-d H:i:s', $new_end ),
				'next_renewal_at'      => gmdate( 'Y-m-d H:i:s', $new_end ),
				'expires_at'           => gmdate( 'Y-m-d H:i:s', $new_end ),
				'grace_period_ends_at' => null,
				'cancelled_at'         => null,
				'cancel_at_period_end' => 0,
			),
			array( 'days' => $days ),
			true
		);
	}

	/**
	 * Upgrade/downgrade plan and/or change billing cycle with
	 * proration. Returns the updated subscription plus proration.
	 *
	 * @param int    $subscription_id Subscription ID.
	 * @param int    $new_plan_id New plan ID (0 = keep).
	 * @param string $new_cycle New billing cycle ('' = keep).
	 * @param string $direction upgrade|downgrade|change (for history).
	 * @return array|WP_Error {subscription, proration, invoice_id}
	 */
	public function change_plan( $subscription_id, $new_plan_id = 0, $new_cycle = '', $direction = 'change' ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $this->current_user_can_access( $subscription ) ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot manage that subscription.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		if ( in_array( $subscription->status, array( self::STATUS_CANCELLED, self::STATUS_EXPIRED ), true ) ) {
			return new \WP_Error( 'esm_subscription_closed', __( 'A cancelled or expired subscription cannot change plan. Please subscribe again.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}

		$plan_id = $new_plan_id > 0 ? absint( $new_plan_id ) : (int) $subscription->plan_id;
		$cycle   = '' !== $new_cycle ? sanitize_key( $new_cycle ) : $subscription->billing_cycle;

		$priced = $this->price_selection( $plan_id, $cycle );
		if ( is_wp_error( $priced ) ) {
			return $priced;
		}
		if ( 'active' !== $priced['plan']->status ) {
			return new \WP_Error( 'esm_plan_inactive', __( 'That plan is not available.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$discount = 0.00;
		if ( ! empty( $subscription->coupon_id ) ) {
			$coupon = $this->coupons->repository()->get( $subscription->coupon_id );
			if ( $coupon && 'first_payment' !== $coupon->duration_type ) {
				$validated = $this->coupons->validate_for(
					$coupon->code,
					$subscription->owner_id,
					$plan_id,
					$cycle,
					$priced['subtotal'],
					$priced['currency'],
					$subscription_id
				);
				if ( ! is_wp_error( $validated ) ) {
					$discount = $validated['discount_amount'];
				}
			}
		}

		$taxable = max( 0.0, $priced['subtotal'] - $discount );
		$tax     = $priced['tax_inclusive']
			? round( $taxable - ( $taxable / ( 1 + $priced['tax_rate'] / 100 ) ), 2 )
			: round( $taxable * $priced['tax_rate'] / 100, 2 );
		$amount  = $priced['tax_inclusive'] ? $taxable : round( $taxable + $tax, 2 );

		$period_start = ! empty( $subscription->current_period_start ) ? strtotime( $subscription->current_period_start ) : time();
		$period_end   = ! empty( $subscription->current_period_end ) ? strtotime( $subscription->current_period_end ) : time();
		$proration    = self::calculate_proration(
			(float) $subscription->amount,
			$amount,
			$period_start,
			$period_end,
			time(),
			$cycle !== $subscription->billing_cycle
		);

		// Provider sync first: if Stripe refuses, local terms stay put.
		if ( 'stripe' === $subscription->provider && ! empty( $subscription->provider_subscription_id ) && $this->stripe ) {
			$result = $this->stripe->change_subscription_plan( $subscription, $plan_id, $cycle );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$version   = $this->plans->get_latest_version( $plan_id );
		$new_end   = $cycle !== $subscription->billing_cycle
			? self::period_end_timestamp( $cycle, time() )
			: $period_end;
		$old_plan  = (int) $subscription->plan_id;
		$old_cycle = $subscription->billing_cycle;

		$this->repository->update(
			$subscription_id,
			array(
				'plan_id'              => $plan_id,
				'plan_version_id'      => $version ? (int) $version->id : $subscription->plan_version_id,
				'billing_cycle'        => $cycle,
				'amount'               => $amount,
				'currency'             => $priced['currency'],
				'subtotal_amount'      => $priced['subtotal'],
				'discount_amount'      => $discount,
				'tax_amount'           => $tax,
				'current_period_start' => $cycle !== $old_cycle ? gmdate( 'Y-m-d H:i:s' ) : $subscription->current_period_start,
				'current_period_end'   => $new_end ? gmdate( 'Y-m-d H:i:s', $new_end ) : null,
				'next_renewal_at'      => $new_end && 'one_time' !== $cycle ? gmdate( 'Y-m-d H:i:s', $new_end ) : null,
				'expires_at'           => 'one_time' === $cycle ? null : ( $new_end ? gmdate( 'Y-m-d H:i:s', $new_end ) : null ),
			)
		);

		$updated = $this->repository->get( $subscription_id );
		$this->sync_items( $subscription_id, $priced['plan'], $cycle, $priced, $discount, time(), $new_end );

		$invoice_id = null;
		if ( 'stripe' !== $subscription->provider && abs( $proration['net'] ) >= 0.01 ) {
			$invoice_id = $this->invoices->create_for_subscription(
				$updated,
				array(
					array(
						'item_type'    => 'proration',
						'reference_id' => $plan_id,
						'description'  => sprintf(
							/* translators: %s: plan name. */
							__( 'Proration for %s plan change', 'ecommerce-saas-manager' ),
							$priced['plan']->name
						),
						'amount'       => $proration['net'],
					),
				),
				array(
					'status'   => $proration['net'] > 0 ? 'unpaid' : 'paid',
					'provider' => $subscription->provider,
					'notes'    => $proration['net'] < 0
						? __( 'Credit from plan change proration.', 'ecommerce-saas-manager' )
						: __( 'Amount due from plan change proration.', 'ecommerce-saas-manager' ),
				)
			);
			if ( is_wp_error( $invoice_id ) ) {
				$invoice_id = null;
			}
		}

		$this->repository->insert_history(
			array(
				'subscription_id' => $subscription_id,
				'owner_id'        => (int) $subscription->owner_id,
				'event_type'      => 'subscription.' . sanitize_key( $direction ),
				'from_status'     => $subscription->status,
				'to_status'       => $updated->status,
				'from_plan_id'    => $old_plan,
				'to_plan_id'      => $plan_id,
				'amount'          => $proration['net'],
				'currency'        => $priced['currency'],
				'actor_user_id'   => get_current_user_id(),
				'provider'        => $subscription->provider,
				'message'         => sprintf(
					/* translators: 1: old cycle, 2: new cycle. */
					__( 'Plan changed (%1$s to %2$s) with proration.', 'ecommerce-saas-manager' ),
					$old_cycle,
					$cycle
				),
				'context'         => array( 'proration' => $proration, 'invoice_id' => $invoice_id ),
			)
		);

		return array(
			'subscription' => $updated,
			'proration'    => $proration,
			'invoice_id'   => $invoice_id,
		);
	}

	/**
	 * Apply a coupon to an existing subscription.
	 *
	 * @param int    $subscription_id Subscription ID.
	 * @param string $code Coupon code.
	 * @return array|WP_Error {subscription, discount_amount}
	 */
	public function apply_coupon( $subscription_id, $code ) {
		$subscription = $this->repository->get( $subscription_id );
		if ( ! $subscription ) {
			return new \WP_Error( 'esm_subscription_not_found', __( 'Subscription not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! $this->current_user_can_access( $subscription ) ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you cannot manage that subscription.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$validated = $this->coupons->validate_for(
			$code,
			$subscription->owner_id,
			$subscription->plan_id,
			$subscription->billing_cycle,
			(float) $subscription->subtotal_amount,
			$subscription->currency,
			$subscription_id
		);
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		$coupon   = $validated['coupon'];
		$discount = $validated['discount_amount'];

		if ( 'stripe' === $subscription->provider && ! empty( $subscription->provider_subscription_id ) && $this->stripe ) {
			$result = $this->stripe->apply_coupon_to_subscription( $subscription, $coupon );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$taxable  = max( 0.0, (float) $subscription->subtotal_amount - $discount );
		$metadata = ! empty( $subscription->metadata_json ) ? json_decode( $subscription->metadata_json, true ) : array();
		$tax_rate = is_array( $metadata ) && isset( $metadata['tax_rate'] ) ? (float) $metadata['tax_rate'] : 0.0;
		$tax_incl = is_array( $metadata ) && ! empty( $metadata['tax_inclusive'] );
		if ( $tax_rate > 0 ) {
			$tax    = $tax_incl
				? round( $taxable - ( $taxable / ( 1 + $tax_rate / 100 ) ), 2 )
				: round( $taxable * $tax_rate / 100, 2 );
			$amount = $tax_incl ? $taxable : round( $taxable + $tax, 2 );
		} else {
			$tax    = (float) $subscription->tax_amount;
			$amount = round( $taxable + $tax, 2 );
		}
		$this->repository->update(
			$subscription_id,
			array(
				'coupon_id'       => (int) $coupon->id,
				'discount_amount' => $discount,
				'tax_amount'      => $tax,
				'amount'          => $amount,
			)
		);

		$updated = $this->repository->get( $subscription_id );
		$this->record_history(
			$updated,
			'subscription.coupon_applied',
			$subscription->status,
			$updated->status,
			array( 'coupon_id' => (int) $coupon->id, 'discount_amount' => $discount )
		);

		return array(
			'subscription'    => $updated,
			'discount_amount' => $discount,
		);
	}

	/**
	 * Process due lifecycle transitions (trial end, period end,
	 * grace end, suspension expiry, stale pending). Safe to run
	 * repeatedly; Stripe-managed renewals are left to webhooks.
	 *
	 * @return int Number of subscriptions transitioned.
	 */
	public function process_due_transitions() {
		$changed = 0;

		foreach ( $this->repository->get_due_for_transition() as $subscription ) {
			$now = time();

			if ( self::STATUS_TRIALING === $subscription->status
				&& ! empty( $subscription->trial_ends_at ) && strtotime( $subscription->trial_ends_at ) <= $now ) {
				if ( 'free' === $subscription->provider ) {
					$this->transition( $subscription->id, self::STATUS_ACTIVE, 'subscription.trial_ended', array(), array(), true );
					$changed++;
				} elseif ( 'stripe' !== $subscription->provider ) {
					// Trial expired unpaid: record the amount due as
					// an unpaid invoice, then past_due so the owner
					// dashboard shows Pay now (Stripe Checkout).
					$this->create_renewal_invoice( $subscription, 'trial_expired' );
					$this->mark_past_due( $subscription->id, array( 'reason' => 'trial_ended_without_payment' ) );
					$changed++;
				}
				continue;
			}

			if ( self::STATUS_ACTIVE === $subscription->status
				&& ! empty( $subscription->current_period_end ) && strtotime( $subscription->current_period_end ) <= $now ) {
				if ( ! empty( $subscription->cancel_at_period_end ) ) {
					$this->transition(
						$subscription->id,
						self::STATUS_CANCELLED,
						'subscription.cancelled_at_period_end',
						array( 'cancelled_at' => current_time( 'mysql' ), 'next_renewal_at' => null ),
						array(),
						true
					);
					$changed++;
				} elseif ( 'free' === $subscription->provider ) {
					$end = self::period_end_timestamp( $subscription->billing_cycle, $now );
					$this->repository->update(
						$subscription->id,
						array(
							'current_period_start' => gmdate( 'Y-m-d H:i:s', $now ),
							'current_period_end'   => $end ? gmdate( 'Y-m-d H:i:s', $end ) : null,
							'next_renewal_at'      => $end ? gmdate( 'Y-m-d H:i:s', $end ) : null,
							'expires_at'           => $end ? gmdate( 'Y-m-d H:i:s', $end ) : null,
						)
					);
					$this->record_history( $this->repository->get( $subscription->id ), 'subscription.renewed', self::STATUS_ACTIVE, self::STATUS_ACTIVE, array( 'provider' => 'free' ) );
					$changed++;
				} elseif ( 'stripe' !== $subscription->provider ) {
					$this->create_renewal_invoice( $subscription, 'renewal_due' );
					$this->mark_past_due( $subscription->id, array( 'reason' => 'renewal_payment_due' ) );
					$changed++;
				}
				continue;
			}

			if ( self::STATUS_PAST_DUE === $subscription->status
				&& ! empty( $subscription->grace_period_ends_at ) && strtotime( $subscription->grace_period_ends_at ) <= $now ) {
				// Purchases/entitlements stop here (FeatureLimitEngine
				// gates on status + grace date); data is preserved.
				$updated = $this->transition(
					$subscription->id,
					self::STATUS_SUSPENDED,
					'subscription.suspended_grace_ended',
					array( 'expires_at' => gmdate( 'Y-m-d H:i:s', $now + ( 30 * DAY_IN_SECONDS ) ) ),
					array(),
					true
				);
				if ( ! is_wp_error( $updated ) ) {
					/** This action is documented in mark_past_due(). */
					do_action( 'ecommerce_saas_manager_subscription_suspended', $updated );
					$changed++;
				}
				continue;
			}

			if ( self::STATUS_SUSPENDED === $subscription->status
				&& ! empty( $subscription->expires_at ) && strtotime( $subscription->expires_at ) <= $now ) {
				$updated = $this->transition( $subscription->id, self::STATUS_EXPIRED, 'subscription.expired', array( 'next_renewal_at' => null ), array(), true );
				if ( ! is_wp_error( $updated ) ) {
					/**
					 * Fires when a subscription expires after retention.
					 *
					 * @param object $updated Subscription row.
					 */
					do_action( 'ecommerce_saas_manager_subscription_expired', $updated );
					$changed++;
				}
				continue;
			}

			if ( self::STATUS_PENDING === $subscription->status
				&& strtotime( $subscription->created_at ) <= $now - ( 7 * DAY_IN_SECONDS ) ) {
				$this->transition( $subscription->id, self::STATUS_EXPIRED, 'subscription.pending_expired', array(), array(), true );
				$changed++;
			}
		}

		$this->invoices->mark_overdue_invoices();

		return $changed;
	}


	/**
	 * Whether the owner must pay now: pending checkout, past due,
	 * suspended/expired, or a trial whose end date has passed
	 * (even before the daily cron flips it to past_due).
	 *
	 * @param object $subscription Subscription row.
	 * @return bool
	 */
	public static function needs_payment( $subscription ) {
		if ( ! $subscription ) {
			return false;
		}
		if ( in_array( $subscription->status, array( self::STATUS_PENDING, self::STATUS_PAST_DUE, self::STATUS_SUSPENDED, self::STATUS_EXPIRED ), true ) ) {
			return (float) $subscription->amount > 0;
		}
		return self::STATUS_TRIALING === $subscription->status
			&& ! empty( $subscription->trial_ends_at )
			&& strtotime( $subscription->trial_ends_at ) <= time()
			&& (float) $subscription->amount > 0;
	}

	/**
	 * Signed token for email Pay links (no login needed; the
	 * payment still applies to this owner's subscription).
	 *
	 * @param object $subscription Subscription row.
	 * @param int    $expires Expiry timestamp.
	 * @return string
	 */
	public static function pay_link_token( $subscription, $expires ) {
		return hash_hmac(
			'sha256',
			'esm_pay|' . (int) $subscription->id . '|' . (int) $subscription->owner_id . '|' . (int) $expires,
			wp_salt()
		);
	}

	/**
	 * Verify a signed email Pay link token.
	 *
	 * @param object $subscription Subscription row.
	 * @param int    $expires Expiry timestamp from the link.
	 * @param string $token Token from the link.
	 * @return bool
	 */
	public static function verify_pay_link_token( $subscription, $expires, $token ) {
		if ( ! $subscription || (int) $expires < time() || '' === (string) $token ) {
			return false;
		}
		return hash_equals( self::pay_link_token( $subscription, (int) $expires ), (string) $token );
	}

	/**
	 * Create the unpaid renewal invoice when a trial/period ends
	 * unpaid (skipped when an open invoice already exists, so
	 * re-runs never duplicate). The Stripe webhook later marks
	 * this same invoice paid with the payment record.
	 *
	 * @param object $subscription Subscription row.
	 * @param string $reason trial_expired|renewal_due.
	 */
	private function create_renewal_invoice( $subscription, $reason ) {
		if ( (float) $subscription->amount <= 0
			|| $this->invoices->repository()->get_open_for_subscription( (int) $subscription->id ) ) {
			return;
		}
		$plan = $this->plans->get_plan( (int) $subscription->plan_id );
		$this->invoices->create_for_subscription(
			$subscription,
			array(
				array(
					'item_type'    => 'plan',
					'reference_id' => (int) $subscription->plan_id,
					'description'  => sprintf(
						/* translators: 1: plan name, 2: billing cycle. */
						__( '%1$s plan renewal (%2$s)', 'ecommerce-saas-manager' ),
						$plan ? $plan->name : __( 'Subscription', 'ecommerce-saas-manager' ),
						$subscription->billing_cycle
					),
					'amount'       => (float) $subscription->subtotal_amount > 0
						? (float) $subscription->subtotal_amount : (float) $subscription->amount,
				),
			),
			array(
				'status'          => 'unpaid',
				'discount_amount' => (float) $subscription->discount_amount,
				'tax_amount'      => (float) $subscription->tax_amount,
				'provider'        => 'stripe',
				'notes'           => 'trial_expired' === $reason
					? __( 'Free trial expired — renew to keep your website live.', 'ecommerce-saas-manager' )
					: __( 'Plan renewal due.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * REST representation of a subscription (owner-safe).
	 *
	 * @param object $subscription Subscription row.
	 * @return array
	 */
	public function format_for_rest( $subscription ) {
		$plan       = $this->plans->get_plan( $subscription->plan_id );
		$trial_days = $this->pending_trial_days( $subscription );

		return array(
			'id'                    => (int) $subscription->id,
			'plan_id'               => (int) $subscription->plan_id,
			'plan_name'             => $plan ? $plan->name : null,
			'plan_version_id'       => $subscription->plan_version_id ? (int) $subscription->plan_version_id : null,
			'billing_cycle'         => $subscription->billing_cycle,
			'amount'                => (float) $subscription->amount,
			'currency'              => $subscription->currency,
			'discount_amount'       => isset( $subscription->discount_amount ) ? (float) $subscription->discount_amount : 0.0,
			'tax_amount'            => isset( $subscription->tax_amount ) ? (float) $subscription->tax_amount : 0.0,
			'provider'              => $subscription->provider,
			'status'                => $subscription->status,
			'auto_renew'            => ! empty( $subscription->auto_renew ),
			'cancel_at_period_end'  => ! empty( $subscription->cancel_at_period_end ),
			'trial_ends_at'         => isset( $subscription->trial_ends_at ) ? $subscription->trial_ends_at : null,
			'current_period_start'  => $subscription->current_period_start,
			'current_period_end'    => $subscription->current_period_end,
			'next_renewal_at'       => isset( $subscription->next_renewal_at ) ? $subscription->next_renewal_at : null,
			'expires_at'            => isset( $subscription->expires_at ) ? $subscription->expires_at : null,
			'grace_period_ends_at'  => isset( $subscription->grace_period_ends_at ) ? $subscription->grace_period_ends_at : null,
			'cancelled_at'          => $subscription->cancelled_at,
			'credit_balance'        => self::credit_balance( $subscription ),
			'needs_payment'         => self::needs_payment( $subscription ),
			'can_start_trial'       => $trial_days > 0,
			'pending_trial_days'    => $trial_days,
			'trial_expired'         => self::STATUS_TRIALING === $subscription->status && ! empty( $subscription->trial_ends_at ) && strtotime( $subscription->trial_ends_at ) <= time(),
			'created_at'            => $subscription->created_at,
		);
	}

	/**
	 * Write subscription items for the current plan selection.
	 *
	 * @param int    $subscription_id Subscription ID.
	 * @param object $plan Plan row.
	 * @param string $cycle Billing cycle.
	 * @param array  $priced From price_selection().
	 * @param float  $discount Coupon discount.
	 * @param int    $period_from Period start timestamp.
	 * @param int|null $period_end Period end timestamp.
	 */
	private function sync_items( $subscription_id, $plan, $cycle, $priced, $discount, $period_from, $period_end ) {
		$items = array(
			array(
				'item_type'    => 'plan',
				'plan_id'      => (int) $plan->id,
				'description'  => sprintf(
					/* translators: 1: plan name, 2: billing cycle. */
					__( '%1$s plan (%2$s)', 'ecommerce-saas-manager' ),
					$plan->name,
					$cycle
				),
				'quantity'     => 1,
				'unit_amount'  => $priced['subtotal'],
				'amount'       => round( $priced['subtotal'] - $discount, 2 ),
				'currency'     => $priced['currency'],
				'starts_at'    => gmdate( 'Y-m-d H:i:s', $period_from ),
				'ends_at'      => $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : null,
			),
		);

		if ( $priced['setup_fee'] > 0 ) {
			$items[] = array(
				'item_type'   => 'setup_fee',
				'plan_id'     => (int) $plan->id,
				'description' => __( 'Setup fee', 'ecommerce-saas-manager' ),
				'quantity'    => 1,
				'unit_amount' => $priced['setup_fee'],
				'amount'      => $priced['setup_fee'],
				'currency'    => $priced['currency'],
			);
		}

		$this->repository->replace_items( $subscription_id, $items );
	}

	/**
	 * Record a history row + audit log entry.
	 *
	 * @param object      $subscription Subscription row.
	 * @param string      $event_type Event type.
	 * @param string|null $from_status Previous status.
	 * @param string|null $to_status New status.
	 * @param array       $context Context.
	 */
	private function record_history( $subscription, $event_type, $from_status, $to_status, $context = array() ) {
		$this->repository->insert_history(
			array(
				'subscription_id' => (int) $subscription->id,
				'owner_id'        => (int) $subscription->owner_id,
				'event_type'      => $event_type,
				'from_status'     => $from_status,
				'to_status'       => $to_status,
				'from_plan_id'    => (int) $subscription->plan_id,
				'to_plan_id'      => (int) $subscription->plan_id,
				'amount'          => (float) $subscription->amount,
				'currency'        => $subscription->currency,
				'actor_user_id'   => get_current_user_id(),
				'provider'        => $subscription->provider,
				'context'         => $context,
			)
		);

		if ( $this->logger ) {
			$this->logger->audit(
				$event_type,
				'Subscription event recorded.',
				array(
					'subscription_id' => (int) $subscription->id,
					'owner_id'        => (int) $subscription->owner_id,
					'from_status'     => $from_status,
					'to_status'       => $to_status,
				)
			);
		}
	}
}
