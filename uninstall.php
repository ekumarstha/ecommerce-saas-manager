<?php
/**
 * Uninstall handler.
 *
 * Deactivation never deletes data (spec section 53). Uninstall only
 * removes business or customer data when the Super Admin has explicitly
 * opted in by setting the network option
 * `ecommerce_saas_manager_delete_data_on_uninstall` to `yes` first.
 * Without that confirmation, uninstall removes nothing at all.
 *
 * @package EcommerceSaasManager
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$remove_data = get_site_option( 'ecommerce_saas_manager_delete_data_on_uninstall', 'no' );

if ( 'yes' !== $remove_data ) {
	// No explicit confirmation: leave every table, option and record
	// exactly as it is.
	return;
}

global $wpdb;

$tables = array(
	'saas_plans',
	'saas_plan_versions',
	'saas_plan_prices',
	'saas_features',
	'saas_plan_features',
	'saas_plan_limits',
	'saas_plan_themes',
	'saas_plan_plugins',
	'saas_stores',
	'saas_subscriptions',
	'saas_payments',
	'saas_settings',
	'saas_audit_logs',
	'saas_system_logs',
);

foreach ( $tables as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->base_prefix}{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

$options = array(
	'ecommerce_saas_manager_db_version',
	'ecommerce_saas_manager_settings',
	'ecommerce_saas_manager_plans_seeded',
	'ecommerce_saas_manager_encryption_key',
	'ecommerce_saas_manager_delete_data_on_uninstall',
);

foreach ( $options as $option ) {
	delete_site_option( $option );
}
