<?php
/**
 * Themes screen enhancements: "View Template" button + category
 * filter + pagination.
 *
 * On both themes screens (Network Admin > Themes and a store's
 * Appearance > Themes) owners/admins can open a template's live
 * demo store in a new tab: a prominent View Template button in
 * the theme details modal (next to Live Preview / Activate) and
 * on each grid card, plus a category dropdown (All + the 15
 * website types) with inline pagination (8 per page) in one
 * compact bar above the grid, repeated in a footer bar below
 * the theme list.
 *
 * Demo URL source, in order:
 *  1. The theme's own Theme URI header when it points at a demo
 *     subdomain of the platform domain (child themes 1.0.2+ set
 *     Theme URI to their demo, e.g. generalbold.shopeyai.com).
 *  2. The Manager template catalog mapping
 *     (DemoSitesAdminPage::catalog(): theme_slug -> demo_url),
 *     which also covers Sports (sportsmodern.<domain>).
 * Only catalog themes (44 child themes + Sports) get a button;
 * the Storefront parent and the main platform theme do not.
 *
 * Update-safe: admin enqueue + JS only, no core edits. The JS
 * observes the Backbone-rendered grid/modal and re-applies after
 * WP re-renders (search typing, modal prev/next).
 *
 * @package EcommerceSaasManager\Modules\Themes
 */

namespace EcommerceSaasManager\Modules\Themes;

use EcommerceSaasManager\Modules\Provisioning\DemoSitesAdminPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the themes-screen JS with the slug -> demo/category map.
 */
class ThemeDemoButton {

	/**
	 * Category labels in filter order.
	 *
	 * @return array<string,string> Type slug => label.
	 */
	public static function categories() {
		return array(
			'general'    => __( 'General', 'ecommerce-saas-manager' ),
			'fashion'    => __( 'Fashion', 'ecommerce-saas-manager' ),
			'grocery'    => __( 'Grocery', 'ecommerce-saas-manager' ),
			'digital'    => __( 'Digital', 'ecommerce-saas-manager' ),
			'sports'     => __( 'Sports', 'ecommerce-saas-manager' ),
			'electronics' => __( 'Electronics', 'ecommerce-saas-manager' ),
			'beauty'     => __( 'Beauty', 'ecommerce-saas-manager' ),
			'jewelry'    => __( 'Jewelry', 'ecommerce-saas-manager' ),
			'furniture'  => __( 'Furniture', 'ecommerce-saas-manager' ),
			'pet-supplies' => __( 'Pet', 'ecommerce-saas-manager' ),
			'health-wellness' => __( 'Health', 'ecommerce-saas-manager' ),
			'gift'       => __( 'Gift', 'ecommerce-saas-manager' ),
			'home-garden' => __( 'Home', 'ecommerce-saas-manager' ),
			'book'       => __( 'Book', 'ecommerce-saas-manager' ),
			'auto-parts' => __( 'Auto', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Platform domain demos live on. On the dev copy
	 * (dev.shopeyai.com) demos still live on the live domain,
	 * so a leading "dev." is stripped.
	 *
	 * @param string $network_domain Network domain.
	 * @return string
	 */
	public static function demo_domain( $network_domain ) {
		$domain = strtolower( trim( (string) $network_domain ) );
		if ( 0 === strpos( $domain, 'dev.' ) ) {
			$domain = substr( $domain, 4 );
		}
		return $domain;
	}

	/**
	 * Build slug => {demo, category, name} from catalog entries
	 * and installed theme headers. Pure logic (unit tested).
	 *
	 * @param array[] $catalog     DemoSitesAdminPage::catalog() rows.
	 * @param array   $theme_uris  Theme slug => Theme URI header.
	 * @param array   $theme_names Theme slug => display name.
	 * @param string  $network_domain Network domain.
	 * @return array<string,array{demo:string,category:string,name:string}>
	 */
	public static function build_map( $catalog, $theme_uris, $theme_names, $network_domain ) {
		$domain = self::demo_domain( $network_domain );
		$map    = array();
		foreach ( (array) $catalog as $entry ) {
			$slug = isset( $entry['theme_slug'] ) ? (string) $entry['theme_slug'] : '';
			if ( '' === $slug || 'saas-storefront' === $slug ) {
				continue;
			}
			$demo = '';
			// 1. Theme URI header, when it is a demo subdomain.
			$uri = isset( $theme_uris[ $slug ] ) ? trim( (string) $theme_uris[ $slug ] ) : '';
			if ( '' !== $uri && '' !== $domain ) {
				$host = strtolower( (string) parse_url( $uri, PHP_URL_HOST ) );
				if ( $host && strlen( $host ) > strlen( $domain ) && '.' . $domain === substr( $host, -strlen( $domain ) - 1 ) ) {
					$demo = 'https://' . $host . '/';
				}
			}
			// 2. Catalog mapping fallback (covers Sports + dev).
			if ( '' === $demo && ! empty( $entry['demo_url'] ) ) {
				$demo = (string) $entry['demo_url'];
				if ( '' !== $domain ) {
					// Catalog URLs are built from the network
					// domain; on dev that yields
					// <demo>.dev.shopeyai.com — point at the
					// live demo instead.
					$host = strtolower( (string) parse_url( $demo, PHP_URL_HOST ) );
					$live = preg_replace( '/\.dev\.' . preg_quote( $domain, '/' ) . '$/', '.' . $domain, $host );
					if ( $live && $live !== $host ) {
						$demo = 'https://' . $live . '/';
					}
				}
			}
			if ( '' === $demo ) {
				continue;
			}
			$map[ $slug ] = array(
				'demo'     => $demo,
				'category' => isset( $entry['type'] ) ? (string) $entry['type'] : '',
				'name'     => isset( $theme_names[ $slug ] ) ? (string) $theme_names[ $slug ] : '',
			);
		}
		return $map;
	}

	/**
	 * Hook registration.
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue on both themes screens only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( $hook_suffix ) {
		if ( 'themes.php' !== $hook_suffix ) {
			return;
		}
		$theme_uris  = array();
		$theme_names = array();
		foreach ( wp_get_themes() as $slug => $theme ) {
			$theme_uris[ $slug ]  = (string) $theme->get( 'ThemeURI' );
			$theme_names[ $slug ] = (string) $theme->get( 'Name' );
		}
		$network = function_exists( 'get_network' ) ? get_network() : null;
		$domain  = $network && ! empty( $network->domain ) ? $network->domain : 'shopeyai.com';
		$map     = self::build_map( DemoSitesAdminPage::catalog(), $theme_uris, $theme_names, $domain );
		if ( empty( $map ) ) {
			return;
		}

		wp_enqueue_script(
			'ecommerce-saas-manager-theme-demo',
			ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/js/theme-demo-button.js',
			array(),
			ECOMMERCE_SAAS_MANAGER_VERSION,
			true
		);
		wp_localize_script(
			'ecommerce-saas-manager-theme-demo',
			'esmThemeDemo',
			array(
				'themes'     => $map,
				'categories' => self::categories(),
				'perPage'    => 8,
				'labels'     => array(
					'viewTemplate' => __( 'View Template', 'ecommerce-saas-manager' ),
					'all'          => __( 'All', 'ecommerce-saas-manager' ),
					'category'     => __( 'Theme category', 'ecommerce-saas-manager' ),
					'prev'         => __( 'Prev', 'ecommerce-saas-manager' ),
					'next'         => __( 'Next', 'ecommerce-saas-manager' ),
					/* translators: 1: first shown, 2: last shown, 3: total themes. */
					'showing'      => __( 'Showing %1$s–%2$s of %3$s themes', 'ecommerce-saas-manager' ),
					'none'         => __( 'No themes match.', 'ecommerce-saas-manager' ),
				),
			)
		);

		wp_register_style( 'ecommerce-saas-manager-theme-demo', false, array(), ECOMMERCE_SAAS_MANAGER_VERSION );
		wp_enqueue_style( 'ecommerce-saas-manager-theme-demo' );
		wp_add_inline_style(
			'ecommerce-saas-manager-theme-demo',
			'.esm-theme-hidden{display:none!important}'
			. '.esm-theme-toolbar,.esm-theme-footer{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between;margin:12px 0;padding:10px 12px;background:#fff;border:1px solid #c3c4c7;border-radius:4px}'
			. '.esm-theme-catwrap{display:flex;align-items:center;gap:8px}'
			. '.esm-theme-catlabel{font-weight:600;color:#1d2327}'
			. '.esm-theme-catselect{min-width:170px;max-width:100%}'
			. '.esm-theme-pager{display:flex;flex-wrap:wrap;gap:6px;align-items:center}'
			. '.esm-theme-pager .esm-count{color:#50575e;margin-right:6px}'
			. '.esm-theme-pager .button.esm-active{background:#2271b1;border-color:#2271b1;color:#fff}'
			. '.theme .theme-actions .esm-view-template{margin-right:6px}'
			. '.theme-overlay .theme-actions .esm-view-template{margin-right:8px}'
			. '@media(max-width:782px){.esm-theme-toolbar,.esm-theme-footer{flex-direction:column;align-items:flex-start}.esm-theme-catselect{min-width:0;width:100%}}'
		);
	}
}
