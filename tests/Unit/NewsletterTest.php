<?php
/**
 * Unit tests for newsletter math challenge + defaults (pure logic).
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Newsletter\NewsletterService;
use PHPUnit\Framework\TestCase;

/**
 * Newsletter pure-logic tests.
 */
class NewsletterTest extends TestCase {

	public function test_math_challenge_valid_answer() {
		$challenge = NewsletterService::make_challenge( 3, 4, 7, 2000, 'secret' );
		$this->assertSame( '3 + 4', $challenge['question'] );
		$this->assertTrue( NewsletterService::verify_challenge( $challenge['token'], '7', 7, 1000, 'secret' ) );
		$this->assertTrue( NewsletterService::verify_challenge( $challenge['token'], 7, 7, 1000, 'secret' ) );
	}

	public function test_math_challenge_wrong_expired_tampered() {
		$challenge = NewsletterService::make_challenge( 3, 4, 7, 2000, 'secret' );
		$this->assertFalse( NewsletterService::verify_challenge( $challenge['token'], '8', 7, 1000, 'secret' ) );
		$this->assertFalse( NewsletterService::verify_challenge( $challenge['token'], '', 7, 1000, 'secret' ) );
		$this->assertFalse( NewsletterService::verify_challenge( $challenge['token'], '7', 8, 1000, 'secret' ) );
		$this->assertFalse( NewsletterService::verify_challenge( $challenge['token'], '7', 7, 3000, 'secret' ) );
		$this->assertFalse( NewsletterService::verify_challenge( $challenge['token'], '7', 7, 1000, 'other' ) );
		$this->assertFalse( NewsletterService::verify_challenge( 'garbage', '7', 7, 1000, 'secret' ) );
	}

	public function test_default_thankyou_template() {
		$defaults = NewsletterService::default_platform_settings();
		$this->assertSame( 1, $defaults['enabled'] );
		$this->assertSame( 1, $defaults['math_enabled'] );
		$this->assertSame( 1, $defaults['thankyou_enabled'] );
		$this->assertStringContainsString( 'Thank you for joining', $defaults['subject'] );
		$this->assertStringContainsString( '{store_name}', $defaults['body'] );
	}
}
