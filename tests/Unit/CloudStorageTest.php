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

	public function test_parse_account_id_accepts_pasted_endpoint() {
		$account = '0123456789abcdef0123456789abcdef';
		$this->assertSame( $account, CloudStorage::parse_account_id( $account )['account_id'] );
		$this->assertSame( $account, CloudStorage::parse_account_id( 'https://' . $account . '.r2.cloudflarestorage.com' )['account_id'] );
		$this->assertSame( $account, CloudStorage::parse_account_id( 'https://shopeyai-images.' . $account . '.r2.cloudflarestorage.com/' )['account_id'] );
		$eu = CloudStorage::parse_account_id( 'https://' . $account . '.eu.r2.cloudflarestorage.com' );
		$this->assertSame( $account, $eu['account_id'] );
		$this->assertSame( 'eu', $eu['jurisdiction'] );
		$this->assertSame( $account, CloudStorage::parse_account_id( 'https://dash.cloudflare.com/' . $account . '/r2/overview' )['account_id'] );
		$this->assertSame( $account . '.eu.r2.cloudflarestorage.com', CloudStorage::endpoint_host( $account, 'eu' ) );
		$this->assertSame( $account . '.r2.cloudflarestorage.com', CloudStorage::endpoint_host( $account, '' ) );
	}

	public function test_normalize_bucket_accepts_pasted_url() {
		$account = '0123456789abcdef0123456789abcdef';
		$this->assertSame( 'shopeyai-images', CloudStorage::normalize_bucket( 'shopeyai-images' ) );
		$this->assertSame( 'shopeyai-images', CloudStorage::normalize_bucket( 'https://' . $account . '.r2.cloudflarestorage.com/shopeyai-images' ) );
		$this->assertSame( 'shopeyai-images', CloudStorage::normalize_bucket( 'https://shopeyai-images.' . $account . '.r2.cloudflarestorage.com/' ) );
	}

	public function test_normalize_credentials_repairs_paste_mistakes() {
		$access = str_repeat( 'a', 32 );
		$secret = str_repeat( 'b', 64 );
		$pair   = CloudStorage::normalize_credentials( $access, $secret );
		$this->assertSame( $access, $pair['access_key_id'] );
		$this->assertSame( $secret, $pair['secret'] );
		// Swapped fields.
		$pair = CloudStorage::normalize_credentials( $secret, $access );
		$this->assertSame( $access, $pair['access_key_id'] );
		$this->assertSame( $secret, $pair['secret'] );
		// Raw token value pasted as secret -> SHA-256 hash.
		$pair = CloudStorage::normalize_credentials( ' ' . $access . ' ', 'cfat_example-token-value' );
		$this->assertSame( $access, $pair['access_key_id'] );
		$this->assertSame( hash( 'sha256', 'cfat_example-token-value' ), $pair['secret'] );
	}

	public function test_parse_r2_error_surfaces_code() {
		$body  = '<?xml version="1.0" encoding="UTF-8"?><Error><Code>AccessDenied</Code><Message>Access Denied</Message></Error>';
		$error = CloudStorage::parse_r2_error( $body );
		$this->assertSame( 'AccessDenied', $error['code'] );
		$this->assertSame( 'Access Denied', $error['message'] );
		$this->assertStringContainsString( 'Object Read & Write', CloudStorage::r2_error_hint( 'AccessDenied' ) );
		$this->assertStringContainsString( 'Secret Access Key', CloudStorage::r2_error_hint( 'SignatureDoesNotMatch' ) );
	}

	public function test_auto_upload_hooks_present() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Cloud/CloudStorage.php' );
		$this->assertStringContainsString( 'wp_generate_attachment_metadata', $src );
		$this->assertStringContainsString( 'wp_get_attachment_url', $src );
		$this->assertStringContainsString( 'r2.cloudflarestorage.com', $src );
		$this->assertStringContainsString( 'AWS4-HMAC-SHA256', $src );
		// v1.20.115: test works before Enable/CDN, Cache-Control
		// is signed, R2 error code is surfaced to the admin.
		$this->assertStringContainsString( 'is_configured()', $src );
		$this->assertStringContainsString( "'cache-control'", $src );
		$this->assertStringContainsString( 'parse_r2_error', $src );
		// v1.20.116: WAF-safe notice redirect — never generate
		// the old esm_cloud=test-error URL (LiteSpeed 403).
		$this->assertStringContainsString( "add_query_arg( 'esm_r2', 'failed'", $src );
		$this->assertStringContainsString( "add_query_arg( 'esm_r2', 'ok'", $src );
		$this->assertStringNotContainsString( "add_query_arg( 'esm_cloud'", $src );
		// v1.20.117: exact test error persists and renders in a
		// prominent non-dismissible box above Test Connection.
		$this->assertStringContainsString( "const TEST_RESULT = 'esm_cloud_last_test_result'", $src );
		$this->assertStringContainsString( 'record_test_result', $src );
		$this->assertStringContainsString( 'render_last_test_result', $src );
		$this->assertStringContainsString( 'esm-r2-test-result', $src );
		$this->assertStringContainsString( 'R2 connection test failed — error:', $src );
	}

	public function test_backfill_complete_and_percent() {
		$sizes = array(
			'thumbnail' => array( 'file' => 'a-150x150.jpg' ),
			'medium'    => array( 'file' => 'a-300x200.jpg' ),
		);
		$this->assertFalse( CloudStorage::backfill_is_complete( false, array(), $sizes ) );
		$this->assertTrue( CloudStorage::backfill_is_complete( true, array(), array() ) );
		$this->assertFalse( CloudStorage::backfill_is_complete( true, array( 'thumbnail' => 'k1' ), $sizes ) );
		$this->assertTrue(
			CloudStorage::backfill_is_complete(
				true,
				array(
					'thumbnail' => 'k1',
					'medium'    => 'k2',
				),
				$sizes
			)
		);
		$this->assertSame( 0, CloudStorage::backfill_percent( 0, 10 ) );
		$this->assertSame( 50, CloudStorage::backfill_percent( 5, 10 ) );
		$this->assertSame( 100, CloudStorage::backfill_percent( 12, 10 ) );
		$this->assertSame( 100, CloudStorage::backfill_percent( 0, 0 ) );
	}

	public function test_backfill_wiring_present() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Cloud/CloudStorage.php' );
		// v1.20.118: existing-images backfill — cron batches
		// across all sites, skip already-on-CDN, progress UI.
		$this->assertStringContainsString( "const BACKFILL_HOOK = 'esm_cloud_backfill_batch'", $src );
		$this->assertStringContainsString( 'run_backfill_batch', $src );
		$this->assertStringContainsString( 'start_backfill', $src );
		$this->assertStringContainsString( 'stop_backfill', $src );
		$this->assertStringContainsString( 'switch_to_blog', $src );
		$this->assertStringContainsString( 'upload_attachment_files', $src );
		$this->assertStringContainsString( 'esm-r2-backfill', $src );
		$this->assertStringContainsString( 'Start backfill — copy all existing images to CDN', $src );
		// WAF-safe redirect values only.
		$this->assertStringContainsString( "add_query_arg( 'esm_r2', 'backfill'", $src );
		$this->assertStringNotContainsString( "add_query_arg( 'esm_cloud'", $src );
	}

	public function test_site_prefix_and_list_parser() {
		$this->assertSame( 'images/sites/23/', CloudStorage::site_prefix( 23, 'images' ) );
		$this->assertSame( 'sites/23/', CloudStorage::site_prefix( 23, '' ) );
		$body   = '<ListBucketResult><IsTruncated>true</IsTruncated><Contents><Key>images/sites/23/a&amp;b.jpg</Key></Contents><Contents><Key>images/sites/23/2026/12/c.jpg</Key></Contents></ListBucketResult>';
		$listed = CloudStorage::parse_list_objects( $body );
		$this->assertSame( array( 'images/sites/23/a&b.jpg', 'images/sites/23/2026/12/c.jpg' ), $listed['keys'] );
		$this->assertTrue( $listed['truncated'] );
	}

	public function test_permanent_site_delete_queues_cloud_cleanup() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Cloud/CloudStorage.php' );
		// v1.20.119: Network Admin permanent delete auto-deletes
		// only that site's R2 prefix, in background batches.
		$this->assertStringContainsString( "add_action( 'wp_delete_site', array( \$this, 'queue_site_cloud_cleanup' ) )", $src );
		$this->assertStringContainsString( "const CLEANUP_HOOK  = 'esm_cloud_site_cleanup_batch'", $src );
		$this->assertStringContainsString( 'run_site_cleanup_batch', $src );
		$this->assertStringContainsString( "'list-type' => '2'", $src );
		$this->assertStringContainsString( '0 === strpos( $key, $prefix )', $src );
		$this->assertStringContainsString( 'esm-r2-cleanup', $src );
		$this->assertStringContainsString( 'never purge a live site', $src );
		// Soft-delete to Draft must keep cloud images for restore.
		$soft = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/SoftDeleteSitePage.php' );
		$this->assertStringNotContainsString( 'queue_site_cloud_cleanup', $soft );
		$this->assertStringContainsString( 'cloud images) are kept', $soft );
	}
}
