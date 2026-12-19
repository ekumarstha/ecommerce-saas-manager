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

	/** 1 month free trial for new customers (no permanent free plan). */
	const TRIAL_DAYS = 30;

	/** Catalog revision; bump to re-sync existing plan rows once. */
	const CATALOG_VERSION = '2026-12-19-plans-v5';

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
			array( 'custom_domain', 'Custom Domain', 'domain' ),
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
			array( 'ai_website_builder', 'AI Website Builder', 'platform' ),
			array( 'website_hosting_ssl', 'Free SSL included + Free Website Hosting included', 'platform' ),
			array( 'payment_gateway', 'Payment Gateway Integration', 'payments' ),
			array( 'inventory_management', 'Inventory Management', 'products' ),
			array( 'basic_seo_tools', 'Basic SEO Tools', 'marketing' ),
			array( 'advanced_seo_tools', 'Advanced SEO Tools', 'marketing' ),
			array( 'sales_analytics', 'Sales Analytics', 'reports' ),
			array( 'email_support', 'Email Support', 'support' ),
			array( 'bulk_import_export', 'Bulk Product Import & Export', 'products' ),
			array( 'advanced_shipping_rules', 'Advanced Shipping Rules', 'shipping' ),
			array( 'advanced_marketing_tools', 'Advanced Marketing Tools', 'marketing' ),
			array( 'multiple_staff_accounts', 'Multiple Staff Accounts', 'platform' ),
			array( 'custom_integrations', 'Custom Integrations', 'integrations' ),
			array( 'advanced_security', 'Advanced Security', 'platform' ),
			array( 'dedicated_infrastructure', 'Dedicated Infrastructure Options', 'platform' ),
			array( 'custom_api_development', 'Custom API Development', 'api' ),
			array( 'dedicated_account_manager', 'Dedicated Account Manager', 'support' ),
			array( 'premium_support', 'Premium Support', 'support' ),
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
	 * The four plans (2026-12-15 pricing): Starter $14.99/mo,
	 * Professional $29.99/mo, Business $79.99/mo, Enterprise custom
	 * pricing. 1 month (30 days) free trial for new customers, no
	 * permanent free plan, no payment/card required during trial and
	 * no automatic charge without customer authorization
	 * (trial_card_required=0, auto_renew=0). Product limits count
	 * Product SKUs: each product or variant with a unique SKU counts
	 * as one. Limit value null means unlimited.
	 *
	 * @return array[] Plan definitions.
	 */
	public static function default_plans() {
		$trial = array( 'trial_enabled' => 1, 'trial_days' => self::TRIAL_DAYS, 'trial_card_required' => 0, 'auto_renew' => 0 );

		$starter_features = array(
			'basic_themes', 'basic_plugins', 'basic_reports', 'sales_analytics',
			'custom_domain', 'website_hosting_ssl', 'payment_gateway',
			'inventory_management', 'basic_seo_tools', 'email_support',
			'google_login', 'apple_login',
		);

		$professional_features = array_merge(
			$starter_features,
			array(
				'premium_themes', 'premium_plugins', 'ai_website_builder',
				'advanced_seo_tools', 'advanced_analytics', 'coupons',
				'abandoned_cart', 'marketing_integrations', 'priority_support',
				'custom_smtp', 'product_import', 'product_export',
			)
		);

		$business_features = array_merge(
			$professional_features,
			array(
				'multiple_staff_accounts', 'advanced_reports', 'custom_api_access',
				'webhooks', 'bulk_import_export', 'advanced_shipping_rules',
				'multi_currency', 'advanced_marketing_tools', 'loyalty_rewards',
				'white_label_branding', 'shipping_integrations',
			)
		);

		return array(
			array(
				'name'              => 'Starter',
				'slug'              => 'starter',
				'short_description' => __( '1 online store, 500 Product SKUs, basic templates. Free SSL included, Free Website Hosting included, Custom Domain. 1 month free trial.', 'ecommerce-saas-manager' ),
				'description'       => __( "1 Online Store\n500 Product SKUs\nBasic Website Templates\nFree SSL included\nFree Website Hosting included\nCustom Domain\nPayment Gateway Integration\nInventory Management\nBasic SEO Tools\nSales Analytics\nEmail Support", 'ecommerce-saas-manager' ),
				'display_order'     => 10,
				'is_recommended'    => 0,
				'prices'            => array(
					'monthly' => array_merge( array( 'price' => 14.99 ), $trial ),
					'yearly'  => array_merge( array( 'price' => 149.99 ), $trial ),
				),
				'limits'            => array(
					'websites'             => 1,
					'products'             => 500,
					'customers'            => null,
					'monthly_orders'       => null,
					'storage_mb'           => 1024,
					'employees'            => 0,
					'custom_domains'       => 1,
					'monthly_api_requests' => 0,
				),
				'features'          => $starter_features,
			),
			array(
				'name'              => 'Professional',
				'slug'              => 'professional',
				'short_description' => __( '1 online store, 5,000 Product SKUs, premium templates and AI Website Builder. Free SSL included, Free Website Hosting included, Custom Domain. 1 month free trial.', 'ecommerce-saas-manager' ),
				'description'       => __( "1 Online Store\n5,000 Product SKUs\nPremium Website Templates\nAI Website Builder\nFree SSL included\nFree Website Hosting included\nCustom Domain\nAdvanced SEO Tools\nInventory Management\nDiscount & Coupon Management\nAbandoned Cart Recovery\nMarketing Integrations\nAdvanced Sales Analytics\nPriority Support", 'ecommerce-saas-manager' ),
				'display_order'     => 20,
				'is_recommended'    => 1,
				'prices'            => array(
					'monthly' => array_merge( array( 'price' => 29.99 ), $trial ),
					'yearly'  => array_merge( array( 'price' => 299.99 ), $trial ),
				),
				'limits'            => array(
					'websites'             => 1,
					'products'             => 5000,
					'customers'            => null,
					'monthly_orders'       => null,
					'storage_mb'           => 5120,
					'employees'            => 5,
					'custom_domains'       => null,
					'monthly_api_requests' => 0,
				),
				'features'          => $professional_features,
			),
			array(
				'name'              => 'Business',
				'slug'              => 'business',
				'short_description' => __( '1 online store, 25,000 Product SKUs, everything in Professional plus API access. Free SSL included, Free Website Hosting included, Custom Domain. 1 month free trial.', 'ecommerce-saas-manager' ),
				'description'       => __( "1 Online Store\n25,000 Product SKUs\nEverything in Professional\nFree SSL included\nFree Website Hosting included\nCustom Domain\nMultiple Staff Accounts\nAdvanced Reports\nAPI Access\nBulk Product Import & Export\nAdvanced Shipping Rules\nMulti-Currency Support\nAdvanced Marketing Tools\nPriority Support", 'ecommerce-saas-manager' ),
				'display_order'     => 30,
				'is_recommended'    => 0,
				'prices'            => array(
					'monthly' => array_merge( array( 'price' => 79.99 ), $trial ),
					'yearly'  => array_merge( array( 'price' => 799.99 ), $trial ),
				),
				'limits'            => array(
					'websites'             => 1,
					'products'             => 25000,
					'customers'            => null,
					'monthly_orders'       => null,
					'storage_mb'           => 20480,
					'employees'            => 15,
					'custom_domains'       => null,
					'monthly_api_requests' => null,
				),
				'features'          => $business_features,
			),
			array(
				'name'              => 'Enterprise',
				'slug'              => 'enterprise',
				'short_description' => __( 'Custom pricing. Unlimited Product SKUs (custom capacity), multiple online stores, dedicated account manager. Free SSL included, Free Website Hosting included, Custom Domain.', 'ecommerce-saas-manager' ),
				'description'       => __( "Custom Pricing\nUnlimited Product SKUs (custom capacity)\nMultiple Online Stores\nEverything in Business\nFree SSL included\nFree Website Hosting included\nCustom Domain\nCustom Integrations\nAdvanced Security\nDedicated Infrastructure Options\nCustom API Development\nDedicated Account Manager\nPremium Support", 'ecommerce-saas-manager' ),
				'display_order'     => 40,
				'is_recommended'    => 0,
				// Custom pricing: no self-serve price rows. Contact sales.
				'prices'            => array(),
				'limits'            => array(
					'websites'             => null,
					'products'             => null,
					'customers'            => null,
					'monthly_orders'       => null,
					'storage_mb'           => 102400,
					'employees'            => null,
					'custom_domains'       => null,
					'monthly_api_requests' => null,
				),
				// Everything in Business plus all remaining features.
				'features'          => self::feature_keys(),
			),
		);
	}
}
