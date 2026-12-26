<?php
/**
 * Shopeyai Content Grid block (v1.20.251): owner can add /
 * modify grid items easily. Sanitization, grid default.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Blocks\ContentGridBlock;
use PHPUnit\Framework\TestCase;

class ContentGridBlockTest extends TestCase {

	public function test_url_sanitization() {
		$this->assertSame( 'https://example.com/a.jpg', ContentGridBlock::sanitize_url( 'https://example.com/a.jpg' ) );
		$this->assertSame( '/project/', ContentGridBlock::sanitize_url( '/project/' ) );
		$this->assertSame( '', ContentGridBlock::sanitize_url( 'javascript:alert(1)' ) );
	}

	public function test_render_grid_default_escapes() {
		$block = new ContentGridBlock();
		$html  = $block->render(
			array(
				'heading' => 'Our Projects',
				'columns' => 9,
				'items'   => array(
					array( 'image' => 'javascript:alert(1)', 'icon' => '📚', 'title' => '<b>Project</b> One', 'text' => 'Text', 'linkText' => 'View', 'linkUrl' => '/project/' ),
					array( 'title' => '', 'text' => '' ),
				),
			)
		);
		$this->assertStringContainsString( 'esm-content-grid--grid', $html );
		$this->assertStringContainsString( 'esm-content-grid--cols-4', $html );
		$this->assertStringContainsString( 'Our Projects', $html );
		$this->assertStringContainsString( 'href="/project/"', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( '<b>Project</b>', $html );
		$this->assertSame( '', $block->render( array( 'items' => array() ) ) );
	}

	public function test_editor_add_modify_ux_and_generic() {
		$root = dirname( __DIR__, 2 );
		$js   = file_get_contents( $root . '/assets/js/content-grid-block.js' );
		$this->assertStringContainsString( 'shopeyai/content-grid', $js );
		$this->assertStringContainsString( 'Add Item', $js );
		$this->assertStringContainsString( 'Modify item', $js );
		$php = file_get_contents( $root . '/modules/Blocks/ContentGridBlock.php' );
		$this->assertStringNotContainsString( 'kalyanmitra', strtolower( $php . $js ) );
	}
}
