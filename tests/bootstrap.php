<?php
/**
 * PHPUnit bootstrap.
 *
 * Loads the Composer autoloader when present. Tests that need WordPress
 * functions are skipped unless the WP test suite is available; pure
 * unit tests (for example Logger redaction) run without WordPress.
 *
 * @package EcommerceSaasManager\Tests
 */

$autoload = dirname( __DIR__ ) . '/vendor/autoload.php';
if ( file_exists( $autoload ) ) {
	require_once $autoload;
}

// Fallback PSR-4 autoloader, mirroring the plugin bootstrap.
spl_autoload_register(
	function ( $class ) {
		$prefix = 'EcommerceSaasManager\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		if ( 0 === strpos( $relative, 'Modules/' ) ) {
			$file = dirname( __DIR__ ) . '/modules/' . substr( $relative, strlen( 'Modules/' ) ) . '.php';
		} else {
			$file = dirname( __DIR__ ) . '/includes/' . $relative . '.php';
		}
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

// Minimal ABSPATH stub so class files can load outside WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}

// Minimal translation stub so catalog definitions load outside WordPress.
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
		return $text;
	}
}

// Minimal JSON stub mirroring wp_json_encode for pure-logic tests.
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
		return json_encode( $data, $options, $depth );
	}
}
