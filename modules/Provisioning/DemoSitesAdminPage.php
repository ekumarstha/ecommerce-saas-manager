<?php
/**
 * Template demo sites (Network Admin > System Manager > Template
 * Demo Sites).
 *
 * One public demo store per bundled template, e.g. the
 * fashion-modern template lives at fashionmodern.shopeyai.com as
 * "Fashion Modern". Seeding is idempotent: a missing demo is
 * created through the normal provisioning job (sample products,
 * banner, testimonials, FAQ, newsletter, About/Contact/policies),
 * an existing demo only gets its name/info refreshed, and a
 * subdomain owned by somebody else is reported as a conflict and
 * never touched. Demo stores carry no subscription (platform
 * showcases, not billable customers), so they never consume an
 * owner's plan quota.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Demo site seeder + admin page.
 */
class DemoSitesAdminPage {

	const PAGE_SLUG = 'saas-demo-sites';

	/** @var WebsiteProvisioningService */
	private $provisioning;

	/**
	 * Constructor.
	 *
	 * @param WebsiteProvisioningService $provisioning Provisioning service.
	 */
	public function __construct( WebsiteProvisioningService $provisioning ) {
		$this->provisioning = $provisioning;
	}

	// -----------------------------------------------------------------
	// Pure helpers (unit-tested without WordPress).
	// -----------------------------------------------------------------

	/**
	 * Demo subdomain label for a template slug: hyphens removed,
	 * e.g. fashion-modern -> fashionmodern (pure).
	 *
	 * @param string $template_slug Template slug.
	 * @return string
	 */
	public static function subdomain_for( $template_slug ) {
		return str_replace( '-', '', strtolower( trim( (string) $template_slug ) ) );
	}

	/**
	 * Demo business/site name for a template slug, e.g.
	 * fashion-modern -> Fashion Modern (pure).
	 *
	 * @param string $template_slug Template slug.
	 * @return string
	 */
	public static function business_name_for( $template_slug ) {
		$words = array_filter( explode( '-', strtolower( trim( (string) $template_slug ) ) ) );
		return implode( ' ', array_map( 'ucfirst', $words ) );
	}

	/**
	 * Footer copyright line for a demo (pure).
	 *
	 * @param string $business_name Business name.
	 * @param int    $year          Copyright year.
	 * @return string
	 */
	public static function copyright_line( $business_name, $year ) {
		return '© ' . (int) $year . ' ' . trim( (string) $business_name ) . '. All rights reserved. Powered by Shopeyai.com - Your eCommerce Website Builder with AI';
	}

	/**
	 * Per-template product/category block styles (pure): every demo
	 * gets a different layout combo (Blocks v1.3.72 variants).
	 *
	 * @param string $template_slug Template slug.
	 * @return array {card_style, category_variant}
	 */
	public static function block_styles_for( $template_slug ) {
		$map = array(
			'general-modern'         => array( 'stylewear', 'stylewear' ),
			'general-classic'        => array( 'classic', 'classic' ),
			'general-bold'           => array( 'bold', 'tile' ),
			'fashion-modern'         => array( 'fashion', 'overlay' ),
			'fashion-luxury'         => array( 'luxury', 'editorial' ),
			'fashion-minimal'        => array( 'minimal', 'minimal' ),
			'grocery-modern'         => array( 'grocery', 'market' ),
			'grocery-fresh'          => array( 'fresh', 'circle' ),
			'digital-modern'         => array( 'digital', 'tile' ),
			'digital-creator'        => array( 'digital', 'pill' ),
			'sports-modern'          => array( 'sports', 'stylewear' ),
			'electronics-modern'   => array( 'stylewear', 'classic' ),
			'electronics-classic'  => array( 'stylewear', 'pill' ),
			'electronics-bold'     => array( 'classic', 'circle' ),
			'beauty-modern'        => array( 'bold', 'market' ),
			'beauty-classic'       => array( 'fashion', 'minimal' ),
			'beauty-bold'          => array( 'luxury', 'overlay' ),
			'jewelry-modern'       => array( 'minimal', 'tile' ),
			'jewelry-classic'      => array( 'grocery', 'classic' ),
			'jewelry-bold'         => array( 'fresh', 'stylewear' ),
			'furniture-modern'     => array( 'fresh', 'pill' ),
			'furniture-classic'    => array( 'digital', 'circle' ),
			'furniture-bold'       => array( 'sports', 'circle' ),
			'pet-modern'           => array( 'stylewear', 'market' ),
			'pet-classic'          => array( 'classic', 'minimal' ),
			'pet-bold'             => array( 'bold', 'editorial' ),
			'health-modern'        => array( 'fashion', 'tile' ),
			'health-classic'       => array( 'luxury', 'classic' ),
			'health-bold'          => array( 'minimal', 'stylewear' ),
			'gift-modern'          => array( 'minimal', 'pill' ),
			'gift-classic'         => array( 'grocery', 'circle' ),
			'gift-bold'            => array( 'fresh', 'minimal' ),
			'home-modern'          => array( 'digital', 'minimal' ),
			'home-classic'         => array( 'sports', 'minimal' ),
			'home-bold'            => array( 'stylewear', 'editorial' ),
			'book-modern'          => array( 'classic', 'overlay' ),
			'book-classic'         => array( 'bold', 'classic' ),
			'book-bold'            => array( 'fashion', 'stylewear' ),
			'book-org'             => array( 'classic', 'editorial' ),
			'auto-modern'          => array( 'fashion', 'pill' ),
			'auto-classic'         => array( 'luxury', 'circle' ),
			'auto-bold'            => array( 'minimal', 'market' ),
			'grocery-classic'      => array( 'grocery', 'editorial' ),
			'digital-classic'      => array( 'fresh', 'overlay' ),
			'sports-classic'       => array( 'digital', 'overlay' ),
			'sports-bold'          => array( 'sports', 'overlay' ),
		);
		$slug = strtolower( trim( (string) $template_slug ) );
		$pair = isset( $map[ $slug ] ) ? $map[ $slug ] : array( 'modern', 'classic' );
		return array( 'card_style' => $pair[0], 'category_variant' => $pair[1] );
	}

	/**
	 * Per-template FAQ + contact block-style assignment (pure):
	 * 15 FAQ styles + 15 contact styles (Blocks registry) spread
	 * over the templates so every template carries a different
	 * FAQ/contact layout pair, and the 3 templates of a website
	 * type each get a different FAQ and a different contact
	 * design. Catalog type order i=0..14 (general, fashion,
	 * grocery, digital, sports, electronics, beauty, jewelry,
	 * furniture, pet-supplies, health-wellness, gift, home-garden,
	 * book, auto-parts), templates j=0..2 in catalog order;
	 * faq_index=(3i+j)%15, contact_index=(i+5j)%15. Each style is
	 * used exactly 3 times. Mirrors faq_style/contact_style in
	 * each bundled template manifest + registry (saas-templates
	 * v1.8.2); the unit tests assert map, manifests and homepage
	 * patterns agree.
	 *
	 * @param string $template_slug Template slug.
	 * @return array|null {faq_style, contact_style} slugs, null when unknown.
	 */
	public static function faq_contact_styles_for( $template_slug ) {
		$map = array(
			'general-modern'        => array( 'faq-cards', 'contact-info-left' ),
			'general-classic'       => array( 'faq-minimal', 'contact-split-dark' ),
			'general-bold'          => array( 'faq-two-column', 'contact-map-split' ),
			'fashion-modern'        => array( 'faq-boxed', 'contact-form-left' ),
			'fashion-luxury'        => array( 'faq-numbered', 'contact-card-overlap' ),
			'fashion-minimal'       => array( 'faq-icon-left', 'contact-gradient-panel' ),
			'grocery-modern'        => array( 'faq-three-column', 'contact-centered' ),
			'grocery-fresh'         => array( 'faq-split-heading', 'contact-wide-form' ),
			'grocery-classic'       => array( 'faq-dark-panel', 'contact-minimal-underline' ),
			'digital-modern'        => array( 'faq-pill-rows', 'contact-info-top' ),
			'digital-creator'       => array( 'faq-timeline', 'contact-narrow-centered' ),
			'digital-classic'       => array( 'faq-gradient-cards', 'contact-two-card' ),
			'sports-modern'         => array( 'faq-outline-grid', 'contact-info-bottom' ),
			'sports-classic'        => array( 'faq-compact', 'contact-info-bar-left' ),
			'sports-bold'           => array( 'faq-qa-badges', 'contact-stacked-rows' ),
			'electronics-modern'    => array( 'faq-cards', 'contact-split-dark' ),
			'electronics-classic'   => array( 'faq-minimal', 'contact-map-split' ),
			'electronics-bold'      => array( 'faq-two-column', 'contact-info-left' ),
			'beauty-modern'         => array( 'faq-boxed', 'contact-card-overlap' ),
			'beauty-classic'        => array( 'faq-numbered', 'contact-gradient-panel' ),
			'beauty-bold'           => array( 'faq-icon-left', 'contact-form-left' ),
			'jewelry-modern'        => array( 'faq-three-column', 'contact-wide-form' ),
			'jewelry-classic'       => array( 'faq-split-heading', 'contact-minimal-underline' ),
			'jewelry-bold'          => array( 'faq-dark-panel', 'contact-centered' ),
			'furniture-modern'      => array( 'faq-pill-rows', 'contact-narrow-centered' ),
			'furniture-classic'     => array( 'faq-timeline', 'contact-two-card' ),
			'furniture-bold'        => array( 'faq-gradient-cards', 'contact-info-top' ),
			'pet-modern'            => array( 'faq-outline-grid', 'contact-info-bar-left' ),
			'pet-classic'           => array( 'faq-compact', 'contact-stacked-rows' ),
			'pet-bold'              => array( 'faq-qa-badges', 'contact-info-bottom' ),
			'health-modern'         => array( 'faq-cards', 'contact-map-split' ),
			'health-classic'        => array( 'faq-minimal', 'contact-info-left' ),
			'health-bold'           => array( 'faq-two-column', 'contact-split-dark' ),
			'gift-modern'           => array( 'faq-boxed', 'contact-gradient-panel' ),
			'gift-classic'          => array( 'faq-numbered', 'contact-form-left' ),
			'gift-bold'             => array( 'faq-icon-left', 'contact-card-overlap' ),
			'home-modern'           => array( 'faq-three-column', 'contact-minimal-underline' ),
			'home-classic'          => array( 'faq-split-heading', 'contact-centered' ),
			'home-bold'             => array( 'faq-dark-panel', 'contact-wide-form' ),
			'book-modern'           => array( 'faq-pill-rows', 'contact-two-card' ),
			'book-classic'          => array( 'faq-timeline', 'contact-info-top' ),
			'book-bold'             => array( 'faq-gradient-cards', 'contact-narrow-centered' ),
			'book-org'              => array( 'faq-outline-grid', 'contact-two-card' ),
			'auto-modern'           => array( 'faq-outline-grid', 'contact-stacked-rows' ),
			'auto-classic'          => array( 'faq-compact', 'contact-info-bottom' ),
			'auto-bold'             => array( 'faq-qa-badges', 'contact-info-bar-left' ),
		);
		$slug = strtolower( trim( (string) $template_slug ) );
		if ( ! isset( $map[ $slug ] ) ) {
			return null;
		}
		return array( 'faq_style' => $map[ $slug ][0], 'contact_style' => $map[ $slug ][1] );
	}


	/**
	 * Per-template hero + header + product-grid style assignment
	 * (pure): 45 hero styles (one per template), 50 header styles
	 * and 15 product-grid styles (Blocks registry) spread over the
	 * templates so every template carries a unique hero and a
	 * different header/product layout. Catalog type order i=0..14
	 * (general, fashion, grocery, digital, sports, electronics,
	 * beauty, jewelry, furniture, pet-supplies, health-wellness,
	 * gift, home-garden, book, auto-parts), templates j=0..2 in
	 * catalog order, t=3i+j: hero=t+1 (hero-01..45),
	 * header=(7t)%50+1, product=t%15+1. Mirrors
	 * hero_style/header_style/product_style in each bundled
	 * template manifest + registry (saas-templates v1.8.4); the
	 * unit tests assert map, manifests and homepage patterns agree.
	 *
	 * @param string $template_slug Template slug.
	 * @return array|null {hero_style, header_style, product_style} slugs, null when unknown.
	 */
	public static function hero_header_product_styles_for( $template_slug ) {
		$map = array(
			'general-modern'        => array( 'hero-01', 'header-01', 'product-grid-01' ),
			'general-classic'       => array( 'hero-02', 'header-08', 'product-grid-02' ),
			'general-bold'          => array( 'hero-03', 'header-15', 'product-grid-03' ),
			'fashion-modern'        => array( 'hero-04', 'header-22', 'product-grid-04' ),
			'fashion-luxury'        => array( 'hero-05', 'header-29', 'product-grid-05' ),
			'fashion-minimal'       => array( 'hero-06', 'header-36', 'product-grid-06' ),
			'grocery-modern'        => array( 'hero-07', 'header-43', 'product-grid-07' ),
			'grocery-fresh'         => array( 'hero-08', 'header-50', 'product-grid-08' ),
			'grocery-classic'       => array( 'hero-09', 'header-07', 'product-grid-09' ),
			'digital-modern'        => array( 'hero-10', 'header-14', 'product-grid-10' ),
			'digital-creator'       => array( 'hero-11', 'header-21', 'product-grid-11' ),
			'digital-classic'       => array( 'hero-12', 'header-28', 'product-grid-12' ),
			'sports-modern'         => array( 'hero-13', 'header-35', 'product-grid-13' ),
			'sports-classic'        => array( 'hero-14', 'header-42', 'product-grid-14' ),
			'sports-bold'           => array( 'hero-15', 'header-49', 'product-grid-15' ),
			'electronics-modern'    => array( 'hero-16', 'header-06', 'product-grid-01' ),
			'electronics-classic'   => array( 'hero-17', 'header-13', 'product-grid-02' ),
			'electronics-bold'      => array( 'hero-18', 'header-20', 'product-grid-03' ),
			'beauty-modern'         => array( 'hero-19', 'header-27', 'product-grid-04' ),
			'beauty-classic'        => array( 'hero-20', 'header-34', 'product-grid-05' ),
			'beauty-bold'           => array( 'hero-21', 'header-41', 'product-grid-06' ),
			'jewelry-modern'        => array( 'hero-22', 'header-48', 'product-grid-07' ),
			'jewelry-classic'       => array( 'hero-23', 'header-05', 'product-grid-08' ),
			'jewelry-bold'          => array( 'hero-24', 'header-12', 'product-grid-09' ),
			'furniture-modern'      => array( 'hero-25', 'header-19', 'product-grid-10' ),
			'furniture-classic'     => array( 'hero-26', 'header-26', 'product-grid-11' ),
			'furniture-bold'        => array( 'hero-27', 'header-33', 'product-grid-12' ),
			'pet-modern'            => array( 'hero-28', 'header-40', 'product-grid-13' ),
			'pet-classic'           => array( 'hero-29', 'header-47', 'product-grid-14' ),
			'pet-bold'              => array( 'hero-30', 'header-04', 'product-grid-15' ),
			'health-modern'         => array( 'hero-31', 'header-11', 'product-grid-01' ),
			'health-classic'        => array( 'hero-32', 'header-18', 'product-grid-02' ),
			'health-bold'           => array( 'hero-33', 'header-25', 'product-grid-03' ),
			'gift-modern'           => array( 'hero-34', 'header-32', 'product-grid-04' ),
			'gift-classic'          => array( 'hero-35', 'header-39', 'product-grid-05' ),
			'gift-bold'             => array( 'hero-36', 'header-46', 'product-grid-06' ),
			'home-modern'           => array( 'hero-37', 'header-03', 'product-grid-07' ),
			'home-classic'          => array( 'hero-38', 'header-10', 'product-grid-08' ),
			'home-bold'             => array( 'hero-39', 'header-17', 'product-grid-09' ),
			'book-modern'           => array( 'hero-40', 'header-24', 'product-grid-10' ),
			'book-classic'          => array( 'hero-41', 'header-31', 'product-grid-11' ),
			'book-bold'             => array( 'hero-42', 'header-38', 'product-grid-12' ),
			'book-org'              => array( 'hero-46', 'header-16', 'product-grid-01' ),
			'auto-modern'           => array( 'hero-43', 'header-45', 'product-grid-13' ),
			'auto-classic'          => array( 'hero-44', 'header-02', 'product-grid-14' ),
			'auto-bold'             => array( 'hero-45', 'header-09', 'product-grid-15' ),
		);
		$slug = strtolower( trim( (string) $template_slug ) );
		if ( ! isset( $map[ $slug ] ) ) {
			return null;
		}
		return array(
			'hero_style'    => $map[ $slug ][0],
			'header_style'  => $map[ $slug ][1],
			'product_style' => $map[ $slug ][2],
		);
	}

	/**
	 * Assigned header design slug for a template (pure): the
	 * manifest header_style when valid (header-01..50), else the
	 * assignment map, else '' (no assigned design).
	 *
	 * @param mixed  $manifest Template manifest array, if any.
	 * @param string $template_slug Template slug.
	 * @return string
	 */
	public static function header_style_for( $manifest, $template_slug ) {
		$style = is_array( $manifest ) && isset( $manifest['header_style'] ) && is_scalar( $manifest['header_style'] )
			? strtolower( trim( (string) $manifest['header_style'] ) ) : '';
		if ( preg_match( '/^header-(0[1-9]|[1-4][0-9]|50)$/', $style ) ) {
			return $style;
		}
		$assigned = self::hero_header_product_styles_for( $template_slug );
		return null !== $assigned ? $assigned['header_style'] : '';
	}

	/**
	 * Header template-part markup carrying the assigned header
	 * design class (pure, idempotent). Storefront header designs
	 * key off is-style-header-XX on the header group
	 * (.saas-site-header) in parts/header.html; child themes carry
	 * the assigned class, but provisioning copies the template
	 * package header part into a DB part, so the class is injected
	 * here on copy/refresh or the store renders the default header.
	 *
	 * Both the block comment className and the serialized wrapper
	 * div class are aligned; any existing is-style-header-* token
	 * is replaced, every other class and all content is preserved.
	 * When no group carries saas-site-header yet (generated
	 * fallback header), the first group gains both classes. Empty
	 * markup, markup without a group, and an invalid style slug
	 * are returned unchanged (safe fallback: the theme part, when
	 * no DB part exists, already carries its assigned class).
	 *
	 * @param string $content Header part block markup.
	 * @param string $header_style Assigned slug (header-01..50).
	 * @return string
	 */
	public static function with_header_style_class( $content, $header_style ) {
		$content      = (string) $content;
		$header_style = strtolower( trim( (string) $header_style ) );
		if ( '' === $content || ! preg_match( '/^header-(0[1-9]|[1-4][0-9]|50)$/', $header_style ) ) {
			return $content;
		}
		$style_class      = 'is-style-' . $header_style;
		$has_header_group = (bool) preg_match(
			'/<!-- wp:group \{[^>]*?"className"\s*:\s*"[^"]*\bsaas-site-header\b/',
			$content
		);
		$done             = false;
		$aligned          = preg_replace_callback(
			'/<!-- wp:group( \{.*?\})? -->([ \t\r\n]*<div class="([^"]*)")?/s',
			static function ( $m ) use ( &$done, $has_header_group, $style_class ) {
				if ( $done ) {
					return $m[0];
				}
				$attrs      = isset( $m[1] ) ? trim( $m[1] ) : '';
				$class_name = '';
				if ( preg_match( '/"className"\s*:\s*"([^"]*)"/', $attrs, $cm ) ) {
					$class_name = $cm[1];
				}
				$tokens    = array_filter( preg_split( '/\s+/', trim( $class_name ) ) );
				$is_header = in_array( 'saas-site-header', $tokens, true );
				if ( $has_header_group && ! $is_header ) {
					return $m[0];
				}
				$done      = true;
				$new_class = self::header_class_tokens( $class_name, $style_class );
				if ( preg_match( '/"className"\s*:\s*"[^"]*"/', $attrs ) ) {
					$attrs = (string) preg_replace(
						'/"className"\s*:\s*"[^"]*"/',
						'"className":"' . $new_class . '"',
						$attrs,
						1
					);
				} elseif ( '' !== $attrs ) {
					$attrs = '{"className":"' . $new_class . '",' . substr( $attrs, 1 );
				} else {
					$attrs = '{"className":"' . $new_class . '"}';
				}
				$out = '<!-- wp:group ' . $attrs . ' -->';
				if ( isset( $m[2] ) && '' !== $m[2] ) {
					$div_class = self::header_class_tokens( isset( $m[3] ) ? $m[3] : '', $style_class );
					$out      .= (string) preg_replace(
						'/<div class="[^"]*"/',
						'<div class="' . $div_class . '"',
						$m[2],
						1
					);
				}
				return $out;
			},
			$content
		);
		return null === $aligned ? $content : $aligned;
	}

	/**
	 * Class list with saas-site-header + the assigned
	 * is-style-header-XX ensured and any stale is-style-header-*
	 * removed, preserving every other token and its order (pure).
	 * An already-correct list is returned byte-identical.
	 *
	 * @param string $classes Space-separated class list.
	 * @param string $style_class Full is-style-header-XX class.
	 * @return string
	 */
	private static function header_class_tokens( $classes, $style_class ) {
		$tokens = array_values( array_filter( preg_split( '/\s+/', trim( (string) $classes ) ) ) );
		$stale  = array_filter(
			$tokens,
			static function ( $token ) use ( $style_class ) {
				return 0 === strpos( $token, 'is-style-header-' ) && $token !== $style_class;
			}
		);
		if ( ! $stale
			&& in_array( 'saas-site-header', $tokens, true )
			&& in_array( $style_class, $tokens, true ) ) {
			return (string) $classes;
		}
		$tokens = array_values(
			array_filter(
				$tokens,
				static function ( $token ) {
					return 0 !== strpos( $token, 'is-style-header-' );
				}
			)
		);
		if ( ! in_array( 'saas-site-header', $tokens, true ) ) {
			$tokens[] = 'saas-site-header';
		}
		$tokens[] = $style_class;
		return implode( ' ', $tokens );
	}

	/**
	 * Ensure a demo homepage carries the template's FAQ and contact
	 * form sections with their assigned Gutenberg block-style
	 * variants (is-style-faq-* / is-style-contact-*). The assigned
	 * pair comes from faq_contact_styles_for() when the template
	 * slug is known, otherwise from the template's bundled
	 * homepage pattern (new stores are provisioned from that same
	 * pattern, so demos and new stores agree). Blocks stay normal
	 * unlocked Gutenberg blocks; only the is-style-* class in
	 * className carries the layout, so owners keep full editor
	 * control.
	 *
	 * Existing FAQ/contact blocks keep their content and section
	 * classes; only their is-style-* variant is aligned. A missing
	 * block is inserted from the pattern (FAQ before contact /
	 * testimonials / newsletter, contact right after FAQ).
	 *
	 * The assigned hero style is likewise aligned on every
	 * hero-banner / image-slider block and the assigned
	 * product-grid style on every product-grid block (existing
	 * blocks only; hero/product sections are never inserted).
	 * Header style lives in the header template part, not the
	 * homepage: refresh_info aligns the DB header part class via
	 * with_header_style_class() (provisioning injects it on copy)
	 * and records the assigned slug as an option.
	 *
	 * @param string $content Homepage post content.
	 * @param string $pattern Bundled patterns/homepage.html markup.
	 * @param string $template_slug Template slug for the alignment map.
	 * @return string Updated content.
	 */
	public static function ensure_homepage_sections( $content, $pattern, $template_slug = '' ) {
		$content  = (string) $content;
		$assigned = self::faq_contact_styles_for( $template_slug );
		foreach ( array( 'faq', 'contact-form' ) as $block ) {
			$canonical = self::pattern_block( $pattern, $block );
			$style     = '';
			if ( null !== $assigned ) {
				$style = 'is-style-' . ( 'faq' === $block ? $assigned['faq_style'] : $assigned['contact_style'] );
			} elseif ( preg_match( '/"className"\s*:\s*"[^"]*\b(is-style-[a-z0-9-]+)/', $canonical, $m ) ) {
				$style = $m[1];
			}
			if ( '' === $canonical && '' === $style ) {
				continue;
			}
			if ( '' !== $canonical && '' !== $style && null !== $assigned ) {
				$canonical = self::with_block_style( $canonical, $block, $style );
			}
			$existing = self::pattern_block( $content, $block );
			if ( '' !== $existing ) {
				if ( '' === $style ) {
					continue;
				}
				$aligned = self::with_block_style( $existing, $block, $style );
				$pos     = strpos( $content, $existing );
				if ( false !== $pos ) {
					$content = substr( $content, 0, $pos ) . $aligned
						. substr( $content, $pos + strlen( $existing ) );
				}
				continue;
			}
			if ( '' === $canonical ) {
				continue;
			}
			// Missing block: insert the canonical pattern block.
			if ( 'contact-form' === $block ) {
				$faq = self::pattern_block( $content, 'faq' );
				if ( '' !== $faq ) {
					$pos = strpos( $content, $faq );
					if ( false !== $pos ) {
						$end     = $pos + strlen( $faq );
						$content = substr( $content, 0, $end ) . "\n\n" . $canonical
							. substr( $content, $end );
						continue;
					}
				}
			}
			if ( preg_match( '/<!-- wp:saas\/(contact-form|testimonials|newsletter)\b/', $content, $m, PREG_OFFSET_CAPTURE ) ) {
				$content = substr( $content, 0, $m[0][1] ) . $canonical . "\n\n"
					. substr( $content, $m[0][1] );
			} else {
				$content = rtrim( $content ) . "\n\n" . $canonical . "\n";
			}
		}
		return self::align_hero_product_styles( $content, $pattern, $template_slug );
	}

	/**
	 * Align the assigned hero/product-grid is-style-* variants on
	 * every hero-banner, image-slider and product-grid block in
	 * homepage content, preserving all other attributes/classes.
	 * Styles come from hero_header_product_styles_for() when the
	 * slug is known, otherwise from the bundled homepage pattern.
	 *
	 * @param string $content Homepage post content.
	 * @param string $pattern Bundled patterns/homepage.html markup.
	 * @param string $template_slug Template slug for the alignment map.
	 * @return string Updated content.
	 */
	private static function align_hero_product_styles( $content, $pattern, $template_slug = '' ) {
		$assigned = self::hero_header_product_styles_for( $template_slug );
		$styles   = array();
		foreach ( array( 'hero' => 'hero-banner', 'product' => 'product-grid' ) as $kind => $block ) {
			if ( null !== $assigned ) {
				$styles[ $kind ] = 'is-style-' . $assigned[ $kind . '_style' ];
				continue;
			}
			$canonical = self::pattern_block( $pattern, $block );
			if ( 'hero' === $kind && '' === $canonical ) {
				$canonical = self::pattern_block( $pattern, 'image-slider' );
			}
			if ( preg_match( '/"className"\s*:\s*"[^"]*\b(is-style-[a-z0-9-]+)/', $canonical, $m ) ) {
				$styles[ $kind ] = $m[1];
			}
		}
		if ( ! $styles ) {
			return (string) $content;
		}
		$aligned = preg_replace_callback(
			'/<!-- wp:saas\/(hero-banner|image-slider|product-grid)(?: \{.*?\})? \/-->/s',
			static function ( $m ) use ( $styles ) {
				$kind = 'product-grid' === $m[1] ? 'product' : 'hero';
				return isset( $styles[ $kind ] )
					? self::with_block_style( $m[0], $m[1], $styles[ $kind ] )
					: $m[0];
			},
			(string) $content
		);
		return null === $aligned ? (string) $content : $aligned;
	}

	/**
	 * Serialized block markup with its is-style-* class replaced by
	 * $style, preserving every other attribute and class (pure).
	 *
	 * @param string $markup Serialized block comment.
	 * @param string $block Block name without the saas/ prefix.
	 * @param string $style Full is-style-* class.
	 * @return string
	 */
	private static function with_block_style( $markup, $block, $style ) {
		$aligned = preg_replace_callback(
			'/("className"\s*:\s*")([^"]*)(")/',
			static function ( $m ) use ( $style ) {
				$classes = array_filter(
					explode( ' ', $m[2] ),
					static function ( $class ) {
						return '' !== $class && 0 !== strpos( $class, 'is-style-' );
					}
				);
				$classes[] = $style;
				return $m[1] . implode( ' ', $classes ) . $m[3];
			},
			(string) $markup,
			1
		);
		if ( null === $aligned ) {
			return (string) $markup;
		}
		if ( $aligned === $markup && false === strpos( $markup, '"className"' ) ) {
			$aligned = false !== strpos( $markup, '{' )
				? substr( $markup, 0, -strlen( '} /-->' ) ) . ',"className":"' . $style . '"} /-->'
				: '<!-- wp:saas/' . $block . ' {"className":"' . $style . '"} /-->';
		}
		return $aligned;
	}

	/**
	 * First serialized saas block of a name in markup ('' when none).
	 *
	 * @param string $markup Block markup.
	 * @param string $block Block name without the saas/ prefix.
	 * @return string
	 */
	private static function pattern_block( $markup, $block ) {
		if ( preg_match( '/<!-- wp:saas\/' . preg_quote( $block, '/' ) . ' \{.*?\} \/-->/s', (string) $markup, $m ) ) {
			return $m[0];
		}
		if ( preg_match( '/<!-- wp:saas\/' . preg_quote( $block, '/' ) . ' \/-->/', (string) $markup, $m ) ) {
			return $m[0];
		}
		return '';
	}

	/**
	 * Onboarding website-type slug for a registry website_type (pure).
	 *
	 * @param string $website_type Registry website_type value.
	 * @return string
	 */
	public static function type_slug_for( $website_type ) {
		$map = array(
			'general'    => 'general-ecommerce',
			'fashion'    => 'fashion',
			'grocery'    => 'grocery',
			'digital'    => 'digital-products',
			'sports'     => 'sports-fitness',
		);
		$website_type = strtolower( trim( (string) $website_type ) );
		return isset( $map[ $website_type ] ) ? $map[ $website_type ] : $website_type;
	}

	/**
	 * Demo definitions from the bundled template registry.
	 *
	 * @return array[] Each: template_slug, registry_name, website_type,
	 *                 type_slug, subdomain, business_name.
	 */
	public static function definitions() {
		$definitions = array();
		$registry    = null;
		$path        = TemplatePackage::base_dir() . 'registry.json';
		if ( is_file( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
			$decoded  = json_decode( (string) file_get_contents( $path ), true );
			$registry = is_array( $decoded ) && isset( $decoded['templates'] ) && is_array( $decoded['templates'] )
				? $decoded['templates'] : null;
		}
		if ( null === $registry ) {
			$registry = array();
			foreach ( TemplatePackage::available_slugs() as $slug ) {
				$registry[] = array( 'id' => $slug, 'name' => self::business_name_for( $slug ), 'website_type' => '' );
			}
		}
		foreach ( $registry as $template ) {
			$slug = isset( $template['id'] ) ? sanitize_title( (string) $template['id'] ) : '';
			if ( '' === $slug || ! TemplatePackage::exists( $slug ) ) {
				continue;
			}
			$styles        = self::hero_header_product_styles_for( $slug );
			$definitions[] = array(
				'template_slug' => $slug,
				'registry_name' => isset( $template['name'] ) ? (string) $template['name'] : self::business_name_for( $slug ),
				'website_type'  => isset( $template['website_type'] ) ? (string) $template['website_type'] : '',
				'type_slug'     => self::type_slug_for( isset( $template['website_type'] ) ? $template['website_type'] : '' ),
				'subdomain'     => self::subdomain_for( $slug ),
				'business_name' => self::business_name_for( $slug ),
				'description'   => isset( $template['description'] ) ? (string) $template['description'] : '',
				'categories'    => isset( $template['categories'] ) && is_array( $template['categories'] ) ? array_map( 'strval', $template['categories'] ) : array(),
				'premium'       => ! empty( $template['plan']['premium'] ),
				'hero_style'    => null !== $styles ? $styles['hero_style'] : '',
				'header_style'  => null !== $styles ? $styles['header_style'] : '',
				'product_style' => null !== $styles ? $styles['product_style'] : '',
			);
		}
		return $definitions;
	}

	/**
	 * Provisioning answers for one demo definition.
	 *
	 * @param array $definition Demo definition.
	 * @return array
	 */
	public static function answers_for( $definition ) {
		$name      = $definition['business_name'];
		$subdomain = $definition['subdomain'];
		$network   = function_exists( 'get_network' ) ? get_network() : null;
		$domain    = $network && ! empty( $network->domain ) ? $network->domain : 'shopeyai.com';
		return array(
			'business_name'        => $name,
			'legal_business_name'  => $name,
			'business_description' => $name . ' — a ready-to-go demo store built with Shopeyai.com, the eCommerce Website Builder with AI.',
			'business_email'       => 'hello@' . $subdomain . '.' . $domain,
			'support_email'        => 'hello@' . $subdomain . '.' . $domain,
			'business_phone'       => '(626) 679-1860',
			'business_address'     => '123 Main Street',
			'business_city'        => 'Los Angeles',
			'business_state'       => 'California',
			'business_postcode'    => '90001',
			'business_country'     => 'US',
			'business_timezone'    => 'America/Los_Angeles',
			'business_hours'       => "Monday - Saturday: 9:00 AM - 8:00 PM\nSunday: Closed",
			'store_currency'       => 'USD',
			'selling_locations'    => 'country',
			'shipping_methods'     => array( 'free_shipping' ),
			'payment_methods'      => array( 'cash_on_delivery' ),
			'subdomain'            => $subdomain,
			'template_slug'        => $definition['template_slug'],
			'demo_template'        => $definition['template_slug'],
			'header_style'         => isset( $definition['header_style'] ) ? $definition['header_style'] : '',
		);
	}


	/**
	 * Demo base domain: dev wildcard (*.dev.shopeyai.com) does
	 * not resolve, so dev demo links point at live demos.
	 *
	 * @param string $domain Network domain.
	 * @return string
	 */
	public static function demo_base_domain( $domain ) {
		$domain = strtolower( trim( (string) $domain ) );
		return 0 === strpos( $domain, 'dev.' ) ? substr( $domain, 4 ) : $domain;
	}

	/**
	 * Public template catalog for the main site /templates/ page
	 * (filter: shopeyai_template_catalog). One entry per bundled
	 * template: name, type, preview banner image (the template's
	 * own homepage hero image), and its live demo store URL
	 * (<slug-no-hyphens>.shopeyai.com).
	 *
	 * @param mixed $ignored Filter input, unused.
	 * @return array[]
	 */
	public static function catalog( $ignored = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- filter signature.
		$network = function_exists( 'get_network' ) ? get_network() : null;
		$domain  = self::demo_base_domain( $network && ! empty( $network->domain ) ? $network->domain : 'shopeyai.com' );
		$labels  = array(
			'general'    => 'General Store',
			'fashion'    => 'Fashion',
			'grocery'    => 'Grocery',
			'digital'    => 'Digital Products',
			'sports'     => 'Sports',
			'electronics' => 'Electronics Store',
			'beauty'     => 'Beauty Store',
			'jewelry'    => 'Jewelry Store',
			'furniture'  => 'Furniture Store',
			'pet-supplies' => 'Pet Supplies',
			'health-wellness' => 'Health & Wellness',
			'gift'       => 'Gift Shop',
			'home-garden' => 'Home & Garden',
			'book'       => 'Book Store',
			'auto-parts' => 'Auto Parts',
		);
		$catalog = array();
		foreach ( self::definitions() as $definition ) {
			$type      = $definition['website_type'];
			$catalog[] = array(
				'slug'        => $definition['template_slug'],
				'name'        => $definition['business_name'],
				'registry_name' => $definition['registry_name'],
				'type'        => $type,
				'type_label'  => isset( $labels[ $type ] ) ? $labels[ $type ] : ucfirst( $type ),
				'categories'  => $definition['categories'],
				'description' => $definition['description'],
				'premium'     => $definition['premium'],
				'hero_style'    => $definition['hero_style'],
				'header_style'  => $definition['header_style'],
				'product_style' => $definition['product_style'],
				'preview_image' => self::preview_image_for( $definition['template_slug'] ),
				'screenshot_url' => self::preview_image_for( $definition['template_slug'] ),
				// Child theme this template's demo runs and owners can
				// select in Appearance > Themes.
				'theme_slug'  => WebsiteTypeCatalog::child_theme_slug( $definition['template_slug'] ),
				'demo_url'    => 'https://' . $definition['subdomain'] . '.' . $domain . '/',
				'preview_url' => 'https://' . $definition['subdomain'] . '.' . $domain . '/',
			);
		}
		return $catalog;
	}

	/**
	 * Preview banner image for a template: its bundled screenshot
	 * (assets/screenshots/screenshot.png, the manifest-declared
	 * screenshot path) when that file exists, otherwise the hero
	 * imageUrl from its bundled homepage pattern ('' when none).
	 *
	 * @param string $template_slug Template slug.
	 * @return string
	 */
	public static function preview_image_for( $template_slug ) {
		$dir = TemplatePackage::package_dir( $template_slug );
		if ( null === $dir ) {
			return '';
		}
		$screenshot = 'assets/screenshots/screenshot.png';
		if ( is_file( $dir . $screenshot ) && defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ) {
			return ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'templates/'
				. strtolower( trim( (string) $template_slug ) ) . '/' . $screenshot;
		}
		$homepage = $dir . 'patterns/homepage.html';
		if ( ! is_file( $homepage ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
		$html = (string) file_get_contents( $homepage );
		if ( preg_match( '/"imageUrl"\s*:\s*"(https:[^"]+)"/', $html, $m ) ) {
			return html_entity_decode( $m[1], ENT_QUOTES );
		}
		if ( preg_match( '/"backgroundImage"\s*:\s*"(https:[^"]+)"/', $html, $m ) ) {
			return html_entity_decode( $m[1], ENT_QUOTES );
		}
		return '';
	}

	// -----------------------------------------------------------------
	// Seeding.
	// -----------------------------------------------------------------

	/**
	 * Current state of one demo: store row, site, job, status label.
	 *
	 * @param array $definition Demo definition.
	 * @return array
	 */
	public function status_for( $definition ) {
		$repository = $this->provisioning->repository();
		$store      = $repository->get_store_by_subdomain( $definition['subdomain'] );
		$site       = null;
		if ( is_multisite() ) {
			$network = get_network();
			$site    = get_site_by_path( $definition['subdomain'] . '.' . $network->domain, '/' );
		}
		$job    = $store ? $repository->get_latest_job_for_store( (int) $store->id ) : null;
		$status = 'missing';
		if ( $store && $store->blog_id ) {
			$status = 'published' === $store->status ? 'live' : (string) $store->status;
		} elseif ( $store ) {
			$status = $job ? 'job_' . $job->status : (string) $store->status;
		} elseif ( $site ) {
			$status = 'site_only';
		}
		return array(
			'definition' => $definition,
			'store'      => $store,
			'site'       => $site,
			'job'        => $job,
			'status'     => $status,
			'url'        => $store ? $this->provisioning->store_url( $store ) : 'https://' . $definition['subdomain'] . '.' . ( is_multisite() ? get_network()->domain : 'shopeyai.com' ) . '/',
		);
	}

	/**
	 * Whether an existing store/site may be refreshed as this demo:
	 * it is already marked as this template's demo, or it belongs to
	 * the current platform admin. Anything else is a conflict.
	 *
	 * @param array       $definition Demo definition.
	 * @param object|null $store      Existing store row.
	 * @param object|null $site       Existing multisite site.
	 * @return bool
	 */
	private function may_refresh( $definition, $store, $site ) {
		if ( $store ) {
			$metadata = json_decode( (string) $store->metadata_json, true );
			if ( is_array( $metadata ) && isset( $metadata['demo_template'] )
				&& $definition['template_slug'] === $metadata['demo_template'] ) {
				return true;
			}
			return (int) $store->owner_id === get_current_user_id();
		}
		if ( $site ) {
			switch_to_blog( (int) $site->blog_id );
			$marker = (string) get_option( 'saas_demo_template', '' );
			restore_current_blog();
			return $definition['template_slug'] === $marker;
		}
		return true;
	}

	/**
	 * Create or refresh one demo site. Idempotent.
	 *
	 * @param array $definition   Demo definition.
	 * @param bool  $run_now      Run provisioning synchronously (single
	 *                            demo) instead of queueing (all demos).
	 * @return array {template_slug, subdomain, business_name, action, status, url, message}
	 */
	public function seed_one( $definition, $run_now = false ) {
		$result = array(
			'template_slug' => $definition['template_slug'],
			'subdomain'     => $definition['subdomain'],
			'business_name' => $definition['business_name'],
			'action'        => 'none',
			'status'        => 'missing',
			'url'           => '',
			'message'       => '',
		);
		if ( ! current_user_can( 'manage_network' ) ) {
			$result['action']  = 'forbidden';
			$result['message'] = __( 'Only a platform admin can seed demo sites.', 'ecommerce-saas-manager' );
			return $result;
		}

		$state = $this->status_for( $definition );
		$store = $state['store'];
		$site  = $state['site'];
		$result['url'] = $state['url'];

		if ( ( $store || $site ) && ! $this->may_refresh( $definition, $store, $site ) ) {
			$result['action']  = 'conflict';
			$result['status']  = $state['status'];
			$result['message'] = __( 'Subdomain already belongs to another store; left untouched.', 'ecommerce-saas-manager' );
			return $result;
		}

		// Existing live demo: refresh name/info only, never reprovision
		// over its content or products.
		if ( $store && $store->blog_id && get_site( (int) $store->blog_id )
			&& in_array( $store->status, array( 'published', 'active', 'preview' ), true ) ) {
			$this->refresh_info( $definition, (int) $store->blog_id );
			$this->provisioning->repository()->update_store(
				(int) $store->id,
				array(
					'name'          => $definition['business_name'],
					'template_slug' => $definition['template_slug'],
				)
			);
			$result['action']  = 'updated';
			$result['status']  = $state['status'];
			$result['message'] = __( 'Existing demo: name and store info refreshed.', 'ecommerce-saas-manager' );
			return $result;
		}

		// Site exists without a store row (e.g. created by hand):
		// adopt it as the demo record, refresh info only.
		if ( ! $store && $site ) {
			$created = $this->provisioning->adopt_demo_site( $definition, (int) $site->blog_id, self::answers_for( $definition ) );
			if ( is_wp_error( $created ) ) {
				$result['action']  = 'error';
				$result['message'] = $created->get_error_message();
				return $result;
			}
			$this->refresh_info( $definition, (int) $site->blog_id );
			$result['action']  = 'adopted';
			$result['status']  = 'live';
			$result['message'] = __( 'Existing site adopted as demo; name and store info refreshed.', 'ecommerce-saas-manager' );
			return $result;
		}

		// Missing (or a store record whose provisioning never finished):
		// create/queue through the normal provisioning job.
		$created = $this->provisioning->create_demo_store( $definition, self::answers_for( $definition ), $run_now );
		if ( is_wp_error( $created ) ) {
			$result['action']  = 'error';
			$result['status']  = $state['status'];
			$result['message'] = $created->get_error_message();
			return $result;
		}
		$fresh            = $this->status_for( $definition );
		$result['action'] = $store ? 'requeued' : 'created';
		$result['status'] = $fresh['status'];
		$result['url']    = $fresh['url'];
		if ( $fresh['store'] && $fresh['store']->blog_id ) {
			$this->refresh_info( $definition, (int) $fresh['store']->blog_id );
		}
		$result['message'] = $run_now
			? __( 'Provisioning run finished; check the status.', 'ecommerce-saas-manager' )
			: __( 'Provisioning queued in the background.', 'ecommerce-saas-manager' );
		return $result;
	}

	/**
	 * Seed every demo (queued in the background, one job each).
	 *
	 * @return array[] Per-demo results.
	 */
	public function seed_all() {
		$results = array();
		foreach ( self::definitions() as $definition ) {
			$results[] = $this->seed_one( $definition, false );
		}
		return $results;
	}

	/**
	 * Refresh a demo site's name/info in place: title, description,
	 * business options, Woo store address, footer copyright line.
	 * Content and products are not touched.
	 *
	 * @param array $definition Demo definition.
	 * @param int   $blog_id    Site ID.
	 */
	private function refresh_info( $definition, $blog_id ) {
		$answers = self::answers_for( $definition );
		switch_to_blog( $blog_id );
		try {
			update_option( 'blogname', $definition['business_name'] );
			update_option( 'blogdescription', $answers['business_description'] );
			update_option( 'saas_demo_template', $definition['template_slug'] );
			update_option( 'saas_storefront_template_id', $definition['template_slug'] );
			// Assigned header design (header-01..50): recorded for
			// the storefront and aligned on the DB header part
			// below (refresh_header_part_style), since the copied
			// package part carries no is-style-header-* class.
			if ( ! empty( $definition['header_style'] ) ) {
				update_option( 'saas_template_header_style', $definition['header_style'] );
			}
			delete_option( 'ecommerce_saas_manager_color_pattern' );
			update_option( 'saas_business_name', $definition['business_name'] );
			update_option( 'saas_business_phone', $answers['business_phone'] );
			update_option( 'saas_business_email', $answers['business_email'] );
			update_option(
				'saas_business_address',
				$answers['business_address'] . ', ' . $answers['business_city'] . ', ' . $answers['business_state'] . ' ' . $answers['business_postcode'] . ', ' . $answers['business_country']
			);
			update_option( 'saas_business_hours', $answers['business_hours'] );
			$record = get_option( 'ecommerce_saas_manager_business_info', array() );
			$record = is_array( $record ) ? $record : array();
			update_option(
				'ecommerce_saas_manager_business_info',
				array_merge(
					$record,
					array(
						'business_name'        => $definition['business_name'],
						'legal_business_name'  => $definition['business_name'],
						'business_description' => $answers['business_description'],
						'business_email'       => $answers['business_email'],
						'support_email'        => $answers['support_email'],
						'business_phone'       => $answers['business_phone'],
						'business_address'     => $answers['business_address'],
						'business_city'        => $answers['business_city'],
						'business_state'       => $answers['business_state'],
						'business_postcode'    => $answers['business_postcode'],
						'business_country'     => $answers['business_country'],
						'business_hours'       => $answers['business_hours'],
					)
				)
			);
			update_option( 'woocommerce_store_address', $answers['business_address'] );
			update_option( 'woocommerce_store_city', $answers['business_city'] );
			update_option( 'woocommerce_store_postcode', $answers['business_postcode'] );
			update_option( 'woocommerce_default_country', 'US:CA' );
			$this->refresh_footer_copyright( $definition );
			$this->refresh_header_part_style( $definition );
			$this->refresh_homepage_styles( $definition );
			$this->refresh_homepage_products();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Make the footer template part carry this demo's exact
	 * copyright + powered-by line. Runs in the demo site context.
	 *
	 * @param array $definition Demo definition.
	 */
	private function refresh_footer_copyright( $definition ) {
		$line   = self::copyright_line( $definition['business_name'], (int) gmdate( 'Y' ) );
		$linked = '© ' . (int) gmdate( 'Y' ) . ' ' . $definition['business_name']
			. '. All rights reserved. Powered by <a href="https://shopeyai.com/">Shopeyai.com</a> - Your eCommerce Website Builder with AI';
		$parts  = get_posts(
			array(
				'post_type'      => 'wp_template_part',
				'post_status'    => 'publish',
				'name'           => 'footer',
				'posts_per_page' => 1,
			)
		);
		if ( ! $parts ) {
			return;
		}
		$part    = $parts[0];
		$content = (string) $part->post_content;
		if ( false !== strpos( $content, $line ) || false !== strpos( $content, $linked ) ) {
			return;
		}
		// Replace any existing copyright / powered-by paragraph text.
		$updated = preg_replace(
			'#©[^<]*(?:All rights reserved\.?)?(?:\s*Powered by[^<]*)?#u',
			$linked,
			$content,
			1
		);
		if ( null === $updated || $updated === $content ) {
			$updated = $content . "\n<!-- wp:paragraph -->\n<p class=\"has-text-align-center has-small-font-size\">" . $linked . "</p>\n<!-- /wp:paragraph -->\n";
		}
		wp_update_post(
			array(
				'ID'           => (int) $part->ID,
				'post_content' => wp_slash( $updated ),
			)
		);
	}

	/**
	 * Align the demo's DB header template part with its assigned
	 * header design class (is-style-header-XX on the
	 * .saas-site-header group). Existing demos were provisioned
	 * from the package header part without the class, so without
	 * this they render the default header instead of their
	 * assigned design. Only the class tokens change; all other
	 * part content is preserved, and a demo with no DB header
	 * part is left alone (the theme part carries the class).
	 * Demo site context.
	 *
	 * @param array $definition Demo definition.
	 */
	private function refresh_header_part_style( $definition ) {
		if ( empty( $definition['header_style'] ) ) {
			return;
		}
		$parts = get_posts(
			array(
				'post_type'      => 'wp_template_part',
				'post_status'    => 'publish',
				'name'           => 'header',
				'posts_per_page' => 1,
			)
		);
		if ( ! $parts ) {
			return;
		}
		$part    = $parts[0];
		$content = (string) $part->post_content;
		$updated = self::with_header_style_class( $content, $definition['header_style'] );
		if ( $updated === $content ) {
			return;
		}
		wp_update_post(
			array(
				'ID'           => (int) $part->ID,
				'post_content' => wp_slash( $updated ),
			)
		);
	}

	/**
	 * Apply this template's product/category block styles to the
	 * demo homepage (existing demos keep stored block attrs, so a
	 * pattern change alone never reaches them). Inserts a category
	 * grid when the homepage has none, and ensures the FAQ +
	 * contact form sections exist with their assigned block-style
	 * variants (from the bundled homepage pattern). Demo site
	 * context.
	 *
	 * @param array $definition Demo definition.
	 */
	private function refresh_homepage_styles( $definition ) {
		$front = (int) get_option( 'page_on_front' );
		if ( ! $front ) {
			return;
		}
		$post = get_post( $front );
		if ( ! $post ) {
			return;
		}
		$styles  = self::block_styles_for( $definition['template_slug'] );
		$content = (string) $post->post_content;
		$updated = preg_replace( '/"cardStyle":"[^"]+"/', '"cardStyle":"' . $styles['card_style'] . '"', $content );
		$updated = preg_replace_callback(
			'/<!-- wp:saas\/category-grid \{[^}]*\} \/-->/',
			static function ( $m ) use ( $styles ) {
				if ( false !== strpos( $m[0], '"variant":"' ) ) {
					return preg_replace( '/"variant":"[^"]+"/', '"variant":"' . $styles['category_variant'] . '"', $m[0], 1 );
				}
				return str_replace( 'wp:saas/category-grid {', 'wp:saas/category-grid {"variant":"' . $styles['category_variant'] . '",', $m[0] );
			},
			(string) $updated
		);
		if ( null === $updated ) {
			return;
		}
		if ( false === strpos( $updated, 'wp:saas/category-grid' ) ) {
			$block = "\n<!-- wp:saas/category-grid {\"variant\":\"" . $styles['category_variant'] . "\",\"heading\":\"Shop by Category\",\"desktopColumns\":4,\"tabletColumns\":3,\"mobileColumns\":2,\"hideEmpty\":true,\"className\":\"saas-section\"} /-->\n";
			if ( preg_match( '/<!-- wp:saas\/(faq|contact-form|newsletter|testimonials)\b/', $updated, $m, PREG_OFFSET_CAPTURE ) ) {
				$updated = substr( $updated, 0, $m[0][1] ) . $block . "\n" . substr( $updated, $m[0][1] );
			} else {
				$updated .= $block;
			}
		}
		$pattern = TemplatePackage::package_text( $definition['template_slug'], 'patterns/homepage.html' );
		if ( null !== $pattern && '' !== trim( $pattern ) ) {
			$updated = self::ensure_homepage_sections( $updated, $pattern, $definition['template_slug'] );
		}
		if ( $updated !== $content ) {
			wp_update_post( array( 'ID' => $front, 'post_content' => wp_slash( $updated ) ) );
		}
	}

	/**
	 * Homepage Latest/Featured sections must show the demo's shop
	 * products (generalbold showed "Products will appear here"
	 * while its shop was live): publish + make visible every
	 * sample product, feature the first 8 so Featured is full,
	 * touch the homepage, and purge page cache. Demo site context.
	 */
	private function refresh_homepage_products() {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending' ),
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Demo refresh only.
					array(
						'key'   => '_saas_sample_product',
						'value' => 'yes',
					),
				),
			)
		);
		$featured = 0;
		foreach ( (array) $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( ! $product ) {
				continue;
			}
			$changed = false;
			if ( 'publish' !== $product->get_status() ) {
				$product->set_status( 'publish' );
				$changed = true;
			}
			if ( 'visible' !== $product->get_catalog_visibility() ) {
				$product->set_catalog_visibility( 'visible' );
				$changed = true;
			}
			if ( $featured < 8 && ! $product->get_featured() ) {
				$product->set_featured( true );
				$changed = true;
			}
			if ( $product->get_featured() ) {
				$featured++;
			}
			if ( $changed ) {
				$product->save();
			}
		}
		$front = (int) get_option( 'page_on_front' );
		if ( $front ) {
			wp_update_post( array( 'ID' => $front ) );
			clean_post_cache( $front );
		}
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		// LiteSpeed / generic page-cache purge hooks, if present.
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed hook.
		do_action( 'saas_purge_page_cache' );
	}

	// -----------------------------------------------------------------
	// Admin page.
	// -----------------------------------------------------------------

	/**
	 * Handle seed actions (admin_init).
	 */
	public function handle_actions() {
		if ( ! is_network_admin() || empty( $_POST['esm_demo_action'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			return;
		}
		check_admin_referer( 'esm_demo_sites' );
		$action  = sanitize_key( wp_unslash( $_POST['esm_demo_action'] ) );
		$results = array();
		if ( 'seed_all' === $action ) {
			$results = $this->seed_all();
		} elseif ( 'seed_one' === $action ) {
			$slug = isset( $_POST['template_slug'] ) ? sanitize_title( wp_unslash( $_POST['template_slug'] ) ) : '';
			foreach ( self::definitions() as $definition ) {
				if ( $slug === $definition['template_slug'] ) {
					$results[] = $this->seed_one( $definition, true );
					break;
				}
			}
		}
		set_transient( 'esm_demo_sites_results_' . get_current_user_id(), $results, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( network_admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&seeded=1' ) );
		exit;
	}

	/**
	 * Render the Template Demo Sites page.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'ecommerce-saas-manager' ) );
		}
		$definitions = self::definitions();
		$results     = get_transient( 'esm_demo_sites_results_' . get_current_user_id() );
		$by_slug     = array();
		if ( is_array( $results ) ) {
			foreach ( $results as $row ) {
				$by_slug[ $row['template_slug'] ] = $row;
			}
		}
		$network_domain = is_multisite() ? get_network()->domain : 'shopeyai.com';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Template Demo Sites', 'ecommerce-saas-manager' ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %d: number of templates. */
					esc_html__( 'One public demo store per template (%d total), e.g. fashionmodern.%s as "Fashion Modern" with sample products, banner, testimonials, FAQ, newsletter, About/Contact and policies. Seeding is idempotent: existing demos only get name/info refreshed, and a subdomain owned by another store is reported and left untouched.', 'ecommerce-saas-manager' ),
					count( $definitions ),
					esc_html( $network_domain )
				);
				?>
			</p>
			<form method="post" style="margin:12px 0;">
				<?php wp_nonce_field( 'esm_demo_sites' ); ?>
				<button type="submit" name="esm_demo_action" value="seed_all" class="button button-primary">
					<?php esc_html_e( 'Create / update all demo sites', 'ecommerce-saas-manager' ); ?>
				</button>
				<span class="description"><?php esc_html_e( 'New demos are provisioned in the background; refresh this page to watch status. Use a row button to run one demo immediately.', 'ecommerce-saas-manager' ); ?></span>
			</form>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Template', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Demo site', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Business name', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Last action', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Action', 'ecommerce-saas-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $definitions as $definition ) : ?>
					<?php $state = $this->status_for( $definition ); ?>
					<tr>
						<td><strong><?php echo esc_html( $definition['registry_name'] ); ?></strong><br><code><?php echo esc_html( $definition['template_slug'] ); ?></code></td>
						<td><a href="<?php echo esc_url( $state['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $definition['subdomain'] . '.' . $network_domain ); ?></a></td>
						<td><?php echo esc_html( $definition['business_name'] ); ?></td>
						<td><?php echo esc_html( $state['status'] ); ?></td>
						<td>
							<?php
							if ( isset( $by_slug[ $definition['template_slug'] ] ) ) {
								$row = $by_slug[ $definition['template_slug'] ];
								echo esc_html( $row['action'] . ' — ' . $row['message'] );
							} else {
								echo '—';
							}
							?>
						</td>
						<td>
							<form method="post">
								<?php wp_nonce_field( 'esm_demo_sites' ); ?>
								<input type="hidden" name="template_slug" value="<?php echo esc_attr( $definition['template_slug'] ); ?>">
								<button type="submit" name="esm_demo_action" value="seed_one" class="button">
									<?php esc_html_e( 'Create / update', 'ecommerce-saas-manager' ); ?>
								</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
