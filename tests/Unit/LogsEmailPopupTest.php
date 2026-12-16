<?php
/**
 * Email log popup: legacy event detection + event sanitizing.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\Logs\LogsAdminPage;
use PHPUnit\Framework\TestCase;

class LogsEmailPopupTest extends TestCase {

	public function test_event_type_keeps_dots() {
		$this->assertSame( 'email.sent', Logger::sanitize_event_type( 'email.sent' ) );
		$this->assertSame( 'subscription.activated', Logger::sanitize_event_type( 'Subscription.Activated' ) );
		$this->assertSame( 'event', Logger::sanitize_event_type( '!!!' ) );
	}

	public function test_legacy_email_rows_are_detected() {
		$legacy = (object) array( 'event_type' => 'emailsent' );
		$this->assertTrue( LogsAdminPage::is_email_row( $legacy, array() ) );
		$this->assertFalse( LogsAdminPage::is_failed_email( $legacy, array() ) );

		$failed = (object) array( 'event_type' => 'emailfailed' );
		$this->assertTrue( LogsAdminPage::is_email_row( $failed, array() ) );
		$this->assertTrue( LogsAdminPage::is_failed_email( $failed, array() ) );

		$other = (object) array( 'event_type' => 'subscriptionactivated' );
		$this->assertFalse( LogsAdminPage::is_email_row( $other, array( 'owner_id' => 22 ) ) );
		$this->assertTrue(
			LogsAdminPage::is_email_row(
				$other,
				array( 'to' => 'owner@example.com', 'subject' => 'Payment received' )
			)
		);
	}

	public function test_email_category_covers_legacy_events() {
		$patterns = LogsAdminPage::categories()['email'][1];
		$this->assertContains( 'email.%', $patterns );
		$this->assertContains( 'emailsent', $patterns );
		$this->assertContains( 'emailfailed', $patterns );
	}
}
