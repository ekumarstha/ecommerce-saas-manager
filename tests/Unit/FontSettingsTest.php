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
		// No blank gap above the fixed header: the whole title
		// wrapper is hidden and canvas/chrome spacing is zeroed.
		$this->assertStringContainsString( '.editor-visual-editor__post-title-wrapper', $js );
		$this->assertStringContainsString( '.editor-styles-wrapper{margin:0!important;padding:0!important;min-height:0!important}', $js );
		$this->assertStringContainsString( '.esm-home-preview{position:relative;margin:0!important;padding:0!important', $js );
		// No gap around the fixed footer either.
		$this->assertStringContainsString( 'margin-bottom:0!important;padding-top:0!important;padding-bottom:0!important', $js );
		$this->assertStringContainsString( '.esm-home-preview-footer{margin:0!important;padding:0!important}', $js );
		// Gutenberg's 40vh typewriter ::after on the canvas
		// wrapper is the blank band below the pinned footer.
		$this->assertStringContainsString( '.editor-styles-wrapper::after{content:none!important;display:none!important;height:0!important', $js );
		$this->assertStringContainsString( '.block-editor-writing-flow__click-redirect{display:none!important', $js );
		// Footer is pinned as the canvas's last element.
		$this->assertStringContainsString( 'f.nextSibling!==null', $js );
		$this->assertStringContainsString( 'wrap.appendChild(f)', $js );
	}

	public function test_is_front_page_template_request() {
		$this->assertTrue( FontSettings::is_front_page_template_request( array( 'p' => '/wp_template/myecommercey-sports//front-page' ) ) );
		$this->assertTrue( FontSettings::is_front_page_template_request( array( 'postType' => 'wp_template', 'postId' => 'saas-storefront//front-page' ) ) );
		$this->assertFalse( FontSettings::is_front_page_template_request( array( 'p' => '/wp_template/myecommercey-sports//index' ) ) );
		$this->assertFalse( FontSettings::is_front_page_template_request( array() ) );
	}

	public function test_sanitize_global_whitelists_and_clamps() {
		$settings = FontSettings::sanitize_global(
			array(
				'enabled'        => true,
				'colors_enabled' => 'false',
				'primary'        => '#ABC',
				'accent'         => 'red;evil',
				'content_width'  => 5000,
				'corner_radius'  => -5,
				'button_style'   => 'triangle',
				'sticky_header'  => 1,
			)
		);
		$this->assertTrue( $settings['enabled'] );
		$this->assertFalse( $settings['colors_enabled'] );
		$this->assertSame( '#aabbcc', $settings['primary'] );
		$this->assertSame( '#ef233c', $settings['accent'] );
		$this->assertSame( 1400, $settings['content_width'] );
		$this->assertSame( 0, $settings['corner_radius'] );
		$this->assertSame( 'rounded', $settings['button_style'] );
		$this->assertTrue( $settings['sticky_header'] );
	}

	public function test_global_css_master_toggle_and_sections() {
		$fonts = FontSettings::sanitize(
			array( 'heading' => 'poppins', 'body' => 'inter', 'size' => 17, 'weight' => 800 )
		);
		// Master off: nothing applies.
		$this->assertSame( '', FontSettings::global_css( FontSettings::sanitize_global( array() ), $fonts ) );
		// Master + colors + fonts + layout on.
		$css = FontSettings::global_css(
			FontSettings::sanitize_global(
				array(
					'enabled'        => true,
					'primary'        => '#123456',
					'button_style'   => 'pill',
					'sticky_header'  => true,
					'link_underline' => true,
				)
			),
			$fonts
		);
		$this->assertStringContainsString( '--esm-primary:#123456', $css );
		$this->assertStringContainsString( "'Poppins'", $css );
		$this->assertStringContainsString( 'border-radius:999px', $css );
		$this->assertStringContainsString( 'position:sticky', $css );
		$this->assertStringContainsString( 'text-decoration:underline', $css );
		// Fonts toggle off: colors stay, fonts go.
		$css = FontSettings::global_css(
			FontSettings::sanitize_global( array( 'enabled' => true, 'fonts_enabled' => false ) ),
			$fonts
		);
		$this->assertStringContainsString( '--esm-primary:', $css );
		$this->assertStringNotContainsString( "'Poppins'", $css );
	}

	public function test_global_default_mode_applies_nothing_custom_mode_chooses_each() {
		$fonts = FontSettings::sanitize( array() );
		// Default settings: theme default, nothing overridden,
		// even if colors / custom CSS values are present.
		$default = FontSettings::sanitize_global(
			array(
				'mode'               => 'default',
				'primary'            => '#123456',
				'custom_css_enabled' => true,
				'custom_css'         => '.x{color:red}',
			)
		);
		$this->assertSame( 'default', $default['mode'] );
		$this->assertFalse( $default['enabled'] );
		$this->assertSame( '', FontSettings::global_css( $default, $fonts ) );
		// Legacy enabled flag still maps to custom mode.
		$this->assertSame( 'custom', FontSettings::sanitize_global( array( 'enabled' => true ) )['mode'] );
		$this->assertSame( 'default', FontSettings::sanitize_global( array( 'mode' => 'bogus' ) )['mode'] );

		// Custom mode: each color chosen on its own toggle.
		$css = FontSettings::global_css(
			FontSettings::sanitize_global(
				array(
					'mode'                      => 'custom',
					'primary'                   => '#111111',
					'text'                      => '#222222',
					'background'                => '#333333',
					'background_enabled'        => false,
					'header_background'         => '#444444',
					'header_background_enabled' => true,
					'header_text'               => '#555555',
					'header_text_enabled'       => true,
					'footer_background'         => '#666666',
					'footer_background_enabled' => true,
					'footer_text'               => '#777777',
					'footer_text_enabled'       => true,
					'fonts_enabled'             => false,
					'layout_enabled'            => false,
				)
			),
			$fonts
		);
		$this->assertStringContainsString( '--esm-primary:#111111', $css );
		$this->assertStringContainsString( 'body{color:#222222;}', $css );
		// Background toggle off: theme default background stays.
		$this->assertStringNotContainsString( '#333333', $css );
		$this->assertStringContainsString( '.saas-site-header', $css );
		$this->assertStringContainsString( 'background-color:#444444!important', $css );
		$this->assertStringContainsString( 'color:#555555!important', $css );
		$this->assertStringContainsString( '.saas-site-footer', $css );
		$this->assertStringContainsString( 'background-color:#666666!important', $css );
		$this->assertStringContainsString( 'color:#777777!important', $css );

		// Settings saved before header/footer existed: those
		// stay theme default, saved colors keep applying.
		$css = FontSettings::global_css(
			FontSettings::sanitize_global( array( 'enabled' => true, 'primary' => '#123456' ) ),
			$fonts
		);
		$this->assertStringContainsString( '--esm-primary:#123456', $css );
		$this->assertStringNotContainsString( '--esm-header-background', $css );
		$this->assertStringNotContainsString( '--esm-footer-background', $css );
	}

	public function test_global_custom_css_per_store_sanitized() {
		$fonts = FontSettings::sanitize( array() );
		$dirty = ".hero > h1 { color: red; }\n</style><script>alert(1)</script>"
			. "@import url(https://evil.example/x.css);"
			. ".x{background:url(javascript:alert(1));width:expression(alert(1))}";
		$clean = FontSettings::sanitize_custom_css( $dirty );
		$this->assertStringContainsString( '.hero > h1', $clean );
		$this->assertStringNotContainsString( '</style', $clean );
		$this->assertStringNotContainsString( '<script', $clean );
		$this->assertStringNotContainsString( '@import', $clean );
		$this->assertStringNotContainsString( 'javascript:', $clean );
		$this->assertStringNotContainsString( 'expression(', $clean );

		// Applies in custom mode when its toggle is on, last.
		$css = FontSettings::global_css(
			FontSettings::sanitize_global(
				array(
					'mode'               => 'custom',
					'colors_enabled'     => false,
					'fonts_enabled'      => false,
					'layout_enabled'     => false,
					'custom_css_enabled' => true,
					'custom_css'         => '.my-store{color:#abcdef}',
				)
			),
			$fonts
		);
		$this->assertStringContainsString( '.my-store{color:#abcdef}', $css );
		// Toggle off: stored but not applied.
		$css = FontSettings::global_css(
			FontSettings::sanitize_global(
				array(
					'mode'           => 'custom',
					'colors_enabled' => false,
					'fonts_enabled'  => false,
					'layout_enabled' => false,
					'custom_css'     => '.my-store{color:#abcdef}',
				)
			),
			$fonts
		);
		$this->assertStringNotContainsString( '.my-store', $css );
	}

	public function test_global_tab_script_ships_with_editor() {
		$js = file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/global-settings-editor.js' );
		$this->assertStringContainsString( "textContent = 'Global'", $js );
		// Colors grouped like the store: Site / Header / Footer /
		// Buttons group panels, not one flat Global Colors list.
		$this->assertStringContainsString( 'COLOR_GROUPS', $js );
		$this->assertStringContainsString( 'COLOR_GROUPS.map( colorGroupPanel )', $js );
		$this->assertStringContainsString( "title: 'Site'", $js );
		$this->assertStringContainsString( "title: 'Header'", $js );
		$this->assertStringContainsString( "title: 'Footer'", $js );
		$this->assertStringContainsString( "title: 'Buttons'", $js );
		$this->assertStringNotContainsString( 'Global Colors', $js );
		// Header behavior lives in the Header group and button
		// shape in the Buttons group.
		$this->assertStringContainsString( 'groupExtras', $js );
		$this->assertStringContainsString( "'sticky_header', 'Sticky header'", $js );
		$this->assertStringContainsString( "'button_style'", $js );
		// Default vs choose-my-own, each color own toggle,
		// header/footer/background, per-store custom CSS.
		$this->assertStringContainsString( 'Use default settings', $js );
		$this->assertStringContainsString( 'Choose my own', $js );
		$this->assertStringContainsString( 'Theme color', $js );
		$this->assertStringContainsString( "'header_background', 'Background color'", $js );
		$this->assertStringContainsString( "'footer_background', 'Background color'", $js );
		$this->assertStringContainsString( 'Custom CSS', $js );
		$this->assertStringContainsString( 'custom_css_enabled', $js );
		$this->assertStringContainsString( 'esm_global_settings_save', $js );
		// Sidebar markup changed across WP versions: detection
		// must cover the new Tabs component + a fallback row so
		// the Global tab always shows after Block.
		$this->assertStringContainsString( '.components-tabs__tablist', $js );
		$this->assertStringContainsString( '[role="tablist"]', $js );
		$this->assertStringContainsString( 'esm-global-tab-row', $js );
		$this->assertStringContainsString( 'findInspectorTabs', $js );
		$php = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Design/FontSettings.php' );
		$this->assertStringContainsString( 'maybe_enqueue_global_settings', $php );
		$this->assertStringContainsString( 'ajax_save_global_settings', $php );
	}

	public function test_global_header_style_dropdown_sanitizes() {
		// Header design slug: header-01..50 only, '' = template
		// default; anything else sanitizes to ''.
		$this->assertSame( 'header-01', FontSettings::sanitize_header_style( 'header-01' ) );
		$this->assertSame( 'header-50', FontSettings::sanitize_header_style( ' Header-50 ' ) );
		foreach ( array( '', 'header-00', 'header-51', 'header-1', 'bogus', null, array() ) as $bad ) {
			$this->assertSame( '', FontSettings::sanitize_header_style( $bad ) );
		}
		$this->assertSame( '', FontSettings::global_defaults()['header_style'] );
		$this->assertSame(
			'header-22',
			FontSettings::sanitize_global( array( 'header_style' => 'header-22' ) )['header_style']
		);
		$this->assertSame(
			'',
			FontSettings::sanitize_global( array( 'header_style' => 'evil' ) )['header_style']
		);
		// JS regression guard: Header group dropdown with the
		// template-default choice + canvas class-swap preview,
		// PHP writes the Storefront option on custom-mode save.
		$js = file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/global-settings-editor.js' );
		$this->assertStringContainsString( "label: 'Header style'", $js );
		$this->assertStringContainsString( "'Template default'", $js );
		$this->assertStringContainsString( 'applyHeaderStylePreview', $js );
		$php = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Design/FontSettings.php' );
		$this->assertStringContainsString( "update_option( 'saas_storefront_header_style'", $php );
		$this->assertStringContainsString( "delete_option( 'saas_storefront_header_style' )", $php );
	}
}
