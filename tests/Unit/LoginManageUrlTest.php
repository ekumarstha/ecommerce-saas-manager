<?php
/**
 * Unit tests for the /manage/ wp-admin login URL in the
 * login-layout mu-plugin — pure logic, WordPress stubbed.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace {
	if ( ! function_exists( 'add_action' ) ) {
		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- stub.
		function add_action( ...$args ) {}
	}
	if ( ! function_exists( 'add_filter' ) ) {
		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- stub.
		function add_filter( ...$args ) {}
	}
	if ( ! function_exists( 'apply_filters' ) ) {
		function apply_filters( $tag, $value = null, ...$args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- stub.
			return $value;
		}
	}
	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) {
			return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $key ) );
		}
	}
	if ( ! function_exists( 'sanitize_text_field' ) ) {
		function sanitize_text_field( $value ) {
			return trim( (string) $value );
		}
	}
	if ( ! function_exists( 'wp_unslash' ) ) {
		function wp_unslash( $value ) {
			return $value;
		}
	}
}

namespace EcommerceSaasManager\Tests\Unit {

	use PHPUnit\Framework\TestCase;

	class LoginManageUrlTest extends TestCase {

		public static function setUpBeforeClass(): void {
			require_once dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-login-layout.php';
		}

		public function test_login_slug_is_manage() {
			$this->assertSame( 'manage', shopeyai_login_url_slug() );
		}

		public function test_generated_login_urls_rewrite_to_manage() {
			$this->assertSame(
				'https://shopeyai.com/manage/',
				shopeyai_login_rewrite_url( 'https://shopeyai.com/wp-login.php' )
			);
			$this->assertSame(
				'https://arriba.shopeyai.com/manage/?action=register',
				shopeyai_login_rewrite_url( 'https://arriba.shopeyai.com/wp-login.php?action=register' )
			);
			// Password-reset key/login and logout nonce survive.
			$this->assertSame(
				'https://shopeyai.com/manage/?action=rp&key=abc123&login=owner',
				shopeyai_login_rewrite_url( 'https://shopeyai.com/wp-login.php?action=rp&key=abc123&login=owner' )
			);
			$this->assertSame(
				'https://shopeyai.com/manage/?action=logout&_wpnonce=xyz&redirect_to=https%3A%2F%2Fshopeyai.com%2F',
				shopeyai_login_rewrite_url( 'https://shopeyai.com/wp-login.php?action=logout&_wpnonce=xyz&redirect_to=https%3A%2F%2Fshopeyai.com%2F' )
			);
			$this->assertSame( 'manage/', shopeyai_login_rewrite_url( 'wp-login.php' ) );
		}

		public function test_non_login_urls_untouched_and_idempotent() {
			$this->assertSame(
				'https://shopeyai.com/wp-admin/',
				shopeyai_login_rewrite_url( 'https://shopeyai.com/wp-admin/' )
			);
			$this->assertSame(
				'https://shopeyai.com/manage/?action=lostpassword',
				shopeyai_login_rewrite_url( 'https://shopeyai.com/manage/?action=lostpassword' )
			);
			// A redirect_to that mentions wp-login.php is data, not the path.
			$this->assertSame(
				'https://shopeyai.com/manage/?redirect_to=wp-login.php',
				shopeyai_login_rewrite_url( 'https://shopeyai.com/wp-login.php?redirect_to=wp-login.php' )
			);
		}

		public function test_manage_request_detection() {
			$this->assertTrue( shopeyai_login_is_manage_request( '/manage/' ) );
			$this->assertTrue( shopeyai_login_is_manage_request( '/manage?action=lostpassword' ) );
			$this->assertTrue( shopeyai_login_is_manage_request( '/store/manage/', '/store/' ) );
			$this->assertFalse( shopeyai_login_is_manage_request( '/' ) );
			$this->assertFalse( shopeyai_login_is_manage_request( '/manage/extra/' ) );
			$this->assertFalse( shopeyai_login_is_manage_request( '/blog/manage/' ) );
			$this->assertFalse( shopeyai_login_is_manage_request( '/wp-admin/' ) );
		}

		public function test_old_wp_login_detection_for_404() {
			$this->assertTrue( shopeyai_login_is_old_login_request( '/wp-login.php' ) );
			$this->assertTrue( shopeyai_login_is_old_login_request( '/wp-login.php?action=register' ) );
			$this->assertTrue( shopeyai_login_is_old_login_request( '/store/wp-login.php/' ) );
			$this->assertFalse( shopeyai_login_is_old_login_request( '/manage/' ) );
			$this->assertFalse( shopeyai_login_is_old_login_request( '/wp-login.phpx' ) );
			$this->assertFalse( shopeyai_login_is_old_login_request( '/blog/wp-login-tips/' ) );
		}

		public function test_router_wiring_and_no_reveal_redirect() {
			$src = file_get_contents( dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-login-layout.php' );
			$this->assertStringContainsString( 'Version: 1.1.0', $src );
			$this->assertStringContainsString( "add_action( 'wp_loaded', 'shopeyai_login_url_router', 0 )", $src );
			$this->assertStringContainsString( 'status_header( 404 )', $src );
			$this->assertStringContainsString( "require ABSPATH . 'wp-login.php'", $src );
			foreach ( array( 'login_url', 'register_url', 'lostpassword_url', 'logout_url', 'site_url', 'network_site_url' ) as $filter ) {
				$this->assertStringContainsString( "add_filter( '" . $filter . "'", $src );
			}
			// Hacking-safe: old URL must not redirect to /manage/.
			$this->assertStringNotContainsString( 'wp_safe_redirect', $src );
			$this->assertStringNotContainsString( 'wp_redirect', $src );
		}
	}
}
