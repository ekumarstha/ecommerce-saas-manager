<?php
/**
 * Start free trial from a pending-payment subscription
 * (v1.20.148, button fix v1.20.149): owner can choose trial
 * instead of Pay now, max 3 trial websites, small compact font.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;
use PHPUnit\Framework\TestCase;

class StartTrialPendingTest extends TestCase {

	private function subscription( $overrides = array() ) {
		return (object) array_merge(
			array(
				'id'                       => 28,
				'owner_id'                 => 7,
				'plan_id'                  => 1,
				'billing_cycle'            => 'monthly',
				'amount'                   => 14.99,
				'status'                   => 'pending',
				'last_payment_at'          => null,
				'trial_started_at'         => null,
				'trial_ends_at'            => null,
				'provider_subscription_id' => null,
				'metadata_json'            => wp_json_encode_stub(),
			),
			$overrides
		);
	}

	private function price_row( $overrides = array() ) {
		return (object) array_merge(
			array(
				'is_active'           => 1,
				'trial_enabled'       => 1,
				'trial_days'          => 30,
				'trial_card_required' => 0,
			),
			$overrides
		);
	}

	public function test_pending_starter_can_start_one_month_trial() {
		$this->assertTrue( SubscriptionService::pending_trial_eligible( $this->subscription(), $this->price_row(), 0 ) );
		$this->assertTrue( SubscriptionService::pending_trial_eligible( $this->subscription(), $this->price_row(), 2 ) );
	}

	public function test_trial_cap_three_blocks_fourth() {
		$this->assertSame( 3, SubscriptionService::MAX_TRIAL_WEBSITES );
		$this->assertFalse( SubscriptionService::pending_trial_eligible( $this->subscription(), $this->price_row(), 3 ) );
	}

	public function test_only_unpaid_pending_without_trial_qualifies() {
		$row = $this->price_row();
		$this->assertFalse( SubscriptionService::pending_trial_eligible( $this->subscription( array( 'status' => 'active' ) ), $row, 0 ) );
		$this->assertFalse( SubscriptionService::pending_trial_eligible( $this->subscription( array( 'status' => 'trialing' ) ), $row, 0 ) );
		$this->assertFalse( SubscriptionService::pending_trial_eligible( $this->subscription( array( 'last_payment_at' => '2026-12-15 00:00:00' ) ), $row, 0 ) );
		$this->assertFalse( SubscriptionService::pending_trial_eligible( $this->subscription( array( 'trial_started_at' => '2026-12-15 00:00:00' ) ), $row, 0 ) );
		$this->assertFalse( SubscriptionService::pending_trial_eligible( $this->subscription( array( 'provider_subscription_id' => 'sub_123' ) ), $row, 0 ) );
		$this->assertFalse(
			SubscriptionService::pending_trial_eligible(
				$this->subscription( array( 'metadata_json' => '{"pending_renewal":{"plan_id":2}}' ) ),
				$row,
				0
			)
		);
	}

	public function test_no_card_trial_required() {
		$this->assertFalse(
			SubscriptionService::pending_trial_eligible(
				$this->subscription(),
				$this->price_row( array( 'trial_card_required' => 1 ) ),
				0
			)
		);
		$this->assertFalse(
			SubscriptionService::pending_trial_eligible(
				$this->subscription(),
				$this->price_row( array( 'trial_enabled' => 0 ) ),
				0
			)
		);
	}

	public function test_dashboard_button_handler_and_compact_font_wired() {
		$root      = dirname( __DIR__, 2 );
		$dashboard = file_get_contents( $root . '/modules/Dashboard/OwnerDashboardShortcode.php' );
		$service   = file_get_contents( $root . '/modules/Subscriptions/SubscriptionService.php' );
		$css       = file_get_contents( $root . '/assets/css/owner-dashboard.css' );
		$js        = file_get_contents( $root . '/assets/js/owner-dashboard.js' );
		$notifier  = file_get_contents( $root . '/modules/Email/BillingNotifier.php' );

		$this->assertStringContainsString( 'Start trial', $dashboard );
		$this->assertStringContainsString( "value=\"start_trial\"", $dashboard );
		$this->assertStringContainsString( 'esm_start_trial_', $dashboard );
		$this->assertStringContainsString( 'start_trial_from_pending( $subscription_id, get_current_user_id() )', $dashboard );
		$this->assertStringContainsString( 'esm-dash-subscriptions-table', $dashboard );

		// Conversion: same subscription to trialing, pay-now
		// invoice voided, pending onboarding preserved so the
		// saved website generates on trial start.
		$this->assertStringContainsString( 'function start_trial_from_pending', $service );
		$this->assertStringContainsString( "'subscription.trial_started'", $service );
		$this->assertStringContainsString( 'Voided — owner started the free trial instead of paying now.', $service );
		$this->assertStringContainsString( 'pending_onboarding stays', $service );
		$this->assertStringContainsString( "'can_start_trial'", $service );

		$this->assertStringContainsString( 'on_subscription_status_changed', $notifier );
		$this->assertStringContainsString( 'data-esm-start-trial', $js );

		// Small compact font for the subscriptions table.
		$this->assertStringContainsString( '.esm-dash-subscriptions-table { font-size: 13px;', $css );
		$this->assertStringContainsString( '.esm-dash-subscriptions-table .btn.esm-dash-btn-small { padding: 5px 10px; min-height: 30px; font-size: 12px;', $css );
	}

	public function test_trial_cap_counts_websites_not_blank_rows() {
		$root       = dirname( __DIR__, 2 );
		$repository = file_get_contents( $root . '/modules/Subscriptions/SubscriptionRepository.php' );

		// Deleted/blank trial rows must not hide the Start trial
		// button: the cap counts existing trial websites plus a
		// reserved pending-onboarding trial slot.
		$this->assertStringContainsString( 'Trial websites an owner has used', $repository );
		$this->assertStringContainsString( "INNER JOIN {$this->table( 'subscriptions' )} s ON s.id = st.subscription_id", $repository );
		$this->assertStringContainsString( "'%network_deleted_at%'", $repository );
		$this->assertStringContainsString( "'%pending_onboarding%'", $repository );
	}
}

/**
 * Local JSON stub so this file needs no WordPress bootstrap
 * beyond the test autoloader's own stubs.
 *
 * @return string
 */
function wp_json_encode_stub() {
	return '{"pending_onboarding":{"subdomain":"hello2"}}';
}
