<?php
/**
 * Bundled website template packages (builder spec sections 17-19).
 *
 * Packages are copied into the plugin under templates/<id>/ (plus
 * templates/datasets/*.json and templates/registry.json) so
 * provisioning works on the server with no external fetches. The
 * saas-templates repository remains the source of truth — re-sync the
 * bundled copies whenever a package changes there.
 *
 * Every path read here is constrained to the bundled templates
 * directory; manifest-declared relative paths can never escape it.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loader for bundled template packages and sample datasets.
 */
class TemplatePackage {

	/**
	 * Absolute path of the bundled templates directory.
	 *
	 * @return string
	 */
	public static function base_dir() {
		return ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'templates/';
	}

	/**
	 * Slugs of bundled packages (directories holding a manifest).
	 *
	 * @return string[]
	 */
	public static function available_slugs() {
		$slugs = array();
		$base  = self::base_dir();
		if ( ! is_dir( $base ) ) {
			return $slugs;
		}
		$entries = scandir( $base );
		if ( ! is_array( $entries ) ) {
			return $slugs;
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			if ( is_dir( $base . $entry ) && is_file( $base . $entry . '/manifest.json' ) ) {
				$slugs[] = $entry;
			}
		}
		sort( $slugs );
		return $slugs;
	}

	/**
	 * Whether a bundled package exists for a slug.
	 *
	 * @param string $slug Template slug.
	 * @return bool
	 */
	public static function exists( $slug ) {
		$dir = self::package_dir( $slug );
		return null !== $dir && is_file( $dir . 'manifest.json' );
	}

	/**
	 * Package directory (trailing slash) or null for unsafe slugs.
	 *
	 * @param string $slug Template slug.
	 * @return string|null
	 */
	public static function package_dir( $slug ) {
		$slug = strtolower( trim( (string) $slug ) );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]*$/', $slug ) ) {
			return null;
		}
		return self::base_dir() . $slug . '/';
	}

	/**
	 * Decoded manifest for a package, or null.
	 *
	 * @param string $slug Template slug.
	 * @return array|null
	 */
	public static function manifest( $slug ) {
		$dir = self::package_dir( $slug );
		if ( null === $dir ) {
			return null;
		}
		return self::read_json_file( $dir . 'manifest.json' );
	}

	/**
	 * Palette hex map (slug => hex) from a template's bundled
	 * global-styles.json, or empty array. Source of truth for each
	 * template's own colors (demo sites + no-pattern stores).
	 *
	 * @param string $slug Template slug.
	 * @return array
	 */
	public static function palette_hex( $slug ) {
		$manifest = self::manifest( $slug );
		$relative = isset( $manifest['global_styles'] ) ? (string) $manifest['global_styles'] : 'styles/global-styles.json';
		$styles   = self::package_json( $slug, $relative );
		$hex      = array();
		if ( is_array( $styles ) && isset( $styles['settings']['color']['palette'] ) && is_array( $styles['settings']['color']['palette'] ) ) {
			foreach ( $styles['settings']['color']['palette'] as $entry ) {
				if ( isset( $entry['slug'], $entry['color'] ) ) {
					$color = sanitize_hex_color( (string) $entry['color'] );
					if ( $color ) {
						$hex[ sanitize_key( (string) $entry['slug'] ) ] = $color;
					}
				}
			}
		}
		return $hex;
	}

	/**
	 * Read a JSON file inside a package by manifest-relative path.
	 *
	 * @param string $slug Template slug.
	 * @param string $relative Relative path from the manifest.
	 * @return array|null
	 */
	public static function package_json( $slug, $relative ) {
		$path = self::package_path( $slug, $relative );
		return null === $path ? null : self::read_json_file( $path );
	}

	/**
	 * Read a text file inside a package by manifest-relative path.
	 *
	 * @param string $slug Template slug.
	 * @param string $relative Relative path from the manifest.
	 * @return string|null
	 */
	public static function package_text( $slug, $relative ) {
		$path = self::package_path( $slug, $relative );
		if ( null === $path || ! is_file( $path ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
		$contents = file_get_contents( $path );
		return false === $contents ? null : $contents;
	}

	/**
	 * Resolve a manifest-relative path safely inside the package.
	 *
	 * @param string $slug Template slug.
	 * @param string $relative Relative path.
	 * @return string|null Absolute path, or null when it escapes.
	 */
	public static function package_path( $slug, $relative ) {
		$dir = self::package_dir( $slug );
		if ( null === $dir ) {
			return null;
		}
		$relative = str_replace( '\\', '/', (string) $relative );
		if ( '' === $relative || '/' === $relative[0] || false !== strpos( $relative, '..' ) ) {
			return null;
		}
		return $dir . $relative;
	}

	/**
	 * Bundled sample dataset by ID (templates/datasets/<id>.json).
	 *
	 * @param string $dataset_id Dataset ID from the manifest.
	 * @return array|null
	 */
	public static function dataset( $dataset_id ) {
		$dataset_id = strtolower( trim( (string) $dataset_id ) );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]*$/', $dataset_id ) ) {
			return null;
		}
		return self::read_json_file( self::base_dir() . 'datasets/' . $dataset_id . '.json' );
	}

	/**
	 * Decode a JSON file; null when missing or invalid.
	 *
	 * @param string $path Absolute path.
	 * @return array|null
	 */
	private static function read_json_file( $path ) {
		if ( ! is_file( $path ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
		$contents = file_get_contents( $path );
		if ( false === $contents ) {
			return null;
		}
		$decoded = json_decode( $contents, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Substitute business placeholders in package markup/text (pure).
	 *
	 * Replaces {{business_name}}-style tokens plus the literal sample
	 * strings shipped in the packages ("Welcome to Our Store",
	 * "Your Business Name", "Your store description goes here...").
	 * Values are escaped for HTML text/attribute contexts by the
	 * caller when needed; here they are inserted as plain text into
	 * block markup, so quotes and angle brackets are neutralized.
	 *
	 * @param string $content Package markup or text.
	 * @param array  $values business_name, business_description,
	 *                       business_email, business_phone,
	 *                       business_address, website_url.
	 * @return string
	 */
	public static function substitute( $content, $values ) {
		$content = (string) $content;
		$clean   = array();
		foreach ( (array) $values as $key => $value ) {
			$clean[ $key ] = str_replace(
				array( '"', '<', '>', "\r", "\n" ),
				array( '&quot;', '&lt;', '&gt;', ' ', ' ' ),
				trim( (string) $value )
			);
		}

		$name = isset( $clean['business_name'] ) ? $clean['business_name'] : '';
		if ( '' !== $name ) {
			// Footer copyright placeholder gets the real year + name,
			// e.g. "© 2026 Fashion Modern. All rights reserved."
			$year    = ! empty( $clean['copyright_year'] ) ? (int) $clean['copyright_year'] : (int) gmdate( 'Y' );
			$content = preg_replace(
				'#©\s*(?:\d{4}\s*)?Your Business Name#u',
				'© ' . $year . ' ' . $name,
				$content
			);
			$content = str_replace(
				array( 'Welcome to Our Store', 'Welcome to Our Restaurant', 'Your Business Name' ),
				array( 'Welcome to ' . $name, 'Welcome to ' . $name, $name ),
				$content
			);
		}
		if ( ! empty( $clean['business_description'] ) ) {
			$content = str_replace(
				'Your store description goes here. Update it in Store Settings.',
				$clean['business_description'],
				$content
			);
		}

		foreach ( $clean as $key => $value ) {
			$content = str_replace( '{{' . $key . '}}', $value, $content );
		}

		return $content;
	}
}
