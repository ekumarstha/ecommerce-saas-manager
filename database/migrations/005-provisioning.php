<?php
/**
 * Migration 005 — website provisioning jobs and steps (builder spec
 * sections 42, 44, 49, 56).
 *
 * Extends saas_stores so a store record can exist before its multisite
 * blog is created (blog_id becomes nullable), and records website type,
 * category, template, onboarding session, lifecycle timestamps and an
 * idempotency key. dbDelta() adds missing columns when the full
 * CREATE TABLE statement is restated.
 *
 * @package EcommerceSaasManager\Database
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'version'     => '1.5.0',
	'description' => 'Provisioning jobs/steps; extend stores with type/category/template/session/lifecycle/idempotency fields.',
	'up'          => function ( $wpdb ) {
		$charset_collate = $wpdb->get_charset_collate();
		$base            = $wpdb->base_prefix;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$base}saas_stores (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			blog_id bigint(20) unsigned NULL,
			owner_id bigint(20) unsigned NOT NULL,
			name varchar(191) NOT NULL,
			subdomain varchar(191) NULL,
			custom_domain varchar(191) NULL,
			plan_id bigint(20) unsigned NULL,
			subscription_id bigint(20) unsigned NULL,
			website_type_id bigint(20) unsigned NULL,
			business_category_id bigint(20) unsigned NULL,
			business_subcategory_id bigint(20) unsigned NULL,
			template_slug varchar(191) NULL,
			onboarding_session_id bigint(20) unsigned NULL,
			provisioning_key varchar(191) NULL,
			status varchar(30) NOT NULL DEFAULT 'provisioning',
			metadata_json longtext NULL,
			storage_used_mb bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			expires_at datetime NULL,
			published_at datetime NULL,
			suspended_at datetime NULL,
			archived_at datetime NULL,
			last_activity_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY blog_id (blog_id),
			UNIQUE KEY subdomain (subdomain),
			UNIQUE KEY provisioning_key (provisioning_key),
			KEY owner_id (owner_id),
			KEY plan_id (plan_id),
			KEY subscription_id (subscription_id),
			KEY website_type_id (website_type_id),
			KEY business_category_id (business_category_id),
			KEY template_slug (template_slug),
			KEY onboarding_session_id (onboarding_session_id),
			KEY status (status),
			KEY custom_domain (custom_domain),
			KEY created_at (created_at)
		) $charset_collate;
		CREATE TABLE {$base}saas_provisioning_jobs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			store_id bigint(20) unsigned NOT NULL,
			owner_id bigint(20) unsigned NOT NULL,
			onboarding_session_id bigint(20) unsigned NULL,
			status varchar(30) NOT NULL DEFAULT 'queued',
			current_step varchar(100) NULL,
			progress_percent int(11) NOT NULL DEFAULT 0,
			total_steps int(11) NOT NULL DEFAULT 0,
			completed_steps int(11) NOT NULL DEFAULT 0,
			attempts int(11) NOT NULL DEFAULT 0,
			lock_token varchar(191) NULL,
			locked_at datetime NULL,
			heartbeat_at datetime NULL,
			payload_json longtext NULL,
			result_json longtext NULL,
			error_code varchar(100) NULL,
			error_message text NULL,
			queued_at datetime NULL,
			started_at datetime NULL,
			completed_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			KEY store_id (store_id),
			KEY owner_id (owner_id),
			KEY onboarding_session_id (onboarding_session_id),
			KEY status (status),
			KEY current_step (current_step),
			KEY locked_at (locked_at),
			KEY created_at (created_at)
		) $charset_collate;
		CREATE TABLE {$base}saas_provisioning_steps (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL,
			step_key varchar(100) NOT NULL,
			label varchar(191) NOT NULL,
			status varchar(30) NOT NULL DEFAULT 'pending',
			sort_order int(11) NOT NULL DEFAULT 0,
			attempts int(11) NOT NULL DEFAULT 0,
			message text NULL,
			context_json longtext NULL,
			started_at datetime NULL,
			completed_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY job_step (job_id,step_key),
			KEY job_id (job_id),
			KEY step_key (step_key),
			KEY status (status),
			KEY sort_order (sort_order)
		) $charset_collate;";

		dbDelta( $sql );
	},
);
