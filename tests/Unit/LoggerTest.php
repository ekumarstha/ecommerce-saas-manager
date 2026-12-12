<?php
/**
 * Unit tests for Logger::redact_context() — pure function, no WordPress.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Core\Logger;
use PHPUnit\Framework\TestCase;

class LoggerTest extends TestCase {

	public function test_redacts_password_and_secret_keys() {
		$input = array(
			'username'    => 'owner@example.com',
			'password'    => 'hunter2',
			'api_key'     => 'sk_live_123',
			'client_secret' => 'shhh',
		);

		$result = Logger::redact_context( $input );

		$this->assertSame( 'owner@example.com', $result['username'] );
		$this->assertSame( '[redacted]', $result['password'] );
		$this->assertSame( '[redacted]', $result['api_key'] );
		$this->assertSame( '[redacted]', $result['client_secret'] );
	}

	public function test_redacts_nested_arrays() {
		$input = array(
			'payment' => array(
				'gateway' => 'stripe',
				'token'   => 'tok_abc',
			),
		);

		$result = Logger::redact_context( $input );

		$this->assertSame( 'stripe', $result['payment']['gateway'] );
		$this->assertSame( '[redacted]', $result['payment']['token'] );
	}

	public function test_redacts_card_shaped_digit_sequences() {
		$input = array(
			'note' => 'card 4242424242424242 was used',
		);

		$result = Logger::redact_context( $input );

		$this->assertSame( 'card [redacted-card] was used', $result['note'] );
	}

	public function test_leaves_safe_values_untouched() {
		$input = array(
			'plan_id' => 3,
			'status'  => 'active',
		);

		$result = Logger::redact_context( $input );

		$this->assertSame( $input, $result );
	}
}
