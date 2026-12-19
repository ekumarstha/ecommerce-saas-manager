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
		// Network Delete/Update are explicit submits carrying the
		// action on the button; delete confirm is an in-page modal
		// (v1.20.229), never native confirm or inline onsubmit.
		$this->assertStringContainsString( 'name="esm_help_network_action" value="delete"', $src );
		$this->assertStringContainsString( 'name="esm_help_network_action" value="update"', $src );
		$this->assertStringContainsString( 'esm-help-delete-open', $src );
		$this->assertStringContainsString( 'id="esm-help-delete-modal"', $src );
		$this->assertStringContainsString( 'esm-help-delete-confirm', $src );
		$this->assertStringContainsString( 'data-esm-help-delete-cancel', $src );
		$this->assertStringNotContainsString( 'data-confirm=', $src );
		$js = file_get_contents( $root . '/assets/js/admin.js' );
		$this->assertStringContainsString( "getElementById( 'esm-help-delete-modal' )", $js );
		$this->assertStringContainsString( 'requestSubmit( button )', $js );
		$this->assertStringNotContainsString( 'onsubmit="return confirm', $src );
		// Mu menu must not redirect Help away from the form.
		$mu = file_get_contents( $root . '/mu-plugins/shopeyai-store-admin-menu.php' );
		$this->assertStringNotContainsString( "'esm-help-support'     => network_site_url", $mu );
		$this->assertStringContainsString( 'shopeyai_help_support_fallback', $mu );
	}

	public function test_owner_dashboard_help_section_after_settings() {
		$root = dirname( __DIR__, 2 );
		$dash = file_get_contents( $root . '/modules/Dashboard/OwnerDashboardShortcode.php' );
		// Sidebar order: Settings, then Help & Support.
		$settings = strpos( $dash, "'settings'      =>" );
		$help     = strpos( $dash, "'help'          =>" );
		$this->assertNotFalse( $settings );
		$this->assertNotFalse( $help );
		$this->assertGreaterThan( $settings, $help );
		$this->assertStringContainsString( "case 'help':", $dash );
		$this->assertStringContainsString( 'function render_help(', $dash );
		$this->assertStringContainsString( 'submit_owner_request', $dash );
		$src = file_get_contents( $root . '/modules/Support/HelpRequests.php' );
		$this->assertStringContainsString( 'function requests_for_user(', $src );
		$this->assertStringContainsString( 'function submit_owner_request(', $src );
		$this->assertStringContainsString( "'user_id = %d'", $src );
	}
}
