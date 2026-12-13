<?php
/**
 * Plan catalog: feature definitions, limit definitions, billing
 * cycles and the default plans (spec sections 11 and 12).
 *
 * This is seed/reference data only. Once seeded, the database rows are
 * the source of truth and are fully editable from the admin — the
 * feature/limit engine always reads the tables, never this file.
 *
 * @package EcommerceSaasManager\Modules\Plans
 */

namespace EcommerceSaasManager\Modules\Plans;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static plan catalog definitions.
 */
class PlanCatalog {

	/**
	 * Billing cycles a plan price can use (spec section 11).
	 *
	 * @return array<string,string> Cycle key => label.
	 */
	public static function billing_cycles() {
		return array(
			'free'      => __( 'Free', 'ecommerce-saas-manager' ),
			'monthly'   => __( 'Monthly', 'ecommerce-saas-manager' ),
			'quarterly' => __( 'Quarterly', 'ecommerce-saas-manager' ),
			'six_month' => __( 'Six months', 'ecommerce-saas-manager' ),
			'yearly'    => __( 'Yearly', 'ecommerce-saas-manager' ),
			'one_time'  => __( 'One-time', 'ecommerce-saas-manager' ),
		);
	}

	/** Shared premium/allowance eligibility (client mirrors this). */
	public static function template_eligible( $features, $allowed_templates, $template_slug, $is_premium ) {
		if ( $is_premium && ! in_array( 'premium_themes', (array) $features, true ) ) { return false; }
		if ( $allowed_templates && ! in_array( $template_slug, (array) $allowed_templates, true ) ) { return false; }
		return true;
	}

	/**
	 * Feature catalog (spec section 11 feature list, plus the basic
	 * theme/plugin/report features named in section 12).
	 *
	 * @return array[] Each: key, name, category.
	 */
	public static function features() {
		$features = array(
			array( 'basic_themes', 'Basic themes', 'themes' ),
			array( 'premium_themes', 'Premium themes', 'themes' ),
			array( 'basic_plugins', 'Basic plugins', 'plugins' ),
			array( 'premium_plugins', 'Premium plugins', 'plugins' ),
			array( 'custom_domain', 'Custom domain', 'domain' ),
			array( 'product_variations', 'Product variations', 'products' ),
			array( 'digital_products', 'Digital products', 'products' ),
			array( 'downloadable_products', 'Downloadable products', 'products' ),
			array( 'product_import', 'Product import', 'products' ),
			array( 'product_export', 'Product export', 'products' ),
			array( 'customer_export', 'Customer export', 'customers' ),
			array( 'order_export', 'Order export', 'orders' ),
			array( 'coupons', 'Coupons', 'marketing' ),
			array( 'gift_cards', 'Gift cards', 'marketing' ),
			array( 'wishlist', 'Wishlist', 'marketing' ),
			array( 'loyalty_rewards', 'Loyalty rewards', 'marketing' ),
			array( 'abandoned_cart', 'Abandoned cart', 'marketing' ),
			array( 'basic_reports', 'Basic reports', 'reports' ),
			array( 'advanced_analytics', 'Advanced analytics', 'reports' ),
			array( 'advanced_reports', 'Advanced reports', 'reports' ),
			array( 'custom_smtp', 'Custom SMTP', 'email' ),
			array( 'google_login', 'Google login', 'authentication' ),
			array( 'apple_login', 'Apple login', 'authentication' ),
			array( 'custom_api_access', 'API access', 'api' ),
			array( 'webhooks', 'Webhooks', 'api' ),
			array( 'custom_css', 'Custom CSS', 'customization' ),
			array( 'white_label_branding', 'White-label branding', 'customization' ),
			array( 'automatic_backups', 'Automatic backups', 'platform' ),
			array( 'priority_support', 'Priority support', 'support' ),
			array( 'multi_language', 'Multi-language', 'platform' ),
			array( 'multi_currency', 'Multi-currency', 'platform' ),
			array( 'shipping_integrations', 'Shipping integrations', 'integrations' ),
			array( 'tax_integrations', 'Tax integrations', 'integrations' ),
			array( 'marketing_integrations', 'Marketing integrations', 'integrations' ),
		);

		$catalog = array();
		$order   = 0;
		foreach ( $features as $feature ) {
			$order += 10;
			$catalog[] = array(
				'feature_key'   => $feature[0],
				'name'          => $feature[1],
				'category'      => $feature[2],
				'display_order' => $order,
			);
		}

		return $catalog;
	}

	/**
	 * All feature keys.
	 *
	 * @return string[]
	 */
	public static function feature_keys() {
		$keys = array();
		foreach ( self::features() as $feature ) {
			$keys[] = $feature['feature_key'];
		}
		return $keys;
	}

	/**
	 * Resource limit definitions (spec section 11). Every limit
	 * supports a numeric value or unlimited.
	 *
	 * @return array<string,array> Limit key => label + unit.
	 */
	public static function limits() {
		return array(
			'websites'             => array( 'label' => __( 'Websites', 'ecommerce-saas-manager' ), 'unit' => 'websites' ),
			'products'             => array( 'label' => __( 'Products (per website)', 'ecommerce-saas-manager' ), 'unit' => 'products' ),
			'product_variations'   => array( 'label' => __( 'Product variations', 'ecommerce-saas-manager' ), 'unit' => 'variations' ),
			'categories'           => array( 'label' => __( 'Categories', 'ecommerce-saas-manager' ), 'unit' => 'categories' ),
			'customers'            => array( 'label' => __( 'Customers', 'ecommerce-saas-manager' ), 'unit' => 'customers' ),
			'monthly_orders'       => array( 'label' => __( 'Monthly orders', 'ecommerce-saas-manager' ), 'unit' => 'orders' ),
			'storage_mb'           => array( 'label' => __( 'Storage', 'ecommerce-saas-manager' ), 'unit' => 'MB' ),
			'media_uploads'        => array( 'label' => __( 'Media uploads', 'ecommerce-saas-manager' ), 'unit' => 'uploads' ),
			'max_file_size_mb'     => array( 'label' => __( 'Maximum file size', 'ecommerce-saas-manager' ), 'unit' => 'MB' ),
			'employees'            => array( 'label' => __( 'Additional employees', 'ecommerce-saas-manager' ), 'unit' => 'employees' ),
			'custom_domains'       => array( 'label' => __( 'Custom domains', 'ecommerce-saas-manager' ), 'unit' => 'domains' ),
			'monthly_emails'       => array( 'label' => __( 'Monthly emails', 'ecommerce-saas-manager' ), 'unit' => 'emails' ),
			'monthly_sms'          => array( 'label' => __( 'Monthly SMS', 'ecommerce-saas-manager' ), 'unit' => 'sms' ),
			'monthly_api_requests' => array( 'label' => __( 'Monthly API requests', 'ecommerce-saas-manager' ), 'unit' => 'requests' ),
			'coupons'              => array( 'label' => __( 'Coupons', 'ecommerce-saas-manager' ), 'unit' => 'coupons' ),
		);
	}

	/**
	 * The four default plans (spec section 12), seeded once and fully
	 * editable afterwards. Limit value null means unlimited. Limits the
	 * spec does not mention for a plan are unlimited, except where the
	 * matching feature is off (custom domains / API requests = 0).
	 *
	 * @return array[] Plan definitions.
	 */
	public static function default_plans() {
		$basic = array( 'basic_themes', 'basic_plugins', 'basic_reports' );

		$business_features = array_merge(
			$basic,
			array(
				'premium_themes',
				'premium_plugins',
				'custom_domain',
				'advanced_reports',
				'product_import',
				'product_export',
				'custom_smtp',
				'google_login',
				'apple_login',
			)
		);

		$professional_features = array_merge(
			$business_features,
			array(
				'advanced_analytics',
				'custom_api_access',
				'webhooks',
				'loyalty_rewards',
				'abandoned_cart',
				'white_label_branding',
			)
		);

		return array(
			array(
				'name'              => 'Starter',
				'slug'              => 'starter',
				'short_description' => __( 'For new stores getting started.', 'ecommerce-saas-manager' ),
				'description'       => __( 'One website with basic themes, plugins and reports.', 'ecommerce-saas-manager' ),
				'display_order'     => 10,
				'prices'            => array(
					'monthly' => array( 'price' => 19.99, 'trial_enabled' => 1, 'trial_days' => 7 ),
					'yearly'  => array( 'price' => 199.99, 'trial_enabled' => 1, 'trial_days' => 7 ),
				),
				'limits'            => array(
					'websites'             => 1,
					'products'             => 100,
					'customers'            => null,
					'monthly_orders'       => null,
					'storage_mb'           => 1024,
					'employees'            => 0,
					'custom_domains'       => 0,
					'monthly_api_requests' => 0,
				),
				'features'          => $basic,
			),
			array(
				'name'              => 'Business',
				'slug'              => 'business',
				'short_description' => __( 'For growing businesses.', 'ecommerce-saas-manager' ),
				'description'       => __( 'Custom domain, premium themes, selected premium plugins and advanced reports.', 'ecommerce-saas-manager' ),
				'display_order'     => 20,
				'prices'            => array(
					'monthly' => array( 'price' => 39.99, 'trial_enabled' => 1, 'trial_days' => 7 ),
					'yearly'  => array( 'price' => 399.99, 'trial_enabled' => 1, 'trial_days' => 7 ),
				),
				'limits'            => array(
					'websites'       => 1,
					'products'       => 1000,
					'customers'      => null,
					'monthly_orders' => null,
					'storage_mb'     => 5120,
					'employees'      => 5,
					'custom_domains' => null,
				),
				'features'          => $business_features,
			),
			array(
				'name'              => 'Professional',
				'slug'              => 'professional',
				'short_description' => __( 'For established stores that need more power.', 'ecommerce-saas-manager' ),
				'description'       => __( 'Three websites, premium themes and plugins, advanced analytics, API access and webhooks.', 'ecommerce-saas-manager' ),
				'display_order'     => 30,
				'prices'            => array(
					'monthly' => array( 'price' => 79.99, 'trial_enabled' => 1, 'trial_days' => 7 ),
					'yearly'  => array( 'price' => 799.99, 'trial_enabled' => 1, 'trial_days' => 7 ),
				),
				'limits'            => array(
					'websites'       => 3,
					'products'       => 10000,
					'customers'      => null,
					'monthly_orders' => null,
					'storage_mb'     => 20480,
					'employees'      => 15,
					'custom_domains' => null,
				),
				'features'          => $professional_features,
			),
			array(
				'name'              => 'Enterprise',
				'slug'              => 'enterprise',
				'short_description' => __( 'For large businesses and teams.', 'ecommerce-saas-manager' ),
				'description'       => __( 'Ten websites, all approved themes, plugins and premium features, priority support and advanced backups.', 'ecommerce-saas-manager' ),
				'display_order'     => 40,
				// No free trial is specified for Enterprise in spec section 12.
				'prices'            => array(
					'monthly' => array( 'price' => 149.99, 'trial_enabled' => 0, 'trial_days' => 0 ),
					'yearly'  => array( 'price' => 1499.99, 'trial_enabled' => 0, 'trial_days' => 0 ),
				),
				'limits'            => array(
					'websites'       => 10,
					'products'       => null,
					'customers'      => null,
					'monthly_orders' => null,
					'storage_mb'     => 102400,
					'employees'      => 50,
					'custom_domains' => null,
				),
				// All approved themes, plugins and premium features.
				'features'          => self::feature_keys(),
			),
		);
	}
}
