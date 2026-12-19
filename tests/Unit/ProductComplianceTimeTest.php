<?php
use EcommerceSaasManager\Modules\Security\ProductCompliance;
use PHPUnit\Framework\TestCase;
class ProductComplianceTimeTest extends TestCase {
	public function test_historical_rejected_row_corrected_once() {
		$tz = new DateTimeZone( 'America/Los_Angeles' );
		// Appeal stored UTC 08:31, rejected legacy site-time 00:32.
		$this->assertSame( '2026-12-19 08:32:00', ProductCompliance::legacy_time_correction( '2026-12-19 00:32:00', '2026-12-19 08:31:00', $tz ) );
		// Already converted: no double conversion.
		$this->assertNull( ProductCompliance::legacy_time_correction( '2026-12-19 08:32:00', '2026-12-19 08:31:00', $tz ) );
		$this->assertNull( ProductCompliance::legacy_time_correction( '2026-12-19 00:32:00', '', $tz ) );
	}
}
