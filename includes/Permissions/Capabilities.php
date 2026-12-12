<?php
/**
 * Custom capability checks and role helpers.
 *
 * All feature restrictions are validated server-side through these
 * helpers — never by hiding menu items alone (spec section 14).
 *
 * Phase 1 defines the capability names and the checks. Assigning the
 * platform capabilities to roles (Platform Admin, Support Staff) is
 * part of a later phase; until then only Super Admins hold
 * manage_network, and store ownership is the business-owner check.
 *
 * @package EcommerceSaasManager\Permissions
 */

namespace EcommerceSaasManager\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capabilities service.
 */
class Capabilities {

	/** Capability: full platform administration. */
	const MANAGE_PLATFORM = 'manage_saas_platform';

	/** Capability: manage business owners. */
	const MANAGE_OWNERS = 'manage_saas_owners';

	/** Capability: manage plans and subscriptions. */
	const MANAGE_BILLING = 'manage_saas_billing';

	/** Capability: manage own store(s). */
	const MANAGE_OWN_STORES = 'manage_saas_own_stores';

	/**
	 * Whether the user is a network Super Admin.
	 *
	 * @param int $user_id User ID (0 = current user).
	 * @return bool
	 */
	public function is_super_admin( $user_id = 0 ) {
		return (bool) is_super_admin( $user_id );
	}

	/**
	 * Whether the user is a Platform Admin (holds the platform capability).
	 *
	 * @param int $user_id User ID (0 = current user).
	 * @return bool
	 */
	public function is_platform_admin( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}
		return (bool) user_can( $user_id, self::MANAGE_PLATFORM );
	}

	/**
	 * Whether the user owns at least one store.
	 *
	 * @param int $user_id User ID (0 = current user).
	 * @return bool
	 */
	public function is_business_owner( $user_id = 0 ) {
		global $wpdb;

		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->base_prefix}saas_stores WHERE owner_id = %d",
				$user_id
			)
		);

		return $count > 0;
	}

	/**
	 * Whether the user owns a specific store.
	 *
	 * @param int $blog_id Site (store) ID.
	 * @param int $user_id User ID (0 = current user).
	 * @return bool
	 */
	public function owns_store( $blog_id, $user_id = 0 ) {
		global $wpdb;

		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$blog_id = absint( $blog_id );
		if ( $user_id <= 0 || $blog_id <= 0 ) {
			return false;
		}

		$owner = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT owner_id FROM {$wpdb->base_prefix}saas_stores WHERE blog_id = %d",
				$blog_id
			)
		);

		return $owner === $user_id;
	}

	/**
	 * Whether the user may manage a specific store.
	 *
	 * Super Admins and Platform Admins may manage every store; business
	 * owners may manage only stores they own.
	 *
	 * @param int $blog_id Site (store) ID.
	 * @param int $user_id User ID (0 = current user).
	 * @return bool
	 */
	public function can_manage_store( $blog_id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		if ( $this->is_super_admin( $user_id ) || $this->is_platform_admin( $user_id ) ) {
			return true;
		}

		return $this->owns_store( $blog_id, $user_id );
	}

	/**
	 * Whether the user may manage the platform (network admin area).
	 *
	 * @param int $user_id User ID (0 = current user).
	 * @return bool
	 */
	public function can_manage_platform( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		return $this->is_super_admin( $user_id ) || $this->is_platform_admin( $user_id );
	}

	/**
	 * Require a capability, stopping with a 403 page otherwise.
	 *
	 * Use at the top of admin pages, AJAX handlers and REST callbacks.
	 *
	 * @param string $capability Capability to require.
	 * @param int    $user_id    User ID (0 = current user).
	 */
	public function require_capability( $capability, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();

		$allowed = $user_id > 0 && ( $this->is_super_admin( $user_id ) || user_can( $user_id, $capability ) );

		if ( ! $allowed ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to access this page.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Require manage access to a store, stopping with a 403 page otherwise.
	 *
	 * @param int $blog_id Site (store) ID.
	 * @param int $user_id User ID (0 = current user).
	 */
	public function require_store_access( $blog_id, $user_id = 0 ) {
		if ( ! $this->can_manage_store( $blog_id, $user_id ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage this website.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * All platform capability names (for role setup in a later phase).
	 *
	 * @return string[]
	 */
	public static function get_all_capabilities() {
		return array(
			self::MANAGE_PLATFORM,
			self::MANAGE_OWNERS,
			self::MANAGE_BILLING,
			self::MANAGE_OWN_STORES,
		);
	}
}
