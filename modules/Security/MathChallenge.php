<?php
/**
 * Shared security math challenge (v1.20.175).
 *
 * Newsletter moved to the standalone Shopeyai Newsletter network
 * plugin, but contact/register captcha stays in the Manager so
 * those forms never depend on the newsletter app. Token format
 * and signing secret are unchanged, so challenges issued by the
 * newsletter plugin, contact forms and register forms all verify
 * the same way they did before the split.
 *
 * @package EcommerceSaasManager\Modules\Security
 */

namespace EcommerceSaasManager\Modules\Security;

use EcommerceSaasManager\Modules\Provisioning\DemoSite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed math challenge + contact-form captcha/submission mail.
 */
class MathChallenge {

	/**
	 * Register contact-form hooks.
	 */
	public function register() {
		add_filter( 'saas_contact_math_challenge', array( $this, 'contact_challenge_filter' ) );
		add_filter( 'saas_contact_math_verify', array( $this, 'contact_verify_filter' ), 10, 3 );
		add_action( 'saas_blocks_contact_submission', array( $this, 'handle_contact_submission' ), 10, 2 );
	}

	/**
	 * Platform math setting, stored by the Shopeyai Newsletter
	 * plugin in the same network option as before the split.
	 * Defaults on when the option has never been saved.
	 *
	 * @return bool
	 */
	public static function math_enabled() {
		$saved = get_site_option( 'esm_newsletter_platform', array() );
		if ( ! is_array( $saved ) || ! array_key_exists( 'math_enabled', $saved ) ) {
			return true;
		}
		return ! empty( $saved['math_enabled'] );
	}

	/**
	 * Build a signed math challenge.
	 *
	 * @param int    $a      First number.
	 * @param int    $b      Second number.
	 * @param int    $blog_id Site ID the challenge is for.
	 * @param int    $expires Expiry timestamp.
	 * @param string $secret  Signing secret.
	 * @return array{question:string,token:string}
	 */
	public static function make_challenge( $a, $b, $blog_id, $expires, $secret ) {
		$payload = $a . '|' . $b . '|' . $blog_id . '|' . $expires;
		$token   = base64_encode( $payload ) . '.' . hash_hmac( 'sha256', $payload, $secret ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- signed token transport.
		return array(
			'question' => $a . ' + ' . $b,
			'token'    => $token,
		);
	}

	/**
	 * Verify a math answer against its signed token.
	 *
	 * @param string $token   Submitted token.
	 * @param mixed  $answer  Submitted answer.
	 * @param int    $blog_id Current site ID.
	 * @param int    $now     Current timestamp.
	 * @param string $secret  Signing secret.
	 * @return bool
	 */
	public static function verify_challenge( $token, $answer, $blog_id, $now, $secret ) {
		$parts = explode( '.', (string) $token, 2 );
		if ( 2 !== count( $parts ) ) {
			return false;
		}
		$payload = base64_decode( $parts[0], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- signed token transport.
		if ( false === $payload || ! hash_equals( hash_hmac( 'sha256', $payload, $secret ), $parts[1] ) ) {
			return false;
		}
		$fields = explode( '|', $payload );
		if ( 4 !== count( $fields ) ) {
			return false;
		}
		list( $a, $b, $token_blog, $expires ) = array_map( 'intval', $fields );
		if ( $token_blog !== (int) $blog_id || $expires < (int) $now ) {
			return false;
		}
		return is_numeric( $answer ) && (int) $answer === $a + $b;
	}

	/**
	 * Signing secret (WordPress salts via wp_hash).
	 *
	 * @return string
	 */
	private static function secret() {
		return function_exists( 'wp_hash' ) ? wp_hash( 'esm-newsletter-math' ) : 'esm-newsletter-math';
	}

	/**
	 * Fresh challenge for the current site.
	 *
	 * @return array{question:string,token:string}
	 */
	public static function fresh_challenge() {
		return self::make_challenge(
			random_int( 2, 9 ),
			random_int( 1, 9 ),
			get_current_blog_id(),
			time() + 30 * MINUTE_IN_SECONDS,
			self::secret()
		);
	}

	/**
	 * Contact-form math challenge (empty array = captcha off).
	 *
	 * @param mixed $challenge Incoming value (null = no provider yet).
	 * @return array
	 */
	public function contact_challenge_filter( $challenge ) {
		if ( ! self::math_enabled() ) {
			return array();
		}
		return self::fresh_challenge();
	}

	/**
	 * Register captcha verification: always required on live user
	 * stores, independent of the newsletter/contact math setting.
	 *
	 * @param string $token  Submitted token.
	 * @param mixed  $answer Submitted answer.
	 * @return bool
	 */
	public static function verify_register_challenge( $token, $answer ) {
		return self::verify_challenge( (string) $token, $answer, get_current_blog_id(), time(), self::secret() );
	}

	/**
	 * Contact-form math verification.
	 *
	 * @param mixed  $result Incoming value (null = no provider yet).
	 * @param string $token  Submitted token.
	 * @param mixed  $answer Submitted answer.
	 * @return bool
	 */
	public function contact_verify_filter( $result, $token, $answer ) {
		if ( ! self::math_enabled() ) {
			return true;
		}
		return self::verify_challenge( (string) $token, $answer, get_current_blog_id(), time(), self::secret() );
	}

	/**
	 * Email a valid contact-form submission to the store owner.
	 *
	 * @param array $submission Sanitized name/email/phone/message.
	 * @param int   $blog_id    Site ID.
	 */
	public function handle_contact_submission( $submission, $blog_id ) {
		if ( DemoSite::is_demo_blog( (int) $blog_id ) ) {
			return; // Demo sites: contact submissions disabled, no email.
		}
		$to = sanitize_email( (string) get_option( 'saas_business_email', '' ) );
		if ( ! is_email( $to ) ) {
			$to = get_option( 'admin_email' );
		}
		if ( ! is_email( $to ) ) {
			return;
		}
		$name    = sanitize_text_field( $submission['name'] ?? '' );
		$email   = sanitize_email( $submission['email'] ?? '' );
		$phone   = sanitize_text_field( $submission['phone'] ?? '' );
		$message = sanitize_textarea_field( $submission['message'] ?? '' );
		$body    = sprintf(
			"Name: %s\nEmail: %s\nPhone: %s\nWebsite: %s\n\n%s",
			$name,
			$email,
			$phone,
			home_url( '/' ),
			$message
		);
		$headers = is_email( $email ) ? array( 'Reply-To: ' . $name . ' <' . $email . '>' ) : array();
		wp_mail(
			$to,
			sprintf( /* translators: %s: sender name */ __( '[%1$s] New contact message from %2$s', 'ecommerce-saas-manager' ), get_bloginfo( 'name' ), $name ),
			$body,
			$headers
		);
	}
}
