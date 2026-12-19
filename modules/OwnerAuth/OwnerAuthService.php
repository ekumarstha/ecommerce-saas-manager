<?php
/**
 * Business-owner authentication + public registration (Get Started).
 *
 * Owners are native WordPress users (separate from per-store customer
 * accounts). Registration creates the owner, a subscription (trialing
 * when the plan offers a trial, mirroring the admin manual flow) and,
 * for entitled subscriptions, queues website provisioning in the
 * background. Plans without a trial start pending: no store is
 * generated until payment activates the subscription
 * (next_step = payment_required).
 *
 * @package EcommerceSaasManager\Modules\OwnerAuth
 */

namespace EcommerceSaasManager\Modules\OwnerAuth;

use EcommerceSaasManager\Modules\Design\ColorPatterns;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeService;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeSettings;
use EcommerceSaasManager\Modules\Features\FeatureLimitEngine;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Plans\PlanService;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeCatalog;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeRepository;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owner registration / login service.
 */
class OwnerAuthService {

	/**
	 * User meta flag marking a business owner account.
	 */
	const OWNER_META = 'ecommerce_saas_manager_is_owner';

	/**
	 * Max trial websites per owner. Paid websites are unlimited:
	 * every plan is a single website, owners add many websites,
	 * each with its own plan/subscription.
	 */
	const MAX_TRIAL_WEBSITES = SubscriptionService::MAX_TRIAL_WEBSITES;

	/** @var PlanRepository */
	private $plans;

	/** @var PlanService */
	private $plan_service;

	/** @var SubscriptionService */
	private $subscriptions;

	/** @var SubscriptionRepository */
	private $subscription_repository;

	/** @var WebsiteTypeRepository */
	private $website_types;

	/** @var WebsiteTypeService */
	private $website_type_service;

	/** @var WebsiteProvisioningService */
	private $provisioning;

	/** @var object|null Logger. */
	private $logger;

	/** @var StripeSettings|null */
	private $stripe_settings;

	/** @var StripeService|null */
	private $stripe_service;

	/**
	 * Constructor.
	 *
	 * @param PlanRepository             $plans Plan repository.
	 * @param PlanService                $plan_service Plan service.
	 * @param SubscriptionService        $subscriptions Subscription service.
	 * @param SubscriptionRepository     $subscription_repository Subscription repository.
	 * @param WebsiteTypeRepository      $website_types Website type repository.
	 * @param WebsiteTypeService         $website_type_service Website type service.
	 * @param WebsiteProvisioningService $provisioning Provisioning engine.
	 * @param object|null                $logger Logger.
	 */
	public function __construct(
		PlanRepository $plans,
		PlanService $plan_service,
		SubscriptionService $subscriptions,
		SubscriptionRepository $subscription_repository,
		WebsiteTypeRepository $website_types,
		WebsiteTypeService $website_type_service,
		WebsiteProvisioningService $provisioning,
		$logger = null
	) {
		$this->plans                   = $plans;
		$this->plan_service            = $plan_service;
		$this->subscriptions           = $subscriptions;
		$this->subscription_repository = $subscription_repository;
		$this->website_types           = $website_types;
		$this->website_type_service    = $website_type_service;
		$this->provisioning            = $provisioning;
		$this->logger                  = $logger;
	}

	/**
	 * Wire Stripe (Settings > Payments) for the Pay now choice.
	 *
	 * @param StripeSettings $settings Stripe settings.
	 * @param StripeService  $service  Stripe service.
	 */
	public function set_stripe( StripeSettings $settings, StripeService $service ) {
		$this->stripe_settings = $settings;
		$this->stripe_service  = $service;
	}

	/**
	 * Whether Pay now (Stripe Checkout) is available right now.
	 *
	 * @return bool
	 */
	private function stripe_configured() {
		return $this->stripe_settings && $this->stripe_service && $this->stripe_settings->is_configured();
	}

	// -----------------------------------------------------------------
	// Pure helpers (unit-tested).
	// -----------------------------------------------------------------

	/**
	 * Password policy: at least 8 characters with a letter and a number.
	 *
	 * @param string $password Candidate password.
	 * @return string Error message, or '' when acceptable.
	 */
	public static function password_error( $password ) {
		$password = (string) $password;
		if ( strlen( $password ) < 8 ) {
			return 'Password must be at least 8 characters.';
		}
		if ( ! preg_match( '/[A-Za-z]/', $password ) || ! preg_match( '/[0-9]/', $password ) ) {
			return 'Password must include at least one letter and one number.';
		}
		return '';
	}

	/**
	 * Base username derived from an email local part (pure).
	 *
	 * @param string $email Email address.
	 * @return string Sanitized base, never empty.
	 */
	public static function username_base_from_email( $email ) {
		$local = explode( '@', (string) $email )[0];
		$base  = strtolower( preg_replace( '/[^a-zA-Z0-9._-]/', '', $local ) );
		$base  = trim( $base, '._-' );
		if ( '' === $base ) {
			$base = 'owner';
		}
		return substr( $base, 0, 50 );
	}

	/**
	 * Human message for a subdomain validation reason (pure).
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function subdomain_reason_message( $reason ) {
		switch ( $reason ) {
			case 'empty':
				return 'Please choose a website address.';
			case 'too_short':
				return 'Website address must be at least 3 characters.';
			case 'too_long':
				return 'Website address is too long.';
			case 'invalid_characters':
				return 'Use only lowercase letters, numbers and hyphens.';
			case 'reserved':
				return 'That website address is reserved. Please choose another.';
			case 'taken':
				return 'That website address is already taken. Please choose another.';
			default:
				return 'Please choose a valid website address.';
		}
	}

	// -----------------------------------------------------------------
	// Rate limiting (transient counters, fixed windows).
	// -----------------------------------------------------------------

	/**
	 * Client IP for rate limiting. Only REMOTE_ADDR is trusted;
	 * forwarded headers are spoofable and ignored.
	 *
	 * @return string
	 */
	private function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	}

	/**
	 * Fixed-window rate limit check + increment.
	 *
	 * @param string $bucket Bucket name.
	 * @param string $subject Subject (IP, login, ...).
	 * @param int    $max Max attempts per window.
	 * @param int    $window Window seconds.
	 * @return bool True when the attempt is allowed.
	 */
	private function rate_limit_allow( $bucket, $subject, $max, $window ) {
		$slot = (int) floor( time() / $window );
		$key  = 'esm_rl_' . $bucket . '_' . md5( $subject . '|' . $slot );
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * Rate-limit WP_Error.
	 *
	 * @return \WP_Error
	 */
	private function rate_limited_error() {
		return new \WP_Error(
			'esm_rate_limited',
			__( 'Too many attempts. Please wait a few minutes and try again.', 'ecommerce-saas-manager' ),
			array( 'status' => 429 )
		);
	}

	/**
	 * Validation WP_Error carrying field-level messages for the UI.
	 *
	 * @param array $fields Field => message.
	 * @return \WP_Error
	 */
	private function validation_error( $fields ) {
		return new \WP_Error(
			'esm_validation_failed',
			__( 'Please fix the highlighted fields and try again.', 'ecommerce-saas-manager' ),
			array(
				'status' => 422,
				'fields' => $fields,
			)
		);
	}

	// -----------------------------------------------------------------
	// Session handling.
	// -----------------------------------------------------------------

	/**
	 * Log a user in (auth cookie) and return a fresh REST nonce bound
	 * to the new session, so the Get Started page can immediately call
	 * authenticated endpoints (e.g. provisioning progress polling).
	 *
	 * @param int  $user_id User ID.
	 * @param bool $remember Remember-me cookie lifetime.
	 * @return string REST nonce.
	 */
	private function establish_session( $user_id, $remember = false ) {
		$user_id    = (int) $user_id;
		$expiration = time() + ( $remember ? 14 * DAY_IN_SECONDS : 2 * DAY_IN_SECONDS );
		$manager    = \WP_Session_Tokens::get_instance( $user_id );
		$token      = $manager->create( $expiration );

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, $remember, '', $token );

		// wp_create_nonce() reads the session token from the logged-in
		// cookie; seed it so the nonce matches the cookie just set.
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, $expiration, 'logged_in', $token );

		$user = get_userdata( $user_id );
		if ( $user ) {
			/** This action is documented in wp-includes/user.php */
			do_action( 'wp_login', $user->user_login, $user );
		}

		return wp_create_nonce( 'wp_rest' );
	}

	/**
	 * Public user representation.
	 *
	 * @param \WP_User $user User.
	 * @return array
	 */
	private function format_user( $user ) {
		return array(
			'id'    => (int) $user->ID,
			'name'  => $user->display_name,
			'email' => $user->user_email,
		);
	}

	/**
	 * Owner payload: user + stores + subscription + dashboard URL.
	 * Caller must have the owner as current user for store scoping.
	 *
	 * @param \WP_User $user Owner.
	 * @return array
	 */
	private function owner_payload( $user ) {
		$stores       = $this->provisioning->list_stores_for_current_user( array( 'limit' => 50 ) );
		$subscription = $this->subscription_repository->get_current_for_owner( (int) $user->ID );

		$dashboard_url = admin_url();
		foreach ( $stores['stores'] as $store ) {
			if ( ! empty( $store['dashboard_url'] ) ) {
				$dashboard_url = $store['dashboard_url'];
				break;
			}
		}

		$subscription_data = null;
		if ( $subscription ) {
			$subscription_data              = $this->subscriptions->format_for_rest( $subscription );
			$plan                           = $this->plans->get_plan( (int) $subscription->plan_id );
			$subscription_data['plan_slug'] = $plan ? $plan->slug : null;
		}

		return array(
			'user'          => $this->format_user( $user ),
			'stores'        => $stores['stores'],
			'subscription'  => $subscription_data,
			'dashboard_url' => $dashboard_url,
		);
	}

	// -----------------------------------------------------------------
	// Public options for the Get Started form.
	// -----------------------------------------------------------------

	/**
	 * Everything the form needs in one call: public plans, website
	 * types with their categories, templates, subdomain suffix.
	 * No provider IDs or secrets.
	 *
	 * @return array
	 */
	public function options() {
		$plans             = array();
		$default_plan_slug = '';
		foreach ( $this->plans->get_plans( true, true ) as $plan ) {
			$aggregate = $this->plan_service->get_plan_aggregate( (int) $plan->id );
			if ( ! $aggregate ) {
				continue;
			}
			$formatted = $this->plan_service->format_plan_for_rest( $aggregate );
			unset( $formatted['themes'], $formatted['plugins'], $formatted['blocks'] );
			$plans[] = $formatted;
			if ( '' === $default_plan_slug && ( ! empty( $formatted['is_recommended'] ) || ! empty( $formatted['is_featured'] ) ) ) {
				$default_plan_slug = $formatted['slug'];
			}
		}
		if ( '' === $default_plan_slug && $plans ) {
			$default_plan_slug = $plans[0]['slug'];
		}

		$types = array();
		foreach ( $this->website_types->list_types( true ) as $type ) {
			$categories = array();
			foreach ( $this->website_types->list_categories( (int) $type->id, true ) as $category ) {
				$defaults     = WebsiteTypeCatalog::category_defaults( $type->slug, $category->slug );
				$categories[] = array(
					'id'                   => (int) $category->id,
					'name'                 => $category->name,
					'slug'                 => $category->slug,
					'icon'                 => $category->icon,
					'sample_dataset'       => $defaults['sample_dataset'],
					'suggested_categories' => $defaults['suggested_categories'],
					'auto_template_slug'   => WebsiteProvisioningService::default_template_for( $type->slug, $category->slug ),
				);
			}
			$types[] = array(
				'id'          => (int) $type->id,
				'name'        => $type->name,
				'slug'        => $type->slug,
				'description' => $type->description,
				'icon'        => $type->icon,
				'categories'  => $categories,
				'subtypes'    => $categories,
				'auto_template_slug' => WebsiteProvisioningService::default_template_for( $type->slug ),
			);
		}

		$templates = array();
		foreach ( $this->website_types->list_templates( true ) as $template ) {
			$formatted   = $this->website_type_service->format_template_for_rest( $template );
			$templates[] = array(
				'slug'              => $formatted['slug'],
				'name'              => $formatted['name'],
				'description'       => $formatted['description'],
				'website_type_slug' => $formatted['website_type_slug'],
				'categories'        => $formatted['categories'],
				'is_premium'        => $formatted['is_premium'],
				'preview_image'     => $formatted['preview_image'],
				'screenshot_url'    => $formatted['screenshot_url'],
				'preview_url'       => $formatted['preview_url'],
				'demo_url'          => $formatted['demo_url'],
			);
		}

		$network = function_exists( 'get_network' ) ? get_network() : null;

		return array(
			'plans'             => $plans,
			'default_plan_slug' => $default_plan_slug,
			'website_types'     => $types,
			'templates'         => $templates,
			'stripe'            => array(
				'configured' => $this->stripe_configured(),
				'mode'       => $this->stripe_settings ? $this->stripe_settings->mode() : 'test',
			),
			'subdomain_suffix'  => $network ? '.' . $network->domain : '',
			'site_name'         => ( in_array( strtolower( trim( (string) get_bloginfo( 'name' ) ) ), array( 'myecommercey', 'myecommercey.com', '' ), true ) ? 'Shopeyai' : get_bloginfo( 'name' ) ),
		);
	}

	/**
	 * Subdomain availability check (format, reserved, taken).
	 *
	 * @param string $subdomain Requested label.
	 * @return array|WP_Error {available, subdomain, reason, message}
	 */
	public function subdomain_check( $subdomain ) {
		if ( ! $this->rate_limit_allow( 'subdomain', $this->client_ip(), 60, HOUR_IN_SECONDS ) ) {
			return $this->rate_limited_error();
		}

		$check = WebsiteProvisioningService::validate_subdomain( $subdomain );
		if ( ! $check['valid'] ) {
			return array(
				'available' => false,
				'subdomain' => $check['subdomain'],
				'reason'    => $check['error'],
				'message'   => self::subdomain_reason_message( $check['error'] ),
			);
		}

		$label = $check['subdomain'];
		$taken = (bool) $this->provisioning->repository()->get_store_by_subdomain( $label );
		if ( ! $taken && is_multisite() ) {
			$network = get_network();
			$taken   = (bool) get_site_by_path( $label . '.' . $network->domain, '/' );
		}

		return array(
			'available' => ! $taken,
			'subdomain' => $label,
			'reason'    => $taken ? 'taken' : '',
			'message'   => $taken
				? self::subdomain_reason_message( 'taken' )
				: __( 'This website address is available.', 'ecommerce-saas-manager' ),
		);
	}

	// -----------------------------------------------------------------
	// Registration.
	// -----------------------------------------------------------------

	/**
	 * Register a business owner + subscription + (when entitled) store.
	 *
	 * Input: name, email, password, plan_slug (or plan_id),
	 * billing_cycle, website_type_id/slug, business_category_id/slug,
	 * template_slug (optional, empty = category auto-apply),
	 * color_pattern (optional preset slug, default Ocean Blue),
	 * business_name, subdomain, address, city, state, postcode, country, phone.
	 *
	 * @param array $input Raw input.
	 * @return array|WP_Error
	 */
	/**
	 * Sanitize a method-choice list against an allowlist.
	 *
	 * @param mixed $raw     Raw input (array or comma string).
	 * @param array $allowed Allowed method ids.
	 * @param array $default Default when empty/invalid.
	 * @return array
	 */
	private function method_list( $raw, $allowed, $default ) {
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return $default;
		}
		$out = array();
		foreach ( $raw as $item ) {
			$item = sanitize_key( (string) $item );
			if ( in_array( $item, $allowed, true ) && ! in_array( $item, $out, true ) ) {
				$out[] = $item;
			}
		}
		return $out ? $out : $default;
	}

	/**
	 * Sanitize a money amount to a plain decimal string.
	 *
	 * @param mixed $raw Raw input.
	 * @return string
	 */
	private function money_string( $raw ) {
		$value = preg_replace( '/[^0-9.]/', '', (string) $raw );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return '0';
		}
		return (string) max( 0, (float) $value );
	}

	public function register( $input ) {
		return $this->process_registration( $input, null );
	}

	/**
	 * Add a website for the signed-in owner (dashboard onboarding).
	 * Same wizard payload as register(), minus account fields: no new
	 * user is created. Plan handling: when the owner's current
	 * subscription is entitled, on the selected plan and still has
	 * website quota, it is reused (no duplicate subscription/trial);
	 * otherwise a new subscription is created exactly like register()
	 * (trial when the plan offers one, pending/payment_required when
	 * it does not), after checking the selected plan's website limit
	 * covers the owner's existing websites.
	 *
	 * @param array $input Wizard payload (Website/Store Setup/Plan).
	 * @return array|WP_Error
	 */
	/**
	 * Publish a Draft website live (success-screen Publish Site).
	 *
	 * @param int $store_id Store ID.
	 * @return array|\WP_Error
	 */
	public function publish_website( $store_id ) {
		$result = $this->provisioning->publish_live_store( (int) $store_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'published' => true,
			'store'     => $result,
			'message'   => __( 'Your ecommerce website is now live!', 'ecommerce-saas-manager' ),
		);
	}

	public function create_website( $input ) {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->ID ) {
			return new \WP_Error(
				'esm_not_logged_in',
				__( 'Please log in to add a website.', 'ecommerce-saas-manager' ),
				array( 'status' => 401 )
			);
		}
		if ( ! get_user_meta( (int) $user->ID, self::OWNER_META, true ) ) {
			update_user_meta( (int) $user->ID, self::OWNER_META, 1 );
		}
		return $this->process_registration( $input, $user );
	}

	/**
	 * Context for the dashboard Add Website wizard: owner identity,
	 * current plan, website usage/limit and whether the current
	 * subscription can cover another website.
	 *
	 * @return array
	 */
	public function add_website_context() {
		$user         = wp_get_current_user();
		$owner_id     = $user ? (int) $user->ID : 0;
		$usage        = $owner_id ? $this->website_usage( $owner_id ) : 0;
		$subscription = $owner_id ? $this->subscription_repository->get_current_for_owner( $owner_id ) : null;
		$plan         = $subscription ? $this->plans->get_plan( (int) $subscription->plan_id ) : null;
		$limit        = $plan ? $this->plan_website_limit( (int) $plan->id ) : null;
		$entitled     = $subscription ? $this->subscription_entitled( $subscription ) : false;
		$sub_usage    = $subscription ? $this->provisioning->repository()->count_stores_for_subscription( (int) $subscription->id, array( 'provisioning', 'preview', 'published', 'active', 'trial', 'suspended' ) ) : 0;
		$trial_used   = $owner_id ? $this->subscription_repository->count_trial_subscriptions_for_owner( $owner_id ) : 0;

		return array(
			'owner'             => $user && $user->ID ? $this->format_user( $user ) : null,
			'phone'             => $owner_id ? (string) get_user_meta( $owner_id, 'ecommerce_saas_manager_phone', true ) : '',
			'usage'             => $usage,
			'current_plan_slug' => $plan ? $plan->slug : '',
			'current_plan_name' => $plan ? $plan->name : '',
			'current_status'    => $subscription ? $subscription->status : '',
			'entitled'          => $entitled,
			'website_limit'     => $limit,
			'can_reuse'         => $entitled && ( null === $limit || $sub_usage < $limit ),
			'trial_used'        => $trial_used,
			'trial_limit'       => self::MAX_TRIAL_WEBSITES,
			'trial_available'   => $trial_used < self::MAX_TRIAL_WEBSITES,
		);
	}

	/**
	 * Websites counting against the plan quota (same statuses the
	 * provisioning engine enforces).
	 *
	 * @param int $owner_id Owner user ID.
	 * @return int
	 */
	private function website_usage( $owner_id ) {
		return $this->provisioning->repository()->count_stores(
			(int) $owner_id,
			array( 'provisioning', 'preview', 'published', 'active', 'trial', 'suspended' )
		);
	}

	/**
	 * Plan website limit (null = unlimited).
	 *
	 * @param int $plan_id Plan ID.
	 * @return int|null
	 */
	private function plan_website_limit( $plan_id ) {
		$limits = $this->plans->get_plan_limits( (int) $plan_id );
		if ( ! isset( $limits['websites'] ) || ! empty( $limits['websites']['unlimited'] ) ) {
			return null;
		}
		return isset( $limits['websites']['value'] ) ? (int) $limits['websites']['value'] : null;
	}

	/**
	 * Whether a subscription currently grants entitlements.
	 *
	 * @param object $subscription Subscription row.
	 * @return bool
	 */
	private function subscription_entitled( $subscription ) {
		$engine = new FeatureLimitEngine( $this->plans );
		return $engine->subscription_is_entitled( $subscription );
	}

	/**
	 * Shared register / add-website flow.
	 *
	 * @param array         $input         Raw input.
	 * @param \WP_User|null $existing_user Signed-in owner for add-website, null for public register.
	 * @return array|WP_Error
	 */
	private function process_registration( $input, $existing_user ) {
		$input = is_array( $input ) ? $input : array();

		if ( $existing_user ) {
			if ( ! $this->rate_limit_allow( 'add_website', (string) $existing_user->ID, 10, HOUR_IN_SECONDS ) ) {
				return $this->rate_limited_error();
			}
		} elseif ( ! $this->rate_limit_allow( 'register', $this->client_ip(), 10, HOUR_IN_SECONDS ) ) {
			return $this->rate_limited_error();
		}

		$name          = $existing_user ? $existing_user->display_name : ( isset( $input['name'] ) ? sanitize_text_field( (string) $input['name'] ) : '' );
		$email         = $existing_user ? $existing_user->user_email : ( isset( $input['email'] ) ? sanitize_email( (string) $input['email'] ) : '' );
		$password      = $existing_user ? '' : ( isset( $input['password'] ) ? (string) $input['password'] : '' );
		$business_name = isset( $input['business_name'] ) ? sanitize_text_field( (string) $input['business_name'] ) : '';
		$business_logo_data = isset( $input['business_logo_data'] ) ? trim( (string) $input['business_logo_data'] ) : '';
		$business_logo_name = isset( $input['business_logo_name'] ) ? sanitize_file_name( (string) $input['business_logo_name'] ) : '';
		$social_urls = array();
		foreach ( array( 'facebook', 'instagram', 'x', 'tiktok', 'youtube', 'linkedin' ) as $social_key ) {
			$social_raw = isset( $input[ $social_key . '_url' ] ) ? trim( (string) $input[ $social_key . '_url' ] ) : '';
			if ( '' !== $social_raw && ! preg_match( '#^https?://#i', $social_raw ) ) {
				$social_raw = 'https://' . $social_raw;
			}
			$social_urls[ $social_key ] = $social_raw ? esc_url_raw( $social_raw ) : '';
		}
		$phone         = isset( $input['phone'] ) && '' !== trim( (string) $input['phone'] )
			? sanitize_text_field( (string) $input['phone'] )
			: ( $existing_user ? (string) get_user_meta( (int) $existing_user->ID, 'ecommerce_saas_manager_phone', true ) : '' );
		$address       = sanitize_text_field( (string) ( $input['address'] ?? $input['business_address'] ?? '' ) );
		$city          = sanitize_text_field( (string) ( $input['city'] ?? $input['business_city'] ?? '' ) );
		$state         = sanitize_text_field( (string) ( $input['state'] ?? $input['business_state'] ?? '' ) );
		$postcode      = sanitize_text_field( (string) ( $input['postcode'] ?? $input['business_postcode'] ?? $input['zip_code'] ?? '' ) );
		$country       = isset( $input['country'] ) ? strtoupper( sanitize_text_field( (string) $input['country'] ) ) : '';
		// No defaults (v1.20.217): user chooses every option.
		$billing_cycle = isset( $input['billing_cycle'] ) ? sanitize_key( (string) $input['billing_cycle'] ) : '';
		if ( ! in_array( $billing_cycle, array( 'monthly', 'yearly' ), true ) ) {
			$billing_cycle = '';
		}
		// Trial or Paid choice (v1.20.1): trial = free, no card;
		// paid = Stripe Checkout now, webhook activates.
		$start_mode = isset( $input['start_mode'] ) ? sanitize_key( (string) $input['start_mode'] ) : '';
		if ( ! in_array( $start_mode, array( 'trial', 'paid' ), true ) ) {
			$start_mode = '';
		}

		// Shipping + payment choices (WooCommerce methods). Defaults:
		// free shipping + cash on delivery.
		$shipping_methods = $this->method_list(
			isset( $input['shipping_methods'] ) ? $input['shipping_methods'] : array(),
			array( 'free_shipping', 'flat_rate', 'local_pickup' ),
			array()
		);
		$payment_methods = $this->method_list(
			isset( $input['payment_methods'] ) ? $input['payment_methods'] : array(),
			array( 'cash_on_delivery', 'bank_transfer', 'stripe', 'paypal', 'square' ),
			array()
		);
		$flat_rate_cost       = isset( $input['flat_rate_cost'] ) ? $this->money_string( $input['flat_rate_cost'] ) : '0';
		$free_shipping_minimum = isset( $input['free_shipping_minimum'] ) ? $this->money_string( $input['free_shipping_minimum'] ) : '';

		// Selling countries + tax (saved into WooCommerce settings).
		$selling_locations = isset( $input['selling_locations'] ) ? sanitize_key( (string) $input['selling_locations'] ) : '';
		if ( ! in_array( $selling_locations, array( 'country', 'countries', 'worldwide' ), true ) ) {
			$selling_locations = '';
		}
		$selling_countries = array();
		if ( isset( $input['selling_countries'] ) && is_array( $input['selling_countries'] ) ) {
			foreach ( $input['selling_countries'] as $code ) {
				$code = strtoupper( sanitize_text_field( (string) $code ) );
				if ( preg_match( '/^[A-Z]{2}$/', $code ) && ! in_array( $code, $selling_countries, true ) ) {
					$selling_countries[] = $code;
				}
			}
		}
		$tax_mode = isset( $input['tax_mode'] ) ? sanitize_key( (string) $input['tax_mode'] ) : '';
		if ( ! in_array( $tax_mode, array( 'manual', 'later', 'exempt' ), true ) ) {
			$tax_mode = '';
		}
		$tax_rate = isset( $input['tax_rate'] ) && is_numeric( $input['tax_rate'] ) ? (float) $input['tax_rate'] : 0;
		$tax_rate = max( 0, min( 100, $tax_rate ) );
		$prices_include_tax = ! empty( $input['prices_include_tax'] );

		// Products: sample / import later / create first product now,
		// plus owner-named product categories to auto-create.
		$products_mode = isset( $input['products_mode'] ) ? sanitize_key( (string) $input['products_mode'] ) : '';
		if ( ! in_array( $products_mode, array( 'sample', 'import', 'create' ), true ) ) {
			$products_mode = '';
		}
		$product_categories = array();
		$raw_categories     = isset( $input['product_categories'] ) ? $input['product_categories'] : array();
		if ( is_string( $raw_categories ) ) {
			$raw_categories = explode( ',', $raw_categories );
		}
		if ( is_array( $raw_categories ) ) {
			foreach ( $raw_categories as $cat_name ) {
				$cat_name = sanitize_text_field( (string) $cat_name );
				if ( '' !== $cat_name && ! in_array( $cat_name, $product_categories, true ) ) {
					$product_categories[] = $cat_name;
				}
				if ( count( $product_categories ) >= 20 ) {
					break;
				}
			}
		}
		$import_products = array();
		if ( isset( $input['import_products'] ) && is_array( $input['import_products'] ) ) {
			foreach ( $input['import_products'] as $item ) {
				if ( ! is_array( $item ) || empty( $item['name'] ) ) {
					continue;
				}
				$import_products[] = array(
					'name'        => sanitize_text_field( (string) $item['name'] ),
					'category'    => isset( $item['category'] ) ? sanitize_text_field( (string) $item['category'] ) : '',
					'price'       => isset( $item['price'] ) ? $this->money_string( $item['price'] ) : '0',
					'description' => isset( $item['description'] ) ? sanitize_textarea_field( (string) $item['description'] ) : '',
					'sku'         => isset( $item['sku'] ) ? sanitize_text_field( (string) $item['sku'] ) : '',
					'stock'       => isset( $item['stock'] ) && is_numeric( $item['stock'] ) ? max( 0, (int) $item['stock'] ) : null,
				);
				if ( count( $import_products ) >= 200 ) {
					break;
				}
			}
		}
		// Color pattern preset (invalid/missing = Ocean Blue default).
		$color_pattern = ColorPatterns::sanitize( isset( $input['color_pattern'] ) ? $input['color_pattern'] : '' );
		$primary_color = isset( $input['primary_color'] ) ? sanitize_hex_color( (string) $input['primary_color'] ) : '';
		$secondary_color = isset( $input['secondary_color'] ) ? sanitize_hex_color( (string) $input['secondary_color'] ) : '';
		$primary_color = $primary_color ? $primary_color : '';
		$secondary_color = $secondary_color ? $secondary_color : '';

		$first_product_name  = isset( $input['first_product_name'] ) ? sanitize_text_field( (string) $input['first_product_name'] ) : '';
		$first_product_price = isset( $input['first_product_price'] ) ? $this->money_string( $input['first_product_price'] ) : '0';

		// Own product rows (v1.20.211): repeatable onboarding rows
		// with image/SKU/category/description/price. Legacy
		// first-product fields become one row when rows are absent.
		$own_products = array();
		$own_products_image_error = false;
		if ( isset( $input['own_products'] ) && is_array( $input['own_products'] ) ) {
			foreach ( $input['own_products'] as $item ) {
				if ( ! is_array( $item ) || empty( $item['name'] ) ) {
					continue;
				}
				$image_data = isset( $item['image_data'] ) ? trim( (string) $item['image_data'] ) : '';
				if ( '' !== $image_data ) {
					$image_ok = false;
					if ( preg_match( '#^data:image/(png|jpeg|webp|gif);base64,([A-Za-z0-9+/=\s]+)$#', $image_data, $image_match ) ) {
						$image_bytes = base64_decode( $image_match[2], true );
						$image_info  = false !== $image_bytes ? @getimagesizefromstring( $image_bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid uploads rejected below.
						$image_ok    = false !== $image_bytes && strlen( $image_bytes ) <= 2 * 1024 * 1024 && $image_info && 'image/' . $image_match[1] === $image_info['mime'];
					}
					if ( ! $image_ok ) {
						$own_products_image_error = true;
						$image_data = '';
					}
				}
				$category = isset( $item['category'] ) ? sanitize_text_field( (string) $item['category'] ) : '';
				$own_products[] = array(
					'name'        => sanitize_text_field( (string) $item['name'] ),
					'sku'         => isset( $item['sku'] ) ? sanitize_text_field( (string) $item['sku'] ) : '',
					'category'    => $category,
					'description' => isset( $item['description'] ) ? sanitize_textarea_field( (string) $item['description'] ) : '',
					'price'       => isset( $item['price'] ) ? $this->money_string( $item['price'] ) : '0',
					'image_data'  => $image_data,
					'image_name'  => isset( $item['image_name'] ) ? sanitize_file_name( (string) $item['image_name'] ) : '',
				);
				if ( '' !== $category && ! in_array( $category, $product_categories, true ) && count( $product_categories ) < 50 ) {
					$product_categories[] = $category;
				}
				if ( count( $own_products ) >= 50 ) {
					break;
				}
			}
		}
		if ( ! $own_products && '' !== $first_product_name ) {
			$own_products[] = array(
				'name' => $first_product_name, 'sku' => '', 'category' => '',
				'description' => '', 'price' => $first_product_price,
				'image_data' => '', 'image_name' => '',
			);
		}
		if ( $own_products ) {
			$first_product_name  = $own_products[0]['name'];
			$first_product_price = $own_products[0]['price'];
		}

		$fields = array();
		// No defaults (v1.20.217): every choice is required.
		if ( '' === $products_mode ) { $fields['products_mode'] = __( 'Please choose how to add products.', 'ecommerce-saas-manager' ); }
		if ( ! $shipping_methods ) { $fields['shipping_methods'] = __( 'Please choose at least one shipping method.', 'ecommerce-saas-manager' ); }
		if ( ! $payment_methods ) { $fields['payment_methods'] = __( 'Please choose at least one payment method.', 'ecommerce-saas-manager' ); }
		if ( '' === $selling_locations ) { $fields['selling_locations'] = __( 'Please choose where you will sell.', 'ecommerce-saas-manager' ); }
		if ( 'countries' === $selling_locations && ! $selling_countries ) { $fields['selling_countries'] = __( 'Please choose at least one country.', 'ecommerce-saas-manager' ); }
		if ( '' === $tax_mode ) { $fields['tax_mode'] = __( 'Please choose how to handle tax.', 'ecommerce-saas-manager' ); }
		if ( '' === $billing_cycle ) { $fields['billing_cycle'] = __( 'Please choose Monthly or Yearly.', 'ecommerce-saas-manager' ); }
		$raw_color = isset( $input['color_pattern'] ) ? sanitize_key( (string) $input['color_pattern'] ) : '';
		if ( ! isset( ColorPatterns::all()[ $raw_color ] ) && ! ColorPatterns::is_custom( $raw_color ) ) { $fields['color_pattern'] = __( 'Please choose your store colors.', 'ecommerce-saas-manager' ); }
		if ( ColorPatterns::is_custom( $raw_color ) && ( '' === $primary_color || '' === $secondary_color ) ) { $fields['custom_colors'] = __( 'Please fill your Primary color and Secondary color (for example #0866F5).', 'ecommerce-saas-manager' ); }
		if ( ! $existing_user && '' === $name ) {
			$fields['name'] = __( 'Please enter your name.', 'ecommerce-saas-manager' );
		}
		if ( ! $existing_user && ( '' === $email || ! is_email( $email ) ) ) {
			$fields['email'] = __( 'Please enter a valid email address.', 'ecommerce-saas-manager' );
		} elseif ( ! $existing_user && email_exists( $email ) ) {
			$fields['email'] = __( 'An account with this email already exists. Please log in instead.', 'ecommerce-saas-manager' );
		}
		$password_error = $existing_user ? '' : self::password_error( $password );
		if ( '' !== $password_error ) {
			$fields['password'] = $password_error;
		}
		if ( '' === $business_name ) {
			$fields['business_name'] = __( 'Please enter your business name.', 'ecommerce-saas-manager' );
		}
		if ( '' !== $business_logo_data ) {
			$logo_ok = false;
			if ( preg_match( '#^data:image/(png|jpeg|webp|gif);base64,([A-Za-z0-9+/=\s]+)$#', $business_logo_data, $logo_match ) ) {
				$logo_bytes = base64_decode( $logo_match[2], true );
				$logo_info  = false !== $logo_bytes ? @getimagesizefromstring( $logo_bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid uploads rejected below.
				$logo_ok    = false !== $logo_bytes && strlen( $logo_bytes ) <= 2 * 1024 * 1024 && $logo_info && 'image/' . $logo_match[1] === $logo_info['mime'];
			}
			if ( ! $logo_ok ) {
				$fields['business_logo'] = __( 'Please choose a PNG, JPG, WebP or GIF logo up to 2 MB, or remove it to use a text logo.', 'ecommerce-saas-manager' );
				$business_logo_data      = '';
			}
		}
		if ( 'create' === $products_mode && ! $own_products ) {
			$fields['own_products'] = __( 'Please enter at least one product name.', 'ecommerce-saas-manager' );
		} elseif ( $own_products_image_error ) {
			$fields['own_products'] = __( 'Please choose a PNG, JPG, WebP or GIF product image up to 2 MB, or remove it.', 'ecommerce-saas-manager' );
		}
		if ( '' === $address ) {
			$fields['address'] = __( 'Please enter your street address.', 'ecommerce-saas-manager' );
		}
		if ( '' === $city ) {
			$fields['city'] = __( 'Please enter your city.', 'ecommerce-saas-manager' );
		}
		if ( '' === $state ) {
			$fields['state'] = __( 'Please enter your state or province.', 'ecommerce-saas-manager' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9 -]{1,9}$/', $postcode ) ) {
			$fields['postcode'] = __( 'Please enter a valid ZIP or postal code.', 'ecommerce-saas-manager' );
		}
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
			$fields['country'] = __( 'Please choose your country.', 'ecommerce-saas-manager' );
		}
		// Country-aware phone validation + auto-format (v1.20.91):
		// national or +dial-code input, exact length for the selected
		// country, stored in display format. Invalid numbers block.
		$normalized_phone = PhoneNumber::normalize( $phone, $country );
		if ( null === $normalized_phone ) {
			$hint            = PhoneNumber::hint( $country );
			$fields['phone'] = $hint
				/* translators: %s: dial code, digit count and example number. */
				? sprintf( __( 'Please enter a valid phone number for your country (%s).', 'ecommerce-saas-manager' ), $hint )
				: __( 'Please enter a valid phone number.', 'ecommerce-saas-manager' );
		} else {
			$phone = $normalized_phone;
		}

		$social_hosts = array(
			'facebook' => array( 'facebook.com', 'fb.com' ), 'instagram' => array( 'instagram.com' ),
			'x' => array( 'x.com', 'twitter.com' ), 'tiktok' => array( 'tiktok.com' ),
			'youtube' => array( 'youtube.com', 'youtu.be' ), 'linkedin' => array( 'linkedin.com' ),
		);
		foreach ( $social_urls as $social_key => $social_url ) {
			if ( '' === $social_url ) { continue; }
			$social_host = strtolower( (string) wp_parse_url( $social_url, PHP_URL_HOST ) );
			$social_ok = false;
			foreach ( $social_hosts[ $social_key ] as $allowed_host ) {
				if ( $social_host === $allowed_host || substr( $social_host, -strlen( '.' . $allowed_host ) ) === '.' . $allowed_host ) { $social_ok = true; }
			}
			if ( ! $social_ok ) {
				$fields[ $social_key . '_url' ] = __( 'Please enter a valid profile link for this network, or leave it blank.', 'ecommerce-saas-manager' );
			}
		}

		// Plan must exist, be public and active (never trust the client).
		$plan = null;
		if ( ! empty( $input['plan_slug'] ) ) {
			$plan = $this->plans->get_plan_by_slug( sanitize_title( (string) $input['plan_slug'] ) );
		} elseif ( ! empty( $input['plan_id'] ) ) {
			$plan = $this->plans->get_plan( absint( $input['plan_id'] ) );
		}
		if ( ! $plan || 'active' !== $plan->status || empty( $plan->is_public ) ) {
			$fields['plan_slug'] = __( 'Please choose a plan.', 'ecommerce-saas-manager' );
			$plan                = null;
		}

		// Website type + category must exist and match.
		$type = null;
		if ( ! empty( $input['website_type_id'] ) ) {
			$type = $this->website_types->get_type( absint( $input['website_type_id'] ) );
		} elseif ( ! empty( $input['website_type_slug'] ) || ! empty( $input['website_type'] ) ) {
			$type = $this->website_types->get_type_by_slug(
				sanitize_title( (string) ( ! empty( $input['website_type_slug'] ) ? $input['website_type_slug'] : $input['website_type'] ) )
			);
		}
		// "Other" type (v1.20.202): owner typed their own type in
		// chat onboarding. Remember the text; templates/flow use
		// General eCommerce as the closest match.
		$custom_website_type = isset( $input['custom_website_type'] ) ? substr( sanitize_text_field( (string) $input['custom_website_type'] ), 0, 100 ) : '';
		if ( '' !== $custom_website_type && ( ! $type || 'active' !== $type->status ) ) {
			$type = $this->website_types->get_type_by_slug( 'general-ecommerce' );
		}
		if ( ! $type || 'active' !== $type->status ) {
			$fields['website_type'] = __( 'Please choose your website type.', 'ecommerce-saas-manager' );
			$type                   = null;
		}

		// Website subtype = business category (admin-manageable under
		// Website Types). Accept website_subtype_* aliases; the
		// wizard sends both so answers/provisioning stay explicit.
		$subtype_id   = ! empty( $input['website_subtype_id'] ) ? absint( $input['website_subtype_id'] ) : ( ! empty( $input['business_category_id'] ) ? absint( $input['business_category_id'] ) : 0 );
		$subtype_slug = ! empty( $input['website_subtype_slug'] ) ? sanitize_title( (string) $input['website_subtype_slug'] ) : ( ! empty( $input['business_category_slug'] ) ? sanitize_title( (string) $input['business_category_slug'] ) : '' );
		$category     = null;
		if ( $subtype_id ) {
			$category = $this->website_types->get_category( $subtype_id );
		} elseif ( '' !== $subtype_slug && $type ) {
			$category = $this->website_types->get_category_by_slug( (int) $type->id, $subtype_slug );
		}
		if ( $subtype_id || '' !== $subtype_slug ) {
			if ( ! $category || 'active' !== $category->status || ( $type && (int) $category->website_type_id !== (int) $type->id ) ) {
				$fields['website_subtype']   = __( 'Please choose a subtype for your website type.', 'ecommerce-saas-manager' );
				$fields['business_category'] = $fields['website_subtype'];
				$category                    = null;
			}
		} elseif ( $type ) {
			// The website type is the category (v1.18.14): onboarding no
			// longer asks for a separate business category, so derive
			// the stored category from the selected type. Prefer the
			// category matching the type slug, else the first active
			// category that does not trigger a special category
			// template (pizza/Indian/Nepali), keeping template
			// auto-apply type-driven exactly as before. Explicit
			// category input above stays supported (REST compat).
			$type_categories = $this->website_types->list_categories( (int) $type->id, true );
			foreach ( $type_categories as $candidate ) {
				if ( $candidate->slug === $type->slug ) {
					$category = $candidate;
					break;
				}
			}
			if ( ! $category ) {
				foreach ( $type_categories as $candidate ) {
					if ( false === strpos( $candidate->slug, 'pizza' ) && false === strpos( $candidate->slug, 'indian' ) && false === strpos( $candidate->slug, 'nepali' ) ) {
						$category = $candidate;
						break;
					}
				}
			}
			if ( ! $category && $type_categories ) {
				$category = $type_categories[0];
			}
		}

		// No default template (v1.20.217): user chooses a design.
		$template_slug = isset( $input['template_slug'] ) ? sanitize_title( (string) $input['template_slug'] ) : '';
		if ( '' === $template_slug || 'auto' === $template_slug ) {
			$template_slug = '';
			$fields['template_slug'] = __( 'Please choose a design template.', 'ecommerce-saas-manager' );
		}
		$template = null;
		if ( '' !== $template_slug ) {
			$template = $this->website_types->get_template_by_slug( $template_slug );
			if ( ! $template || 'active' !== $template->status ) {
				$fields['template_slug'] = __( 'The selected design is not available. Choose another design.', 'ecommerce-saas-manager' );
			}
		}

		// Subdomain format + availability (re-checked at provisioning).
		$raw_subdomain = isset( $input['subdomain'] ) ? (string) $input['subdomain'] : '';
		$subdomain     = '';
		if ( '' === trim( $raw_subdomain ) ) {
			$fields['subdomain'] = self::subdomain_reason_message( 'empty' );
		} else {
			$check = WebsiteProvisioningService::validate_subdomain( $raw_subdomain );
			if ( ! $check['valid'] ) {
				$fields['subdomain'] = self::subdomain_reason_message( $check['error'] );
			} else {
				$subdomain = $check['subdomain'];
				$taken     = (bool) $this->provisioning->repository()->get_store_by_subdomain( $subdomain );
				if ( ! $taken && is_multisite() ) {
					$network = get_network();
					$taken   = (bool) get_site_by_path( $subdomain . '.' . $network->domain, '/' );
				}
				if ( $taken ) {
					$fields['subdomain'] = self::subdomain_reason_message( 'taken' );
				}
			}
		}

		// Add-website: the selected plan must cover the websites the
		// owner already has plus this new one (provisioning enforces
		// the same quota). Checked before creating any subscription
		// so a too-small plan never leaves an orphan subscription.
		// Every plan is a single website; owners can create many
		// websites, each with its own plan/subscription. Reuse the
		// current subscription only when it still has a free website
		// slot; otherwise a new subscription is created below.
		// Trial websites are capped (MAX_TRIAL_WEBSITES); paid
		// websites have no limit.
		$reuse_subscription = null;
		if ( $existing_user && $plan && ! isset( $fields['plan_slug'] ) ) {
			$plan_limit  = $this->plan_website_limit( (int) $plan->id );
			$current_sub = $this->subscription_repository->get_current_for_owner( (int) $existing_user->ID );
			$sub_usage   = $current_sub ? $this->provisioning->repository()->count_stores_for_subscription( (int) $current_sub->id, array( 'provisioning', 'preview', 'published', 'active', 'trial', 'suspended' ) ) : 0;
			if ( $current_sub && (int) $current_sub->plan_id === (int) $plan->id
				&& $this->subscription_entitled( $current_sub )
				&& ( null === $plan_limit || $sub_usage < $plan_limit ) ) {
				$reuse_subscription = $current_sub;
			}
		}

		// Premium / plan-restricted template: validate BEFORE any
		// account, subscription, payment or provisioning, with a
		// friendly step-mapped error (never a generation failure).
		if ( $plan && $template && ! isset( $fields['template_slug'] ) ) {
			$aggregate          = $this->plan_service->get_plan_aggregate( (int) $plan->id );
			$features           = $aggregate && isset( $aggregate['features'] ) ? (array) $aggregate['features'] : array();
			$allowed_templates  = $aggregate && isset( $aggregate['templates'] ) ? (array) $aggregate['templates'] : array();
			$premium_blocked    = ! empty( $template->is_premium ) && ! in_array( 'premium_themes', $features, true );
			$allowance_blocked  = $allowed_templates && ! in_array( $template_slug, $allowed_templates, true );
			if ( $premium_blocked || $allowance_blocked ) {
				$message = sprintf(
					/* translators: 1: template name, 2: plan name. */
					__( '"%1$s" is a premium template and is not included in the %2$s plan. Choose an eligible plan in the Plan step, or go back to Website and choose a free template. Your entered details are preserved.', 'ecommerce-saas-manager' ),
					$template->name,
					$plan->name
				);
				$fields['template_slug'] = $message;
				$fields['plan_slug']     = $message;
			}
		}

		// Trial/Paid validation (skipped when the current plan
		// already covers this website — nothing new to pay for).
		if ( $plan && ! $reuse_subscription && ! isset( $fields['plan_slug'] ) ) {
			$aggregate   = $this->plan_service->get_plan_aggregate( (int) $plan->id );
			$price_row   = $aggregate && isset( $aggregate['prices'][ $billing_cycle ] ) ? $aggregate['prices'][ $billing_cycle ] : null;
			$trial_ok    = $price_row && ! empty( $price_row->trial_enabled ) && (int) $price_row->trial_days > 0;
			$trial_used = $existing_user ? $this->subscription_repository->count_trial_subscriptions_for_owner( (int) $existing_user->ID ) : 0;
			if ( 'trial' === $start_mode && $trial_used >= self::MAX_TRIAL_WEBSITES ) {
				if ( $this->stripe_configured() ) {
					$fields['start_mode'] = sprintf(
						/* translators: %d: max trial websites. */
						__( 'You have used your %d trial websites. Choose Pay now to add this website — paid websites have no limit.', 'ecommerce-saas-manager' ),
						self::MAX_TRIAL_WEBSITES
					);
				} else {
					$fields['start_mode'] = sprintf(
						/* translators: %d: max trial websites. */
						__( 'You have used your %d trial websites and online payment is not available yet. Please contact us to add another website.', 'ecommerce-saas-manager' ),
						self::MAX_TRIAL_WEBSITES
					);
				}
			} elseif ( 'paid' === $start_mode && ! $this->stripe_configured() ) {
				$fields['start_mode'] = __( 'Online payment is not available yet. Please start with the free trial instead.', 'ecommerce-saas-manager' );
			} elseif ( '' === $start_mode ) {
				$fields['start_mode'] = __( 'Please choose how to start: free trial or pay now.', 'ecommerce-saas-manager' );
			} elseif ( 'trial' === $start_mode && ! $trial_ok ) {
				if ( $this->stripe_configured() ) {
					$fields['start_mode'] = __( 'This plan has no free trial. Please choose Pay now.', 'ecommerce-saas-manager' );
				} else {
					$fields['start_mode'] = __( 'This plan has no free trial and online payment is not available yet. Please choose another plan.', 'ecommerce-saas-manager' );
				}
			}
		}

		if ( $fields ) {
			return $this->validation_error( $fields );
		}

		if ( $existing_user ) {
			// Add-website: the signed-in owner is the account; no new
			// user, no new session.
			$user_id    = (int) $existing_user->ID;
			$user       = $existing_user;
			$rest_nonce = wp_create_nonce( 'wp_rest' );
			if ( '' !== $phone ) {
				update_user_meta( $user_id, 'ecommerce_saas_manager_phone', $phone );
			}
		} else {
		// Create the owner user. wp_insert_user() sends no email;
		// wp_new_user_notification() is intentionally never called.
		$username = self::username_base_from_email( $email );
		if ( username_exists( $username ) ) {
			$suffix = 2;
			while ( username_exists( $username . $suffix ) ) {
				$suffix++;
			}
			$username = $username . $suffix;
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $email,
				'user_pass'    => $password,
				'display_name' => $name,
				'first_name'   => $name,
				'role'         => 'subscriber',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return new \WP_Error(
				'esm_registration_failed',
				__( 'We could not create your account. Please try again.', 'ecommerce-saas-manager' ),
				array( 'status' => 500 )
			);
		}
		$user_id = (int) $user_id;
		update_user_meta( $user_id, self::OWNER_META, 1 );
		if ( '' !== $phone ) {
			update_user_meta( $user_id, 'ecommerce_saas_manager_phone', $phone );
		}

		// Log the owner in first: subscription + provisioning services
		// scope ownership to the current user.
		$rest_nonce = $this->establish_session( $user_id );
		$user       = get_userdata( $user_id );
		}

		// Subscription: reuse the entitled current subscription when
		// it covers this website; otherwise trial plans start
		// trialing (manual provider, mirroring the admin flow) and
		// no-trial plans start pending.
		$subscription = $reuse_subscription ? $reuse_subscription : $this->subscriptions->create_subscription(
			array(
				'owner_id'            => $user_id,
				'plan_id'             => (int) $plan->id,
				'billing_cycle'       => $billing_cycle,
				'provider'            => 'paid' === $start_mode && ! $reuse_subscription ? 'stripe' : 'manual',
				'use_trial'           => 'trial' === $start_mode,
				'require_public_plan' => true,
			)
		);
		if ( is_wp_error( $subscription ) ) {
			if ( $existing_user ) {
				return $subscription;
			}
			// Roll back the just-created account so the email can retry.
			if ( function_exists( 'wpmu_delete_user' ) ) {
				wpmu_delete_user( $user_id );
			} else {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_delete_user( $user_id );
			}
			wp_logout();
			return $subscription;
		}

		if ( $this->logger ) {
			$this->logger->audit(
				$existing_user ? 'owner.website_added' : 'owner.registered',
				$existing_user ? 'Business owner added a website from the dashboard.' : 'Business owner registered via Get Started.',
				array(
					'user_id'         => $user_id,
					'plan_slug'       => $plan->slug,
					'billing_cycle'   => $billing_cycle,
					'subscription_id' => (int) $subscription->id,
					'status'          => $subscription->status,
					'subdomain'       => $subdomain,
				)
			);
		}

		$payload              = $this->owner_payload( $user );
		$payload['rest_nonce'] = $rest_nonce;
		$payload['store']      = null;
		$payload['job']        = null;
		$payload['job_id']     = null;

		if ( ! $product_categories && $type && $category ) {
			$product_categories = WebsiteTypeCatalog::suggested_categories( $type->slug, $category->slug );
		}
		$store_answers = array(
			'business_name'           => $business_name,
			'business_logo_data'      => $business_logo_data,
			'business_logo_name'      => $business_logo_name,
			'facebook_url'            => $social_urls['facebook'],
			'instagram_url'           => $social_urls['instagram'],
			'x_url'                   => $social_urls['x'],
			'tiktok_url'              => $social_urls['tiktok'],
			'youtube_url'             => $social_urls['youtube'],
			'linkedin_url'            => $social_urls['linkedin'],
			'business_email'          => $email,
			'business_phone'          => $phone,
			'business_address'        => $address,
			'business_country'        => $country,
			'business_city'           => $city,
			'business_state'          => $state,
			'business_postcode'       => $postcode,
			'color_pattern'           => $color_pattern,
			'primary_color'           => ColorPatterns::is_custom( $color_pattern ) ? $primary_color : '',
			'secondary_color'         => ColorPatterns::is_custom( $color_pattern ) ? $secondary_color : '',
			'website_type_id'         => (int) $type->id,
			'website_type_slug'       => $type->slug,
			'website_type'            => '' !== $custom_website_type ? $custom_website_type : $type->name,
			'custom_website_type'     => $custom_website_type,
			'website_subtype_id'      => $category ? (int) $category->id : 0,
			'website_subtype_slug'    => $category ? $category->slug : '',
			'website_subtype'         => $category ? $category->name : '',
			'business_category_id'    => $category ? (int) $category->id : 0,
			'business_category_slug'  => $category ? $category->slug : '',
			'sample_dataset'          => $category ? WebsiteTypeCatalog::category_defaults( $type->slug, $category->slug )['sample_dataset'] : '',
			'shipping_methods'        => $shipping_methods,
			'flat_rate_cost'          => $flat_rate_cost,
			'free_shipping_minimum'   => $free_shipping_minimum,
			'payment_methods'         => $payment_methods,
			'selling_locations'       => $selling_locations,
			'selling_countries'       => $selling_countries,
			'tax_mode'                => $tax_mode,
			'tax_rates'               => ( 'manual' === $tax_mode && $tax_rate > 0 )
				? array( array( 'country' => $country, 'state' => preg_match( '/^[A-Za-z]{2,3}$/', $state ) ? strtoupper( $state ) : '', 'rate' => $tax_rate, 'name' => 'Tax' ) )
				: array(),
			'prices_include_tax'      => $prices_include_tax,
			'products_mode'           => $products_mode,
			'product_categories'      => $product_categories,
			'first_product_name'      => $first_product_name,
			'first_product_price'     => $first_product_price,
			'own_products'            => $own_products,
			'import_products'         => $import_products,
			'generate_sample_content' => 'sample' === $products_mode,
		);

		// Pending subscription (no trial): payment must activate it
		// before a store can be generated.
		if ( ! $this->subscription_entitled( $subscription ) ) {
			$payload['next_step'] = 'payment_required';
			$payload['message']   = $existing_user
				? __( 'Complete payment to activate this plan and generate your new website.', 'ecommerce-saas-manager' )
				: __( 'Your account is ready. Complete payment to activate your plan and generate your store.', 'ecommerce-saas-manager' );
			// Pay now: save the onboarding answers on the pending
			// subscription so the Stripe webhook can generate the
			// store right after payment confirms, then send the
			// owner to Stripe Checkout (active mode keys).
			$this->save_pending_onboarding( $subscription, array(
				'website_type_id'      => (int) $type->id,
				'custom_website_type'  => $custom_website_type,
				'custom_website_type'  => $custom_website_type,
				'business_category_id' => $category ? (int) $category->id : 0,
				'website_subtype_id'   => $category ? (int) $category->id : 0,
				'website_subtype_slug' => $category ? $category->slug : '',
				'template_slug'        => $template_slug,
				'subdomain'            => $subdomain,
				'business_name'        => $business_name,
				'client_request_id'    => ( $existing_user ? 'owner-add-' : 'owner-register-' ) . $user_id . '-' . $subdomain,
				'answers'              => $store_answers,
			) );
			if ( 'paid' === $start_mode && $this->stripe_configured() ) {
				$checkout = $this->stripe_service->create_checkout_session(
					$subscription,
					array(
						'success_url' => home_url( '/dashboard/?section=websites&checkout=success' ),
						'cancel_url'  => home_url( '/dashboard/?section=subscriptions&checkout=cancelled' ),
					)
				);
				if ( ! is_wp_error( $checkout ) && ! empty( $checkout['checkout_url'] ) ) {
					$payload['next_step']    = 'checkout';
					$payload['checkout_url'] = $checkout['checkout_url'];
					$payload['message']      = __( 'Redirecting to secure Stripe Checkout…', 'ecommerce-saas-manager' );
				} else {
					$payload['message'] = __( 'We could not start Stripe Checkout. Your account and plan are saved — please try paying again from your dashboard Subscriptions.', 'ecommerce-saas-manager' );
				}
			}
			return $payload;
		}

		// Queue store generation in the background; the UI polls the
		// provisioning job endpoint for progress.
		$result = $this->provisioning->create_store(
			array(
				'subscription_id'      => (int) $subscription->id,
				'website_type_id'      => (int) $type->id,
				'business_category_id' => $category ? (int) $category->id : 0,
				'template_slug'        => $template_slug,
				'subdomain'            => $subdomain,
				'business_name'        => $business_name,
				'client_request_id'    => ( $existing_user ? 'owner-add-' : 'owner-register-' ) . $user_id . '-' . $subdomain,
				'run_immediately'      => false,
				'answers'              => $store_answers,
			)
		);

		if ( is_wp_error( $result ) ) {
			// Account + subscription exist; the owner can retry store
			// creation after login instead of registering again.
			$data                 = $result->get_error_data();
			$payload['next_step'] = 'retry_store_creation';
			$payload['message']   = $result->get_error_message();
			$payload['error']     = array(
				'code'     => $result->get_error_code(),
				'store_id' => isset( $data['store_id'] ) ? (int) $data['store_id'] : null,
				'job_id'   => isset( $data['job_id'] ) ? (int) $data['job_id'] : null,
			);
			if ( $this->logger ) {
				$this->logger->warning(
					'owner.registration_store_failed',
					'Store creation failed during owner registration.',
					array(
						'user_id' => $user_id,
						'code'    => $result->get_error_code(),
					)
				);
			}
			return $payload;
		}

		$payload['store']        = $result['store'];
		$payload['job']          = $result['job'];
		$payload['job_id']       = isset( $result['job']['job_id'] ) ? (int) $result['job']['job_id'] : null;
		$payload['progress_url'] = $payload['job_id']
			? rest_url( 'saas/v1/provisioning/' . $payload['job_id'] )
			: null;
		$payload['next_step']    = 'generating';

		// Refresh stores/subscription now that the store exists.
		$refreshed              = $this->owner_payload( $user );
		$payload['stores']      = $refreshed['stores'];
		$payload['subscription'] = $refreshed['subscription'];

		return $payload;
	}

	/**
	 * Save onboarding answers on a pending (unpaid) subscription
	 * so store generation can run when payment confirms.
	 *
	 * @param object $subscription Subscription row.
	 * @param array  $pending      Pending onboarding payload.
	 */
	private function save_pending_onboarding( $subscription, $pending ) {
		$metadata = array();
		if ( ! empty( $subscription->metadata_json ) ) {
			$decoded = json_decode( $subscription->metadata_json, true );
			if ( is_array( $decoded ) ) {
				$metadata = $decoded;
			}
		}
		$metadata['pending_onboarding'] = $pending;
		$this->subscription_repository->update(
			(int) $subscription->id,
			array( 'metadata_json' => wp_json_encode( $metadata ) )
		);
	}

	/**
	 * After a subscription becomes entitled (Stripe webhook
	 * confirmed payment, or manual activation), generate the
	 * store saved by Pay-now onboarding. Idempotent: the
	 * provisioning client_request_id dedupes, and the pending
	 * payload is cleared after a successful queue.
	 *
	 * Hooked to ecommerce_saas_manager_subscription_status_changed.
	 *
	 * @param object $subscription Updated subscription row.
	 * @param string $old_status   Previous status.
	 * @param string $new_status   New status.
	 */
	public function maybe_provision_pending_onboarding( $subscription, $old_status, $new_status ) {
		if ( ! in_array( $new_status, array( 'active', 'trialing' ), true ) || ! $subscription ) {
			return;
		}
		$metadata = ! empty( $subscription->metadata_json ) ? json_decode( $subscription->metadata_json, true ) : null;
		if ( ! is_array( $metadata ) || empty( $metadata['pending_onboarding'] ) || ! is_array( $metadata['pending_onboarding'] ) ) {
			return;
		}
		$pending  = $metadata['pending_onboarding'];
		$owner_id = (int) $subscription->owner_id;
		if ( ! $owner_id || empty( $pending['subdomain'] ) ) {
			return;
		}

		// Provisioning scopes ownership to the current user; the
		// webhook request is unauthenticated, so act as the owner
		// for this call only and restore afterwards.
		$previous_user = get_current_user_id();
		wp_set_current_user( $owner_id );
		$result = $this->provisioning->create_store(
			array(
				'subscription_id'      => (int) $subscription->id,
				'website_type_id'      => isset( $pending['website_type_id'] ) ? (int) $pending['website_type_id'] : 0,
				'business_category_id' => isset( $pending['business_category_id'] ) ? (int) $pending['business_category_id'] : 0,
				'template_slug'        => isset( $pending['template_slug'] ) ? (string) $pending['template_slug'] : '',
				'subdomain'            => (string) $pending['subdomain'],
				'business_name'        => isset( $pending['business_name'] ) ? (string) $pending['business_name'] : '',
				'client_request_id'    => isset( $pending['client_request_id'] ) ? (string) $pending['client_request_id'] : 'owner-paid-' . $owner_id . '-' . $pending['subdomain'],
				'run_immediately'      => false,
				'answers'              => isset( $pending['answers'] ) && is_array( $pending['answers'] ) ? $pending['answers'] : array(),
			)
		);
		wp_set_current_user( $previous_user );

		if ( is_wp_error( $result ) ) {
			if ( $this->logger ) {
				$this->logger->warning(
					'owner.paid_provisioning_failed',
					'Store generation after payment could not start.',
					array(
						'user_id'         => $owner_id,
						'subscription_id' => (int) $subscription->id,
						'code'            => $result->get_error_code(),
					)
				);
			}
			return;
		}

		unset( $metadata['pending_onboarding'] );
		$this->subscription_repository->update(
			(int) $subscription->id,
			array( 'metadata_json' => wp_json_encode( $metadata ) )
		);
	}

	/**
	 * Dashboard "Pay now" retry for a pending subscription
	 * (cancelled/failed Checkout return). Nonce + ownership +
	 * pending status checked; redirects to Stripe Checkout.
	 *
	 * Hooked to template_redirect.
	 */
	public function maybe_handle_pay_now() {
		if ( empty( $_GET['esm_pay_subscription'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below.
			return;
		}
		$subscription_id = absint( wp_unslash( $_GET['esm_pay_subscription'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce/token verified below.
		$subscription    = $this->subscription_repository->get( $subscription_id );
		// Two ways in: dashboard Pay now (logged-in owner + nonce)
		// or the signed Pay link from trial/plan expiry emails
		// (14-day token, payment still applies to the owner).
		$nonce_ok = is_user_logged_in() && $subscription
			&& (int) $subscription->owner_id === get_current_user_id()
			&& isset( $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'esm_pay_subscription_' . $subscription_id );
		$token_ok = $subscription && isset( $_GET['esm_pay_token'], $_GET['esm_pay_expires'] )
			&& SubscriptionService::verify_pay_link_token(
				$subscription,
				absint( wp_unslash( $_GET['esm_pay_expires'] ) ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint sanitizes.
				sanitize_text_field( wp_unslash( $_GET['esm_pay_token'] ) )
			);
		if ( ! $nonce_ok && ! $token_ok ) {
			return;
		}
		$fallback = home_url( '/dashboard/?section=subscriptions&checkout=failed' );
		if ( ! $subscription
			|| ! SubscriptionService::needs_payment( $subscription )
			|| ! $this->stripe_configured() ) {
			wp_safe_redirect( $fallback );
			exit;
		}
		$checkout = $this->stripe_service->create_checkout_session(
			$subscription,
			array(
				'success_url' => home_url( '/dashboard/?section=websites&checkout=success' ),
				'cancel_url'  => home_url( '/dashboard/?section=subscriptions&checkout=cancelled' ),
			)
		);
		if ( is_wp_error( $checkout ) || empty( $checkout['checkout_url'] ) ) {
			wp_safe_redirect( $fallback );
			exit;
		}
		// Stripe Checkout is an external host; wp_safe_redirect
		// would block it, and the URL comes from Stripe's API.
		wp_redirect( $checkout['checkout_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe Checkout URL from API.
		exit;
	}

	/**
	 * Stripe Checkout success return: verify the session
	 * server-side and record plan/invoice/payment/store right
	 * away, instead of waiting for a webhook (which needs a
	 * configured signing secret + endpoint in Stripe). The
	 * webhook still runs later and is idempotent with this.
	 *
	 * Hooked to template_redirect. Only acts when a session_id
	 * is present, then redirects to the clean dashboard URL
	 * (session ID stripped) so refreshes never re-verify.
	 */
	public function maybe_handle_checkout_success() {
		if ( empty( $_GET['rt'] ) && empty( $_GET['session_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via Stripe API below.
			return;
		}
		$checkout = isset( $_GET['checkout'] ) ? sanitize_key( wp_unslash( $_GET['checkout'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag.
		$esm      = isset( $_GET['esm_checkout'] ) ? sanitize_key( wp_unslash( $_GET['esm_checkout'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag.
		if ( ! in_array( $checkout, array( 'success', 'switched' ), true ) && 'success' !== $esm ) {
			return;
		}
		if ( ! $this->stripe_configured() ) {
			return;
		}
		$return_token = isset( $_GET['rt'] ) ? sanitize_key( wp_unslash( $_GET['rt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- mapped server-side.
		$session_id   = isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- legacy, verified via Stripe API.
		// Logged-in owners may only record their own checkout;
		// anonymous email pay-link returns and super admins are
		// verified purely by the Stripe API + session metadata.
		$expected_owner = 0;
		if ( is_user_logged_in() && ! is_super_admin() ) {
			$expected_owner = get_current_user_id();
		}
		$result  = '' !== $return_token
			? $this->stripe_service->verify_return_token( $return_token, $expected_owner )
			: $this->stripe_service->verify_checkout_session( $session_id, $expected_owner );
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'websites'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- redirect target section only.
		if ( is_wp_error( $result ) ) {
			if ( $this->logger ) {
				$this->logger->warning(
					'owner.checkout_verify_failed',
					'Stripe Checkout success return could not be verified yet.',
					array( 'code' => $result->get_error_code() )
				);
			}
			// Not confirmed yet (or not theirs): keep the
			// confirming notice; webhook/refresh can still land it.
			wp_safe_redirect( home_url( '/dashboard/?section=' . $section . '&checkout=success' ) );
			exit;
		}
		$done_args = array( 'section' => $section, 'checkout' => 'switched' === $checkout ? 'switched' : 'success', 'checkout_verified' => 1 );
		if ( ! empty( $_GET['subscription_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- redirect target only.
			$done_args['subscription_id'] = absint( wp_unslash( $_GET['subscription_id'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint sanitizes.
		}
		if ( isset( $_GET['esm_credit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only amount.
			$done_args['esm_credit'] = (float) wp_unslash( $_GET['esm_credit'] );
		}
		wp_safe_redirect( add_query_arg( $done_args, home_url( '/dashboard/' ) ) );
		exit;
	}

	// -----------------------------------------------------------------
	// Google (Gmail) sign-in.
	// -----------------------------------------------------------------

	/**
	 * Resolve a verified Google profile to a business owner and
	 * establish the WordPress session.
	 *
	 * Rules (email is already verified by Google — the caller must
	 * never pass an unverified profile):
	 * - Known Google subject (user meta) -> that owner.
	 * - Verified email matching an existing user -> link + owner.
	 * - No match -> create the owner (random unusable password;
	 *   password reset can set a real one later).
	 * - Super admins are refused: the public Google flow must never
	 *   mint a network-admin session.
	 * - A Google subject already linked to a different user, or an
	 *   email whose account is linked to a different subject, is
	 *   refused instead of silently re-linking.
	 *
	 * Redirect: owners with a store land on /dashboard/; owners
	 * with no store yet (new Google sign-ups) land directly on the
	 * Add Site onboarding inside the dashboard.
	 *
	 * @param array $profile {sub, email, name, first_name, last_name, picture}.
	 * @return array|\WP_Error Owner payload + redirect_url + is_new.
	 */
	public function login_with_google( $profile ) {
		$profile = is_array( $profile ) ? $profile : array();
		$sub     = isset( $profile['sub'] ) ? sanitize_text_field( (string) $profile['sub'] ) : '';
		$email   = isset( $profile['email'] ) ? sanitize_email( (string) $profile['email'] ) : '';
		if ( '' === $sub || '' === $email || ! is_email( $email ) ) {
			return new \WP_Error(
				'esm_google_profile_invalid',
				__( 'We could not verify your Google account. Please try again or log in with your email and password.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}

		$user   = null;
		$is_new = false;

		$linked = get_users(
			array(
				'meta_key'   => 'ecommerce_saas_manager_google_sub', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-row lookup by unique subject.
				'meta_value' => $sub, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-row lookup by unique subject.
				'number'     => 1,
				'fields'     => 'all',
			)
		);
		if ( $linked ) {
			$user = $linked[0];
		} else {
			$existing = get_user_by( 'email', $email );
			if ( $existing ) {
				$existing_sub = (string) get_user_meta( (int) $existing->ID, 'ecommerce_saas_manager_google_sub', true );
				if ( '' !== $existing_sub && $existing_sub !== $sub ) {
					return new \WP_Error(
						'esm_google_link_conflict',
						__( 'This email is already linked to a different Google account. Please log in with your email and password.', 'ecommerce-saas-manager' ),
						array( 'status' => 409 )
					);
				}
				$user = $existing;
			}
		}

		if ( $user && is_super_admin( (int) $user->ID ) ) {
			return new \WP_Error(
				'esm_google_super_admin',
				__( 'Please sign in to Network Admin with your administrator account instead.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}

		if ( ! $user ) {
			$name       = isset( $profile['name'] ) ? sanitize_text_field( (string) $profile['name'] ) : '';
			$first_name = isset( $profile['first_name'] ) ? sanitize_text_field( (string) $profile['first_name'] ) : '';
			$last_name  = isset( $profile['last_name'] ) ? sanitize_text_field( (string) $profile['last_name'] ) : '';
			if ( '' === $name ) {
				$name = trim( $first_name . ' ' . $last_name );
			}
			if ( '' === $name ) {
				$name = self::username_base_from_email( $email );
			}

			$username = self::username_base_from_email( $email );
			if ( username_exists( $username ) ) {
				$suffix = 2;
				while ( username_exists( $username . $suffix ) ) {
					$suffix++;
				}
				$username = $username . $suffix;
			}

			$user_id = wp_insert_user(
				array(
					'user_login'   => $username,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 32, true, true ),
					'display_name' => $name,
					'first_name'   => $first_name,
					'last_name'    => $last_name,
					'role'         => 'subscriber',
				)
			);
			if ( is_wp_error( $user_id ) ) {
				return new \WP_Error(
					'esm_google_registration_failed',
					__( 'We could not create your account. Please try again.', 'ecommerce-saas-manager' ),
					array( 'status' => 500 )
				);
			}
			$user   = get_userdata( (int) $user_id );
			$is_new = true;
		}

		$user_id = (int) $user->ID;
		update_user_meta( $user_id, self::OWNER_META, 1 );
		update_user_meta( $user_id, 'ecommerce_saas_manager_google_sub', $sub );
		update_user_meta( $user_id, 'ecommerce_saas_manager_email_verified', 1 );
		if ( ! empty( $profile['picture'] ) ) {
			update_user_meta( $user_id, 'ecommerce_saas_manager_google_picture', esc_url_raw( (string) $profile['picture'] ) );
		}

		$rest_nonce = $this->establish_session( $user_id, true );
		$payload    = $this->owner_payload( $user );

		$payload['rest_nonce']   = $rest_nonce;
		$payload['is_new']       = $is_new;
		if ( $is_new ) {
			/**
			 * Fires when a new business owner account is created
			 * (Google sign-up): account-created email.
			 *
			 * @param int $user_id Owner user ID.
			 */
			do_action( 'ecommerce_saas_manager_owner_registered', $user_id );
		}
		$payload['redirect_url'] = ! empty( $payload['stores'] )
			? home_url( '/dashboard/' )
			: home_url( '/dashboard/?section=add-website' );

		if ( $this->logger ) {
			$this->logger->audit(
				$is_new ? 'owner.registered_google' : 'owner.login_google',
				$is_new ? 'Business owner registered with Google.' : 'Business owner logged in with Google.',
				array(
					'user_id'    => $user_id,
					'has_store'  => ! empty( $payload['stores'] ),
				)
			);
		}

		return $payload;
	}

	// -----------------------------------------------------------------
	// Login / logout / me.
	// -----------------------------------------------------------------

	/**
	 * Log an owner in by email or username. Generic errors only.
	 *
	 * @param array $input login, password, remember.
	 * @return array|WP_Error
	 */
	public function login( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$login    = isset( $input['login'] ) ? sanitize_text_field( (string) $input['login'] ) : '';
		$password = isset( $input['password'] ) ? (string) $input['password'] : '';
		$remember = ! empty( $input['remember'] );

		if ( ! $this->rate_limit_allow( 'login', $this->client_ip() . '|' . strtolower( $login ), 10, 15 * MINUTE_IN_SECONDS ) ) {
			return $this->rate_limited_error();
		}

		$generic = new \WP_Error(
			'esm_login_failed',
			__( 'Invalid email or password. Please try again.', 'ecommerce-saas-manager' ),
			array( 'status' => 401 )
		);
		if ( '' === $login || '' === $password ) {
			return $generic;
		}

		$user = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
		if ( ! $user ) {
			// Timing parity: run a dummy password check.
			wp_check_password( $password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG' );
			return $generic;
		}
		if ( ! wp_check_password( $password, $user->user_pass, $user->ID ) ) {
			return $generic;
		}

		$rest_nonce = $this->establish_session( (int) $user->ID, $remember );

		$payload               = $this->owner_payload( $user );
		$payload['rest_nonce'] = $rest_nonce;
		$payload['redirect_url'] = $payload['dashboard_url'];

		return $payload;
	}

	/**
	 * Log the current user out.
	 *
	 * @return array
	 */
	public function logout() {
		wp_logout();
		return array( 'logged_out' => true );
	}

	/**
	 * Current owner payload (authenticated route).
	 *
	 * @return array|WP_Error
	 */
	public function me() {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->ID ) {
			return new \WP_Error(
				'esm_not_logged_in',
				__( 'Please log in.', 'ecommerce-saas-manager' ),
				array( 'status' => 401 )
			);
		}
		return $this->owner_payload( $user );
	}
}
