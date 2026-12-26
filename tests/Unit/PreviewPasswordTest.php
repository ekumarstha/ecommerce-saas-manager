<?php
/**
 * Share-with-password preview + password page design +
 * live custom domain (v1.20.162): Site visibility gets a
 * "Share your site with a password" option, ON by default
 * with a random generated password the owner can view,
 * copy, regenerate or replace with their own. Visitors
 * enter the password on the nice Coming soon password
 * page and preview the Draft site. The WooCommerce
 * "Display site visibility badge in admin bar" option is
 * hidden there. An active custom domain is the primary
 * live URL; pending domains keep the subdomain.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class PreviewPasswordTest extends TestCase {

	private function src( $rel ) {
		return file_get_contents( dirname( __DIR__, 2 ) . '/' . $rel );
	}

	public function test_password_option_random_default_owner_can_change() {
		$src = $this->src( 'modules/Provisioning/WebsiteProvisioningService.php' );
		// Option on by default, random generated password.
		$this->assertStringContainsString( "option_string( 'esm_preview_password_enabled', 'yes' )", $src );
		$this->assertStringContainsString( 'function generate_preview_password', $src );
		$this->assertStringContainsString( 'function ensure_preview_password', $src );
		$this->assertStringContainsString( "update_option( 'esm_preview_password', \$password )", $src );
		// Settings card on Site visibility with generate/copy/save.
		$this->assertStringContainsString( "'site-visibility' !== \$tab", $src );
		$this->assertStringContainsString( 'Share your site with a password', $src );
		$this->assertStringContainsString( 'Generate new', $src );
		$this->assertStringContainsString( 'esm-pw-copy', $src );
		// Password hidden by default, eye icon shows/hides it.
		$this->assertStringContainsString( 'class="esm-pw-input" type="password"', $src );
		$this->assertStringContainsString( 'esm-pw-eye', $src );
		$this->assertStringContainsString( 'aria-label="Show password"', $src );
		$this->assertStringContainsString( "input.type = showing ? 'text' : 'password'", $src );
		$this->assertStringContainsString( 'Save password', $src );
		$this->assertStringContainsString( "wp_ajax_esm_preview_password_save", $src );
		$this->assertStringContainsString( 'function ajax_save_preview_password', $src );
		$this->assertStringContainsString( "check_ajax_referer( 'esm_preview_password_settings' )", $src );
		$this->assertStringContainsString( "current_user_can( 'manage_woocommerce' )", $src );
		// New stores get the default at provisioning.
		$trait = $this->src( 'modules/Provisioning/ContentSetupTrait.php' );
		$this->assertStringContainsString( "add_option( 'esm_preview_password_enabled', 'yes' )", $trait );
		$this->assertStringContainsString( 'ensure_preview_password()', $trait );
	}

	public function test_badge_option_hidden_on_site_visibility() {
		$src = $this->src( 'modules/Provisioning/WebsiteProvisioningService.php' );
		$this->assertStringContainsString( 'function hideBadgeOption', $src );
		$this->assertStringContainsString( 'Display site visibility badge in admin bar', $src );
		$this->assertStringContainsString( "row.style.display = 'none'", $src );
		// Hiding must never swallow the neighbouring options.
		$this->assertStringContainsString( 'Share your site with a private link', $src );
		$this->assertStringContainsString( 'Apply to store pages only', $src );
		$this->assertStringContainsString( 'Your entire site is visible to everyone', $src );
	}

	public function test_password_card_under_coming_soon_group() {
		$src = $this->src( 'modules/Provisioning/WebsiteProvisioningService.php' );
		// Card sits under the Coming soon radio group, after
		// the private-link toggle and before the Live radio.
		$this->assertStringContainsString( 'function liveRadioRow', $src );
		$this->assertStringContainsString( 'function placeCard', $src );
		$this->assertStringContainsString( 'anchor.parentElement.insertBefore(card, anchor)', $src );
		$this->assertStringContainsString( 'placeCard(existing)', $src );
		$this->assertStringContainsString( 'placeCard(card)', $src );
	}

	public function test_password_page_design_and_entry() {
		$src = $this->src( 'modules/Provisioning/WebsiteProvisioningService.php' );
		// Nice password card on the Coming soon design.
		$this->assertStringContainsString( 'esm-coming-password', $src );
		$this->assertStringContainsString( 'Enter password to preview', $src );
		$this->assertStringContainsString( 'esm-coming-lock', $src );
		$this->assertStringContainsString( 'esm-coming-input', $src );
		$this->assertStringContainsString( 'esm-coming-show', $src );
		// Eye icon toggle inside the field, no Show/Hide text link.
		$this->assertStringContainsString( 'esm-eye-on', $src );
		$this->assertStringContainsString( 'esm-eye-off', $src );
		$this->assertStringContainsString( "b.setAttribute('aria-label',show?'Hide password':'Show password')", $src );
		$this->assertStringNotContainsString( "b.textContent=show?'Hide':'Show'", $src );
		// Mobile: input wrap must not flex-grow tall (extra space bug).
		$this->assertStringContainsString( '.esm-coming-input-wrap{flex:none;width:100%;max-width:none}', $src );
		$this->assertStringContainsString( 'View Site', $src );
		$this->assertStringContainsString( 'Store owner?', $src );
		// Entry handling: nonce, rate limit, signed cookie.
		$this->assertStringContainsString( 'function handle_preview_password_submit', $src );
		$this->assertStringContainsString( "wp_verify_nonce( \$nonce, 'esm_preview_password' )", $src );
		$this->assertStringContainsString( 'Too many wrong attempts', $src );
		$this->assertStringContainsString( 'function set_preview_password_cookie', $src );
		$this->assertStringContainsString( '30 * DAY_IN_SECONDS', $src );
		$this->assertStringContainsString( 'function preview_password_cookie_is_valid', $src );
		$this->assertStringContainsString( 'preview_password_applies( $store )', $src );
		// Deep Draft URLs remember the wanted page.
		$this->assertStringContainsString( 'esm_preview_redirect', $src );
		// Deleted/suspended sites never password-preview.
		$this->assertStringContainsString( "array( 'preview', 'draft' )", $src );
		$this->assertStringContainsString( 'soft_deleted_at', $src );
	}

	public function test_live_custom_domain_is_primary() {
		$src = $this->src( 'modules/Provisioning/WebsiteProvisioningService.php' );
		$this->assertStringContainsString( 'function live_custom_domain', $src );
		$this->assertStringContainsString( "'active' !== ( isset( \$state['status'] )", $src );
		$this->assertStringContainsString( "return 'https://' . \$custom_domain . '/';", $src );
		$this->assertStringContainsString( "'custom_domain_live'", $src );
		$this->assertStringContainsString( "'custom_domain_url'", $src );
		$this->assertStringContainsString( "'subdomain_url'", $src );
		// Password page/cookie stay on the visitor's host
		// (live custom domain or subdomain).
		$this->assertStringContainsString( 'function preview_home_url', $src );
		$this->assertStringContainsString( 'function preview_allowed_hosts', $src );
		$this->assertStringContainsString( "'www.' . \$custom", $src );
		$this->assertStringContainsString( 'Host-only: works on subdomain and live custom domain alike', $src );
		// Dashboard marks the active custom domain Live.
		$dash = $this->src( 'modules/Dashboard/OwnerDashboardShortcode.php' );
		$this->assertStringContainsString( "'active' === \$state['status'] ) ? __( 'Live'", $dash );
		$main = $this->src( 'ecommerce-saas-manager.php' );
		// Header version and version constant must agree (no
		// hardcoded version here: it goes stale every release).
		$this->assertSame( 1, preg_match( '/^ \* Version: ([0-9.]+)$/m', $main, $header ) );
		$this->assertSame( 1, preg_match( "/define\( 'ECOMMERCE_SAAS_MANAGER_VERSION', '([0-9.]+)' \)/", $main, $constant ) );
		$this->assertSame( $header[1], $constant[1] );
	}
}
