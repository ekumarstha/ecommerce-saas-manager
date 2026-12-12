<?php
/**
 * Migration 001 — initial core network tables (spec section 49).
 *
 * Creates the network tables with $wpdb->base_prefix. All tables use
 * dbDelta()-compatible SQL: one statement per table, PRIMARY KEY with
 * two spaces, named KEY indexes, no IF NOT EXISTS.
 *
 * @package EcommerceSaasManager\Database
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'version'     => '1.0.0',
	'description' => 'Create core network tables: plans, plan versions, stores, subscriptions, payments, settings, audit logs, system logs.',
	'up'          => function ( $wpdb ) {
		$charset_collate = $wpdb->get_charset_collate();
		$base            = $wpdb->base_prefix;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$base}saas_plans (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			description text NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			is_featured tinyint(1) NOT NULL DEFAULT 0,
			is_recommended tinyint(1) NOT NULL DEFAULT 0,
			display_order int(11) NOT NULL DEFAULT 0,
			is_public tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY status (status)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_versions (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			version varchar(20) NOT NULL,
			pricing_json longtext NULL,
			features_json longtext NULL,
			limits_json longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY plan_id (plan_id),
			KEY version (version)
		) $charset_collate;
		CREATE TABLE {$base}saas_stores (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			blog_id bigint(20) unsigned NOT NULL,
			owner_id bigint(20) unsigned NOT NULL,
			name varchar(191) NOT NULL,
			subdomain varchar(191) NULL,
			custom_domain varchar(191) NULL,
			plan_id bigint(20) unsigned NULL,
			subscription_id bigint(20) unsigned NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			expires_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY blog_id (blog_id),
			KEY owner_id (owner_id),
			KEY plan_id (plan_id),
			KEY status (status),
			KEY subdomain (subdomain),
			KEY custom_domain (custom_domain)
		) $charset_collate;
		CREATE TABLE {$base}saas_subscriptions (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			owner_id bigint(20) unsigned NOT NULL,
			plan_id bigint(20) unsigned NOT NULL,
			plan_version_id bigint(20) unsigned NULL,
			store_id bigint(20) unsigned NULL,
			billing_cycle varchar(20) NOT NULL DEFAULT 'monthly',
			amount decimal(10,2) NOT NULL DEFAULT 0.00,
			currency varchar(10) NOT NULL DEFAULT 'USD',
			provider varchar(50) NULL,
			provider_subscription_id varchar(191) NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			trial_ends_at datetime NULL,
			current_period_start datetime NULL,
			current_period_end datetime NULL,
			next_renewal_at datetime NULL,
			cancelled_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			KEY owner_id (owner_id),
			KEY plan_id (plan_id),
			KEY store_id (store_id),
			KEY status (status),
			KEY provider_subscription_id (provider_subscription_id),
			KEY next_renewal_at (next_renewal_at)
		) $charset_collate;
		CREATE TABLE {$base}saas_payments (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			owner_id bigint(20) unsigned NOT NULL,
			subscription_id bigint(20) unsigned NULL,
			invoice_id bigint(20) unsigned NULL,
			provider varchar(50) NULL,
			provider_reference varchar(191) NULL,
			amount decimal(10,2) NOT NULL DEFAULT 0.00,
			currency varchar(10) NOT NULL DEFAULT 'USD',
			status varchar(20) NOT NULL DEFAULT 'pending',
			paid_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY owner_id (owner_id),
			KEY subscription_id (subscription_id),
			KEY provider (provider),
			KEY status (status),
			KEY created_at (created_at)
		) $charset_collate;
		CREATE TABLE {$base}saas_settings (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			setting_key varchar(191) NOT NULL,
			setting_value longtext NULL,
			autoload varchar(20) NOT NULL DEFAULT 'yes',
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY setting_key (setting_key)
		) $charset_collate;
		CREATE TABLE {$base}saas_audit_logs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_type varchar(100) NOT NULL,
			severity varchar(20) NOT NULL DEFAULT 'info',
			message text NOT NULL,
			context_json longtext NULL,
			ip_address varchar(45) NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY blog_id (blog_id),
			KEY event_type (event_type),
			KEY created_at (created_at)
		) $charset_collate;
		CREATE TABLE {$base}saas_system_logs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_type varchar(100) NOT NULL,
			severity varchar(20) NOT NULL DEFAULT 'info',
			message text NOT NULL,
			context_json longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY blog_id (blog_id),
			KEY event_type (event_type),
			KEY severity (severity),
			KEY created_at (created_at)
		) $charset_collate;";

		dbDelta( $sql );
	},
);
