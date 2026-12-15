<?php
/**
 * Plan service: validation, CRUD, versioning and default-plan seeding.
 *
 * Every edit that changes a plan's terms writes a new row to
 * saas_plan_versions with a full snapshot, so existing subscriptions
 * keep the historical terms they signed up under (spec section 11).
 * All writes are capability-checked server-side.
 *
 * @package EcommerceSaasManager\Modules\Plans
 */

namespace EcommerceSaasManager\Modules\Plans;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plan service.
 */
class PlanService {

	const SEEDED_OPTION = 'ecommerce_saas_manager_plans_seeded';
	const CATALOG_OPTION = 'ecommerce_saas_manager_plans_catalog_version';

	/**
	 * Repository.
	 *
	 * @var PlanRepository
	 */
	private $repository;

	/**
	 * Capabilities service.
	 *
	 * @var Capabilities
	 */
	private $capabilities;

	/**
	 * Logger service (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param PlanRepository   $repository   Repository.
	 * @param Capabilities     $capabilities Capabilities service.
	 * @param Logger|null      $logger       Logger service.
	 */
	public function __construct( PlanRepository $repository, Capabilities $capabilities, $logger = null ) {
		$this->repository   = $repository;
		$this->capabilities = $capabilities;
		$this->logger       = $logger;
	}

	/**
	 * Repository accessor (read-side helpers for admin/REST/engine).
	 *
	 * @return PlanRepository
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Whether the current user may manage plans.
	 *
	 * @return bool
	 */
	public function current_user_can_manage_plans() {
		if ( $this->capabilities->can_manage_platform() ) {
			return true;
		}
		$user_id = get_current_user_id();
		return $user_id > 0 && user_can( $user_id, Capabilities::MANAGE_BILLING );
	}

	// -----------------------------------------------------------------
	// Read side.
	// -----------------------------------------------------------------

	/**
	 * Full plan aggregate: plan + prices + enabled features + limits +
	 * allowed themes/plugins.
	 *
	 * @param int $plan_id Plan ID.
	 * @return array|null
	 */
	public function get_plan_aggregate( $plan_id ) {
		$plan = $this->repository->get_plan( $plan_id );
		if ( ! $plan ) {
			return null;
		}

		return array(
			'plan'     => $plan,
			'prices'   => $this->repository->get_prices( $plan->id ),
			'features' => $this->repository->get_enabled_feature_keys( $plan->id ),
			'limits'   => $this->repository->get_plan_limits( $plan->id ),
			'themes'   => $this->repository->get_plan_themes( $plan->id ),
			'plugins'  => $this->repository->get_plan_plugins( $plan->id ),
			'templates' => $this->repository->get_plan_templates( $plan->id ),
			'blocks'   => $this->repository->get_plan_blocks( $plan->id ),
		);
	}

	/**
	 * Usage counts for a plan (subscriptions + websites on it).
	 *
	 * @param int $plan_id Plan ID.
	 * @return array{subscriptions:int,stores:int,in_use:bool}
	 */
	public function get_plan_usage( $plan_id ) {
		return $this->repository->get_plan_usage( $plan_id );
	}

	/**
	 * Public REST representation of a plan aggregate. No internal IDs
	 * of related records, no provider references, no secrets.
	 *
	 * @param array $aggregate From get_plan_aggregate().
	 * @return array
	 */
	public function format_plan_for_rest( $aggregate ) {
		$plan = $aggregate['plan'];

		$prices = array();
		foreach ( $aggregate['prices'] as $cycle => $row ) {
			if ( 1 !== (int) $row->is_active ) {
				continue;
			}
			$prices[] = array(
				'billing_cycle'       => $cycle,
				'price'               => (float) $row->price,
				'promo_price'         => null === $row->promo_price ? null : (float) $row->promo_price,
				'setup_fee'           => (float) $row->setup_fee,
				'discount_percent'    => null === $row->discount_percent ? null : (float) $row->discount_percent,
				'currency'            => $row->currency,
				'tax_rate'            => (float) $row->tax_rate,
				'tax_inclusive'       => (bool) $row->tax_inclusive,
				'trial_enabled'       => (bool) $row->trial_enabled,
				'trial_days'          => (int) $row->trial_days,
				'trial_card_required' => (bool) $row->trial_card_required,
				'auto_renew'          => (bool) $row->auto_renew,
			);
		}

		$limits = array();
		foreach ( $aggregate['limits'] as $key => $limit ) {
			$limits[ $key ] = array(
				'value'     => $limit['value'],
				'unlimited' => (bool) $limit['unlimited'],
				'unit'      => $limit['unit'],
			);
		}

		return array(
			'id'                => (int) $plan->id,
			'name'              => $plan->name,
			'slug'              => $plan->slug,
			'short_description' => isset( $plan->short_description ) ? $plan->short_description : null,
			'description'       => $plan->description,
			'icon'              => isset( $plan->icon ) ? $plan->icon : null,
			'color'             => isset( $plan->color ) ? $plan->color : null,
			'badge'             => isset( $plan->badge ) ? $plan->badge : null,
			'is_featured'       => (bool) $plan->is_featured,
			'is_recommended'    => (bool) $plan->is_recommended,
			'display_order'     => (int) $plan->display_order,
			'prices'            => $prices,
			'features'          => array_values( $aggregate['features'] ),
			'limits'            => $limits,
			'themes'            => array_values( $aggregate['themes'] ),
			'plugins'           => array_values( $aggregate['plugins'] ),
			'templates'         => isset( $aggregate['templates'] ) ? array_values( $aggregate['templates'] ) : array(),
			'blocks'            => isset( $aggregate['blocks'] ) ? array_values( $aggregate['blocks'] ) : array(),
		);
	}

	// -----------------------------------------------------------------
	// Write side.
	// -----------------------------------------------------------------

	/**
	 * Create a plan (with prices, features, limits, themes, plugins)
	 * and its first version snapshot.
	 *
	 * @param array $input Raw plan input (see validate()).
	 * @return int|\WP_Error New plan ID or error.
	 */
	public function create_plan( $input ) {
		if ( ! $this->current_user_can_manage_plans() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you are not allowed to manage plans.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$data = $this->validate( $input, 0 );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$plan_id = $this->repository->insert_plan( $data['plan'] );
		if ( ! $plan_id ) {
			return new \WP_Error( 'esm_plan_create_failed', __( 'The plan could not be created.', 'ecommerce-saas-manager' ) );
		}

		$this->save_children( $plan_id, $data );
		$this->record_version( $plan_id, true );

		$this->log( 'plan.created', $plan_id );
		return $plan_id;
	}

	/**
	 * Update a plan. A new plan version is recorded when the terms
	 * (plan fields, prices, features, limits, themes, plugins) change.
	 *
	 * @param int   $plan_id Plan ID.
	 * @param array $input   Raw plan input (see validate()).
	 * @return bool|\WP_Error
	 */
	public function update_plan( $plan_id, $input ) {
		if ( ! $this->current_user_can_manage_plans() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you are not allowed to manage plans.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$plan_id = absint( $plan_id );
		if ( ! $this->repository->get_plan( $plan_id ) ) {
			return new \WP_Error( 'esm_plan_not_found', __( 'Plan not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$data = $this->validate( $input, $plan_id );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! $this->repository->update_plan( $plan_id, $data['plan'] ) ) {
			return new \WP_Error( 'esm_plan_update_failed', __( 'The plan could not be updated.', 'ecommerce-saas-manager' ) );
		}

		$this->save_children( $plan_id, $data );
		$this->record_version( $plan_id, false );

		$this->log( 'plan.updated', $plan_id );
		return true;
	}

	/**
	 * Delete a plan. Refused while it is already in use (any
	 * subscription or website on the plan) — deactivate the plan
	 * instead so historical terms survive.
	 *
	 * @param int $plan_id Plan ID.
	 * @return bool|\WP_Error
	 */
	public function delete_plan( $plan_id ) {
		if ( ! $this->current_user_can_manage_plans() ) {
			return new \WP_Error( 'esm_forbidden', __( 'Sorry, you are not allowed to manage plans.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}

		$plan_id = absint( $plan_id );
		if ( ! $this->repository->get_plan( $plan_id ) ) {
			return new \WP_Error( 'esm_plan_not_found', __( 'Plan not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}

		$usage = $this->repository->get_plan_usage( $plan_id );
		if ( $usage['in_use'] ) {
			return new \WP_Error(
				'esm_plan_in_use',
				sprintf(
					/* translators: 1: subscription count, 2: website count. */
					__( 'This plan is already in use (%1$d subscription(s), %2$d website(s)) and cannot be deleted. Set it inactive instead.', 'ecommerce-saas-manager' ),
					$usage['subscriptions'],
					$usage['stores']
				)
			);
		}

		$deleted = $this->repository->delete_plan( $plan_id );
		if ( $deleted ) {
			$this->log( 'plan.deleted', $plan_id );
		}
		return $deleted;
	}

	/**
	 * Persist prices/features/limits/themes/plugins for a plan.
	 *
	 * @param int   $plan_id Plan ID.
	 * @param array $data    Validated data from validate().
	 */
	private function save_children( $plan_id, $data ) {
		$this->repository->replace_prices( $plan_id, $data['prices'] );
		$this->repository->set_plan_features( $plan_id, $data['features'] );
		$this->repository->set_plan_limits( $plan_id, $data['limits'] );
		$this->repository->set_plan_themes( $plan_id, $data['themes'] );
		$this->repository->set_plan_plugins( $plan_id, $data['plugins'] );
	}

	/**
	 * Snapshot the current aggregate as a new plan version when it
	 * differs from the latest snapshot (or always, for a new plan).
	 *
	 * @param int  $plan_id Plan ID.
	 * @param bool $force   Always record (plan creation).
	 */
	private function record_version( $plan_id, $force ) {
		$aggregate = $this->get_plan_aggregate( $plan_id );
		if ( ! $aggregate ) {
			return;
		}

		$snapshot = $this->snapshot_from_aggregate( $aggregate );

		if ( ! $force ) {
			$latest = $this->repository->get_latest_version( $plan_id );
			if ( $latest && ! empty( $latest->snapshot_json ) ) {
				$previous = json_decode( $latest->snapshot_json, true );
				if ( is_array( $previous ) && $previous === $snapshot ) {
					return;
				}
			}
		}

		$version = (string) ( $this->repository->count_versions( $plan_id ) + 1 );
		$this->repository->insert_version( $plan_id, $version, $snapshot, get_current_user_id() );
	}

	/**
	 * Normalized, JSON-safe snapshot of a plan aggregate. Row IDs and
	 * timestamps are excluded so identical terms compare equal.
	 *
	 * @param array $aggregate From get_plan_aggregate().
	 * @return array
	 */
	private function snapshot_from_aggregate( $aggregate ) {
		$plan = $aggregate['plan'];

		$prices = array();
		foreach ( $aggregate['prices'] as $cycle => $row ) {
			$prices[ $cycle ] = array(
				'price'               => (float) $row->price,
				'promo_price'         => null === $row->promo_price ? null : (float) $row->promo_price,
				'setup_fee'           => (float) $row->setup_fee,
				'discount_percent'    => null === $row->discount_percent ? null : (float) $row->discount_percent,
				'currency'            => $row->currency,
				'tax_rate'            => (float) $row->tax_rate,
				'tax_inclusive'       => (int) $row->tax_inclusive,
				'trial_enabled'       => (int) $row->trial_enabled,
				'trial_days'          => (int) $row->trial_days,
				'trial_card_required' => (int) $row->trial_card_required,
				'auto_renew'          => (int) $row->auto_renew,
				'is_active'           => (int) $row->is_active,
			);
		}
		ksort( $prices );

		$features = array_values( $aggregate['features'] );
		sort( $features );

		$limits = array();
		foreach ( $aggregate['limits'] as $key => $limit ) {
			$limits[ $key ] = $limit['unlimited'] ? null : (int) $limit['value'];
		}
		ksort( $limits );

		$themes  = array_values( $aggregate['themes'] );
		$plugins = array_values( $aggregate['plugins'] );
		sort( $themes );
		sort( $plugins );

		return array(
			'plan'     => array(
				'name'              => $plan->name,
				'slug'              => $plan->slug,
				'short_description' => isset( $plan->short_description ) ? $plan->short_description : null,
				'description'       => $plan->description,
				'icon'              => isset( $plan->icon ) ? $plan->icon : null,
				'color'             => isset( $plan->color ) ? $plan->color : null,
				'badge'             => isset( $plan->badge ) ? $plan->badge : null,
				'status'            => $plan->status,
				'is_featured'       => (int) $plan->is_featured,
				'is_recommended'    => (int) $plan->is_recommended,
				'display_order'     => (int) $plan->display_order,
				'is_public'         => (int) $plan->is_public,
			),
			'prices'   => $prices,
			'features' => $features,
			'limits'   => $limits,
			'themes'   => $themes,
			'plugins'  => $plugins,
			'templates' => isset( $aggregate['templates'] ) ? array_values( $aggregate['templates'] ) : array(),
			'blocks'   => isset( $aggregate['blocks'] ) ? array_values( $aggregate['blocks'] ) : array(),
		);
	}

	// -----------------------------------------------------------------
	// Seeding.
	// -----------------------------------------------------------------

	/**
	 * Seed the feature catalog and the four default plans (spec
	 * section 12) exactly once. Idempotent: a network option marks
	 * seeding done, existing plan slugs are never overwritten, and
	 * catalog features are upserted by key. Safe to call on every
	 * network-admin request after migrations.
	 *
	 * @return bool True when seeding ran (or had already run).
	 */
	public function seed_defaults() {
		if ( get_site_option( self::SEEDED_OPTION ) ) {
			// Existing installs: apply catalog revisions (prices,
			// features, trial) to the live plan rows exactly once.
			return $this->sync_catalog_if_needed();
		}

		if ( ! $this->current_user_can_manage_plans() && ! $this->capabilities->is_super_admin() ) {
			return false;
		}

		foreach ( PlanCatalog::features() as $definition ) {
			$this->repository->upsert_feature( $definition );
		}

		foreach ( PlanCatalog::default_plans() as $definition ) {
			if ( $this->repository->get_plan_by_slug( $definition['slug'] ) ) {
				continue;
			}

			$result = $this->create_plan(
				array(
					'name'              => $definition['name'],
					'slug'              => $definition['slug'],
					'short_description' => $definition['short_description'],
					'description'       => $definition['description'],
					'status'            => 'active',
					'is_public'         => 1,
					'display_order'     => $definition['display_order'],
					'is_recommended'    => isset( $definition['is_recommended'] ) ? (int) $definition['is_recommended'] : 0,
					'prices'            => $definition['prices'],
					'limits'            => $definition['limits'],
					'features'          => $definition['features'],
					'themes'            => array(),
					'plugins'           => array(),
				)
			);

			if ( is_wp_error( $result ) && $this->logger ) {
				$this->logger->error(
					'plan.seed_failed',
					sprintf(
						/* translators: %s: plan slug. */
						__( 'Default plan %s could not be seeded.', 'ecommerce-saas-manager' ),
						$definition['slug']
					),
					array( 'error' => $result->get_error_message() )
				);
				return false;
			}
		}

		update_site_option( self::SEEDED_OPTION, ECOMMERCE_SAAS_MANAGER_VERSION );
		update_site_option( self::CATALOG_OPTION, PlanCatalog::CATALOG_VERSION );
		return true;
	}

	/**
	 * One-time sync of PlanCatalog::default_plans() into existing
	 * plan rows when CATALOG_VERSION changes. Updates name,
	 * descriptions, display order, monthly/yearly prices, trial
	 * (6 months, no card, no auto-charge), limits and features for
	 * the four catalog slugs; removes any permanent "free" price
	 * row (no permanent free plan) and all Enterprise self-serve
	 * prices (custom pricing). Other admin-configured billing
	 * cycles, themes/plugins, status and branding are preserved.
	 * Each change records a new plan version, so existing
	 * subscriptions keep their historical terms. Safe to call on
	 * every network-admin request; no-ops once synced.
	 *
	 * @return bool True when synced (or already current).
	 */
	public function sync_catalog_if_needed() {
		if ( PlanCatalog::CATALOG_VERSION === (string) get_site_option( self::CATALOG_OPTION, '' ) ) {
			return true;
		}
		if ( ! $this->current_user_can_manage_plans() && ! $this->capabilities->is_super_admin() ) {
			return false;
		}

		foreach ( PlanCatalog::features() as $definition ) {
			$this->repository->upsert_feature( $definition );
		}

		foreach ( PlanCatalog::default_plans() as $definition ) {
			$existing = $this->repository->get_plan_by_slug( $definition['slug'] );
			if ( ! $existing ) {
				continue;
			}
			$aggregate = $this->get_plan_aggregate( $existing->id );

			// Prices: catalog monthly/yearly win; keep other cycles
			// (except free) with the new trial terms; Enterprise
			// custom pricing drops every self-serve price row.
			$prices = array();
			if ( ! empty( $definition['prices'] ) ) {
				foreach ( $aggregate['prices'] as $cycle => $row ) {
					if ( 'free' === $cycle || isset( $definition['prices'][ $cycle ] ) ) {
						continue;
					}
					$prices[ $cycle ] = array(
						'price'               => (float) $row->price,
						'promo_price'         => null === $row->promo_price ? null : (float) $row->promo_price,
						'setup_fee'           => (float) $row->setup_fee,
						'discount_percent'    => null === $row->discount_percent ? null : (float) $row->discount_percent,
						'currency'            => $row->currency,
						'tax_rate'            => (float) $row->tax_rate,
						'tax_inclusive'       => (int) $row->tax_inclusive,
						'trial_enabled'       => 1,
						'trial_days'          => PlanCatalog::TRIAL_DAYS,
						'trial_card_required' => 0,
						'auto_renew'          => 0,
						'is_active'           => (int) $row->is_active,
					);
				}
				foreach ( $definition['prices'] as $cycle => $price ) {
					$row = isset( $aggregate['prices'][ $cycle ] ) ? $aggregate['prices'][ $cycle ] : null;
					$prices[ $cycle ] = array_merge(
						$price,
						array(
							'promo_price'      => null,
							'setup_fee'        => 0,
							'discount_percent' => null,
							'currency'         => $row ? $row->currency : 'USD',
							'tax_rate'         => $row ? (float) $row->tax_rate : 0,
							'tax_inclusive'    => $row ? (int) $row->tax_inclusive : 0,
							'is_active'        => 1,
						)
					);
				}
			}

			// Limits: catalog values win, unspecified limits keep
			// their current admin-configured values.
			$limits = array();
			foreach ( $aggregate['limits'] as $key => $limit ) {
				$limits[ $key ] = $limit['unlimited'] ? null : (int) $limit['value'];
			}
			$limits = array_merge( $limits, $definition['limits'] );

			$result = $this->update_plan(
				$existing->id,
				array(
					'name'              => $definition['name'],
					'slug'              => $definition['slug'],
					'short_description' => $definition['short_description'],
					'description'       => $definition['description'],
					'icon'              => isset( $existing->icon ) ? $existing->icon : null,
					'color'             => isset( $existing->color ) ? $existing->color : null,
					'badge'             => isset( $existing->badge ) ? $existing->badge : null,
					'status'            => $existing->status,
					'is_featured'       => (int) $existing->is_featured,
					'is_recommended'    => isset( $definition['is_recommended'] ) ? (int) $definition['is_recommended'] : (int) $existing->is_recommended,
					'display_order'     => $definition['display_order'],
					'is_public'         => (int) $existing->is_public,
					'prices'            => $prices,
					'limits'            => $limits,
					'features'          => $definition['features'],
					'themes'            => $aggregate['themes'],
					'plugins'           => $aggregate['plugins'],
				)
			);
			if ( is_wp_error( $result ) ) {
				if ( $this->logger ) {
					$this->logger->error( 'plan.catalog_sync_failed', $result->get_error_message(), array( 'slug' => $definition['slug'] ) );
				}
				return false;
			}
		}

		update_site_option( self::CATALOG_OPTION, PlanCatalog::CATALOG_VERSION );
		return true;
	}

	// -----------------------------------------------------------------
	// Validation.
	// -----------------------------------------------------------------

	/**
	 * Validate and normalize raw plan input.
	 *
	 * Input shape:
	 *   name, slug, short_description, description, icon, color, badge,
	 *   status (active|inactive), is_featured, is_recommended,
	 *   display_order, is_public,
	 *   prices   => cycle => price fields (see PlanCatalog::billing_cycles()),
	 *   limits   => limit key => int|null (null = unlimited),
	 *   features => enabled feature keys,
	 *   themes   => allowed theme slugs,
	 *   plugins  => allowed plugin slugs.
	 *
	 * @param array $input   Raw input.
	 * @param int   $plan_id Existing plan ID when updating (0 = create).
	 * @return array|\WP_Error Normalized data or error.
	 */
	private function validate( $input, $plan_id ) {
		$input = is_array( $input ) ? $input : array();

		$name = isset( $input['name'] ) ? sanitize_text_field( $input['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'esm_plan_name_required', __( 'Plan name is required.', 'ecommerce-saas-manager' ) );
		}

		$slug = isset( $input['slug'] ) && '' !== trim( (string) $input['slug'] )
			? sanitize_title( $input['slug'] )
			: sanitize_title( $name );
		if ( '' === $slug ) {
			return new \WP_Error( 'esm_plan_slug_required', __( 'Plan slug is required.', 'ecommerce-saas-manager' ) );
		}

		$existing = $this->repository->get_plan_by_slug( $slug );
		if ( $existing && (int) $existing->id !== (int) $plan_id ) {
			return new \WP_Error( 'esm_plan_slug_taken', __( 'A plan with this slug already exists.', 'ecommerce-saas-manager' ) );
		}

		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'active';
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			return new \WP_Error( 'esm_plan_status_invalid', __( 'Plan status must be active or inactive.', 'ecommerce-saas-manager' ) );
		}

		$color = isset( $input['color'] ) ? trim( (string) $input['color'] ) : '';
		if ( '' !== $color ) {
			$color = sanitize_hex_color( $color );
			if ( ! $color ) {
				return new \WP_Error( 'esm_plan_color_invalid', __( 'Plan color must be a hex color such as #0866f5.', 'ecommerce-saas-manager' ) );
			}
		}

		$plan = array(
			'name'              => $name,
			'slug'              => $slug,
			'short_description' => isset( $input['short_description'] ) ? sanitize_text_field( $input['short_description'] ) : null,
			'description'       => isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : null,
			'icon'              => isset( $input['icon'] ) ? sanitize_text_field( $input['icon'] ) : null,
			'color'             => '' !== $color ? $color : null,
			'badge'             => isset( $input['badge'] ) ? sanitize_text_field( $input['badge'] ) : null,
			'status'            => $status,
			'is_featured'       => ! empty( $input['is_featured'] ) ? 1 : 0,
			'is_recommended'    => ! empty( $input['is_recommended'] ) ? 1 : 0,
			'display_order'     => isset( $input['display_order'] ) ? (int) $input['display_order'] : 0,
			'is_public'         => isset( $input['is_public'] ) ? ( ! empty( $input['is_public'] ) ? 1 : 0 ) : 1,
		);

		// Prices.
		$prices      = array();
		$valid_cycles = PlanCatalog::billing_cycles();
		$raw_prices  = isset( $input['prices'] ) && is_array( $input['prices'] ) ? $input['prices'] : array();

		foreach ( $raw_prices as $cycle => $raw ) {
			$cycle = sanitize_key( $cycle );
			if ( ! isset( $valid_cycles[ $cycle ] ) || ! is_array( $raw ) ) {
				return new \WP_Error( 'esm_plan_cycle_invalid', __( 'Invalid billing cycle.', 'ecommerce-saas-manager' ) );
			}
			if ( isset( $raw['enabled'] ) && empty( $raw['enabled'] ) ) {
				continue;
			}

			$price = isset( $raw['price'] ) ? $raw['price'] : null;
			if ( null === $price || '' === $price || ! is_numeric( $price ) || (float) $price < 0 ) {
				return new \WP_Error(
					'esm_plan_price_invalid',
					sprintf(
						/* translators: %s: billing cycle label. */
						__( 'The %s price must be a number of 0 or more.', 'ecommerce-saas-manager' ),
						$valid_cycles[ $cycle ]
					)
				);
			}

			$promo = isset( $raw['promo_price'] ) && '' !== $raw['promo_price'] && null !== $raw['promo_price']
				? $raw['promo_price'] : null;
			if ( null !== $promo && ( ! is_numeric( $promo ) || (float) $promo < 0 || (float) $promo > (float) $price ) ) {
				return new \WP_Error( 'esm_plan_promo_invalid', __( 'Promotional price must be between 0 and the regular price.', 'ecommerce-saas-manager' ) );
			}

			$discount = isset( $raw['discount_percent'] ) && '' !== $raw['discount_percent'] && null !== $raw['discount_percent']
				? $raw['discount_percent'] : null;
			if ( null !== $discount && ( ! is_numeric( $discount ) || (float) $discount < 0 || (float) $discount > 100 ) ) {
				return new \WP_Error( 'esm_plan_discount_invalid', __( 'Discount percentage must be between 0 and 100.', 'ecommerce-saas-manager' ) );
			}

			$currency = isset( $raw['currency'] ) ? strtoupper( sanitize_text_field( $raw['currency'] ) ) : 'USD';
			if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
				return new \WP_Error( 'esm_plan_currency_invalid', __( 'Currency must be a 3-letter code such as USD.', 'ecommerce-saas-manager' ) );
			}

			$trial_days = isset( $raw['trial_days'] ) ? (int) $raw['trial_days'] : 0;
			if ( $trial_days < 0 || $trial_days > 365 ) {
				return new \WP_Error( 'esm_plan_trial_invalid', __( 'Trial duration must be between 0 and 365 days.', 'ecommerce-saas-manager' ) );
			}

			$tax_rate = isset( $raw['tax_rate'] ) && is_numeric( $raw['tax_rate'] ) ? (float) $raw['tax_rate'] : 0.0;
			if ( $tax_rate < 0 || $tax_rate > 100 ) {
				return new \WP_Error( 'esm_plan_tax_invalid', __( 'Tax rate must be between 0 and 100.', 'ecommerce-saas-manager' ) );
			}

			$setup_fee = isset( $raw['setup_fee'] ) && is_numeric( $raw['setup_fee'] ) ? (float) $raw['setup_fee'] : 0.0;
			if ( $setup_fee < 0 ) {
				return new \WP_Error( 'esm_plan_setup_fee_invalid', __( 'Setup fee must be 0 or more.', 'ecommerce-saas-manager' ) );
			}

			$prices[ $cycle ] = array(
				'price'               => round( (float) $price, 2 ),
				'promo_price'         => null === $promo ? null : round( (float) $promo, 2 ),
				'setup_fee'           => round( $setup_fee, 2 ),
				'discount_percent'    => null === $discount ? null : round( (float) $discount, 2 ),
				'currency'            => $currency,
				'tax_rate'            => round( $tax_rate, 2 ),
				'tax_inclusive'       => ! empty( $raw['tax_inclusive'] ) ? 1 : 0,
				'trial_enabled'       => ! empty( $raw['trial_enabled'] ) ? 1 : 0,
				'trial_days'          => $trial_days,
				'trial_card_required' => ! empty( $raw['trial_card_required'] ) ? 1 : 0,
				'auto_renew'          => isset( $raw['auto_renew'] ) ? ( ! empty( $raw['auto_renew'] ) ? 1 : 0 ) : 1,
				'is_active'           => isset( $raw['is_active'] ) ? ( ! empty( $raw['is_active'] ) ? 1 : 0 ) : 1,
			);
		}

		// Limits: int value, or null for unlimited.
		$limits     = array();
		$raw_limits = isset( $input['limits'] ) && is_array( $input['limits'] ) ? $input['limits'] : array();
		foreach ( PlanCatalog::limits() as $key => $definition ) {
			if ( ! array_key_exists( $key, $raw_limits ) ) {
				$limits[ $key ] = null;
				continue;
			}
			$value = $raw_limits[ $key ];
			if ( null === $value || '' === $value || 'unlimited' === $value ) {
				$limits[ $key ] = null;
				continue;
			}
			if ( ! is_numeric( $value ) || (int) $value < 0 ) {
				return new \WP_Error(
					'esm_plan_limit_invalid',
					sprintf(
						/* translators: %s: limit label. */
						__( 'The %s limit must be 0 or more, or unlimited.', 'ecommerce-saas-manager' ),
						$definition['label']
					)
				);
			}
			$limits[ $key ] = (int) $value;
		}

		// Features: only catalog keys.
		$features     = array();
		$valid_keys   = PlanCatalog::feature_keys();
		$raw_features = isset( $input['features'] ) && is_array( $input['features'] ) ? $input['features'] : array();
		foreach ( $raw_features as $feature_key ) {
			$feature_key = sanitize_key( $feature_key );
			if ( in_array( $feature_key, $valid_keys, true ) ) {
				$features[] = $feature_key;
			}
		}

		// Themes / plugins: slug lists (catalogs arrive in Phase 5).
		$themes  = $this->sanitize_slug_list( isset( $input['themes'] ) ? $input['themes'] : array() );
		$plugins = $this->sanitize_slug_list( isset( $input['plugins'] ) ? $input['plugins'] : array() );

		return array(
			'plan'     => $plan,
			'prices'   => $prices,
			'limits'   => $limits,
			'features' => array_values( array_unique( $features ) ),
			'themes'   => $themes,
			'plugins'  => $plugins,
			'templates' => isset( $aggregate['templates'] ) ? array_values( $aggregate['templates'] ) : array(),
			'blocks'   => isset( $aggregate['blocks'] ) ? array_values( $aggregate['blocks'] ) : array(),
		);
	}

	/**
	 * Sanitize a theme/plugin slug list (array or comma/newline text).
	 *
	 * @param mixed $raw Raw slugs.
	 * @return string[]
	 */
	private function sanitize_slug_list( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\s,]+/', $raw );
		}

		$slugs = array();
		foreach ( (array) $raw as $slug ) {
			$slug = sanitize_text_field( $slug );
			if ( '' !== $slug ) {
				$slugs[ $slug ] = $slug;
			}
		}
		return array_values( $slugs );
	}

	/**
	 * Audit-log a plan event when a logger is available.
	 *
	 * @param string $event_type Event type.
	 * @param int    $plan_id    Plan ID.
	 */
	private function log( $event_type, $plan_id ) {
		if ( $this->logger ) {
			$this->logger->info(
				$event_type,
				sprintf(
					/* translators: %d: plan ID. */
					__( 'Plan %d changed.', 'ecommerce-saas-manager' ),
					$plan_id
				),
				array(
					'plan_id' => $plan_id,
					'user_id' => get_current_user_id(),
				)
			);
		}
	}
}
