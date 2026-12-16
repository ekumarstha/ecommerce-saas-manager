<?php
/**
 * Plugin Name: Shopeyai Login Layout
 * Description: Shopeyai wp-admin login at /manage/ (direct wp-login.php and logged-out wp-admin redirect to the home page) with left information / right form split layout for the main site and every store. Install in wp-content/mu-plugins/ so it always loads and WordPress/plugin/theme updates can never override it.
 * Version: 1.3.4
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
 * Apps-style split card inside the content wrapper:
 * left blue information panel and right white form
 * side, both full height of the card, with generous
 * inner padding so no text touches any edge. The
 * card is centered horizontally and vertically with
 * clear space above and below it, so it never touches
 * the top or bottom of the screen (never edge-to-edge),
 * no box border. Mobile stacks with the same clear
 * top/bottom space and side margin too.
 *
 * Left panel: site logo in a white chip, site name,
 * welcome text, benefits and contact details (store
 * phone/email options on stores; Shopeyai contact on
 * the main site). Right side: the login form card.
 * Mobile: compact info banner on top, form below.
 *
 * Login URL (hacking-safe): the wp-admin login lives
 * at /manage/ on the main site and every store
 * (e.g. https://shopeyai.com/manage/ and
 * https://arriba.shopeyai.com/manage/). Every login,
 * register, lost-password, logout, password-reset and
 * form-action URL WordPress generates is rewritten to
 * /manage/, and /manage/ serves the real WordPress
 * login (same form, Google button, security popup and
 * actions). Direct wp-login.php requests — GET or
 * POST, any action — redirect to the home page before
 * any authentication runs, and so does wp-admin when
 * logged out, so bot scans/brute-force against the
 * well-known paths land on the home page, never on a
 * login form. Logged-in wp-admin works as normal, and
 * admin-ajax/admin-post/asset-loader endpoints are
 * never redirected. Removing this file instantly
 * restores wp-login.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Login URL slug: wp-admin login is /manage/ on the
 * main site and every store subdomain.
 */
function shopeyai_login_url_slug() {
	$slug = apply_filters( 'shopeyai_login_url_slug', 'manage' );
	$slug = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $slug ) : strtolower( preg_replace( '/[^a-z0-9_-]/', '', (string) $slug ) );
	return '' !== $slug ? $slug : 'manage';
}

/**
 * Normalized request path (no query string), decoded
 * and without a trailing slash. '' for the home page.
 *
 * @param string $uri Request URI or path.
 */
function shopeyai_login_request_path( $uri ) {
	$path = parse_url( (string) $uri, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- path only.
	if ( ! is_string( $path ) ) {
		$path = '';
	}
	return trim( rawurldecode( $path ), '/' );
}

/**
 * Whether a request path is this site's /manage/ login.
 * $home_path is the site home path ('/' on the main
 * site and store subdomains; '/subdir/' if a site is
 * ever installed in a subdirectory).
 *
 * @param string $uri       Request URI or path.
 * @param string $home_path Site home path.
 */
function shopeyai_login_is_manage_request( $uri, $home_path = '/' ) {
	$path = shopeyai_login_request_path( $uri );
	$home = trim( (string) $home_path, '/' );
	if ( '' !== $home ) {
		if ( $path === $home ) {
			return false;
		}
		if ( 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
	}
	return shopeyai_login_url_slug() === $path;
}

/**
 * Whether a request path hits wp-login.php directly
 * (any site path prefix, optional trailing slash or
 * path-info). These redirect to the home page — never
 * to /manage/, so scanners learn nothing.
 *
 * @param string $uri Request URI or path.
 */
function shopeyai_login_is_old_login_request( $uri ) {
	$path = shopeyai_login_request_path( $uri );
	return 'wp-login.php' === $path || '/wp-login.php' === substr( '/' . $path, -13 ) || false !== strpos( '/' . $path . '/', '/wp-login.php/' );
}

/**
 * Request path relative to the site home path
 * ('' for the home page itself).
 *
 * @param string $uri       Request URI or path.
 * @param string $home_path Site home path.
 */
function shopeyai_login_relative_path( $uri, $home_path = '/' ) {
	$path = shopeyai_login_request_path( $uri );
	$home = trim( (string) $home_path, '/' );
	if ( '' !== $home && ( $path === $home || 0 === strpos( $path, $home . '/' ) ) ) {
		$path = trim( substr( $path, strlen( $home ) ), '/' );
	}
	return $path;
}

/**
 * Whether a request path is a wp-admin screen.
 * Machine endpoints under wp-admin are excluded so
 * they keep working logged out: admin-ajax.php and
 * admin-post.php (forms, checkout, callbacks) and the
 * load-scripts/load-styles asset loaders the login
 * page itself uses.
 *
 * @param string $uri       Request URI or path.
 * @param string $home_path Site home path.
 */
function shopeyai_login_is_wp_admin_request( $uri, $home_path = '/' ) {
	$path = shopeyai_login_relative_path( $uri, $home_path );
	if ( 'wp-admin' !== $path && 0 !== strpos( $path, 'wp-admin/' ) ) {
		return false;
	}
	$rest  = trim( substr( $path, strlen( 'wp-admin' ) ), '/' );
	$first = '' === $rest ? '' : explode( '/', $rest )[0];
	return ! in_array( $first, array( 'admin-ajax.php', 'admin-post.php', 'load-scripts.php', 'load-styles.php' ), true );
}

/**
 * Whether this request redirects to the home page:
 * direct wp-login.php always (any action, logged in
 * or out — generated login URLs point at /manage/),
 * and wp-admin screens only when logged out, so a
 * signed-in owner/admin keeps full wp-admin access.
 *
 * @param string $uri          Request URI or path.
 * @param string $home_path    Site home path.
 * @param bool   $is_logged_in Whether a user is signed in.
 */
function shopeyai_login_should_redirect_home( $uri, $home_path = '/', $is_logged_in = false ) {
	if ( shopeyai_login_is_old_login_request( $uri ) ) {
		return true;
	}
	return ! $is_logged_in && shopeyai_login_is_wp_admin_request( $uri, $home_path );
}

/**
 * Rewrite any generated wp-login.php URL to /manage/,
 * preserving scheme, host, query (action, redirect_to,
 * logout nonce, password-reset key, …) and fragment.
 * Non-login URLs pass through untouched, so applying
 * this twice is harmless.
 *
 * @param string $url Generated URL.
 */
function shopeyai_login_rewrite_url( $url ) {
	$url = (string) $url;
	if ( false === strpos( $url, 'wp-login.php' ) ) {
		return $url;
	}
	$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- URL parts only.
	if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
		return $url;
	}
	$path = preg_replace( '#/wp-login\.php/?$#', '/' . shopeyai_login_url_slug() . '/', $parts['path'] );
	if ( 'wp-login.php' === trim( $parts['path'], '/' ) ) {
		// Root login: keep the slash after the domain
		// (https://shopeyai.com/manage/, never
		// https://shopeyai.commanage/). Only a bare
		// relative 'wp-login.php' stays relative.
		$path = ( 0 === strpos( $parts['path'], '/' ) || ! empty( $parts['host'] ) )
			? '/' . shopeyai_login_url_slug() . '/'
			: shopeyai_login_url_slug() . '/';
	}
	if ( ! empty( $parts['host'] ) && '' !== $path && 0 !== strpos( $path, '/' ) ) {
		$path = '/' . $path;
	}
	if ( $path === $parts['path'] ) {
		return $url;
	}
	$out = '';
	if ( ! empty( $parts['scheme'] ) ) {
		$out .= $parts['scheme'] . '://';
	} elseif ( ! empty( $parts['host'] ) ) {
		$out .= '//';
	}
	if ( ! empty( $parts['user'] ) ) {
		$out .= $parts['user'];
		if ( ! empty( $parts['pass'] ) ) {
			$out .= ':' . $parts['pass'];
		}
		$out .= '@';
	}
	if ( ! empty( $parts['host'] ) ) {
		$out .= $parts['host'];
	}
	if ( ! empty( $parts['port'] ) ) {
		$out .= ':' . $parts['port'];
	}
	$out .= $path;
	if ( ! empty( $parts['query'] ) ) {
		$out .= '?' . $parts['query'];
	}
	if ( ! empty( $parts['fragment'] ) ) {
		$out .= '#' . $parts['fragment'];
	}
	return $out;
}

/**
 * URL filter: every WordPress-generated login URL
 * (login/register/lost-password/logout, form actions,
 * password-reset email links, invite links, admin
 * auth redirects) points at /manage/ instead.
 *
 * @param string $url Generated URL.
 */
function shopeyai_login_filter_url( $url ) {
	return shopeyai_login_rewrite_url( $url );
}
add_filter( 'login_url', 'shopeyai_login_filter_url', PHP_INT_MAX );
add_filter( 'register_url', 'shopeyai_login_filter_url', PHP_INT_MAX );
add_filter( 'lostpassword_url', 'shopeyai_login_filter_url', PHP_INT_MAX );
add_filter( 'logout_url', 'shopeyai_login_filter_url', PHP_INT_MAX );
add_filter( 'site_url', 'shopeyai_login_filter_url', PHP_INT_MAX );
add_filter( 'network_site_url', 'shopeyai_login_filter_url', PHP_INT_MAX );
add_filter( 'home_url', 'shopeyai_login_filter_url', PHP_INT_MAX );
add_filter( 'network_home_url', 'shopeyai_login_filter_url', PHP_INT_MAX );

/*
 * Tell WordPress/plugins this request IS the login page
 * as early as possible (mu-plugins load before regular
 * plugins), so pagenow checks for wp-login.php keep
 * working on /manage/ — Google button, register
 * security popup and third-party login hooks included.
 */
if ( isset( $_SERVER['REQUEST_URI'] ) && shopeyai_login_is_manage_request( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path compared only.
	$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- login-page detection on /manage/.
}

/**
 * Serve /manage/ as the real WordPress login and send
 * direct wp-login.php (always) and logged-out wp-admin
 * to the home page, on wp_loaded: every plugin and
 * the theme have registered their login hooks by then,
 * but no template/query or authentication has run yet,
 * so the redirect lands before any credential check.
 */
function shopeyai_login_url_router() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	$uri       = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path compared only.
	$home_path = (string) parse_url( home_url( '/' ), PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- path only.

	if ( shopeyai_login_should_redirect_home( $uri, $home_path, is_user_logged_in() ) ) {
		nocache_headers();
		wp_safe_redirect( home_url( '/' ), 302 );
		exit;
	}

	if ( ! shopeyai_login_is_manage_request( $uri, $home_path ) ) {
		return;
	}

	// wp-login.php expects its top-level variables in
	// global scope (login_header() reads them globally);
	// declaring them here makes the include below assign
	// the globals, exactly as a direct wp-login.php hit.
	global $action, $errors, $error, $message, $user_login, $user_email,
		$redirect_to, $requested_redirect_to, $interim_login, $login,
		$key, $user, $user_data, $user_id, $result, $secure_cookie,
		$reauth, $rememberme, $credentials, $http_post, $is_iphone,
		$shake_error_codes, $login_title, $login_message, $login_error,
		$checkemail, $loggedout, $registration_errors, $rp_key, $rp_login;

	$GLOBALS['pagenow']    = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- login-page detection on /manage/.
	$_SERVER['PHP_SELF']   = rtrim( $home_path, '/' ) . '/' . shopeyai_login_url_slug() . '/';
	status_header( 200 );
	require ABSPATH . 'wp-login.php';
	exit;
}
add_action( 'wp_loaded', 'shopeyai_login_url_router', 0 );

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
 * Split-layout CSS (apps-style). Scoped to
 * body.shopeyai-login-split, which the footer script
 * adds only after it has wrapped #login — so no-JS
 * keeps the normal centered login. Left blue info /
 * right white form, both full card height, padded
 * inside so nothing touches an edge.
 */
function shopeyai_login_layout_css() {
	$css = '
html:has(body.login.shopeyai-login-split){height:auto}body.login.shopeyai-login-split{--sll-page-gap:clamp(40px,8vh,80px);background:#eef2f7!important;display:flex;min-height:100vh;min-height:100dvh;height:auto;margin:0;padding:var(--sll-page-gap) 24px!important;box-sizing:border-box}
.shopeyai-login-wrap{display:flex;align-items:stretch;width:min(1080px,100%);min-height:min(560px,calc(100dvh - (var(--sll-page-gap) * 2)));margin:auto!important;background:#fff;border:0;border-radius:24px;overflow:hidden;box-shadow:0 24px 60px rgba(9,40,93,.18);box-sizing:border-box}
.shopeyai-login-wrap .shopeyai-login-info{flex:0 0 46%;min-width:0;align-self:stretch;background:linear-gradient(160deg,#09285d 0%,#0866f5 135%);color:#fff;display:flex;flex-direction:column;padding:40px 44px!important;box-sizing:border-box}
.shopeyai-login-info .sll-logo{display:inline-block;background:#fff;border-radius:14px;padding:12px 18px;align-self:flex-start;max-width:100%;box-sizing:border-box}
.shopeyai-login-info .sll-logo img{display:block;max-width:230px;max-height:60px;width:auto;height:auto;object-fit:contain}
.shopeyai-login-info .sll-site{margin:22px 0 0;font-size:13px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#bcd6ff}
.shopeyai-login-info h2{margin:6px 0 0;font-size:32px;line-height:1.15;font-weight:800;color:#fff}
.shopeyai-login-info .sll-sub{margin:10px 0 0;font-size:16px;line-height:1.6;color:#dbe9ff;max-width:38ch}
.shopeyai-login-info ul{margin:20px 0 0;padding:0;list-style:none}
.shopeyai-login-info li{position:relative;margin:0 0 10px;padding-left:32px;font-size:15px;line-height:1.5;color:#fff}
.shopeyai-login-info li::before{content:"✓";position:absolute;left:0;top:0;width:20px;height:20px;border-radius:50%;background:#16a34a;color:#fff;font-size:12px;font-weight:700;line-height:20px;text-align:center}
.shopeyai-login-info .sll-contact{margin-top:auto;padding-top:18px;border-top:1px solid rgba(255,255,255,.25);font-size:15px;line-height:1.7;color:#dbe9ff}
.shopeyai-login-info .sll-contact a{color:#fff;text-decoration:none;font-weight:600}
.shopeyai-login-info .sll-contact a:hover{text-decoration:underline}
.shopeyai-login-info .sll-footer{margin:10px 0 0;font-size:13px;line-height:1.5;color:#bcd6ff}
.shopeyai-login-wrap .shopeyai-login-form-side{flex:1 1 auto;min-width:0;align-self:stretch;background:#fff;display:flex;align-items:center;justify-content:center;padding:40px 44px!important;box-sizing:border-box}
body.login.shopeyai-login-split #login{width:min(400px,100%);padding:0;margin:0}
body.login.shopeyai-login-split #login h1{display:none}
body.login.shopeyai-login-split .login form,body.login.shopeyai-login-split form#loginform,body.login.shopeyai-login-split form#registerform,body.login.shopeyai-login-split form#lostpasswordform,body.login.shopeyai-login-split form#resetpassform{background:#fff;border:0;box-shadow:none;padding:0;margin-top:0}
body.login.shopeyai-login-split .login form label{font-size:14px;font-weight:600;color:#102344}
body.login.shopeyai-login-split .login input[type=text],body.login.shopeyai-login-split .login input[type=password],body.login.shopeyai-login-split .login input[type=email]{min-height:48px;border:1px solid #cfd9e6;border-radius:10px;padding:10px 14px;font-size:16px;box-sizing:border-box}
body.login.shopeyai-login-split .login input[type=text]:focus,body.login.shopeyai-login-split .login input[type=password]:focus,body.login.shopeyai-login-split .login input[type=email]:focus{border-color:#0866f5;box-shadow:0 0 0 3px rgba(8,102,245,.15);outline:0}
body.login.shopeyai-login-split .wp-core-ui .button-primary{background:#16a34a;border-color:#15803d;border-radius:10px;padding:8px 28px;font-size:15px;font-weight:700;box-shadow:none}
body.login.shopeyai-login-split .wp-core-ui .button-primary:hover{background:#15803d;border-color:#166534}
body.login.shopeyai-login-split #login_error,body.login.shopeyai-login-split .message,body.login.shopeyai-login-split .success{border-radius:10px;box-shadow:none}
body.login.shopeyai-login-split #nav,body.login.shopeyai-login-split #backtoblog{text-align:center;margin-top:18px}
body.login.shopeyai-login-split #nav a,body.login.shopeyai-login-split #backtoblog a,body.login.shopeyai-login-split .privacy-policy-page-link a{color:#0866f5!important;text-shadow:none!important;font-weight:600}
body.login.shopeyai-login-split #nav a:hover,body.login.shopeyai-login-split #backtoblog a:hover,body.login.shopeyai-login-split .privacy-policy-page-link a:hover{color:#09285d!important}
body.login.shopeyai-login-split .privacy-policy-page-link{text-align:center}
body.login.shopeyai-login-split .language-switcher{position:fixed;right:18px;bottom:14px;z-index:5}
@media (max-width:900px){
body.login.shopeyai-login-split{--sll-page-gap:28px;padding:var(--sll-page-gap) 14px!important}
.shopeyai-login-wrap{flex-direction:column;min-height:0;border-radius:18px}
.shopeyai-login-wrap .shopeyai-login-info{flex:0 0 auto;padding:30px 26px 26px!important}
.shopeyai-login-info .sll-logo img{max-width:200px;max-height:60px}
.shopeyai-login-info .sll-site{margin-top:18px}
.shopeyai-login-info h2{font-size:26px}
.shopeyai-login-info .sll-sub{font-size:15px}
.shopeyai-login-info ul,.shopeyai-login-info .sll-contact,.shopeyai-login-info .sll-footer{display:none}
.shopeyai-login-wrap .shopeyai-login-form-side{padding:32px 24px 38px!important;align-items:flex-start}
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
