<?php
/**
 * Subscriptions admin page (Network Admin > eCommerce SaaS Manager
 * > Subscriptions), spec section 13.
 *
 * List with status/provider/renewal filters, detail view with items
 * and history, create form, and lifecycle actions (cancel, resume,
 * extend, change plan/cycle, apply coupon). POST handling runs on
 * admin_init with nonce + capability checks (PRG pattern).
 *
 * @package EcommerceSaasManager\Modules\Subscriptions
 */

namespace EcommerceSaasManager\Modules\Subscriptions;

use EcommerceSaasManager\Modules\Invoices\InvoicesAdminPage;
use EcommerceSaasManager\Modules\Payments\BillingAdminTrait;
use EcommerceSaasManager\Modules\Payments\PaymentsAdminPage;
use EcommerceSaasManager\Modules\Plans\PlanCatalog;
use EcommerceSaasManager\Modules\Plans\PlansAdminPage;
use EcommerceSaasManager\Modules\Plans\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subscriptions admin page.
 */
class SubscriptionsAdminPage {

	use BillingAdminTrait;

	const PAGE_SLUG = 'saas-subscriptions';

	/**
	 * Subscription service.
	 *
	 * @var SubscriptionService
	 */
	private $service;

	/**
	 * Plan repository.
	 *
	 * @var PlanRepository
	 */
	private $plans;

	/**
	 * Stripe service (optional, for Checkout links).
	 *
	 * @var object|null
	 */
	private $stripe;

	/**
	 * Payments page (tab, v1.20.108).
	 *
	 * @var PaymentsAdminPage|null
	 */
	private $payments;

	/**
	 * Invoices page (tab, v1.20.108).
	 *
	 * @var InvoicesAdminPage|null
	 */
	private $invoices;

	/**
	 * Plans page (tab, v1.20.112).
	 *
	 * @var PlansAdminPage|null
	 */
	private $plans_admin;

	/**
	 * Constructor.
	 *
	 * @param SubscriptionService $service Subscription service.
	 * @param PlanRepository      $plans Plan repository.
	 * @param object|null         $stripe Stripe service.
	 * @param PaymentsAdminPage|null $payments Payments tab page.
	 * @param InvoicesAdminPage|null $invoices Invoices tab page.
	 * @param PlansAdminPage|null    $plans_admin Plans tab page.
	 */
	public function __construct( SubscriptionService $service, PlanRepository $plans, $stripe = null, $payments = null, $invoices = null, $plans_admin = null ) {
		$this->service     = $service;
		$this->plans       = $plans;
		$this->stripe      = $stripe;
		$this->payments    = $payments;
		$this->invoices    = $invoices;
		$this->plans_admin = $plans_admin;
	}

	/**
	 * Admin URL for this page.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg(
			array_merge( array( 'page' => self::PAGE_SLUG ), $args ),
			network_admin_url( 'admin.php' )
		);
	}

	/**
	 * Handle subscription POST actions on admin_init.
	 */
	public function handle_actions() {
		if ( ! isset( $_REQUEST['page'] ) || self::PAGE_SLUG !== sanitize_key( wp_unslash( $_REQUEST['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
			return;
		}
		if ( empty( $_POST['esm_subscription_action'] ) ) {
			return;
		}
		$this->require_billing_manager();

		$action          = sanitize_key( wp_unslash( $_POST['esm_subscription_action'] ) );
		$subscription_id = isset( $_POST['subscription_id'] ) ? absint( $_POST['subscription_id'] ) : 0;
		check_admin_referer( 'esm_subscription_' . $action . '_' . $subscription_id );

		if ( 'create' === $action ) {
			$result = $this->service->create_subscription(
				array(
					'owner_id'      => isset( $_POST['owner_id'] ) ? absint( $_POST['owner_id'] ) : 0,
					'plan_id'       => isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0,
					'billing_cycle' => isset( $_POST['billing_cycle'] ) ? sanitize_key( wp_unslash( $_POST['billing_cycle'] ) ) : 'monthly',
					'provider'      => isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'manual',
					'coupon_code'   => isset( $_POST['coupon_code'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) : '',
					'use_trial'     => ! empty( $_POST['use_trial'] ),
				)
			);
			if ( is_wp_error( $result ) ) {
				$this->redirect_with_notice( self::url(), true, $result->get_error_message() );
			}

			$message = __( 'Subscription created.', 'ecommerce-saas-manager' );
			if ( 'stripe' === $result->provider && $this->stripe ) {
				$checkout = $this->stripe->create_checkout_session( $result );
				if ( is_wp_error( $checkout ) ) {
					$message = sprintf(
						/* translators: %s: error message */
						__( 'Subscription created as pending, but the Stripe Checkout session failed: %s', 'ecommerce-saas-manager' ),
						$checkout->get_error_message()
					);
				} elseif ( ! empty( $checkout['checkout_url'] ) ) {
					$message = sprintf(
						/* translators: %s: checkout URL */
						__( 'Subscription created as pending. Send the owner this Stripe Checkout link: %s', 'ecommerce-saas-manager' ),
						$checkout['checkout_url']
					);
				}
			}
			$this->redirect_with_notice(
				self::url( array( 'subscription_id' => (int) $result->id ) ),
				false,
				$message
			);
		}

		$detail_url = self::url( array( 'subscription_id' => $subscription_id ) );

		switch ( $action ) {
			case 'cancel_now':
				$result  = $this->service->cancel( $subscription_id, false );
				$message = __( 'Subscription cancelled.', 'ecommerce-saas-manager' );
				break;
			case 'cancel_period_end':
				$result  = $this->service->cancel( $subscription_id, true );
				$message = __( 'Cancellation scheduled at period end.', 'ecommerce-saas-manager' );
				break;
			case 'resume':
				$result  = $this->service->resume( $subscription_id );
				$message = __( 'Subscription resumed.', 'ecommerce-saas-manager' );
				break;
			case 'extend':
				$days    = isset( $_POST['extend_days'] ) ? absint( $_POST['extend_days'] ) : 0;
				$result  = $this->service->extend( $subscription_id, $days );
				$message = __( 'Subscription extended.', 'ecommerce-saas-manager' );
				break;
			case 'change_plan':
				$result = $this->service->change_plan(
					$subscription_id,
					isset( $_POST['new_plan_id'] ) ? absint( $_POST['new_plan_id'] ) : 0,
					isset( $_POST['new_cycle'] ) ? sanitize_key( wp_unslash( $_POST['new_cycle'] ) ) : ''
				);
				$message = __( 'Plan changed. Proration was recorded.', 'ecommerce-saas-manager' );
				break;
			case 'apply_coupon':
				$result  = $this->service->apply_coupon(
					$subscription_id,
					isset( $_POST['coupon_code'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) : ''
				);
				$message = __( 'Coupon applied.', 'ecommerce-saas-manager' );
				break;
			default:
				return;
		}

		$this->redirect_with_notice(
			$detail_url,
			is_wp_error( $result ),
			is_wp_error( $result ) ? $result->get_error_message() : $message
		);
	}

	/**
	 * Render list or detail.
	 */
	public function render() {
		$this->require_billing_manager();

		// Payments, Invoices and Plans are tabs here, not
		// left-menu pages (v1.20.108/v1.20.112):
		// Subscriptions | Payments | Invoices | Plans.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'subscriptions'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		if ( ! in_array( $tab, array( 'subscriptions', 'payments', 'invoices', 'plans' ), true ) ) {
			$tab = 'subscriptions';
		}
		$subscription_id = isset( $_GET['subscription_id'] ) ? absint( $_GET['subscription_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( $subscription_id > 0 && 'subscriptions' === $tab ) {
			// Detail keeps its own heading; tabs stay on top.
			echo '<div class="wrap esm-subscriptions" data-esm-noun="subscriptions">';
			echo '<h1>' . esc_html__( 'Subscriptions', 'ecommerce-saas-manager' ) . '</h1>';
			$this->render_tabs( $tab );
			$this->render_detail( $subscription_id );
			echo '</div>';
			return;
		}

		$nouns = array(
			'subscriptions' => array( 'subscriptions', '+ Sub' ),
			'payments'      => array( 'payments', '+ Pay' ),
			'invoices'      => array( 'invoices', '' ),
			'plans'         => array( 'plans', '+ Plan' ),
		);
		printf(
			'<div class="wrap esm-%s" data-esm-noun="%s"%s>',
			esc_attr( $tab ),
			esc_attr( $nouns[ $tab ][0] ),
			'' !== $nouns[ $tab ][1] ? ' data-esm-add-label="' . esc_attr( $nouns[ $tab ][1] ) . '"' : ''
		);
		echo '<h1>' . esc_html__( 'Subscriptions', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_tabs( $tab );
		$this->render_notice();

		if ( 'payments' === $tab ) {
			if ( $this->payments ) {
				$this->payments->render_tab();
			} else {
				echo '<p>' . esc_html__( 'Payments are unavailable.', 'ecommerce-saas-manager' ) . '</p>';
			}
		} elseif ( 'invoices' === $tab ) {
			if ( $this->invoices ) {
				$this->invoices->render_tab();
			} else {
				echo '<p>' . esc_html__( 'Invoices are unavailable.', 'ecommerce-saas-manager' ) . '</p>';
			}
		} elseif ( 'plans' === $tab ) {
			if ( $this->plans_admin ) {
				$this->plans_admin->render_tab();
			} else {
				echo '<p>' . esc_html__( 'Plans are unavailable.', 'ecommerce-saas-manager' ) . '</p>';
			}
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	/**
	 * Tab row: Subscriptions | Payments | Invoices | Plans.
	 *
	 * @param string $tab Active tab key.
	 */
	private function render_tabs( $tab ) {
		$tabs = array(
			'subscriptions' => __( 'Subscriptions', 'ecommerce-saas-manager' ),
			'payments'      => __( 'Payments', 'ecommerce-saas-manager' ),
			'invoices'      => __( 'Invoices', 'ecommerce-saas-manager' ),
			'plans'         => __( 'Plans', 'ecommerce-saas-manager' ),
		);
		echo '<nav class="esm-onboarding-tabs" aria-label="' . esc_attr__( 'Subscriptions tabs', 'ecommerce-saas-manager' ) . '">';
		foreach ( $tabs as $tab_key => $tab_label ) {
			printf(
				'<a class="esm-onboarding-tab%s" href="%s"%s>%s</a>',
				$tab_key === $tab ? ' is-active' : '',
				esc_url( self::url( 'subscriptions' === $tab_key ? array() : array( 'tab' => $tab_key ) ) ),
				$tab_key === $tab ? ' aria-current="page"' : '',
				esc_html( $tab_label )
			);
		}
		echo '</nav>';
	}

	/**
	 * Render the subscriptions list + create form.
	 */
	private function render_list() {
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$renewals = ! empty( $_GET['renewals'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$args = array( 'limit' => 200 );
		if ( in_array( $status, SubscriptionService::statuses(), true ) ) {
			$args['status'] = $status;
		}
		if ( in_array( $provider, array( 'stripe', 'manual', 'free' ), true ) ) {
			$args['provider'] = $provider;
		}
		if ( $renewals ) {
			$args['renewals_within_days'] = 30;
		}

		$subscriptions = $this->service->repository()->list_subscriptions( $args );
		$counts        = $this->service->repository()->count_by_status();
		$plans         = $this->plans->get_plans();
		$plan_names    = array();
		foreach ( $plans as $plan ) {
			$plan_names[ (int) $plan->id ] = $plan->name;
		}

		/* Filter select dropdown (moved inline with the toolbar
		   search by admin.js; replaces the old tab row). */
		$current_filter = $renewals ? 'renewals' : ( 'manual' === $provider ? 'manual' : $status );
		echo '<label class="esm-design-filter-select"><span class="screen-reader-text">' . esc_html__( 'Filter subscriptions', 'ecommerce-saas-manager' ) . '</span>';
		echo '<select id="esm-subscription-filter" aria-label="' . esc_attr__( 'Filter subscriptions', 'ecommerce-saas-manager' ) . '">';
		$filters = array(
			''          => __( 'All', 'ecommerce-saas-manager' ),
			'active'    => __( 'Active', 'ecommerce-saas-manager' ),
			'trialing'  => __( 'Trial', 'ecommerce-saas-manager' ),
			'pending'   => __( 'Pending', 'ecommerce-saas-manager' ),
			'past_due'  => __( 'Past Due', 'ecommerce-saas-manager' ),
			'suspended' => __( 'Suspended', 'ecommerce-saas-manager' ),
			'cancelled' => __( 'Cancelled', 'ecommerce-saas-manager' ),
			'expired'   => __( 'Expired', 'ecommerce-saas-manager' ),
		);
		foreach ( $filters as $key => $label ) {
			$count = '' === $key ? array_sum( $counts ) : ( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 );
			printf(
				'<option value="%s"%s>%s (%d)</option>',
				esc_url( self::url( '' === $key ? array() : array( 'status' => $key ) ) ),
				$current_filter === $key ? ' selected' : '',
				esc_html( $label ),
				(int) $count
			);
		}
		printf(
			'<option value="%s"%s>%s</option>',
			esc_url( self::url( array( 'provider' => 'manual' ) ) ),
			'manual' === $current_filter ? ' selected' : '',
			esc_html__( 'Manual', 'ecommerce-saas-manager' )
		);
		printf(
			'<option value="%s"%s>%s</option>',
			esc_url( self::url( array( 'renewals' => 1 ) ) ),
			'renewals' === $current_filter ? ' selected' : '',
			esc_html__( 'Renewals (30 days)', 'ecommerce-saas-manager' )
		);
		echo '</select></label>';

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'ID', 'Owner', 'Plan', 'Cycle', 'Amount', 'Provider', 'Status', 'Trial Ends', 'Next Renewal', 'Expires' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $subscriptions ) ) {
			echo '<tr><td colspan="10">' . esc_html__( 'No subscriptions found.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $subscriptions as $subscription ) {
			echo '<tr>';
			printf(
				'<td><strong><a href="%s">#%d</a></strong></td>',
				esc_url( self::url( array( 'subscription_id' => (int) $subscription->id ) ) ),
				(int) $subscription->id
			);
			echo '<td>' . $this->owner_label( $subscription->owner_id ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . esc_html( isset( $plan_names[ (int) $subscription->plan_id ] ) ? $plan_names[ (int) $subscription->plan_id ] : '#' . (int) $subscription->plan_id ) . '</td>';
			echo '<td>' . esc_html( $subscription->billing_cycle ) . '</td>';
			echo '<td>' . $this->money( $subscription->amount, $subscription->currency ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . esc_html( $subscription->provider ) . '</td>';
			echo '<td>' . $this->status_label( $subscription->status ) . ( ! empty( $subscription->cancel_at_period_end ) ? ' ' . esc_html__( '(cancels at period end)', 'ecommerce-saas-manager' ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->date_label( $subscription->trial_ends_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->date_label( $subscription->next_renewal_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->date_label( $subscription->expires_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '</tr>';
		}
		echo '</tbody></table>';

		$this->render_create_form( $plans );
	}

	/**
	 * Create-subscription form.
	 *
	 * @param object[] $plans Plans.
	 */
	private function render_create_form( $plans ) {
		echo '<h2>' . esc_html__( 'Create Subscription', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Subscriptions attach to an existing WordPress user. Manual subscriptions stay pending until a manual payment is recorded; Stripe subscriptions stay pending until a verified Stripe webhook confirms payment.', 'ecommerce-saas-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'esm_subscription_create_0' );
		echo '<input type="hidden" name="esm_subscription_action" value="create">';
		echo '<table class="form-table"><tbody>';

		echo '<tr><th scope="row"><label for="esm-owner-id">' . esc_html__( 'Owner user ID', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-owner-id" name="owner_id" type="number" min="1" required class="small-text"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-plan-id">' . esc_html__( 'Plan', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-plan-id" name="plan_id" required>';
		foreach ( $plans as $plan ) {
			printf( '<option value="%d">%s</option>', (int) $plan->id, esc_html( $plan->name ) );
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-cycle">' . esc_html__( 'Billing cycle', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-cycle" name="billing_cycle">';
		foreach ( PlanCatalog::billing_cycles() as $cycle => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $cycle ),
				'monthly' === $cycle ? ' selected' : '',
				esc_html( $label )
			);
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-provider">' . esc_html__( 'Provider', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-provider" name="provider">';
		echo '<option value="manual">' . esc_html__( 'Manual / bank transfer', 'ecommerce-saas-manager' ) . '</option>';
		echo '<option value="stripe">' . esc_html__( 'Stripe (Checkout link)', 'ecommerce-saas-manager' ) . '</option>';
		echo '<option value="free">' . esc_html__( 'Free', 'ecommerce-saas-manager' ) . '</option>';
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon">' . esc_html__( 'Coupon code', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-coupon" name="coupon_code" type="text" class="regular-text"></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Trial', 'ecommerce-saas-manager' ) . '</th>';
		echo '<td><label><input name="use_trial" type="checkbox" value="1" checked> ' . esc_html__( 'Use the plan trial when available', 'ecommerce-saas-manager' ) . '</label></td></tr>';

		echo '</tbody></table>';
		submit_button( __( 'Create Subscription', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Subscription detail with items, history and actions.
	 *
	 * @param int $subscription_id Subscription ID.
	 */
	private function render_detail( $subscription_id ) {
		$subscription = $this->service->repository()->get( $subscription_id );
		if ( ! $subscription ) {
			wp_die(
				esc_html__( 'Subscription not found.', 'ecommerce-saas-manager' ),
				esc_html__( 'Not found', 'ecommerce-saas-manager' ),
				array( 'response' => 404 )
			);
		}

		$plan    = $this->plans->get_plan( $subscription->plan_id );
		$items   = $this->service->repository()->get_items( $subscription_id );
		$history = $this->service->repository()->get_history( $subscription_id );
		$plans   = $this->plans->get_plans();

		printf(
			'<h2>%s #%d</h2>',
			esc_html__( 'Subscription', 'ecommerce-saas-manager' ),
			(int) $subscription->id
		);
		$this->render_notice();
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All subscriptions', 'ecommerce-saas-manager' ) . '</a></p>';

		echo '<table class="form-table"><tbody>';
		$rows = array(
			__( 'Owner', 'ecommerce-saas-manager' )              => $this->owner_label( $subscription->owner_id ),
			__( 'Plan', 'ecommerce-saas-manager' )               => esc_html( $plan ? $plan->name : '#' . (int) $subscription->plan_id ),
			__( 'Billing cycle', 'ecommerce-saas-manager' )      => esc_html( $subscription->billing_cycle ),
			__( 'Amount', 'ecommerce-saas-manager' )             => $this->money( $subscription->amount, $subscription->currency ),
			__( 'Subtotal / discount / tax', 'ecommerce-saas-manager' ) => $this->money( $subscription->subtotal_amount, $subscription->currency ) . ' / ' . $this->money( $subscription->discount_amount, $subscription->currency ) . ' / ' . $this->money( $subscription->tax_amount, $subscription->currency ),
			__( 'Setup fee', 'ecommerce-saas-manager' )          => $this->money( $subscription->setup_fee, $subscription->currency ),
			__( 'Provider', 'ecommerce-saas-manager' )           => esc_html( $subscription->provider ),
			__( 'Status', 'ecommerce-saas-manager' )             => $this->status_label( $subscription->status ) . ( ! empty( $subscription->cancel_at_period_end ) ? ' ' . esc_html__( '(cancels at period end)', 'ecommerce-saas-manager' ) : '' ),
			__( 'Started', 'ecommerce-saas-manager' )            => $this->date_label( $subscription->started_at ),
			__( 'Trial ends', 'ecommerce-saas-manager' )         => $this->date_label( $subscription->trial_ends_at ),
			__( 'Current period', 'ecommerce-saas-manager' )     => $this->date_label( $subscription->current_period_start ) . ' — ' . $this->date_label( $subscription->current_period_end ),
			__( 'Next renewal', 'ecommerce-saas-manager' )       => $this->date_label( $subscription->next_renewal_at ),
			__( 'Expires', 'ecommerce-saas-manager' )            => $this->date_label( $subscription->expires_at ),
			__( 'Grace period ends', 'ecommerce-saas-manager' )  => $this->date_label( $subscription->grace_period_ends_at ),
			__( 'Last payment', 'ecommerce-saas-manager' )       => $this->date_label( $subscription->last_payment_at ),
			__( 'Failed payments', 'ecommerce-saas-manager' )    => esc_html( number_format_i18n( (int) $subscription->failed_payment_count ) ),
		);
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values escaped above.
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Items', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>' . esc_html__( 'Description', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Quantity', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Amount', 'ecommerce-saas-manager' ) . '</th></tr></thead><tbody>';
		if ( empty( $items ) ) {
			echo '<tr><td colspan="3">' . esc_html__( 'No items.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $items as $item ) {
			echo '<tr><td>' . esc_html( $item->description ) . '</td><td>' . esc_html( number_format_i18n( (int) $item->quantity ) ) . '</td><td>' . $this->money( $item->amount, $item->currency ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Actions', 'ecommerce-saas-manager' ) . '</h2>';

		$this->action_form( $subscription_id, 'cancel_period_end', __( 'Cancel at Period End', 'ecommerce-saas-manager' ) );
		$this->action_form( $subscription_id, 'cancel_now', __( 'Cancel Now', 'ecommerce-saas-manager' ) );
		$this->action_form( $subscription_id, 'resume', __( 'Resume', 'ecommerce-saas-manager' ) );

		echo '<form method="post" action="' . esc_url( self::url() ) . '" class="esm-inline-form">';
		wp_nonce_field( 'esm_subscription_extend_' . $subscription_id );
		echo '<input type="hidden" name="esm_subscription_action" value="extend">';
		echo '<input type="hidden" name="subscription_id" value="' . esc_attr( $subscription_id ) . '">';
		echo '<label>' . esc_html__( 'Extend by days', 'ecommerce-saas-manager' ) . ' <input name="extend_days" type="number" min="1" value="30" class="small-text"></label> ';
		submit_button( __( 'Extend', 'ecommerce-saas-manager' ), 'secondary', 'submit', false );
		echo '</form>';

		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'esm_subscription_change_plan_' . $subscription_id );
		echo '<input type="hidden" name="esm_subscription_action" value="change_plan">';
		echo '<input type="hidden" name="subscription_id" value="' . esc_attr( $subscription_id ) . '">';
		echo '<label>' . esc_html__( 'New plan', 'ecommerce-saas-manager' ) . ' <select name="new_plan_id">';
		foreach ( $plans as $plan_option ) {
			printf(
				'<option value="%d"%s>%s</option>',
				(int) $plan_option->id,
				(int) $plan_option->id === (int) $subscription->plan_id ? ' selected' : '',
				esc_html( $plan_option->name )
			);
		}
		echo '</select></label> ';
		echo '<label>' . esc_html__( 'Cycle', 'ecommerce-saas-manager' ) . ' <select name="new_cycle">';
		foreach ( PlanCatalog::billing_cycles() as $cycle => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $cycle ),
				$cycle === $subscription->billing_cycle ? ' selected' : '',
				esc_html( $label )
			);
		}
		echo '</select></label> ';
		submit_button( __( 'Change Plan / Cycle', 'ecommerce-saas-manager' ), 'secondary', 'submit', false );
		echo '</form>';

		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'esm_subscription_apply_coupon_' . $subscription_id );
		echo '<input type="hidden" name="esm_subscription_action" value="apply_coupon">';
		echo '<input type="hidden" name="subscription_id" value="' . esc_attr( $subscription_id ) . '">';
		echo '<label>' . esc_html__( 'Coupon code', 'ecommerce-saas-manager' ) . ' <input name="coupon_code" type="text" class="regular-text"></label> ';
		submit_button( __( 'Apply Coupon', 'ecommerce-saas-manager' ), 'secondary', 'submit', false );
		echo '</form>';

		printf(
			'<p><a class="button" href="%s">%s</a></p>',
			esc_url(
				add_query_arg(
					array(
						'page'            => self::PAGE_SLUG,
						'tab'             => 'payments',
						'subscription_id' => $subscription_id,
					),
					network_admin_url( 'admin.php' )
				)
			),
			esc_html__( 'Record Manual Payment', 'ecommerce-saas-manager' )
		);

		echo '<h2>' . esc_html__( 'History', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Event', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Status Change', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Message', 'ecommerce-saas-manager' ) . '</th></tr></thead><tbody>';
		if ( empty( $history ) ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No history yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $history as $entry ) {
			echo '<tr>';
			echo '<td>' . $this->date_label( $entry->created_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td><code>' . esc_html( $entry->event_type ) . '</code></td>';
			echo '<td>' . esc_html( trim( (string) $entry->from_status . ' → ' . (string) $entry->to_status, ' →' ) ) . '</td>';
			echo '<td>' . esc_html( $entry->message ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Small single-button action form.
	 *
	 * @param int    $subscription_id Subscription ID.
	 * @param string $action Action key.
	 * @param string $label Button label.
	 */
	private function action_form( $subscription_id, $action, $label ) {
		echo '<form method="post" action="' . esc_url( self::url() ) . '" class="esm-inline-form">';
		wp_nonce_field( 'esm_subscription_' . $action . '_' . $subscription_id );
		echo '<input type="hidden" name="esm_subscription_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="subscription_id" value="' . esc_attr( $subscription_id ) . '">';
		submit_button( $label, 'secondary', 'submit', false );
		echo '</form> ';
	}

	/**
	 * Die unless the current user manages billing.
	 */
	private function require_billing_manager() {
		if ( ! $this->service->current_user_can_manage_billing() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage subscriptions.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
	}
}
