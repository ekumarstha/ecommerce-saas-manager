<?php
/**
 * Plan switch with credit: downgrade banks remaining money,
 * upgrade pays only the extra, credit auto-applies at renewal,
 * trial switch is free. Pure quote math, no WordPress required
 * beyond the sanitize_key stub in bootstrap.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;
use PHPUnit\Framework\TestCase;

/**
 * Plan switch credit tests.
 */
class PlanSwitchCreditTest extends TestCase {

	/**
	 * Build a subscription row stub.
	 *
	 * @param array $overrides Field overrides.
	 * @return object
	 */
	private function sub( $overrides = array() ) {
		return (object) array_merge(
			array(
				'plan_id'              => 2, // Professional.
				'billing_cycle'        => 'monthly',
				'amount'               => 29.99,
				'status'               => 'active',
				'last_payment_at'      => '2026-01-01 00:00:00',
				'trial_ends_at'        => null,
				'current_period_start' => '2026-01-01 00:00:00',
				'current_period_end'   => '2026-01-31 00:00:00',
				'metadata_json'        => null,
			),
			$overrides
		);
	}

	/**
	 * Downgrade Pro -> Starter halfway: switch now, remaining
	 * money becomes credit for next renewal.
	 */
	public function test_downgrade_banks_credit() {
		$now   = strtotime( '2026-01-16 00:00:00 UTC' );
		$quote = SubscriptionService::switch_quote( $this->sub(), 1, 'monthly', 14.99, $now );
		$this->assertSame( 'downgrade', $quote['kind'] );
		$this->assertTrue( $quote['immediate'] );
		$this->assertSame( 0.0, $quote['due_now'] );
		// Unused half of 29.99 minus half of 14.99 = 7.50 credit.
		$this->assertEqualsWithDelta( 7.50, $quote['new_credit_balance'], 0.02 );
		$this->assertNull( $quote['period_end'] ); // Period end unchanged.
	}

	/**
	 * Upgrade Starter -> Pro halfway: pay only the extra.
	 */
	public function test_upgrade_pays_extra_only() {
		$now   = strtotime( '2026-01-16 00:00:00 UTC' );
		$sub   = $this->sub( array( 'plan_id' => 1, 'amount' => 14.99 ) );
		$quote = SubscriptionService::switch_quote( $sub, 2, 'monthly', 29.99, $now );
		$this->assertSame( 'upgrade', $quote['kind'] );
		$this->assertFalse( $quote['immediate'] );
		$this->assertEqualsWithDelta( 7.50, $quote['due_now'], 0.02 );
		$this->assertSame( 0.0, $quote['new_credit_balance'] );
	}

	/**
	 * Renewal uses credit first; only the rest is due.
	 */
	public function test_renewal_uses_credit_first() {
		$now   = strtotime( '2026-01-31 00:00:00 UTC' );
		$sub   = $this->sub(
			array(
				'plan_id'       => 1,
				'amount'        => 14.99,
				'metadata_json' => json_encode( array( 'credit_balance' => 7.50 ) ),
			)
		);
		$quote = SubscriptionService::switch_quote( $sub, 1, 'monthly', 14.99, $now );
		$this->assertSame( 'renewal', $quote['kind'] );
		$this->assertSame( 7.50, $quote['credit_used'] );
		$this->assertSame( 7.49, $quote['due_now'] );
		$this->assertSame( 0.0, $quote['new_credit_balance'] );
		$this->assertNotNull( $quote['period_end'] );
	}

	/**
	 * Credit covering the whole renewal renews free.
	 */
	public function test_credit_covers_renewal_free() {
		$now   = strtotime( '2026-01-31 00:00:00 UTC' );
		$sub   = $this->sub(
			array(
				'plan_id'       => 1,
				'amount'        => 14.99,
				'metadata_json' => json_encode( array( 'credit_balance' => 20.00 ) ),
			)
		);
		$quote = SubscriptionService::switch_quote( $sub, 1, 'monthly', 14.99, $now );
		$this->assertTrue( $quote['immediate'] );
		$this->assertSame( 0.0, $quote['due_now'] );
		$this->assertSame( 5.01, $quote['new_credit_balance'] );
	}

	/**
	 * Trial switch is free and keeps the trial (screenshot case:
	 * Professional trial switching plan hit Stripe Checkout).
	 */
	public function test_trial_switch_free() {
		$now   = strtotime( '2026-01-16 00:00:00 UTC' );
		$sub   = $this->sub(
			array(
				'status'          => 'trialing',
				'last_payment_at' => null,
				'trial_ends_at'   => '2026-06-14 00:00:00',
			)
		);
		$quote = SubscriptionService::switch_quote( $sub, 1, 'monthly', 14.99, $now );
		$this->assertSame( 'trial_switch', $quote['kind'] );
		$this->assertTrue( $quote['immediate'] );
		$this->assertSame( 0.0, $quote['due_now'] );
	}

	/**
	 * Yearly downgrade credit carries to the yearly renewal.
	 */
	public function test_yearly_downgrade_credit() {
		$now   = strtotime( '2026-07-01 00:00:00 UTC' );
		$sub   = $this->sub(
			array(
				'billing_cycle'        => 'yearly',
				'amount'               => 299.99,
				'current_period_start' => '2026-01-01 00:00:00',
				'current_period_end'   => '2027-01-01 00:00:00',
			)
		);
		$quote = SubscriptionService::switch_quote( $sub, 1, 'yearly', 149.99, $now );
		$this->assertSame( 'downgrade', $quote['kind'] );
		$this->assertGreaterThan( 70.0, $quote['new_credit_balance'] );
	}

	/**
	 * Wiring: extra-amount one-time Stripe checkout + pending
	 * switch applied on payment confirmation.
	 */
	public function test_switch_wiring_present() {
		$root      = dirname( __DIR__, 2 );
		$dashboard = file_get_contents( $root . '/modules/Dashboard/OwnerDashboardShortcode.php' );
		$stripe    = file_get_contents( $root . '/modules/Payments/Stripe/StripeService.php' );
		$this->assertStringContainsString( 'switch_quote', $dashboard );
		$this->assertStringContainsString( 'apply_switch', $dashboard );
		$this->assertStringContainsString( 'create_one_time_checkout', $dashboard );
		$this->assertStringContainsString( 'credit saved for next renewal', $dashboard );
		$this->assertStringContainsString( 'function create_one_time_checkout', $stripe );
		$this->assertStringContainsString( "'mode'                 => 'payment'", $stripe );
		$this->assertStringContainsString( "pending['credit_balance']", $stripe );
		// Pay by Stripe always opens a Stripe Checkout link for
		// the due amount (one-time), stale customer/price healed.
		$this->assertStringContainsString( 'Pay by Stripe always sends the owner to a Stripe', $dashboard );
		$this->assertStringNotContainsString( 'create_checkout_session(', $dashboard );
		$this->assertStringContainsString( 'esm_stripe_customer_id_', $stripe );
		$this->assertStringContainsString( "client->get( 'prices/'", $stripe );
	}
}
