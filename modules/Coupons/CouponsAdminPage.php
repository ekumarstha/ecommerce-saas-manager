<?php
/**
 * Coupons admin page (Network Admin > eCommerce SaaS Manager >
 * Coupons), spec section 32.
 *
 * Platform subscription coupons only — separate from WooCommerce
 * store coupons. List + create/edit form + delete; usage history is
 * kept when a coupon is deleted.
 *
 * @package EcommerceSaasManager\Modules\Coupons
 */

namespace EcommerceSaasManager\Modules\Coupons;

use EcommerceSaasManager\Modules\Payments\BillingAdminTrait;
use EcommerceSaasManager\Modules\Plans\PlanCatalog;
use EcommerceSaasManager\Modules\Plans\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coupons admin page.
 */
class CouponsAdminPage {

	use BillingAdminTrait;

	const PAGE_SLUG = 'saas-coupons';

	/**
	 * Coupon service.
	 *
	 * @var CouponService
	 */
	private $service;

	/**
	 * Plan repository.
	 *
	 * @var PlanRepository
	 */
	private $plans;

	/**
	 * Constructor.
	 *
	 * @param CouponService  $service Coupon service.
	 * @param PlanRepository $plans Plan repository.
	 */
	public function __construct( CouponService $service, PlanRepository $plans ) {
		$this->service = $service;
		$this->plans   = $plans;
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
	 * Handle coupon POST actions on admin_init.
	 */
	public function handle_actions() {
		if ( ! isset( $_REQUEST['page'] ) || self::PAGE_SLUG !== sanitize_key( wp_unslash( $_REQUEST['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
			return;
		}
		if ( empty( $_POST['esm_coupon_action'] ) ) {
			return;
		}
		$this->require_billing_manager();

		$action    = sanitize_key( wp_unslash( $_POST['esm_coupon_action'] ) );
		$coupon_id = isset( $_POST['coupon_id'] ) ? absint( $_POST['coupon_id'] ) : 0;

		if ( 'delete' === $action ) {
			check_admin_referer( 'esm_coupon_delete_' . $coupon_id );
			$result = $this->service->delete_coupon( $coupon_id );
			$this->redirect_with_notice(
				self::url(),
				is_wp_error( $result ) || false === $result,
				is_wp_error( $result ) ? $result->get_error_message() : __( 'Coupon deleted. Usage history was kept.', 'ecommerce-saas-manager' )
			);
		}

		if ( 'save' === $action ) {
			check_admin_referer( 'esm_coupon_save_' . $coupon_id );
			$input = isset( $_POST['coupon'] ) && is_array( $_POST['coupon'] ) ? wp_unslash( $_POST['coupon'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in CouponService.
			$result = $this->service->save_coupon( $input, $coupon_id );
			$this->redirect_with_notice(
				is_wp_error( $result ) && $coupon_id > 0 ? self::url( array( 'coupon_id' => $coupon_id ) ) : self::url(),
				is_wp_error( $result ),
				is_wp_error( $result )
					? $result->get_error_message()
					: ( $coupon_id > 0 ? __( 'Coupon updated.', 'ecommerce-saas-manager' ) : __( 'Coupon created.', 'ecommerce-saas-manager' ) )
			);
		}
	}

	/**
	 * Render list + form.
	 */
	public function render() {
		$this->require_billing_manager();

		$coupon_id = isset( $_GET['coupon_id'] ) ? absint( $_GET['coupon_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$editing   = $coupon_id > 0 ? $this->service->repository()->get( $coupon_id ) : null;
		$coupons   = $this->service->repository()->list_coupons();
		$plans     = $this->plans->get_plans();

		echo '<div class="wrap esm-coupons" data-esm-noun="coupons" data-esm-add-label="+ Coupon">';
		echo '<h1>' . esc_html__( 'Coupons', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_notice();
		echo '<p class="description">' . esc_html__( 'Platform subscription coupons for business owners. These are separate from WooCommerce store coupons.', 'ecommerce-saas-manager' ) . '</p>';

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Code', 'Name', 'Discount', 'Duration', 'Used', 'Max Uses', 'Starts', 'Expires', 'Active', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $coupons ) ) {
			echo '<tr><td colspan="10">' . esc_html__( 'No coupons yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $coupons as $coupon ) {
			echo '<tr>';
			printf(
				'<td><strong><a href="%s"><code>%s</code></a></strong></td>',
				esc_url( self::url( array( 'coupon_id' => (int) $coupon->id ) ) ),
				esc_html( $coupon->code )
			);
			echo '<td>' . esc_html( $coupon->name ) . '</td>';
			echo '<td>' . ( 'percentage' === $coupon->discount_type
				? esc_html( number_format_i18n( (float) $coupon->discount_value, 2 ) . '%' )
				: $this->money( $coupon->discount_value, $coupon->currency ? $coupon->currency : 'USD' ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped.
			echo '<td>' . $this->status_label( $coupon->duration_type ) . ( $coupon->duration_months ? ' (' . esc_html( number_format_i18n( (int) $coupon->duration_months ) ) . ' ' . esc_html__( 'months', 'ecommerce-saas-manager' ) . ')' : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . esc_html( number_format_i18n( (int) $coupon->used_count ) ) . '</td>';
			echo '<td>' . ( $coupon->max_uses ? esc_html( number_format_i18n( (int) $coupon->max_uses ) ) : esc_html__( 'Unlimited', 'ecommerce-saas-manager' ) ) . '</td>';
			echo '<td>' . $this->date_label( $coupon->starts_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->date_label( $coupon->expires_at ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . ( ! empty( $coupon->is_active ) ? esc_html__( 'Yes', 'ecommerce-saas-manager' ) : esc_html__( 'No', 'ecommerce-saas-manager' ) ) . '</td>';
			echo '<td><form method="post" action="' . esc_url( self::url() ) . '" class="esm-inline-form">';
			wp_nonce_field( 'esm_coupon_delete_' . (int) $coupon->id );
			echo '<input type="hidden" name="esm_coupon_action" value="delete">';
			echo '<input type="hidden" name="coupon_id" value="' . esc_attr( (int) $coupon->id ) . '">';
			printf( '<a class="button button-primary button-small" href="%s">%s</a> ', esc_url( self::url( array( 'coupon_id' => (int) $coupon->id ) ) ), esc_html__( 'Edit', 'ecommerce-saas-manager' ) );
			submit_button( __( 'Delete', 'ecommerce-saas-manager' ), 'secondary small', 'submit', false );
			echo '</form></td></tr>';
		}
		echo '</tbody></table>';

		$this->render_form( $editing, $plans );
		echo '</div>';
	}

	/**
	 * Create/edit coupon form.
	 *
	 * @param object|null $coupon Coupon being edited.
	 * @param object[]    $plans Plans.
	 */
	private function render_form( $coupon, $plans ) {
		$coupon_id       = $coupon ? (int) $coupon->id : 0;
		$applies_plans   = $coupon && $coupon->applies_to_plans_json ? json_decode( $coupon->applies_to_plans_json, true ) : array();
		$applies_cycles  = $coupon && $coupon->applies_to_cycles_json ? json_decode( $coupon->applies_to_cycles_json, true ) : array();
		$applies_plans   = is_array( $applies_plans ) ? array_map( 'absint', $applies_plans ) : array();
		$applies_cycles  = is_array( $applies_cycles ) ? $applies_cycles : array();

		echo '<h2>' . ( $coupon ? esc_html__( 'Edit Coupon', 'ecommerce-saas-manager' ) : esc_html__( 'Create Coupon', 'ecommerce-saas-manager' ) ) . '</h2>';
		if ( $coupon ) {
			echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Create a new coupon instead', 'ecommerce-saas-manager' ) . '</a></p>';
		}
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'esm_coupon_save_' . $coupon_id );
		echo '<input type="hidden" name="esm_coupon_action" value="save">';
		echo '<input type="hidden" name="coupon_id" value="' . esc_attr( $coupon_id ) . '">';
		echo '<table class="form-table"><tbody>';

		$this->text_row( 'code', __( 'Code', 'ecommerce-saas-manager' ), $coupon ? $coupon->code : '', true );
		$this->text_row( 'name', __( 'Name', 'ecommerce-saas-manager' ), $coupon ? $coupon->name : '' );

		echo '<tr><th scope="row"><label for="esm-coupon-description">' . esc_html__( 'Description', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><textarea id="esm-coupon-description" name="coupon[description]" rows="3" class="large-text">' . esc_textarea( $coupon ? $coupon->description : '' ) . '</textarea></td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon-type">' . esc_html__( 'Discount type', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-coupon-type" name="coupon[discount_type]">';
		printf( '<option value="percentage"%s>%s</option>', $coupon && 'percentage' === $coupon->discount_type ? ' selected' : '', esc_html__( 'Percentage', 'ecommerce-saas-manager' ) );
		printf( '<option value="fixed"%s>%s</option>', $coupon && 'fixed' === $coupon->discount_type ? ' selected' : '', esc_html__( 'Fixed amount', 'ecommerce-saas-manager' ) );
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon-value">' . esc_html__( 'Discount value', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-coupon-value" name="coupon[discount_value]" type="number" step="0.01" min="0.01" required value="' . esc_attr( $coupon ? $coupon->discount_value : '' ) . '" class="regular-text"></td></tr>';

		$this->text_row( 'currency', __( 'Currency (fixed coupons)', 'ecommerce-saas-manager' ), $coupon && $coupon->currency ? $coupon->currency : 'USD' );

		echo '<tr><th scope="row">' . esc_html__( 'Applicable plans', 'ecommerce-saas-manager' ) . '</th><td>';
		echo '<p class="description">' . esc_html__( 'Leave all unchecked for all plans.', 'ecommerce-saas-manager' ) . '</p>';
		foreach ( $plans as $plan ) {
			printf(
				'<label style="display:block"><input name="coupon[applies_to_plans][]" type="checkbox" value="%d"%s> %s</label>',
				(int) $plan->id,
				checked( in_array( (int) $plan->id, $applies_plans, true ), true, false ),
				esc_html( $plan->name )
			);
		}
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Applicable billing cycles', 'ecommerce-saas-manager' ) . '</th><td>';
		echo '<p class="description">' . esc_html__( 'Leave all unchecked for all cycles.', 'ecommerce-saas-manager' ) . '</p>';
		foreach ( PlanCatalog::billing_cycles() as $cycle => $label ) {
			printf(
				'<label style="display:block"><input name="coupon[applies_to_cycles][]" type="checkbox" value="%s"%s> %s</label>',
				esc_attr( $cycle ),
				checked( in_array( $cycle, $applies_cycles, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon-duration">' . esc_html__( 'Duration', 'ecommerce-saas-manager' ) . '</label></th><td><select id="esm-coupon-duration" name="coupon[duration_type]">';
		foreach ( array(
			'first_payment' => __( 'First payment only', 'ecommerce-saas-manager' ),
			'recurring'     => __( 'Recurring (set months)', 'ecommerce-saas-manager' ),
			'forever'       => __( 'Forever', 'ecommerce-saas-manager' ),
		) as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				$coupon && $value === $coupon->duration_type ? ' selected' : '',
				esc_html( $label )
			);
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon-months">' . esc_html__( 'Duration months', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-coupon-months" name="coupon[duration_months]" type="number" min="1" value="' . esc_attr( $coupon && $coupon->duration_months ? $coupon->duration_months : '' ) . '" class="small-text"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon-starts">' . esc_html__( 'Starts at', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-coupon-starts" name="coupon[starts_at]" type="datetime-local" value="' . esc_attr( $coupon && $coupon->starts_at ? str_replace( ' ', 'T', substr( $coupon->starts_at, 0, 16 ) ) : '' ) . '"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon-expires">' . esc_html__( 'Expires at', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-coupon-expires" name="coupon[expires_at]" type="datetime-local" value="' . esc_attr( $coupon && $coupon->expires_at ? str_replace( ' ', 'T', substr( $coupon->expires_at, 0, 16 ) ) : '' ) . '"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon-max">' . esc_html__( 'Max uses (total)', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-coupon-max" name="coupon[max_uses]" type="number" min="1" value="' . esc_attr( $coupon && $coupon->max_uses ? $coupon->max_uses : '' ) . '" class="small-text"> <span class="description">' . esc_html__( 'Empty = unlimited.', 'ecommerce-saas-manager' ) . '</span></td></tr>';

		echo '<tr><th scope="row"><label for="esm-coupon-max-owner">' . esc_html__( 'Max uses per owner', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-coupon-max-owner" name="coupon[max_uses_per_owner]" type="number" min="1" value="' . esc_attr( $coupon && $coupon->max_uses_per_owner ? $coupon->max_uses_per_owner : '' ) . '" class="small-text"> <span class="description">' . esc_html__( 'Empty = unlimited.', 'ecommerce-saas-manager' ) . '</span></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'New customers only', 'ecommerce-saas-manager' ) . '</th>';
		echo '<td><label><input name="coupon[new_customers_only]" type="checkbox" value="1"' . checked( $coupon && ! empty( $coupon->new_customers_only ), true, false ) . '> ' . esc_html__( 'Only owners without a prior subscription', 'ecommerce-saas-manager' ) . '</label></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Active', 'ecommerce-saas-manager' ) . '</th>';
		echo '<td><label><input name="coupon[is_active]" type="checkbox" value="1"' . checked( ! $coupon || ! empty( $coupon->is_active ), true, false ) . '> ' . esc_html__( 'Coupon is active', 'ecommerce-saas-manager' ) . '</label></td></tr>';

		echo '</tbody></table>';
		submit_button( $coupon ? __( 'Update Coupon', 'ecommerce-saas-manager' ) : __( 'Create Coupon', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Plain text form row.
	 *
	 * @param string $field Field key.
	 * @param string $label Label.
	 * @param string $value Current value.
	 * @param bool   $required Required attribute.
	 */
	private function text_row( $field, $label, $value, $required = false ) {
		printf(
			'<tr><th scope="row"><label for="esm-coupon-%s">%s</label></th><td><input id="esm-coupon-%s" name="coupon[%s]" type="text" value="%s" class="regular-text"%s></td></tr>',
			esc_attr( $field ),
			esc_html( $label ),
			esc_attr( $field ),
			esc_attr( $field ),
			esc_attr( $value ),
			$required ? ' required' : ''
		);
	}

	/**
	 * Die unless the current user manages billing.
	 */
	private function require_billing_manager() {
		if ( ! $this->service->current_user_can_manage_billing() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage coupons.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
	}
}
