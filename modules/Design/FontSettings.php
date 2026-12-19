<?php
/**
 * Store font settings (v1.20.96): Appearance > Fonts opens a
 * simple settings form (heading font, body font, base size,
 * heading weight, live preview) instead of the WordPress font
 * library, and saving applies the fonts to the store theme
 * frontend + block editor. Appearance > Editor opens the
 * Home page directly in the Gutenberg page (block) editor,
 * where the homepage blocks actually live; the front-page
 * template only holds a post-content placeholder. That
 * editor shows a real home preview: the store's actual
 * header and footer template parts are rendered fixed
 * (locked, not editable) above and below the editable
 * Home blocks, like the live homepage. The editor sidebar
 * also gets a Global tab (next to Page / Block): the owner
 * either uses the default (theme) settings or chooses their
 * own — theme color, font color, background, header and
 * footer colors each on its own toggle, plus fonts, layout
 * and per-store custom CSS. Changes preview live in the
 * canvas and, once saved, apply site-wide on that store
 * only (settings are stored per subsite).
 *
 * Store subsites only; the main site and Network Admin keep the
 * stock WordPress menus.
 *
 * @package EcommerceSaasManager\Modules\Design
 */

namespace EcommerceSaasManager\Modules\Design;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Font settings form + theme application for store owners.
 */
final class FontSettings {

	const PAGE_SLUG = 'esm-fonts';
	const OPTION    = 'esm_store_fonts';
	const GLOBAL_OPTION = 'esm_global_design';

	/**
	 * Curated font catalog: key => [label, CSS stack, Google family or ''].
	 * 'theme' = keep the theme default (no override).
	 *
	 * @return array<string,array{0:string,1:string,2:string}>
	 */
	public static function catalog() {
		return array(
			'theme'            => array( 'Theme default', '', '' ),
			'inter'            => array( 'Inter', "'Inter', -apple-system, 'Segoe UI', Roboto, Arial, sans-serif", 'Inter:wght@400;500;600;700;800' ),
			'poppins'          => array( 'Poppins', "'Poppins', 'Segoe UI', Arial, sans-serif", 'Poppins:wght@400;500;600;700;800' ),
			'montserrat'       => array( 'Montserrat', "'Montserrat', 'Segoe UI', Arial, sans-serif", 'Montserrat:wght@400;500;600;700;800' ),
			'roboto'           => array( 'Roboto', "'Roboto', 'Segoe UI', Arial, sans-serif", 'Roboto:wght@400;500;700' ),
			'open-sans'        => array( 'Open Sans', "'Open Sans', 'Segoe UI', Arial, sans-serif", 'Open+Sans:wght@400;500;600;700;800' ),
			'lato'             => array( 'Lato', "'Lato', 'Segoe UI', Arial, sans-serif", 'Lato:wght@400;700;900' ),
			'raleway'          => array( 'Raleway', "'Raleway', 'Segoe UI', Arial, sans-serif", 'Raleway:wght@400;500;600;700;800' ),
			'oswald'           => array( 'Oswald', "'Oswald', 'Arial Narrow', Arial, sans-serif", 'Oswald:wght@400;500;600;700' ),
			'bebas-neue'       => array( 'Bebas Neue', "'Bebas Neue', 'Arial Narrow', Arial, sans-serif", 'Bebas+Neue' ),
			'playfair-display' => array( 'Playfair Display', "'Playfair Display', Georgia, 'Times New Roman', serif", 'Playfair+Display:wght@400;500;600;700;800' ),
			'merriweather'     => array( 'Merriweather', "'Merriweather', Georgia, serif", 'Merriweather:wght@400;700;900' ),
			'lora'             => array( 'Lora', "'Lora', Georgia, serif", 'Lora:wght@400;500;600;700' ),
			'dm-sans'          => array( 'DM Sans', "'DM Sans', 'Segoe UI', Arial, sans-serif", 'DM+Sans:wght@400;500;700' ),
			'work-sans'        => array( 'Work Sans', "'Work Sans', 'Segoe UI', Arial, sans-serif", 'Work+Sans:wght@400;500;600;700;800' ),
			'nunito'           => array( 'Nunito', "'Nunito', 'Segoe UI', Arial, sans-serif", 'Nunito:wght@400;600;700;800' ),
			'quicksand'        => array( 'Quicksand', "'Quicksand', 'Segoe UI', Arial, sans-serif", 'Quicksand:wght@400;500;600;700' ),
			'barlow'           => array( 'Barlow', "'Barlow', 'Segoe UI', Arial, sans-serif", 'Barlow:wght@400;500;600;700;800' ),
			'archivo'          => array( 'Archivo', "'Archivo', 'Segoe UI', Arial, sans-serif", 'Archivo:wght@400;500;600;700;800' ),
			'system'           => array( 'System Sans', "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif", '' ),
			'georgia'          => array( 'Georgia', "Georgia, 'Times New Roman', serif", '' ),
		);
	}

	/**
	 * Sanitize a settings array against the catalog.
	 *
	 * @param mixed $raw Raw input.
	 * @return array{heading:string,body:string,size:int,weight:int}
	 */
	public static function sanitize( $raw ) {
		$raw     = is_array( $raw ) ? $raw : array();
		$catalog = self::catalog();
		$heading = isset( $raw['heading'] ) && isset( $catalog[ $raw['heading'] ] ) ? (string) $raw['heading'] : 'theme';
		$body    = isset( $raw['body'] ) && isset( $catalog[ $raw['body'] ] ) ? (string) $raw['body'] : 'theme';
		$size    = isset( $raw['size'] ) ? (int) $raw['size'] : 16;
		$size    = max( 14, min( 20, $size ) );
		$weight  = isset( $raw['weight'] ) ? (int) $raw['weight'] : 700;
		if ( ! in_array( $weight, array( 400, 500, 600, 700, 800 ), true ) ) {
			$weight = 700;
		}
		return array(
			'heading' => $heading,
			'body'    => $body,
			'size'    => $size,
			'weight'  => $weight,
		);
	}

	/**
	 * Current saved settings.
	 *
	 * @return array{heading:string,body:string,size:int,weight:int}
	 */
	public static function settings() {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Default global design settings for the editor Global tab.
	 * Mode starts on 'default' (theme default settings) so
	 * existing stores do not change on deploy; section toggles
	 * start on so choosing 'custom' previews the full look.
	 *
	 * @return array<string,mixed>
	 */
	public static function global_defaults() {
		return array(
			// 'default' = theme default settings, nothing is
			// overridden. 'custom' = the owner chooses their own
			// colors / fonts / layout / CSS for this store only.
			// 'enabled' mirrors mode === 'custom' for older code.
			'mode'           => 'default',
			'enabled'        => false,
			'colors_enabled' => true,
			// Each color has its own toggle: off = keep the
			// theme default for that part, on = use the chosen
			// color. The original seven default on so stores
			// that already saved global colors keep their look;
			// header/footer are new, so they start off (theme
			// default) until the owner turns each one on.
			'primary'                => '#0866f5',
			'primary_enabled'        => true,
			'accent'                 => '#ef233c',
			'accent_enabled'         => true,
			'background'             => '#ffffff',
			'background_enabled'     => true,
			'text'                   => '#102344',
			'text_enabled'           => true,
			'heading_color'          => '#09285d',
			'heading_color_enabled'  => true,
			'header_background'         => '#ffffff',
			'header_background_enabled' => false,
			'header_text'               => '#102344',
			'header_text_enabled'       => false,
			'footer_background'         => '#09285d',
			'footer_background_enabled' => false,
			'footer_text'               => '#ffffff',
			'footer_text_enabled'       => false,
			'button'                 => '#16a34a',
			'button_enabled'         => true,
			'button_text'            => '#ffffff',
			'button_text_enabled'    => true,
			'fonts_enabled'  => true,
			'layout_enabled' => true,
			'content_width'  => 1200,
			'corner_radius'  => 12,
			'button_style'   => 'rounded',
			// Header design (header-01..50); '' = the template's
			// assigned design. Mirrors the Storefront option
			// saas_storefront_header_style (render_block swap):
			// global_settings() reads it, the Global tab save
			// writes it, so both dropdowns stay in sync.
			'header_style'   => '',
			'sticky_header'  => false,
			'header_shadow'  => false,
			'link_underline' => false,
			// Per-store custom CSS (this user/store only).
			'custom_css_enabled' => false,
			'custom_css'         => '',
		);
	}

	/**
	 * Color keys that each get their own on/off toggle.
	 *
	 * @return string[]
	 */
	public static function global_color_keys() {
		return array(
			'primary',
			'accent',
			'background',
			'text',
			'heading_color',
			'header_background',
			'header_text',
			'footer_background',
			'footer_text',
			'button',
			'button_text',
		);
	}

	/**
	 * Sanitize owner custom CSS for one store. Plain CSS only:
	 * no markup breakout, no @import, no script-bearing values.
	 * Child selectors (>) and media queries stay allowed.
	 *
	 * @param mixed $css Raw CSS.
	 * @return string
	 */
	public static function sanitize_custom_css( $css ) {
		$css = is_scalar( $css ) ? (string) $css : '';
		$css = str_replace( "\0", '', $css );
		// Nothing may break out of the <style> element.
		$css = (string) preg_replace( '#</?\s*(style|script|iframe)[^>]*>#i', '', $css );
		$css = str_replace( '<!--', '', $css );
		// No external imports or script-bearing CSS values.
		$css = (string) preg_replace( '/@import\b[^;{]*(;|\{[^}]*\})/i', '', $css );
		$css = (string) preg_replace( '/expression\s*\(/i', '(', $css );
		$css = (string) preg_replace( '/(javascript|vbscript)\s*:/i', '', $css );
		$css = (string) preg_replace( '/-moz-binding\s*:[^;}]+;?/i', '', $css );
		$css = (string) preg_replace( '/behavior\s*:[^;}]+;?/i', '', $css );
		if ( strlen( $css ) > 20000 ) {
			$css = substr( $css, 0, 20000 );
		}
		return trim( (string) $css );
	}

	/**
	 * Sanitize one hex color, falling back when invalid.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Default hex color.
	 * @return string
	 */
	public static function sanitize_hex( $value, $fallback ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value ) ) {
			if ( 4 === strlen( $value ) ) {
				$value = '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
			}
			return $value;
		}
		return $fallback;
	}

	/**
	 * Sanitize a header design slug: header-01..50, else ''
	 * (the template's assigned design).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_header_style( $value ) {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return preg_match( '/^header-(0[1-9]|[1-4][0-9]|50)$/', $value ) ? $value : '';
	}

	/**
	 * Sanitize global design settings against the defaults.
	 *
	 * @param mixed $raw Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize_global( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::global_defaults();
		$out      = $defaults;
		$toggles  = array( 'enabled', 'colors_enabled', 'fonts_enabled', 'layout_enabled', 'sticky_header', 'header_shadow', 'link_underline', 'custom_css_enabled' );
		foreach ( self::global_color_keys() as $color ) {
			$toggles[] = $color . '_enabled';
		}
		foreach ( $toggles as $toggle ) {
			if ( array_key_exists( $toggle, $raw ) ) {
				$out[ $toggle ] = ! empty( $raw[ $toggle ] ) && 'false' !== $raw[ $toggle ] && '0' !== $raw[ $toggle ];
			}
		}
		foreach ( self::global_color_keys() as $color ) {
			if ( array_key_exists( $color, $raw ) ) {
				$out[ $color ] = self::sanitize_hex( $raw[ $color ], $defaults[ $color ] );
			}
		}
		if ( isset( $raw['content_width'] ) ) {
			$out['content_width'] = max( 900, min( 1400, (int) $raw['content_width'] ) );
		}
		if ( isset( $raw['corner_radius'] ) ) {
			$out['corner_radius'] = max( 0, min( 32, (int) $raw['corner_radius'] ) );
		}
		if ( isset( $raw['button_style'] ) && in_array( $raw['button_style'], array( 'rounded', 'pill', 'square' ), true ) ) {
			$out['button_style'] = (string) $raw['button_style'];
		}
		if ( array_key_exists( 'header_style', $raw ) ) {
			$out['header_style'] = self::sanitize_header_style( $raw['header_style'] );
		}
		if ( array_key_exists( 'custom_css', $raw ) ) {
			$out['custom_css'] = self::sanitize_custom_css( $raw['custom_css'] );
		}
		// Mode and the legacy master toggle always agree:
		// 'default' = theme default settings, nothing applies;
		// 'custom' = the owner chose their own for this store.
		if ( isset( $raw['mode'] ) && in_array( $raw['mode'], array( 'default', 'custom' ), true ) ) {
			$out['mode']    = (string) $raw['mode'];
			$out['enabled'] = 'custom' === $out['mode'];
		} else {
			$out['mode'] = ! empty( $out['enabled'] ) ? 'custom' : 'default';
		}
		return $out;
	}

	/**
	 * True once global settings have been saved for this store.
	 * Before that, legacy font settings apply on their own.
	 *
	 * @return bool
	 */
	public static function global_saved() {
		return false !== get_option( self::GLOBAL_OPTION, false );
	}

	/**
	 * Current global settings. Before the first save the master
	 * toggle mirrors whether custom fonts are already in use,
	 * so the Global tab opens showing the store as it is.
	 *
	 * @return array<string,mixed>
	 */
	public static function global_settings() {
		$saved = get_option( self::GLOBAL_OPTION, false );
		if ( is_array( $saved ) ) {
			$settings = self::sanitize_global( $saved );
		} else {
			$settings = self::global_defaults();
			$fonts    = self::settings();
			$settings['enabled'] = 'theme' !== $fonts['heading'] || 'theme' !== $fonts['body']
				|| 16 !== (int) $fonts['size'] || 700 !== (int) $fonts['weight'];
			$settings['mode']    = $settings['enabled'] ? 'custom' : 'default';
			// Colors/layout have never been saved, so they must not
			// switch on just because fonts already exist.
			$settings['colors_enabled'] = false;
			$settings['layout_enabled'] = false;
		}
		// The Storefront header-style option is the source of
		// truth (its Settings > General dropdown writes the same
		// option), so the Global tab always opens on the design
		// the store actually renders.
		$settings['header_style'] = self::sanitize_header_style(
			get_option( 'saas_storefront_header_style', '' )
		);
		return $settings;
	}

	/**
	 * CSS for the global colors / fonts / layout toggles.
	 * Empty when the master toggle is off.
	 *
	 * @param array $global Sanitized global settings.
	 * @param array $fonts  Sanitized font settings.
	 * @return string
	 */
	public static function global_css( $global, $fonts ) {
		$global = self::sanitize_global( $global );
		if ( empty( $global['enabled'] ) ) {
			return '';
		}
		$css = '';
		if ( ! empty( $global['colors_enabled'] ) ) {
			// Each color applies only when its own toggle is on;
			// off keeps the theme default for that part.
			$on   = static function ( $key ) use ( $global ) {
				return ! empty( $global[ $key . '_enabled' ] );
			};
			$vars = '';
			$var_map = array(
				'primary'           => '--esm-primary',
				'accent'            => '--esm-accent',
				'background'        => '--esm-background',
				'text'              => '--esm-text',
				'heading_color'     => '--esm-heading',
				'header_background' => '--esm-header-background',
				'header_text'       => '--esm-header-text',
				'footer_background' => '--esm-footer-background',
				'footer_text'       => '--esm-footer-text',
				'button'            => '--esm-button',
				'button_text'       => '--esm-button-text',
			);
			foreach ( $var_map as $key => $var ) {
				if ( $on( $key ) ) {
					$vars .= $var . ':' . $global[ $key ] . ';';
				}
			}
			if ( $on( 'primary' ) ) {
				$vars .= '--wp--preset--color--primary:' . $global['primary'] . ';';
			}
			if ( $on( 'accent' ) ) {
				$vars .= '--wp--preset--color--accent:' . $global['accent'] . ';';
			}
			if ( '' !== $vars ) {
				$css .= ':root{' . $vars . '}';
			}
			$body = '';
			if ( $on( 'background' ) ) {
				$body .= 'background-color:' . $global['background'] . '!important;';
			}
			if ( $on( 'text' ) ) {
				$body .= 'color:' . $global['text'] . ';';
			}
			if ( '' !== $body ) {
				$css .= 'body{' . $body . '}';
			}
			if ( $on( 'heading_color' ) ) {
				$css .= 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-site-title{color:' . $global['heading_color'] . '}';
			}
			if ( $on( 'primary' ) ) {
				$css .= 'a{color:' . $global['primary'] . '}';
			}
			if ( $on( 'accent' ) ) {
				$css .= '.price,.woocommerce-Price-amount{color:' . $global['accent'] . '}';
			}
			$header_roots = array(
				'header.wp-block-template-part',
				'.wp-site-blocks>header',
				'.saas-site-header',
				'.saas-site-header .saas-header-main',
				'.saas-site-header .saas-header-menu',
			);
			if ( $on( 'header_background' ) ) {
				$css .= implode( ',', $header_roots )
					. '{background-color:' . $global['header_background'] . '!important}';
			}
			if ( $on( 'header_text' ) ) {
				$selectors = $header_roots;
				foreach ( array( 'header.wp-block-template-part', '.saas-site-header' ) as $root ) {
					$selectors[] = $root . ' a';
					$selectors[] = $root . ' .wp-block-navigation-item__content';
				}
				$css .= implode( ',', $selectors )
					. '{color:' . $global['header_text'] . '!important}';
			}
			$footer_roots = array(
				'footer.wp-block-template-part',
				'.wp-site-blocks>footer',
				'.saas-site-footer',
			);
			if ( $on( 'footer_background' ) ) {
				$css .= implode( ',', $footer_roots )
					. '{background-color:' . $global['footer_background'] . '!important}';
			}
			if ( $on( 'footer_text' ) ) {
				$selectors = $footer_roots;
				foreach ( $footer_roots as $root ) {
					foreach ( array( 'a', 'p', 'li', 'h1', 'h2', 'h3', 'h4' ) as $tag ) {
						$selectors[] = $root . ' ' . $tag;
					}
				}
				$css .= implode( ',', $selectors )
					. '{color:' . $global['footer_text'] . '!important}';
			}
			$button = '';
			if ( $on( 'button' ) ) {
				$button .= 'background-color:' . $global['button'] . '!important;'
					. 'border-color:' . $global['button'] . '!important;';
			}
			if ( $on( 'button_text' ) ) {
				$button .= 'color:' . $global['button_text'] . '!important;';
			}
			if ( '' !== $button ) {
				$css .= '.wp-block-button__link,button[type="submit"],input[type="submit"],.button.alt,.woocommerce a.button.alt'
					. '{' . $button . '}';
			}
		}
		if ( ! empty( $global['fonts_enabled'] ) ) {
			$css .= self::theme_css( self::sanitize( $fonts ) );
		}
		if ( ! empty( $global['layout_enabled'] ) ) {
			$width  = (int) $global['content_width'];
			$radius = (int) $global['corner_radius'];
			if ( 'pill' === $global['button_style'] ) {
				$button_radius = 999;
			} elseif ( 'square' === $global['button_style'] ) {
				$button_radius = 0;
			} else {
				$button_radius = $radius;
			}
			$css .= ':root{--wp--style--global--content-size:' . $width . 'px;--wp--style--global--wide-size:' . ( $width + 200 ) . 'px;--esm-radius:' . $radius . 'px}'
				. '.wp-block-button__link,button[type="submit"],input[type="submit"],.button{border-radius:' . $button_radius . 'px!important}'
				. '.wp-block-image img,.woocommerce ul.products li.product img{border-radius:' . $radius . 'px}';
			if ( ! empty( $global['sticky_header'] ) ) {
				$css .= '.wp-site-blocks>header,header.wp-block-template-part{position:sticky;top:0;z-index:999}';
			}
			if ( ! empty( $global['header_shadow'] ) ) {
				$css .= '.wp-site-blocks>header,header.wp-block-template-part{box-shadow:0 2px 14px rgba(9,40,93,.14)}';
			}
			if ( ! empty( $global['link_underline'] ) ) {
				$css .= 'a{text-decoration:underline;text-underline-offset:2px}';
			}
		}
		// Owner custom CSS for this store only, last so it can
		// override the global choices above.
		if ( ! empty( $global['custom_css_enabled'] ) && '' !== $global['custom_css'] ) {
			$css .= "\n" . $global['custom_css'];
		}
		return $css;
	}

	/**
	 * Editor URL for the homepage: the Gutenberg page (block)
	 * editor for the assigned Home page, so its blocks load and
	 * can be edited directly. Falls back to the front-page
	 * template in the site editor when no Home page is assigned.
	 *
	 * @param string $stylesheet    Active theme stylesheet slug.
	 * @param int    $front_page_id Assigned Home page ID, if any.
	 * @return string Relative admin URL.
	 */
	public static function front_page_editor_url( $stylesheet, $front_page_id = 0 ) {
		$front_page_id = (int) $front_page_id;
		if ( $front_page_id > 0 ) {
			return 'post.php?post=' . $front_page_id . '&action=edit';
		}
		$stylesheet = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $stylesheet );
		return 'site-editor.php?canvas=edit&p=%2Fwp_template%2F' . $stylesheet . '%2F%2Ffront-page';
	}

	/**
	 * True when a site-editor request targets the front-page
	 * template (both the current p= routing and the older
	 * postType/postId routing).
	 *
	 * @param array $request Query parameters.
	 * @return bool
	 */
	public static function is_front_page_template_request( $request ) {
		$request = is_array( $request ) ? $request : array();
		$target  = '';
		if ( isset( $request['p'] ) && is_scalar( $request['p'] ) ) {
			$target = (string) $request['p'];
		} elseif ( isset( $request['postId'] ) && is_scalar( $request['postId'] ) ) {
			$target = (string) $request['postId'];
		}
		$target = trim( str_replace( '\\', '/', urldecode( $target ) ), '/' );
		return (bool) preg_match( '#(^|/)front-page$#', $target );
	}

	/**
	 * Google Fonts CSS URL for the chosen fonts, or '' when none needed.
	 *
	 * @param array $settings Sanitized settings.
	 * @return string
	 */
	public static function google_fonts_url( $settings ) {
		$catalog  = self::catalog();
		$families = array();
		foreach ( array( $settings['heading'], $settings['body'] ) as $key ) {
			if ( isset( $catalog[ $key ] ) && '' !== $catalog[ $key ][2] ) {
				$families[ $catalog[ $key ][2] ] = true;
			}
		}
		if ( ! $families ) {
			return '';
		}
		return 'https://fonts.googleapis.com/css2?family=' . implode( '&family=', array_keys( $families ) ) . '&display=swap';
	}

	/**
	 * CSS that applies the chosen fonts to the theme.
	 *
	 * @param array $settings Sanitized settings.
	 * @return string
	 */
	public static function theme_css( $settings ) {
		$catalog = self::catalog();
		$css     = '';
		$vars    = '';
		if ( 'theme' !== $settings['body'] && isset( $catalog[ $settings['body'] ] ) ) {
			$vars .= '--wp--preset--font-family--body:' . $catalog[ $settings['body'] ][1] . ';';
		}
		if ( 'theme' !== $settings['heading'] && isset( $catalog[ $settings['heading'] ] ) ) {
			$vars .= '--wp--preset--font-family--heading:' . $catalog[ $settings['heading'] ][1] . ';';
		}
		if ( '' !== $vars ) {
			$css .= ':root{' . $vars . '}';
		}
		if ( 'theme' !== $settings['body'] && isset( $catalog[ $settings['body'] ] ) ) {
			$stack = $catalog[ $settings['body'] ][1];
			$css  .= 'body{font-family:' . $stack . '!important;font-size:' . (int) $settings['size'] . 'px}'
				. 'body button,body input,body select,body textarea{font-family:inherit}';
		} elseif ( 16 !== (int) $settings['size'] ) {
			$css .= 'body{font-size:' . (int) $settings['size'] . 'px}';
		}
		if ( 'theme' !== $settings['heading'] && isset( $catalog[ $settings['heading'] ] ) ) {
			$stack = $catalog[ $settings['heading'] ][1];
			$css  .= 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-site-title,'
				. '.woocommerce-loop-product__title,.product_title{font-family:' . $stack . '!important;'
				. 'font-weight:' . (int) $settings['weight'] . '}';
		}
		return $css;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 999 );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_font_library' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_front_page_template' ) );
		// Pages always load the Gutenberg block editor on stores.
		add_filter( 'use_block_editor_for_post_type', array( $this, 'force_block_editor_for_pages' ), 999, 2 );
		add_filter( 'use_block_editor_for_post', array( $this, 'force_block_editor_for_page' ), 999, 2 );
		// Real home preview: fixed header + footer around the
		// editable Home blocks in the Gutenberg canvas.
		add_action( 'enqueue_block_editor_assets', array( $this, 'maybe_enqueue_home_preview' ) );
		// Global tab in the editor sidebar (colors / fonts / layout).
		add_action( 'enqueue_block_editor_assets', array( $this, 'maybe_enqueue_global_settings' ) );
		add_action( 'wp_ajax_esm_global_settings_save', array( $this, 'ajax_save_global_settings' ) );
		// Frontend + block-editor canvas, late so it wins over
		// theme/template CSS printed earlier.
		add_action( 'enqueue_block_assets', array( $this, 'apply_to_theme' ), 999 );
	}

	/**
	 * True on store subsites (not main site / network admin).
	 *
	 * @return bool
	 */
	private function is_store() {
		return ! is_network_admin() && ! is_main_site();
	}

	/**
	 * Appearance > Fonts = this form; Appearance > Editor opens
	 * the Home page in the Gutenberg page (block) editor.
	 */
	public function register_menu() {
		if ( ! $this->is_store() ) {
			return;
		}
		add_submenu_page(
			'themes.php',
			__( 'Fonts', 'ecommerce-saas-manager' ),
			__( 'Fonts', 'ecommerce-saas-manager' ),
			'edit_theme_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		global $submenu;
		if ( ! isset( $submenu['themes.php'] ) || ! is_array( $submenu['themes.php'] ) ) {
			return;
		}
		$editor_url = self::front_page_editor_url( get_stylesheet(), $this->front_page_id() );
		foreach ( $submenu['themes.php'] as $position => $item ) {
			if ( ! is_array( $item ) || ! isset( $item[2] ) ) {
				continue;
			}
			if ( 'font-library.php' === $item[2] ) {
				// Replaced by the Fonts settings form above.
				unset( $submenu['themes.php'][ $position ] );
			} elseif ( is_string( $item[2] ) && 0 === strpos( $item[2], 'site-editor.php' ) ) {
				// Editor click = edit the Home page blocks directly.
				$submenu['themes.php'][ $position ][2] = $editor_url;
			}
		}
	}

	/**
	 * Direct font-library.php visits land on the Fonts form.
	 */
	public function maybe_redirect_font_library() {
		global $pagenow;
		if ( ! $this->is_store() || 'font-library.php' !== $pagenow ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Assigned Home page ID, or 0 when the front page is not a page.
	 *
	 * @return int
	 */
	private function front_page_id() {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return 0;
		}
		return (int) get_option( 'page_on_front' );
	}

	/**
	 * The front-page template only holds a post-content
	 * placeholder, so opening it in the site editor shows no
	 * homepage blocks. Send that request to the Home page in
	 * the Gutenberg page editor instead. Other templates keep
	 * opening in the site editor as normal.
	 */
	public function maybe_redirect_front_page_template() {
		global $pagenow;
		if ( ! $this->is_store() || 'site-editor.php' !== $pagenow ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
		if ( ! self::is_front_page_template_request( $_GET ) ) {
			return;
		}
		$front_page_id = $this->front_page_id();
		if ( $front_page_id <= 0 || ! current_user_can( 'edit_post', $front_page_id ) ) {
			return;
		}
		wp_safe_redirect( admin_url( self::front_page_editor_url( get_stylesheet(), $front_page_id ) ) );
		exit;
	}

	/**
	 * Force the Gutenberg block editor for pages on stores.
	 *
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type        Post type being checked.
	 * @return bool
	 */
	public function force_block_editor_for_pages( $use_block_editor, $post_type ) {
		if ( $this->is_store() && 'page' === $post_type ) {
			return true;
		}
		return $use_block_editor;
	}

	/**
	 * Force the Gutenberg block editor for a page on stores.
	 *
	 * @param bool    $use_block_editor Whether to use the block editor.
	 * @param WP_Post $post             Post being checked.
	 * @return bool
	 */
	public function force_block_editor_for_page( $use_block_editor, $post ) {
		if ( $this->is_store() && is_object( $post ) && isset( $post->post_type ) && 'page' === $post->post_type ) {
			return true;
		}
		return $use_block_editor;
	}

	/**
	 * True only for the assigned Home page in the page editor.
	 *
	 * @param int    $post_id       Post being edited.
	 * @param int    $front_page_id Assigned Home page ID.
	 * @param string $post_type     Post type being edited.
	 * @return bool
	 */
	public static function is_home_preview_request( $post_id, $front_page_id, $post_type ) {
		return (int) $post_id > 0
			&& (int) $post_id === (int) $front_page_id
			&& 'page' === (string) $post_type;
	}

	/**
	 * Template-part block markup for the fixed preview chrome.
	 * Only the header/footer parts the front-page template uses.
	 *
	 * @param string $slug Template part slug.
	 * @return string Block markup, or '' for anything else.
	 */
	public static function template_part_markup( $slug ) {
		if ( 'header' !== $slug && 'footer' !== $slug ) {
			return '';
		}
		return '<!-- wp:template-part {"slug":"' . $slug . '","tagName":"' . $slug . '"} /-->';
	}

	/**
	 * Strip script-bearing markup from rendered preview chrome.
	 * The header/footer are shown locked and inert, so nothing
	 * in them may execute or submit from the editor canvas.
	 *
	 * @param string $html Rendered template-part HTML.
	 * @return string
	 */
	public static function preview_html_clean( $html ) {
		$html = (string) $html;
		$html = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
		$html = preg_replace( '#<iframe\b[^>]*>.*?</iframe>#is', '', $html );
		$html = preg_replace( '#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html );
		return trim( (string) $html );
	}

	/**
	 * Render one fixed preview part (real header/footer, exactly
	 * as the front-page template renders it, including any
	 * owner customizations stored in the template part).
	 *
	 * @param string $slug Template part slug.
	 * @return string HTML, or '' when unavailable.
	 */
	private function render_preview_part( $slug ) {
		$markup = self::template_part_markup( $slug );
		if ( '' === $markup || ! function_exists( 'do_blocks' ) ) {
			return '';
		}
		try {
			return self::preview_html_clean( do_blocks( $markup ) );
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- preview must never break the editor.
			return '';
		}
	}

	/**
	 * Real home preview in the Gutenberg canvas: pin the store's
	 * actual header above and footer below the editable Home
	 * blocks (locked/inert, small "fixed" label), and hide the
	 * editor page title, so editing looks like the live
	 * homepage. The chrome is DOM-only, outside the root block
	 * container, so it is never saved into the Home page.
	 */
	public function maybe_enqueue_home_preview() {
		if ( ! $this->is_store() ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = $screen && isset( $screen->post_type ) ? (string) $screen->post_type : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only editor routing check.
		$post_id = isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		if ( ! self::is_home_preview_request( $post_id, $this->front_page_id(), $post_type ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$header = $this->render_preview_part( 'header' );
		$footer = $this->render_preview_part( 'footer' );
		if ( '' === $header && '' === $footer ) {
			return;
		}
		$data = wp_json_encode(
			array(
				'header'      => $header,
				'footer'      => $footer,
				'headerLabel' => __( 'Header — fixed', 'ecommerce-saas-manager' ),
				'footerLabel' => __( 'Footer — fixed', 'ecommerce-saas-manager' ),
			)
		);
		if ( ! is_string( $data ) || '' === $data ) {
			return;
		}
		wp_register_script( 'esm-home-preview', false, array(), ECOMMERCE_SAAS_MANAGER_VERSION, true );
		wp_enqueue_script( 'esm-home-preview' );
		wp_add_inline_script( 'esm-home-preview', self::home_preview_js( $data ) );
	}

	/**
	 * Editor-canvas script for the fixed header/footer preview.
	 * Handles the iframed canvas (and the non-iframed fallback),
	 * re-pins the chrome after Gutenberg re-renders, and keeps
	 * it locked: inert, unselectable, links/forms never fire.
	 *
	 * @param string $data_json JSON with header/footer HTML + labels.
	 * @return string
	 */
	public static function home_preview_js( $data_json ) {
		// No gap above the fixed header: the editor title is
		// hidden, but its wrapper still occupies a blank band
		// above the preview chrome, so hide the whole wrapper
		// and zero the canvas/chrome margins and padding.
		// No gap below the fixed footer either: Gutenberg's
		// typewriter space is a 40vh ::after on the canvas
		// wrapper (usePaddingAppender), which renders after
		// the pinned footer as a tall blank band, so remove
		// that pseudo-element (and the legacy click-redirect
		// spacer) while the real-home preview is showing.
		$css = '.editor-styles-wrapper{margin:0!important;padding:0!important;min-height:0!important}'
			. '.editor-styles-wrapper::after{content:none!important;display:none!important;height:0!important;min-height:0!important}'
			. '.block-editor-writing-flow__click-redirect{display:none!important;height:0!important;min-height:0!important}'
			. '.editor-post-title{display:none!important}'
			. '.editor-visual-editor__post-title-wrapper,.editor-post-title-wrapper{display:none!important;margin:0!important;padding:0!important;height:0!important;min-height:0!important}'
			. '.editor-styles-wrapper .is-root-container{margin-top:0!important;margin-bottom:0!important;padding-top:0!important;padding-bottom:0!important}'
			. '.esm-home-preview{position:relative;margin:0!important;padding:0!important;pointer-events:none!important;user-select:none;-webkit-user-select:none}'
			. '.esm-home-preview>:first-child{margin-top:0!important;margin-bottom:0!important}'
			. '.esm-home-preview-footer{margin:0!important;padding:0!important}'
			. '.esm-home-preview-footer>:last-child,.esm-home-preview-footer>:last-child>:last-child{margin-bottom:0!important}'
			. '.esm-home-preview *{pointer-events:none!important}'
			. '.esm-home-preview-label{position:absolute;top:8px;left:8px;z-index:30;background:rgba(9,40,93,.88);color:#fff;'
			. 'font:600 11px/1.4 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;padding:3px 9px;border-radius:999px;letter-spacing:.02em}'
			. '.esm-home-preview-footer .esm-home-preview-label{top:auto;bottom:8px}';
		$js  = '(function(){var data=' . $data_json . ';var css=' . wp_json_encode( $css ) . ';'
			. 'function make(doc,kind,html,label){var el=doc.createElement("div");'
			. 'el.className="esm-home-preview esm-home-preview-"+kind;'
			. 'el.setAttribute("contenteditable","false");el.setAttribute("aria-hidden","true");'
			. 'try{el.inert=true;}catch(e){}'
			. 'el.innerHTML=html;'
			. 'var chip=doc.createElement("span");chip.className="esm-home-preview-label";chip.textContent=label;'
			. 'el.appendChild(chip);return el;}'
			. 'function pin(doc){if(!doc||!doc.querySelector){return;}'
			. 'var wrap=doc.querySelector(".editor-styles-wrapper");if(!wrap){return;}'
			. 'var root=wrap.querySelector(".block-editor-block-list__layout.is-root-container")'
			. '||wrap.querySelector(".is-root-container");if(!root){return;}'
			. 'var st=doc.getElementById("esm-home-preview-style");'
			. 'if(!st){st=doc.createElement("style");st.id="esm-home-preview-style";'
			. '(doc.head||wrap).appendChild(st);}'
			. 'if(st.textContent!==css){st.textContent=css;}'
			. 'if(data.header){var h=wrap.querySelector(".esm-home-preview-header");'
			. 'if(!h){h=make(doc,"header",data.header,data.headerLabel);}'
			. 'if(h.parentNode!==wrap||h.nextSibling!==root){wrap.insertBefore(h,root);}}'
			. 'if(data.footer){var f=wrap.querySelector(".esm-home-preview-footer");'
			. 'if(!f){f=make(doc,"footer",data.footer,data.footerLabel);}'
			// Footer must be the last canvas element, so
			// nothing (appender/spacer nodes) sits below it.
			. 'if(f.parentNode!==wrap||f.nextSibling!==null){wrap.appendChild(f);}}'
			. '}'
			. 'function ensure(){var frame=document.querySelector(\'iframe[name="editor-canvas"]\');'
			. 'if(frame){try{pin(frame.contentDocument);}catch(e){}}else{pin(document);}}'
			. 'ensure();'
			. 'if(window.MutationObserver){var obs=new MutationObserver(function(){ensure();});'
			. 'obs.observe(document.body,{childList:true,subtree:true});}'
			. 'window.setInterval(ensure,1000);'
			. '})();';
		return $js;
	}

	/**
	 * Enqueue the Global settings tab for the editor sidebar:
	 * a third tab next to Page / Block with toggles for global
	 * colors, fonts and layout, live-previewed in the canvas.
	 */
	public function maybe_enqueue_global_settings() {
		if ( ! $this->is_store() || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = $screen && isset( $screen->post_type ) ? (string) $screen->post_type : '';
		$screen_id = $screen && isset( $screen->id ) ? (string) $screen->id : '';
		if ( '' === $post_type && function_exists( 'get_post_type' ) ) {
			$post_type = (string) get_post_type();
		}
		if ( ! in_array( $post_type, array( 'page', 'post' ), true )
			&& ! in_array( $screen_id, array( 'page', 'post' ), true ) ) {
			return;
		}
		$catalog = array();
		foreach ( self::catalog() as $key => $font ) {
			$catalog[] = array(
				'value'  => $key,
				'label'  => $font[0],
				'stack'  => $font[1],
				'google' => $font[2],
			);
		}
		wp_enqueue_script(
			'esm-global-settings',
			ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/js/global-settings-editor.js',
			array( 'wp-element', 'wp-components', 'wp-i18n' ),
			ECOMMERCE_SAAS_MANAGER_VERSION,
			true
		);
		// Inline JSON (not wp_localize_script, which stringifies
		// booleans/numbers) so toggles arrive as real booleans.
		wp_add_inline_script(
			'esm-global-settings',
			'window.esmGlobalSettings = ' . wp_json_encode(
				array(
					'settings' => self::global_settings(),
					'fonts'    => self::settings(),
					// Assigned design, for previewing the
					// "Template default" header-style choice.
					'templateHeaderStyle' => self::sanitize_header_style(
						get_option( 'saas_template_header_style', '' )
					),
					'catalog'  => $catalog,
					'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'esm_global_settings' ),
				)
			) . ';',
			'before'
		);
		wp_register_style( 'esm-global-settings', false, array(), ECOMMERCE_SAAS_MANAGER_VERSION );
		wp_enqueue_style( 'esm-global-settings' );
		wp_add_inline_style(
			'esm-global-settings',
			'.esm-global-tab{font-weight:500}'
			. '.esm-global-tab.is-active,.esm-global-tab[aria-selected="true"]{box-shadow:inset 0 -3px 0 #1e1e1e;font-weight:600}'
			. '.esm-global-tab-row{display:flex;padding:0 8px;border-bottom:1px solid #e0e0e0}'
			. '.esm-global-tab-row .esm-global-tab{background:none;border:0;padding:12px 10px;cursor:pointer;font-size:13px;color:#1e1e1e}'
			. '.esm-global-panel{padding:4px 0 16px}'
			. '.esm-global-panel .components-panel__body{border-top:1px solid #e0e0e0}'
			. '.esm-global-color{display:flex;align-items:center;gap:10px;margin:0 0 12px}'
			. '.esm-global-color label{flex:1;font-size:13px}'
			. '.esm-global-color input[type="color"]{width:38px;height:30px;padding:0;border:1px solid #949494;border-radius:4px;background:none;cursor:pointer}'
			. '.esm-global-color input[type="text"]{width:82px;font-size:12px;text-transform:uppercase}'
			. '.esm-global-actions{display:flex;gap:8px;padding:14px 16px 0}'
			. '.esm-global-status{padding:8px 16px 0;font-size:12px}'
			. '.esm-global-note{padding:0 16px;font-size:12px;color:#757575}'
			. '.esm-global-group-description{margin:0 0 12px;font-size:12px;line-height:1.5;color:#757575}'
			. '.esm-global-color-row{margin:0 0 6px}'
			. '.esm-global-color-row .esm-global-color{margin:2px 0 12px 44px}'
			. '.esm-global-custom-css textarea{font-family:Menlo,Consolas,monospace;font-size:12px;line-height:1.5;white-space:pre}'
		);
	}

	/**
	 * Save global settings from the editor Global tab. Font
	 * choices sync with Appearance > Fonts (same option).
	 */
	public function ajax_save_global_settings() {
		if ( ! $this->is_store() || ! current_user_can( 'edit_theme_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'ecommerce-saas-manager' ) ), 403 );
		}
		check_ajax_referer( 'esm_global_settings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded then sanitized below.
		$raw = isset( $_POST['settings'] ) && is_scalar( $_POST['settings'] ) ? json_decode( wp_unslash( $_POST['settings'] ), true ) : null;
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid settings.', 'ecommerce-saas-manager' ) ), 400 );
		}
		$global = self::sanitize_global( $raw );
		$fonts  = self::sanitize( isset( $raw['fonts'] ) && is_array( $raw['fonts'] ) ? $raw['fonts'] : array() );
		update_option( self::GLOBAL_OPTION, $global );
		update_option( self::OPTION, $fonts );
		// Header design: write the Storefront option its
		// Settings > General dropdown uses (render_block swap).
		// Only on a custom-mode save that carried the key, so a
		// default-mode save (or an older script) never clears a
		// design chosen in Storefront settings; '' removes the
		// override and the template's assigned design shows.
		if ( 'custom' === $global['mode'] && array_key_exists( 'header_style', $raw ) ) {
			if ( '' !== $global['header_style'] ) {
				update_option( 'saas_storefront_header_style', $global['header_style'] );
			} else {
				delete_option( 'saas_storefront_header_style' );
			}
		}
		wp_send_json_success(
			array(
				'settings' => $global,
				'fonts'    => $fonts,
				'message'  => __( 'Global settings saved and applied site-wide.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * Save / reset handler.
	 */
	public function handle_actions() {
		if ( empty( $_POST['esm_fonts_action'] ) || ! $this->is_store() ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		check_admin_referer( 'esm_fonts' );
		$action = sanitize_key( wp_unslash( $_POST['esm_fonts_action'] ) );
		if ( 'save' === $action ) {
			$raw = array(
				'heading' => isset( $_POST['heading'] ) ? sanitize_key( wp_unslash( $_POST['heading'] ) ) : 'theme',
				'body'    => isset( $_POST['body'] ) ? sanitize_key( wp_unslash( $_POST['body'] ) ) : 'theme',
				'size'    => isset( $_POST['size'] ) ? (int) $_POST['size'] : 16,
				'weight'  => isset( $_POST['weight'] ) ? (int) $_POST['weight'] : 700,
			);
			update_option( self::OPTION, self::sanitize( $raw ) );
			// Keep the editor Global tab in sync: saving fonts
			// here switches to custom mode + fonts toggle on.
			$global                    = self::global_settings();
			$global['mode']          = 'custom';
			$global['enabled']       = true;
			$global['fonts_enabled'] = true;
			update_option( self::GLOBAL_OPTION, self::sanitize_global( $global ) );
			$flag = 'saved';
		} elseif ( 'reset' === $action ) {
			delete_option( self::OPTION );
			if ( self::global_saved() ) {
				$global                    = self::global_settings();
				$global['fonts_enabled'] = false;
				update_option( self::GLOBAL_OPTION, self::sanitize_global( $global ) );
			}
			$flag = 'reset';
		} else {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&esm_fonts=' . $flag ) );
		exit;
	}

	/**
	 * Enqueue the chosen Google fonts + override CSS on the
	 * store frontend and in the block editor canvas.
	 */
	public function apply_to_theme() {
		if ( is_main_site() ) {
			return;
		}
		$settings = self::settings();
		if ( self::global_saved() ) {
			$global = self::global_settings();
			$css    = self::global_css( $global, $settings );
			$google = ! empty( $global['enabled'] ) && ! empty( $global['fonts_enabled'] )
				? self::google_fonts_url( $settings ) : '';
		} else {
			// Global tab never saved: legacy fonts apply alone.
			$css    = self::theme_css( $settings );
			$google = self::google_fonts_url( $settings );
		}
		if ( '' === $css ) {
			return;
		}
		if ( '' !== $google ) {
			wp_enqueue_style( 'esm-store-fonts', $google, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts CSS is versionless.
		}
		wp_register_style( 'esm-store-fonts-apply', false, array(), ECOMMERCE_SAAS_MANAGER_VERSION );
		wp_enqueue_style( 'esm-store-fonts-apply' );
		wp_add_inline_style( 'esm-store-fonts-apply', $css );
	}

	/**
	 * Render the Fonts settings form with live preview.
	 */
	public function render_page() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ecommerce-saas-manager' ) );
		}
		$settings = self::settings();
		$catalog  = self::catalog();
		$flag     = isset( $_GET['esm_fonts'] ) ? sanitize_key( wp_unslash( $_GET['esm_fonts'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
		?>
		<div class="wrap esm-fonts-wrap">
			<h1><?php esc_html_e( 'Fonts', 'ecommerce-saas-manager' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Choose fonts for your store. Saving applies them to your theme right away — headings, product titles, menus and body text.', 'ecommerce-saas-manager' ); ?></p>
			<?php if ( 'saved' === $flag ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Fonts saved and applied to your theme.', 'ecommerce-saas-manager' ); ?></p></div>
			<?php elseif ( 'reset' === $flag ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Fonts reset to the theme default.', 'ecommerce-saas-manager' ); ?></p></div>
			<?php endif; ?>
			<form method="post" class="esm-fonts-form">
				<?php wp_nonce_field( 'esm_fonts' ); ?>
				<input type="hidden" name="esm_fonts_action" value="save">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="esm-font-heading"><?php esc_html_e( 'Heading font', 'ecommerce-saas-manager' ); ?></label></th>
						<td>
							<select id="esm-font-heading" name="heading">
								<?php foreach ( $catalog as $key => $font ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" data-stack="<?php echo esc_attr( $font[1] ); ?>" data-google="<?php echo esc_attr( $font[2] ); ?>" <?php selected( $settings['heading'], $key ); ?>><?php echo esc_html( $font[0] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Used for page titles, section headings and product names.', 'ecommerce-saas-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="esm-font-body"><?php esc_html_e( 'Body font', 'ecommerce-saas-manager' ); ?></label></th>
						<td>
							<select id="esm-font-body" name="body">
								<?php foreach ( $catalog as $key => $font ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" data-stack="<?php echo esc_attr( $font[1] ); ?>" data-google="<?php echo esc_attr( $font[2] ); ?>" <?php selected( $settings['body'], $key ); ?>><?php echo esc_html( $font[0] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Used for descriptions, menus, buttons and all other text.', 'ecommerce-saas-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="esm-font-size"><?php esc_html_e( 'Base text size', 'ecommerce-saas-manager' ); ?></label></th>
						<td>
							<select id="esm-font-size" name="size">
								<?php for ( $size = 14; $size <= 20; $size++ ) : ?>
									<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $settings['size'], $size ); ?>><?php echo esc_html( $size . 'px' ); ?></option>
								<?php endfor; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="esm-font-weight"><?php esc_html_e( 'Heading weight', 'ecommerce-saas-manager' ); ?></label></th>
						<td>
							<select id="esm-font-weight" name="weight">
								<?php
								$weights = array(
									400 => __( 'Regular', 'ecommerce-saas-manager' ),
									500 => __( 'Medium', 'ecommerce-saas-manager' ),
									600 => __( 'Semi Bold', 'ecommerce-saas-manager' ),
									700 => __( 'Bold', 'ecommerce-saas-manager' ),
									800 => __( 'Extra Bold', 'ecommerce-saas-manager' ),
								);
								foreach ( $weights as $weight => $label ) :
									?>
									<option value="<?php echo esc_attr( $weight ); ?>" <?php selected( $settings['weight'], $weight ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>
				<div class="esm-fonts-preview" id="esm-fonts-preview">
					<div class="esm-fonts-preview-heading" id="esm-fonts-preview-heading"><?php esc_html_e( 'Your Store Headline', 'ecommerce-saas-manager' ); ?></div>
					<p id="esm-fonts-preview-body"><?php esc_html_e( 'This is how your product descriptions and page text will look. Quality products, fast delivery and friendly support — shop with confidence every day.', 'ecommerce-saas-manager' ); ?></p>
					<span class="esm-fonts-preview-price">$29.99</span>
					<span class="esm-fonts-preview-button"><?php esc_html_e( 'Add to cart', 'ecommerce-saas-manager' ); ?></span>
				</div>
				<p class="submit">
					<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save &amp; Apply to Theme', 'ecommerce-saas-manager' ); ?></button>
				</p>
			</form>
			<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Reset fonts to the theme default?', 'ecommerce-saas-manager' ) ); ?>');">
				<?php wp_nonce_field( 'esm_fonts' ); ?>
				<input type="hidden" name="esm_fonts_action" value="reset">
				<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Reset to theme default', 'ecommerce-saas-manager' ); ?></button>
			</form>
		</div>
		<style>
		.esm-fonts-wrap{max-width:760px}
		.esm-fonts-form select{min-width:240px;max-width:100%}
		.esm-fonts-preview{background:#fff;border:1px solid #dbe2ee;border-radius:12px;padding:26px;margin:18px 0 4px;box-shadow:0 2px 10px rgba(9,40,93,.06)}
		.esm-fonts-preview-heading{font-size:32px;line-height:1.2;color:#09285d;margin-bottom:10px}
		.esm-fonts-preview p{margin:0 0 14px;color:#102344;line-height:1.6}
		.esm-fonts-preview-price{font-weight:700;color:#0866f5;margin-right:14px}
		.esm-fonts-preview-button{display:inline-block;background:#16a34a;color:#fff;font-weight:600;padding:9px 18px;border-radius:8px}
		@media(max-width:782px){.esm-fonts-form select{width:100%}.esm-fonts-preview-heading{font-size:26px}}
		</style>
		<script>
		(function(){
			var heading=document.getElementById('esm-font-heading'),body=document.getElementById('esm-font-body'),
				size=document.getElementById('esm-font-size'),weight=document.getElementById('esm-font-weight'),
				pHeading=document.getElementById('esm-fonts-preview-heading'),pBody=document.getElementById('esm-fonts-preview-body'),
				link=document.createElement('link');link.rel='stylesheet';document.head.appendChild(link);
			function opt(el){return el.options[el.selectedIndex];}
			function update(){
				var families=[];
				[heading,body].forEach(function(el){var g=opt(el).getAttribute('data-google');if(g&&families.indexOf(g)<0){families.push(g);}});
				link.href=families.length?'https://fonts.googleapis.com/css2?family='+families.join('&family=')+'&display=swap':'';
				pHeading.style.fontFamily=opt(heading).getAttribute('data-stack')||'';
				pHeading.style.fontWeight=weight.value;
				pBody.style.fontFamily=opt(body).getAttribute('data-stack')||'';
				pBody.style.fontSize=size.value+'px';
			}
			[heading,body,size,weight].forEach(function(el){el.addEventListener('change',update);});
			update();
		})();
		</script>
		<?php
	}
}
