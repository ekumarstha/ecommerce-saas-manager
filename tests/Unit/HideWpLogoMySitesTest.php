<?php
/**
 * Hide the WordPress "W" logo and "My Sites" admin-bar nodes
 * for user logins (v1.20.157, user directive 2026-12-15
 * "hide those for user login" — screenshot still showed both).
 * Removal runs at PHP_INT_MAX (after any re-adding hook),
 * drops child nodes too, and a CSS backstop keeps them from
 * rendering. Super admins keep My Sites; the W goes for all.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class HideWpLogoMySitesTest extends TestCase {

	private function widgets() {
		return file_get_contents( dirname( __DIR__, 2 ) . '/modules/Dashboard/StoreDashboardWidgets.php' );
	}

	public function test_removal_runs_last() {
		$widgets = $this->widgets();
		$this->assertStringContainsString( "add_action( 'admin_bar_menu', array( \$this, 'remove_my_sites_menu' ), PHP_INT_MAX )", $widgets );
		$this->assertStringContainsString( "add_action( 'admin_bar_menu', array( \$this, 'remove_wp_logo' ), PHP_INT_MAX )", $widgets );
	}

	public function test_subtrees_removed_for_users() {
		$widgets = $this->widgets();
		$this->assertStringContainsString( "remove_admin_bar_subtree( \$wp_admin_bar, array( 'my-sites', 'my-sites-super-admin' ) )", $widgets );
		$this->assertStringContainsString( "remove_admin_bar_subtree( \$wp_admin_bar, array( 'wp-logo' ) )", $widgets );
		// My Sites hidden only for non-super-admin user logins.
		$this->assertStringContainsString( 'is_super_admin()', $widgets );
	}

	public function test_css_backstop() {
		$widgets = $this->widgets();
		$this->assertStringContainsString( "add_action( 'admin_head', array( \$this, 'hide_wp_logo_my_sites_css' ), PHP_INT_MAX )", $widgets );
		$this->assertStringContainsString( "add_action( 'wp_head', array( \$this, 'hide_wp_logo_my_sites_css' ), PHP_INT_MAX )", $widgets );
		$this->assertStringContainsString( '#wp-admin-bar-wp-logo{display:none!important}', $widgets );
		$this->assertStringContainsString( '#wp-admin-bar-my-sites,#wp-admin-bar-my-sites-super-admin{display:none!important}', $widgets );
	}
}
