<?php
/**
 * Development environment guard (v1.20.159, user directive
 * 2026-12-15): dev.shopeyai.com is a full copy of the live
 * code connected to the git `dev` branch. Test everything on
 * dev first, then put the same code live (merge dev -> main).
 *
 * The dev copy must never be public and never be indexed:
 * - Logged-out visitors get a private login page, no content.
 * - robots.txt disallows everything, every response carries
 *   X-Robots-Tag: noindex, blog_public reads as 0, sitemaps off.
 * - A copied database must not act on the real world: outgoing
 *   mail is held (unless SHOPEYAI_DEV_ALLOW_MAIL), Stripe and
 *   QuickBooks are forced to test/sandbox with live keys removed,
 *   and Cloud R2 only accepts a separate dev-test bucket saved
 *   on dev (copied live bucket credentials are removed) so dev
 *   cannot charge cards, write a live QuickBooks company, or
 *   overwrite live CDN images (v1.20.160).
 *
 * Detection (any one is enough): SHOPEYAI_ENV constant set to
 * dev/development/staging/test, WP_ENVIRONMENT_TYPE set to
 * development/staging/local, or host dev.shopeyai.com /
 * *.dev.shopeyai.com. Live hosts are never affected.
 *
 * @package EcommerceSaasManager\Core
 */

namespace EcommerceSaasManager\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dev-environment detection + privacy/safety guard.
 */
class DevEnvironment {

	/**
	 * Whether this install is the dev copy.
	 *
	 * @return bool
	 */
	public static function is_dev() {
		if ( defined( 'SHOPEYAI_ENV' ) ) {
			$env = strtolower( (string) SHOPEYAI_ENV );
			if ( in_array( $env, array( 'dev', 'development', 'staging', 'test' ), true ) ) {
				return true;
			}
			if ( in_array( $env, array( 'live', 'production', 'prod' ), true ) ) {
				return false;
			}
		}
		if ( defined( 'WP_ENVIRONMENT_TYPE' ) ) {
			$env = strtolower( (string) WP_ENVIRONMENT_TYPE );
			if ( in_array( $env, array( 'development', 'staging', 'local' ), true ) ) {
				return true;
			}
		}
		$host = self::request_host();
		$is   = ( 'dev.shopeyai.com' === $host || '.dev.shopeyai.com' === substr( $host, -17 ) );
		return (bool) apply_filters( 'esm_is_dev_environment', $is, $host );
	}

	/**
	 * Sanitized request host (no port).
	 *
	 * @return string
	 */
	public static function request_host() {
		$host = isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : '';
		$host = strtolower( trim( $host ) );
		$host = preg_replace( '/:\d+$/', '', $host );
		return preg_replace( '/[^a-z0-9.\-]/', '', (string) $host );
	}

	/**
	 * Register hooks. Called at plugin load so the guard is in
	 * place before any content, REST route or mail can run.
	 */
	public static function register() {
		if ( ! self::is_dev() ) {
			return;
		}
		// Hide from search engines, every surface.
		add_filter( 'pre_option_blog_public', '__return_zero', PHP_INT_MAX );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), PHP_INT_MAX );
		add_filter( 'wp_robots', array( __CLASS__, 'wp_robots' ), PHP_INT_MAX );
		add_filter( 'wp_sitemaps_enabled', '__return_false', PHP_INT_MAX );
		add_action( 'send_headers', array( __CLASS__, 'send_noindex_header' ), 0 );
		add_action( 'admin_init', array( __CLASS__, 'send_noindex_header' ), 0 );
		add_action( 'login_init', array( __CLASS__, 'send_noindex_header' ), 0 );
		// Private: logged-out visitors see no dev content.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_block_public' ), 0 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'maybe_block_rest' ), 0, 3 );
		// Copied DB must not act on the real world.
		add_filter( 'pre_wp_mail', array( __CLASS__, 'maybe_hold_mail' ), 0, 2 );
		// Test keys only (v1.20.160): live Stripe / QuickBooks
		// credentials copied from live are blanked on read and
		// stripped on save, so they are removed from the dev DB
		// the next time each settings form is saved.
		add_filter( 'site_option_mqbs_platform_settings', array( __CLASS__, 'sanitize_quickbooks_platform' ), PHP_INT_MAX );
		add_filter( 'pre_update_site_option_mqbs_platform_settings', array( __CLASS__, 'sanitize_quickbooks_platform' ), PHP_INT_MAX );
		add_filter( 'option_mqbs_platform_settings', array( __CLASS__, 'sanitize_quickbooks_platform' ), PHP_INT_MAX );
		add_filter( 'pre_update_option_mqbs_platform_settings', array( __CLASS__, 'sanitize_quickbooks_platform' ), PHP_INT_MAX );
		add_filter( 'option_mqbs_settings', array( __CLASS__, 'sanitize_quickbooks_store' ), PHP_INT_MAX );
		add_filter( 'pre_update_option_mqbs_settings', array( __CLASS__, 'sanitize_quickbooks_store' ), PHP_INT_MAX );
		add_filter( 'option_woocommerce_stripe_settings', array( __CLASS__, 'sanitize_woo_stripe' ), PHP_INT_MAX );
		add_filter( 'pre_update_option_woocommerce_stripe_settings', array( __CLASS__, 'sanitize_woo_stripe' ), PHP_INT_MAX );
		add_filter( 'wp_mail', array( __CLASS__, 'prefix_dev_mail' ), 5 );
		// Make it obvious where you are.
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_badge' ), 5 );
	}

	/**
	 * robots.txt: disallow everything on dev.
	 *
	 * @param string $output Robots output.
	 * @return string
	 */
	public static function robots_txt( $output ) {
		return "User-agent: *\nDisallow: /\n";
	}

	/**
	 * Meta robots: noindex, nofollow on dev.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function wp_robots( $robots ) {
		$robots = is_array( $robots ) ? $robots : array();
		unset( $robots['index'], $robots['follow'] );
		$robots['noindex']  = true;
		$robots['nofollow'] = true;
		return $robots;
	}

	/**
	 * X-Robots-Tag header on every dev response.
	 */
	public static function send_noindex_header() {
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
		}
	}

	/**
	 * Whether the current request may see dev content:
	 * any logged-in user (testing), login/admin screens,
	 * robots.txt (so crawlers read the disallow), favicon.
	 *
	 * @return bool
	 */
	public static function request_allowed() {
		if ( is_user_logged_in() || is_admin() ) {
			return true;
		}
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
		$path = '/' . trim( (string) $path, '/' ) . '/';
		foreach ( array( '/robots.txt/', '/favicon.ico/', '/wp-login.php/', '/manage/', '/wp-admin/' ) as $allowed ) {
			if ( $allowed === $path || 0 === strpos( $path, $allowed ) ) {
				return true;
			}
		}
		// Login, password-reset and Google sign-in callbacks.
		if ( isset( $_GET['esm_google_callback'] ) || isset( $_GET['action'] ) && in_array( sanitize_key( wp_unslash( $_GET['action'] ) ), array( 'login', 'lostpassword', 'rp', 'resetpass', 'register' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		return false;
	}

	/**
	 * Front end: private page for logged-out visitors.
	 */
	public static function maybe_block_public() {
		if ( self::request_allowed() ) {
			return;
		}
		self::send_noindex_header();
		if ( ! headers_sent() ) {
			status_header( 401 );
			header( 'Content-Type: text/html; charset=UTF-8' );
			header( 'Cache-Control: no-store, private' );
		}
		$login = function_exists( 'wp_login_url' ) ? wp_login_url( home_url( '/' ) ) : home_url( '/manage/' );
		echo '<!DOCTYPE html><html><head><meta charset="utf-8">';
		echo '<meta name="robots" content="noindex, nofollow, noarchive">';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
		echo '<title>Private development site</title>';
		echo '<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#09285d;color:#102344;margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;box-sizing:border-box}.card{background:#fff;border-radius:16px;max-width:440px;width:100%;padding:36px 32px;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.35)}h1{font-size:24px;margin:0 0 10px}p{color:#475569;line-height:1.6;margin:0 0 24px}a{display:inline-block;background:#16a34a;color:#fff;font-weight:700;text-decoration:none;padding:13px 28px;border-radius:10px}.tag{display:inline-block;background:#fef3c7;color:#92400e;font-weight:700;font-size:12px;letter-spacing:.08em;padding:5px 12px;border-radius:999px;margin-bottom:16px}</style>';
		echo '</head><body><div class="card"><span class="tag">DEV</span>';
		echo '<h1>Private development site</h1>';
		echo '<p>This is the Shopeyai test copy. It is not public. Please log in to test.</p>';
		echo '<a href="' . esc_url( $login ) . '">Log in</a>';
		echo '</div></body></html>';
		exit;
	}

	/**
	 * REST: logged-out callers get nothing from dev.
	 *
	 * @param mixed $result  Dispatch result.
	 * @param mixed $server  REST server.
	 * @param mixed $request REST request.
	 * @return mixed
	 */
	public static function maybe_block_rest( $result, $server, $request ) {
		if ( null !== $result || is_user_logged_in() ) {
			return $result;
		}
		// Sole exemption: HMAC-signed custom-domain worker
		// routes only. Their permission callback verifies the
		// worker secret signature; all other REST stays private.
		if ( self::is_custom_domain_worker_route( $request ) ) {
			return $result;
		}
		self::send_noindex_header();
		return new \WP_Error(
			'esm_dev_private',
			__( 'Private development site.', 'ecommerce-saas-manager' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Whether this REST request targets only the signed
	 * custom-domain worker namespace (/saas/v1/custom-domain-worker/*).
	 *
	 * @param mixed $request REST request.
	 * @return bool
	 */
	public static function is_custom_domain_worker_route( $request ) {
		$route = '';
		if ( is_object( $request ) && method_exists( $request, 'get_route' ) ) {
			$route = (string) $request->get_route();
		}
		if ( '' === $route && isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$route = (string) wp_unslash( $_GET['rest_route'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
			$path  = (string) parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH );
			$pos   = strpos( $path, '/wp-json/' );
			$route = false !== $pos ? substr( $path, $pos + 8 ) : '';
		}
		$route = '/' . trim( rawurldecode( $route ), '/' );
		return 0 === strpos( $route, '/saas/v1/custom-domain-worker/' )
			&& false === strpos( $route, '..' );
	}

	/**
	 * Hold outgoing mail on dev so a copied database cannot
	 * email real customers. Opt in with SHOPEYAI_DEV_ALLOW_MAIL.
	 *
	 * @param mixed $short_circuit Pre wp_mail value.
	 * @param array $atts          Mail attributes.
	 * @return mixed True = handled (held), unchanged otherwise.
	 */
	public static function maybe_hold_mail( $short_circuit, $atts ) {
		if ( null !== $short_circuit ) {
			return $short_circuit;
		}
		if ( defined( 'SHOPEYAI_DEV_ALLOW_MAIL' ) && SHOPEYAI_DEV_ALLOW_MAIL ) {
			return $short_circuit;
		}
		error_log( '[Shopeyai DEV] Mail held (not sent): ' . ( isset( $atts['subject'] ) ? (string) $atts['subject'] : '' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return true;
	}

	/**
	 * Prefix mail that is allowed out of dev.
	 *
	 * @param array $args wp_mail args.
	 * @return array
	 */
	public static function prefix_dev_mail( $args ) {
		if ( is_array( $args ) && isset( $args['subject'] ) && 0 !== strpos( (string) $args['subject'], '[DEV] ' ) ) {
			$args['subject'] = '[DEV] ' . (string) $args['subject'];
		}
		return $args;
	}

	/**
	 * QuickBooks platform keys on dev: sandbox (Test) only.
	 * Production (Live) client id/secret + webhook verifier are
	 * removed; the legacy mirror follows the sandbox pair.
	 *
	 * @param mixed $value Stored option value.
	 * @return mixed Sanitized value.
	 */
	public static function sanitize_quickbooks_platform( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value['environment']                 = 'sandbox';
		$value['production_client_id']        = '';
		$value['production_client_secret']    = '';
		$value['production_webhook_verifier'] = '';
		$value['client_id']                   = isset( $value['sandbox_client_id'] ) ? $value['sandbox_client_id'] : '';
		$value['client_secret']               = isset( $value['sandbox_client_secret'] ) ? $value['sandbox_client_secret'] : '';
		return $value;
	}

	/**
	 * Per-store QuickBooks connection on dev: a copied live
	 * (production) company connection is disconnected — realm,
	 * tokens and legacy store keys removed — so dev can only
	 * connect a sandbox company with the sandbox platform keys.
	 * An existing sandbox connection is kept.
	 *
	 * @param mixed $value Stored option value.
	 * @return mixed Sanitized value.
	 */
	public static function sanitize_quickbooks_store( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( isset( $value['environment'] ) && 'production' === $value['environment'] ) {
			foreach ( array( 'realm_id', 'company_name', 'access_token', 'refresh_token', 'connection_method', 'connection_keys_source', 'client_id', 'client_secret' ) as $field ) {
				$value[ $field ] = '';
			}
			$value['token_expires_at']   = 0;
			$value['refresh_expires_at'] = 0;
			$value['connected_at']       = 0;
		}
		$value['environment'] = 'sandbox';
		return $value;
	}

	/**
	 * Store WooCommerce Stripe gateway on dev: test mode only.
	 * Live publishable/secret/webhook keys are removed, and a
	 * live key pasted into a test field is dropped too.
	 *
	 * @param mixed $value Stored option value.
	 * @return mixed Sanitized value.
	 */
	public static function sanitize_woo_stripe( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value['testmode'] = 'yes';
		foreach ( array( 'publishable_key', 'secret_key', 'webhook_secret', 'live_publishable_key', 'live_secret_key', 'live_webhook_secret' ) as $field ) {
			if ( isset( $value[ $field ] ) ) {
				$value[ $field ] = '';
			}
		}
		foreach ( array( 'test_publishable_key' => 'pk_test_', 'test_secret_key' => 'sk_test_' ) as $field => $prefix ) {
			if ( isset( $value[ $field ] ) && '' !== (string) $value[ $field ] && 0 !== strpos( (string) $value[ $field ], $prefix ) && 0 !== strpos( (string) $value[ $field ], 'rk_test_' ) ) {
				$value[ $field ] = '';
			}
		}
		return $value;
	}

	/**
	 * Admin notice: you are on dev, test here then go live.
	 */
	public static function admin_notice() {
		echo '<div class="notice notice-warning"><p><strong>DEV site</strong> — private test copy of Shopeyai (git <code>dev</code> branch). Not public, not indexed, mail held, Stripe + QuickBooks test keys only (live keys removed), Cloud R2 dev-test bucket only. Test here first, then merge <code>dev</code> to <code>main</code> for live.</p></div>';
	}

	/**
	 * Admin bar DEV badge.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar_badge( $bar ) {
		if ( ! is_object( $bar ) || ! method_exists( $bar, 'add_node' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'esm-dev-badge',
				'title' => '<span style="background:#f59e0b;color:#111827;font-weight:800;border-radius:999px;padding:2px 10px;">DEV</span>',
				'href'  => false,
			)
		);
	}
}
