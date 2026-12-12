<?php
/**
 * Unit tests for website types + onboarding catalog/engine rules
 * (Smart Builder spec sections 05-07). Pure logic; no WordPress.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Onboarding\OnboardingCatalog;
use EcommerceSaasManager\Modules\Onboarding\OnboardingService;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Website type / onboarding tests.
 */
class OnboardingCatalogTest extends TestCase {

	/**
	 * Twenty default website types with unique slugs.
	 */
	public function test_twenty_website_types() {
		$types = WebsiteTypeCatalog::website_types();
		$this->assertCount( 20, $types );
		$slugs = array_column( $types, 'slug' );
		$this->assertSame( $slugs, array_values( array_unique( $slugs ) ) );
		foreach ( array( 'general-ecommerce', 'restaurant', 'grocery', 'fashion', 'digital-products' ) as $slug ) {
			$this->assertContains( $slug, $slugs );
		}
	}

	/**
	 * Seeded categories match the spec section 06 examples.
	 */
	public function test_seeded_categories() {
		$categories = WebsiteTypeCatalog::categories();
		$this->assertContains( 'Indian Restaurant', $categories['restaurant'] );
		$this->assertContains( 'Nepali Restaurant', $categories['restaurant'] );
		$this->assertContains( 'Pizza Restaurant', $categories['restaurant'] );
		$this->assertContains( "Women's Clothing", $categories['fashion'] );
		$this->assertContains( 'Organic Grocery', $categories['grocery'] );
		$this->assertContains( 'Mobile Phones', $categories['electronics'] );
	}

	/**
	 * Default questions cover business info + wizard, valid types,
	 * unique field names per scope, and no secret fields.
	 */
	public function test_default_questions() {
		$questions = OnboardingCatalog::default_questions();
		$this->assertGreaterThan( 50, count( $questions ) );

		$types  = OnboardingCatalog::field_types();
		$scopes = array();
		foreach ( $questions as $question ) {
			$this->assertArrayHasKey( $question['field_type'], $types );
			$this->assertFalse( OnboardingService::is_secret_field( $question['field_name'] ) );
			$scope = $question['website_type_slug'] . ':' . $question['field_name'];
			$this->assertArrayNotHasKey( $scope, $scopes );
			$scopes[ $scope ] = true;
		}

		$fields = array_column( $questions, 'field_name' );
		foreach ( array( 'business_name', 'business_email', 'store_currency', 'shipping_methods', 'payment_methods', 'template_slug', 'subdomain' ) as $field ) {
			$this->assertContains( $field, $fields );
		}
	}

	/**
	 * Conditional examples from spec section 07.
	 */
	public function test_conditional_rules() {
		$flat_rate = array(
			array(
				'rule_type'        => 'show',
				'source_field'     => 'shipping_methods',
				'operator'         => 'contains',
				'comparison_value' => 'flat_rate',
				'logic'            => 'and',
			),
		);
		$this->assertTrue( OnboardingService::is_visible( $flat_rate, array( 'shipping_methods' => array( 'flat_rate', 'local_pickup' ) ) ) );
		$this->assertFalse( OnboardingService::is_visible( $flat_rate, array( 'shipping_methods' => array( 'free_shipping' ) ) ) );

		$hide_for_digital = array(
			array(
				'rule_type'        => 'hide',
				'source_field'     => 'website_type',
				'operator'         => 'equals',
				'comparison_value' => 'digital-products',
				'logic'            => 'and',
			),
		);
		$this->assertFalse( OnboardingService::is_visible( $hide_for_digital, array( 'website_type' => 'digital-products' ) ) );
		$this->assertTrue( OnboardingService::is_visible( $hide_for_digital, array( 'website_type' => 'restaurant' ) ) );

		$stripe = array(
			array(
				'rule_type'        => 'show',
				'source_field'     => 'payment_methods',
				'operator'         => 'contains',
				'comparison_value' => 'stripe',
				'logic'            => 'and',
			),
		);
		$this->assertTrue( OnboardingService::is_visible( $stripe, array( 'payment_methods' => array( 'stripe' ) ) ) );
		$this->assertFalse( OnboardingService::is_visible( $stripe, array( 'payment_methods' => array( 'paypal' ) ) ) );
	}

	/**
	 * Secret-looking answer keys are refused.
	 */
	public function test_secret_fields() {
		$this->assertTrue( OnboardingService::is_secret_field( 'stripe_secret_key' ) );
		$this->assertTrue( OnboardingService::is_secret_field( 'api_key' ) );
		$this->assertTrue( OnboardingService::is_secret_field( 'card_number' ) );
		$this->assertFalse( OnboardingService::is_secret_field( 'business_name' ) );
		$this->assertFalse( OnboardingService::is_secret_field( 'payment_methods' ) );
	}
}
