<?php
/**
 * Unit tests for the website provisioning engine pure logic
 * (builder spec sections 42, 44, 45, 58). No WordPress required:
 * subdomain validation, progress calculation, publishing checklist,
 * category template auto-apply and template substitution.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Provisioning\TemplatePackage;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use PHPUnit\Framework\TestCase;

/**
 * Provisioning pure-logic tests.
 */
class ProvisioningTest extends TestCase {

	/**
	 * Valid subdomain labels pass and normalize to lowercase.
	 */
	public function test_valid_subdomains() {
		foreach ( array( 'mystore', 'my-store', 'store123', 'a1b', 'My-Store' ) as $label ) {
			$check = WebsiteProvisioningService::validate_subdomain( $label );
			$this->assertTrue( $check['valid'], $label );
			$this->assertSame( strtolower( $label ), $check['subdomain'] );
			$this->assertSame( '', $check['error'] );
		}
	}

	/**
	 * A full host/URL is reduced to its first label.
	 */
	public function test_subdomain_from_url() {
		$check = WebsiteProvisioningService::validate_subdomain( 'https://myshop.myecommercey.com/path' );
		$this->assertTrue( $check['valid'] );
		$this->assertSame( 'myshop', $check['subdomain'] );

		$check = WebsiteProvisioningService::validate_subdomain( 'myshop.myecommercey.com' );
		$this->assertTrue( $check['valid'] );
		$this->assertSame( 'myshop', $check['subdomain'] );
	}

	/**
	 * Empty, too short and too long labels are rejected.
	 */
	public function test_subdomain_length_rules() {
		$this->assertSame( 'empty', WebsiteProvisioningService::validate_subdomain( '' )['error'] );
		$this->assertSame( 'empty', WebsiteProvisioningService::validate_subdomain( '   ' )['error'] );
		$this->assertSame( 'too_short', WebsiteProvisioningService::validate_subdomain( 'ab' )['error'] );
		$this->assertSame( 'too_long', WebsiteProvisioningService::validate_subdomain( str_repeat( 'a', 64 ) )['error'] );
		$this->assertTrue( WebsiteProvisioningService::validate_subdomain( str_repeat( 'a', 63 ) )['valid'] );
	}

	/**
	 * Invalid characters are rejected; edge hyphens are trimmed.
	 */
	public function test_subdomain_characters() {
		foreach ( array( 'my_store', 'my store', 'my.store!', 'myshop$', 'café' ) as $label ) {
			$check = WebsiteProvisioningService::validate_subdomain( $label );
			$this->assertFalse( $check['valid'], $label );
		}
		$check = WebsiteProvisioningService::validate_subdomain( '-myshop-' );
		$this->assertTrue( $check['valid'] );
		$this->assertSame( 'myshop', $check['subdomain'] );
	}

	/**
	 * Reserved platform names can never be store addresses.
	 */
	public function test_reserved_subdomains() {
		foreach ( array( 'www', 'admin', 'wp-admin', 'api', 'mail', 'login', 'dashboard', 'support', 'myecommercey' ) as $label ) {
			$check = WebsiteProvisioningService::validate_subdomain( $label );
			$this->assertFalse( $check['valid'], $label );
			$this->assertSame( 'reserved', $check['error'], $label );
		}
		$this->assertContains( 'www', WebsiteProvisioningService::reserved_subdomains() );
	}

	/**
	 * Progress percent boundaries and clamping.
	 */
	public function test_progress_percent() {
		$this->assertSame( 0, WebsiteProvisioningService::progress_percent( 0, 28 ) );
		$this->assertSame( 50, WebsiteProvisioningService::progress_percent( 14, 28 ) );
		$this->assertSame( 100, WebsiteProvisioningService::progress_percent( 28, 28 ) );
		$this->assertSame( 100, WebsiteProvisioningService::progress_percent( 99, 28 ) );
		$this->assertSame( 0, WebsiteProvisioningService::progress_percent( -5, 28 ) );
		$this->assertSame( 0, WebsiteProvisioningService::progress_percent( 5, 0 ) );
		$this->assertSame( 4, WebsiteProvisioningService::progress_percent( 1, 28 ) );
	}

	/**
	 * A running job whose worker died (stale heartbeat) is
	 * detected so polling/dashboard can resume it instead of
	 * showing "Building… 0%" forever; a live worker is not stale.
	 */
	public function test_job_lock_is_stale() {
		$now = 1766700000;
		$live = (object) array(
			'status'       => 'running',
			'lock_token'   => 'abc',
			'heartbeat_at' => gmdate( 'Y-m-d H:i:s', $now - 30 ),
			'locked_at'    => gmdate( 'Y-m-d H:i:s', $now - 600 ),
		);
		$this->assertFalse( WebsiteProvisioningService::job_lock_is_stale( $live, $now ) );
		$dead = (object) array(
			'status'       => 'running',
			'lock_token'   => 'abc',
			'heartbeat_at' => gmdate( 'Y-m-d H:i:s', $now - 3600 ),
			'locked_at'    => gmdate( 'Y-m-d H:i:s', $now - 3600 ),
		);
		$this->assertTrue( WebsiteProvisioningService::job_lock_is_stale( $dead, $now ) );
		$queued = (object) array(
			'status'     => 'queued',
			'lock_token' => null,
		);
		$this->assertFalse( WebsiteProvisioningService::job_lock_is_stale( $queued, $now ) );
	}

	/**
	 * The step list is ordered, unique and complete.
	 */
	public function test_steps_list() {
		$steps = WebsiteProvisioningService::steps();
		$this->assertCount( 28, $steps );
		$keys = array_keys( $steps );
		$this->assertSame( 'validate_request', $keys[0] );
		$this->assertSame( 'send_notifications', $keys[ count( $keys ) - 1 ] );
		foreach ( array( 'create_site', 'initialize_woocommerce', 'import_sample_products', 'generate_homepage', 'health_checks', 'mark_preview_ready' ) as $key ) {
			$this->assertArrayHasKey( $key, $steps );
		}
	}

	/**
	 * All checklist facts true means ready.
	 */
	public function test_checklist_ready() {
		$facts = array_fill_keys(
			array(
				'business_name', 'contact_information', 'domain_valid', 'ssl_configured',
				'homepage', 'shop_page', 'cart_page', 'checkout_page', 'account_page',
				'real_product', 'prices_confirmed', 'stock_confirmed', 'sample_reviewed',
				'shipping_configured', 'tax_confirmed', 'payment_method', 'legal_reviewed',
				'subscription_active', 'required_plugins', 'required_blocks', 'health_check',
			),
			true
		);
		$result = WebsiteProvisioningService::checklist_evaluate( $facts );
		$this->assertTrue( $result['ready'] );
		$this->assertFalse( $result['catalog_only'] );
		foreach ( $result['items'] as $item ) {
			$this->assertTrue( $item['passed'] );
			$this->assertFalse( $item['waived'] );
		}
	}

	/**
	 * Missing facts block publishing and are reported per item.
	 */
	public function test_checklist_not_ready() {
		$result = WebsiteProvisioningService::checklist_evaluate( array( 'business_name' => true ) );
		$this->assertFalse( $result['ready'] );
		$this->assertTrue( $result['items']['business_name']['passed'] );
		$this->assertFalse( $result['items']['payment_method']['passed'] );
		$this->assertFalse( $result['items']['payment_method']['waived'] );
	}

	/**
	 * Catalog-only mode waives product/price/stock/payment items only.
	 */
	public function test_checklist_catalog_only_waivers() {
		$facts = array_fill_keys(
			array(
				'business_name', 'contact_information', 'domain_valid', 'ssl_configured',
				'homepage', 'shop_page', 'cart_page', 'checkout_page', 'account_page',
				'sample_reviewed', 'shipping_configured', 'tax_confirmed', 'legal_reviewed',
				'subscription_active', 'required_plugins', 'required_blocks', 'health_check',
			),
			true
		);
		$facts['catalog_only'] = true;
		$result = WebsiteProvisioningService::checklist_evaluate( $facts );
		$this->assertTrue( $result['ready'] );
		$this->assertTrue( $result['catalog_only'] );
		foreach ( array( 'real_product', 'prices_confirmed', 'stock_confirmed', 'payment_method' ) as $key ) {
			$this->assertTrue( $result['items'][ $key ]['waived'], $key );
		}
		// Non-waived items still block in catalog-only mode.
		$facts['tax_confirmed'] = false;
		$this->assertFalse( WebsiteProvisioningService::checklist_evaluate( $facts )['ready'] );
	}

	/**
	 * Type templates auto-apply; removed/unknown types fall back
	 * to the general template.
	 */
	public function test_default_template_for() {
		$this->assertSame( 'general-modern', WebsiteProvisioningService::default_template_for( 'restaurant', 'pizza-restaurant' ) );
		$this->assertSame( 'general-modern', WebsiteProvisioningService::default_template_for( 'bakery' ) );
		$this->assertSame( 'general-modern', WebsiteProvisioningService::default_template_for( 'custom-business' ) );
		$this->assertSame( 'general-modern', WebsiteProvisioningService::default_template_for( 'service-business' ) );
		$this->assertSame( 'general-modern', WebsiteProvisioningService::default_template_for( 'wholesale' ) );
		$this->assertSame( 'fashion-modern', WebsiteProvisioningService::default_template_for( 'fashion' ) );
		$this->assertSame( 'electronics-modern', WebsiteProvisioningService::default_template_for( 'electronics' ) );
		$this->assertSame( 'jewelry-modern', WebsiteProvisioningService::default_template_for( 'jewelry' ) );
		$this->assertSame( 'pet-modern', WebsiteProvisioningService::default_template_for( 'pet-supplies' ) );
		$this->assertSame( 'auto-modern', WebsiteProvisioningService::default_template_for( 'auto-parts' ) );
		$this->assertSame( 'grocery-modern', WebsiteProvisioningService::default_template_for( 'grocery' ) );
		$this->assertSame( 'digital-modern', WebsiteProvisioningService::default_template_for( 'digital-products' ) );
		$this->assertSame( 'general-modern', WebsiteProvisioningService::default_template_for( 'general-ecommerce' ) );
		$this->assertSame( 'general-modern', WebsiteProvisioningService::default_template_for( 'unknown-type' ) );
		$this->assertSame( 'general-modern', WebsiteProvisioningService::default_template_for( '' ) );
	}

	/**
	 * Template substitution replaces sample strings and tokens, and
	 * neutralizes quotes/angle brackets for block markup.
	 */
	public function test_template_substitute() {
		$content = '<!-- wp:saas/hero-banner {"heading":"Welcome to Our Store"} /-->'
			. '<p>© Your Business Name. Your store description goes here. Update it in Store Settings. {{business_phone}}</p>';
		$result  = TemplatePackage::substitute(
			$content,
			array(
				'business_name'        => 'Himalayan "Flavor" <House>',
				'business_description' => 'Fresh food daily.',
				'business_phone'       => '(626) 679-1860',
			)
		);
		$this->assertStringContainsString( 'Welcome to Himalayan &quot;Flavor&quot; &lt;House&gt;', $result );
		$this->assertStringContainsString( 'Fresh food daily.', $result );
		$this->assertStringContainsString( '(626) 679-1860', $result );
		$this->assertStringNotContainsString( 'Your Business Name', $result );
		$this->assertStringNotContainsString( '{{business_phone}}', $result );
	}
}
