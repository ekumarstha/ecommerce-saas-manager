<?php
/**
 * Category grid thumbnails + testimonial palette (v1.20.253):
 * Shop by Category cards use each term's own WooCommerce
 * thumbnail_id image (rendered product image only as fallback),
 * and the older testimonials block's blue label pill / initial
 * avatars / arrows / dots are forced maroon/gold.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Blocks\CategoryGridThumbnails;
use PHPUnit\Framework\TestCase;

class CategoryGridThumbnailsTest extends TestCase {

	public function test_slug_from_card() {
		$this->assertSame(
			'literature',
			CategoryGridThumbnails::slug_from_card( '<a href="https://example.com/product-category/literature/">x</a>' )
		);
		$this->assertSame(
			'e-books',
			CategoryGridThumbnails::slug_from_card( "<a href='https://example.com/product-category/e-books/?orderby=date'>x</a>" )
		);
		$this->assertSame(
			'tripitaka',
			CategoryGridThumbnails::slug_from_card( '<a href="https://example.com/?product_cat=tripitaka">x</a>' )
		);
		$this->assertSame( '', CategoryGridThumbnails::slug_from_card( '<a href="/shop/">x</a>' ) );
		$this->assertSame( '', CategoryGridThumbnails::slug_from_card( '' ) );
	}

	public function test_replace_card_image_swaps_src_and_drops_srcset() {
		$card = '<article class="saas-category-card"><a href="/product-category/literature/">'
			. '<span class="saas-category-card__image"><img src="https://example.com/cover.jpg" srcset="https://example.com/cover-300.jpg 300w" sizes="300px" alt="Old" loading="lazy" /></span>'
			. '<span class="saas-category-card__name">Literature</span></a></article>';
		$out  = CategoryGridThumbnails::replace_card_image( $card, 'https://example.com/cat.jpg', 'Literature' );
		$this->assertStringContainsString( 'src="https://example.com/cat.jpg"', $out );
		$this->assertStringContainsString( 'alt="Literature"', $out );
		$this->assertStringNotContainsString( 'cover.jpg', $out );
		$this->assertStringNotContainsString( 'srcset', $out );
		$this->assertStringNotContainsString( 'sizes=', $out );
		// Empty URL leaves the rendered product image (fallback).
		$this->assertSame( $card, CategoryGridThumbnails::replace_card_image( $card, '' ) );
	}

	public function test_replace_card_image_swaps_placeholder() {
		$card = '<article class="saas-category-card"><span class="saas-category-card__image">'
			. '<span class="saas-category-card__placeholder" aria-hidden="true">L</span></span></article>';
		$out  = CategoryGridThumbnails::replace_card_image( $card, 'https://example.com/cat.jpg', 'Literature' );
		$this->assertStringContainsString( '<img src="https://example.com/cat.jpg" alt="Literature"', $out );
		$this->assertStringNotContainsString( 'saas-category-card__placeholder', $out );
	}

	public function test_render_uses_term_thumbnail_with_product_fallback() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Blocks/CategoryGridThumbnails.php' );
		$this->assertStringContainsString( "'saas/category-grid'", $src );
		$this->assertStringContainsString( "get_term_meta( (int) \$term->term_id, 'thumbnail_id', true )", $src );
		$this->assertStringContainsString( 'wp_get_attachment_image_url( $thumb_id, $size )', $src );
		// No thumbnail -> original card untouched (product fallback).
		$this->assertStringContainsString( 'if ( null === $cache[ $slug ] )', $src );
		$plugin = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/Plugin.php' );
		$this->assertStringContainsString( 'new CategoryGridThumbnails()', $plugin );
	}

	public function test_testimonial_palette_maroon_gold_no_blue() {
		$css = CategoryGridThumbnails::testimonial_palette_css();
		$this->assertStringContainsString( '.saas-testimonials__label', $css );
		$this->assertStringContainsString( '.saas-testimonial-card__avatar--initial', $css );
		$this->assertStringContainsString( '#8E2A3C', $css );
		$this->assertStringContainsString( '#6E1F2E', $css );
		$this->assertStringContainsString( '#C9A227', $css );
		// Old block blue defaults must not survive.
		$this->assertStringNotContainsString( '#174ea6', $css );
		$this->assertStringNotContainsString( '#eef4ff', $css );
		$this->assertStringNotContainsString( '#102344', $css );
	}
}
