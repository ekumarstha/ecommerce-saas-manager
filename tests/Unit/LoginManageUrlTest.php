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
			// Logout regression: slash after .com, never
			// https://shopeyai.commanage/?action=logout…
			$this->assertSame(
				'https://shopeyai.com/manage/?action=logout&redirect_to=https%3A%2F%2Fshopeyai.com%2F&_wpnonce=xyz',
				shopeyai_login_rewrite_url( 'https://shopeyai.com/wp-login.php?action=logout&redirect_to=https%3A%2F%2Fshopeyai.com%2F&_wpnonce=xyz' )
			);
			$this->assertSame(
				'//shopeyai.com/manage/?action=logout&_wpnonce=xyz',
				shopeyai_login_rewrite_url( '//shopeyai.com/wp-login.php?action=logout&_wpnonce=xyz' )
			);
			$this->assertSame( '/manage/', shopeyai_login_rewrite_url( '/wp-login.php' ) );
			$this->assertSame(
				'https://shopeyai.com/store/manage/?action=logout&_wpnonce=xyz',
				shopeyai_login_rewrite_url( 'https://shopeyai.com/store/wp-login.php?action=logout&_wpnonce=xyz' )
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

		public function test_old_wp_login_detection_for_home_redirect() {
			$this->assertTrue( shopeyai_login_is_old_login_request( '/wp-login.php' ) );
			$this->assertTrue( shopeyai_login_is_old_login_request( '/wp-login.php?action=register' ) );
			$this->assertTrue( shopeyai_login_is_old_login_request( '/store/wp-login.php/' ) );
			$this->assertFalse( shopeyai_login_is_old_login_request( '/manage/' ) );
			$this->assertFalse( shopeyai_login_is_old_login_request( '/wp-login.phpx' ) );
			$this->assertFalse( shopeyai_login_is_old_login_request( '/blog/wp-login-tips/' ) );
		}

		public function test_wp_admin_and_home_redirect_rules() {
			$this->assertTrue( shopeyai_login_is_wp_admin_request( '/wp-admin/' ) );
			$this->assertTrue( shopeyai_login_is_wp_admin_request( '/wp-admin/admin.php?page=x' ) );
			$this->assertTrue( shopeyai_login_is_wp_admin_request( '/store/wp-admin/', '/store/' ) );
			$this->assertFalse( shopeyai_login_is_wp_admin_request( '/wp-admin/admin-ajax.php' ) );
			$this->assertFalse( shopeyai_login_is_wp_admin_request( '/wp-admin/admin-post.php?action=x' ) );
			$this->assertFalse( shopeyai_login_is_wp_admin_request( '/wp-admin/load-styles.php' ) );
			$this->assertFalse( shopeyai_login_is_wp_admin_request( '/manage/' ) );
			$this->assertFalse( shopeyai_login_is_wp_admin_request( '/blog/wp-admin-tips/' ) );
			// wp-login.php always goes home; wp-admin only logged out.
			$this->assertTrue( shopeyai_login_should_redirect_home( '/wp-login.php', '/', false ) );
			$this->assertTrue( shopeyai_login_should_redirect_home( '/wp-login.php', '/', true ) );
			$this->assertTrue( shopeyai_login_should_redirect_home( '/wp-admin/', '/', false ) );
			$this->assertFalse( shopeyai_login_should_redirect_home( '/wp-admin/', '/', true ) );
			$this->assertFalse( shopeyai_login_should_redirect_home( '/manage/', '/', false ) );
			$this->assertFalse( shopeyai_login_should_redirect_home( '/', '/', false ) );
		}

		public function test_router_wiring_and_home_redirect() {
			$src = file_get_contents( dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-login-layout.php' );
			$this->assertStringContainsString( 'Version: 1.3.4', $src );
			$this->assertStringContainsString( "add_action( 'wp_loaded', 'shopeyai_login_url_router', 0 )", $src );
			$this->assertStringContainsString( "wp_safe_redirect( home_url( '/' ), 302 )", $src );
			$this->assertStringNotContainsString( 'status_header( 404 )', $src );
			// Apps-style card: padded left info / right form in wrapper.
			$this->assertStringContainsString( 'width:min(1080px,100%)', $src );
			$this->assertStringContainsString( 'padding:40px 44px!important', $src );
			// Centered card with clear space above/below: never touches top/bottom.
			$this->assertStringContainsString( '--sll-page-gap:clamp(40px,8vh,80px)', $src );
			$this->assertStringContainsString( 'display:flex;min-height:100vh', $src );
			$this->assertStringContainsString( 'margin:auto!important;background:#fff', $src );
			$this->assertStringNotContainsString( 'place-items:center', $src );
			$this->assertStringContainsString( 'padding:var(--sll-page-gap) 24px!important', $src );
			$this->assertStringContainsString( 'min-height:min(560px,calc(100dvh - (var(--sll-page-gap) * 2)))', $src );
			$this->assertStringContainsString( '--sll-page-gap:28px', $src );
			$this->assertStringContainsString( "require ABSPATH . 'wp-login.php'", $src );
			foreach ( array( 'login_url', 'register_url', 'lostpassword_url', 'logout_url', 'site_url', 'network_site_url' ) as $filter ) {
				$this->assertStringContainsString( "add_filter( '" . $filter . "'", $src );
			}
			// Hacking-safe: old URLs go home, never to /manage/.
			$this->assertStringNotContainsString( "home_url( '/manage", $src );
		}
	}
}
