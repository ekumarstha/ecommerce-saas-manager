<?php
/**
 * Platform REST API (spec section 51).
 *
 * Namespace: /wp-json/saas/v1/
 * Phase 1 exposes a status endpoint; Phase 2 adds the public plan
 * endpoints; Phase 3 adds owner-scoped subscription/invoice/payment
 * endpoints and the signed Stripe webhook (spec section 51);
 * v1.3.0 adds website types + onboarding (builder spec section 49). Every
 * endpoint has a permission callback: network-admin for platform
 * data, authenticated owner for their own billing records, public
 * only for public pricing data and the signature-verified webhook.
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

		// Phase 3: owner-scoped billing endpoints (authenticated).
		$owner_routes = array(
			'/subscriptions/current'   => array( \WP_REST_Server::READABLE, 'get_current_subscription' ),
			'/subscriptions/create'    => array( \WP_REST_Server::CREATABLE, 'create_subscription' ),
			'/subscriptions/upgrade'   => array( \WP_REST_Server::CREATABLE, 'upgrade_subscription' ),
			'/subscriptions/downgrade' => array( \WP_REST_Server::CREATABLE, 'downgrade_subscription' ),
			'/subscriptions/cancel'    => array( \WP_REST_Server::CREATABLE, 'cancel_subscription' ),
			'/subscriptions/resume'    => array( \WP_REST_Server::CREATABLE, 'resume_subscription' ),
			'/invoices'                => array( \WP_REST_Server::READABLE, 'get_invoices' ),
			'/payments'                => array( \WP_REST_Server::READABLE, 'get_payments' ),
		);
		foreach ( $owner_routes as $route => $definition ) {
			register_rest_route(
				'saas/v1',
				$route,
				array(
					'methods'             => $definition[0],
					'callback'            => array( $this, $definition[1] ),
					'permission_callback' => array( $this, 'is_authenticated' ),
				)
			);
		}

		// Website types + onboarding (v1.3.0, spec section 49).
		// Public read for types/categories/questions/templates;
		// sessions are authenticated and owner-scoped.
		$public_builder_routes = array(
			'/website-types'                    => 'get_website_types',
			'/website-types/(?P<id>\d+)/categories' => 'get_website_type_categories',
			'/onboarding/questions'             => 'get_onboarding_questions',
			'/onboarding/templates'             => 'get_onboarding_templates',
		);
		foreach ( $public_builder_routes as $route => $handler ) {
			register_rest_route(
				'saas/v1',
				$route,
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, $handler ),
					'permission_callback' => '__return_true',
				)
			);
		}
		register_rest_route(
			'saas/v1',
			'/onboarding/validate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'validate_onboarding' ),
				'permission_callback' => '__return_true',
			)
		);
		$session_routes = array(
			'/onboarding/session'                  => array( \WP_REST_Server::CREATABLE, 'create_onboarding_session' ),
			'/onboarding/session/(?P<id>\d+)'     => array( 'PUT', 'update_onboarding_session' ),
			'/onboarding/complete'                 => array( \WP_REST_Server::CREATABLE, 'complete_onboarding' ),
		);
		foreach ( $session_routes as $route => $definition ) {
			register_rest_route(
				'saas/v1',
				$route,
				array(
					'methods'             => $definition[0],
					'callback'            => array( $this, $definition[1] ),
					'permission_callback' => array( $this, 'is_authenticated' ),
				)
			);
		}

		// Stripe webhook: public route, signature verified in handler.
		register_rest_route(
			'saas/v1',
			'/webhooks/stripe',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'stripe_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Permission callback: any authenticated user. Handlers scope
	 * every record to the current user (billing managers excepted).
	 *
	 * @return bool
	 */
	public function is_authenticated() {
		return is_user_logged_in();
	}

	/**
	 * GET /saas/v1/subscriptions/current
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_current_subscription( $request ) {
		$owner_id     = $this->resolve_owner_id( $request );
		$subscription = $this->plugin->subscriptions()->repository()->get_current_for_owner( $owner_id );
		if ( ! $subscription ) {
			return new \WP_Error(
				'esm_subscription_not_found',
				__( 'No subscription found.', 'ecommerce-saas-manager' ),
				array( 'status' => 404 )
			);
		}
		return rest_ensure_response(
			array( 'subscription' => $this->plugin->subscriptions()->format_for_rest( $subscription ) )
		);
	}

	/**
	 * POST /saas/v1/subscriptions/create
	 *
	 * Stripe subscriptions are created pending and return a Checkout
	 * URL; only a verified webhook activates them.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_subscription( $request ) {
		$service  = $this->plugin->subscriptions();
		$owner_id = $this->resolve_owner_id( $request );

		$billing_cycle = sanitize_key( (string) $request->get_param( 'billing_cycle' ) );
		$provider      = sanitize_key( (string) $request->get_param( 'provider' ) );
		if ( '' === $provider ) {
			$provider = $this->plugin->stripe_settings()->is_configured() ? 'stripe' : 'manual';
		}

		$subscription = $service->create_subscription(
			array(
				'owner_id'            => $owner_id,
				'plan_id'             => absint( $request->get_param( 'plan_id' ) ),
				'billing_cycle'       => '' !== $billing_cycle ? $billing_cycle : 'monthly',
				'provider'            => $provider,
				'coupon_code'         => sanitize_text_field( (string) $request->get_param( 'coupon_code' ) ),
				'use_trial'           => null === $request->get_param( 'use_trial' ) ? true : (bool) $request->get_param( 'use_trial' ),
				'require_public_plan' => true,
			)
		);
		if ( is_wp_error( $subscription ) ) {
			return $subscription;
		}

		$response = array( 'subscription' => $service->format_for_rest( $subscription ) );

		if ( 'stripe' === $subscription->provider ) {
			$checkout = $this->plugin->stripe()->create_checkout_session(
				$subscription,
				array(
					'success_url' => esc_url_raw( (string) $request->get_param( 'success_url' ) ),
					'cancel_url'  => esc_url_raw( (string) $request->get_param( 'cancel_url' ) ),
				)
			);
			if ( is_wp_error( $checkout ) ) {
				$response['checkout_error'] = $checkout->get_error_message();
			} else {
				$response['checkout_url'] = $checkout['checkout_url'];
				$response['session_id']   = $checkout['session_id'];
			}
		}

		$rest_response = rest_ensure_response( $response );
		$rest_response->set_status( 201 );
		return $rest_response;
	}

	/**
	 * POST /saas/v1/subscriptions/upgrade
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upgrade_subscription( $request ) {
		return $this->change_plan( $request, 'upgrade' );
	}

	/**
	 * POST /saas/v1/subscriptions/downgrade
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function downgrade_subscription( $request ) {
		return $this->change_plan( $request, 'downgrade' );
	}

	/**
	 * Shared upgrade/downgrade handler.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $direction upgrade|downgrade.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function change_plan( $request, $direction ) {
		$subscription = $this->resolve_subscription( $request );
		if ( is_wp_error( $subscription ) ) {
			return $subscription;
		}

		$result = $this->plugin->subscriptions()->change_plan(
			$subscription->id,
			absint( $request->get_param( 'plan_id' ) ),
			sanitize_key( (string) $request->get_param( 'billing_cycle' ) ),
			$direction
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'subscription' => $this->plugin->subscriptions()->format_for_rest( $result['subscription'] ),
				'proration'    => $result['proration'],
				'invoice_id'   => $result['invoice_id'] ? (int) $result['invoice_id'] : null,
			)
		);
	}

	/**
	 * POST /saas/v1/subscriptions/cancel
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function cancel_subscription( $request ) {
		$subscription = $this->resolve_subscription( $request );
		if ( is_wp_error( $subscription ) ) {
			return $subscription;
		}

		$at_period_end = $request->get_param( 'at_period_end' );
		if ( null === $at_period_end ) {
			$settings      = $this->plugin->stripe_settings()->get_settings();
			$at_period_end = 'immediate' !== $settings['cancel_behavior'];
		}

		$result = $this->plugin->subscriptions()->cancel( $subscription->id, (bool) $at_period_end );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array( 'subscription' => $this->plugin->subscriptions()->format_for_rest( $result ) )
		);
	}

	/**
	 * POST /saas/v1/subscriptions/resume
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function resume_subscription( $request ) {
		$subscription = $this->resolve_subscription( $request );
		if ( is_wp_error( $subscription ) ) {
			return $subscription;
		}

		$result = $this->plugin->subscriptions()->resume( $subscription->id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array( 'subscription' => $this->plugin->subscriptions()->format_for_rest( $result ) )
		);
	}

	/**
	 * GET /saas/v1/invoices — owner's invoices only.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_invoices( $request ) {
		$owner_id = $this->resolve_owner_id( $request );
		$args     = array(
			'owner_id' => $owner_id,
			'limit'    => $this->page_limit( $request ),
			'offset'   => $this->page_offset( $request ),
		);
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		if ( in_array( $status, array( 'paid', 'unpaid', 'overdue', 'refunded', 'void' ), true ) ) {
			$args['status'] = $status;
		}

		$invoices = array();
		foreach ( $this->plugin->invoices()->repository()->list_invoices( $args ) as $invoice ) {
			$invoices[] = $this->plugin->invoices()->format_for_rest( $invoice );
		}

		return rest_ensure_response( array( 'invoices' => $invoices ) );
	}

	/**
	 * GET /saas/v1/payments — owner's payments only.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_payments( $request ) {
		$owner_id = $this->resolve_owner_id( $request );
		$args     = array(
			'owner_id' => $owner_id,
			'limit'    => $this->page_limit( $request ),
			'offset'   => $this->page_offset( $request ),
		);
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		if ( in_array( $status, array( 'completed', 'pending', 'failed', 'refunded', 'partially_refunded' ), true ) ) {
			$args['status'] = $status;
		}

		$payments = array();
		foreach ( $this->plugin->payments()->repository()->list_payments( $args ) as $payment ) {
			$payments[] = $this->plugin->payments()->format_for_rest( $payment );
		}

		return rest_ensure_response( array( 'payments' => $payments ) );
	}

	/**
	 * GET /saas/v1/website-types — active website types.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_website_types( $request ) {
		$service = $this->plugin->website_types();
		$types   = array();
		foreach ( $service->repository()->list_types( true ) as $type ) {
			$types[] = $service->format_type_for_rest( $type );
		}
		return rest_ensure_response( array( 'website_types' => $types ) );
	}

	/**
	 * GET /saas/v1/website-types/{id}/categories.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_website_type_categories( $request ) {
		$service = $this->plugin->website_types();
		$type    = $service->repository()->get_type( absint( $request->get_param( 'id' ) ) );
		if ( ! $type || 'active' !== $type->status ) {
			return new \WP_Error( 'esm_website_type_not_found', __( 'Website type not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$categories = array();
		foreach ( $service->repository()->list_categories( $type->id, true ) as $category ) {
			$categories[] = $service->format_category_for_rest( $category );
		}
		return rest_ensure_response(
			array(
				'website_type' => $service->format_type_for_rest( $type ),
				'categories'   => $categories,
			)
		);
	}

	/**
	 * Onboarding scope filters from request params (IDs or slugs).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private function onboarding_filters( $request ) {
		$repository = $this->plugin->website_types()->repository();
		$type_id    = absint( $request->get_param( 'website_type_id' ) );
		if ( ! $type_id && $request->get_param( 'website_type' ) ) {
			$type    = $repository->get_type_by_slug( sanitize_title( (string) $request->get_param( 'website_type' ) ) );
			$type_id = $type ? (int) $type->id : 0;
		}
		return array(
			'website_type_id'         => $type_id > 0 ? $type_id : null,
			'business_category_id'    => absint( $request->get_param( 'business_category_id' ) ) > 0 ? absint( $request->get_param( 'business_category_id' ) ) : null,
			'business_subcategory_id' => absint( $request->get_param( 'business_subcategory_id' ) ) > 0 ? absint( $request->get_param( 'business_subcategory_id' ) ) : null,
			'group_key'               => sanitize_key( (string) $request->get_param( 'group_key' ) ),
		);
	}

	/**
	 * Answers array from a request (JSON body or param), with the
	 * website-type slug injected for conditional evaluation.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private function onboarding_answers( $request ) {
		$answers = $request->get_param( 'answers' );
		$answers = is_array( $answers ) ? $answers : array();
		if ( empty( $answers['website_type'] ) && $request->get_param( 'website_type' ) ) {
			$answers['website_type'] = sanitize_title( (string) $request->get_param( 'website_type' ) );
		}
		return $answers;
	}

	/**
	 * GET /saas/v1/onboarding/questions — visible questions for the
	 * scope, conditional rules evaluated against supplied answers.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_onboarding_questions( $request ) {
		$questions = $this->plugin->onboarding()->questions_for(
			$this->onboarding_filters( $request ),
			$this->onboarding_answers( $request )
		);
		return rest_ensure_response(
			array(
				'groups'    => $this->plugin->onboarding()->get_question_groups(),
				'questions' => $questions,
			)
		);
	}

	/**
	 * GET /saas/v1/onboarding/templates — registry templates filtered
	 * by website type / category / plan allowances.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_onboarding_templates( $request ) {
		$templates = $this->plugin->website_types()->templates_for_onboarding(
			array(
				'website_type_slug' => sanitize_title( (string) $request->get_param( 'website_type' ) ),
				'category_slug'     => sanitize_title( (string) $request->get_param( 'business_category' ) ),
				'plan_id'           => absint( $request->get_param( 'plan_id' ) ),
			)
		);
		return rest_ensure_response( array( 'templates' => $templates ) );
	}

	/**
	 * POST /saas/v1/onboarding/validate — validate answers without
	 * saving a session.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function validate_onboarding( $request ) {
		$result = $this->plugin->onboarding()->validate_answers(
			$this->onboarding_filters( $request ),
			$this->onboarding_answers( $request ),
			(bool) $request->get_param( 'require_all' )
		);
		return rest_ensure_response( $result );
	}

	/**
	 * POST /saas/v1/onboarding/session — create a saved-progress
	 * session for the current owner.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_onboarding_session( $request ) {
		$result = $this->plugin->onboarding()->create_session(
			get_current_user_id(),
			array(
				'website_type_id'         => absint( $request->get_param( 'website_type_id' ) ),
				'website_type'            => sanitize_title( (string) $request->get_param( 'website_type' ) ),
				'business_category_id'    => absint( $request->get_param( 'business_category_id' ) ),
				'business_subcategory_id' => absint( $request->get_param( 'business_subcategory_id' ) ),
				'plan_id'                 => absint( $request->get_param( 'plan_id' ) ),
				'template_slug'           => sanitize_title( (string) $request->get_param( 'template_slug' ) ),
				'current_step'            => sanitize_key( (string) $request->get_param( 'current_step' ) ),
				'answers'                 => $this->onboarding_answers( $request ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = rest_ensure_response( array( 'session' => $result ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PUT /saas/v1/onboarding/session/{id} — save progress (resume).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_onboarding_session( $request ) {
		$result = $this->plugin->onboarding()->update_session(
			absint( $request->get_param( 'id' ) ),
			$this->session_input( $request )
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'session' => $result ) );
	}

	/**
	 * POST /saas/v1/onboarding/complete — validate required answers
	 * and mark the session completed (provisioning comes later).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function complete_onboarding( $request ) {
		$result = $this->plugin->onboarding()->complete_session(
			absint( $request->get_param( 'session_id' ) ),
			$this->session_input( $request )
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'session' => $result ) );
	}

	/**
	 * Session update input from request params (only sent keys).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private function session_input( $request ) {
		$input = array();
		foreach ( array( 'website_type_id', 'business_category_id', 'business_subcategory_id', 'plan_id' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$input[ $key ] = absint( $request->get_param( $key ) );
			}
		}
		if ( null !== $request->get_param( 'website_type' ) ) {
			$input['website_type'] = sanitize_title( (string) $request->get_param( 'website_type' ) );
		}
		if ( null !== $request->get_param( 'template_slug' ) ) {
			$input['template_slug'] = sanitize_title( (string) $request->get_param( 'template_slug' ) );
		}
		if ( null !== $request->get_param( 'current_step' ) ) {
			$input['current_step'] = sanitize_key( (string) $request->get_param( 'current_step' ) );
		}
		if ( is_array( $request->get_param( 'answers' ) ) ) {
			$input['answers'] = $request->get_param( 'answers' );
		}
		return $input;
	}


	/**
	 * POST /saas/v1/webhooks/stripe — signature verified in handler.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function stripe_webhook( $request ) {
		return $this->plugin->stripe_webhook()->handle( $request );
	}

	/**
	 * Owner ID for a request: current user, unless a billing manager
	 * explicitly targets another owner.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int
	 */
	private function resolve_owner_id( $request ) {
		$requested = absint( $request->get_param( 'owner_id' ) );
		if ( $requested > 0
			&& $requested !== get_current_user_id()
			&& $this->plugin->subscriptions()->current_user_can_manage_billing()
		) {
			return $requested;
		}
		return get_current_user_id();
	}

	/**
	 * Subscription for a request: explicit ID (ownership enforced)
	 * or the owner's current subscription.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return object|\WP_Error
	 */
	private function resolve_subscription( $request ) {
		$service         = $this->plugin->subscriptions();
		$subscription_id = absint( $request->get_param( 'subscription_id' ) );

		if ( $subscription_id > 0 ) {
			$subscription = $service->repository()->get( $subscription_id );
			if ( ! $subscription || ! $service->current_user_can_access( $subscription ) ) {
				// Same response for missing and foreign records.
				return new \WP_Error(
					'esm_subscription_not_found',
					__( 'Subscription not found.', 'ecommerce-saas-manager' ),
					array( 'status' => 404 )
				);
			}
			return $subscription;
		}

		$subscription = $service->repository()->get_current_for_owner( $this->resolve_owner_id( $request ) );
		if ( ! $subscription ) {
			return new \WP_Error(
				'esm_subscription_not_found',
				__( 'No subscription found.', 'ecommerce-saas-manager' ),
				array( 'status' => 404 )
			);
		}
		return $subscription;
	}

	/**
	 * Pagination limit (1-100, default 50).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int
	 */
	private function page_limit( $request ) {
		$limit = absint( $request->get_param( 'per_page' ) );
		return $limit > 0 ? min( 100, $limit ) : 50;
	}

	/**
	 * Pagination offset from page/per_page.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int
	 */
	private function page_offset( $request ) {
		$page = absint( $request->get_param( 'page' ) );
		return $page > 1 ? ( $page - 1 ) * $this->page_limit( $request ) : 0;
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
