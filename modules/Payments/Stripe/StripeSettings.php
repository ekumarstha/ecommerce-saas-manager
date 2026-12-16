<?php
/**
 * Stripe settings (spec section 28).
 *
 * Stored in saas_payment_gateways (gateway_key = stripe). Secret keys
 * and the webhook signing secret are encrypted at rest with the
 * Phase 1 Security service and are never displayed in full after
 * saving — the admin form only ever shows a masked placeholder.
 *
 * @package EcommerceSaasManager\Modules\Payments\Stripe
 */

namespace EcommerceSaasManager\Modules\Payments\Stripe;

use EcommerceSaasManager\Security\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stripe settings store.
 */
class StripeSettings {

	const GATEWAY_KEY = 'stripe';

	/**
	 * Security service (credential encryption).
	 *
	 * @var Security
	 */
	private $security;

	/**
	 * Constructor.
	 *
	 * @param Security $security Security service.
	 */
	public function __construct( Security $security ) {
		$this->security = $security;
	}

	/**
	 * Default non-secret settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'              => 0,
			'mode'                 => 'test',
			'publishable_key_test' => '',
			'publishable_key_live' => '',
			'currency'             => 'USD',
			'trial_card_required'  => 1,
			'proration_behavior'   => 'create_prorations',
			'cancel_behavior'      => 'period_end',
			'automatic_tax'        => 0,
			'checkout_success_url' => '',
			'checkout_cancel_url'  => '',
			'portal_return_url'    => '',
		);
	}

	/**
	 * Mask a secret for display: first 4 + last 4 characters only.
	 * Pure function, unit-testable.
	 *
	 * @param string $secret Secret value.
	 * @return string Masked value ('' when empty).
	 */
	public static function mask_secret( $secret ) {
		$secret = (string) $secret;
		if ( '' === $secret ) {
			return '';
		}
		if ( strlen( $secret ) <= 8 ) {
			return '••••••••';
		}
		return substr( $secret, 0, 4 ) . '••••••••' . substr( $secret, -4 );
	}

	/**
	 * All settings with secrets masked (safe for admin display).
	 *
	 * @return array
	 */
	public function get_masked_settings() {
		$settings = $this->get_settings();
		$secrets  = $this->get_secrets();

		$settings['secret_key_test_masked']    = self::mask_secret( $secrets['secret_key_test'] );
		$settings['secret_key_live_masked']    = self::mask_secret( $secrets['secret_key_live'] );
		$settings['webhook_secret_masked']     = self::mask_secret( $secrets['webhook_secret'] );
		$test_webhook_secret = \EcommerceSaasManager\Core\DevEnvironment::is_dev() ? $secrets['webhook_secret_test'] : ( '' !== $secrets['webhook_secret_test'] ? $secrets['webhook_secret_test'] : $secrets['webhook_secret'] );
		$settings['webhook_secret_test_masked'] = self::mask_secret( $test_webhook_secret );
		$settings['webhook_secret_live_masked'] = self::mask_secret( '' !== $secrets['webhook_secret_live'] ? $secrets['webhook_secret_live'] : $secrets['webhook_secret'] );
		$settings['has_secret_key_test']       = '' !== $secrets['secret_key_test'];
		$settings['has_secret_key_live']       = '' !== $secrets['secret_key_live'];
		$settings['has_webhook_secret']        = '' !== $this->get_webhook_secret();
		$settings['has_webhook_secret_test']   = '' !== $test_webhook_secret;
		$settings['has_webhook_secret_live']   = '' !== $secrets['webhook_secret_live'] || '' !== $secrets['webhook_secret'];
		$settings['webhook_endpoint']          = home_url( '/wp-json/saas/v1/webhooks/stripe' );
		$settings['webhook_endpoint_legacy']   = 'https://myecommercey.com/wp-json/saas/v1/webhooks/stripe';
		$settings['is_configured']             = $this->is_configured();

		return $settings;
	}

	/**
	 * Non-secret settings merged over defaults.
	 *
	 * @return array
	 */
	public function get_settings() {
		$row      = $this->get_gateway_row();
		$settings = self::defaults();

		if ( $row ) {
			$stored = $row->settings_json ? json_decode( $row->settings_json, true ) : array();
			if ( is_array( $stored ) ) {
				$settings = array_merge( $settings, $stored );
			}
			$settings['enabled'] = (int) $row->is_enabled;
			$settings['mode']    = $row->mode ? $row->mode : $settings['mode'];
		}

		if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() ) {
			// Dev (v1.20.160): test keys only — copied live keys
			// read as removed, and a live key in a test field is
			// dropped. Saving on dev deletes them from the dev DB.
			$settings['mode']                 = 'test';
			$settings['publishable_key_live'] = '';
			if ( 0 !== strpos( (string) $settings['publishable_key_test'], 'pk_test_' ) ) {
				$settings['publishable_key_test'] = '';
			}
		}

		return $settings;
	}

	/**
	 * Whether Stripe is enabled with a secret key for the active mode.
	 *
	 * @return bool
	 */
	public function is_configured() {
		$settings = $this->get_settings();
		return ! empty( $settings['enabled'] ) && '' !== $this->get_secret_key();
	}

	/**
	 * Active mode (test|live).
	 *
	 * @return string
	 */
	public function mode() {
		// Dev copy (v1.20.159): a copied live database must
		// never charge real cards — always test mode on dev.
		if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() ) {
			return 'test';
		}
		$settings = $this->get_settings();
		return 'live' === $settings['mode'] ? 'live' : 'test';
	}

	/**
	 * Publishable key for the active mode (safe to expose).
	 *
	 * @return string
	 */
	public function get_publishable_key() {
		$settings = $this->get_settings();
		$key      = 'live' === $this->mode() ? $settings['publishable_key_live'] : $settings['publishable_key_test'];
		return (string) $key;
	}

	/**
	 * Secret key for the active mode. Server-side only.
	 *
	 * @return string
	 */
	public function get_secret_key() {
		$secrets = $this->get_secrets();
		return 'live' === $this->mode() ? $secrets['secret_key_live'] : $secrets['secret_key_test'];
	}

	/**
	 * Webhook signing secret. Server-side only.
	 *
	 * @return string
	 */
	public function get_webhook_secret() {
		$secrets = $this->get_secrets();
		$secret  = 'live' === $this->mode() ? $secrets['webhook_secret_live'] : $secrets['webhook_secret_test'];
		if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() ) {
			// Dev: only the test webhook secret; the legacy single
			// secret may be the copied live one, never use it.
			return $secrets['webhook_secret_test'];
		}
		// Legacy single webhook secret (pre-v1.20.1) still works
		// until a mode-specific secret is saved.
		return '' !== $secret ? $secret : $secrets['webhook_secret'];
	}

	/**
	 * Save settings from the admin form. Secret fields only change
	 * when a non-empty value is submitted (or an explicit clear flag),
	 * so masked placeholders never overwrite stored secrets.
	 *
	 * @param array $input Raw input.
	 * @return bool|WP_Error
	 */
	public function save( $input ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return new \WP_Error( 'esm_billing_tables_missing', __( 'Billing tables are not installed yet. Run the database migrations first.', 'ecommerce-saas-manager' ) );
		}

		$current = $this->get_settings();
		$secrets = $this->get_secrets();

		$settings = array(
			'mode'                 => isset( $input['mode'] ) && 'live' === $input['mode'] ? 'live' : 'test',
			'publishable_key_test' => isset( $input['publishable_key_test'] ) ? sanitize_text_field( $input['publishable_key_test'] ) : $current['publishable_key_test'],
			'publishable_key_live' => isset( $input['publishable_key_live'] ) ? sanitize_text_field( $input['publishable_key_live'] ) : $current['publishable_key_live'],
			'currency'             => isset( $input['currency'] ) && '' !== $input['currency']
				? strtoupper( sanitize_text_field( $input['currency'] ) )
				: $current['currency'],
			'trial_card_required'  => isset( $input['trial_card_required'] ) ? ( ! empty( $input['trial_card_required'] ) ? 1 : 0 ) : (int) $current['trial_card_required'],
			'proration_behavior'   => isset( $input['proration_behavior'] ) && in_array( $input['proration_behavior'], array( 'create_prorations', 'always_invoice', 'none' ), true )
				? $input['proration_behavior']
				: $current['proration_behavior'],
			'cancel_behavior'      => isset( $input['cancel_behavior'] ) ? ( 'immediate' === $input['cancel_behavior'] ? 'immediate' : 'period_end' ) : $current['cancel_behavior'],
			'automatic_tax'        => isset( $input['automatic_tax'] ) ? ( ! empty( $input['automatic_tax'] ) ? 1 : 0 ) : (int) $current['automatic_tax'],
			'checkout_success_url' => isset( $input['checkout_success_url'] ) ? esc_url_raw( $input['checkout_success_url'] ) : $current['checkout_success_url'],
			'checkout_cancel_url'  => isset( $input['checkout_cancel_url'] ) ? esc_url_raw( $input['checkout_cancel_url'] ) : $current['checkout_cancel_url'],
			'portal_return_url'    => isset( $input['portal_return_url'] ) ? esc_url_raw( $input['portal_return_url'] ) : $current['portal_return_url'],
		);

		foreach ( array( 'secret_key_test', 'secret_key_live', 'webhook_secret', 'webhook_secret_test', 'webhook_secret_live' ) as $field ) {
			if ( ! empty( $input[ 'clear_' . $field ] ) ) {
				$secrets[ $field ] = '';
			} elseif ( isset( $input[ $field ] ) && '' !== trim( (string) $input[ $field ] ) ) {
				$secrets[ $field ] = sanitize_text_field( trim( (string) $input[ $field ] ) );
			}
		}

		if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() ) {
			// Dev save (v1.20.160): live keys are removed from the
			// dev database, mode is locked to test, and only real
			// test keys (pk_test_/sk_test_/rk_test_) are kept.
			$settings['mode']                 = 'test';
			$settings['publishable_key_live'] = '';
			if ( 0 !== strpos( (string) $settings['publishable_key_test'], 'pk_test_' ) ) {
				$settings['publishable_key_test'] = '';
			}
			$secrets['secret_key_live']     = '';
			$secrets['webhook_secret']      = '';
			$secrets['webhook_secret_live'] = '';
			if ( 0 !== strpos( (string) $secrets['secret_key_test'], 'sk_test_' ) && 0 !== strpos( (string) $secrets['secret_key_test'], 'rk_test_' ) ) {
				$secrets['secret_key_test'] = '';
			}
		}

		$credentials = array();
		foreach ( $secrets as $field => $value ) {
			if ( '' !== $value ) {
				$encrypted = $this->security->encrypt( $value );
				if ( false === $encrypted ) {
					return new \WP_Error( 'esm_encrypt_failed', __( 'Could not encrypt the Stripe credentials. Settings were not saved.', 'ecommerce-saas-manager' ) );
				}
				$credentials[ $field ] = $encrypted;
			}
		}

		$data = array(
			'gateway_key'      => self::GATEWAY_KEY,
			'name'             => 'Stripe',
			'is_enabled'       => ! empty( $input['enabled'] ) ? 1 : 0,
			'mode'             => $settings['mode'],
			'settings_json'    => wp_json_encode( $settings ),
			'credentials_json' => wp_json_encode( $credentials ),
			'updated_at'       => current_time( 'mysql' ),
		);

		$row = $this->get_gateway_row();
		if ( $row ) {
			return false !== $wpdb->update( $wpdb->base_prefix . 'saas_payment_gateways', $data, array( 'id' => (int) $row->id ) );
		}

		$data['created_at'] = current_time( 'mysql' );
		return false !== $wpdb->insert( $wpdb->base_prefix . 'saas_payment_gateways', $data );
	}

	/**
	 * Decrypted secrets (server-side only).
	 *
	 * @return array{secret_key_test:string,secret_key_live:string,webhook_secret:string,webhook_secret_test:string,webhook_secret_live:string}
	 */
	private function get_secrets() {
		$secrets = array(
			'secret_key_test' => '',
			'secret_key_live' => '',
			'webhook_secret'  => '',
			'webhook_secret_test' => '',
			'webhook_secret_live' => '',
		);

		$row = $this->get_gateway_row();
		if ( ! $row || empty( $row->credentials_json ) ) {
			return $secrets;
		}

		$stored = json_decode( $row->credentials_json, true );
		if ( ! is_array( $stored ) ) {
			return $secrets;
		}

		foreach ( array_keys( $secrets ) as $field ) {
			if ( ! empty( $stored[ $field ] ) ) {
				$decrypted = $this->security->decrypt( $stored[ $field ] );
				$secrets[ $field ] = false === $decrypted ? '' : $decrypted;
			}
		}

		if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() ) {
			$secrets['secret_key_live']     = '';
			$secrets['webhook_secret']      = '';
			$secrets['webhook_secret_live'] = '';
			if ( 0 !== strpos( (string) $secrets['secret_key_test'], 'sk_test_' ) && 0 !== strpos( (string) $secrets['secret_key_test'], 'rk_test_' ) ) {
				$secrets['secret_key_test'] = '';
			}
		}

		return $secrets;
	}

	/**
	 * Gateway row, or null when missing / table not migrated yet.
	 *
	 * @return object|null
	 */
	private function get_gateway_row() {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->base_prefix}saas_payment_gateways WHERE gateway_key = %s",
				self::GATEWAY_KEY
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Whether the gateways table exists (migration 003 applied).
	 *
	 * @return bool
	 */
	private function table_exists() {
		global $wpdb;

		$table = $wpdb->base_prefix . 'saas_payment_gateways';
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

		return $found === $table;
	}
}
