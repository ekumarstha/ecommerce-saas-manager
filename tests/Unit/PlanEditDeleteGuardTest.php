<?php
/**
 * Plan Edit opens the plan's own settings page; a plan already in
 * use cannot be deleted (v1.20.104).
 *
 * @package EcommerceSaasManager\Tests
 */

use PHPUnit\Framework\TestCase;

/**
 * Static contract tests for plan edit/delete behaviour.
 */
class PlanEditDeleteGuardTest extends TestCase {

	private function src( $relative ) {
		return file_get_contents( dirname( __DIR__, 2 ) . '/' . $relative );
	}

	public function test_edit_opens_own_plan_settings_page_not_popup() {
		$list = $this->src( 'templates/admin/plans-list.php' );
		// Both the plan name and Edit button bypass the admin.js
		// popup and go to the plan's own settings page.
		$this->assertSame( 2, substr_count( $list, 'data-esm-no-popup' ) );
		$this->assertStringContainsString( "'action' => 'edit', 'plan_id' => (int) \$plan->id", $list );

		$form = $this->src( 'templates/admin/plan-form.php' );
		$this->assertStringContainsString( '%s Plan Settings', $form );
		$this->assertStringContainsString( 'Save Plan Settings', $form );
		$this->assertStringContainsString( 'Settings for this plan only', $form );

		// Saving lands back on that plan's settings page.
		$page = $this->src( 'modules/Plans/PlansAdminPage.php' );
		$this->assertStringContainsString( "array( 'action' => 'edit', 'plan_id' => \$saved_id )", $page );
	}

	public function test_delete_blocked_when_plan_in_use() {
		$repo = $this->src( 'modules/Plans/PlanRepository.php' );
		$this->assertStringContainsString( 'function get_plan_usage', $repo );
		$this->assertStringContainsString( 'function count_stores_for_plan', $repo );
		$this->assertStringContainsString( "'in_use'", $repo );

		// Server-side guard covers direct/forged delete POSTs.
		$service = $this->src( 'modules/Plans/PlanService.php' );
		$this->assertStringContainsString( "get_plan_usage( \$plan_id )", $service );
		$this->assertStringContainsString( 'esm_plan_in_use', $service );
		$this->assertStringContainsString( 'already in use', $service );

		// UI: disabled Delete + reason in list and settings page.
		$list = $this->src( 'templates/admin/plans-list.php' );
		$this->assertStringContainsString( 'In use — cannot delete', $list );
		$this->assertStringContainsString( 'disabled aria-disabled="true"', $list );

		$form = $this->src( 'templates/admin/plan-form.php' );
		$this->assertStringContainsString( 'so it cannot be deleted', $form );
		$this->assertStringContainsString( 'Delete this plan', $form );
	}
}
