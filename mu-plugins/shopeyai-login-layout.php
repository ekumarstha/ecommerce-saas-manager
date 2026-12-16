<?php
/**
 * Plugin Name: Shopeyai Login Layout
 * Description: Login page left information / right form split layout for the main site and every store. Install in wp-content/mu-plugins/ so it always loads and WordPress/plugin/theme updates can never override it.
 * Version: 1.0.1
 * Author: Shopeyai
 *
 * Deploy: copy this single file to wp-content/mu-plugins/
 * (create the folder if missing). No activation needed —
 * must-use plugins load automatically on every site.
 * Remove the file to revert instantly.
 *
 * Update-proof by design: no core/plugin/theme file is
 * touched. The split is built only from public login
 * hooks (login_enqueue_scripts, login_footer) plus a
 * small script that wraps the standard #login box, so
 * the real WordPress form, Google button, security
 * popup and every login action (login, register,
 * lost/reset password) keep working unchanged. If the
 * script does not run, the normal centered login shows.
 *
 * Content wrapper: the whole split sits inside the
 * normal 1180px content wrapper with margin around it
 * (never edge-to-edge / touching the screen edges),
 * as one rounded card. Mobile keeps side margin too.
 *
 * Left panel: site logo in a white chip, site name,
 * welcome text, benefits and contact details (store
 * phone/email options on stores; Shopeyai contact on
 * the main site). Right side: the login form card.
 * Mobile: compact info banner on top, form below.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logo URL for the info panel: store logo, then custom
 * logo, then site icon, then the Shopeyai platform logo.
 * Same chain as the login logo CSS, so both match.
 */
function shopeyai_login_layout_logo_url() {
	$logo_id = (int) get_option( 'myecommercey_site_logo', 0 );
	if ( ! $logo_id ) {
		$logo_id = (int) get_theme_mod( 'custom_logo', 0 );
	}
	if ( ! $logo_id ) {
		$logo_id = (int) get_option( 'site_icon', 0 );
	}
	if ( $logo_id ) {
		$src = wp_get_attachment_image_src( $logo_id, 'full' );
		if ( is_array( $src ) && ! empty( $src[0] ) ) {
			return (string) $src[0];
		}
	}
	$platform = WP_CONTENT_DIR . '/plugins/ecommerce-saas-manager/assets/images/logo.png';
	if ( file_exists( $platform ) ) {
		return content_url( 'plugins/ecommerce-saas-manager/assets/images/logo.png' );
	}
	return '';
}

/**
 * Info-panel content for the current site/action.
 *
 * @return array{heading:string,sub:string,benefits:string[],phone:string,email:string,footer:string}
 */
function shopeyai_login_layout_info() {
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$is_main = ! is_multisite() || is_main_site();
	$name    = get_bloginfo( 'name' );

	if ( 'register' === $action ) {
		$heading = __( 'Create your account', 'shopeyai-login-layout' );
	} elseif ( in_array( $action, array( 'lostpassword', 'retrievepassword', 'resetpass', 'rp' ), true ) ) {
		$heading = __( 'Reset your password', 'shopeyai-login-layout' );
	} else {
		$heading = __( 'Welcome back', 'shopeyai-login-layout' );
	}

	if ( $is_main ) {
		return array(
			'heading'  => $heading,
			'sub'      => __( 'Sign in to manage your online store — design, products, orders and all.', 'shopeyai-login-layout' ),
			'benefits' => array(
				__( 'Ready-made design for your business category', 'shopeyai-login-layout' ),
				__( '6 months free trial — no permanent free plan', 'shopeyai-login-layout' ),
				__( 'No coding, no plugins to install, no hosting to manage', 'shopeyai-login-layout' ),
				__( 'Edit everything yourself with the visual builder', 'shopeyai-login-layout' ),
			),
			'phone'    => '(626) 679-1860',
			'email'    => 'info@shopeyai.com',
			'footer'   => __( 'Shopeyai.com — operated by eSoftTech Inc', 'shopeyai-login-layout' ),
		);
	}

	$phone = (string) get_option( 'saas_business_phone', '' );
	$email = (string) get_option( 'saas_business_email', '' );
	if ( '' === $email ) {
		$email = (string) get_option( 'admin_email', '' );
	}

	return array(
		'heading'  => $heading,
		'sub'      => sprintf(
			/* translators: %s: store name. */
			__( 'Sign in to %s to manage your shop and your orders.', 'shopeyai-login-layout' ),
			$name
		),
		'benefits' => array(
			__( 'Manage orders, products and customers', 'shopeyai-login-layout' ),
			__( 'Update prices, stock and photos anytime', 'shopeyai-login-layout' ),
			__( 'Secure checkout for your customers', 'shopeyai-login-layout' ),
			__( 'Powered by Shopeyai.com — Your eCommerce Website Builder with AI', 'shopeyai-login-layout' ),
		),
		'phone'    => $phone,
		'email'    => $email,
		'footer'   => $name,
	);
}

/**
 * Split-layout CSS. Scoped to body.shopeyai-login-split,
 * which the footer script adds only after it has wrapped
 * #login — so no-JS keeps the normal centered login.
 * Selectors are deliberately stronger than the admin-menu
 * mu-plugin login colours (white nav links on navy),
 * because the form side here sits on a light background.
 */
function shopeyai_login_layout_css() {
	$css = '
body.login.shopeyai-login-split{background:#eef2f7!important;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:36px 20px;box-sizing:border-box}
.shopeyai-login-wrap{display:flex;width:min(1180px,100%);margin:0 auto;background:#f8fafc;border:1px solid #dbe4f0;border-radius:20px;overflow:hidden;box-shadow:0 24px 60px rgba(9,40,93,.14);box-sizing:border-box}
.shopeyai-login-info{flex:0 0 44%;max-width:640px;background:linear-gradient(160deg,#09285d 0%,#0866f5 130%);color:#fff;display:flex;flex-direction:column;justify-content:center;padding:48px 52px;box-sizing:border-box}
.shopeyai-login-info .sll-logo{display:inline-block;background:#fff;border-radius:14px;padding:12px 18px;align-self:flex-start;max-width:100%;box-sizing:border-box}
.shopeyai-login-info .sll-logo img{display:block;max-width:280px;max-height:84px;width:auto;height:auto;object-fit:contain}
.shopeyai-login-info .sll-site{margin:26px 0 0;font-size:13px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#bcd6ff}
.shopeyai-login-info h2{margin:8px 0 0;font-size:36px;line-height:1.15;font-weight:800;color:#fff}
.shopeyai-login-info .sll-sub{margin:14px 0 0;font-size:16px;line-height:1.6;color:#dbe9ff}
.shopeyai-login-info ul{margin:26px 0 0;padding:0;list-style:none}
.shopeyai-login-info li{position:relative;margin:0 0 12px;padding-left:32px;font-size:15px;line-height:1.5;color:#fff}
.shopeyai-login-info li::before{content:"✓";position:absolute;left:0;top:0;width:20px;height:20px;border-radius:50%;background:#16a34a;color:#fff;font-size:12px;font-weight:700;line-height:20px;text-align:center}
.shopeyai-login-info .sll-contact{margin-top:30px;padding-top:22px;border-top:1px solid rgba(255,255,255,.25);font-size:15px;line-height:1.9;color:#dbe9ff}
.shopeyai-login-info .sll-contact a{color:#fff;text-decoration:none;font-weight:600}
.shopeyai-login-info .sll-contact a:hover{text-decoration:underline}
.shopeyai-login-info .sll-footer{margin-top:18px;font-size:13px;color:#bcd6ff}
.shopeyai-login-form-side{flex:1 1 auto;display:flex;align-items:center;justify-content:center;padding:40px 28px;box-sizing:border-box}
body.login.shopeyai-login-split #login{width:min(430px,100%);padding:0;margin:0}
body.login.shopeyai-login-split #login h1{display:none}
body.login.shopeyai-login-split .login form,body.login.shopeyai-login-split form#loginform,body.login.shopeyai-login-split form#registerform,body.login.shopeyai-login-split form#lostpasswordform,body.login.shopeyai-login-split form#resetpassform{background:#fff;border:1px solid #dbe4f0;border-top:4px solid #ef233c;border-radius:16px;box-shadow:0 18px 45px rgba(9,40,93,.12);padding:30px 30px 26px;margin-top:0}
body.login.shopeyai-login-split #login_error,body.login.shopeyai-login-split .message,body.login.shopeyai-login-split .success{border-radius:10px;box-shadow:0 10px 30px rgba(9,40,93,.08)}
body.login.shopeyai-login-split #nav,body.login.shopeyai-login-split #backtoblog{text-align:center}
body.login.shopeyai-login-split #nav a,body.login.shopeyai-login-split #backtoblog a,body.login.shopeyai-login-split .privacy-policy-page-link a{color:#09285d!important;text-shadow:none!important;font-weight:600}
body.login.shopeyai-login-split #nav a:hover,body.login.shopeyai-login-split #backtoblog a:hover{color:#0866f5!important}
body.login.shopeyai-login-split .language-switcher{position:fixed;right:18px;bottom:14px;z-index:5}
@media (max-width:900px){
body.login.shopeyai-login-split{padding:20px 14px;align-items:flex-start}
.shopeyai-login-wrap{flex-direction:column;min-height:0;border-radius:16px}
.shopeyai-login-info{flex:0 0 auto;max-width:none;padding:26px 22px 22px}
.shopeyai-login-info .sll-logo img{max-width:200px;max-height:60px}
.shopeyai-login-info .sll-site{margin-top:16px}
.shopeyai-login-info h2{font-size:26px}
.shopeyai-login-info .sll-sub{font-size:15px}
.shopeyai-login-info ul,.shopeyai-login-info .sll-contact,.shopeyai-login-info .sll-footer{display:none}
.shopeyai-login-form-side{padding:26px 16px 34px;align-items:flex-start}
}
';
	echo '<style id="shopeyai-login-layout">' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
}
add_action( 'login_enqueue_scripts', 'shopeyai_login_layout_css', PHP_INT_MAX );

/**
 * Info panel markup + wrap script. Printed in the login
 * footer (inside #login); the script moves the panel out
 * and wraps #login into the right-hand form side.
 */
function shopeyai_login_layout_footer() {
	$info = shopeyai_login_layout_info();
	$logo = shopeyai_login_layout_logo_url();
	$name = get_bloginfo( 'name' );

	echo '<aside class="shopeyai-login-info" id="shopeyai-login-info" hidden>';
	if ( '' !== $logo ) {
		echo '<span class="sll-logo"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '"></span>';
	}
	echo '<p class="sll-site">' . esc_html( $name ) . '</p>';
	echo '<h2>' . esc_html( $info['heading'] ) . '</h2>';
	echo '<p class="sll-sub">' . esc_html( $info['sub'] ) . '</p>';
	echo '<ul>';
	foreach ( $info['benefits'] as $benefit ) {
		echo '<li>' . esc_html( $benefit ) . '</li>';
	}
	echo '</ul>';
	if ( '' !== $info['phone'] || '' !== $info['email'] ) {
		echo '<div class="sll-contact">';
		if ( '' !== $info['phone'] ) {
			echo '<div><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $info['phone'] ) ) . '">' . esc_html( $info['phone'] ) . '</a></div>';
		}
		if ( '' !== $info['email'] ) {
			echo '<div><a href="mailto:' . esc_attr( $info['email'] ) . '">' . esc_html( $info['email'] ) . '</a></div>';
		}
		echo '</div>';
	}
	echo '<p class="sll-footer">' . esc_html( $info['footer'] ) . '</p>';
	echo '</aside>' . "\n";

	echo '<script>(function(){'
		. 'var login=document.getElementById("login");var info=document.getElementById("shopeyai-login-info");'
		. 'if(!login||!info||!login.parentNode){return;}'
		. 'var wrap=document.createElement("div");wrap.className="shopeyai-login-wrap";'
		. 'var side=document.createElement("div");side.className="shopeyai-login-form-side";'
		. 'login.parentNode.insertBefore(wrap,login);'
		. 'info.hidden=false;wrap.appendChild(info);wrap.appendChild(side);side.appendChild(login);'
		. 'document.body.classList.add("shopeyai-login-split");'
		. '})();</script>' . "\n";
}
add_action( 'login_footer', 'shopeyai_login_layout_footer' );
