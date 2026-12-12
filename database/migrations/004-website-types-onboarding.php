<?php
/**
 * Migration 004 — website types, business categories and the dynamic
 * onboarding question engine (Smart Builder spec sections 03-08, 49, 56).
 *
 * @package EcommerceSaasManager\Database
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'version'     => '1.3.0',
	'description' => 'Website types/categories/subcategories, onboarding questions/rules/sessions/answers, template registry, plan templates/blocks.',
	'up'          => function ( $wpdb ) {
		$charset_collate = $wpdb->get_charset_collate();
		$base            = $wpdb->base_prefix;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$base}saas_website_types (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			description text NULL,
			icon varchar(100) NULL,
			preview_image varchar(255) NULL,
			product_types_json longtext NULL,
			shipping_methods_json longtext NULL,
			default_homepage_pattern varchar(191) NULL,
			default_template_category varchar(191) NULL,
			default_sample_dataset varchar(191) NULL,
			required_plugins_json longtext NULL,
			required_blocks_json longtext NULL,
			allowed_plan_ids_json longtext NULL,
			display_order int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY status (status),
			KEY display_order (display_order)
		) $charset_collate;
		CREATE TABLE {$base}saas_business_categories (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			website_type_id bigint(20) unsigned NOT NULL,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			description text NULL,
			icon varchar(100) NULL,
			settings_json longtext NULL,
			display_order int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY type_slug (website_type_id,slug),
			KEY website_type_id (website_type_id),
			KEY status (status),
			KEY display_order (display_order)
		) $charset_collate;
		CREATE TABLE {$base}saas_business_subcategories (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			business_category_id bigint(20) unsigned NOT NULL,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			description text NULL,
			icon varchar(100) NULL,
			settings_json longtext NULL,
			display_order int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY category_slug (business_category_id,slug),
			KEY business_category_id (business_category_id),
			KEY status (status),
			KEY display_order (display_order)
		) $charset_collate;
		CREATE TABLE {$base}saas_onboarding_questions (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			group_key varchar(100) NOT NULL DEFAULT 'business_information',
			title varchar(255) NOT NULL,
			description text NULL,
			field_name varchar(191) NOT NULL,
			field_type varchar(50) NOT NULL DEFAULT 'text',
			placeholder varchar(255) NULL,
			help_text text NULL,
			default_value longtext NULL,
			is_required tinyint(1) NOT NULL DEFAULT 0,
			options_json longtext NULL,
			min_value decimal(18,4) NULL,
			max_value decimal(18,4) NULL,
			validation_json longtext NULL,
			website_type_id bigint(20) unsigned NULL,
			business_category_id bigint(20) unsigned NULL,
			business_subcategory_id bigint(20) unsigned NULL,
			conditional_rules_json longtext NULL,
			woocommerce_mapping varchar(191) NULL,
			wordpress_mapping varchar(191) NULL,
			custom_mapping varchar(191) NULL,
			scope_key varchar(255) NOT NULL,
			display_order int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY scope_key (scope_key),
			KEY field_name (field_name),
			KEY group_key (group_key),
			KEY website_type_id (website_type_id),
			KEY business_category_id (business_category_id),
			KEY business_subcategory_id (business_subcategory_id),
			KEY status (status),
			KEY display_order (display_order)
		) $charset_collate;
		CREATE TABLE {$base}saas_onboarding_rules (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			question_id bigint(20) unsigned NOT NULL,
			rule_type varchar(20) NOT NULL DEFAULT 'show',
			source_field varchar(191) NOT NULL,
			operator varchar(50) NOT NULL DEFAULT 'equals',
			comparison_value text NULL,
			logic varchar(10) NOT NULL DEFAULT 'and',
			display_order int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			KEY question_id (question_id),
			KEY source_field (source_field),
			KEY status (status)
		) $charset_collate;
		CREATE TABLE {$base}saas_onboarding_sessions (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_uuid varchar(64) NOT NULL,
			owner_id bigint(20) unsigned NOT NULL,
			website_type_id bigint(20) unsigned NULL,
			business_category_id bigint(20) unsigned NULL,
			business_subcategory_id bigint(20) unsigned NULL,
			plan_id bigint(20) unsigned NULL,
			template_slug varchar(191) NULL,
			current_step varchar(100) NOT NULL DEFAULT 'website_type',
			status varchar(20) NOT NULL DEFAULT 'in_progress',
			progress_percent int(11) NOT NULL DEFAULT 0,
			metadata_json longtext NULL,
			started_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			last_saved_at datetime NULL,
			completed_at datetime NULL,
			expires_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY session_uuid (session_uuid),
			KEY owner_id (owner_id),
			KEY website_type_id (website_type_id),
			KEY business_category_id (business_category_id),
			KEY plan_id (plan_id),
			KEY status (status),
			KEY last_saved_at (last_saved_at)
		) $charset_collate;
		CREATE TABLE {$base}saas_onboarding_answers (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id bigint(20) unsigned NOT NULL,
			question_id bigint(20) unsigned NULL,
			field_name varchar(191) NOT NULL,
			answer_value longtext NULL,
			answer_json longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY session_field (session_id,field_name),
			KEY session_id (session_id),
			KEY question_id (question_id),
			KEY field_name (field_name)
		) $charset_collate;
		CREATE TABLE {$base}saas_templates (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			description text NULL,
			website_type_slug varchar(191) NULL,
			categories_json longtext NULL,
			theme_slug varchar(191) NOT NULL DEFAULT 'saas-storefront',
			version varchar(50) NOT NULL DEFAULT '1.0.0',
			is_premium tinyint(1) NOT NULL DEFAULT 0,
			screenshot_url varchar(255) NULL,
			preview_url varchar(255) NULL,
			manifest_json longtext NULL,
			display_order int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY website_type_slug (website_type_slug),
			KEY is_premium (is_premium),
			KEY status (status),
			KEY display_order (display_order)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_templates (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			template_slug varchar(191) NOT NULL,
			is_allowed tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY plan_template (plan_id,template_slug),
			KEY plan_id (plan_id),
			KEY template_slug (template_slug)
		) $charset_collate;
		CREATE TABLE {$base}saas_plan_blocks (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			block_name varchar(191) NOT NULL,
			is_allowed tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY plan_block (plan_id,block_name),
			KEY plan_id (plan_id),
			KEY block_name (block_name)
		) $charset_collate;";

		dbDelta( $sql );
	},
);
