<?php
/**
 * Unit tests for template demo site definitions (pure logic):
 * subdomain/business-name derivation, copyright line, type mapping,
 * registry completeness and footer copyright substitution.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\Provisioning\DemoSite;
use EcommerceSaasManager\Modules\Provisioning\DemoSitesAdminPage;
use EcommerceSaasManager\Modules\Provisioning\TemplatePackage;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use PHPUnit\Framework\TestCase;

/**
 * Demo sites pure-logic tests.
 */
class DemoSitesTest extends TestCase {

	public function test_subdomain_and_business_name() {
		$this->assertSame( 'fashionmodern', DemoSitesAdminPage::subdomain_for( 'fashion-modern' ) );
		$this->assertSame( 'sportsmodern', DemoSitesAdminPage::subdomain_for( 'sports-modern' ) );
		$this->assertSame( 'indianrestaurant', DemoSitesAdminPage::subdomain_for( 'indian-restaurant' ) );
		$this->assertSame( 'Fashion Modern', DemoSitesAdminPage::business_name_for( 'fashion-modern' ) );
		$this->assertSame( 'Indian Restaurant', DemoSitesAdminPage::business_name_for( 'indian-restaurant' ) );
		$this->assertSame( 'Sports Modern', DemoSitesAdminPage::business_name_for( 'sports-modern' ) );
	}

	public function test_copyright_line() {
		$this->assertSame(
			'© 2026 Fashion Modern. All rights reserved. Powered by Shopeyai.com - Your eCommerce Website Builder with AI',
			DemoSitesAdminPage::copyright_line( 'Fashion Modern', 2026 )
		);
	}

	public function test_type_slug_mapping() {
		$this->assertSame( 'general-ecommerce', DemoSitesAdminPage::type_slug_for( 'general' ) );
		$this->assertSame( 'digital-products', DemoSitesAdminPage::type_slug_for( 'digital' ) );
		$this->assertSame( 'sports-fitness', DemoSitesAdminPage::type_slug_for( 'sports' ) );
		$this->assertSame( 'fashion', DemoSitesAdminPage::type_slug_for( 'fashion' ) );
	}

	public function test_definitions_cover_all_templates() {
		if ( ! defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR' ) ) {
			$this->markTestSkipped( 'Plugin dir constant not defined in this harness.' );
		}
		$definitions = DemoSitesAdminPage::definitions();
		$this->assertCount( 45, $definitions );
		$subdomains = array_column( $definitions, 'subdomain' );
		$this->assertSame( $subdomains, array_unique( $subdomains ) );
		foreach ( $definitions as $definition ) {
			$this->assertStringNotContainsString( '-', $definition['subdomain'] );
			$this->assertNotSame( '', $definition['business_name'] );
			$answers = DemoSitesAdminPage::answers_for( $definition );
			$this->assertSame( $definition['business_name'], $answers['business_name'] );
			$this->assertSame( $definition['template_slug'], $answers['template_slug'] );
			$this->assertSame( array( 'free_shipping' ), $answers['shipping_methods'] );
		}
	}

	public function test_footer_copyright_substitution() {
		$content = '<p>© Your Business Name. All rights reserved.</p>';
		$out     = TemplatePackage::substitute(
			$content,
			array(
				'business_name'  => 'Fashion Modern',
				'copyright_year' => '2026',
			)
		);
		$this->assertSame( '<p>© 2026 Fashion Modern. All rights reserved.</p>', $out );
	}

	public function test_job_lock_stale_detection() {
		$now = strtotime( '2026-12-15 18:00:00 UTC' );
		$mk  = function ( $status, $token, $beat ) {
			return (object) array(
				'status'       => $status,
				'lock_token'   => $token,
				'heartbeat_at' => $beat,
				'locked_at'    => $beat,
			);
		};
		// Dead worker: heartbeat 10 minutes old -> stale, retryable.
		$this->assertTrue( WebsiteProvisioningService::job_lock_is_stale( $mk( 'running', 'tok', '2026-12-15 17:50:00' ), $now ) );
		// Live worker: heartbeat 30 seconds old -> not stale.
		$this->assertFalse( WebsiteProvisioningService::job_lock_is_stale( $mk( 'running', 'tok', '2026-12-15 17:59:30' ), $now ) );
		// Running with no lock = orphaned.
		$this->assertTrue( WebsiteProvisioningService::job_lock_is_stale( $mk( 'running', null, null ), $now ) );
		// Queued unlocked is normal, not stale.
		$this->assertFalse( WebsiteProvisioningService::job_lock_is_stale( $mk( 'queued', null, null ), $now ) );
		// Finished jobs are never stale-locked.
		$this->assertFalse( WebsiteProvisioningService::job_lock_is_stale( $mk( 'completed', 'tok', '2026-12-15 17:00:00' ), $now ) );
		$this->assertFalse( WebsiteProvisioningService::job_lock_is_stale( null, $now ) );
	}

	public function test_demo_checkout_block_detection() {
		// Marker option alone identifies a demo; metadata alone too.
		$this->assertSame( 'sports-modern', WebsiteProvisioningService::demo_template_slug_from( 'sports-modern' ) );
		$this->assertSame( 'fashion-modern', WebsiteProvisioningService::demo_template_slug_from( '', '{"demo_template":"fashion-modern"}' ) );
		// Real stores: no marker, no demo metadata -> never blocked.
		$this->assertSame( '', WebsiteProvisioningService::demo_template_slug_from( '' ) );
		$this->assertSame( '', WebsiteProvisioningService::demo_template_slug_from( '', '{"other":true}' ) );
		$this->assertSame( '', WebsiteProvisioningService::demo_template_slug_from( '', 'not-json' ) );
		// Store API checkout POSTs (Blocks) are the blocked route.
		$this->assertTrue( WebsiteProvisioningService::is_store_api_checkout_request( 'POST', '/wc/store/v1/checkout' ) );
		$this->assertTrue( WebsiteProvisioningService::is_store_api_checkout_request( 'POST', '/wc/store/checkout' ) );
		$this->assertFalse( WebsiteProvisioningService::is_store_api_checkout_request( 'GET', '/wc/store/v1/checkout' ) );
		$this->assertFalse( WebsiteProvisioningService::is_store_api_checkout_request( 'POST', '/wc/store/v1/cart/add-item' ) );
	}
	public function test_demo_registration_and_forms_disabled_live_allowed() {
		// Live user store: registration allowed (captcha popup).
		$this->assertTrue( DemoSite::registration_allowed_for_blog( 23, 1, false ) );
		// Template demo site: registration disabled.
		$this->assertFalse( DemoSite::registration_allowed_for_blog( 24, 1, true ) );
		// Main platform site is not a store.
		$this->assertFalse( DemoSite::registration_allowed_for_blog( 1, 1, false ) );
		// Newsletter + contact submissions are the blocked demo routes.
		$this->assertTrue( DemoSite::is_form_submission_request( 'POST', '/saas/v1/newsletter/subscribe' ) );
		$this->assertTrue( DemoSite::is_form_submission_request( 'POST', '/saas/v1/contact/submit' ) );
		$this->assertFalse( DemoSite::is_form_submission_request( 'GET', '/saas/v1/newsletter/subscribe' ) );
		$this->assertFalse( DemoSite::is_form_submission_request( 'POST', '/saas/v1/newsletter/challenge' ) );
		$this->assertFalse( DemoSite::is_form_submission_request( 'POST', '/wc/store/v1/cart/add-item' ) );
	}

	public function test_block_styles_unique_per_template() {
		$slugs = array( 'general-modern', 'general-classic', 'general-bold', 'fashion-modern', 'fashion-luxury', 'fashion-minimal', 'grocery-modern', 'grocery-fresh', 'digital-modern', 'digital-creator', 'sports-modern', 'electronics-modern', 'electronics-classic', 'electronics-bold', 'beauty-modern', 'beauty-classic', 'beauty-bold', 'jewelry-modern', 'jewelry-classic', 'jewelry-bold', 'furniture-modern', 'furniture-classic', 'furniture-bold', 'pet-modern', 'pet-classic', 'pet-bold', 'health-modern', 'health-classic', 'health-bold', 'gift-modern', 'gift-classic', 'gift-bold', 'home-modern', 'home-classic', 'home-bold', 'book-modern', 'book-classic', 'book-bold', 'auto-modern', 'auto-classic', 'auto-bold', 'grocery-classic', 'digital-classic', 'sports-classic', 'sports-bold' );
		$combos = array();
		foreach ( $slugs as $slug ) {
			$styles   = DemoSitesAdminPage::block_styles_for( $slug );
			$combos[] = $styles['card_style'] . '/' . $styles['category_variant'];
		}
		$this->assertSame( $combos, array_unique( $combos ) );
	}

	public function test_faq_contact_styles_distinct_pairs() {
		$faq_styles     = array( 'faq-cards', 'faq-minimal', 'faq-two-column', 'faq-boxed', 'faq-numbered', 'faq-icon-left', 'faq-three-column', 'faq-split-heading', 'faq-dark-panel', 'faq-pill-rows', 'faq-timeline', 'faq-gradient-cards', 'faq-outline-grid', 'faq-compact', 'faq-qa-badges' );
		$contact_styles = array( 'contact-info-left', 'contact-form-left', 'contact-centered', 'contact-info-top', 'contact-info-bottom', 'contact-split-dark', 'contact-card-overlap', 'contact-wide-form', 'contact-narrow-centered', 'contact-info-bar-left', 'contact-map-split', 'contact-gradient-panel', 'contact-minimal-underline', 'contact-two-card', 'contact-stacked-rows' );
		// Catalog type order; templates in catalog order per type.
		$catalog = array(
			array( 'general-modern', 'general-classic', 'general-bold' ),
			array( 'fashion-modern', 'fashion-luxury', 'fashion-minimal' ),
			array( 'grocery-modern', 'grocery-fresh', 'grocery-classic' ),
			array( 'digital-modern', 'digital-creator', 'digital-classic' ),
			array( 'sports-modern', 'sports-classic', 'sports-bold' ),
			array( 'electronics-modern', 'electronics-classic', 'electronics-bold' ),
			array( 'beauty-modern', 'beauty-classic', 'beauty-bold' ),
			array( 'jewelry-modern', 'jewelry-classic', 'jewelry-bold' ),
			array( 'furniture-modern', 'furniture-classic', 'furniture-bold' ),
			array( 'pet-modern', 'pet-classic', 'pet-bold' ),
			array( 'health-modern', 'health-classic', 'health-bold' ),
			array( 'gift-modern', 'gift-classic', 'gift-bold' ),
			array( 'home-modern', 'home-classic', 'home-bold' ),
			array( 'book-modern', 'book-classic', 'book-bold' ),
			array( 'auto-modern', 'auto-classic', 'auto-bold' ),
		);
		$pairs = array();
		$faq_count = array();
		$contact_count = array();
		foreach ( $catalog as $i => $ids ) {
			$type_faq = array();
			$type_contact = array();
			foreach ( $ids as $j => $slug ) {
				$styles = DemoSitesAdminPage::faq_contact_styles_for( $slug );
				$this->assertNotNull( $styles, $slug );
				// Formula + Blocks-registry sanity (no typos).
				$this->assertSame( $faq_styles[ ( 3 * $i + $j ) % 15 ], $styles['faq_style'], $slug );
				$this->assertSame( $contact_styles[ ( $i + 5 * $j ) % 15 ], $styles['contact_style'], $slug );
				$pairs[] = $styles['faq_style'] . '|' . $styles['contact_style'];
				$type_faq[] = $styles['faq_style'];
				$type_contact[] = $styles['contact_style'];
				$faq_count[ $styles['faq_style'] ] = isset( $faq_count[ $styles['faq_style'] ] ) ? $faq_count[ $styles['faq_style'] ] + 1 : 1;
				$contact_count[ $styles['contact_style'] ] = isset( $contact_count[ $styles['contact_style'] ] ) ? $contact_count[ $styles['contact_style'] ] + 1 : 1;
			}
			$this->assertCount( 3, array_unique( $type_faq ) );
			$this->assertCount( 3, array_unique( $type_contact ) );
		}
		$this->assertCount( 45, array_unique( $pairs ) );
		foreach ( $faq_styles as $style ) {
			$this->assertSame( 3, $faq_count[ $style ], $style );
		}
		foreach ( $contact_styles as $style ) {
			$this->assertSame( 3, $contact_count[ $style ], $style );
		}
		$this->assertNull( DemoSitesAdminPage::faq_contact_styles_for( 'no-such-template' ) );
	}

	public function test_faq_contact_map_matches_bundled_templates() {
		$base     = dirname( __DIR__, 2 ) . '/templates/';
		$registry = json_decode( (string) file_get_contents( $base . 'registry.json' ), true );
		$this->assertCount( 45, $registry['templates'] );
		foreach ( $registry['templates'] as $entry ) {
			$slug     = $entry['id'];
			$styles   = DemoSitesAdminPage::faq_contact_styles_for( $slug );
			$manifest = json_decode( (string) file_get_contents( $base . $slug . '/manifest.json' ), true );
			$homepage = (string) file_get_contents( $base . $slug . '/patterns/homepage.html' );
			$this->assertSame( $styles['faq_style'], $entry['faq_style'], $slug );
			$this->assertSame( $styles['contact_style'], $entry['contact_style'], $slug );
			$this->assertSame( $styles['faq_style'], $manifest['faq_style'], $slug );
			$this->assertSame( $styles['contact_style'], $manifest['contact_style'], $slug );
			$this->assertSame( $entry['version'], $manifest['version'], $slug );
			$this->assertSame( 1, substr_count( $homepage, 'is-style-' . $styles['faq_style'] ), $slug );
			$this->assertSame( 1, substr_count( $homepage, 'is-style-' . $styles['contact_style'] ), $slug );
			$contact_page = (string) file_get_contents( $base . $slug . '/patterns/contact.html' );
			if ( false !== strpos( $contact_page, 'wp:saas/contact-form' ) ) {
				$this->assertStringContainsString( 'is-style-' . $styles['contact_style'], $contact_page, $slug );
			}
		}
	}

	public function test_ensure_homepage_sections_map_overrides_stale_pattern() {
		// Stale pattern styles lose to the assignment map; existing
		// owner content and section classes are preserved.
		$pattern = "<!-- wp:saas/faq {\"heading\":\"FAQ\",\"className\":\"saas-section is-style-faq-boxed\"} /-->\n"
			. "<!-- wp:saas/contact-form {\"heading\":\"Contact Us\",\"className\":\"saas-section-alt is-style-contact-info-top\"} /-->";
		$content = "<!-- wp:saas/faq {\"heading\":\"Mine\",\"className\":\"saas-section-alt is-style-faq-cards\"} /-->\n"
			. "<!-- wp:saas/contact-form {\"heading\":\"Mine\",\"className\":\"saas-section\"} /-->";
		$out = DemoSitesAdminPage::ensure_homepage_sections( $content, $pattern, 'general-classic' );
		$this->assertStringContainsString( 'saas-section-alt is-style-faq-minimal', $out );
		$this->assertStringContainsString( 'saas-section is-style-contact-split-dark', $out );
		$this->assertSame( 2, substr_count( $out, '"heading":"Mine"' ) );
		$this->assertSame( $out, DemoSitesAdminPage::ensure_homepage_sections( $out, $pattern, 'general-classic' ) );
		// Missing blocks are inserted with the assigned styles too.
		$out = DemoSitesAdminPage::ensure_homepage_sections( '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->', $pattern, 'auto-bold' );
		$this->assertStringContainsString( 'is-style-faq-qa-badges', $out );
		$this->assertStringContainsString( 'is-style-contact-info-bar-left', $out );
	}

	public function test_ensure_homepage_sections_inserts_missing_contact() {
		$pattern = "<!-- wp:saas/faq {\"heading\":\"FAQ\",\"className\":\"saas-section is-style-faq-boxed\"} /-->\n\n"
			. "<!-- wp:saas/contact-form {\"heading\":\"Contact Us\",\"className\":\"saas-section-alt is-style-contact-info-top\"} /-->\n\n"
			. "<!-- wp:saas/newsletter {\"heading\":\"News\"} /-->";
		$content = "<!-- wp:saas/faq {\"heading\":\"FAQ\",\"items\":[],\"className\":\"saas-section\"} /-->\n\n"
			. "<!-- wp:saas/newsletter {\"heading\":\"News\"} /-->";
		$out = DemoSitesAdminPage::ensure_homepage_sections( $content, $pattern );
		$this->assertStringContainsString( 'is-style-faq-boxed', $out );
		$this->assertStringContainsString( 'wp:saas/contact-form', $out );
		$this->assertStringContainsString( 'is-style-contact-info-top', $out );
		// Contact lands after FAQ, before newsletter; idempotent.
		$this->assertLessThan( strpos( $out, 'wp:saas/newsletter' ), strpos( $out, 'wp:saas/contact-form' ) );
		$this->assertSame( $out, DemoSitesAdminPage::ensure_homepage_sections( $out, $pattern ) );
	}

	public function test_ensure_homepage_sections_aligns_existing_variants() {
		$pattern = "<!-- wp:saas/faq {\"className\":\"saas-section-alt is-style-faq-cards\"} /-->\n"
			. "<!-- wp:saas/contact-form {\"heading\":\"Contact Us\",\"className\":\"saas-section is-style-contact-info-left\"} /-->";
		$content = "<!-- wp:saas/faq {\"heading\":\"Mine\",\"className\":\"saas-section is-style-faq-minimal\"} /-->\n"
			. "<!-- wp:saas/contact-form {\"heading\":\"Mine\",\"className\":\"saas-section-alt\"} /-->";
		$out = DemoSitesAdminPage::ensure_homepage_sections( $content, $pattern );
		$this->assertStringContainsString( 'saas-section is-style-faq-cards', $out );
		$this->assertStringNotContainsString( 'faq-minimal', $out );
		$this->assertStringContainsString( 'saas-section-alt is-style-contact-info-left', $out );
		$this->assertSame( 2, substr_count( $out, '"heading":"Mine"' ) );
	}
}
