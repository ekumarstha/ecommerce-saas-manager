<?php
/**
 * Unit tests for store Apps catalog settings.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Apps\StoreApps;
use PHPUnit\Framework\TestCase;

/**
 * StoreApps pure-logic tests.
 */
class StoreAppsTest extends TestCase {

	public function test_catalog_has_named_apps() {
		$catalog = StoreApps::catalog();
		foreach ( array( 'google-merchant', 'quickbooks', 'product-customizer', 'product-import', 'shop-inline-editor', 'newsletter' ) as $key ) {
			$this->assertArrayHasKey( $key, $catalog );
			$this->assertNotSame( '', $catalog[ $key ]['name'] );
			$this->assertNotSame( '', $catalog[ $key ]['open'] );
		}
	}

	public function test_defaults_allowed_and_free() {
		$settings = StoreApps::sanitize_settings( array() );
		foreach ( $settings as $row ) {
			$this->assertSame( 1, $row['allowed'] );
			$this->assertSame( 0.0, $row['price'] );
		}
	}

	public function test_admin_can_hide_and_price() {
		$settings = StoreApps::sanitize_settings(
			array(
				'quickbooks'      => array( 'price' => '9.999' ),
				'google-merchant' => array( 'allowed' => 1, 'price' => 4.5 ),
			)
		);
		// Posted without the allowed checkbox = hidden.
		$this->assertSame( 0, $settings['quickbooks']['allowed'] );
		$this->assertSame( 10.0, $settings['quickbooks']['price'] );
		$this->assertSame( 1, $settings['google-merchant']['allowed'] );
		$this->assertSame( 4.5, $settings['google-merchant']['price'] );
		// Untouched apps keep the allowed + free default.
		$this->assertSame( 1, $settings['newsletter']['allowed'] );
	}

	public function test_search_filters_by_name_description_and_words() {
		$catalog = StoreApps::catalog();
		$this->assertSame( $catalog, StoreApps::filter_apps( $catalog, '' ) );
		$this->assertArrayHasKey( 'quickbooks', StoreApps::filter_apps( $catalog, 'QuickBooks' ) );
		$this->assertArrayHasKey( 'google-merchant', StoreApps::filter_apps( $catalog, 'google shopping' ) );
		$this->assertArrayHasKey( 'product-import', StoreApps::filter_apps( $catalog, 'csv sku' ) );
		$this->assertSame( array(), StoreApps::filter_apps( $catalog, 'no-such-app' ) );
	}

	public function test_pagination_pages_and_clamps() {
		$apps = array();
		for ( $i = 1; $i <= 20; $i++ ) {
			$apps[ 'app-' . $i ] = array( 'name' => 'App ' . $i );
		}
		$page1 = StoreApps::paginate_apps( $apps, 1 );
		$this->assertSame( 9, count( $page1['items'] ) );
		$this->assertSame( 20, $page1['total'] );
		$this->assertSame( 3, $page1['total_pages'] );
		$this->assertSame( 1, $page1['from'] );
		$this->assertSame( 9, $page1['to'] );
		$page3 = StoreApps::paginate_apps( $apps, 99 );
		$this->assertSame( 3, $page3['page'] );
		$this->assertSame( 2, count( $page3['items'] ) );
		$this->assertSame( 19, $page3['from'] );
		$this->assertSame( 20, $page3['to'] );
		$empty = StoreApps::paginate_apps( array(), 5 );
		$this->assertSame( 1, $empty['page'] );
		$this->assertSame( 0, $empty['from'] );
		$this->assertSame( 0, $empty['to'] );
	}

	public function test_every_app_has_detail_features() {
		foreach ( StoreApps::catalog() as $app ) {
			$this->assertNotEmpty( $app['features'] );
		}
	}

	public function test_price_label_and_subscription() {
		$this->assertSame( 'Free', StoreApps::price_label( 0 ) );
		$this->assertSame( '$9.99/month', StoreApps::price_label( 9.99 ) );
		$this->assertTrue( StoreApps::is_subscribed( array( 'subscribed' => 1, 'expires' => 2000 ), 1000 ) );
		$this->assertFalse( StoreApps::is_subscribed( array( 'subscribed' => 1, 'expires' => 500 ), 1000 ) );
		$this->assertFalse( StoreApps::is_subscribed( array(), 1000 ) );
	}
}
