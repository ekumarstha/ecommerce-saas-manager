<?php
/**
 * Dev environment guard (v1.20.159): dev.shopeyai.com is a
 * private copy on the git `dev` branch — test on dev first,
 * then merge dev -> main for live. Dev must never be public
 * or indexed, and a copied DB must not email/charge/upload
 * against live services.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class DevEnvironmentTest extends TestCase {

	private function src( $rel ) {
		return file_get_contents( dirname( __DIR__, 2 ) . '/' . $rel );
	}

	public function test_dev_detection_and_registration() {
		$src = $this->src( 'includes/Core/DevEnvironment.php' );
		$this->assertStringContainsString( "'dev.shopeyai.com' === \$host", $src );
		$this->assertStringContainsString( "'.dev.shopeyai.com'", $src );
		$this->assertStringContainsString( "defined( 'SHOPEYAI_ENV' )", $src );
		$this->assertStringContainsString( "defined( 'WP_ENVIRONMENT_TYPE' )", $src );
		$main = $this->src( 'ecommerce-saas-manager.php' );
		$this->assertStringContainsString( 'DevEnvironment::register()', $main );
		// Header version and version constant must agree (no
		// hardcoded version here: it goes stale every release).
		$this->assertSame( 1, preg_match( '/^ \* Version: ([0-9.]+)$/m', $main, $header ) );
		$this->assertSame( 1, preg_match( "/define\( 'ECOMMERCE_SAAS_MANAGER_VERSION', '([0-9.]+)' \)/", $main, $constant ) );
		$this->assertSame( $header[1], $constant[1] );
	}

	public function test_dev_hidden_from_public_and_search() {
		$src = $this->src( 'includes/Core/DevEnvironment.php' );
		$this->assertStringContainsString( "add_filter( 'pre_option_blog_public', '__return_zero'", $src );
		$this->assertStringContainsString( "Disallow: /", $src );
		$this->assertStringContainsString( 'X-Robots-Tag: noindex, nofollow, noarchive', $src );
		$this->assertStringContainsString( "add_filter( 'wp_sitemaps_enabled', '__return_false'", $src );
		$this->assertStringContainsString( 'Private development site', $src );
		$this->assertStringContainsString( 'status_header( 401 )', $src );
		$this->assertStringContainsString( "'esm_dev_private'", $src );
		$this->assertStringContainsString( 'is_user_logged_in()', $src );
	}

	public function test_worker_route_only_rest_exemption() {
		$src = $this->src( 'includes/Core/DevEnvironment.php' );
		$this->assertStringContainsString( 'is_custom_domain_worker_route', $src );
		$this->assertStringContainsString( "'/saas/v1/custom-domain-worker/'", $src );
		$worker = $this->src( 'server/custom-domain-worker.py' );
		$this->assertStringContainsString( 'ESM_WORKER_LOCK', $worker );
		$this->assertStringContainsString( '_lock_path', $worker );
		$installer = $this->src( 'server/install-custom-domain-worker.sh' );
		$this->assertStringContainsString( '1-59/2 * * * *', $installer );
		$this->assertStringContainsString( 'ESM_WORKER_LOCK=', $installer );
	}

	public function test_copied_db_cannot_act_on_live() {
		$src = $this->src( 'includes/Core/DevEnvironment.php' );
		$this->assertStringContainsString( "add_filter( 'pre_wp_mail'", $src );
		$this->assertStringContainsString( 'SHOPEYAI_DEV_ALLOW_MAIL', $src );
		$stripe = $this->src( 'modules/Payments/Stripe/StripeSettings.php' );
		$this->assertStringContainsString( 'DevEnvironment::is_dev()', $stripe );
		$cloud = $this->src( 'modules/Cloud/CloudStorage.php' );
		$this->assertStringNotContainsString( 'SHOPEYAI_DEV_ALLOW_CLOUD', $cloud );
	}

	public function test_dev_test_keys_only_live_removed() {
		$src = $this->src( 'includes/Core/DevEnvironment.php' );
		$this->assertStringContainsString( 'sanitize_quickbooks_platform', $src );
		$this->assertStringContainsString( "'production_client_secret']    = ''", $src );
		$this->assertStringContainsString( "'production_webhook_verifier'] = ''", $src );
		$this->assertStringContainsString( 'sanitize_quickbooks_store', $src );
		$this->assertStringContainsString( "'refresh_token'", $src );
		$this->assertStringContainsString( 'sanitize_woo_stripe', $src );
		$this->assertStringContainsString( '$value[\'testmode\'] = \'yes\'', $src );
		$stripe = $this->src( 'modules/Payments/Stripe/StripeSettings.php' );
		$this->assertStringContainsString( '$settings[\'publishable_key_live\'] = \'\'', $stripe );
		$this->assertStringContainsString( '$secrets[\'secret_key_live\']     = \'\'', $stripe );
		$this->assertStringContainsString( "'pk_test_'", $stripe );
		$this->assertStringContainsString( "'sk_test_'", $stripe );
		$cloud = $this->src( 'modules/Cloud/CloudStorage.php' );
		$this->assertStringContainsString( '\'dev-test\' === $s[\'environment\']', $cloud );
		$this->assertStringContainsString( '\'shopeyai\' !== $s[\'bucket\']', $cloud );
		$this->assertStringContainsString( '\'image.shopeyai.com\' !== $public_host', $cloud );
		$this->assertStringContainsString( '$environment = \'dev-test\'', $cloud );
		$docs = $this->src( 'docs/dev-environment.md' );
		$this->assertStringContainsString( 'Remove live keys, test keys only', $docs );
	}

	public function test_coming_soon_address_parse_fix() {
		// v1.20.155-158 shipped a missing closing parenthesis
		// that fataled live; the repo must carry the fix.
		$src = $this->src( 'modules/Provisioning/WebsiteProvisioningService.php' );
		$this->assertStringContainsString( "\t\t));\n\t\t// WooCommerce country option", $src );
	}
}
