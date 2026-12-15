<?php
/**
 * Unit tests for template demo site definitions (pure logic):
 * subdomain/business-name derivation, copyright line, type mapping,
 * registry completeness and footer copyright substitution.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Provisioning\DemoSitesAdminPage;
use EcommerceSaasManager\Modules\Provisioning\TemplatePackage;
use PHPUnit\Framework\TestCase;

/**
 * Demo sites pure-logic tests.
 */
class DemoSitesTest extends TestCase {

	public function test_subdomain_and_business_name() {
		$this->assertSame( 'fashionmodern', DemoSitesAdminPage::subdomain_for( 'fashion-modern' ) );
		$this->assertSame( 'sportsmodern', DemoSitesAdminPage::subdomain_for( 'sports-modern' ) );
		$this->assertSame( 'indianrestaurant', DemoSitesAdminPage::subdomain_for( 'indian-restaurant' ) );
		$this->assertSame( 'Fashion Modern', DemoSitesAdminPage::business_name_for( 'fashion-modern' ) );
		$this->assertSame( 'Indian Restaurant', DemoSitesAdminPage::business_name_for( 'indian-restaurant' ) );
		$this->assertSame( 'Sports Modern', DemoSitesAdminPage::business_name_for( 'sports-modern' ) );
	}

	public function test_copyright_line() {
		$this->assertSame(
			'© 2026 Fashion Modern. All rights reserved. Powered by Shopeyai.com - Your eCommerce Website Builder with AI',
			DemoSitesAdminPage::copyright_line( 'Fashion Modern', 2026 )
		);
	}

	public function test_type_slug_mapping() {
		$this->assertSame( 'general-ecommerce', DemoSitesAdminPage::type_slug_for( 'general' ) );
		$this->assertSame( 'digital-products', DemoSitesAdminPage::type_slug_for( 'digital' ) );
		$this->assertSame( 'sports-fitness', DemoSitesAdminPage::type_slug_for( 'sports' ) );
		$this->assertSame( 'fashion', DemoSitesAdminPage::type_slug_for( 'fashion' ) );
	}

	public function test_definitions_cover_all_templates() {
		if ( ! defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR' ) ) {
			$this->markTestSkipped( 'Plugin dir constant not defined in this harness.' );
		}
		$definitions = DemoSitesAdminPage::definitions();
		$this->assertCount( 16, $definitions );
		$subdomains = array_column( $definitions, 'subdomain' );
		$this->assertSame( $subdomains, array_unique( $subdomains ) );
		foreach ( $definitions as $definition ) {
			$this->assertStringNotContainsString( '-', $definition['subdomain'] );
			$this->assertNotSame( '', $definition['business_name'] );
			$answers = DemoSitesAdminPage::answers_for( $definition );
			$this->assertSame( $definition['business_name'], $answers['business_name'] );
			$this->assertSame( $definition['template_slug'], $answers['template_slug'] );
			$this->assertSame( array( 'free_shipping' ), $answers['shipping_methods'] );
		}
	}

	public function test_footer_copyright_substitution() {
		$content = '<p>© Your Business Name. All rights reserved.</p>';
		$out     = TemplatePackage::substitute(
			$content,
			array(
				'business_name'  => 'Fashion Modern',
				'copyright_year' => '2026',
			)
		);
		$this->assertSame( '<p>© 2026 Fashion Modern. All rights reserved.</p>', $out );
	}
}
