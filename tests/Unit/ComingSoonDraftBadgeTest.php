<?php
/**
 * One top-bar status button: Draft or Live, always shows,
 * never gated on Woo badge options (v1.20.152 fix).
 * Manual only (v1.20.158, user directive 2026-12-15
 * "dont switch auto live to draft"): clicking opens Shop
 * Settings > Site visibility; status changes only when
 * the owner chooses Live / Coming soon there and saves.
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
		$this->assertStringContainsString( '$key   = $draft ? \'draft\' : \'live\';', $widgets );
		// No auto toggle: button opens Site visibility page.
		$this->assertStringContainsString( "admin_url( 'admin.php?page=wc-settings&tab=site-visibility' )", $widgets );
		$this->assertStringNotContainsString( 'admin-post.php?action=esm_site_visibility', $widgets );
		$this->assertStringNotContainsString( "update_option( 'woocommerce_coming_soon'", $widgets );
		$this->assertStringNotContainsString( "array( 'draft', 'live' )", $widgets );
		$this->assertStringContainsString( 'admin_post_esm_site_visibility', $widgets );
		$this->assertStringContainsString( "__( 'Draft', 'ecommerce-saas-manager' )", $widgets );
		$this->assertStringContainsString( "__( 'Live', 'ecommerce-saas-manager' )", $widgets );
		$this->assertStringContainsString( "'yes' === \$option( 'woocommerce_coming_soon', 'no' )", $widgets );
		// Always visible: no Woo badge toggle/feature gate, and a
		// late pass re-adds the button if anything removed it.
		$this->assertStringNotContainsString( 'woocommerce_site_visibility_badge', $widgets );
		$this->assertStringNotContainsString( 'woocommerce_feature_site_visibility_badge_enabled', $widgets );
		$this->assertStringContainsString( "add_action( 'admin_bar_menu', array( \$this, 'ensure_site_status_badge' ), PHP_INT_MAX )", $widgets );
		$this->assertStringContainsString( "get_node( 'esm-site-status' )", $widgets );
		$this->assertStringContainsString( '.esm-site-status-btn{display:block!important', $widgets );
	}

	public function test_visibility_sync_both_ways() {
		$service = $this->src( 'modules/Provisioning/WebsiteProvisioningService.php' );
		$this->assertStringContainsString( "add_action( 'update_option_woocommerce_coming_soon'", $service );
		// No auto Live -> Draft reconcile on admin load; only
		// the owner's manual Site visibility save syncs status.
		$this->assertStringNotContainsString( 'reconcile_coming_soon_draft', $service );
		$this->assertStringContainsString( "add_action( 'woocommerce_settings_saved', array( \$this, 'sync_status_from_visibility_save' ) )", $service );
		$this->assertStringContainsString( "'site-visibility' !== \$tab", $service );
		$this->assertStringContainsString( "\$status = \$draft ? 'preview' : 'published';", $service );
		$this->assertStringContainsString( "update_blog_option( (int) \$blog_id, 'woocommerce_coming_soon', \$draft ? 'yes' : 'no' )", $service );
		$this->assertStringContainsString( "\$this->sync_visibility_options( (int) \$store->blog_id, 'published' )", $service );
		$this->assertStringContainsString( "\$this->sync_visibility_options_current( 'preview' )", $service );
	}
}
