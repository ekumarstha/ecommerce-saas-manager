<?php
/**
 * Migration 006 — fix saas_stores.blog_id nullability.
 *
 * Migration 005 restated blog_id as NULL via dbDelta, but dbDelta does
 * not reliably alter an existing column's nullability: on installs
 * created by migration 001 the column stayed NOT NULL, so inserting a
 * provisioning store record (blog_id not known yet) failed with
 * "Column 'blog_id' cannot be null". This migration applies explicit
 * ALTER TABLE statements, guarded by INFORMATION_SCHEMA checks so it
 * is safe to run on any install state.
 *
 * @package EcommerceSaasManager\Database
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'version'     => '1.5.1',
	'description' => 'Explicit ALTER: saas_stores.blog_id nullable, status widened to varchar(30).',
	'up'          => function ( $wpdb ) {
		$table = $wpdb->base_prefix . 'saas_stores';

		$blog_id_nullable = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
				$table,
				'blog_id'
			)
		);
		if ( 'NO' === $blog_id_nullable ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from base prefix.
			$wpdb->query( "ALTER TABLE {$table} MODIFY blog_id bigint(20) unsigned NULL" );
		}

		$status_length = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
				$table,
				'status'
			)
		);
		if ( null !== $status_length && (int) $status_length < 30 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from base prefix.
			$wpdb->query( "ALTER TABLE {$table} MODIFY status varchar(30) NOT NULL DEFAULT 'provisioning'" );
		}
	},
);
