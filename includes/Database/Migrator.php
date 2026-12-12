<?php
/**
 * Versioned database migration system.
 *
 * Migration files live in `database/migrations/` and are named
 * `NNN-name.php`. Each file returns an array:
 *
 *     return array(
 *         'version'     => '1.0.0',
 *         'description' => 'Create core network tables.',
 *         'up'          => function ( $wpdb ) { ... },
 *     );
 *
 * Applied versions are tracked in the network option
 * `ecommerce_saas_manager_db_version`. Migrations run in version order
 * and only those newer than the stored version execute. Never edit an
 * applied migration — add a new one instead.
 *
 * @package EcommerceSaasManager\Database
 */

namespace EcommerceSaasManager\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrator service.
 */
class Migrator {

	const OPTION = 'ecommerce_saas_manager_db_version';

	/**
	 * Get the currently applied database version.
	 *
	 * @return string Version string, '0' when nothing has run yet.
	 */
	public function get_current_version() {
		return (string) get_site_option( self::OPTION, '0' );
	}

	/**
	 * Get all available migrations, sorted by version ascending.
	 *
	 * @return array[] Each item: ['version', 'description', 'up', 'file'].
	 */
	public function get_available_migrations() {
		$migrations = array();
		$dir        = ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'database/migrations/';

		if ( ! is_dir( $dir ) ) {
			return $migrations;
		}

		$files = glob( $dir . '*.php' );
		if ( ! is_array( $files ) ) {
			return $migrations;
		}

		sort( $files );

		foreach ( $files as $file ) {
			$migration = require $file;

			if ( ! is_array( $migration ) || empty( $migration['version'] ) || ! isset( $migration['up'] ) || ! is_callable( $migration['up'] ) ) {
				continue;
			}

			$migration['file'] = $file;
			$migrations[]      = $migration;
		}

		usort(
			$migrations,
			function ( $a, $b ) {
				return version_compare( $a['version'], $b['version'] );
			}
		);

		return $migrations;
	}

	/**
	 * Check whether any migration is pending.
	 *
	 * @return bool
	 */
	public function needs_update() {
		$current = $this->get_current_version();

		foreach ( $this->get_available_migrations() as $migration ) {
			if ( version_compare( $migration['version'], $current, '>' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Run all pending migrations in version order.
	 *
	 * Each migration's version is recorded only after it completes
	 * successfully, so a failure stops the chain and the next run
	 * retries from the failed migration.
	 *
	 * @return array{ran: string[], failed: string|null} Ran versions and any failed version.
	 */
	public function run() {
		global $wpdb;

		$current = $this->get_current_version();
		$ran     = array();
		$failed  = null;

		foreach ( $this->get_available_migrations() as $migration ) {
			if ( version_compare( $migration['version'], $current, '<=' ) ) {
				continue;
			}

			try {
				call_user_func( $migration['up'], $wpdb );
			} catch ( \Throwable $e ) {
				$failed = $migration['version'];
				if ( function_exists( 'ecommerce_saas_manager' ) ) {
					ecommerce_saas_manager()->logger()->error(
						'migration.failed',
						sprintf(
							/* translators: %s: migration version. */
							__( 'Migration %s failed.', 'ecommerce-saas-manager' ),
							$migration['version']
						),
						array( 'error' => $e->getMessage() )
					);
				}
				break;
			}

			update_site_option( self::OPTION, $migration['version'] );
			$current = $migration['version'];
			$ran[]   = $migration['version'];
		}

		return array(
			'ran'    => $ran,
			'failed' => $failed,
		);
	}
}
