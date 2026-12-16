<?php
/**
 * Unit tests for the mu-plugin grouped store admin menu
 * (mu-plugins/shopeyai-store-admin-menu.php) — pure logic,
 * WordPress functions stubbed before including the file.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class StoreAdminMenuMuPluginTest extends TestCase {

	public static function setUpBeforeClass(): void {
		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', '/tmp/' );
		}
		if ( ! function_exists( 'add_action' ) ) {
			// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- stub.
			function add_action( ...$args ) {}
		}
		if ( ! function_exists( 'add_filter' ) ) {
			// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- stub.
			function add_filter( ...$args ) {}
		}
		require_once dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-store-admin-menu.php';
	}

	public function test_exact_grouped_menu_order() {
		$this->assertSame(
			array(
				'index.php',
				'esm-group-shop',
				'admin.php?page=wc-orders',
				'edit.php?post_type=product',
				'admin.php?page=esm-store-customers',
				'esm-crm-leads',
				'esm-store-analytics',
				'esm-store-marketing',
				'edit.php?post_type=shop_coupon',
				'admin.php?page=wc-settings',
				'esm-group-website',
				'themes.php',
				'edit.php?post_type=page',
				'edit.php',
				'upload.php',
				'edit-comments.php',
				'esm-group-admin',
				'users.php',
				'esm-subscription',
				'esm-billing-invoices',
				'options-general.php',
				'tools.php',
				'esm-help-support',
				'esm-view-site',
			),
			shopeyai_store_menu_order_slugs()
		);
	}

	public function test_shop_settings_is_woocommerce_settings() {
		$slugs = shopeyai_store_menu_order_slugs();
		$shop  = array_search( 'esm-group-shop', $slugs, true );
		$web   = array_search( 'esm-group-website', $slugs, true );
		$wc    = array_search( 'admin.php?page=wc-settings', $slugs, true );
		$this->assertNotFalse( $wc );
		$this->assertGreaterThan( $shop, $wc );
		$this->assertLessThan( $web, $wc );
	}

	public function test_logo_palette() {
		$palette = shopeyai_admin_palette();
		$this->assertSame( '#09285d', $palette['navy'] );
		$this->assertSame( '#0866f5', $palette['blue'] );
		$this->assertSame( '#ef233c', $palette['red'] );
	}

	public function test_headings_visible_and_click_opens_submenu() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-store-admin-menu.php' );
		// Group headings show on desktop, folded and mobile.
		$this->assertStringContainsString( 'li.esm-menu-group{display:block!important}', $src );
		$this->assertStringNotContainsString( 'li.esm-menu-group{display:none}', $src );
		// Clicking a menu item opens its submenu flyout on the right.
		$this->assertStringContainsString( 'esm-submenu-open', $src );
		$this->assertStringContainsString( 'aria-expanded', $src );
		// Promoted screens get working submenus.
		$this->assertStringContainsString( 'admin.php?page=wc-orders&action=new', $src );
		$this->assertStringContainsString( 'admin.php?page=wc-settings&tab=checkout', $src );
		$this->assertStringContainsString( 'post-new.php?post_type=shop_coupon', $src );
		// WooCommerce Settings renamed Shop Settings.
		$this->assertStringContainsString( "'Shop Settings'", $src );
		// Appearance stays in its original Website Management group.
		$slugs = shopeyai_store_menu_order_slugs();
		$this->assertSame( array_search( 'esm-group-website', $slugs, true ) + 1, array_search( 'themes.php', $slugs, true ) );
		// Submenu is a clear right-side flyout, never inline/overlapping.
		$this->assertStringContainsString( 'li.esm-submenu-open>.wp-submenu,#adminmenu li.opensub>.wp-submenu{position:absolute!important;left:100%!important', $src );
		$this->assertStringNotContainsString( 'li.esm-submenu-open>.wp-submenu{position:static', $src );
	}

	public function test_shop_status_widget_rename() {
		$boxes = array(
			'normal' => array(
				'core' => array(
					'woocommerce_dashboard_status' => array( 'title' => 'WooCommerce Status' ),
					'dashboard_activity'           => array( 'title' => 'Activity' ),
				),
			),
		);
		$out = shopeyai_rename_shop_status_widget( $boxes );
		$this->assertSame( 'Shop Status', $out['normal']['core']['woocommerce_dashboard_status']['title'] );
		$this->assertSame( 'Activity', $out['normal']['core']['dashboard_activity']['title'] );
	}

	public function test_shop_label_anywhere() {
		$this->assertSame( 'Shop Status', shopeyai_shop_label( 'WooCommerce Status' ) );
		$this->assertSame( 'Shop settings', shopeyai_shop_label( 'WooCommerce settings' ) );
		$this->assertSame( 'Shop', shopeyai_shop_label( 'WooCommerce' ) );
		$this->assertSame( 'WooCommerce.com', shopeyai_shop_label( 'WooCommerce.com' ) );
		$this->assertSame( 'Orders', shopeyai_shop_label( 'Orders' ) );
	}

	public function test_owner_woo_caps_cover_broken_links() {
		$caps = shopeyai_owner_woo_caps();
		// Orders / Customers / Shop Settings / Help gates.
		$this->assertContains( 'edit_shop_orders', $caps );
		$this->assertContains( 'manage_woocommerce', $caps );
		$this->assertContains( 'view_woocommerce_reports', $caps );
		$this->assertNotContains( 'manage_network', $caps );
		$this->assertNotContains( 'install_plugins', $caps );
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-store-admin-menu.php' );
		$this->assertStringContainsString( "'user_has_cap', 'shopeyai_owner_woo_caps_filter', 10, 4", $src );
		// Promoted pages use real admin URL slugs, never
		// extensionless /wp-admin/wc-orders (owner 404 root fix).
		$this->assertStringContainsString( "'admin.php?page=wc-orders'", $src );
		$this->assertStringContainsString( "'admin.php?page=esm-store-customers'", $src );
		$this->assertStringContainsString( "'admin.php?page=wc-settings'", $src );
		$this->assertNotContains( 'wc-orders', shopeyai_store_menu_order_slugs() );
		$this->assertNotContains( 'wc-settings', shopeyai_store_menu_order_slugs() );
	}

	public function test_view_site_opens_new_window() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-store-admin-menu.php' );
		$this->assertStringContainsString( 'page=esm-view-site', $src );
		$this->assertStringContainsString( 'a.setAttribute("target","_blank")', $src );
		$this->assertStringContainsString( 'noopener noreferrer', $src );
	}

	public function test_advanced_section_links_removed_for_owner() {
		// WooCommerce.com / Blueprint / Features hidden;
		// Page setup / REST API keys / Webhooks stay.
		$hidden = shopeyai_hidden_advanced_sections();
		$this->assertSame( array( 'woocommerce_com', 'blueprint', 'features' ), $hidden );
		$this->assertNotContains( '', $hidden );
		$this->assertNotContains( 'keys', $hidden );
		$this->assertNotContains( 'webhooks', $hidden );
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-store-admin-menu.php' );
		$this->assertStringContainsString( "'woocommerce_get_sections_advanced', 'shopeyai_remove_advanced_section_links'", $src );
		// Owner-only: gated on the store-owner check, and a
		// direct hidden-section URL bounces to Page setup.
		$this->assertStringContainsString( 'shopeyai_store_menu_applies()', $src );
		$this->assertStringContainsString( "'admin_init', 'shopeyai_block_hidden_advanced_sections', 1", $src );
		$this->assertStringContainsString( 'admin.php?page=wc-settings&tab=advanced', $src );
	}

	public function test_admin_help_icon_removed() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-store-admin-menu.php' );
		$this->assertStringContainsString( 'remove_help_tabs', $src );
		$this->assertStringContainsString( "'contextual_help', '__return_empty_string'", $src );
		$this->assertStringContainsString( '#contextual-help-link-wrap{display:none!important}', $src );
		// Help & Support menu item itself stays.
		$this->assertContains( 'esm-help-support', shopeyai_store_menu_order_slugs() );
	}
}
