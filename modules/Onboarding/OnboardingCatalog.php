<?php
/**
 * Onboarding question catalog: field types, groups, wizard steps and
 * the seeded default question set (spec sections 04, 07, 08).
 *
 * @package EcommerceSaasManager\Modules\Onboarding
 */

namespace EcommerceSaasManager\Modules\Onboarding;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static definitions for the dynamic onboarding question engine.
 * Questions are seeded into the database once and are then fully
 * editable by the Super Admin (spec section 07).
 */
class OnboardingCatalog {

	/**
	 * Supported field types (spec section 07).
	 *
	 * @return array<string,string> Type key => label.
	 */
	public static function field_types() {
		return array(
			'text'                     => __( 'Text', 'ecommerce-saas-manager' ),
			'email'                    => __( 'Email', 'ecommerce-saas-manager' ),
			'phone'                    => __( 'Phone', 'ecommerce-saas-manager' ),
			'password'                 => __( 'Password', 'ecommerce-saas-manager' ),
			'number'                   => __( 'Number', 'ecommerce-saas-manager' ),
			'currency'                 => __( 'Currency', 'ecommerce-saas-manager' ),
			'textarea'                 => __( 'Textarea', 'ecommerce-saas-manager' ),
			'select'                   => __( 'Select', 'ecommerce-saas-manager' ),
			'multi_select'             => __( 'Multi-select', 'ecommerce-saas-manager' ),
			'radio'                    => __( 'Radio', 'ecommerce-saas-manager' ),
			'checkbox'                 => __( 'Checkbox', 'ecommerce-saas-manager' ),
			'toggle'                   => __( 'Toggle', 'ecommerce-saas-manager' ),
			'country'                  => __( 'Country selector', 'ecommerce-saas-manager' ),
			'state'                    => __( 'State selector', 'ecommerce-saas-manager' ),
			'address'                  => __( 'Address', 'ecommerce-saas-manager' ),
			'color'                    => __( 'Color picker', 'ecommerce-saas-manager' ),
			'image_upload'             => __( 'Image upload', 'ecommerce-saas-manager' ),
			'logo_upload'              => __( 'Logo upload', 'ecommerce-saas-manager' ),
			'file_upload'              => __( 'File upload', 'ecommerce-saas-manager' ),
			'date'                     => __( 'Date', 'ecommerce-saas-manager' ),
			'time'                     => __( 'Time', 'ecommerce-saas-manager' ),
			'business_hours'           => __( 'Business hours', 'ecommerce-saas-manager' ),
			'shipping_zone_repeater'   => __( 'Shipping zone repeater', 'ecommerce-saas-manager' ),
			'tax_rate_repeater'        => __( 'Tax rate repeater', 'ecommerce-saas-manager' ),
			'payment_method_selector'  => __( 'Payment method selector', 'ecommerce-saas-manager' ),
			'template_selector'        => __( 'Template selector', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Default question groups (wizard sections).
	 *
	 * @return array<string,array> Group key => {label, display_order}.
	 */
	public static function groups() {
		return array(
			'business_information' => array( 'label' => __( 'Business Information', 'ecommerce-saas-manager' ), 'display_order' => 10 ),
			'store_location'       => array( 'label' => __( 'Store Location', 'ecommerce-saas-manager' ), 'display_order' => 20 ),
			'selling_areas'        => array( 'label' => __( 'Selling Areas', 'ecommerce-saas-manager' ), 'display_order' => 30 ),
			'product_types'        => array( 'label' => __( 'Product Types', 'ecommerce-saas-manager' ), 'display_order' => 40 ),
			'shipping'             => array( 'label' => __( 'Shipping', 'ecommerce-saas-manager' ), 'display_order' => 50 ),
			'tax'                  => array( 'label' => __( 'Tax', 'ecommerce-saas-manager' ), 'display_order' => 60 ),
			'payments'             => array( 'label' => __( 'Payments', 'ecommerce-saas-manager' ), 'display_order' => 70 ),
			'customer_accounts'    => array( 'label' => __( 'Customer Accounts', 'ecommerce-saas-manager' ), 'display_order' => 80 ),
			'branding'             => array( 'label' => __( 'Branding', 'ecommerce-saas-manager' ), 'display_order' => 90 ),
			'template'             => array( 'label' => __( 'Template & Content', 'ecommerce-saas-manager' ), 'display_order' => 100 ),
			'domain'               => array( 'label' => __( 'Domain', 'ecommerce-saas-manager' ), 'display_order' => 110 ),
		);
	}

	/**
	 * Wizard steps (spec section 04) as step key => label.
	 *
	 * @return array<string,string>
	 */
	public static function wizard_steps() {
		return array(
			'website_type'        => __( 'Select Website Type', 'ecommerce-saas-manager' ),
			'business_category'   => __( 'Select Business Category', 'ecommerce-saas-manager' ),
			'business_subcategory' => __( 'Select Business Subcategory', 'ecommerce-saas-manager' ),
			'business_information' => __( 'Business Information', 'ecommerce-saas-manager' ),
			'store_location'      => __( 'Store Location', 'ecommerce-saas-manager' ),
			'selling_areas'       => __( 'Selling Areas', 'ecommerce-saas-manager' ),
			'product_types'       => __( 'Product Types', 'ecommerce-saas-manager' ),
			'shipping'            => __( 'Shipping Methods', 'ecommerce-saas-manager' ),
			'tax'                 => __( 'Tax Settings', 'ecommerce-saas-manager' ),
			'payments'            => __( 'Payment Methods', 'ecommerce-saas-manager' ),
			'customer_accounts'   => __( 'Customer Accounts', 'ecommerce-saas-manager' ),
			'branding'            => __( 'Website Branding', 'ecommerce-saas-manager' ),
			'template'            => __( 'Select Website Template', 'ecommerce-saas-manager' ),
			'homepage_sections'   => __( 'Homepage Sections', 'ecommerce-saas-manager' ),
			'sample_content'      => __( 'Sample Content', 'ecommerce-saas-manager' ),
			'domain'              => __( 'Website Domain', 'ecommerce-saas-manager' ),
			'review'              => __( 'Review Configuration', 'ecommerce-saas-manager' ),
			'subscription'        => __( 'Verify Subscription', 'ecommerce-saas-manager' ),
			'generate'            => __( 'Generate Website', 'ecommerce-saas-manager' ),
			'preview'             => __( 'Website Preview', 'ecommerce-saas-manager' ),
			'customize'           => __( 'Customize Website', 'ecommerce-saas-manager' ),
			'publish'             => __( 'Publish Website', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Conditional operators.
	 *
	 * @return string[]
	 */
	public static function operators() {
		return array( 'equals', 'not_equals', 'contains', 'not_contains', 'in', 'not_in', 'greater_than', 'less_than', 'is_empty', 'is_not_empty' );
	}

	/**
	 * Build one question definition with defaults.
	 *
	 * @param string $group Group key.
	 * @param string $field Field name.
	 * @param string $title Question title.
	 * @param string $type Field type.
	 * @param array  $extra Overrides.
	 * @return array
	 */
	private static function q( $group, $field, $title, $type, $extra = array() ) {
		return array_merge(
			array(
				'group_key'          => $group,
				'field_name'         => $field,
				'title'              => $title,
				'field_type'         => $type,
				'description'        => '',
				'placeholder'        => '',
				'help_text'          => '',
				'default_value'      => '',
				'is_required'        => 0,
				'options'            => array(),
				'min_value'          => null,
				'max_value'          => null,
				'validation'         => array(),
				'website_type_slug'  => '',
				'conditional_rules'  => array(),
				'woocommerce_mapping' => '',
				'wordpress_mapping'  => '',
				'custom_mapping'     => '',
				'status'             => 'active',
			),
			$extra
		);
	}

	/**
	 * Show-rule helper.
	 *
	 * @param string $source Source field.
	 * @param string $operator Operator.
	 * @param string $value Comparison value.
	 * @return array
	 */
	private static function show_if( $source, $operator, $value ) {
		return array(
			array(
				'rule_type'        => 'show',
				'source_field'     => $source,
				'operator'         => $operator,
				'comparison_value' => $value,
				'logic'            => 'and',
			),
		);
	}

	/**
	 * The seeded default question set.
	 *
	 * Covers spec section 08 business information plus the wizard
	 * configuration steps, with the section 07 conditional examples
	 * (restaurant, digital store, flat-rate/free shipping, Stripe).
	 * Payment secrets are never collected as answers — only connection
	 * choices/status.
	 *
	 * @return array[]
	 */
	public static function default_questions() {
		$questions = array();
		$order     = 0;
		$add       = function ( $question ) use ( &$questions, &$order ) {
			$order += 10;
			$question['display_order'] = $order;
			$questions[]               = $question;
		};

		// --- Business information (spec section 08). ---
		$g = 'business_information';
		$add( self::q( $g, 'business_name', __( 'Business name', 'ecommerce-saas-manager' ), 'text', array( 'is_required' => 1, 'wordpress_mapping' => 'blogname', 'validation' => array( 'max_length' => 191 ) ) ) );
		$add( self::q( $g, 'legal_business_name', __( 'Legal business name', 'ecommerce-saas-manager' ), 'text', array( 'custom_mapping' => 'saas_business_legal_name' ) ) );
		$add( self::q( $g, 'business_description', __( 'Business description', 'ecommerce-saas-manager' ), 'textarea', array( 'wordpress_mapping' => 'blogdescription' ) ) );
		$add( self::q( $g, 'business_logo', __( 'Business logo', 'ecommerce-saas-manager' ), 'logo_upload', array( 'wordpress_mapping' => 'custom_logo' ) ) );
		$add( self::q( $g, 'business_favicon', __( 'Business favicon', 'ecommerce-saas-manager' ), 'image_upload', array( 'wordpress_mapping' => 'site_icon' ) ) );
		$add( self::q( $g, 'business_email', __( 'Business email', 'ecommerce-saas-manager' ), 'email', array( 'is_required' => 1, 'wordpress_mapping' => 'admin_email' ) ) );
		$add( self::q( $g, 'support_email', __( 'Customer support email', 'ecommerce-saas-manager' ), 'email', array( 'custom_mapping' => 'saas_support_email' ) ) );
		$add( self::q( $g, 'business_phone', __( 'Business phone', 'ecommerce-saas-manager' ), 'phone', array( 'custom_mapping' => 'saas_business_phone' ) ) );
		$add( self::q( $g, 'whatsapp_number', __( 'WhatsApp number', 'ecommerce-saas-manager' ), 'phone', array( 'custom_mapping' => 'saas_whatsapp_number' ) ) );
		$add( self::q( $g, 'website_language', __( 'Website language', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'en_US', 'wordpress_mapping' => 'WPLANG', 'options' => array( 'en_US' => 'English (US)', 'en_GB' => 'English (UK)', 'es_ES' => 'Spanish', 'ne_NP' => 'Nepali' ) ) ) );
		$add( self::q( $g, 'business_country', __( 'Country', 'ecommerce-saas-manager' ), 'country', array( 'is_required' => 1, 'woocommerce_mapping' => 'woocommerce_default_country' ) ) );
		$add( self::q( $g, 'business_state', __( 'State', 'ecommerce-saas-manager' ), 'state', array( 'woocommerce_mapping' => 'woocommerce_default_country' ) ) );
		$add( self::q( $g, 'business_city', __( 'City', 'ecommerce-saas-manager' ), 'text', array( 'woocommerce_mapping' => 'woocommerce_store_city' ) ) );
		$add( self::q( $g, 'business_address', __( 'Street address', 'ecommerce-saas-manager' ), 'address', array( 'woocommerce_mapping' => 'woocommerce_store_address' ) ) );
		$add( self::q( $g, 'business_address_2', __( 'Apartment or suite', 'ecommerce-saas-manager' ), 'text', array( 'woocommerce_mapping' => 'woocommerce_store_address_2' ) ) );
		$add( self::q( $g, 'business_postcode', __( 'ZIP or postal code', 'ecommerce-saas-manager' ), 'text', array( 'woocommerce_mapping' => 'woocommerce_store_postcode' ) ) );
		$add( self::q( $g, 'business_timezone', __( 'Business timezone', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'America/Los_Angeles', 'wordpress_mapping' => 'timezone_string', 'options' => array( 'America/Los_Angeles' => 'Los Angeles', 'America/Denver' => 'Denver', 'America/Chicago' => 'Chicago', 'America/New_York' => 'New York', 'UTC' => 'UTC', 'Asia/Kathmandu' => 'Kathmandu' ) ) ) );
		$add( self::q( $g, 'business_hours', __( 'Business hours', 'ecommerce-saas-manager' ), 'business_hours', array( 'custom_mapping' => 'saas_business_hours' ) ) );
		$add( self::q( $g, 'facebook_url', __( 'Facebook URL', 'ecommerce-saas-manager' ), 'text', array( 'custom_mapping' => 'saas_social_facebook', 'validation' => array( 'format' => 'url' ) ) ) );
		$add( self::q( $g, 'instagram_url', __( 'Instagram URL', 'ecommerce-saas-manager' ), 'text', array( 'custom_mapping' => 'saas_social_instagram', 'validation' => array( 'format' => 'url' ) ) ) );
		$add( self::q( $g, 'tiktok_url', __( 'TikTok URL', 'ecommerce-saas-manager' ), 'text', array( 'custom_mapping' => 'saas_social_tiktok', 'validation' => array( 'format' => 'url' ) ) ) );
		$add( self::q( $g, 'youtube_url', __( 'YouTube URL', 'ecommerce-saas-manager' ), 'text', array( 'custom_mapping' => 'saas_social_youtube', 'validation' => array( 'format' => 'url' ) ) ) );

		// Restaurant-only questions (spec section 07 example).
		$restaurant = array( 'website_type_slug' => 'restaurant' );
		$add( self::q( $g, 'restaurant_hours', __( 'Restaurant hours', 'ecommerce-saas-manager' ), 'business_hours', $restaurant + array( 'custom_mapping' => 'saas_business_hours' ) ) );
		$add( self::q( $g, 'pickup_available', __( 'Pickup available?', 'ecommerce-saas-manager' ), 'toggle', $restaurant + array( 'default_value' => '1' ) ) );
		$add( self::q( $g, 'local_delivery_available', __( 'Local delivery available?', 'ecommerce-saas-manager' ), 'toggle', $restaurant ) );
		$add( self::q( $g, 'delivery_radius', __( 'Delivery radius (miles)', 'ecommerce-saas-manager' ), 'number', $restaurant + array( 'min_value' => 0, 'max_value' => 500, 'conditional_rules' => self::show_if( 'local_delivery_available', 'equals', '1' ) ) ) );
		$add( self::q( $g, 'minimum_order', __( 'Minimum order amount', 'ecommerce-saas-manager' ), 'currency', $restaurant + array( 'min_value' => 0 ) ) );
		$add( self::q( $g, 'preparation_time', __( 'Food preparation time (minutes)', 'ecommerce-saas-manager' ), 'number', $restaurant + array( 'min_value' => 0, 'max_value' => 1440 ) ) );
		$add( self::q( $g, 'dine_in_available', __( 'Dine-in available?', 'ecommerce-saas-manager' ), 'toggle', $restaurant ) );
		$add( self::q( $g, 'catering_available', __( 'Catering available?', 'ecommerce-saas-manager' ), 'toggle', $restaurant ) );

		// --- Store location / WooCommerce settings (section 09). ---
		$g = 'store_location';
		$add( self::q( $g, 'store_currency', __( 'Store currency', 'ecommerce-saas-manager' ), 'select', array( 'is_required' => 1, 'default_value' => 'USD', 'woocommerce_mapping' => 'woocommerce_currency', 'options' => array( 'USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP', 'CAD' => 'CAD', 'AUD' => 'AUD', 'NPR' => 'NPR', 'INR' => 'INR' ) ) ) );
		$add( self::q( $g, 'currency_position', __( 'Currency position', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'left', 'woocommerce_mapping' => 'woocommerce_currency_pos', 'options' => array( 'left' => 'Left ($99)', 'right' => 'Right (99$)', 'left_space' => 'Left with space', 'right_space' => 'Right with space' ) ) ) );
		$add( self::q( $g, 'price_decimals', __( 'Number of decimals', 'ecommerce-saas-manager' ), 'number', array( 'default_value' => '2', 'min_value' => 0, 'max_value' => 4, 'woocommerce_mapping' => 'woocommerce_price_num_decimals' ) ) );
		$add( self::q( $g, 'weight_unit', __( 'Weight unit', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'lbs', 'woocommerce_mapping' => 'woocommerce_weight_unit', 'options' => array( 'lbs' => 'lbs', 'kg' => 'kg', 'oz' => 'oz', 'g' => 'g' ) ) ) );
		$add( self::q( $g, 'dimension_unit', __( 'Dimension unit', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'in', 'woocommerce_mapping' => 'woocommerce_dimension_unit', 'options' => array( 'in' => 'in', 'cm' => 'cm', 'm' => 'm', 'mm' => 'mm' ) ) ) );
		$add( self::q( $g, 'enable_coupons', __( 'Enable coupons?', 'ecommerce-saas-manager' ), 'toggle', array( 'default_value' => '1', 'woocommerce_mapping' => 'woocommerce_enable_coupons' ) ) );
		$add( self::q( $g, 'manage_stock', __( 'Enable stock management?', 'ecommerce-saas-manager' ), 'toggle', array( 'default_value' => '1', 'woocommerce_mapping' => 'woocommerce_manage_stock' ) ) );
		$add( self::q( $g, 'enable_reviews', __( 'Enable product reviews?', 'ecommerce-saas-manager' ), 'toggle', array( 'default_value' => '1', 'wordpress_mapping' => 'default_comment_status' ) ) );

		// --- Selling areas (section 10). ---
		$g = 'selling_areas';
		$add( self::q( $g, 'selling_locations', __( 'Where do you sell your products?', 'ecommerce-saas-manager' ), 'select', array( 'is_required' => 1, 'default_value' => 'country', 'woocommerce_mapping' => 'woocommerce_allowed_countries', 'options' => array( 'local_city' => 'Local city only', 'zip_codes' => 'Selected ZIP codes', 'cities' => 'Selected cities', 'states' => 'Selected states', 'country' => 'Entire country', 'countries' => 'Selected countries', 'worldwide' => 'Worldwide' ) ) ) );
		$add( self::q( $g, 'delivery_areas', __( 'Where do you deliver?', 'ecommerce-saas-manager' ), 'multi_select', array( 'woocommerce_mapping' => 'woocommerce_ship_to_countries', 'options' => array( 'local_pickup' => 'Local pickup only', 'local_delivery' => 'Local delivery', 'domestic' => 'Domestic shipping', 'international' => 'International shipping', 'zones' => 'Selected shipping zones', 'none' => 'No shipping required' ) ) ) );

		// --- Product types (section 11) + digital-store rules. ---
		$g = 'product_types';
		$add( self::q( $g, 'product_types', __( 'What products do you sell?', 'ecommerce-saas-manager' ), 'multi_select', array( 'is_required' => 1, 'options' => array( 'physical' => 'Physical products', 'simple' => 'Simple products', 'variable' => 'Variable products', 'virtual' => 'Virtual products', 'downloadable' => 'Downloadable products', 'grouped' => 'Grouped products', 'external' => 'External products', 'food' => 'Food items', 'service' => 'Service products', 'subscription' => 'Subscription products', 'booking' => 'Booking products' ) ) ) );
		$digital = array( 'website_type_slug' => 'digital-products' );
		$add( self::q( $g, 'download_limit', __( 'Download limit per purchase', 'ecommerce-saas-manager' ), 'number', $digital + array( 'min_value' => 0, 'help_text' => __( 'Leave empty for unlimited downloads.', 'ecommerce-saas-manager' ) ) ) );
		$add( self::q( $g, 'download_expiry_days', __( 'Download expiration (days)', 'ecommerce-saas-manager' ), 'number', $digital + array( 'min_value' => 0, 'help_text' => __( 'Leave empty for no expiration.', 'ecommerce-saas-manager' ) ) ) );

		// --- Shipping (section 12). Hidden for digital stores. ---
		$g = 'shipping';
		$add( self::q( $g, 'shipping_methods', __( 'Which shipping methods do you want to provide?', 'ecommerce-saas-manager' ), 'multi_select', array(
			'options'           => array( 'flat_rate' => 'Flat rate', 'free_shipping' => 'Free shipping', 'local_pickup' => 'Local pickup', 'local_delivery' => 'Local delivery', 'carrier' => 'Carrier-calculated shipping', 'none' => 'No shipping required' ),
			'conditional_rules' => array(
				array( 'rule_type' => 'hide', 'source_field' => 'website_type', 'operator' => 'equals', 'comparison_value' => 'digital-products', 'logic' => 'and' ),
			),
		) ) );
		$add( self::q( $g, 'flat_rate_cost', __( 'Flat rate shipping cost', 'ecommerce-saas-manager' ), 'currency', array( 'min_value' => 0, 'conditional_rules' => self::show_if( 'shipping_methods', 'contains', 'flat_rate' ) ) ) );
		$add( self::q( $g, 'shipping_zones', __( 'Shipping zones', 'ecommerce-saas-manager' ), 'shipping_zone_repeater', array( 'conditional_rules' => self::show_if( 'shipping_methods', 'contains', 'flat_rate' ) ) ) );
		$add( self::q( $g, 'free_shipping_minimum', __( 'Free shipping minimum order amount', 'ecommerce-saas-manager' ), 'currency', array( 'min_value' => 0, 'conditional_rules' => self::show_if( 'shipping_methods', 'contains', 'free_shipping' ) ) ) );
		$add( self::q( $g, 'free_shipping_requires_coupon', __( 'Free shipping requires a coupon?', 'ecommerce-saas-manager' ), 'toggle', array( 'conditional_rules' => self::show_if( 'shipping_methods', 'contains', 'free_shipping' ) ) ) );
		$add( self::q( $g, 'pickup_instructions', __( 'Pickup instructions', 'ecommerce-saas-manager' ), 'textarea', array( 'conditional_rules' => self::show_if( 'shipping_methods', 'contains', 'local_pickup' ) ) ) );
		$add( self::q( $g, 'local_delivery_charge', __( 'Local delivery charge', 'ecommerce-saas-manager' ), 'currency', array( 'min_value' => 0, 'conditional_rules' => self::show_if( 'shipping_methods', 'contains', 'local_delivery' ) ) ) );
		$add( self::q( $g, 'local_delivery_free_threshold', __( 'Free local delivery threshold', 'ecommerce-saas-manager' ), 'currency', array( 'min_value' => 0, 'conditional_rules' => self::show_if( 'shipping_methods', 'contains', 'local_delivery' ) ) ) );

		// --- Tax (section 13). ---
		$g = 'tax';
		$add( self::q( $g, 'tax_mode', __( 'How do you want to configure taxes?', 'ecommerce-saas-manager' ), 'radio', array( 'is_required' => 1, 'default_value' => 'later', 'options' => array( 'manual' => 'Manual tax configuration', 'automatic' => 'Automatic tax calculation', 'later' => 'Configure later', 'exempt' => 'Tax exempt (where legally applicable)' ) ) ) );
		$add( self::q( $g, 'prices_include_tax', __( 'Prices include tax?', 'ecommerce-saas-manager' ), 'toggle', array( 'woocommerce_mapping' => 'woocommerce_prices_include_tax', 'conditional_rules' => self::show_if( 'tax_mode', 'equals', 'manual' ) ) ) );
		$add( self::q( $g, 'tax_based_on', __( 'Calculate tax based on', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'shipping', 'woocommerce_mapping' => 'woocommerce_tax_based_on', 'options' => array( 'shipping' => 'Shipping address', 'billing' => 'Billing address', 'base' => 'Store address' ), 'conditional_rules' => self::show_if( 'tax_mode', 'equals', 'manual' ) ) ) );
		$add( self::q( $g, 'tax_rates', __( 'Tax rates', 'ecommerce-saas-manager' ), 'tax_rate_repeater', array( 'conditional_rules' => self::show_if( 'tax_mode', 'equals', 'manual' ) ) ) );

		// --- Payments (section 14). Choices/status only, no secrets. ---
		$g = 'payments';
		$add( self::q( $g, 'payment_methods', __( 'Which payment methods do you want to accept?', 'ecommerce-saas-manager' ), 'payment_method_selector', array( 'is_required' => 1, 'options' => array( 'stripe' => 'Stripe', 'paypal' => 'PayPal', 'square' => 'Square', 'cash_on_delivery' => 'Cash on delivery', 'bank_transfer' => 'Bank transfer', 'pay_at_pickup' => 'Pay at pickup' ) ) ) );
		$add( self::q( $g, 'stripe_mode', __( 'Stripe mode', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'test', 'options' => array( 'test' => 'Test mode', 'live' => 'Live mode' ), 'help_text' => __( 'Connect your Stripe account in the next step. Keys are never stored in onboarding answers.', 'ecommerce-saas-manager' ), 'conditional_rules' => self::show_if( 'payment_methods', 'contains', 'stripe' ) ) ) );
		$add( self::q( $g, 'paypal_mode', __( 'PayPal mode', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'sandbox', 'options' => array( 'sandbox' => 'Sandbox', 'live' => 'Live' ), 'conditional_rules' => self::show_if( 'payment_methods', 'contains', 'paypal' ) ) ) );
		$add( self::q( $g, 'square_mode', __( 'Square mode', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'sandbox', 'options' => array( 'sandbox' => 'Sandbox', 'production' => 'Production' ), 'conditional_rules' => self::show_if( 'payment_methods', 'contains', 'square' ) ) ) );
		$add( self::q( $g, 'cod_instructions', __( 'Cash on delivery instructions', 'ecommerce-saas-manager' ), 'textarea', array( 'conditional_rules' => self::show_if( 'payment_methods', 'contains', 'cash_on_delivery' ) ) ) );
		$add( self::q( $g, 'bank_transfer_instructions', __( 'Bank transfer instructions', 'ecommerce-saas-manager' ), 'textarea', array( 'help_text' => __( 'Shown to customers at checkout. Do not enter online banking passwords.', 'ecommerce-saas-manager' ), 'conditional_rules' => self::show_if( 'payment_methods', 'contains', 'bank_transfer' ) ) ) );

		// --- Customer accounts (section 15). ---
		$g = 'customer_accounts';
		$add( self::q( $g, 'allow_registration', __( 'Allow customer registration?', 'ecommerce-saas-manager' ), 'toggle', array( 'default_value' => '1', 'woocommerce_mapping' => 'woocommerce_enable_myaccount_registration' ) ) );
		$add( self::q( $g, 'allow_guest_checkout', __( 'Allow guest checkout?', 'ecommerce-saas-manager' ), 'toggle', array( 'default_value' => '1', 'woocommerce_mapping' => 'woocommerce_enable_guest_checkout' ) ) );
		$add( self::q( $g, 'require_email_verification', __( 'Require email verification?', 'ecommerce-saas-manager' ), 'toggle' ) );
		$add( self::q( $g, 'allow_google_login', __( 'Allow Google login?', 'ecommerce-saas-manager' ), 'toggle' ) );
		$add( self::q( $g, 'allow_apple_login', __( 'Allow Apple login?', 'ecommerce-saas-manager' ), 'toggle' ) );
		$add( self::q( $g, 'allow_wishlist', __( 'Allow wishlist?', 'ecommerce-saas-manager' ), 'toggle', array( 'default_value' => '1' ) ) );
		$add( self::q( $g, 'allow_loyalty', __( 'Allow loyalty rewards?', 'ecommerce-saas-manager' ), 'toggle' ) );

		// --- Branding (section 16). ---
		$g = 'branding';
		$add( self::q( $g, 'primary_color', __( 'Primary color', 'ecommerce-saas-manager' ), 'color', array( 'default_value' => '#0866f5' ) ) );
		$add( self::q( $g, 'secondary_color', __( 'Secondary color', 'ecommerce-saas-manager' ), 'color', array( 'default_value' => '#09285d' ) ) );
		$add( self::q( $g, 'accent_color', __( 'Accent color', 'ecommerce-saas-manager' ), 'color', array( 'default_value' => '#ef233c' ) ) );
		$add( self::q( $g, 'background_color', __( 'Background color', 'ecommerce-saas-manager' ), 'color', array( 'default_value' => '#ffffff' ) ) );
		$add( self::q( $g, 'text_color', __( 'Text color', 'ecommerce-saas-manager' ), 'color', array( 'default_value' => '#102344' ) ) );
		$add( self::q( $g, 'heading_font', __( 'Heading font', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'system', 'options' => array( 'system' => 'System', 'inter' => 'Inter', 'poppins' => 'Poppins', 'playfair' => 'Playfair Display', 'roboto' => 'Roboto' ) ) ) );
		$add( self::q( $g, 'body_font', __( 'Body font', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'system', 'options' => array( 'system' => 'System', 'inter' => 'Inter', 'open-sans' => 'Open Sans', 'roboto' => 'Roboto', 'lato' => 'Lato' ) ) ) );
		$add( self::q( $g, 'website_layout', __( 'Website layout', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'wide', 'options' => array( 'full_width' => 'Full width', 'boxed' => 'Boxed', 'wide' => 'Wide', 'minimal' => 'Minimal' ) ) ) );
		$add( self::q( $g, 'design_style', __( 'Design style', 'ecommerce-saas-manager' ), 'select', array( 'default_value' => 'modern', 'options' => array( 'modern' => 'Modern', 'classic' => 'Classic', 'minimal' => 'Minimal', 'luxury' => 'Luxury', 'dark' => 'Dark', 'colorful' => 'Colorful', 'professional' => 'Professional' ) ) ) );

		// --- Template & sample content (sections 17, 38). ---
		$g = 'template';
		$add( self::q( $g, 'template_slug', __( 'Select website template', 'ecommerce-saas-manager' ), 'template_selector', array( 'is_required' => 1 ) ) );
		$add( self::q( $g, 'homepage_sections', __( 'Homepage sections', 'ecommerce-saas-manager' ), 'multi_select', array( 'options' => array( 'hero' => 'Hero banner', 'categories' => 'Featured categories', 'featured_products' => 'Featured products', 'promo' => 'Promotional banner', 'new_arrivals' => 'New arrivals', 'reviews' => 'Customer reviews', 'newsletter' => 'Newsletter', 'business_info' => 'Business information' ) ) ) );
		$add( self::q( $g, 'generate_sample_content', __( 'Generate sample products and categories?', 'ecommerce-saas-manager' ), 'toggle', array( 'default_value' => '1', 'help_text' => __( 'Sample products are marked as samples and can be removed in one click.', 'ecommerce-saas-manager' ) ) ) );

		// --- Domain (section 04 step 16). ---
		$g = 'domain';
		$add( self::q( $g, 'subdomain', __( 'Website subdomain', 'ecommerce-saas-manager' ), 'text', array( 'is_required' => 1, 'placeholder' => 'yourstore', 'help_text' => __( 'Your store address will be yourstore.myecommercey.com.', 'ecommerce-saas-manager' ), 'validation' => array( 'pattern' => '^[a-z0-9]([a-z0-9-]{1,61}[a-z0-9])?$' ) ) ) );
		$add( self::q( $g, 'custom_domain', __( 'Custom domain (optional)', 'ecommerce-saas-manager' ), 'text', array( 'placeholder' => 'www.yourstore.com' ) ) );

		return $questions;
	}

	/**
	 * Default wizard settings.
	 *
	 * @return array
	 */
	public static function default_wizard_settings() {
		return array(
			'enabled'             => 1,
			'save_progress'       => 1,
			'allow_resume'        => 1,
			'session_expiry_days' => 30,
			'require_subscription' => 1,
			'steps'               => array_keys( self::wizard_steps() ),
		);
	}
}
