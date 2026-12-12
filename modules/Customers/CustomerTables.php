<?php
/**
 * Per-site customer table installer.
 *
 * Architecture decision (v1.4.0): Option A is primary — store customers
 * live ONLY in per-site custom tables, never in the shared wp_users /
 * wp_usermeta tables. The same email may register on many stores with a
 * different password, profile, addresses, sessions and orders on each.
 * A future Option B "shadow account" adapter can be added behind the
 * `identity_mode` customer setting without changing this schema.
 *
 * Tables (prefix = real DB prefix + blog ID, e.g. wp_2_):
 *   saas_customers, saas_customer_meta, saas_customer_addresses,
 *   saas_customer_sessions, saas_customer_tokens,
 *   saas_customer_social_accounts, saas_customer_order_map
 *
 * Creation is idempotent (dbDelta) and versioned per site through the
 * `ecommerce_saas_manager_customer_schema_version` site option. Call
 * install() during provisioning, or maybe_install() lazily on first
 * customer use for a site.
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer table installer / resolver.
 */
class CustomerTables {

	/**
	 * Current per-site customer schema version.
	 */
	const SCHEMA_VERSION = '1.0.0';

	/**
	 * Per-site option storing the installed schema version.
	 */
	const SCHEMA_OPTION = 'ecommerce_saas_manager_customer_schema_version';

	/**
	 * Table suffixes (without the per-site prefix).
	 *
	 * @var string[]
	 */
	private static $suffixes = array(
		'saas_customers',
		'saas_customer_meta',
		'saas_customer_addresses',
		'saas_customer_sessions',
		'saas_customer_tokens',
		'saas_customer_social_accounts',
		'saas_customer_order_map',
	);

	/**
	 * All customer table suffixes.
	 *
	 * @return string[]
	 */
	public static function suffixes() {
		return self::$suffixes;
	}

	/**
	 * Join a prefix and a table suffix (pure helper).
	 *
	 * @param string $prefix Per-site table prefix, e.g. "wp_2_".
	 * @param string $suffix Table suffix, e.g. "saas_customers".
	 * @return string
	 */
	public static function build_table_name( $prefix, $suffix ) {
		return $prefix . $suffix;
	}

	/**
	 * Real table prefix for a site.
	 *
	 * Uses $wpdb->get_blog_prefix() so the main site resolves to the
	 * base prefix (wp_) and store sites to base prefix + blog ID
	 * (wp_2_, wp_3_, ...) exactly like WordPress core tables.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return string
	 */
	public static function prefix_for( $blog_id = 0 ) {
		global $wpdb;

		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			$blog_id = get_current_blog_id();
		}

		return $wpdb->get_blog_prefix( $blog_id );
	}

	/**
	 * Full table name for one customer table on one site.
	 *
	 * @param string $suffix Table suffix (see suffixes()).
	 * @param int    $blog_id Site ID (0 = current site).
	 * @return string
	 */
	public static function table_name( $suffix, $blog_id = 0 ) {
		return self::build_table_name( self::prefix_for( $blog_id ), $suffix );
	}

	/**
	 * Map of suffix => full table name for a site.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return array
	 */
	public static function tables_for( $blog_id = 0 ) {
		$prefix = self::prefix_for( $blog_id );
		$tables = array();
		foreach ( self::$suffixes as $suffix ) {
			$tables[ $suffix ] = self::build_table_name( $prefix, $suffix );
		}
		return $tables;
	}

	/**
	 * Installed schema version for a site ('' when not installed).
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return string
	 */
	public static function installed_version( $blog_id = 0 ) {
		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			$blog_id = get_current_blog_id();
		}
		$version = get_blog_option( $blog_id, self::SCHEMA_OPTION, '' );
		return is_string( $version ) ? $version : '';
	}

	/**
	 * Whether the customer tables exist for a site.
	 *
	 * Checks the version option and that the main customers table is
	 * really present, so a stale option cannot mask a missing table.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return bool
	 */
	public static function is_installed( $blog_id = 0 ) {
		global $wpdb;

		if ( '' === self::installed_version( $blog_id ) ) {
			return false;
		}

		$table = self::table_name( 'saas_customers', $blog_id );
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		return $found === $table;
	}

	/**
	 * Install (or upgrade) the customer tables for a site.
	 *
	 * Idempotent: dbDelta creates missing tables/columns and leaves
	 * existing data untouched. Safe to call during provisioning and
	 * on every activation.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return bool True when the schema is at the current version.
	 */
	public static function install( $blog_id = 0 ) {
		global $wpdb;

		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			$blog_id = get_current_blog_id();
		}
		if ( $blog_id <= 0 ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( self::schema_sql( $blog_id ) );

		update_blog_option( $blog_id, self::SCHEMA_OPTION, self::SCHEMA_VERSION );

		return self::is_installed( $blog_id );
	}

	/**
	 * Lazily install the tables on first customer use for a site.
	 *
	 * No-ops when the schema is already at the current version.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return bool True when tables are ready.
	 */
	public static function maybe_install( $blog_id = 0 ) {
		$installed = self::installed_version( $blog_id );
		if ( '' !== $installed
			&& version_compare( $installed, self::SCHEMA_VERSION, '>=' )
			&& self::is_installed( $blog_id )
		) {
			return true;
		}

		return self::install( $blog_id );
	}

	/**
	 * Drop the customer tables for a site.
	 *
	 * Only ever called from uninstall after the Super Admin explicitly
	 * opted in to data removal. Never called on deactivation.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 */
	public static function drop( $blog_id = 0 ) {
		global $wpdb;

		foreach ( self::tables_for( $blog_id ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table names.
		}

		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			$blog_id = get_current_blog_id();
		}
		delete_blog_option( $blog_id, self::SCHEMA_OPTION );
	}

	/**
	 * dbDelta-compatible CREATE TABLE statements for a site.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return string
	 */
	public static function schema_sql( $blog_id = 0 ) {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$t               = self::tables_for( $blog_id );

		return "CREATE TABLE {$t['saas_customers']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(191) NOT NULL,
			password_hash varchar(255) NOT NULL DEFAULT '',
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			display_name varchar(191) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			email_verified_at datetime NULL,
			failed_login_attempts int(11) NOT NULL DEFAULT 0,
			locked_until datetime NULL,
			last_login_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			KEY status (status)
		) $charset_collate;
		CREATE TABLE {$t['saas_customer_meta']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			meta_key varchar(191) NOT NULL,
			meta_value longtext NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id),
			KEY meta_key (meta_key)
		) $charset_collate;
		CREATE TABLE {$t['saas_customer_addresses']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			type varchar(20) NOT NULL DEFAULT 'billing',
			first_name varchar(100) NOT NULL DEFAULT '',
			last_name varchar(100) NOT NULL DEFAULT '',
			company varchar(191) NOT NULL DEFAULT '',
			address_1 varchar(255) NOT NULL DEFAULT '',
			address_2 varchar(255) NOT NULL DEFAULT '',
			city varchar(100) NOT NULL DEFAULT '',
			state varchar(100) NOT NULL DEFAULT '',
			postcode varchar(20) NOT NULL DEFAULT '',
			country varchar(2) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			email varchar(191) NOT NULL DEFAULT '',
			is_default tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id),
			KEY customer_type (customer_id,type)
		) $charset_collate;
		CREATE TABLE {$t['saas_customer_sessions']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			token_hash char(64) NOT NULL,
			device varchar(191) NOT NULL DEFAULT '',
			ip_address varchar(45) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			expires_at datetime NOT NULL,
			last_active_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY customer_id (customer_id),
			KEY expires_at (expires_at)
		) $charset_collate;
		CREATE TABLE {$t['saas_customer_tokens']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			purpose varchar(30) NOT NULL,
			token_hash char(64) NOT NULL,
			expires_at datetime NOT NULL,
			used_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY customer_purpose (customer_id,purpose),
			KEY expires_at (expires_at)
		) $charset_collate;
		CREATE TABLE {$t['saas_customer_social_accounts']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			provider varchar(30) NOT NULL,
			provider_user_id varchar(191) NOT NULL,
			email varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY provider_user (provider,provider_user_id),
			KEY customer_id (customer_id)
		) $charset_collate;
		CREATE TABLE {$t['saas_customer_order_map']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			order_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY order_id (order_id),
			KEY customer_id (customer_id)
		) $charset_collate;";
	}
}
