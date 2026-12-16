<?php
/**
 * Many websites: each plan is one website, trial max 3, paid unlimited.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\OwnerAuth\OwnerAuthService;
use PHPUnit\Framework\TestCase;

class ManyWebsitesTrialCapTest extends TestCase {

	public function test_trial_cap_is_three() {
		$this->assertSame( 3, OwnerAuthService::MAX_TRIAL_WEBSITES );
	}

	public function test_quota_counts_per_subscription_not_owner() {
		$provisioning = file_get_contents( dirname( __DIR__, 2 ) . '/modules/Provisioning/WebsiteProvisioningService.php' );
		$this->assertStringContainsString( 'count_stores_for_subscription', $provisioning );
		$this->assertStringNotContainsString( 'count_stores( $owner_id, self::$quota_statuses )', $provisioning );
	}

	public function test_no_bigger_plan_block() {
		$js = file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/get-started.js' );
		$this->assertStringContainsString( 'trial_available', $js );
		$auth = file_get_contents( dirname( __DIR__, 2 ) . '/modules/OwnerAuth/OwnerAuthService.php' );
		$this->assertStringNotContainsString( 'Choose a plan with more websites', $auth );
	}
}
