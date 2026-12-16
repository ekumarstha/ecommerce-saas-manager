<?php
/**
 * Unit tests for Phase 3 billing pure functions: proration, coupon
 * discounts, Stripe parameter flattening / minor units / secret
 * masking, webhook signature verification and entitlement date
 * gating. No WordPress required.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Coupons\CouponService;
use EcommerceSaasManager\Modules\Email\BillingNotifier;
use EcommerceSaasManager\Modules\Features\FeatureLimitEngine;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeClient;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeSettings;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeWebhookController;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;
use PHPUnit\Framework\TestCase;

/**
 * Billing tests.
 */
class BillingTest extends TestCase {

	/**
	 * Halfway through a period, upgrading credits half the old amount
	 * and charges half the new amount.
	 */
	public function test_proration_mid_period_upgrade() {
		$start = strtotime( '2026-01-01 00:00:00 UTC' );
		$end   = strtotime( '2026-01-31 00:00:00 UTC' );
		$now   = strtotime( '2026-01-16 00:00:00 UTC' );

		$result = SubscriptionService::calculate_proration( 20.00, 40.00, $start, $end, $now );

		$this->assertSame( 10.00, $result['credit'] );
		$this->assertSame( 20.00, $result['charge'] );
		$this->assertSame( 10.00, $result['net'] );
	}

	/**
	 * A cycle change charges the full new amount.
	 */
	public function test_proration_cycle_change_charges_full() {
		$start = strtotime( '2026-01-01 00:00:00 UTC' );
		$end   = strtotime( '2026-02-01 00:00:00 UTC' );
		$now   = strtotime( '2026-01-16 00:00:00 UTC' );

		$result = SubscriptionService::calculate_proration( 19.99, 199.99, $start, $end, $now, true );

		$this->assertSame( 199.99, $result['charge'] );
		$this->assertGreaterThan( 0, $result['net'] );
	}

	/**
	 * Period ends per billing cycle; one-time has none.
	 */
	public function test_period_end_timestamp() {
		$start = strtotime( '2026-01-15 00:00:00 UTC' );

		$this->assertSame( strtotime( '2026-02-15 00:00:00 UTC' ), SubscriptionService::period_end_timestamp( 'monthly', $start ) );
		$this->assertSame( strtotime( '2026-04-15 00:00:00 UTC' ), SubscriptionService::period_end_timestamp( 'quarterly', $start ) );
		$this->assertSame( strtotime( '2027-01-15 00:00:00 UTC' ), SubscriptionService::period_end_timestamp( 'yearly', $start ) );
		$this->assertNull( SubscriptionService::period_end_timestamp( 'one_time', $start ) );
	}

	/**
	 * Coupon discounts cap at the subtotal and at 100 percent.
	 */
	public function test_coupon_discount_calculation() {
		$this->assertSame( 5.00, CouponService::calculate_discount( 'percentage', 25, 20.00 ) );
		$this->assertSame( 20.00, CouponService::calculate_discount( 'percentage', 150, 20.00 ) );
		$this->assertSame( 7.50, CouponService::calculate_discount( 'fixed', 7.50, 20.00 ) );
		$this->assertSame( 20.00, CouponService::calculate_discount( 'fixed', 50.00, 20.00 ) );
		$this->assertSame( 0.00, CouponService::calculate_discount( 'fixed', -5, 20.00 ) );
	}

	/**
	 * Nested Stripe parameters flatten to bracket notation; booleans
	 * become true/false and nulls are dropped.
	 */
	public function test_stripe_flatten_params() {
		$flat = StripeClient::flatten_params(
			array(
				'customer' => 'cus_123',
				'items'    => array( array( 'price' => 'price_123' ) ),
				'metadata' => array( 'owner_id' => '7' ),
				'cancel_at_period_end' => true,
				'coupon'   => null,
			)
		);

		$this->assertSame( 'cus_123', $flat['customer'] );
		$this->assertSame( 'price_123', $flat['items[0][price]'] );
		$this->assertSame( '7', $flat['metadata[owner_id]'] );
		$this->assertSame( 'true', $flat['cancel_at_period_end'] );
		$this->assertArrayNotHasKey( 'coupon', $flat );
	}

	/**
	 * Minor-unit conversion, including zero-decimal currencies.
	 */
	public function test_stripe_minor_units() {
		$this->assertSame( 1999, StripeClient::to_minor_units( 19.99, 'USD' ) );
		$this->assertSame( 19.99, StripeClient::from_minor_units( 1999, 'USD' ) );
		$this->assertSame( 2000, StripeClient::to_minor_units( 2000, 'JPY' ) );
		$this->assertSame( 2000.0, StripeClient::from_minor_units( 2000, 'JPY' ) );
	}

	/**
	 * Secrets are masked to first/last four characters.
	 */
	public function test_mask_secret() {
		$this->assertSame( '', StripeSettings::mask_secret( '' ) );
		$masked = StripeSettings::mask_secret( 'sk_test_1234567890abcd' );
		$this->assertStringStartsWith( 'sk_t', $masked );
		$this->assertStringEndsWith( 'abcd', $masked );
		$this->assertStringNotContainsString( '1234567890', $masked );
	}

	/**
	 * Webhook signatures verify only with the right secret, payload
	 * and a fresh timestamp.
	 */
	public function test_webhook_signature_verification() {
		$payload   = '{"id":"evt_123","type":"invoice.paid"}';
		$secret    = 'whsec_test_secret';
		$now       = 1767225600;
		$signature = hash_hmac( 'sha256', $now . '.' . $payload, $secret );
		$header    = 't=' . $now . ',v1=' . $signature;

		$this->assertTrue( StripeWebhookController::verify_signature( $payload, $header, $secret, $now ) );
		$this->assertFalse( StripeWebhookController::verify_signature( $payload . ' ', $header, $secret, $now ) );
		$this->assertFalse( StripeWebhookController::verify_signature( $payload, $header, 'whsec_wrong', $now ) );
		$this->assertFalse( StripeWebhookController::verify_signature( $payload, $header, $secret, $now + 3600 ) );
		$this->assertFalse( StripeWebhookController::verify_signature( $payload, '', $secret, $now ) );
		$this->assertFalse( StripeWebhookController::verify_signature( $payload, $header, '', $now ) );
	}

	/**
	 * Entitlements follow trial/period/grace dates (spec section 13).
	 */
	public function test_entitlement_date_gating() {
		$engine = new FeatureLimitEngine( new PlanRepository() );
		$now    = strtotime( '2026-01-15 00:00:00 UTC' );

		$make = function ( $status, $fields = array() ) {
			return (object) array_merge(
				array(
					'status'                => $status,
					'trial_ends_at'         => null,
					'current_period_end'    => null,
					'grace_period_ends_at'  => null,
					'grace_period_days'     => 7,
					'cancel_at_period_end'  => 0,
				),
				$fields
			);
		};

		$this->assertTrue( $engine->subscription_is_entitled( $make( 'trialing', array( 'trial_ends_at' => '2026-01-20 00:00:00' ) ), $now ) );
		$this->assertFalse( $engine->subscription_is_entitled( $make( 'trialing', array( 'trial_ends_at' => '2026-01-10 00:00:00' ) ), $now ) );
		$this->assertTrue( $engine->subscription_is_entitled( $make( 'past_due', array( 'grace_period_ends_at' => '2026-01-20 00:00:00' ) ), $now ) );
		$this->assertFalse( $engine->subscription_is_entitled( $make( 'past_due', array( 'grace_period_ends_at' => '2026-01-10 00:00:00' ) ), $now ) );
		$this->assertTrue( $engine->subscription_is_entitled( $make( 'active', array( 'current_period_end' => '2026-02-01 00:00:00' ) ), $now ) );
		// Renewal expected: grace window after period end still entitled.
		$this->assertTrue( $engine->subscription_is_entitled( $make( 'active', array( 'current_period_end' => '2026-01-12 00:00:00' ) ), $now ) );
		// Scheduled cancellation: no grace after period end.
		$this->assertFalse( $engine->subscription_is_entitled( $make( 'active', array( 'current_period_end' => '2026-01-12 00:00:00', 'cancel_at_period_end' => 1 ) ), $now ) );
		$this->assertFalse( $engine->subscription_is_entitled( $make( 'suspended' ), $now ) );
		$this->assertFalse( $engine->subscription_is_entitled( $make( 'cancelled' ), $now ) );
		$this->assertFalse( $engine->subscription_is_entitled( $make( 'pending' ), $now ) );
	}

	/**
	 * Thank-you email dedupe keys cover every Stripe event order:
	 * payment_intent first, invoice first, or checkout only.
	 */
	public function test_payment_received_dedupe_keys() {
		$this->assertSame(
			array( 'payment-received:payment-5', 'payment-received:invoice-9' ),
			BillingNotifier::payment_received_dedupe_keys( 5, 9 )
		);
		$this->assertSame(
			array( 'payment-received:invoice-9' ),
			BillingNotifier::payment_received_dedupe_keys( 0, 9 )
		);
		$this->assertSame(
			array( 'payment-received:payment-5' ),
			BillingNotifier::payment_received_dedupe_keys( 5, 0 )
		);
	}

	/**
	 * Signup invoice + thank-you copy carry the invoice details
	 * and the create-website path for plan-only signups.
	 */
	public function test_signup_invoice_and_thank_you_copy() {
		$copy = BillingNotifier::default_copy();
		$this->assertStringContainsString( '{{invoice_number}}', $copy['invoice-issued']['body'] );
		$this->assertStringContainsString( '{{invoice_status}}', $copy['invoice-issued']['body'] );
		$this->assertStringContainsString( 'Thank you for your payment', $copy['payment-received']['body'] );
		$this->assertStringContainsString( '{{create_website_url}}', $copy['payment-received']['body'] );
	}
}
