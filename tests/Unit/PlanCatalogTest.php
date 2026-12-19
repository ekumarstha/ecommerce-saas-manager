<?php
/**
 * Unit tests for the plan catalog seed data (spec sections 11-12).
 * Pure data checks; no WordPress required.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Plans\PlanCatalog;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Plan catalog tests.
 */
class PlanCatalogTest extends TestCase {

	/**
	 * Default plans match spec section 12 prices and trials.
	 */
	public function test_default_plan_prices_and_trials() {
		$plans = array();
		foreach ( PlanCatalog::default_plans() as $plan ) {
			$plans[ $plan['slug'] ] = $plan;
		}

		$this->assertSame( array( 'starter', 'professional', 'business', 'enterprise' ), array_keys( $plans ) );

		$this->assertSame( 14.99, $plans['starter']['prices']['monthly']['price'] );
		$this->assertSame( 149.99, $plans['starter']['prices']['yearly']['price'] );
		$this->assertSame( 29.99, $plans['professional']['prices']['monthly']['price'] );
		$this->assertSame( 299.99, $plans['professional']['prices']['yearly']['price'] );
		$this->assertSame( 79.99, $plans['business']['prices']['monthly']['price'] );
		$this->assertSame( 799.99, $plans['business']['prices']['yearly']['price'] );
		// Enterprise is custom pricing: no self-serve price rows.
		$this->assertSame( array(), $plans['enterprise']['prices'] );

		// 1 month free trial, no payment/card, no automatic charge,
		// and no permanent free plan on any plan.
		foreach ( array( 'starter', 'professional', 'business' ) as $slug ) {
			foreach ( array( 'monthly', 'yearly' ) as $cycle ) {
				$price = $plans[ $slug ]['prices'][ $cycle ];
				$this->assertSame( 1, $price['trial_enabled'] );
				$this->assertSame( 30, $price['trial_days'] );
				$this->assertSame( 0, $price['trial_card_required'] );
				$this->assertSame( 0, $price['auto_renew'] );
			}
			$this->assertArrayNotHasKey( 'free', $plans[ $slug ]['prices'] );
		}
	}

	/**
	 * Default plan limits match spec section 12.
	 */
	public function test_default_plan_limits() {
		$plans = array();
		foreach ( PlanCatalog::default_plans() as $plan ) {
			$plans[ $plan['slug'] ] = $plan;
		}

		$this->assertSame( 1, $plans['starter']['limits']['websites'] );
		$this->assertSame( 500, $plans['starter']['limits']['products'] );
		$this->assertSame( 1024, $plans['starter']['limits']['storage_mb'] );
		$this->assertSame( 0, $plans['starter']['limits']['employees'] );
		$this->assertSame( 1, $plans['starter']['limits']['custom_domains'] );
		$this->assertNull( $plans['starter']['limits']['customers'] );
		$this->assertNull( $plans['starter']['limits']['monthly_orders'] );

		$this->assertSame( 1, $plans['professional']['limits']['websites'] );
		$this->assertSame( 5000, $plans['professional']['limits']['products'] );
		$this->assertSame( 5120, $plans['professional']['limits']['storage_mb'] );
		$this->assertSame( 5, $plans['professional']['limits']['employees'] );

		$this->assertSame( 1, $plans['business']['limits']['websites'] );
		$this->assertSame( 25000, $plans['business']['limits']['products'] );
		$this->assertSame( 20480, $plans['business']['limits']['storage_mb'] );
		$this->assertSame( 15, $plans['business']['limits']['employees'] );

		$this->assertNull( $plans['enterprise']['limits']['websites'] );
		$this->assertNull( $plans['enterprise']['limits']['products'] );
		$this->assertSame( 102400, $plans['enterprise']['limits']['storage_mb'] );
		$this->assertNull( $plans['enterprise']['limits']['employees'] );
	}

	/**
	 * Feature keys are unique and default-plan features are catalog keys.
	 */
	public function test_feature_catalog_integrity() {
		$keys = PlanCatalog::feature_keys();
		$this->assertSame( $keys, array_values( array_unique( $keys ) ) );

		foreach ( PlanCatalog::default_plans() as $plan ) {
			foreach ( $plan['features'] as $feature_key ) {
				$this->assertContains( $feature_key, $keys );
			}
		}

		$starter = PlanCatalog::default_plans()[0];
		$this->assertContains( 'custom_domain', $starter['features'] );
		$this->assertContains( 'basic_seo_tools', $starter['features'] );
		$this->assertNotContains( 'premium_plugins', $starter['features'] );
		$this->assertNotContains( 'ai_website_builder', $starter['features'] );
		$this->assertNotContains( 'custom_api_access', $starter['features'] );

		$plans = array();
		foreach ( PlanCatalog::default_plans() as $plan ) {
			$plans[ $plan['slug'] ] = $plan;
		}
		$this->assertContains( 'ai_website_builder', $plans['professional']['features'] );
		$this->assertContains( 'abandoned_cart', $plans['professional']['features'] );
		$this->assertContains( 'custom_api_access', $plans['business']['features'] );
		$this->assertContains( 'multi_currency', $plans['business']['features'] );
		$this->assertContains( 'dedicated_account_manager', $plans['enterprise']['features'] );

		$enterprise = PlanCatalog::default_plans()[3];
		$this->assertSame( $keys, $enterprise['features'] );
	}

	/** Auto premium template eligibility matches client/server. */
	public function test_auto_premium_template_eligibility() {
		$slug = WebsiteProvisioningService::default_template_for( 'fashion', 'clothing' );
		$this->assertSame( 'fashion-modern', $slug );
		$templates = array();
		foreach ( WebsiteTypeCatalog::templates() as $t ) { $templates[ $t['slug'] ] = $t; }
		$this->assertSame( 1, $templates[ $slug ]['is_premium'] );
		$plans = array();
		foreach ( PlanCatalog::default_plans() as $plan ) { $plans[ $plan['slug'] ] = $plan; }
		$this->assertFalse( PlanCatalog::template_eligible( $plans['starter']['features'], array(), $slug, true ) );
		foreach ( array( 'business', 'professional', 'enterprise' ) as $eligible ) {
			$this->assertTrue( PlanCatalog::template_eligible( $plans[ $eligible ]['features'], array(), $slug, true ) );
		}
		$this->assertFalse( PlanCatalog::template_eligible( $plans['business']['features'], array( 'general-modern' ), $slug, true ) );
		$this->assertTrue( PlanCatalog::template_eligible( $plans['starter']['features'], array(), 'general-modern', false ) );
	}

	public function test_subscribe_area_shows_trial_policy(): void {
		$dash = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Dashboard/OwnerDashboardShortcode.php' );
		$this->assertStringContainsString( '1 month free trial for new customers', $dash );
		$this->assertStringContainsString( 'no permanent free plan', $dash );
		$this->assertStringContainsString( 'Each product or variant SKU counts as one Product SKU', $dash );
	}

	/** Every plan clearly includes free SSL, free hosting, custom domain. */
	public function test_plan_descriptions_include_free_ssl_free_hosting_custom_domain() {
		foreach ( PlanCatalog::default_plans() as $plan ) {
			$this->assertStringContainsString( 'Free SSL included', $plan['description'] );
			$this->assertStringContainsString( 'Free Website Hosting included', $plan['description'] );
			$this->assertStringContainsString( 'Custom Domain', $plan['description'] );
			$this->assertStringContainsString( 'Free SSL included, Free Website Hosting included, Custom Domain', $plan['short_description'] );
			$this->assertContains( 'custom_domain', $plan['features'] );
			$this->assertContains( 'website_hosting_ssl', $plan['features'] );
		}
		$this->assertSame( '2026-12-19-plans-v4', PlanCatalog::CATALOG_VERSION );
	}
}
