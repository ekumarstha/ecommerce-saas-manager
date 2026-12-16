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
		foreach ( array( 'google-merchant', 'quickbooks', 'product-customizer', 'product-import', 'shop-inline-editor', 'newsletter', 'contact-form', 'seo' ) as $key ) {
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

	public function test_activation_levels_and_deactivate_rules() {
		// Newsletter is now a separate network plugin app.
		$catalog = StoreApps::catalog();
		$this->assertSame( 'shopeyai-newsletter/shopeyai-newsletter.php', $catalog['newsletter']['plugin'] );
		// Contact Form is a separate network plugin app (CRM Leads).
		$this->assertSame( 'shopeyai-contact-form/shopeyai-contact-form.php', $catalog['contact-form']['plugin'] );
		$this->assertSame( 'admin.php?page=esm-crm-leads', $catalog['contact-form']['open'] );
		$this->assertSame( 'shopeyai-seo/shopeyai-seo.php', $catalog['seo']['plugin'] );
		$this->assertSame( 'admin.php?page=esm-seo', $catalog['seo']['open'] );
		$this->assertSame( 'builtin', StoreApps::activation_level_for( false, false, false, true ) );
		$this->assertTrue( StoreApps::can_deactivate_level( 'builtin' ) );
		// Network-activated: owner cannot deactivate.
		$this->assertSame( 'network', StoreApps::activation_level_for( true, true, false, true ) );
		$this->assertFalse( StoreApps::can_deactivate_level( 'network' ) );
		// Site-activated: owner can deactivate for their store.
		$this->assertSame( 'site', StoreApps::activation_level_for( true, false, true, true ) );
		$this->assertTrue( StoreApps::can_deactivate_level( 'site' ) );
		// Installed but inactive vs not installed.
		$this->assertSame( 'inactive', StoreApps::activation_level_for( true, false, false, true ) );
		$this->assertSame( 'missing', StoreApps::activation_level_for( true, false, false, false ) );
		$this->assertFalse( StoreApps::can_deactivate_level( 'inactive' ) );
		$this->assertFalse( StoreApps::can_deactivate_level( 'missing' ) );
	}

	public function test_owner_deactivated_flag() {
		$this->assertTrue( StoreApps::is_deactivated( array( 'deactivated' => 1 ) ) );
		$this->assertFalse( StoreApps::is_deactivated( array( 'deactivated' => 0 ) ) );
		$this->assertFalse( StoreApps::is_deactivated( array() ) );
		$this->assertFalse( StoreApps::is_deactivated( null ) );
	}

	public function test_network_apps_tab_has_search_and_pagination() {
		// Settings > Apps tab (v1.20.183): client-side search +
		// pagination like the plan pickers; every row stays in
		// the save form so off-page apps keep their settings.
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Apps/StoreApps.php' );
		$this->assertStringContainsString( 'data-esm-apps-settings', $source );
		$this->assertStringContainsString( 'data-esm-per-page="10"', $source );
		$this->assertStringContainsString( 'data-esm-apps-search', $source );
		$this->assertStringContainsString( 'data-esm-apps-row', $source );
		$this->assertStringContainsString( 'data-esm-apps-pagination', $source );
		$this->assertStringContainsString( 'data-esm-apps-empty', $source );
		// Search + page kept across save.
		$this->assertStringContainsString( 'esm_apps_return_q', $source );
		$this->assertStringContainsString( 'esm_apps_return_paged', $source );
		$js = file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/admin.js' );
		$this->assertStringContainsString( '[data-esm-apps-settings]', $js );
		$this->assertStringContainsString( '[data-esm-apps-row]', $js );
	}

	public function test_price_label_and_subscription() {
		$this->assertSame( 'Free', StoreApps::price_label( 0 ) );
		$this->assertSame( '$9.99/month', StoreApps::price_label( 9.99 ) );
		$this->assertTrue( StoreApps::is_subscribed( array( 'subscribed' => 1, 'expires' => 2000 ), 1000 ) );
		$this->assertFalse( StoreApps::is_subscribed( array( 'subscribed' => 1, 'expires' => 500 ), 1000 ) );
		$this->assertFalse( StoreApps::is_subscribed( array(), 1000 ) );
	}
}
