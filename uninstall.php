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
	'saas_subscription_items',
	'saas_subscription_history',
	'saas_payments',
	'saas_invoices',
	'saas_invoice_items',
	'saas_refunds',
	'saas_coupons',
	'saas_coupon_usage',
	'saas_payment_gateways',
	'saas_webhook_events',
	'saas_website_types',
	'saas_business_categories',
	'saas_business_subcategories',
	'saas_onboarding_questions',
	'saas_onboarding_rules',
	'saas_onboarding_sessions',
	'saas_onboarding_answers',
	'saas_templates',
	'saas_plan_templates',
	'saas_plan_blocks',
	'saas_provisioning_jobs',
	'saas_provisioning_steps',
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
	'ecommerce_saas_manager_website_types_seeded',
	'ecommerce_saas_manager_onboarding_seeded',
	'ecommerce_saas_manager_onboarding_settings',
	'ecommerce_saas_manager_onboarding_groups',
	'ecommerce_saas_manager_onboarding_default_answers',
	'ecommerce_saas_manager_encryption_key',
	'ecommerce_saas_manager_delete_data_on_uninstall',
);

foreach ( $options as $option ) {
	delete_site_option( $option );
}

// Stripe product mappings (esm_stripe_product_{plan}_{mode}) and the
// daily billing cron.
$esm_product_options = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( 'esm_stripe_product_' ) . '%'
	)
);
if ( is_array( $esm_product_options ) ) {
	foreach ( $esm_product_options as $esm_option ) {
		delete_site_option( $esm_option );
	}
}
delete_site_option( 'ecommerce_saas_manager_dummy_password_hash' );
wp_clear_scheduled_hook( 'ecommerce_saas_manager_daily_billing' );
wp_clear_scheduled_hook( 'ecommerce_saas_manager_provision_store' );

// Per-site customer tables + options (v1.4.0). Only reached after the
// explicit opt-in above; without it nothing is removed.
$esm_customer_tables = array(
	'saas_customers',
	'saas_customer_meta',
	'saas_customer_addresses',
	'saas_customer_sessions',
	'saas_customer_tokens',
	'saas_customer_social_accounts',
	'saas_customer_order_map',
);
$esm_site_ids = function_exists( 'get_sites' )
	? get_sites( array( 'number' => 0, 'fields' => 'ids' ) )
	: array( get_current_blog_id() );
foreach ( (array) $esm_site_ids as $esm_blog_id ) {
	$esm_prefix = $wpdb->get_blog_prefix( (int) $esm_blog_id );
	foreach ( $esm_customer_tables as $esm_table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$esm_prefix}{$esm_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	delete_blog_option( (int) $esm_blog_id, 'ecommerce_saas_manager_customer_schema_version' );
	delete_blog_option( (int) $esm_blog_id, 'ecommerce_saas_manager_customer_settings' );
}
