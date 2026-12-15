<?php
/**
 * Unit tests for StoreDashboardWidgets::is_extensions_menu_item()
 * — pure logic, no WordPress. Regression: WooCommerce's visible
 * Extensions item is the Marketplace React route
 * (wc-admin&path=/extensions), not legacy wc-addons, so the old
 * wc-addons-only removal missed it live (v1.20.52 root fix).
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Dashboard\StoreDashboardWidgets;
use PHPUnit\Framework\TestCase;

class ExtensionsMenuTest extends TestCase {

	public function test_matches_legacy_wc_addons_slug() {
		$this->assertTrue( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Extensions', 'wc-addons' ) );
	}

	public function test_matches_marketplace_react_route() {
		$this->assertTrue( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Extensions', 'wc-admin&path=/extensions' ) );
		$this->assertTrue( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Extensions', 'wc-admin&path=%2Fextensions' ) );
		$this->assertTrue( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Extensions', 'wc-admin&tab=extensions&path=/extensions' ) );
	}

	public function test_matches_extensions_title_under_woocommerce_any_slug() {
		$this->assertTrue( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Extensions', 'some-future-route' ) );
		$this->assertTrue( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Extensions 3', 'some-future-route' ) );
	}

	public function test_keeps_other_woocommerce_items() {
		$this->assertFalse( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Orders', 'wc-orders' ) );
		$this->assertFalse( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Coupons', 'edit.php?post_type=shop_coupon' ) );
		$this->assertFalse( StoreDashboardWidgets::is_extensions_menu_item( 'woocommerce', 'Customers', 'wc-admin&path=/customers' ) );
	}

	public function test_keeps_extensions_title_outside_woocommerce() {
		$this->assertFalse( StoreDashboardWidgets::is_extensions_menu_item( 'plugins.php', 'Extensions', 'some-plugin-page' ) );
		$this->assertFalse( StoreDashboardWidgets::is_extensions_menu_item( '', 'Extensions', 'some-top-level' ) );
	}

	public function test_shop_status_widget_rename() {
		$boxes = array(
			'side' => array(
				'high' => array(
					'woocommerce_dashboard_status' => array( 'title' => 'WooCommerce Status' ),
				),
			),
		);
		$out = StoreDashboardWidgets::rename_status_widget( $boxes );
		$this->assertSame( 'Shop Status', $out['side']['high']['woocommerce_dashboard_status']['title'] );
		$this->assertSame( 'Shop Status', StoreDashboardWidgets::KEEP_WIDGET_TITLE );
	}

	public function test_shop_label_anywhere() {
		$this->assertSame( 'Shop Status', StoreDashboardWidgets::shop_label( 'WooCommerce Status' ) );
		$this->assertSame( 'Shop Settings', StoreDashboardWidgets::shop_label( 'WooCommerce Settings' ) );
		$this->assertSame( 'WooCommerce.com', StoreDashboardWidgets::shop_label( 'WooCommerce.com' ) );
	}
}
