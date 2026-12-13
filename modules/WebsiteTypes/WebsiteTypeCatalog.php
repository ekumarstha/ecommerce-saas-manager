<?php
/**
 * Seeded website types and business categories (spec sections 05-06).
 *
 * @package EcommerceSaasManager\Modules\WebsiteTypes
 */

namespace EcommerceSaasManager\Modules\WebsiteTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default website type/category definitions. Seeded once and then
 * fully editable; admin edits are never overwritten.
 */
class WebsiteTypeCatalog {

	/**
	 * The 20 default website types.
	 *
	 * @return array[]
	 */
	public static function website_types() {
		$rows = array(
			array( 'General eCommerce Store', 'general-ecommerce', '🛍️', 'general', 'general-store' ),
			array( 'Restaurant Website', 'restaurant', '🍽️', 'restaurant', 'indian-restaurant' ),
			array( 'Grocery Store', 'grocery', '🛒', 'grocery', 'grocery-store' ),
			array( 'Fashion Store', 'fashion', '👗', 'fashion', 'fashion-store' ),
			array( 'Electronics Store', 'electronics', '💻', 'electronics', 'electronics-store' ),
			array( 'Beauty Store', 'beauty', '💄', 'beauty', 'beauty-store' ),
			array( 'Jewelry Store', 'jewelry', '💎', 'jewelry', 'jewelry-store' ),
			array( 'Furniture Store', 'furniture', '🛋️', 'furniture', 'furniture-store' ),
			array( 'Digital Product Store', 'digital-products', '⬇️', 'digital', 'digital-products' ),
			array( 'Wholesale Store', 'wholesale', '📦', 'wholesale', 'wholesale-store' ),
			array( 'Service Business', 'service-business', '🧰', 'service', 'service-business' ),
			array( 'Bakery Store', 'bakery', '🥐', 'bakery', 'bakery-store' ),
			array( 'Pet Supplies Store', 'pet-supplies', '🐾', 'pets', 'pet-store' ),
			array( 'Health and Wellness Store', 'health-wellness', '🌿', 'wellness', 'wellness-store' ),
			array( 'Sports and Fitness Store', 'sports-fitness', '🏋️', 'sports', 'sports-store' ),
			array( 'Gift Store', 'gift', '🎁', 'gifts', 'gift-store' ),
			array( 'Home and Garden Store', 'home-garden', '🏠', 'home-garden', 'home-garden-store' ),
			array( 'Book Store', 'book', '📚', 'books', 'book-store' ),
			array( 'Auto Parts Store', 'auto-parts', '🚗', 'automotive', 'auto-parts-store' ),
			array( 'Custom Business Website', 'custom-business', '✨', 'custom', 'general-store' ),
		);

		$types = array();
		foreach ( $rows as $index => $row ) {
			$is_digital    = 'digital-products' === $row[1];
			$is_restaurant = 'restaurant' === $row[1];
			$types[]       = array(
				'name'                      => $row[0],
				'slug'                      => $row[1],
				'description'               => sprintf(
					/* translators: %s: website type name. */
					__( 'Ready-made %s websites with category templates, sample content and guided store setup.', 'ecommerce-saas-manager' ),
					$row[0]
				),
				'icon'                      => $row[2],
				'preview_image'             => '',
				'product_types'             => $is_digital
					? array( 'virtual', 'downloadable', 'simple' )
					: ( $is_restaurant ? array( 'food', 'simple', 'variable' ) : array( 'physical', 'simple', 'variable' ) ),
				'shipping_methods'          => $is_digital
					? array( 'none' )
					: ( $is_restaurant ? array( 'local_pickup', 'local_delivery', 'flat_rate' ) : array( 'flat_rate', 'free_shipping', 'local_pickup' ) ),
				'default_homepage_pattern'  => 'homepage-' . $row[3],
				'default_template_category' => $row[3],
				'default_sample_dataset'    => $row[4],
				'required_plugins'          => array( 'woocommerce', 'ecommerce-saas-manager', 'saas-ecommerce-blocks' ),
				'required_blocks'           => array( 'saas/hero-banner', 'saas/category-grid', 'saas/product-grid', 'saas/business-hours', 'saas/contact-info' ),
				'allowed_plan_ids'          => array(),
				'display_order'             => ( $index + 1 ) * 10,
				'status'                    => 'active',
			);
		}
		return $types;
	}

	/**
	 * Seeded business categories by website type slug (spec section 06).
	 *
	 * @return array<string,string[]>
	 */
	public static function categories() {
		return array(
			'restaurant'  => array( 'Indian Restaurant', 'Nepali Restaurant', 'Chinese Restaurant', 'Pizza Restaurant', 'Mexican Restaurant', 'Thai Restaurant', 'American Restaurant', 'Cafe', 'Bakery', 'Food Truck', 'Fast Food' ),
			'fashion'     => array( "Men's Clothing", "Women's Clothing", "Children's Clothing", 'Shoes', 'Handbags', 'Accessories', 'Traditional Clothing', 'Sportswear' ),
			'grocery'     => array( 'General Grocery', 'Organic Grocery', 'International Grocery', 'Fresh Produce', 'Meat and Seafood', 'Dairy Products', 'Snacks and Beverages' ),
			'electronics' => array( 'Mobile Phones', 'Computers', 'Accessories', 'Audio Products', 'Smart Home', 'Cameras', 'Gaming Products' ),
			'general-ecommerce' => array( 'General Store', 'Retail Store', 'Online Shop', 'Department Store', 'Convenience Store' ),
			'beauty' => array( 'Skincare', 'Makeup', 'Hair Care', 'Fragrances', 'Salon Supplies' ),
			'jewelry' => array( 'Gold Jewelry', 'Silver Jewelry', 'Diamond Jewelry', 'Fashion Jewelry', 'Watches' ),
			'furniture' => array( 'Living Room', 'Bedroom', 'Office Furniture', 'Outdoor Furniture', 'Home Decor' ),
			'digital-products' => array( 'Ebooks', 'Courses', 'Software', 'Music', 'Templates', 'Graphics' ),
			'wholesale' => array( 'Wholesale General', 'Food Wholesale', 'Clothing Wholesale', 'Electronics Wholesale' ),
			'service-business' => array( 'Home Services', 'Cleaning', 'Repair Services', 'Consulting', 'Salon and Spa' ),
			'bakery' => array( 'Bakery', 'Cake Shop', 'Pastry Shop', 'Coffee and Bakery' ),
			'pet-supplies' => array( 'Dog Supplies', 'Cat Supplies', 'Pet Food', 'Aquarium', 'Bird Supplies' ),
			'health-wellness' => array( 'Vitamins', 'Fitness', 'Organic Products', 'Medical Supplies', 'Personal Care' ),
			'sports-fitness' => array( 'Team Sports', 'Soccer Uniforms', 'Training Equipment', 'Sports Apparel', 'Goalkeeping Gear', 'Custom Gear', 'Gym Equipment', 'Outdoor Gear', 'Bicycles' ),
			'gift' => array( 'Gift Shop', 'Flowers', 'Personalized Gifts', 'Party Supplies', 'Souvenirs' ),
			'home-garden' => array( 'Garden Supplies', 'Tools', 'Kitchen', 'Home Decor', 'Plants' ),
			'book' => array( 'Fiction', 'Non-Fiction', 'Children Books', 'Educational', 'Comics' ),
			'auto-parts' => array( 'Car Parts', 'Motorcycle Parts', 'Tires', 'Accessories', 'Tools' ),
			'custom-business' => array( 'Custom Business', 'Other Business' ),
		);
	}

	/**
	 * Category determination defaults (spec section 06): choosing a
	 * category pre-selects these; every value stays editable.
	 *
	 * @param string $type_slug Website type slug.
	 * @param string $category_slug Category slug.
	 * @return array
	 */
	public static function category_defaults( $type_slug, $category_slug ) {
		$dataset = 'general-store';
		if ( 'restaurant' === $type_slug ) {
			$dataset = false !== strpos( $category_slug, 'pizza' ) ? 'pizza-restaurant' : 'indian-restaurant';
		} elseif ( 'fashion' === $type_slug ) {
			$dataset = 'fashion-store';
		} elseif ( 'grocery' === $type_slug ) {
			$dataset = 'grocery-store';
		} elseif ( 'digital-products' === $type_slug || 'digital' === $type_slug ) {
			$dataset = 'digital-products';
		} elseif ( 'sports-fitness' === $type_slug || 'sports' === $type_slug ) {
			$dataset = 'sports-store';
		} elseif ( 'electronics' === $type_slug ) {
			$dataset = 'electronics-store';
		}

		return array(
			'template_category'    => $type_slug,
			'sample_dataset'       => $dataset,
			'homepage_sections'    => array( 'hero', 'categories', 'featured_products', 'promo', 'new_arrivals', 'reviews', 'newsletter' ),
			'navigation'           => 'restaurant' === $type_slug
				? array( 'Home', 'Menu', 'Order Online', 'About', 'Catering', 'Contact' )
				: array( 'Home', 'Shop', 'Categories', 'New Arrivals', 'Offers', 'About', 'Contact' ),
			'colors'               => array( 'primary' => '#0866f5', 'secondary' => '#09285d', 'accent' => '#ef233c' ),
			'product_card_style'   => 'restaurant' === $type_slug ? 'restaurant' : 'modern',
			'recommended_plugins'  => array( 'woocommerce', 'saas-ecommerce-blocks' ),
			'recommended_payments' => array( 'stripe', 'paypal', 'cash_on_delivery' ),
			'recommended_shipping' => 'restaurant' === $type_slug
				? array( 'local_pickup', 'local_delivery' )
				: array( 'flat_rate', 'free_shipping', 'local_pickup' ),
		);
	}

	/**
	 * Seeded template registry rows (the sixteen bundled packages
	 * in templates/; source of truth is the saas-templates repo).
	 *
	 * @return array[]
	 */
	public static function templates() {
		return array(
			array(
				'name'              => 'General Modern',
				'slug'              => 'general-modern',
				'description'       => __( 'Modern general eCommerce storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'general-ecommerce',
				'categories'        => array( 'general', 'retail' ),
				'is_premium'        => 0,
				'display_order'     => 10,
			),
			array(
				'name'              => 'General Classic',
				'slug'              => 'general-classic',
				'description'       => __( 'Classic general storefront layout.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'general-ecommerce',
				'categories'        => array( 'general', 'retail' ),
				'is_premium'        => 0,
				'display_order'     => 15,
			),
			array(
				'name'              => 'General Bold',
				'slug'              => 'general-bold',
				'description'       => __( 'Bold colorful general eCommerce storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'general-ecommerce',
				'categories'        => array( 'general', 'retail' ),
				'is_premium'        => 0,
				'display_order'     => 17,
			),
			array(
				'name'              => 'Modern Restaurant',
				'slug'              => 'restaurant-modern',
				'description'       => __( 'Restaurant storefront with menu, pickup and delivery sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'restaurant',
				'categories'        => array( 'indian', 'nepali', 'pizza', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 20,
			),
			array(
				'name'              => 'Traditional Restaurant',
				'slug'              => 'restaurant-traditional',
				'description'       => __( 'Traditional restaurant storefront with menu sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'restaurant',
				'categories'        => array( 'general', 'traditional' ),
				'is_premium'        => 0,
				'display_order'     => 25,
			),
			array(
				'name'              => 'Indian Restaurant',
				'slug'              => 'indian-restaurant',
				'description'       => __( 'Indian/Nepali restaurant storefront with menu, pickup and delivery.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'restaurant',
				'categories'        => array( 'indian', 'nepali' ),
				'is_premium'        => 0,
				'display_order'     => 27,
			),
			array(
				'name'              => 'Pizza Restaurant',
				'slug'              => 'pizza-restaurant',
				'description'       => __( 'Pizza restaurant storefront with menu and ordering sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'restaurant',
				'categories'        => array( 'pizza' ),
				'is_premium'        => 0,
				'display_order'     => 28,
			),
			array(
				'name'              => 'Elegant Restaurant',
				'slug'              => 'restaurant-elegant',
				'description'       => __( 'Premium fine-dining restaurant storefront with menu sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'restaurant',
				'categories'        => array( 'indian', 'nepali', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 29,
			),
			array(
				'name'              => 'Fashion Modern',
				'slug'              => 'fashion-modern',
				'description'       => __( 'Premium fashion storefront with collections and sale sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'fashion',
				'categories'        => array( 'fashion', 'clothing', 'boutique' ),
				'is_premium'        => 1,
				'display_order'     => 30,
			),
			array(
				'name'              => 'Fashion Luxury',
				'slug'              => 'fashion-luxury',
				'description'       => __( 'Premium luxury fashion storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'fashion',
				'categories'        => array( 'fashion', 'luxury', 'boutique' ),
				'is_premium'        => 1,
				'display_order'     => 35,
			),
			array(
				'name'              => 'Fashion Minimal',
				'slug'              => 'fashion-minimal',
				'description'       => __( 'Clean minimal fashion storefront with essentials and new arrivals.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'fashion',
				'categories'        => array( 'clothing', 'shoes', 'accessories', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 37,
			),
			array(
				'name'              => 'Grocery Modern',
				'slug'              => 'grocery-modern',
				'description'       => __( 'Grocery storefront with category aisles and delivery sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'grocery',
				'categories'        => array( 'grocery', 'organic', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 40,
			),
			array(
				'name'              => 'Fresh Market Grocery',
				'slug'              => 'grocery-fresh',
				'description'       => __( 'Fresh market grocery storefront with local delivery sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'grocery',
				'categories'        => array( 'grocery', 'organic', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 45,
			),
			array(
				'name'              => 'Digital Modern',
				'slug'              => 'digital-modern',
				'description'       => __( 'Digital products storefront with downloads and licensing sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'digital-products',
				'categories'        => array( 'digital', 'ebooks', 'software' ),
				'is_premium'        => 0,
				'display_order'     => 50,
			),
			array(
				'name'              => 'Creator Digital',
				'slug'              => 'digital-creator',
				'description'       => __( 'Creator digital storefront for downloads, courses and templates.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'digital-products',
				'categories'        => array( 'digital', 'ebooks', 'courses', 'software', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 55,
			),
			array(
				'name'              => 'Sports Modern',
				'slug'              => 'sports-modern',
				'description'       => __( 'Green sports/team storefront with uniforms, equipment, categories and custom team gear sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'sports-fitness',
				'categories'        => array( 'sports', 'soccer', 'team-sports', 'fitness', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 60,
			),
		);
	}
}
