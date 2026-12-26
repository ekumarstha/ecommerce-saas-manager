<?php
/**
 * GitHub auto-pull deploy (v1.20.247, user directive
 * 2026-12-26: "Keep all in repo" + "And auto pull").
 *
 * Zip uploads through the browser are no longer the deploy
 * path. This module pulls the Manager plugin and the child
 * themes straight from GitHub on a schedule:
 *
 * - Live (shopeyai.com) follows the `main` branch, the dev
 *   copy (dev.shopeyai.com, DevEnvironment::is_dev()) follows
 *   `dev`. Push to the branch = deploy within the hour, or
 *   immediately with Network Admin > System Manager >
 *   Auto Pull > "Check / pull now".
 * - Manager: installs only when the repo plugin header
 *   version is HIGHER than the running version (never a
 *   downgrade), so every deploy push must bump the version
 *   (the existing release discipline).
 * - Child themes: syncs every `shopeyai-*` theme folder from
 *   ekumarstha/shopeyai-child-themes into wp-content/themes
 *   when the branch commit changes. New themes are
 *   network-enabled automatically (option, default on) so
 *   they show in template selection for every user. Themes
 *   are never deleted automatically.
 *
 * Safety: main site only (never subsites), kill switch
 * (SHOPEYAI_AUTO_PULL constant or the settings toggle),
 * respects DISALLOW_FILE_MODS, single-flight lock, staged
 * extract, package structure + header validation, PHP token
 * parse of every staged .php file before anything is
 * swapped, backup of the current plugin/theme dirs, atomic
 * rename swap, rollback of the Manager from the admin page,
 * last-3-backups retention, opcache reset, full log in the
 * site option + system log. The GitHub token (both repos
 * are private) comes from the SHOPEYAI_GITHUB_TOKEN
 * wp-config constant when defined, else the masked settings
 * field; it is never logged or rendered back.
 *
 * @package EcommerceSaasManager\Modules\Updates
 */

namespace EcommerceSaasManager\Modules\Updates;

use EcommerceSaasManager\Core\DevEnvironment;
use EcommerceSaasManager\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scheduled GitHub pull deploy for Manager + child themes.
 */
class GitHubAutoPull {

	const PAGE_SLUG   = 'saas-auto-pull';
	const OPTION      = 'esm_auto_pull';
	const CRON_HOOK   = 'esm_auto_pull_check';
	const LOCK_OPTION = 'esm_auto_pull_lock';

	const MANAGER_REPO = 'ekumarstha/ecommerce-saas-manager';
	const THEMES_REPO  = 'ekumarstha/shopeyai-child-themes';

	/** Max archive download size in bytes (themes repo carries screenshots). */
	const MAX_ARCHIVE_BYTES = 157286400; // 150 MB.

	/**
	 * Register hooks. Main site only: subsites never pull.
	 */
	public function register() {
		if ( ! is_multisite() || ! is_main_site() ) {
			return;
		}
		add_action( self::CRON_HOOK, array( $this, 'run_scheduled' ) );
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- 15-min deploy check is intentional.
		add_action( 'admin_init', array( $this, 'ensure_schedule' ) );
		add_action( 'network_admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_post_esm_auto_pull', array( $this, 'handle_action' ) );
		add_action( 'network_admin_notices', array( $this, 'admin_notice' ) );
	}

	/* -----------------------------------------------------------------
	 * Pure helpers (unit-tested, no WordPress state).
	 * ----------------------------------------------------------------- */

	/**
	 * Branch this install follows: dev copy => dev, live => main.
	 *
	 * @param bool $is_dev Whether DevEnvironment detected dev.
	 * @return string
	 */
	public static function branch_for_env( $is_dev ) {
		return $is_dev ? 'dev' : 'main';
	}

	/**
	 * Strictly-newer version check (never downgrade).
	 *
	 * @param string $candidate Repo version.
	 * @param string $current   Running version.
	 * @return bool
	 */
	public static function is_newer_version( $candidate, $current ) {
		$candidate = trim( (string) $candidate );
		$current   = trim( (string) $current );
		if ( '' === $candidate || '' === $current ) {
			return false;
		}
		if ( ! preg_match( '/^[0-9]+(\.[0-9]+)*([\-+][0-9A-Za-z.\-]+)?$/', $candidate ) ) {
			return false;
		}
		return version_compare( $candidate, $current, '>' );
	}

	/**
	 * Parse a WordPress file header field (Plugin Name, Version...).
	 *
	 * @param string $contents File contents (first bytes are enough).
	 * @param string $field    Header field name.
	 * @return string
	 */
	public static function parse_header_field( $contents, $field ) {
		$pattern = '/^[ \t\/*#@]*' . preg_quote( $field, '/' ) . ':[ \t]*(.+?)[ \t]*$/mi';
		if ( preg_match( $pattern, substr( (string) $contents, 0, 8192 ), $m ) ) {
			return trim( $m[1] );
		}
		return '';
	}

	/**
	 * Validate a staged Manager package from its main file
	 * contents + relative file list.
	 *
	 * @param string   $main_file_contents ecommerce-saas-manager.php contents.
	 * @param string[] $relative_files     Files in the package (relative paths).
	 * @param string   $current_version    Running Manager version.
	 * @return array{ok:bool,version:string,error:string}
	 */
	public static function validate_manager_package( $main_file_contents, $relative_files, $current_version ) {
		$version = self::parse_header_field( $main_file_contents, 'Version' );
		$name    = self::parse_header_field( $main_file_contents, 'Plugin Name' );
		$network = strtolower( self::parse_header_field( $main_file_contents, 'Network' ) );
		if ( 'Shopeyai Manager' !== $name ) {
			return array( 'ok' => false, 'version' => $version, 'error' => 'Unexpected plugin name in package header.' );
		}
		if ( 'true' !== $network ) {
			return array( 'ok' => false, 'version' => $version, 'error' => 'Package is not network-activated (Network: true missing).' );
		}
		foreach ( array( 'ecommerce-saas-manager.php', 'includes/Core/Plugin.php', 'modules/Updates/GitHubAutoPull.php' ) as $required ) {
			if ( ! in_array( $required, $relative_files, true ) ) {
				return array( 'ok' => false, 'version' => $version, 'error' => 'Package is missing ' . $required . '.' );
			}
		}
		if ( ! self::is_newer_version( $version, $current_version ) ) {
			return array( 'ok' => false, 'version' => $version, 'error' => 'Package version ' . $version . ' is not newer than running ' . $current_version . '.' );
		}
		return array( 'ok' => true, 'version' => $version, 'error' => '' );
	}

	/**
	 * Whether a themes-repo folder is a syncable child theme:
	 * shopeyai-* slug with a style.css declaring the Storefront
	 * parent. Anything else in the repo (tools/, assets/) is
	 * never copied into wp-content/themes.
	 *
	 * @param string $slug          Folder name.
	 * @param string $style_contents style.css contents ('' if missing).
	 * @return bool
	 */
	public static function is_syncable_theme( $slug, $style_contents ) {
		if ( ! preg_match( '/^shopeyai-[a-z0-9\-]+$/', (string) $slug ) ) {
			return false;
		}
		if ( '' === trim( (string) $style_contents ) ) {
			return false;
		}
		return 'saas-storefront' === self::parse_header_field( $style_contents, 'Template' )
			&& '' !== self::parse_header_field( $style_contents, 'Theme Name' );
	}

	/**
	 * GitHub zipball archives extract to one root folder named
	 * "<owner>-<repo>-<shortsha>". Pick that root from the
	 * extracted entry list; reject anything ambiguous or with
	 * path traversal.
	 *
	 * @param string[] $entries Top-level extracted entry names.
	 * @return string Root folder name or '' when invalid.
	 */
	public static function archive_root( $entries ) {
		$dirs = array();
		foreach ( (array) $entries as $entry ) {
			$entry = trim( (string) $entry, '/' );
			if ( '' === $entry || '.' === $entry || '..' === $entry || false !== strpos( $entry, '/' ) || false !== strpos( $entry, '\\' ) ) {
				continue;
			}
			$dirs[] = $entry;
		}
		return 1 === count( $dirs ) ? $dirs[0] : '';
	}

	/**
	 * PHP syntax check without executing: token parse.
	 *
	 * @param string $code PHP source.
	 * @return string '' when valid, else the parse error message.
	 */
	public static function php_parse_error( $code ) {
		if ( ! defined( 'TOKEN_PARSE' ) ) {
			return '';
		}
		try {
			token_get_all( (string) $code, TOKEN_PARSE ); // phpcs:ignore PHPCompatibility.FunctionUse.ArgumentFunctionsReportCurrentValue.NeedsInspection -- TOKEN_PARSE exists on PHP 7+.
		} catch ( \ParseError $e ) {
			return $e->getMessage();
		} catch ( \Throwable $e ) {
			return $e->getMessage();
		}
		return '';
	}

	/* -----------------------------------------------------------------
	 * Settings / state.
	 * ----------------------------------------------------------------- */

	/**
	 * Stored settings + state with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$stored = get_site_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array_merge(
			array(
				'enabled'            => true,
				'auto_enable_themes' => true,
				'token'              => '',
				'manager_sha'        => '',
				'themes_sha'         => '',
				'last_check'         => 0,
				'last_result'        => '',
				'log'                => array(),
			),
			$stored
		);
	}

	/**
	 * Persist settings (token only ever written from the
	 * settings form or left untouched).
	 *
	 * @param array $settings Settings array.
	 */
	private static function save_settings( $settings ) {
		update_site_option( self::OPTION, $settings );
	}

	/**
	 * Kill switch: constant wins, then DISALLOW_FILE_MODS,
	 * then the settings toggle.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		if ( defined( 'SHOPEYAI_AUTO_PULL' ) ) {
			return (bool) SHOPEYAI_AUTO_PULL;
		}
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return false;
		}
		$settings = self::settings();
		return ! empty( $settings['enabled'] );
	}

	/**
	 * Branch for this install (filterable for emergencies).
	 *
	 * @return string
	 */
	public static function branch() {
		$branch = self::branch_for_env( DevEnvironment::is_dev() );
		return (string) apply_filters( 'esm_auto_pull_branch', $branch );
	}

	/**
	 * GitHub token: wp-config constant first, else settings.
	 * Never logged, never rendered.
	 *
	 * @return string
	 */
	private static function token() {
		if ( defined( 'SHOPEYAI_GITHUB_TOKEN' ) && '' !== trim( (string) SHOPEYAI_GITHUB_TOKEN ) ) {
			return trim( (string) SHOPEYAI_GITHUB_TOKEN );
		}
		$settings = self::settings();
		return trim( (string) $settings['token'] );
	}

	/**
	 * Append to the in-option log (last 30) + system log.
	 *
	 * @param string $message Human-readable result.
	 * @param bool   $is_error Whether this is a failure.
	 */
	private function log_result( $message, $is_error = false ) {
		$settings               = self::settings();
		$settings['last_check'] = time();
		$settings['last_result'] = $message;
		$settings['log'][]      = array(
			'time'    => time(),
			'error'   => (bool) $is_error,
			'message' => $message,
		);
		$settings['log'] = array_slice( $settings['log'], -30 );
		self::save_settings( $settings );
		if ( class_exists( Logger::class ) ) {
			( new Logger() )->log(
				$is_error ? Logger::ERROR : Logger::INFO,
				'auto_pull.' . ( $is_error ? 'failed' : 'result' ),
				$message,
				array( 'branch' => self::branch() )
			);
		}
	}

	/* -----------------------------------------------------------------
	 * Scheduling.
	 * ----------------------------------------------------------------- */

	/**
	 * 15-minute deploy check interval.
	 *
	 * @param array $schedules Cron schedules.
	 * @return array
	 */
	public function cron_schedules( $schedules ) {
		$schedules['esm_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes (Shopeyai Auto Pull)', 'ecommerce-saas-manager' ),
		);
		return $schedules;
	}

	/**
	 * 15-minute check on the main site; nudge WP-Cron when a
	 * run is due so deploys do not wait for main-site traffic.
	 */
	public function ensure_schedule() {
		if ( ! is_main_site() ) {
			return;
		}
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( ! $next ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'esm_15min', self::CRON_HOOK );
		} elseif ( $next <= time() && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Cron entry point.
	 */
	public function run_scheduled() {
		$this->run( false );
	}

	/* -----------------------------------------------------------------
	 * Pull engine.
	 * ----------------------------------------------------------------- */

	/**
	 * Check both repos and install anything newer.
	 *
	 * @param bool $force Re-download even when SHAs match
	 *                    (Manager still requires a newer version).
	 * @return array{ok:bool,messages:string[]}
	 */
	public function run( $force = false ) {
		$messages = array();
		if ( ! is_main_site() ) {
			return array( 'ok' => false, 'messages' => array( 'Auto pull runs on the main site only.' ) );
		}
		if ( ! self::is_enabled() ) {
			$messages[] = 'Auto pull is disabled (kill switch / DISALLOW_FILE_MODS / settings toggle).';
			return array( 'ok' => false, 'messages' => $messages );
		}
		if ( ! $this->acquire_lock() ) {
			$messages[] = 'Another auto-pull run is already in progress; skipped.';
			return array( 'ok' => false, 'messages' => $messages );
		}
		try {
			foreach ( array( 'manager', 'themes' ) as $target ) {
				$result     = 'manager' === $target ? $this->pull_manager( $force ) : $this->pull_themes( $force );
				$messages[] = $result['message'];
				$this->log_result( $result['message'], empty( $result['ok'] ) );
			}
		} finally {
			$this->release_lock();
		}
		return array( 'ok' => true, 'messages' => $messages );
	}

	/**
	 * Single-flight lock (10-minute stale timeout).
	 *
	 * @return bool
	 */
	private function acquire_lock() {
		$lock = (int) get_site_option( self::LOCK_OPTION, 0 );
		if ( $lock && ( time() - $lock ) < 10 * MINUTE_IN_SECONDS ) {
			return false;
		}
		update_site_option( self::LOCK_OPTION, time() );
		return true;
	}

	private function release_lock() {
		delete_site_option( self::LOCK_OPTION );
	}

	/**
	 * GitHub API GET (JSON). Token sent as Bearer when set.
	 *
	 * @param string $path API path beginning with /.
	 * @return array|WP_Error Decoded JSON or error.
	 */
	private function github_json( $path ) {
		$response = wp_remote_get(
			'https://api.github.com' . $path,
			array(
				'timeout' => 30,
				'headers' => $this->github_headers( 'application/vnd.github+json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new \WP_Error( 'esm_auto_pull_github', $this->github_error_message( $code ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : new \WP_Error( 'esm_auto_pull_github', 'GitHub returned invalid JSON.' );
	}

	/**
	 * GitHub request headers (token never logged).
	 *
	 * @param string $accept Accept header value.
	 * @return array
	 */
	private function github_headers( $accept ) {
		$headers = array(
			'Accept'               => $accept,
			'X-GitHub-Api-Version' => '2022-11-28',
			'User-Agent'           => 'Shopeyai-Manager-AutoPull',
		);
		$token = self::token();
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		return $headers;
	}

	/**
	 * Friendly GitHub failure (private repos need the token).
	 *
	 * @param int $code HTTP status.
	 * @return string
	 */
	private function github_error_message( $code ) {
		if ( in_array( $code, array( 401, 403, 404 ), true ) ) {
			return 'GitHub returned HTTP ' . $code . ' — the repos are private, so set a read-only fine-grained token (Contents: read, both repos) as SHOPEYAI_GITHUB_TOKEN in wp-config.php or in Auto Pull settings.';
		}
		return 'GitHub returned HTTP ' . $code . '.';
	}

	/**
	 * Latest commit SHA of a repo branch.
	 *
	 * @param string $repo   owner/name.
	 * @param string $branch Branch name.
	 * @return string|WP_Error
	 */
	private function branch_sha( $repo, $branch ) {
		$data = $this->github_json( '/repos/' . $repo . '/commits/' . rawurlencode( $branch ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$sha = isset( $data['sha'] ) ? (string) $data['sha'] : '';
		return '' !== $sha ? $sha : new \WP_Error( 'esm_auto_pull_github', 'GitHub commit response had no SHA.' );
	}

	/**
	 * Download a repo branch archive to a temp file.
	 *
	 * @param string $repo   owner/name.
	 * @param string $branch Branch name.
	 * @return string|WP_Error Temp zip path.
	 */
	private function download_archive( $repo, $branch ) {
		$tmp = wp_tempnam( 'esm-auto-pull-' . str_replace( '/', '-', $repo ) . '.zip' );
		if ( ! $tmp ) {
			return new \WP_Error( 'esm_auto_pull_fs', 'Could not create a temp file for the archive download.' );
		}
		$response = wp_remote_get(
			'https://api.github.com/repos/' . $repo . '/zipball/' . rawurlencode( $branch ),
			array(
				'timeout'             => 300,
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => self::MAX_ARCHIVE_BYTES,
				'headers'             => $this->github_headers( 'application/vnd.github+json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- temp cleanup.
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code || ! file_exists( $tmp ) || filesize( $tmp ) < 1024 ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- temp cleanup.
			return new \WP_Error( 'esm_auto_pull_github', $this->github_error_message( $code ) );
		}
		return $tmp;
	}

	/**
	 * Working directory under wp-content (same filesystem as
	 * plugins/themes so rename swaps are atomic), web-denied.
	 *
	 * @return string
	 */
	private function work_dir() {
		$dir = WP_CONTENT_DIR . '/.esm-auto-pull';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		foreach ( array( 'index.html' => '', '.htaccess' => "Deny from all\n", 'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?><configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n" ) as $file => $contents ) {
			if ( ! file_exists( $dir . '/' . $file ) ) {
				file_put_contents( $dir . '/' . $file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- direct FS by design (deploy tool).
			}
		}
		return $dir;
	}

	/**
	 * Extract an archive into staging and return its root dir.
	 *
	 * @param string $zip_path Downloaded zip.
	 * @param string $label    Staging label (manager|themes).
	 * @return string|WP_Error Extracted repo root directory.
	 */
	private function extract_archive( $zip_path, $label ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new \WP_Error( 'esm_auto_pull_fs', 'PHP ZipArchive extension is required for auto pull.' );
		}
		$staging = $this->work_dir() . '/staging-' . $label . '-' . wp_generate_password( 8, false );
		wp_mkdir_p( $staging );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			$this->delete_tree( $staging );
			return new \WP_Error( 'esm_auto_pull_fs', 'Downloaded archive could not be opened as a zip.' );
		}
		// Reject traversal entries before extracting anything.
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = str_replace( '\\', '/', (string) $zip->getNameIndex( $i ) );
			if ( false !== strpos( $name, '../' ) || 0 === strpos( $name, '/' ) ) {
				$zip->close();
				$this->delete_tree( $staging );
				return new \WP_Error( 'esm_auto_pull_fs', 'Archive contains unsafe paths; refused.' );
			}
		}
		$ok = $zip->extractTo( $staging );
		$zip->close();
		if ( ! $ok ) {
			$this->delete_tree( $staging );
			return new \WP_Error( 'esm_auto_pull_fs', 'Archive extraction failed.' );
		}
		$root = self::archive_root( scandir( $staging ) );
		if ( '' === $root || ! is_dir( $staging . '/' . $root ) ) {
			$this->delete_tree( $staging );
			return new \WP_Error( 'esm_auto_pull_fs', 'Archive layout unexpected (no single root folder).' );
		}
		return $staging . '/' . $root;
	}

	/**
	 * Relative file list under a directory.
	 *
	 * @param string $dir Directory.
	 * @return string[]
	 */
	private function relative_files( $dir ) {
		$files = array();
		$it    = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $it as $file ) {
			if ( $file->isFile() ) {
				$files[] = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $dir ) + 1 ) );
			}
		}
		return $files;
	}

	/**
	 * Token-parse every .php file under a staged directory.
	 *
	 * @param string $dir Staged directory.
	 * @return string '' when clean, else "file: error".
	 */
	private function parse_check_tree( $dir ) {
		foreach ( $this->relative_files( $dir ) as $rel ) {
			if ( '.php' !== substr( $rel, -4 ) ) {
				continue;
			}
			$error = self::php_parse_error( (string) file_get_contents( $dir . '/' . $rel ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local staged file.
			if ( '' !== $error ) {
				return $rel . ': ' . $error;
			}
		}
		return '';
	}

	/**
	 * Recursive delete (staging/backup cleanup only; paths are
	 * always inside our work dir or a theme/plugin backup).
	 *
	 * @param string $path File or directory.
	 */
	private function delete_tree( $path ) {
		if ( is_file( $path ) || is_link( $path ) ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
			return;
		}
		if ( ! is_dir( $path ) ) {
			return;
		}
		$it = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $file ) {
			if ( $file->isDir() ) {
				@rmdir( $file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
			} else {
				@unlink( $file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
			}
		}
		@rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
	}

	/**
	 * Recursive copy.
	 *
	 * @param string $from Source dir.
	 * @param string $to   Destination dir.
	 * @return bool
	 */
	private function copy_tree( $from, $to ) {
		wp_mkdir_p( $to );
		$it = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $from, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ( $it as $file ) {
			$dest = $to . '/' . substr( $file->getPathname(), strlen( $from ) + 1 );
			if ( $file->isDir() ) {
				wp_mkdir_p( $dest );
			} elseif ( ! copy( $file->getPathname(), $dest ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Content hash of a directory (relative path + file hash).
	 *
	 * @param string $dir Directory ('' hash when missing).
	 * @return string
	 */
	private function tree_hash( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return '';
		}
		$files = $this->relative_files( $dir );
		sort( $files );
		$hash = hash_init( 'sha256' );
		foreach ( $files as $rel ) {
			hash_update( $hash, $rel . "\0" . hash_file( 'sha256', $dir . '/' . $rel ) . "\0" );
		}
		return hash_final( $hash );
	}

	/**
	 * Keep only the newest $keep backups matching a prefix.
	 *
	 * @param string $prefix Backup dir prefix inside work dir.
	 * @param int    $keep   Backups to retain.
	 */
	private function prune_backups( $prefix, $keep = 3 ) {
		$dirs = glob( $this->work_dir() . '/' . $prefix . '-*', GLOB_ONLYDIR );
		if ( ! $dirs || count( $dirs ) <= $keep ) {
			return;
		}
		usort(
			$dirs,
			function ( $a, $b ) {
				return filemtime( $b ) <=> filemtime( $a );
			}
		);
		foreach ( array_slice( $dirs, $keep ) as $old ) {
			$this->delete_tree( $old );
		}
	}

	private function reset_opcache() {
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best effort.
		}
	}

	/* -----------------------------------------------------------------
	 * Manager pull.
	 * ----------------------------------------------------------------- */

	/**
	 * Pull + install a newer Manager from GitHub.
	 *
	 * @param bool $force Ignore stored SHA.
	 * @return array{ok:bool,message:string}
	 */
	private function pull_manager( $force ) {
		$branch   = self::branch();
		$settings = self::settings();
		$sha      = $this->branch_sha( self::MANAGER_REPO, $branch );
		if ( is_wp_error( $sha ) ) {
			return array( 'ok' => false, 'message' => 'Manager check failed: ' . $sha->get_error_message() );
		}
		if ( ! $force && $sha === $settings['manager_sha'] ) {
			return array( 'ok' => true, 'message' => 'Manager up to date (' . ECOMMERCE_SAAS_MANAGER_VERSION . ', ' . $branch . ' @ ' . substr( $sha, 0, 7 ) . ').' );
		}
		// Cheap version gate before the big download: read the
		// main plugin file header from the repo.
		$remote_version = $this->remote_manager_version( $branch );
		if ( is_wp_error( $remote_version ) ) {
			return array( 'ok' => false, 'message' => 'Manager check failed: ' . $remote_version->get_error_message() );
		}
		if ( ! self::is_newer_version( $remote_version, ECOMMERCE_SAAS_MANAGER_VERSION ) ) {
			$settings['manager_sha'] = $sha;
			self::save_settings( $settings );
			return array( 'ok' => true, 'message' => 'Manager repo ' . $branch . ' is ' . $remote_version . ', running ' . ECOMMERCE_SAAS_MANAGER_VERSION . ' — no newer version to pull (bump the version to deploy).' );
		}

		$zip = $this->download_archive( self::MANAGER_REPO, $branch );
		if ( is_wp_error( $zip ) ) {
			return array( 'ok' => false, 'message' => 'Manager download failed: ' . $zip->get_error_message() );
		}
		$staged = $this->extract_archive( $zip, 'manager' );
		@unlink( $zip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- temp cleanup.
		if ( is_wp_error( $staged ) ) {
			return array( 'ok' => false, 'message' => 'Manager archive failed: ' . $staged->get_error_message() );
		}
		$staging_parent = dirname( $staged );
		try {
			// Strip repo-only noise, same as the release zip.
			$this->delete_tree( $staged . '/.github' );
			foreach ( glob( $staged . '/*.zip' ) ?: array() as $nested_zip ) {
				@unlink( $nested_zip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- package cleanup.
			}
			$main_contents = (string) @file_get_contents( $staged . '/ecommerce-saas-manager.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- staged local file.
			$valid         = self::validate_manager_package( $main_contents, $this->relative_files( $staged ), ECOMMERCE_SAAS_MANAGER_VERSION );
			if ( ! $valid['ok'] ) {
				return array( 'ok' => false, 'message' => 'Manager package rejected: ' . $valid['error'] );
			}
			$parse_error = $this->parse_check_tree( $staged );
			if ( '' !== $parse_error ) {
				return array( 'ok' => false, 'message' => 'Manager package rejected, PHP parse error in ' . $parse_error );
			}
			$swap = $this->swap_manager_dir( $staged, $valid['version'] );
			if ( is_wp_error( $swap ) ) {
				return array( 'ok' => false, 'message' => 'Manager install failed: ' . $swap->get_error_message() );
			}
			$settings                = self::settings();
			$settings['manager_sha'] = $sha;
			self::save_settings( $settings );
			$this->reset_opcache();
			return array( 'ok' => true, 'message' => 'Manager auto-pulled ' . ECOMMERCE_SAAS_MANAGER_VERSION . ' -> ' . $valid['version'] . ' from ' . $branch . ' @ ' . substr( $sha, 0, 7 ) . ' (backup kept, rollback in Auto Pull).' );
		} finally {
			$this->delete_tree( $staging_parent );
		}
	}

	/**
	 * Manager version in the repo branch (raw main file).
	 *
	 * @param string $branch Branch name.
	 * @return string|WP_Error
	 */
	private function remote_manager_version( $branch ) {
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::MANAGER_REPO . '/contents/ecommerce-saas-manager.php?ref=' . rawurlencode( $branch ),
			array(
				'timeout' => 30,
				'headers' => $this->github_headers( 'application/vnd.github.raw+json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new \WP_Error( 'esm_auto_pull_github', $this->github_error_message( $code ) );
		}
		$version = self::parse_header_field( wp_remote_retrieve_body( $response ), 'Version' );
		return '' !== $version ? $version : new \WP_Error( 'esm_auto_pull_github', 'Could not read Manager version from repo.' );
	}

	/**
	 * Backup current plugin dir, rename staged dir into place,
	 * roll back on any failure.
	 *
	 * @param string $staged  Validated staged plugin dir.
	 * @param string $version New version (backup naming).
	 * @return true|WP_Error
	 */
	private function swap_manager_dir( $staged, $version ) {
		$plugin_dir = rtrim( ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR, '/' );
		$backup     = $this->work_dir() . '/backup-manager-' . ECOMMERCE_SAAS_MANAGER_VERSION . '-' . gmdate( 'YmdHis' );
		if ( ! rename( $plugin_dir, $backup ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap by design.
			return new \WP_Error( 'esm_auto_pull_fs', 'Could not move current plugin dir to backup (permissions?). Nothing changed.' );
		}
		if ( ! rename( $staged, $plugin_dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap by design.
			// Roll back immediately.
			rename( $backup, $plugin_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- rollback.
			return new \WP_Error( 'esm_auto_pull_fs', 'Could not move new plugin dir into place; rolled back to ' . ECOMMERCE_SAAS_MANAGER_VERSION . '.' );
		}
		$this->prune_backups( 'backup-manager' );
		return true;
	}

	/**
	 * Manual rollback to the newest Manager backup.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public function rollback_manager() {
		if ( ! is_main_site() || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			return array( 'ok' => false, 'message' => 'Rollback unavailable (main site only / DISALLOW_FILE_MODS).' );
		}
		$backups = glob( $this->work_dir() . '/backup-manager-*', GLOB_ONLYDIR );
		if ( ! $backups ) {
			return array( 'ok' => false, 'message' => 'No Manager backup found to roll back to.' );
		}
		usort(
			$backups,
			function ( $a, $b ) {
				return filemtime( $b ) <=> filemtime( $a );
			}
		);
		$backup     = $backups[0];
		$plugin_dir = rtrim( ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR, '/' );
		$aside      = $this->work_dir() . '/backup-manager-rolledback-' . gmdate( 'YmdHis' );
		if ( ! rename( $plugin_dir, $aside ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap by design.
			return array( 'ok' => false, 'message' => 'Rollback failed moving current plugin dir aside. Nothing changed.' );
		}
		if ( ! rename( $backup, $plugin_dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap by design.
			rename( $aside, $plugin_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- rollback of rollback.
			return array( 'ok' => false, 'message' => 'Rollback failed moving backup into place; current version restored.' );
		}
		$settings                = self::settings();
		$settings['manager_sha'] = '';
		self::save_settings( $settings );
		$this->reset_opcache();
		$message = 'Manager rolled back to backup ' . basename( $backup ) . '. Disable auto pull or fix the repo version before the next check, or it will pull again.';
		$this->log_result( $message );
		return array( 'ok' => true, 'message' => $message );
	}

	/* -----------------------------------------------------------------
	 * Child themes pull.
	 * ----------------------------------------------------------------- */

	/**
	 * Sync shopeyai-* child themes from GitHub.
	 *
	 * @param bool $force Ignore stored SHA.
	 * @return array{ok:bool,message:string}
	 */
	private function pull_themes( $force ) {
		$branch   = self::branch();
		$settings = self::settings();
		$sha      = $this->branch_sha( self::THEMES_REPO, $branch );
		if ( is_wp_error( $sha ) ) {
			return array( 'ok' => false, 'message' => 'Themes check failed: ' . $sha->get_error_message() );
		}
		if ( ! $force && $sha === $settings['themes_sha'] ) {
			return array( 'ok' => true, 'message' => 'Child themes up to date (' . $branch . ' @ ' . substr( $sha, 0, 7 ) . ').' );
		}
		$zip = $this->download_archive( self::THEMES_REPO, $branch );
		if ( is_wp_error( $zip ) ) {
			return array( 'ok' => false, 'message' => 'Themes download failed: ' . $zip->get_error_message() );
		}
		$staged = $this->extract_archive( $zip, 'themes' );
		@unlink( $zip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- temp cleanup.
		if ( is_wp_error( $staged ) ) {
			return array( 'ok' => false, 'message' => 'Themes archive failed: ' . $staged->get_error_message() );
		}
		$staging_parent = dirname( $staged );
		try {
			$themes_root = get_theme_root();
			$installed   = array();
			$updated     = array();
			$skipped     = array();
			foreach ( scandir( $staged ) as $slug ) {
				$source = $staged . '/' . $slug;
				if ( '.' === $slug || '..' === $slug || ! is_dir( $source ) ) {
					continue;
				}
				$style = (string) @file_get_contents( $source . '/style.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- staged local file.
				if ( ! self::is_syncable_theme( $slug, $style ) ) {
					continue; // tools/, assets/, non-child folders never sync.
				}
				$parse_error = $this->parse_check_tree( $source );
				if ( '' !== $parse_error ) {
					$skipped[] = $slug . ' (PHP parse error: ' . $parse_error . ')';
					continue;
				}
				$dest   = $themes_root . '/' . $slug;
				$is_new = ! is_dir( $dest );
				if ( ! $is_new && $this->tree_hash( $source ) === $this->tree_hash( $dest ) ) {
					continue;
				}
				$result = $this->install_theme_dir( $source, $dest, $slug );
				if ( is_wp_error( $result ) ) {
					$skipped[] = $slug . ' (' . $result->get_error_message() . ')';
					continue;
				}
				if ( $is_new ) {
					$installed[] = $slug;
				} else {
					$updated[] = $slug;
				}
			}
			$enabled = array();
			if ( $installed && ! empty( $settings['auto_enable_themes'] ) ) {
				$enabled = $this->network_enable_themes( $installed );
			}
			if ( function_exists( 'wp_clean_themes_cache' ) ) {
				wp_clean_themes_cache();
			}
			$this->reset_opcache();
			$settings              = self::settings();
			$settings['themes_sha'] = $sha;
			self::save_settings( $settings );
			$parts = array();
			if ( $installed ) {
				$parts[] = 'installed ' . implode( ', ', $installed );
			}
			if ( $enabled ) {
				$parts[] = 'network-enabled ' . implode( ', ', $enabled );
			}
			if ( $updated ) {
				$parts[] = 'updated ' . implode( ', ', $updated );
			}
			if ( $skipped ) {
				$parts[] = 'skipped ' . implode( ', ', $skipped );
			}
			if ( ! $parts ) {
				$parts[] = 'no theme changes';
			}
			return array(
				'ok'      => empty( $skipped ),
				'message' => 'Child themes auto-pulled from ' . $branch . ' @ ' . substr( $sha, 0, 7 ) . ': ' . implode( '; ', $parts ) . '.',
			);
		} finally {
			$this->delete_tree( $staging_parent );
		}
	}

	/**
	 * Install one theme dir with backup + swap. The active
	 * theme of any site is copied over in place (never renamed
	 * away); others swap atomically.
	 *
	 * @param string $source Staged theme dir.
	 * @param string $dest   wp-content/themes/<slug>.
	 * @param string $slug   Theme slug.
	 * @return true|WP_Error
	 */
	private function install_theme_dir( $source, $dest, $slug ) {
		if ( is_dir( $dest ) ) {
			$backup = $this->work_dir() . '/backup-theme-' . $slug . '-' . gmdate( 'YmdHis' );
			if ( ! $this->copy_tree( $dest, $backup ) ) {
				return new \WP_Error( 'esm_auto_pull_fs', 'backup failed, theme untouched' );
			}
			$this->prune_backups( 'backup-theme-' . $slug );
		}
		if ( $this->theme_is_active_somewhere( $slug ) && is_dir( $dest ) ) {
			// Copy over in place, then remove stale files.
			if ( ! $this->copy_tree( $source, $dest ) ) {
				return new \WP_Error( 'esm_auto_pull_fs', 'copy failed (backup kept)' );
			}
			$keep = $this->relative_files( $source );
			foreach ( $this->relative_files( $dest ) as $rel ) {
				if ( ! in_array( $rel, $keep, true ) ) {
					@unlink( $dest . '/' . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- stale file cleanup.
				}
			}
			return true;
		}
		$tmp_dest = dirname( $dest ) . '/.esm-tmp-' . $slug . '-' . wp_generate_password( 6, false );
		if ( ! rename( $source, $tmp_dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap by design.
			if ( ! $this->copy_tree( $source, $tmp_dest ) ) {
				$this->delete_tree( $tmp_dest );
				return new \WP_Error( 'esm_auto_pull_fs', 'stage copy failed, theme untouched' );
			}
		}
		$aside = null;
		if ( is_dir( $dest ) ) {
			$aside = $this->work_dir() . '/aside-theme-' . $slug . '-' . gmdate( 'YmdHis' );
			if ( ! rename( $dest, $aside ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap by design.
				$this->delete_tree( $tmp_dest );
				return new \WP_Error( 'esm_auto_pull_fs', 'could not move current theme aside, theme untouched' );
			}
		}
		if ( ! rename( $tmp_dest, $dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap by design.
			if ( $aside ) {
				rename( $aside, $dest ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- rollback.
			}
			$this->delete_tree( $tmp_dest );
			return new \WP_Error( 'esm_auto_pull_fs', 'install move failed; rolled back' );
		}
		if ( $aside ) {
			$this->delete_tree( $aside );
		}
		return true;
	}

	/**
	 * Whether any site in the network uses this theme
	 * (stylesheet or template), capped scan.
	 *
	 * @param string $slug Theme slug.
	 * @return bool
	 */
	private function theme_is_active_somewhere( $slug ) {
		if ( get_stylesheet() === $slug || get_template() === $slug ) {
			return true;
		}
		if ( ! function_exists( 'get_sites' ) ) {
			return false;
		}
		foreach ( get_sites( array( 'number' => 500, 'fields' => 'ids' ) ) as $blog_id ) {
			if ( get_blog_option( $blog_id, 'stylesheet' ) === $slug || get_blog_option( $blog_id, 'template' ) === $slug ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Network-enable newly installed themes so they show in
	 * template selection for every user.
	 *
	 * @param string[] $slugs New theme slugs.
	 * @return string[] Slugs enabled by this call.
	 */
	private function network_enable_themes( $slugs ) {
		$allowed = (array) get_site_option( 'allowedthemes', array() );
		$enabled = array();
		foreach ( $slugs as $slug ) {
			if ( empty( $allowed[ $slug ] ) ) {
				$allowed[ $slug ] = true;
				$enabled[]        = $slug;
			}
		}
		if ( $enabled ) {
			update_site_option( 'allowedthemes', $allowed );
		}
		return $enabled;
	}

	/* -----------------------------------------------------------------
	 * Network Admin page.
	 * ----------------------------------------------------------------- */

	public function register_page() {
		add_submenu_page(
			'ecommerce-saas-manager',
			__( 'Auto Pull', 'ecommerce-saas-manager' ),
			__( 'Auto Pull', 'ecommerce-saas-manager' ),
			'manage_network',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Notice when the last run failed or a newer Manager waits
	 * on a missing token.
	 */
	public function admin_notice() {
		if ( ! current_user_can( 'manage_network' ) ) {
			return;
		}
		$settings = self::settings();
		$last     = end( $settings['log'] );
		if ( $last && ! empty( $last['error'] ) && ( time() - (int) $last['time'] ) < DAY_IN_SECONDS ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Shopeyai Auto Pull failed:', 'ecommerce-saas-manager' ) . '</strong> '
				. esc_html( $last['message'] ) . ' <a href="' . esc_url( network_admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '">'
				. esc_html__( 'Open Auto Pull', 'ecommerce-saas-manager' ) . '</a></p></div>';
		}
	}

	/**
	 * Settings save / pull now / rollback (admin-post, nonce +
	 * manage_network).
	 */
	public function handle_action() {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ecommerce-saas-manager' ) );
		}
		check_admin_referer( 'esm_auto_pull_action' );
		$action   = isset( $_POST['esm_auto_pull_action'] ) ? sanitize_key( wp_unslash( $_POST['esm_auto_pull_action'] ) ) : '';
		$settings = self::settings();
		if ( 'save' === $action ) {
			$settings['enabled']            = ! empty( $_POST['enabled'] );
			$settings['auto_enable_themes'] = ! empty( $_POST['auto_enable_themes'] );
			$token                          = isset( $_POST['token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['token'] ) ) ) : '';
			if ( ! empty( $_POST['clear_token'] ) ) {
				$settings['token'] = '';
			} elseif ( '' !== $token ) {
				$settings['token'] = $token;
			}
			self::save_settings( $settings );
			$this->flash( __( 'Auto Pull settings saved.', 'ecommerce-saas-manager' ) );
		} elseif ( 'pull' === $action ) {
			$result = $this->run( ! empty( $_POST['force'] ) );
			$this->flash( implode( ' ', $result['messages'] ) );
		} elseif ( 'rollback' === $action ) {
			$result = $this->rollback_manager();
			$this->flash( $result['message'] );
		}
		wp_safe_redirect( network_admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * One-time admin flash message.
	 *
	 * @param string $message Message.
	 */
	private function flash( $message ) {
		set_site_transient( 'esm_auto_pull_flash_' . get_current_user_id(), $message, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Render the Auto Pull status/settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_network' ) ) {
			return;
		}
		$settings   = self::settings();
		$flash      = get_site_transient( 'esm_auto_pull_flash_' . get_current_user_id() );
		$next       = wp_next_scheduled( self::CRON_HOOK );
		$token_from = defined( 'SHOPEYAI_GITHUB_TOKEN' ) && '' !== trim( (string) SHOPEYAI_GITHUB_TOKEN )
			? __( 'wp-config constant SHOPEYAI_GITHUB_TOKEN', 'ecommerce-saas-manager' )
			: ( '' !== $settings['token'] ? __( 'saved in settings below', 'ecommerce-saas-manager' ) : __( 'NOT SET — required, both repos are private', 'ecommerce-saas-manager' ) );
		$backups    = glob( $this->work_dir() . '/backup-manager-*', GLOB_ONLYDIR ) ?: array();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Auto Pull Deploy', 'ecommerce-saas-manager' ); ?></h1>
			<?php if ( $flash ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php echo esc_html( $flash ); ?></p></div>
				<?php delete_site_transient( 'esm_auto_pull_flash_' . get_current_user_id() ); ?>
			<?php endif; ?>
			<p>
				<?php
				printf(
					/* translators: 1: branch, 2: manager version, 3: token source. */
					esc_html__( 'Push to GitHub = deploy. This install follows branch %1$s. Running Manager %2$s. GitHub token: %3$s.', 'ecommerce-saas-manager' ),
					'<code>' . esc_html( self::branch() ) . '</code>',
					'<code>' . esc_html( ECOMMERCE_SAAS_MANAGER_VERSION ) . '</code>',
					esc_html( $token_from )
				);
				?>
			</p>
			<table class="widefat striped" style="max-width:900px">
				<tbody>
					<tr><th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
						<td><?php echo self::is_enabled() ? esc_html__( 'Enabled (15-minute check)', 'ecommerce-saas-manager' ) : esc_html__( 'DISABLED (kill switch / DISALLOW_FILE_MODS / toggle)', 'ecommerce-saas-manager' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Next scheduled check', 'ecommerce-saas-manager' ); ?></th>
						<td><?php echo $next ? esc_html( wp_date( 'Y-m-d H:i:s', $next ) ) : esc_html__( 'not scheduled yet (schedules on next admin load)', 'ecommerce-saas-manager' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Manager commit installed', 'ecommerce-saas-manager' ); ?></th>
						<td><code><?php echo esc_html( $settings['manager_sha'] ? substr( $settings['manager_sha'], 0, 12 ) : '—' ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'Themes commit installed', 'ecommerce-saas-manager' ); ?></th>
						<td><code><?php echo esc_html( $settings['themes_sha'] ? substr( $settings['themes_sha'], 0, 12 ) : '—' ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'Last result', 'ecommerce-saas-manager' ); ?></th>
						<td><?php echo esc_html( $settings['last_result'] ? $settings['last_result'] : '—' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Manager backups', 'ecommerce-saas-manager' ); ?></th>
						<td><?php echo esc_html( $backups ? implode( ', ', array_map( 'basename', $backups ) ) : '—' ); ?></td></tr>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:20px;max-width:900px">
				<?php wp_nonce_field( 'esm_auto_pull_action' ); ?>
				<input type="hidden" name="action" value="esm_auto_pull" />
				<h2><?php esc_html_e( 'Settings', 'ecommerce-saas-manager' ); ?></h2>
				<p><label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
					<?php esc_html_e( 'Enable auto pull (checks every 15 minutes)', 'ecommerce-saas-manager' ); ?></label></p>
				<p><label><input type="checkbox" name="auto_enable_themes" value="1" <?php checked( ! empty( $settings['auto_enable_themes'] ) ); ?> />
					<?php esc_html_e( 'Network-enable new child themes automatically (show in template selection for all users)', 'ecommerce-saas-manager' ); ?></label></p>
				<p><label><?php esc_html_e( 'GitHub token (fine-grained, Contents read-only, both repos). Leave blank to keep the saved token; the wp-config constant SHOPEYAI_GITHUB_TOKEN wins when defined.', 'ecommerce-saas-manager' ); ?><br />
					<input type="password" name="token" value="" autocomplete="off" class="regular-text" placeholder="<?php echo esc_attr( '' !== $settings['token'] ? '•••••••• (saved)' : '' ); ?>" /></label>
					<label><input type="checkbox" name="clear_token" value="1" /> <?php esc_html_e( 'Clear saved token', 'ecommerce-saas-manager' ); ?></label></p>
				<p><button class="button button-primary" name="esm_auto_pull_action" value="save"><?php esc_html_e( 'Save settings', 'ecommerce-saas-manager' ); ?></button></p>
				<h2><?php esc_html_e( 'Deploy now', 'ecommerce-saas-manager' ); ?></h2>
				<p>
					<button class="button button-primary" name="esm_auto_pull_action" value="pull"><?php esc_html_e( 'Check / pull now', 'ecommerce-saas-manager' ); ?></button>
					<label><input type="checkbox" name="force" value="1" /> <?php esc_html_e( 'Force re-download themes even if commit unchanged', 'ecommerce-saas-manager' ); ?></label>
				</p>
				<p><button class="button" name="esm_auto_pull_action" value="rollback" onclick="return confirm('<?php echo esc_js( __( 'Roll Manager back to the newest backup? Disable auto pull first or it will pull the newer version again.', 'ecommerce-saas-manager' ) ); ?>');">
					<?php esc_html_e( 'Roll back Manager to newest backup', 'ecommerce-saas-manager' ); ?></button></p>
			</form>

			<h2><?php esc_html_e( 'Recent log', 'ecommerce-saas-manager' ); ?></h2>
			<table class="widefat striped" style="max-width:900px">
				<tbody>
				<?php foreach ( array_reverse( $settings['log'] ) as $entry ) : ?>
					<tr>
						<td style="white-space:nowrap"><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $entry['time'] ) ); ?></td>
						<td><?php echo ! empty( $entry['error'] ) ? '❌' : '✅'; ?></td>
						<td><?php echo esc_html( $entry['message'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php if ( ! $settings['log'] ) : ?>
					<tr><td><?php esc_html_e( 'No runs yet.', 'ecommerce-saas-manager' ); ?></td></tr>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
