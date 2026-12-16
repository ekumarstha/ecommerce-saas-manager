<?php
/**
 * Share-token preview + default Coming soon design
 * (v1.20.154): a valid WooCommerce private share link
 * (?woo-share=<key>, or its persisted cookie) previews a
 * Draft site; everyone else is redirected to the coming-soon
 * page showing the default design.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class ShareTokenComingSoonTest extends TestCase {

	private function service_src() {
		return file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/WebsiteProvisioningService.php' );
	}

	public function test_woo_share_token_previews_draft() {
		$src = $this->service_src();
		// Private link must be enabled and key must match.
		$this->assertStringContainsString( "get_option( 'woocommerce_private_link', 'no' )", $src );
		$this->assertStringContainsString( "get_option( 'woocommerce_share_key', '' )", $src );
		$this->assertStringContainsString( "\$_GET['woo-share']", $src );
		$this->assertStringContainsString( "\$_COOKIE['woo-share']", $src );
		$this->assertStringContainsString( 'hash_equals( $share_key, $candidate )', $src );
		// Token persists as the 90-day woo-share cookie.
		$this->assertStringContainsString( 'function persist_woo_share_cookie', $src );
		$this->assertStringContainsString( '90 * DAY_IN_SECONDS', $src );
		// Preview visitors bypass WooCommerce coming soon too.
		$this->assertStringContainsString( "add_filter( 'woocommerce_coming_soon_exclude', array( \$this, 'exclude_from_coming_soon' ) )", $src );
	}

	public function test_draft_redirects_to_default_coming_soon() {
		$src = $this->service_src();
		// Deep Draft URLs redirect to the coming-soon page.
		$this->assertStringContainsString( 'wp_safe_redirect( home_url( \'/\' ), 302 )', $src );
		// WooCommerce default design when it covers whole site.
		$this->assertStringContainsString( "get_option( 'woocommerce_coming_soon', 'no' )", $src );
		$this->assertStringContainsString( "get_option( 'woocommerce_store_pages_only', 'no' )", $src );
		// Manager default design fallback otherwise.
		$this->assertStringContainsString( 'function render_default_coming_soon', $src );
		$this->assertStringContainsString( 'esm-coming-card', $src );
		$this->assertStringContainsString( 'noindex, nofollow', $src );
	}
}
