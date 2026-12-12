<?php
/**
 * Coupon service: platform subscription coupons (spec section 32).
 *
 * Validation, discount calculation, redemption tracking and admin
 * CRUD. Separate from WooCommerce store coupons.
 *
 * @package EcommerceSaasManager\Modules\Coupons
 */

namespace EcommerceSaasManager\Modules\Coupons;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coupon service.
 */
class CouponService {

	/**
	 * Repository.
	 *
	 * @var CouponRepository
	 */
	private $repository;

	/**
	 * Subscription repository (new-customer checks).
	 *
	 * @var SubscriptionRepository|null
	 */
	private $subscriptions;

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
	 * Constructor.
	 *
	 * @param CouponRepository            $repository Coupon repository.
	 * @param SubscriptionRepository|null $subscriptions Subscription repository.
	 * @param Capabilities                $capabilities Capabilities service.
	 * @param Logger|null                 $logger Logger service.
	 */
	public function __construct( CouponRepository $repository, $subscriptions, Capabilities $capabilities, $logger = null ) {
		$this->repository    = $repository;
		$this->subscriptions = $subscriptions;
		$this->capabilities  = $capabilities;
		$this->logger        = $logger;
	}

	/**
	 * Repository accessor.
	 *
	 * @return CouponRepository
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Whether the current user may manage coupons/billing.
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
	 * Pure discount calculation (unit-testable, no WordPress state).
	 *
	 * @param string $discount_type fixed|percentage.
	 * @param float  $discount_value Amount or percent.
	 * @param float  $subtotal Amount the discount applies to.
	 * @return float Discount amount, never above the subtotal.
	 */
	public static function calculate_discount( $discount_type, $discount_value, $subtotal ) {
		$subtotal = max( 0.0, (float) $subtotal );
		$value    = max( 0.0, (float) $discount_value );

		if ( 'percentage' === $discount_type ) {
			$discount = $subtotal * min( 100.0, $value ) / 100;
		} else {
			$discount = $value;
		}

		return round( min( $subtotal, $discount ), 2 );
	}

	/**
	 * Validate a coupon for an owner/plan/cycle and price the discount.
	 *
	 * @param string $code Coupon code.
	 * @param int    $owner_id Owner user ID.
	 * @param int    $plan_id Plan ID.
	 * @param string $billing_cycle Billing cycle key.
	 * @param float  $subtotal Recurring subtotal before discount.
	 * @param string $currency Currency code.
	 * @param int    $exclude_subscription_id Subscription being created/changed.
	 * @return array|WP_Error {coupon, discount_amount} or error.
	 */
	public function validate_for( $code, $owner_id, $plan_id, $billing_cycle, $subtotal, $currency = 'USD', $exclude_subscription_id = 0 ) {
		$coupon = $this->repository->get_by_code( $code );
		if ( ! $coupon ) {
			return new \WP_Error( 'esm_coupon_not_found', __( 'That coupon code is not valid.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		if ( empty( $coupon->is_active ) ) {
			return new \WP_Error( 'esm_coupon_inactive', __( 'That coupon is no longer active.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$now = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- site-time comparison with stored datetimes.
		if ( ! empty( $coupon->starts_at ) && strtotime( $coupon->starts_at ) > $now ) {
			return new \WP_Error( 'esm_coupon_not_started', __( 'That coupon is not available yet.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		if ( ! empty( $coupon->expires_at ) && strtotime( $coupon->expires_at ) < $now ) {
			return new \WP_Error( 'esm_coupon_expired', __( 'That coupon has expired.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		if ( null !== $coupon->max_uses && (int) $coupon->used_count >= (int) $coupon->max_uses ) {
			return new \WP_Error( 'esm_coupon_exhausted', __( 'That coupon has reached its usage limit.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		if ( null !== $coupon->max_uses_per_owner
			&& $this->repository->count_usage_for_owner( $coupon->id, $owner_id ) >= (int) $coupon->max_uses_per_owner ) {
			return new \WP_Error( 'esm_coupon_owner_limit', __( 'You have already used that coupon the maximum number of times.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$plans = $this->decode_id_list( $coupon->applies_to_plans_json );
		if ( $plans && ! in_array( (int) $plan_id, $plans, true ) ) {
			return new \WP_Error( 'esm_coupon_wrong_plan', __( 'That coupon does not apply to the selected plan.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$cycles = $this->decode_string_list( $coupon->applies_to_cycles_json );
		if ( $cycles && ! in_array( sanitize_key( $billing_cycle ), $cycles, true ) ) {
			return new \WP_Error( 'esm_coupon_wrong_cycle', __( 'That coupon does not apply to the selected billing cycle.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		if ( ! empty( $coupon->currency ) && strtoupper( (string) $coupon->currency ) !== strtoupper( (string) $currency ) ) {
			return new \WP_Error( 'esm_coupon_wrong_currency', __( 'That coupon does not apply to this currency.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		if ( ! empty( $coupon->new_customers_only ) && $this->subscriptions
			&& $this->subscriptions->owner_has_prior_subscription( $owner_id, $exclude_subscription_id ) ) {
			return new \WP_Error( 'esm_coupon_new_customers_only', __( 'That coupon is for new customers only.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		return array(
			'coupon'          => $coupon,
			'discount_amount' => self::calculate_discount( $coupon->discount_type, $coupon->discount_value, $subtotal ),
		);
	}

	/**
	 * Record a redemption (idempotent with a usage key).
	 *
	 * @param object $coupon Coupon row.
	 * @param int    $owner_id Owner user ID.
	 * @param int    $subscription_id Subscription ID.
	 * @param float  $discount_amount Discount given.
	 * @param string $currency Currency.
	 * @param int    $payment_id Payment ID (0 if none).
	 * @param int    $invoice_id Invoice ID (0 if none).
	 * @param string $usage_key Idempotency key ('' for none).
	 * @return int|false
	 */
	public function record_usage( $coupon, $owner_id, $subscription_id, $discount_amount, $currency, $payment_id = 0, $invoice_id = 0, $usage_key = '' ) {
		$usage_id = $this->repository->insert_usage(
			array(
				'coupon_id'       => (int) $coupon->id,
				'owner_id'        => absint( $owner_id ),
				'subscription_id' => $subscription_id ? absint( $subscription_id ) : null,
				'payment_id'      => $payment_id ? absint( $payment_id ) : null,
				'invoice_id'      => $invoice_id ? absint( $invoice_id ) : null,
				'discount_amount' => round( (float) $discount_amount, 2 ),
				'currency'        => strtoupper( sanitize_text_field( (string) $currency ) ),
				'usage_key'       => '' !== $usage_key ? sanitize_text_field( $usage_key ) : null,
			)
		);

		if ( $usage_id && $this->logger ) {
			$this->logger->audit(
				'coupon.redeemed',
				'Platform coupon redeemed.',
				array(
					'coupon_id'       => (int) $coupon->id,
					'owner_id'        => absint( $owner_id ),
					'subscription_id' => absint( $subscription_id ),
				)
			);
		}

		return $usage_id;
	}

	/**
	 * Create or update a coupon (admin).
	 *
	 * @param array $input Raw input.
	 * @param int   $coupon_id Existing coupon ID, 0 to create.
	 * @return int|WP_Error
	 */
	public function save_coupon( $input, $coupon_id = 0 ) {
		if ( ! $this->current_user_can_manage_billing() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you are not allowed to manage coupons.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$code = strtoupper( sanitize_text_field( isset( $input['code'] ) ? $input['code'] : '' ) );
		$code = preg_replace( '/[^A-Z0-9_-]/', '', $code );
		if ( '' === $code ) {
			return new \WP_Error( 'esm_coupon_code_required', __( 'A coupon code is required.', 'ecommerce-saas-manager' ) );
		}

		$existing = $this->repository->get_by_code( $code );
		if ( $existing && (int) $existing->id !== (int) $coupon_id ) {
			return new \WP_Error( 'esm_coupon_code_taken', __( 'That coupon code already exists.', 'ecommerce-saas-manager' ) );
		}

		$discount_type = isset( $input['discount_type'] ) && 'fixed' === $input['discount_type'] ? 'fixed' : 'percentage';
		$discount_value = isset( $input['discount_value'] ) ? (float) $input['discount_value'] : 0.0;
		if ( $discount_value <= 0 || ( 'percentage' === $discount_type && $discount_value > 100 ) ) {
			return new \WP_Error( 'esm_coupon_value_invalid', __( 'Enter a valid discount value (percentage coupons are capped at 100).', 'ecommerce-saas-manager' ) );
		}

		$duration_type = isset( $input['duration_type'] ) ? sanitize_key( $input['duration_type'] ) : 'first_payment';
		if ( ! in_array( $duration_type, array( 'first_payment', 'recurring', 'forever' ), true ) ) {
			$duration_type = 'first_payment';
		}

		$data = array(
			'code'                   => $code,
			'name'                   => sanitize_text_field( isset( $input['name'] ) && '' !== trim( (string) $input['name'] ) ? $input['name'] : $code ),
			'description'            => isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : null,
			'discount_type'          => $discount_type,
			'discount_value'         => round( $discount_value, 2 ),
			'currency'               => ! empty( $input['currency'] ) ? strtoupper( sanitize_text_field( $input['currency'] ) ) : null,
			'applies_to_plans_json'  => wp_json_encode( $this->sanitize_id_list( isset( $input['applies_to_plans'] ) ? $input['applies_to_plans'] : array() ) ),
			'applies_to_cycles_json' => wp_json_encode( $this->sanitize_string_list( isset( $input['applies_to_cycles'] ) ? $input['applies_to_cycles'] : array() ) ),
			'duration_type'          => $duration_type,
			'duration_months'        => 'recurring' === $duration_type && ! empty( $input['duration_months'] ) ? absint( $input['duration_months'] ) : null,
			'starts_at'              => $this->sanitize_datetime( isset( $input['starts_at'] ) ? $input['starts_at'] : '' ),
			'expires_at'             => $this->sanitize_datetime( isset( $input['expires_at'] ) ? $input['expires_at'] : '' ),
			'max_uses'               => isset( $input['max_uses'] ) && '' !== (string) $input['max_uses'] ? absint( $input['max_uses'] ) : null,
			'max_uses_per_owner'     => isset( $input['max_uses_per_owner'] ) && '' !== (string) $input['max_uses_per_owner'] ? absint( $input['max_uses_per_owner'] ) : null,
			'new_customers_only'     => ! empty( $input['new_customers_only'] ) ? 1 : 0,
			'is_active'              => ! empty( $input['is_active'] ) ? 1 : 0,
		);

		if ( $coupon_id > 0 ) {
			if ( ! $this->repository->get( $coupon_id ) ) {
				return new \WP_Error( 'esm_coupon_not_found', __( 'Coupon not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
			}
			// Terms changed: any Stripe mirror is stale and re-created on use.
			$data['provider_coupon_id'] = null;
			return $this->repository->update( $coupon_id, $data ) ? (int) $coupon_id
				: new \WP_Error( 'esm_coupon_save_failed', __( 'Could not save the coupon.', 'ecommerce-saas-manager' ) );
		}

		$new_id = $this->repository->insert( $data );
		return $new_id ? $new_id : new \WP_Error( 'esm_coupon_save_failed', __( 'Could not save the coupon.', 'ecommerce-saas-manager' ) );
	}

	/**
	 * Delete a coupon (admin). Usage history is kept.
	 *
	 * @param int $coupon_id Coupon ID.
	 * @return bool|WP_Error
	 */
	public function delete_coupon( $coupon_id ) {
		if ( ! $this->current_user_can_manage_billing() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you are not allowed to manage coupons.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		return $this->repository->delete( $coupon_id );
	}

	/**
	 * Decode a JSON ID list.
	 *
	 * @param string|null $json JSON.
	 * @return int[]
	 */
	private function decode_id_list( $json ) {
		$values = $json ? json_decode( $json, true ) : array();
		return is_array( $values ) ? array_map( 'absint', $values ) : array();
	}

	/**
	 * Decode a JSON string list.
	 *
	 * @param string|null $json JSON.
	 * @return string[]
	 */
	private function decode_string_list( $json ) {
		$values = $json ? json_decode( $json, true ) : array();
		return is_array( $values ) ? array_map( 'sanitize_key', $values ) : array();
	}

	/**
	 * Sanitize an ID list input (array or comma-separated string).
	 *
	 * @param mixed $raw Raw input.
	 * @return int[]
	 */
	private function sanitize_id_list( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = '' === trim( $raw ) ? array() : explode( ',', $raw );
		}
		$ids = array();
		foreach ( (array) $raw as $value ) {
			$id = absint( $value );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Sanitize a string list input (array or comma-separated string).
	 *
	 * @param mixed $raw Raw input.
	 * @return string[]
	 */
	private function sanitize_string_list( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = '' === trim( $raw ) ? array() : explode( ',', $raw );
		}
		$values = array();
		foreach ( (array) $raw as $value ) {
			$value = sanitize_key( $value );
			if ( '' !== $value ) {
				$values[] = $value;
			}
		}
		return array_values( array_unique( $values ) );
	}

	/**
	 * Sanitize a datetime-local / date input to MySQL datetime.
	 *
	 * @param string $raw Raw input.
	 * @return string|null
	 */
	private function sanitize_datetime( $raw ) {
		$raw = sanitize_text_field( (string) $raw );
		if ( '' === $raw ) {
			return null;
		}
		$timestamp = strtotime( $raw );
		return false === $timestamp ? null : gmdate( 'Y-m-d H:i:s', $timestamp );
	}
}
