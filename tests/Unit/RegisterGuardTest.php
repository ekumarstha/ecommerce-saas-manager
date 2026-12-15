<?php
/**
 * Unit tests for register spam detection (pure logic).
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Security\RegisterGuard;
use PHPUnit\Framework\TestCase;

/**
 * RegisterGuard pure-logic tests.
 */
class RegisterGuardTest extends TestCase {

	public function test_real_customers_pass() {
		$this->assertFalse( RegisterGuard::is_spam_identity( 'johnsmith', 'john.smith@gmail.com', 'John Smith' ) );
		$this->assertFalse( RegisterGuard::is_spam_identity( 'maria2024', 'maria@mybakery.com' ) );
		$this->assertFalse( RegisterGuard::is_spam_identity( '', 'sita.thapa@yahoo.com' ) );
		$this->assertFalse( RegisterGuard::is_spam_identity( 'schmidt', 'hans.schmidt@web.de' ) );
	}

	public function test_live_register_captcha_always_on() {
		// Live user sites register behind the captcha popup,
		// independent of the newsletter math setting.
		$this->assertTrue( RegisterGuard::math_enabled() );
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Security/RegisterGuard.php' );
		$this->assertStringContainsString( 'pre_option_woocommerce_enable_myaccount_registration', $src );
		$this->assertStringContainsString( 'pre_option_woocommerce_enable_signup_and_login_from_checkout', $src );
		$this->assertStringContainsString( 'pre_option_users_can_register', $src );
		$this->assertStringContainsString( 'Registration is disabled.', $src );
	}

	public function test_spam_blocked() {
		$this->assertTrue( RegisterGuard::is_spam_identity( 'john', 'john@mailinator.com' ) );
		$this->assertTrue( RegisterGuard::is_spam_identity( 'john', 'john@example.com' ) );
		$this->assertTrue( RegisterGuard::is_spam_identity( 'xqzwkplmrt', 'xqzwkplmrt@gmail.com' ) );
		$this->assertTrue( RegisterGuard::is_spam_identity( 'user12345678', 'user12345678@gmail.com' ) );
		$this->assertTrue( RegisterGuard::is_spam_identity( 'aaaaabbbbb', 'real@gmail.com' ) );
		$this->assertTrue( RegisterGuard::is_spam_identity( 'seo-backlink-pro', 'pro@gmail.com' ) );
		$this->assertTrue( RegisterGuard::is_spam_identity( '', 'not-an-email' ) );
		$this->assertTrue( RegisterGuard::is_spam_identity( '', 'someone@tempmail.com' ) );
	}
}
