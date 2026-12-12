<?php
/**
 * Migration 002 — plan management tables (spec sections 11, 12, 49).
 *
 * Adds the plan pricing / feature / limit / theme / plugin tables that
 * Phase 1 did not create, and extends saas_plans and saas_plan_versions
 * with the columns spec section 11 needs (short description, icon,
 * color, badge; version snapshot + author). dbDelta() adds missing
 * columns to existing tables, so re-stating the full CREATE TABLE for
 * saas_plans / saas_plan_versions is the safe upgrade path.
 *
 * Seeding (feature catalog + the four default plans from spec
 * section 12) is done by the Plans module seeder, which runs after
 * migrations and is idempotent — see
 * EcommerceSaasManager\Modules\Plans\PlanService::seed_defaults().
 *
 * @package EcommerceSaasManager\Database
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'version'     => '1.1.0',
	'description' => 'Plan management: plan prices, features, plan features, plan limits, plan themes, plan plugins; extend plans and plan versions.',
	'up'          => function ( $wpdb ) {
		$charset_collate = $wpdb->get_charset_collate();
		$base            = $wpdb->base_prefix;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$base}saas_plans (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			short_description varchar(255) NULL,
			description text NULL,
			icon varchar(100) NULL,
			color varchar(20) NULL,
			badge varchar(100) NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			is_featured tinyint(1) NOT NULL DEFAULT 0,
			is_recommended tinyint(1) NOT NULL DEFAULT 0,
			display_order int(11) NOT NULL DEFAULT 0,
			is_public tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY status (status),
			KEY display_order (display_order)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_versions (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			version varchar(20) NOT NULL,
			pricing_json longtext NULL,
			features_json longtext NULL,
			limits_json longtext NULL,
			snapshot_json longtext NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY plan_version (plan_id,version),
			KEY plan_id (plan_id),
			KEY version (version)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_prices (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			billing_cycle varchar(20) NOT NULL DEFAULT 'monthly',
			price decimal(10,2) NOT NULL DEFAULT 0.00,
			promo_price decimal(10,2) NULL,
			setup_fee decimal(10,2) NOT NULL DEFAULT 0.00,
			discount_percent decimal(5,2) NULL,
			currency varchar(10) NOT NULL DEFAULT 'USD',
			tax_rate decimal(5,2) NOT NULL DEFAULT 0.00,
			tax_inclusive tinyint(1) NOT NULL DEFAULT 0,
			trial_enabled tinyint(1) NOT NULL DEFAULT 0,
			trial_days int(11) NOT NULL DEFAULT 0,
			trial_card_required tinyint(1) NOT NULL DEFAULT 0,
			auto_renew tinyint(1) NOT NULL DEFAULT 1,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			provider_price_id varchar(191) NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY plan_cycle_currency (plan_id,billing_cycle,currency),
			KEY plan_id (plan_id),
			KEY billing_cycle (billing_cycle),
			KEY is_active (is_active)
		) $charset_collate;
		CREATE TABLE {$base}saas_features (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			feature_key varchar(191) NOT NULL,
			name varchar(191) NOT NULL,
			description text NULL,
			category varchar(100) NOT NULL DEFAULT 'general',
			value_type varchar(20) NOT NULL DEFAULT 'boolean',
			display_order int(11) NOT NULL DEFAULT 0,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY feature_key (feature_key),
			KEY category (category),
			KEY is_active (is_active)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_features (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			feature_id bigint(20) unsigned NOT NULL,
			is_enabled tinyint(1) NOT NULL DEFAULT 0,
			feature_value varchar(191) NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY plan_feature (plan_id,feature_id),
			KEY plan_id (plan_id),
			KEY feature_id (feature_id)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_limits (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			limit_key varchar(100) NOT NULL,
			limit_value bigint(20) NULL,
			is_unlimited tinyint(1) NOT NULL DEFAULT 0,
			unit varchar(50) NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY plan_limit (plan_id,limit_key),
			KEY plan_id (plan_id),
			KEY limit_key (limit_key)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_themes (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			theme_slug varchar(191) NOT NULL,
			is_allowed tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY plan_theme (plan_id,theme_slug),
			KEY plan_id (plan_id),
			KEY theme_slug (theme_slug)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_plugins (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			plugin_slug varchar(191) NOT NULL,
			is_allowed tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY plan_plugin (plan_id,plugin_slug),
			KEY plan_id (plan_id),
			KEY plugin_slug (plugin_slug)
		) $charset_collate;";

		dbDelta( $sql );
	},
);
