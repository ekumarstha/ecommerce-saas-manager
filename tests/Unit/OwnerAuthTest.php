<?php
/**
 * Unit tests for owner auth pure logic (Get Started v1.6.0).
 * No WordPress required: password policy, username derivation and
 * subdomain reason messages.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\OwnerAuth\OwnerAuthService;
use PHPUnit\Framework\TestCase;

/**
 * Owner auth pure-logic tests.
 */
class OwnerAuthTest extends TestCase {

	/**
	 * Acceptable passwords pass.
	 */
	public function test_password_accepts_letter_and_number() {
		$this->assertSame( '', OwnerAuthService::password_error( 'store123' ) );
		$this->assertSame( '', OwnerAuthService::password_error( 'MyShop2026!' ) );
	}

	/**
	 * Weak passwords are rejected with a message.
	 */
	public function test_password_rejects_weak() {
		$this->assertNotSame( '', OwnerAuthService::password_error( 'short1' ) );
		$this->assertNotSame( '', OwnerAuthService::password_error( 'onlyletters' ) );
		$this->assertNotSame( '', OwnerAuthService::password_error( '12345678' ) );
		$this->assertNotSame( '', OwnerAuthService::password_error( '' ) );
	}

	/**
	 * Username base comes from the email local part.
	 */
	public function test_username_base_from_email() {
		$this->assertSame( 'john.doe', OwnerAuthService::username_base_from_email( 'John.Doe@example.com' ) );
		$this->assertSame( 'shopowner', OwnerAuthService::username_base_from_email( 'shop+owner@example.com' ) );
		$this->assertSame( 'owner', OwnerAuthService::username_base_from_email( '@example.com' ) );
		$this->assertSame( 'owner', OwnerAuthService::username_base_from_email( '' ) );
	}

	/**
	 * Every subdomain reason has a human message.
	 */
	public function test_subdomain_reason_messages() {
		foreach ( array( 'empty', 'too_short', 'too_long', 'invalid_characters', 'reserved', 'taken', 'other' ) as $reason ) {
			$this->assertNotSame( '', OwnerAuthService::subdomain_reason_message( $reason ), $reason );
		}
	}
}
