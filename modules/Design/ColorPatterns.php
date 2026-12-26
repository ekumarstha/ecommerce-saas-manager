<?php
/**
 * Onboarding color patterns (user directive 2026-12-11).
 *
 * Owners pick a color pattern during sign-up; provisioning writes
 * the pattern as per-site Global Styles palette overrides using the
 * saas-storefront contract slugs (primary, secondary, accent,
 * background, surface, text, muted, border), which drive the top
 * bar, header, hero, sections, footer and buttons. The template's
 * own palette stays the fallback when no pattern was chosen (for
 * example admin-created stores without a selection).
 *
 * @package EcommerceSaasManager\Modules\Design
 */

namespace EcommerceSaasManager\Modules\Design;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preset color pattern catalog.
 */
class ColorPatterns {

	/**
	 * Default pattern slug (platform blue, preselected in wizard).
	 */
	const DEFAULT_SLUG = 'ocean-blue';

	/**
	 * Palette slugs in storefront contract order.
	 *
	 * @return string[]
	 */
	public static function palette_slugs() {
		return array( 'primary', 'secondary', 'accent', 'background', 'surface', 'text', 'muted', 'border' );
	}

	/**
	 * All patterns keyed by slug: name + full 8-color palette.
	 *
	 * Backgrounds/surfaces stay light and text stays dark in every
	 * pattern so body copy keeps strong contrast; the brand colors
	 * (primary/secondary/accent) carry the header, hero and buttons.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			'ocean-blue'    => array(
				'name'    => __( 'Navy & Yellow', 'ecommerce-saas-manager' ),
				'palette' => array(
					'primary'    => '#102e63',
					'secondary'  => '#0a1e46',
					'accent'     => '#ffc61a',
					'background' => '#ffffff',
					'surface'    => '#f2f7ff',
					'text'       => '#102344',
					'muted'      => '#5a6b84',
					'border'     => '#d7e0ee',
				),
			),
			'royal-purple'  => array(
				'name'    => __( 'Royal Purple', 'ecommerce-saas-manager' ),
				'palette' => array(
					'primary'    => '#7c3aed',
					'secondary'  => '#2e1065',
					'accent'     => '#d97706',
					'background' => '#ffffff',
					'surface'    => '#f5f0ff',
					'text'       => '#241243',
					'muted'      => '#6b5b8f',
					'border'     => '#e2d6fa',
				),
			),
			'emerald-green' => array(
				'name'    => __( 'Emerald Green', 'ecommerce-saas-manager' ),
				'palette' => array(
					'primary'    => '#059669',
					'secondary'  => '#064e3b',
					'accent'     => '#d97706',
					'background' => '#ffffff',
					'surface'    => '#ecfdf5',
					'text'       => '#0b2e25',
					'muted'      => '#52796b',
					'border'     => '#c7ebdd',
				),
			),
			'sunset-orange' => array(
				'name'    => __( 'Sunset Orange', 'ecommerce-saas-manager' ),
				'palette' => array(
					'primary'    => '#ea580c',
					'secondary'  => '#7c2d12',
					'accent'     => '#be123c',
					'background' => '#fffbf5',
					'surface'    => '#fff1e6',
					'text'       => '#3a1d0d',
					'muted'      => '#8a6752',
					'border'     => '#f5d9c3',
				),
			),
			'rose-pink'     => array(
				'name'    => __( 'Rose Pink', 'ecommerce-saas-manager' ),
				'palette' => array(
					'primary'    => '#db2777',
					'secondary'  => '#831843',
					'accent'     => '#7c3aed',
					'background' => '#ffffff',
					'surface'    => '#fdf2f8',
					'text'       => '#3d0a22',
					'muted'      => '#8f5b74',
					'border'     => '#f5cfe2',
				),
			),
			'teal'          => array(
				'name'    => __( 'Teal', 'ecommerce-saas-manager' ),
				'palette' => array(
					'primary'    => '#0d9488',
					'secondary'  => '#134e4a',
					'accent'     => '#ea580c',
					'background' => '#ffffff',
					'surface'    => '#effaf8',
					'text'       => '#0a2e2b',
					'muted'      => '#527a76',
					'border'     => '#c9e8e2',
				),
			),
			'crimson-red'   => array(
				'name'    => __( 'Crimson Red', 'ecommerce-saas-manager' ),
				'palette' => array(
					'primary'    => '#dc2626',
					'secondary'  => '#7f1d1d',
					'accent'     => '#d97706',
					'background' => '#ffffff',
					'surface'    => '#fef2f2',
					'text'       => '#3b0a0a',
					'muted'      => '#8a5b5b',
					'border'     => '#f3d2d2',
				),
			),
			'charcoal-gold' => array(
				'name'    => __( 'Charcoal & Gold', 'ecommerce-saas-manager' ),
				'palette' => array(
					'primary'    => '#1f2430',
					'secondary'  => '#111318',
					'accent'     => '#a9821b',
					'background' => '#ffffff',
					'surface'    => '#f6f4ee',
					'text'       => '#1c1e24',
					'muted'      => '#666a75',
					'border'     => '#e3ded2',
				),
			),
		);
	}

	/**
	 * Whether a slug is a known pattern.
	 *
	 * @param string $slug Pattern slug.
	 * @return bool
	 */
	const CUSTOM_SLUG = 'custom';

	public static function is_custom( $slug ) { return self::CUSTOM_SLUG === sanitize_key( (string) $slug ); }

	private static function mix( $hex, $target, $ratio ) {
		$hex = sanitize_hex_color( (string) $hex ); $target = sanitize_hex_color( (string) $target );
		if ( ! $hex || ! $target ) { return $hex ? $hex : '#ffffff'; }
		$out = '#';
		for ( $i = 1; $i < 7; $i += 2 ) {
			$a = hexdec( substr( $hex, $i, 2 ) ); $b = hexdec( substr( $target, $i, 2 ) );
			$out .= sprintf( '%02x', (int) round( $a + ( $b - $a ) * $ratio ) );
		}
		return $out;
	}

	/** Relative luminance 0..1 for a hex color. */
	private static function luminance( $hex ) {
		$hex = sanitize_hex_color( (string) $hex );
		if ( ! $hex ) { return 0.0; }
		$rgb = array();
		for ( $i = 1; $i < 7; $i += 2 ) { $rgb[] = hexdec( substr( $hex, $i, 2 ) ) / 255; }
		return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
	}

	/**
	 * User primary/secondary + derived supporting palette.
	 *
	 * Contrast guard (2026-12-26 design audit): owners may pick a
	 * LIGHT secondary (e.g. light grey #F2F2F2 as the page
	 * background). Enforcement CSS uses secondary as heading/nav
	 * color and as footer/announcement background behind white
	 * text, so a light secondary made menu/headings invisible.
	 * When secondary is light, keep it as the background and
	 * derive a deep secondary from primary for text/dark bars.
	 */
	public static function custom_palette( $primary, $secondary ) {
		$primary = sanitize_hex_color( (string) $primary );
		$secondary = sanitize_hex_color( (string) $secondary );
		if ( ! $primary || ! $secondary ) { return array(); }
		$background = '#ffffff';
		if ( self::luminance( $secondary ) > 0.65 ) {
			$background = $secondary;
			$secondary  = self::mix( $primary, '#000000', 0.28 );
		}
		if ( self::luminance( $primary ) > 0.8 ) {
			$primary = self::mix( $primary, '#000000', 0.45 );
		}
		return array(
			'primary' => $primary, 'secondary' => $secondary, 'accent' => $secondary,
			'background' => $background, 'surface' => self::mix( $primary, '#ffffff', 0.93 ),
			'text' => self::mix( $secondary, '#000000', 0.25 ),
			'muted' => self::mix( $secondary, '#ffffff', 0.35 ),
			'border' => self::mix( $primary, '#ffffff', 0.82 ),
		);
	}
	public static function custom_palette_entries( $primary, $secondary ) {
		$entries = array();
		foreach ( self::custom_palette( $primary, $secondary ) as $slug => $color ) {
			$entries[] = array( 'slug' => $slug, 'color' => $color, 'name' => ucfirst( $slug ) );
		}
		return $entries;
	}
	public static function custom_palette_hex( $primary, $secondary ) { return self::custom_palette( $primary, $secondary ); }

	public static function exists( $slug ) {
		$patterns = self::all();
		return isset( $patterns[ (string) $slug ] );
	}

	/**
	 * Pattern by slug, or null when unknown/empty.
	 *
	 * Null is deliberate: provisioning treats it as "no pattern
	 * chosen" and keeps the template's own palette.
	 *
	 * @param string $slug Pattern slug.
	 * @return array|null
	 */
	public static function get( $slug ) {
		$slug     = sanitize_key( (string) $slug );
		$patterns = self::all();
		return isset( $patterns[ $slug ] ) ? $patterns[ $slug ] : null;
	}

	/**
	 * Validated slug for registration: unknown input falls back to
	 * the default pattern (same style as tax_mode/products_mode).
	 *
	 * @param mixed $raw Raw input.
	 * @return string
	 */
	public static function sanitize( $raw ) {
		$slug = sanitize_key( (string) $raw );
		return ( self::exists( $slug ) || self::is_custom( $slug ) ) ? $slug : self::DEFAULT_SLUG;
	}

	/**
	 * Display name for a slug (default pattern name when unknown).
	 *
	 * @param string $slug Pattern slug.
	 * @return string
	 */
	public static function label( $slug ) {
		if ( self::is_custom( $slug ) ) { return __( 'Custom colors', 'ecommerce-saas-manager' ); }
		$pattern = self::get( $slug );
		if ( ! $pattern ) {
			$pattern = self::get( self::DEFAULT_SLUG );
		}
		return $pattern['name'];
	}

	/**
	 * Global Styles palette entries for a pattern, or empty array
	 * when the slug is unknown.
	 *
	 * @param string $slug Pattern slug.
	 * @return array List of {slug, color, name} entries.
	 */
	public static function palette_entries( $slug ) {
		$pattern = self::get( $slug );
		if ( ! $pattern ) {
			return array();
		}
		$entries = array();
		foreach ( self::palette_slugs() as $palette_slug ) {
			if ( empty( $pattern['palette'][ $palette_slug ] ) ) {
				continue;
			}
			$color = sanitize_hex_color( $pattern['palette'][ $palette_slug ] );
			if ( ! $color ) {
				continue;
			}
			$entries[] = array(
				'slug'  => $palette_slug,
				'color' => $color,
				'name'  => ucfirst( $palette_slug ),
			);
		}
		return $entries;
	}

	/**
	 * Validated hex map (palette slug => hex) for a pattern.
	 *
	 * @param string $slug Pattern slug.
	 * @return array Empty when the slug is unknown.
	 */
	public static function palette_hex( $slug ) {
		$hex = array();
		foreach ( self::palette_entries( $slug ) as $entry ) {
			$hex[ $entry['slug'] ] = $entry['color'];
		}
		return $hex;
	}

	/**
	 * Pattern enforcement CSS for a store.
	 *
	 * Why this exists (live bugs 2026-12-11): palette presets are
	 * written to the store's Global Styles, but on generated stores
	 * the --wp--preset--color--* variables still resolve to the
	 * theme.json defaults (primary #0866f5 / secondary #09285d), so
	 * every preset-dependent element rendered platform blue/navy on
	 * a Royal Purple store while explicit-hex rules (hero, top bar,
	 * .saas-button) correctly turned violet. The header search
	 * button (core wp:search, no inline style, styled only via the
	 * preset var / Global Styles button element) and the footer
	 * template part (background via the secondary preset var) were
	 * the visible leftovers.
	 *
	 * The fix is layered: redefine the preset variables themselves
	 * on the store body scope with the pattern hex values (so every
	 * preset consumer — theme tokens, Bootstrap mapping, utility
	 * classes, Global Styles button element — follows the pattern),
	 * plus explicit rules for the search button and footer part so
	 * they win even against later/higher-specificity core rules.
	 *
	 * Printed by the storefront theme after its custom.css, either
	 * from the saas_storefront_template_css option written at
	 * provisioning or appended at runtime for stores provisioned
	 * before this CSS existed (see Plugin::pattern_template_css()).
	 *
	 * @param array  $hex   Palette slug => validated hex color.
	 * @param string $scope CSS scope, e.g. body.saas-template-general-modern.
	 * @return string CSS rules, or '' when no usable colors.
	 */
	public static function enforcement_css( $hex, $scope ) {
		$clean = array();
		foreach ( self::palette_slugs() as $palette_slug ) {
			if ( ! empty( $hex[ $palette_slug ] ) ) {
				$color = sanitize_hex_color( (string) $hex[ $palette_slug ] );
				if ( $color ) {
					$clean[ $palette_slug ] = $color;
				}
			}
		}
		if ( ! $clean ) {
			return '';
		}
		$scope = trim( (string) $scope );
		if ( '' === $scope ) {
			$scope = 'body';
		}

		$rules = array();

		// Redefine the preset variables on the store scope. Custom
		// properties with !important beat the :root values from
		// Global Styles regardless of stylesheet order, and every
		// descendant consuming var(--wp--preset--color--*) inherits
		// the pattern value.
		$vars = array();
		foreach ( $clean as $palette_slug => $color ) {
			$vars[] = '--wp--preset--color--' . $palette_slug . ':' . $color . '!important';
		}
		$rules[] = $scope . '{' . implode( ';', $vars ) . '}';

		if ( ! empty( $clean['secondary'] ) ) {
			$rules[] = $scope . ' .saas-announcement-bar{background-color:' . $clean['secondary'] . '!important;color:#fff!important}';
			$rules[] = $scope . ' .saas-site-footer{background-color:' . $clean['secondary'] . '!important;color:#fff!important}';
			$rules[] = $scope . ' footer.wp-block-template-part{background-color:' . $clean['secondary'] . '!important;color:#fff!important}';
			$rules[] = $scope . ' .saas-site-footer a,' . $scope . ' footer.wp-block-template-part a{color:#fff!important}';
			$rules[] = $scope . ' .saas-announcement-bar a{color:#fff!important}';
		}
		if ( ! empty( $clean['primary'] ) && ! empty( $clean['secondary'] ) ) {
			$rules[] = $scope . ' .saas-hero-banner:not([style*="background-image"]){background:linear-gradient(135deg,' . $clean['primary'] . ' 0%,' . $clean['secondary'] . ' 100%)!important;color:#fff!important}';
			$rules[] = $scope . ' .saas-hero-banner[style*="background-image"]{background-color:' . $clean['primary'] . '!important}';
		}
		if ( ! empty( $clean['primary'] ) ) {
			$rules[] = $scope . ' .saas-button{background-color:' . $clean['primary'] . '!important;color:#fff!important}';
			$rules[] = $scope . ' .wp-block-button__link{background-color:' . $clean['primary'] . '!important;color:#fff!important}';
			$rules[] = $scope . ' .wp-block-search__button{background-color:' . $clean['primary'] . '!important;border-color:' . $clean['primary'] . '!important;color:#fff!important}';
			// Link color must never hit filled buttons (2026-12-12:
			// cart Proceed to Checkout rendered navy text on navy).
			$rules[] = $scope . ' a:not(.wp-element-button):not(.button):not(.wc-block-components-button):not(.saas-button):not(.wp-block-button__link){color:' . $clean['primary'] . '}';
			$rules[] = $scope . ' .wc-block-cart__submit-button,' . $scope . ' .wc-block-components-checkout-place-order-button,' . $scope . ' .wc-block-components-button:not(.is-link),' . $scope . ' .woocommerce a.button.alt,' . $scope . ' .woocommerce button.button.alt,' . $scope . ' .woocommerce .single_add_to_cart_button,' . $scope . ' .woocommerce a.add_to_cart_button,' . $scope . ' a.checkout-button,' . $scope . ' #place_order{background-color:' . $clean['primary'] . '!important;border-color:' . $clean['primary'] . '!important;color:#fff!important}';
			$rules[] = $scope . ' .wc-block-components-button:not(.is-link) *,' . $scope . ' .wc-block-cart__submit-button *,' . $scope . ' .wc-block-components-checkout-place-order-button *{color:inherit!important}';
		}
		if ( ! empty( $clean['secondary'] ) ) {
			$rules[] = $scope . ' .saas-button:hover,' . $scope . ' .saas-button:focus{background-color:' . $clean['secondary'] . '!important;color:#fff!important}';
			$rules[] = $scope . ' .wp-block-search__button:hover,' . $scope . ' .wp-block-search__button:focus{background-color:' . $clean['secondary'] . '!important;border-color:' . $clean['secondary'] . '!important;color:#fff!important}';
			$rules[] = $scope . ' .wp-block-site-title a,' . $scope . ' .wp-block-navigation a{color:' . $clean['secondary'] . '!important}';
			$rules[] = $scope . ' h1,' . $scope . ' h2,' . $scope . ' h3{color:' . $clean['secondary'] . '}';
		}
		if ( ! empty( $clean['accent'] ) ) {
			$rules[] = $scope . ' .saas-product-card__badge{background-color:' . $clean['accent'] . '!important;color:' . ( ! empty( $clean['secondary'] ) ? $clean['secondary'] : '#0a1e46' ) . '!important}';
			// StyleWear hero CTA + script accent use the accent color
			// (yellow in the default navy/yellow pattern), not primary.
			$rules[] = $scope . ' .saas-hero-banner--stylewear .saas-hero-banner__button{background-color:' . $clean['accent'] . '!important;color:' . ( ! empty( $clean['secondary'] ) ? $clean['secondary'] : '#0a1e46' ) . '!important}';
			$rules[] = $scope . ' .saas-hero-banner--stylewear .saas-hero-banner__button:hover,' . $scope . ' .saas-hero-banner--stylewear .saas-hero-banner__button:focus{background-color:' . $clean['accent'] . '!important;color:' . ( ! empty( $clean['secondary'] ) ? $clean['secondary'] : '#0a1e46' ) . '!important;filter:brightness(1.06)}';
			$rules[] = $scope . ' .saas-hero-banner--stylewear .saas-hero-banner__accent{color:' . $clean['accent'] . '!important}';
			$rules[] = $scope . ' .saas-hero-banner--stylewear .saas-hero-banner__accent::after{background:' . $clean['accent'] . '!important}';
		}
		if ( ! empty( $clean['accent'] ) ) {
			// Newsletter Subscribe stays accent (yellow) on navy.
			$rules[] = $scope . ' .saas-newsletter--bar .saas-newsletter__button{background-color:' . $clean['accent'] . '!important;color:' . ( ! empty( $clean['secondary'] ) ? $clean['secondary'] : '#0a1e46' ) . '!important}';
		}
		// Footer text stays readable on the dark footer.
		$rules[] = $scope . ' footer.wp-block-template-part h3,' . $scope . ' footer.wp-block-template-part a,' . $scope . ' footer.wp-block-template-part li,' . $scope . ' footer.wp-block-template-part p{color:rgba(255,255,255,.88)!important}';
		$rules[] = $scope . ' .saas-promo-banner--sale .saas-promo-banner__heading{color:#fff!important}';
		// Semantic sale red wins over the navigation color rule above.
		$rules[] = $scope . ' .wp-block-navigation .saas-menu-sale a,' . $scope . ' .wp-block-navigation a.saas-menu-sale{color:#d92d20!important;font-weight:700}';
		if ( ! empty( $clean['surface'] ) ) {
			$rules[] = $scope . ' .saas-section-alt{background-color:' . $clean['surface'] . '!important}';
		}

		return implode( "\n", $rules );
	}
}
