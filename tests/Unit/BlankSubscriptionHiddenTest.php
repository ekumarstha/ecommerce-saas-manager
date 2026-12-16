<?php
/**
 * Blank subscriptions hidden from owner (v1.20.144): a
 * subscription with no visible website (site admin/network-
 * deleted, or leftover from a plan switch) never shows as a
 * blank row; only a pending checkout needing payment stays
 * visible so the owner can Pay now.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Dashboard\OwnerDashboardShortcode;
use PHPUnit\Framework\TestCase;

class BlankSubscriptionHiddenTest extends TestCase {

	public function test_subscription_with_website_always_visible() {
		foreach ( array( 'active', 'trialing', 'pending', 'expired', 'cancelled' ) as $status ) {
			$this->assertTrue(
				OwnerDashboardShortcode::subscription_visible_to_owner(
					array( 'status' => $status, 'needs_payment' => false ),
					true
				),
				$status
			);
		}
	}

	public function test_blank_active_and_trialing_hidden() {
		// Screenshot case: blank Starter/Professional rows
		// showing "No website linked yet" as Active.
		$this->assertFalse(
			OwnerDashboardShortcode::subscription_visible_to_owner(
				array( 'status' => 'active', 'needs_payment' => false ),
				false
			)
		);
		$this->assertFalse(
			OwnerDashboardShortcode::subscription_visible_to_owner(
				array( 'status' => 'trialing', 'needs_payment' => false ),
				false
			)
		);
	}

	public function test_blank_expired_past_due_cancelled_hidden() {
		foreach ( array( 'expired', 'past_due', 'suspended', 'cancelled' ) as $status ) {
			$this->assertFalse(
				OwnerDashboardShortcode::subscription_visible_to_owner(
					array( 'status' => $status, 'needs_payment' => true ),
					false
				),
				$status
			);
		}
	}

	public function test_pending_checkout_needing_payment_stays_visible() {
		// Pay now must remain reachable; the website is
		// created after Stripe confirms payment.
		$this->assertTrue(
			OwnerDashboardShortcode::subscription_visible_to_owner(
				array( 'status' => 'pending', 'needs_payment' => true ),
				false
			)
		);
		$this->assertFalse(
			OwnerDashboardShortcode::subscription_visible_to_owner(
				array( 'status' => 'pending', 'needs_payment' => false ),
				false
			)
		);
	}

	public function test_owner_data_filters_blank_subscriptions() {
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Dashboard/OwnerDashboardShortcode.php' );
		$this->assertStringContainsString( 'subscription_visible_to_owner( $sub, isset( $visible_subscription_ids', $source );
		$this->assertStringContainsString( "'subscriptions'     => array_values( \$visible_subscriptions )", $source );
		$this->assertStringNotContainsString( 'No website linked yet', $source );
	}
}
