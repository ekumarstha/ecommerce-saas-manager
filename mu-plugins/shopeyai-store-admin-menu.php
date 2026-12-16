<?php
/**
 * Plugin Name: Shopeyai Store Admin Menu
 * Description: Grouped store-owner admin menu (Shop / Website / Administration) plus Shopeyai navy/blue/red admin colours. Install in wp-content/mu-plugins/ so it always loads and plugin/theme updates can never override it.
 * Version: 1.0.12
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
 *   SHOP MANAGEMENT: Orders, Products, Customers, CRM Leads,
 *     Analytics, Marketing, Coupons, Shop Settings
 *   WEBSITE MANAGEMENT: Appearance, Pages, Posts, Media, Comments
 *   ADMINISTRATION: Users, Subscription, Billing & Invoices,
 *     Settings, Tools, Help & Support
 *   View site
 * Existing pages/submenus keep working: Orders/Customers/
 * Coupons are promoted from the WooCommerce submenu (same
 * slugs), Products/Pages/Posts/Media/Comments/Users/Tools/
 * Settings keep their submenus, WooCommerce Settings is
 * Shop Management > Shop Settings; Payments sits inside the
 * Administration Settings submenu. Unknown top-level
 * items from other plugins are kept after Help & Support so
 * nothing becomes unreachable. The dashboard status widget
 * is renamed "Shop Status" on store subsites, and every
 * visible "WooCommerce" label in store admin reads "Shop".
 * Store administrators are granted WooCommerce caps in-request
 * so Orders/Customers/Shop Settings/Help always open for owners.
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
		'admin.php?page=wc-orders',
		'edit.php?post_type=product',
		'admin.php?page=esm-store-customers',
		'esm-crm-leads',
		'esm-store-analytics',
		'esm-store-marketing',
		'edit.php?post_type=shop_coupon',
		'admin.php?page=wc-settings',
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
 * WooCommerce caps a store administrator must hold for the
 * Shop links (Orders/Customers/Shop Settings/Help) to open.
 * Pure logic, unit-tested.
 *
 * @return string[]
 */
function shopeyai_owner_woo_caps() {
	return array(
		'manage_woocommerce',
		'view_woocommerce_reports',
		'edit_shop_orders',
		'edit_others_shop_orders',
		'publish_shop_orders',
		'read_private_shop_orders',
		'delete_shop_orders',
		'delete_private_shop_orders',
		'delete_published_shop_orders',
		'delete_others_shop_orders',
		'edit_private_shop_orders',
		'edit_published_shop_orders',
		'edit_products',
		'edit_others_products',
		'publish_products',
		'read_private_products',
		'delete_products',
		'delete_private_products',
		'delete_published_products',
		'delete_others_products',
		'edit_private_products',
		'edit_published_products',
		'edit_shop_coupons',
		'edit_others_shop_coupons',
		'publish_shop_coupons',
		'read_private_shop_coupons',
		'delete_shop_coupons',
		'delete_private_shop_coupons',
		'delete_published_shop_coupons',
		'delete_others_shop_coupons',
		'edit_private_shop_coupons',
		'edit_published_shop_coupons',
		'assign_product_terms',
		'edit_product_terms',
		'delete_product_terms',
		'manage_product_terms',
	);
}

/**
 * Owner link fix: some stores' administrator role/user lost
 * the WooCommerce caps (super admin bypass hides it), so
 * Orders (edit_shop_orders), Customers / Shop Settings /
 * Help (manage_woocommerce) said "not allowed" for the shop
 * owner while Products/Pages worked. A store administrator
 * (manage_options on this subsite) is the shop owner/admin,
 * so grant the Woo caps in-request. Main site and Network
 * Admin untouched; no network caps granted.
 *
 * @param array $allcaps All caps for the user on this blog.
 * @return array
 */
function shopeyai_owner_woo_caps_filter( $allcaps, $caps = array(), $args = array(), $user = null ) {
	if ( ! is_array( $allcaps ) ) {
		return $allcaps;
	}
	$roles = ( $user && isset( $user->roles ) && is_array( $user->roles ) ) ? $user->roles : array();
	$is_store_admin = ! empty( $allcaps['manage_options'] )
		|| in_array( 'administrator', $roles, true )
		|| in_array( 'shop_manager', $roles, true );
	if ( ! $is_store_admin ) {
		return $allcaps;
	}
	if ( ! is_multisite() || get_current_blog_id() <= 1 ) {
		return $allcaps;
	}
	// Administrator whose core caps were stripped still opens
	// Shop Settings/Customers (manage_options) on own store.
	if ( in_array( 'administrator', $roles, true ) ) {
		$allcaps['manage_options'] = true;
	}
	$allcaps['esm_manage_store'] = true;
	foreach ( shopeyai_owner_woo_caps() as $cap ) {
		$allcaps[ $cap ] = true;
	}
	return $allcaps;
}
add_filter( 'user_has_cap', 'shopeyai_owner_woo_caps_filter', 10, 4 );

/**
 * Redirect targets for the link-only menu items.
 *
 * @return array<string,string> page slug => URL
 */
function shopeyai_store_menu_links() {
	return array(
		'esm-subscription'     => network_site_url( '/dashboard/?section=subscriptions' ),
		'esm-billing-invoices' => network_site_url( '/dashboard/?section=billing' ),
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

/**
 * Rename the native WooCommerce Status dashboard widget to
 * "Shop Status" wherever it sits in the dashboard boxes.
 * Pure logic, unit-tested.
 *
 * @param array $boxes $wp_meta_boxes['dashboard'] value.
 * @return array
 */
function shopeyai_rename_shop_status_widget( $boxes ) {
	if ( ! is_array( $boxes ) ) {
		return $boxes;
	}
	foreach ( $boxes as $context => $priorities ) {
		if ( ! is_array( $priorities ) ) {
			continue;
		}
		foreach ( $priorities as $priority => $widgets ) {
			if ( isset( $widgets['woocommerce_dashboard_status'] ) && is_array( $widgets['woocommerce_dashboard_status'] ) ) {
				$boxes[ $context ][ $priority ]['woocommerce_dashboard_status']['title'] = 'Shop Status';
			}
		}
	}
	return $boxes;
}

/**
 * Apply the Shop Status rename on store subsite dashboards
 * (super admins included; main site untouched). Runs even
 * if the Manager plugin is absent.
 */
function shopeyai_shop_status_widget_title() {
	if ( ! is_multisite() || get_current_blog_id() <= 1 || ! is_user_logged_in() ) {
		return;
	}
	global $wp_meta_boxes;
	if ( ! empty( $wp_meta_boxes['dashboard'] ) && is_array( $wp_meta_boxes['dashboard'] ) ) {
		$wp_meta_boxes['dashboard'] = shopeyai_rename_shop_status_widget( $wp_meta_boxes['dashboard'] );
	}
}
add_action( 'wp_dashboard_setup', 'shopeyai_shop_status_widget_title', PHP_INT_MAX );

/**
 * Shop-owner label: "WooCommerce" reads "Shop" anywhere in
 * store admin. WooCommerce.com domain left alone.
 * Pure logic, unit-tested.
 *
 * @param string $text Label text.
 * @return string
 */
function shopeyai_shop_label( $text ) {
	$text = (string) $text;
	if ( false === strpos( $text, 'WooCommerce' ) ) {
		return $text;
	}
	$text = str_replace( 'WooCommerce.com', "\x00WC_DOMAIN\x00", $text );
	$text = str_replace( 'WooCommerce', 'Shop', $text );
	return str_replace( "\x00WC_DOMAIN\x00", 'WooCommerce.com', $text );
}

/** Store subsite admin (main/Network Admin untouched). */
function shopeyai_is_store_admin() {
	return is_admin() && is_multisite() && get_current_blog_id() > 1;
}

/** gettext/ngettext: Shop labels in store admin. */
function shopeyai_shop_label_gettext( $translated ) {
	return shopeyai_is_store_admin() ? shopeyai_shop_label( $translated ) : $translated;
}
add_filter( 'gettext', 'shopeyai_shop_label_gettext', PHP_INT_MAX );
add_filter( 'gettext_with_context', 'shopeyai_shop_label_gettext', PHP_INT_MAX );
add_filter( 'ngettext', 'shopeyai_shop_label_gettext', PHP_INT_MAX );

/** Browser tab title in store admin. */
function shopeyai_shop_label_admin_title( $title ) {
	return shopeyai_is_store_admin() ? shopeyai_shop_label( $title ) : $title;
}
add_filter( 'admin_title', 'shopeyai_shop_label_admin_title', PHP_INT_MAX );

/** Registered menu/submenu titles renamed in place. */
function shopeyai_rename_woocommerce_menu_labels() {
	if ( ! shopeyai_is_store_admin() ) {
		return;
	}
	global $menu, $submenu;
	if ( is_array( $menu ) ) {
		foreach ( $menu as $position => $item ) {
			foreach ( array( 0, 3 ) as $index ) {
				if ( isset( $item[ $index ] ) && is_string( $item[ $index ] ) ) {
					$menu[ $position ][ $index ] = shopeyai_shop_label( $item[ $index ] );
				}
			}
		}
	}
	if ( is_array( $submenu ) ) {
		foreach ( $submenu as $parent => $items ) {
			if ( ! is_array( $items ) ) {
				continue;
			}
			foreach ( $items as $position => $item ) {
				foreach ( array( 0, 3 ) as $index ) {
					if ( isset( $item[ $index ] ) && is_string( $item[ $index ] ) ) {
						$submenu[ $parent ][ $position ][ $index ] = shopeyai_shop_label( $item[ $index ] );
					}
				}
			}
		}
	}
}
add_action( 'admin_menu', 'shopeyai_rename_woocommerce_menu_labels', PHP_INT_MAX );

/**
 * React (wc-admin) screens render labels in JS, past PHP
 * gettext: swap visible text nodes WooCommerce -> Shop in
 * store admin. Inputs/textareas/scripts untouched.
 */
function shopeyai_shop_label_js() {
	if ( ! shopeyai_is_store_admin() ) {
		return;
	}
	echo '<script>(function(){var re=/WooCommerce(?!\\.com)/g;function fix(n){if(n.nodeType===3){if(n.nodeValue.indexOf("WooCommerce")>-1){n.nodeValue=n.nodeValue.replace(re,"Shop");}return;}if(n.nodeType!==1){return;}var t=n.tagName;if(t==="SCRIPT"||t==="STYLE"||t==="TEXTAREA"||t==="INPUT"||t==="CODE"){return;}for(var i=0;i<n.childNodes.length;i++){fix(n.childNodes[i]);}}function run(){if(document.title.indexOf("WooCommerce")>-1){document.title=document.title.replace(re,"Shop");}if(document.body){fix(document.body);}}var pending=false;function queue(){if(pending){return;}pending=true;setTimeout(function(){pending=false;run();},150);}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",run);}else{run();}new MutationObserver(queue).observe(document.documentElement,{childList:true,subtree:true,characterData:true});})();</script>';
}
add_action( 'admin_footer', 'shopeyai_shop_label_js', PHP_INT_MAX );

/**
 * Shop Settings > Advanced sections hidden from store owners:
 * WooCommerce.com, Blueprint (beta) and Features are platform
 * controls, not shop settings. Page setup, REST API keys and
 * Webhooks stay. Super admins keep every section for support.
 * Pure logic, unit-tested.
 *
 * @return string[] WooCommerce Advanced section keys.
 */
function shopeyai_hidden_advanced_sections() {
	return array( 'woocommerce_com', 'blueprint', 'features' );
}

/**
 * Remove the hidden Advanced section links for store owners.
 * Key match first; label match as a guard if a WooCommerce
 * update renames a section key.
 *
 * @param array $sections Section key => label.
 * @return array
 */
function shopeyai_remove_advanced_section_links( $sections ) {
	if ( ! is_array( $sections ) || ! shopeyai_store_menu_applies() ) {
		return $sections;
	}
	foreach ( shopeyai_hidden_advanced_sections() as $key ) {
		unset( $sections[ $key ] );
	}
	foreach ( $sections as $key => $label ) {
		$label = is_string( $label ) ? wp_strip_all_tags( $label ) : '';
		if ( 'WooCommerce.com' === $label
			|| 0 === stripos( $label, 'Blueprint' )
			|| 'Features' === $label ) {
			unset( $sections[ $key ] );
		}
	}
	return $sections;
}
add_filter( 'woocommerce_get_sections_advanced', 'shopeyai_remove_advanced_section_links', PHP_INT_MAX );

/**
 * Direct links to a hidden Advanced section (typed URL,
 * bookmark, save POST) bounce back to Advanced > Page setup
 * for store owners, so removing the links also closes them.
 */
function shopeyai_block_hidden_advanced_sections() {
	if ( ! shopeyai_store_menu_applies() ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	$tab = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	$section = isset( $_GET['section'] ) && is_scalar( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
	if ( 'wc-settings' === $page && 'advanced' === $tab
		&& in_array( $section, shopeyai_hidden_advanced_sections(), true ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=advanced' ) );
		exit;
	}
}
add_action( 'admin_init', 'shopeyai_block_hidden_advanced_sections', 1 );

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
 * Fallback when Manager is absent: Help goes to the public
 * contact page instead of a dead menu item.
 */
function shopeyai_help_support_fallback() {
	wp_safe_redirect( network_site_url( '/contact/' ) );
	exit;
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
		'esm-view-site'        => array( __( 'View site', 'ecommerce-saas-manager' ), 'dashicons-external' ),
	);
	foreach ( $link_items as $slug => $link ) {
		add_menu_page( $link[0], $link[0], 'read', $slug, '__return_null', $link[1] );
	}
	// Help & Support is a real Manager page (contact form on
	// the right, My Requests tab). Only register a fallback
	// redirect when the Manager page is absent, so the menu
	// item never duplicates or overrides the form.
	$help_registered = false;
	if ( is_array( $menu ) ) {
		foreach ( $menu as $existing_item ) {
			if ( is_array( $existing_item ) && isset( $existing_item[2] ) && 'esm-help-support' === (string) $existing_item[2] ) {
				$help_registered = true;
				break;
			}
		}
	}
	if ( ! $help_registered ) {
		add_menu_page(
			__( 'Help & Support', 'ecommerce-saas-manager' ),
			__( 'Help & Support', 'ecommerce-saas-manager' ),
			'read',
			'esm-help-support',
			'shopeyai_help_support_fallback',
			'dashicons-sos'
		);
	}

	// Index current top-level items by slug (first wins).
	$top = array();
	foreach ( $menu as $item ) {
		if ( is_array( $item ) && isset( $item[2] ) && ! isset( $top[ (string) $item[2] ] ) ) {
			$top[ (string) $item[2] ] = $item;
		}
	}

	// Promote Orders / Customers / Coupons from WooCommerce.
	// Promoted WooCommerce/Manager submenu pages are NOT
	// top-level registered pages: a bare slug ('wc-orders')
	// renders as extensionless /wp-admin/wc-orders (404) for
	// owners. The top-level slug must be the real admin URL
	// ('admin.php?page=wc-orders'); the submenu search still
	// uses the bare page slug (spec[3]).
	$promote = array(
		'admin.php?page=wc-orders'            => array( __( 'Orders', 'ecommerce-saas-manager' ), 'edit_shop_orders', 'dashicons-cart', 'wc-orders' ),
		'admin.php?page=esm-store-customers'  => array( __( 'Customers', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'dashicons-groups', 'esm-store-customers' ),
		'edit.php?post_type=shop_coupon'      => array( __( 'Coupons', 'ecommerce-saas-manager' ), 'edit_shop_coupons', 'dashicons-tickets-alt', 'edit.php?post_type=shop_coupon' ),
		'admin.php?page=wc-settings'          => array( __( 'Shop Settings', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'dashicons-store', 'wc-settings' ),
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
					if ( is_array( $sub_item ) && isset( $sub_item[2] ) && $spec[3] === (string) $sub_item[2] ) {
						$found = $sub_item;
						break 2;
					}
				}
			}
		}
		if ( null !== $found ) {
			$promoted        = shopeyai_store_menu_promote_item( $found, $spec[2] );
			$promoted[2]     = $slug; // Real admin URL slug, never extensionless.
			$top[ $slug ]    = $promoted;
		} else {
			$fallback = shopeyai_store_menu_fallback_item( $spec[0], $spec[1], $slug, $spec[2] );
			if ( null !== $fallback ) {
				$top[ $slug ] = $fallback;
			}
		}
	}

	// WooCommerce Settings is renamed "Shop Settings" so it is
	// never confused with Administration Settings.
	if ( isset( $top['admin.php?page=wc-settings'] ) ) {
		$top['admin.php?page=wc-settings'][0] = __( 'Shop Settings', 'ecommerce-saas-manager' );
		$top['admin.php?page=wc-settings'][3] = __( 'Shop Settings', 'ecommerce-saas-manager' );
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


	// Working submenus for promoted/single screens, so clicking
	// the top-level item shows its submenu right there.
	$extra_submenus = array(
		'admin.php?page=wc-orders'            => array(
			'edit_shop_orders',
			array(
				array( __( 'All Orders', 'ecommerce-saas-manager' ), 'edit_shop_orders', 'admin.php?page=wc-orders' ),
				array( __( 'Add Order', 'ecommerce-saas-manager' ), 'edit_shop_orders', 'admin.php?page=wc-orders&action=new' ),
			),
		),
		'admin.php?page=esm-store-customers' => array(
			'manage_woocommerce',
			array(
				array( __( 'All Customers', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'admin.php?page=esm-store-customers' ),
			),
		),
		'esm-store-analytics'            => array(
			'view_woocommerce_reports',
			array(
				array( __( 'Analytics Overview', 'ecommerce-saas-manager' ), 'view_woocommerce_reports', 'esm-store-analytics' ),
			),
		),
		'esm-store-marketing'            => array(
			'manage_woocommerce',
			array(
				array( __( 'Marketing', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'esm-store-marketing' ),
				array( __( 'Coupons', 'ecommerce-saas-manager' ), 'edit_shop_coupons', 'edit.php?post_type=shop_coupon' ),
			),
		),
		'edit.php?post_type=shop_coupon' => array(
			'edit_shop_coupons',
			array(
				array( __( 'All Coupons', 'ecommerce-saas-manager' ), 'edit_shop_coupons', 'edit.php?post_type=shop_coupon' ),
				array( __( 'Add Coupon', 'ecommerce-saas-manager' ), 'edit_shop_coupons', 'post-new.php?post_type=shop_coupon' ),
			),
		),
		'admin.php?page=wc-settings'          => array(
			'manage_woocommerce',
			array(
				array( __( 'Shop Settings', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'admin.php?page=wc-settings' ),
				array( __( 'General', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'admin.php?page=wc-settings&tab=general' ),
				array( __( 'Products', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'admin.php?page=wc-settings&tab=products' ),
				array( __( 'Shipping', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'admin.php?page=wc-settings&tab=shipping' ),
				array( __( 'Payments', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'admin.php?page=wc-settings&tab=checkout' ),
				array( __( 'Tax', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'admin.php?page=wc-settings&tab=tax' ),
				array( __( 'Advanced', 'ecommerce-saas-manager' ), 'manage_woocommerce', 'admin.php?page=wc-settings&tab=advanced' ),
			),
		),
	);
	if ( is_array( $submenu ) ) {
		foreach ( $extra_submenus as $parent_slug => $spec ) {
			if ( ! isset( $top[ $parent_slug ] ) || ! current_user_can( $spec[0] ) ) {
				continue;
			}
			$existing = isset( $submenu[ $parent_slug ] ) && is_array( $submenu[ $parent_slug ] )
				? $submenu[ $parent_slug ] : array();
			$have = array();
			foreach ( $existing as $sub_item ) {
				if ( is_array( $sub_item ) && isset( $sub_item[2] ) ) {
					$have[] = (string) $sub_item[2];
				}
			}
			foreach ( $spec[1] as $sub_item ) {
				if ( current_user_can( $sub_item[1] ) && ! in_array( $sub_item[2], $have, true ) ) {
					$existing[] = $sub_item;
				}
			}
			$submenu[ $parent_slug ] = $existing;
		}
		// Make sure items with a submenu carry the class the
		// click-to-open behaviour and chevron key off.
		foreach ( $top as $slug => $item ) {
			if ( ! empty( $submenu[ $slug ] ) && is_array( $item ) ) {
				$classes = isset( $item[4] ) ? (string) $item[4] : 'menu-top';
				if ( false === strpos( $classes, 'wp-has-submenu' ) ) {
					$top[ $slug ][4] = trim( $classes . ' wp-has-submenu' );
				}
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
	$folded = array( 'woocommerce', 'esm-store-payments', 'wc-orders', 'esm-store-customers', 'wc-settings' );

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
	$unknown = array_values( array_diff( $menu_order, $known, array( 'woocommerce', 'esm-store-payments', 'wc-orders', 'esm-store-customers', 'wc-settings' ) ) );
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
		return 'admin.php?page=wc-orders';
	}
	if ( 'esm-store-customers' === $page ) {
		return 'admin.php?page=esm-store-customers';
	}
	if ( 'shop_coupon' === $post_type ) {
		return 'edit.php?post_type=shop_coupon';
	}
	if ( 'wc-settings' === $page ) {
		return 'admin.php?page=wc-settings';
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
	#contextual-help-link-wrap{display:none!important}
	#adminmenu li.esm-menu-group{margin:14px 0 4px;pointer-events:none}
	#adminmenu li.esm-menu-group>a{padding:4px 12px;cursor:default;background:transparent!important;text-align:left!important}
	#adminmenu li.esm-menu-group .wp-menu-name{font-size:13px;font-weight:700;letter-spacing:.08em;text-align:left;color:' . $p['muted'] . ';text-transform:uppercase;padding:0}
	#adminmenu li.esm-menu-group div.wp-menu-image{display:none}
	#adminmenu li.esm-menu-group .wp-menu-name{display:block!important}
	.folded #adminmenu li.esm-menu-group,.auto-fold #adminmenu li.esm-menu-group{display:block!important;margin:10px 0 2px}
	.folded #adminmenu li.esm-menu-group>a,.auto-fold #adminmenu li.esm-menu-group>a{padding:3px 4px!important;text-align:left!important}
	.folded #adminmenu li.esm-menu-group .wp-menu-name,.auto-fold #adminmenu li.esm-menu-group .wp-menu-name{font-size:9px;letter-spacing:.02em;white-space:normal;word-break:break-word;line-height:1.3;text-align:left}
	@media only screen and (max-width:782px){#adminmenu li.esm-menu-group{display:block!important}#adminmenu li.esm-menu-group>a{padding:4px 12px!important;text-align:left!important}#adminmenu li.esm-menu-group .wp-menu-name{font-size:13px;text-align:left}}
	#adminmenu li.wp-has-submenu{position:relative}
	#adminmenu li.wp-has-submenu>a.menu-top{position:relative}
	#adminmenu li.wp-has-submenu>a.menu-top .wp-menu-name{padding-right:18px}
	#adminmenu li.wp-has-submenu>a.menu-top:after{content:"\203A";position:absolute;right:10px;top:50%;transform:translateY(-50%);font-size:16px;line-height:1;color:' . $p['muted'] . ';transition:transform .15s ease}
	#adminmenu li.esm-submenu-open>a.menu-top{background:' . $p['blue'] . ';color:#fff}
	#adminmenu li.esm-submenu-open>a.menu-top:after{color:#fff}
	#adminmenu li.wp-has-current-submenu:not(.esm-submenu-open)>.wp-submenu{position:static;display:block;width:auto;min-width:0;margin:0;padding:4px 0 8px;box-shadow:none}
	#adminmenu li.wp-has-current-submenu:not(.esm-submenu-open)>.wp-submenu li a{padding:7px 12px 7px 36px}
	#adminmenu li.esm-submenu-open>.wp-submenu,#adminmenu li.opensub>.wp-submenu{position:absolute!important;left:100%!important;top:0;display:block!important;width:220px!important;min-width:200px;max-width:calc(100vw - 170px);max-height:calc(100vh - 46px);overflow-y:auto;margin:0!important;padding:6px 0!important;z-index:99999!important;background:' . $p['ink'] . ';border-left:3px solid ' . $p['blue'] . ';border-radius:0 10px 10px 0;box-shadow:8px 8px 24px rgba(0,0,0,.45)!important}
	#adminmenu li.esm-submenu-open>.wp-submenu li a,#adminmenu li.opensub>.wp-submenu li a{padding:9px 16px!important;white-space:normal;line-height:1.35}
	.folded #adminmenu li.esm-submenu-open>.wp-submenu,.auto-fold #adminmenu li.esm-submenu-open>.wp-submenu,.folded #adminmenu li.opensub>.wp-submenu,.auto-fold #adminmenu li.opensub>.wp-submenu{left:100%!important;width:220px!important;max-width:calc(100vw - 46px)}
	@media only screen and (max-width:782px){#adminmenu li.esm-submenu-open>.wp-submenu,#adminmenu li.opensub>.wp-submenu,.auto-fold #adminmenu li.esm-submenu-open>.wp-submenu,.folded #adminmenu li.esm-submenu-open>.wp-submenu{left:100%!important;width:min(230px,calc(100vw - 200px))!important;min-width:150px;max-width:calc(100vw - 200px);max-height:calc(100vh - 46px)}#adminmenu li.esm-submenu-open>.wp-submenu li a,#adminmenu li.opensub>.wp-submenu li a{padding:10px 14px!important;font-size:14px}}
	';
	echo '<style id="shopeyai-admin-colors">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static palette CSS.
	// Group headings are labels, never links. Clicking a menu
	// item with a submenu opens a clear right-side flyout first;
	// clicking again (or any submenu link) navigates normally.
	echo '<script>document.addEventListener("DOMContentLoaded",function(){'
		. 'document.querySelectorAll("#adminmenu li.esm-menu-group>a").forEach(function(a){a.setAttribute("href","#");a.setAttribute("tabindex","-1");a.setAttribute("aria-hidden","true");});'
		// View site opens the storefront in a new window/tab,
		// keeping wp-admin open. Point straight home so the
		// link-only redirect page is never loaded.
		. 'document.querySelectorAll("#adminmenu a[href*=\"page=esm-view-site\"],#wp-admin-bar-view-site a").forEach(function(a){a.setAttribute("href",' . wp_json_encode( home_url( '/' ) ) . ');a.setAttribute("target","_blank");a.setAttribute("rel","noopener noreferrer");});'
		. 'var items=document.querySelectorAll("#adminmenu li.wp-has-submenu");'
		. 'items.forEach(function(li){'
		. 'var link=li.querySelector(":scope>a.menu-top");var sub=li.querySelector(":scope>.wp-submenu");'
		. 'if(!link||!sub||!sub.querySelector("a")){return;}'
		. 'link.setAttribute("aria-haspopup","true");'
		. 'link.addEventListener("click",function(e){'
		. 'if(li.classList.contains("esm-submenu-open")){return;}'
		. 'e.preventDefault();e.stopPropagation();'
		. 'items.forEach(function(other){if(other!==li){other.classList.remove("esm-submenu-open","opensub");var o=other.querySelector(":scope>a.menu-top");if(o){o.setAttribute("aria-expanded","false");}}});'
		. 'li.classList.add("esm-submenu-open");link.setAttribute("aria-expanded","true");var r=li.getBoundingClientRect();var h=sub.offsetHeight;var maxTop=Math.max(46,window.innerHeight-h-8);sub.style.top=Math.min(0,maxTop-r.top)+"px";'
		. '});});'
		. 'document.addEventListener("click",function(e){if(!e.target.closest("#adminmenu")){items.forEach(function(li){li.classList.remove("esm-submenu-open");var a=li.querySelector(":scope>a.menu-top");if(a){a.setAttribute("aria-expanded","false");}});}});'
		. '});</script>' . "\n";
}
add_action( 'admin_head', 'shopeyai_admin_color_css', PHP_INT_MAX );

/**
 * Remove the top Help (?) icon/tab from wp-admin: no
 * contextual help tabs are registered, and the link wrap
 * is hidden in the admin CSS above as a belt-and-braces
 * guard for screens that add help late. Screen Options
 * is untouched. Help & Support menu stays.
 */
function shopeyai_remove_admin_help_icon( $screen ) {
	if ( $screen && method_exists( $screen, 'remove_help_tabs' ) ) {
		$screen->remove_help_tabs();
	}
}
add_action( 'current_screen', 'shopeyai_remove_admin_help_icon', PHP_INT_MAX );
add_filter( 'contextual_help', '__return_empty_string', PHP_INT_MAX );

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
