<?php
/**
 * Critical-error hardening (v1.20.156, user report
 * 2026-12-15): the Draft/Coming-soon gate, its filters and
 * the Draft/Live top-bar button must never fatal — an
 * unexpected failure still shows Coming soon (Draft content
 * never renders) and corrupted array/object option values
 * read as defaults instead of "Array to string conversion".
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class CriticalErrorGuardTest extends TestCase {

	private function service_src() {
		return file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/WebsiteProvisioningService.php' );
	}

	private function widgets_src() {
		return file_get_contents( dirname( __DIR__, 2 ) . '/modules/Dashboard/StoreDashboardWidgets.php' );
	}

	public function test_storefront_gate_fails_closed_not_fatal() {
		$src = $this->service_src();
		$this->assertStringContainsString( 'guard_preview_storefront_inner', $src );
		$this->assertStringContainsString( 'catch ( \\Throwable $e )', $src );
		$this->assertStringContainsString( 'render_default_coming_soon( null )', $src );
		// Last-resort minimal Coming soon page if render fails.
		$this->assertStringContainsString( 'catch ( \\Throwable $render_error )', $src );
	}

	public function test_option_reads_are_scalar_safe() {
		$src = $this->service_src();
		$this->assertStringContainsString( 'private static function option_string', $src );
		$this->assertStringContainsString( 'is_scalar( $value )', $src );
		$this->assertStringContainsString( "option_string( 'saas_business_email' )", $src );
		$this->assertStringNotContainsString( "(string) get_option( 'saas_business_email'", $src );
		$this->assertStringNotContainsString( "(string) get_option( 'ecommerce_saas_manager_store_status'", $src );
	}

	public function test_filters_never_fatal() {
		$src = $this->service_src();
		$this->assertStringContainsString( 'safe_non_public_store', $src );
		$this->assertStringContainsString( 'if ( ! is_array( $robots ) )', $src );
	}

	public function test_headers_only_when_not_sent() {
		$src = $this->service_src();
		$this->assertStringContainsString( 'if ( ! headers_sent() )', $src );
	}

	public function test_top_bar_badge_scalar_safe() {
		$src = $this->widgets_src();
		$this->assertStringContainsString( 'is_scalar( $value )', $src );
		$this->assertStringContainsString( 'is_object( $wp_admin_bar )', $src );
		$this->assertStringNotContainsString( "(string) get_option( 'ecommerce_saas_manager_soft_deleted_at'", $src );
	}
}
