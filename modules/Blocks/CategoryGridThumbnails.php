<?php
/**
 * Category grid thumbnails + testimonial palette (v1.20.253).
 *
 * The saas/category-grid block (saas-ecommerce-blocks) renders a
 * real product image FIRST and only falls back to the WooCommerce
 * category thumbnail (term meta thumbnail_id). When several
 * categories share the same products, every card therefore shows
 * the same first product cover and the owner's per-category
 * images (Products > Categories > thumbnail) never appear.
 * Manager rewrites each rendered category card to use that term's
 * own thumbnail_id image when one is set; cards without a term
 * thumbnail keep the rendered product image as the fallback.
 *
 * The older saas/testimonials block also ships hard-coded blue
 * label pill / initial avatars / arrows / dots; Manager enqueues
 * a small maroon/gold override so it matches the store palette
 * (same fixed colours as the Shopeyai widget blocks).
 *
 * @package EcommerceSaasManager\Modules\Blocks
 */

namespace EcommerceSaasManager\Modules\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CategoryGridThumbnails {

	public function register() {
		add_filter( 'render_block', array( $this, 'use_term_thumbnails' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_testimonial_palette' ), 99 );
	}

	/**
	 * Category slug from a rendered card link (pure). Handles
	 * pretty permalinks (/product-category/<slug>/, nested child
	 * slugs) and plain permalinks (?product_cat=<slug>).
	 *
	 * @param string $card Card HTML.
	 * @return string Slug or ''.
	 */
	public static function slug_from_card( $card ) {
		if ( ! is_string( $card ) || '' === $card ) {
			return '';
		}
		if ( preg_match( '#href=["\'][^"\']*/product-category/([^/"\'?#]+)#i', $card, $m ) ) {
			return strtolower( rawurldecode( $m[1] ) );
		}
		if ( preg_match( '#[?&](?:product_cat|product-category)=([^&"\'#]+)#i', $card, $m ) ) {
			return strtolower( rawurldecode( $m[1] ) );
		}
		return '';
	}

	/**
	 * Point a card's image at $url (pure): replaces the first
	 * <img> src, drops stale srcset/sizes so the browser cannot
	 * keep serving the old cover, refreshes alt, or swaps the
	 * initial-letter placeholder for a real image.
	 *
	 * @param string $card Card HTML.
	 * @param string $url  Category thumbnail URL.
	 * @param string $alt  Alt text (term name).
	 * @return string
	 */
	public static function replace_card_image( $card, $url, $alt = '' ) {
		if ( ! is_string( $card ) || '' === $card || ! is_string( $url ) || '' === $url ) {
			return $card;
		}
		$src = htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
		$alt = htmlspecialchars( (string) $alt, ENT_QUOTES, 'UTF-8' );
		if ( preg_match( '/<img\b[^>]*>/i', $card ) ) {
			$updated = preg_replace_callback(
				'/<img\b[^>]*>/i',
				static function ( $m ) use ( $src, $alt ) {
					$img = preg_replace( '/\ssrcset=["\'][^"\']*["\']/i', '', $m[0] );
					$img = preg_replace( '/\ssizes=["\'][^"\']*["\']/i', '', $img );
					if ( preg_match( '/\ssrc=["\'][^"\']*["\']/i', $img ) ) {
						$img = preg_replace_callback(
							'/\ssrc=["\'][^"\']*["\']/i',
							static function () use ( $src ) {
								return ' src="' . $src . '"';
							},
							$img,
							1
						);
					} else {
						$img = preg_replace( '/<img\b/i', '<img src="' . $src . '"', $img, 1 );
					}
					if ( '' !== $alt ) {
						if ( preg_match( '/\salt=["\'][^"\']*["\']/i', $img ) ) {
							$img = preg_replace_callback(
								'/\salt=["\'][^"\']*["\']/i',
								static function () use ( $alt ) {
									return ' alt="' . $alt . '"';
								},
								$img,
								1
							);
						} else {
							$img = preg_replace( '/<img\b/i', '<img alt="' . $alt . '"', $img, 1 );
						}
					}
					return $img;
				},
				$card,
				1
			);
			return is_string( $updated ) ? $updated : $card;
		}
		// No image rendered (initial placeholder): swap it in.
		$img     = '<img src="' . $src . '" alt="' . $alt . '" loading="lazy" />';
		$updated = preg_replace(
			'#<span class="saas-category-card__placeholder"[^>]*>.*?</span>#is',
			$img,
			$card,
			1
		);
		if ( is_string( $updated ) && $updated !== $card ) {
			return $updated;
		}
		$updated = preg_replace(
			'#(<span class="saas-category-card__image"[^>]*>)#i',
			'$1' . $img,
			$card,
			1
		);
		return is_string( $updated ) ? $updated : $card;
	}

	/**
	 * Rewrite saas/category-grid (and single category-card)
	 * cards to each term's own thumbnail_id image.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public function use_term_thumbnails( $block_content, $block ) {
		try {
			if ( ! is_string( $block_content ) || '' === $block_content
				|| ! is_array( $block )
				|| ! in_array( $block['blockName'] ?? '', array( 'saas/category-grid', 'saas/category-card' ), true )
				|| false === strpos( $block_content, 'saas-category-card' )
				|| ! function_exists( 'get_term_by' )
				|| ! function_exists( 'get_term_meta' ) ) {
				return $block_content;
			}
			$cache   = array();
			$updated = preg_replace_callback(
				'#<article class="saas-category-card\b.*?</article>#is',
				function ( $m ) use ( &$cache ) {
					$card = $m[0];
					$slug = self::slug_from_card( $card );
					if ( '' === $slug ) {
						return $card;
					}
					if ( ! array_key_exists( $slug, $cache ) ) {
						$cache[ $slug ] = null;
						$term           = get_term_by( 'slug', $slug, 'product_cat' );
						if ( $term && ! is_wp_error( $term ) ) {
							$thumb_id = (int) get_term_meta( (int) $term->term_id, 'thumbnail_id', true );
							if ( $thumb_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
								foreach ( array( 'woocommerce_thumbnail', 'medium_large', 'full' ) as $size ) {
									$url = wp_get_attachment_image_url( $thumb_id, $size );
									if ( is_string( $url ) && '' !== $url ) {
										$cache[ $slug ] = array( $url, (string) $term->name );
										break;
									}
								}
							}
						}
					}
					// No term thumbnail: keep the rendered product
					// image as the fallback.
					if ( null === $cache[ $slug ] ) {
						return $card;
					}
					return self::replace_card_image( $card, $cache[ $slug ][0], $cache[ $slug ][1] );
				},
				$block_content
			);
			return is_string( $updated ) ? $updated : $block_content;
		} catch ( \Throwable $e ) {
			// Never break the page/editor over a card image.
			return $block_content;
		}
	}

	/**
	 * Maroon/gold override for the older saas/testimonials block
	 * (hard-coded blue label pill / avatars / arrows / dots) and
	 * the Shopeyai testimonial widget, matching the fixed widget
	 * palette instead of blue block defaults.
	 *
	 * @return string
	 */
	public static function testimonial_palette_css() {
		return '.saas-testimonials__label{background:#f7e8ec!important;color:#6E1F2E!important;border:1px solid #C9A227}'
			. '.saas-testimonial-card__avatar--initial{background:linear-gradient(135deg,#8E2A3C,#6E1F2E)!important;color:#fff!important;border:2px solid #C9A227}'
			. '.saas-testimonial-card__avatar{border:2px solid #C9A227}'
			. '.saas-testimonials__arrow{border-color:#e3cdd4!important;color:#6E1F2E!important}'
			. '.saas-testimonials__arrow:hover,.saas-testimonials__arrow:focus-visible{background:#8E2A3C!important;color:#fff!important}'
			. '.saas-testimonials__dot{background:#d8c3c9!important}'
			. '.saas-testimonials__dot.is-active{background:#8E2A3C!important}'
			. '.saas-testimonial-card{border-color:rgba(110,31,46,.12)!important;box-shadow:0 10px 28px rgba(110,31,46,.10)!important}'
			. '.saas-testimonial-card__quote{color:#f3e2c7!important}'
			. '.saas-testimonial-card__stars{color:#C9A227!important}'
			. '.saas-testimonial-card__name{color:#6E1F2E!important}'
			. '.saas-testimonial-card__role{color:#7a6a6e!important}'
			. '.esm-testimonial-widget__avatar--initials{background:linear-gradient(135deg,#8E2A3C,#6E1F2E)!important;color:#fff!important}';
	}

	public function enqueue_testimonial_palette() {
		if ( is_admin() ) {
			return;
		}
		wp_register_style( 'esm-testimonial-palette', false, array(), defined( 'ECOMMERCE_SAAS_MANAGER_VERSION' ) ? ECOMMERCE_SAAS_MANAGER_VERSION : '1.20.253' );
		wp_enqueue_style( 'esm-testimonial-palette' );
		wp_add_inline_style( 'esm-testimonial-palette', self::testimonial_palette_css() );
	}
}
