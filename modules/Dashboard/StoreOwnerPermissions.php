<?php
/**
 * Store owner permissions repair (v1.20.56).
 *
 * User report (2026-12-13): Google Merchant works when the super
 * admin opens it, but not when the store owner (Google login,
 * ekumarinusa) opens their own store admin — "not allowed".
 * Super admins bypass every capability check, so a store whose
 * administrator/shop_manager roles (or the owner user) are missing
 * WooCommerce capabilities such as manage_woocommerce looks fine
 * to the super admin and broken to the owner. Google for
 * WooCommerce gates its setup/REST endpoints on
 * manage_woocommerce, so the owner could never connect Merchant.
 *
 * Root fix, self-healing on every store:
 *   - administrator + shop_manager roles get the full WooCommerce
 *     capability set (manage_woocommerce, reports, orders,
 *     products, coupons, terms, ...).
 *   - the store owner (saas_stores.owner_id) is a member of the
 *     store with the administrator role and the same capabilities
 *     granted directly on the user, so even a stripped role can
 *     never lock the owner out of their own store again.
 *   - runs on init (covers wp-admin AND the REST requests the
 *     Google setup screen makes) for the current store, and a
 *     one-time sweep repairs every existing store when a super
 *     admin visits. Provisioning grants the same caps up front.
 * Main site is never touched. Idempotent: a per-store version
 * option makes repeat loads a single option read.
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ensures store owners hold WooCommerce capabilities on their store.
 */
class StoreOwnerPermissions {

	const OPTION        = 'esm_owner_caps_version';
	const SWEEP_OPTION  = 'esm_owner_caps_sweep_version';
	const REPAIR_VERSION = '1.20.56';

	/**
	 * WooCommerce capabilities a store owner/admin must hold.
	 * Pure list (unit-tested); mirrors the caps WooCommerce itself
	 * grants administrator/shop_manager, plus manage_options so
	 * settings screens (Google setup included) always open.
	 *
	 * @return string[]
	 */
	public static function owner_capabilities() {
		return array(
			'manage_woocommerce',
			'view_woocommerce_reports',
			'manage_options',
			// Orders.
			'edit_shop_orders',
			'edit_others_shop_orders',
			'publish_shop_orders',
			'read_private_shop_orders',
			'delete_shop_orders',
			'delete_private_shop_orders',
			'delete_published_shop_orders',
			'delete_others_shop_orders',
			'edit_private_shop_orders',
			'edit_published_shop_orders',
			// Products.
			'edit_products',
			'edit_others_products',
			'publish_products',
			'read_private_products',
			'delete_products',
			'delete_private_products',
			'delete_published_products',
			'delete_others_products',
			'edit_private_products',
			'edit_published_products',
			// Coupons.
			'edit_shop_coupons',
			'edit_others_shop_coupons',
			'publish_shop_coupons',
			'read_private_shop_coupons',
			'delete_shop_coupons',
			'delete_private_shop_coupons',
			'delete_published_shop_coupons',
			'delete_others_shop_coupons',
			'edit_private_shop_coupons',
			'edit_published_shop_coupons',
			// Product terms (categories/tags/attributes).
			'assign_product_terms',
			'edit_product_terms',
			'delete_product_terms',
			'manage_product_terms',
		);
	}

	/**
	 * Hook into WordPress. init (not admin_init) so the repair also
	 * lands before REST permission callbacks — the Google setup
	 * screen talks to REST endpoints gated on manage_woocommerce.
	 */
	public function register() {
		add_action( 'init', array( $this, 'maybe_repair' ), 1 );
	}

	/**
	 * Repair the current store (owner visit) and, once per version,
	 * every store (super admin visit). Never fatal.
	 */
	public function maybe_repair() {
		try {
			if ( ! is_multisite() || ! is_user_logged_in() ) {
				return;
			}
			$blog_id = get_current_blog_id();
			if ( $blog_id > 1 ) {
				$this->repair_store( $blog_id, $this->store_owner_id( $blog_id ) );
			}
			if ( is_super_admin() && self::REPAIR_VERSION !== (string) get_site_option( self::SWEEP_OPTION, '' ) ) {
				$this->sweep_all_stores();
			}
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- repair must never break a page load.
		}
	}

	/**
	 * One-time sweep: repair every SaaS store on the network.
	 */
	private function sweep_all_stores() {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- network repair sweep.
			"SELECT blog_id, owner_id FROM {$wpdb->base_prefix}saas_stores WHERE blog_id > 1"
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$blog_id = (int) $row->blog_id;
				if ( $blog_id <= 1 || ! get_site( $blog_id ) ) {
					continue;
				}
				$switched = false;
				try {
					if ( get_current_blog_id() !== $blog_id ) {
						switch_to_blog( $blog_id );
						$switched = true;
					}
					$this->repair_store( $blog_id, (int) $row->owner_id );
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- one bad store must not stop the sweep.
				}
				if ( $switched ) {
					restore_current_blog();
				}
			}
		}
		update_site_option( self::SWEEP_OPTION, self::REPAIR_VERSION );
	}

	/**
	 * Owner user ID recorded for a store (0 when unknown).
	 *
	 * @param int $blog_id Store blog ID.
	 * @return int
	 */
	private function store_owner_id( $blog_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- owner lookup.
			$wpdb->prepare(
				"SELECT owner_id FROM {$wpdb->base_prefix}saas_stores WHERE blog_id = %d",
				(int) $blog_id
			)
		);
	}

	/**
	 * Repair one store. Must run in that store's blog context
	 * (current blog or switch_to_blog). Idempotent per version.
	 *
	 * @param int $blog_id  Store blog ID.
	 * @param int $owner_id Store owner user ID (0 = roles only).
	 */
	public function repair_store( $blog_id, $owner_id ) {
		$blog_id  = (int) $blog_id;
		$owner_id = (int) $owner_id;
		if ( $blog_id <= 1 || get_current_blog_id() !== $blog_id ) {
			return;
		}
		$done = (string) get_option( self::OPTION, '' );
		if ( self::REPAIR_VERSION === $done && $this->owner_already_ok( $owner_id ) ) {
			return;
		}

		$caps = self::owner_capabilities();

		// Roles: administrator + shop_manager hold every Woo cap.
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role && 'shop_manager' === $role_name ) {
				$role = add_role( 'shop_manager', __( 'Shop Manager', 'ecommerce-saas-manager' ), array( 'read' => true, 'level_9' => true ) );
			}
			if ( $role ) {
				foreach ( $caps as $cap ) {
					if ( empty( $role->capabilities[ $cap ] ) ) {
						$role->add_cap( $cap );
					}
				}
			}
		}

		// Owner user: member + administrator + caps directly on the
		// user, so a stripped role can never lock them out again.
		if ( $owner_id > 0 && get_userdata( $owner_id ) && ! is_super_admin( $owner_id ) ) {
			if ( ! is_user_member_of_blog( $owner_id, $blog_id ) ) {
				add_user_to_blog( $blog_id, $owner_id, 'administrator' );
			}
			$user = new \WP_User( $owner_id );
			if ( ! in_array( 'administrator', (array) $user->roles, true ) ) {
				$user->add_role( 'administrator' );
			}
			foreach ( $caps as $cap ) {
				if ( empty( $user->caps[ $cap ] ) ) {
					$user->add_cap( $cap );
				}
			}
			if ( empty( $user->caps[ Capabilities::MANAGE_OWN_STORES ] ) ) {
				$user->add_cap( Capabilities::MANAGE_OWN_STORES );
			}
			// Refresh the live current-user object so this very
			// request (menu build / REST permission check) already
			// sees the repaired caps without a re-login.
			if ( get_current_user_id() === $owner_id ) {
				wp_set_current_user( $owner_id );
			}
		}

		update_option( self::OPTION, self::REPAIR_VERSION );
	}

	/**
	 * Fast path check: owner already member + administrator +
	 * manage_woocommerce on this store.
	 *
	 * @param int $owner_id Store owner user ID.
	 * @return bool
	 */
	private function owner_already_ok( $owner_id ) {
		if ( $owner_id <= 0 || is_super_admin( $owner_id ) ) {
			return true;
		}
		if ( ! is_user_member_of_blog( $owner_id, get_current_blog_id() ) ) {
			return false;
		}
		$user = new \WP_User( $owner_id );
		return in_array( 'administrator', (array) $user->roles, true )
			&& ! empty( $user->allcaps['manage_woocommerce'] );
	}
}
