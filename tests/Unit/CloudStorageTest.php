<?php
/**
 * Unit tests for Cloudflare R2 cloud image storage helpers.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Cloud\CloudStorage;
use PHPUnit\Framework\TestCase;

/**
 * CloudStorage pure-logic tests.
 */
class CloudStorageTest extends TestCase {

	public function test_object_key_scopes_by_site() {
		$this->assertSame(
			'images/sites/23/2026/12/logo.png',
			CloudStorage::object_key( 23, 'images', '2026/12/logo.png' )
		);
		$this->assertSame(
			'sites/1/a b.jpg',
			CloudStorage::object_key( 1, '', '/a b.jpg' )
		);
	}

	public function test_public_url_encodes_key() {
		$this->assertSame(
			'https://images.shopeyai.com/images/sites/1/a%20b.jpg',
			CloudStorage::public_url_for( 'https://images.shopeyai.com/', 'images/sites/1/a b.jpg' )
		);
	}

	public function test_normalize_public_url() {
		$this->assertSame( 'https://images.shopeyai.com', CloudStorage::normalize_public_url( 'images.shopeyai.com/' ) );
		$this->assertSame( '', CloudStorage::normalize_public_url( '' ) );
	}

	public function test_page_slug_and_menu_wiring() {
		$this->assertSame( 'saas-cloud-settings', CloudStorage::PAGE_SLUG );
		$menu = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/AdminMenu.php' );
		$this->assertStringContainsString( "'saas-cloud-settings'", $menu );
		// v1.20.103: Cloud R2 is a Settings tab, hidden from
		// the left menu; old page URL redirects to the tab.
		$this->assertStringContainsString( 'saas-settings&tab=cloud-r2', $menu );
		$pages = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/PlatformAdminPages.php' );
		$this->assertStringContainsString( "'cloud-r2'", $pages );
		$this->assertStringContainsString( "'google-merchant'", $pages );
		$this->assertStringContainsString( 'esm_settings_cloud_r2_tab', $pages );
		$this->assertStringContainsString( 'esm_settings_google_merchant_tab', $pages );
		$this->assertStringContainsString( "'quickbooks'", $pages );
		$this->assertStringContainsString( 'esm_settings_quickbooks_tab', $pages );
		$plugin = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/Plugin.php' );
		$this->assertStringContainsString( 'new CloudStorage', $plugin );
	}

	public function test_auto_upload_hooks_present() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Cloud/CloudStorage.php' );
		$this->assertStringContainsString( 'wp_generate_attachment_metadata', $src );
		$this->assertStringContainsString( 'wp_get_attachment_url', $src );
		$this->assertStringContainsString( 'r2.cloudflarestorage.com', $src );
		$this->assertStringContainsString( 'AWS4-HMAC-SHA256', $src );
	}
}
