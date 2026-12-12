<?php
/**
 * Tenant login isolation (v1.17.7).
 *
 * User directive: "Other site user can not login fix" — the
 * WordPress multisite auth cookie is network-wide, so a user who
 * belongs to one store (owner, staff, or a WooCommerce customer
 * of that store) appeared signed in on EVERY store and could open
 * that store's My Account dashboard (Hello Lindy on styletest).
 *
 * Fix: on a storefront (non-main site, front end only), a
 * WordPress user with NO role on this site is treated as a guest
 * for the whole request:
 *   - account icon renders the logged-out state,
 *   - My Account shows the login/register forms,
 *   - account endpoints (orders, addresses, downloads, account
 *     details) redirect to the login form via WooCommerce's own
 *     guest handling — no orders/addresses access,
 *   - a notice on My Account explains the account belongs to
 *     another store.
 *
 * Exempt: super admins, users with any role on this site (store
 * owner/staff/Woo customer of THIS store), the main site,
 * wp-admin, AJAX, REST and cron (owner/platform flows untouched).
 * A per-store SaaS customer session is independent of the WP
 * user and keeps working: the foreign WP identity is dropped,
 * the customer identity for THIS store still shows.
 *
 * The network auth cookie itself is not touched — the user stays
 * signed in on their own store; only this storefront request
 * runs as guest. Signing in on My Account with credentials that
 * belong to this store still works (WooCommerce processes the
 * login after this guard, and the new user is a site member).
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tenant login guard.
 */
class TenantLoginGuard {

	/**
	 * Whether the current request was demoted to guest.
	 *
	 * @var bool
	 */
	private $demoted = false;

	/**
	 * Register hooks.
	 */
	public function register() {
		// Early enough that WooCommerce session, blocks and the
		// My Account shortcode all see the guest identity; late
		// enough that pluggable auth has resolved the cookie user.
		add_action( 'init', array( $this, 'maybe_demote_foreign_user' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_account_notice' ), 20 );
	}

	/**
	 * Whether a user belongs to the current site.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function user_belongs_to_current_site( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return false;
		}
		if ( ! is_multisite() || is_main_site() ) {
			return true;
		}
		if ( is_super_admin( $user_id ) ) {
			return true;
		}
		return is_user_member_of_blog( $user_id, get_current_blog_id() );
	}

	/**
	 * Demote a foreign WP user to guest on this storefront.
	 */
	public function maybe_demote_foreign_user() {
		try {
			if ( ! is_multisite() || is_main_site() || is_admin() ) {
				return;
			}
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				return;
			}
			if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
				return;
			}
			if ( ! is_user_logged_in() ) {
				return;
			}
			if ( self::user_belongs_to_current_site( get_current_user_id() ) ) {
				return;
			}
			// Foreign user: guest for this request only. The
			// network cookie stays valid on their own store.
			wp_set_current_user( 0 );
			$this->demoted = true;
		} catch ( \Throwable $e ) {
			// Never fatal a storefront over the guard.
			return;
		}
	}

	/**
	 * Explain on My Account why the login form is showing.
	 */
	public function maybe_account_notice() {
		if ( ! $this->demoted ) {
			return;
		}
		try {
			$is_account = function_exists( 'is_account_page' ) && is_account_page();
			if ( ! $is_account && function_exists( 'is_page' ) ) {
				$is_account = is_page( 'my-account' );
			}
			if ( ! $is_account ) {
				return;
			}
			if ( function_exists( 'wc_add_notice' ) && function_exists( 'wc_has_notice' ) ) {
				$message = __( 'You are signed in with an account from another store, so it cannot be used here. Please sign in with an account for this store, or create one below.', 'ecommerce-saas-manager' );
				if ( ! wc_has_notice( $message, 'notice' ) ) {
					wc_add_notice( $message, 'notice' );
				}
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}
}
