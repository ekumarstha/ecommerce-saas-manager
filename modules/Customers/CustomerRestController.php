<?php
/**
 * Customer REST API (builder spec sections 30 + 49).
 *
 * Namespace: /wp-json/saas/v1/ — resolved against the CURRENT site,
 * so store1.shopeyai.com and store2.shopeyai.com have fully
 * independent customer accounts, sessions and orders. The platform
 * main site (store front) does not accept customer accounts unless a
 * store record exists for it.
 *
 * Auth endpoints are public but rate-limited and enumeration-safe
 * (generic messages; forgot-password always succeeds outwardly).
 * Account endpoints authenticate with the host-only customer session
 * cookie and, for mutations, require the X-SaaS-CSRF header our SDK
 * sends (blocks classic form CSRF alongside SameSite=Lax).
 * Passwords and token values are never returned or logged.
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

use EcommerceSaasManager\Modules\Newsletter\NewsletterService;
use EcommerceSaasManager\Modules\Provisioning\DemoSite;
use EcommerceSaasManager\Modules\Security\RegisterGuard;
use EcommerceSaasManager\Tenant\TenantContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer REST controller.
 */
class CustomerRestController {

	/**
	 * Auth service.
	 *
	 * @var CustomerAuthService
	 */
	private $auth;

	/**
	 * WooCommerce bridge.
	 *
	 * @var WooCommerceBridge
	 */
	private $bridge;

	/**
	 * Tenant context.
	 *
	 * @var TenantContext
	 */
	private $tenant;

	/**
	 * Customer resolved by the permission callback for this request.
	 *
	 * @var object|null
	 */
	private $current_customer = null;

	/**
	 * Constructor.
	 *
	 * @param CustomerAuthService $auth Auth service.
	 * @param WooCommerceBridge   $bridge WooCommerce bridge.
	 * @param TenantContext       $tenant Tenant context.
	 */
	public function __construct( CustomerAuthService $auth, WooCommerceBridge $bridge, TenantContext $tenant ) {
		$this->auth   = $auth;
		$this->bridge = $bridge;
		$this->tenant = $tenant;
	}

	/**
	 * Register customer routes.
	 */
	public function register_routes() {
		$public_routes = array(
			'/auth/register'            => 'register',
			'/auth/login'               => 'login',
			'/auth/logout'              => 'logout',
			'/auth/forgot-password'     => 'forgot_password',
			'/auth/reset-password'      => 'reset_password',
			'/auth/verify-email'        => 'verify_email',
			'/auth/resend-verification' => 'resend_verification',
		);
		foreach ( $public_routes as $route => $handler ) {
			register_rest_route(
				'saas/v1',
				$route,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $handler ),
					'permission_callback' => array( $this, 'can_use_customer_api' ),
				)
			);
		}

		register_rest_route(
			'saas/v1',
			'/auth/session',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'session' ),
				'permission_callback' => array( $this, 'can_use_customer_api' ),
			)
		);

		$account_routes = array(
			'/customer/profile'         => array(
				array( \WP_REST_Server::READABLE, 'get_profile' ),
				array( \WP_REST_Server::EDITABLE, 'update_profile' ),
				array( \WP_REST_Server::DELETABLE, 'delete_profile' ),
			),
			'/customer/change-password' => array(
				array( \WP_REST_Server::CREATABLE, 'change_password' ),
			),
			'/customer/orders'          => array(
				array( \WP_REST_Server::READABLE, 'get_orders' ),
			),
			'/customer/addresses'       => array(
				array( \WP_REST_Server::READABLE, 'get_addresses' ),
				array( \WP_REST_Server::CREATABLE, 'create_address' ),
			),
			'/customer/addresses/(?P<id>\d+)' => array(
				array( \WP_REST_Server::EDITABLE, 'update_address' ),
				array( \WP_REST_Server::DELETABLE, 'delete_address' ),
			),
		);
		foreach ( $account_routes as $route => $definitions ) {
			$endpoints = array();
			foreach ( $definitions as $definition ) {
				$endpoints[] = array(
					'methods'             => $definition[0],
					'callback'            => array( $this, $definition[1] ),
					'permission_callback' => array( $this, 'require_customer' ),
				);
			}
			register_rest_route( 'saas/v1', $route, $endpoints );
		}
	}

	// -----------------------------------------------------------------
	// Permission callbacks
	// -----------------------------------------------------------------

	/**
	 * Customer accounts exist on store sites, not on the platform
	 * main site (unless a store record exists for it).
	 *
	 * @return true|\WP_Error
	 */
	public function can_use_customer_api() {
		if ( $this->tenant->is_main_site()
			&& ! $this->tenant->get_store_by_blog_id( get_current_blog_id() )
		) {
			return new \WP_Error(
				'esm_customer_not_a_store',
				__( 'Customer accounts are available on store websites.', 'ecommerce-saas-manager' ),
				array( 'status' => 404 )
			);
		}
		return true;
	}

	/**
	 * Require a valid customer session (+ CSRF header on mutations).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function require_customer( $request ) {
		$store_check = $this->can_use_customer_api();
		if ( is_wp_error( $store_check ) ) {
			return $store_check;
		}

		$this->current_customer = $this->auth->current_customer( get_current_blog_id() );
		if ( ! $this->current_customer ) {
			return new \WP_Error(
				'esm_customer_unauthorized',
				__( 'Please sign in to continue.', 'ecommerce-saas-manager' ),
				array( 'status' => 401 )
			);
		}

		if ( 'GET' !== $request->get_method() ) {
			/**
			 * Require the SDK CSRF header on authenticated mutations.
			 *
			 * @param bool $required Default true.
			 */
			$required = apply_filters( 'ecommerce_saas_manager_customer_require_csrf_header', true );
			if ( $required && ! $request->get_header( 'x-saas-csrf' ) ) {
				return new \WP_Error(
					'esm_customer_csrf_required',
					__( 'This request could not be verified. Please reload and try again.', 'ecommerce-saas-manager' ),
					array( 'status' => 403 )
				);
			}
		}

		return true;
	}

	// -----------------------------------------------------------------
	// Auth endpoints
	// -----------------------------------------------------------------

	/**
	 * POST /saas/v1/auth/register
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function register( $request ) {
		$blog_id = get_current_blog_id();
		if ( DemoSite::is_demo_blog( $blog_id ) ) {
			return new \WP_Error(
				'esm_customer_registration_closed',
				__( 'This is a demo site. Registration is disabled.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}
		$limited = $this->rate_limited( $blog_id, 'register', $this->auth->client_ip(), 5, HOUR_IN_SECONDS );
		if ( $limited ) {
			return $limited;
		}
		// Live user stores: captcha popup answer + spam identity
		// check, same as the WooCommerce register form.
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		$name  = trim( sanitize_text_field( (string) $request->get_param( 'first_name' ) ) . ' ' . sanitize_text_field( (string) $request->get_param( 'last_name' ) ) );
		if ( RegisterGuard::is_spam_identity( '', $email, $name ) ) {
			return new \WP_Error(
				'esm_customer_registration_spam',
				RegisterGuard::spam_message(),
				array( 'status' => 422 )
			);
		}
		if ( ! NewsletterService::verify_register_challenge( (string) $request->get_param( 'math_token' ), $request->get_param( 'math_answer' ) ) ) {
			$error = new \WP_Error(
				'esm_customer_registration_math',
				RegisterGuard::math_message(),
				array( 'status' => 422 )
			);
			$error->add_data( array( 'status' => 422, 'challenge' => NewsletterService::fresh_challenge() ), 'esm_customer_registration_math' );
			return $error;
		}

		$result = $this->auth->register(
			$blog_id,
			array(
				'email'      => sanitize_email( (string) $request->get_param( 'email' ) ),
				'password'   => (string) $request->get_param( 'password' ),
				'first_name' => sanitize_text_field( (string) $request->get_param( 'first_name' ) ),
				'last_name'  => sanitize_text_field( (string) $request->get_param( 'last_name' ) ),
				'phone'      => sanitize_text_field( (string) $request->get_param( 'phone' ) ),
			)
		);

		$verification_required = CustomerSettings::is_enabled( 'require_email_verification', $blog_id );

		if ( is_wp_error( $result ) ) {
			if ( 'esm_customer_email_exists' === $result->get_error_code() ) {
				/**
				 * A registration used an existing email (email phase can
				 * notify the account holder; response stays generic).
				 *
				 * @param int    $blog_id Site ID.
				 * @param string $email Email used.
				 */
				do_action(
					'ecommerce_saas_manager_customer_registration_duplicate',
					$blog_id,
					sanitize_email( (string) $request->get_param( 'email' ) )
				);

				if ( $verification_required ) {
					// Identical to a fresh registration response.
					return $this->verification_pending_response();
				}

				return new \WP_Error(
					'esm_customer_registration_unavailable',
					__( 'Unable to register with these details. Try signing in or resetting your password.', 'ecommerce-saas-manager' ),
					array( 'status' => 422 )
				);
			}
			return $result;
		}

		if ( $verification_required ) {
			return $this->verification_pending_response();
		}

		$response = rest_ensure_response(
			array(
				'customer'              => $this->auth->format_customer( $result['customer'] ),
				'verification_required' => false,
				'message'               => __( 'Welcome! Your account has been created.', 'ecommerce-saas-manager' ),
			)
		);
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * POST /saas/v1/auth/login
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function login( $request ) {
		$blog_id = get_current_blog_id();
		$email   = CustomerAuthService::normalize_email( (string) $request->get_param( 'email' ) );
		$ip      = $this->auth->client_ip();

		$limited = $this->rate_limited( $blog_id, 'login_email', $ip . '|' . $email, 10, 15 * MINUTE_IN_SECONDS );
		if ( ! $limited ) {
			$limited = $this->rate_limited( $blog_id, 'login_ip', $ip, 30, 15 * MINUTE_IN_SECONDS );
		}
		if ( $limited ) {
			return $limited;
		}

		$result = $this->auth->login(
			$blog_id,
			$email,
			(string) $request->get_param( 'password' ),
			(bool) $request->get_param( 'remember' ),
			sanitize_text_field( (string) $request->get_param( 'device' ) )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'customer' => $this->auth->format_customer( $result['customer'] ),
				'message'  => __( 'Signed in successfully.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * POST /saas/v1/auth/logout
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function logout( $request ) {
		unset( $request );
		$this->auth->logout( get_current_blog_id() );

		return rest_ensure_response( array( 'logged_out' => true ) );
	}

	/**
	 * POST /saas/v1/auth/forgot-password — always generic success.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function forgot_password( $request ) {
		$blog_id = get_current_blog_id();
		$email   = CustomerAuthService::normalize_email( (string) $request->get_param( 'email' ) );
		$ip      = $this->auth->client_ip();

		$limited = $this->rate_limited( $blog_id, 'forgot_email', $ip . '|' . $email, 5, HOUR_IN_SECONDS );
		if ( ! $limited ) {
			$limited = $this->rate_limited( $blog_id, 'forgot_ip', $ip, 20, HOUR_IN_SECONDS );
		}
		if ( $limited ) {
			return $limited;
		}

		$this->auth->request_password_reset( $blog_id, $email );

		return rest_ensure_response(
			array(
				'message' => __( 'If an account exists for this email, a password reset link has been sent.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * POST /saas/v1/auth/reset-password
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reset_password( $request ) {
		$blog_id = get_current_blog_id();
		$limited = $this->rate_limited( $blog_id, 'reset', $this->auth->client_ip(), 10, HOUR_IN_SECONDS );
		if ( $limited ) {
			return $limited;
		}

		$result = $this->auth->reset_password(
			$blog_id,
			(string) $request->get_param( 'token' ),
			(string) $request->get_param( 'password' )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'message' => __( 'Your password has been reset. Please sign in.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * POST /saas/v1/auth/verify-email
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function verify_email( $request ) {
		$blog_id = get_current_blog_id();
		$limited = $this->rate_limited( $blog_id, 'verify', $this->auth->client_ip(), 20, HOUR_IN_SECONDS );
		if ( $limited ) {
			return $limited;
		}

		$result = $this->auth->verify_email( $blog_id, (string) $request->get_param( 'token' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'customer' => $this->auth->format_customer( $result ),
				'message'  => __( 'Your email address has been verified. Please sign in.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * POST /saas/v1/auth/resend-verification — always generic success.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function resend_verification( $request ) {
		$blog_id = get_current_blog_id();
		$email   = CustomerAuthService::normalize_email( (string) $request->get_param( 'email' ) );
		$limited = $this->rate_limited( $blog_id, 'resend_verify', $this->auth->client_ip() . '|' . $email, 5, HOUR_IN_SECONDS );
		if ( $limited ) {
			return $limited;
		}

		$this->auth->request_email_verification( $blog_id, $email );

		return rest_ensure_response(
			array(
				'message' => __( 'If this email needs verification, a new verification link has been sent.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * GET /saas/v1/auth/session — auth state + public account settings
	 * for login/register UI rendering.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function session( $request ) {
		unset( $request );
		$blog_id  = get_current_blog_id();
		$customer = $this->auth->current_customer( $blog_id );
		$settings = CustomerSettings::get( $blog_id );

		return rest_ensure_response(
			array(
				'authenticated' => (bool) $customer,
				'customer'      => $customer ? $this->auth->format_customer( $customer ) : null,
				'settings'      => array(
					'allow_registration'         => (bool) $settings['allow_registration'],
					'guest_checkout'             => (bool) $settings['guest_checkout'],
					'require_email_verification' => (bool) $settings['require_email_verification'],
					'google_login'               => (bool) $settings['google_login'],
					'apple_login'                => (bool) $settings['apple_login'],
					'saved_addresses'            => (bool) $settings['saved_addresses'],
					'order_history'              => (bool) $settings['order_history'],
					'wishlist'                   => (bool) $settings['wishlist'],
					'account_deletion'           => (bool) $settings['account_deletion'],
				),
			)
		);
	}

	// -----------------------------------------------------------------
	// Account endpoints (session-authenticated)
	// -----------------------------------------------------------------

	/**
	 * GET /saas/v1/customer/profile
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_profile( $request ) {
		unset( $request );

		return rest_ensure_response(
			array( 'customer' => $this->auth->format_customer( $this->current_customer ) )
		);
	}

	/**
	 * PUT /saas/v1/customer/profile
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_profile( $request ) {
		$data = array();
		foreach ( array( 'first_name', 'last_name', 'display_name', 'phone' ) as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				$data[ $field ] = sanitize_text_field( (string) $request->get_param( $field ) );
			}
		}

		$result = $this->auth->update_profile( get_current_blog_id(), $this->current_customer->id, $data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array( 'customer' => $this->auth->format_customer( $result ) )
		);
	}

	/**
	 * DELETE /saas/v1/customer/profile — delete account (password
	 * confirmation required).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_profile( $request ) {
		$result = $this->auth->delete_account(
			get_current_blog_id(),
			$this->current_customer->id,
			(string) $request->get_param( 'password' )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'deleted' => true,
				'message' => __( 'Your account has been deleted.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * POST /saas/v1/customer/change-password
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function change_password( $request ) {
		$blog_id = get_current_blog_id();
		$result  = $this->auth->change_password(
			$blog_id,
			$this->current_customer->id,
			(string) $request->get_param( 'current_password' ),
			(string) $request->get_param( 'new_password' ),
			$this->auth->session_token_from_cookie( $blog_id )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'changed' => true,
				'message' => __( 'Your password has been changed.', 'ecommerce-saas-manager' ),
			)
		);
	}

	/**
	 * GET /saas/v1/customer/orders — own orders only.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_orders( $request ) {
		$blog_id  = get_current_blog_id();
		$per_page = absint( $request->get_param( 'per_page' ) );
		$per_page = $per_page > 0 ? min( 100, $per_page ) : 20;
		$page     = absint( $request->get_param( 'page' ) );
		$offset   = $page > 1 ? ( $page - 1 ) * $per_page : 0;

		$orders = array();
		foreach ( $this->bridge->get_customer_orders( $blog_id, $this->current_customer->id, $per_page, $offset ) as $order ) {
			$orders[] = $this->bridge->format_order( $order );
		}

		return rest_ensure_response(
			array(
				'orders'             => $orders,
				'woocommerce_active' => WooCommerceBridge::is_woocommerce_active(),
			)
		);
	}

	/**
	 * GET /saas/v1/customer/addresses
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_addresses( $request ) {
		unset( $request );
		$repository = $this->auth->repository( get_current_blog_id() );

		$addresses = array();
		foreach ( $repository->list_addresses( $this->current_customer->id ) as $address ) {
			$addresses[] = $this->auth->format_address( $address );
		}

		return rest_ensure_response( array( 'addresses' => $addresses ) );
	}

	/**
	 * POST /saas/v1/customer/addresses
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_address( $request ) {
		$result = $this->auth->save_address(
			get_current_blog_id(),
			$this->current_customer->id,
			$this->address_input( $request )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$response = rest_ensure_response( array( 'address' => $this->auth->format_address( $result ) ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PUT /saas/v1/customer/addresses/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_address( $request ) {
		$result = $this->auth->save_address(
			get_current_blog_id(),
			$this->current_customer->id,
			$this->address_input( $request ),
			absint( $request->get_param( 'id' ) )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( array( 'address' => $this->auth->format_address( $result ) ) );
	}

	/**
	 * DELETE /saas/v1/customer/addresses/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_address( $request ) {
		$result = $this->auth->delete_address(
			get_current_blog_id(),
			$this->current_customer->id,
			absint( $request->get_param( 'id' ) )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( array( 'deleted' => true ) );
	}

	// -----------------------------------------------------------------
	// Internals
	// -----------------------------------------------------------------

	/**
	 * Generic verification-pending registration response. Identical
	 * for new and duplicate emails (no enumeration).
	 *
	 * @return \WP_REST_Response
	 */
	private function verification_pending_response() {
		$response = rest_ensure_response(
			array(
				'customer'              => null,
				'verification_required' => true,
				'message'               => __( 'If this email can be registered, a verification link has been sent.', 'ecommerce-saas-manager' ),
			)
		);
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * Address fields from request params.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private function address_input( $request ) {
		$input = array();
		foreach ( array( 'type', 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone', 'email' ) as $field ) {
			$input[ $field ] = (string) $request->get_param( $field );
		}
		$input['is_default'] = (bool) $request->get_param( 'is_default' );

		return $input;
	}

	/**
	 * Rate-limit check; returns a 429 error when exceeded.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $action Action key.
	 * @param string $identifier IP or IP|email.
	 * @param int    $limit Max events per window.
	 * @param int    $window_seconds Window length.
	 * @return \WP_Error|null
	 */
	private function rate_limited( $blog_id, $action, $identifier, $limit, $window_seconds ) {
		$result = $this->auth->rate_limit( $blog_id, $action, $identifier, $limit, $window_seconds );
		if ( $result['allowed'] ) {
			return null;
		}

		return new \WP_Error(
			'esm_customer_rate_limited',
			__( 'Too many attempts. Please wait a few minutes and try again.', 'ecommerce-saas-manager' ),
			array(
				'status'      => 429,
				'retry_after' => $result['retry_after'],
			)
		);
	}
}
