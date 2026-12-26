<?php
/**
 * Storefront design fixes (v1.20.254, Arriba screenshots
 * 2026-12-26). The parent saas-storefront theme is not covered
 * by GitHub auto-pull (Manager + child themes only), so these
 * platform-wide fixes ship from Manager, which auto-deploys:
 *
 * 1. Latest Blog "View All Posts" button touched the dark
 *    Newsletter section below it (zero gap): the section now
 *    always carries clear bottom padding.
 * 2. Homepage testimonials ("WHAT OUR CUSTOMERS SAY") sat
 *    visually merged with the row above and the review cards
 *    looked faint: the section is now a separate tinted band
 *    with its own spacing, and each card has a stronger border
 *    + shadow and a comfortable gap. Carousel arrows/dots/
 *    autoplay and the maroon/gold palette (v1.20.253) are
 *    untouched.
 * 3. Shop page showed only the "Default sorting" dropdown:
 *    a category filter dropdown is injected beside it on the
 *    same toolbar line (category left, sorting right) on the
 *    shop and product-category archives. Selecting a category
 *    navigates to that category; "All Categories" returns to
 *    Shop. Results count stays hidden as before.
 *
 * @package EcommerceSaasManager\Modules\Blocks
 */

namespace EcommerceSaasManager\Modules\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StorefrontDesignFixes {

	/** Inject the category filter at most once per request. */
	private $filter_injected = false;

	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_design_css' ), 100 );
		add_filter( 'render_block', array( $this, 'inject_category_filter' ), 20, 2 );
	}

	/**
	 * Fixes 1 + 2 (section spacing/separation) and the toolbar
	 * layout for fix 3. Pure string so it is unit-testable.
	 *
	 * @return string
	 */
	public static function design_css() {
		return implode(
			'',
			array(
				// 1. View All Posts: never touch the next section.
				'main .saas-latest-blog{padding-bottom:3rem!important;margin-bottom:0!important}',
				'main .saas-latest-blog__all{margin-top:1.7rem;margin-bottom:.25rem}',
				// 2. Reviews: separate tinted band + distinct cards.
				'main .saas-testimonials{margin-top:2.5rem!important;margin-bottom:2.5rem!important;padding-top:2.75rem!important;padding-bottom:2.75rem!important;background:var(--saas-section-alt-bg,#f4f7fb)!important;border-top:1px solid rgba(110,31,46,.14);border-bottom:1px solid rgba(110,31,46,.14);border-radius:24px;box-sizing:border-box}',
				'body.home main .entry-content>.saas-testimonials{border-radius:0!important}',
				'main .saas-testimonials__header{margin-bottom:1.5rem}',
				'main .saas-testimonials__items{gap:1.5rem!important;padding:.5rem .25rem 1.25rem!important}',
				'main .saas-testimonial-card{background:#fff!important;border:1.5px solid rgba(110,31,46,.28)!important;box-shadow:0 14px 34px -12px rgba(16,35,68,.22)!important}',
				'@media(min-width:992px){main .saas-testimonials__items>.saas-testimonial-card{flex-basis:calc((100% - 3rem)/var(--saas-cols-desktop,3))!important;max-width:calc((100% - 3rem)/var(--saas-cols-desktop,3))!important}}',
				'@media(min-width:768px) and (max-width:991.98px){main .saas-testimonials__items>.saas-testimonial-card{flex-basis:calc((100% - 1.5rem)/var(--saas-cols-tablet,2))!important;max-width:calc((100% - 1.5rem)/var(--saas-cols-tablet,2))!important}}',
				// 3. Shop toolbar: category filter left, sorting right, same line.
				'main .wp-block-group:has(>.esm-shop-category-filter){justify-content:space-between!important}',
				'.esm-shop-category-filter{margin:0 auto 0 0;flex:0 1 auto;max-width:100%}',
				'.esm-shop-category-filter select{appearance:none;-webkit-appearance:none;border:1.5px solid #dbe4f2;border-radius:12px;background:#fff url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%230b2a5b\' stroke-width=\'2.4\'%3E%3Cpath d=\'m6 9 6 6 6-6\'/%3E%3C/svg%3E") right .8rem center/1rem no-repeat;color:#0b2a5b;font-weight:700;font-size:.92rem;min-height:2.75rem;padding:.55rem 2.4rem .55rem 1rem;cursor:pointer;max-width:100%}',
				'.esm-shop-category-filter select:focus{outline:2px solid rgba(23,78,166,.35);border-color:#174ea6}',
				'@media(max-width:767.98px){'
					. 'main .saas-latest-blog{padding-bottom:2.25rem!important}'
					. 'main .saas-testimonials{margin-top:1.75rem!important;margin-bottom:1.75rem!important;padding-top:2rem!important;padding-bottom:2rem!important}'
					. 'main .saas-testimonials__items{gap:1rem!important}'
					. '.esm-shop-category-filter{flex:1 1 calc(50% - .375rem);margin-right:0}'
					. '.esm-shop-category-filter select{width:100%}'
					. 'main .wp-block-group:has(>.esm-shop-category-filter)>.wp-block-woocommerce-catalog-sorting{flex:1 1 calc(50% - .375rem)}'
					. 'main .wp-block-group:has(>.esm-shop-category-filter)>.wp-block-woocommerce-catalog-sorting select{width:100%}'
					. '}',
				'@media(max-width:575.98px){'
					. '.esm-shop-category-filter,main .wp-block-group:has(>.esm-shop-category-filter)>.wp-block-woocommerce-catalog-sorting{flex:1 1 100%}'
					. '}',
			)
		);
	}

	public function enqueue_design_css() {
		if ( is_admin() ) {
			return;
		}
		wp_register_style( 'esm-storefront-design-fixes', false, array(), defined( 'ECOMMERCE_SAAS_MANAGER_VERSION' ) ? ECOMMERCE_SAAS_MANAGER_VERSION : '1.20.254' );
		wp_enqueue_style( 'esm-storefront-design-fixes' );
		wp_add_inline_style( 'esm-storefront-design-fixes', self::design_css() );
	}

	/**
	 * Flatten product categories into display rows (pure):
	 * hierarchical order with depth for indenting, empty
	 * categories dropped (a parent is kept when a descendant
	 * has products), Uncategorized always excluded.
	 *
	 * @param array $terms Term objects or arrays with
	 *                     term_id/name/slug/parent/count/url.
	 * @return array Rows: id, name, url, depth.
	 */
	public static function flatten_categories( $terms ) {
		$by_id = array();
		foreach ( (array) $terms as $term ) {
			$t = is_object( $term ) ? get_object_vars( $term ) : (array) $term;
			$id = isset( $t['term_id'] ) ? (int) $t['term_id'] : 0;
			if ( $id <= 0 ) {
				continue;
			}
			$slug = isset( $t['slug'] ) ? strtolower( (string) $t['slug'] ) : '';
			$name = isset( $t['name'] ) ? trim( (string) $t['name'] ) : '';
			if ( 'uncategorized' === $slug || 0 === strcasecmp( $name, 'Uncategorized' ) || '' === $name ) {
				continue;
			}
			$by_id[ $id ] = array(
				'id'     => $id,
				'name'   => $name,
				'url'    => isset( $t['url'] ) ? (string) $t['url'] : '',
				'parent' => isset( $t['parent'] ) ? (int) $t['parent'] : 0,
				'count'  => isset( $t['count'] ) ? (int) $t['count'] : 0,
			);
		}
		// Keep a term when it has products or a kept descendant.
		$keep = array();
		foreach ( $by_id as $id => $row ) {
			if ( $row['count'] > 0 ) {
				$keep[ $id ] = true;
				$parent      = $row['parent'];
				while ( $parent > 0 && isset( $by_id[ $parent ] ) && ! isset( $keep[ $parent ] ) ) {
					$keep[ $parent ] = true;
					$parent          = $by_id[ $parent ]['parent'];
				}
			}
		}
		$children = array();
		foreach ( $by_id as $id => $row ) {
			if ( ! isset( $keep[ $id ] ) ) {
				continue;
			}
			$parent = ( $row['parent'] > 0 && isset( $keep[ $row['parent'] ] ) ) ? $row['parent'] : 0;
			$children[ $parent ][] = $id;
		}
		$rows = array();
		$walk = function ( $parent, $depth ) use ( &$walk, &$rows, $children, $by_id ) {
			if ( empty( $children[ $parent ] ) ) {
				return;
			}
			$ids = $children[ $parent ];
			usort(
				$ids,
				static function ( $a, $b ) use ( $by_id ) {
					return strcasecmp( $by_id[ $a ]['name'], $by_id[ $b ]['name'] );
				}
			);
			foreach ( $ids as $id ) {
				$rows[] = array(
					'id'    => $id,
					'name'  => $by_id[ $id ]['name'],
					'url'   => $by_id[ $id ]['url'],
					'depth' => $depth,
				);
				$walk( $id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $rows;
	}

	/**
	 * Category filter dropdown HTML (pure, escapes everything).
	 *
	 * @param array  $rows       Rows from flatten_categories().
	 * @param string $shop_url   "All Categories" target (Shop).
	 * @param int    $current_id Current category term id, 0 on Shop.
	 * @return string '' when there is nothing to filter by.
	 */
	public static function category_filter_html( $rows, $shop_url, $current_id = 0 ) {
		if ( empty( $rows ) || ! is_string( $shop_url ) || '' === $shop_url ) {
			return '';
		}
		$options = '<option value="' . htmlspecialchars( $shop_url, ENT_QUOTES, 'UTF-8' ) . '"'
			. ( $current_id > 0 ? '' : ' selected="selected"' ) . '>All Categories</option>';
		foreach ( (array) $rows as $row ) {
			if ( empty( $row['url'] ) || empty( $row['name'] ) ) {
				continue;
			}
			$indent   = str_repeat( '&nbsp;&nbsp;&nbsp;', max( 0, (int) ( $row['depth'] ?? 0 ) ) );
			$options .= '<option value="' . htmlspecialchars( (string) $row['url'], ENT_QUOTES, 'UTF-8' ) . '"'
				. ( (int) ( $row['id'] ?? 0 ) === (int) $current_id ? ' selected="selected"' : '' )
				. '>' . $indent . htmlspecialchars( (string) $row['name'], ENT_QUOTES, 'UTF-8' ) . '</option>';
		}
		return '<div class="esm-shop-category-filter">'
			. '<label class="screen-reader-text" for="esm-shop-category-select">Filter by category</label>'
			. '<select id="esm-shop-category-select" aria-label="Filter by category" '
			. 'onchange="if(this.value){window.location.href=this.value;}">'
			. $options . '</select></div>';
	}

	/**
	 * Inject the category filter immediately before the catalog
	 * sorting block, only on Shop / product-category archives.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public function inject_category_filter( $block_content, $block ) {
		try {
			if ( $this->filter_injected
				|| ! is_string( $block_content ) || '' === $block_content
				|| ! is_array( $block )
				|| 'woocommerce/catalog-sorting' !== ( $block['blockName'] ?? '' )
				|| is_admin()
				|| ! function_exists( 'get_terms' ) ) {
				return $block_content;
			}
			$is_shop = function_exists( 'is_shop' ) && is_shop();
			$is_cat  = function_exists( 'is_product_taxonomy' ) && is_product_taxonomy( 'product_cat' );
			if ( ! $is_shop && ! $is_cat ) {
				return $block_content;
			}
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);
			if ( ! is_array( $terms ) || empty( $terms ) ) {
				return $block_content;
			}
			foreach ( $terms as $term ) {
				$link      = function_exists( 'get_term_link' ) ? get_term_link( $term ) : '';
				$term->url = ( is_string( $link ) && '' !== $link ) ? $link : '';
			}
			$shop_url = '';
			if ( function_exists( 'wc_get_page_permalink' ) ) {
				$shop_url = (string) wc_get_page_permalink( 'shop' );
			}
			if ( '' === $shop_url && function_exists( 'home_url' ) ) {
				$shop_url = home_url( '/shop/' );
			}
			$current_id = 0;
			if ( $is_cat && function_exists( 'get_queried_object' ) ) {
				$queried = get_queried_object();
				if ( $queried && isset( $queried->term_id, $queried->taxonomy )
					&& 'product_cat' === $queried->taxonomy ) {
					$current_id = (int) $queried->term_id;
				}
			}
			$filter = self::category_filter_html(
				self::flatten_categories( $terms ),
				$shop_url,
				$current_id
			);
			if ( '' === $filter ) {
				return $block_content;
			}
			$this->filter_injected = true;
			return $filter . $block_content;
		} catch ( \Throwable $e ) {
			// Never break the shop over a filter dropdown.
			return $block_content;
		}
	}
}
