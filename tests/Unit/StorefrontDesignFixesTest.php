<?php
/**
 * Storefront design fixes (v1.20.254, Arriba screenshots):
 * View All Posts bottom padding, testimonials as a separate
 * tinted band with distinct cards, category filter dropdown
 * beside Default sorting on Shop / category archives.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Blocks\StorefrontDesignFixes;
use PHPUnit\Framework\TestCase;

class StorefrontDesignFixesTest extends TestCase {

	public function test_css_view_all_posts_bottom_padding() {
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( 'main .saas-latest-blog{padding-bottom:3rem!important', $css );
		$this->assertStringContainsString( 'main .saas-latest-blog{padding-bottom:2.25rem!important}', $css );
	}

	public function test_css_reviews_separate_band_and_cards() {
		$css = StorefrontDesignFixes::design_css();
		// Separate section: own spacing + tinted full-width band.
		$this->assertStringContainsString( 'main .saas-testimonials{margin-top:2.5rem!important;margin-bottom:2.5rem!important;padding-top:2.75rem!important;padding-bottom:2.75rem!important;background:var(--saas-section-alt-bg,#f4f7fb)!important', $css );
		$this->assertStringContainsString( 'body.home main .entry-content>.saas-testimonials{border-radius:0!important}', $css );
		// Each card clearly separate, maroon/gold palette kept.
		$this->assertStringContainsString( 'main .saas-testimonial-card{background:#fff!important;border:1.5px solid rgba(110,31,46,.28)!important', $css );
		$this->assertStringContainsString( 'main .saas-testimonials__items{gap:1.5rem!important', $css );
		// Desktop 3-up width accounts for the wider gap.
		$this->assertStringContainsString( 'calc((100% - 3rem)/var(--saas-cols-desktop,3))', $css );
		// Palette colours themselves are not overridden here.
		$this->assertStringNotContainsString( '.saas-testimonials__label{', $css );
		$this->assertStringNotContainsString( 'avatar--initial', $css );
	}

	public function test_css_shop_toolbar_same_line() {
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( 'main .wp-block-group:has(>.esm-shop-category-filter){justify-content:space-between!important}', $css );
		$this->assertStringContainsString( '.esm-shop-category-filter{margin:0 auto 0 0', $css );
		// Select styled like the sorting select.
		$this->assertStringContainsString( '.esm-shop-category-filter select{appearance:none', $css );
		$this->assertStringContainsString( 'border-radius:12px', $css );
		// Mobile wraps cleanly (half/half, then stacked).
		$this->assertStringContainsString( '.esm-shop-category-filter{flex:1 1 calc(50% - .375rem)', $css );
		$this->assertStringContainsString( '@media(max-width:575.98px)', $css );
	}

	private function term( $id, $name, $slug, $parent, $count ) {
		return (object) array(
			'term_id' => $id,
			'name'    => $name,
			'slug'    => $slug,
			'parent'  => $parent,
			'count'   => $count,
			'url'     => 'https://example.com/product-category/' . $slug . '/',
		);
	}

	public function test_flatten_categories_hierarchy_and_exclusions() {
		$rows = StorefrontDesignFixes::flatten_categories(
			array(
				$this->term( 1, 'Uncategorized', 'uncategorized', 0, 5 ),
				$this->term( 2, 'Team Wear', 'team-wear', 0, 0 ), // kept via child
				$this->term( 3, 'Jerseys', 'jerseys', 2, 4 ),
				$this->term( 4, 'Empty Cat', 'empty-cat', 0, 0 ), // dropped
				$this->term( 5, 'Soccer Balls', 'soccer-balls', 0, 9 ),
				$this->term( 6, 'Orphan', 'orphan', 99, 2 ), // missing parent -> top
			)
		);
		$this->assertSame(
			array( 'Orphan', 'Soccer Balls', 'Team Wear', 'Jerseys' ),
			array_column( $rows, 'name' )
		);
		$this->assertSame( array( 0, 0, 0, 1 ), array_column( $rows, 'depth' ) );
	}

	public function test_category_filter_html_selected_and_escaping() {
		$rows = array(
			array( 'id' => 2, 'name' => 'Team <Wear>', 'url' => 'https://example.com/product-category/team-wear/', 'depth' => 0 ),
			array( 'id' => 3, 'name' => 'Jerseys', 'url' => 'https://example.com/product-category/jerseys/', 'depth' => 1 ),
		);
		$html = StorefrontDesignFixes::category_filter_html( $rows, 'https://example.com/shop/', 3 );
		$this->assertStringContainsString( 'esm-shop-category-filter', $html );
		$this->assertStringContainsString( '<label class="screen-reader-text" for="esm-shop-category-select">Filter by category</label>', $html );
		$this->assertStringContainsString( '<option value="https://example.com/shop/">All Categories</option>', $html );
		$this->assertStringContainsString( 'value="https://example.com/product-category/jerseys/" selected="selected"', $html );
		$this->assertStringContainsString( '&nbsp;&nbsp;&nbsp;Jerseys', $html );
		$this->assertStringContainsString( 'Team &lt;Wear&gt;', $html );
		$this->assertStringContainsString( 'window.location.href=this.value', $html );
		// On Shop, All Categories is the selected option.
		$shop = StorefrontDesignFixes::category_filter_html( $rows, 'https://example.com/shop/', 0 );
		$this->assertStringContainsString( '<option value="https://example.com/shop/" selected="selected">All Categories</option>', $shop );
		// Nothing to filter by -> no dropdown.
		$this->assertSame( '', StorefrontDesignFixes::category_filter_html( array(), 'https://example.com/shop/', 0 ) );
	}

	public function test_customize_button_direct_to_builder() {
		$this->assertSame(
			'https://example.com/product/jersey/#esm-customize-builder',
			StorefrontDesignFixes::customize_url( 'https://example.com/product/jersey/' )
		);
		$html = StorefrontDesignFixes::customize_button_html( 'https://example.com/product/jersey/' );
		$this->assertStringContainsString( 'class="esm-card-customize"', $html );
		$this->assertStringContainsString( 'href="https://example.com/product/jersey/#esm-customize-builder"', $html );
		$this->assertStringContainsString( '>Customize</a>', $html );
		$this->assertSame( '', StorefrontDesignFixes::customize_button_html( '' ) );
		$this->assertSame(
			123,
			StorefrontDesignFixes::product_id_from_card( '<li class="wc-block-product post-123 product">x</li>' )
		);
		$this->assertSame( 0, StorefrontDesignFixes::product_id_from_card( '<li class="wc-block-product">x</li>' ) );
	}

	public function test_team_orders_shows_team_wear_guards() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Blocks/StorefrontDesignFixes.php' );
		// Empty Team Orders -> Team Wear grid; nothing moved.
		$this->assertStringContainsString( "'team-orders' === \$queried->slug", $src );
		$this->assertStringContainsString( "get_term_by( 'slug', 'team-wear', 'product_cat' )", $src );
		$this->assertStringContainsString( "'_esm_customizable'", $src );
		$this->assertStringContainsString( 'View / Buy Blank', $src );
		$this->assertStringContainsString( "'woocommerce/product-collection'", $src );
		// Builder anchor lands visibly below the sticky header.
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( '#esm-customize-builder{scroll-margin-top:7.5rem}', $css );
		$this->assertStringContainsString( '.esm-card-customize{display:flex', $css );
		$this->assertStringContainsString( '.esm-team-wear-grid{grid-template-columns:repeat(2,minmax(0,1fr))', $css );
	}

	public function test_injection_guards_and_registration() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Blocks/StorefrontDesignFixes.php' );
		$this->assertStringContainsString( "'woocommerce/catalog-sorting'", $src );
		$this->assertStringContainsString( "is_product_taxonomy( 'product_cat' )", $src );
		$this->assertStringContainsString( 'is_shop()', $src );
		$this->assertStringContainsString( '$this->filter_injected = true;', $src );
		$plugin = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/Plugin.php' );
		$this->assertStringContainsString( 'new StorefrontDesignFixes()', $plugin );
	}
}
