<?php
/**
 * Plan settings sections each get their own tab (v1.20.105):
 * General, Pricing, Resource Limits, Features, Themes &
 * Plugins, and Delete on an existing plan.
 *
 * @package EcommerceSaasManager\Tests
 */

use PHPUnit\Framework\TestCase;

/**
 * Static contract tests for plan settings tabs.
 */
class PlanSettingsTabsTest extends TestCase {

	private function src( $relative ) {
		return file_get_contents( dirname( __DIR__, 2 ) . '/' . $relative );
	}

	public function test_each_plan_section_has_its_own_tab_and_panel() {
		$form = $this->src( 'templates/admin/plan-form.php' );

		$this->assertStringContainsString( 'role="tablist"', $form );
		$this->assertStringContainsString( 'data-esm-plan-tab=', $form );
		foreach ( array( 'general', 'pricing', 'limits', 'features', 'themes', 'delete' ) as $key ) {
			$this->assertStringContainsString( "'" . $key . "'", $form );
			$this->assertStringContainsString( 'id="esm-plan-panel-' . $key . '"', $form );
			$this->assertStringContainsString( 'data-esm-plan-panel="' . $key . '"', $form );
			$this->assertStringContainsString( 'aria-labelledby="esm-plan-tab-' . $key . '"', $form );
		}

		// Delete tab only exists for an existing plan.
		$this->assertStringContainsString( "\$esm_plan_tabs['delete']", $form );

		// Editable panels stay inside the one save form and the
		// Save button stays outside the panels, so switching
		// tabs never loses values and Save works from any tab.
		$save_form = strpos( $form, "name=\"esm_plan_action\" value=\"save\"" );
		$themes    = strpos( $form, 'id="esm-plan-panel-themes"' );
		$submit    = strpos( $form, 'submit_button(' );
		$delete    = strpos( $form, 'id="esm-plan-panel-delete"' );
		$this->assertNotFalse( $save_form );
		$this->assertGreaterThan( $save_form, $themes );
		$this->assertGreaterThan( $themes, $submit );
		$this->assertGreaterThan( $submit, $delete );
	}

	public function test_tab_switching_js_and_css() {
		$js = $this->src( 'assets/js/admin.js' );
		$this->assertStringContainsString( '[data-esm-plan-tab]', $js );
		$this->assertStringContainsString( '[data-esm-plan-panel]', $js );
		$this->assertStringContainsString( "'ArrowRight'", $js );
		// Required field in a hidden tab opens that tab on Save.
		$this->assertStringContainsString( "'invalid'", $js );

		$css = $this->src( 'assets/css/admin.css' );
		$this->assertStringContainsString( '.esm-plan-panel[hidden]', $css );
		$this->assertStringContainsString( '.esm-plan-tab:focus-visible', $css );
	}
}
