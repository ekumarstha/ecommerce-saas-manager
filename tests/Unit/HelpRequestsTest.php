<?php
/**
 * Unit tests for help requests.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Support\HelpRequests;
use PHPUnit\Framework\TestCase;

/**
 * HelpRequests pure-logic + wiring tests.
 */
class HelpRequestsTest extends TestCase {

	public function test_status_and_tab_whitelists() {
		$this->assertSame( 'new', HelpRequests::sanitize_status( 'bogus' ) );
		$this->assertSame( 'in-progress', HelpRequests::sanitize_status( ' In-Progress ' ) );
		$this->assertSame( 'all', HelpRequests::sanitize_tab( 'bogus' ) );
		$this->assertSame( 'resolved', HelpRequests::sanitize_tab( 'resolved' ) );
		$this->assertSame(
			array( 'new', 'in-progress', 'resolved' ),
			array_keys( HelpRequests::statuses() )
		);
	}

	public function test_pagination_clamps() {
		$this->assertSame(
			array( 'page' => 1, 'pages' => 1, 'offset' => 0, 'per_page' => 20 ),
			HelpRequests::pagination( 0, 9 )
		);
		$this->assertSame(
			array( 'page' => 3, 'pages' => 3, 'offset' => 40, 'per_page' => 20 ),
			HelpRequests::pagination( 45, 99 )
		);
		$this->assertSame( 2, HelpRequests::pagination( 45, 2 )['page'] );
	}

	public function test_store_form_and_network_menu_wiring() {
		$root = dirname( __DIR__, 2 );
		$src  = file_get_contents( $root . '/modules/Support/HelpRequests.php' );
		// Contact form on the right, info on the left, tabs both sides.
		$this->assertStringContainsString( 'esm-help-grid', $src );
		$this->assertStringContainsString( 'Contact Information', $src );
		$this->assertStringContainsString( 'Send Help Request', $src );
		$this->assertStringContainsString( 'My Requests', $src );
		$this->assertStringContainsString( 'All Requests', $src );
		$this->assertStringContainsString( "const PAGE_SLUG    = 'saas-help-requests'", $src );
		$menu = file_get_contents( $root . '/includes/Core/AdminMenu.php' );
		$this->assertStringContainsString( "'saas-help-requests'         => 'Help Requests'", $menu );
		$this->assertStringContainsString( 'render_network_page', $menu );
		// Mu menu must not redirect Help away from the form.
		$mu = file_get_contents( $root . '/mu-plugins/shopeyai-store-admin-menu.php' );
		$this->assertStringNotContainsString( "'esm-help-support'     => network_site_url", $mu );
		$this->assertStringContainsString( 'shopeyai_help_support_fallback', $mu );
	}
}
