<?php
/**
 * Unit tests for the Shop Manager email invite.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Users\ShopManagerInvite;
use PHPUnit\Framework\TestCase;

/**
 * ShopManagerInvite pure-logic + wiring tests.
 */
class ShopManagerInviteTest extends TestCase {

	public function test_spam_email_blocked() {
		$this->assertTrue( ShopManagerInvite::is_spam_email( 'x@mailinator.com' ) );
		$this->assertTrue( ShopManagerInvite::is_spam_email( 'x@example.com' ) );
		$this->assertFalse( ShopManagerInvite::is_spam_email( 'manager@arribasports.com' ) );
	}

	public function test_invite_wiring() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Users/ShopManagerInvite.php' );
		$this->assertStringContainsString( 'Invite Shop Manager', $src );
		$this->assertStringContainsString( 'admin_footer-users.php', $src );
		$this->assertStringContainsString( 'admin_post_esm_invite_shop_manager', $src );
		$this->assertStringContainsString( "const ROLE = 'shop_manager'", $src );
		$this->assertStringContainsString( 'add_user_to_blog', $src );
		$this->assertStringContainsString( 'get_password_reset_key', $src );
		$plugin = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/Plugin.php' );
		$this->assertStringContainsString( 'new ShopManagerInvite', $plugin );
	}
}
