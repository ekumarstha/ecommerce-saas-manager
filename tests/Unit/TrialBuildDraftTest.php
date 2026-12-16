<?php
/**
 * Default Draft build (v1.20.150): every new customer website
 * (trial or paid) finishes as Draft; the owner clicks Publish
 * Live in My Websites to make it public (status Live). Template
 * demos stay public. The WordPress "W" admin-bar icon is removed.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use PHPUnit\Framework\TestCase;

class TrialBuildDraftTest extends TestCase {

	public function test_new_customer_website_defaults_to_draft() {
		foreach ( array( 'trialing', 'trial', 'active', 'past_due', 'pending', '' ) as $status ) {
			$this->assertSame( 'preview', WebsiteProvisioningService::built_store_status( $status ), $status );
			$this->assertFalse( WebsiteProvisioningService::store_is_public( WebsiteProvisioningService::built_store_status( $status ) ), $status );
		}
		// Template demos are public showcases.
		$this->assertSame( 'published', WebsiteProvisioningService::built_store_status( 'trialing', true ) );
		$this->assertSame( 'published', WebsiteProvisioningService::built_store_status( '', true ) );
	}

	public function test_built_draft_marker() {
		$this->assertTrue( WebsiteProvisioningService::is_trial_draft_metadata( array( 'built_draft_at' => '2026-12-15 21:29:00' ) ) );
		$this->assertTrue( WebsiteProvisioningService::is_trial_draft_metadata( array( 'trial_draft_at' => '2026-12-15 21:29:00' ) ) );
		$this->assertFalse( WebsiteProvisioningService::is_trial_draft_metadata( array() ) );
		$this->assertFalse( WebsiteProvisioningService::is_trial_draft_metadata( array( 'published_live_at' => '2026-12-15 21:31:00' ) ) );
	}

	public function test_publish_live_wiring() {
		$root      = dirname( __DIR__, 2 );
		$service   = file_get_contents( $root . '/modules/Provisioning/WebsiteProvisioningService.php' );
		$seo       = file_get_contents( $root . '/modules/Provisioning/ContentSetupTrait.php' );
		$dashboard = file_get_contents( $root . '/modules/Dashboard/OwnerDashboardShortcode.php' );
		$widgets   = file_get_contents( $root . '/modules/Dashboard/StoreDashboardWidgets.php' );

		// Build finishes Draft (row + site options + noindex),
		// including a build already in flight at deploy time.
		$this->assertStringContainsString( 'function finalize_built_store_status', $service );
		$this->assertStringContainsString( "'built_draft_at'", $service );
		$this->assertStringContainsString( "update_blog_option( (int) \$store->blog_id, 'blog_public', 'published' === \$status ? 1 : 0 )", $service );
		$this->assertStringContainsString( '$this->finalize_built_store_status( $this->repository->get_store( (int) $store->id ) )', $service );
		$this->assertStringContainsString( '$status = $this->built_status_for_store( $ctx[\'store\'] )', $seo );

		// Click Publish Live = public, status Live; Move to Draft back.
		$this->assertStringContainsString( 'function publish_live_store', $service );
		$this->assertStringContainsString( "'status'           => 'published'", $service );
		$this->assertStringContainsString( "update_blog_option( (int) \$store->blog_id, 'blog_public', 1 )", $service );
		$this->assertStringContainsString( 'Publish Live', $dashboard );
		$this->assertStringContainsString( 'value="publish_website"', $dashboard );
		$this->assertStringContainsString( 'esm_publish_website_', $dashboard );
		$this->assertStringContainsString( 'publish_live_store( $store_id )', $dashboard );
		$this->assertStringContainsString( 'Move to Draft', $dashboard );
		$this->assertStringContainsString( 'unpublish_store( $store_id )', $dashboard );
		$this->assertStringContainsString( "__( 'Live', 'ecommerce-saas-manager' )", $dashboard );
		$this->assertStringContainsString( 'Not public — click Publish Live', $dashboard );
		$this->assertStringContainsString( 'Website is now Live and public.', $dashboard );

		// No auto-publish on payment: Draft until the owner clicks.
		$this->assertStringNotContainsString( 'maybe_publish_trial_draft_on_activation', $service );

		// WordPress "W" icon removed from the admin bar.
		$this->assertStringContainsString( "add_action( 'admin_bar_menu', array( \$this, 'remove_wp_logo' ), PHP_INT_MAX )", $widgets );
		$this->assertStringContainsString( "remove_node( 'wp-logo' )", $widgets );
	}
}
