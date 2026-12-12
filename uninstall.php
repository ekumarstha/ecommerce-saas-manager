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
wp_clear_scheduled_hook( 'ecommerce_saas_manager_daily_billing' );
