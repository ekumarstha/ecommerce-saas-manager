<?php
/**
 * Security helpers: nonces, sanitization, and credential encryption.
 *
 * Credential encryption uses OpenSSL AES-256-CBC. The key comes from
 * the ECOMMERCE_SAAS_MANAGER_ENCRYPTION_KEY constant in wp-config.php
 * when defined (recommended); otherwise a key is generated once and
 * stored in a network option. Note: a key stored in the database is
 * weaker than a wp-config constant — production installs should define
 * the constant.
 *
 * @package EcommerceSaasManager\Security
 */

namespace EcommerceSaasManager\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Security service.
 */
class Security {

	const KEY_OPTION = 'ecommerce_saas_manager_encryption_key';

	/**
	 * Create a nonce for an action.
	 *
	 * @param string $action Action name.
	 * @return string
	 */
	public function create_nonce( $action ) {
		return wp_create_nonce( 'ecommerce_saas_manager_' . $action );
	}

	/**
	 * Verify a nonce for an action.
	 *
	 * @param string $nonce  Submitted nonce value.
	 * @param string $action Action name.
	 * @return bool
	 */
	public function verify_nonce( $nonce, $action ) {
		if ( ! is_string( $nonce ) || '' === $nonce ) {
			return false;
		}
		return (bool) wp_verify_nonce( sanitize_key( $nonce ), 'ecommerce_saas_manager_' . $action );
	}

	/**
	 * Sanitize plain text input.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function clean_text( $value ) {
		return sanitize_text_field( wp_unslash( (string) $value ) );
	}

	/**
	 * Sanitize an integer input.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public function clean_int( $value ) {
		return absint( $value );
	}

	/**
	 * Sanitize an email address.
	 *
	 * @param mixed $value Raw value.
	 * @return string Sanitized email ('' when invalid).
	 */
	public function clean_email( $value ) {
		return sanitize_email( wp_unslash( (string) $value ) );
	}

	/**
	 * Sanitize a URL.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function clean_url( $value ) {
		return esc_url_raw( wp_unslash( (string) $value ) );
	}

	/**
	 * Sanitize a key/slug.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function clean_key( $value ) {
		return sanitize_key( wp_unslash( (string) $value ) );
	}

	/**
	 * Generate a random token (hex encoded).
	 *
	 * @param int $bytes Number of random bytes (default 32).
	 * @return string Hex token.
	 */
	public function generate_token( $bytes = 32 ) {
		return bin2hex( random_bytes( max( 16, (int) $bytes ) ) );
	}

	/**
	 * HMAC-hash a token for storage/comparison.
	 *
	 * @param string $token Plain token.
	 * @return string SHA-256 HMAC hex digest.
	 */
	public function hash_token( $token ) {
		return hash_hmac( 'sha256', (string) $token, $this->get_encryption_key() );
	}

	/**
	 * Encrypt a plaintext credential. Returns base64(iv . ciphertext).
	 *
	 * @param string $plaintext Value to encrypt.
	 * @return string|false Base64 ciphertext, or false on failure.
	 */
	public function encrypt( $plaintext ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return false;
		}

		$key = $this->get_encryption_key();
		$iv  = random_bytes( openssl_cipher_iv_length( 'aes-256-cbc' ) );

		$ciphertext = openssl_encrypt( (string) $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $ciphertext ) {
			return false;
		}

		return base64_encode( $iv . $ciphertext );
	}

	/**
	 * Decrypt a value produced by encrypt().
	 *
	 * @param string $encoded Base64(iv . ciphertext).
	 * @return string|false Plaintext, or false on failure.
	 */
	public function decrypt( $encoded ) {
		if ( ! function_exists( 'openssl_decrypt' ) || ! is_string( $encoded ) || '' === $encoded ) {
			return false;
		}

		$raw = base64_decode( $encoded, true );
		if ( false === $raw ) {
			return false;
		}

		$iv_length = openssl_cipher_iv_length( 'aes-256-cbc' );
		if ( strlen( $raw ) <= $iv_length ) {
			return false;
		}

		$iv         = substr( $raw, 0, $iv_length );
		$ciphertext = substr( $raw, $iv_length );

		return openssl_decrypt( $ciphertext, 'aes-256-cbc', $this->get_encryption_key(), OPENSSL_RAW_DATA, $iv );
	}

	/**
	 * Get the 32-byte encryption key.
	 *
	 * Prefers the ECOMMERCE_SAAS_MANAGER_ENCRYPTION_KEY wp-config
	 * constant; otherwise generates and stores a key in a network
	 * option (once).
	 *
	 * @return string 32-byte binary key.
	 */
	private function get_encryption_key() {
		if ( defined( 'ECOMMERCE_SAAS_MANAGER_ENCRYPTION_KEY' ) && '' !== ECOMMERCE_SAAS_MANAGER_ENCRYPTION_KEY ) {
			return hash( 'sha256', ECOMMERCE_SAAS_MANAGER_ENCRYPTION_KEY, true );
		}

		$stored = get_site_option( self::KEY_OPTION, '' );
		if ( is_string( $stored ) && '' !== $stored ) {
			$key = base64_decode( $stored, true );
			if ( false !== $key && 32 === strlen( $key ) ) {
				return $key;
			}
		}

		$key = random_bytes( 32 );
		update_site_option( self::KEY_OPTION, base64_encode( $key ) );

		return $key;
	}
}
