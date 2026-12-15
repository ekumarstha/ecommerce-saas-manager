<?php
/**
 * Unit tests for Stripe setup email verification helpers.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Payments\Stripe\StripeEmailVerification;
use PHPUnit\Framework\TestCase;

/**
 * StripeEmailVerification pure-logic + wiring tests.
 */
class StripeEmailVerificationTest extends TestCase {

	public function test_stripe_section_detection() {
		$this->assertTrue( StripeEmailVerification::is_stripe_section( 'stripe' ) );
		$this->assertTrue( StripeEmailVerification::is_stripe_section( 'stripe_ideal' ) );
		$this->assertFalse( StripeEmailVerification::is_stripe_section( 'cod' ) );
		$this->assertFalse( StripeEmailVerification::is_stripe_section( '' ) );
	}

	public function test_mask_email() {
		$this->assertSame( 'a***@example.com', StripeEmailVerification::mask_email( 'appnepali@example.com' ) );
		$this->assertSame( 'x***@shopeyai.com', StripeEmailVerification::mask_email( 'x@shopeyai.com' ) );
	}

	public function test_popup_and_guard_wiring() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Payments/Stripe/StripeEmailVerification.php' );
		$this->assertStringContainsString( 'wp_ajax_esm_stripe_email_code', $src );
		$this->assertStringContainsString( 'wp_ajax_esm_stripe_email_verify', $src );
		$this->assertStringContainsString( 'Verify your email', $src );
		$this->assertStringContainsString( 'each change asks for a new email code', $src );
		$this->assertStringContainsString( 'guard_stripe_save', $src );
		$this->assertStringContainsString( "'api_keys'", $src );
		$this->assertStringContainsString( "'webhooks'", $src );
		$this->assertSame( 'REST API keys', StripeEmailVerification::context_label( 'api_keys' ) );
		$this->assertSame( 'Webhooks', StripeEmailVerification::context_label( 'webhooks' ) );
		$plugin = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/Plugin.php' );
		$this->assertStringContainsString( 'new StripeEmailVerification', $plugin );
	}
}
