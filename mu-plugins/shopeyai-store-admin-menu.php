<?php
/**
 * Plugin Name: Shopeyai Store Admin Menu
 * Description: Grouped store-owner admin menu (Shop / Website / Administration) plus Shopeyai navy/blue/red admin colours. Install in wp-content/mu-plugins/ so it always loads and plugin/theme updates can never override it.
 * Version: 1.0.1
 * Author: Shopeyai
 *
 * Deploy: copy this single file to wp-content/mu-plugins/
 * (create the folder if missing). No activation needed —
 * must-use plugins load automatically on every site.
 * Remove the file to revert instantly.
 *
 * Menu (store owners on store subsites only; super admins
 * and the main site keep the default menu):
 *   Dashboard
 *   SHOP MANAGEMENT: Orders, Products, Customers, Analytics,
 *     Marketing, Coupons, Settings (WooCommerce Settings)
 *   WEBSITE MANAGEMENT: Appearance, Pages, Posts, Media,
 *     Comments
 *   ADMINISTRATION: Users, Subscription, Billing & Invoices,
 *     Settings, Tools, Help & Support
 *   View site
 * Existing pages/submenus keep working: Orders/Customers/
 * Coupons are promoted from the WooCommerce submenu (same
 * slugs), Products/Appearance/Pages/Posts/Media/Comments/
 * Users/Tools/Settings keep their submenus, WooCommerce
 * Settings is Shop Management > Settings; Payments moves
 * under Administration Settings. Unknown top-level
 * items from other plugins are kept after Help & Support so
 * nothing becomes unreachable.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exact top-level slug sequence for store owners.
 * Group headings are non-clickable label items.
 *
 * @return string[]
 */
function shopeyai_store_menu_order_slugs() {
	return array(
		'index.php',
		'esm-group-shop',
		'wc-orders',
		'edit.php?post_type=product',
		'esm-store-customers',
		'esm-store-analytics',
		'esm-store-marketing',
		'edit.php?post_type=shop_coupon',
		'wc-settings',
		'esm-group-website',
		'themes.php',
		'edit.php?post_type=page',
		'edit.php',
		'upload.php',
		'edit-comments.php',
		'esm-group-admin',
		'users.php',
		'esm-subscription',
		'esm-billing-invoices',
		'options-general.php',
		'tools.php',
		'esm-help-support',
		'esm-view-site',
	);
}

/**
 * Shopeyai logo palette used across wp-admin.
 *
 * @return array<string,string>
 */
function shopeyai_admin_palette() {
	return array(
		'navy'  => '#09285d',
		'blue'  => '#0866f5',
		'red'   => '#ef233c',
		'ink'   => '#102344',
		'muted' => '#8fb8ff',
	);
}

/**
 * Grouped menu applies to store owners only: store subsite,
 * logged in, not super admin. Super admins keep the full
 * default menu for support work.
 *
 * @return bool
 */
function shopeyai_store_menu_applies() {
	return is_multisite()
		&& get_current_blog_id() > 1
		&& is_user_logged_in()
		&& ! is_super_admin();
}

/**
 * Redirect targets for the link-only menu items.
 *
 * @return array<string,string> page slug => URL
 */
function shopeyai_store_menu_links() {
	return array(
		'esm-subscription'     => network_site_url( '/dashboard/?section=subscriptions' ),
		'esm-billing-invoices' => network_site_url( '/dashboard/?section=billing' ),
		'esm-help-support'     => network_site_url( '/contact/' ),
		'esm-view-site'        => home_url( '/' ),
	);
}

/**
 * Link-only items redirect before any screen renders.
 */
function shopeyai_store_menu_redirect_links() {
	if ( ! shopeyai_store_menu_applies() ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	$links = shopeyai_store_menu_links();
	if ( isset( $links[ $page ] ) ) {
		wp_safe_redirect( $links[ $page ] );
		exit;
	}
}
add_action( 'admin_init', 'shopeyai_store_menu_redirect_links', 1 );

/**
 * Fallback top-level item when WooCommerce/another plugin has
 * not registered the entry (same slug, so the real screen
 * still opens). Only when the owner holds the capability.
 *
 * @param string $title Menu title.
 * @param string $cap   Capability.
 * @param string $slug  Menu slug.
 * @param string $icon  Dashicon.
 * @return array|null
 */
function shopeyai_store_menu_fallback_item( $title, $cap, $slug, $icon ) {
	if ( ! current_user_can( $cap ) ) {
		return null;
	}
	return array( $title, $cap, $slug, $title, 'menu-top', '', $icon );
}

/**
 * Convert a submenu item ([title, cap, slug]) to a top-level
 * item, keeping title/capability/slug exactly.
 *
 * @param array  $item Submenu item.
 * @param string $icon Dashicon.
 * @return array
 */
function shopeyai_store_menu_promote_item( $item, $icon ) {
	$title = isset( $item[0] ) ? $item[0] : '';
	$cap   = isset( $item[1] ) ? $item[1] : 'read';
	$slug  = isset( $item[2] ) ? $item[2] : '';
	return array( $title, $cap, $slug, wp_strip_all_tags( (string) $title ), 'menu-top', '', $icon );
}

/**
 * Rebuild the store-owner top-level menu in the exact grouped
 * order. Runs at the very end of admin_menu so WooCommerce,
 * Manager (Analytics/Marketing/Payments/Customers) and every
 * other plugin have already registered their items.
 */
function shopeyai_store_menu_reorder() {
	if ( ! shopeyai_store_menu_applies() ) {
		return;
	}

	global $menu, $submenu;
	if ( ! is_array( $menu ) ) {
		return;
	}

	// Register link-only pages so access checks pass; the
	// admin_init redirect above sends owners to the target.
	$link_items = array(
		'esm-subscription'     => array( __( 'Subscription', 'ecommerce-saas-manager' ), 'dashicons-update' ),
		'esm-billing-invoices' => array( __( 'Billing & Invoices', 'ecommerce-saas-manager' ), 'dashicons-media-spreadsheet' ),
		'esm-help-support'     => array( __( 'Help & Support', 'ecommerce-saas-manager' ), 'dashicons-sos' ),
		'esm-view-site'        => array( __( 'View site', 'ecommerce-saas-manager' ), 'dashicons-external' ),
	);
	foreach ( $link_items as $slug => $link ) {
		add_menu_page( $link[0], $link[0], 'read', $slug, '__return_null', $link[1] );
	}

	// Index current top-level items by slug (first wins).
	$top = array();
	foreach ( $menu as $item ) {
		if ( is_array( $item ) && isset( $item[2] ) && ! isset( $top[ (string) $item[2] ] ) ) {
			$top[ (string) $item[2] ] = $item;
		}
	}

	// Promote Orders / Customers / Coupons from WooCommerce.
	$promote = array(
		'wc-orders'                     => array( __( 'Orders', 'ecommerce-saas-manager' ), 'edit_shop_orders', 'dashicons-cart' ),
		'esm-store-customers'           => array( __( 'Customers', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'dashicons-groups' ),
		'edit.php?post_type=shop_coupon' => array( __( 'Coupons', 'ecommerce-saas-manager' ), 'edit_shop_coupons', 'dashicons-tickets-alt' ),
		'wc-settings'                    => array( __( 'Settings', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'dashicons-store' ),
	);
	foreach ( $promote as $slug => $spec ) {
		if ( isset( $top[ $slug ] ) ) {
			continue;
		}
		$found = null;
		if ( is_array( $submenu ) ) {
			foreach ( $submenu as $items ) {
				if ( ! is_array( $items ) ) {
					continue;
				}
				foreach ( $items as $sub_item ) {
					if ( is_array( $sub_item ) && isset( $sub_item[2] ) && $slug === (string) $sub_item[2] ) {
						$found = $sub_item;
						break 2;
					}
				}
			}
		}
		if ( null !== $found ) {
			$top[ $slug ] = shopeyai_store_menu_promote_item( $found, $spec[2] );
		} else {
			$fallback = shopeyai_store_menu_fallback_item( $spec[0], $spec[1], $slug, $spec[2] );
			if ( null !== $fallback ) {
				$top[ $slug ] = $fallback;
			}
		}
	}

	// Shop Settings title is exactly "Settings" (WooCommerce
	// Settings screen, wc-settings).
	if ( isset( $top['wc-settings'] ) ) {
		$top['wc-settings'][0] = __( 'Settings', 'ecommerce-saas-manager' );
		$top['wc-settings'][3] = __( 'Settings', 'ecommerce-saas-manager' );
	}

	// Payments lives under Administration Settings.
	if ( is_array( $submenu ) ) {
		if ( ! isset( $submenu['options-general.php'] ) || ! is_array( $submenu['options-general.php'] ) ) {
			$submenu['options-general.php'] = array();
		}
		$settings_slugs = array();
		foreach ( $submenu['options-general.php'] as $sub_item ) {
			if ( is_array( $sub_item ) && isset( $sub_item[2] ) ) {
				$settings_slugs[] = (string) $sub_item[2];
			}
		}
		if ( current_user_can( 'manage_woocommerce' ) ) {
			if ( ! in_array( 'esm-store-payments', $settings_slugs, true ) ) {
				$submenu['options-general.php'][] = array(
					__( 'Payments', 'ecommerce-saas-manager' ),
					'manage_woocommerce',
					'esm-store-payments',
				);
			}
		}
	}

	$headings = array(
		'esm-group-shop'    => __( 'SHOP MANAGEMENT', 'ecommerce-saas-manager' ),
		'esm-group-website' => __( 'WEBSITE MANAGEMENT', 'ecommerce-saas-manager' ),
		'esm-group-admin'   => __( 'ADMINISTRATION', 'ecommerce-saas-manager' ),
	);

	$known = shopeyai_store_menu_order_slugs();
	// WooCommerce parent and Payments top-level are folded in
	// above; separators are replaced by group headings.
	$folded = array( 'woocommerce', 'esm-store-payments' );

	$ordered = array();
	$position = 1;
	foreach ( $known as $slug ) {
		if ( 'esm-view-site' === $slug ) {
			// Unknown plugin items stay reachable, after
			// Help & Support and before View site.
			foreach ( $top as $other_slug => $item ) {
				if ( in_array( $other_slug, $known, true ) || in_array( $other_slug, $folded, true ) ) {
					continue;
				}
				if ( 0 === strpos( $other_slug, 'separator' ) ) {
					continue;
				}
				$ordered[ $position++ ] = $item;
			}
		}
		if ( isset( $headings[ $slug ] ) ) {
			$ordered[ $position++ ] = array(
				$headings[ $slug ],
				'read',
				$slug,
				$headings[ $slug ],
				'esm-menu-group',
				'',
				'none',
			);
			continue;
		}
		if ( isset( $top[ $slug ] ) ) {
			$ordered[ $position++ ] = $top[ $slug ];
		}
	}

	$menu = $ordered; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- intentional menu rebuild.
}
add_action( 'admin_menu', 'shopeyai_store_menu_reorder', PHP_INT_MAX );

/**
 * Keep the grouped order even if another plugin/user meta
 * requests a custom menu order.
 *
 * @param array|bool $menu_order Requested order.
 * @return array|bool
 */
function shopeyai_store_menu_order_filter( $menu_order ) {
	if ( ! shopeyai_store_menu_applies() || ! is_array( $menu_order ) ) {
		return $menu_order;
	}
	$known   = shopeyai_store_menu_order_slugs();
	$unknown = array_values( array_diff( $menu_order, $known, array( 'woocommerce', 'esm-store-payments' ) ) );
	$unknown = array_values(
		array_filter(
			$unknown,
			function ( $slug ) {
				return 0 !== strpos( (string) $slug, 'separator' );
			}
		)
	);
	// Unknowns before View site, matching the rebuilt menu.
	$view_at = array_search( 'esm-view-site', $known, true );
	array_splice( $known, false === $view_at ? count( $known ) : $view_at, 0, $unknown );
	return $known;
}
add_filter( 'custom_menu_order', 'shopeyai_store_menu_order_filter', PHP_INT_MAX );
add_filter( 'menu_order', 'shopeyai_store_menu_order_filter', PHP_INT_MAX );

/**
 * Highlight the right top-level item on promoted/folded
 * screens (Orders/Customers/Coupons are top-level now;
 * WooCommerce Settings is top-level in Shop Management;
 * Payments sits under Administration Settings).
 *
 * @param string $parent_file Current parent.
 * @return string
 */
function shopeyai_store_menu_parent_file( $parent_file ) {
	if ( ! shopeyai_store_menu_applies() ) {
		return $parent_file;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	$post_type = isset( $_GET['post_type'] ) && is_scalar( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';

	if ( 'wc-orders' === $page ) {
		return 'wc-orders';
	}
	if ( 'esm-store-customers' === $page ) {
		return 'esm-store-customers';
	}
	if ( 'shop_coupon' === $post_type ) {
		return 'edit.php?post_type=shop_coupon';
	}
	if ( 'wc-settings' === $page ) {
		return 'wc-settings';
	}
	if ( 'esm-store-payments' === $page ) {
		return 'options-general.php';
	}
	return $parent_file;
}
add_filter( 'parent_file', 'shopeyai_store_menu_parent_file', PHP_INT_MAX );

/**
 * Shopeyai navy/blue/red admin colours for every admin
 * screen (main, stores, Network Admin), plus group-heading
 * styling. Inline CSS in the mu-plugin, so no theme/plugin
 * update can override it.
 */
function shopeyai_admin_color_css() {
	$p = shopeyai_admin_palette();
	$css = '
	#wpadminbar{background:' . $p['navy'] . '}
	#wpadminbar .ab-item,#wpadminbar a.ab-item,#wpadminbar>#wp-toolbar span.ab-label,#wpadminbar>#wp-toolbar span.noticon{color:#fff}
	#wpadminbar .ab-top-menu>li:hover>.ab-item,#wpadminbar .ab-top-menu>li.hover>.ab-item,#wpadminbar .ab-top-menu>li>.ab-item:focus{background:' . $p['blue'] . ';color:#fff}
	#adminmenuback,#adminmenuwrap,#adminmenu{background:linear-gradient(180deg,' . $p['navy'] . ' 0%,' . $p['ink'] . ' 100%)}
	#adminmenu a{color:#dbe7ff}
	#adminmenu div.wp-menu-image:before{color:' . $p['muted'] . '}
	#adminmenu li.menu-top:hover,#adminmenu li.opensub>a.menu-top,#adminmenu li>a.menu-top:focus{background:' . $p['blue'] . ';color:#fff}
	#adminmenu li.menu-top:hover div.wp-menu-image:before,#adminmenu li.opensub>a.menu-top div.wp-menu-image:before{color:#fff}
	#adminmenu li.current a.menu-top,#adminmenu li.wp-has-current-submenu a.wp-has-current-submenu{background:' . $p['blue'] . ';color:#fff}
	#adminmenu li.current div.wp-menu-image:before,#adminmenu li.wp-has-current-submenu div.wp-menu-image:before{color:#fff}
	#adminmenu .wp-submenu{background:' . $p['ink'] . '}
	#adminmenu .wp-submenu a{color:#c9dbff}
	#adminmenu .wp-submenu a:hover,#adminmenu .wp-submenu a:focus{color:#fff}
	#adminmenu .wp-submenu li.current a{color:#fff;font-weight:600}
	#adminmenu .awaiting-mod,#adminmenu .update-plugins{background:' . $p['red'] . ';color:#fff}
	#collapse-button{color:' . $p['muted'] . '}
	#collapse-button:hover{color:#fff}
	.wp-core-ui .button-primary{background:' . $p['blue'] . ';border-color:' . $p['navy'] . ';color:#fff}
	.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:' . $p['navy'] . ';border-color:' . $p['navy'] . ';color:#fff}
	a{color:' . $p['blue'] . '}
	a:hover,a:focus{color:' . $p['navy'] . '}
	#adminmenu li.esm-menu-group{margin:14px 0 4px;pointer-events:none}
	#adminmenu li.esm-menu-group>a{padding:2px 12px;cursor:default;background:transparent!important}
	#adminmenu li.esm-menu-group .wp-menu-name{font-size:10px;font-weight:700;letter-spacing:.12em;color:' . $p['muted'] . ';text-transform:uppercase;padding:0}
	#adminmenu li.esm-menu-group div.wp-menu-image{display:none}
	.folded #adminmenu li.esm-menu-group{display:none}
	@media only screen and (max-width:960px){.auto-fold #adminmenu li.esm-menu-group{display:none}}
	';
	echo '<style id="shopeyai-admin-colors">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static palette CSS.
	// Group headings are labels, never links.
	echo '<script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("#adminmenu li.esm-menu-group>a").forEach(function(a){a.setAttribute("href","#");a.setAttribute("tabindex","-1");a.setAttribute("aria-hidden","true");});});</script>' . "\n";
}
add_action( 'admin_head', 'shopeyai_admin_color_css', PHP_INT_MAX );

/**
 * Same palette on the login screen.
 */
function shopeyai_login_color_css() {
	$p = shopeyai_admin_palette();
	echo '<style id="shopeyai-login-colors">'
		. 'body.login{background:linear-gradient(160deg,' . $p['navy'] . ',' . $p['ink'] . ')}'
		. '.login form{border-radius:12px;border-top:4px solid ' . $p['red'] . '}'
		. '.wp-core-ui .button-primary{background:' . $p['blue'] . ';border-color:' . $p['navy'] . '}'
		. '.wp-core-ui .button-primary:hover{background:' . $p['navy'] . '}'
		. '.login #nav a,.login #backtoblog a{color:#fff}'
		. '.login #nav a:hover,.login #backtoblog a:hover{color:#fff}'
		. '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static palette CSS.
}
add_action( 'login_enqueue_scripts', 'shopeyai_login_color_css', PHP_INT_MAX );
function shopeyai_login_logo_css() {
	$logo_id = (int) get_option( 'myecommercey_site_logo', 0 );
	if ( ! $logo_id ) { $logo_id = (int) get_theme_mod( 'custom_logo', 0 ); }
	$url = '';
	if ( $logo_id ) { $src = wp_get_attachment_image_src( $logo_id, 'full' ); if ( is_array( $src ) && ! empty( $src[0] ) ) { $url = (string) $src[0]; } }
	if ( '' === $url ) { $url = content_url( 'plugins/ecommerce-saas-manager/assets/images/logo.png' ); }
	echo '<style id="shopeyai-login-logo">.login h1 a{background-image:url("' . esc_url( $url ) . '")!important;background-size:contain!important;background-position:center!important;width:min(320px,86vw)!important;height:96px!important;max-width:86vw}.login form label,.login form .forgetmenot label{color:#102344!important}.login input[type=text],.login input[type=password],.login input[type=email]{color:#102344!important;background:#fff!important}.login #login_error,.login .message,.login .success{color:#102344!important;background:#fff!important;border-left-color:#ef233c}.login .success{border-left-color:#16a34a}.login #nav a,.login #backtoblog a{color:#fff!important;text-shadow:0 1px 2px rgba(0,0,0,.45)}.login .privacy-policy-page-link a{color:#fff!important}.login .button.wp-hide-pw{color:#102344!important}</style>' . "\n";
}
add_action( 'login_enqueue_scripts', 'shopeyai_login_logo_css', PHP_INT_MAX );
add_filter( 'login_headerurl', function () { return home_url( '/' ); } );
add_filter( 'login_headertext', function () { return get_bloginfo( 'name' ); } );
