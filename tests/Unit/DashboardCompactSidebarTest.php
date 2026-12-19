<?php
namespace EcommerceSaasManager\Tests\Unit;
use PHPUnit\Framework\TestCase;
class DashboardCompactSidebarTest extends TestCase {
	public function test_sidebar_is_compact_and_desktop_no_scroll() {
		$css = file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/owner-dashboard.css' );
		$this->assertMatchesRegularExpression( '/\.esm-dash-sidebar \{[^}]*height: 100dvh;[^}]*overflow: hidden;/s', $css );
		$this->assertMatchesRegularExpression( '/\.esm-dash \.esm-dash-sidebar \.esm-dash-nav-link \{[^}]*padding: 8px 11px;[^}]*font-size: 14px;/s', $css );
		$this->assertStringContainsString( '.esm-dash-side-user .esm-dash-avatar { width: 32px; height: 32px;', $css );
	}
}
