<?php
/**
 * Payments and Invoices are tabs on the Subscriptions page,
 * not left-menu pages (v1.20.108).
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
		$this->assertStringContainsString( "'saas-payments', 'saas-invoices' );", $menu );
		$this->assertStringContainsString( "'saas-payments' => 'admin.php?page=saas-subscriptions&tab=payments'", $menu );
		$this->assertStringContainsString( "'saas-invoices' => 'admin.php?page=saas-subscriptions&tab=invoices'", $menu );
		// Old-URL POSTs still reach the billing handlers.
		$this->assertStringContainsString( "esm_payment_action", $menu );
		$this->assertStringContainsString( "esm_invoice_action", $menu );
	}

	public function test_subscriptions_page_renders_three_tabs() {
		$page = $this->src( 'modules/Subscriptions/SubscriptionsAdminPage.php' );
		$this->assertStringContainsString( "array( 'subscriptions', 'payments', 'invoices' )", $page );
		$this->assertStringContainsString( 'esm-onboarding-tabs', $page );
		$this->assertStringContainsString( '$this->payments->render_tab()', $page );
		$this->assertStringContainsString( '$this->invoices->render_tab()', $page );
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
}
