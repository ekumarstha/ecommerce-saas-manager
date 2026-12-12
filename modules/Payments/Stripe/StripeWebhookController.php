<?php
/**
 * Stripe webhook endpoint (spec section 28).
 *
 * POST /wp-json/saas/v1/webhooks/stripe (canonical), with
 * ?saas_stripe_webhook=1 / ?esm_stripe_webhook=1 as aliases to
 * the same handler so either URL configured in Stripe works.
 *
 * Signatures are always verified (HMAC SHA-256 with timestamp
 * tolerance) before anything is processed. Events are recorded in
 * saas_webhook_events with a unique (provider, event_id) key so
 * duplicate deliveries are idempotent; failed events can be retried
 * by Stripe. Only verified events activate paid subscriptions.
 *
 * @package EcommerceSaasManager\Modules\Payments\Stripe
 */

namespace EcommerceSaasManager\Modules\Payments\Stripe;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Utilities\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhook controller.
 */
class StripeWebhookController {

	/**
	 * Signature timestamp tolerance in seconds.
	 */
	const TOLERANCE = 300;

	/**
	 * Settings store.
	 *
	 * @var StripeSettings
	 */
	private $settings;

	/**
	 * Stripe service.
	 *
	 * @var StripeService
	 */
	private $stripe;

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
	 * @param StripeService  $stripe Stripe service.
	 * @param Logger|null    $logger Logger service.
	 */
	public function __construct( StripeSettings $settings, StripeService $stripe, $logger = null ) {
		$this->settings = $settings;
		$this->stripe   = $stripe;
		$this->logger   = $logger;
	}

	/**
	 * Verify a Stripe-Signature header against the raw payload.
	 * Pure function (unit-testable).
	 *
	 * @param string $payload Raw request body.
	 * @param string $header Stripe-Signature header value.
	 * @param string $secret Webhook signing secret.
	 * @param int    $now Current timestamp (injectable for tests).
	 * @param int    $tolerance Timestamp tolerance seconds.
	 * @return bool
	 */
	public static function verify_signature( $payload, $header, $secret, $now = null, $tolerance = self::TOLERANCE ) {
		if ( '' === (string) $secret || '' === (string) $header ) {
			return false;
		}

		$timestamp  = null;
		$signatures = array();
		foreach ( explode( ',', (string) $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] ) {
				$timestamp = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signatures[] = $pair[1];
			}
		}

		if ( null === $timestamp || empty( $signatures ) ) {
			return false;
		}

		$now = null === $now ? time() : (int) $now;
		if ( abs( $now - $timestamp ) > $tolerance ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Handle a webhook request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle( $request ) {
		return $this->handle_payload( $request->get_body(), (string) $request->get_header( 'stripe_signature' ) );
	}

	/**
	 * Query-string webhook alias (?saas_stripe_webhook=1 or the
	 * legacy ?esm_stripe_webhook=1). Same signature verification
	 * and processing as the REST route; hooked to init.
	 */
	public function maybe_handle_query_webhook() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe signature verified in handler.
		if ( empty( $_GET['saas_stripe_webhook'] ) && empty( $_GET['esm_stripe_webhook'] ) ) {
			return;
		}
		$payload = file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- raw webhook body.
		$header  = isset( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_STRIPE_SIGNATURE'] ) ) : '';
		$response = $this->handle_payload( false === $payload ? '' : $payload, $header );
		status_header( $response->get_status() );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON webhook acknowledgement.
		echo wp_json_encode( $response->get_data() );
		exit;
	}

	/**
	 * Verify + process one raw webhook delivery.
	 *
	 * @param string $payload Raw request body.
	 * @param string $header Stripe-Signature header value.
	 * @return WP_REST_Response
	 */
	private function handle_payload( $payload, $header ) {
		$secret = $this->settings->get_webhook_secret();

		if ( '' === $secret ) {
			return new \WP_REST_Response(
				array( 'error' => __( 'Stripe webhook secret is not configured.', 'ecommerce-saas-manager' ) ),
				400
			);
		}

		if ( ! self::verify_signature( $payload, (string) $header, $secret ) ) {
			if ( $this->logger ) {
				$this->logger->warning( 'stripe.webhook_signature_failed', 'Stripe webhook signature verification failed.' );
			}
			return new \WP_REST_Response(
				array( 'error' => __( 'Invalid signature.', 'ecommerce-saas-manager' ) ),
				400
			);
		}

		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || empty( $event['id'] ) || empty( $event['type'] ) ) {
			return new \WP_REST_Response(
				array( 'error' => __( 'Invalid event payload.', 'ecommerce-saas-manager' ) ),
				400
			);
		}

		$claim = $this->claim_event( $event );
		if ( 'duplicate' === $claim ) {
			return new \WP_REST_Response( array( 'received' => true, 'duplicate' => true ), 200 );
		}
		if ( 'error' === $claim ) {
			return new \WP_REST_Response(
				array( 'error' => __( 'Could not record webhook event.', 'ecommerce-saas-manager' ) ),
				500
			);
		}

		try {
			$this->process_event( $event );
			$this->finish_event( $event['id'], 'processed', '' );
		} catch ( \Exception $e ) {
			$this->finish_event( $event['id'], 'failed', $e->getMessage() );
			if ( $this->logger ) {
				$this->logger->error(
					'stripe.webhook_failed',
					'Stripe webhook processing failed.',
					array( 'event_type' => $event['type'], 'error' => $e->getMessage() )
				);
			}
			// 500 asks Stripe to retry; the event row allows reprocessing.
			return new \WP_REST_Response(
				array( 'error' => __( 'Webhook processing failed.', 'ecommerce-saas-manager' ) ),
				500
			);
		}

		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * Dispatch a verified event to the sync handlers.
	 *
	 * @param array $event Decoded Stripe event.
	 */
	private function process_event( $event ) {
		$type   = $event['type'];
		$object = isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ? $event['data']['object'] : array();

		switch ( $type ) {
			case 'checkout.session.completed':
				$this->stripe->sync_checkout_session( $object );
				break;

			case 'customer.subscription.created':
			case 'customer.subscription.updated':
			case 'customer.subscription.deleted':
				// Fetch fresh state so delayed/out-of-order deliveries
				// cannot roll a subscription backwards.
				$fresh = ! empty( $object['id'] ) ? $this->stripe->retrieve_subscription( $object['id'] ) : null;
				if ( is_array( $fresh ) ) {
					$this->stripe->sync_subscription_object( $fresh );
				} else {
					$this->stripe->sync_subscription_object( $object );
				}
				break;

			case 'invoice.paid':
			case 'invoice.payment_failed':
				$fresh = ! empty( $object['id'] ) ? $this->stripe->retrieve_invoice( $object['id'] ) : null;
				$paid  = 'invoice.paid' === $type;
				if ( is_array( $fresh ) ) {
					// Trust the fresh status over the event name.
					$paid = isset( $fresh['status'] ) && 'paid' === $fresh['status'];
					$this->stripe->sync_invoice_object( $fresh, $paid );
				} else {
					$this->stripe->sync_invoice_object( $object, $paid );
				}
				break;

			case 'payment_intent.succeeded':
				$this->stripe->sync_payment_intent( $object, true );
				break;

			case 'payment_intent.payment_failed':
				$this->stripe->sync_payment_intent( $object, false );
				break;

			case 'charge.refunded':
				$this->stripe->sync_charge_refunded( $object );
				break;

			default:
				// Unhandled types are recorded and acknowledged.
				break;
		}
	}

	/**
	 * Claim an event for processing (idempotency).
	 *
	 * @param array $event Decoded event.
	 * @return string claimed|duplicate|error
	 */
	private function claim_event( $event ) {
		global $wpdb;

		$table = Helpers::network_table( 'webhook_events' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE provider = %s AND event_id = %s",
				'stripe',
				$event['id']
			)
		);

		if ( $row ) {
			if ( 'processed' === $row->status ) {
				return 'duplicate';
			}
			// Failed/processing rows may be retried.
			$wpdb->update(
				$table,
				array(
					'status'   => 'processing',
					'attempts' => (int) $row->attempts + 1,
				),
				array( 'id' => (int) $row->id )
			);
			return 'claimed';
		}

		$inserted = $wpdb->insert(
			$table,
			array(
				'provider'    => 'stripe',
				'event_id'    => sanitize_text_field( $event['id'] ),
				'event_type'  => sanitize_text_field( $event['type'] ),
				'status'      => 'processing',
				'attempts'    => 1,
				'payload_json' => wp_json_encode( $event ),
				'received_at' => current_time( 'mysql' ),
			)
		);

		if ( false === $inserted ) {
			// Concurrent delivery may have claimed it first.
			$again = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT status FROM {$table} WHERE provider = %s AND event_id = %s",
					'stripe',
					$event['id']
				)
			);
			return 'processed' === $again ? 'duplicate' : 'error';
		}

		return 'claimed';
	}

	/**
	 * Mark an event processed/failed.
	 *
	 * @param string $event_id Stripe event ID.
	 * @param string $status processed|failed.
	 * @param string $error Error message.
	 */
	private function finish_event( $event_id, $status, $error ) {
		global $wpdb;

		$wpdb->update(
			Helpers::network_table( 'webhook_events' ),
			array(
				'status'       => $status,
				'last_error'   => '' !== $error ? sanitize_text_field( $error ) : null,
				'processed_at' => 'processed' === $status ? current_time( 'mysql' ) : null,
			),
			array(
				'provider' => 'stripe',
				'event_id' => $event_id,
			)
		);
	}
}
