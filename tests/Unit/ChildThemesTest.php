<?php
/**
 * Unit tests for website-type child themes: every bundled template
 * maps to its own child theme of Storefront, manifests agree, and
 * the owner-selectable theme list covers parent + all children.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Child theme mapping pure-logic tests.
 */
class ChildThemesTest extends TestCase {

	public function test_every_template_has_child_theme() {
		$templates = WebsiteTypeCatalog::templates();
		$this->assertCount( 45, $templates );
		foreach ( $templates as $definition ) {
			$theme = WebsiteTypeCatalog::child_theme_slug( $definition['slug'] );
			$this->assertNotSame( 'saas-storefront', $theme, $definition['slug'] );
			if ( 'sports-modern' === $definition['slug'] ) {
				$this->assertSame( 'myecommercey-sports', $theme );
			} else {
				$this->assertSame( 'shopeyai-' . $definition['slug'], $theme );
			}
		}
		$this->assertSame( 'saas-storefront', WebsiteTypeCatalog::child_theme_slug( 'unknown-template' ) );
		// Removed restaurant templates fall back to Storefront.
		$this->assertSame( 'saas-storefront', WebsiteTypeCatalog::child_theme_slug( 'restaurant-modern' ) );
	}

	public function test_owner_theme_slugs_cover_parent_and_children() {
		$slugs = WebsiteTypeCatalog::owner_theme_slugs();
		$this->assertContains( 'saas-storefront', $slugs );
		$this->assertContains( 'myecommercey-sports', $slugs );
		$this->assertNotContains( 'shopeyai-restaurant-modern', $slugs );
		$this->assertContains( 'shopeyai-fashion-luxury', $slugs );
		// Custom client theme (not a public catalog template).
		$this->assertContains( 'shopeyai-book-kalyanmitra', $slugs );
		$this->assertSame(
			'shopeyai-book-kalyanmitra',
			WebsiteTypeCatalog::child_theme_slug( 'book-kalyanmitra' )
		);
		$this->assertCount( 47, $slugs );
		$this->assertSame( $slugs, array_unique( $slugs ) );
	}

	public function test_manifests_point_at_child_themes() {
		$dir = dirname( __DIR__, 2 ) . '/templates/';
		foreach ( WebsiteTypeCatalog::templates() as $definition ) {
			$manifest_file = $dir . $definition['slug'] . '/manifest.json';
			$this->assertFileExists( $manifest_file );
			$manifest = json_decode( (string) file_get_contents( $manifest_file ), true );
			$this->assertSame(
				WebsiteTypeCatalog::child_theme_slug( $definition['slug'] ),
				isset( $manifest['theme'] ) ? $manifest['theme'] : null,
				$definition['slug']
			);
		}
	}
}
