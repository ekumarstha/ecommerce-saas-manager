<?php
/**
 * Get Started requires agreeing to the Terms, Privacy Policy and
 * Disclaimer before Google connect is enabled (v1.20.110).
 *
 * @package EcommerceSaasManager\Tests
 */

use PHPUnit\Framework\TestCase;

/**
 * Static contract tests for the Google agreement checkbox.
 */
class GoogleAgreementTest extends TestCase {

	private function src( $relative ) {
		return file_get_contents( dirname( __DIR__, 2 ) . '/' . $relative );
	}

	public function test_checkbox_and_legal_links_render_before_google_button() {
		$page = $this->src( 'modules/OwnerAuth/GetStartedShortcode.php' );
		$this->assertStringContainsString( 'data-gs-google-agreement', $page );
		$this->assertStringContainsString( 'data-gs-agreement required', $page );
		$this->assertStringContainsString( "home_url( '/terms-of-service/' )", $page );
		$this->assertStringContainsString( "home_url( '/privacy-policy/' )", $page );
		$this->assertStringContainsString( "home_url( '/disclaimer/' )", $page );
		$this->assertStringContainsString( 'target="_blank" rel="noopener noreferrer"', $page );
		$this->assertLessThan(
			strpos( $page, 'echo $button;', strpos( $page, 'data-gs-google-agreement' ) ),
			strpos( $page, 'data-gs-agreement required' )
		);
	}

	public function test_google_connect_disabled_until_agreement_checked() {
		$page = $this->src( 'modules/OwnerAuth/GetStartedShortcode.php' );
		$this->assertStringContainsString( 'esm-google-btn is-disabled', $page );
		$this->assertStringContainsString( 'data-gs-google-connect aria-disabled="true" tabindex="-1"', $page );
		$this->assertStringContainsString( "wp_enqueue_script( 'esm-get-started' );", $page );

		$js = $this->src( 'assets/js/get-started.js' );
		$this->assertStringContainsString( 'function initGoogleAgreement(root)', $js );
		$this->assertStringContainsString( "checkbox.addEventListener('change', sync)", $js );
		$this->assertStringContainsString( "['click', 'auxclick']", $js );
		$this->assertStringContainsString( 'if (checkbox.checked) { return; }', $js );
		$this->assertStringContainsString( 'event.preventDefault();', $js );
	}
}
