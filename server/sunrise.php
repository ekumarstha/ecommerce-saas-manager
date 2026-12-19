<?php
/**
 * Shopeyai custom-domain sunrise mapping.
 *
 * Installed to wp-content/sunrise.php by
 * server/install-custom-domain-worker.sh (with
 * define('SUNRISE', true) in wp-config.php). Do not edit the
 * installed copy — edit this file in the Manager plugin and
 * re-run the installer.
 *
 * Marker: shopeyai-domain-mapping-sunrise v1
 *
 * How it works: when a request arrives on an active custom
 * domain (apex or www) that the VPS worker has connected
 * (CyberPanel alias + SSL verified, saas_stores.custom_domain
 * set by Manager), WordPress multisite is told that host is
 * the matching store blog. The store subdomain keeps working
 * unchanged; Manager swaps generated URLs to the custom host
 * for custom-host requests. Pending domains are never in the
 * custom_domain column, so they never map.
 *
 * @package Shopeyai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'pre_get_site_by_path',
	static function ( $site, $domain, $path ) {
		global $wpdb;
		if ( null !== $site || ! $wpdb ) {
			return $site;
		}
		$host = strtolower( trim( (string) $domain ) );
		$host = preg_replace( '#:\d+$#', '', $host );
		if ( '' === $host ) {
			return $site;
		}
		// Platform hosts/subdomains use native multisite lookup.
		$platform = defined( 'DOMAIN_CURRENT_SITE' ) ? strtolower( (string) DOMAIN_CURRENT_SITE ) : 'shopeyai.com';
		foreach ( array_unique( array( $platform, 'shopeyai.com', 'myecommercey.com' ) ) as $suffix ) {
			if ( $host === $suffix || substr( $host, -strlen( '.' . $suffix ) ) === '.' . $suffix ) {
				return $site;
			}
		}
		$apex = ( 0 === strpos( $host, 'www.' ) ) ? substr( $host, 4 ) : $host;
		if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+(?:[a-z]{2,}|xn--[a-z0-9-]+)$/', $apex ) ) {
			return $site;
		}
		$stores_table = $wpdb->base_prefix . 'saas_stores';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from fixed prefix.
		$blog_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT blog_id FROM {$stores_table} WHERE custom_domain = %s AND blog_id > 1 LIMIT 1", $apex ) );
		if ( $blog_id <= 1 ) {
			return $site;
		}
		$blog = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->blogs} WHERE blog_id = %d LIMIT 1", $blog_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
		if ( ! $blog || ! empty( $blog->deleted ) || ! empty( $blog->archived ) || ! empty( $blog->spam ) ) {
			return $site;
		}
		$mapped          = new WP_Site( $blog );
		$mapped->domain  = $host;
		$mapped->path    = '/';
		return $mapped;
	},
	10,
	3
);
