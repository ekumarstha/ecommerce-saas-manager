<?php
/**
 * Dashboard table buttons small + nice (v1.20.146): the
 * Subscriptions/Billing action buttons (Pay now, Create
 * website, Manage Plan, PDF/Download) use the same small
 * button style as My Websites instead of the big default
 * padding that made them stack and wrap.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class DashboardSmallButtonsTest extends TestCase {

	private function dashboard_source() {
		return file_get_contents( dirname( __DIR__, 2 ) . '/modules/Dashboard/OwnerDashboardShortcode.php' );
	}

	public function test_subscription_actions_are_small() {
		$src = $this->dashboard_source();
		foreach ( array( "'Pay now'", "'Create website'", "'Manage Plan'" ) as $label ) {
			$pos = strpos( $src, $label );
			$this->assertNotFalse( $pos, $label );
			$line_start = strrpos( substr( $src, 0, $pos ), "\n" );
			$line       = substr( $src, $line_start, $pos - $line_start );
			$this->assertStringContainsString( 'esm-dash-btn-small', $line, $label );
		}
		// Actions sit in the neat right-aligned flex row.
		$this->assertStringContainsString( 'esm-dash-site-actions', $src );
	}

	public function test_small_button_css_is_compact_and_nowrap() {
		$css = file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/owner-dashboard.css' );
		$this->assertMatchesRegularExpression(
			'/\.esm-dash \.btn\.esm-dash-btn-small \{[^}]*padding: 6px 12px;[^}]*white-space: nowrap;/',
			$css
		);
	}
}
