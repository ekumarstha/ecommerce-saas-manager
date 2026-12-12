<?php
/**
 * Feature / limit engine (spec section 14).
 *
 * Centralized, server-side entitlement checks. Every website inherits
 * permissions from its active subscription's plan. When the
 * subscription references a plan version, that version's snapshot is
 * used, so historical terms are honored even after the plan is
 * edited. Restrictions are never enforced by hiding UI alone — every
 * caller (admin, WooCommerce, dashboard, REST, AJAX, imports,
 * background jobs, theme/plugin activation) must check here.
 *
 * Denied checks include an upgrade/add-on signal so the caller can
 * show an upgrade or add-on purchase option (spec section 14).
 *
 * @package EcommerceSaasManager\Modules\Features
 */

namespace EcommerceSaasManager\Modules\Features;

use EcommerceSaasManager\Modules\Plans\PlanCatalog;
use EcommerceSaasManager\Modules\Plans\PlanRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feature/limit entitlement engine.
 */
class FeatureLimitEngine {

	/**
	 * Subscription statuses that can keep entitlements active, subject
	 * to their dates (trial end, period end, grace period end — spec
	 * section 13). See subscription_is_entitled().
	 *
	 * @var string[]
	 */
	private $active_statuses = array( 'active', 'trialing', 'past_due' );

	/**
	 * Repository.
	 *
	 * @var PlanRepository
	 */
	private $repository;

	/**
	 * Per-request entitlement cache, blog ID => entitlements.
	 *
	 * @var array
	 */
	private $cache = array();

	/**
	 * Constructor.
	 *
	 * @param PlanRepository $repository Plan repository.
	 */
	public function __construct( PlanRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Whether a subscription currently grants entitlements.
	 *
	 * Active/trialing/past_due only count while their dates allow it:
	 * trial until trial end, past due until the grace period ends,
	 * active until period end (plus the grace window when renewal is
	 * expected, so a delayed webhook/cron does not lock a paying
	 * owner out; no grace when cancellation is scheduled). Data is
	 * always preserved — only entitlement/purchase gating changes
	 * (spec section 13).
	 *
	 * @param object   $subscription Subscription row.
	 * @param int|null $now Timestamp override (tests).
	 * @return bool
	 */
	public function subscription_is_entitled( $subscription, $now = null ) {
		if ( ! $subscription || ! in_array( $subscription->status, $this->active_statuses, true ) ) {
			return false;
		}

		$now = null === $now ? time() : (int) $now;

		if ( 'trialing' === $subscription->status ) {
			return empty( $subscription->trial_ends_at )
				|| strtotime( $subscription->trial_ends_at ) >= $now;
		}

		if ( 'past_due' === $subscription->status ) {
			return empty( $subscription->grace_period_ends_at )
				|| strtotime( $subscription->grace_period_ends_at ) >= $now;
		}

		// Active.
		if ( empty( $subscription->current_period_end ) ) {
			return true;
		}
		$period_end = strtotime( $subscription->current_period_end );
		if ( $period_end >= $now ) {
			return true;
		}
		if ( ! empty( $subscription->cancel_at_period_end ) ) {
			return false;
		}
		$grace_days = isset( $subscription->grace_period_days ) && null !== $subscription->grace_period_days
			? (int) $subscription->grace_period_days
			: 7;
		return $period_end + ( $grace_days * DAY_IN_SECONDS ) >= $now;
	}

	/**
	 * Resolve entitlements for a website (blog).
	 *
	 * @param int $blog_id Site ID.
	 * @return array {
	 *     @type int|null    $plan_id             Plan ID, if any.
	 *     @type int|null    $plan_version_id     Plan version row ID, if any.
	 *     @type string|null $subscription_status Subscription status, if any.
	 *     @type bool        $subscription_active Whether entitlements are live.
	 *     @type string[]    $features            Enabled feature keys.
	 *     @type array       $limits              Limit key => int|null (null = unlimited).
	 *     @type string[]    $themes              Allowed theme slugs.
	 *     @type string[]    $plugins             Allowed plugin slugs.
	 *     @type string      $source              snapshot|plan|none.
	 * }
	 */
	public function get_entitlements_for_blog( $blog_id ) {
		$blog_id = absint( $blog_id );

		if ( isset( $this->cache[ $blog_id ] ) ) {
			return $this->cache[ $blog_id ];
		}

		$entitlements = array(
			'plan_id'             => null,
			'plan_version_id'     => null,
			'subscription_status' => null,
			'subscription_active' => false,
			'features'            => array(),
			'limits'              => $this->empty_limits(),
			'themes'              => array(),
			'plugins'             => array(),
			'source'              => 'none',
		);

		$store = $blog_id > 0 ? $this->repository->get_store_by_blog_id( $blog_id ) : null;
		if ( ! $store ) {
			$this->cache[ $blog_id ] = $entitlements;
			return $entitlements;
		}

		$subscription = null;
		if ( ! empty( $store->subscription_id ) ) {
			$subscription = $this->repository->get_subscription( $store->subscription_id );
		}
		if ( ! $subscription ) {
			$subscription = $this->repository->get_latest_subscription_for_store( $store->id );
		}

		$plan_id = null;
		if ( $subscription ) {
			$entitlements['subscription_status'] = $subscription->status;
			$entitlements['subscription_active'] = $this->subscription_is_entitled( $subscription );
			$plan_id                             = (int) $subscription->plan_id;

			// Historical terms: the subscribed plan version wins.
			if ( ! empty( $subscription->plan_version_id ) ) {
				$version = $this->repository->get_version( $subscription->plan_version_id );
				if ( $version && ! empty( $version->snapshot_json ) ) {
					$snapshot = json_decode( $version->snapshot_json, true );
					if ( is_array( $snapshot ) ) {
						$entitlements['plan_id']         = $plan_id;
						$entitlements['plan_version_id'] = (int) $version->id;
						$entitlements['features']        = isset( $snapshot['features'] ) && is_array( $snapshot['features'] ) ? array_values( $snapshot['features'] ) : array();
						$entitlements['limits']          = $this->normalize_snapshot_limits( isset( $snapshot['limits'] ) ? $snapshot['limits'] : array() );
						$entitlements['themes']          = isset( $snapshot['themes'] ) && is_array( $snapshot['themes'] ) ? array_values( $snapshot['themes'] ) : array();
						$entitlements['plugins']         = isset( $snapshot['plugins'] ) && is_array( $snapshot['plugins'] ) ? array_values( $snapshot['plugins'] ) : array();
						$entitlements['source']          = 'snapshot';

						$this->cache[ $blog_id ] = $entitlements;
						return $entitlements;
					}
				}
			}
		} elseif ( ! empty( $store->plan_id ) ) {
			// Store assigned a plan without a subscription row yet
			// (e.g. manually provisioned): use the plan, not active.
			$plan_id = (int) $store->plan_id;
		}

		if ( $plan_id ) {
			$limits = array();
			foreach ( $this->repository->get_plan_limits( $plan_id ) as $key => $limit ) {
				$limits[ $key ] = $limit['unlimited'] ? null : (int) $limit['value'];
			}

			$entitlements['plan_id']  = $plan_id;
			$entitlements['features'] = $this->repository->get_enabled_feature_keys( $plan_id );
			$entitlements['limits']   = $limits;
			$entitlements['themes']   = $this->repository->get_plan_themes( $plan_id );
			$entitlements['plugins']  = $this->repository->get_plan_plugins( $plan_id );
			$entitlements['source']   = 'plan';
		}

		$this->cache[ $blog_id ] = $entitlements;
		return $entitlements;
	}

	/**
	 * Check whether a feature is allowed for a website.
	 *
	 * @param int    $blog_id     Site ID.
	 * @param string $feature_key Feature key (see PlanCatalog).
	 * @return array{allowed:bool,feature:string,reason:string,upgrade:array|null}
	 */
	public function check_feature( $blog_id, $feature_key ) {
		$feature_key  = sanitize_key( $feature_key );
		$entitlements = $this->get_entitlements_for_blog( $blog_id );

		if ( ! $entitlements['subscription_active'] ) {
			return $this->denied(
				$feature_key,
				$entitlements['plan_id'] ? 'subscription_inactive' : 'no_subscription'
			);
		}

		if ( ! in_array( $feature_key, $entitlements['features'], true ) ) {
			return $this->denied( $feature_key, 'feature_not_in_plan' );
		}

		return array(
			'allowed' => true,
			'feature' => $feature_key,
			'reason'  => 'allowed',
			'upgrade' => null,
		);
	}

	/**
	 * Boolean shortcut for check_feature().
	 *
	 * @param int    $blog_id     Site ID.
	 * @param string $feature_key Feature key.
	 * @return bool
	 */
	public function is_feature_allowed( $blog_id, $feature_key ) {
		$check = $this->check_feature( $blog_id, $feature_key );
		return ! empty( $check['allowed'] );
	}

	/**
	 * Check a numeric limit against current usage.
	 *
	 * @param int    $blog_id       Site ID.
	 * @param string $limit_key     Limit key (see PlanCatalog::limits()).
	 * @param int    $current_usage Current usage count.
	 * @param int    $requested     Additional amount requested (default 1).
	 * @return array{allowed:bool,limit_key:string,limit:int|null,unlimited:bool,current:int,requested:int,remaining:int|null,reason:string,upgrade:array|null}
	 */
	public function check_limit( $blog_id, $limit_key, $current_usage, $requested = 1 ) {
		$limit_key     = sanitize_key( $limit_key );
		$current_usage = max( 0, (int) $current_usage );
		$requested     = max( 0, (int) $requested );
		$entitlements  = $this->get_entitlements_for_blog( $blog_id );

		$limit     = array_key_exists( $limit_key, $entitlements['limits'] ) ? $entitlements['limits'][ $limit_key ] : null;
		$unlimited = null === $limit;
		$remaining = $unlimited ? null : max( 0, $limit - $current_usage );

		$result = array(
			'allowed'   => false,
			'limit_key' => $limit_key,
			'limit'     => $limit,
			'unlimited' => $unlimited,
			'current'   => $current_usage,
			'requested' => $requested,
			'remaining' => $remaining,
			'reason'    => 'allowed',
			'upgrade'   => null,
		);

		if ( ! $entitlements['subscription_active'] ) {
			$result['reason']  = $entitlements['plan_id'] ? 'subscription_inactive' : 'no_subscription';
			$result['upgrade'] = $this->upgrade_signal( $limit_key );
			return $result;
		}

		if ( ! $unlimited && ( $current_usage + $requested ) > $limit ) {
			$result['reason']  = 'limit_reached';
			$result['upgrade'] = $this->upgrade_signal( $limit_key );
			return $result;
		}

		$result['allowed'] = true;
		return $result;
	}

	// -----------------------------------------------------------------
	// Named checks (spec section 14 examples).
	// -----------------------------------------------------------------

	/**
	 * Custom domain allowed? (Feature + limit.)
	 *
	 * @param int $blog_id       Site ID.
	 * @param int $current_count Current custom domains.
	 * @return array
	 */
	public function check_custom_domain( $blog_id, $current_count = 0 ) {
		$feature = $this->check_feature( $blog_id, 'custom_domain' );
		if ( ! $feature['allowed'] ) {
			return $feature;
		}
		return $this->check_limit( $blog_id, 'custom_domains', $current_count, 1 );
	}

	/**
	 * Theme activation allowed? Premium themes need the premium_themes
	 * feature; when the plan records an explicit theme list, the slug
	 * must be on it.
	 *
	 * @param int    $blog_id    Site ID.
	 * @param string $theme_slug Theme slug.
	 * @param bool   $is_premium Whether the theme is premium.
	 * @return array
	 */
	public function check_theme_activation( $blog_id, $theme_slug, $is_premium = false ) {
		if ( $is_premium ) {
			$feature = $this->check_feature( $blog_id, 'premium_themes' );
			if ( ! $feature['allowed'] ) {
				return $feature;
			}
		} else {
			$feature = $this->check_feature( $blog_id, 'basic_themes' );
			if ( ! $feature['allowed'] ) {
				return $feature;
			}
		}

		$entitlements = $this->get_entitlements_for_blog( $blog_id );
		if ( ! empty( $entitlements['themes'] ) && ! in_array( $theme_slug, $entitlements['themes'], true ) ) {
			return $this->denied( 'theme:' . sanitize_text_field( $theme_slug ), 'theme_not_in_plan' );
		}

		return array(
			'allowed' => true,
			'feature' => 'theme:' . sanitize_text_field( $theme_slug ),
			'reason'  => 'allowed',
			'upgrade' => null,
		);
	}

	/**
	 * Plugin activation allowed? Premium plugins need the
	 * premium_plugins feature; when the plan records an explicit
	 * plugin list, the slug must be on it.
	 *
	 * @param int    $blog_id     Site ID.
	 * @param string $plugin_slug Plugin slug.
	 * @param bool   $is_premium  Whether the plugin is premium.
	 * @return array
	 */
	public function check_plugin_activation( $blog_id, $plugin_slug, $is_premium = false ) {
		$feature = $this->check_feature( $blog_id, $is_premium ? 'premium_plugins' : 'basic_plugins' );
		if ( ! $feature['allowed'] ) {
			return $feature;
		}

		$entitlements = $this->get_entitlements_for_blog( $blog_id );
		if ( ! empty( $entitlements['plugins'] ) && ! in_array( $plugin_slug, $entitlements['plugins'], true ) ) {
			return $this->denied( 'plugin:' . sanitize_text_field( $plugin_slug ), 'plugin_not_in_plan' );
		}

		return array(
			'allowed' => true,
			'feature' => 'plugin:' . sanitize_text_field( $plugin_slug ),
			'reason'  => 'allowed',
			'upgrade' => null,
		);
	}

	/**
	 * Product creation allowed at the current product count?
	 *
	 * @param int $blog_id       Site ID.
	 * @param int $current_count Current products on the website.
	 * @return array
	 */
	public function check_product_creation( $blog_id, $current_count ) {
		return $this->check_limit( $blog_id, 'products', $current_count, 1 );
	}

	/**
	 * Employee creation allowed at the current employee count?
	 *
	 * @param int $blog_id       Site ID.
	 * @param int $current_count Current additional employees.
	 * @return array
	 */
	public function check_employee_creation( $blog_id, $current_count ) {
		return $this->check_limit( $blog_id, 'employees', $current_count, 1 );
	}

	/**
	 * Storage check (MB).
	 *
	 * @param int $blog_id       Site ID.
	 * @param int $used_mb       Storage already used, in MB.
	 * @param int $additional_mb Additional MB requested.
	 * @return array
	 */
	public function check_storage( $blog_id, $used_mb, $additional_mb = 0 ) {
		return $this->check_limit( $blog_id, 'storage_mb', $used_mb, $additional_mb );
	}

	/**
	 * API access allowed? (Feature + monthly request limit.)
	 *
	 * @param int $blog_id        Site ID.
	 * @param int $requests_used  API requests used this month.
	 * @return array
	 */
	public function check_api_access( $blog_id, $requests_used = 0 ) {
		$feature = $this->check_feature( $blog_id, 'custom_api_access' );
		if ( ! $feature['allowed'] ) {
			return $feature;
		}
		return $this->check_limit( $blog_id, 'monthly_api_requests', $requests_used, 1 );
	}

	/**
	 * Email sending allowed at the current monthly usage?
	 *
	 * @param int $blog_id     Site ID.
	 * @param int $emails_sent Emails sent this month.
	 * @return array
	 */
	public function check_email_usage( $blog_id, $emails_sent ) {
		return $this->check_limit( $blog_id, 'monthly_emails', $emails_sent, 1 );
	}

	// -----------------------------------------------------------------
	// Internals.
	// -----------------------------------------------------------------

	/**
	 * All limits unlimited (empty entitlement set).
	 *
	 * @return array<string,null>
	 */
	private function empty_limits() {
		$limits = array();
		foreach ( PlanCatalog::limits() as $key => $definition ) {
			$limits[ $key ] = null;
		}
		return $limits;
	}

	/**
	 * Normalize snapshot limits to key => int|null for every known key.
	 *
	 * @param mixed $raw Snapshot limits.
	 * @return array<string,int|null>
	 */
	private function normalize_snapshot_limits( $raw ) {
		$limits = $this->empty_limits();
		if ( is_array( $raw ) ) {
			foreach ( $limits as $key => $value ) {
				if ( array_key_exists( $key, $raw ) ) {
					$limits[ $key ] = null === $raw[ $key ] ? null : (int) $raw[ $key ];
				}
			}
		}
		return $limits;
	}

	/**
	 * Denied feature-check result with the upgrade/add-on signal.
	 *
	 * @param string $feature Feature key.
	 * @param string $reason  Machine-readable reason.
	 * @return array
	 */
	private function denied( $feature, $reason ) {
		return array(
			'allowed' => false,
			'feature' => $feature,
			'reason'  => $reason,
			'upgrade' => $this->upgrade_signal( $feature ),
		);
	}

	/**
	 * Upgrade/add-on signal shown when a feature or limit blocks an
	 * action (spec section 14).
	 *
	 * @param string $context Feature or limit key that blocked.
	 * @return array
	 */
	private function upgrade_signal( $context ) {
		return array(
			'required' => true,
			'action'   => 'upgrade_or_purchase_addon',
			'context'  => $context,
			'message'  => __( 'This is not included in your current plan. Upgrade your plan or purchase an add-on to continue.', 'ecommerce-saas-manager' ),
		);
	}
}
