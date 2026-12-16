<?php
/**
 * Branded HTML email notifications (v1.20.5).
 *
 * Sends the Email Templates (Network Admin > System Manager >
 * Email Templates, channel "email") as branded Shopeyai HTML
 * email through wp_mail() — which uses the network SMTP settings
 * when configured (SmtpService), otherwise the WP default mailer.
 *
 * Events wired in register():
 * - account created (new Google owner)        -> welcome
 * - website created / published               -> store-ready
 * - plan signup (first invoice, trial or paid) -> invoice-issued
 * - trial started                             -> subscription-trial-started
 * - trial expiring soon (daily cron, <=3d)    -> trial-ending-soon
 * - plan finishing soon (daily cron, <=3d)    -> renewal-reminder
 * - trial expired, renew now + Pay link       -> trial-expired
 * - plan expired / suspended                  -> plan-expired
 * - payment success (thank you + invoice)     -> payment-received
 * - invoice issued (details + link)           -> invoice-issued
 * - payment failed                            -> payment-failed
 *
 * Templates are editable in Email Templates; an empty body uses
 * the built-in copy below, an inactive template is not sent.
 * Placeholders: {{owner_name}} {{name}} {{site_name}}
 * {{store_name}} {{store_url}} {{plan_name}} {{amount}}
 * {{currency}} {{billing_cycle}} {{trial_ends_at}}
 * {{expires_at}} {{pay_url}} {{dashboard_url}}
 * {{invoice_number}} {{invoice_total}} {{invoice_url}}.
 *
 * Repeat sends are prevented per subscription via a
 * notifications_sent map in subscription metadata (keyed by
 * event + period/invoice), so webhook retries and daily cron
 * re-runs never duplicate an email.
 *
 * @package EcommerceSaasManager\Modules\Email
 */

namespace EcommerceSaasManager\Modules\Email;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\EmailTemplates\EmailTemplatesAdminPage;
use EcommerceSaasManager\Modules\Invoices\InvoiceRepository;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Provisioning\ProvisioningRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owner email notifications.
 */
class BillingNotifier {

	/**
	 * Subscription repository.
	 *
	 * @var SubscriptionRepository
	 */
	private $subscriptions;

	/**
	 * Plan repository.
	 *
	 * @var PlanRepository
	 */
	private $plans;

	/**
	 * Invoice repository.
	 *
	 * @var InvoiceRepository
	 */
	private $invoices;

	/**
	 * Provisioning (store) repository.
	 *
	 * @var ProvisioningRepository
	 */
	private $stores;

	/**
	 * Logger (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Last wp_mail failure message (email log error column).
	 *
	 * @var string
	 */
	private $last_error = '';

	/**
	 * Constructor.
	 *
	 * @param SubscriptionRepository $subscriptions Subscription repository.
	 * @param PlanRepository         $plans Plan repository.
	 * @param InvoiceRepository      $invoices Invoice repository.
	 * @param ProvisioningRepository $stores Store repository.
	 * @param Logger|null            $logger Logger service.
	 */
	public function __construct( SubscriptionRepository $subscriptions, PlanRepository $plans, InvoiceRepository $invoices, ProvisioningRepository $stores, $logger = null ) {
		$this->subscriptions = $subscriptions;
		$this->plans         = $plans;
		$this->invoices      = $invoices;
		$this->stores        = $stores;
		$this->logger        = $logger;
	}

	/**
	 * Wire every notification trigger.
	 */
	public function register() {
		// Account created (Google owner sign-up fires this).
		add_action( 'ecommerce_saas_manager_owner_registered', array( $this, 'on_owner_registered' ) );
		// Website created / published.
		add_action( 'ecommerce_saas_manager_website_published', array( $this, 'on_website_published' ) );
		// Plan signup: first-invoice email + trial-started email.
		add_action( 'ecommerce_saas_manager_subscription_created', array( $this, 'on_subscription_created' ) );
		// Pending payment -> free trial (owner chose Start free
		// trial instead of Pay now): trial-started + $0 invoice.
		add_action( 'ecommerce_saas_manager_subscription_status_changed', array( $this, 'on_subscription_status_changed' ), 10, 3 );
		// Trial expired / payment failed (context carries reason).
		add_action( 'ecommerce_saas_manager_subscription_payment_failed', array( $this, 'on_payment_failed' ), 10, 2 );
		// Plan expired / suspended after grace.
		add_action( 'ecommerce_saas_manager_subscription_suspended', array( $this, 'on_plan_expired' ) );
		add_action( 'ecommerce_saas_manager_subscription_expired', array( $this, 'on_plan_expired' ) );
		// Payment success (Stripe invoice paid / manual payment).
		add_action( 'ecommerce_saas_manager_payment_received', array( $this, 'on_payment_received' ), 10, 3 );
		add_action( 'ecommerce_saas_manager_manual_payment_recorded', array( $this, 'on_manual_payment' ), 10, 2 );
		// Invoice issued (unpaid invoices only; paid ones are
		// covered by the payment-received thank-you email).
		add_action( 'ecommerce_saas_manager_invoice_created', array( $this, 'on_invoice_created' ), 10, 2 );
	}

	// -----------------------------------------------------------------
	// Event handlers.
	// -----------------------------------------------------------------

	/**
	 * Account created email for a new owner.
	 *
	 * @param int $user_id Owner user ID.
	 */
	public function on_owner_registered( $user_id ) {
		$user = get_userdata( absint( $user_id ) );
		if ( ! $user ) {
			return;
		}
		if ( get_user_meta( (int) $user->ID, 'ecommerce_saas_manager_welcome_email_sent', true ) ) {
			return;
		}
		$sent = $this->send_template(
			'welcome',
			$user->user_email,
			$this->base_placeholders( $user ),
			__( 'Create your website', 'ecommerce-saas-manager' ),
			home_url( '/dashboard/?section=add-website' ),
			array( 'owner_id' => (int) $user->ID )
		);
		if ( $sent ) {
			update_user_meta( (int) $user->ID, 'ecommerce_saas_manager_welcome_email_sent', current_time( 'mysql' ) );
		}
	}

	/**
	 * Website created email when a store is published.
	 *
	 * @param int $store_id Store ID.
	 */
	public function on_website_published( $store_id ) {
		$store = $this->stores->get_store( absint( $store_id ) );
		if ( ! $store ) {
			return;
		}
		$user = get_userdata( (int) $store->owner_id );
		if ( ! $user ) {
			return;
		}
		$subscription = ! empty( $store->subscription_id )
			? $this->subscriptions->get( (int) $store->subscription_id ) : null;
		$placeholders = $this->subscription_placeholders( $user, $subscription, $store );

		$dedupe = 'store-ready:' . (int) $store->id;
		if ( $subscription && $this->already_sent( $subscription, $dedupe ) ) {
			return;
		}
		$sent = $this->send_template(
			'store-ready',
			$user->user_email,
			$placeholders,
			__( 'Visit your website', 'ecommerce-saas-manager' ),
			$placeholders['store_url'],
			array(
				'owner_id'        => (int) $store->owner_id,
				'subscription_id' => $subscription ? (int) $subscription->id : 0,
				'store_id'        => (int) $store->id,
			)
		);
		if ( $sent && $subscription ) {
			$this->mark_sent( $subscription, $dedupe );
		}
	}

	/**
	 * Plan signup: always email the first invoice (paid, pending
	 * payment, or $0 trial invoice), plus the trial-started
	 * email when the plan starts trialing. The invoice email is
	 * deduped per invoice, so the invoice-created hook firing
	 * moments earlier for an unpaid invoice never double-sends.
	 *
	 * @param object $subscription Subscription row.
	 */
	public function on_subscription_created( $subscription ) {
		if ( ! $subscription ) {
			return;
		}
		$invoice = $this->invoices->get_latest_for_subscription( (int) $subscription->id );
		if ( $invoice ) {
			$this->send_invoice_email( $subscription, $invoice );
		}
		if ( SubscriptionService::STATUS_TRIALING !== $subscription->status ) {
			return;
		}
		$this->send_for_subscription(
			$subscription,
			'subscription-trial-started',
			'trial-started:' . (string) $subscription->trial_ends_at,
			__( 'Open your dashboard', 'ecommerce-saas-manager' ),
			home_url( '/dashboard/' )
		);
	}

	/**
	 * Pending payment converted to a free trial: email the
	 * trial invoice ($0, or setup fee only) plus the
	 * trial-started email. Deduped per invoice / trial end, so
	 * the invoice-created hook never double-sends.
	 *
	 * @param object $subscription Subscription row.
	 * @param string $old_status   Previous status.
	 * @param string $new_status   New status.
	 */
	public function on_subscription_status_changed( $subscription, $old_status, $new_status ) {
		if ( ! $subscription
			|| SubscriptionService::STATUS_PENDING !== $old_status
			|| SubscriptionService::STATUS_TRIALING !== $new_status ) {
			return;
		}
		$invoice = $this->invoices->get_latest_for_subscription( (int) $subscription->id );
		if ( $invoice ) {
			$metadata = ! empty( $invoice->metadata_json ) ? json_decode( (string) $invoice->metadata_json, true ) : null;
			if ( ( is_array( $metadata ) && ! empty( $metadata['trial_started_from_pending'] ) )
				|| (float) $invoice->total <= 0 ) {
				$this->send_invoice_email( $subscription, $invoice );
			}
		}
		$this->send_for_subscription(
			$subscription,
			'subscription-trial-started',
			'trial-started:' . (string) $subscription->trial_ends_at,
			__( 'Open your dashboard', 'ecommerce-saas-manager' ),
			home_url( '/dashboard/' )
		);
	}

	/**
	 * Email one invoice to the owner: Pay invoice button while a
	 * balance is due, View invoice once paid / $0 trial.
	 *
	 * @param object $subscription Subscription row.
	 * @param object $invoice Invoice row.
	 * @return bool Sent.
	 */
	private function send_invoice_email( $subscription, $invoice ) {
		$due = 'paid' !== $invoice->status && (float) $invoice->amount_due > 0;
		return $this->send_for_subscription(
			$subscription,
			'invoice-issued',
			'invoice-issued:' . (int) $invoice->id,
			$due ? __( 'Pay invoice', 'ecommerce-saas-manager' ) : __( 'View invoice', 'ecommerce-saas-manager' ),
			$due ? $this->pay_url( $subscription ) : $this->invoice_url( $invoice ),
			$invoice
		);
	}

	/**
	 * Trial expired (renew now + Pay link) or payment failed.
	 *
	 * @param object $subscription Subscription row.
	 * @param array  $context Failure context (reason, ids).
	 */
	public function on_payment_failed( $subscription, $context = array() ) {
		if ( ! $subscription ) {
			return;
		}
		$reason = is_array( $context ) && isset( $context['reason'] ) ? (string) $context['reason'] : '';
		if ( 'trial_ended_without_payment' === $reason ) {
			$this->send_trial_expired( $subscription );
			return;
		}
		$this->send_for_subscription(
			$subscription,
			'payment-failed',
			'payment-failed:' . (int) $subscription->failed_payment_count . ':' . (string) $subscription->current_period_end,
			__( 'Pay now', 'ecommerce-saas-manager' ),
			$this->pay_url( $subscription )
		);
	}

	/**
	 * Trial expired renew email with signed Pay link.
	 *
	 * @param object $subscription Subscription row.
	 */
	public function send_trial_expired( $subscription ) {
		$this->send_for_subscription(
			$subscription,
			'trial-expired',
			'trial-expired:' . (string) $subscription->trial_ends_at,
			__( 'Renew now — pay securely', 'ecommerce-saas-manager' ),
			$this->pay_url( $subscription )
		);
	}

	/**
	 * Plan expired email (suspended after grace, or expired).
	 *
	 * @param object $subscription Subscription row.
	 */
	public function on_plan_expired( $subscription ) {
		if ( ! $subscription ) {
			return;
		}
		// A trial that never converted already got the
		// trial-expired renew email; do not stack a second one.
		if ( empty( $subscription->last_payment_at ) && ! empty( $subscription->trial_ends_at ) ) {
			return;
		}
		$this->send_for_subscription(
			$subscription,
			'plan-expired',
			'plan-expired:' . (string) $subscription->current_period_end,
			__( 'Renew now — pay securely', 'ecommerce-saas-manager' ),
			$this->pay_url( $subscription )
		);
	}

	/**
	 * Thank-you-for-payment email with invoice details/link.
	 *
	 * @param object $subscription Subscription row.
	 * @param int    $payment_id Local payment ID.
	 * @param int    $invoice_id Local invoice ID.
	 */
	public function on_payment_received( $subscription, $payment_id = 0, $invoice_id = 0 ) {
		if ( ! $subscription ) {
			return;
		}
		$invoice = $invoice_id ? $this->invoices->get( absint( $invoice_id ) ) : null;
		if ( ! $invoice ) {
			// Stripe payment_intent / checkout events can land
			// before the invoice record is synced; the open
			// signup/renewal invoice carries the right number
			// and total for the thank-you email.
			$invoice = $this->invoices->get_latest_for_subscription( (int) $subscription->id );
		}
		$keys = self::payment_received_dedupe_keys( (int) $payment_id, $invoice ? (int) $invoice->id : 0 );
		foreach ( $keys as $key ) {
			if ( $this->already_sent( $subscription, $key ) ) {
				return;
			}
		}
		// Paid plan with no website yet (plan-only signup): the
		// thank-you email takes them straight to Create website —
		// the paid subscription is reused there automatically,
		// no manual configuration or second payment.
		$metadata           = ! empty( $subscription->metadata_json ) ? json_decode( $subscription->metadata_json, true ) : array();
		$pending_onboarding = is_array( $metadata ) && ! empty( $metadata['pending_onboarding'] );
		$needs_website      = empty( $subscription->store_id ) && ! $pending_onboarding;
		$sent               = $this->send_for_subscription(
			$subscription,
			'payment-received',
			$keys[0],
			$needs_website ? __( 'Create your website', 'ecommerce-saas-manager' ) : __( 'View invoice', 'ecommerce-saas-manager' ),
			$needs_website ? home_url( '/dashboard/?section=add-website' ) : $this->invoice_url( $invoice ),
			$invoice
		);
		if ( $sent ) {
			// Mark every alias key so a later Stripe event for
			// the same payment (invoice after payment_intent,
			// checkout return after webhook, reconcile) can
			// never send a second thank-you.
			foreach ( array_slice( $keys, 1 ) as $key ) {
				$this->mark_sent( $subscription, $key );
			}
		}
	}

	/**
	 * Dedupe keys for one payment's thank-you email, primary
	 * first. Pure function (unit-testable): payment and invoice
	 * aliases cover every Stripe event order.
	 *
	 * @param int $payment_id Local payment ID.
	 * @param int $invoice_id Local invoice ID.
	 * @return string[]
	 */
	public static function payment_received_dedupe_keys( $payment_id, $invoice_id ) {
		$keys = array();
		if ( $payment_id > 0 ) {
			$keys[] = 'payment-received:payment-' . (int) $payment_id;
		}
		if ( $invoice_id > 0 ) {
			$keys[] = 'payment-received:invoice-' . (int) $invoice_id;
		}
		return $keys ? $keys : array( 'payment-received:payment-0' );
	}

	/**
	 * Manual payment recorded -> same thank-you email.
	 *
	 * @param int    $payment_id Local payment ID.
	 * @param object $subscription Updated subscription row.
	 */
	public function on_manual_payment( $payment_id, $subscription ) {
		if ( ! $subscription ) {
			return;
		}
		$invoice = $this->invoices->get_open_for_subscription( (int) $subscription->id );
		$this->on_payment_received( $subscription, (int) $payment_id, $invoice ? (int) $invoice->id : 0 );
	}

	/**
	 * Invoice issued email for unpaid invoices with a balance.
	 *
	 * @param int    $invoice_id Invoice ID.
	 * @param object $subscription Subscription row.
	 */
	public function on_invoice_created( $invoice_id, $subscription ) {
		if ( ! $subscription ) {
			return;
		}
		$invoice = $this->invoices->get( absint( $invoice_id ) );
		if ( ! $invoice || 'paid' === $invoice->status || (float) $invoice->amount_due <= 0 ) {
			return;
		}
		$this->send_invoice_email( $subscription, $invoice );
	}

	/**
	 * Daily cron checks: trial expiring soon, plan finishing
	 * soon (renew reminder), plus catch-up trial-expired /
	 * plan-expired for recent expiries that predate SMTP setup.
	 * Dedupe makes re-runs safe.
	 *
	 * @return int Emails sent.
	 */
	public function run_daily_checks() {
		$sent = 0;
		$now  = time();
		$soon = $now + ( 3 * DAY_IN_SECONDS );

		foreach ( $this->subscriptions->list_subscriptions( array( 'status' => 'trialing', 'limit' => 500 ) ) as $subscription ) {
			if ( empty( $subscription->trial_ends_at ) ) {
				continue;
			}
			$ends = strtotime( $subscription->trial_ends_at );
			if ( $ends > $now && $ends <= $soon ) {
				if ( $this->send_for_subscription(
					$subscription,
					'trial-ending-soon',
					'trial-ending-soon:' . (string) $subscription->trial_ends_at,
					__( 'Renew now — pay securely', 'ecommerce-saas-manager' ),
					$this->pay_url( $subscription )
				) ) {
					$sent++;
				}
			}
		}

		foreach ( $this->subscriptions->list_subscriptions( array( 'status' => 'active', 'limit' => 500 ) ) as $subscription ) {
			if ( empty( $subscription->current_period_end ) || 'free' === $subscription->provider ) {
				continue;
			}
			$ends = strtotime( $subscription->current_period_end );
			if ( $ends > $now && $ends <= $soon ) {
				if ( $this->send_for_subscription(
					$subscription,
					'renewal-reminder',
					'renewal-reminder:' . (string) $subscription->current_period_end,
					__( 'Renew now', 'ecommerce-saas-manager' ),
					home_url( '/dashboard/?section=subscriptions' )
				) ) {
					$sent++;
				}
			}
		}

		// Catch-up: trial ended in the last 14 days, still unpaid.
		foreach ( array( 'past_due', 'suspended', 'expired' ) as $status ) {
			foreach ( $this->subscriptions->list_subscriptions( array( 'status' => $status, 'limit' => 500 ) ) as $subscription ) {
				if ( ! empty( $subscription->last_payment_at ) || empty( $subscription->trial_ends_at ) ) {
					continue;
				}
				$ends = strtotime( $subscription->trial_ends_at );
				if ( $ends <= $now && $ends >= $now - ( 14 * DAY_IN_SECONDS ) ) {
					$before = $this->already_sent( $subscription, 'trial-expired:' . (string) $subscription->trial_ends_at );
					$this->send_trial_expired( $subscription );
					if ( ! $before ) {
						$sent++;
					}
				}
			}
		}

		return $sent;
	}

	// -----------------------------------------------------------------
	// Sending helpers.
	// -----------------------------------------------------------------

	/**
	 * Signed Pay link for emails: opens Stripe Checkout for this
	 * subscription (14-day signed token, no login needed — the
	 * payment still goes to the owner's plan).
	 *
	 * @param object $subscription Subscription row.
	 * @return string
	 */
	public function pay_url( $subscription ) {
		$expires = time() + ( 14 * DAY_IN_SECONDS );
		return add_query_arg(
			array(
				'esm_pay_subscription' => (int) $subscription->id,
				'esm_pay_expires'      => $expires,
				'esm_pay_token'        => SubscriptionService::pay_link_token( $subscription, $expires ),
			),
			home_url( '/dashboard/' )
		);
	}

	/**
	 * Invoice link: Stripe hosted invoice when available, else
	 * the owner dashboard billing section.
	 *
	 * @param object|null $invoice Invoice row.
	 * @return string
	 */
	private function invoice_url( $invoice ) {
		if ( $invoice && ! empty( $invoice->provider_hosted_url ) ) {
			return $invoice->provider_hosted_url;
		}
		return home_url( '/dashboard/?section=billing' );
	}

	/**
	 * Send a template to a subscription owner with dedupe.
	 *
	 * @param object      $subscription Subscription row.
	 * @param string      $key Template key.
	 * @param string      $dedupe Dedupe key.
	 * @param string      $cta_label Button label.
	 * @param string      $cta_url Button URL.
	 * @param object|null $invoice Invoice row (optional).
	 * @return bool Sent.
	 */
	private function send_for_subscription( $subscription, $key, $dedupe, $cta_label, $cta_url, $invoice = null ) {
		$user = get_userdata( (int) $subscription->owner_id );
		if ( ! $user || $this->already_sent( $subscription, $dedupe ) ) {
			return false;
		}
		$sent = $this->send_template(
			$key,
			$user->user_email,
			$this->subscription_placeholders( $user, $subscription, null, $invoice ),
			$cta_label,
			$cta_url,
			array(
				'owner_id'        => (int) $subscription->owner_id,
				'subscription_id' => (int) $subscription->id,
			)
		);
		if ( $sent ) {
			$this->mark_sent( $subscription, $dedupe );
		}
		return $sent;
	}

	/**
	 * Whether this dedupe key was already emailed.
	 *
	 * @param object $subscription Subscription row.
	 * @param string $dedupe Dedupe key.
	 * @return bool
	 */
	private function already_sent( $subscription, $dedupe ) {
		// Re-read: callers often hold a row fetched before an
		// earlier hook in the same request marked a send (e.g.
		// invoice-created then subscription-created at signup).
		$fresh    = $this->subscriptions->get( (int) $subscription->id );
		$metadata = $fresh && ! empty( $fresh->metadata_json )
			? json_decode( $fresh->metadata_json, true )
			: ( ! empty( $subscription->metadata_json ) ? json_decode( $subscription->metadata_json, true ) : array() );
		return is_array( $metadata )
			&& isset( $metadata['notifications_sent'][ $dedupe ] );
	}

	/**
	 * Record a sent notification in subscription metadata.
	 *
	 * @param object $subscription Subscription row.
	 * @param string $dedupe Dedupe key.
	 */
	private function mark_sent( $subscription, $dedupe ) {
		$fresh    = $this->subscriptions->get( (int) $subscription->id );
		$metadata = $fresh && ! empty( $fresh->metadata_json ) ? json_decode( $fresh->metadata_json, true ) : array();
		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}
		if ( ! isset( $metadata['notifications_sent'] ) || ! is_array( $metadata['notifications_sent'] ) ) {
			$metadata['notifications_sent'] = array();
		}
		$metadata['notifications_sent'][ $dedupe ] = current_time( 'mysql' );
		$this->subscriptions->update(
			(int) $subscription->id,
			array( 'metadata_json' => wp_json_encode( $metadata ) )
		);
	}

	/**
	 * Placeholders shared by every email.
	 *
	 * @param object $user Owner user.
	 * @return array<string,string>
	 */
	private function base_placeholders( $user ) {
		$name = $user && ! empty( $user->display_name ) ? $user->display_name : __( 'there', 'ecommerce-saas-manager' );
		return array(
			'owner_name'    => $name,
			'name'          => $name,
			'site_name'     => EmailWrapper::site_name(),
			'store_name'    => '',
			'store_url'     => home_url( '/' ),
			'plan_name'     => '',
			'amount'        => '',
			'currency'      => '',
			'billing_cycle' => '',
			'trial_ends_at' => '',
			'expires_at'    => '',
			'pay_url'       => home_url( '/dashboard/?section=subscriptions' ),
			'dashboard_url' => home_url( '/dashboard/' ),
			'invoice_number' => '',
			'invoice_total' => '',
			'invoice_status' => '',
			'invoice_url'   => home_url( '/dashboard/?section=billing' ),
			'create_website_url' => home_url( '/dashboard/?section=add-website' ),
		);
	}

	/**
	 * Placeholders for a subscription (and optional store/invoice).
	 *
	 * @param object      $user Owner user.
	 * @param object|null $subscription Subscription row.
	 * @param object|null $store Store row.
	 * @param object|null $invoice Invoice row.
	 * @return array<string,string>
	 */
	private function subscription_placeholders( $user, $subscription, $store = null, $invoice = null ) {
		$values = $this->base_placeholders( $user );

		if ( $subscription ) {
			$plan = $this->plans->get_plan( (int) $subscription->plan_id );
			$values['plan_name']     = $plan ? $plan->name : '';
			$values['amount']        = number_format_i18n( (float) $subscription->amount, 2 );
			$values['currency']      = (string) $subscription->currency;
			$values['billing_cycle'] = (string) $subscription->billing_cycle;
			$values['trial_ends_at'] = $this->format_date( $subscription->trial_ends_at );
			$values['expires_at']    = $this->format_date(
				! empty( $subscription->current_period_end ) ? $subscription->current_period_end : $subscription->expires_at
			);
			$values['pay_url']       = $this->pay_url( $subscription );
			if ( ! $store && ! empty( $subscription->store_id ) ) {
				$store = $this->stores->get_store( (int) $subscription->store_id );
			}
		}
		if ( $store ) {
			$values['store_name'] = isset( $store->name ) ? (string) $store->name : '';
			if ( ! empty( $store->blog_id ) ) {
				$values['store_url'] = get_site_url( (int) $store->blog_id, '/' );
			} elseif ( ! empty( $store->subdomain ) && is_multisite() ) {
				$network            = get_network();
				$values['store_url'] = 'https://' . $store->subdomain . '.' . $network->domain . '/';
			}
		}
		if ( $invoice ) {
			$values['invoice_number'] = isset( $invoice->invoice_number ) && $invoice->invoice_number
				? (string) $invoice->invoice_number : '#' . (int) $invoice->id;
			$values['invoice_total']  = number_format_i18n( (float) $invoice->total, 2 ) . ' ' . (string) $invoice->currency;
			$values['invoice_status'] = ucfirst( (string) $invoice->status );
			$values['invoice_url']    = $this->invoice_url( $invoice );
			$values['amount']         = number_format_i18n( (float) $invoice->total, 2 );
			$values['currency']       = (string) $invoice->currency;
		}
		return $values;
	}

	/**
	 * Human date for emails.
	 *
	 * @param string|null $datetime MySQL datetime.
	 * @return string
	 */
	private function format_date( $datetime ) {
		if ( empty( $datetime ) ) {
			return '';
		}
		$timestamp = strtotime( (string) $datetime );
		return $timestamp ? date_i18n( get_option( 'date_format', 'F j, Y' ), $timestamp ) : (string) $datetime;
	}

	/**
	 * Built-in subject/body per template key, used when the
	 * stored template body is empty or the template was deleted.
	 * Bodies support the same {{placeholders}}.
	 *
	 * @return array<string,array{subject:string,body:string}>
	 */
	public static function default_copy() {
		return array(
			'welcome' => array(
				'subject' => 'Welcome to {{site_name}} — your account is ready',
				'body'    => "Hi {{owner_name}},\n\nYour {{site_name}} account is created. Now create your ecommerce website in a few minutes — pick a design, add products, and start selling.\n\nYour dashboard is always at {{dashboard_url}}",
			),
			'store-ready' => array(
				'subject' => 'Your website {{store_name}} is live',
				'body'    => "Hi {{owner_name}},\n\nGreat news — your website {{store_name}} is created and live at {{store_url}}\n\nPlan: {{plan_name}}. Open your dashboard to manage products, orders and settings: {{dashboard_url}}",
			),
			'subscription-trial-started' => array(
				'subject' => 'Your {{plan_name}} free trial has started',
				'body'    => "Hi {{owner_name}},\n\nYour free trial for the {{plan_name}} plan has started. It ends on {{trial_ends_at}}.\n\nAfter the trial, renew for {{amount}} {{currency}} ({{billing_cycle}}) to keep your website live. We will remind you before it ends.",
			),
			'trial-ending-soon' => array(
				'subject' => 'Your trial ends on {{trial_ends_at}} — renew now',
				'body'    => "Hi {{owner_name}},\n\nYour {{plan_name}} free trial is finishing soon — it ends on {{trial_ends_at}}.\n\nRenew now for {{amount}} {{currency}} ({{billing_cycle}}) so your website stays live without interruption. Pay securely here: {{pay_url}}",
			),
			'trial-expired' => array(
				'subject' => 'Your trial has expired — renew to keep your website live',
				'body'    => "Hi {{owner_name}},\n\nYour {{plan_name}} free trial expired on {{trial_ends_at}}. Your website is saved, but please renew now to keep it live.\n\nRenew for {{amount}} {{currency}} ({{billing_cycle}}) — pay securely here: {{pay_url}}",
			),
			'renewal-reminder' => array(
				'subject' => 'Your {{plan_name}} plan finishes on {{expires_at}} — renew now',
				'body'    => "Hi {{owner_name}},\n\nYour {{plan_name}} plan is finishing soon — the current period ends on {{expires_at}}.\n\nRenew now for {{amount}} {{currency}} ({{billing_cycle}}) to keep your website live: {{pay_url}}",
			),
			'plan-expired' => array(
				'subject' => 'Your {{plan_name}} plan has expired — renew now',
				'body'    => "Hi {{owner_name}},\n\nYour {{plan_name}} plan expired on {{expires_at}}. Your website and data are saved — renew now to bring it back live.\n\nRenew for {{amount}} {{currency}} ({{billing_cycle}}): {{pay_url}}",
			),
			'payment-received' => array(
				'subject' => 'Thank you for your payment — invoice {{invoice_number}}',
				'body'    => "Hi {{owner_name}},\n\nThank you for your payment! We received {{amount}} {{currency}} for your {{plan_name}} plan.\n\nInvoice: {{invoice_number}}\nTotal: {{invoice_total}}\nView your invoice: {{invoice_url}}\n\nYour plan is active until {{expires_at}} — no further setup is needed. If you have not created your website yet, create it here: {{create_website_url}}\n\nManage everything in your dashboard: {{dashboard_url}}",
			),
			'invoice-issued' => array(
				'subject' => 'Your {{plan_name}} invoice {{invoice_number}} — {{invoice_total}}',
				'body'    => "Hi {{owner_name}},\n\nThank you for signing up for the {{plan_name}} plan. Here is your invoice.\n\nInvoice: {{invoice_number}}\nInvoice total: {{invoice_total}}\nStatus: {{invoice_status}}\nView invoice: {{invoice_url}}\n\nYour dashboard is always at {{dashboard_url}}",
			),
			'payment-failed' => array(
				'subject' => 'Payment failed — action needed for your {{plan_name}} plan',
				'body'    => "Hi {{owner_name}},\n\nWe could not collect {{amount}} {{currency}} for your {{plan_name}} plan. Please pay now to keep your website live: {{pay_url}}\n\nIf you already paid, you can ignore this email.",
			),
		);
	}

	/**
	 * Find a stored email template by key.
	 *
	 * @param string $key Template key.
	 * @return array|null Template row, null when missing.
	 */
	private function find_template( $key ) {
		$templates = get_site_option( EmailTemplatesAdminPage::OPTION, array() );
		if ( ! is_array( $templates ) ) {
			return null;
		}
		foreach ( $templates as $template ) {
			if ( is_array( $template )
				&& isset( $template['channel'], $template['key'] )
				&& 'email' === $template['channel']
				&& $key === $template['key'] ) {
				return $template;
			}
		}
		return null;
	}

	/**
	 * Render + send one template as branded HTML email.
	 *
	 * @param string $key Template key.
	 * @param string $to Recipient email.
	 * @param array  $placeholders Placeholder values.
	 * @param string $cta_label Button label.
	 * @param string $cta_url Button URL.
	 * @return bool Sent.
	 */
	private function send_template( $key, $to, $placeholders, $cta_label, $cta_url, $log_context = array() ) {
		$to = sanitize_email( (string) $to );
		if ( '' === $to || ! is_email( $to ) ) {
			return false;
		}
		$template = $this->find_template( $key );
		if ( $template && empty( $template['is_active'] ) ) {
			return false; // Admin turned this template off.
		}
		$defaults = self::default_copy();
		$fallback = isset( $defaults[ $key ] ) ? $defaults[ $key ] : array( 'subject' => '{{site_name}}', 'body' => '' );

		$subject = $template && '' !== trim( (string) $template['subject'] )
			? (string) $template['subject'] : $fallback['subject'];
		$body    = $template && '' !== trim( (string) $template['body'] )
			? (string) $template['body'] : $fallback['body'];

		$subject = $this->replace_placeholders( $subject, $placeholders );
		$body    = $this->replace_placeholders( $body, $placeholders );

		$html = $this->wrap_html( $subject, $body, $cta_label, $cta_url, $placeholders );

		$this->last_error = '';
		add_action( 'wp_mail_failed', array( $this, 'capture_mail_failure' ) );
		$sent = wp_mail(
			$to,
			$subject,
			$html,
			array( 'Content-Type: text/html; charset=UTF-8' )
		);
		remove_action( 'wp_mail_failed', array( $this, 'capture_mail_failure' ) );

		// Email log (System Manager > Logs): to/subject/template/
		// status/error + everything needed for a safe resend.
		// The signed Pay token itself is never logged; resend
		// regenerates a fresh Pay link from subscription_id.
		if ( $this->logger ) {
			$stored_placeholders = $placeholders;
			unset( $stored_placeholders['pay_url'] );
			// Exact body for the Logs email-content popup; the
			// signed Pay link itself is never stored.
			$stored_body = $body;
			if ( ! empty( $placeholders['pay_url'] ) ) {
				$stored_body = str_replace( (string) $placeholders['pay_url'], home_url( '/dashboard/?section=subscriptions' ), $stored_body );
			}
			$this->logger->log(
				$sent ? Logger::INFO : Logger::ERROR,
				$sent ? 'email.sent' : 'email.failed',
				$subject,
				array_merge(
					(array) $log_context,
					array(
						'to'           => $to,
						'subject'      => $subject,
						'template'     => $key,
						'body'         => $stored_body,
						'status'       => $sent ? 'sent' : 'failed',
						'transport'    => SmtpService::transport_label(),
						'error'        => $sent ? '' : $this->last_error,
						'placeholders' => $stored_placeholders,
						'cta_label'    => (string) $cta_label,
						'cta_is_pay'   => isset( $placeholders['pay_url'] ) && $cta_url === $placeholders['pay_url'] ? 1 : 0,
						'cta_url'      => isset( $placeholders['pay_url'] ) && $cta_url === $placeholders['pay_url'] ? '' : (string) $cta_url,
					)
				)
			);
		}
		return (bool) $sent;
	}

	/**
	 * Capture a wp_mail failure for the email log.
	 *
	 * @param WP_Error $error Mail error.
	 */
	public function capture_mail_failure( $error ) {
		if ( is_wp_error( $error ) ) {
			$this->last_error = $error->get_error_message();
		}
	}

	/**
	 * Email content for the Logs popup: subject + branded HTML.
	 * New logs carry the exact stored body; older logs (before
	 * v1.20.127) are reconstructed from the current template +
	 * logged placeholders, flagged via 'reconstructed'.
	 *
	 * @param array $context Logged email context.
	 * @return array{subject:string,body:string,html:string,reconstructed:bool}
	 */
	public function render_from_log( $context ) {
		$context       = is_array( $context ) ? $context : array();
		$key           = isset( $context['template'] ) ? sanitize_key( $context['template'] ) : '';
		$subject       = isset( $context['subject'] ) ? (string) $context['subject'] : '';
		$body          = isset( $context['body'] ) ? (string) $context['body'] : '';
		$reconstructed = false;
		if ( '' === trim( $body ) ) {
			$reconstructed = true;
			if ( 'smtp-test' === $key ) {
				$body = __( "This is a test email from your platform SMTP settings.\n\nIf you received it, sitewide email sending works: trial, plan expiry and payment emails will use the same sender.", 'ecommerce-saas-manager' );
			} else {
				$template     = $this->find_template( $key );
				$defaults     = self::default_copy();
				$fallback     = isset( $defaults[ $key ] ) ? $defaults[ $key ] : array( 'subject' => '', 'body' => '' );
				$raw_body     = $template && '' !== trim( (string) $template['body'] ) ? (string) $template['body'] : $fallback['body'];
				$placeholders = isset( $context['placeholders'] ) && is_array( $context['placeholders'] ) ? $context['placeholders'] : array();
				if ( empty( $placeholders['pay_url'] ) ) {
					$placeholders['pay_url'] = home_url( '/dashboard/?section=subscriptions' );
				}
				$body = $this->replace_placeholders( $raw_body, $placeholders );
				if ( '' === $subject ) {
					$raw_subject = $template && '' !== trim( (string) $template['subject'] ) ? (string) $template['subject'] : $fallback['subject'];
					$subject     = $this->replace_placeholders( $raw_subject, $placeholders );
				}
			}
		}
		$cta_label    = isset( $context['cta_label'] ) ? (string) $context['cta_label'] : '';
		$cta_url      = isset( $context['cta_url'] ) ? (string) $context['cta_url'] : '';
		$placeholders = isset( $context['placeholders'] ) && is_array( $context['placeholders'] ) ? $context['placeholders'] : array();
		return array(
			'subject'       => $subject,
			'body'          => $body,
			'html'          => $this->wrap_html( $subject, $body, $cta_label, $cta_url, $placeholders ),
			'reconstructed' => $reconstructed,
		);
	}

	/**
	 * Resend a failed email from its log context (Logs page
	 * Resend button). Re-renders the current template with the
	 * logged placeholders and a fresh signed Pay link.
	 *
	 * @param array $context Logged email context.
	 * @return bool Sent.
	 */
	public function resend_from_log( $context ) {
		if ( ! is_array( $context ) || empty( $context['template'] ) || empty( $context['to'] ) ) {
			return false;
		}
		$placeholders = isset( $context['placeholders'] ) && is_array( $context['placeholders'] )
			? $context['placeholders'] : array();
		$cta_url      = isset( $context['cta_url'] ) ? (string) $context['cta_url'] : '';
		if ( ! empty( $context['subscription_id'] ) ) {
			$subscription = $this->subscriptions->get( absint( $context['subscription_id'] ) );
			if ( $subscription ) {
				$placeholders['pay_url'] = $this->pay_url( $subscription );
				if ( ! empty( $context['cta_is_pay'] ) ) {
					$cta_url = $placeholders['pay_url'];
				}
			}
		}
		if ( empty( $placeholders['pay_url'] ) ) {
			$placeholders['pay_url'] = home_url( '/dashboard/?section=subscriptions' );
		}
		return $this->send_template(
			sanitize_key( $context['template'] ),
			sanitize_email( $context['to'] ),
			$placeholders,
			isset( $context['cta_label'] ) ? (string) $context['cta_label'] : '',
			$cta_url,
			array(
				'owner_id'        => isset( $context['owner_id'] ) ? absint( $context['owner_id'] ) : 0,
				'subscription_id' => isset( $context['subscription_id'] ) ? absint( $context['subscription_id'] ) : 0,
				'resent'          => 1,
			)
		);
	}

	/**
	 * Replace {{placeholders}} with values.
	 *
	 * @param string $text Text with placeholders.
	 * @param array  $placeholders Values.
	 * @return string
	 */
	private function replace_placeholders( $text, $placeholders ) {
		foreach ( $placeholders as $name => $value ) {
			$text = str_replace( '{{' . $name . '}}', (string) $value, $text );
		}
		return $text;
	}

	/**
	 * Branded HTML email via the general EmailWrapper
	 * (platform logo header, body, CTA, footer).
	 *
	 * @param string $subject Subject (heading).
	 * @param string $body Body after placeholder replacement.
	 * @param string $cta_label Button label.
	 * @param string $cta_url Button URL.
	 * @param array  $placeholders Placeholder values.
	 * @return string HTML email.
	 */
	private function wrap_html( $subject, $body, $cta_label, $cta_url, $placeholders ) {
		$site_name = isset( $placeholders['site_name'] ) ? (string) $placeholders['site_name'] : '';
		return EmailWrapper::wrap( $subject, $body, $cta_label, $cta_url, $site_name );
	}

}
