<?php
/**
 * Platform REST API (spec section 51).
 *
 * Namespace: /wp-json/saas/v1/
 * Phase 1 exposes a status endpoint; Phase 2 adds the public plan
 * endpoints (spec section 51). Remaining platform, website and
 * customer endpoints arrive with their phases. Every endpoint has a
 * permission callback: network-admin for platform data, and public
 * only for public pricing-plan data (no secrets, no private plans).
 *
 * @package EcommerceSaasManager\REST
 */

namespace EcommerceSaasManager\REST;

use EcommerceSaasManager\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller.
 */
class RestController {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin instance.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		register_rest_route(
			'saas/v1',
			'/status',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( $this, 'can_manage_platform' ),
			)
		);

		// Public pricing data: only public + active plans are returned.
		register_rest_route(
			'saas/v1',
			'/plans',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_plans' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'saas/v1',
			'/plans/(?P<id>\\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_plan' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * GET /saas/v1/plans — public active plans with pricing, features
	 * and limits (spec section 51).
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_plans( $request ) {
		$service = $this->plugin->plans();
		$plans   = array();

		foreach ( $service->repository()->get_plans( true, true ) as $plan ) {
			$aggregate = $service->get_plan_aggregate( $plan->id );
			if ( $aggregate ) {
				$plans[] = $service->format_plan_for_rest( $aggregate );
			}
		}

		return rest_ensure_response( $plans );
	}

	/**
	 * GET /saas/v1/plans/{id} — one public active plan.
	 *
	 * Private or inactive plans return 404, exactly like a missing
	 * plan, so their existence is not disclosed.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_plan( $request ) {
		$service   = $this->plugin->plans();
		$plan_id   = absint( $request->get_param( 'id' ) );
		$aggregate = $service->get_plan_aggregate( $plan_id );

		if ( ! $aggregate
			|| empty( $aggregate['plan']->is_public )
			|| 'active' !== $aggregate['plan']->status
		) {
			return new \WP_Error(
				'esm_plan_not_found',
				__( 'Plan not found.', 'ecommerce-saas-manager' ),
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response( $service->format_plan_for_rest( $aggregate ) );
	}

	/**
	 * Permission callback: network administrators only.
	 *
	 * @return bool
	 */
	public function can_manage_platform() {
		return current_user_can( 'manage_network' );
	}

	/**
	 * GET /saas/v1/status — platform health summary.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function get_status( $request ) {
		$migrator = $this->plugin->migrator();

		return rest_ensure_response(
			array(
				'plugin'       => 'ecommerce-saas-manager',
				'version'      => ECOMMERCE_SAAS_MANAGER_VERSION,
				'multisite'    => is_multisite(),
				'db_version'   => $migrator->get_current_version(),
				'needs_update' => $migrator->needs_update(),
			)
		);
	}
}
