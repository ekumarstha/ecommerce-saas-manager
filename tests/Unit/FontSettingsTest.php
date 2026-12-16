<?php
/**
 * Unit tests for store font settings.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Design\FontSettings;
use PHPUnit\Framework\TestCase;

/**
 * FontSettings pure-logic tests.
 */
class FontSettingsTest extends TestCase {

	public function test_sanitize_whitelists_and_clamps() {
		$settings = FontSettings::sanitize(
			array(
				'heading' => 'poppins',
				'body'    => 'not-a-font',
				'size'    => 99,
				'weight'  => 123,
			)
		);
		$this->assertSame( 'poppins', $settings['heading'] );
		$this->assertSame( 'theme', $settings['body'] );
		$this->assertSame( 20, $settings['size'] );
		$this->assertSame( 700, $settings['weight'] );
	}

	public function test_theme_default_produces_no_css() {
		$this->assertSame( '', FontSettings::theme_css( FontSettings::sanitize( array() ) ) );
		$this->assertSame( '', FontSettings::google_fonts_url( FontSettings::sanitize( array() ) ) );
	}

	public function test_css_applies_heading_and_body() {
		$settings = FontSettings::sanitize(
			array(
				'heading' => 'playfair-display',
				'body'    => 'inter',
				'size'    => 17,
				'weight'  => 800,
			)
		);
		$css = FontSettings::theme_css( $settings );
		$this->assertStringContainsString( '--wp--preset--font-family--body:', $css );
		$this->assertStringContainsString( '--wp--preset--font-family--heading:', $css );
		$this->assertStringContainsString( "'Inter'", $css );
		$this->assertStringContainsString( "'Playfair Display'", $css );
		$this->assertStringContainsString( 'font-size:17px', $css );
		$this->assertStringContainsString( 'font-weight:800', $css );
		$url = FontSettings::google_fonts_url( $settings );
		$this->assertStringContainsString( 'family=Playfair+Display', $url );
		$this->assertStringContainsString( 'family=Inter', $url );
	}

	public function test_front_page_editor_url() {
		// Assigned Home page: Gutenberg page (block) editor.
		$this->assertSame(
			'post.php?post=53&action=edit',
			FontSettings::front_page_editor_url( 'myecommercey-sports', 53 )
		);
		// No Home page assigned: front-page template fallback.
		$this->assertSame(
			'site-editor.php?canvas=edit&p=%2Fwp_template%2Fsaas-storefront%2F%2Ffront-page',
			FontSettings::front_page_editor_url( 'saas-storefront' )
		);
	}

	public function test_home_preview_only_for_assigned_home_page() {
		$this->assertTrue( FontSettings::is_home_preview_request( 53, 53, 'page' ) );
		$this->assertFalse( FontSettings::is_home_preview_request( 54, 53, 'page' ) );
		$this->assertFalse( FontSettings::is_home_preview_request( 53, 53, 'post' ) );
		$this->assertFalse( FontSettings::is_home_preview_request( 0, 0, 'page' ) );
	}

	public function test_template_part_markup_header_footer_only() {
		$this->assertSame(
			'<!-- wp:template-part {"slug":"header","tagName":"header"} /-->',
			FontSettings::template_part_markup( 'header' )
		);
		$this->assertSame(
			'<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
			FontSettings::template_part_markup( 'footer' )
		);
		$this->assertSame( '', FontSettings::template_part_markup( 'sidebar' ) );
	}

	public function test_preview_html_clean_strips_scripts() {
		$clean = FontSettings::preview_html_clean(
			'<header onclick="x()"><script>alert(1)</script><a href="/">Home</a></header>'
		);
		$this->assertStringNotContainsString( '<script', $clean );
		$this->assertStringNotContainsString( 'onclick', $clean );
		$this->assertStringContainsString( '>Home</a>', $clean );
	}

	public function test_home_preview_js_pins_locked_chrome() {
		$js = FontSettings::home_preview_js( '{"header":"<header>H</header>","footer":"<footer>F</footer>","headerLabel":"Header","footerLabel":"Footer"}' );
		$this->assertStringContainsString( 'iframe[name="editor-canvas"]', $js );
		$this->assertStringContainsString( 'esm-home-preview-header', $js );
		$this->assertStringContainsString( 'esm-home-preview-footer', $js );
		$this->assertStringContainsString( 'pointer-events:none', $js );
		$this->assertStringContainsString( '.editor-post-title{display:none', $js );
	}

	public function test_is_front_page_template_request() {
		$this->assertTrue( FontSettings::is_front_page_template_request( array( 'p' => '/wp_template/myecommercey-sports//front-page' ) ) );
		$this->assertTrue( FontSettings::is_front_page_template_request( array( 'postType' => 'wp_template', 'postId' => 'saas-storefront//front-page' ) ) );
		$this->assertFalse( FontSettings::is_front_page_template_request( array( 'p' => '/wp_template/myecommercey-sports//index' ) ) );
		$this->assertFalse( FontSettings::is_front_page_template_request( array() ) );
	}
}
