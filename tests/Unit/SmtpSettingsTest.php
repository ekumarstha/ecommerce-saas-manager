<?php
/**
 * SMTP defaults / transport label — pure logic, WP stubbed.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', '/tmp/' );
	}
	if ( ! function_exists( 'get_site_option' ) ) {
		function get_site_option( $key, $default = false ) {
			return $GLOBALS['esm_test_site_options'][ $key ] ?? $default;
		}
	}
	if ( ! function_exists( 'absint' ) ) {
		function absint( $value ) {
			return abs( (int) $value );
		}
	}
}

namespace EcommerceSaasManager\Tests\Unit {

	use EcommerceSaasManager\Modules\Email\SmtpService;
	use PHPUnit\Framework\TestCase;

	require_once dirname( __DIR__, 2 ) . '/modules/Email/SmtpService.php';

	class SmtpSettingsTest extends TestCase {

		public function test_defaults_prefill_platform_mailbox() {
			$defaults = SmtpService::defaults();
			$this->assertSame( 'mail.shopeyai.com', $defaults['host'] );
			$this->assertSame( 587, $defaults['port'] );
			$this->assertSame( 'tls', $defaults['encryption'] );
			$this->assertSame( 'info@shopeyai.com', $defaults['username'] );
			$this->assertSame( 'info@shopeyai.com', $defaults['from_email'] );
		}

		public function test_transport_label_flags_php_mail_fallback() {
			$GLOBALS['esm_test_site_options'] = array();
			$this->assertStringContainsString( 'php-mail', SmtpService::transport_label() );
			$GLOBALS['esm_test_site_options'] = array(
				SmtpService::OPTION => array(
					'enabled'            => 1,
					'host'               => 'mail.shopeyai.com',
					'port'               => 587,
					'password_encrypted' => 'x',
				),
			);
			$this->assertSame( 'smtp:mail.shopeyai.com:587', SmtpService::transport_label() );
		}
	}
}
