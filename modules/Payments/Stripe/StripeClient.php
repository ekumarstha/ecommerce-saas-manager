<?php
/**
 * Stripe HTTP API client (no SDK dependency).
 *
 * Talks to https://api.stripe.com/v1/ with wp_remote_request and
 * form-encoded parameters, so the plugin works without vendor/.
 * Secrets are sent only in the Authorization header and are never
 * logged.
 *
 * @package EcommerceSaasManager\Modules\Payments\Stripe
 */

namespace EcommerceSaasManager\Modules\Payments\Stripe;

use EcommerceSaasManager\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stripe API client.
 */
class StripeClient {

	const API_BASE       = 'https://api.stripe.com/v1/';
	const STRIPE_VERSION = '2024-06-20';

	/**
	 * Settings store.
	 *
	 * @var StripeSettings
	 */
	private $settings;

	/**
	 * Logger (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param StripeSettings $settings Settings store.
	 * @param Logger|null    $logger Logger service.
	 */
	public function __construct( StripeSettings $settings, $logger = null ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * POST to the Stripe API.
	 *
	 * @param string $path API path (e.g. 'customers').
	 * @param array  $params Form parameters (nested arrays allowed).
	 * @param string $idempotency_key Optional idempotency key.
	 * @return array|WP_Error Decoded response or error.
	 */
	public function post( $path, $params = array(), $idempotency_key = '' ) {
		return $this->request( 'POST', $path, $params, $idempotency_key );
	}

	/**
	 * GET from the Stripe API.
	 *
	 * @param string $path API path.
	 * @param array  $params Query parameters.
	 * @return array|WP_Error
	 */
	public function get( $path, $params = array() ) {
		return $this->request( 'GET', $path, $params );
	}

	/**
	 * DELETE on the Stripe API.
	 *
	 * @param string $path API path.
	 * @param array  $params Form parameters.
	 * @return array|WP_Error
	 */
	public function delete( $path, $params = array() ) {
		return $this->request( 'DELETE', $path, $params );
	}

	/**
	 * Flatten nested params into Stripe's bracket form encoding.
	 * Pure function, unit-testable.
	 *
	 * @param array  $params Nested parameters.
	 * @param string $prefix Key prefix (internal recursion).
	 * @return array<string,string> Flat key => value pairs.
	 */
	public static function flatten_params( $params, $prefix = '' ) {
		$flat = array();

		foreach ( (array) $params as $key => $value ) {
			$flat_key = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';

			if ( is_array( $value ) ) {
				$flat = array_merge( $flat, self::flatten_params( $value, $flat_key ) );
			} elseif ( is_bool( $value ) ) {
				$flat[ $flat_key ] = $value ? 'true' : 'false';
			} elseif ( null !== $value ) {
				$flat[ $flat_key ] = (string) $value;
			}
		}

		return $flat;
	}

	/**
	 * Convert a decimal amount to Stripe minor units. Zero-decimal
	 * currencies (JPY, KRW, ...) are not multiplied. Pure function.
	 *
	 * @param float  $amount Decimal amount.
	 * @param string $currency Currency code.
	 * @return int Minor units.
	 */
	public static function to_minor_units( $amount, $currency ) {
		$zero_decimal = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );
		if ( in_array( strtoupper( (string) $currency ), $zero_decimal, true ) ) {
			return (int) round( (float) $amount );
		}
		return (int) round( (float) $amount * 100 );
	}

	/**
	 * Convert Stripe minor units back to a decimal amount.
	 *
	 * @param int    $minor Minor units.
	 * @param string $currency Currency code.
	 * @return float
	 */
	public static function from_minor_units( $minor, $currency ) {
		$zero_decimal = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );
		if ( in_array( strtoupper( (string) $currency ), $zero_decimal, true ) ) {
			return (float) $minor;
		}
		return round( (int) $minor / 100, 2 );
	}

	/**
	 * Perform an API request.
	 *
	 * @param string $method HTTP method.
	 * @param string $path API path.
	 * @param array  $params Parameters.
	 * @param string $idempotency_key Optional idempotency key.
	 * @return array|WP_Error
	 */
	private function request( $method, $path, $params = array(), $idempotency_key = '' ) {
		$secret = $this->settings->get_secret_key();
		if ( '' === $secret ) {
			return new \WP_Error(
				'esm_stripe_not_configured',
				__( 'Stripe is not configured. Add the secret key in Payments > Stripe Settings.', 'ecommerce-saas-manager' ),
				array( 'status' => 400 )
			);
		}

		$url     = self::API_BASE . ltrim( $path, '/' );
		$headers = array(
			'Authorization'  => 'Bearer ' . $secret,
			'Stripe-Version' => self::STRIPE_VERSION,
		);
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = $idempotency_key;
		}

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => $headers,
		);

		if ( 'GET' === $method ) {
			if ( $params ) {
				$url = add_query_arg( self::flatten_params( $params ), $url );
			}
		} else {
			$args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
			$args['body']                    = self::flatten_params( $params );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			if ( $this->logger ) {
				$this->logger->error(
					'stripe.request_failed',
					'Stripe API request failed.',
					array( 'path' => $path, 'error' => $response->get_error_message() )
				);
			}
			return new \WP_Error(
				'esm_stripe_request_failed',
				__( 'Could not reach Stripe. Please try again.', 'ecommerce-saas-manager' ),
				array( 'status' => 502 )
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			$body = array();
		}

		if ( $status >= 400 ) {
			$message = isset( $body['error']['message'] )
				? sanitize_text_field( $body['error']['message'] )
				: __( 'Stripe returned an error.', 'ecommerce-saas-manager' );
			$code    = isset( $body['error']['code'] ) ? sanitize_key( $body['error']['code'] ) : 'stripe_error';

			if ( $this->logger ) {
				$this->logger->error(
					'stripe.api_error',
					'Stripe API error.',
					array( 'path' => $path, 'status' => $status, 'code' => $code )
				);
			}

			return new \WP_Error( 'esm_stripe_' . $code, $message, array( 'status' => $status ) );
		}

		return $body;
	}
}
