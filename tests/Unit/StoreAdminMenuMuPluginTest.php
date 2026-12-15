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
				'wc-orders',
				'edit.php?post_type=product',
				'esm-store-customers',
				'esm-store-analytics',
				'esm-store-marketing',
				'edit.php?post_type=shop_coupon',
				'wc-settings',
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
		$wc    = array_search( 'wc-settings', $slugs, true );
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
}
