<?php
use EcommerceSaasManager\Modules\Security\ProductCompliance;
use PHPUnit\Framework\TestCase;
class ProductComplianceTimeTest extends TestCase {
	public function test_historical_rejected_row_corrected_once() {
		$tz = new DateTimeZone( 'America/Los_Angeles' );
		// Live display Dec 18 4:32pm PST beside Dec 19 12:31am:
		// rejected stored legacy 00:32, appeal/prev stored UTC 08:31.
		$this->assertSame( '2026-12-19 08:32:00', ProductCompliance::legacy_time_correction( '2026-12-19 00:32:00', '2026-12-19 08:31:00', $tz ) );
		// Already converted: no double conversion.
		$this->assertNull( ProductCompliance::legacy_time_correction( '2026-12-19 08:32:00', '2026-12-19 08:31:00', $tz ) );
		$this->assertNull( ProductCompliance::legacy_time_correction( '2026-12-19 00:32:00', '', $tz ) );
	}
	public function test_live_row_with_legacy_appeal_at_uses_prev_audit_reference() {
		$tz = new DateTimeZone( 'America/Los_Angeles' );
		$this->assertNull( ProductCompliance::legacy_time_correction( '2026-12-19 00:32:00', '2026-12-19 00:31:00', $tz ) );
		$this->assertSame(
			'2026-12-19 08:32:00',
			ProductCompliance::legacy_time_correction_any( '2026-12-19 00:32:00', array( '2026-12-19 00:31:00', '2026-12-19 08:31:00', '2026-12-19 08:30:00' ), $tz )
		);
	}
	public function test_migration_v3_uses_real_audit_actions_and_fresh_marker() {
		$src = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Security/ProductCompliance.php' );
		$this->assertStringContainsString( "a.action IN ('rejected','approved','policy_saved')", $src );
		$this->assertStringNotContainsString( 'appeal_rejected', $src );
		$this->assertStringContainsString( "get_site_option( 'esm_security_times_utc_v3' )", $src );
		$this->assertStringNotContainsString( "get_site_option( 'esm_security_times_utc_v2' )", $src );
		$render = substr( $src, strpos( $src, 'function render_settings_tab' ) );
		$this->assertLessThan( strpos( $render, '$this->query_flags' ), strpos( $render, 'self::maybe_migrate_legacy_times()' ) );
		$this->assertLessThan( strpos( $render, '$this->render_audit_log()' ), strpos( $render, 'self::maybe_migrate_legacy_times()' ) );
	}
}
