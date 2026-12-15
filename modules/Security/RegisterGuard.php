<?php
/**
 * Register guard (v1.20.87): math captcha popup + spam block on
 * every register page — WooCommerce My Account register,
 * wp-login.php register, multisite signup and classic checkout
 * account creation. The same spam check also guards newsletter
 * join and contact forms.
 *
 * Registration policy (v1.20.111): live user stores keep customer
 * registration, always behind the security captcha popup (clicking
 * Register opens it; a matching answer submits). Template demo
 * sites have registration disabled entirely — no register form,
 * and every server-side registration path is refused. Existing
 * accounts can still sign in everywhere.
 *
 * Spam-like email/username (disposable domain, gibberish, digit-heavy)
 * is refused with: "Please try again with your real name and a real
 * email address."
 *
 * @package EcommerceSaasManager\Modules\Security
 */

namespace EcommerceSaasManager\Modules\Security;

use EcommerceSaasManager\Modules\Newsletter\NewsletterService;
use EcommerceSaasManager\Modules\Provisioning\DemoSite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Math captcha + spam identity block for registration.
 */
class RegisterGuard {

	/**
	 * Register hooks.
	 */
	public function register() {
		// Registration policy: live user stores ON, template demo
		// sites OFF — forced over whatever the stored options say,
		// so existing demos close and existing live stores stay open.
		add_filter( 'pre_option_users_can_register', array( $this, 'filter_users_can_register' ), PHP_INT_MAX );
		add_filter( 'pre_option_woocommerce_enable_myaccount_registration', array( $this, 'filter_woo_registration' ), PHP_INT_MAX );
		add_filter( 'pre_option_woocommerce_enable_signup_and_login_from_checkout', array( $this, 'filter_woo_registration' ), PHP_INT_MAX );
		// WooCommerce My Account register form.
		add_action( 'woocommerce_register_form', array( $this, 'render_fields' ) );
		add_action( 'woocommerce_register_post', array( $this, 'validate_woo_register' ), 10, 3 );
		// wp-login.php?action=register.
		add_action( 'register_form', array( $this, 'render_fields' ) );
		add_filter( 'registration_errors', array( $this, 'validate_wp_register' ), 10, 3 );
		// Multisite signup (wp-signup.php).
		add_filter( 'wpmu_validate_user_signup', array( $this, 'validate_signup' ) );
		// Classic checkout "create an account".
		add_action( 'woocommerce_after_checkout_registration_form', array( $this, 'render_fields' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_checkout_account' ) );
		// Contact forms ask Manager whether the sender looks spam.
		add_filter( 'saas_contact_spam_check', array( $this, 'contact_spam_filter' ), 10, 4 );
		// Security popup (v1.20.88): math hidden by default; clicking
		// Join / Send / Register opens the popup, matching answer
		// submits; same popup shows thank-you after valid subscribe.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_popup' ) );
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue_popup' ) );
		// Login shows the store logo (platform logo on main site), never WP.
		add_action( 'login_enqueue_scripts', array( $this, 'login_logo_css' ), PHP_INT_MAX );
		add_filter( 'login_headerurl', array( $this, 'login_header_url' ) );
		add_filter( 'login_headertext', array( $this, 'login_header_text' ) );
	}

	/**
	 * Whether the current site is a store subsite (not main site).
	 *
	 * @return bool
	 */
	public static function is_store_site() {
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return false;
		}
		$main_blog_id = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 1;
		return get_current_blog_id() !== $main_blog_id;
	}

	/**
	 * Whether the current site is a template demo site.
	 *
	 * @return bool
	 */
	public static function is_demo_site() {
		return self::is_store_site() && DemoSite::is_demo_blog( get_current_blog_id() );
	}

	/**
	 * Registration refused message for template demo sites.
	 *
	 * @return string
	 */
	public static function demo_message() {
		return __( 'This is a demo site. Registration is disabled.', 'ecommerce-saas-manager' );
	}

	/**
	 * Force `users_can_register`: live stores 1, demos 0, main site
	 * untouched.
	 *
	 * @param mixed $value Stored option value (false = not stored).
	 * @return mixed
	 */
	public function filter_users_can_register( $value ) {
		if ( ! self::is_store_site() ) {
			return $value;
		}
		return self::is_demo_site() ? 0 : 1;
	}

	/**
	 * Force WooCommerce registration switches: live stores "yes",
	 * demos "no", main site untouched.
	 *
	 * @param mixed $value Stored option value (false = not stored).
	 * @return mixed
	 */
	public function filter_woo_registration( $value ) {
		if ( ! self::is_store_site() ) {
			return $value;
		}
		return self::is_demo_site() ? 'no' : 'yes';
	}

	/* ---------------------------------------------------------------
	 * Spam detection (pure logic, unit tested)
	 * ------------------------------------------------------------- */

	/**
	 * Disposable / fake email domains that are never a real customer.
	 *
	 * @return string[]
	 */
	public static function disposable_domains() {
		return array(
			'example.com', 'example.net', 'example.org', 'test.com', 'test.net',
			'localhost', 'mailinator.com', 'tempmail.com', 'temp-mail.org',
			'guerrillamail.com', '10minutemail.com', 'yopmail.com',
			'throwaway.email', 'fakeinbox.com', 'trashmail.com', 'getnada.com',
			'sharklasers.com', 'dispostable.com', 'maildrop.cc', 'mailnesia.com',
			'tempinbox.com', 'mintemail.com', 'spamgourmet.com', 'mytemp.email',
			'emailondeck.com', 'burnermail.io', 'inboxkitten.com', 'mohmal.com',
		);
	}

	/**
	 * Does this username/email/name look like spam registration?
	 * Only strong signals, so real customers are not blocked.
	 *
	 * @param string $username Username (may be empty for newsletter/contact).
	 * @param string $email    Email address.
	 * @param string $name     Display/full name (optional).
	 * @return bool
	 */
	public static function is_spam_identity( $username, $email, $name = '' ) {
		$email    = strtolower( trim( (string) $email ) );
		$username = strtolower( trim( (string) $username ) );
		$name     = strtolower( trim( (string) $name ) );

		if ( '' !== $email ) {
			$at = strrpos( $email, '@' );
			if ( false === $at ) {
				return true;
			}
			$local  = substr( $email, 0, $at );
			$domain = substr( $email, $at + 1 );
			if ( in_array( $domain, self::disposable_domains(), true ) ) {
				return true;
			}
			// Domain with no dot / gibberish TLD is not a real mailbox.
			if ( false === strpos( $domain, '.' ) || self::is_gibberish( $local ) ) {
				return true;
			}
		}
		if ( '' !== $username && self::is_gibberish( $username ) ) {
			return true;
		}
		// Classic spam-bot keywords in username or name.
		$haystack = $username . ' ' . $name;
		foreach ( array( 'backlink', 'casino', 'viagra', 'buy-followers', 'free-money', 'seo-service', 'crypto-invest', 'porn', 'xxx' ) as $word ) {
			if ( false !== strpos( $haystack, $word ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Gibberish test: no vowel in a long string, digit-heavy, or a
	 * long repeated-character run (random bot strings).
	 *
	 * @param string $value Username or email local part.
	 * @return bool
	 */
	public static function is_gibberish( $value ) {
		$letters = preg_replace( '/[^a-z]/', '', strtolower( (string) $value ) );
		$clean   = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $value ) );
		if ( strlen( $letters ) >= 8 && ! preg_match( '/[aeiouy]/', $letters ) ) {
			return true;
		}
		if ( strlen( $clean ) >= 6 ) {
			$digits = preg_match_all( '/[0-9]/', $clean );
			if ( $digits / strlen( $clean ) > 0.5 ) {
				return true;
			}
		}
		return (bool) preg_match( '/(.)\1{4,}/', $clean );
	}

	/**
	 * Shared spam refusal message.
	 *
	 * @return string
	 */
	public static function spam_message() {
		return __( 'This looks like a spam registration. Please try again with your real name and a real email address.', 'ecommerce-saas-manager' );
	}

	/**
	 * Shared math refusal message.
	 *
	 * @return string
	 */
	public static function math_message() {
		return __( 'Security answer is not correct. Please answer the security question and try again.', 'ecommerce-saas-manager' );
	}

	/* ---------------------------------------------------------------
	 * Form fields + validation
	 * ------------------------------------------------------------- */

	/**
	 * Register captcha on? Always: live user sites register behind
	 * the security captcha popup, independent of the newsletter /
	 * contact security-math platform setting.
	 *
	 * @return bool
	 */
	public static function math_enabled() {
		return true;
	}

	/**
	 * Enqueue the shared security popup (all templates + main site).
	 */
	public function enqueue_popup() {
		$base = defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ? ECOMMERCE_SAAS_MANAGER_PLUGIN_URL : plugin_dir_url( dirname( __DIR__, 2 ) . '/ecommerce-saas-manager.php' );
		wp_enqueue_style( 'esm-security-popup', $base . 'assets/css/security-popup.css', array(), ECOMMERCE_SAAS_MANAGER_VERSION );
		wp_enqueue_script( 'esm-security-popup', $base . 'assets/js/security-popup.js', array(), ECOMMERCE_SAAS_MANAGER_VERSION, true );
	}

	public function login_logo_url() {
		$logo_id = (int) get_option( 'myecommercey_site_logo', 0 );
		if ( ! $logo_id ) { $logo_id = (int) get_theme_mod( 'custom_logo', 0 ); }
		if ( $logo_id ) {
			$src = wp_get_attachment_image_src( $logo_id, 'full' );
			if ( is_array( $src ) && ! empty( $src[0] ) ) { return (string) $src[0]; }
		}
		$icon = get_site_icon_url( 512 );
		if ( $icon && get_current_blog_id() !== ( function_exists( 'get_main_site_id' ) ? get_main_site_id() : 1 ) ) { return $icon; }
		$base = defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ? ECOMMERCE_SAAS_MANAGER_PLUGIN_URL : plugin_dir_url( dirname( __DIR__, 2 ) . '/ecommerce-saas-manager.php' );
		return $base . 'assets/images/logo.png';
	}
	public function login_logo_css() {
		$url = esc_url( $this->login_logo_url() );
		// Template demo sites: no Register link on wp-login.php.
		$demo = self::is_demo_site() ? '.login #nav a[href*="action=register"]{display:none!important}' : '';
		echo '<style id="esm-login-logo">.login h1 a{background-image:url("' . $url . '")!important;background-size:contain!important;background-position:center!important;width:min(320px,86vw)!important;height:96px!important;max-width:86vw}.login form label,.login form .forgetmenot label{color:#102344!important}.login input[type=text],.login input[type=password],.login input[type=email]{color:#102344!important;background:#fff!important}.login #login_error,.login .message,.login .success{color:#102344!important;background:#fff!important;border-left-color:#ef233c}.login .success{border-left-color:#16a34a}.login #nav a,.login #backtoblog a{color:#fff!important;text-shadow:0 1px 2px rgba(0,0,0,.45)}.login .privacy-policy-page-link a{color:#fff!important}.login .button.wp-hide-pw{color:#102344!important}' . $demo . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url above, static CSS.
	}
	public function login_header_url() { return home_url( '/' ); }
	public function login_header_text() { return get_bloginfo( 'name' ); }

	/**
	 * Render math question + honeypot inside a register form.
	 * Hidden by default: the popup asks it after Register is clicked.
	 */
	public function render_fields() {
		if ( self::is_demo_site() ) {
			return; // Registration disabled on template demo sites.
		}
		// Honeypot: humans never see/fill this.
		echo '<p class="esm-register-hp" style="position:absolute;left:-9999px;top:-9999px" aria-hidden="true"><label>Website<input type="text" name="esm_website" tabindex="-1" autocomplete="off" /></label></p>';
		$challenge = NewsletterService::fresh_challenge();
		echo '<p class="form-row form-row-wide esm-register-math" hidden style="display:none">';
		echo '<label for="esm_math_answer">' . esc_html__( 'Security question:', 'ecommerce-saas-manager' ) . ' ' . esc_html( $challenge['question'] ) . ' = ? <span class="required">*</span></label>';
		echo '<input type="number" inputmode="numeric" class="input-text" name="esm_math_answer" id="esm_math_answer" autocomplete="off" />';
		echo '<input type="hidden" name="esm_math_token" value="' . esc_attr( $challenge['token'] ) . '" />';
		echo '</p>';
	}

	/**
	 * Validate submitted captcha + honeypot + spam identity.
	 *
	 * @param string $username Submitted username.
	 * @param string $email    Submitted email.
	 * @return string Error message, or empty string when valid.
	 */
	public static function is_spam_message( $message ) {
		$message = (string) $message;
		if ( preg_match_all( '#https?://|www\.#i', $message ) > 3 ) { return true; }
		foreach ( array( '[url', '<script', '<iframe', 'backlink service', 'buy followers', 'casino bonus', 'crypto investment guaranteed' ) as $word ) {
			if ( false !== stripos( $message, $word ) ) { return true; }
		}
		return false;
	}

	private function validation_error( $username, $email ) {
		if ( self::is_demo_site() ) {
			return self::demo_message();
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'esm_register_' . md5( $ip . '|' . get_current_blog_id() );
		$hits = (int) get_transient( $key );
		if ( $hits >= 30 ) { return __( 'Too many attempts. Please try again later.', 'ecommerce-saas-manager' ); }
		set_transient( $key, $hits + 1, HOUR_IN_SECONDS );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Woo/WP register forms carry their own nonce, verified by core/Woo before these hooks.
		if ( '' !== trim( (string) ( $_POST['esm_website'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return self::spam_message();
		}
		if ( self::is_spam_identity( $username, $email ) ) {
			return self::spam_message();
		}
		if ( self::math_enabled() ) {
			$token  = isset( $_POST['esm_math_token'] ) ? sanitize_text_field( wp_unslash( $_POST['esm_math_token'] ) ) : '';
			$answer = isset( $_POST['esm_math_answer'] ) ? sanitize_text_field( wp_unslash( $_POST['esm_math_answer'] ) ) : '';
			$ok     = apply_filters( 'saas_contact_math_verify', null, $token, $answer );
			if ( true !== $ok ) {
				return self::math_message();
			}
		}
		// phpcs:enable
		return '';
	}

	/**
	 * WooCommerce register validation.
	 *
	 * @param string    $username Username.
	 * @param string    $email    Email.
	 * @param \WP_Error $errors   Errors object.
	 */
	public function validate_woo_register( $username, $email, $errors ) {
		$error = $this->validation_error( $username, $email );
		if ( '' !== $error ) {
			$errors->add( 'esm_register_guard', $error );
		}
	}

	/**
	 * wp-login.php register validation.
	 *
	 * @param \WP_Error $errors   Errors object.
	 * @param string    $username Username.
	 * @param string    $email    Email.
	 * @return \WP_Error
	 */
	public function validate_wp_register( $errors, $username, $email ) {
		$error = $this->validation_error( $username, $email );
		if ( '' !== $error ) {
			$errors->add( 'esm_register_guard', $error );
		}
		return $errors;
	}

	/**
	 * Multisite signup validation.
	 *
	 * @param array $result Signup validation result.
	 * @return array
	 */
	public function validate_signup( $result ) {
		$error = $this->validation_error( $result['user_name'] ?? '', $result['user_email'] ?? '' );
		if ( '' !== $error && isset( $result['errors'] ) && is_wp_error( $result['errors'] ) ) {
			$result['errors']->add( 'esm_register_guard', $error );
		}
		return $result;
	}

	/**
	 * Classic checkout account creation validation.
	 */
	public function validate_checkout_account() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Woo checkout nonce verified by WooCommerce.
		if ( empty( $_POST['createaccount'] ) ) {
			return;
		}
		$email = isset( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( $_POST['billing_email'] ) ) : '';
		// phpcs:enable
		$error = $this->validation_error( '', $email );
		if ( '' !== $error && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $error, 'error' );
		}
	}

	/**
	 * Contact-form spam check filter for Blocks.
	 *
	 * @param mixed  $result Incoming value (null = no provider yet).
	 * @param string $email  Sender email.
	 * @param string $name   Sender name.
	 * @return bool True when spam-like.
	 */
	public function contact_spam_filter( $result, $email, $name = '', $message = '' ) {
		return self::is_spam_identity( '', $email, $name ) || self::is_spam_message( $message );
	}
}
