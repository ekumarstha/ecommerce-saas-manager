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
	 * Child theme slug for a bundled template (website-type design).
	 *
	 * Every template has its own child theme of Shopeyai Storefront
	 * (shopeyai-child-themes repo) so owners see/select it in
	 * Appearance > Themes and the template demo site runs the same
	 * theme. Sports Modern keeps its existing child theme.
	 *
	 * @param string $template_slug Template slug.
	 * @return string Theme stylesheet slug.
	 */
	public static function child_theme_slug( $template_slug ) {
		$map = array(
			'general-modern'         => 'shopeyai-general-modern',
			'general-classic'        => 'shopeyai-general-classic',
			'general-bold'           => 'shopeyai-general-bold',
			'fashion-modern'         => 'shopeyai-fashion-modern',
			'fashion-luxury'         => 'shopeyai-fashion-luxury',
			'fashion-minimal'        => 'shopeyai-fashion-minimal',
			'grocery-modern'         => 'shopeyai-grocery-modern',
			'grocery-fresh'          => 'shopeyai-grocery-fresh',
			'digital-modern'         => 'shopeyai-digital-modern',
			'digital-creator'        => 'shopeyai-digital-creator',
			'electronics-modern'   => 'shopeyai-electronics-modern',
			'electronics-classic'  => 'shopeyai-electronics-classic',
			'electronics-bold'     => 'shopeyai-electronics-bold',
			'beauty-modern'        => 'shopeyai-beauty-modern',
			'beauty-classic'       => 'shopeyai-beauty-classic',
			'beauty-bold'          => 'shopeyai-beauty-bold',
			'jewelry-modern'       => 'shopeyai-jewelry-modern',
			'jewelry-classic'      => 'shopeyai-jewelry-classic',
			'jewelry-bold'         => 'shopeyai-jewelry-bold',
			'furniture-modern'     => 'shopeyai-furniture-modern',
			'furniture-classic'    => 'shopeyai-furniture-classic',
			'furniture-bold'       => 'shopeyai-furniture-bold',
			'pet-modern'           => 'shopeyai-pet-modern',
			'pet-classic'          => 'shopeyai-pet-classic',
			'pet-bold'             => 'shopeyai-pet-bold',
			'health-modern'        => 'shopeyai-health-modern',
			'health-classic'       => 'shopeyai-health-classic',
			'health-bold'          => 'shopeyai-health-bold',
			'gift-modern'          => 'shopeyai-gift-modern',
			'gift-classic'         => 'shopeyai-gift-classic',
			'gift-bold'            => 'shopeyai-gift-bold',
			'home-modern'          => 'shopeyai-home-modern',
			'home-classic'         => 'shopeyai-home-classic',
			'home-bold'            => 'shopeyai-home-bold',
			'book-modern'          => 'shopeyai-book-modern',
			'book-classic'         => 'shopeyai-book-classic',
			'book-bold'            => 'shopeyai-book-bold',
			'auto-modern'          => 'shopeyai-auto-modern',
			'auto-classic'         => 'shopeyai-auto-classic',
			'auto-bold'            => 'shopeyai-auto-bold',
			'grocery-classic'      => 'shopeyai-grocery-classic',
			'digital-classic'      => 'shopeyai-digital-classic',
			'sports-classic'       => 'shopeyai-sports-classic',
			'sports-bold'          => 'shopeyai-sports-bold',
			'sports-modern'          => 'myecommercey-sports',
			'book-org'              => 'shopeyai-book-org',
		);
		return isset( $map[ $template_slug ] ) ? $map[ $template_slug ] : 'saas-storefront';
	}

	/**
	 * Every theme slug a store owner may see/select: the parent
	 * Storefront plus all website-type child themes.
	 *
	 * @return string[]
	 */
	public static function owner_theme_slugs() {
		$slugs = array( 'saas-storefront' );
		foreach ( self::templates() as $definition ) {
			$slugs[] = self::child_theme_slug( $definition['slug'] );
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * The 15 default website types (Bakery, Restaurant, Custom
	 * Business, Service Business and Wholesale were removed
	 * 2026-12-18; existing stores on those
	 * types keep their type row, deactivated, and fall back to the
	 * general template/theme).
	 *
	 * @return array[]
	 */
	public static function website_types() {
		$rows = array(
			array( 'General eCommerce Store', 'general-ecommerce', '🛍️', 'general', 'general-store' ),
			array( 'Grocery Store', 'grocery', '🛒', 'grocery', 'grocery-store' ),
			array( 'Fashion Store', 'fashion', '👗', 'fashion', 'fashion-store' ),
			array( 'Electronics Store', 'electronics', '💻', 'electronics', 'electronics-store' ),
			array( 'Beauty Store', 'beauty', '💄', 'beauty', 'beauty-store' ),
			array( 'Jewelry Store', 'jewelry', '💎', 'jewelry', 'jewelry-store' ),
			array( 'Furniture Store', 'furniture', '🛋️', 'furniture', 'furniture-store' ),
			array( 'Digital Product Store', 'digital-products', '⬇️', 'digital', 'digital-products' ),
			array( 'Pet Supplies Store', 'pet-supplies', '🐾', 'pets', 'pet-store' ),
			array( 'Health and Wellness Store', 'health-wellness', '🌿', 'wellness', 'wellness-store' ),
			array( 'Sports and Fitness Store', 'sports-fitness', '🏋️', 'sports', 'sports-store' ),
			array( 'Gift Store', 'gift', '🎁', 'gifts', 'gift-store' ),
			array( 'Home and Garden Store', 'home-garden', '🏠', 'home-garden', 'home-garden-store' ),
			array( 'Book Store', 'book', '📚', 'books', 'book-store' ),
			array( 'Auto Parts Store', 'auto-parts', '🚗', 'automotive', 'auto-parts-store' ),
		);

		$types = array();
		foreach ( $rows as $index => $row ) {
			$is_digital    = 'digital-products' === $row[1];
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
					: array( 'physical', 'simple', 'variable' ),
				'shipping_methods'          => $is_digital
					? array( 'none' )
					: array( 'flat_rate', 'free_shipping', 'local_pickup' ),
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
			'general-ecommerce' => array( 'General Store', 'Retail Store', 'Online Shop', 'Department Store', 'Convenience Store', 'Variety Store', 'Discount Store', 'Wholesale Retail', 'Pop-up Shop', 'Marketplace Seller', 'Subscription Box', 'Local Store' ),
			'grocery' => array( 'General Grocery', 'Organic Grocery', 'International Grocery', 'Asian Grocery', 'Indian Grocery', 'Nepali Grocery', 'Mexican Grocery', 'Fresh Produce', 'Meat and Seafood', 'Dairy Products', 'Snacks and Beverages', 'Fresh Market', 'Convenience Grocery', 'Bulk Foods', 'Health Foods', 'Frozen Foods', 'Bakery Grocery', 'Spice Store' ),
			'fashion' => array( 'General Fashion', 'Men\'s Clothing', 'Women\'s Clothing', 'Children\'s Clothing', 'Shoes', 'Handbags', 'Accessories', 'Traditional Clothing', 'Ethnic Clothing', 'Sportswear', 'Luxury Fashion', 'Boutique', 'Streetwear', 'Formal Wear', 'Bridal Fashion', 'Maternity Fashion', 'Plus Size Fashion', 'Vintage Fashion', 'Jewelry Fashion', 'Watches', 'Sunglasses', 'Lingerie', 'Swimwear' ),
			'electronics' => array( 'Mobile Phones', 'Computers', 'Laptops', 'Accessories', 'Audio Products', 'Smart Home', 'Cameras', 'Gaming Products', 'TV and Home Theater', 'Wearables', 'Drones', 'Computer Parts', 'Networking', 'Printers', 'Home Appliances', 'Kitchen Appliances', 'Security Systems', 'Car Electronics' ),
			'beauty' => array( 'Skincare', 'Makeup', 'Hair Care', 'Fragrances', 'Salon Supplies', 'Nail Products', 'Bath and Body', 'Natural Beauty', 'Anti-Aging', 'Mens Grooming', 'Beauty Tools', 'Spa Products', 'Cosmetics', 'Perfume Store' ),
			'jewelry' => array( 'Gold Jewelry', 'Silver Jewelry', 'Diamond Jewelry', 'Fashion Jewelry', 'Watches', 'Bridal Jewelry', 'Gemstone Jewelry', 'Handmade Jewelry', 'Mens Jewelry', 'Luxury Watches', 'Earrings', 'Necklaces', 'Rings', 'Bracelets' ),
			'furniture' => array( 'Living Room', 'Bedroom', 'Office Furniture', 'Outdoor Furniture', 'Home Decor', 'Dining Room', 'Kitchen Furniture', 'Kids Furniture', 'Mattresses', 'Lighting', 'Rugs', 'Storage Furniture', 'Luxury Furniture', 'Modern Furniture', 'Traditional Furniture' ),
			'digital-products' => array( 'General Digital', 'Ebooks', 'Courses', 'Software', 'Music', 'Templates', 'Graphics', 'Creator Products', 'Stock Photos', 'Videos', 'Fonts', 'Plugins', 'Themes', 'Digital Art', 'Audiobooks', 'Podcasts', 'Memberships', 'Online Coaching' ),
			'pet-supplies' => array( 'Dog Supplies', 'Cat Supplies', 'Pet Food', 'Aquarium', 'Bird Supplies', 'Small Pets', 'Reptile Supplies', 'Horse Supplies', 'Pet Toys', 'Pet Grooming', 'Pet Health', 'Pet Clothing' ),
			'health-wellness' => array( 'Vitamins', 'Fitness', 'Organic Products', 'Medical Supplies', 'Personal Care', 'Supplements', 'Herbal Products', 'Yoga Products', 'Mental Wellness', 'Weight Loss', 'Sports Nutrition', 'Pharmacy', 'Natural Remedies', 'Wellness Spa' ),
			'sports-fitness' => array( 'Soccer', 'Team Sports', 'Soccer Uniforms', 'Fitness', 'Gym Equipment', 'Training Equipment', 'Sports Apparel', 'Goalkeeping Gear', 'Custom Gear', 'Outdoor Gear', 'Bicycles', 'Basketball', 'Baseball', 'Football', 'Tennis', 'Golf', 'Running', 'Yoga', 'Martial Arts', 'Fishing', 'Hunting', 'Camping', 'Winter Sports', 'Water Sports', 'Cycling', 'Skateboarding' ),
			'gift' => array( 'Gift Shop', 'Flowers', 'Personalized Gifts', 'Party Supplies', 'Souvenirs', 'Gift Baskets', 'Wedding Gifts', 'Birthday Gifts', 'Corporate Gifts', 'Holiday Gifts', 'Candles', 'Cards and Stationery', 'Toys and Games', 'Baby Gifts' ),
			'home-garden' => array( 'Garden Supplies', 'Tools', 'Kitchen', 'Home Decor', 'Plants', 'Outdoor Living', 'Lighting', 'Cleaning Supplies', 'Storage and Organization', 'Bathroom', 'Bedding', 'Home Improvement', 'Patio Furniture', 'Seeds and Bulbs' ),
			'book' => array( 'Fiction', 'Non-Fiction', 'Children Books', 'Educational', 'Comics', 'Manga', 'Religious Books', 'Business Books', 'Cookbooks', 'Audiobooks', 'Ebooks', 'Used Books', 'Textbooks', 'Magazines' ),
			'auto-parts' => array( 'Car Parts', 'Motorcycle Parts', 'Tires', 'Accessories', 'Tools', 'Car Audio', 'Performance Parts', 'Brakes', 'Engine Parts', 'Lighting', 'Interior Accessories', 'Exterior Accessories', 'Truck Parts', 'EV Accessories' ),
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
		if ( 'fashion' === $type_slug ) {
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

		$suggested = self::suggested_categories( $type_slug, $category_slug );
		return array(
			'template_category'    => $type_slug,
			'suggested_categories' => $suggested,
			'sample_dataset'       => $dataset,
			'homepage_sections'    => array( 'hero', 'categories', 'featured_products', 'promo', 'new_arrivals', 'reviews', 'newsletter' ),
			'navigation'           => array( 'Home', 'Shop', 'Categories', 'New Arrivals', 'Offers', 'About', 'Contact' ),
			'colors'               => array( 'primary' => '#0866f5', 'secondary' => '#09285d', 'accent' => '#ef233c' ),
			'product_card_style'   => 'modern',
			'recommended_plugins'  => array( 'woocommerce', 'saas-ecommerce-blocks' ),
			'recommended_payments' => array( 'stripe', 'paypal', 'cash_on_delivery' ),
			'recommended_shipping' => array( 'flat_rate', 'free_shipping', 'local_pickup' ),
		);
	}

	/**
	 * Suggested store product categories for a website subtype
	 * (business category). Used to auto-fill onboarding categories
	 * when the owner leaves them blank.
	 *
	 * @param string $type_slug Website type slug.
	 * @param string $category_slug Subtype slug.
	 * @return string[]
	 */
	public static function suggested_categories( $type_slug, $category_slug ) {
		$slug = strtolower( (string) $category_slug );
		$map  = array(
			'pizza' => array( 'Pizza', 'Sides', 'Drinks', 'Desserts', 'Deals' ),
			'indian' => array( 'Starters', 'Curries', 'Tandoori', 'Breads', 'Rice', 'Desserts', 'Drinks' ),
			'nepali' => array( 'Momo', 'Thali', 'Curries', 'Snacks', 'Drinks' ),
			'cafe' => array( 'Coffee', 'Tea', 'Bakery', 'Breakfast', 'Sandwiches' ),
			'soccer' => array( 'Soccer Uniforms', 'Soccer Balls', 'Training Equipment', 'Goalkeeping Gear', 'Accessories' ),
			'team' => array( 'Team Uniforms', 'Custom Gear', 'Training Equipment', 'Accessories' ),
			'fitness' => array( 'Gym Equipment', 'Fitness Apparel', 'Supplements', 'Accessories' ),
			'gym' => array( 'Gym Equipment', 'Weights', 'Fitness Apparel', 'Supplements' ),
			'men' => array( "Men's Clothing", 'Shoes', 'Accessories', 'New Arrivals', 'Sale' ),
			'women' => array( "Women's Clothing", 'Shoes', 'Handbags', 'Accessories', 'New Arrivals', 'Sale' ),
			'organic' => array( 'Organic Produce', 'Dairy & Eggs', 'Pantry', 'Snacks', 'Beverages' ),
			'fresh' => array( 'Fresh Produce', 'Meat & Seafood', 'Dairy & Eggs', 'Bakery', 'Pantry' ),
			'courses' => array( 'Courses', 'Ebooks', 'Templates', 'Bundles' ),
			'ebooks' => array( 'Ebooks', 'Audiobooks', 'Bundles' ),
			'software' => array( 'Software', 'Plugins', 'Templates', 'Licenses' ),
		);
		foreach ( $map as $needle => $categories ) {
			if ( false !== strpos( $slug, $needle ) ) {
				return $categories;
			}
		}
		switch ( strtolower( (string) $type_slug ) ) {
			case 'fashion':
				return array( 'New Arrivals', 'Clothing', 'Shoes', 'Accessories', 'Sale' );
			case 'grocery':
				return array( 'Fresh Produce', 'Pantry', 'Dairy & Eggs', 'Meat & Seafood', 'Snacks', 'Beverages' );
			case 'sports-fitness':
			case 'sports':
				return array( 'Team Uniforms', 'Training Equipment', 'Sports Apparel', 'Accessories', 'Custom Gear' );
			case 'digital-products':
				return array( 'Ebooks', 'Courses', 'Software', 'Templates' );
			default:
				return array( 'New Arrivals', 'Featured', 'Best Sellers', 'Sale' );
		}
	}

	/**
	 * Seeded template registry rows (the forty-five bundled packages
	 * in templates/; source of truth is the saas-templates repo).
	 *
	 * @return array[]
	 */
	public static function templates() {
		return array(
			array(
				'name'              => 'Shopeyai General Modern',
				'slug'              => 'general-modern',
				'description'       => __( 'Shopeyai: Modern general eCommerce storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'general-ecommerce',
				'categories'        => array( 'general', 'retail' ),
				'is_premium'        => 0,
				'display_order'     => 10,
			),
			array(
				'name'              => 'Shopeyai General Classic',
				'slug'              => 'general-classic',
				'description'       => __( 'Shopeyai: Classic general storefront layout.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'general-ecommerce',
				'categories'        => array( 'general', 'retail' ),
				'is_premium'        => 0,
				'display_order'     => 15,
			),
			array(
				'name'              => 'Shopeyai General Bold',
				'slug'              => 'general-bold',
				'description'       => __( 'Shopeyai: Bold colorful general eCommerce storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'general-ecommerce',
				'categories'        => array( 'general', 'retail' ),
				'is_premium'        => 0,
				'display_order'     => 17,
			),
			array(
				'name'              => 'Shopeyai Fashion Modern',
				'slug'              => 'fashion-modern',
				'description'       => __( 'Shopeyai: Premium fashion storefront with collections and sale sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'fashion',
				'categories'        => array( 'fashion', 'clothing', 'boutique' ),
				'is_premium'        => 1,
				'display_order'     => 30,
			),
			array(
				'name'              => 'Shopeyai Fashion Luxury',
				'slug'              => 'fashion-luxury',
				'description'       => __( 'Shopeyai: Premium luxury fashion storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'fashion',
				'categories'        => array( 'fashion', 'luxury', 'boutique' ),
				'is_premium'        => 1,
				'display_order'     => 35,
			),
			array(
				'name'              => 'Shopeyai Fashion Minimal',
				'slug'              => 'fashion-minimal',
				'description'       => __( 'Shopeyai: Clean minimal fashion storefront with essentials and new arrivals.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'fashion',
				'categories'        => array( 'clothing', 'shoes', 'accessories', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 37,
			),
			array(
				'name'              => 'Shopeyai Grocery Modern',
				'slug'              => 'grocery-modern',
				'description'       => __( 'Shopeyai: Grocery storefront with category aisles and delivery sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'grocery',
				'categories'        => array( 'grocery', 'organic', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 40,
			),
			array(
				'name'              => 'Shopeyai Fresh Market Grocery',
				'slug'              => 'grocery-fresh',
				'description'       => __( 'Shopeyai: Fresh market grocery storefront with local delivery sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'grocery',
				'categories'        => array( 'grocery', 'organic', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 45,
			),
			array(
				'name'              => 'Shopeyai Digital Modern',
				'slug'              => 'digital-modern',
				'description'       => __( 'Shopeyai: Digital products storefront with downloads and licensing sections.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'digital-products',
				'categories'        => array( 'digital', 'ebooks', 'software' ),
				'is_premium'        => 0,
				'display_order'     => 50,
			),
			array(
				'name'              => 'Shopeyai Creator Digital',
				'slug'              => 'digital-creator',
				'description'       => __( 'Shopeyai: Creator digital storefront for downloads, courses and templates.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'digital-products',
				'categories'        => array( 'digital', 'ebooks', 'courses', 'software', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 55,
			),
			array(
				'name'              => 'Shopeyai Sports Theme (Sports Modern)',
				'slug'              => 'sports-modern',
				'description'       => __( 'Shopeyai Sports theme: green sports/team storefront with uniforms, equipment, categories and custom team gear sections.', 'ecommerce-saas-manager' ),
				'theme_slug'        => 'myecommercey-sports',
				'website_type_slug' => 'sports-fitness',
				'categories'        => array( 'sports', 'team-sports', 'fitness', 'gym', 'training', 'uniforms', 'equipment', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 60,
			),
			array(
				'name'              => 'Shopeyai Modern Electronics Store',
				'slug'              => 'electronics-modern',
				'description'       => __( 'Shopeyai: Modern Electronics storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'electronics',
				'categories'        => array( 'electronics', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 70,
			),
			array(
				'name'              => 'Shopeyai Classic Electronics Store',
				'slug'              => 'electronics-classic',
				'description'       => __( 'Shopeyai: Classic Electronics storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'electronics',
				'categories'        => array( 'electronics', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 72,
			),
			array(
				'name'              => 'Shopeyai Bold Electronics Store',
				'slug'              => 'electronics-bold',
				'description'       => __( 'Shopeyai: Bold Electronics storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'electronics',
				'categories'        => array( 'electronics', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 74,
			),
			array(
				'name'              => 'Shopeyai Modern Beauty Store',
				'slug'              => 'beauty-modern',
				'description'       => __( 'Shopeyai: Modern Beauty storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'beauty',
				'categories'        => array( 'beauty', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 80,
			),
			array(
				'name'              => 'Shopeyai Classic Beauty Store',
				'slug'              => 'beauty-classic',
				'description'       => __( 'Shopeyai: Classic Beauty storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'beauty',
				'categories'        => array( 'beauty', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 82,
			),
			array(
				'name'              => 'Shopeyai Bold Beauty Store',
				'slug'              => 'beauty-bold',
				'description'       => __( 'Shopeyai: Bold Beauty storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'beauty',
				'categories'        => array( 'beauty', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 84,
			),
			array(
				'name'              => 'Shopeyai Modern Jewelry Store',
				'slug'              => 'jewelry-modern',
				'description'       => __( 'Shopeyai: Modern Jewelry storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'jewelry',
				'categories'        => array( 'jewelry', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 90,
			),
			array(
				'name'              => 'Shopeyai Classic Jewelry Store',
				'slug'              => 'jewelry-classic',
				'description'       => __( 'Shopeyai: Classic Jewelry storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'jewelry',
				'categories'        => array( 'jewelry', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 92,
			),
			array(
				'name'              => 'Shopeyai Bold Jewelry Store',
				'slug'              => 'jewelry-bold',
				'description'       => __( 'Shopeyai: Bold Jewelry storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'jewelry',
				'categories'        => array( 'jewelry', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 94,
			),
			array(
				'name'              => 'Shopeyai Modern Furniture Store',
				'slug'              => 'furniture-modern',
				'description'       => __( 'Shopeyai: Modern Furniture storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'furniture',
				'categories'        => array( 'furniture', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 100,
			),
			array(
				'name'              => 'Shopeyai Classic Furniture Store',
				'slug'              => 'furniture-classic',
				'description'       => __( 'Shopeyai: Classic Furniture storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'furniture',
				'categories'        => array( 'furniture', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 102,
			),
			array(
				'name'              => 'Shopeyai Bold Furniture Store',
				'slug'              => 'furniture-bold',
				'description'       => __( 'Shopeyai: Bold Furniture storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'furniture',
				'categories'        => array( 'furniture', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 104,
			),
			array(
				'name'              => 'Shopeyai Modern Pet Supplies',
				'slug'              => 'pet-modern',
				'description'       => __( 'Shopeyai: Modern Pet Supplies storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'pet-supplies',
				'categories'        => array( 'pet-supplies', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 110,
			),
			array(
				'name'              => 'Shopeyai Classic Pet Supplies',
				'slug'              => 'pet-classic',
				'description'       => __( 'Shopeyai: Classic Pet Supplies storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'pet-supplies',
				'categories'        => array( 'pet-supplies', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 112,
			),
			array(
				'name'              => 'Shopeyai Bold Pet Supplies',
				'slug'              => 'pet-bold',
				'description'       => __( 'Shopeyai: Bold Pet Supplies storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'pet-supplies',
				'categories'        => array( 'pet-supplies', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 114,
			),
			array(
				'name'              => 'Shopeyai Modern Health & Wellness',
				'slug'              => 'health-modern',
				'description'       => __( 'Shopeyai: Modern Health & Wellness storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'health-wellness',
				'categories'        => array( 'health-wellness', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 120,
			),
			array(
				'name'              => 'Shopeyai Classic Health & Wellness',
				'slug'              => 'health-classic',
				'description'       => __( 'Shopeyai: Classic Health & Wellness storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'health-wellness',
				'categories'        => array( 'health-wellness', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 122,
			),
			array(
				'name'              => 'Shopeyai Bold Health & Wellness',
				'slug'              => 'health-bold',
				'description'       => __( 'Shopeyai: Bold Health & Wellness storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'health-wellness',
				'categories'        => array( 'health-wellness', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 124,
			),
			array(
				'name'              => 'Shopeyai Modern Gift Store',
				'slug'              => 'gift-modern',
				'description'       => __( 'Shopeyai: Modern Gift Shop storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'gift',
				'categories'        => array( 'gift', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 130,
			),
			array(
				'name'              => 'Shopeyai Classic Gift Store',
				'slug'              => 'gift-classic',
				'description'       => __( 'Shopeyai: Classic Gift Shop storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'gift',
				'categories'        => array( 'gift', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 132,
			),
			array(
				'name'              => 'Shopeyai Bold Gift Store',
				'slug'              => 'gift-bold',
				'description'       => __( 'Shopeyai: Bold Gift Shop storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'gift',
				'categories'        => array( 'gift', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 134,
			),
			array(
				'name'              => 'Shopeyai Modern Home & Garden',
				'slug'              => 'home-modern',
				'description'       => __( 'Shopeyai: Modern Home & Garden storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'home-garden',
				'categories'        => array( 'home-garden', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 140,
			),
			array(
				'name'              => 'Shopeyai Classic Home & Garden',
				'slug'              => 'home-classic',
				'description'       => __( 'Shopeyai: Classic Home & Garden storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'home-garden',
				'categories'        => array( 'home-garden', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 142,
			),
			array(
				'name'              => 'Shopeyai Bold Home & Garden',
				'slug'              => 'home-bold',
				'description'       => __( 'Shopeyai: Bold Home & Garden storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'home-garden',
				'categories'        => array( 'home-garden', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 144,
			),
			array(
				'name'              => 'Shopeyai Modern Book Store',
				'slug'              => 'book-modern',
				'description'       => __( 'Shopeyai: Modern Book Store storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'book',
				'categories'        => array( 'book', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 150,
			),
			array(
				'name'              => 'Shopeyai Classic Book Store',
				'slug'              => 'book-classic',
				'description'       => __( 'Shopeyai: Classic Book Store storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'book',
				'categories'        => array( 'book', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 152,
			),
			array(
				'name'              => 'Shopeyai Bold Book Store',
				'slug'              => 'book-bold',
				'description'       => __( 'Shopeyai: Bold Book Store storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'book',
				'categories'        => array( 'book', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 154,
			),
			array(
				'name'              => 'Book Store Org',
				'slug'              => 'book-org',
				'description'       => __( 'Book Store Org: book store / organization storefront with book rows, video thumbs and a Donate box.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'book',
				'categories'        => array( 'book', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 156,
			),
			array(
				'name'              => 'Shopeyai Modern Auto Parts',
				'slug'              => 'auto-modern',
				'description'       => __( 'Shopeyai: Modern Auto Parts storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'auto-parts',
				'categories'        => array( 'auto-parts', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 160,
			),
			array(
				'name'              => 'Shopeyai Classic Auto Parts',
				'slug'              => 'auto-classic',
				'description'       => __( 'Shopeyai: Classic Auto Parts storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'auto-parts',
				'categories'        => array( 'auto-parts', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 162,
			),
			array(
				'name'              => 'Shopeyai Bold Auto Parts',
				'slug'              => 'auto-bold',
				'description'       => __( 'Shopeyai: Bold Auto Parts storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'auto-parts',
				'categories'        => array( 'auto-parts', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 164,
			),
			array(
				'name'              => 'Shopeyai Classic Grocery Store',
				'slug'              => 'grocery-classic',
				'description'       => __( 'Shopeyai: Classic Grocery storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'grocery',
				'categories'        => array( 'grocery', 'organic', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 49,
			),
			array(
				'name'              => 'Shopeyai Classic Digital Products',
				'slug'              => 'digital-classic',
				'description'       => __( 'Shopeyai: Classic Digital Products storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'digital-products',
				'categories'        => array( 'digital', 'ebooks', 'courses', 'software', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 59,
			),
			array(
				'name'              => 'Shopeyai Classic Sports',
				'slug'              => 'sports-classic',
				'description'       => __( 'Shopeyai: Classic Sports storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'sports-fitness',
				'categories'        => array( 'sports', 'team-sports', 'fitness', 'general' ),
				'is_premium'        => 0,
				'display_order'     => 64,
			),
			array(
				'name'              => 'Shopeyai Bold Sports',
				'slug'              => 'sports-bold',
				'description'       => __( 'Shopeyai: Bold Sports storefront.', 'ecommerce-saas-manager' ),
				'website_type_slug' => 'sports-fitness',
				'categories'        => array( 'sports', 'team-sports', 'fitness', 'general' ),
				'is_premium'        => 1,
				'display_order'     => 66,
			),
		);
	}
}
