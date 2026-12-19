<?php
/**
 * Store setup provisioning steps: theme, plugins, WooCommerce
 * initialization and onboarding-answer configuration mapping
 * (builder spec sections 08-16).
 *
 * Every method runs inside switch_to_blog() for the new store and is
 * idempotent: options are overwritten with the same values, shipping
 * zones/methods and tax rates are matched before creation, and no
 * payment secret is ever read from onboarding answers.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

use EcommerceSaasManager\Modules\Customers\CustomerSettings;
use EcommerceSaasManager\Modules\Customers\CustomerTables;
use EcommerceSaasManager\Modules\Design\ColorPatterns;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce / store configuration steps.
 */
trait StoreSetupTrait {

	/**
	 * One onboarding answer with a default.
	 *
	 * @param array  $ctx Provisioning context.
	 * @param string $key Field name.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private function answer( $ctx, $key, $default = '' ) {
		return isset( $ctx['answers'][ $key ] ) && '' !== $ctx['answers'][ $key ]
			? $ctx['answers'][ $key ]
			: $default;
	}

	/**
	 * Boolean onboarding answer.
	 *
	 * @param array  $ctx Provisioning context.
	 * @param string $key Field name.
	 * @param bool   $default Default value.
	 * @return bool
	 */
	private function bool_answer( $ctx, $key, $default = false ) {
		if ( ! isset( $ctx['answers'][ $key ] ) || '' === $ctx['answers'][ $key ] ) {
			return (bool) $default;
		}
		$value = $ctx['answers'][ $key ];
		if ( is_bool( $value ) ) {
			return $value;
		}
		return in_array( strtolower( (string) $value ), array( '1', 'yes', 'true', 'on' ), true );
	}

	/**
	 * Registration for the store being provisioned: live user
	 * stores on (captcha popup), template demo sites off.
	 *
	 * @param array $ctx Provisioning context.
	 * @return bool
	 */
	private function registration_allowed_ctx( $ctx ) {
		if ( '' !== trim( (string) $this->answer( $ctx, 'demo_template', '' ) ) ) {
			return false;
		}
		return $this->bool_answer( $ctx, 'allow_registration', true );
	}

	/**
	 * List onboarding answer (array, JSON string, or CSV string).
	 *
	 * @param array  $ctx Provisioning context.
	 * @param string $key Field name.
	 * @return string[]
	 */
	private function list_answer( $ctx, $key ) {
		$value = isset( $ctx['answers'][ $key ] ) ? $ctx['answers'][ $key ] : array();
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : explode( ',', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$list = array();
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$list[] = sanitize_key( (string) $item );
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Repeater onboarding answer as a list of row arrays.
	 *
	 * @param array  $ctx Provisioning context.
	 * @param string $key Field name.
	 * @return array[]
	 */
	private function repeater_answer( $ctx, $key ) {
		$value = isset( $ctx['answers'][ $key ] ) ? $ctx['answers'][ $key ] : array();
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		// A single associative row is treated as a one-row repeater.
		if ( $value && ! isset( $value[0] ) ) {
			$value = array( $value );
		}
		$rows = array();
		foreach ( $value as $row ) {
			if ( is_array( $row ) ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Step: initialize the independent customer tables.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When tables cannot be created.
	 */
	private function step_initialize_customer_tables( &$ctx ) {
		if ( ! CustomerTables::install( (int) $ctx['blog_id'] ) ) {
			throw new \RuntimeException( __( 'Customer tables could not be created for the new website.', 'ecommerce-saas-manager' ) );
		}
		return array( 'schema_version' => CustomerTables::SCHEMA_VERSION );
	}

	/**
	 * Step: activate the template's child theme.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When the theme is not installed.
	 */
	private function step_activate_theme( &$ctx ) {
		// Every website-type template maps to its own child theme of
		// Storefront (manifest "theme", see
		// WebsiteTypeCatalog::child_theme_slug()), selectable in
		// onboarding and Appearance > Themes; the template demo site
		// runs the same child theme. Fall back to Storefront if the
		// child theme is not installed yet (deploy order safety).
		$stylesheet = 'saas-storefront';
		$mapped     = isset( $ctx['manifest']['theme'] ) ? sanitize_title( (string) $ctx['manifest']['theme'] ) : '';
		if ( in_array( $mapped, WebsiteTypeCatalog::owner_theme_slugs(), true ) ) {
			$candidate = wp_get_theme( $mapped );
			if ( $candidate && $candidate->exists() ) {
				$stylesheet = $mapped;
			}
		}
		$theme = wp_get_theme( $stylesheet );
		if ( ! $theme || ! $theme->exists() ) {
			throw new \RuntimeException( __( 'The saas-storefront theme is not installed on the network.', 'ecommerce-saas-manager' ) );
		}

		// Make sure Storefront + every website-type child theme are
		// network-enabled in multisite (allowedthemes is a
		// network/site option, not per-blog), so owners can select
		// any of them in Appearance > Themes.
		if ( is_multisite() ) {
			$allowed = get_site_option( 'allowedthemes', array() );
			if ( ! is_array( $allowed ) ) {
				$allowed = array();
			}
			$changed = false;
			foreach ( WebsiteTypeCatalog::owner_theme_slugs() as $slug ) {
				$candidate = wp_get_theme( $slug );
				if ( $candidate && $candidate->exists() && empty( $allowed[ $slug ] ) ) {
					$allowed[ $slug ] = true;
					$changed          = true;
				}
			}
			if ( $changed ) {
				update_site_option( 'allowedthemes', $allowed );
			}
		}

		if ( get_stylesheet() !== $stylesheet ) {
			switch_theme( $stylesheet );
		}

		return array( 'theme' => $stylesheet, 'version' => (string) $theme->get( 'Version' ) );
	}

	/**
	 * Find an installed plugin basename by its directory slug.
	 *
	 * @param string $slug Plugin directory slug.
	 * @return string|null Basename like "woocommerce/woocommerce.php".
	 */
	private function find_plugin_basename( $slug ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $basename ) {
			if ( 0 === strpos( $basename, $slug . '/' ) || $basename === $slug . '.php' ) {
				return $basename;
			}
		}
		return null;
	}

	/**
	 * Step: activate required plugins for this site only.
	 *
	 * WooCommerce and the shared blocks plugin are activated per site;
	 * the SaaS Manager itself is network-active. Owners can never
	 * install arbitrary plugins (spec section 55).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When a required plugin is missing.
	 */
	private function step_activate_plugins( &$ctx ) {
		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$required = array( 'woocommerce', 'saas-ecommerce-blocks' );
		$manifest = isset( $ctx['manifest']['required_plugins'] ) && is_array( $ctx['manifest']['required_plugins'] )
			? $ctx['manifest']['required_plugins']
			: array();
		foreach ( $manifest as $slug ) {
			$slug = sanitize_key( (string) $slug );
			// The manager is network-active; never per-site activate it.
			if ( $slug && 'ecommerce-saas-manager' !== $slug && 'saas-manager' !== $slug ) {
				$required[] = $slug;
			}
		}
		$required = array_values( array_unique( $required ) );

		$activated = array();
		foreach ( $required as $slug ) {
			$basename = $this->find_plugin_basename( $slug );
			if ( null === $basename ) {
				throw new \RuntimeException(
					sprintf(
						/* translators: %s: plugin slug. */
						__( 'Required plugin "%s" is not installed on the network.', 'ecommerce-saas-manager' ),
						$slug
					)
				);
			}
			if ( is_plugin_active_for_network( $basename ) ) {
				$activated[] = $basename . ' (network)';
				continue;
			}
			if ( ! is_plugin_active( $basename ) ) {
				$result = activate_plugin( $basename, '', false, true );
				if ( is_wp_error( $result ) ) {
					throw new \RuntimeException( $result->get_error_message() );
				}
			}
			$activated[] = $basename;
		}

		// Google for WooCommerce (Google Merchant / Listings & Ads)
		// cannot be network-activated because WooCommerce is active
		// per store only, so activate it per new store here, after
		// WooCommerce above. Optional: a missing/failed Google plugin
		// must never fail store provisioning; each owner then connects
		// their own Google Merchant Center account from Marketing.
		$google_basename = $this->find_plugin_basename( 'google-listings-and-ads' );
		if ( null !== $google_basename ) {
			try {
				if ( is_plugin_active_for_network( $google_basename ) ) {
					$activated[] = $google_basename . ' (network)';
				} elseif ( is_plugin_active( $google_basename ) ) {
					$activated[] = $google_basename;
				} else {
					$result = activate_plugin( $google_basename, '', false, false );
					if ( is_wp_error( $result ) ) {
						$activated[] = $google_basename . ' (activation failed: ' . $result->get_error_message() . ')';
					} else {
						$activated[] = $google_basename;
					}
				}
				if ( is_plugin_active( $google_basename ) || is_plugin_active_for_network( $google_basename ) ) {
					update_option( 'esm_google_woo_autoactivated', time() );
				}
			} catch ( \Throwable $e ) {
				$activated[] = $google_basename . ' (activation failed: ' . $e->getMessage() . ')';
			}
		}

		return array( 'plugins' => $activated );
	}

	/**
	 * Step: initialize WooCommerce (tables, HPOS, default pages).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When WooCommerce cannot initialize.
	 */
	private function step_initialize_woocommerce( &$ctx ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			// The plugin was just activated in this request; load it so
			// its install routines are available without a second run.
			$basename = $this->find_plugin_basename( 'woocommerce' );
			if ( $basename && file_exists( WP_PLUGIN_DIR . '/' . $basename ) ) {
				include_once WP_PLUGIN_DIR . '/' . $basename;
			}
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			throw new \RuntimeException( __( 'WooCommerce could not be loaded after activation.', 'ecommerce-saas-manager' ) );
		}

		// HPOS (custom order tables) on before install creates tables.
		update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'yes' );

		if ( class_exists( 'WC_Install' ) ) {
			\WC_Install::install();
			if ( method_exists( 'WC_Install', 'create_pages' ) ) {
				\WC_Install::create_pages();
			}
		}

		// Mark the setup wizard complete; onboarding already answered it.
		update_option( 'woocommerce_onboarding_profile', array( 'completed' => true ) );
		delete_transient( '_wc_activation_redirect' );

		return array(
			'woocommerce_version' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'hpos'                => 'yes',
		);
	}

	/**
	 * Business information values shared by several steps.
	 *
	 * @param array $ctx Provisioning context.
	 * @return array
	 */
	private function business_values( $ctx ) {
		$name = sanitize_text_field( (string) $this->answer( $ctx, 'business_name', $ctx['store']->name ) );
		return array(
			'business_name'        => $name,
			'legal_business_name'  => sanitize_text_field( (string) $this->answer( $ctx, 'legal_business_name', $name ) ),
			'business_description' => sanitize_textarea_field( (string) $this->answer( $ctx, 'business_description', '' ) ),
			'business_email'       => sanitize_email( (string) $this->answer( $ctx, 'business_email', '' ) ),
			'support_email'        => sanitize_email( (string) $this->answer( $ctx, 'support_email', '' ) ),
			'business_phone'       => sanitize_text_field( (string) $this->answer( $ctx, 'business_phone', '' ) ),
			'whatsapp_number'      => sanitize_text_field( (string) $this->answer( $ctx, 'whatsapp_number', '' ) ),
			'business_country'     => strtoupper( sanitize_text_field( (string) $this->answer( $ctx, 'business_country', 'US' ) ) ),
			'business_state'       => sanitize_text_field( (string) $this->answer( $ctx, 'business_state', '' ) ),
			'business_city'        => sanitize_text_field( (string) $this->answer( $ctx, 'business_city', '' ) ),
			'business_address'     => sanitize_text_field( (string) $this->answer( $ctx, 'business_address', '' ) ),
			'business_address_2'   => sanitize_text_field( (string) $this->answer( $ctx, 'business_address_2', '' ) ),
			'business_postcode'    => sanitize_text_field( (string) $this->answer( $ctx, 'business_postcode', '' ) ),
			'business_timezone'    => sanitize_text_field( (string) $this->answer( $ctx, 'business_timezone', '' ) ),
			'business_hours'       => $this->answer( $ctx, 'business_hours', '' ),
			'website_url'          => get_site_url( (int) $ctx['blog_id'], '/' ),
		);
	}

	/**
	 * Normalize a state/province for WooCommerce default country.
	 * Full US state names become their 2-letter code; other values
	 * keep a short alphanumeric code. Empty stays empty (old stores).
	 */
	private function normalize_state_code( $state, $country = 'US' ) {
		$state = trim( (string) $state );
		if ( '' === $state ) {
			return '';
		}
		if ( 'US' === strtoupper( (string) $country ) ) {
			$names = array(
				'alabama' => 'AL', 'alaska' => 'AK', 'arizona' => 'AZ', 'arkansas' => 'AR',
				'california' => 'CA', 'colorado' => 'CO', 'connecticut' => 'CT', 'delaware' => 'DE',
				'florida' => 'FL', 'georgia' => 'GA', 'hawaii' => 'HI', 'idaho' => 'ID',
				'illinois' => 'IL', 'indiana' => 'IN', 'iowa' => 'IA', 'kansas' => 'KS',
				'kentucky' => 'KY', 'louisiana' => 'LA', 'maine' => 'ME', 'maryland' => 'MD',
				'massachusetts' => 'MA', 'michigan' => 'MI', 'minnesota' => 'MN', 'mississippi' => 'MS',
				'missouri' => 'MO', 'montana' => 'MT', 'nebraska' => 'NE', 'nevada' => 'NV',
				'new hampshire' => 'NH', 'new jersey' => 'NJ', 'new mexico' => 'NM', 'new york' => 'NY',
				'north carolina' => 'NC', 'north dakota' => 'ND', 'ohio' => 'OH', 'oklahoma' => 'OK',
				'oregon' => 'OR', 'pennsylvania' => 'PA', 'rhode island' => 'RI', 'south carolina' => 'SC',
				'south dakota' => 'SD', 'tennessee' => 'TN', 'texas' => 'TX', 'utah' => 'UT',
				'vermont' => 'VT', 'virginia' => 'VA', 'washington' => 'WA', 'west virginia' => 'WV',
				'wisconsin' => 'WI', 'wyoming' => 'WY', 'district of columbia' => 'DC',
			);
			$key = strtolower( preg_replace( '/\s+/', ' ', $state ) );
			if ( isset( $names[ $key ] ) ) {
				return $names[ $key ];
			}
		}
		return strtoupper( substr( preg_replace( '/[^A-Za-z0-9]/', '', $state ), 0, 10 ) );
	}

	/**
	 * Step: apply business information (spec section 08).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_apply_business_information( &$ctx ) {
		$business = $this->business_values( $ctx );

		update_option( 'blogname', $business['business_name'] );
		if ( '' !== $business['business_description'] ) {
			update_option( 'blogdescription', $business['business_description'] );
		}
		$admin_email = $business['support_email'] ? $business['support_email'] : $business['business_email'];
		if ( $admin_email ) {
			update_option( 'admin_email', $admin_email );
		}
		if ( $business['business_timezone'] && in_array( $business['business_timezone'], timezone_identifiers_list(), true ) ) {
			update_option( 'timezone_string', $business['business_timezone'] );
		}

		$social = array();
		foreach ( array( 'facebook', 'instagram', 'x', 'tiktok', 'youtube', 'linkedin' ) as $network ) {
			$url = esc_url_raw( (string) $this->answer( $ctx, $network . '_url', '' ) );
			if ( $url ) {
				$social[ $network . '_url' ] = $url;
				// Read by the Social Links block in header + footer.
				update_option( 'saas_social_' . $network, $url );
			}
		}

		$record = array_merge(
			$business,
			array(
				'social'            => $social,
				'website_language'  => sanitize_text_field( (string) $this->answer( $ctx, 'website_language', 'en_US' ) ),
				'restaurant'        => array(
					'hours'                  => $this->answer( $ctx, 'restaurant_hours', '' ),
					'pickup_available'       => $this->bool_answer( $ctx, 'pickup_available' ),
					'local_delivery'         => $this->bool_answer( $ctx, 'local_delivery_available' ),
					'delivery_radius'        => $this->answer( $ctx, 'delivery_radius', '' ),
					'minimum_order'          => $this->answer( $ctx, 'minimum_order', '' ),
					'preparation_time'       => $this->answer( $ctx, 'preparation_time', '' ),
					'dine_in_available'      => $this->bool_answer( $ctx, 'dine_in_available' ),
					'catering_available'     => $this->bool_answer( $ctx, 'catering_available' ),
				),
				'product_types'     => $this->list_answer( $ctx, 'product_types' ),
				'download_limit'    => $this->answer( $ctx, 'download_limit', '' ),
				'download_expiry'   => $this->answer( $ctx, 'download_expiry_days', '' ),
			)
		);
		update_option( 'ecommerce_saas_manager_business_info', $record );

		// Options read by the shared business blocks.
		update_option( 'saas_business_phone', $business['business_phone'] );
		update_option( 'saas_business_email', $business['business_email'] );
		update_option(
			'saas_business_address',
			trim( implode( ', ', array_filter( array( $business['business_address'], $business['business_city'], $business['business_state'], $business['business_postcode'], $business['business_country'] ) ) ) )
		);
		if ( is_string( $business['business_hours'] ) && '' !== $business['business_hours'] ) {
			update_option( 'saas_business_hours', sanitize_textarea_field( $business['business_hours'] ) );
		}

		// Onboarding logo upload (optional): import into this store's
		// media library, set header logo + Site Logo option, and use as
		// favicon when square-ish. No logo = business-name text logo
		// in the header (site title), the theme default.
		$logo_id   = absint( $this->answer( $ctx, 'business_logo', 0 ) );
		$logo_data = (string) $this->answer( $ctx, 'business_logo_data', '' );
		if ( '' !== $logo_data && preg_match( '#^data:image/(png|jpeg|webp|gif);base64,(.+)$#s', $logo_data, $logo_match ) ) {
			$logo_bytes = base64_decode( $logo_match[2], true );
			$logo_info  = false !== $logo_bytes ? @getimagesizefromstring( $logo_bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid uploads skipped.
			if ( false !== $logo_bytes && strlen( $logo_bytes ) <= 2 * 1024 * 1024 && $logo_info && 'image/' . $logo_match[1] === $logo_info['mime'] ) {
				$ext       = 'jpeg' === $logo_match[1] ? 'jpg' : $logo_match[1];
				$logo_name = sanitize_file_name( (string) $this->answer( $ctx, 'business_logo_name', '' ) );
				if ( '' === $logo_name || false === strpos( $logo_name, '.' ) ) {
					$logo_name = sanitize_title( $business['business_name'] ) . '-logo.' . $ext;
				}
				$upload = wp_upload_bits( $logo_name, null, $logo_bytes );
				if ( empty( $upload['error'] ) && ! empty( $upload['file'] ) ) {
					$attachment_id = wp_insert_attachment(
						array(
							'post_mime_type' => $logo_info['mime'],
							'post_title'     => $business['business_name'] . ' logo',
							'post_status'    => 'inherit',
						),
						$upload['file']
					);
					if ( $attachment_id && ! is_wp_error( $attachment_id ) ) {
						require_once ABSPATH . 'wp-admin/includes/image.php';
						wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
						$logo_id = (int) $attachment_id;
						$ratio   = $logo_info[1] > 0 ? $logo_info[0] / $logo_info[1] : 0;
						if ( $ratio >= 0.8 && $ratio <= 1.25 ) {
							update_option( 'site_icon', $logo_id );
						}
					}
				}
			}
		}
		if ( $logo_id > 0 && 'attachment' === get_post_type( $logo_id ) ) {
			set_theme_mod( 'custom_logo', $logo_id );
			update_option( 'myecommercey_site_logo', $logo_id );
		}
		$favicon_id = absint( $this->answer( $ctx, 'business_favicon', 0 ) );
		if ( $favicon_id > 0 && 'attachment' === get_post_type( $favicon_id ) ) {
			update_option( 'site_icon', $favicon_id );
		}

		return array( 'business_name' => $business['business_name'] );
	}

	/**
	 * Step: map answers to native WooCommerce store options (§09).
	 *
	 * Only known-safe option names are written; values are validated
	 * against allow-lists before saving.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_configure_store_settings( &$ctx ) {
		$business = $this->business_values( $ctx );
		$settings = isset( $ctx['package_settings'] ) && is_array( $ctx['package_settings'] ) ? $ctx['package_settings'] : array();

		$country = preg_match( '/^[A-Z]{2}$/', $business['business_country'] ) ? $business['business_country'] : 'US';
		$state   = $this->normalize_state_code( $business['business_state'], $country );

		$currency = strtoupper( sanitize_text_field( (string) $this->answer( $ctx, 'store_currency', isset( $settings['currency'] ) ? $settings['currency'] : 'USD' ) ) );
		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			$currency = 'USD';
		}
		$currency_pos = sanitize_key( (string) $this->answer( $ctx, 'currency_position', 'left' ) );
		if ( ! in_array( $currency_pos, array( 'left', 'right', 'left_space', 'right_space' ), true ) ) {
			$currency_pos = 'left';
		}
		$weight_unit = sanitize_key( (string) $this->answer( $ctx, 'weight_unit', 'lbs' ) );
		if ( ! in_array( $weight_unit, array( 'lbs', 'kg', 'oz', 'g' ), true ) ) {
			$weight_unit = 'lbs';
		}
		$dimension_unit = sanitize_key( (string) $this->answer( $ctx, 'dimension_unit', 'in' ) );
		if ( ! in_array( $dimension_unit, array( 'in', 'cm', 'm', 'mm', 'yd' ), true ) ) {
			$dimension_unit = 'in';
		}

		$options = array(
			'woocommerce_store_address'                        => $business['business_address'],
			'woocommerce_store_address_2'                      => $business['business_address_2'],
			'woocommerce_store_city'                           => $business['business_city'],
			'woocommerce_default_country'                      => $state ? $country . ':' . $state : $country,
			'woocommerce_store_postcode'                       => $business['business_postcode'],
			'woocommerce_currency'                             => $currency,
			'woocommerce_currency_pos'                         => $currency_pos,
			'woocommerce_price_num_decimals'                   => max( 0, min( 4, (int) $this->answer( $ctx, 'price_decimals', 2 ) ) ),
			'woocommerce_price_decimal_sep'                    => '.',
			'woocommerce_price_thousand_sep'                   => ',',
			'woocommerce_weight_unit'                          => $weight_unit,
			'woocommerce_dimension_unit'                       => $dimension_unit,
			'woocommerce_manage_stock'                         => $this->bool_answer( $ctx, 'manage_stock', true ) ? 'yes' : 'no',
			'woocommerce_enable_coupons'                       => $this->bool_answer( $ctx, 'enable_coupons', true ) ? 'yes' : 'no',
			'woocommerce_enable_reviews'                       => $this->bool_answer( $ctx, 'enable_reviews', true ) ? 'yes' : 'no',
			'woocommerce_enable_guest_checkout'                => $this->bool_answer( $ctx, 'allow_guest_checkout', true ) ? 'yes' : 'no',
			'woocommerce_enable_signup_and_login_from_checkout' => $this->registration_allowed_ctx( $ctx ) ? 'yes' : 'no',
			'woocommerce_enable_myaccount_registration'         => $this->registration_allowed_ctx( $ctx ) ? 'yes' : 'no',
			// Customers choose their own username + password at
			// registration. WooCommerce defaults generate both and
			// email the password, which locks customers out after
			// logout while platform SMTP is not configured.
			'woocommerce_registration_generate_username'       => 'no',
			'woocommerce_registration_generate_password'       => 'no',
			// Stores auto-activate after sign-up, so WooCommerce's own
			// coming-soon mode (default ON for fresh installs since
			// WooCommerce 9.6, store pages only) must be off or /shop/
			// shows Woo's holding page on a live store. Preview stores
			// stay protected by the platform coming-soon guard.
			'woocommerce_coming_soon'                          => 'no',
			'woocommerce_default_customer_address'             => 'geolocation',
		);

		foreach ( $options as $option => $value ) {
			update_option( $option, $value );
		}

		return array( 'currency' => $currency, 'country' => $country );
	}

	/**
	 * Step: selling + shipping locations (spec section 10).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_configure_selling_locations( &$ctx ) {
		$business = $this->business_values( $ctx );
		$country  = preg_match( '/^[A-Z]{2}$/', $business['business_country'] ) ? $business['business_country'] : 'US';
		$selling  = sanitize_key( (string) $this->answer( $ctx, 'selling_locations', 'country' ) );
		$delivery = $this->list_answer( $ctx, 'delivery_areas' );

		if ( 'worldwide' === $selling ) {
			update_option( 'woocommerce_allowed_countries', 'all' );
			update_option( 'woocommerce_specific_allowed_countries', array() );
		} elseif ( 'countries' === $selling ) {
			$countries = array();
			foreach ( $this->list_answer( $ctx, 'selling_countries' ) as $code ) {
				$code = strtoupper( $code );
				if ( preg_match( '/^[A-Z]{2}$/', $code ) ) {
					$countries[] = $code;
				}
			}
			update_option( 'woocommerce_allowed_countries', 'specific' );
			update_option( 'woocommerce_specific_allowed_countries', $countries ? $countries : array( $country ) );
		} else {
			// Local city / ZIP / cities / states / entire country all
			// sell from the store country; finer restrictions are kept
			// in the delivery settings record below.
			update_option( 'woocommerce_allowed_countries', 'specific' );
			update_option( 'woocommerce_specific_allowed_countries', array( $country ) );
		}

		if ( in_array( 'international', $delivery, true ) ) {
			update_option( 'woocommerce_ship_to_countries', 'all' );
			update_option( 'woocommerce_specific_ship_to_countries', array() );
		} elseif ( in_array( 'none', $delivery, true ) && 1 === count( $delivery ) ) {
			update_option( 'woocommerce_ship_to_countries', 'disabled' );
		} else {
			update_option( 'woocommerce_ship_to_countries', 'specific' );
			update_option( 'woocommerce_specific_ship_to_countries', array( $country ) );
		}

		update_option(
			'ecommerce_saas_manager_delivery_settings',
			array(
				'selling_locations'       => $selling,
				'delivery_areas'          => $delivery,
				'delivery_radius'         => $this->answer( $ctx, 'delivery_radius', '' ),
				'minimum_order'           => $this->answer( $ctx, 'minimum_order', '' ),
				'pickup_available'        => $this->bool_answer( $ctx, 'pickup_available' ),
				'local_delivery'          => $this->bool_answer( $ctx, 'local_delivery_available' ),
				'pickup_instructions'     => sanitize_textarea_field( (string) $this->answer( $ctx, 'pickup_instructions', '' ) ),
				'local_delivery_charge'   => $this->answer( $ctx, 'local_delivery_charge', '' ),
				'local_delivery_free_min' => $this->answer( $ctx, 'local_delivery_free_threshold', '' ),
			)
		);

		return array( 'selling_locations' => $selling, 'delivery_areas' => $delivery );
	}

	/**
	 * Find or create the default SaaS shipping zone.
	 *
	 * @param array $ctx Provisioning context.
	 * @return \WC_Shipping_Zone|null
	 */
	private function default_shipping_zone( $ctx ) {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return null;
		}
		$business = $this->business_values( $ctx );
		$country  = preg_match( '/^[A-Z]{2}$/', $business['business_country'] ) ? $business['business_country'] : 'US';
		$name     = __( 'Default Zone', 'ecommerce-saas-manager' );

		foreach ( \WC_Shipping_Zones::get_zones() as $zone_data ) {
			if ( isset( $zone_data['zone_name'] ) && $name === $zone_data['zone_name'] ) {
				return new \WC_Shipping_Zone( (int) $zone_data['zone_id'] );
			}
		}

		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( $name );
		$zone->set_zone_order( 1 );
		// Zone covers the selling countries chosen at sign-up.
		$selling   = sanitize_key( (string) $this->answer( $ctx, 'selling_locations', 'country' ) );
		$countries = array( $country );
		if ( 'countries' === $selling ) {
			$chosen = array();
			foreach ( $this->list_answer( $ctx, 'selling_countries' ) as $code ) {
				$code = strtoupper( (string) $code );
				if ( preg_match( '/^[A-Z]{2}$/', $code ) ) {
					$chosen[] = $code;
				}
			}
			if ( $chosen ) {
				$countries = $chosen;
			}
		} elseif ( 'worldwide' === $selling && function_exists( 'WC' ) && WC()->countries ) {
			$countries = array_keys( WC()->countries->get_countries() );
		}
		$locations = array();
		foreach ( $countries as $code ) {
			$locations[] = array(
				'code' => $code,
				'type' => 'country',
			);
		}
		$state = $this->normalize_state_code( $business['business_state'], $country );
		if ( $state ) {
			$locations[] = array(
				'code' => $country . ':' . $state,
				'type' => 'state',
			);
		}
		$zone->set_locations( $locations );
		$zone->save();

		return $zone;
	}

	/**
	 * Add a shipping method instance to a zone when missing, then
	 * write its instance settings. Matched by method + title so
	 * re-runs never duplicate instances.
	 *
	 * @param \WC_Shipping_Zone $zone Zone.
	 * @param string            $method_id WooCommerce method ID.
	 * @param string            $title Instance title.
	 * @param array             $settings Instance settings.
	 * @return int Instance ID (0 when unavailable).
	 */
	private function ensure_shipping_method( $zone, $method_id, $title, $settings ) {
		$instance_id = 0;
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( $method->id === $method_id && $method->get_title() === $title ) {
				$instance_id = (int) $method->get_instance_id();
				break;
			}
		}
		if ( ! $instance_id ) {
			$instance_id = (int) $zone->add_shipping_method( $method_id );
		}
		if ( $instance_id > 0 ) {
			$option   = 'woocommerce_' . $method_id . '_' . $instance_id . '_settings';
			$existing = get_option( $option, array() );
			$merged   = array_merge( is_array( $existing ) ? $existing : array(), $settings, array( 'title' => $title ) );
			update_option( $option, $merged );
		}
		return $instance_id;
	}

	/**
	 * Step: shipping zones + methods (spec section 12).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_configure_shipping( &$ctx ) {
		$methods = $this->list_answer( $ctx, 'shipping_methods' );
		if ( ! $methods ) {
			$methods = array( 'free_shipping' );
		}
		if ( in_array( 'none', $methods, true ) ) {
			update_option( 'ecommerce_saas_manager_shipping_methods', array( 'none' ) );
			return array( 'methods' => array( 'none' ) );
		}

		$zone = $this->default_shipping_zone( $ctx );
		if ( ! $zone ) {
			return array( 'methods' => $methods, 'warning' => 'shipping zone API unavailable' );
		}

		// Extra zones from the onboarding repeater.
		foreach ( $this->repeater_answer( $ctx, 'shipping_zones' ) as $row ) {
			$zone_name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			if ( '' === $zone_name || ! class_exists( 'WC_Shipping_Zones' ) ) {
				continue;
			}
			$exists = false;
			foreach ( \WC_Shipping_Zones::get_zones() as $zone_data ) {
				if ( isset( $zone_data['zone_name'] ) && $zone_name === $zone_data['zone_name'] ) {
					$exists = true;
					break;
				}
			}
			if ( ! $exists ) {
				$extra = new \WC_Shipping_Zone();
				$extra->set_zone_name( $zone_name );
				$locations = array();
				if ( ! empty( $row['country'] ) && preg_match( '/^[A-Za-z]{2}$/', (string) $row['country'] ) ) {
					$locations[] = array(
						'code' => strtoupper( (string) $row['country'] ),
						'type' => 'country',
					);
				}
				if ( ! empty( $row['postcode'] ) ) {
					$locations[] = array(
						'code' => sanitize_text_field( (string) $row['postcode'] ),
						'type' => 'postcode',
					);
				}
				if ( $locations ) {
					$extra->set_locations( $locations );
				}
				$extra->save();
			}
		}

		$created = array();
		if ( in_array( 'flat_rate', $methods, true ) ) {
			$cost = $this->answer( $ctx, 'flat_rate_cost', '0' );
			$id   = $this->ensure_shipping_method(
				$zone,
				'flat_rate',
				__( 'Flat Rate', 'ecommerce-saas-manager' ),
				array(
					'enabled'    => 'yes',
					'cost'       => is_numeric( $cost ) ? (string) max( 0, (float) $cost ) : '0',
					'tax_status' => 'taxable',
				)
			);
			$created['flat_rate'] = $id;
		}
		if ( in_array( 'free_shipping', $methods, true ) ) {
			$minimum   = $this->answer( $ctx, 'free_shipping_minimum', '' );
			$requires  = $this->bool_answer( $ctx, 'free_shipping_requires_coupon' );
			$has_min   = is_numeric( $minimum ) && (float) $minimum > 0;
			$created['free_shipping'] = $this->ensure_shipping_method(
				$zone,
				'free_shipping',
				__( 'Free Shipping', 'ecommerce-saas-manager' ),
				array(
					'enabled'    => 'yes',
					'requires'   => $requires && $has_min ? 'both' : ( $requires ? 'coupon' : ( $has_min ? 'min_amount' : '' ) ),
					'min_amount' => $has_min ? (string) (float) $minimum : '0',
				)
			);
		}
		if ( in_array( 'local_pickup', $methods, true ) ) {
			$created['local_pickup'] = $this->ensure_shipping_method(
				$zone,
				'local_pickup',
				__( 'Local Pickup', 'ecommerce-saas-manager' ),
				array(
					'enabled'    => 'yes',
					'cost'       => '0',
					'tax_status' => 'none',
				)
			);
		}
		if ( in_array( 'local_delivery', $methods, true ) ) {
			// WooCommerce core has no radius local-delivery method; a
			// titled flat-rate instance carries the charge while the
			// radius/minimum rules live in delivery settings.
			$charge = $this->answer( $ctx, 'local_delivery_charge', '0' );
			$created['local_delivery'] = $this->ensure_shipping_method(
				$zone,
				'flat_rate',
				__( 'Local Delivery', 'ecommerce-saas-manager' ),
				array(
					'enabled'    => 'yes',
					'cost'       => is_numeric( $charge ) ? (string) max( 0, (float) $charge ) : '0',
					'tax_status' => 'taxable',
				)
			);
		}
		if ( in_array( 'carrier', $methods, true ) ) {
			// Carrier-calculated shipping needs an approved carrier
			// extension + merchant credentials; record the intent only.
			update_option( 'ecommerce_saas_manager_carrier_shipping_requested', 'yes' );
			$created['carrier'] = 'pending_extension';
		}

		update_option( 'ecommerce_saas_manager_shipping_methods', $methods );

		return array( 'zone_id' => $zone->get_id(), 'methods' => $created );
	}

	/**
	 * Step: tax settings + manual rates (spec section 13).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_configure_taxes( &$ctx ) {
		$mode = sanitize_key( (string) $this->answer( $ctx, 'tax_mode', 'later' ) );
		if ( ! in_array( $mode, array( 'manual', 'automatic', 'later', 'exempt' ), true ) ) {
			$mode = 'later';
		}

		update_option( 'ecommerce_saas_manager_tax_mode', $mode );
		// The merchant must confirm tax configuration before live
		// checkout (spec section 13); publishing checks this flag.
		update_option( 'ecommerce_saas_manager_tax_confirmed', 'no' );

		if ( 'exempt' === $mode || 'later' === $mode ) {
			update_option( 'woocommerce_calc_taxes', 'no' );
			return array( 'tax_mode' => $mode, 'rates' => 0 );
		}

		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_prices_include_tax', $this->bool_answer( $ctx, 'prices_include_tax' ) ? 'yes' : 'no' );
		$based_on = sanitize_key( (string) $this->answer( $ctx, 'tax_based_on', 'shipping' ) );
		if ( ! in_array( $based_on, array( 'shipping', 'billing', 'base' ), true ) ) {
			$based_on = 'shipping';
		}
		update_option( 'woocommerce_tax_based_on', $based_on );
		update_option( 'woocommerce_tax_display_shop', $this->bool_answer( $ctx, 'prices_include_tax' ) ? 'incl' : 'excl' );
		update_option( 'woocommerce_tax_display_cart', $this->bool_answer( $ctx, 'prices_include_tax' ) ? 'incl' : 'excl' );
		update_option( 'woocommerce_shipping_tax_class', '' );

		$inserted = 0;
		if ( 'manual' === $mode && class_exists( 'WC_Tax' ) ) {
			$business = $this->business_values( $ctx );
			$existing = array();
			foreach ( \WC_Tax::get_rates_for_tax_class( '' ) as $rate ) {
				$existing[] = strtolower(
					implode(
						'|',
						array(
							isset( $rate->tax_rate_country ) ? $rate->tax_rate_country : '',
							isset( $rate->tax_rate_state ) ? $rate->tax_rate_state : '',
							isset( $rate->tax_rate ) ? $rate->tax_rate : '',
							isset( $rate->tax_rate_name ) ? $rate->tax_rate_name : '',
						)
					)
				);
			}
			foreach ( $this->repeater_answer( $ctx, 'tax_rates' ) as $row ) {
				$rate_value = isset( $row['rate'] ) && is_numeric( $row['rate'] ) ? (float) $row['rate'] : null;
				if ( null === $rate_value || $rate_value < 0 || $rate_value > 100 ) {
					continue;
				}
				$country = isset( $row['country'] ) && preg_match( '/^[A-Za-z]{2}$/', (string) $row['country'] )
					? strtoupper( (string) $row['country'] )
					: $business['business_country'];
				$state   = isset( $row['state'] ) ? strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $row['state'] ), 0, 10 ) ) : '';
				$name    = isset( $row['name'] ) ? sanitize_text_field( (string) $row['name'] ) : __( 'Tax', 'ecommerce-saas-manager' );
				$key     = strtolower( implode( '|', array( $country, $state, number_format( $rate_value, 4, '.', '' ), $name ) ) );
				if ( in_array( $key, $existing, true ) ) {
					continue;
				}
				$rate_id = \WC_Tax::_insert_tax_rate(
					array(
						'tax_rate_country'  => $country,
						'tax_rate_state'    => $state,
						'tax_rate'          => number_format( $rate_value, 4, '.', '' ),
						'tax_rate_name'     => $name,
						'tax_rate_priority' => isset( $row['priority'] ) ? absint( $row['priority'] ) : 1,
						'tax_rate_compound' => ! empty( $row['compound'] ) ? 1 : 0,
						'tax_rate_shipping' => isset( $row['shipping'] ) && ! $row['shipping'] ? 0 : 1,
						'tax_rate_order'    => 0,
						'tax_rate_class'    => '',
					)
				);
				if ( $rate_id ) {
					$inserted++;
					$existing[] = $key;
					if ( ! empty( $row['postcode'] ) ) {
						\WC_Tax::_update_tax_rate_postcodes( $rate_id, sanitize_text_field( (string) $row['postcode'] ) );
					}
					if ( ! empty( $row['city'] ) ) {
						\WC_Tax::_update_tax_rate_cities( $rate_id, sanitize_text_field( (string) $row['city'] ) );
					}
				}
			}
		}

		return array( 'tax_mode' => $mode, 'rates_inserted' => $inserted );
	}

	/**
	 * Step: payment method configuration (spec section 14).
	 *
	 * Only COD and bank transfer are configured from answers. Stripe,
	 * PayPal and Square choices are recorded as pending merchant
	 * connection — unverified live gateways are never activated and
	 * secrets never come from onboarding answers.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_configure_payments( &$ctx ) {
		$methods = $this->list_answer( $ctx, 'payment_methods' );
		if ( ! $methods ) {
			$methods = array( 'cash_on_delivery' );
		}

		$configured = array();
		$pending    = array();

		if ( in_array( 'cash_on_delivery', $methods, true ) || in_array( 'pay_at_pickup', $methods, true ) ) {
			$existing = get_option( 'woocommerce_cod_settings', array() );
			$settings = array_merge(
				is_array( $existing ) ? $existing : array(),
				array(
					'enabled'      => 'yes',
					'title'        => in_array( 'pay_at_pickup', $methods, true ) && ! in_array( 'cash_on_delivery', $methods, true )
						? __( 'Pay at Pickup', 'ecommerce-saas-manager' )
						: __( 'Cash on Delivery', 'ecommerce-saas-manager' ),
					'description'  => __( 'Pay with cash upon delivery.', 'ecommerce-saas-manager' ),
					'instructions' => sanitize_textarea_field( (string) $this->answer( $ctx, 'cod_instructions', '' ) ),
				)
			);
			update_option( 'woocommerce_cod_settings', $settings );
			$configured[] = 'cod';
		}

		if ( in_array( 'bank_transfer', $methods, true ) ) {
			$existing = get_option( 'woocommerce_bacs_settings', array() );
			$settings = array_merge(
				is_array( $existing ) ? $existing : array(),
				array(
					'enabled'      => 'yes',
					'title'        => __( 'Bank Transfer', 'ecommerce-saas-manager' ),
					'description'  => __( 'Make your payment directly into our bank account.', 'ecommerce-saas-manager' ),
					'instructions' => sanitize_textarea_field( (string) $this->answer( $ctx, 'bank_transfer_instructions', '' ) ),
				)
			);
			// Account display details only — never credentials.
			if ( empty( $settings['account_details'] ) || ! is_array( $settings['account_details'] ) ) {
				$settings['account_details'] = array(
					array(
						'account_name'   => sanitize_text_field( (string) $this->answer( $ctx, 'bank_account_name', '' ) ),
						'account_number' => sanitize_text_field( (string) $this->answer( $ctx, 'bank_account_number', '' ) ),
						'bank_name'      => sanitize_text_field( (string) $this->answer( $ctx, 'bank_name', '' ) ),
						'sort_code'      => '',
						'iban'           => sanitize_text_field( (string) $this->answer( $ctx, 'bank_iban', '' ) ),
						'bic'            => '',
					),
				);
			}
			update_option( 'woocommerce_bacs_settings', $settings );
			$configured[] = 'bacs';
		}

		foreach ( array( 'stripe', 'paypal', 'square' ) as $gateway ) {
			if ( in_array( $gateway, $methods, true ) ) {
				$pending[ $gateway ] = array(
					'status' => 'pending_connection',
					'mode'   => sanitize_key( (string) $this->answer( $ctx, $gateway . '_mode', 'test' ) ),
				);
			}
		}

		update_option(
			'ecommerce_saas_manager_payment_setup',
			array(
				'requested'  => $methods,
				'configured' => $configured,
				'pending'    => $pending,
			)
		);

		return array( 'configured' => $configured, 'pending' => array_keys( $pending ) );
	}

	/**
	 * Step: customer account settings (spec section 15).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_configure_customer_accounts( &$ctx ) {
		$settings = CustomerSettings::update(
			(int) $ctx['blog_id'],
			array(
				'allow_registration'         => $this->registration_allowed_ctx( $ctx ),
				'guest_checkout'             => $this->bool_answer( $ctx, 'allow_guest_checkout', true ),
				'require_email_verification' => $this->bool_answer( $ctx, 'require_email_verification' ),
				'google_login'               => $this->bool_answer( $ctx, 'allow_google_login' ),
				'apple_login'                => $this->bool_answer( $ctx, 'allow_apple_login' ),
				'wishlist'                   => $this->bool_answer( $ctx, 'allow_wishlist' ),
				'loyalty'                    => $this->bool_answer( $ctx, 'allow_loyalty' ),
				'reviews'                    => $this->bool_answer( $ctx, 'enable_reviews', true ),
				'identity_mode'              => CustomerSettings::IDENTITY_CUSTOM_TABLES,
			)
		);

		return array( 'identity_mode' => $settings['identity_mode'] );
	}

	/**
	 * Step: import template global styles as per-site overrides (§16).
	 *
	 * Writes the wp_global_styles user post for this site only; the
	 * shared theme.json source is never modified. Branding answers
	 * override palette colors and font families.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_import_global_styles( &$ctx ) {
		$manifest = isset( $ctx['manifest'] ) && is_array( $ctx['manifest'] ) ? $ctx['manifest'] : array();
		$relative = isset( $manifest['global_styles'] ) ? $manifest['global_styles'] : 'styles/global-styles.json';
		$styles   = TemplatePackage::package_json( $ctx['store']->template_slug, $relative );
		if ( ! is_array( $styles ) ) {
			$styles = array(
				'version'  => 3,
				'settings' => array(),
				'styles'   => array(),
			);
		}
		$styles['version'] = 3;
		$styles['isGlobalStylesUserThemeJSON'] = true;

		// Color precedence: explicit user branding colors > chosen
		// color pattern > template palette. The Get Started wizard
		// has no branding-color fields, so a wizard store's pattern
		// always wins over template/default colors; only genuinely
		// user-supplied branding answers (admin flow) override it.
		// Chosen color pattern overrides the template palette (all 8
		// storefront contract slugs). No pattern answer (for example
		// admin-created stores) keeps the template palette as-is.
		$color_pattern = sanitize_key( (string) $this->answer( $ctx, 'color_pattern', '' ) );
		$custom_primary = sanitize_hex_color( (string) $this->answer( $ctx, 'primary_color', '' ) );
		$custom_secondary = sanitize_hex_color( (string) $this->answer( $ctx, 'secondary_color', '' ) );
		$pattern_entries = ColorPatterns::is_custom( $color_pattern )
			? ColorPatterns::custom_palette_entries( $custom_primary, $custom_secondary )
			: ColorPatterns::palette_entries( $color_pattern );
		if ( ! $pattern_entries ) {
			$color_pattern = '';
		}

		// Branding answers override the template palette.
		$color_map = array(
			'primary_color'    => 'primary',
			'secondary_color'  => 'secondary',
			'accent_color'     => 'accent',
			'background_color' => 'background',
			'text_color'       => 'text',
		);
		$palette   = array();
		if ( isset( $styles['settings']['color']['palette'] ) && is_array( $styles['settings']['color']['palette'] ) ) {
			foreach ( $styles['settings']['color']['palette'] as $entry ) {
				if ( isset( $entry['slug'] ) ) {
					$palette[ $entry['slug'] ] = $entry;
				}
			}
		}
		foreach ( $pattern_entries as $entry ) {
			$palette[ $entry['slug'] ] = $entry;
		}
		// Explicit branding color answers still win over the pattern.
		foreach ( $color_map as $field => $slug ) {
			$color = sanitize_hex_color( (string) $this->answer( $ctx, $field, '' ) );
			if ( $color ) {
				$palette[ $slug ] = array(
					'slug'  => $slug,
					'color' => $color,
					'name'  => ucfirst( $slug ),
				);
			}
		}
		if ( $palette ) {
			$styles['settings']['color']['palette'] = array_values( $palette );
		}

		if ( '' !== $color_pattern ) {
			// Point root/link/button styles at the palette presets so
			// hardcoded template hex values cannot fight the pattern.
			if ( ! isset( $styles['styles'] ) || ! is_array( $styles['styles'] ) ) {
				$styles['styles'] = array();
			}
			$styles['styles']['color'] = array(
				'background' => 'var:preset|color|background',
				'text'       => 'var:preset|color|text',
			);
			if ( ! isset( $styles['styles']['elements'] ) || ! is_array( $styles['styles']['elements'] ) ) {
				$styles['styles']['elements'] = array();
			}
			$styles['styles']['elements']['link']   = array(
				'color' => array( 'text' => 'var:preset|color|primary' ),
			);
			$styles['styles']['elements']['button'] = array(
				'color' => array(
					'background' => 'var:preset|color|primary',
					'text'       => '#ffffff',
				),
			);
		}

		$heading_font = sanitize_text_field( (string) $this->answer( $ctx, 'heading_font', '' ) );
		$body_font    = sanitize_text_field( (string) $this->answer( $ctx, 'body_font', '' ) );
		if ( $heading_font || $body_font ) {
			$families = array();
			if ( isset( $styles['settings']['typography']['fontFamilies'] ) && is_array( $styles['settings']['typography']['fontFamilies'] ) ) {
				foreach ( $styles['settings']['typography']['fontFamilies'] as $family ) {
					if ( isset( $family['slug'] ) ) {
						$families[ $family['slug'] ] = $family;
					}
				}
			}
			if ( $body_font ) {
				$families['body'] = array(
					'slug'       => 'body',
					'name'       => 'Body',
					'fontFamily' => $body_font,
				);
			}
			if ( $heading_font ) {
				$families['heading'] = array(
					'slug'       => 'heading',
					'name'       => 'Heading',
					'fontFamily' => $heading_font,
				);
			}
			$styles['settings']['typography']['fontFamilies'] = array_values( $families );
		}

		$stylesheet = get_stylesheet();
		$post_name  = 'wp-global-styles-' . $stylesheet;
		$existing   = get_posts(
			array(
				'post_type'      => 'wp_global_styles',
				'post_status'    => 'publish',
				'name'           => $post_name,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		$post_data = array(
			'post_type'    => 'wp_global_styles',
			'post_status'  => 'publish',
			'post_name'    => $post_name,
			'post_title'   => 'Custom Styles',
			'post_content' => wp_slash( wp_json_encode( $styles ) ),
		);
		if ( $existing ) {
			$post_data['ID'] = (int) $existing[0];
			$post_id         = wp_update_post( $post_data, true );
		} else {
			$post_id = wp_insert_post( $post_data, true );
		}
		if ( is_wp_error( $post_id ) ) {
			throw new \RuntimeException( $post_id->get_error_message() );
		}

		// The wp_theme taxonomy term links the styles to this theme.
		wp_set_object_terms( (int) $post_id, $stylesheet, 'wp_theme' );
		update_post_meta( (int) $post_id, '_saas_generated_global_styles', 'yes' );
		update_option(
			'ecommerce_saas_manager_branding',
			array(
				'layout'       => sanitize_key( (string) $this->answer( $ctx, 'website_layout', 'wide' ) ),
				'design_style' => sanitize_key( (string) $this->answer( $ctx, 'design_style', 'modern' ) ),
			)
		);

		// Storefront hand-off: template identity + per-template custom
		// CSS (theme prints it after its custom.css, scoped by the
		// body.saas-template-{id} class). Manifest-declared path is
		// read through TemplatePackage, which constrains it to the
		// bundled package directory; absent/invalid CSS is skipped.
		$template_slug = sanitize_title( (string) $ctx['store']->template_slug );
		update_option( 'saas_storefront_template_id', $template_slug );
		// Assigned header design (header-01..50): manifest value,
		// falling back to the assignment map, recorded for the
		// storefront alongside the template identity. The class
		// itself is injected into the DB header part when it is
		// copied (step_generate_template_parts).
		$header_style = DemoSitesAdminPage::header_style_for( $manifest, $template_slug );
		if ( '' !== $header_style ) {
			update_option( 'saas_template_header_style', $header_style );
		}
		$template_css = '';
		if ( ! empty( $manifest['custom_css'] ) && is_string( $manifest['custom_css'] ) ) {
			$css = TemplatePackage::package_text( $template_slug, $manifest['custom_css'] );
			if ( is_string( $css ) && '' !== trim( $css ) ) {
				$template_css = substr( str_ireplace( '</style', '', $css ), 0, 102400 );
			}
		}
		// Pattern enforcement CSS: palette presets alone never
		// recolored the visible brand elements on generated stores
		// (live bugs 2026-12-11: Royal Purple store rendered blue;
		// header search button and footer stayed platform
		// blue/navy because preset variables resolved to theme.json
		// defaults). ColorPatterns::enforcement_css() redefines the
		// preset variables with explicit pattern hex values (after
		// branding overrides, so precedence above holds) plus
		// explicit search-button/footer rules, scoped to this
		// template body class; theme prints it after its custom.css.
		// The pattern slug is also stored per-site so the runtime
		// filter (Plugin::pattern_template_css) can append the same
		// CSS for stores provisioned before it existed.
		if ( '' !== $color_pattern ) {
			update_option( 'ecommerce_saas_manager_color_pattern', $color_pattern );
		} else {
			delete_option( 'ecommerce_saas_manager_color_pattern' );
		}
		if ( ColorPatterns::is_custom( $color_pattern ) ) {
			update_option( 'ecommerce_saas_manager_custom_colors', array( 'primary' => $custom_primary, 'secondary' => $custom_secondary ) );
		} else {
			delete_option( 'ecommerce_saas_manager_custom_colors' );
		}
		if ( $palette ) {
			$hex = array();
			foreach ( $palette as $entry ) {
				$hex[ $entry['slug'] ] = $entry['color'];
			}
			$enforcement = ColorPatterns::enforcement_css( $hex, 'body.saas-template-' . $template_slug );
			if ( '' !== $enforcement ) {
				$marker       = '' !== $color_pattern ? $color_pattern : 'template-' . $template_slug;
				$template_css = trim( $template_css . "\n/* Color pattern vars: " . $marker . " */\n" . $enforcement );
				$template_css = substr( $template_css, 0, 102400 );
			}
		}
		if ( '' !== $template_css ) {
			update_option( 'saas_storefront_template_css', $template_css );
		} else {
			delete_option( 'saas_storefront_template_css' );
		}

		return array(
			'global_styles_post_id' => (int) $post_id,
			'color_pattern'         => $color_pattern,
			'template_id'           => $template_slug,
			'template_css'          => '' !== $template_css,
		);
	}
}
