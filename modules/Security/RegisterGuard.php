<?php
/**
 * Register guard (v1.20.87): math captcha + spam block on every
 * register page — WooCommerce My Account register, wp-login.php
 * register, multisite signup and classic checkout account creation.
 * The same spam check also guards newsletter join and contact forms.
 *
 * Spam-like email/username (disposable domain, gibberish, digit-heavy)
 * is refused with: "Please try again with your real name and a real
 * email address." Math captcha follows the platform Newsletter
 * security-math on/off setting.
 *
 * @package EcommerceSaasManager\Modules\Security
 */

namespace EcommerceSaasManager\Modules\Security;

use EcommerceSaasManager\Modules\Newsletter\NewsletterService;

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
		add_filter( 'saas_contact_spam_check', array( $this, 'contact_spam_filter' ), 10, 3 );
		// Security popup (v1.20.88): math hidden by default; clicking
		// Join / Send / Register opens the popup, matching answer
		// submits; same popup shows thank-you after valid subscribe.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_popup' ) );
		add_action( 'login_enqueue_scripts', array( $this, 'enqueue_popup' ) );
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
	 * Math captcha on? Follows platform security-math setting.
	 *
	 * @return bool
	 */
	public static function math_enabled() {
		return ! empty( NewsletterService::platform_settings()['math_enabled'] );
	}

	/**
	 * Enqueue the shared security popup (all templates + main site).
	 */
	public function enqueue_popup() {
		$base = defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ? ECOMMERCE_SAAS_MANAGER_PLUGIN_URL : plugin_dir_url( dirname( __DIR__, 2 ) . '/ecommerce-saas-manager.php' );
		wp_enqueue_style( 'esm-security-popup', $base . 'assets/css/security-popup.css', array(), ECOMMERCE_SAAS_MANAGER_VERSION );
		wp_enqueue_script( 'esm-security-popup', $base . 'assets/js/security-popup.js', array(), ECOMMERCE_SAAS_MANAGER_VERSION, true );
	}

	/**
	 * Render math question + honeypot inside a register form.
	 * Hidden by default: the popup asks it after Register is clicked.
	 */
	public function render_fields() {
		// Honeypot: humans never see/fill this.
		echo '<p class="esm-register-hp" style="position:absolute;left:-9999px;top:-9999px" aria-hidden="true"><label>Website<input type="text" name="esm_website" tabindex="-1" autocomplete="off" /></label></p>';
		if ( ! self::math_enabled() ) {
			return;
		}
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
	private function validation_error( $username, $email ) {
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
	public function contact_spam_filter( $result, $email, $name = '' ) {
		return self::is_spam_identity( '', $email, $name );
	}
}
