<?php
/**
 * Soft delete to Draft + restore (v1.20.99): delete never
 * removes backend site/data; restore returns previous status.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use PHPUnit\Framework\TestCase;

class SoftDeleteStoreTest extends TestCase {

	public function test_soft_delete_metadata_keeps_previous_status() {
		$meta = WebsiteProvisioningService::soft_delete_metadata(
			array( 'answers' => array( 'business_name' => 'Arriba' ) ),
			'published',
			7,
			'2026-12-15 12:23:00'
		);
		$this->assertSame( 'published', $meta['status_before_soft_delete'] );
		$this->assertSame( '2026-12-15 12:23:00', $meta['soft_deleted_at'] );
		$this->assertSame( 7, $meta['soft_deleted_by'] );
		$this->assertSame( 'Arriba', $meta['answers']['business_name'] );
		// Re-delete while already Draft keeps original live status.
		$again = WebsiteProvisioningService::soft_delete_metadata( $meta, 'preview', 7, '2026-12-16 00:00:00' );
		$this->assertSame( 'published', $again['status_before_soft_delete'] );
	}

	public function test_restore_status() {
		$this->assertSame(
			'published',
			WebsiteProvisioningService::restore_status_from_metadata( array( 'status_before_soft_delete' => 'published' ) )
		);
		$this->assertSame(
			'preview',
			WebsiteProvisioningService::restore_status_from_metadata( array( 'status_before_soft_delete' => 'preview' ) )
		);
		$this->assertSame(
			'published',
			WebsiteProvisioningService::restore_status_from_metadata( array(), '2026-12-01 00:00:00' )
		);
		$this->assertSame(
			'preview',
			WebsiteProvisioningService::restore_status_from_metadata( array( 'status_before_soft_delete' => 'suspended' ) )
		);
	}

	public function test_admin_network_delete_hidden_from_owner() {
		// Owner's own soft delete stays visible (Draft + Restore).
		$own = WebsiteProvisioningService::soft_delete_metadata( array(), 'published', 7, '2026-12-15 20:41:00', 'owner' );
		$this->assertSame( 'owner', $own['soft_deleted_via'] );
		$this->assertFalse( WebsiteProvisioningService::store_hidden_from_owner( $own, 7, 'preview', true ) );
		// Admin/network soft delete is hidden, even when the
		// admin is also the owner.
		$admin = WebsiteProvisioningService::soft_delete_metadata( array(), 'published', 7, '2026-12-15 20:41:00', 'network_admin' );
		$this->assertSame( 'network_admin', $admin['soft_deleted_via'] );
		$this->assertTrue( WebsiteProvisioningService::store_hidden_from_owner( $admin, 7, 'preview', true ) );
		// Legacy rows: deleted by someone else = admin delete.
		$this->assertTrue( WebsiteProvisioningService::store_hidden_from_owner(
			array( 'soft_deleted_at' => '2026-12-15 20:41:00', 'soft_deleted_by' => 1 ), 7, 'preview', true
		) );
		$this->assertFalse( WebsiteProvisioningService::store_hidden_from_owner(
			array( 'soft_deleted_at' => '2026-12-15 20:41:00', 'soft_deleted_by' => 7 ), 7, 'preview', true
		) );
		// Permanent Network Admin delete: marked, status, or blog gone.
		$this->assertTrue( WebsiteProvisioningService::store_hidden_from_owner(
			array( 'network_deleted_at' => '2026-12-15 20:41:00' ), 7, 'deleted', false
		) );
		$this->assertTrue( WebsiteProvisioningService::store_hidden_from_owner( array(), 7, 'published', false ) );
		$this->assertTrue( WebsiteProvisioningService::store_hidden_from_owner( array(), 7, 'deleted', true ) );
		// Live website is never hidden.
		$this->assertFalse( WebsiteProvisioningService::store_hidden_from_owner( array(), 7, 'published', true ) );
	}

	public function test_delete_never_drops_backend() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/WebsiteProvisioningService.php' );
		$this->assertStringNotContainsString( 'wpmu_delete_blog', $src );
		$this->assertStringContainsString( 'function soft_delete_store', $src );
		$this->assertStringContainsString( 'function restore_store', $src );
		$this->assertStringContainsString( "add_action( 'wp_delete_site', array( \$this, 'mark_network_deleted_store' ) )", $src );
		$dash = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Dashboard/OwnerDashboardShortcode.php' );
		$this->assertStringContainsString( 'hidden_from_owner', $dash );
		$page = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/SoftDeleteSitePage.php' );
		$this->assertStringContainsString( 'ms-delete-site.php', $page );
		$this->assertStringContainsString( 'Restore Live', $page );
	}
}
