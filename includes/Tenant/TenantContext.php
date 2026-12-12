<?php
/**
 * Central tenant context.
 *
 * Every store is one Multisite site (blog). All tenant-aware code must
 * resolve the current store through this class — never assume the
 * current blog is a store, and never query another store's tables
 * without switching context first.
 *
 * @package EcommerceSaasManager\Tenant
 */

namespace EcommerceSaasManager\Tenant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tenant context service.
 */
class TenantContext {

	/**
	 * Get the current site (blog) ID. 0 when not on Multisite.
	 *
	 * @return int
	 */
	public function get_current_blog_id() {
		if ( ! is_multisite() ) {
			return 0;
		}
		return (int) get_current_blog_id();
	}

	/**
	 * Whether the current site is the network main site.
	 *
	 * @return bool
	 */
	public function is_main_site() {
		if ( ! is_multisite() ) {
			return true;
		}
		return (bool) is_main_site();
	}

	/**
	 * Get the store record for a blog ID.
	 *
	 * @param int $blog_id Site ID.
	 * @return object|null Store row from saas_stores, or null.
	 */
	public function get_store_by_blog_id( $blog_id ) {
		global $wpdb;

		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->base_prefix}saas_stores WHERE blog_id = %d",
				$blog_id
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Get the store record for the current site.
	 *
	 * @return object|null Store row, or null on the main site / unknown site.
	 */
	public function get_current_store() {
		return $this->get_store_by_blog_id( $this->get_current_blog_id() );
	}

	/**
	 * Get the store record for a subdomain or custom domain.
	 *
	 * @param string $domain Domain to look up (no scheme, no path).
	 * @return object|null Store row, or null.
	 */
	public function get_store_by_domain( $domain ) {
		global $wpdb;

		$domain = strtolower( trim( sanitize_text_field( $domain ) ) );
		$domain = preg_replace( '#^https?://#', '', $domain );
		$domain = trim( $domain, '/' );

		if ( '' === $domain ) {
			return null;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->base_prefix}saas_stores WHERE subdomain = %s OR custom_domain = %s LIMIT 1",
				$domain,
				$domain
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Switch the WordPress context to a store's site.
	 *
	 * Pair every call with restore(). Prefer switch_to_blog() /
	 * restore_current_blog() semantics: nested switches are supported.
	 *
	 * @param int $blog_id Site ID to switch to.
	 * @return bool True on success.
	 */
	public function switch_to_store( $blog_id ) {
		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 || ! is_multisite() ) {
			return false;
		}

		switch_to_blog( $blog_id );
		return true;
	}

	/**
	 * Restore the previous site context after switch_to_store().
	 */
	public function restore() {
		if ( is_multisite() ) {
			restore_current_blog();
		}
	}

	/**
	 * Get the public URL of a store.
	 *
	 * @param object $store Store row from saas_stores.
	 * @return string Site URL (falls back to the network home URL).
	 */
	public function get_store_url( $store ) {
		if ( ! $store || empty( $store->blog_id ) ) {
			return home_url( '/' );
		}

		$url = get_blog_option( (int) $store->blog_id, 'siteurl' );
		return $url ? $url : home_url( '/' );
	}
}
