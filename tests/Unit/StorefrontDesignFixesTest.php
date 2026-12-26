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

	public function test_css_compact_header_no_gap_under_logo() {
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( '.saas-site-header{padding-top:.5rem!important;padding-bottom:.5rem!important}', $css );
		$this->assertStringContainsString( '.saas-site-header .saas-header-main{align-items:center!important;row-gap:.5rem!important', $css );
		$this->assertStringContainsString( '.saas-header-brand .wp-block-site-logo img{max-height:3rem!important', $css );
		$this->assertStringContainsString( '.saas-header-social:not(:has(a)){display:none!important}', $css );
		$this->assertStringContainsString( '.saas-site-header .saas-header-menu{margin-top:.5rem!important;padding-top:.5rem!important;padding-bottom:.5rem!important}', $css );
		// Mobile compact too; sports green menu stays flush (sticky).
		$this->assertStringContainsString( '.saas-header-brand .wp-block-site-logo img{max-height:2.25rem!important}', $css );
		$this->assertStringContainsString( 'body.myecommercey-sports .saas-sports-menu{margin-top:0!important}', $css );
		// Sticky positioning itself is not overridden here.
		$this->assertStringNotContainsString( '.saas-site-header{position', $css );
	}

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
		// Direct MPC builder page link (user: Team Orders ->
		// Team Wear product -> directly customize page).
		$this->assertSame(
			'https://example.com/customize-product/?product_id=569',
			StorefrontDesignFixes::builder_url_from_base( 'https://example.com/customize-product/', 569 )
		);
		$this->assertSame(
			'https://example.com/customize-product/?lang=en&product_id=569',
			StorefrontDesignFixes::builder_url_from_base( 'https://example.com/customize-product/?lang=en', 569 )
		);
		$this->assertSame( '', StorefrontDesignFixes::builder_url_from_base( '', 569 ) );
		$this->assertSame( '', StorefrontDesignFixes::builder_url_from_base( 'https://example.com/customize-product/', 0 ) );
		// Fallback anchor only when no builder page exists.
		$this->assertSame(
			'https://example.com/product/jersey/#esm-customize-builder',
			StorefrontDesignFixes::customize_url( 'https://example.com/product/jersey/' )
		);
		$html = StorefrontDesignFixes::customize_button_html( 'https://example.com/customize-product/?product_id=569' );
		$this->assertStringContainsString( 'class="esm-card-customize"', $html );
		$this->assertStringContainsString( 'href="https://example.com/customize-product/?product_id=569"', $html );
		$this->assertStringContainsString( '>Customize</a>', $html );
		$this->assertSame( '', StorefrontDesignFixes::customize_button_html( '' ) );
		$this->assertSame(
			123,
			StorefrontDesignFixes::product_id_from_card( '<li class="wc-block-product post-123 product">x</li>' )
		);
		$this->assertSame( 0, StorefrontDesignFixes::product_id_from_card( '<li class="wc-block-product">x</li>' ) );
	}

	public function test_mpc_enabled_mirror_logic() {
		$f = array( StorefrontDesignFixes::class, 'mpc_enabled_from_meta' );
		// Per-product override wins, including hide.
		$this->assertTrue( $f( 'yes', '', null, array() ) );
		$this->assertFalse( $f( 'no', 'yes', array(), array( array( 7 ) ) ) );
		// Legacy per-product flag.
		$this->assertTrue( $f( '', 'yes', null, array() ) );
		$this->assertTrue( $f( 'inherit', 'yes', null, array() ) );
		// Category option never saved = legacy off.
		$this->assertFalse( $f( '', '', null, array( array( 7 ) ) ) );
		// Saved option: assigned/parent category not disabled = on
		// (ATTACK JERSEY in Team Wear shows Customize).
		$this->assertTrue( $f( '', '', array( 9 ), array( array( 7, 3 ) ) ) );
		$this->assertTrue( $f( '', '', array( 7 ), array( array( 7, 3 ) ) ) ); // parent on
		$this->assertFalse( $f( '', '', array( 7, 3 ), array( array( 7, 3 ) ) ) );
		$this->assertFalse( $f( '', '', array(), array() ) ); // no category
	}

	public function test_team_orders_shows_team_wear_guards() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Blocks/StorefrontDesignFixes.php' );
		// Team Orders ALWAYS -> Team Wear grid (native archive
		// only lists subcategories; count guard removed in
		// 1.20.256); nothing moved.
		$this->assertStringContainsString( "'team-orders' === \$this->current_category_slug()", $src );
		$this->assertStringNotContainsString( '$queried->count', $src );
		$this->assertStringContainsString( "get_term_by( 'slug', 'team-wear', 'product_cat' )", $src );
		// MPC enable + builder, with Manager flag as OR.
		$this->assertStringContainsString( "'_mpc_enabled_mode'", $src );
		$this->assertStringContainsString( "'mpc_disabled_categories'", $src );
		$this->assertStringContainsString( "'mpc_builder_page_id'", $src );
		$this->assertStringContainsString( "get_page_by_path( 'customize-product' )", $src );
		$this->assertStringContainsString( 'MyEcommerceyProductCustomizer', $src );
		$this->assertStringContainsString( "'_esm_customizable'", $src );
		$this->assertStringContainsString( 'View / Buy Blank', $src );
		$this->assertStringContainsString( "'woocommerce/product-collection'", $src );
		// Builder anchor lands visibly below the sticky header.
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( '#esm-customize-builder{scroll-margin-top:7.5rem}', $css );
		$this->assertStringContainsString( '.esm-card-customize{display:flex', $css );
		$this->assertStringContainsString( '.esm-team-wear-grid{grid-template-columns:repeat(2,minmax(0,1fr))', $css );
	}

	public function test_team_orders_fallback_anchors_and_once_flag() {
		// Fallback anchors: blocks that reliably render on the
		// Team Orders archive even when no product-collection
		// block exists (subcategory display template).
		$this->assertSame(
			array(
				'woocommerce/breadcrumbs',
				'core/query-title',
				'core/term-description',
				'woocommerce/catalog-sorting',
			),
			StorefrontDesignFixes::team_orders_fallback_anchors()
		);
		$f = array( StorefrontDesignFixes::class, 'should_inject_team_grid' );
		// Team Orders + anchor + not yet injected -> inject.
		$this->assertTrue( $f( 'team-orders', 'woocommerce/breadcrumbs', false ) );
		$this->assertTrue( $f( 'team-orders', 'core/query-title', false ) );
		$this->assertTrue( $f( 'team-orders', 'core/term-description', false ) );
		$this->assertTrue( $f( 'team-orders', 'woocommerce/catalog-sorting', false ) );
		// Once only: shared flag blocks any second injection.
		$this->assertFalse( $f( 'team-orders', 'core/query-title', true ) );
		$this->assertFalse( $f( 'team-orders', 'woocommerce/catalog-sorting', true ) );
		// Team-orders only: team-wear/shop/other cats untouched.
		$this->assertFalse( $f( 'team-wear', 'core/query-title', false ) );
		$this->assertFalse( $f( '', 'core/query-title', false ) );
		$this->assertFalse( $f( 'soccer-balls', 'woocommerce/breadcrumbs', false ) );
		// Non-anchor blocks never trigger the fallback; the
		// product-collection swap stays the other path.
		$this->assertFalse( $f( 'team-orders', 'woocommerce/product-collection', false ) );
		$this->assertFalse( $f( 'team-orders', 'core/paragraph', false ) );
		$this->assertFalse( $f( 'team-orders', '', false ) );

		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Blocks/StorefrontDesignFixes.php' );
		// Registered + shared once-flag both directions.
		$this->assertStringContainsString( "array( \$this, 'inject_team_orders_grid' )", $src );
		$this->assertStringContainsString( '$this->team_grid_injected = true;', $src );
		$this->assertStringContainsString( 'if ( $this->team_grid_injected ) {', $src );
		// Wrapper aligns grid with archive container / toolbar row.
		$this->assertStringContainsString( 'esm-team-orders-grid-wrap', $src );
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( '.esm-team-orders-grid-wrap{width:100%;max-width:100%;margin:1.5rem auto 2.5rem', $css );
		$this->assertStringContainsString( 'main .wp-block-group>.esm-team-orders-grid-wrap{flex:1 1 100%}', $css );
	}

	public function test_team_orders_chips_only_customize_categories() {
		$hero = '<section class="saas-cat-hero"><div class="saas-cat-hero__body">'
			. '<h1 class="saas-cat-hero__title">Team Orders</h1>'
			. '<nav class="saas-cat-chips" aria-label="Subcategories">'
			. '<a class="saas-cat-chip" href="https://example.com/shop/">All Products</a>'
			. '<a class="saas-cat-chip" href="https://example.com/product-category/accessories/">accessories</a>'
			. '<a class="saas-cat-chip" href="https://example.com/product-category/soccer-balls/">SOCCER BALLS</a>'
			. '<a class="saas-cat-chip" href="https://example.com/product-category/team-wear/">Team Wear</a>'
			. '<a class="saas-cat-chip" href="https://example.com/product-category/uncategorized/">Uncategorized</a>'
			. '</nav></div></section>';
		$this->assertSame(
			array( 'shop', 'accessories', 'soccer-balls', 'team-wear', 'uncategorized' ),
			StorefrontDesignFixes::chip_slugs_from_html( $hero )
		);
		$this->assertSame( 'team-wear', StorefrontDesignFixes::chip_slug_from_href( 'https://example.com/product-category/team-wear/' ) );
		$this->assertSame( 'jerseys', StorefrontDesignFixes::chip_slug_from_href( 'https://example.com/product-category/team-wear/jerseys' ) );
		$this->assertSame( '', StorefrontDesignFixes::chip_slug_from_href( '' ) );

		// Only Team Wear kept; heading + nav shell stay.
		$filtered = StorefrontDesignFixes::filter_cat_chips_html( $hero, array( 'team-wear' ) );
		$this->assertStringContainsString( 'Team Orders</h1>', $filtered );
		$this->assertStringContainsString( '>Team Wear</a>', $filtered );
		$this->assertStringNotContainsString( 'All Products', $filtered );
		$this->assertStringNotContainsString( 'accessories', $filtered );
		$this->assertStringNotContainsString( 'SOCCER BALLS', $filtered );
		$this->assertStringNotContainsString( 'Uncategorized', $filtered );
		// No qualifying chip -> whole nav removed, heading kept.
		$none = StorefrontDesignFixes::filter_cat_chips_html( $hero, array() );
		$this->assertStringNotContainsString( 'saas-cat-chips', $none );
		$this->assertStringContainsString( 'Team Orders</h1>', $none );
		// No nav -> untouched.
		$this->assertSame( '<p>x</p>', StorefrontDesignFixes::filter_cat_chips_html( '<p>x</p>', array( 'team-wear' ) ) );

		$q = array( StorefrontDesignFixes::class, 'chip_category_qualifies' );
		// Team Wear always; All Products/Uncategorized/self never.
		$this->assertTrue( $q( 'team-wear', array( 7 ), null, false ) );
		$this->assertFalse( $q( 'shop', array(), array( 9 ), true ) );
		$this->assertFalse( $q( 'uncategorized', array( 1 ), array( 9 ), true ) );
		$this->assertFalse( $q( 'team-orders', array( 8 ), array( 9 ), true ) );
		// Explicit customizable product in category qualifies.
		$this->assertTrue( $q( 'sportswear', array( 5 ), null, true ) );
		$this->assertFalse( $q( 'sportswear', array( 5 ), null, false ) );
		// Curated MPC settings: enabled chain qualifies,
		// disabled category does not.
		$this->assertTrue( $q( 'sportswear', array( 5 ), array( 9, 10 ), false ) );
		$this->assertFalse( $q( 'soccer-balls', array( 6 ), array( 6, 9 ), false ) );
		// Saved-but-empty disabled list = default-on for all;
		// must not keep every pill.
		$this->assertFalse( $q( 'soccer-balls', array( 6 ), array(), false ) );

		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Blocks/StorefrontDesignFixes.php' );
		$this->assertStringContainsString( "array( \$this, 'filter_team_orders_chips' )", $src );
		$this->assertStringContainsString( "'team-orders' !== \$this->current_category_slug()", $src );
		$this->assertStringContainsString( "'_mpc_enabled_mode', 'value' => 'yes'", $src );
	}

	public function test_all_card_links_direct_to_customize() {
		$card = '<li class="wc-block-product post-569 product">'
			. '<div class="saas-card-media"><div class="wc-block-components-product-image wp-block-woocommerce-product-image">'
			. '<a href="https://example.com/product/champ-jersey/" data-wp-on--click="woocommerce/product-collection::actions.viewProduct">'
			. '<img src="https://example.com/champ.jpg" alt="CHAMP JERSEY" /></a></div></div>'
			. '<h3 class="saas-product-collection-title wp-block-post-title">'
			. '<a data-wp-on--click="woocommerce/product-collection::actions.viewProduct" href="https://example.com/product/champ-jersey/" target="_self">CHAMP JERSEY</a></h3>'
			. '<div class="wp-block-woocommerce-product-button"><a href="https://example.com/product/champ-jersey/" class="wp-block-button__link">Select options</a></div>'
			. '</li>';
		$builder = 'https://example.com/customize-product/?product_id=569';
		$out     = StorefrontDesignFixes::rewrite_card_links_to_customize( $card, $builder );
		// Image + title go directly to the builder, handler dropped.
		$this->assertSame( 2, substr_count( $out, 'href="' . $builder . '"' ) );
		$this->assertStringNotContainsString( 'data-wp-on--click', $out );
		// Native Select options button untouched (product link kept).
		$this->assertStringContainsString( '<a href="https://example.com/product/champ-jersey/" class="wp-block-button__link">Select options</a>', $out );
		// Empty builder/card are no-ops.
		$this->assertSame( $card, StorefrontDesignFixes::rewrite_card_links_to_customize( $card, '' ) );

		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Blocks/StorefrontDesignFixes.php' );
		// Grid: image/title use the builder link; View / Buy
		// Blank only as the non-customizable fallback.
		$this->assertStringContainsString( "\$link         = '' !== \$builder ? \$builder : \$permalink;", $src );
		$this->assertStringContainsString( 'self::rewrite_card_links_to_customize( $card, $builder )', $src );
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( '.esm-team-wear-grid .esm-card-customize{margin-bottom:1.15rem}', $css );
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
