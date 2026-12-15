<?php
/**
 * Unit tests for StoreOwnerPermissions::owner_capabilities() —
 * pure logic, no WordPress. Regression: Google Merchant worked
 * for the super admin (capability bypass) but "not allowed" for
 * the store owner, whose store roles/user were missing
 * manage_woocommerce etc. (v1.20.56 root fix).
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Dashboard\StoreOwnerPermissions;
use PHPUnit\Framework\TestCase;

class StoreOwnerPermissionsTest extends TestCase {

	public function test_includes_google_and_woo_gate_caps() {
		$caps = StoreOwnerPermissions::owner_capabilities();
		// Google for WooCommerce setup/REST gate + Woo settings.
		$this->assertContains( 'manage_woocommerce', $caps );
		$this->assertContains( 'manage_options', $caps );
		$this->assertContains( 'view_woocommerce_reports', $caps );
	}

	public function test_includes_orders_products_coupons_terms() {
		$caps = StoreOwnerPermissions::owner_capabilities();
		foreach ( array( 'edit_shop_orders', 'edit_products', 'publish_products', 'edit_shop_coupons', 'manage_product_terms' ) as $cap ) {
			$this->assertContains( $cap, $caps );
		}
	}

	public function test_no_network_caps_granted_to_owners() {
		$caps = StoreOwnerPermissions::owner_capabilities();
		foreach ( array( 'manage_network', 'manage_network_plugins', 'install_plugins', 'activate_plugins', 'update_core', 'manage_sites' ) as $cap ) {
			$this->assertNotContains( $cap, $caps );
		}
	}

	public function test_core_caps_restore_full_admin_menu() {
		$caps = StoreOwnerPermissions::core_capabilities();
		foreach ( array( 'edit_posts', 'edit_pages', 'upload_files', 'switch_themes', 'list_users', 'manage_options', 'moderate_comments' ) as $cap ) {
			$this->assertContains( $cap, $caps );
		}
		foreach ( array( 'manage_network', 'install_plugins', 'activate_plugins', 'update_core', 'edit_files', 'unfiltered_html' ) as $cap ) {
			$this->assertNotContains( $cap, $caps );
		}
	}

	public function test_caps_are_unique_strings() {
		$caps = StoreOwnerPermissions::owner_capabilities();
		$this->assertSame( $caps, array_values( array_unique( $caps ) ) );
		foreach ( $caps as $cap ) {
			$this->assertIsString( $cap );
			$this->assertNotSame( '', $cap );
		}
	}

	public function test_repair_version_bumped_for_owner_links() {
		$this->assertSame( '1.20.98', StoreOwnerPermissions::REPAIR_VERSION );
	}
}
