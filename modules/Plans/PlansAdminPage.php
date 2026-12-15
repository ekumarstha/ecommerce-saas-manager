<?php
/**
 * Plans admin page (Network Admin > System Manager >
 * Subscriptions > Plans tab, v1.20.112; removed from the
 * left menu, old saas-plans URLs redirect to the tab).
 *
 * All Plans list plus Create/Edit plan form covering general
 * settings, pricing, limits and feature toggles (spec section 11).
 * POST handling runs on admin_init with nonce + capability checks and
 * redirects back (PRG pattern); rendering escapes all output.
 *
 * @package EcommerceSaasManager\Modules\Plans
 */

namespace EcommerceSaasManager\Modules\Plans;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plans admin page.
 */
class PlansAdminPage {

	const PAGE_SLUG = 'saas-plans';

	/**
	 * Plan service.
	 *
	 * @var PlanService
	 */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param PlanService $service Plan service.
	 */
	public function __construct( PlanService $service ) {
		$this->service = $service;
	}

	/**
	 * Admin URL for the plans page (optionally an action).
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		// Plans is a tab on the Subscriptions page, not a
		// left-menu page (v1.20.112); every link/form/redirect
		// lands on that tab (action/plan_id ride along).
		return add_query_arg(
			array_merge(
				array(
					'page' => 'saas-subscriptions',
					'tab'  => 'plans',
				),
				$args
			),
			network_admin_url( 'admin.php' )
		);
	}

	/**
	 * Handle plan save/delete POSTs. Hooked on admin_init, after
	 * migrations/seeding, so the redirect happens before any output.
	 */
	public function handle_actions() {
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; nonce verified below.
		// Forms post to the Subscriptions > Plans tab
		// (v1.20.112); stale forms may still post to the old
		// saas-plans page URL. Both reach this handler.
		if ( self::PAGE_SLUG !== $page && 'saas-subscriptions' !== $page ) {
			return;
		}
		if ( empty( $_POST['esm_plan_action'] ) ) {
			return;
		}

		if ( ! $this->service->current_user_can_manage_plans() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage plans.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}

		$action = sanitize_key( wp_unslash( $_POST['esm_plan_action'] ) );

		if ( 'delete' === $action ) {
			$plan_id = isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0;
			check_admin_referer( 'esm_delete_plan_' . $plan_id );

			$result = $this->service->delete_plan( $plan_id );
			$this->redirect_with_notice(
				is_wp_error( $result ) ? 'error' : 'deleted',
				is_wp_error( $result ) ? $result->get_error_message() : __( 'Plan deleted.', 'ecommerce-saas-manager' )
			);
		}

		if ( 'save' === $action ) {
			check_admin_referer( 'esm_save_plan' );

			$plan_id = isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0;
			$input   = $this->input_from_post();

			$result = $plan_id > 0
				? $this->service->update_plan( $plan_id, $input )
				: $this->service->create_plan( $input );

			if ( is_wp_error( $result ) ) {
				// Back to the form with the error; input is re-entered.
				$this->redirect_with_notice(
					'error',
					$result->get_error_message(),
					$plan_id > 0
						? array( 'action' => 'edit', 'plan_id' => $plan_id )
						: array( 'action' => 'new' )
				);
			}

			// Land on the plan's own settings page (v1.20.104):
			// Edit shows that plan's settings, not the list/popup.
			$saved_id = $plan_id > 0 ? $plan_id : (int) $result;
			$this->redirect_with_notice(
				$plan_id > 0 ? 'updated' : 'created',
				$plan_id > 0
					? __( 'Plan settings saved. A new plan version was recorded if the terms changed.', 'ecommerce-saas-manager' )
					: __( 'Plan created. You are now editing its settings.', 'ecommerce-saas-manager' ),
				array( 'action' => 'edit', 'plan_id' => $saved_id )
			);
		}
	}

	/**
	 * Render inside the Subscriptions > Plans tab
	 * (v1.20.112): the tab page already printed the wrap,
	 * heading, tab row and notice, so templates render
	 * without their own wrap/heading/notice.
	 */
	public function render_tab() {
		$this->render( true );
	}

	/**
	 * Render the Plans page (list, or create/edit form).
	 *
	 * @param bool $in_tab True when rendering as a Subscriptions tab.
	 */
	public function render( $in_tab = false ) {
		if ( ! $this->service->current_user_can_manage_plans() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage plans.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.

		if ( 'new' === $action || 'edit' === $action ) {
			$this->render_form( 'edit' === $action && isset( $_GET['plan_id'] ) ? absint( $_GET['plan_id'] ) : 0, $in_tab ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			return;
		}

		$this->render_list( $in_tab );
	}

	/**
	 * Render the All Plans list.
	 *
	 * @param bool $in_tab True when rendering as a Subscriptions tab.
	 */
	private function render_list( $in_tab = false ) {
		$plans = array();
		foreach ( $this->service->repository()->get_plans() as $plan ) {
			$aggregate          = $this->service->get_plan_aggregate( $plan->id );
			$aggregate['usage'] = $this->service->get_plan_usage( $plan->id );
			$plans[]            = $aggregate;
		}

		$notice = $this->notice_from_query();

		include ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'templates/admin/plans-list.php';
	}

	/**
	 * Render the create/edit form.
	 *
	 * @param int  $plan_id Plan ID, 0 for a new plan.
	 * @param bool $in_tab  True when rendering as a Subscriptions tab.
	 */
	private function render_form( $plan_id, $in_tab = false ) {
		$aggregate = $plan_id > 0 ? $this->service->get_plan_aggregate( $plan_id ) : null;

		if ( $plan_id > 0 && ! $aggregate ) {
			wp_die(
				esc_html__( 'Plan not found.', 'ecommerce-saas-manager' ),
				esc_html__( 'Not found', 'ecommerce-saas-manager' ),
				array( 'response' => 404 )
			);
		}

		$plan_usage      = $plan_id > 0 ? $this->service->get_plan_usage( $plan_id ) : array( 'subscriptions' => 0, 'stores' => 0, 'in_use' => false );
		$feature_catalog = $this->service->repository()->get_features();
		$limit_catalog   = PlanCatalog::limits();
		$billing_cycles  = PlanCatalog::billing_cycles();
		$notice          = $this->notice_from_query();

		include ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'templates/admin/plan-form.php';
	}

	/**
	 * Build service input from the submitted form. Values are
	 * unslashed here and validated/sanitized in PlanService.
	 *
	 * @return array
	 */
	private function input_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions().
		$plan   = isset( $_POST['plan'] ) && is_array( $_POST['plan'] ) ? wp_unslash( $_POST['plan'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in PlanService.
		$prices = isset( $_POST['prices'] ) && is_array( $_POST['prices'] ) ? wp_unslash( $_POST['prices'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in PlanService.
		$limits = isset( $_POST['limits'] ) && is_array( $_POST['limits'] ) ? wp_unslash( $_POST['limits'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in PlanService.
		$unlimited = isset( $_POST['limits_unlimited'] ) && is_array( $_POST['limits_unlimited'] ) ? wp_unslash( $_POST['limits_unlimited'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys checked against the catalog.
		$features  = isset( $_POST['features'] ) && is_array( $_POST['features'] ) ? wp_unslash( $_POST['features'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in PlanService.
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$normalized_limits = array();
		foreach ( PlanCatalog::limits() as $key => $definition ) {
			if ( ! empty( $unlimited[ $key ] ) ) {
				$normalized_limits[ $key ] = null;
			} elseif ( isset( $limits[ $key ] ) && '' !== $limits[ $key ] ) {
				$normalized_limits[ $key ] = $limits[ $key ];
			} else {
				$normalized_limits[ $key ] = null;
			}
		}

		return array(
			'name'              => isset( $plan['name'] ) ? $plan['name'] : '',
			'slug'              => isset( $plan['slug'] ) ? $plan['slug'] : '',
			'short_description' => isset( $plan['short_description'] ) ? $plan['short_description'] : '',
			'description'       => isset( $plan['description'] ) ? $plan['description'] : '',
			'icon'              => isset( $plan['icon'] ) ? $plan['icon'] : '',
			'color'             => isset( $plan['color'] ) ? $plan['color'] : '',
			'badge'             => isset( $plan['badge'] ) ? $plan['badge'] : '',
			'status'            => isset( $plan['status'] ) ? $plan['status'] : 'active',
			'is_featured'       => ! empty( $plan['is_featured'] ) ? 1 : 0,
			'is_recommended'    => ! empty( $plan['is_recommended'] ) ? 1 : 0,
			'display_order'     => isset( $plan['display_order'] ) ? $plan['display_order'] : 0,
			'is_public'         => ! empty( $plan['is_public'] ) ? 1 : 0,
			'prices'            => $prices,
			'limits'            => $normalized_limits,
			'features'          => $features,
			'themes'            => isset( $_POST['themes_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['themes_text'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions().
			'plugins'           => isset( $_POST['plugins_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['plugins_text'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions().
		);
	}

	/**
	 * Notice from the redirect query args, if any.
	 *
	 * @return array|null {type, message} or null.
	 */
	private function notice_from_query() {
		if ( empty( $_GET['esm_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, escaped in template.
			return null;
		}

		return array(
			'type'    => 'error' === sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) ? 'error' : 'success', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'message' => isset( $_GET['esm_message'] ) ? sanitize_text_field( wp_unslash( $_GET['esm_message'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
	}

	/**
	 * Redirect back to the plans page with a notice, then exit.
	 *
	 * @param string $type    Notice type (created|updated|deleted|error).
	 * @param string $message Notice message.
	 * @param array  $args    Extra query args (e.g. back to the form).
	 */
	private function redirect_with_notice( $type, $message, $args = array() ) {
		wp_safe_redirect(
			self::url(
				array_merge(
					$args,
					array(
						'esm_notice'  => $type,
						'esm_message' => $message,
					)
				)
			)
		);
		exit;
	}
}
