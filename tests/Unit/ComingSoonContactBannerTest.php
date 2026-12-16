<?php
/**
 * Nice Coming soon design with centered contact info and
 * bottom Shopeyai banner (v1.20.155, user directive
 * 2026-12-15): every Draft site shows the Manager design —
 * store contact email/phone/address/hours in the center and
 * a bottom banner to build a free website with Shopeyai.com —
 * instead of WooCommerce's plain coming-soon template.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class ComingSoonContactBannerTest extends TestCase {

	private function service_src() {
		return file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/WebsiteProvisioningService.php' );
	}

	public function test_manager_design_always_shows_for_draft() {
		$src = $this->service_src();
		// Guard always renders the Manager design; no deferral
		// to WooCommerce's plain template.
		$this->assertStringContainsString( '$this->render_default_coming_soon( $store );', $src );
		$this->assertStringNotContainsString( "'yes' !== get_option( 'woocommerce_store_pages_only', 'no' ) ) {\n\t\t\treturn;", $src );
	}

	public function test_contact_info_centered() {
		$src = $this->service_src();
		$this->assertStringContainsString( "get_option( 'saas_business_email', '' )", $src );
		$this->assertStringContainsString( "get_option( 'saas_business_phone', '' )", $src );
		$this->assertStringContainsString( "get_option( 'saas_business_hours', '' )", $src );
		$this->assertStringContainsString( "get_option( 'woocommerce_store_address', '' )", $src );
		$this->assertStringContainsString( 'esm-coming-contact', $src );
		$this->assertStringContainsString( 'mailto:', $src );
		// Placeholder wordpress@ sender is never shown.
		$this->assertStringContainsString( "stripos( \$email, 'wordpress@' )", $src );
	}

	public function test_bottom_shopeyai_banner() {
		$src = $this->service_src();
		$this->assertStringContainsString( 'esm-coming-banner', $src );
		$this->assertStringContainsString( 'Build your free eCommerce website with AI', $src );
		$this->assertStringContainsString( 'https://shopeyai.com/get-started/', $src );
		$this->assertStringContainsString( 'Build My Free Website', $src );
		$this->assertStringContainsString( 'Powered by %s - Your eCommerce Website Builder with AI', $src );
		$this->assertStringContainsString( 'noindex, nofollow', $src );
	}
}
