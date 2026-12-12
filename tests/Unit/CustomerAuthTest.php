<?php
/**
 * Unit tests for customer auth pure logic — no WordPress required.
 *
 * Covers email normalization, password policy, token hashing/shape,
 * lockout state machine, token/session expiry, rate-limit windows,
 * cookie naming, table naming and customer settings sanitization.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Customers\CustomerAuthService;
use EcommerceSaasManager\Modules\Customers\CustomerSettings;
use EcommerceSaasManager\Modules\Customers\CustomerTables;
use PHPUnit\Framework\TestCase;

class CustomerAuthTest extends TestCase {

	public function test_normalize_email_lowercases_and_trims() {
		$this->assertSame( 'owner@example.com', CustomerAuthService::normalize_email( '  Owner@Example.COM ' ) );
		$this->assertSame( '', CustomerAuthService::normalize_email( null ) );
	}

	public function test_password_policy() {
		$this->assertSame( array(), CustomerAuthService::password_errors( 'Password1', 8 ) );
		$this->assertContains( 'too_short', CustomerAuthService::password_errors( 'Pw1', 8 ) );
		$this->assertContains( 'needs_letter', CustomerAuthService::password_errors( '12345678', 8 ) );
		$this->assertContains( 'needs_number', CustomerAuthService::password_errors( 'password', 8 ) );
		$this->assertSame(
			array( 'too_short', 'needs_letter', 'needs_number' ),
			CustomerAuthService::password_errors( '', 8 )
		);
		// Custom minimum length from store settings.
		$this->assertSame( array(), CustomerAuthService::password_errors( 'Pass12', 6 ) );
		$this->assertContains( 'too_short', CustomerAuthService::password_errors( 'Pass12', 12 ) );
	}

	public function test_token_generation_and_hashing() {
		$token = CustomerAuthService::generate_token();
		$this->assertSame( 64, strlen( $token ) );
		$this->assertTrue( ctype_xdigit( $token ) );
		$this->assertTrue( CustomerAuthService::token_shape_is_valid( $token ) );

		$hash = CustomerAuthService::hash_token_value( $token );
		$this->assertSame( 64, strlen( $hash ) );
		$this->assertNotSame( $token, $hash );
		// Deterministic: same token hashes the same for lookup.
		$this->assertSame( $hash, CustomerAuthService::hash_token_value( $token ) );
		// Different tokens hash differently.
		$this->assertNotSame( $hash, CustomerAuthService::hash_token_value( CustomerAuthService::generate_token() ) );

		$this->assertFalse( CustomerAuthService::token_shape_is_valid( 'short' ) );
		$this->assertFalse( CustomerAuthService::token_shape_is_valid( str_repeat( 'z', 64 ) ) );
		$this->assertFalse( CustomerAuthService::token_shape_is_valid( '' ) );
		$this->assertFalse( CustomerAuthService::token_shape_is_valid( null ) );
	}

	public function test_cookie_name_is_per_site() {
		$this->assertSame( 'esm_customer_2', CustomerAuthService::cookie_name( 2 ) );
		$this->assertSame( 'esm_customer_3', CustomerAuthService::cookie_name( 3 ) );
		$this->assertNotSame(
			CustomerAuthService::cookie_name( 2 ),
			CustomerAuthService::cookie_name( 3 )
		);
	}

	public function test_lockout_state_machine() {
		$now = 1700000000;

		// Failures below the limit just count up.
		$state = CustomerAuthService::login_failure_state( 0, 5, $now, 15 );
		$this->assertSame( 1, $state['failed_attempts'] );
		$this->assertFalse( $state['locked'] );
		$this->assertNull( $state['locked_until_ts'] );

		$state = CustomerAuthService::login_failure_state( 3, 5, $now, 15 );
		$this->assertSame( 4, $state['failed_attempts'] );
		$this->assertFalse( $state['locked'] );

		// The 5th failure locks for 15 minutes and resets the counter.
		$state = CustomerAuthService::login_failure_state( 4, 5, $now, 15 );
		$this->assertTrue( $state['locked'] );
		$this->assertSame( 0, $state['failed_attempts'] );
		$this->assertSame( $now + 15 * 60, $state['locked_until_ts'] );

		// Locked check boundaries.
		$this->assertTrue( CustomerAuthService::is_locked_at( $now + 60, $now ) );
		$this->assertFalse( CustomerAuthService::is_locked_at( $now - 1, $now ) );
		$this->assertFalse( CustomerAuthService::is_locked_at( $now, $now ) );
		$this->assertFalse( CustomerAuthService::is_locked_at( null, $now ) );
	}

	public function test_token_and_session_expiry() {
		$now = 1700000000;

		// Unused + unexpired token is valid.
		$this->assertTrue( CustomerAuthService::token_is_valid_at( $now + 3600, null, $now ) );
		// Expired token is invalid.
		$this->assertFalse( CustomerAuthService::token_is_valid_at( $now - 1, null, $now ) );
		$this->assertFalse( CustomerAuthService::token_is_valid_at( $now, null, $now ) );
		// Used token is invalid even before expiry (single-use).
		$this->assertFalse( CustomerAuthService::token_is_valid_at( $now + 3600, $now - 10, $now ) );

		$this->assertTrue( CustomerAuthService::session_is_valid_at( $now + 1, $now ) );
		$this->assertFalse( CustomerAuthService::session_is_valid_at( $now, $now ) );
		$this->assertFalse( CustomerAuthService::session_is_valid_at( $now - 100, $now ) );
	}

	public function test_rate_limit_window() {
		$now = 1700000000;

		// First event in a fresh window.
		$state = CustomerAuthService::rate_limit_state( null, $now, 5, 3600 );
		$this->assertTrue( $state['allowed'] );
		$this->assertSame( 1, $state['count'] );
		$this->assertSame( $now, $state['window_start'] );

		// Up to the limit is allowed.
		$state = CustomerAuthService::rate_limit_state(
			array( 'count' => 4, 'window_start' => $now - 60 ),
			$now,
			5,
			3600
		);
		$this->assertTrue( $state['allowed'] );
		$this->assertSame( 5, $state['count'] );

		// Beyond the limit is blocked with a retry delay; the stored
		// count does not grow while blocked.
		$state = CustomerAuthService::rate_limit_state(
			array( 'count' => 5, 'window_start' => $now - 60 ),
			$now,
			5,
			3600
		);
		$this->assertFalse( $state['allowed'] );
		$this->assertSame( 5, $state['count'] );
		$this->assertSame( 3540, $state['retry_after'] );

		// After the window passes, counting restarts.
		$state = CustomerAuthService::rate_limit_state(
			array( 'count' => 5, 'window_start' => $now - 3600 ),
			$now,
			5,
			3600
		);
		$this->assertTrue( $state['allowed'] );
		$this->assertSame( 1, $state['count'] );
		$this->assertSame( $now, $state['window_start'] );
	}

	public function test_customer_table_suffixes_and_names() {
		$this->assertSame(
			array(
				'saas_customers',
				'saas_customer_meta',
				'saas_customer_addresses',
				'saas_customer_sessions',
				'saas_customer_tokens',
				'saas_customer_social_accounts',
				'saas_customer_order_map',
			),
			CustomerTables::suffixes()
		);
		$this->assertSame(
			'wp_2_saas_customers',
			CustomerTables::build_table_name( 'wp_2_', 'saas_customers' )
		);
		$this->assertSame(
			'wp_saas_customer_order_map',
			CustomerTables::build_table_name( 'wp_', 'saas_customer_order_map' )
		);
	}

	public function test_customer_settings_defaults_and_sanitize() {
		$defaults = CustomerSettings::defaults();
		$this->assertTrue( $defaults['allow_registration'] );
		$this->assertTrue( $defaults['guest_checkout'] );
		$this->assertFalse( $defaults['require_email_verification'] );
		$this->assertFalse( $defaults['google_login'] );
		$this->assertFalse( $defaults['apple_login'] );
		$this->assertSame( CustomerSettings::IDENTITY_CUSTOM_TABLES, $defaults['identity_mode'] );

		// Unknown keys dropped, booleans cast.
		$clean = CustomerSettings::sanitize(
			array(
				'allow_registration' => 0,
				'google_login'       => '1',
				'not_a_setting'      => 'x',
			)
		);
		$this->assertFalse( $clean['allow_registration'] );
		$this->assertTrue( $clean['google_login'] );
		$this->assertArrayNotHasKey( 'not_a_setting', $clean );

		// Numeric policy values are clamped to sane ranges.
		$clean = CustomerSettings::sanitize(
			array(
				'session_lifetime_days' => 99999,
				'password_min_length'   => 1,
				'max_login_attempts'    => 0,
				'lockout_minutes'       => 999999,
			)
		);
		$this->assertSame( 365, $clean['session_lifetime_days'] );
		$this->assertSame( 6, $clean['password_min_length'] );
		$this->assertSame( 3, $clean['max_login_attempts'] );
		$this->assertSame( 1440, $clean['lockout_minutes'] );

		// Identity mode is allow-listed (Option A default, Option B reserved).
		$clean = CustomerSettings::sanitize( array( 'identity_mode' => 'shadow_accounts' ) );
		$this->assertSame( 'shadow_accounts', $clean['identity_mode'] );
		$clean = CustomerSettings::sanitize( array( 'identity_mode' => 'wp_users' ) );
		$this->assertSame( 'custom_tables', $clean['identity_mode'] );

		// Non-array input returns defaults.
		$this->assertSame( $defaults, CustomerSettings::sanitize( 'nope' ) );
	}

	public function test_social_providers_allowlist() {
		$this->assertSame(
			array( 'google', 'apple', 'facebook', 'microsoft' ),
			CustomerAuthService::social_providers()
		);
	}
}
