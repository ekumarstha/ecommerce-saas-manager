<?php
/**
 * Payments, Invoices and Plans are tabs on the Subscriptions
 * page, not left-menu pages (v1.20.108/v1.20.112).
 *
 * @package EcommerceSaasManager\Tests
 */

use PHPUnit\Framework\TestCase;

/**
 * Static contract tests for Subscriptions tabs.
 */
class SubscriptionsTabsTest extends TestCase {

	private function src( $relative ) {
		return file_get_contents( dirname( __DIR__, 2 ) . '/' . $relative );
	}

	public function test_payments_invoices_hidden_from_left_menu_and_redirect_to_tabs() {
		$menu = $this->src( 'includes/Core/AdminMenu.php' );
		$this->assertStringContainsString( "'saas-payments', 'saas-invoices', 'saas-plans' );", $menu );
		$this->assertStringContainsString( "'saas-payments' => 'admin.php?page=saas-subscriptions&tab=payments'", $menu );
		$this->assertStringContainsString( "'saas-invoices' => 'admin.php?page=saas-subscriptions&tab=invoices'", $menu );
		$this->assertStringContainsString( "'saas-plans' => 'admin.php?page=saas-subscriptions&tab=plans'", $menu );
		// Old-URL POSTs still reach the billing/plan handlers.
		$this->assertStringContainsString( "esm_payment_action", $menu );
		$this->assertStringContainsString( "esm_invoice_action", $menu );
		$this->assertStringContainsString( "esm_plan_action", $menu );
	}

	public function test_subscriptions_page_renders_four_tabs() {
		$page = $this->src( 'modules/Subscriptions/SubscriptionsAdminPage.php' );
		$this->assertStringContainsString( "array( 'subscriptions', 'payments', 'invoices', 'plans' )", $page );
		$this->assertStringContainsString( 'esm-onboarding-tabs', $page );
		$this->assertStringContainsString( '$this->payments->render_tab()', $page );
		$this->assertStringContainsString( '$this->invoices->render_tab()', $page );
		$this->assertStringContainsString( '$this->plans_admin->render_tab()', $page );
	}

	public function test_tab_pages_link_and_post_to_the_tab() {
		foreach ( array( 'modules/Payments/PaymentsAdminPage.php', 'modules/Invoices/InvoicesAdminPage.php' ) as $file ) {
			$src = $this->src( $file );
			$this->assertStringContainsString( "'page' => 'saas-subscriptions'", $src, $file );
			$this->assertStringContainsString( 'public function render_tab()', $src, $file );
			$this->assertStringContainsString( "'saas-subscriptions' !== \$page", $src, $file );
		}
		$this->assertStringContainsString( "'tab'  => 'payments'", $this->src( 'modules/Payments/PaymentsAdminPage.php' ) );
		$this->assertStringContainsString( "'tab'  => 'invoices'", $this->src( 'modules/Invoices/InvoicesAdminPage.php' ) );
	}

	public function test_plans_tab_links_posts_and_templates() {
		$plans = $this->src( 'modules/Plans/PlansAdminPage.php' );
		$this->assertStringContainsString( "'page' => 'saas-subscriptions'", $plans );
		$this->assertStringContainsString( "'tab'  => 'plans'", $plans );
		$this->assertStringContainsString( 'public function render_tab()', $plans );
		$this->assertStringContainsString( "'saas-subscriptions' !== \$page", $plans );
		// No other code links to the old left-menu Plans page.
		foreach ( array( 'templates/admin/dashboard.php', 'includes/Core/PlatformAdminPages.php' ) as $file ) {
			$this->assertStringNotContainsString( 'page=saas-plans', $this->src( $file ), $file );
		}
		// Create Plan popup fetches the plan form, not the tab wrap.
		$this->assertStringContainsString( "'.wrap.esm-plan-form'", $this->src( 'assets/js/admin.js' ) );
	}
}
