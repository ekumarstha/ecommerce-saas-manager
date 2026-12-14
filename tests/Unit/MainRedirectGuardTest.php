<?php
/**
 * Unit tests for the main wp-admin owner redirect loop guards
 * (StoreDashboardWidgets::is_redirect_loop_target /
 * normalize_host) — pure logic, no WordPress. Regression
 * (2026-12-14): after login ERR_TOO_MANY_REDIRECTS because
 * wp_safe_redirect() rejected the store subdomain host and
 * fell back to main-site admin_url(), re-firing the redirect.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Dashboard\StoreDashboardWidgets;
use PHPUnit\Framework\TestCase;

class MainRedirectGuardTest extends TestCase {

	public function test_store_subdomain_target_is_not_a_loop() {
		$this->assertFalse(
			StoreDashboardWidgets::is_redirect_loop_target(
				'https://arriba.myecommercey.com/wp-admin/?esm_main_rd=1',
				'myecommercey.com',
				'/wp-admin/'
			)
		);
	}

	public function test_same_host_same_path_is_a_loop() {
		$this->assertTrue(
			StoreDashboardWidgets::is_redirect_loop_target(
				'https://myecommercey.com/wp-admin/',
				'myecommercey.com',
				'/wp-admin/'
			)
		);
		// index.php spelling is the same screen.
		$this->assertTrue(
			StoreDashboardWidgets::is_redirect_loop_target(
				'https://myecommercey.com/wp-admin/index.php',
				'myecommercey.com:443',
				'/wp-admin/'
			)
		);
	}

	public function test_same_host_dashboard_path_is_not_a_loop() {
		$this->assertFalse(
			StoreDashboardWidgets::is_redirect_loop_target(
				'https://myecommercey.com/dashboard/?esm_main_rd=1',
				'myecommercey.com',
				'/wp-admin/'
			)
		);
	}

	public function test_subdirectory_store_same_host_is_not_a_loop() {
		$this->assertFalse(
			StoreDashboardWidgets::is_redirect_loop_target(
				'https://myecommercey.com/store1/wp-admin/',
				'myecommercey.com',
				'/wp-admin/'
			)
		);
	}

	public function test_missing_host_or_bad_scheme_is_a_loop() {
		$this->assertTrue( StoreDashboardWidgets::is_redirect_loop_target( '/wp-admin/', 'myecommercey.com', '/wp-admin/' ) );
		$this->assertTrue( StoreDashboardWidgets::is_redirect_loop_target( '', 'myecommercey.com', '/wp-admin/' ) );
		$this->assertTrue(
			StoreDashboardWidgets::is_redirect_loop_target(
				'javascript://myecommercey.com/wp-admin/',
				'myecommercey.com',
				'/wp-admin/'
			)
		);
	}

	public function test_normalize_host_strips_port_case_and_dot() {
		$this->assertSame( 'myecommercey.com', StoreDashboardWidgets::normalize_host( 'MyEcommercey.com:443' ) );
		$this->assertSame( 'arriba.myecommercey.com', StoreDashboardWidgets::normalize_host( 'arriba.myecommercey.com.' ) );
		$this->assertSame( '', StoreDashboardWidgets::normalize_host( '' ) );
	}
}
