<?php
/**
 * Google (Gmail) authentication — OAuth 2.0 authorization-code
 * flow with PKCE, for business owners and per-store customers.
 *
 * One OAuth client + one exact callback URL for the whole network
 * (main site). Flow:
 *
 *   Continue with Google (Get Started / store My Account)
 *     -> /?esm_google_start=1&context=owner|customer
 *     -> main site sets a host-only state cookie + stores the
 *        state/PKCE verifier/nonce server-side (encrypted site
 *        transient, 10 minutes, single use)
 *     -> accounts.google.com (scope openid email profile)
 *     -> /?esm_google_callback=1 (main site) — state cookie +
 *        transient verified, code exchanged server-side, ID token
 *        verified (audience, issuer, expiry, nonce, verified email)
 *     -> owner: link/create owner, WP session, /dashboard/ — or
 *        /dashboard/?section=add-website when they have no store
 *     -> customer: one-time completion token (encrypted, 5 min)
 *        redirects to the store, which resolves/creates the
 *        per-store customer and sets its host-only session cookie
 *
 * Secrets and tokens are never logged and never stored: the client
 * secret stays encrypted in settings, access/ID tokens exist only
 * for the callback request.
 *
 * @package EcommerceSaasManager\Modules\Authentication\Google
 */

namespace EcommerceSaasManager\Modules\Authentication\Google;

use EcommerceSaasManager\Modules\Customers\CustomerAuthService;
use EcommerceSaasManager\Modules\OwnerAuth\OwnerAuthService;
use EcommerceSaasManager\Security\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google OAuth flow + buttons + Authentication-tab save handler.
 */
class GoogleAuthService {

	const STATE_COOKIE   = 'esm_google_state';
	const STATE_TTL      = 600;
	const COMPLETE_TTL   = 300;
	const AUTH_ENDPOINT  = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
	const TOKENINFO_URL  = 'https://oauth2.googleapis.com/tokeninfo';

	/** @var GoogleSettings */
	private $settings;

	/** @var Security */
	private $security;

	/** @var OwnerAuthService */
	private $owner_auth;

	/** @var CustomerAuthService */
	private $customer_auth;

	/** @var object|null Logger. */
	private $logger;

	/** @var bool Button CSS already queued this request. */
	private $css_queued = false;

	/** @var bool WP session bridged during this request. */
	private $bridged_this_request = false;

	/** @var string Last bridge failure code (diagnostics only). */
	private $bridge_error = '';

	/**
	 * Constructor.
	 *
	 * @param GoogleSettings      $settings Google settings.
	 * @param Security            $security Encryption service.
	 * @param OwnerAuthService    $owner_auth Owner auth service.
	 * @param CustomerAuthService $customer_auth Customer auth service.
	 * @param object|null         $logger Logger.
	 */
	public function __construct( GoogleSettings $settings, Security $security, OwnerAuthService $owner_auth, CustomerAuthService $customer_auth, $logger = null ) {
		$this->settings      = $settings;
		$this->security      = $security;
		$this->owner_auth    = $owner_auth;
		$this->customer_auth = $customer_auth;
		$this->logger        = $logger;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'init', array( $this, 'maybe_handle_request' ), 0 );
		// After TenantLoginGuard (init 1): a verified per-store
		// customer session (e.g. Google) must also become a WP/Woo
		// session, or Woo My Account keeps showing the login form.
		add_action( 'init', array( $this, 'maybe_bridge_customer_session' ), 2 );
		// Second chance + cache-busting redirect on My Account:
		// if the shopper holds a SaaS session but Woo still sees a
		// guest (bridge missed at init, or a cached login page),
		// bridge here and reload the dashboard once.
		add_action( 'template_redirect', array( $this, 'maybe_bridge_on_account_page' ), 1 );
		add_action( 'admin_init', array( $this, 'maybe_save_settings' ), 20 );
		add_action( 'woocommerce_before_customer_login_form', array( $this, 'render_customer_button' ) );
		// wp-login.php (main site + every store): owners sign in
		// with Google and land in wp-admin with a real WP session.
		add_action( 'login_form', array( $this, 'render_login_form_button' ) );
		add_action( 'login_enqueue_scripts', array( $this, 'queue_css' ) );
		add_shortcode( 'saas_google_signin', array( $this, 'shortcode' ) );
	}

	// -----------------------------------------------------------------
	// URLs + button
	// -----------------------------------------------------------------

	/**
	 * Start URL for a context on the current site.
	 *
	 * @param string $context owner|customer.
	 * @param string $return_url Optional same-site return URL (customer).
	 * @return string
	 */
	public function start_url( $context, $return_url = '' ) {
		$args = array(
			'esm_google_start' => 1,
			'context'          => 'customer' === $context ? 'customer' : 'owner',
		);
		if ( '' !== $return_url ) {
			$args['rt'] = rtrim(strtr(base64_encode($return_url), '+/', '-_'), '=');
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * "Continue with Google" button HTML ('' when not configured).
	 *
	 * @param string $context owner|customer.
	 * @param string $return_url Optional same-site return URL (customer).
	 * @return string
	 */
	public function button_html( $context, $return_url = '' ) {
		if ( ! $this->settings->is_configured() ) {
			return '';
		}
		$this->queue_css();
		$g = '<svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true" focusable="false">'
			. '<path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 8 3l5.7-5.7C34.3 6.1 29.3 4 24 4 13 4 4 13 4 24s9 20 20 20 20-9 20-20c0-1.3-.1-2.6-.4-3.9z"/>'
			. '<path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 8 3l5.7-5.7C34.3 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>'
			. '<path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16 44 24 44z"/>'
			. '<path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C36.9 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z"/>'
			. '</svg>';
		return '<a class="esm-google-btn" href="' . esc_url( $this->start_url( $context, $return_url ) ) . '" rel="nofollow">'
			. $g . '<span>' . esc_html__( 'Continue with Google', 'ecommerce-saas-manager' ) . '</span></a>';
	}

	/**
	 * Queue the small button stylesheet once per request.
	 */
	public function queue_css() {
		if ( $this->css_queued ) {
			return;
		}
		$this->css_queued = true;
		wp_register_style( 'esm-google-auth', false, array(), ECOMMERCE_SAAS_MANAGER_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- version passed.
		wp_enqueue_style( 'esm-google-auth' );
		wp_add_inline_style(
			'esm-google-auth',
			'.esm-google-btn{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;box-sizing:border-box;'
			. 'padding:12px 16px;margin:0 0 14px;background:#fff;border:1.5px solid #d9e2f0;border-radius:12px;'
			. 'color:#102344;font-weight:700;font-size:15px;line-height:1.2;text-decoration:none;cursor:pointer;position:relative;z-index:10;pointer-events:auto;touch-action:manipulation;min-height:48px}'
			. '.esm-google-btn:hover{background:#f4f7fc;color:#102344;text-decoration:none}'
			. '.esm-google-btn:focus-visible{outline:3px solid rgba(8,102,245,.35);outline-offset:2px}'
			. '.esm-google-divider{display:flex;align-items:center;gap:12px;margin:4px 0 16px;color:#5b6b84;font-size:13px}'
			. '.esm-google-divider::before,.esm-google-divider::after{content:"";flex:1;border-top:1px solid #d9e2f0}'
			. '.esm-google-error{background:#fdecef;border:1px solid #f5c2cb;color:#8c1224;border-radius:12px;'
			. 'padding:12px 14px;margin:0 0 16px;font-size:14px;line-height:1.45}'
		);
	}

	/**
	 * Divider under the Google button ("or").
	 *
	 * @return string
	 */
	public function divider_html() {
		return '<div class="esm-google-divider" aria-hidden="true"><span>' . esc_html__( 'or', 'ecommerce-saas-manager' ) . '</span></div>';
	}

	/**
	 * [saas_google_signin context="owner|customer"] shortcode.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts    = shortcode_atts( array( 'context' => is_main_site() ? 'owner' : 'customer' ), $atts, 'saas_google_signin' );
		$context = 'customer' === $atts['context'] ? 'customer' : 'owner';
		if ( 'customer' === $context && is_main_site() ) {
			return '';
		}
		if ( 'owner' === $context && ! is_main_site() ) {
			// Store owner Google sign-in: WP admin session on
			// this store, landing in wp-admin (not a customer
			// session). See handle_start()/handle_callback().
			return $this->button_html( 'owner', admin_url() );
		}
		return $this->button_html( $context );
	}

	/**
	 * WooCommerce My Account: Google button above login/register.
	 */
	public function render_customer_button() {
		if ( is_main_site() || ! $this->settings->is_configured() ) {
			return;
		}
		$error = isset( $_GET['esm_google_error'] ) ? sanitize_key( wp_unslash( $_GET['esm_google_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice code.
		if ( '' !== $error ) {
			echo '<div class="esm-google-error" role="alert">' . esc_html( self::error_message( $error ) ) . '</div>';
		}
		$return = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/my-account/' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button_html escapes its URL/text.
		echo $this->button_html( 'customer', $return ? $return : '' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- divider_html escapes its text.
		echo $this->divider_html();
	}

	/**
	 * wp-login.php: "Continue with Google" on the main site and
	 * every store. Owner context always: a store owner signing in
	 * with Google gets a WordPress admin session on that store
	 * and lands in wp-admin — never only a per-store customer
	 * session (2026-12-13 root cause: owner ekumarinusa Google
	 * login on the store subdomain created a customer session,
	 * so wp-admin / Google Merchant Connect could not work as
	 * the owner). Honors redirect_to when it points at this
	 * site's wp-admin, else wp-admin home.
	 */
	public function render_login_form_button() {
		if ( ! $this->settings->is_configured() ) {
			return;
		}
		$return = admin_url();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect target, validated below.
		$redirect_to = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		if ( '' !== $redirect_to ) {
			$validated = $this->validate_return_url( get_current_blog_id(), $redirect_to );
			// validate_return_url falls back to My Account on a
			// foreign host; only honor same-host wp-admin targets.
			if ( false !== strpos( $validated, '/wp-admin' ) ) {
				$return = $validated;
			}
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button_html escapes its URL/text.
		echo $this->button_html( 'owner', $return );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- divider_html escapes its text.
		echo $this->divider_html();
	}

	/**
	 * Friendly message for an error code carried in the URL.
	 * Codes only — never provider error text or tokens.
	 *
	 * @param string $code Error code.
	 * @return string
	 */
	public static function error_message( $code ) {
		switch ( $code ) {
			case 'cancelled':
				return __( 'Google sign-in was cancelled. Please try again.', 'ecommerce-saas-manager' );
			case 'unverified':
				return __( 'We could not verify your email with Google. Please use a Google account with a verified email.', 'ecommerce-saas-manager' );
			case 'not_configured':
				return __( 'Google sign-in is not available right now. Please try again later or contact support.', 'ecommerce-saas-manager' );
			case 'rate_limited':
				return __( 'Too many sign-in attempts. Please wait a few minutes and try again.', 'ecommerce-saas-manager' );
			default:
				return __( 'Google sign-in did not finish. Please try again.', 'ecommerce-saas-manager' );
		}
	}

	// -----------------------------------------------------------------
	// Authentication tab save
	// -----------------------------------------------------------------

	/**
	 * Save Google settings from Settings > Authentication.
	 * Network admin + manage_network + nonce, then redirect back.
	 */
	public function maybe_save_settings() {
		if ( empty( $_POST['esm_google_settings_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
			return;
		}
		if ( ! is_network_admin() || ! current_user_can( 'manage_network' ) ) {
			return;
		}
		check_admin_referer( 'esm_google_settings' );

		$result = $this->settings->save(
			array(
				'enabled'             => ! empty( $_POST['esm_google_enabled'] ),
				'client_id'           => isset( $_POST['esm_google_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['esm_google_client_id'] ) ) : '',
				// Credential: trimmed/validated in GoogleSettings, encrypted at rest, never logged.
				'client_secret'       => isset( $_POST['esm_google_client_secret'] ) ? (string) wp_unslash( $_POST['esm_google_client_secret'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- credential.
				'clear_client_secret' => ! empty( $_POST['esm_google_clear_secret'] ),
			)
		);

		$url    = network_admin_url( 'admin.php?page=saas-settings&tab=authentication' );
		$method = isset( $_POST['esm_google_return_method'] ) ? sanitize_key( wp_unslash( $_POST['esm_google_return_method'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
		if ( in_array( $method, array( 'google', 'google-only' ), true ) ) {
			$url = add_query_arg( 'method', $method, $url );
		}
		if ( is_wp_error( $result ) ) {
			set_site_transient( 'esm_google_settings_error_' . get_current_user_id(), $result->get_error_message(), 120 );
			$url = add_query_arg( 'esm_google_saved', 'error', $url );
		} else {
			$url = add_query_arg( 'esm_google_saved', '1', $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	// -----------------------------------------------------------------
	// OAuth request handling (start / callback / customer completion)
	// -----------------------------------------------------------------

	/**
	 * Route ?esm_google_start / ?esm_google_callback /
	 * ?esm_google_complete before any output (cookies/redirects).
	 */
	public function maybe_handle_request() {
		if ( isset( $_GET['esm_google_start'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth start; state+PKCE protect the flow.
			$this->handle_start();
		} elseif ( isset( $_GET['esm_google_callback'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth callback; state cookie verified inside.
			$this->handle_callback();
		} elseif ( isset( $_GET['esm_google_complete'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- one-time completion token verified inside.
			$this->handle_customer_completion();
		}
	}

	/**
	 * Start: validate context, bind state to this browser, send the
	 * visitor to Google. Customer starts on the store first hop to
	 * the main site so the state cookie + callback share one host.
	 */
	private function handle_start() {
		$context = isset( $_GET['context'] ) ? sanitize_key( wp_unslash( $_GET['context'] ) ) : 'owner'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flow selector.
		$context = 'customer' === $context ? 'customer' : 'owner';
		if (!isset($_GET['return']) && isset($_GET['rt'])) { $d=base64_decode(strtr(sanitize_text_field(wp_unslash($_GET['rt'])), '-_', '+/')); if(false!==$d) $_GET['return']=$d; }

		if ( ! $this->settings->is_configured() ) {
			$this->fail_redirect( $context, get_current_blog_id(), 'not_configured' );
		}
		if ( ! $this->rate_limit_allow( 'start', 30, HOUR_IN_SECONDS ) ) {
			$this->fail_redirect( $context, get_current_blog_id(), 'rate_limited' );
		}

		if ( 'customer' === $context ) {
			if ( is_main_site() ) {
				// Main-site hop: blog + return were carried over from
				// the store; validate both before trusting them.
				$blog_id = isset( $_GET['blog_id'] ) ? absint( $_GET['blog_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated below.
				$return  = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated below.
				if ( $blog_id <= 0 || ! get_site( $blog_id ) || (int) get_main_site_id() === $blog_id ) {
					$this->fail_redirect( 'owner', get_main_site_id(), 'failed' );
				}
				$return = $this->validate_return_url( $blog_id, $return );
			} else {
				// Store hop: hand off to the main site start endpoint.
				$blog_id = get_current_blog_id();
				$return  = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated on the main site.
				$main    = network_home_url( '/' );
				wp_redirect( // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- network main site URL.
					add_query_arg(
						array(
							'esm_google_start' => 1,
							'context'          => 'customer',
							'blog_id'          => $blog_id,
							'rt' => rtrim(strtr(base64_encode($return), '+/', '-_'), '='),
						),
						$main
					)
				);
				exit;
			}
		} else {
			if ( is_main_site() && isset( $_GET['blog_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated below.
				// Main-site hop from a store wp-login.php: carry
				// the store + wp-admin return through the flow so
				// the callback can mint a store completion token
				// and the WP session cookie is set on the store
				// host (owner lands in that store's wp-admin).
				$blog_id = absint( $_GET['blog_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated below.
				$return  = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated below.
				if ( $blog_id <= 0 || ! get_site( $blog_id ) || (int) get_main_site_id() === $blog_id ) {
					$blog_id = get_main_site_id();
					$return  = '';
				} else {
					$return = $this->validate_admin_return_url( $blog_id, $return );
				}
			} elseif ( ! is_main_site() ) {
				// Store hop: hand off to the main site start
				// endpoint (single OAuth callback host), carrying
				// this store + the wp-admin return URL.
				$return = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated on the main site.
				wp_redirect( // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- network main site URL.
					add_query_arg(
						array(
							'esm_google_start' => 1,
							'context'          => 'owner',
							'blog_id'          => get_current_blog_id(),
							'rt' => rtrim(strtr(base64_encode($return), '+/', '-_'), '='),
						),
						network_home_url( '/' )
					)
				);
				exit;
			} else {
				$blog_id = get_main_site_id();
				$return  = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- validated below.
				$return  = '' !== $return ? $this->validate_admin_return_url( $blog_id, $return ) : '';
			}
		}

		$state    = self::base64url( random_bytes( 32 ) );
		$verifier = self::base64url( random_bytes( 48 ) );
		$nonce    = self::base64url( random_bytes( 24 ) );

		$payload = $this->security->encrypt(
			wp_json_encode(
				array(
					'context'       => $context,
					'blog_id'       => (int) $blog_id,
					'return_url'    => $return,
					'code_verifier' => $verifier,
					'nonce'         => $nonce,
					'created'       => time(),
				)
			)
		);
		if ( false === $payload ) {
			$this->fail_redirect( $context, $blog_id, 'failed' );
		}
		set_site_transient( $this->transient_key( 'state', $state ), $payload, self::STATE_TTL );

		// Bind the flow to this browser (login-CSRF protection).
		setcookie(
			self::STATE_COOKIE,
			$state,
			array(
				'expires'  => time() + self::STATE_TTL,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);

		$auth_url = add_query_arg(
			array(
				'client_id'             => $this->settings->client_id(),
				'redirect_uri'          => $this->settings->callback_url(),
				'response_type'         => 'code',
				'scope'                 => 'openid email profile',
				'state'                 => $state,
				'nonce'                 => $nonce,
				'code_challenge'        => self::base64url( hash( 'sha256', $verifier, true ) ),
				'code_challenge_method' => 'S256',
				'prompt'                => 'select_account',
			),
			self::AUTH_ENDPOINT
		);
		wp_redirect( $auth_url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google authorization endpoint.
		exit;
	}

	/**
	 * Callback (main site only): verify state, exchange the code,
	 * verify the ID token, then finish per context.
	 */
	private function handle_callback() {
		if ( ! is_main_site() ) {
			wp_redirect( add_query_arg( 'esm_google_callback', 1, network_home_url( '/' ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- network main site URL.
			exit;
		}
		if ( ! $this->rate_limit_allow( 'callback', 30, HOUR_IN_SECONDS ) ) {
			$this->fail_redirect( 'owner', get_main_site_id(), 'rate_limited' );
		}

		$state  = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth state, verified against cookie+transient.
		$cookie = isset( $_COOKIE[ self::STATE_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::STATE_COOKIE ] ) ) : '';
		$this->clear_state_cookie();

		$flow = null;
		if ( '' !== $state && '' !== $cookie && hash_equals( $cookie, $state ) ) {
			$key       = $this->transient_key( 'state', $state );
			$encrypted = get_site_transient( $key );
			delete_site_transient( $key ); // Single use, whatever happens next.
			if ( is_string( $encrypted ) && '' !== $encrypted ) {
				$json = $this->security->decrypt( $encrypted );
				$flow = false !== $json ? json_decode( $json, true ) : null;
			}
		}
		if ( ! is_array( $flow ) || empty( $flow['context'] ) ) {
			$this->fail_redirect( 'owner', get_main_site_id(), 'failed' );
		}

		$context = 'customer' === $flow['context'] ? 'customer' : 'owner';
		$blog_id = isset( $flow['blog_id'] ) ? (int) $flow['blog_id'] : get_main_site_id();

		if ( isset( $_GET['error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- provider error code only.
			$this->fail_redirect( $context, $blog_id, 'cancelled' );
		}
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authorization code, exchanged server-side.
		if ( '' === $code || ! $this->settings->is_configured() ) {
			$this->fail_redirect( $context, $blog_id, 'failed' );
		}

		$profile = $this->exchange_and_verify( $code, (string) $flow['code_verifier'], (string) $flow['nonce'] );
		if ( is_wp_error( $profile ) ) {
			$this->log( 'google.callback_failed', $context, $blog_id, $profile->get_error_code() );
			$this->fail_redirect( $context, $blog_id, 'esm_google_unverified' === $profile->get_error_code() ? 'unverified' : 'failed' );
		}

		if ( 'owner' === $context ) {
			$result = $this->owner_auth->login_with_google( $profile );
			if ( is_wp_error( $result ) ) {
				$this->log( 'google.owner_failed', $context, $blog_id, $result->get_error_code() );
				$this->fail_redirect( 'owner', $blog_id, 'failed' );
			}
			$store_user_id = isset( $result['user']['id'] ) ? (int) $result['user']['id'] : get_current_user_id();
			if ( (int) get_main_site_id() !== $blog_id && $this->user_can_admin_store( $store_user_id, $blog_id ) ) {
				// Started on a store wp-login.php: hand a one-time
				// completion token to the store so the WP auth
				// cookie is set on the store host and the owner
				// lands in that store's wp-admin as themselves.
				$user_id = $store_user_id;
				$token   = self::base64url( random_bytes( 32 ) );
				$payload = $this->security->encrypt(
					wp_json_encode(
						array(
							'context'    => 'owner_store',
							'blog_id'    => $blog_id,
							'return_url' => isset( $flow['return_url'] ) ? (string) $flow['return_url'] : '',
							'user_id'    => $user_id,
							'profile'    => $profile,
							'created'    => time(),
						)
					)
				);
				if ( false === $payload ) {
					$this->fail_redirect( 'owner', $blog_id, 'failed' );
				}
				set_site_transient( $this->transient_key( 'complete', $token ), $payload, self::COMPLETE_TTL );
				wp_redirect( add_query_arg( 'esm_google_complete', $token, get_home_url( $blog_id, '/' ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the store's own home URL.
				exit;
			}
			$return = isset( $flow['return_url'] ) ? (string) $flow['return_url'] : '';
			wp_safe_redirect( '' !== $return ? $return : $result['redirect_url'] );
			exit;
		}

		// Customer: hand a one-time encrypted completion token to the
		// store so the session cookie is set on the store host.
		$token   = self::base64url( random_bytes( 32 ) );
		$payload = $this->security->encrypt(
			wp_json_encode(
				array(
					'blog_id'    => $blog_id,
					'return_url' => isset( $flow['return_url'] ) ? (string) $flow['return_url'] : '',
					'profile'    => $profile,
					'created'    => time(),
				)
			)
		);
		if ( false === $payload ) {
			$this->fail_redirect( 'customer', $blog_id, 'failed' );
		}
		set_site_transient( $this->transient_key( 'complete', $token ), $payload, self::COMPLETE_TTL );
		wp_redirect( add_query_arg( 'esm_google_complete', $token, get_home_url( $blog_id, '/' ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the store's own home URL.
		exit;
	}

	/**
	 * Customer completion on the store: consume the one-time token,
	 * resolve/create the per-store customer, start the session.
	 */
	private function handle_customer_completion() {
		$blog_id = get_current_blog_id();
		if ( is_main_site() ) {
			$this->fail_redirect( 'owner', $blog_id, 'failed' );
		}
		$token = isset( $_GET['esm_google_complete'] ) ? sanitize_text_field( wp_unslash( $_GET['esm_google_complete'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- one-time token, consumed below.
		$flow  = null;
		if ( '' !== $token ) {
			$key       = $this->transient_key( 'complete', $token );
			$encrypted = get_site_transient( $key );
			delete_site_transient( $key ); // Single use.
			if ( is_string( $encrypted ) && '' !== $encrypted ) {
				$json = $this->security->decrypt( $encrypted );
				$flow = false !== $json ? json_decode( $json, true ) : null;
			}
		}
		if ( ! is_array( $flow ) || (int) ( $flow['blog_id'] ?? 0 ) !== $blog_id || empty( $flow['profile'] ) ) {
			$this->fail_redirect( 'customer', $blog_id, 'failed' );
		}

		$profile = (array) $flow['profile'];

		// Owner completion (store wp-login.php Google sign-in):
		// establish the WordPress session on this store host and
		// land in wp-admin. Membership/ownership is verified
		// here, on the store, before any session is set.
		if ( 'owner_store' === ( $flow['context'] ?? '' ) ) {
			$user_id = isset( $flow['user_id'] ) ? (int) $flow['user_id'] : 0;
			if ( $user_id <= 0 || ! $this->user_can_admin_store( $user_id, $blog_id ) ) {
				$this->log( 'google.owner_store_denied', 'owner', $blog_id, 'not_member' );
				$this->fail_redirect( 'owner', $blog_id, 'failed' );
			}
			$this->establish_wp_session( $user_id );
			$this->log( 'google.owner_store_login', 'owner', $blog_id, 'ok' );
			$return = $this->validate_admin_return_url( $blog_id, isset( $flow['return_url'] ) ? (string) $flow['return_url'] : '' );
			wp_safe_redirect( $return );
			exit;
		}

		$customer = $this->customer_auth->resolve_social_customer(
			$blog_id,
			'google',
			(string) ( $profile['sub'] ?? '' ),
			(string) ( $profile['email'] ?? '' ),
			true, // Verified in the callback before the token was minted.
			array(
				'first_name' => (string) ( $profile['first_name'] ?? '' ),
				'last_name'  => (string) ( $profile['last_name'] ?? '' ),
			)
		);
		if ( is_wp_error( $customer ) ) {
			$this->log( 'google.customer_failed', 'customer', $blog_id, $customer->get_error_code() );
			$this->fail_redirect( 'customer', $blog_id, 'failed' );
		}

		$this->customer_auth->start_session( $blog_id, $customer, true, 'Google sign-in' );
		$this->log( 'google.customer_login', 'customer', $blog_id, 'ok' );

		// ROOT CAUSE FIX (2026-12-15): the per-store SaaS customer
		// session alone is invisible to WooCommerce — My Account
		// checks is_user_logged_in() (WP user), so Google sign-in
		// bounced straight back to the same login form. Bridge to
		// a WP/Woo session on this store: existing user matched by
		// Google subject / verified email (owner/admin keeps their
		// role, so wp-admin + Merchant Connect still work), else
		// create a WP customer for this store.
		$bridged = $this->bridge_wp_customer_session( $blog_id, $profile, $customer );
		$this->log( 'google.wp_session_bridge', 'customer', $blog_id, $bridged ? 'ok' : 'failed' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();

		$return = $this->validate_return_url( $blog_id, isset( $flow['return_url'] ) ? (string) $flow['return_url'] : '' );
		if ( $bridged ) {
			// Unique URL so no page cache can serve the stale
			// guest login form after Google sign-in.
			$return = add_query_arg( 'esm_wp', '1', $return );
		}
		wp_safe_redirect( $return );
		exit;
	}

	// -----------------------------------------------------------------
	// Token exchange + ID-token verification
	// -----------------------------------------------------------------

	/**
	 * Exchange the authorization code and verify the ID token.
	 *
	 * Verification uses Google's tokeninfo endpoint (signature +
	 * expiry checked by Google over TLS) plus local checks:
	 * audience == our client ID, issuer is Google, expiry in the
	 * future, nonce matches this flow, email present + verified.
	 * Tokens are used for this request only and never stored/logged.
	 *
	 * @param string $code Authorization code.
	 * @param string $verifier PKCE code verifier.
	 * @param string $nonce Flow nonce.
	 * @return array|\WP_Error {sub,email,name,first_name,last_name,picture}
	 */
	private function exchange_and_verify( $code, $verifier, $nonce ) {
		$response = wp_remote_post(
			self::TOKEN_ENDPOINT,
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $this->settings->client_id(),
					'client_secret' => $this->settings->client_secret(),
					'redirect_uri'  => $this->settings->callback_url(),
					'grant_type'    => 'authorization_code',
					'code_verifier' => $verifier,
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'esm_google_exchange_failed', 'Token exchange failed.' );
		}
		$tokens   = json_decode( wp_remote_retrieve_body( $response ), true );
		$id_token = is_array( $tokens ) && ! empty( $tokens['id_token'] ) ? (string) $tokens['id_token'] : '';
		if ( '' === $id_token ) {
			return new \WP_Error( 'esm_google_exchange_failed', 'Token exchange failed.' );
		}

		$info_response = wp_remote_get(
			add_query_arg( 'id_token', $id_token, self::TOKENINFO_URL ),
			array( 'timeout' => 15 )
		);
		if ( is_wp_error( $info_response ) || 200 !== (int) wp_remote_retrieve_response_code( $info_response ) ) {
			return new \WP_Error( 'esm_google_verify_failed', 'ID token verification failed.' );
		}
		$claims = json_decode( wp_remote_retrieve_body( $info_response ), true );
		if ( ! is_array( $claims ) ) {
			return new \WP_Error( 'esm_google_verify_failed', 'ID token verification failed.' );
		}

		$issuer = isset( $claims['iss'] ) ? (string) $claims['iss'] : '';
		if ( ! in_array( $issuer, array( 'accounts.google.com', 'https://accounts.google.com' ), true ) ) {
			return new \WP_Error( 'esm_google_verify_failed', 'ID token verification failed.' );
		}
		if ( ! isset( $claims['aud'] ) || ! hash_equals( $this->settings->client_id(), (string) $claims['aud'] ) ) {
			return new \WP_Error( 'esm_google_verify_failed', 'ID token verification failed.' );
		}
		if ( empty( $claims['exp'] ) || (int) $claims['exp'] <= time() ) {
			return new \WP_Error( 'esm_google_verify_failed', 'ID token verification failed.' );
		}
		// tokeninfo validates the signature/expiry but does not echo
		// every claim (nonce), so read the nonce from the ID token
		// payload itself and cross-check sub/aud against tokeninfo.
		$payload = self::jwt_payload( $id_token );
		if ( ! is_array( $payload ) || empty( $payload['nonce'] ) || ! hash_equals( $nonce, (string) $payload['nonce'] )
			|| empty( $payload['sub'] ) || empty( $claims['sub'] ) || ! hash_equals( (string) $claims['sub'], (string) $payload['sub'] )
			|| empty( $payload['aud'] ) || ! hash_equals( (string) $claims['aud'], (string) $payload['aud'] ) ) {
			return new \WP_Error( 'esm_google_verify_failed', 'ID token verification failed.' );
		}

		$email    = isset( $claims['email'] ) ? sanitize_email( (string) $claims['email'] ) : '';
		$verified = isset( $claims['email_verified'] ) && ( true === $claims['email_verified'] || 'true' === $claims['email_verified'] );
		if ( '' === $email || ! is_email( $email ) || ! $verified ) {
			return new \WP_Error( 'esm_google_unverified', 'Email not verified by Google.' );
		}
		if ( empty( $claims['sub'] ) ) {
			return new \WP_Error( 'esm_google_verify_failed', 'ID token verification failed.' );
		}

		return array(
			'sub'        => sanitize_text_field( (string) $claims['sub'] ),
			'email'      => $email,
			'name'       => isset( $claims['name'] ) ? sanitize_text_field( (string) $claims['name'] ) : '',
			'first_name' => isset( $claims['given_name'] ) ? sanitize_text_field( (string) $claims['given_name'] ) : '',
			'last_name'  => isset( $claims['family_name'] ) ? sanitize_text_field( (string) $claims['family_name'] ) : '',
			'picture'    => isset( $claims['picture'] ) ? esc_url_raw( (string) $claims['picture'] ) : '',
		);
	}

	// -----------------------------------------------------------------
	// Helpers
	// -----------------------------------------------------------------


	/**
	 * Frontend bridge: verified SaaS customer session but no WP
	 * user (Google sign-in before this fix, or cookie expired)
	 * -> establish the WP/Woo session so My Account, checkout
	 * and the header all agree the shopper is signed in.
	 */
	public function maybe_bridge_customer_session() {
		try {
			if ( ! is_multisite() || is_main_site() || is_admin() || is_user_logged_in() ) {
				return;
			}
			if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
				return;
			}
			$blog_id  = get_current_blog_id();
			$customer = $this->customer_auth->current_customer( $blog_id );
			if ( ! $customer ) {
				return;
			}
			// Only verified emails may claim/create a WP identity.
			// A linked Google account IS provider verification, even
			// when pre-v1.20.73 rows never recorded
			// email_verified_at (the still-showing-login bug:
			// header avatar from the SaaS session, Woo guest).
			// Backfill the flag and bridge.
			if ( empty( $customer->email_verified_at ) ) {
				if ( ! $this->customer_auth->customer_has_social_account( $blog_id, (int) $customer->id ) ) {
					return;
				}
				$this->customer_auth->mark_customer_email_verified( $blog_id, (int) $customer->id );
				$customer->email_verified_at = current_time( 'mysql' );
			}
			$this->bridge_wp_customer_session(
				$blog_id,
				array(
					'email'      => (string) $customer->email,
					'first_name' => (string) $customer->first_name,
					'last_name'  => (string) $customer->last_name,
					'name'       => (string) $customer->display_name,
				),
				$customer
			);
		} catch ( \Throwable $e ) {
			return; // Never fatal a storefront over the bridge.
		}
	}

	/**
	 * My Account safety net (template_redirect): SaaS session
	 * present but Woo sees a guest -> bridge now, then reload
	 * the dashboard once with a cache-busting flag. The flag
	 * prevents any redirect loop if the auth cookie cannot
	 * stick; the in-request WP user still renders the
	 * dashboard instead of the login form.
	 */
	public function maybe_bridge_on_account_page() {
		try {
			if ( ! is_multisite() || is_main_site() || is_admin() ) {
				return;
			}
			$is_account = function_exists( 'is_account_page' ) && is_account_page();
			if ( ! $is_account && function_exists( 'is_page' ) ) {
				$is_account = is_page( 'my-account' );
			}
			if ( ! $is_account ) {
				return;
			}
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
			$flagged = isset( $_GET['esm_wp'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only loop guard.
			if ( is_user_logged_in() ) {
				// Bridged at init this request: reload once so Woo
				// session/notices and any cached guest HTML agree.
				if ( $this->bridged_this_request && ! $flagged ) {
					wp_safe_redirect( add_query_arg( 'esm_wp', '1', remove_query_arg( 'esm_google_error' ) ) );
					exit;
				}
				return;
			}
			// Still guest: second-chance bridge.
			$this->maybe_bridge_customer_session();
			if ( is_user_logged_in() ) {
				if ( ! $flagged ) {
					wp_safe_redirect( add_query_arg( 'esm_wp', '1', remove_query_arg( 'esm_google_error' ) ) );
					exit;
				}
				return;
			}
			// Diagnostic-safe fallback: signed-in SaaS customer
			// whose bridge is blocked gets a clear notice (never
			// a silent login-form loop) and a logged reason code.
			$customer = $this->customer_auth->current_customer( get_current_blog_id() );
			if ( $customer && '' !== $this->bridge_error ) {
				$this->log( 'google.wp_session_bridge_blocked', 'customer', get_current_blog_id(), $this->bridge_error );
				if ( function_exists( 'wc_add_notice' ) && function_exists( 'wc_has_notice' ) ) {
					$message = __( 'You are signed in, but we could not open your account dashboard automatically. Please sign in below with your store password, or contact the store for help.', 'ecommerce-saas-manager' );
					if ( ! wc_has_notice( $message, 'notice' ) ) {
						wc_add_notice( $message, 'notice' );
					}
				}
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * Find or create the WP user for a verified store customer,
	 * make them a member of this store (customer role when new;
	 * existing owner/admin/staff roles untouched), and set the
	 * WP auth cookie on this host.
	 *
	 * @param int         $blog_id Store site ID.
	 * @param array       $profile Verified profile {sub?,email,first_name,last_name,name}.
	 * @param object|null $customer SaaS customer row.
	 * @return bool Session established.
	 */
	private function bridge_wp_customer_session( $blog_id, $profile, $customer = null ) {
		$email = isset( $profile['email'] ) ? sanitize_email( (string) $profile['email'] ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			$this->bridge_error = 'bad_email';
			return false;
		}
		$user = $this->wp_user_for_profile( $profile );
		if ( ! $user ) {
			if ( get_user_by( 'email', $email ) ) {
				// Email belongs to a WP user linked to a different
				// Google subject: never hijack that account.
				$this->bridge_error = 'email_linked_other_google';
				return false;
			}
			$base = sanitize_user( (string) strstr( $email, '@', true ), true );
			if ( '' === $base ) {
				$base = 'customer';
			}
			$username = $base;
			while ( username_exists( $username ) ) {
				$username = $base . '-' . strtolower( wp_generate_password( 6, false, false ) );
			}
			$user_id = wp_insert_user(
				array(
					'user_login'   => $username,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 32, true, true ),
					'first_name'   => isset( $profile['first_name'] ) ? sanitize_text_field( (string) $profile['first_name'] ) : '',
					'last_name'    => isset( $profile['last_name'] ) ? sanitize_text_field( (string) $profile['last_name'] ) : '',
					'display_name' => isset( $profile['name'] ) && '' !== trim( (string) $profile['name'] ) ? sanitize_text_field( (string) $profile['name'] ) : $base,
					'role'         => get_role( 'customer' ) ? 'customer' : 'subscriber',
				)
			);
			if ( is_wp_error( $user_id ) || ! $user_id ) {
				return false;
			}
			$user = get_userdata( (int) $user_id );
			if ( ! $user ) {
				return false;
			}
		}
		$user_id = (int) $user->ID;
		if ( ! is_super_admin( $user_id ) && ! is_user_member_of_blog( $user_id, $blog_id ) ) {
			add_user_to_blog( $blog_id, $user_id, get_role( 'customer' ) ? 'customer' : 'subscriber' );
		} elseif ( ! is_super_admin( $user_id ) ) {
			$member = new \WP_User( $user_id );
			if ( empty( $member->roles ) ) {
				$member->add_role( get_role( 'customer' ) ? 'customer' : 'subscriber' );
			}
		}
		$sub = isset( $profile['sub'] ) ? sanitize_text_field( (string) $profile['sub'] ) : '';
		if ( '' !== $sub && '' === (string) get_user_meta( $user_id, 'ecommerce_saas_manager_google_sub', true ) ) {
			update_user_meta( $user_id, 'ecommerce_saas_manager_google_sub', $sub );
		}
		if ( $customer && ! empty( $customer->id ) ) {
			update_user_meta( $user_id, 'esm_saas_customer_id_' . (int) $blog_id, (int) $customer->id );
		}
		$this->establish_wp_session( $user_id );
		$ok = is_user_logged_in() && get_current_user_id() === $user_id;
		if ( $ok ) {
			$this->bridged_this_request = true;
			$this->bridge_error         = '';
		} else {
			$this->bridge_error = 'session_not_established';
		}
		return $ok;
	}

	/**
	 * Validate a wp-admin return URL against a site's own host.
	 * Anything else falls back to that site's wp-admin home.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $return Candidate return URL.
	 * @return string Safe absolute wp-admin URL on the site host.
	 */
	private function validate_admin_return_url( $blog_id, $return ) {
		$default = get_admin_url( $blog_id );
		$return  = trim( (string) $return );
		if ( '' === $return ) {
			return $default;
		}
		$home_parts   = wp_parse_url( get_home_url( $blog_id, '/' ) );
		$return_parts = wp_parse_url( $return );
		if ( empty( $home_parts['host'] ) || empty( $return_parts['host'] )
			|| strtolower( $home_parts['host'] ) !== strtolower( $return_parts['host'] ) ) {
			return $default;
		}
		$path = isset( $return_parts['path'] ) ? $return_parts['path'] : '/wp-admin/';
		if ( false === strpos( $path, '/wp-admin' ) ) {
			return $default;
		}
		$url = $home_parts['scheme'] . '://' . $home_parts['host']
			. ( ! empty( $home_parts['port'] ) ? ':' . (int) $home_parts['port'] : '' )
			. $path;
		if ( ! empty( $return_parts['query'] ) ) {
			$url .= '?' . $return_parts['query'];
		}
		return $url;
	}

	/**
	 * WP user matching a verified Google profile (subject link
	 * first, then verified email), or null.
	 *
	 * @param array $profile Verified Google profile.
	 * @return \WP_User|null
	 */
	private function wp_user_for_profile( $profile ) {
		$sub = isset( $profile['sub'] ) ? sanitize_text_field( (string) $profile['sub'] ) : '';
		if ( '' !== $sub ) {
			$linked = get_users(
				array(
					'meta_key'   => 'ecommerce_saas_manager_google_sub', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-row lookup by unique subject.
					'meta_value' => $sub, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-row lookup by unique subject.
					'number'     => 1,
					'fields'     => 'all',
				)
			);
			if ( $linked ) {
				return $linked[0];
			}
		}
		$email = isset( $profile['email'] ) ? sanitize_email( (string) $profile['email'] ) : '';
		if ( '' !== $email && is_email( $email ) ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				$existing_sub = (string) get_user_meta( (int) $user->ID, 'ecommerce_saas_manager_google_sub', true );
				if ( '' === $existing_sub || $existing_sub === $sub ) {
					return $user;
				}
			}
		}
		return null;
	}

	/**
	 * May this WP user administer this store? Store owner
	 * (saas_stores.owner_id) or a member holding administrator /
	 * shop_manager / manage_woocommerce on the store. Super
	 * admins are excluded: they sign in through Network Admin,
	 * matching login_with_google().
	 *
	 * @param int $user_id WP user ID.
	 * @param int $blog_id Store site ID.
	 * @return bool
	 */
	private function user_can_admin_store( $user_id, $blog_id ) {
		$user_id = (int) $user_id;
		$blog_id = (int) $blog_id;
		if ( $user_id <= 0 || $blog_id <= 0 || ! get_userdata( $user_id ) || is_super_admin( $user_id ) ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- owner lookup.
		$owner_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT owner_id FROM {$wpdb->base_prefix}saas_stores WHERE blog_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from base_prefix.
				$blog_id
			)
		);
		if ( $owner_id === $user_id ) {
			// Owner of record: ensure membership + administrator
			// so the session actually opens wp-admin (repair in
			// the Google Merchant plugin / StoreOwnerPermissions
			// also grants the WooCommerce caps).
			if ( ! is_user_member_of_blog( $user_id, $blog_id ) ) {
				add_user_to_blog( $blog_id, $user_id, 'administrator' );
			}
			return true;
		}
		if ( ! is_user_member_of_blog( $user_id, $blog_id ) ) {
			return false;
		}
		$switched = false;
		if ( get_current_blog_id() !== $blog_id ) {
			switch_to_blog( $blog_id );
			$switched = true;
		}
		$user = new \WP_User( $user_id );
		$can  = in_array( 'administrator', (array) $user->roles, true )
			|| in_array( 'shop_manager', (array) $user->roles, true )
			|| ! empty( $user->allcaps['manage_woocommerce'] );
		if ( $switched ) {
			restore_current_blog();
		}
		return $can;
	}

	/**
	 * Establish a WordPress session (auth cookie on this host).
	 *
	 * @param int $user_id WP user ID.
	 */
	private function establish_wp_session( $user_id ) {
		$user_id = (int) $user_id;
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );
		$user = get_userdata( $user_id );
		if ( $user ) {
			/** This action is documented in wp-includes/user.php */
			do_action( 'wp_login', $user->user_login, $user );
		}
	}

	/**
	 * Validate a customer return URL against the store's own host.
	 * Anything else falls back to the store My Account page.
	 *
	 * @param int    $blog_id Store site ID.
	 * @param string $return Candidate return URL.
	 * @return string Safe absolute URL on the store host.
	 */
	private function validate_return_url( $blog_id, $return ) {
		$home    = get_home_url( $blog_id, '/' );
		$default = get_home_url( $blog_id, '/my-account/' );
		$return  = trim( (string) $return );
		if ( '' === $return ) {
			return $default;
		}
		$home_parts   = wp_parse_url( $home );
		$return_parts = wp_parse_url( $return );
		if ( empty( $home_parts['host'] ) || empty( $return_parts['host'] )
			|| strtolower( $home_parts['host'] ) !== strtolower( $return_parts['host'] ) ) {
			return $default;
		}
		$path = isset( $return_parts['path'] ) ? $return_parts['path'] : '/';
		$url  = $home_parts['scheme'] . '://' . $home_parts['host']
			. ( ! empty( $home_parts['port'] ) ? ':' . (int) $home_parts['port'] : '' )
			. $path;
		if ( ! empty( $return_parts['query'] ) ) {
			$url .= '?' . $return_parts['query'];
		}
		return $url;
	}

	/**
	 * Redirect to the right sign-in page with a safe error code.
	 *
	 * @param string $context owner|customer.
	 * @param int    $blog_id Site ID for the customer page.
	 * @param string $code Error code (see error_message()).
	 */
	private function fail_redirect( $context, $blog_id, $code ) {
		if ( 'customer' === $context && (int) $blog_id > 0 && (int) get_main_site_id() !== (int) $blog_id ) {
			$url = add_query_arg( 'esm_google_error', $code, get_home_url( (int) $blog_id, '/my-account/' ) );
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the store's own My Account URL.
			exit;
		}
		$url = add_query_arg( 'esm_google_error', $code, home_url( '/get-started/' ) ) . '#login';
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Clear the state cookie.
	 */
	private function clear_state_cookie() {
		setcookie(
			self::STATE_COOKIE,
			'',
			array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Site-transient key for a flow token (hashed, never the token).
	 *
	 * @param string $kind state|complete.
	 * @param string $token Plain token.
	 * @return string
	 */
	private function transient_key( $kind, $token ) {
		return 'esm_google_' . $kind . '_' . hash( 'sha256', (string) $token );
	}

	/**
	 * Fixed-window per-IP rate limit (site transients).
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $max Max attempts per window.
	 * @param int    $window Window seconds.
	 * @return bool
	 */
	private function rate_limit_allow( $bucket, $max, $window ) {
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$slot = (int) floor( time() / $window );
		$key  = 'esm_google_rl_' . $bucket . '_' . md5( $ip . '|' . $slot );
		$count = (int) get_site_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_site_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * Log a flow event without secrets, tokens, or email addresses.
	 *
	 * @param string $event Event key.
	 * @param string $context owner|customer.
	 * @param int    $blog_id Site ID.
	 * @param string $code Result/error code.
	 */
	private function log( $event, $context, $blog_id, $code ) {
		if ( $this->logger ) {
			$this->logger->info(
				$event,
				'Google sign-in flow event.',
				array(
					'context' => $context,
					'code'    => $code,
				),
				(int) $blog_id
			);
		}
	}


	/**
	 * Decode a JWT payload segment (no signature check here — the
	 * caller only uses this after tokeninfo verified the token).
	 *
	 * @param string $jwt ID token.
	 * @return array|null
	 */
	private static function jwt_payload( $jwt ) {
		$parts = explode( '.', (string) $jwt );
		if ( 3 !== count( $parts ) ) {
			return null;
		}
		$json = base64_decode( strtr( $parts[1], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- JWT payload decoding.
		if ( false === $json ) {
			return null;
		}
		$payload = json_decode( $json, true );
		return is_array( $payload ) ? $payload : null;
	}

	/**
	 * URL-safe base64 without padding (PKCE/state/nonce).
	 *
	 * @param string $binary Raw bytes.
	 * @return string
	 */
	private static function base64url( $binary ) {
		return rtrim( strtr( base64_encode( $binary ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE encoding.
	}
}
