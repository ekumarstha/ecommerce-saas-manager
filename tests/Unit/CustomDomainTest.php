<?php
/**
 * Unit tests for custom-domain helpers. Pure checks; no WP.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Dashboard\CustomDomainService;
use PHPUnit\Framework\TestCase;

/**
 * Custom domain tests.
 */
class CustomDomainTest extends TestCase {

	public function test_normalize_domain() {
		$this->assertSame( 'yourstore.com', CustomDomainService::normalize_domain( 'https://www.YourStore.com/path?x=1' ) );
		$this->assertSame( 'shop.example.co.uk', CustomDomainService::normalize_domain( 'shop.example.co.uk.' ) );
		$this->assertSame( '', CustomDomainService::normalize_domain( 'not a domain' ) );
		$this->assertSame( '', CustomDomainService::normalize_domain( '179.236.86.215' ) );
		$this->assertSame( '', CustomDomainService::normalize_domain( 'arriba.shopeyai.com' ) );
		$this->assertSame( '', CustomDomainService::normalize_domain( 'localhost' ) );
		$this->assertSame( '', CustomDomainService::normalize_domain( '-bad.com' ) );
	}

	public function test_registrar_from_rdap() {
		$body = array(
			'entities' => array(
				array(
					'roles'      => array( 'registrar' ),
					'vcardArray' => array(
						'vcard',
						array( array( 'fn', array(), 'text', 'GoDaddy.com, LLC' ) ),
					),
				),
			),
			'nameservers' => array( array( 'ldhName' => 'NS1.EXAMPLE.NET.' ) ),
		);
		$this->assertSame( 'GoDaddy.com, LLC', CustomDomainService::registrar_from_rdap( $body ) );
		$this->assertSame( array( 'ns1.example.net' ), CustomDomainService::nameservers_from_rdap( $body ) );
	}

	public function test_evaluate_dns() {
		$ip   = CustomDomainService::SERVER_IP;
		$both = CustomDomainService::evaluate_dns(
			array( array( 'type' => 'A', 'ip' => $ip ) ),
			array( array( 'type' => 'CNAME', 'target' => 'arriba.shopeyai.com.' ) ),
			$ip,
			'arriba.shopeyai.com'
		);
		$this->assertTrue( $both['verified'] );

		$none = CustomDomainService::evaluate_dns( array(), array( array( 'type' => 'A', 'ip' => '1.2.3.4' ) ), $ip, 'arriba.shopeyai.com' );
		$this->assertFalse( $none['verified'] );
		$this->assertFalse( $none['apex_ok'] );
		$this->assertFalse( $none['www_ok'] );
	}

	public function test_pending_state_does_not_claim_primary() {
		$store = (object) array(
			'custom_domain' => null,
			'metadata_json' => json_encode(
				array(
					'custom_domain_state' => array(
						'domain' => 'yourstore.com',
						'status' => 'pending_dns',
					),
				)
			),
		);
		$state = CustomDomainService::state_from_store( $store );
		$this->assertSame( 'pending_dns', $state['status'] );
		$this->assertSame( 'Pending DNS', CustomDomainService::status_label( $state['status'] ) );
	}
}
