<?php
/**
 * Unit tests for the themes-screen View Template map: Theme URI
 * preferred, catalog fallback, Sports covered, parent excluded,
 * dev domain points at live demos, categories present.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Themes\ThemeDemoButton;
use PHPUnit\Framework\TestCase;

/**
 * ThemeDemoButton pure-logic tests.
 */
class ThemeDemoButtonTest extends TestCase {

	/**
	 * Catalog rows shaped like DemoSitesAdminPage::catalog().
	 *
	 * @return array[]
	 */
	private function catalog() {
		return array(
			array(
				'theme_slug' => 'shopeyai-general-bold',
				'type'       => 'general',
				'demo_url'   => 'https://generalbold.shopeyai.com/',
			),
			array(
				'theme_slug' => 'shopeyai-fashion-luxury',
				'type'       => 'fashion',
				'demo_url'   => 'https://fashionluxury.shopeyai.com/',
			),
			array(
				'theme_slug' => 'myecommercey-sports',
				'type'       => 'sports',
				'demo_url'   => 'https://sportsmodern.shopeyai.com/',
			),
			array(
				'theme_slug' => 'saas-storefront',
				'type'       => 'general',
				'demo_url'   => 'https://shopeyai.com/',
			),
		);
	}

	public function test_theme_uri_preferred_and_parent_excluded() {
		$map = ThemeDemoButton::build_map(
			$this->catalog(),
			array(
				'shopeyai-general-bold' => 'https://generalbold.shopeyai.com/',
				'myecommercey-sports'   => 'https://example.com/sports',
			),
			array( 'shopeyai-general-bold' => 'Shopeyai Bold General Store' ),
			'shopeyai.com'
		);
		$this->assertSame( 'https://generalbold.shopeyai.com/', $map['shopeyai-general-bold']['demo'] );
		$this->assertSame( 'general', $map['shopeyai-general-bold']['category'] );
		$this->assertSame( 'Shopeyai Bold General Store', $map['shopeyai-general-bold']['name'] );
		// Non-demo Theme URI falls back to the catalog (Sports).
		$this->assertSame( 'https://sportsmodern.shopeyai.com/', $map['myecommercey-sports']['demo'] );
		$this->assertSame( 'sports', $map['myecommercey-sports']['category'] );
		// Catalog fallback when no Theme URI at all.
		$this->assertSame( 'https://fashionluxury.shopeyai.com/', $map['shopeyai-fashion-luxury']['demo'] );
		// Storefront parent never gets a View Template button.
		$this->assertArrayNotHasKey( 'saas-storefront', $map );
	}

	public function test_dev_domain_points_at_live_demos() {
		$this->assertSame( 'shopeyai.com', ThemeDemoButton::demo_domain( 'dev.shopeyai.com' ) );
		$catalog = $this->catalog();
		$catalog[2]['demo_url'] = 'https://sportsmodern.dev.shopeyai.com/';
		$map = ThemeDemoButton::build_map( $catalog, array(), array(), 'dev.shopeyai.com' );
		$this->assertSame( 'https://sportsmodern.shopeyai.com/', $map['myecommercey-sports']['demo'] );
	}

	public function test_categories_in_filter_order() {
		$this->assertSame(
			array( 'general', 'fashion', 'grocery', 'digital', 'sports', 'electronics', 'beauty', 'jewelry', 'furniture', 'pet-supplies', 'health-wellness', 'gift', 'home-garden', 'book', 'auto-parts' ),
			array_keys( ThemeDemoButton::categories() )
		);
	}
}
