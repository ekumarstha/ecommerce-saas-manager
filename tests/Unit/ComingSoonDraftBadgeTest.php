<?php
/**
 * One top-bar status button (v1.20.153): Draft click
 * publishes Live, Live click moves to Draft. Always shows,
 * never gated on Woo badge options (v1.20.152 fix).
 */
use PHPUnit\Framework\TestCase;

class ComingSoonDraftBadgeTest extends TestCase {
	private function src( $file ) {
		return file_get_contents( dirname( __DIR__, 2 ) . '/' . $file );
	}

	public function test_top_bar_draft_live_badge() {
		$widgets = $this->src( 'modules/Dashboard/StoreDashboardWidgets.php' );
		$this->assertStringContainsString( "add_action( 'admin_bar_menu', array( \$this, 'add_site_status_badge' ), 32 )", $widgets );
		$this->assertStringContainsString( "remove_node( 'woocommerce-site-visibility-badge' )", $widgets );
		$this->assertStringContainsString( "'id'     => 'esm-site-status'", $widgets );
		$this->assertStringContainsString( "$key   = $draft ? 'draft' : 'live';", $widgets );
		$this->assertStringContainsString( "$to    = $draft ? 'live' : 'draft';", $widgets );
		$this->assertStringNotContainsString( "array( 'draft', 'live' )", $widgets );
		$this->assertStringContainsString( 'admin_post_esm_site_visibility', $widgets );
		$this->assertStringContainsString( "__( 'Draft', 'ecommerce-saas-manager' )", $widgets );
		$this->assertStringContainsString( "__( 'Live', 'ecommerce-saas-manager' )", $widgets );
		$this->assertStringContainsString( "'yes' === get_option( 'woocommerce_coming_soon', 'no' )", $widgets );
		// Always visible: no Woo badge toggle/feature gate, and a
		// late pass re-adds the button if anything removed it.
		$this->assertStringNotContainsString( 'tab=site-visibility', $widgets );
		$this->assertStringNotContainsString( 'woocommerce_site_visibility_badge', $widgets );
		$this->assertStringNotContainsString( 'woocommerce_feature_site_visibility_badge_enabled', $widgets );
		$this->assertStringContainsString( "add_action( 'admin_bar_menu', array( \$this, 'ensure_site_status_badge' ), PHP_INT_MAX )", $widgets );
		$this->assertStringContainsString( "get_node( 'esm-site-status' )", $widgets );
		$this->assertStringContainsString( '.esm-site-status-btn{display:block!important', $widgets );
	}

	public function test_visibility_sync_both_ways() {
		$service = $this->src( 'modules/Provisioning/WebsiteProvisioningService.php' );
		$this->assertStringContainsString( "add_action( 'update_option_woocommerce_coming_soon'", $service );
		$this->assertStringContainsString( "add_action( 'admin_init', array( \$this, 'reconcile_coming_soon_draft' ), 5 )", $service );
		$this->assertStringContainsString( "\$status = \$draft ? 'preview' : 'published';", $service );
		$this->assertStringContainsString( "update_blog_option( (int) \$blog_id, 'woocommerce_coming_soon', \$draft ? 'yes' : 'no' )", $service );
		$this->assertStringContainsString( "\$this->sync_visibility_options( (int) \$store->blog_id, 'published' )", $service );
		$this->assertStringContainsString( "\$this->sync_visibility_options_current( 'preview' )", $service );
	}
}
