<?php
/**
 * Platform REST API (spec section 51).
 *
 * Namespace: /wp-json/saas/v1/
 * Phase 1 exposes only a status endpoint. Platform, website and
 * customer endpoints arrive with their phases. Every endpoint enforces
 * authentication, authorization, tenant isolation and rate limits —
 * permission callbacks are mandatory, never optional.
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
