<?php
/**
 * Shared security math challenge (v1.20.176).
 *
 * Newsletter and Contact Form moved to standalone network
 * plugins (shopeyai-newsletter, shopeyai-contact-form: CRM
 * Leads, lead storage, owner/thank-you email, custom fields),
 * but contact/register captcha stays in the Manager so those
 * forms never depend on either app. Token format
 * and signing secret are unchanged, so challenges issued by the
 * newsletter plugin, contact forms and register forms all verify
 * the same way they did before the split.
 *
 * @package EcommerceSaasManager\Modules\Security
 */

namespace EcommerceSaasManager\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed math challenge + contact-form captcha.
 */
class MathChallenge {

	/**
	 * Register contact-form hooks.
	 */
	public function register() {
		add_filter( 'saas_contact_math_challenge', array( $this, 'contact_challenge_filter' ) );
		add_filter( 'saas_contact_math_verify', array( $this, 'contact_verify_filter' ), 10, 3 );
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
}
