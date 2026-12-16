<?php
/**
 * Stripe Billing service (spec section 28).
 *
 * Creates Stripe customers/products/prices/subscriptions, Checkout
 * and Customer Portal sessions, and syncs verified webhook objects
 * back into the local subscription/payment/invoice records. Local
 * records stay the source of truth; paid subscriptions only activate
 * on verified payment events.
 *
 * @package EcommerceSaasManager\Modules\Payments\Stripe
 */

namespace EcommerceSaasManager\Modules\Payments\Stripe;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\Coupons\CouponService;
use EcommerceSaasManager\Modules\Invoices\InvoiceService;
use EcommerceSaasManager\Modules\Payments\PaymentRepository;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stripe service.
 */
class StripeService {

	/**
	 * Settings store.
	 *
	 * @var StripeSettings
	 */
	private $settings;

	/**
	 * API client.
	 *
	 * @var StripeClient
	 */
	private $client;

	/**
	 * Subscription service.
	 *
	 * @var SubscriptionService
	 */
	private $subscriptions;

	/**
	 * Payment repository.
	 *
	 * @var PaymentRepository
	 */
	private $payments;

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
	 * Plan repository.
	 *
	 * @var PlanRepository
	 */
	private $plans;

	/**
	 * Logger (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param StripeSettings      $settings Settings store.
	 * @param StripeClient        $client API client.
	 * @param SubscriptionService $subscriptions Subscription service.
	 * @param PaymentRepository   $payments Payment repository.
	 * @param InvoiceService      $invoices Invoice service.
	 * @param CouponService       $coupons Coupon service.
	 * @param PlanRepository      $plans Plan repository.
	 * @param Logger|null         $logger Logger service.
	 */
	public function __construct( StripeSettings $settings, StripeClient $client, SubscriptionService $subscriptions, PaymentRepository $payments, InvoiceService $invoices, CouponService $coupons, PlanRepository $plans, $logger = null ) {
		$this->settings      = $settings;
		$this->client        = $client;
		$this->subscriptions = $subscriptions;
		$this->payments      = $payments;
		$this->invoices      = $invoices;
		$this->coupons       = $coupons;
		$this->plans         = $plans;
		$this->logger        = $logger;
	}

	/**
	 * Settings accessor.
	 *
	 * @return StripeSettings
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Ensure a Stripe customer exists for an owner.
	 *
	 * @param int $owner_id WordPress user ID.
	 * @return string|WP_Error Stripe customer ID or error.
	 */
	public function ensure_customer( $owner_id ) {
		$owner_id = absint( $owner_id );
		$user     = get_userdata( $owner_id );
		if ( ! $user ) {
			return new \WP_Error( 'esm_owner_not_found', __( 'Business owner not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$mode_key = 'esm_stripe_customer_id_' . $this->settings->mode();
		$existing = get_user_meta( $owner_id, $mode_key, true );
		if ( ! is_string( $existing ) || '' === $existing ) {
			$existing = get_user_meta( $owner_id, 'esm_stripe_customer_id', true );
		}
		if ( is_string( $existing ) && '' !== $existing ) {
			// A customer saved in test mode does not exist in live
			// mode (and vice versa); that stale ID made Checkout
			// fail instead of sending the owner to the Stripe link.
			$found = $this->client->get( 'customers/' . rawurlencode( $existing ) );
			if ( ! is_wp_error( $found ) && empty( $found['deleted'] ) ) {
				update_user_meta( $owner_id, $mode_key, $existing );
				return $existing;
			}
		}

		$customer = $this->client->post(
			'customers',
			array(
				'email'    => $user->user_email,
				'name'     => $user->display_name,
				'metadata' => array( 'owner_id' => (string) $owner_id ),
			),
			'esm-customer-' . $owner_id . '-' . $this->settings->mode()
		);
		if ( is_wp_error( $customer ) ) {
			return $customer;
		}

		update_user_meta( $owner_id, $mode_key, $customer['id'] );
		update_user_meta( $owner_id, 'esm_stripe_customer_id', $customer['id'] );
		return $customer['id'];
	}

	/**
	 * Ensure a Stripe product exists for a plan.
	 *
	 * @param object $plan Plan row.
	 * @return string|WP_Error Stripe product ID or error.
	 */
	public function ensure_product( $plan ) {
		$option_key = 'esm_stripe_product_' . (int) $plan->id . '_' . $this->settings->mode();
		$existing   = get_site_option( $option_key, '' );
		if ( is_string( $existing ) && '' !== $existing ) {
			return $existing;
		}

		$product = $this->client->post(
			'products',
			array(
				'name'        => $plan->name,
				'description' => isset( $plan->short_description ) ? $plan->short_description : '',
				'metadata'    => array(
					'plan_id'   => (string) $plan->id,
					'plan_slug' => $plan->slug,
				),
			),
			'esm-product-' . (int) $plan->id . '-' . $this->settings->mode()
		);
		if ( is_wp_error( $product ) ) {
			return $product;
		}

		update_site_option( $option_key, $product['id'] );
		return $product['id'];
	}

	/**
	 * Ensure a Stripe price exists for a plan billing cycle.
	 *
	 * @param int    $plan_id Plan ID.
	 * @param string $billing_cycle Cycle key.
	 * @return string|WP_Error Stripe price ID or error.
	 */
	public function ensure_price( $plan_id, $billing_cycle ) {
		$priced = $this->subscriptions->price_selection( $plan_id, $billing_cycle );
		if ( is_wp_error( $priced ) ) {
			return $priced;
		}

		$row = $priced['price_row'];
		if ( ! empty( $row->provider_price_id ) ) {
			// Reuse only if the saved Stripe price still matches
			// this plan amount/currency/cycle/mode. Prices changed
			// in admin (or a test-mode price after going live) left
			// a stale ID that broke / mis-priced Checkout.
			$found    = $this->client->get( 'prices/' . rawurlencode( $row->provider_price_id ) );
			$interval = $this->recurring_interval( $billing_cycle );
			$matches  = ! is_wp_error( $found )
				&& ! empty( $found['active'] )
				&& ( isset( $found['livemode'] ) ? (bool) $found['livemode'] : false ) === ( 'live' === $this->settings->mode() )
				&& isset( $found['unit_amount'] ) && (int) $found['unit_amount'] === StripeClient::to_minor_units( $priced['subtotal'], $priced['currency'] )
				&& isset( $found['currency'] ) && strtolower( $found['currency'] ) === strtolower( $priced['currency'] )
				&& ( ! $interval || ( isset( $found['recurring']['interval'], $found['recurring']['interval_count'] )
					&& $found['recurring']['interval'] === $interval['interval']
					&& (int) $found['recurring']['interval_count'] === (int) $interval['interval_count'] ) );
			if ( $matches ) {
				return $row->provider_price_id;
			}
		}

		$product_id = $this->ensure_product( $priced['plan'] );
		if ( is_wp_error( $product_id ) ) {
			return $product_id;
		}

		$params = array(
			'product'     => $product_id,
			'currency'    => strtolower( $priced['currency'] ),
			'unit_amount' => StripeClient::to_minor_units( $priced['subtotal'], $priced['currency'] ),
			'tax_behavior' => $priced['tax_inclusive'] ? 'inclusive' : 'exclusive',
			'metadata'    => array(
				'plan_id'       => (string) $plan_id,
				'billing_cycle' => $billing_cycle,
			),
		);

		$interval = $this->recurring_interval( $billing_cycle );
		if ( $interval ) {
			$params['recurring'] = $interval;
		}

		$price = $this->client->post(
			'prices',
			$params,
			'esm-price-' . (int) $row->id . '-' . $priced['subtotal'] . '-' . $this->settings->mode()
		);
		if ( is_wp_error( $price ) ) {
			return $price;
		}

		$this->plans->update_price_provider_id( $row->id, $price['id'] );
		return $price['id'];
	}

	/**
	 * Ensure a Stripe coupon mirror exists for a local coupon.
	 *
	 * @param object $coupon Local coupon row.
	 * @return string|WP_Error Stripe coupon ID or error.
	 */
	public function ensure_coupon( $coupon ) {
		if ( ! empty( $coupon->provider_coupon_id ) ) {
			return $coupon->provider_coupon_id;
		}

		$duration = 'once';
		if ( 'forever' === $coupon->duration_type ) {
			$duration = 'forever';
		} elseif ( 'recurring' === $coupon->duration_type ) {
			$duration = 'repeating';
		}

		$params = array(
			'name'     => $coupon->name,
			'duration' => $duration,
			'metadata' => array(
				'coupon_id'   => (string) $coupon->id,
				'coupon_code' => $coupon->code,
			),
		);
		if ( 'repeating' === $duration ) {
			$params['duration_in_months'] = ! empty( $coupon->duration_months ) ? (int) $coupon->duration_months : 1;
		}
		if ( 'percentage' === $coupon->discount_type ) {
			$params['percent_off'] = (float) $coupon->discount_value;
		} else {
			$params['amount_off'] = StripeClient::to_minor_units( $coupon->discount_value, $coupon->currency ? $coupon->currency : 'USD' );
			$params['currency']   = strtolower( $coupon->currency ? $coupon->currency : 'USD' );
		}
		if ( ! empty( $coupon->max_uses ) ) {
			$params['max_redemptions'] = (int) $coupon->max_uses;
		}
		if ( ! empty( $coupon->expires_at ) ) {
			$params['redeem_by'] = strtotime( $coupon->expires_at );
		}

		$stripe_coupon = $this->client->post(
			'coupons',
			$params,
			'esm-coupon-' . (int) $coupon->id . '-' . $this->settings->mode()
		);
		if ( is_wp_error( $stripe_coupon ) ) {
			return $stripe_coupon;
		}

		$this->coupons->repository()->update( $coupon->id, array( 'provider_coupon_id' => $stripe_coupon['id'] ) );
		return $stripe_coupon['id'];
	}

	/**
	 * Create a Checkout session for a pending local subscription.
	 *
	 * @param object $subscription Local subscription row.
	 * @param array  $args success_url, cancel_url overrides.
	 * @return array|WP_Error {checkout_url, session_id}
	 */
	public function create_checkout_session( $subscription, $args = array() ) {
		if ( ! $this->settings->is_configured() ) {
			return new \WP_Error( 'esm_stripe_not_configured', __( 'Stripe is not configured yet.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$customer_id = $this->ensure_customer( $subscription->owner_id );
		if ( is_wp_error( $customer_id ) ) {
			return $customer_id;
		}

		$checkout_plan_id = ! empty( $args['plan_id'] ) ? absint( $args['plan_id'] ) : (int) $subscription->plan_id;
		$checkout_cycle   = ! empty( $args['billing_cycle'] ) ? sanitize_key( $args['billing_cycle'] ) : $subscription->billing_cycle;
		$price_id = $this->ensure_price( $checkout_plan_id, $checkout_cycle );
		if ( is_wp_error( $price_id ) ) {
			return $price_id;
		}

		$settings    = $this->settings->get_settings();
		$success_url = ! empty( $args['success_url'] ) ? esc_url_raw( $args['success_url'] )
			: ( ! empty( $settings['checkout_success_url'] ) ? $settings['checkout_success_url'] : home_url( '/?esm_checkout=success' ) );
		// Never put the Stripe session ID (cs_test_.../cs_live_...)
		// in the return URL: LiteSpeed WAF blocks it with 403.
		// Use a short random return token mapped server-side to
		// this subscription/session; handler verifies via API.
		$success_url = remove_query_arg( 'session_id', $success_url );
		$return_token = strtolower( wp_generate_password( 16, false, false ) );
		$success_url = add_query_arg( 'rt', $return_token, $success_url );
		set_site_transient(
			'esm_srt_' . hash( 'sha256', $return_token ),
			array(
				'subscription_id' => (int) $subscription->id,
				'owner_id'        => (int) $subscription->owner_id,
				'plan_id'         => (int) $checkout_plan_id,
				'billing_cycle'   => $checkout_cycle,
				'session_id'      => '',
				'created'         => time(),
			),
			DAY_IN_SECONDS
		);
		$cancel_url  = ! empty( $args['cancel_url'] ) ? esc_url_raw( $args['cancel_url'] )
			: ( ! empty( $settings['checkout_cancel_url'] ) ? $settings['checkout_cancel_url'] : home_url( '/?esm_checkout=cancelled' ) );

		$line_items = array(
			array(
				'price'    => $price_id,
				'quantity' => 1,
			),
		);

		// Setup fee is charged once: first checkout only, never on
		// trial-expiry / renewal Pay now checkouts.
		if ( empty( $args['plan_id'] ) && (float) $subscription->setup_fee > 0 && empty( $subscription->last_payment_at ) && 'pending' === $subscription->status ) {
			$line_items[] = array(
				'price_data' => array(
					'currency'     => strtolower( $subscription->currency ),
					'unit_amount'  => StripeClient::to_minor_units( $subscription->setup_fee, $subscription->currency ),
					'product_data' => array( 'name' => __( 'Setup fee', 'ecommerce-saas-manager' ) ),
				),
				'quantity'   => 1,
			);
		}

		$metadata = array(
			'local_subscription_id' => (string) $subscription->id,
			'owner_id'              => (string) $subscription->owner_id,
			'plan_id'               => (string) $checkout_plan_id,
			'billing_cycle'         => $checkout_cycle,
			'renewal'               => ! empty( $args['plan_id'] ) ? '1' : '0',
			'return_token'          => $return_token,
		);

		$params = array(
			'mode'                 => 'subscription',
			'customer'             => $customer_id,
			'line_items'           => $line_items,
			'success_url'          => $success_url,
			'cancel_url'           => $cancel_url,
			'client_reference_id'  => (string) $subscription->id,
			'metadata'             => $metadata,
			'subscription_data'    => array( 'metadata' => $metadata ),
			'allow_promotion_codes' => false,
		);

		$trial_days = isset( $args['trial_days'] ) ? max( 0, (int) $args['trial_days'] ) : $this->subscription_trial_days( $subscription );
		if ( $trial_days > 0 ) {
			$params['subscription_data']['trial_period_days'] = $trial_days;
			$card_required = $this->trial_card_required( $subscription );
			$params['payment_method_collection'] = $card_required ? 'always' : 'if_required';
		}

		if ( ! empty( $settings['automatic_tax'] ) ) {
			$params['automatic_tax'] = array( 'enabled' => true );
		}

		if ( ! empty( $subscription->coupon_id ) ) {
			$coupon = $this->coupons->repository()->get( $subscription->coupon_id );
			if ( $coupon ) {
				$stripe_coupon_id = $this->ensure_coupon( $coupon );
				if ( is_wp_error( $stripe_coupon_id ) ) {
					return $stripe_coupon_id;
				}
				$params['discounts'] = array( array( 'coupon' => $stripe_coupon_id ) );
			}
		}

		$session = $this->client->post(
			'checkout/sessions',
			$params,
			'esm-checkout-sub-' . (int) $subscription->id . '-' . wp_generate_uuid4()
		);
		if ( is_wp_error( $session ) ) {
			return $session;
		}

		$this->subscriptions->repository()->update(
			$subscription->id,
			array(
				'provider_customer_id' => $customer_id,
				'provider_price_id'    => $price_id,
			)
		);
		$return_map = get_site_transient( 'esm_srt_' . hash( 'sha256', $return_token ) );
		if ( is_array( $return_map ) ) {
			$return_map['session_id'] = isset( $session['id'] ) ? $session['id'] : '';
			set_site_transient( 'esm_srt_' . hash( 'sha256', $return_token ), $return_map, DAY_IN_SECONDS );
		}

		return array(
			'checkout_url' => isset( $session['url'] ) ? $session['url'] : '',
			'session_id'   => isset( $session['id'] ) ? $session['id'] : '',
		);
	}

	/**
	 * Create a one-time Checkout session for a plan-switch extra
	 * amount (upgrade difference, or renewal remainder after
	 * account credit). The pending_renewal payload on the local
	 * subscription is applied only after payment confirms
	 * (webhook / success-return verification / reconciliation).
	 *
	 * @param object $subscription Local subscription row.
	 * @param float  $amount Due amount (major units, > 0).
	 * @param string $currency Currency code.
	 * @param string $description Line item name shown at Stripe.
	 * @param array  $args plan_id, billing_cycle, success_url, cancel_url.
	 * @return array|WP_Error {checkout_url, session_id}
	 */
	public function create_one_time_checkout( $subscription, $amount, $currency, $description, $args = array() ) {
		if ( ! $this->settings->is_configured() ) {
			return new \WP_Error( 'esm_stripe_not_configured', __( 'Stripe is not configured yet.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		if ( (float) $amount < 0.50 ) {
			return new \WP_Error( 'esm_stripe_amount_too_small', __( 'Amount is below the Stripe minimum.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$customer_id = $this->ensure_customer( $subscription->owner_id );
		if ( is_wp_error( $customer_id ) ) {
			return $customer_id;
		}
		$plan_id = ! empty( $args['plan_id'] ) ? absint( $args['plan_id'] ) : (int) $subscription->plan_id;
		$cycle   = ! empty( $args['billing_cycle'] ) ? sanitize_key( $args['billing_cycle'] ) : $subscription->billing_cycle;
		$settings    = $this->settings->get_settings();
		$success_url = ! empty( $args['success_url'] ) ? esc_url_raw( $args['success_url'] )
			: ( ! empty( $settings['checkout_success_url'] ) ? $settings['checkout_success_url'] : home_url( '/?esm_checkout=success' ) );
		$success_url  = remove_query_arg( 'session_id', $success_url );
		$return_token = strtolower( wp_generate_password( 16, false, false ) );
		$success_url  = add_query_arg( 'rt', $return_token, $success_url );
		set_site_transient(
			'esm_srt_' . hash( 'sha256', $return_token ),
			array(
				'subscription_id' => (int) $subscription->id,
				'owner_id'        => (int) $subscription->owner_id,
				'plan_id'         => $plan_id,
				'billing_cycle'   => $cycle,
				'session_id'      => '',
				'created'         => time(),
			),
			DAY_IN_SECONDS
		);
		$cancel_url = ! empty( $args['cancel_url'] ) ? esc_url_raw( $args['cancel_url'] )
			: ( ! empty( $settings['checkout_cancel_url'] ) ? $settings['checkout_cancel_url'] : home_url( '/?esm_checkout=cancelled' ) );
		$metadata = array(
			'local_subscription_id' => (string) $subscription->id,
			'owner_id'              => (string) $subscription->owner_id,
			'plan_id'               => (string) $plan_id,
			'billing_cycle'         => $cycle,
			'renewal'               => '1',
			'plan_switch'           => '1',
			'return_token'          => $return_token,
		);
		$session = $this->client->post(
			'checkout/sessions',
			array(
				'mode'                 => 'payment',
				'customer'             => $customer_id,
				'line_items'           => array(
					array(
						'price_data' => array(
							'currency'     => strtolower( (string) $currency ),
							'unit_amount'  => StripeClient::to_minor_units( $amount, $currency ),
							'product_data' => array( 'name' => sanitize_text_field( $description ) ),
						),
						'quantity'   => 1,
					),
				),
				'success_url'          => $success_url,
				'cancel_url'           => $cancel_url,
				'client_reference_id'  => (string) $subscription->id,
				'metadata'             => $metadata,
				'payment_intent_data'  => array( 'metadata' => $metadata ),
				'allow_promotion_codes' => false,
			),
			'esm-switch-sub-' . (int) $subscription->id . '-' . wp_generate_uuid4()
		);
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$this->subscriptions->repository()->update(
			$subscription->id,
			array( 'provider_customer_id' => $customer_id )
		);
		$return_map = get_site_transient( 'esm_srt_' . hash( 'sha256', $return_token ) );
		if ( is_array( $return_map ) ) {
			$return_map['session_id'] = isset( $session['id'] ) ? $session['id'] : '';
			set_site_transient( 'esm_srt_' . hash( 'sha256', $return_token ), $return_map, DAY_IN_SECONDS );
		}
		return array(
			'checkout_url' => isset( $session['url'] ) ? $session['url'] : '',
			'session_id'   => isset( $session['id'] ) ? $session['id'] : '',
		);
	}

	/**
	 * Create a Stripe subscription directly (existing payment method
	 * or trial without card). Checkout is the normal signup path.
	 *
	 * @param object $subscription Local subscription row.
	 * @param string $payment_method_id Stripe payment method ID (optional).
	 * @return array|WP_Error Stripe subscription object or error.
	 */
	public function create_subscription_direct( $subscription, $payment_method_id = '' ) {
		$customer_id = $this->ensure_customer( $subscription->owner_id );
		if ( is_wp_error( $customer_id ) ) {
			return $customer_id;
		}
		$price_id = $this->ensure_price( $subscription->plan_id, $subscription->billing_cycle );
		if ( is_wp_error( $price_id ) ) {
			return $price_id;
		}

		$params = array(
			'customer' => $customer_id,
			'items'    => array( array( 'price' => $price_id ) ),
			'metadata' => array(
				'local_subscription_id' => (string) $subscription->id,
				'owner_id'              => (string) $subscription->owner_id,
				'plan_id'               => (string) $subscription->plan_id,
			),
			'expand'   => array( 'latest_invoice.payment_intent' ),
		);

		$trial_days = $this->subscription_trial_days( $subscription );
		if ( $trial_days > 0 ) {
			$params['trial_period_days'] = $trial_days;
		}
		if ( '' !== $payment_method_id ) {
			$params['default_payment_method'] = sanitize_text_field( $payment_method_id );
		}
		if ( ! empty( $subscription->coupon_id ) ) {
			$coupon = $this->coupons->repository()->get( $subscription->coupon_id );
			if ( $coupon ) {
				$stripe_coupon_id = $this->ensure_coupon( $coupon );
				if ( is_wp_error( $stripe_coupon_id ) ) {
					return $stripe_coupon_id;
				}
				$params['discounts'] = array( array( 'coupon' => $stripe_coupon_id ) );
			}
		}

		$stripe_subscription = $this->client->post(
			'subscriptions',
			$params,
			'esm-subscription-' . (int) $subscription->id . '-' . $this->settings->mode()
		);
		if ( is_wp_error( $stripe_subscription ) ) {
			return $stripe_subscription;
		}

		$this->sync_subscription_object( $stripe_subscription, $subscription );
		return $stripe_subscription;
	}

	/**
	 * Change plan/cycle at Stripe with configured proration.
	 *
	 * @param object $subscription Local subscription row.
	 * @param int    $new_plan_id New plan ID.
	 * @param string $new_cycle New billing cycle.
	 * @return array|WP_Error
	 */
	public function change_subscription_plan( $subscription, $new_plan_id, $new_cycle ) {
		$price_id = $this->ensure_price( $new_plan_id, $new_cycle );
		if ( is_wp_error( $price_id ) ) {
			return $price_id;
		}

		$current = $this->client->get( 'subscriptions/' . rawurlencode( $subscription->provider_subscription_id ) );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$item_id = isset( $current['items']['data'][0]['id'] ) ? $current['items']['data'][0]['id'] : '';
		if ( '' === $item_id ) {
			return new \WP_Error( 'esm_stripe_item_missing', __( 'Could not find the Stripe subscription item to update.', 'ecommerce-saas-manager' ) );
		}

		$settings = $this->settings->get_settings();

		return $this->client->post(
			'subscriptions/' . rawurlencode( $subscription->provider_subscription_id ),
			array(
				'items'              => array(
					array(
						'id'    => $item_id,
						'price' => $price_id,
					),
				),
				'proration_behavior' => $settings['proration_behavior'],
				'metadata'           => array(
					'local_subscription_id' => (string) $subscription->id,
					'plan_id'               => (string) $new_plan_id,
					'billing_cycle'         => $new_cycle,
				),
			)
		);
	}

	/**
	 * Apply a local coupon at Stripe.
	 *
	 * @param object $subscription Local subscription row.
	 * @param object $coupon Local coupon row.
	 * @return array|WP_Error
	 */
	public function apply_coupon_to_subscription( $subscription, $coupon ) {
		$stripe_coupon_id = $this->ensure_coupon( $coupon );
		if ( is_wp_error( $stripe_coupon_id ) ) {
			return $stripe_coupon_id;
		}

		return $this->client->post(
			'subscriptions/' . rawurlencode( $subscription->provider_subscription_id ),
			array(
				'discounts' => array( array( 'coupon' => $stripe_coupon_id ) ),
			)
		);
	}

	/**
	 * Cancel at Stripe (now or at period end).
	 *
	 * @param object $subscription Local subscription row.
	 * @param bool   $at_period_end Cancel at period end.
	 * @return array|WP_Error
	 */
	public function cancel_subscription( $subscription, $at_period_end = false ) {
		if ( $at_period_end ) {
			return $this->client->post(
				'subscriptions/' . rawurlencode( $subscription->provider_subscription_id ),
				array( 'cancel_at_period_end' => true )
			);
		}

		return $this->client->delete( 'subscriptions/' . rawurlencode( $subscription->provider_subscription_id ) );
	}

	/**
	 * Resume at Stripe (undo cancel-at-period-end).
	 *
	 * @param object $subscription Local subscription row.
	 * @return array|WP_Error
	 */
	public function resume_subscription( $subscription ) {
		return $this->client->post(
			'subscriptions/' . rawurlencode( $subscription->provider_subscription_id ),
			array( 'cancel_at_period_end' => false )
		);
	}

	/**
	 * Customer Portal session for an owner.
	 *
	 * @param int    $owner_id Owner user ID.
	 * @param string $return_url Return URL override.
	 * @return array|WP_Error {portal_url}
	 */
	public function create_portal_session( $owner_id, $return_url = '' ) {
		$customer_id = $this->ensure_customer( $owner_id );
		if ( is_wp_error( $customer_id ) ) {
			return $customer_id;
		}

		$settings = $this->settings->get_settings();
		$return   = '' !== $return_url ? esc_url_raw( $return_url )
			: ( ! empty( $settings['portal_return_url'] ) ? $settings['portal_return_url'] : home_url( '/' ) );

		$session = $this->client->post(
			'billing_portal/sessions',
			array(
				'customer'   => $customer_id,
				'return_url' => $return,
			)
		);
		if ( is_wp_error( $session ) ) {
			return $session;
		}

		return array( 'portal_url' => isset( $session['url'] ) ? $session['url'] : '' );
	}

	/**
	 * Create a Stripe refund for a local payment.
	 *
	 * @param object $payment Local payment row.
	 * @param float  $amount Refund amount.
	 * @param string $reason Reason.
	 * @return array|WP_Error Stripe refund object or error.
	 */
	public function create_refund( $payment, $amount, $reason = '' ) {
		$params = array(
			'amount'   => StripeClient::to_minor_units( $amount, $payment->currency ),
			'metadata' => array(
				'local_payment_id'      => (string) $payment->id,
				'local_subscription_id' => $payment->subscription_id ? (string) $payment->subscription_id : '',
			),
		);

		if ( ! empty( $payment->provider_charge_id ) ) {
			$params['charge'] = $payment->provider_charge_id;
		} elseif ( ! empty( $payment->provider_reference ) && 0 === strpos( (string) $payment->provider_reference, 'pi_' ) ) {
			$params['payment_intent'] = $payment->provider_reference;
		} else {
			return new \WP_Error( 'esm_stripe_refund_target_missing', __( 'This payment has no Stripe charge or payment intent to refund.', 'ecommerce-saas-manager' ) );
		}

		$stripe_reasons = array( 'duplicate', 'fraudulent', 'requested_by_customer' );
		if ( in_array( $reason, $stripe_reasons, true ) ) {
			$params['reason'] = $reason;
		}

		return $this->client->post( 'refunds', $params, 'esm-refund-payment-' . (int) $payment->id . '-' . wp_generate_uuid4() );
	}

	// -----------------------------------------------------------------
	// Webhook sync. Called only after signature verification.
	// -----------------------------------------------------------------

	/**
	 * Sync a Stripe subscription object into the local record.
	 *
	 * @param array       $object Stripe subscription object.
	 * @param object|null $local Known local row (optional).
	 * @return object|null Updated local row.
	 */
	public function sync_subscription_object( $object, $local = null ) {
		if ( ! $local ) {
			$local = $this->find_local_subscription( $object );
		}
		if ( ! $local ) {
			$this->log_unmatched( 'subscription', isset( $object['id'] ) ? $object['id'] : '' );
			return null;
		}

		$status = $this->map_subscription_status( isset( $object['status'] ) ? $object['status'] : '' );

		$fields = array(
			'provider'                 => 'stripe',
			'provider_customer_id'     => isset( $object['customer'] ) ? sanitize_text_field( $object['customer'] ) : $local->provider_customer_id,
			'provider_subscription_id' => isset( $object['id'] ) ? sanitize_text_field( $object['id'] ) : $local->provider_subscription_id,
			'cancel_at_period_end'     => ! empty( $object['cancel_at_period_end'] ) ? 1 : 0,
			'auto_renew'               => empty( $object['cancel_at_period_end'] ) ? 1 : 0,
		);

		if ( isset( $object['items']['data'][0]['price']['id'] ) ) {
			$fields['provider_price_id'] = sanitize_text_field( $object['items']['data'][0]['price']['id'] );
		}
		foreach ( array(
			'trial_start'          => 'trial_started_at',
			'trial_end'            => 'trial_ends_at',
			'current_period_start' => 'current_period_start',
			'current_period_end'   => 'current_period_end',
			'canceled_at'          => 'cancelled_at',
		) as $stripe_key => $column ) {
			if ( ! empty( $object[ $stripe_key ] ) ) {
				$fields[ $column ] = gmdate( 'Y-m-d H:i:s', (int) $object[ $stripe_key ] );
			}
		}
		if ( ! empty( $fields['current_period_end'] ) ) {
			$fields['next_renewal_at'] = empty( $object['cancel_at_period_end'] ) ? $fields['current_period_end'] : null;
			$fields['expires_at']      = $fields['current_period_end'];
		}
		if ( in_array( $status, array( SubscriptionService::STATUS_ACTIVE, SubscriptionService::STATUS_TRIALING ), true ) ) {
			$fields['grace_period_ends_at'] = null;
			$fields['failed_payment_count'] = 0;
		}

		$updated = $this->subscriptions->transition(
			$local->id,
			$status,
			'subscription.stripe_synced',
			$fields,
			array( 'stripe_status' => isset( $object['status'] ) ? $object['status'] : '' ),
			true
		);

		return is_wp_error( $updated ) ? null : $updated;
	}

	/**
	 * Sync a Stripe invoice object (paid or failed) into local
	 * invoice + payment records and the subscription lifecycle.
	 *
	 * @param array $object Stripe invoice object.
	 * @param bool  $paid Whether this is the paid event.
	 * @return object|null Local invoice row.
	 */
	public function sync_invoice_object( $object, $paid ) {
		$local = null;
		if ( ! empty( $object['subscription'] ) ) {
			$local = $this->subscriptions->repository()->get_by_provider_id( 'stripe', $object['subscription'] );
		}
		if ( ! $local && isset( $object['metadata']['local_subscription_id'] ) ) {
			$local = $this->subscriptions->repository()->get( absint( $object['metadata']['local_subscription_id'] ) );
		}
		if ( ! $local ) {
			$this->log_unmatched( 'invoice', isset( $object['id'] ) ? $object['id'] : '' );
			return null;
		}

		$currency    = strtoupper( isset( $object['currency'] ) ? $object['currency'] : $local->currency );
		$subtotal    = StripeClient::from_minor_units( isset( $object['subtotal'] ) ? $object['subtotal'] : 0, $currency );
		$total       = StripeClient::from_minor_units( isset( $object['total'] ) ? $object['total'] : 0, $currency );
		$amount_paid = StripeClient::from_minor_units( isset( $object['amount_paid'] ) ? $object['amount_paid'] : 0, $currency );
		$amount_due  = StripeClient::from_minor_units( isset( $object['amount_due'] ) ? $object['amount_due'] : 0, $currency );
		$tax         = StripeClient::from_minor_units( isset( $object['tax'] ) ? $object['tax'] : 0, $currency );
		$discount    = 0.00;
		if ( ! empty( $object['total_discount_amounts'] ) && is_array( $object['total_discount_amounts'] ) ) {
			foreach ( $object['total_discount_amounts'] as $discount_row ) {
				$discount += StripeClient::from_minor_units( isset( $discount_row['amount'] ) ? $discount_row['amount'] : 0, $currency );
			}
		}

		$invoice = $this->invoices->repository()->get_by_provider_id( 'stripe', $object['id'] );
		if ( ! $invoice ) {
			// Reuse the open local invoice (trial-expiry / renewal /
			// first checkout) so one invoice record is marked paid
			// instead of creating a duplicate Stripe invoice row.
			$invoice = $this->invoices->repository()->get_open_for_subscription( (int) $local->id );
		}
		$status  = $paid ? 'paid' : 'unpaid';

		$data = array(
			'owner_id'            => (int) $local->owner_id,
			'subscription_id'     => (int) $local->id,
			'provider'            => 'stripe',
			'provider_invoice_id' => sanitize_text_field( $object['id'] ),
			'status'              => $status,
			'currency'            => $currency,
			'subtotal'            => $subtotal,
			'discount_amount'     => round( $discount, 2 ),
			'tax_amount'          => $tax,
			'total'               => $total,
			'amount_paid'         => $amount_paid,
			'amount_due'          => $amount_due,
			'billing_email'       => isset( $object['customer_email'] ) ? sanitize_email( $object['customer_email'] ) : null,
			'billing_name'        => isset( $object['customer_name'] ) ? sanitize_text_field( $object['customer_name'] ) : null,
			'provider_hosted_url' => isset( $object['hosted_invoice_url'] ) ? esc_url_raw( $object['hosted_invoice_url'] ) : null,
			'provider_pdf_url'    => isset( $object['invoice_pdf'] ) ? esc_url_raw( $object['invoice_pdf'] ) : null,
			'issued_at'           => ! empty( $object['created'] ) ? gmdate( 'Y-m-d H:i:s', (int) $object['created'] ) : current_time( 'mysql' ),
			'due_at'              => ! empty( $object['due_date'] ) ? gmdate( 'Y-m-d H:i:s', (int) $object['due_date'] ) : null,
			'paid_at'             => $paid ? current_time( 'mysql' ) : null,
		);

		if ( $invoice ) {
			$this->invoices->repository()->update( $invoice->id, $data );
			$invoice_id = (int) $invoice->id;
		} else {
			$invoice_id = $this->invoices->repository()->insert( $data );
		}
		if ( ! $invoice_id ) {
			return null;
		}

		$items = array();
		if ( ! empty( $object['lines']['data'] ) && is_array( $object['lines']['data'] ) ) {
			foreach ( $object['lines']['data'] as $line ) {
				$items[] = array(
					'item_type'    => 'plan',
					'description'  => isset( $line['description'] ) ? sanitize_text_field( $line['description'] ) : __( 'Subscription', 'ecommerce-saas-manager' ),
					'quantity'     => isset( $line['quantity'] ) ? (int) $line['quantity'] : 1,
					'unit_amount'  => StripeClient::from_minor_units( isset( $line['amount'] ) ? $line['amount'] : 0, $currency ),
					'amount'       => StripeClient::from_minor_units( isset( $line['amount'] ) ? $line['amount'] : 0, $currency ),
					'period_start' => isset( $line['period']['start'] ) ? gmdate( 'Y-m-d H:i:s', (int) $line['period']['start'] ) : null,
					'period_end'   => isset( $line['period']['end'] ) ? gmdate( 'Y-m-d H:i:s', (int) $line['period']['end'] ) : null,
				);
			}
		}
		if ( $items ) {
			$this->invoices->repository()->replace_items( $invoice_id, $items );
		}

		$payment_intent = isset( $object['payment_intent'] ) ? sanitize_text_field( $object['payment_intent'] ) : '';
		$charge_id      = isset( $object['charge'] ) ? sanitize_text_field( $object['charge'] ) : '';
		$reference      = '' !== $payment_intent ? $payment_intent : $object['id'];

		$payment = $this->payments->find_by_reference( 'stripe', $reference );
		if ( ! $payment && '' !== $charge_id ) {
			$payment = $this->payments->find_by_reference( 'stripe', $charge_id );
		}

		$payment_data = array(
			'owner_id'            => (int) $local->owner_id,
			'subscription_id'     => (int) $local->id,
			'invoice_id'          => $invoice_id,
			'provider'            => 'stripe',
			'provider_reference'  => $reference,
			'transaction_id'      => $reference,
			'provider_customer_id' => isset( $object['customer'] ) ? sanitize_text_field( $object['customer'] ) : null,
			'provider_invoice_id' => sanitize_text_field( $object['id'] ),
			'provider_charge_id'  => '' !== $charge_id ? $charge_id : null,
			'payment_method'      => 'stripe',
			'description'         => __( 'Stripe subscription payment', 'ecommerce-saas-manager' ),
			'amount'              => $paid ? $amount_paid : $total,
			'currency'            => $currency,
			'tax_amount'          => $tax,
			'discount_amount'     => round( $discount, 2 ),
			'status'              => $paid ? 'completed' : 'failed',
			'paid_at'             => $paid ? current_time( 'mysql' ) : null,
		);

		$was_completed = $payment && 'completed' === $payment->status;
		$was_failed    = $payment && 'failed' === $payment->status;
		if ( $payment ) {
			// Never downgrade a completed payment on a late failure event.
			if ( 'completed' === $payment->status && ! $paid ) {
				$payment_id = (int) $payment->id;
			} else {
				$this->payments->update( $payment->id, $payment_data );
				$payment_id = (int) $payment->id;
			}
		} else {
			$payment_id = $this->payments->insert( $payment_data );
		}

		if ( $payment_id ) {
			$this->invoices->repository()->update( $invoice_id, array( 'payment_id' => $payment_id ) );
		}

		if ( $paid ) {
			$local     = $this->apply_pending_renewal( $local );
			$activated = $this->subscriptions->activate(
				$local->id,
				array(
					'provider_customer_id'     => isset( $object['customer'] ) ? sanitize_text_field( $object['customer'] ) : $local->provider_customer_id,
					'provider_subscription_id' => isset( $object['subscription'] ) ? sanitize_text_field( $object['subscription'] ) : $local->provider_subscription_id,
				),
				array(
					'payment_received' => true,
					'payment_id'       => $payment_id,
					'invoice_id'       => $invoice_id,
					'force_active'     => $amount_paid > 0,
				)
			);
			if ( $amount_paid > 0 ) {
				/**
				 * Fires when a Stripe invoice payment is recorded
				 * (thank-you email + invoice details). Fires even
				 * when payment_intent.succeeded landed first and
				 * already completed the payment row — the email
				 * layer dedupes per payment/invoice, so the
				 * thank-you is sent exactly once in any event order.
				 *
				 * @param object $subscription Updated subscription row.
				 * @param int    $payment_id Local payment ID.
				 * @param int    $invoice_id Local invoice ID.
				 */
				do_action(
					'ecommerce_saas_manager_payment_received',
					is_wp_error( $activated ) ? $local : $activated,
					(int) $payment_id,
					(int) $invoice_id
				);
			}
		} elseif ( ! $was_failed && ! $was_completed ) {
			// invoice.payment_failed + payment_intent.payment_failed
			// both arrive for one failure; only the first marks
			// past due / emails the owner.
			$this->subscriptions->mark_past_due(
				$local->id,
				array(
					'payment_id' => $payment_id,
					'invoice_id' => $invoice_id,
					'reason'     => 'stripe_invoice_payment_failed',
				)
			);
		}

		return $this->invoices->repository()->get( $invoice_id );
	}


	/**
	 * Apply a dashboard Renew selection after Stripe confirms
	 * payment: update plan/cycle/amount on the subscription
	 * record (invoice + payment records are synced by the
	 * invoice webhook). No-op without a pending renewal.
	 *
	 * @param object $local Local subscription row.
	 * @return object Updated row.
	 */
	private function apply_pending_renewal( $local ) {
		$metadata = json_decode( (string) $local->metadata_json, true );
		if ( ! is_array( $metadata ) || empty( $metadata['pending_renewal']['plan_id'] ) ) {
			return $local;
		}
		$pending = $metadata['pending_renewal'];
		unset( $metadata['pending_renewal'] );
		$metadata['trial_days'] = isset( $pending['trial_days'] ) ? (int) $pending['trial_days'] : 0;
		// Plan switch paid by one-time extra checkout: carry the
		// credit balance the quote computed (downgrade leftover /
		// credit already spent on this renewal).
		if ( isset( $pending['credit_balance'] ) ) {
			$metadata['credit_balance']    = round( max( 0.0, (float) $pending['credit_balance'] ), 2 );
			$metadata['credit_updated_at'] = current_time( 'mysql' );
		}
		$fields = array(
			'plan_id'         => absint( $pending['plan_id'] ),
			'billing_cycle'   => sanitize_key( $pending['billing_cycle'] ),
			'amount'          => isset( $pending['amount'] ) ? (float) $pending['amount'] : $local->amount,
			'subtotal_amount' => isset( $pending['subtotal'] ) ? (float) $pending['subtotal'] : $local->subtotal_amount,
			'tax_amount'      => isset( $pending['tax_amount'] ) ? (float) $pending['tax_amount'] : $local->tax_amount,
			'currency'        => isset( $pending['currency'] ) ? sanitize_text_field( $pending['currency'] ) : $local->currency,
			'provider'        => 'stripe',
			'metadata_json'   => wp_json_encode( $metadata ),
		);
		// Switch/credit renewals carry their own period (upgrade
		// keeps the old end date; cycle change / credit renewal
		// starts the new period) — no Stripe subscription object
		// exists for a one-time payment to set it.
		if ( ! empty( $pending['period_end'] ) ) {
			$fields['current_period_start'] = gmdate( 'Y-m-d H:i:s', (int) $pending['period_start'] );
			$fields['current_period_end']   = gmdate( 'Y-m-d H:i:s', (int) $pending['period_end'] );
			$fields['next_renewal_at']      = gmdate( 'Y-m-d H:i:s', (int) $pending['period_end'] );
			$fields['expires_at']           = gmdate( 'Y-m-d H:i:s', (int) $pending['period_end'] );
		}
		$this->subscriptions->repository()->update( (int) $local->id, $fields );
		if ( ! empty( $pending['invoice_id'] ) ) {
			$this->invoices->mark_paid( absint( $pending['invoice_id'] ) );
		}
		$updated = $this->subscriptions->repository()->get( (int) $local->id );
		return $updated ? $updated : $local;
	}

	/**
	 * Verify a Checkout Session on the success return and record
	 * everything the webhook would: pending renewal plan change,
	 * subscription activation (fires status-changed, which queues
	 * pending-onboarding store creation), Stripe subscription
	 * period dates, and the invoice + payment records.
	 *
	 * Server-side API verification is the proof of payment — the
	 * browser-supplied session ID alone is never trusted. Fully
	 * idempotent with the webhook: invoice/payment rows are keyed
	 * by Stripe IDs and the pending renewal/onboarding payloads
	 * are consumed once, so success-return + webhook (in either
	 * order, or a refreshed return URL) never double-records.
	 *
	 * @param string $session_id Stripe Checkout Session ID (cs_...).
	 * @param int    $expected_owner_id Owner who must own the
	 *               subscription (0 = any; super-admin/anonymous
	 *               email pay-link returns).
	 * @return array|WP_Error {subscription, invoice, payment_status}
	 */
	public function verify_checkout_session( $session_id, $expected_owner_id = 0 ) {
		$session_id = sanitize_text_field( (string) $session_id );
		if ( 0 !== strpos( $session_id, 'cs_' ) ) {
			return new \WP_Error( 'esm_checkout_session_invalid', __( 'Invalid checkout session.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		if ( ! $this->settings->is_configured() ) {
			return new \WP_Error( 'esm_stripe_not_configured', __( 'Stripe is not configured yet.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$session = $this->client->get(
			'checkout/sessions/' . rawurlencode( $session_id ),
			array( 'expand' => array( 'subscription', 'invoice' ) )
		);
		if ( is_wp_error( $session ) ) {
			return $session;
		}

		$status         = isset( $session['status'] ) ? $session['status'] : '';
		$payment_status = isset( $session['payment_status'] ) ? $session['payment_status'] : '';
		if ( 'complete' !== $status || ! in_array( $payment_status, array( 'paid', 'no_payment_required' ), true ) ) {
			return new \WP_Error(
				'esm_checkout_not_paid',
				__( 'Stripe has not confirmed this payment yet.', 'ecommerce-saas-manager' ),
				array( 'status' => 409, 'payment_status' => $payment_status )
			);
		}

		$local = null;
		if ( isset( $session['metadata']['local_subscription_id'] ) ) {
			$local = $this->subscriptions->repository()->get( absint( $session['metadata']['local_subscription_id'] ) );
		}
		if ( ! $local ) {
			$this->log_unmatched( 'checkout_session_verify', $session_id );
			return new \WP_Error( 'esm_checkout_unmatched', __( 'This checkout does not belong to a local subscription.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( $expected_owner_id > 0 && (int) $local->owner_id !== (int) $expected_owner_id ) {
			return new \WP_Error( 'esm_checkout_owner_mismatch', __( 'This checkout belongs to another account.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		if ( isset( $session['metadata']['owner_id'] ) && (int) $session['metadata']['owner_id'] !== (int) $local->owner_id ) {
			return new \WP_Error( 'esm_checkout_owner_mismatch', __( 'This checkout belongs to another account.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$applied = $this->applied_checkout_sessions( $local );
		if ( in_array( $session_id, $applied, true ) ) {
			return array( 'subscription' => $local, 'invoice' => null, 'payment_status' => $payment_status, 'already_applied' => true );
		}

		// Normalize expanded objects back to IDs for the sync
		// handlers, keeping the full objects for the steps below.
		$stripe_subscription = isset( $session['subscription'] ) && is_array( $session['subscription'] ) ? $session['subscription'] : null;
		$stripe_invoice      = isset( $session['invoice'] ) && is_array( $session['invoice'] ) ? $session['invoice'] : null;
		$session_for_sync    = $session;
		if ( $stripe_subscription && ! empty( $stripe_subscription['id'] ) ) {
			$session_for_sync['subscription'] = $stripe_subscription['id'];
		}
		if ( $stripe_invoice && ! empty( $stripe_invoice['id'] ) ) {
			$session_for_sync['invoice'] = $stripe_invoice['id'];
		}

		// 1) Pending renewal + activation (+ store provisioning
		//    via the status-changed hook).
		$updated = $this->sync_checkout_session( $session_for_sync );
		if ( ! $updated ) {
			return new \WP_Error( 'esm_checkout_sync_failed', __( 'Payment confirmed, but recording it failed. Please refresh in a moment.', 'ecommerce-saas-manager' ), array( 'status' => 500 ) );
		}

		// 2) Stripe subscription state (trial/period dates, status).
		if ( $stripe_subscription ) {
			$synced = $this->sync_subscription_object( $stripe_subscription, $updated );
			if ( $synced ) {
				$updated = $synced;
			}
		} elseif ( ! empty( $session_for_sync['subscription'] ) ) {
			$fresh = $this->retrieve_subscription( $session_for_sync['subscription'] );
			if ( is_array( $fresh ) ) {
				$synced = $this->sync_subscription_object( $fresh, $updated );
				if ( $synced ) {
					$updated = $synced;
				}
			}
		}

		// 3) Invoice + payment records. Prefer a fresh invoice
		//    fetch (payment_intent/charge may lag the session).
		$invoice_row = null;
		$invoice_id  = $stripe_invoice && ! empty( $stripe_invoice['id'] )
			? $stripe_invoice['id']
			: ( isset( $session['invoice'] ) && is_string( $session['invoice'] ) ? $session['invoice'] : '' );
		if ( '' !== $invoice_id ) {
			$fresh_invoice = $this->retrieve_invoice( $invoice_id );
			$invoice_obj   = is_array( $fresh_invoice ) ? $fresh_invoice : $stripe_invoice;
			if ( is_array( $invoice_obj ) ) {
				$invoice_paid = isset( $invoice_obj['status'] ) && 'paid' === $invoice_obj['status'];
				if ( $invoice_paid ) {
					$invoice_row = $this->sync_invoice_object( $invoice_obj, $invoice_paid );
				}
			}
		}

		$this->mark_checkout_session_applied( (int) $local->id, $session_id );
		$final = $this->subscriptions->repository()->get( (int) $local->id );
		return array(
			'subscription'   => $final ? $final : $updated,
			'invoice'        => $invoice_row,
			'payment_status' => $payment_status,
		);
	}


	/** Applied checkout session IDs stored on subscription. */
	private function applied_checkout_sessions( $local ) {
		$metadata = json_decode( (string) $local->metadata_json, true );
		return is_array( $metadata ) && ! empty( $metadata['stripe_applied_checkout_sessions'] ) && is_array( $metadata['stripe_applied_checkout_sessions'] )
			? array_values( array_map( 'strval', $metadata['stripe_applied_checkout_sessions'] ) ) : array();
	}

	private function mark_checkout_session_applied( $subscription_id, $session_id ) {
		$local = $this->subscriptions->repository()->get( (int) $subscription_id );
		if ( ! $local ) { return; }
		$metadata = json_decode( (string) $local->metadata_json, true );
		if ( ! is_array( $metadata ) ) { $metadata = array(); }
		$applied = isset( $metadata['stripe_applied_checkout_sessions'] ) && is_array( $metadata['stripe_applied_checkout_sessions'] ) ? $metadata['stripe_applied_checkout_sessions'] : array();
		if ( ! in_array( $session_id, $applied, true ) ) { $applied[] = $session_id; }
		$metadata['stripe_applied_checkout_sessions'] = array_slice( array_values( $applied ), -20 );
		$this->subscriptions->repository()->update( (int) $subscription_id, array( 'metadata_json' => wp_json_encode( $metadata ) ) );
	}

	/**
	 * Resolve short return token (no cs_... in URL) and verify.
	 */
	public function verify_return_token( $token, $expected_owner_id = 0 ) {
		$token = sanitize_key( (string) $token );
		if ( strlen( $token ) < 12 ) {
			return new \WP_Error( 'esm_return_token_invalid', __( 'Invalid checkout return.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$map = get_site_transient( 'esm_srt_' . hash( 'sha256', $token ) );
		if ( ! is_array( $map ) || empty( $map['subscription_id'] ) ) {
			// Token expired/lost: reconciliation on dashboard load
			// will still find the paid session by customer/metadata.
			return new \WP_Error( 'esm_return_token_expired', __( 'Checkout return expired; payment will be reconciled automatically.', 'ecommerce-saas-manager' ), array( 'status' => 410 ) );
		}
		if ( $expected_owner_id > 0 && (int) $map['owner_id'] !== (int) $expected_owner_id ) {
			return new \WP_Error( 'esm_checkout_owner_mismatch', __( 'This checkout belongs to another account.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		if ( ! empty( $map['session_id'] ) ) {
			$result = $this->verify_checkout_session( $map['session_id'], $expected_owner_id );
			if ( ! is_wp_error( $result ) ) {
				delete_site_transient( 'esm_srt_' . hash( 'sha256', $token ) );
			}
			return $result;
		}
		$local = $this->subscriptions->repository()->get( absint( $map['subscription_id'] ) );
		if ( $local && $this->reconcile_subscription( $local ) ) {
			delete_site_transient( 'esm_srt_' . hash( 'sha256', $token ) );
			return array( 'subscription' => $this->subscriptions->repository()->get( (int) $local->id ), 'invoice' => null, 'payment_status' => 'paid' );
		}
		return new \WP_Error( 'esm_checkout_not_paid', __( 'Stripe has not confirmed this payment yet.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
	}

	/**
	 * Reconcile pending Stripe subscriptions (paid checkout whose
	 * return/webhook never landed). Idempotent.
	 *
	 * @param int $owner_id Limit to owner (0 = all).
	 * @param int $limit Max candidates.
	 * @return int Number reconciled.
	 */
	public function reconcile_pending_subscriptions( $owner_id = 0, $limit = 20 ) {
		if ( ! $this->settings->is_configured() ) { return 0; }
		$lock_key = 'esm_stripe_reconcile_lock_' . absint( $owner_id );
		if ( get_site_transient( $lock_key ) ) { return 0; }
		set_site_transient( $lock_key, 1, MINUTE_IN_SECONDS );
		$done = 0;
		try {
			$candidates = $this->subscriptions->repository()->list_stripe_reconcile_candidates( absint( $owner_id ), max( 1, min( 50, absint( $limit ) ) ) );
			foreach ( $candidates as $candidate ) {
				if ( $this->reconcile_subscription( $candidate ) ) { $done++; }
			}
		} finally {
			delete_site_transient( $lock_key );
		}
		return $done;
	}

	/** Reconcile one subscription via checkout sessions/invoices. */
	public function reconcile_subscription( $local ) {
		if ( ! $local || ! $this->settings->is_configured() ) { return false; }
		$metadata = json_decode( (string) $local->metadata_json, true );
		if ( ! is_array( $metadata ) ) { $metadata = array(); }
		$pending_renewal = isset( $metadata['pending_renewal'] ) && is_array( $metadata['pending_renewal'] ) ? $metadata['pending_renewal'] : null;
		$pending_onboarding = ! empty( $metadata['pending_onboarding'] );
		$customer_id = ! empty( $local->provider_customer_id ) ? $local->provider_customer_id : get_user_meta( (int) $local->owner_id, 'esm_stripe_customer_id', true );
		$applied = $this->applied_checkout_sessions( $local );

		if ( is_string( $customer_id ) && '' !== $customer_id ) {
			$sessions = $this->client->get( 'checkout/sessions', array( 'customer' => $customer_id, 'limit' => 50 ) );
			if ( ! is_wp_error( $sessions ) && ! empty( $sessions['data'] ) && is_array( $sessions['data'] ) ) {
				foreach ( $sessions['data'] as $session ) {
					if ( empty( $session['id'] ) || in_array( $session['id'], $applied, true ) ) { continue; }
					if ( 'complete' !== ( isset( $session['status'] ) ? $session['status'] : '' ) ) { continue; }
					if ( ! in_array( isset( $session['payment_status'] ) ? $session['payment_status'] : '', array( 'paid', 'no_payment_required' ), true ) ) { continue; }
					$meta = isset( $session['metadata'] ) && is_array( $session['metadata'] ) ? $session['metadata'] : array();
					$match_id = isset( $meta['local_subscription_id'] ) ? absint( $meta['local_subscription_id'] ) : absint( isset( $session['client_reference_id'] ) ? $session['client_reference_id'] : 0 );
					if ( $match_id !== (int) $local->id ) { continue; }
					if ( $pending_renewal ) {
						if ( empty( $meta['plan_id'] ) || absint( $meta['plan_id'] ) !== absint( $pending_renewal['plan_id'] ) ) { continue; }
						if ( ! empty( $pending_renewal['billing_cycle'] ) && isset( $meta['billing_cycle'] ) && sanitize_key( $meta['billing_cycle'] ) !== sanitize_key( $pending_renewal['billing_cycle'] ) ) { continue; }
					}
					$result = $this->verify_checkout_session( $session['id'], 0 );
					if ( ! is_wp_error( $result ) ) { return true; }
				}
			}
			// Invoice fallback (e.g. session pruned / invoice paid).
			$invoices = $this->client->get( 'invoices', array( 'customer' => $customer_id, 'status' => 'paid', 'limit' => 50 ) );
			if ( ! is_wp_error( $invoices ) && ! empty( $invoices['data'] ) && is_array( $invoices['data'] ) ) {
				foreach ( $invoices['data'] as $invoice ) {
					$meta = isset( $invoice['metadata'] ) && is_array( $invoice['metadata'] ) ? $invoice['metadata'] : array();
					$match = ( isset( $meta['local_subscription_id'] ) && absint( $meta['local_subscription_id'] ) === (int) $local->id )
						|| ( ! empty( $local->provider_subscription_id ) && isset( $invoice['subscription'] ) && $invoice['subscription'] === $local->provider_subscription_id );
					if ( ! $match ) { continue; }
					$existing = $this->invoices->repository()->get_by_provider_id( 'stripe', $invoice['id'] );
					if ( $existing && 'paid' === $existing->status && ! $pending_renewal && ! $pending_onboarding && 'pending' !== $local->status ) { continue; }
					if ( $this->sync_invoice_object( $invoice, true ) ) { return true; }
				}
			}
		}
		// Already entitled but store never queued (return blocked
		// after activation): fire provisioning hook once; payload
		// is consumed + client_request_id dedupes.
		$fresh = $this->subscriptions->repository()->get( (int) $local->id );
		if ( $fresh && $pending_onboarding && in_array( $fresh->status, array( 'active', 'trialing' ), true ) ) {
			do_action( 'ecommerce_saas_manager_subscription_status_changed', $fresh, $fresh->status, $fresh->status );
			$after = $this->subscriptions->repository()->get( (int) $local->id );
			$after_meta = $after ? json_decode( (string) $after->metadata_json, true ) : null;
			return is_array( $after_meta ) && empty( $after_meta['pending_onboarding'] );
		}
		return false;
	}

	/**
	 * Sync a checkout.session.completed object.
	 *
	 * @param array $object Stripe checkout session object.
	 * @return object|null Local subscription row.
	 */
	public function sync_checkout_session( $object ) {
		$local = null;
		if ( isset( $object['metadata']['local_subscription_id'] ) ) {
			$local = $this->subscriptions->repository()->get( absint( $object['metadata']['local_subscription_id'] ) );
		}
		if ( ! $local && ! empty( $object['subscription'] ) ) {
			$local = $this->subscriptions->repository()->get_by_provider_id( 'stripe', $object['subscription'] );
		}
		if ( ! $local ) {
			$this->log_unmatched( 'checkout_session', isset( $object['id'] ) ? $object['id'] : '' );
			return null;
		}

		$fields = array(
			'provider_customer_id'     => isset( $object['customer'] ) ? sanitize_text_field( $object['customer'] ) : $local->provider_customer_id,
			'provider_subscription_id' => isset( $object['subscription'] ) ? sanitize_text_field( $object['subscription'] ) : $local->provider_subscription_id,
		);

		$payment_status = isset( $object['payment_status'] ) ? $object['payment_status'] : '';
		if ( in_array( $payment_status, array( 'paid', 'no_payment_required' ), true ) ) {
			$local   = $this->apply_pending_renewal( $local );
			$updated = $this->subscriptions->activate(
				$local->id,
				$fields,
				array( 'payment_received' => 'paid' === $payment_status, 'force_active' => 'paid' === $payment_status )
			);
			if ( is_wp_error( $updated ) ) {
				return null;
			}
			// Paid checkout activates the plan automatically —
			// pending onboarding generates the store, a plan-only
			// signup can create its website right away — and the
			// thank-you email goes out even if the invoice /
			// payment_intent webhooks are not configured. The
			// email layer dedupes, so later events never re-send.
			if ( 'paid' === $payment_status && isset( $object['amount_total'] ) && (int) $object['amount_total'] > 0 ) {
				$payment_id = 0;
				if ( ! empty( $object['payment_intent'] ) ) {
					$payment    = $this->payments->find_by_reference( 'stripe', sanitize_text_field( $object['payment_intent'] ) );
					$payment_id = $payment ? (int) $payment->id : 0;
				}
				$invoice = $this->invoices->repository()->get_latest_for_subscription( (int) $local->id );
				/** This action is documented in sync_invoice_object(). */
				do_action(
					'ecommerce_saas_manager_payment_received',
					$updated,
					$payment_id,
					$invoice ? (int) $invoice->id : 0
				);
			}
			return $updated;
		}

		$this->subscriptions->repository()->update( $local->id, $fields );
		return $this->subscriptions->repository()->get( $local->id );
	}

	/**
	 * Sync a payment_intent object (succeeded/failed).
	 *
	 * @param array $object Stripe payment intent object.
	 * @param bool  $succeeded Whether it succeeded.
	 * @return object|null Local payment row.
	 */
	public function sync_payment_intent( $object, $succeeded ) {
		$local = null;
		if ( isset( $object['metadata']['local_subscription_id'] ) ) {
			$local = $this->subscriptions->repository()->get( absint( $object['metadata']['local_subscription_id'] ) );
		}
		if ( ! $local && ! empty( $object['invoice'] ) ) {
			$invoice = $this->invoices->repository()->get_by_provider_id( 'stripe', $object['invoice'] );
			if ( $invoice && $invoice->subscription_id ) {
				$local = $this->subscriptions->repository()->get( $invoice->subscription_id );
			}
		}

		$currency = strtoupper( isset( $object['currency'] ) ? $object['currency'] : 'USD' );
		$amount   = StripeClient::from_minor_units(
			isset( $object['amount_received'] ) && $succeeded ? $object['amount_received'] : ( isset( $object['amount'] ) ? $object['amount'] : 0 ),
			$currency
		);

		$payment = $this->payments->find_by_reference( 'stripe', $object['id'] );
		$data    = array(
			'owner_id'            => $local ? (int) $local->owner_id : 0,
			'subscription_id'     => $local ? (int) $local->id : null,
			'provider'            => 'stripe',
			'provider_reference'  => sanitize_text_field( $object['id'] ),
			'transaction_id'      => sanitize_text_field( $object['id'] ),
			'provider_customer_id' => isset( $object['customer'] ) ? sanitize_text_field( $object['customer'] ) : null,
			'provider_invoice_id' => isset( $object['invoice'] ) ? sanitize_text_field( $object['invoice'] ) : null,
			'provider_charge_id'  => isset( $object['latest_charge'] ) ? sanitize_text_field( $object['latest_charge'] ) : null,
			'payment_method'      => 'stripe',
			'amount'              => $amount,
			'currency'            => $currency,
			'status'              => $succeeded ? 'completed' : 'failed',
			'failure_code'        => isset( $object['last_payment_error']['code'] ) ? sanitize_key( $object['last_payment_error']['code'] ) : null,
			'failure_message'     => isset( $object['last_payment_error']['message'] ) ? sanitize_text_field( $object['last_payment_error']['message'] ) : null,
			'paid_at'             => $succeeded ? current_time( 'mysql' ) : null,
		);

		if ( $payment ) {
			if ( 'completed' === $payment->status && ! $succeeded ) {
				return $payment;
			}
			$this->payments->update( $payment->id, $data );
			$payment_id = (int) $payment->id;
		} else {
			if ( ! $local ) {
				$this->log_unmatched( 'payment_intent', $object['id'] );
				return null;
			}
			$payment_id = $this->payments->insert( $data );
		}

		if ( $local && $succeeded ) {
			// One-time plan-switch extra payment: apply the pending
			// switch here too (consumed once, so checkout/invoice
			// events landing later never double-apply).
			$local     = $this->apply_pending_renewal( $local );
			$activated = $this->subscriptions->activate(
				$local->id,
				array(),
				array( 'payment_received' => true, 'payment_id' => $payment_id, 'force_active' => true )
			);
			if ( $amount > 0 ) {
				// Thank-you email from this event too (deduped
				// against the invoice/checkout events), so the
				// owner is thanked whichever Stripe event lands
				// first — no manual configuration needed.
				$invoice_id = 0;
				if ( ! empty( $object['invoice'] ) ) {
					$invoice    = $this->invoices->repository()->get_by_provider_id( 'stripe', sanitize_text_field( $object['invoice'] ) );
					$invoice_id = $invoice ? (int) $invoice->id : 0;
				}
				/** This action is documented in sync_invoice_object(). */
				do_action(
					'ecommerce_saas_manager_payment_received',
					is_wp_error( $activated ) ? $local : $activated,
					(int) $payment_id,
					$invoice_id
				);
			}
		} elseif ( $local && ! $succeeded && ! ( $payment && 'failed' === $payment->status ) ) {
			$this->subscriptions->mark_past_due( $local->id, array( 'payment_id' => $payment_id, 'reason' => 'stripe_payment_intent_failed' ) );
		}

		return $payment_id ? $this->payments->get( $payment_id ) : null;
	}

	/**
	 * Sync a charge.refunded object.
	 *
	 * @param array $object Stripe charge object.
	 * @return object|null Local payment row.
	 */
	public function sync_charge_refunded( $object ) {
		$payment = $this->payments->find_by_reference( 'stripe', $object['id'] );
		if ( ! $payment && ! empty( $object['payment_intent'] ) ) {
			$payment = $this->payments->find_by_reference( 'stripe', $object['payment_intent'] );
		}
		if ( ! $payment ) {
			$this->log_unmatched( 'charge', $object['id'] );
			return null;
		}

		$currency       = strtoupper( isset( $object['currency'] ) ? $object['currency'] : $payment->currency );
		$total_refunded = StripeClient::from_minor_units( isset( $object['amount_refunded'] ) ? $object['amount_refunded'] : 0, $currency );

		// Record individual refunds when Stripe includes them.
		if ( ! empty( $object['refunds']['data'] ) && is_array( $object['refunds']['data'] ) ) {
			foreach ( $object['refunds']['data'] as $refund ) {
				if ( empty( $refund['id'] ) || $this->payments->get_refund_by_provider_id( 'stripe', $refund['id'] ) ) {
					continue;
				}
				$this->payments->insert_refund(
					array(
						'payment_id'         => (int) $payment->id,
						'invoice_id'         => $payment->invoice_id ? (int) $payment->invoice_id : null,
						'subscription_id'    => $payment->subscription_id ? (int) $payment->subscription_id : null,
						'owner_id'           => (int) $payment->owner_id,
						'provider'           => 'stripe',
						'provider_refund_id' => sanitize_text_field( $refund['id'] ),
						'amount'             => StripeClient::from_minor_units( isset( $refund['amount'] ) ? $refund['amount'] : 0, $currency ),
						'currency'           => $currency,
						'status'             => isset( $refund['status'] ) && 'succeeded' === $refund['status'] ? 'completed' : 'pending',
						'reason'             => isset( $refund['reason'] ) ? sanitize_text_field( $refund['reason'] ) : null,
						'processed_at'       => current_time( 'mysql' ),
					)
				);
			}
		}

		$is_full = $total_refunded >= (float) $payment->amount - 0.005;
		$this->payments->update(
			$payment->id,
			array(
				'refund_amount'      => $total_refunded,
				'status'             => $is_full ? 'refunded' : 'partially_refunded',
				'provider_charge_id' => sanitize_text_field( $object['id'] ),
			)
		);

		if ( ! empty( $payment->invoice_id ) ) {
			$already = (float) $payment->refund_amount;
			$delta   = round( $total_refunded - $already, 2 );
			if ( $delta > 0 ) {
				$this->invoices->mark_refunded( $payment->invoice_id, $delta );
			}
		}

		return $this->payments->get( $payment->id );
	}

	/**
	 * Retrieve a Stripe subscription (fresh state for out-of-order
	 * webhook tolerance).
	 *
	 * @param string $stripe_subscription_id Stripe subscription ID.
	 * @return array|WP_Error
	 */
	public function retrieve_subscription( $stripe_subscription_id ) {
		return $this->client->get( 'subscriptions/' . rawurlencode( $stripe_subscription_id ) );
	}

	/**
	 * Retrieve a Stripe invoice (fresh state).
	 *
	 * @param string $stripe_invoice_id Stripe invoice ID.
	 * @return array|WP_Error
	 */
	public function retrieve_invoice( $stripe_invoice_id ) {
		return $this->client->get( 'invoices/' . rawurlencode( $stripe_invoice_id ) );
	}

	/**
	 * Map a Stripe subscription status to a local status.
	 *
	 * @param string $stripe_status Stripe status.
	 * @return string Local status.
	 */
	private function map_subscription_status( $stripe_status ) {
		$map = array(
			'incomplete'         => SubscriptionService::STATUS_PENDING,
			'incomplete_expired' => SubscriptionService::STATUS_EXPIRED,
			'trialing'           => SubscriptionService::STATUS_TRIALING,
			'active'             => SubscriptionService::STATUS_ACTIVE,
			'past_due'           => SubscriptionService::STATUS_PAST_DUE,
			'canceled'           => SubscriptionService::STATUS_CANCELLED,
			'unpaid'             => SubscriptionService::STATUS_SUSPENDED,
			'paused'             => SubscriptionService::STATUS_SUSPENDED,
		);

		return isset( $map[ $stripe_status ] ) ? $map[ $stripe_status ] : SubscriptionService::STATUS_PENDING;
	}

	/**
	 * Find the local subscription for a Stripe subscription object.
	 *
	 * @param array $object Stripe subscription object.
	 * @return object|null
	 */
	private function find_local_subscription( $object ) {
		if ( isset( $object['metadata']['local_subscription_id'] ) ) {
			$local = $this->subscriptions->repository()->get( absint( $object['metadata']['local_subscription_id'] ) );
			if ( $local ) {
				return $local;
			}
		}
		if ( ! empty( $object['id'] ) ) {
			return $this->subscriptions->repository()->get_by_provider_id( 'stripe', $object['id'] );
		}
		return null;
	}

	/**
	 * Trial days recorded on the local subscription.
	 *
	 * @param object $subscription Local subscription row.
	 * @return int
	 */
	private function subscription_trial_days( $subscription ) {
		// A trial is granted once, at first checkout. Trial-expiry
		// and renewal Pay now checkouts must charge immediately —
		// never hand out a second free trial.
		if ( 'pending' !== $subscription->status
			|| ( ! empty( $subscription->trial_ends_at ) && strtotime( $subscription->trial_ends_at ) <= time() && ! empty( $subscription->trial_started_at ) ) ) {
			return 0;
		}
		$metadata = ! empty( $subscription->metadata_json ) ? json_decode( $subscription->metadata_json, true ) : array();
		if ( is_array( $metadata ) && isset( $metadata['trial_days'] ) ) {
			return absint( $metadata['trial_days'] );
		}
		if ( ! empty( $subscription->trial_ends_at ) && ! empty( $subscription->started_at ) ) {
			$days = (int) round( ( strtotime( $subscription->trial_ends_at ) - strtotime( $subscription->started_at ) ) / DAY_IN_SECONDS );
			return max( 0, $days );
		}
		return 0;
	}

	/**
	 * Whether a card is required for the trial (plan setting wins,
	 * then the Stripe settings default).
	 *
	 * @param object $subscription Local subscription row.
	 * @return bool
	 */
	private function trial_card_required( $subscription ) {
		$metadata = ! empty( $subscription->metadata_json ) ? json_decode( $subscription->metadata_json, true ) : array();
		if ( is_array( $metadata ) && isset( $metadata['trial_card_required'] ) ) {
			return ! empty( $metadata['trial_card_required'] );
		}
		$settings = $this->settings->get_settings();
		return ! empty( $settings['trial_card_required'] );
	}

	/**
	 * Stripe recurring interval for a billing cycle.
	 *
	 * @param string $billing_cycle Cycle key.
	 * @return array|null
	 */
	private function recurring_interval( $billing_cycle ) {
		$map = array(
			'monthly'   => array( 'interval' => 'month', 'interval_count' => 1 ),
			'quarterly' => array( 'interval' => 'month', 'interval_count' => 3 ),
			'six_month' => array( 'interval' => 'month', 'interval_count' => 6 ),
			'yearly'    => array( 'interval' => 'year', 'interval_count' => 1 ),
		);

		return isset( $map[ $billing_cycle ] ) ? $map[ $billing_cycle ] : null;
	}

	/**
	 * Log an unmatched webhook object (no secrets).
	 *
	 * @param string $kind Object kind.
	 * @param string $id Provider ID.
	 */
	private function log_unmatched( $kind, $id ) {
		if ( $this->logger ) {
			$this->logger->warning(
				'stripe.webhook_unmatched',
				'Stripe webhook object did not match a local record.',
				array( 'kind' => $kind, 'provider_id' => sanitize_text_field( (string) $id ) )
			);
		}
	}
}
