<?php
/**
 * Preview purchase + product-grid count + block palette
 * (v1.20.252): a Draft/Coming soon store stays hidden from
 * the public, but preview-unlocked (share-password cookie /
 * preview link / owner login) and logged-in visitors can add
 * to cart and check out; a product grid set above 8 shows
 * that many products; testimonial/video/content-grid blocks
 * use the fixed maroon/gold palette, not blue theme presets.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Blocks\ProductGridCount;
use PHPUnit\Framework\TestCase;

class PreviewPurchaseGridPaletteTest extends TestCase {

	public function test_purchasable_allows_preview_and_logged_in() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/WebsiteProvisioningService.php' );
		// Purchase gate goes through visitor_can_purchase, not a
		// blanket non-public block.
		$this->assertStringContainsString( 'function visitor_can_purchase', $src );
		$this->assertStringContainsString(
			'return ( ! $store || $this->visitor_can_purchase( $store ) ) ? $purchasable : false;',
			$src
		);
		$this->assertStringContainsString(
			'if ( $store && ! $this->visitor_can_purchase( $store )',
			$src
		);
		$this->assertStringNotContainsString(
			'return $this->safe_non_public_store() ? false : $purchasable;',
			$src
		);
		// Preview (password cookie / link / owner) or logged-in.
		$this->assertStringContainsString( 'return $this->visitor_can_preview( $store )', $src );
		$this->assertStringContainsString( "function_exists( 'is_user_logged_in' ) && is_user_logged_in()", $src );
		// Only Draft/preview stores; suspended/deleted stay blocked.
		$this->assertStringContainsString( "in_array( \$status, array( 'preview', 'draft' ), true )", $src );
		// Coming soon itself is untouched: public still gated.
		$this->assertStringContainsString( "add_filter( 'woocommerce_coming_soon_exclude'", $src );
		$this->assertStringContainsString( 'function guard_preview_storefront', $src );
	}

	public function test_product_grid_extra_count() {
		$this->assertSame( 0, ProductGridCount::extra_count( array() ) );
		$this->assertSame( 0, ProductGridCount::extra_count( array( 'productCount' => 8 ) ) );
		$this->assertSame( 0, ProductGridCount::extra_count( array( 'productCount' => 4 ) ) );
		$this->assertSame( 4, ProductGridCount::extra_count( array( 'productCount' => 12 ) ) );
		$this->assertSame( 40, ProductGridCount::extra_count( array( 'productCount' => 99 ) ) );
		// Already-rendered cards count: no double top-up if the
		// blocks plugin honours productCount itself later.
		$this->assertSame( 0, ProductGridCount::extra_count( array( 'productCount' => 12 ), 12 ) );
		$this->assertSame( 2, ProductGridCount::extra_count( array( 'productCount' => 12 ), 10 ) );
		// Wired in Plugin bootstrap; bundled book patterns ask 12.
		$plugin = file_get_contents( dirname( __DIR__, 2 ) . '/includes/Core/Plugin.php' );
		$this->assertStringContainsString( 'new ProductGridCount()', $plugin );
		$home = file_get_contents( dirname( __DIR__, 2 ) . '/templates/book-org/patterns/homepage.html' );
		$this->assertStringContainsString( '"productCount":12', $home );
	}

	public function test_block_css_maroon_gold_no_blue_presets() {
		foreach ( array( 'testimonial-widget', 'video-widget', 'content-grid' ) as $name ) {
			$css = file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/' . $name . '.css' );
			$this->assertStringContainsString( '#8E2A3C', $css, $name );
			$this->assertStringContainsString( '#6E1F2E', $css, $name );
			$this->assertStringContainsString( '#C9A227', $css, $name );
			$this->assertStringNotContainsString( 'preset--color--primary', $css, $name );
			$this->assertStringNotContainsString( 'preset--color--secondary', $css, $name );
			$this->assertStringNotContainsString( 'preset--color--accent', $css, $name );
		}
		$testimonial = file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/testimonial-widget.css' );
		$this->assertStringContainsString(
			'.esm-testimonial-widget__avatar--initials{display:inline-flex;align-items:center;justify-content:center;background:linear-gradient(135deg,var(--esm-test-primary),var(--esm-test-deep))',
			$testimonial
		);
		$this->assertStringContainsString(
			'.esm-testimonial-widget__dots button.is-active{background:var(--esm-test-primary)}',
			$testimonial
		);
	}
}
