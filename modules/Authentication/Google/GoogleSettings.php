<?php
/**
 * Google (Gmail) sign-in settings.
 *
 * Stored once for the whole network in a site option. The client
 * secret is encrypted at rest with the platform Security service
 * and is never rendered back into the admin form (only a masked
 * "saved" placeholder). wp-config constants, when defined, win
 * over the saved values:
 *   ECOMMERCE_SAAS_MANAGER_GOOGLE_CLIENT_ID
 *   ECOMMERCE_SAAS_MANAGER_GOOGLE_CLIENT_SECRET
 *
 * @package EcommerceSaasManager\Modules\Authentication\Google
 */

namespace EcommerceSaasManager\Modules\Authentication\Google;

use EcommerceSaasManager\Security\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google OAuth client settings store.
 */
class GoogleSettings {

	const OPTION = 'ecommerce_saas_manager_google_auth';

	/** @var Security */
	private $security;

	/**
	 * Constructor.
	 *
	 * @param Security $security Credential encryption service.
	 */
	public function __construct( Security $security ) {
		$this->security = $security;
	}

	/**
	 * Raw stored settings.
	 *
	 * @return array {enabled:int, client_id:string, client_secret_encrypted:string}
	 */
	private function stored() {
		$stored = get_site_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'enabled'                 => ! empty( $stored['enabled'] ) ? 1 : 0,
			'client_id'               => isset( $stored['client_id'] ) ? (string) $stored['client_id'] : '',
			'client_secret_encrypted' => isset( $stored['client_secret_encrypted'] ) ? (string) $stored['client_secret_encrypted'] : '',
		);
	}

	/**
	 * Whether the client ID/secret come from wp-config constants.
	 *
	 * @return bool
	 */
	public function from_constants() {
		return defined( 'ECOMMERCE_SAAS_MANAGER_GOOGLE_CLIENT_ID' )
			&& defined( 'ECOMMERCE_SAAS_MANAGER_GOOGLE_CLIENT_SECRET' )
			&& '' !== (string) ECOMMERCE_SAAS_MANAGER_GOOGLE_CLIENT_ID
			&& '' !== (string) ECOMMERCE_SAAS_MANAGER_GOOGLE_CLIENT_SECRET;
	}

	/**
	 * OAuth client ID (safe to show in admin; it is not a secret).
	 *
	 * @return string
	 */
	public function client_id() {
		if ( $this->from_constants() ) {
			return trim( (string) ECOMMERCE_SAAS_MANAGER_GOOGLE_CLIENT_ID );
		}
		return trim( $this->stored()['client_id'] );
	}

	/**
	 * OAuth client secret. Server-side only — never render or log.
	 *
	 * @return string
	 */
	public function client_secret() {
		if ( $this->from_constants() ) {
			return trim( (string) ECOMMERCE_SAAS_MANAGER_GOOGLE_CLIENT_SECRET );
		}
		$encrypted = $this->stored()['client_secret_encrypted'];
		if ( '' === $encrypted ) {
			return '';
		}
		$decrypted = $this->security->decrypt( $encrypted );
		return false === $decrypted ? '' : trim( $decrypted );
	}

	/**
	 * Whether a secret is saved (without exposing it).
	 *
	 * @return bool
	 */
	public function has_secret() {
		return '' !== $this->client_secret();
	}

	/**
	 * Enable toggle state.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return ! empty( $this->stored()['enabled'] );
	}

	/**
	 * Ready to offer "Continue with Google" buttons.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return $this->is_enabled() && '' !== $this->client_id() && '' !== $this->client_secret();
	}

	/**
	 * The one exact OAuth redirect URI for the whole network.
	 * Owners and every store customer return here; customer
	 * completion then hands off to the store with a one-time token.
	 *
	 * @return string
	 */
	public function callback_url() {
		return network_home_url( '/?esm_google_callback=1' );
	}

	/**
	 * Authorized JavaScript origin to register in Google Cloud.
	 *
	 * @return string Scheme + host of the main site.
	 */
	public function javascript_origin() {
		$parts = wp_parse_url( network_home_url( '/' ) );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return network_home_url( '/' );
		}
		$origin = $parts['scheme'] . '://' . $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return $origin;
	}

	/**
	 * Save settings from the Authentication tab form.
	 *
	 * The secret only changes when a non-empty value is submitted
	 * (or the clear flag is set), so the masked placeholder never
	 * overwrites the stored secret. Enabling without a complete
	 * client ID + secret is refused.
	 *
	 * @param array $input Raw form input.
	 * @return true|\WP_Error
	 */
	public function save( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = $this->stored();

		$client_id = isset( $input['client_id'] ) ? trim( sanitize_text_field( (string) $input['client_id'] ) ) : $current['client_id'];
		if ( '' !== $client_id && ( strlen( $client_id ) > 255 || preg_match( '/\s/', $client_id ) ) ) {
			return new \WP_Error( 'esm_google_client_id', __( 'Please paste a valid Google Client ID (no spaces).', 'ecommerce-saas-manager' ) );
		}

		$encrypted = $current['client_secret_encrypted'];
		if ( ! empty( $input['clear_client_secret'] ) ) {
			$encrypted = '';
		} elseif ( isset( $input['client_secret'] ) && '' !== trim( (string) $input['client_secret'] ) ) {
			$secret = trim( (string) $input['client_secret'] );
			if ( strlen( $secret ) > 255 || preg_match( '/\s/', $secret ) ) {
				return new \WP_Error( 'esm_google_client_secret', __( 'Please paste a valid Google Client Secret (no spaces).', 'ecommerce-saas-manager' ) );
			}
			$encrypted = $this->security->encrypt( $secret );
			if ( false === $encrypted ) {
				return new \WP_Error( 'esm_google_encrypt_failed', __( 'Could not encrypt the Google Client Secret. Settings were not saved.', 'ecommerce-saas-manager' ) );
			}
		}

		$enabled = ! empty( $input['enabled'] ) ? 1 : 0;
		if ( $enabled && ! $this->from_constants() && ( '' === $client_id || '' === $encrypted ) ) {
			return new \WP_Error( 'esm_google_incomplete', __( 'Add the Google Client ID and Client Secret before enabling Google sign-in.', 'ecommerce-saas-manager' ) );
		}

		update_site_option(
			self::OPTION,
			array(
				'enabled'                 => $enabled,
				'client_id'               => $client_id,
				'client_secret_encrypted' => $encrypted,
			)
		);
		return true;
	}
}
