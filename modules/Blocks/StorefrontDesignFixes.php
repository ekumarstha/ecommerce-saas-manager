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
 * 4. Team Orders category page (v1.20.255, fixed v1.20.256,
 *    fallback injection v1.20.257):
 *    clicking Team Orders always shows Team Wear products
 *    (its native archive only lists subcategories), each
 *    card with a prominent Customize button linking directly
 *    to the customize builder page
 *    (/customize-product/?product_id=ID, the
 *    myecommercey-product-customizer plugin; permalink +
 *    #esm-customize-builder only as fallback when no builder
 *    page exists). Display fix only; no products or
 *    categories are moved. Customizable products (MPC
 *    product_enabled logic or _esm_customizable) on
 *    shop/category lists generally get the same Customize
 *    button; the existing view / add-to-cart (Buy Blank)
 *    path stays. The Arriba archive template renders no
 *    woocommerce/product-collection block (subcategory
 *    display), so v1.20.257 also appends the grid after the
 *    first reliably-rendered archive block (breadcrumbs /
 *    query title / term description / catalog sorting),
 *    exactly once per request, shared flag with the
 *    product-collection replacement. v1.20.258: on Team
 *    Orders the hero subcategory pills show ONLY customize
 *    categories (Team Wear / categories with explicitly
 *    customizable products / curated MPC-enabled categories;
 *    All Products + Uncategorized removed), and every link
 *    on a customizable card (image, title, Customize button)
 *    goes directly to the customize builder page — no
 *    View / Buy Blank link on the Team Wear grid cards.
 *    Native Select options / Add to cart buttons stay.
 * 5. Compact header (v1.20.259): white header row was too
 *    tall with a big gap under the logo before the menu row
 *    (1rem top padding, empty social row + block gaps, menu
 *    margin/padding, tall logo). Header padding, menu
 *    spacing and logo height are tightened, empty social
 *    row hidden, brand/search/actions stay center-aligned;
 *    sticky header behaviour is untouched.
 * 6. Category-based shop filters (v1.20.260): beside the
 *    category dropdown, Price / Size / Color (and other
 *    product attributes actually present) dropdowns whose
 *    options come from the CURRENT category's products only
 *    (Shop = all products). A filter with nothing useful to
 *    offer in that category (e.g. Bags with no size/color)
 *    is hidden. Native WooCommerce params drive the query
 *    (min_price/max_price, filter_<attribute> +
 *    query_type_<attribute>=or); sorting/search/other
 *    filters are preserved, selected state survives reload,
 *    and Clear filters resets price/attribute filters.
 * 7. Mobile storefront fixes (v1.20.261, iPhone check):
 *    store name truncated with an ellipsis ("SPORTS …")
 *    because the title was nowrap/ellipsis at 1rem+ in a
 *    squeezed brand column; the sticky header/menu covered
 *    content tops (scroll padding only allowed for the thin
 *    menu bar, not the whole sticky header, and a hidden
 *    admin bar still offset it); tapping Open menu showed a
 *    blank white panel (menu links are white for the green
 *    bar, and the overlay background is white, with the
 *    link row still laid out as a horizontal nowrap strip);
 *    card Add to cart / Select options wrapped over several
 *    lines (desktop-size button text/padding + cart icon in
 *    a half-width card). All fixed mobile-only below;
 *    desktop is unchanged.
 * 8. Customer Reviews box padding (v1.20.262): the tinted
 *    testimonials band had top/bottom padding only, so the
 *    "WHAT OUR CUSTOMERS SAY" heading and cards sat tight
 *    against the left/right edges. The box now carries
 *    proper inner padding on all sides, desktop + mobile.
 *    v1.20.263 also removes the tinted band background
 *    (transparent page background; cards keep their
 *    border/shadow so they stay distinct).
 * 9. Header content in the content area (v1.20.263): the
 *    sports header row and green menu ran edge-to-edge
 *    (logo far left, cart far right on wide screens). The
 *    top row, social row and menu items now sit in the same
 *    centered content container as the page body; the
 *    announcement/green backgrounds stay full width with
 *    their text/items inside the container. Mobile keeps
 *    full width with normal padding.
 * 10. Reviews + archive content area (v1.20.264): the
 *    v1.20.262/263 reviews rules lost live — the block is
 *    section.saas-testimonials.saas-section (pattern
 *    className) as a direct .entry-content child, and the
 *    theme homepage rules
 *    (body.home main :is(.saas-section){padding-inline:0}
 *    and the entry-content full-width padding-inline rule)
 *    out-specify `main .saas-testimonials`, so the light
 *    panel stayed and the heading sat flush to its edge.
 *    High-specificity selectors matching the real markup
 *    (incl. .has-background / .saas-section-alt variants
 *    and a wrapping group panel) now force transparent
 *    background and left/right inset. Shop/category
 *    archives likewise ran edge-to-edge (alignfull blocks
 *    + 100vw category hero): every direct archive main
 *    child (hero, description, filter toolbar, product
 *    grid incl. the injected Team Orders grid) is kept in
 *    the same centered content container as the header.
 * 11. Page header background full width (v1.20.266): the
 *    Team Orders hero then showed as a light rounded panel
 *    inside the container. User: "make all page header
 *    background color full width" — category hero, shop/
 *    page breadcrumb + title band and the product title
 *    bar now bleed edge-to-edge with square edges, while
 *    their text/content stays padded inside the same
 *    centered content container. Archive grid/filters and
 *    the reviews section (background removed) unchanged.
 *    v1.20.276: shop band still contained — the 10b archive
 *    container rule uses main#wp--skip-link--target (ID
 *    specificity) and out-ranked the plain main.wp-block-group
 *    title selectors despite coming first. The real shop
 *    markup is archive-product.html: main.wp-block-group.
 *    alignwide > breadcrumbs + h1.wp-block-query-title (the
 *    tinted band is those elements' own background, theme
 *    custom.css section 21). ID variants added so shop (and
 *    account/cart/checkout page titles, same markup) bleed
 *    full width; filters/grid stay in the container.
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

	/** Team Wear grid injected on Team Orders (once only). */
	private $team_grid_injected = false;

	/** Cached wrapped Team Wear grid ('' = none, null = unbuilt). */
	private $team_grid_section = null;

	/** Cached MPC builder page base URL ('' = none found). */
	private $builder_base = null;

	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_design_css' ), 100 );
		add_action( 'wp_footer', array( $this, 'print_footer_fix' ), 999 );
		add_filter( 'render_block', array( $this, 'inject_category_filter' ), 20, 2 );
		// After the storefront hero (priority 15) renders the
		// subcategory pills, keep only customize categories.
		add_filter( 'render_block', array( $this, 'filter_team_orders_chips' ), 20, 2 );
		add_filter( 'render_block', array( $this, 'inject_team_orders_grid' ), 20, 2 );
		add_filter( 'render_block', array( $this, 'customize_product_list' ), 20, 2 );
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
				// 5. Compact header: no big gap under the logo.
				'.saas-announcement-bar{padding-top:.35rem!important;padding-bottom:.35rem!important}',
				'.esm-testimonial-widget__card>*{flex:0 0 auto!important;height:auto!important;min-height:0!important;display:block!important;background:transparent!important}',
				'.esm-testimonial-widget__person{display:flex!important;align-items:center!important}',
				'.esm-testimonial-widget__avatar{flex:0 0 56px!important;width:56px!important;height:56px!important;border-radius:50%!important}',
				'[class*="account-dropdown"],[class*="profile-dropdown"]{display:none!important}',
				'.saas-header-actions:hover [class*="account-dropdown"],.saas-header-actions:hover [class*="profile-dropdown"]{display:block!important;position:absolute!important;top:100%!important;right:0!important;z-index:1005!important}',
				'.saas-header-brand .wp-block-site-logo img{max-height:5rem!important}',
				'.saas-site-header{padding-top:.5rem!important;padding-bottom:.5rem!important}',
				'.saas-site-header .saas-header-main{align-items:center!important;row-gap:.5rem!important;margin-top:0!important;margin-bottom:0!important}',
				'.saas-header-brand{align-items:center!important}',
				'.saas-header-brand .wp-block-site-logo{margin:0!important;line-height:0}',
				'.saas-header-brand .wp-block-site-logo img{max-height:3rem!important;width:auto!important;display:block}',
				'.saas-header-brand-text>*{margin:0!important}',
				'.saas-header-social:not(:has(a)){display:none!important}',
				'.saas-site-header .saas-header-social{margin-top:.25rem!important;margin-bottom:0!important}',
				'.saas-site-header .saas-header-menu{margin-top:.5rem!important;padding-top:.5rem!important;padding-bottom:.5rem!important}',
				'@media(max-width:767.98px){.saas-site-header{padding-top:.4rem!important;padding-bottom:.4rem!important}.saas-header-brand .wp-block-site-logo img{max-height:2.25rem!important}.saas-site-header .saas-header-menu{margin-top:.4rem!important;padding-top:.45rem!important;padding-bottom:.45rem!important}body.myecommercey-sports .saas-sports-menu{margin-top:0!important}}',
				// 1. View All Posts: never touch the next section.
				'main .saas-latest-blog{padding-bottom:3rem!important;margin-bottom:0!important}',
				'main .saas-latest-blog__all{margin-top:1.7rem;margin-bottom:.25rem}',
				// 2. Reviews: separate tinted band + distinct cards.
				'main .saas-testimonials{margin-top:2.5rem!important;margin-bottom:2.5rem!important;padding:2.75rem clamp(1.5rem,4vw,3rem)!important;background:transparent!important;border-radius:24px;box-sizing:border-box}',
				'body.home main .entry-content>.saas-testimonials{border-radius:0!important}',
				'main .saas-testimonials__header{margin-bottom:1.5rem}',
				'main .saas-testimonials__items{gap:1.5rem!important;padding:.5rem .25rem 1.25rem!important}',
				'main .saas-testimonial-card{background:#fff!important;border:1.5px solid rgba(110,31,46,.28)!important;box-shadow:0 14px 34px -12px rgba(16,35,68,.22)!important}',
				'@media(min-width:992px){main .saas-testimonials__items>.saas-testimonial-card{flex-basis:calc((100% - 3rem)/var(--saas-cols-desktop,3))!important;max-width:calc((100% - 3rem)/var(--saas-cols-desktop,3))!important}}',
				'@media(min-width:768px) and (max-width:991.98px){main .saas-testimonials__items>.saas-testimonial-card{flex-basis:calc((100% - 1.5rem)/var(--saas-cols-tablet,2))!important;max-width:calc((100% - 1.5rem)/var(--saas-cols-tablet,2))!important}}',
				// 3+6. Shop toolbar: filters left, sorting right, same line.
				'main .wp-block-group:has(>.esm-shop-filters){justify-content:space-between!important;align-items:center;gap:.75rem}',
				'.esm-shop-filters{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin:0 auto 0 0;flex:1 1 auto;min-width:0;max-width:100%}',
				'.esm-shop-category-filter,.esm-shop-filter{flex:0 1 auto;max-width:100%}',
				'.esm-shop-category-filter select,.esm-shop-filter select{appearance:none;-webkit-appearance:none;border:1.5px solid #dbe4f2;border-radius:12px;background:#fff url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%230b2a5b\' stroke-width=\'2.4\'%3E%3Cpath d=\'m6 9 6 6 6-6\'/%3E%3C/svg%3E") right .8rem center/1rem no-repeat;color:#0b2a5b;font-weight:700;font-size:.92rem;min-height:2.75rem;padding:.55rem 2.4rem .55rem 1rem;cursor:pointer;max-width:100%}',
				'.esm-shop-category-filter select:focus,.esm-shop-filter select:focus{outline:2px solid rgba(23,78,166,.35);border-color:#174ea6}',
				'.esm-shop-clear-filters{font-weight:700;font-size:.92rem;color:#174ea6!important;text-decoration:underline!important;white-space:nowrap;padding:.55rem .25rem}',
				// 4. Product list cards + Customize action.
				'.esm-card-customize{display:flex;align-items:center;justify-content:center;gap:.5rem;margin:0 1.1rem .6rem;min-height:3rem;padding:.75rem 1rem;border-radius:12px;background:var(--wp--preset--color--primary,#0a7a33);color:#fff!important;font-size:.98rem;font-weight:800;text-decoration:none!important;box-sizing:border-box;transition:filter .15s ease,transform .15s ease}',
				'.esm-card-customize:hover,.esm-card-customize:focus-visible{filter:brightness(.92);transform:translateY(-1px)}',
				'.esm-card-view{display:flex;align-items:center;justify-content:center;margin:0 1.1rem 1.15rem;padding:.45rem 1rem;color:#0b2a5b!important;font-size:.92rem;font-weight:700;text-decoration:none!important}',
				'.esm-card-view:hover{text-decoration:underline!important}',
				'main .wc-block-product:has(>.esm-card-customize) .wp-block-woocommerce-product-button{margin-bottom:1.15rem!important}',
				'.esm-team-orders-note{margin:0 0 1.25rem;color:#42526b;font-size:1rem;line-height:1.55}',
				'.esm-team-orders-grid-wrap{width:100%;max-width:100%;margin:1.5rem auto 2.5rem;box-sizing:border-box}',
				'main .wp-block-group>.esm-team-orders-grid-wrap{flex:1 1 100%}',
				'.esm-team-wear-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1.1rem;margin:0;padding:0;list-style:none}',
				'.esm-team-wear-grid .esm-card-customize{margin-bottom:1.15rem}',
				'@media(max-width:991.98px){.esm-team-wear-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}',
				'#esm-customize-builder{scroll-margin-top:7.5rem}',
				'#esm-customize-builder:target{outline:3px solid var(--wp--preset--color--primary,#0a7a33);outline-offset:4px}',
				'@media(max-width:767.98px){'
					. 'main .saas-latest-blog{padding-bottom:2.25rem!important}'
					. '.esm-card-customize{margin-inline:.8rem;min-height:2.75rem;padding:.65rem .6rem;font-size:.92rem}'
					. '.esm-card-view{margin-inline:.8rem}'
					. '.esm-team-wear-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:.8rem}'
					. 'main .saas-testimonials{margin-top:1.75rem!important;margin-bottom:1.75rem!important;padding:2rem 1.15rem!important}'
					. 'main .saas-testimonials__items{gap:1rem!important}'
					. '.esm-shop-filters{flex:1 1 100%;margin-right:0}'
					. '.esm-shop-category-filter,.esm-shop-filter{flex:1 1 calc(50% - .25rem)}'
					. '.esm-shop-category-filter select,.esm-shop-filter select{width:100%}'
					. 'main .wp-block-group:has(>.esm-shop-filters)>.wp-block-woocommerce-catalog-sorting{flex:1 1 calc(50% - .375rem);margin-left:auto}'
					. 'main .wp-block-group:has(>.esm-shop-filters)>.wp-block-woocommerce-catalog-sorting select{width:100%}'
					. '}',
				'@media(max-width:575.98px){'
					. '.esm-shop-category-filter,.esm-shop-filter{flex:1 1 calc(50% - .25rem)}'
					. 'main .wp-block-group:has(>.esm-shop-filters)>.wp-block-woocommerce-catalog-sorting{flex:1 1 100%}'
					. '}',
				// 7. Mobile storefront fixes (see docblock).
				'@media(max-width:767.98px){'
					// Store name fits in full: smaller fluid size,
					// wrap allowed, no ellipsis; tighter logo/icons
					// so search + cart/account still fit one row.
					. '.saas-site-header .saas-header-main{column-gap:.5rem!important;padding-left:.85rem!important;padding-right:.85rem!important}'
					. '.saas-header-brand{gap:.45rem!important;min-width:0!important}'
					. '.saas-header-brand .wp-block-site-logo img{max-height:2rem!important;max-width:2rem!important}'
					. '.saas-header-brand-text{flex:1 1 auto;min-width:0}'
					. '.saas-header-brand .wp-block-site-title{font-size:clamp(.8rem,4.4vw,1.02rem)!important;line-height:1.12!important;letter-spacing:-.02em;white-space:normal!important;overflow:visible!important;text-overflow:clip!important;overflow-wrap:break-word}'
					. '.saas-header-brand .wp-block-site-title a{white-space:normal!important;overflow-wrap:break-word}'
					. '.saas-header-actions{gap:.55rem!important;margin-right:2.55rem!important;flex-wrap:nowrap!important}'
					. '.saas-header-actions svg{width:1.25rem!important;height:1.25rem!important}'
					. '.saas-header-search .saas-search-toggle{width:2.3rem!important;height:2.3rem!important;min-width:2.3rem!important}'
					// Sticky header/menu: pin flush to the top (no
					// hidden-admin-bar offset), clear separation
					// shadow, and scroll padding/margin tall enough
					// for the whole sticky header so hero/product
					// tops are never covered on anchor/scroll-to.
					. 'html{scroll-padding-top:9.5rem!important}'
					. '.saas-site-header,body.admin-bar .saas-site-header{top:0!important}'
					. '.saas-site-header .saas-header-menu{box-shadow:0 6px 14px -8px rgba(4,61,22,.45)}'
					. 'main{margin-top:0!important}'
					. 'main>:first-child{margin-top:0!important}'
					. 'main :is(section,h1,h2,h3,.saas-hero-banner,.saas-product-grid,.saas-category-grid){scroll-margin-top:9.5rem!important}'
					// Open-menu overlay: dark tappable links in a
					// vertical list on the white panel (links were
					// white-on-white in a horizontal nowrap strip).
					. '.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open,header.wp-block-template-part .wp-block-navigation__responsive-container.is-menu-open{display:flex!important;position:fixed!important;inset:0!important;width:100vw!important;height:100dvh!important;max-height:100dvh!important;z-index:100000!important;background:#fff!important;color:#0b2a5b!important;overflow-y:auto!important;overscroll-behavior:contain;padding:4.5rem 1.25rem 2rem!important;box-sizing:border-box;visibility:visible!important;opacity:1!important}'
					. '.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__responsive-dialog,.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__responsive-container-content{width:100%!important;max-width:100%!important;visibility:visible!important;opacity:1!important}'
					. '.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__container{display:flex!important;flex-direction:column!important;flex-wrap:nowrap!important;align-items:stretch!important;gap:0!important;width:100%!important;margin:0!important;padding:0!important;visibility:visible!important;opacity:1!important}'
					. '.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-item{display:block!important;width:100%!important;visibility:visible!important;opacity:1!important}'
					. '.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open a{display:flex!important;align-items:center;color:#0b2a5b!important;background:transparent!important;font-size:1.05rem!important;font-weight:700!important;line-height:1.3;padding:.85rem .25rem!important;border-bottom:1px solid #e6ebf5;white-space:normal!important;visibility:visible!important;opacity:1!important;pointer-events:auto!important}'
					. '.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open .saas-menu-sale a{color:#d92d20!important}'
					. '.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__submenu-container{position:static!important;display:block!important;width:100%!important;padding-left:1rem!important;box-shadow:none!important;visibility:visible!important;opacity:1!important}'
					. '.saas-header-menu .wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation__responsive-container-close{display:inline-flex!important;position:fixed!important;top:.85rem!important;right:.85rem!important;z-index:100001!important;width:2.75rem!important;height:2.75rem!important;align-items:center;justify-content:center;color:#0b2a5b!important;background:#eef3fb!important;border:0!important;border-radius:999px!important;visibility:visible!important;opacity:1!important;pointer-events:auto!important}'
					// Card buttons one line: compact nowrap text,
					// smaller padding/icon (Add to cart, Select
					// options, Customize alike).
					. 'main .wp-block-woocommerce-product-button{margin-inline:.6rem!important}'
					. 'main .wp-block-woocommerce-product-button .wp-block-button__link,main .woocommerce ul.products li.product .button,main .saas-product-card .add_to_cart_button,main .saas-product-card .button,main .esm-card-customize{white-space:nowrap!important;font-size:.82rem!important;line-height:1.2!important;padding:.62rem .35rem!important;min-height:2.6rem!important;gap:.35rem!important;letter-spacing:0!important;box-sizing:border-box}'
					. 'main .wp-block-woocommerce-product-button .wp-block-button__link::before,main .woocommerce ul.products li.product .button::before{width:1rem!important;height:1rem!important}'
					. '}',
				// 9. Header content in the content area: top row +
				// social row in the centered page container, menu
				// items + announcement text inset to the same
				// container (backgrounds stay full width).
				'.saas-announcement-bar{padding-left:max(1.25rem,calc((100% - var(--saas-container,1200px))/2 + 1.25rem))!important;padding-right:max(1.25rem,calc((100% - var(--saas-container,1200px))/2 + 1.25rem))!important;box-sizing:border-box}',
				'@media(min-width:768px){'
					. '.saas-site-header .saas-header-main,.saas-site-header .saas-header-social{width:100%!important;max-width:calc(var(--saas-container,1200px) + 2.5rem)!important;margin-left:auto!important;margin-right:auto!important;padding-left:1.25rem!important;padding-right:1.25rem!important;box-sizing:border-box}'
					. '.saas-site-header .saas-header-menu{width:100%!important;max-width:none!important;padding-left:max(1.25rem,calc((100% - var(--saas-container,1200px))/2 + 1.25rem))!important;padding-right:max(1.25rem,calc((100% - var(--saas-container,1200px))/2 + 1.25rem))!important;box-sizing:border-box}'
					. '.saas-header-menu .wp-block-navigation{max-width:100%}'
					. '}',
				// 10a. Reviews: real markup is
				// section.saas-testimonials.saas-section.wp-block-
				// saas-testimonials as a direct .entry-content
				// child (pattern className saas-section). Theme
				// homepage padding-inline rules out-specify the
				// plain `main .saas-testimonials` rule above, so
				// match the actual classes with higher
				// specificity, last in the cascade: no panel
				// background (inline/block bg included), heading/
				// badge/cards/dots inset left/right.
				'body.home main .entry-content>section.saas-testimonials.saas-section,body.home main .entry-content>section.saas-testimonials.wp-block-saas-testimonials,main section.saas-testimonials.saas-section.has-background,main section.saas-testimonials.saas-section-alt{background:transparent!important;background-color:transparent!important;background-image:none!important;border:0!important;box-shadow:none!important;border-radius:0!important;padding:2.75rem clamp(1.5rem,4vw,3rem)!important;box-sizing:border-box}',
				'main .wp-block-group:has(>section.saas-testimonials),main .wp-block-group.saas-section-alt:has(>.saas-testimonials){background:transparent!important;background-color:transparent!important;background-image:none!important;border:0!important;box-shadow:none!important;border-radius:0!important}',
				'body.home main .entry-content>section.saas-testimonials .saas-testimonials__header,body.home main .entry-content>section.saas-testimonials .saas-testimonials__dots{padding-left:0!important;padding-right:0!important;box-sizing:border-box}',
				'@media(max-width:767.98px){body.home main .entry-content>section.saas-testimonials.saas-section,body.home main .entry-content>section.saas-testimonials.wp-block-saas-testimonials,main section.saas-testimonials.saas-section.has-background,main section.saas-testimonials.saas-section-alt{padding:2rem 1.15rem!important}}',
				// 10b. Shop/category archives in the content
				// area: term description, filter toolbar and
				// product grid (incl. injected Team Orders
				// grid) in the same centered container as the
				// header/homepage, never edge-to-edge. (The
				// page-header hero/title background itself
				// goes full width again in 11 below.)
				'body.post-type-archive-product main#wp--skip-link--target.wp-block-group>*,body.tax-product_cat main#wp--skip-link--target.wp-block-group>*,body.tax-product_tag main#wp--skip-link--target.wp-block-group>*{width:min(var(--saas-container,1200px),calc(100% - 2.5rem))!important;max-width:var(--saas-container,1200px)!important;margin-left:auto!important;margin-right:auto!important;box-sizing:border-box}',
				'body.post-type-archive-product main .esm-team-orders-grid-wrap,body.tax-product_cat main .esm-team-orders-grid-wrap{width:100%!important;max-width:100%!important;margin-left:auto!important;margin-right:auto!important;box-sizing:border-box}',
				'@media(max-width:767.98px){'
					. 'body.post-type-archive-product main#wp--skip-link--target.wp-block-group>*,body.tax-product_cat main#wp--skip-link--target.wp-block-group>*,body.tax-product_tag main#wp--skip-link--target.wp-block-group>*{width:calc(100% - 2rem)!important}'
					. '}',
				// 11. Page header background full width on all
				// pages: category hero (Team Orders light-green
				// panel), shop/page/archive breadcrumb + title
				// band and product title bar bleed edge-to-edge
				// with square edges; text/content stays inside
				// the centered content container via inline
				// padding aligned to the archive grid edge.
				// Last in the cascade so it beats the 10b
				// archive container rule. Reviews untouched
				// (background stays removed, 10a).
				'body{overflow-x:clip}',
				'body.saas-category-page main .saas-cat-hero,body.tax-product_cat main#wp--skip-link--target .saas-cat-hero,body.tax-product_tag main#wp--skip-link--target .saas-cat-hero{width:100vw!important;max-width:none!important;margin:0 calc(50% - 50vw) 1.25rem!important;padding:1.5rem max(1.25rem,calc((100vw - var(--saas-container,1200px))/2))!important;border-left:0!important;border-right:0!important;border-top:0!important;border-radius:0!important;box-sizing:border-box!important}',
				'body:not(.home) main.wp-block-group>.woocommerce-breadcrumb,body:not(.home) main.wp-block-group>.wp-block-woocommerce-breadcrumbs,body:not(.home) main.wp-block-group>h1.wp-block-post-title:not(.saas-article__title),body:not(.home) main.wp-block-group>h1.wp-block-query-title,body:not(.home) main#wp--skip-link--target.wp-block-group>.woocommerce-breadcrumb,body:not(.home) main#wp--skip-link--target.wp-block-group>.wp-block-woocommerce-breadcrumbs,body:not(.home) main#wp--skip-link--target.wp-block-group>h1.wp-block-post-title:not(.saas-article__title),body:not(.home) main#wp--skip-link--target.wp-block-group>h1.wp-block-query-title,body.single-product main .saas-product-title-bar{width:100vw!important;max-width:none!important;margin-left:calc(50% - 50vw)!important;margin-right:calc(50% - 50vw)!important;padding-left:max(1.25rem,calc((100vw - var(--saas-container,1200px))/2))!important;padding-right:max(1.25rem,calc((100vw - var(--saas-container,1200px))/2))!important;border-radius:0!important;box-sizing:border-box!important}',
				'@media(max-width:767.98px){'
					. 'body.saas-category-page main .saas-cat-hero,body.tax-product_cat main#wp--skip-link--target .saas-cat-hero,body.tax-product_tag main#wp--skip-link--target .saas-cat-hero{padding:1rem!important;margin-bottom:1rem!important;border-radius:0!important}'
					. 'body:not(.home) main.wp-block-group>.woocommerce-breadcrumb,body:not(.home) main.wp-block-group>.wp-block-woocommerce-breadcrumbs,body:not(.home) main.wp-block-group>h1.wp-block-post-title:not(.saas-article__title),body:not(.home) main.wp-block-group>h1.wp-block-query-title,body:not(.home) main#wp--skip-link--target.wp-block-group>.woocommerce-breadcrumb,body:not(.home) main#wp--skip-link--target.wp-block-group>.wp-block-woocommerce-breadcrumbs,body:not(.home) main#wp--skip-link--target.wp-block-group>h1.wp-block-post-title:not(.saas-article__title),body:not(.home) main#wp--skip-link--target.wp-block-group>h1.wp-block-query-title,body.single-product main .saas-product-title-bar{padding-left:1rem!important;padding-right:1rem!important;border-radius:0!important}'
					. '}',
			)
		);
	}

	public function print_footer_fix() { echo '<style id="esm-book-fix">.esm-testimonial-widget__card>*{flex:0 0 auto!important;height:auto!important;min-height:0!important;display:block!important;background:transparent!important}.esm-testimonial-widget__person{display:flex!important;align-items:center!important}.esm-testimonial-widget__avatar{flex:0 0 56px!important;width:56px!important;height:56px!important;border-radius:50%!important}[class*="account-dropdown"],[class*="profile-dropdown"]{display:none!important}</style><script>document.querySelectorAll('a[href*=\"my-account\"]').forEach(function(a){if(/admin/i.test(a.textContent))a.style.setProperty('display','none','important')});</script>'; }

	public function enqueue_design_css() {
		if ( is_admin() ) {
			return;
		}
		wp_register_style( 'esm-storefront-design-fixes', false, array(), defined( 'ECOMMERCE_SAAS_MANAGER_VERSION' ) ? ECOMMERCE_SAAS_MANAGER_VERSION : '1.20.276' );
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
	 * Query params worth preserving across filter changes
	 * (pure): sorting, search, price and WooCommerce layered
	 * nav attribute filters. Everything else (pagination,
	 * tracking, nonces) is dropped.
	 *
	 * @param array $get Raw query params.
	 * @return array string=>string
	 */
	public static function preserved_filter_params( $get ) {
		$out = array();
		foreach ( (array) $get as $key => $value ) {
			if ( ! is_string( $key ) || ! is_scalar( $value ) ) {
				continue;
			}
			$keep = in_array( $key, array( 'orderby', 's', 'post_type', 'min_price', 'max_price', 'rating_filter' ), true )
				|| 0 === strpos( $key, 'filter_' )
				|| 0 === strpos( $key, 'query_type_' );
			if ( ! $keep ) {
				continue;
			}
			$value = trim( (string) $value );
			if ( '' !== $value && strlen( $value ) <= 200 ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Build a filter URL (pure): base archive URL + preserved
	 * params with $changes applied (null removes a param).
	 * Pagination always resets.
	 *
	 * @param string $base    Archive URL (shop / category).
	 * @param array  $params  Preserved params.
	 * @param array  $changes key=>value|null.
	 * @return string
	 */
	public static function filter_url( $base, $params, $changes = array() ) {
		$parts = parse_url( (string) $base );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return (string) $base;
		}
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
		}
		$query = array_merge( $query, (array) $params );
		foreach ( (array) $changes as $key => $value ) {
			if ( null === $value || '' === $value ) {
				unset( $query[ $key ] );
			} else {
				$query[ $key ] = (string) $value;
			}
		}
		unset( $query['paged'] );
		$url = ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host']
			. ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' )
			. ( $parts['path'] ?? '/' );
		if ( ! empty( $query ) ) {
			$url .= '?' . http_build_query( $query );
		}
		return $url;
	}

	/**
	 * Price range buckets overlapping a category's actual
	 * price span (pure). Returns [] when a price filter
	 * would be useless (single price / single bucket).
	 * Each range: label, min (float), max (float|null open).
	 * max is the exclusive bucket top minus 0.01 so a $50
	 * product is not in both $25-$50 and $50-$100.
	 *
	 * @param float  $min    Lowest price in scope.
	 * @param float  $max    Highest price in scope.
	 * @param string $symbol Currency symbol.
	 * @return array
	 */
	public static function price_ranges( $min, $max, $symbol = '$' ) {
		$min = (float) $min;
		$max = (float) $max;
		if ( $max <= $min || $max <= 0 ) {
			return array();
		}
		$fmt = static function ( $n ) use ( $symbol ) {
			return $symbol . number_format( (float) $n, 0, '.', ',' );
		};
		$tops   = array( 25, 50, 100, 200, 500, 1000 );
		$ranges = array();
		$low    = 0.0;
		foreach ( $tops as $top ) {
			if ( $low <= $max && $top > $min ) {
				$ranges[] = array(
					'label' => 0.0 === $low
						? 'Under ' . $fmt( $top )
						: $fmt( $low ) . ' – ' . $fmt( $top ),
					'min'   => $low,
					'max'   => $top - 0.01,
				);
			}
			$low = (float) $top;
		}
		if ( $max >= $low ) {
			$ranges[] = array(
				'label' => $fmt( $low ) . '+',
				'min'   => $low,
				'max'   => null,
			);
		}
		return count( $ranges ) >= 2 ? $ranges : array();
	}

	/**
	 * Is a price range the currently selected one (pure)?
	 * Absent min_price = 0, absent max_price = open-ended.
	 *
	 * @param array $range  Range from price_ranges().
	 * @param array $params Preserved params.
	 * @return bool
	 */
	public static function price_range_selected( $range, $params ) {
		$cur_min = isset( $params['min_price'] ) ? (float) $params['min_price'] : 0.0;
		$cur_max = isset( $params['max_price'] ) ? (float) $params['max_price'] : null;
		if ( abs( $cur_min - (float) $range['min'] ) > 0.011 ) {
			return false;
		}
		if ( null === $range['max'] || null === $cur_max ) {
			return null === $range['max'] && null === $cur_max;
		}
		return abs( $cur_max - (float) $range['max'] ) <= 0.011;
	}

	/**
	 * Order attribute filter specs (pure): Size first, then
	 * Color/Colour, then any other attribute A-Z; capped so
	 * the toolbar stays compact.
	 *
	 * @param array $specs Each: taxonomy, label, terms.
	 * @param int   $cap   Max attribute dropdowns.
	 * @return array
	 */
	public static function sort_attribute_specs( $specs, $cap = 3 ) {
		$rank = static function ( $taxonomy ) {
			$name = preg_replace( '/^pa_/', '', strtolower( (string) $taxonomy ) );
			if ( 'size' === $name ) {
				return 0;
			}
			if ( 'color' === $name || 'colour' === $name ) {
				return 1;
			}
			return 2;
		};
		$specs = array_values( array_filter( (array) $specs, static function ( $s ) {
			return ! empty( $s['taxonomy'] ) && ! empty( $s['terms'] );
		} ) );
		usort(
			$specs,
			static function ( $a, $b ) use ( $rank ) {
				$diff = $rank( $a['taxonomy'] ) - $rank( $b['taxonomy'] );
				return 0 !== $diff ? $diff : strcasecmp( (string) $a['label'], (string) $b['label'] );
			}
		);
		return array_slice( $specs, 0, max( 0, (int) $cap ) );
	}

	/**
	 * Order attribute terms (pure): sizes in wearing order
	 * (YXXS..AXL, XS..3XL, numeric), everything else A-Z.
	 *
	 * @param string $taxonomy Attribute taxonomy.
	 * @param array  $terms    Rows with name/slug.
	 * @return array
	 */
	public static function sort_attribute_terms( $taxonomy, $terms ) {
		$terms = array_values( (array) $terms );
		$name  = preg_replace( '/^pa_/', '', strtolower( (string) $taxonomy ) );
		if ( 'size' !== $name ) {
			usort( $terms, static function ( $a, $b ) {
				return strcasecmp( (string) $a['name'], (string) $b['name'] );
			} );
			return $terms;
		}
		$scale = array(
			'yxxs', 'yxs', 'ys', 'ym', 'yl', 'yxl',
			'axs', 'as', 'am', 'al', 'axl', 'a2xl', 'a3xl',
			'xxs', 'xs', 's', 'm', 'l', 'xl', 'xxl', '2xl', '3xl', '4xl', '5xl',
		);
		$rank = static function ( $term ) use ( $scale ) {
			$key = strtolower( str_replace( array( ' ', '-' ), '', (string) ( $term['slug'] ?? $term['name'] ?? '' ) ) );
			$pos = array_search( $key, $scale, true );
			if ( false !== $pos ) {
				return $pos;
			}
			return is_numeric( $key ) ? 100 + (float) $key : 1000;
		};
		usort(
			$terms,
			static function ( $a, $b ) use ( $rank ) {
				$diff = $rank( $a ) <=> $rank( $b );
				return 0 !== $diff ? $diff : strcasecmp( (string) $a['name'], (string) $b['name'] );
			}
		);
		return $terms;
	}

	/**
	 * One filter dropdown (pure, escapes everything). Option
	 * values are full URLs, like the category dropdown.
	 *
	 * @param string $id      Select id.
	 * @param string $label   Accessible label.
	 * @param array  $options Rows: url, label, selected.
	 * @return string
	 */
	public static function shop_filter_select_html( $id, $label, $options ) {
		if ( empty( $options ) ) {
			return '';
		}
		$html = '';
		foreach ( (array) $options as $option ) {
			if ( empty( $option['url'] ) || ! isset( $option['label'] ) ) {
				continue;
			}
			$html .= '<option value="' . htmlspecialchars( (string) $option['url'], ENT_QUOTES, 'UTF-8' ) . '"'
				. ( ! empty( $option['selected'] ) ? ' selected="selected"' : '' )
				. '>' . htmlspecialchars( (string) $option['label'], ENT_QUOTES, 'UTF-8' ) . '</option>';
		}
		if ( '' === $html ) {
			return '';
		}
		$id = preg_replace( '/[^a-z0-9_-]/i', '-', (string) $id );
		return '<div class="esm-shop-filter">'
			. '<label class="screen-reader-text" for="' . htmlspecialchars( $id, ENT_QUOTES, 'UTF-8' ) . '">'
			. htmlspecialchars( (string) $label, ENT_QUOTES, 'UTF-8' ) . '</label>'
			. '<select id="' . htmlspecialchars( $id, ENT_QUOTES, 'UTF-8' ) . '" aria-label="'
			. htmlspecialchars( (string) $label, ENT_QUOTES, 'UTF-8' ) . '" '
			. 'onchange="if(this.value){window.location.href=this.value;}">'
			. $html . '</select></div>';
	}

	/**
	 * Toolbar filter group wrapper (pure): category + price /
	 * attribute dropdowns + optional Clear filters link, as
	 * one left-hand group opposite Default sorting.
	 *
	 * @param string $category_html Category dropdown HTML.
	 * @param array  $filter_htmls  Extra dropdown HTML strings.
	 * @param string $clear_url     '' hides Clear filters.
	 * @return string
	 */
	public static function toolbar_filters_html( $category_html, $filter_htmls = array(), $clear_url = '' ) {
		$inner = (string) $category_html . implode( '', array_filter( (array) $filter_htmls ) );
		if ( '' === trim( $inner ) ) {
			return '';
		}
		if ( is_string( $clear_url ) && '' !== $clear_url ) {
			$inner .= '<a class="esm-shop-clear-filters" href="'
				. htmlspecialchars( $clear_url, ENT_QUOTES, 'UTF-8' ) . '">Clear filters</a>';
		}
		return '<div class="esm-shop-filters">' . $inner . '</div>';
	}

	/** Current preserved filter params from the request. */
	private function current_filter_params() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter state.
		$get = isset( $_GET ) && is_array( $_GET ) ? $_GET : array();
		if ( function_exists( 'wp_unslash' ) ) {
			$get = wp_unslash( $get );
		}
		$clean = array();
		foreach ( $get as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$clean[ $key ] = function_exists( 'sanitize_text_field' )
					? sanitize_text_field( (string) $value ) : (string) $value;
			}
		}
		return self::preserved_filter_params( $clean );
	}

	/**
	 * Published product IDs in scope: the current category
	 * (including subcategories), or every product on Shop.
	 * Filter options are based on this scope only, never on
	 * the already-filtered result set, so options stay
	 * stable while filtering.
	 *
	 * @param int $category_id 0 = Shop (all products).
	 * @return int[]
	 */
	private function scope_product_ids( $category_id ) {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return array();
		}
		if ( $category_id > 0 ) {
			$term_ids   = array( (int) $category_id );
			$children   = function_exists( 'get_term_children' )
				? get_term_children( (int) $category_id, 'product_cat' ) : array();
			if ( is_array( $children ) ) {
				$term_ids = array_merge( $term_ids, array_map( 'intval', $children ) );
			}
			$placeholders = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- %d placeholders only.
			$sql = $wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE p.post_type = 'product' AND p.post_status = 'publish'
				AND tt.taxonomy = 'product_cat' AND tt.term_id IN ({$placeholders})",
				$term_ids
			);
		} else {
			$sql = "SELECT ID FROM {$wpdb->posts}
				WHERE post_type = 'product' AND post_status = 'publish'";
		}
		$ids = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above / static.
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Min/max _price across scope products and their
	 * variations. Returns [null, null] when unknown.
	 *
	 * @param int[] $product_ids Scope product IDs.
	 * @return array [float|null, float|null]
	 */
	private function scope_price_span( $product_ids ) {
		global $wpdb;
		if ( empty( $product_ids ) || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return array( null, null );
		}
		$placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- %d placeholders only.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT MIN(CAST(pm.meta_value AS DECIMAL(12,2))) AS lo,
					MAX(CAST(pm.meta_value AS DECIMAL(12,2))) AS hi
				FROM {$wpdb->postmeta} pm
				WHERE pm.meta_key = '_price' AND pm.meta_value <> ''
				AND ( pm.post_id IN ({$placeholders})
					OR pm.post_id IN (
						SELECT ID FROM {$wpdb->posts}
						WHERE post_type = 'product_variation'
						AND post_parent IN ({$placeholders})
					) )",
				array_merge( $product_ids, $product_ids )
			)
		);
		if ( ! $row || null === $row->lo || null === $row->hi ) {
			return array( null, null );
		}
		return array( (float) $row->lo, (float) $row->hi );
	}

	/**
	 * Attribute filter specs whose terms actually occur on
	 * scope products. A spec is kept when it offers a real
	 * choice (2+ terms) or its filter is currently active.
	 *
	 * @param int[] $product_ids Scope product IDs.
	 * @param array $params      Preserved params.
	 * @return array Specs: taxonomy, label, terms[{name,slug}].
	 */
	private function attribute_specs_in_scope( $product_ids, $params ) {
		if ( empty( $product_ids ) || ! function_exists( 'get_terms' ) ) {
			return array();
		}
		$taxonomies = array();
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( (array) wc_get_attribute_taxonomies() as $attribute ) {
				if ( empty( $attribute->attribute_name ) ) {
					continue;
				}
				$taxonomy = function_exists( 'wc_attribute_taxonomy_name' )
					? wc_attribute_taxonomy_name( $attribute->attribute_name )
					: 'pa_' . $attribute->attribute_name;
				$taxonomies[ $taxonomy ] = ! empty( $attribute->attribute_label )
					? (string) $attribute->attribute_label
					: ucwords( str_replace( array( '-', '_' ), ' ', $attribute->attribute_name ) );
			}
		}
		if ( empty( $taxonomies ) && function_exists( 'get_object_taxonomies' ) ) {
			foreach ( (array) get_object_taxonomies( 'product' ) as $taxonomy ) {
				if ( 0 === strpos( $taxonomy, 'pa_' ) ) {
					$taxonomies[ $taxonomy ] = ucwords( str_replace( array( '-', '_' ), ' ', substr( $taxonomy, 3 ) ) );
				}
			}
		}
		$specs = array();
		foreach ( $taxonomies as $taxonomy => $label ) {
			if ( function_exists( 'taxonomy_exists' ) && ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'object_ids' => $product_ids,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);
			if ( ! is_array( $terms ) || empty( $terms ) ) {
				continue;
			}
			$rows = array();
			foreach ( $terms as $term ) {
				if ( isset( $term->name, $term->slug ) ) {
					$rows[] = array( 'name' => (string) $term->name, 'slug' => (string) $term->slug );
				}
			}
			$attr_name = preg_replace( '/^pa_/', '', $taxonomy );
			$active    = ! empty( $params[ 'filter_' . $attr_name ] );
			if ( count( $rows ) < 2 && ! $active ) {
				continue;
			}
			$specs[] = array(
				'taxonomy' => $taxonomy,
				'label'    => $label,
				'terms'    => self::sort_attribute_terms( $taxonomy, $rows ),
			);
		}
		return self::sort_attribute_specs( $specs );
	}

	/**
	 * Price + attribute dropdowns and Clear filters URL for
	 * the current archive scope.
	 *
	 * @param string $base_url    Current archive URL.
	 * @param array  $params      Preserved params.
	 * @param int    $category_id 0 = Shop.
	 * @return array [string[] dropdown HTML, string clear URL]
	 */
	private function extra_filters( $base_url, $params, $category_id ) {
		$product_ids = $this->scope_product_ids( $category_id );
		if ( empty( $product_ids ) ) {
			return array( array(), '' );
		}
		$htmls        = array();
		$price_active = isset( $params['min_price'] ) || isset( $params['max_price'] );
		$attr_active  = false;
		foreach ( array_keys( $params ) as $key ) {
			if ( 0 === strpos( $key, 'filter_' ) ) {
				$attr_active = true;
				break;
			}
		}

		// Price filter, ranges from this category's prices.
		list( $lo, $hi ) = $this->scope_price_span( $product_ids );
		$symbol = '$';
		if ( function_exists( 'get_woocommerce_currency_symbol' ) ) {
			$symbol = html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		}
		$ranges = ( null !== $lo && null !== $hi ) ? self::price_ranges( $lo, $hi, $symbol ) : array();
		if ( ! empty( $ranges ) ) {
			$options   = array(
				array(
					'url'      => self::filter_url( $base_url, $params, array( 'min_price' => null, 'max_price' => null ) ),
					'label'    => 'All Prices',
					'selected' => ! $price_active,
				),
			);
			$any_match = false;
			foreach ( $ranges as $range ) {
				$selected  = $price_active && self::price_range_selected( $range, $params );
				$any_match = $any_match || $selected;
				$options[] = array(
					'url'      => self::filter_url(
						$base_url,
						$params,
						array(
							'min_price' => $range['min'] > 0 ? rtrim( rtrim( number_format( $range['min'], 2, '.', '' ), '0' ), '.' ) : null,
							'max_price' => null === $range['max'] ? null : number_format( $range['max'], 2, '.', '' ),
						)
					),
					'label'    => $range['label'],
					'selected' => $selected,
				);
			}
			if ( $price_active && ! $any_match ) {
				$custom    = ( isset( $params['min_price'] ) ? $symbol . $params['min_price'] : $symbol . '0' )
					. ' – ' . ( isset( $params['max_price'] ) ? $symbol . $params['max_price'] : '+' );
				$options[] = array(
					'url'      => self::filter_url( $base_url, $params ),
					'label'    => $custom,
					'selected' => true,
				);
			}
			$htmls[] = self::shop_filter_select_html( 'esm-shop-price-select', 'Filter by price', $options );
		}

		// Size / Color / other attribute filters present here.
		$all_labels = array( 'size' => 'All Sizes', 'color' => 'All Colors', 'colour' => 'All Colours' );
		foreach ( $this->attribute_specs_in_scope( $product_ids, $params ) as $spec ) {
			$attr_name = preg_replace( '/^pa_/', '', $spec['taxonomy'] );
			$current   = isset( $params[ 'filter_' . $attr_name ] )
				? array_map( 'trim', explode( ',', $params[ 'filter_' . $attr_name ] ) ) : array();
			$options   = array(
				array(
					'url'      => self::filter_url(
						$base_url,
						$params,
						array( 'filter_' . $attr_name => null, 'query_type_' . $attr_name => null )
					),
					'label'    => $all_labels[ $attr_name ] ?? ( 'All ' . $spec['label'] ),
					'selected' => empty( $current ),
				),
			);
			foreach ( $spec['terms'] as $term ) {
				$options[] = array(
					'url'      => self::filter_url(
						$base_url,
						$params,
						array(
							'filter_' . $attr_name     => $term['slug'],
							'query_type_' . $attr_name => 'or',
						)
					),
					'label'    => $term['name'],
					'selected' => in_array( $term['slug'], $current, true ),
				);
			}
			$htmls[] = self::shop_filter_select_html(
				'esm-shop-' . $attr_name . '-select',
				'Filter by ' . strtolower( $spec['label'] ),
				$options
			);
		}

		$clear_url = '';
		if ( $price_active || $attr_active ) {
			$changes = array( 'min_price' => null, 'max_price' => null );
			foreach ( array_keys( $params ) as $key ) {
				if ( 0 === strpos( $key, 'filter_' ) || 0 === strpos( $key, 'query_type_' ) ) {
					$changes[ $key ] = null;
				}
			}
			$clear_url = self::filter_url( $base_url, $params, $changes );
		}
		return array( array_filter( $htmls ), $clear_url );
	}

	/**
	 * Inject the category + price/attribute filters before the catalog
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
			$shop_url = '';
			if ( function_exists( 'wc_get_page_permalink' ) ) {
				$shop_url = (string) wc_get_page_permalink( 'shop' );
			}
			if ( '' === $shop_url && function_exists( 'home_url' ) ) {
				$shop_url = home_url( '/shop/' );
			}
			$current_id  = 0;
			$current_url = $shop_url;
			if ( $is_cat && function_exists( 'get_queried_object' ) ) {
				$queried = get_queried_object();
				if ( $queried && isset( $queried->term_id, $queried->taxonomy )
					&& 'product_cat' === $queried->taxonomy ) {
					$current_id = (int) $queried->term_id;
					$link       = function_exists( 'get_term_link' ) ? get_term_link( $queried ) : '';
					if ( is_string( $link ) && '' !== $link ) {
						$current_url = $link;
					}
				}
			}
			$params = $this->current_filter_params();
			// Switching category keeps sorting/search/price but
			// drops attribute filters: size/color options are
			// category-based, so a Team Wear size must not empty
			// the Bags archive.
			$category_params = array_filter(
				$params,
				static function ( $key ) {
					return 0 !== strpos( $key, 'filter_' ) && 0 !== strpos( $key, 'query_type_' );
				},
				ARRAY_FILTER_USE_KEY
			);
			foreach ( $terms as $term ) {
				$link      = function_exists( 'get_term_link' ) ? get_term_link( $term ) : '';
				$term->url = ( is_string( $link ) && '' !== $link )
					? self::filter_url( $link, $category_params ) : '';
			}
			$category_html = self::category_filter_html(
				self::flatten_categories( $terms ),
				self::filter_url( $shop_url, $category_params ),
				$current_id
			);
			list( $extra_htmls, $clear_url ) = $this->extra_filters( $current_url, $params, $current_id );
			$filter = self::toolbar_filters_html( $category_html, $extra_htmls, $clear_url );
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

	/**
	 * Fallback customize-builder URL on the product page
	 * (pure), used only when no MPC builder page exists.
	 * The builder section id is esm-customize-builder
	 * (modules/Customize/ProductCustomizer.php).
	 *
	 * @param string $permalink Product permalink.
	 * @return string
	 */
	public static function customize_url( $permalink ) {
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return '';
		}
		return rtrim( $permalink, '#' ) . '#esm-customize-builder';
	}

	/**
	 * Direct MPC builder-page URL for a product (pure):
	 * builder page base + ?product_id=ID.
	 *
	 * @param string $base       Builder page permalink.
	 * @param int    $product_id Product id.
	 * @return string '' when base/id unusable.
	 */
	public static function builder_url_from_base( $base, $product_id ) {
		if ( ! is_string( $base ) || '' === $base || (int) $product_id <= 0 ) {
			return '';
		}
		$sep = ( false === strpos( $base, '?' ) ) ? '?' : '&';
		return $base . $sep . 'product_id=' . (int) $product_id;
	}

	/**
	 * MPC enable decision (pure mirror of
	 * MyEcommerceyProductCustomizer\Customizer::
	 * product_enabled): _mpc_enabled_mode yes/no wins, then
	 * legacy _mpc_enabled=yes, then category rule — the
	 * mpc_disabled_categories option (null = never saved =
	 * legacy off); an assigned or parent category not in
	 * the disabled list enables the product.
	 *
	 * @param string     $mode          _mpc_enabled_mode meta.
	 * @param string     $enabled       _mpc_enabled meta.
	 * @param array|null $disabled_cats Disabled category ids,
	 *                                  or null when never saved.
	 * @param array      $term_chains   Per assigned category,
	 *                                  its id + ancestor ids.
	 * @return bool
	 */
	public static function mpc_enabled_from_meta( $mode, $enabled, $disabled_cats, $term_chains ) {
		if ( 'yes' === $mode ) {
			return true;
		}
		if ( 'no' === $mode ) {
			return false;
		}
		if ( 'yes' === $enabled ) {
			return true;
		}
		if ( null === $disabled_cats ) {
			return false;
		}
		$disabled = array_map( 'intval', (array) $disabled_cats );
		foreach ( (array) $term_chains as $chain ) {
			foreach ( (array) $chain as $term_id ) {
				if ( ! in_array( (int) $term_id, $disabled, true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Prominent Customize button HTML (pure, escapes URL).
	 *
	 * @param string $url Final builder URL.
	 * @return string
	 */
	public static function customize_button_html( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}
		return '<a class="esm-card-customize" href="'
			. htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' )
			. '">Customize</a>';
	}

	/**
	 * Product id from a rendered card (pure): post-{id} class
	 * on the card, else 0 (caller falls back to the slug).
	 *
	 * @param string $card Card HTML.
	 * @return int
	 */
	public static function product_id_from_card( $card ) {
		if ( is_string( $card ) && preg_match( '/\bpost-(\d+)\b/', $card, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	/**
	 * Whether a product supports the Customize builder:
	 * MPC product_enabled (plugin class when present, else
	 * the mirrored meta/category logic) OR the Manager
	 * builder flag. _mpc_enabled_mode=no always hides it.
	 *
	 * @param int $product_id Product id.
	 * @return bool
	 */
	private function is_customizable( $product_id ) {
		if ( $product_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return false;
		}
		$mode = (string) get_post_meta( $product_id, '_mpc_enabled_mode', true );
		if ( 'no' === $mode ) {
			return false;
		}
		$mpc = 'MyEcommerceyProductCustomizer\\Customizer';
		if ( class_exists( $mpc ) && method_exists( $mpc, 'product_enabled' ) ) {
			if ( $mpc::product_enabled( $product_id ) ) {
				return true;
			}
		} else {
			$disabled = function_exists( 'get_option' )
				? get_option( 'mpc_disabled_categories', null ) : null;
			$chains   = array();
			if ( null !== $disabled ) {
				$term_ids = array();
				if ( function_exists( 'wc_get_product_term_ids' ) ) {
					$term_ids = wc_get_product_term_ids( $product_id, 'product_cat' );
				} elseif ( function_exists( 'wp_get_post_terms' ) ) {
					$term_ids = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
				}
				if ( is_array( $term_ids ) ) {
					foreach ( $term_ids as $term_id ) {
						$ancestors = function_exists( 'get_ancestors' )
							? (array) get_ancestors( (int) $term_id, 'product_cat', 'taxonomy' )
							: array();
						$chains[]  = array_merge(
							array( (int) $term_id ),
							array_map( 'intval', $ancestors )
						);
					}
				}
			}
			if ( self::mpc_enabled_from_meta(
				$mode,
				(string) get_post_meta( $product_id, '_mpc_enabled', true ),
				$disabled,
				$chains
			) ) {
				return true;
			}
		}
		return 'yes' === get_post_meta( $product_id, '_esm_customizable', true );
	}

	/**
	 * MPC builder page base URL, '' when no published
	 * builder page exists (option mpc_builder_page_id,
	 * else the customize-product page). Cached per request.
	 *
	 * @return string
	 */
	private function builder_page_base() {
		if ( null !== $this->builder_base ) {
			return $this->builder_base;
		}
		$this->builder_base = '';
		if ( function_exists( 'get_option' ) && function_exists( 'get_permalink' ) ) {
			$page_id = (int) get_option( 'mpc_builder_page_id', 0 );
			if ( $page_id > 0
				&& ( ! function_exists( 'get_post_status' )
					|| 'publish' === get_post_status( $page_id ) ) ) {
				$link = get_permalink( $page_id );
				if ( is_string( $link ) && '' !== $link ) {
					$this->builder_base = $link;
					return $this->builder_base;
				}
			}
		}
		if ( function_exists( 'get_page_by_path' ) && function_exists( 'get_permalink' ) ) {
			$page = get_page_by_path( 'customize-product' );
			if ( $page && isset( $page->ID )
				&& ( ! isset( $page->post_status ) || 'publish' === $page->post_status ) ) {
				$link = get_permalink( (int) $page->ID );
				if ( is_string( $link ) && '' !== $link ) {
					$this->builder_base = $link;
				}
			}
		}
		return $this->builder_base;
	}

	/**
	 * Direct Customize link for a product: MPC builder page
	 * (/customize-product/?product_id=ID) when it exists,
	 * the MPC plugin's own builder_url() when the plugin is
	 * present, else the product-page builder anchor.
	 *
	 * @param int    $product_id Product id.
	 * @param string $permalink  Product permalink (fallback).
	 * @return string
	 */
	private function product_customize_url( $product_id, $permalink ) {
		$url = self::builder_url_from_base( $this->builder_page_base(), $product_id );
		if ( '' !== $url ) {
			return $url;
		}
		$mpc = 'MyEcommerceyProductCustomizer\\Customizer';
		if ( class_exists( $mpc ) && method_exists( $mpc, 'builder_url' )
			&& method_exists( $mpc, 'product_enabled' )
			&& $mpc::product_enabled( $product_id ) ) {
			$url = $mpc::builder_url( $product_id );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		return self::customize_url( is_string( $permalink ) ? $permalink : '' );
	}

	/**
	 * Inject a Customize button into every customizable card
	 * of a rendered product list, before the normal
	 * add-to-cart / select-options button (which stays as the
	 * view / Buy Blank path, with title + image links).
	 *
	 * @param string $html Rendered product-collection HTML.
	 * @return string
	 */
	public function add_customize_buttons( $html ) {
		$updated = preg_replace_callback(
			'#<li\b[^>]*\bwc-block-product\b[^>]*>.*?</li>#is',
			function ( $m ) {
				$card = $m[0];
				if ( false !== strpos( $card, 'esm-card-customize' ) ) {
					return $card;
				}
				$id = self::product_id_from_card( $card );
				if ( $id <= 0 && preg_match( '#href=["\'][^"\']*/product/([^/"\'?#]+)#i', $card, $sm )
					&& function_exists( 'get_page_by_path' ) ) {
					$post = get_page_by_path( rawurldecode( $sm[1] ), OBJECT, 'product' );
					$id   = $post ? (int) $post->ID : 0;
				}
				if ( ! $this->is_customizable( $id ) ) {
					return $card;
				}
				$permalink = function_exists( 'get_permalink' ) ? get_permalink( $id ) : '';
				$builder   = $this->product_customize_url( $id, is_string( $permalink ) ? $permalink : '' );
				$button    = self::customize_button_html( $builder );
				if ( '' === $button ) {
					return $card;
				}
				// All card links direct to the customize page:
				// image + title anchors too (native Select
				// options / Add to cart buttons stay as-is).
				$card = self::rewrite_card_links_to_customize( $card, $builder );
				$pos = strpos( $card, 'wp-block-woocommerce-product-button' );
				if ( false !== $pos ) {
					$div = strrpos( substr( $card, 0, $pos ), '<div' );
					if ( false !== $div ) {
						return substr( $card, 0, $div ) . $button . substr( $card, $div );
					}
				}
				return substr( $card, 0, -5 ) . $button . '</li>';
			},
			$html
		);
		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Point a customizable card's image + title anchors
	 * directly at the customize builder (pure). Native
	 * Select options / Add to cart buttons are untouched.
	 * The Woo interactivity viewProduct click handler is
	 * dropped from those anchors so the browser follows
	 * the builder href instead of routing to the product.
	 *
	 * @param string $card          Rendered card HTML.
	 * @param string $customize_url Builder URL.
	 * @return string
	 */
	public static function rewrite_card_links_to_customize( $card, $customize_url ) {
		if ( ! is_string( $card ) || '' === $card
			|| ! is_string( $customize_url ) || '' === $customize_url ) {
			return $card;
		}
		$patterns = array(
			// Product image anchor.
			'#(<div\b[^>]*class="[^"]*\bwp-block-woocommerce-product-image\b[^"]*"[^>]*>\s*)(<a\b[^>]*>)#i',
			// Product title anchor (heading or div title block).
			'#(<h[1-6]\b[^>]*class="[^"]*\bwp-block-post-title\b[^"]*"[^>]*>\s*)(<a\b[^>]*>)#i',
			'#(<(?:div|h[1-6])\b[^>]*class="[^"]*\bwp-block-woocommerce-product-title\b[^"]*"[^>]*>\s*)(<a\b[^>]*>)#i',
		);
		foreach ( $patterns as $pattern ) {
			$updated = preg_replace_callback(
				$pattern,
				function ( $m ) use ( $customize_url ) {
					$anchor = preg_replace(
						'#\sdata-wp-on--click=(["\'])[^"\']*\1#i',
						'',
						$m[2]
					);
					$anchor = preg_replace(
						'#href=(["\'])[^"\']*\1#i',
						'href="' . htmlspecialchars( $customize_url, ENT_QUOTES, 'UTF-8' ) . '"',
						is_string( $anchor ) ? $anchor : $m[2],
						1
					);
					return $m[1] . ( is_string( $anchor ) ? $anchor : $m[2] );
				},
				$card,
				1
			);
			if ( is_string( $updated ) ) {
				$card = $updated;
			}
		}
		return $card;
	}

	/**
	 * Category slug from a subcategory chip href (pure):
	 * last path segment, '' when unusable. The shop link
	 * yields 'shop', category links their term slug.
	 *
	 * @param string $href Chip href.
	 * @return string
	 */
	public static function chip_slug_from_href( $href ) {
		if ( ! is_string( $href ) || '' === $href ) {
			return '';
		}
		$path = parse_url( $href, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === trim( $path, '/' ) ) {
			return '';
		}
		$parts = explode( '/', trim( $path, '/' ) );
		return rawurldecode( (string) end( $parts ) );
	}

	/**
	 * Chip slugs present in rendered hero HTML (pure).
	 *
	 * @param string $html Rendered block HTML.
	 * @return array Slugs in chip order.
	 */
	public static function chip_slugs_from_html( $html ) {
		$slugs = array();
		if ( ! is_string( $html )
			|| ! preg_match( '#<nav\b[^>]*class="[^"]*\bsaas-cat-chips\b[^"]*"[^>]*>(.*?)</nav>#is', $html, $nav ) ) {
			return $slugs;
		}
		if ( preg_match_all( '#<a\b[^>]*href=(["\'])(.*?)\1#is', $nav[1], $links ) ) {
			foreach ( $links[2] as $href ) {
				$slug = self::chip_slug_from_href( html_entity_decode( $href, ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $slug ) {
					$slugs[] = $slug;
				}
			}
		}
		return $slugs;
	}

	/**
	 * Keep only the given subcategory chips in hero HTML
	 * (pure, server-side removal — hidden pills are gone,
	 * not display:none). No qualifying chip removes the
	 * whole nav; no nav leaves the HTML untouched.
	 *
	 * @param string $html       Rendered block HTML.
	 * @param array  $keep_slugs Category slugs to keep.
	 * @return string
	 */
	public static function filter_cat_chips_html( $html, $keep_slugs ) {
		if ( ! is_string( $html ) || false === strpos( $html, 'saas-cat-chips' ) ) {
			return $html;
		}
		$keep    = array_map( 'strval', (array) $keep_slugs );
		$updated = preg_replace_callback(
			'#<nav\b[^>]*class="[^"]*\bsaas-cat-chips\b[^"]*"[^>]*>.*?</nav>#is',
			function ( $m ) use ( $keep ) {
				if ( ! preg_match( '#^(<nav\b[^>]*>)(.*)</nav>$#is', $m[0], $parts ) ) {
					return $m[0];
				}
				$kept = '';
				if ( preg_match_all( '#<a\b[^>]*href=(["\'])(.*?)\1[^>]*>.*?</a>#is', $parts[2], $links, PREG_SET_ORDER ) ) {
					foreach ( $links as $link ) {
						$slug = self::chip_slug_from_href( html_entity_decode( $link[2], ENT_QUOTES, 'UTF-8' ) );
						if ( in_array( $slug, $keep, true ) ) {
							$kept .= $link[0];
						}
					}
				}
				return '' === $kept ? '' : $parts[1] . $kept . '</nav>';
			},
			$html
		);
		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Whether a subcategory chip is a customize category
	 * (pure). Team Wear always stays. All Products (shop),
	 * Uncategorized and Team Orders itself never qualify.
	 * Otherwise the category qualifies when it contains an
	 * explicitly customizable product, or when the owner
	 * curated MPC category settings (disabled list saved
	 * and non-empty) and this category chain is enabled
	 * there. A saved-but-empty disabled list means every
	 * category defaults on, which would keep every pill,
	 * so it does not qualify a chip by itself.
	 *
	 * @param string     $slug         Chip category slug.
	 * @param array      $chain_ids    Term id + ancestor ids.
	 * @param array|null $disabled_cats mpc_disabled_categories
	 *                                  option, null = never saved.
	 * @param bool       $has_explicit Category (incl. children)
	 *                                  has a published product
	 *                                  with an explicit
	 *                                  customize flag.
	 * @return bool
	 */
	public static function chip_category_qualifies( $slug, $chain_ids, $disabled_cats, $has_explicit ) {
		if ( 'team-wear' === $slug ) {
			return true;
		}
		if ( in_array( $slug, array( '', 'shop', 'uncategorized', 'team-orders' ), true ) ) {
			return false;
		}
		if ( $has_explicit ) {
			return true;
		}
		if ( is_array( $disabled_cats ) && ! empty( $disabled_cats ) ) {
			$disabled = array_map( 'intval', $disabled_cats );
			foreach ( (array) $chain_ids as $term_id ) {
				if ( (int) $term_id > 0 && ! in_array( (int) $term_id, $disabled, true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether a category (incl. children) contains a
	 * published product with an explicit customize flag:
	 * _mpc_enabled_mode=yes, _mpc_enabled=yes or
	 * _esm_customizable=yes, and not mode=no. Deliberately
	 * stricter than is_customizable(): the MPC category
	 * default-on rule alone must not qualify every pill.
	 *
	 * @param int $term_id Category term id.
	 * @return bool
	 */
	private function category_has_explicit_customizable_product( $term_id ) {
		if ( (int) $term_id <= 0 || ! class_exists( 'WP_Query' ) ) {
			return false;
		}
		$query = new \WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy'         => 'product_cat',
						'field'            => 'term_id',
						'terms'            => (int) $term_id,
						'include_children' => true,
					),
				),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'relation' => 'OR',
						array( 'key' => '_mpc_enabled_mode', 'value' => 'yes' ),
						array( 'key' => '_mpc_enabled', 'value' => 'yes' ),
						array( 'key' => '_esm_customizable', 'value' => 'yes' ),
					),
					array(
						'relation' => 'OR',
						array( 'key' => '_mpc_enabled_mode', 'compare' => 'NOT EXISTS' ),
						array( 'key' => '_mpc_enabled_mode', 'value' => 'no', 'compare' => '!=' ),
					),
				),
			)
		);
		return ! empty( $query->posts );
	}

	/**
	 * Team Orders hero pills: show only customize
	 * categories (user 2026-12-26). Runs after the
	 * storefront hero renders (priority 15); other
	 * category pages keep all their chips.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public function filter_team_orders_chips( $block_content, $block ) {
		try {
			if ( ! is_string( $block_content )
				|| false === strpos( $block_content, 'saas-cat-chips' )
				|| is_admin()
				|| 'team-orders' !== $this->current_category_slug() ) {
				return $block_content;
			}
			$disabled = function_exists( 'get_option' )
				? get_option( 'mpc_disabled_categories', null ) : null;
			$keep     = array();
			foreach ( self::chip_slugs_from_html( $block_content ) as $slug ) {
				$term = function_exists( 'get_term_by' )
					? get_term_by( 'slug', $slug, 'product_cat' ) : null;
				if ( ! $term || ( function_exists( 'is_wp_error' ) && is_wp_error( $term ) ) ) {
					continue; // All Products / shop link etc.
				}
				$chain = array_merge(
					array( (int) $term->term_id ),
					function_exists( 'get_ancestors' )
						? array_map( 'intval', (array) get_ancestors( (int) $term->term_id, 'product_cat', 'taxonomy' ) )
						: array()
				);
				$explicit = ! in_array( $slug, array( 'team-wear', 'uncategorized', 'team-orders' ), true )
					&& $this->category_has_explicit_customizable_product( (int) $term->term_id );
				if ( self::chip_category_qualifies( $slug, $chain, $disabled, $explicit ) ) {
					$keep[] = $slug;
				}
			}
			return self::filter_cat_chips_html( $block_content, $keep );
		} catch ( \Throwable $e ) {
			// Never break the archive over subcategory pills.
			return $block_content;
		}
	}

	/**
	 * Team Wear product grid for the Team Orders page: clean
	 * premium cards (image, title, price); every link on a
	 * customizable card (image, title, Customize button)
	 * goes directly to the builder, no View / Buy Blank.
	 *
	 * @return string '' when Team Wear has no products.
	 */
	public function team_wear_grid_html() {
		if ( ! function_exists( 'get_term_by' ) || ! class_exists( 'WP_Query' ) ) {
			return '';
		}
		$term = get_term_by( 'slug', 'team-wear', 'product_cat' );
		if ( ! $term || ( function_exists( 'is_wp_error' ) && is_wp_error( $term ) ) ) {
			return '';
		}
		$query = new \WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 24,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy'         => 'product_cat',
						'field'            => 'term_id',
						'terms'            => (int) $term->term_id,
						'include_children' => true,
					),
				),
			)
		);
		if ( ! $query->have_posts() ) {
			return '';
		}
		$cards = '';
		while ( $query->have_posts() ) {
			$query->the_post();
			$id        = (int) get_the_ID();
			$permalink = (string) get_permalink( $id );
			$title     = (string) get_the_title( $id );
			$img       = function_exists( 'get_the_post_thumbnail_url' )
				? (string) get_the_post_thumbnail_url( $id, 'medium_large' ) : '';
			if ( '' === $img && function_exists( 'wc_placeholder_img_src' ) ) {
				$img = (string) wc_placeholder_img_src( 'medium_large' );
			}
			$price   = '';
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
			if ( $product && method_exists( $product, 'get_price_html' ) ) {
				$price = (string) $product->get_price_html();
			}
			// All links direct to the customize page for
			// customizable products: image, title and the
			// Customize button; no View / Buy Blank link.
			$customizable = $this->is_customizable( $id );
			$builder      = $customizable ? $this->product_customize_url( $id, $permalink ) : '';
			$link         = '' !== $builder ? $builder : $permalink;
			$cards .= '<li class="wc-block-product post-' . $id . ' product type-product status-publish">'
				. '<div class="wp-block-woocommerce-product-image"><a href="'
				. htmlspecialchars( $link, ENT_QUOTES, 'UTF-8' ) . '">'
				. ( '' !== $img
					? '<img src="' . htmlspecialchars( $img, ENT_QUOTES, 'UTF-8' )
						. '" alt="' . htmlspecialchars( $title, ENT_QUOTES, 'UTF-8' ) . '" loading="lazy" />'
					: '' )
				. '</a></div>'
				. '<h3 class="wp-block-post-title saas-product-collection-title"><a href="'
				. htmlspecialchars( $link, ENT_QUOTES, 'UTF-8' ) . '">'
				. htmlspecialchars( $title, ENT_QUOTES, 'UTF-8' ) . '</a></h3>'
				. ( '' !== $price
					? '<div class="wp-block-woocommerce-product-price"><span class="price">' . $price . '</span></div>'
					: '' )
				. ( '' !== $builder
					? self::customize_button_html( $builder )
					: '<a class="esm-card-view" href="'
						. htmlspecialchars( $permalink, ENT_QUOTES, 'UTF-8' )
						. '">View / Buy Blank</a>' )
				. '</li>';
		}
		wp_reset_postdata();
		if ( '' === $cards ) {
			return '';
		}
		return '<p class="esm-team-orders-note">Choose a Team Wear product and customize it for your team.</p>'
			. '<div class="wp-block-woocommerce-product-collection">'
			. '<ul class="wc-block-product-template esm-team-wear-grid">' . $cards . '</ul></div>';
	}

	/**
	 * Archive blocks that reliably render on the Team Orders
	 * category page, in template order (pure). The native
	 * template may render no product-collection at all
	 * (subcategory display), so the grid is appended after
	 * the first of these that renders: the category hero
	 * (breadcrumbs / query title, incl. subcategory pills),
	 * term description, or the sorting toolbar.
	 *
	 * @return array Block names.
	 */
	public static function team_orders_fallback_anchors() {
		return array(
			'woocommerce/breadcrumbs',
			'core/query-title',
			'core/term-description',
			'woocommerce/catalog-sorting',
		);
	}

	/**
	 * Fallback injection decision (pure): only on the
	 * team-orders category, only after a fallback anchor
	 * block, and only until the grid has been injected once
	 * (by this fallback or the product-collection swap).
	 *
	 * @param string $slug       Current category slug.
	 * @param string $block_name Rendered block name.
	 * @param bool   $injected   Grid already injected.
	 * @return bool
	 */
	public static function should_inject_team_grid( $slug, $block_name, $injected ) {
		return ! $injected
			&& 'team-orders' === $slug
			&& in_array( $block_name, self::team_orders_fallback_anchors(), true );
	}

	/**
	 * Current archive category slug, '' when not a
	 * product-category archive.
	 *
	 * @return string
	 */
	private function current_category_slug() {
		if ( ! function_exists( 'is_product_taxonomy' )
			|| ! is_product_taxonomy( 'product_cat' )
			|| ! function_exists( 'get_queried_object' ) ) {
			return '';
		}
		$queried = get_queried_object();
		if ( $queried && isset( $queried->slug, $queried->taxonomy )
			&& 'product_cat' === $queried->taxonomy ) {
			return (string) $queried->slug;
		}
		return '';
	}

	/**
	 * Wrapped Team Wear grid section, built once per
	 * request. Wrapper keeps the grid aligned with the
	 * archive container (and full-row inside the toolbar
	 * group when the sorting anchor fires).
	 *
	 * @return string '' when Team Wear has no products.
	 */
	private function team_orders_grid_section() {
		if ( null === $this->team_grid_section ) {
			$grid = $this->team_wear_grid_html();
			$this->team_grid_section = ( '' === $grid )
				? ''
				: '<section class="esm-team-orders-grid-wrap">' . $grid . '</section>';
		}
		return $this->team_grid_section;
	}

	/**
	 * Team Orders fallback: append the Team Wear grid after
	 * the first reliably-rendered archive block, exactly
	 * once. No-op on every other page (team-wear/shop
	 * untouched) and when the product-collection swap
	 * already injected the grid.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public function inject_team_orders_grid( $block_content, $block ) {
		try {
			if ( ! is_string( $block_content )
				|| ! is_array( $block )
				|| is_admin()
				|| ! self::should_inject_team_grid(
					$this->current_category_slug(),
					(string) ( $block['blockName'] ?? '' ),
					$this->team_grid_injected
				) ) {
				return $block_content;
			}
			$grid = $this->team_orders_grid_section();
			if ( '' === $grid ) {
				// No Team Wear products: native archive stays.
				return $block_content;
			}
			$this->team_grid_injected = true;
			return $block_content . $grid;
		} catch ( \Throwable $e ) {
			// Never break the archive over the grid.
			return $block_content;
		}
	}

	/**
	 * Product-list render fix: Customize buttons on shop /
	 * category lists, and on the Team Orders category page
	 * always show the Team Wear products instead of its
	 * native subcategory-only list (display fix only;
	 * products/categories are never moved). The native list
	 * stays only when Team Wear has no products.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public function customize_product_list( $block_content, $block ) {
		try {
			if ( ! is_string( $block_content )
				|| ! is_array( $block )
				|| 'woocommerce/product-collection' !== ( $block['blockName'] ?? '' )
				|| is_admin() ) {
				return $block_content;
			}
			if ( 'team-orders' === $this->current_category_slug() ) {
				if ( $this->team_grid_injected ) {
					// Fallback already showed the grid; drop
					// the native list so it never duplicates.
					return '';
				}
				$grid = $this->team_orders_grid_section();
				if ( '' !== $grid ) {
					$this->team_grid_injected = true;
					return $grid;
				}
			}
			if ( '' === $block_content ) {
				return $block_content;
			}
			return $this->add_customize_buttons( $block_content );
		} catch ( \Throwable $e ) {
			// Never break the product list over a button.
			return $block_content;
		}
	}
}
