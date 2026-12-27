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

	public function test_css_mobile_storefront_fixes() {
		$css = StorefrontDesignFixes::design_css();
		// 1. Store name fits in full on mobile: fluid smaller
		// size, wrap allowed, no ellipsis truncation.
		$this->assertStringContainsString( '.saas-header-brand .wp-block-site-title{font-size:clamp(.8rem,4.4vw,1.02rem)!important', $css );
		$this->assertStringContainsString( 'white-space:normal!important;overflow:visible!important;text-overflow:clip!important', $css );
		$this->assertStringContainsString( '.saas-header-brand .wp-block-site-logo img{max-height:2rem!important;max-width:2rem!important}', $css );
		$this->assertStringContainsString( '.saas-header-actions{gap:.55rem!important', $css );
		// 2. Sticky header/menu: flush top, scroll padding and
		// section scroll-margin clear the whole sticky header.
		$this->assertStringContainsString( 'html{scroll-padding-top:9.5rem!important}', $css );
		$this->assertStringContainsString( '.saas-site-header,body.admin-bar .saas-site-header{top:0!important}', $css );
		$this->assertStringContainsString( 'scroll-margin-top:9.5rem!important', $css );
		// 3. Open-menu overlay: dark visible links, vertical
		// list, full-screen panel, visible close button.
		$this->assertStringContainsString( '.wp-block-navigation__responsive-container.is-menu-open{display:flex!important;position:fixed!important;inset:0!important', $css );
		$this->assertStringContainsString( 'height:100dvh!important;max-height:100dvh!important;z-index:100000!important;background:#fff!important;color:#0b2a5b!important', $css );
		$this->assertStringContainsString( '.is-menu-open .wp-block-navigation__container{display:flex!important;flex-direction:column!important', $css );
		$this->assertStringContainsString( '.is-menu-open a{display:flex!important;align-items:center;color:#0b2a5b!important', $css );
		$this->assertStringContainsString( '.is-menu-open .wp-block-navigation__responsive-container-close{display:inline-flex!important;position:fixed!important', $css );
		// 4. Card Add to cart / Select options one compact line.
		$this->assertStringContainsString( 'main .wp-block-woocommerce-product-button .wp-block-button__link,main .woocommerce ul.products li.product .button,main .saas-product-card .add_to_cart_button,main .saas-product-card .button,main .esm-card-customize{white-space:nowrap!important;font-size:.82rem!important', $css );
		$this->assertStringContainsString( 'padding:.62rem .35rem!important;min-height:2.6rem!important;gap:.35rem!important', $css );
	}

	public function test_css_header_content_in_content_area() {
		$css = StorefrontDesignFixes::design_css();
		// Top row + social row in the centered page container.
		$this->assertStringContainsString( '.saas-site-header .saas-header-main,.saas-site-header .saas-header-social{width:100%!important;max-width:calc(var(--saas-container,1200px) + 2.5rem)!important;margin-left:auto!important;margin-right:auto!important;padding-left:1.25rem!important;padding-right:1.25rem!important', $css );
		// Green menu background full width, items inset to the
		// same container; announcement text likewise.
		$this->assertStringContainsString( '.saas-site-header .saas-header-menu{width:100%!important;max-width:none!important;padding-left:max(1.25rem,calc((100% - var(--saas-container,1200px))/2 + 1.25rem))!important', $css );
		$this->assertStringContainsString( '.saas-announcement-bar{padding-left:max(1.25rem,calc((100% - var(--saas-container,1200px))/2 + 1.25rem))!important', $css );
	}

	public function test_css_view_all_posts_bottom_padding() {
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( 'main .saas-latest-blog{padding-bottom:3rem!important', $css );
		$this->assertStringContainsString( 'main .saas-latest-blog{padding-bottom:2.25rem!important}', $css );
	}

	public function test_css_reviews_separate_band_and_cards() {
		$css = StorefrontDesignFixes::design_css();
		// Separate section: own spacing + tinted full-width band.
		$this->assertStringContainsString( 'main .saas-testimonials{margin-top:2.5rem!important;margin-bottom:2.5rem!important;padding:2.75rem clamp(1.5rem,4vw,3rem)!important;background:transparent!important', $css );
		// Proper inner padding all sides, mobile too: heading/
		// cards/dots inset clear of the box edges, not tight.
		$this->assertStringContainsString( 'main .saas-testimonials{margin-top:1.75rem!important;margin-bottom:1.75rem!important;padding:2rem 1.15rem!important}', $css );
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

	public function test_css_reviews_real_markup_and_archive_content_area() {
		$css = StorefrontDesignFixes::design_css();
		// Real block markup: section.saas-testimonials
		// .saas-section.wp-block-saas-testimonials, direct
		// .entry-content child. High-specificity rule forces
		// transparent background + left/right inset over the
		// theme homepage padding-inline:0 rule.
		$this->assertStringContainsString( 'body.home main .entry-content>section.saas-testimonials.saas-section,body.home main .entry-content>section.saas-testimonials.wp-block-saas-testimonials,main section.saas-testimonials.saas-section.has-background,main section.saas-testimonials.saas-section-alt{background:transparent!important;background-color:transparent!important;background-image:none!important;border:0!important;box-shadow:none!important;border-radius:0!important;padding:2.75rem clamp(1.5rem,4vw,3rem)!important', $css );
		$this->assertStringContainsString( 'main .wp-block-group:has(>section.saas-testimonials)', $css );
		$this->assertStringContainsString( 'main section.saas-testimonials.saas-section-alt{padding:2rem 1.15rem!important}', $css );
		// Archive content in the content container: every
		// direct main child on shop/category/tag archives.
		$this->assertStringContainsString( 'body.post-type-archive-product main#wp--skip-link--target.wp-block-group>*,body.tax-product_cat main#wp--skip-link--target.wp-block-group>*,body.tax-product_tag main#wp--skip-link--target.wp-block-group>*{width:min(var(--saas-container,1200px),calc(100% - 2.5rem))!important;max-width:var(--saas-container,1200px)!important;margin-left:auto!important;margin-right:auto!important', $css );
		// Mobile gutters.
		$this->assertStringContainsString( 'body.tax-product_tag main#wp--skip-link--target.wp-block-group>*{width:calc(100% - 2rem)!important}', $css );
	}

	public function test_css_page_header_background_full_width() {
		$css = StorefrontDesignFixes::design_css();
		// Category hero (Team Orders panel): background bleeds
		// edge-to-edge, square edges, content padded inside
		// the centered container aligned to the grid edge.
		$this->assertStringContainsString( 'body.saas-category-page main .saas-cat-hero,body.tax-product_cat main#wp--skip-link--target .saas-cat-hero,body.tax-product_tag main#wp--skip-link--target .saas-cat-hero{width:100vw!important;max-width:none!important;margin:0 calc(50% - 50vw) 1.25rem!important;padding:1.5rem max(1.25rem,calc((100vw - var(--saas-container,1200px))/2))!important;border-left:0!important;border-right:0!important;border-top:0!important;border-radius:0!important', $css );
		// Shop/page/archive breadcrumb + title band and the
		// product title bar: same full-width background,
		// container-aligned text, square edges.
		$this->assertStringContainsString( 'body:not(.home) main.wp-block-group>.woocommerce-breadcrumb,body:not(.home) main.wp-block-group>.wp-block-woocommerce-breadcrumbs,body:not(.home) main.wp-block-group>h1.wp-block-post-title:not(.saas-article__title),body:not(.home) main.wp-block-group>h1.wp-block-query-title,body:not(.home) main#wp--skip-link--target.wp-block-group>.woocommerce-breadcrumb,body:not(.home) main#wp--skip-link--target.wp-block-group>.wp-block-woocommerce-breadcrumbs,body:not(.home) main#wp--skip-link--target.wp-block-group>h1.wp-block-post-title:not(.saas-article__title),body:not(.home) main#wp--skip-link--target.wp-block-group>h1.wp-block-query-title,body.single-product main .saas-product-title-bar{width:100vw!important;max-width:none!important;margin-left:calc(50% - 50vw)!important;margin-right:calc(50% - 50vw)!important;padding-left:max(1.25rem,calc((100vw - var(--saas-container,1200px))/2))!important', $css );
		// v1.20.275: shop band real markup is main.alignwide >
		// h1.wp-block-query-title; the 10b container rule's ID
		// selector out-ranked the plain title rule, so ID
		// variants must be present (also covers account/cart/
		// checkout h1.wp-block-post-title, same template shape).
		$this->assertStringContainsString( 'body:not(.home) main#wp--skip-link--target.wp-block-group>h1.wp-block-query-title,body.single-product main .saas-product-title-bar{width:100vw!important;max-width:none!important;margin-left:calc(50% - 50vw)!important', $css );
		$this->assertStringContainsString( 'body:not(.home) main#wp--skip-link--target.wp-block-group>h1.wp-block-post-title:not(.saas-article__title)', $css );
		// Full-bleed must come after the archive container
		// rule in the cascade so it wins on shop/category.
		$this->assertGreaterThan(
			strpos( $css, 'body.tax-product_tag main#wp--skip-link--target.wp-block-group>*{width:min(var(--saas-container,1200px)' ),
			strpos( $css, 'body.saas-category-page main .saas-cat-hero' )
		);
		// No horizontal scrollbar from 100vw; mobile padding.
		$this->assertStringContainsString( 'body{overflow-x:clip}', $css );
		$this->assertStringContainsString( 'body.tax-product_tag main#wp--skip-link--target .saas-cat-hero{padding:1rem!important;margin-bottom:1rem!important;border-radius:0!important}', $css );
		// Reviews background stays removed (not full-bleed).
		$this->assertStringContainsString( 'section.saas-testimonials.saas-section.has-background,main section.saas-testimonials.saas-section-alt{background:transparent!important', $css );
		$this->assertStringNotContainsString( '.saas-testimonials{width:100vw', $css );
	}

	public function test_css_shop_toolbar_same_line() {
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( 'main .wp-block-group:has(>.esm-shop-filters){justify-content:space-between!important', $css );
		$this->assertStringContainsString( '.esm-shop-filters{display:flex;flex-wrap:wrap', $css );
		// Select styled like the sorting select.
		$this->assertStringContainsString( '.esm-shop-category-filter select,.esm-shop-filter select{appearance:none', $css );
		$this->assertStringContainsString( 'border-radius:12px', $css );
		// Mobile wraps cleanly (half/half, then stacked).
		$this->assertStringContainsString( '.esm-shop-category-filter,.esm-shop-filter{flex:1 1 calc(50% - .25rem)', $css );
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

public function test_category_based_price_size_color_filters() {
		// Preserved params: sorting/search/price/attribute only.
		$params = StorefrontDesignFixes::preserved_filter_params(
			array(
				'orderby'          => 'price',
				's'                => 'jersey',
				'min_price'        => '25',
				'max_price'        => '49.99',
				'filter_size'      => 'al',
				'query_type_size'  => 'or',
				'paged'            => '3',
				'utm_source'       => 'x',
				'filter_bad'       => array( 'nested' ),
			)
		);
		$this->assertSame(
			array( 'orderby', 's', 'min_price', 'max_price', 'filter_size', 'query_type_size' ),
			array_keys( $params )
		);

		// Filter URL preserves sorting/search/other filters,
		// applies changes, removes nulls, resets pagination.
		$url = StorefrontDesignFixes::filter_url(
			'https://example.com/product-category/team-wear/',
			$params,
			array( 'filter_color' => 'red', 'query_type_color' => 'or', 'min_price' => null, 'max_price' => null )
		);
		$this->assertStringContainsString( 'orderby=price', $url );
		$this->assertStringContainsString( 's=jersey', $url );
		$this->assertStringContainsString( 'filter_size=al', $url );
		$this->assertStringContainsString( 'filter_color=red', $url );
		$this->assertStringContainsString( 'query_type_color=or', $url );
		$this->assertStringNotContainsString( 'min_price', $url );
		$this->assertStringNotContainsString( 'paged', $url );

		// Price ranges come from the category span only.
		$ranges = StorefrontDesignFixes::price_ranges( 18, 85 );
		$this->assertSame( array( 'Under $25', '$25 – $50', '$50 – $100' ), array_column( $ranges, 'label' ) );
		$this->assertSame( 24.99, $ranges[0]['max'] );
		// Bags-like narrow span / single price: no price filter.
		$this->assertSame( array(), StorefrontDesignFixes::price_ranges( 30, 40 ) );
		$this->assertSame( array(), StorefrontDesignFixes::price_ranges( 25, 25 ) );
		$wide = StorefrontDesignFixes::price_ranges( 10, 1500 );
		$this->assertSame( '$1,000+', $wide[ count( $wide ) - 1 ]['label'] );
		$this->assertNull( $wide[ count( $wide ) - 1 ]['max'] );
		// Selected state matches native min/max params.
		$this->assertTrue( StorefrontDesignFixes::price_range_selected( $ranges[1], $params ) );
		$this->assertFalse( StorefrontDesignFixes::price_range_selected( $ranges[0], $params ) );
		$this->assertTrue( StorefrontDesignFixes::price_range_selected( $ranges[0], array( 'max_price' => '24.99' ) ) );

		// Size first, Color second, others after, capped.
		$specs = StorefrontDesignFixes::sort_attribute_specs(
			array(
				array( 'taxonomy' => 'pa_material', 'label' => 'Material', 'terms' => array( array( 'name' => 'Mesh', 'slug' => 'mesh' ) ) ),
				array( 'taxonomy' => 'pa_color', 'label' => 'Color', 'terms' => array( array( 'name' => 'Red', 'slug' => 'red' ) ) ),
				array( 'taxonomy' => 'pa_size', 'label' => 'Size', 'terms' => array( array( 'name' => 'AL', 'slug' => 'al' ) ) ),
				array( 'taxonomy' => 'pa_brand', 'label' => 'Brand', 'terms' => array( array( 'name' => 'X', 'slug' => 'x' ) ) ),
			)
		);
		$this->assertSame( array( 'pa_size', 'pa_color', 'pa_brand' ), array_column( $specs, 'taxonomy' ) );

		// Sizes in wearing order, colors A-Z.
		$sizes = StorefrontDesignFixes::sort_attribute_terms(
			'pa_size',
			array(
				array( 'name' => 'AXL', 'slug' => 'axl' ),
				array( 'name' => 'YXS', 'slug' => 'yxs' ),
				array( 'name' => 'AL', 'slug' => 'al' ),
				array( 'name' => 'AM', 'slug' => 'am' ),
			)
		);
		$this->assertSame( array( 'YXS', 'AM', 'AL', 'AXL' ), array_column( $sizes, 'name' ) );

		// Dropdown + toolbar wrapper with Clear filters.
		$select = StorefrontDesignFixes::shop_filter_select_html(
			'esm-shop-size-select',
			'Filter by size',
			array(
				array( 'url' => 'https://example.com/product-category/team-wear/', 'label' => 'All Sizes', 'selected' => false ),
				array( 'url' => 'https://example.com/product-category/team-wear/?filter_size=al&query_type_size=or', 'label' => 'AL', 'selected' => true ),
			)
		);
		$this->assertStringContainsString( 'esm-shop-filter', $select );
		$this->assertStringContainsString( 'filter_size=al', $select );
		$this->assertStringContainsString( 'selected="selected">AL</option>', $select );
		$toolbar = StorefrontDesignFixes::toolbar_filters_html( '<div>cat</div>', array( $select ), 'https://example.com/product-category/team-wear/?orderby=price' );
		$this->assertStringContainsString( 'esm-shop-filters', $toolbar );
		$this->assertStringContainsString( 'Clear filters', $toolbar );
		$this->assertSame( '', StorefrontDesignFixes::toolbar_filters_html( '', array(), '' ) );

		// Runtime wiring: category scope, native Woo params,
		// empty filters hidden (2+ terms / 2+ ranges only).
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Blocks/StorefrontDesignFixes.php' );
		$this->assertStringContainsString( "'object_ids' => \$product_ids", $src );
		$this->assertStringContainsString( "'filter_' . \$attr_name", $src );
		$this->assertStringContainsString( "'query_type_' . \$attr_name => 'or'", $src );
		$this->assertStringContainsString( "count( \$rows ) < 2 && ! \$active", $src );
		$this->assertStringContainsString( 'get_term_children', $src );
		$css = StorefrontDesignFixes::design_css();
		$this->assertStringContainsString( '.esm-shop-filters{display:flex;flex-wrap:wrap', $css );
		$this->assertStringContainsString( '.esm-shop-clear-filters{', $css );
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
