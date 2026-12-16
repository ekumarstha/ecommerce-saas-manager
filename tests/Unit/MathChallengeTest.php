<?php
/**
 * Unit tests for shared security math challenge (pure logic).
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Security\MathChallenge;
use PHPUnit\Framework\TestCase;

/**
 * MathChallenge pure-logic tests.
 */
class MathChallengeTest extends TestCase {

	public function test_math_challenge_valid_answer() {
		$challenge = MathChallenge::make_challenge( 3, 4, 7, 2000, 'secret' );
		$this->assertSame( '3 + 4', $challenge['question'] );
		$this->assertTrue( MathChallenge::verify_challenge( $challenge['token'], '7', 7, 1000, 'secret' ) );
		$this->assertTrue( MathChallenge::verify_challenge( $challenge['token'], 7, 7, 1000, 'secret' ) );
	}

	public function test_math_challenge_wrong_expired_tampered() {
		$challenge = MathChallenge::make_challenge( 3, 4, 7, 2000, 'secret' );
		$this->assertFalse( MathChallenge::verify_challenge( $challenge['token'], '8', 7, 1000, 'secret' ) );
		$this->assertFalse( MathChallenge::verify_challenge( $challenge['token'], '', 7, 1000, 'secret' ) );
		$this->assertFalse( MathChallenge::verify_challenge( $challenge['token'], '7', 8, 1000, 'secret' ) );
		$this->assertFalse( MathChallenge::verify_challenge( $challenge['token'], '7', 7, 3000, 'secret' ) );
		$this->assertFalse( MathChallenge::verify_challenge( $challenge['token'], '7', 7, 1000, 'other' ) );
		$this->assertFalse( MathChallenge::verify_challenge( 'garbage', '7', 7, 1000, 'secret' ) );
	}

	public function test_newsletter_is_standalone_network_plugin_app() {
		$apps = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Apps/StoreApps.php' );
		$this->assertStringContainsString( "'plugin' => 'shopeyai-newsletter/shopeyai-newsletter.php'", $apps );
		$this->assertFileDoesNotExist( dirname( __DIR__, 2 ) . '/modules/Newsletter/NewsletterService.php' );
		$plugin = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/Plugin.php' );
		$this->assertStringContainsString( 'new MathChallenge()', $plugin );
		$this->assertStringNotContainsString( 'new NewsletterService()', $plugin );
	}

}
