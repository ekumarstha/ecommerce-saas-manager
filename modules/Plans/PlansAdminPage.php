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
		// Installed theme/plugin lists for the separate Themes and
		// Plugins plan tabs (v1.20.178): checkbox select instead of
		// typing slugs, with search + pagination in admin.js.
		$plan_themes     = $this->installed_themes( $aggregate ? $aggregate['themes'] : array() );
		$plan_plugins    = $this->installed_plugins( $aggregate ? $aggregate['plugins'] : array() );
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
			'themes'            => $this->slug_list_from_post( 'themes' ),
			'plugins'           => $this->slug_list_from_post( 'plugins' ),
		);
	}

	/**
	 * Allowed slugs from the Themes/Plugins checkbox lists
	 * (v1.20.178). The *_present marker distinguishes "nothing
	 * selected" (empty list) from a stale form; the old
	 * one-slug-per-line textarea is still accepted.
	 *
	 * @param string $key themes|plugins.
	 * @return array|string Slug list, or legacy textarea string.
	 */
	private function slug_list_from_post( $key ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified in handle_actions().
		if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) {
			$slugs = array_map( 'sanitize_text_field', wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per item here, validated in PlanService.
		} elseif ( ! empty( $_POST[ $key . '_present' ] ) ) {
			$slugs = array();
		} else {
			return isset( $_POST[ $key . '_text' ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key . '_text' ] ) ) : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		// Network-active plugins are auto-included for every plan
		// (v1.20.179): never store them in a plan's allowed list,
		// even from a stale form that still shows them.
		if ( 'plugins' === $key ) {
			// Unused plugins are removed from the list too
			// (v1.20.180), so never store them either.
			$slugs = array_values( array_diff( $slugs, $this->network_plugin_slugs(), $this->unused_plugin_slugs() ) );
		}
		return $slugs;
	}

	/**
	 * Slugs of network-active plugins. They run on every store
	 * automatically, so the plan Plugins tab hides them and a
	 * plan never needs to allow them (v1.20.179).
	 *
	 * @return string[]
	 */
	private function network_plugin_slugs() {
		$slugs = array();
		foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) as $file ) {
			$slugs[] = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Plugin files active somewhere: main site or any store.
	 * Network-active files are not included (hidden separately).
	 *
	 * @return string[] Plugin basenames.
	 */
	private function used_plugin_files() {
		static $used = null;
		if ( null !== $used ) {
			return $used;
		}
		$used = array_values( (array) get_option( 'active_plugins', array() ) );
		if ( is_multisite() && function_exists( 'get_sites' ) ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
				if ( (int) $blog_id === get_current_blog_id() ) {
					continue;
				}
				$used = array_merge( $used, array_values( (array) get_blog_option( (int) $blog_id, 'active_plugins', array() ) ) );
			}
		}
		$used = array_values( array_unique( $used ) );
		return $used;
	}

	/**
	 * Slugs of installed plugins that are unused: not network
	 * active and not active on the main site or any store.
	 * Removed from the plan Plugins list (v1.20.180).
	 *
	 * @return string[]
	 */
	private function unused_plugin_slugs() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		$used    = $this->used_plugin_files();
		$slugs   = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( isset( $network[ $file ] ) || in_array( $file, $used, true ) ) {
				continue;
			}
			$slugs[] = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Installed themes for the plan Themes tab, selected first.
	 * A saved slug whose theme is no longer installed stays in
	 * the list (checked, "Not installed") so saving never
	 * silently drops it; unchecking removes it.
	 *
	 * @param string[] $selected Allowed theme slugs.
	 * @return array[] {slug,name,version,status,selected}
	 */
	private function installed_themes( $selected ) {
		$enabled = (array) get_site_option( 'allowedthemes', array() );
		$items   = array();
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$items[ $stylesheet ] = array(
				'slug'     => $stylesheet,
				'name'     => $theme->get( 'Name' ) ? $theme->get( 'Name' ) : $stylesheet,
				'version'  => (string) $theme->get( 'Version' ),
				'status'   => isset( $enabled[ $stylesheet ] ) ? __( 'Network enabled', 'ecommerce-saas-manager' ) : __( 'Not network enabled', 'ecommerce-saas-manager' ),
				'selected' => in_array( $stylesheet, $selected, true ),
			);
		}
		return $this->with_missing_selected( $items, $selected );
	}

	/**
	 * Installed plugins for the plan Plugins tab, selected first.
	 * Network-active plugins are hidden (v1.20.179): they are
	 * auto-included for every plan/store, so there is nothing
	 * to allow. Unused plugins (active nowhere) are removed
	 * from the list too (v1.20.180). Slug is the plugin folder
	 * (file name for
	 * single-file plugins), matching the stored allowed slugs.
	 *
	 * @param string[] $selected Allowed plugin slugs.
	 * @return array[] {slug,name,version,status,selected}
	 */
	private function installed_plugins( $selected ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		// Previously saved network/unused slugs must not
		// reappear as "Not installed" rows.
		$selected = array_values( array_diff( (array) $selected, $this->network_plugin_slugs(), $this->unused_plugin_slugs() ) );
		$used     = $this->used_plugin_files();
		$items    = array();
		foreach ( get_plugins() as $file => $plugin ) {
			// Hide network-active plugins: auto for every plan.
			// Remove unused plugins: active nowhere.
			if ( isset( $network[ $file ] ) || ! in_array( $file, $used, true ) ) {
				continue;
			}
			$slug   = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
			$status = is_plugin_active( $file ) ? __( 'Active', 'ecommerce-saas-manager' ) : __( 'In use', 'ecommerce-saas-manager' );
			// One row per slug.
			if ( isset( $items[ $slug ] ) ) {
				continue;
			}
			$items[ $slug ] = array(
				'slug'     => $slug,
				'name'     => ! empty( $plugin['Name'] ) ? $plugin['Name'] : $slug,
				'version'  => isset( $plugin['Version'] ) ? (string) $plugin['Version'] : '',
				'status'   => $status,
				'selected' => in_array( $slug, $selected, true ),
			);
		}
		return $this->with_missing_selected( $items, $selected );
	}

	/**
	 * Add saved-but-not-installed slugs and sort selected first,
	 * then by name, for the Themes/Plugins pickers.
	 *
	 * @param array    $items    Installed items keyed by slug.
	 * @param string[] $selected Allowed slugs.
	 * @return array[]
	 */
	private function with_missing_selected( $items, $selected ) {
		foreach ( $selected as $slug ) {
			if ( ! isset( $items[ $slug ] ) ) {
				$items[ $slug ] = array(
					'slug'     => $slug,
					'name'     => $slug,
					'version'  => '',
					'status'   => __( 'Not installed', 'ecommerce-saas-manager' ),
					'selected' => true,
				);
			}
		}
		$items = array_values( $items );
		usort(
			$items,
			function ( $a, $b ) {
				if ( $a['selected'] !== $b['selected'] ) {
					return $a['selected'] ? -1 : 1;
				}
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		return $items;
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
