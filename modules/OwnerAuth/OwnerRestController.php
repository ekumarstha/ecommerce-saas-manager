<?php
/**
 * Business-owner auth REST API (Get Started).
 *
 * Namespace: /wp-json/saas/v1/
 *   GET  /owner/options          public form options (plans/types/templates)
 *   GET  /owner/subdomain-check  public availability check
 *   POST /owner/register         DISABLED (403) — Google sign-in only
 *   POST /owner/login            DISABLED (403) — Google sign-in only
 *   POST /owner/websites         authenticated add-website (dashboard)
 *   POST /owner/logout           authenticated
 *   GET  /owner/me               authenticated owner payload
 *
 * Registration/login set the WordPress auth cookie and return a fresh
 * REST nonce so the page can call authenticated endpoints (such as
 * GET /provisioning/{job_id}) without a reload.
 *
 * @package EcommerceSaasManager\Modules\OwnerAuth
 */

namespace EcommerceSaasManager\Modules\OwnerAuth;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owner auth REST controller.
 */
class OwnerRestController {

	/** @var OwnerAuthService */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param OwnerAuthService $service Owner auth service.
	 */
	public function __construct( OwnerAuthService $service ) {
		$this->service = $service;
	}

	/**
	 * Register routes.
	 */
	public function register_routes() {
		register_rest_route(
			'saas/v1',
			'/owner/options',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'options' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'saas/v1',
			'/owner/subdomain-check',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'subdomain_check' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'subdomain' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'saas/v1',
			'/owner/register',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'register' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'saas/v1',
			'/owner/login',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'login' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'saas/v1',
			'/owner/websites',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_website' ),
				'permission_callback' => array( $this, 'is_authenticated' ),
			)
		);

		register_rest_route(
			'saas/v1',
			'/owner/websites/(?P<id>\d+)/publish',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'publish_website' ),
				'permission_callback' => array( $this, 'is_authenticated' ),
			)
		);

		register_rest_route(
			'saas/v1',
			'/owner/logout',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'logout' ),
				'permission_callback' => array( $this, 'is_authenticated' ),
			)
		);

		register_rest_route(
			'saas/v1',
			'/owner/me',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'me' ),
				'permission_callback' => array( $this, 'is_authenticated' ),
			)
		);
	}

	/**
	 * Permission: any authenticated user.
	 *
	 * @return bool
	 */
	public function is_authenticated() {
		return get_current_user_id() > 0;
	}

	/**
	 * GET /owner/options.
	 *
	 * @return \WP_REST_Response
	 */
	public function options() {
		return rest_ensure_response( $this->service->options() );
	}

	/**
	 * GET /owner/subdomain-check.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function subdomain_check( $request ) {
		$result = $this->service->subdomain_check( (string) $request->get_param( 'subdomain' ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * POST /owner/register.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function register( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- disabled endpoint.
		return $this->password_auth_disabled();
	}

	/**
	 * Owner email/password auth is disabled (anti-spam): owners sign
	 * in with Google only. Super-admin wp-login.php is untouched.
	 *
	 * @return \WP_Error
	 */
	private function password_auth_disabled() {
		return new \WP_Error(
			'owner_password_auth_disabled',
			__( 'Email and password sign-in is disabled. Please continue with Google.', 'ecommerce-saas-manager' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * POST /owner/login.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function login( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- disabled endpoint.
		return $this->password_auth_disabled();
	}

	/**
	 * POST /owner/websites — add a website for the signed-in owner.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_website( $request ) {
		$result = $this->service->create_website( $this->json_params( $request ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = rest_ensure_response( $result );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * POST /owner/websites/{id}/publish — Publish Site button on
	 * the build-success screen. Ownership + entitled plan are
	 * enforced inside publish_live_store().
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function publish_website( $request ) {
		$result = $this->service->publish_website( (int) $request->get_param( 'id' ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * POST /owner/logout.
	 *
	 * @return \WP_REST_Response
	 */
	public function logout() {
		return rest_ensure_response( $this->service->logout() );
	}

	/**
	 * GET /owner/me.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function me() {
		$result = $this->service->me();
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * JSON body params (falls back to form params).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private function json_params( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) || ! $params ) {
			$params = $request->get_params();
		}
		return is_array( $params ) ? $params : array();
	}
}
