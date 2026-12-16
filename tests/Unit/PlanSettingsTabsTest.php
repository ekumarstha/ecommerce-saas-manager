<?php
/**
 * Plan settings sections each get their own tab (v1.20.105):
 * General, Pricing, Resource Limits, Features, Themes,
 * Plugins (separate tabs, v1.20.178), and Delete.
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
		foreach ( array( 'general', 'pricing', 'limits', 'features', 'themes', 'plugins', 'delete' ) as $key ) {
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
		$plugins   = strpos( $form, 'id="esm-plan-panel-plugins"' );
		$submit    = strpos( $form, 'submit_button(' );
		$delete    = strpos( $form, 'id="esm-plan-panel-delete"' );
		$this->assertNotFalse( $save_form );
		$this->assertGreaterThan( $save_form, $themes );
		$this->assertGreaterThan( $themes, $plugins );
		$this->assertGreaterThan( $plugins, $submit );
		$this->assertGreaterThan( $submit, $delete );
	}

	public function test_pricing_billing_cycles_have_subtabs() {
		$form = $this->src( 'templates/admin/plan-form.php' );

		// One subtab per billing cycle, inside the Pricing panel,
		// with an On/Off badge; each cycle fieldset is its panel.
		$this->assertStringContainsString( 'class="esm-price-subtabs" role="tablist"', $form );
		$this->assertStringContainsString( 'data-esm-price-subtab=', $form );
		$this->assertStringContainsString( 'id="esm-price-subtab-', $form );
		$this->assertStringContainsString( 'aria-controls="esm-price-panel-', $form );
		$this->assertStringContainsString( 'esm-price-subtab-state', $form );
		$this->assertStringContainsString( 'id="esm-price-panel-', $form );
		$this->assertStringContainsString( 'data-esm-price-panel=', $form );
		$this->assertStringContainsString( 'aria-labelledby="esm-price-subtab-', $form );
		$this->assertStringContainsString( 'data-esm-price-enabled=', $form );

		// Subtabs open the first enabled cycle (Monthly on a new
		// plan) and stay inside the one save form.
		$this->assertStringContainsString( '$esm_default_cycle', $form );
		$pricing  = strpos( $form, 'id="esm-plan-panel-pricing"' );
		$subtabs  = strpos( $form, 'esm-price-subtabs' );
		$limits   = strpos( $form, 'id="esm-plan-panel-limits"' );
		$this->assertGreaterThan( $pricing, $subtabs );
		$this->assertGreaterThan( $subtabs, $limits );

		$js = $this->src( 'assets/js/admin.js' );
		$this->assertStringContainsString( '[data-esm-price-subtab]', $js );
		$this->assertStringContainsString( '[data-esm-price-panel]', $js );
		$this->assertStringContainsString( 'activateCycle', $js );
		// Deep link per cycle, e.g. #plan-pricing-monthly.
		$this->assertStringContainsString( "'pricing-'", $js );
		// Badge follows the enable checkbox live.
		$this->assertStringContainsString( '[data-esm-price-enabled]', $js );

		// Network-active plugins are auto for all plans: hidden
		// from the picker and stripped on save (v1.20.179).
		$this->assertStringContainsString( 'function network_plugin_slugs', $page );
		$this->assertStringContainsString( 'Hide network-active plugins: auto for every plan.', $page );
		$this->assertStringContainsString( 'included automatically for all plans and unused plugins are removed', $form );

		// Unused plugins (active nowhere) removed (v1.20.180).
		$this->assertStringContainsString( 'function unused_plugin_slugs', $page );
		$this->assertStringContainsString( 'Remove unused plugins: active nowhere.', $page );

		$css = $this->src( 'assets/css/admin.css' );
		$this->assertStringContainsString( '.esm-price-subtab.is-active', $css );
		$this->assertStringContainsString( '.esm-price-panel[hidden]', $css );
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

	public function test_themes_and_plugins_are_separate_selectable_paginated_lists() {
		$form = $this->src( 'templates/admin/plan-form.php' );
		// Separate tabs, installed-list checkbox picker, no slug textareas.
		$this->assertStringContainsString( "__( 'Themes', 'ecommerce-saas-manager' )", $form );
		$this->assertStringContainsString( "__( 'Plugins', 'ecommerce-saas-manager' )", $form );
		$this->assertStringNotContainsString( 'Themes & Plugins', $form );
		$this->assertStringNotContainsString( 'themes_text', $form );
		$this->assertStringNotContainsString( 'plugins_text', $form );
		$this->assertStringContainsString( 'data-esm-allow-picker=', $form );
		$this->assertStringContainsString( 'data-esm-per-page="10"', $form );
		$this->assertStringContainsString( 'data-esm-allow-search', $form );
		$this->assertStringContainsString( 'data-esm-allow-pagination', $form );
		$this->assertStringContainsString( 'data-esm-allow-select-page', $form );
		$this->assertStringContainsString( 'data-esm-allow-clear', $form );
		$this->assertStringContainsString( '_present', $form );

		$page = $this->src( 'modules/Plans/PlansAdminPage.php' );
		$this->assertStringContainsString( 'function installed_themes', $page );
		$this->assertStringContainsString( 'function installed_plugins', $page );
		$this->assertStringContainsString( 'wp_get_themes()', $page );
		$this->assertStringContainsString( 'get_plugins()', $page );
		// Saved-but-not-installed slugs stay selectable/removable.
		$this->assertStringContainsString( 'Not installed', $page );
		$this->assertStringContainsString( 'function slug_list_from_post', $page );

		$js = $this->src( 'assets/js/admin.js' );
		$this->assertStringContainsString( '[data-esm-allow-picker]', $js );
		$this->assertStringContainsString( 'data-esm-per-page', $js );
		$this->assertStringContainsString( 'Next ›', $js );

		$css = $this->src( 'assets/css/admin.css' );
		$this->assertStringContainsString( '.esm-allow-row.is-selected', $css );
		$this->assertStringContainsString( '.esm-allow-pagination', $css );
	}
}
