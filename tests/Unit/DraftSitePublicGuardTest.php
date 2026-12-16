<?php
/**
 * Draft site hidden from public (v1.20.145): default/live
 * stores stay public; only Draft (preview/soft-deleted) and
 * other non-live sites are hidden without owner/staff or
 * Network Admin login.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use PHPUnit\Framework\TestCase;

class DraftSitePublicGuardTest extends TestCase {

	public function test_default_store_is_public() {
		// Default/live stores are public — never made Draft.
		$this->assertTrue( WebsiteProvisioningService::store_is_public( 'published' ) );
		$this->assertTrue( WebsiteProvisioningService::store_is_public( 'active' ) );
		$this->assertTrue( WebsiteProvisioningService::store_is_public( 'trial' ) );
		$this->assertTrue( WebsiteProvisioningService::store_is_public( '' ) );
		$this->assertTrue( WebsiteProvisioningService::store_is_public( 'published', array(), 'published', '' ) );
	}

	public function test_draft_site_is_not_public() {
		$this->assertFalse( WebsiteProvisioningService::store_is_public( 'preview' ) );
		$this->assertFalse( WebsiteProvisioningService::store_is_public( 'draft' ) );
		// Soft-deleted (moved to Draft) even if a stale live
		// status is still on the row/site.
		$this->assertFalse( WebsiteProvisioningService::store_is_public(
			'published',
			array( 'soft_deleted_at' => '2026-12-15 21:06:00' )
		) );
		$this->assertFalse( WebsiteProvisioningService::store_is_public( 'published', array(), 'preview', '' ) );
		$this->assertFalse( WebsiteProvisioningService::store_is_public( 'published', array(), '', '2026-12-15 21:06:00' ) );
		// Other non-live states stay hidden too.
		foreach ( array( 'provisioning', 'suspended', 'archived', 'failed', 'deleted' ) as $status ) {
			$this->assertFalse( WebsiteProvisioningService::store_is_public( $status ), $status );
		}
	}

	public function test_guard_wiring() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/WebsiteProvisioningService.php' );
		// HTML storefront + REST + AJAX + XML-RPC all gated.
		$this->assertStringContainsString( "add_action( 'template_redirect', array( \$this, 'guard_preview_storefront' ), 1 )", $src );
		$this->assertStringContainsString( "add_filter( 'rest_pre_dispatch', array( \$this, 'block_non_public_rest' ), 1, 3 )", $src );
		$this->assertStringContainsString( "add_action( 'admin_init', array( \$this, 'guard_non_public_ajax' ), 1 )", $src );
		$this->assertStringContainsString( "add_filter( 'xmlrpc_enabled', array( \$this, 'filter_xmlrpc_enabled' ) )", $src );
		// Owner login and Network Admin login can view Draft.
		$this->assertStringContainsString( 'is_super_admin()', $src );
		$this->assertStringContainsString( '(int) $store->owner_id === $user_id', $src );
		$this->assertStringContainsString( "current_user_can( 'edit_posts' )", $src );
		// Draft pages never page-cached; transitions purge cache
		// so a cached live page cannot keep showing a Draft site.
		$this->assertStringContainsString( 'DONOTCACHEPAGE', $src );
		$this->assertStringContainsString( 'function purge_blog_page_cache', $src );
		$this->assertStringContainsString( "do_action( 'litespeed_purge_all' )", $src );
	}
}
