<?php
/**
 * Shopeyai Testimonial Widget block (v1.20.251): add
 * testimonial -> nice card grid (default), slider/list.
 * Sanitization, stars, avatar initials, generic defaults.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Blocks\TestimonialWidgetBlock;
use PHPUnit\Framework\TestCase;

class TestimonialWidgetBlockTest extends TestCase {

	public function test_rating_and_initials() {
		$this->assertSame(5, TestimonialWidgetBlock::sanitize_rating( 9 ) );
		$this->assertSame(1, TestimonialWidgetBlock::sanitize_rating( 0 ) );
		$this->assertSame(4, TestimonialWidgetBlock::sanitize_rating( 4 ) );
		$this->assertSame( 'JD', TestimonialWidgetBlock::initials( 'Jane Doe' ) );
		$this->assertSame( 'J', TestimonialWidgetBlock::initials( 'Jane' ) );
		$this->assertSame( '?', TestimonialWidgetBlock::initials( '' ) );
	}

	public function test_url_sanitization() {
		$this->assertSame( 'https://example.com/a.jpg', TestimonialWidgetBlock::sanitize_url( 'https://example.com/a.jpg' ) );
		$this->assertSame( '/contact/', TestimonialWidgetBlock::sanitize_url( '/contact/' ) );
		$this->assertSame( '', TestimonialWidgetBlock::sanitize_url( 'javascript:alert(1)' ) );
		$this->assertSame( '', TestimonialWidgetBlock::sanitize_url( 'data:image/png;base64,x' ) );
	}

	public function test_render_grid_default_escapes_and_stars() {
		$block = new TestimonialWidgetBlock();
		$html  = $block->render(
			array(
				'heading'      => '<script>alert(1)</script>Testimonials',
				'testimonials' => array(
					array( 'quote' => '<b>Great</b> books', 'name' => 'Jane Doe', 'role' => 'Reader, Boston', 'rating' => 5, 'photo' => 'javascript:alert(1)' ),
					array( 'quote' => '', 'name' => '', 'role' => '', 'rating' => 5 ),
				),
				'ctaText'      => 'Read more',
				'ctaUrl'       => 'javascript:alert(1)',
			)
		);
		$this->assertStringContainsString( 'esm-testimonial-widget--grid', $html );
		$this->assertStringContainsString( 'esm-testimonial-widget--style-cards', $html );
		$this->assertStringContainsString( 'esm-testimonial-widget--cols-3', $html );
		$this->assertStringContainsString( '5 out of 5 stars', $html );
		$this->assertStringContainsString( '>JD<', $html );
		$this->assertStringContainsString( 'Reader, Boston', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( '<b>Great</b>', $html );
		$this->assertSame( '', $block->render( array( 'testimonials' => array() ) ) );
	}

	public function test_editor_ux_and_generic_defaults() {
		$root = dirname( __DIR__, 2 );
		$js   = file_get_contents( $root . '/assets/js/testimonial-widget-block.js' );
		$this->assertStringContainsString( 'shopeyai/testimonial-widget', $js );
		$this->assertStringContainsString( 'Add Testimonial', $js );
		$this->assertStringContainsString( "layout: { type: 'string', default: 'grid' }", $js );
		$php = file_get_contents( $root . '/modules/Blocks/TestimonialWidgetBlock.php' );
		$this->assertStringNotContainsString( 'kalyanmitra', strtolower( $php . $js ) );
	}
}
