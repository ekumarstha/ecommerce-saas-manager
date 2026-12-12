<?php
/**
 * Website / provisioning REST API (builder spec sections 44, 45, 49).
 *
 * Namespace: /wp-json/saas/v1/
 *   GET    /stores                              list (owner-scoped)
 *   POST   /stores                              create + provision
 *   GET    /stores/{id}                         one store
 *   PUT    /stores/{id}                         update name/business info
 *   POST   /stores/{id}/generate                generate / resume
 *   GET    /provisioning/{job_id}               job progress (section 44)
 *   GET    /stores/{id}/preview                 signed preview link
 *   POST   /stores/{id}/publish                 publish (section 58)
 *   POST   /stores/{id}/unpublish               back to preview
 *   GET    /stores/{id}/health                  health checks
 *   POST   /stores/{id}/remove-sample-products  delete sample products
 *
 * Every route requires authentication. Owners only ever see their
 * own stores; platform admins see all. Quota, subscription, template
 * and subdomain rules are enforced server-side in the service.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provisioning REST controller.
 */
class ProvisioningRestController {

	/** @var WebsiteProvisioningService */
	private $provisioning;

	/**
	 * Constructor.
	 *
	 * @param WebsiteProvisioningService $provisioning Provisioning service.
	 */
	public function __construct( WebsiteProvisioningService $provisioning ) {
		$this->provisioning = $provisioning;
	}

	/**
	 * Register routes.
	 */
	public function register_routes() {
		$id_arg = array(
			'id' => array(
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			'saas/v1',
			'/stores',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_stores' ),
					'permission_callback' => array( $this, 'is_authenticated' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_store' ),
					'permission_callback' => array( $this, 'is_authenticated' ),
				),
			)
		);

		register_rest_route(
			'saas/v1',
			'/stores/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_store' ),
					'permission_callback' => array( $this, 'is_authenticated' ),
					'args'                => $id_arg,
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_store' ),
					'permission_callback' => array( $this, 'is_authenticated' ),
					'args'                => $id_arg,
				),
			)
		);

		$actions = array(
			'generate'               => array( \WP_REST_Server::CREATABLE, 'generate_store' ),
			'preview'                => array( \WP_REST_Server::READABLE, 'preview_store' ),
			'publish'                => array( \WP_REST_Server::CREATABLE, 'publish_store' ),
			'unpublish'              => array( \WP_REST_Server::CREATABLE, 'unpublish_store' ),
			'health'                 => array( \WP_REST_Server::READABLE, 'health_store' ),
			'remove-sample-products' => array( \WP_REST_Server::CREATABLE, 'remove_sample_products' ),
		);
		foreach ( $actions as $action => $definition ) {
			register_rest_route(
				'saas/v1',
				'/stores/(?P<id>\d+)/' . $action,
				array(
					'methods'             => $definition[0],
					'callback'            => array( $this, $definition[1] ),
					'permission_callback' => array( $this, 'is_authenticated' ),
					'args'                => $id_arg,
				)
			);
		}

		register_rest_route(
			'saas/v1',
			'/provisioning/(?P<job_id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_provisioning_job' ),
				'permission_callback' => array( $this, 'is_authenticated' ),
				'args'                => array(
					'job_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Permission: any authenticated user (owner scoping in service).
	 *
	 * @return bool
	 */
	public function is_authenticated() {
		return get_current_user_id() > 0;
	}

	/**
	 * GET /stores — owner-scoped list with status/search/pagination.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_stores( $request ) {
		$result = $this->provisioning->list_stores_for_current_user(
			array(
				'status'   => $request->get_param( 'status' ),
				'search'   => $request->get_param( 'search' ),
				'owner_id' => $request->get_param( 'owner_id' ),
				'limit'    => $request->get_param( 'limit' ) ? absint( $request->get_param( 'limit' ) ) : 100,
				'offset'   => $request->get_param( 'offset' ) ? absint( $request->get_param( 'offset' ) ) : 0,
			)
		);
		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /stores — create a store and start provisioning, from an
	 * onboarding session and/or a direct payload.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_store( $request ) {
		$input = $request->get_json_params();
		if ( ! is_array( $input ) || ! $input ) {
			$input = $request->get_params();
		}
		$result = $this->provisioning->create_store( is_array( $input ) ? $input : array() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response( $result, 201 );
	}

	/**
	 * GET /stores/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_store( $request ) {
		$store = $this->provisioning->get_store_for_current_user( absint( $request['id'] ) );
		if ( ! $store ) {
			return $this->not_found();
		}
		$job = $this->provisioning->repository()->get_latest_job_for_store( (int) $store->id );
		return new \WP_REST_Response(
			array(
				'store' => $this->provisioning->format_store( $store ),
				'job'   => $this->provisioning->format_job( $job ),
			),
			200
		);
	}

	/**
	 * PUT /stores/{id} — name / business-info answers.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_store( $request ) {
		$input  = $request->get_json_params();
		$result = $this->provisioning->update_store( absint( $request['id'] ), is_array( $input ) ? $input : array() );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'store' => $result ), 200 );
	}

	/**
	 * POST /stores/{id}/generate — generate or resume generation.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function generate_store( $request ) {
		$run_now = (bool) $request->get_param( 'run_immediately' )
			&& $this->provisioning->current_user_is_platform_admin();
		$result  = $this->provisioning->generate_store( absint( $request['id'] ), $run_now );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, 202 );
	}

	/**
	 * GET /provisioning/{job_id} — section 44 progress shape.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_provisioning_job( $request ) {
		$result = $this->provisioning->get_job_for_current_user( absint( $request['job_id'] ) );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, 200 );
	}

	/**
	 * GET /stores/{id}/preview — signed preview link.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview_store( $request ) {
		$result = $this->provisioning->preview_store( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /stores/{id}/publish — section 58 checklist, then live.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function publish_store( $request ) {
		$confirmations = $request->get_json_params();
		if ( ! is_array( $confirmations ) ) {
			$confirmations = array();
		}
		if ( isset( $confirmations['confirmations'] ) && is_array( $confirmations['confirmations'] ) ) {
			$confirmations = $confirmations['confirmations'];
		}
		$result = $this->provisioning->publish_store( absint( $request['id'] ), $confirmations );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /stores/{id}/unpublish — back to preview.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function unpublish_store( $request ) {
		$result = $this->provisioning->unpublish_store( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'store' => $result ), 200 );
	}

	/**
	 * GET /stores/{id}/health.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function health_store( $request ) {
		$result = $this->provisioning->health_store( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /stores/{id}/remove-sample-products.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_sample_products( $request ) {
		$result = $this->provisioning->remove_sample_products( absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, 200 );
	}

	/**
	 * Store-not-found error (also used for other owners' stores so
	 * existence is never leaked).
	 *
	 * @return \WP_Error
	 */
	private function not_found() {
		return new \WP_Error(
			'esm_store_not_found',
			__( 'Website not found.', 'ecommerce-saas-manager' ),
			array( 'status' => 404 )
		);
	}
}
