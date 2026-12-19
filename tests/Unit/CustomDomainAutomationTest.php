<?php
/**
 * Unit tests for automatic custom-domain worker helpers.
 * Pure checks; no WP.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Dashboard\CustomDomainAutomation;
use PHPUnit\Framework\TestCase;

/**
 * Custom domain automation tests.
 */
class CustomDomainAutomationTest extends TestCase {

	public function test_signature_round_trip_and_window() {
		$secret = 'test-secret';
		$route  = '/saas/v1/custom-domain-worker/result';
		$body   = '{"store_id":1}';
		$sig    = CustomDomainAutomation::sign( $secret, 1000000, 'POST', $route, $body );
		$this->assertTrue( CustomDomainAutomation::verify_signature( $secret, 1000000, 'POST', $route, $body, $sig, 1000100 ) );
		// Wrong body, wrong secret, stale timestamp, empty secret.
		$this->assertFalse( CustomDomainAutomation::verify_signature( $secret, 1000000, 'POST', $route, '{}', $sig, 1000100 ) );
		$this->assertFalse( CustomDomainAutomation::verify_signature( 'other', 1000000, 'POST', $route, $body, $sig, 1000100 ) );
		$this->assertFalse( CustomDomainAutomation::verify_signature( $secret, 1000000, 'POST', $route, $body, $sig, 1001000 ) );
		$this->assertFalse( CustomDomainAutomation::verify_signature( '', 1000000, 'POST', $route, $body, $sig, 1000100 ) );
	}

	public function test_job_eligible() {
		$now = strtotime( '2026-12-19 00:00:00 UTC' );
		$this->assertTrue( CustomDomainAutomation::job_eligible( array( 'domain' => 'a.com', 'status' => 'dns_verified' ), $now ) );
		$this->assertFalse( CustomDomainAutomation::job_eligible( array( 'domain' => 'a.com', 'status' => 'pending_dns' ), $now ) );
		$this->assertFalse( CustomDomainAutomation::job_eligible( array( 'domain' => 'a.com', 'status' => 'active' ), $now ) );
		$this->assertFalse(
			CustomDomainAutomation::job_eligible(
				array( 'domain' => 'a.com', 'status' => 'awaiting_server', 'next_retry_at' => '2026-12-19 01:00:00' ),
				$now
			)
		);
		$this->assertFalse(
			CustomDomainAutomation::job_eligible(
				array( 'domain' => 'a.com', 'status' => 'awaiting_server', 'worker_claim_until' => '2026-12-19 00:10:00' ),
				$now
			)
		);
		$this->assertTrue(
			CustomDomainAutomation::job_eligible(
				array( 'domain' => 'a.com', 'status' => 'awaiting_server', 'worker_claim_until' => '2026-12-18 23:50:00', 'attempts' => 3 ),
				$now
			)
		);
		$this->assertFalse(
			CustomDomainAutomation::job_eligible(
				array( 'domain' => 'a.com', 'status' => 'server_failed', 'attempts' => CustomDomainAutomation::MAX_ATTEMPTS ),
				$now
			)
		);
	}

	public function test_retry_delay_backoff_capped() {
		$this->assertSame( 120, CustomDomainAutomation::retry_delay( 1 ) );
		$this->assertGreaterThan( CustomDomainAutomation::retry_delay( 1 ), CustomDomainAutomation::retry_delay( 3 ) );
		$this->assertSame( 21600, CustomDomainAutomation::retry_delay( 99 ) );
	}

	public function test_swap_host() {
		$this->assertSame(
			'https://yourstore.com/shop/',
			CustomDomainAutomation::swap_host( 'https://store.shopeyai.com/shop/', 'store.shopeyai.com', 'yourstore.com' )
		);
		$this->assertSame(
			'https://other.com/',
			CustomDomainAutomation::swap_host( 'https://other.com/', 'store.shopeyai.com', 'yourstore.com' )
		);
		$this->assertSame(
			'https://store.shopeyai.com.evil.com/',
			CustomDomainAutomation::swap_host( 'https://store.shopeyai.com.evil.com/', 'store.shopeyai.com', 'yourstore.com' )
		);
	}
}
