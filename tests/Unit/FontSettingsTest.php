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
		$this->assertSame(
			'site-editor.php?postType=wp_template&postId=saas-storefront%2F%2Ffront-page&canvas=edit',
			FontSettings::front_page_editor_url( 'saas-storefront' )
		);
	}
}
