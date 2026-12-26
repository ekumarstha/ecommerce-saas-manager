<?php
/**
 * Product Grid count honouring (v1.20.252).
 *
 * The saas/product-grid block (saas-ecommerce-blocks) renders
 * a fixed 8 products and ignores its own productCount
 * attribute, so a grid set to 12 in the editor — and the
 * bundled template patterns that ship productCount 12 — only
 * ever showed 8. Manager tops the rendered grid up to the
 * requested count (editor range 1-48) with the next products
 * from the same source, rendered with the blocks plugin's own
 * card helper so extra cards match the first 8 exactly.
 * Counts of 8 or less, a missing blocks plugin/helper, or any
 * failure leave the original markup untouched.
 *
 * @package EcommerceSaasManager\Modules\Blocks
 */

namespace EcommerceSaasManager\Modules\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductGridCount {

	/** Products the blocks plugin renders before Manager tops up. */
	const BASE_COUNT = 8;

	/** Editor maximum for productCount. */
	const MAX_COUNT = 48;

	public function register() {
		add_filter( 'render_block', array( $this, 'top_up_product_grid' ), 20, 2 );
	}

	/**
	 * Extra products needed beyond what already rendered
	 * (pure). Counting rendered cards — not assuming the base
	 * 8 — keeps this a no-op if the blocks plugin later
	 * honours productCount itself.
	 *
	 * @param array $attributes Block attributes.
	 * @param int   $rendered   Cards already in the markup.
	 * @return int
	 */
	public static function extra_count( $attributes, $rendered = self::BASE_COUNT ) {
		$count = isset( $attributes['productCount'] ) && is_numeric( $attributes['productCount'] )
			? (int) $attributes['productCount'] : self::BASE_COUNT;
		$count = max( 1, min( self::MAX_COUNT, $count ) );
		return max( 0, $count - max( 0, (int) $rendered ) );
	}

	/**
	 * Append the missing product cards to a saas/product-grid
	 * block whose productCount is above the base render.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public function top_up_product_grid( $block_content, $block ) {
		try {
			if ( ! is_string( $block_content ) || '' === $block_content
				|| ! is_array( $block ) || 'saas/product-grid' !== ( $block['blockName'] ?? '' ) ) {
				return $block_content;
			}
			$attributes = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			$rendered   = substr_count( $block_content, '<article class="saas-product-card ' );
			$extra      = self::extra_count( $attributes, $rendered );
			if ( $extra < 1 || $rendered < 1
				|| false === strpos( $block_content, 'saas-product-grid__items' )
				|| ! function_exists( 'wc_get_products' )
				|| ! function_exists( 'saas_blocks_render_product_card' ) ) {
				return $block_content;
			}
			$products = wc_get_products( $this->query_args( $attributes, $extra, $rendered ) );
			if ( ! $products ) {
				return $block_content;
			}
			$card_args = array(
				'card_style'       => isset( $attributes['cardStyle'] ) && is_scalar( $attributes['cardStyle'] ) ? sanitize_key( (string) $attributes['cardStyle'] ) : 'modern',
				'show_price'       => ! isset( $attributes['showPrice'] ) || filter_var( $attributes['showPrice'], FILTER_VALIDATE_BOOLEAN ),
				'show_rating'      => ! isset( $attributes['showRating'] ) || filter_var( $attributes['showRating'], FILTER_VALIDATE_BOOLEAN ),
				'show_add_to_cart' => ! isset( $attributes['showAddToCart'] ) || filter_var( $attributes['showAddToCart'], FILTER_VALIDATE_BOOLEAN ),
			);
			$cards = '';
			$ids   = array();
			foreach ( $products as $product ) {
				$level = ob_get_level();
				ob_start();
				try {
					$card = saas_blocks_render_product_card( $product, $card_args );
				} catch ( \Throwable $card_error ) {
					$card = '';
				}
				while ( ob_get_level() > $level ) {
					ob_end_clean();
				}
				if ( is_string( $card ) && '' !== $card ) {
					$cards .= $card;
					$ids[]  = (int) $product->get_id();
				}
			}
			if ( '' === $cards ) {
				return $block_content;
			}
			// Keep the blocks plugin's shown-products registry in
			// step so a later grid on the page stays distinct.
			if ( isset( $GLOBALS['saas_blocks_shown_product_ids'] ) && is_array( $GLOBALS['saas_blocks_shown_product_ids'] ) ) {
				$GLOBALS['saas_blocks_shown_product_ids'] = array_values(
					array_unique( array_merge( $GLOBALS['saas_blocks_shown_product_ids'], $ids ) )
				);
			}
			// Callback replacement: card HTML may contain $ signs
			// (prices) that preg_replace would read as backrefs.
			$updated = preg_replace_callback(
				'#</div>\s*</section>\s*$#',
				static function () use ( $cards ) {
					return $cards . '</div></section>';
				},
				$block_content,
				1
			);
			return is_string( $updated ) && $updated !== $block_content ? $updated : $block_content;
		} catch ( \Throwable $e ) {
			// Never break the page/editor over a grid top-up.
			return $block_content;
		}
	}

	/**
	 * Query for the next products from the grid's own source,
	 * mirroring the blocks plugin render (recent / featured /
	 * best-selling / sale / category), excluding products this
	 * page already showed when excludeShown is on.
	 *
	 * @param array $attributes Block attributes.
	 * @param int   $extra      Products still needed.
	 * @param int   $rendered   Cards already on the page.
	 * @return array
	 */
	private function query_args( $attributes, $extra, $rendered = self::BASE_COUNT ) {
		$source = isset( $attributes['source'] ) && is_scalar( $attributes['source'] )
			? sanitize_key( (string) $attributes['source'] ) : 'featured';
		$args   = array(
			'status'  => function_exists( 'saas_blocks_preview_mode' ) && saas_blocks_preview_mode()
				? array( 'publish', 'draft' ) : 'publish',
			'limit'   => $extra,
			'orderby' => 'date',
			'order'   => 'DESC',
		);
		switch ( $source ) {
			case 'featured':
				$args['featured'] = true;
				break;
			case 'best-selling':
				$args['orderby'] = 'popularity';
				break;
			case 'sale':
				$on_sale = function_exists( 'wc_get_product_ids_on_sale' ) ? wc_get_product_ids_on_sale() : array();
				if ( $on_sale ) {
					$args['include'] = $on_sale;
				}
				break;
			case 'category':
				$category = isset( $attributes['category'] ) && is_scalar( $attributes['category'] )
					? sanitize_title( (string) $attributes['category'] ) : '';
				if ( '' !== $category ) {
					$args['category'] = array( $category );
				}
				break;
			default:
				break;
		}
		$exclude_shown = ! isset( $attributes['excludeShown'] )
			|| filter_var( $attributes['excludeShown'], FILTER_VALIDATE_BOOLEAN );
		$shown         = isset( $GLOBALS['saas_blocks_shown_product_ids'] ) && is_array( $GLOBALS['saas_blocks_shown_product_ids'] )
			? array_map( 'intval', $GLOBALS['saas_blocks_shown_product_ids'] ) : array();
		$offset        = isset( $attributes['offset'] ) && is_numeric( $attributes['offset'] )
			? max( 0, (int) $attributes['offset'] ) : 0;
		if ( $exclude_shown && $shown ) {
			$args['exclude'] = $shown;
			if ( ! empty( $args['include'] ) ) {
				$args['include'] = array_values( array_diff( $args['include'], $shown ) );
			}
			if ( $offset > 0 ) {
				$args['offset'] = $offset;
			}
		} else {
			// Same slice the base render took, continued: skip the
			// offset plus the cards already on the page.
			$args['offset'] = $offset + max( 0, (int) $rendered );
		}
		return $args;
	}
}
