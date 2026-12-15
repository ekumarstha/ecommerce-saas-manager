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

	public function test_delete_never_drops_backend() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/WebsiteProvisioningService.php' );
		$this->assertStringNotContainsString( 'wpmu_delete_blog', $src );
		$this->assertStringContainsString( 'function soft_delete_store', $src );
		$this->assertStringContainsString( 'function restore_store', $src );
		$page = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/SoftDeleteSitePage.php' );
		$this->assertStringContainsString( 'ms-delete-site.php', $page );
		$this->assertStringContainsString( 'Restore Live', $page );
	}
}
