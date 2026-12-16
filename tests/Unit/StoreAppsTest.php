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

	public function test_price_label_and_subscription() {
		$this->assertSame( 'Free', StoreApps::price_label( 0 ) );
		$this->assertSame( '$9.99/month', StoreApps::price_label( 9.99 ) );
		$this->assertTrue( StoreApps::is_subscribed( array( 'subscribed' => 1, 'expires' => 2000 ), 1000 ) );
		$this->assertFalse( StoreApps::is_subscribed( array( 'subscribed' => 1, 'expires' => 500 ), 1000 ) );
		$this->assertFalse( StoreApps::is_subscribed( array(), 1000 ) );
	}
}
