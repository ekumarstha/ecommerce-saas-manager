<?php
/**
 * Template demo site detection.
 *
 * A demo is identified by the per-site `saas_demo_template` marker
 * and/or the store record's `demo_template` metadata. Either marker
 * alone is enough, so demos seeded before one of them existed are
 * still recognised. Real (live user) stores have neither marker.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared demo-site checks for registration and form guards.
 */
class DemoSite {

	/**
	 * Metadata lookup cache, keyed by blog ID.
	 *
	 * @var array<int,string>
	 */
	private static $metadata_slug_cache = array();

	/**
	 * Demo template slug for a site, or '' for a real store/main site.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return string
	 */
	public static function slug_for_blog( $blog_id = 0 ) {
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return '';
		}
		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			$blog_id = get_current_blog_id();
		}
		$main_blog_id = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 1;
		if ( $blog_id <= 0 || $blog_id === $main_blog_id ) {
			return '';
		}

		// Marker option first (checked every call: provisioning may
		// set it during this same request).
		$marker = trim( (string) get_blog_option( $blog_id, 'saas_demo_template', '' ) );
		if ( '' !== $marker ) {
			return $marker;
		}

		if ( array_key_exists( $blog_id, self::$metadata_slug_cache ) ) {
			return self::$metadata_slug_cache[ $blog_id ];
		}
		$slug  = '';
		$store = ( new ProvisioningRepository() )->get_store_by_blog_id( $blog_id );
		if ( $store && ! empty( $store->metadata_json ) ) {
			$metadata = json_decode( (string) $store->metadata_json, true );
			if ( is_array( $metadata ) && ! empty( $metadata['demo_template'] ) ) {
				$slug = trim( (string) $metadata['demo_template'] );
			}
		}
		self::$metadata_slug_cache[ $blog_id ] = $slug;
		return $slug;
	}

	/**
	 * Whether a site is a template demo site.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return bool
	 */
	public static function is_demo_blog( $blog_id = 0 ) {
		return '' !== self::slug_for_blog( $blog_id );
	}

	/**
	 * Whether customer registration is allowed for a blog (pure).
	 *
	 * Live user stores: yes (with the captcha popup). Template demo
	 * sites: no. The main platform site is not a store, so its own
	 * owner sign-up flow is decided elsewhere.
	 *
	 * @param int  $blog_id      Site ID.
	 * @param int  $main_blog_id Main site ID.
	 * @param bool $is_demo      Whether the site is a template demo.
	 * @return bool
	 */
	public static function registration_allowed_for_blog( $blog_id, $main_blog_id, $is_demo ) {
		return (int) $blog_id > 0 && (int) $blog_id !== (int) $main_blog_id && ! $is_demo;
	}

	/**
	 * Whether a REST request is a newsletter/contact form submission
	 * (pure logic for tests).
	 *
	 * @param string $method HTTP method.
	 * @param string $route  REST route.
	 * @return bool
	 */
	public static function is_form_submission_request( $method, $route ) {
		if ( 'POST' !== strtoupper( (string) $method ) ) {
			return false;
		}
		$route = '/' . trim( (string) $route, '/' );
		return in_array( $route, array( '/saas/v1/newsletter/subscribe', '/saas/v1/contact/submit' ), true );
	}
}
