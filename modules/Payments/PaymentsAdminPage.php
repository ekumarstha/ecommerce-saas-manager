<?php
/**
 * Payments admin page (Network Admin > eCommerce SaaS Manager >
 * Payments), spec sections 27/28.
 *
 * Payment list with filters, manual/bank-transfer payment recording,
 * refunds, and the Stripe settings form. Secret keys are stored
 * encrypted and never displayed in full after saving (masked
 * placeholders only; blank fields keep the saved value).
 *
 * @package EcommerceSaasManager\Modules\Payments
 */

namespace EcommerceSaasManager\Modules\Payments;

use EcommerceSaasManager\Modules\Payments\Stripe\StripeSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payments admin page.
 */
class PaymentsAdminPage {

	use BillingAdminTrait;

	const PAGE_SLUG = 'saas-payments';

	/**
	 * Payment service.
	 *
	 * @var PaymentService
	 */
	private $service;

	/**
	 * Stripe settings.
	 *
	 * @var StripeSettings
	 */
	private $stripe_settings;

	/**
	 * Constructor.
	 *
	 * @param PaymentService $service Payment service.
	 * @param StripeSettings $stripe_settings Stripe settings store.
	 */
	public function __construct( PaymentService $service, StripeSettings $stripe_settings ) {
		$this->service         = $service;
		$this->stripe_settings = $stripe_settings;
	}

	/**
	 * Admin URL for this page.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		// Payments is a tab on the Subscriptions page, not a
		// left-menu page (v1.20.108); every link/form/filter
		// lands on that tab.
		return add_query_arg(
			array_merge(
				array(
					'page' => 'saas-subscriptions',
					'tab'  => 'payments',
				),
				$args
			),
			network_admin_url( 'admin.php' )
		);
	}

	/**
	 * Handle payment POST actions on admin_init.
	 */
	public function handle_actions() {
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		// Stripe settings also save from Settings > Payments
		// (v1.20.1); same storage, both forms stay in sync.
		if ( self::PAGE_SLUG !== $page && 'saas-settings' !== $page && 'saas-subscriptions' !== $page ) {
			return;
		}
		if ( empty( $_POST['esm_payment_action'] ) ) {
			return;
		}
		$this->require_billing_manager();

		$action = sanitize_key( wp_unslash( $_POST['esm_payment_action'] ) );

		if ( 'stripe_settings' === $action ) {
			check_admin_referer( 'esm_stripe_settings' );
			$input  = isset( $_POST['stripe'] ) && is_array( $_POST['stripe'] ) ? wp_unslash( $_POST['stripe'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in StripeSettings::save().
			$result = $this->stripe_settings->save( $input );
			if ( isset( $_POST['esm_stripe_return'] ) && 'settings' === sanitize_key( wp_unslash( $_POST['esm_stripe_return'] ) ) ) {
				$url = network_admin_url( 'admin.php?page=saas-settings&tab=payments&method=stripe' );
				$url = add_query_arg( 'esm_stripe_saved', is_wp_error( $result ) || false === $result ? 'error' : '1', $url );
				wp_safe_redirect( $url );
				exit;
			}
			$this->redirect_with_notice(
				self::url(),
				is_wp_error( $result ) || false === $result,
				is_wp_error( $result ) ? $result->get_error_message() : __( 'Stripe settings saved.', 'ecommerce-saas-manager' )
			);
		}

		if ( 'manual_payment' === $action ) {
			check_admin_referer( 'esm_manual_payment' );
			$result = $this->service->record_manual_payment(
				array(
					'subscription_id' => isset( $_POST['subscription_id'] ) ? absint( $_POST['subscription_id'] ) : 0,
					'amount'          => isset( $_POST['amount'] ) && '' !== $_POST['amount'] ? (float) $_POST['amount'] : null,
					'currency'        => isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( $_POST['currency'] ) ) : '',
					'method'          => isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : 'bank_transfer',
					'reference'       => isset( $_POST['reference'] ) ? sanitize_text_field( wp_unslash( $_POST['reference'] ) ) : '',
					'paid_at'         => isset( $_POST['paid_at'] ) ? sanitize_text_field( wp_unslash( $_POST['paid_at'] ) ) : '',
					'note'            => isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '',
					'extend_days'     => isset( $_POST['extend_days'] ) ? absint( $_POST['extend_days'] ) : 0,
				)
			);
			$this->redirect_with_notice(
				self::url(),
				is_wp_error( $result ),
				is_wp_error( $result ) ? $result->get_error_message() : __( 'Manual payment recorded and subscription updated.', 'ecommerce-saas-manager' )
			);
		}

		if ( 'refund' === $action ) {
			$payment_id = isset( $_POST['payment_id'] ) ? absint( $_POST['payment_id'] ) : 0;
			check_admin_referer( 'esm_refund_payment_' . $payment_id );
			$result = $this->service->refund_payment(
				$payment_id,
				isset( $_POST['refund_amount'] ) ? (float) $_POST['refund_amount'] : 0,
				isset( $_POST['refund_reason'] ) ? sanitize_text_field( wp_unslash( $_POST['refund_reason'] ) ) : ''
			);
			$this->redirect_with_notice(
				self::url(),
				is_wp_error( $result ),
				is_wp_error( $result ) ? $result->get_error_message() : __( 'Refund recorded.', 'ecommerce-saas-manager' )
			);
		}
	}

	/**
	 * Render the payments page.
	 */
	public function render() {
		$this->require_billing_manager();
		echo '<div class="wrap esm-payments" data-esm-noun="payments" data-esm-add-label="+ Pay">';
		echo '<h1>' . esc_html__( 'Payments', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_notice();
		$this->render_tab();
		echo '</div>';
	}

	/**
	 * Render inside the Subscriptions > Payments tab
	 * (v1.20.108): no wrap/heading/notice of its own.
	 */
	public function render_tab() {
		$this->require_billing_manager();

		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$args = array( 'limit' => 200 );
		if ( in_array( $status, array( 'completed', 'pending', 'failed', 'refunded', 'partially_refunded' ), true ) ) {
			$args['status'] = $status;
		}
		if ( in_array( $provider, array( 'stripe', 'manual', 'free' ), true ) ) {
			$args['provider'] = $provider;
		}
		$payments = $this->service->repository()->list_payments( $args );

		/* Filter select dropdown (moved inline with toolbar search by admin.js). */
		$current_filter = '' !== $provider ? 'provider:' . $provider : $status;
		echo '<label class="esm-design-filter-select"><span class="screen-reader-text">' . esc_html__( 'Filter payments', 'ecommerce-saas-manager' ) . '</span>';
		echo '<select id="esm-payment-filter" aria-label="' . esc_attr__( 'Filter payments', 'ecommerce-saas-manager' ) . '">';
		$filters = array(
			''                   => __( 'All', 'ecommerce-saas-manager' ),
			'completed'          => __( 'Completed', 'ecommerce-saas-manager' ),
			'pending'            => __( 'Pending', 'ecommerce-saas-manager' ),
			'failed'             => __( 'Failed', 'ecommerce-saas-manager' ),
			'refunded'           => __( 'Refunded', 'ecommerce-saas-manager' ),
			'partially_refunded' => __( 'Partially Refunded', 'ecommerce-saas-manager' ),
		);
		foreach ( $filters as $key => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_url( self::url( '' === $key ? array() : array( 'status' => $key ) ) ),
				$current_filter === $key ? ' selected' : '',
				esc_html( $label )
			);
		}
		foreach ( array( 'stripe' => 'Stripe', 'manual' => __( 'Manual', 'ecommerce-saas-manager' ) ) as $key => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_url( self::url( array( 'provider' => $key ) ) ),
				'provider:' . $key === $current_filter ? ' selected' : '',
				esc_html( $label )
			);
		}
		echo '</select></label>';

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'ID', 'Owner', 'Subscription', 'Invoice', 'Amount', 'Refunded', 'Provider', 'Method', 'Status', 'Paid At', 'Refund' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $payments ) ) {
			echo '<tr><td colspan="11">' . esc_html__( 'No payments found.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $payments as $payment ) {
			echo '<tr>';
			echo '<td>#' . esc_html( number_format_i18n( (int) $payment->id ) ) . '</td>';
			echo '<td>' . $this->owner_label( $payment->owner_id ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . ( $payment->subscription_id ? '#' . esc_html( number_format_i18n( (int) $payment->subscription_id ) ) : '—' ) . '</td>';
			echo '<td>' . ( $payment->invoice_id ? '#' . esc_html( number_format_i18n( (int) $payment->invoice_id ) ) : '—' ) . '</td>';
			echo '<td>' . $this->money( $payment->amount, $payment->currency ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->money( $payment->refund_amount, $payment->currency ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . esc_html( $payment->provider ) . '</td>';
			echo '<td>' . esc_html( $payment->payment_method ) . '</td>';
			echo '<td>' . $this->status_label( $payment->status ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->date_label( $payment->paid_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>';
			if ( in_array( $payment->status, array( 'completed', 'partially_refunded' ), true ) ) {
				$remaining = round( (float) $payment->amount - (float) $payment->refund_amount, 2 );
				echo '<form method="post" action="' . esc_url( self::url() ) . '">';
				wp_nonce_field( 'esm_refund_payment_' . (int) $payment->id );
				echo '<input type="hidden" name="esm_payment_action" value="refund">';
				echo '<input type="hidden" name="payment_id" value="' . esc_attr( (int) $payment->id ) . '">';
				echo '<input name="refund_amount" type="number" step="0.01" min="0.01" max="' . esc_attr( $remaining ) . '" value="' . esc_attr( $remaining ) . '" class="small-text"> ';
				submit_button( __( 'Refund', 'ecommerce-saas-manager' ), 'secondary small', 'submit', false );
				echo '</form>';
			} else {
				echo '—';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		$this->render_manual_payment_form();
		$this->render_stripe_settings_form();
	}

	/**
	 * Manual / bank-transfer payment form.
	 */
	private function render_manual_payment_form() {
		$subscription_id = isset( $_GET['subscription_id'] ) ? absint( $_GET['subscription_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- prefill only.

		echo '<h2>' . esc_html__( 'Record Manual Payment', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'For bank transfer, cash or other offline payments. Recording a payment activates the subscription, or extends it when extend days are given.', 'ecommerce-saas-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'esm_manual_payment' );
		echo '<input type="hidden" name="esm_payment_action" value="manual_payment">';
		echo '<table class="form-table"><tbody>';

		echo '<tr><th scope="row"><label for="esm-mp-subscription">' . esc_html__( 'Subscription ID', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-mp-subscription" name="subscription_id" type="number" min="1" required value="' . esc_attr( $subscription_id ? $subscription_id : '' ) . '" class="small-text"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-mp-amount">' . esc_html__( 'Amount', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-mp-amount" name="amount" type="number" step="0.01" min="0" class="regular-text"> <span class="description">' . esc_html__( 'Leave empty to use the subscription amount + setup fee.', 'ecommerce-saas-manager' ) . '</span></td></tr>';

		echo '<tr><th scope="row"><label for="esm-mp-currency">' . esc_html__( 'Currency', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-mp-currency" name="currency" type="text" maxlength="3" class="small-text" placeholder="USD"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-mp-method">' . esc_html__( 'Method', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-mp-method" name="method">';
		echo '<option value="bank_transfer">' . esc_html__( 'Bank transfer', 'ecommerce-saas-manager' ) . '</option>';
		echo '<option value="cash">' . esc_html__( 'Cash', 'ecommerce-saas-manager' ) . '</option>';
		echo '<option value="manual">' . esc_html__( 'Other manual', 'ecommerce-saas-manager' ) . '</option>';
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-mp-reference">' . esc_html__( 'Reference', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-mp-reference" name="reference" type="text" class="regular-text"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-mp-paid">' . esc_html__( 'Paid at', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-mp-paid" name="paid_at" type="datetime-local" class="regular-text"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-mp-extend">' . esc_html__( 'Extend by days', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-mp-extend" name="extend_days" type="number" min="0" value="0" class="small-text"> <span class="description">' . esc_html__( '0 = activate without extending.', 'ecommerce-saas-manager' ) . '</span></td></tr>';

		echo '<tr><th scope="row"><label for="esm-mp-note">' . esc_html__( 'Note', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><textarea id="esm-mp-note" name="note" rows="3" class="large-text"></textarea></td></tr>';

		echo '</tbody></table>';
		submit_button( __( 'Record Payment', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Stripe settings form. Secrets are masked placeholders only.
	 */
	private function render_stripe_settings_form() {
		$settings = $this->stripe_settings->get_masked_settings();

		echo '<h2>' . esc_html__( 'Stripe Settings', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p class="description">';
		if ( ! empty( $settings['is_configured'] ) ) {
			esc_html_e( 'Stripe is enabled and configured for the selected mode.', 'ecommerce-saas-manager' );
		} else {
			esc_html_e( 'Stripe is not fully configured yet. Add keys and enable Stripe to accept card subscriptions.', 'ecommerce-saas-manager' );
		}
		echo '</p>';
		printf(
			'<p>%s <code>%s</code></p>',
			esc_html__( 'Webhook endpoint (add this in the Stripe Dashboard and paste its signing secret below):', 'ecommerce-saas-manager' ),
			esc_html( $settings['webhook_endpoint'] )
		);

		echo '<form method="post" action="' . esc_url( self::url() ) . '" autocomplete="off">';
		wp_nonce_field( 'esm_stripe_settings' );
		echo '<input type="hidden" name="esm_payment_action" value="stripe_settings">';
		echo '<table class="form-table"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Enable Stripe', 'ecommerce-saas-manager' ) . '</th>';
		echo '<td><label><input name="stripe[enabled]" type="checkbox" value="1"' . checked( ! empty( $settings['enabled'] ), true, false ) . '> ' . esc_html__( 'Enabled', 'ecommerce-saas-manager' ) . '</label></td></tr>';

		echo '<tr><th scope="row"><label for="esm-stripe-mode">' . esc_html__( 'Mode', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-stripe-mode" name="stripe[mode]">';
		printf( '<option value="test"%s>%s</option>', 'test' === $settings['mode'] ? ' selected' : '', esc_html__( 'Test', 'ecommerce-saas-manager' ) );
		printf( '<option value="live"%s>%s</option>', 'live' === $settings['mode'] ? ' selected' : '', esc_html__( 'Live', 'ecommerce-saas-manager' ) );
		echo '</select></td></tr>';

		$this->text_row( 'publishable_key_test', __( 'Test publishable key', 'ecommerce-saas-manager' ), $settings['publishable_key_test'] );
		$this->secret_row( 'secret_key_test', __( 'Test secret key', 'ecommerce-saas-manager' ), $settings['secret_key_test_masked'] );
		$this->text_row( 'publishable_key_live', __( 'Live publishable key', 'ecommerce-saas-manager' ), $settings['publishable_key_live'] );
		$this->secret_row( 'secret_key_live', __( 'Live secret key', 'ecommerce-saas-manager' ), $settings['secret_key_live_masked'] );
		$this->secret_row( 'webhook_secret_test', __( 'Test webhook signing secret', 'ecommerce-saas-manager' ), $settings['webhook_secret_test_masked'] );
		$this->secret_row( 'webhook_secret_live', __( 'Live webhook signing secret', 'ecommerce-saas-manager' ), $settings['webhook_secret_live_masked'] );

		$this->text_row( 'currency', __( 'Default currency', 'ecommerce-saas-manager' ), $settings['currency'] );

		echo '<tr><th scope="row">' . esc_html__( 'Trial card required', 'ecommerce-saas-manager' ) . '</th>';
		echo '<td><label><input name="stripe[trial_card_required]" type="checkbox" value="1"' . checked( ! empty( $settings['trial_card_required'] ), true, false ) . '> ' . esc_html__( 'Require a card to start a trial (plan setting can override)', 'ecommerce-saas-manager' ) . '</label></td></tr>';

		echo '<tr><th scope="row"><label for="esm-stripe-proration">' . esc_html__( 'Proration behavior', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-stripe-proration" name="stripe[proration_behavior]">';
		foreach ( array(
			'create_prorations' => __( 'Create prorations', 'ecommerce-saas-manager' ),
			'always_invoice'    => __( 'Always invoice immediately', 'ecommerce-saas-manager' ),
			'none'              => __( 'No proration', 'ecommerce-saas-manager' ),
		) as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				$value === $settings['proration_behavior'] ? ' selected' : '',
				esc_html( $label )
			);
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-stripe-cancel">' . esc_html__( 'Cancellation behavior', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-stripe-cancel" name="stripe[cancel_behavior]">';
		printf( '<option value="period_end"%s>%s</option>', 'period_end' === $settings['cancel_behavior'] ? ' selected' : '', esc_html__( 'Cancel at period end', 'ecommerce-saas-manager' ) );
		printf( '<option value="immediate"%s>%s</option>', 'immediate' === $settings['cancel_behavior'] ? ' selected' : '', esc_html__( 'Cancel immediately', 'ecommerce-saas-manager' ) );
		echo '</select></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Automatic tax', 'ecommerce-saas-manager' ) . '</th>';
		echo '<td><label><input name="stripe[automatic_tax]" type="checkbox" value="1"' . checked( ! empty( $settings['automatic_tax'] ), true, false ) . '> ' . esc_html__( 'Enable Stripe automatic tax at Checkout', 'ecommerce-saas-manager' ) . '</label></td></tr>';

		$this->text_row( 'checkout_success_url', __( 'Checkout success URL', 'ecommerce-saas-manager' ), $settings['checkout_success_url'] );
		$this->text_row( 'checkout_cancel_url', __( 'Checkout cancel URL', 'ecommerce-saas-manager' ), $settings['checkout_cancel_url'] );
		$this->text_row( 'portal_return_url', __( 'Customer Portal return URL', 'ecommerce-saas-manager' ), $settings['portal_return_url'] );

		echo '</tbody></table>';
		submit_button( __( 'Save Stripe Settings', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Plain text settings row.
	 *
	 * @param string $field Field key.
	 * @param string $label Label.
	 * @param string $value Current value.
	 */
	private function text_row( $field, $label, $value ) {
		printf(
			'<tr><th scope="row"><label for="esm-stripe-%s">%s</label></th><td><input id="esm-stripe-%s" name="stripe[%s]" type="text" value="%s" class="regular-text"></td></tr>',
			esc_attr( $field ),
			esc_html( $label ),
			esc_attr( $field ),
			esc_attr( $field ),
			esc_attr( $value )
		);
	}

	/**
	 * Secret settings row: blank password input, masked placeholder,
	 * clear checkbox. The saved secret is never rendered.
	 *
	 * @param string $field Field key.
	 * @param string $label Label.
	 * @param string $masked Masked saved value.
	 */
	private function secret_row( $field, $label, $masked ) {
		printf(
			'<tr><th scope="row"><label for="esm-stripe-%s">%s</label></th><td><input id="esm-stripe-%s" name="stripe[%s]" type="password" value="" placeholder="%s" class="regular-text" autocomplete="new-password">',
			esc_attr( $field ),
			esc_html( $label ),
			esc_attr( $field ),
			esc_attr( $field ),
			esc_attr( '' !== $masked ? $masked : __( 'Not set', 'ecommerce-saas-manager' ) )
		);
		if ( '' !== $masked ) {
			printf(
				' <label><input name="stripe[clear_%s]" type="checkbox" value="1"> %s</label>',
				esc_attr( $field ),
				esc_html__( 'Clear saved value', 'ecommerce-saas-manager' )
			);
		}
		echo '<p class="description">' . esc_html__( 'Leave blank to keep the saved value. Stored encrypted; never shown in full.', 'ecommerce-saas-manager' ) . '</p></td></tr>';
	}

	/**
	 * Die unless the current user manages billing.
	 */
	private function require_billing_manager() {
		if ( ! $this->service->current_user_can_manage_billing() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage payments.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
	}
}
