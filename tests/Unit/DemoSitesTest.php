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
		$this->assertCount( 46, $definitions );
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
		$slugs = array( 'general-modern', 'general-classic', 'general-bold', 'fashion-modern', 'fashion-luxury', 'fashion-minimal', 'grocery-modern', 'grocery-fresh', 'digital-modern', 'digital-creator', 'sports-modern', 'electronics-modern', 'electronics-classic', 'electronics-bold', 'beauty-modern', 'beauty-classic', 'beauty-bold', 'jewelry-modern', 'jewelry-classic', 'jewelry-bold', 'furniture-modern', 'furniture-classic', 'furniture-bold', 'pet-modern', 'pet-classic', 'pet-bold', 'health-modern', 'health-classic', 'health-bold', 'gift-modern', 'gift-classic', 'gift-bold', 'home-modern', 'home-classic', 'home-bold', 'book-modern', 'book-classic', 'book-bold', 'book-org', 'auto-modern', 'auto-classic', 'auto-bold', 'grocery-classic', 'digital-classic', 'sports-classic', 'sports-bold' );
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
		$this->assertCount( 46, $registry['templates'] );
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

	public function test_hero_header_product_styles_assignment() {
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
		$heroes = array();
		$headers = array();
		$products = array();
		$combos = array();
		foreach ( $catalog as $i => $ids ) {
			foreach ( $ids as $j => $slug ) {
				$t      = 3 * $i + $j;
				$styles = DemoSitesAdminPage::hero_header_product_styles_for( $slug );
				$this->assertNotNull( $styles, $slug );
				$this->assertSame( sprintf( 'hero-%02d', $t + 1 ), $styles['hero_style'], $slug );
				$this->assertSame( sprintf( 'header-%02d', ( 7 * $t ) % 50 + 1 ), $styles['header_style'], $slug );
				$this->assertSame( sprintf( 'product-grid-%02d', $t % 15 + 1 ), $styles['product_style'], $slug );
				$heroes[]   = $styles['hero_style'];
				$headers[]  = $styles['header_style'];
				$products[] = $styles['product_style'];
				$combos[]   = implode( '|', $styles );
			}
		}
		$this->assertCount( 45, array_unique( $heroes ) );
		$this->assertCount( 45, array_unique( $headers ) );
		$this->assertCount( 45, array_unique( $combos ) );
		foreach ( array_count_values( $products ) as $style => $count ) {
			$this->assertSame( 3, $count, $style );
		}
		$this->assertNull( DemoSitesAdminPage::hero_header_product_styles_for( 'no-such-template' ) );
		// Book Store Org extends the formula at t=45 without
		// shifting any existing template assignment.
		$this->assertSame(
			array( 'hero_style' => 'hero-46', 'header_style' => 'header-16', 'product_style' => 'product-grid-01' ),
			DemoSitesAdminPage::hero_header_product_styles_for( 'book-org' )
		);
		$this->assertSame(
			array( 'faq_style' => 'faq-outline-grid', 'contact_style' => 'contact-two-card' ),
			DemoSitesAdminPage::faq_contact_styles_for( 'book-org' )
		);
	}

	public function test_hero_header_product_map_matches_bundled_templates() {
		$base     = dirname( __DIR__, 2 ) . '/templates/';
		$registry = json_decode( (string) file_get_contents( $base . 'registry.json' ), true );
		$this->assertCount( 46, $registry['templates'] );
		foreach ( $registry['templates'] as $entry ) {
			$slug     = $entry['id'];
			$styles   = DemoSitesAdminPage::hero_header_product_styles_for( $slug );
			$manifest = json_decode( (string) file_get_contents( $base . $slug . '/manifest.json' ), true );
			$homepage = (string) file_get_contents( $base . $slug . '/patterns/homepage.html' );
			$this->assertSame( $styles['hero_style'], $entry['hero_style'], $slug );
			$this->assertSame( $styles['header_style'], $entry['header_style'], $slug );
			$this->assertSame( $styles['product_style'], $entry['product_style'], $slug );
			$this->assertSame( $styles['hero_style'], $manifest['hero_style'], $slug );
			$this->assertSame( $styles['header_style'], $manifest['header_style'], $slug );
			$this->assertSame( $styles['product_style'], $manifest['product_style'], $slug );
			$this->assertSame( 1, substr_count( $homepage, 'is-style-' . $styles['hero_style'] ), $slug );
			$this->assertGreaterThanOrEqual( 1, substr_count( $homepage, 'is-style-' . $styles['product_style'] ), $slug );
			// Every product-grid block carries the assigned style.
			$this->assertSame(
				substr_count( $homepage, 'wp:saas/product-grid' ),
				substr_count( $homepage, 'is-style-' . $styles['product_style'] ),
				$slug
			);
		}
	}

	public function test_ensure_homepage_sections_aligns_hero_and_product_grids() {
		$pattern = "<!-- wp:saas/hero-banner {\"heading\":\"Hi\",\"className\":\"is-style-hero-01\"} /-->\n"
			. "<!-- wp:saas/product-grid {\"heading\":\"New\",\"className\":\"saas-section is-style-product-grid-01\"} /-->";
		// general-classic: hero-02 + product-grid-02 win over stale
		// styles on hero-banner, image-slider and every product-grid.
		$content = "<!-- wp:saas/hero-banner {\"heading\":\"Mine\",\"className\":\"alignfull is-style-hero-40\"} /-->\n"
			. "<!-- wp:saas/image-slider {\"heading\":\"Slides\"} /-->\n"
			. "<!-- wp:saas/product-grid {\"heading\":\"A\",\"className\":\"saas-section is-style-product-grid-09\"} /-->\n"
			. "<!-- wp:saas/product-grid {\"heading\":\"B\",\"className\":\"saas-section-alt\"} /-->\n"
			. "<!-- wp:saas/product-grid /-->";
		$out = DemoSitesAdminPage::ensure_homepage_sections( $content, $pattern, 'general-classic' );
		$this->assertSame( 2, substr_count( $out, 'is-style-hero-02' ) );
		$this->assertStringContainsString( 'alignfull is-style-hero-02', $out );
		$this->assertSame( 3, substr_count( $out, 'is-style-product-grid-02' ) );
		$this->assertStringNotContainsString( 'hero-40', $out );
		$this->assertStringNotContainsString( 'product-grid-09', $out );
		$this->assertStringContainsString( '"heading":"Mine"', $out );
		$this->assertSame( $out, DemoSitesAdminPage::ensure_homepage_sections( $out, $pattern, 'general-classic' ) );
	}

	public function test_with_header_style_class_injects_and_replaces() {
		// Package header part as copied into a DB part: header
		// group without any is-style-header-* class.
		$part = "<!-- wp:saas/announcement-bar {\"text\":\"Free shipping\"} /-->\n\n"
			. "<!-- wp:group {\"align\":\"full\",\"className\":\"saas-site-header owner-keep\",\"layout\":{\"type\":\"constrained\"}} -->\n"
			. "<div class=\"wp-block-group alignfull saas-site-header owner-keep has-background\"><!-- wp:group {\"className\":\"saas-header-main\"} -->\n"
			. "<div class=\"wp-block-group saas-header-main\"><!-- wp:site-title /--></div>\n"
			. "<!-- /wp:group --></div>\n<!-- /wp:group -->\n";
		$out = DemoSitesAdminPage::with_header_style_class( $part, 'header-22' );
		// Block comment className and serialized div both carry it.
		$this->assertSame( 2, substr_count( $out, 'is-style-header-22' ) );
		$this->assertStringContainsString( '"className":"saas-site-header owner-keep is-style-header-22"', $out );
		$this->assertStringContainsString( 'class="wp-block-group alignfull saas-site-header owner-keep has-background is-style-header-22"', $out );
		// Other classes/content preserved; inner group untouched.
		$this->assertStringContainsString( '"className":"saas-header-main"', $out );
		$this->assertStringContainsString( 'wp:site-title', $out );
		// Idempotent, byte-identical.
		$this->assertSame( $out, DemoSitesAdminPage::with_header_style_class( $out, 'header-22' ) );
		// A stale assigned class is replaced, not stacked.
		$swapped = DemoSitesAdminPage::with_header_style_class( $out, 'header-07' );
		$this->assertSame( 2, substr_count( $swapped, 'is-style-header-07' ) );
		$this->assertStringNotContainsString( 'is-style-header-22', $swapped );
		$this->assertSame( $swapped, DemoSitesAdminPage::with_header_style_class( $swapped, 'header-07' ) );
		// Already-correct markup is returned unchanged.
		$correct = str_replace( 'saas-site-header owner-keep', 'saas-site-header is-style-header-22 owner-keep', $part );
		$this->assertSame( $correct, DemoSitesAdminPage::with_header_style_class( $correct, 'header-22' ) );
	}

	public function test_with_header_style_class_fallbacks_are_safe() {
		// No header part / no group / invalid style: unchanged.
		$this->assertSame( '', DemoSitesAdminPage::with_header_style_class( '', 'header-01' ) );
		$no_group = "<!-- wp:paragraph -->\n<p>Hi</p>\n<!-- /wp:paragraph -->\n";
		$this->assertSame( $no_group, DemoSitesAdminPage::with_header_style_class( $no_group, 'header-01' ) );
		$part = "<!-- wp:group {\"className\":\"saas-site-header\"} -->\n<div class=\"wp-block-group saas-site-header\"></div>\n<!-- /wp:group -->\n";
		foreach ( array( '', 'header-00', 'header-51', 'header-1', 'bogus' ) as $bad ) {
			$this->assertSame( $part, DemoSitesAdminPage::with_header_style_class( $part, $bad ), $bad );
		}
		// Generated fallback header (group without saas-site-header
		// or className): first group gains both classes.
		$fallback = "<!-- wp:group {\"align\":\"full\",\"layout\":{\"type\":\"flex\"}} -->\n"
			. "<div class=\"wp-block-group alignfull\"><!-- wp:site-logo {\"width\":140} /--></div>\n<!-- /wp:group -->\n";
		$out = DemoSitesAdminPage::with_header_style_class( $fallback, 'header-50' );
		$this->assertStringContainsString( '"className":"saas-site-header is-style-header-50","align":"full"', $out );
		$this->assertStringContainsString( 'class="wp-block-group alignfull saas-site-header is-style-header-50"', $out );
		$this->assertSame( $out, DemoSitesAdminPage::with_header_style_class( $out, 'header-50' ) );
	}

	public function test_header_style_for_manifest_map_and_bundled_parts() {
		// Manifest wins when valid; map fills in otherwise.
		$this->assertSame( 'header-33', DemoSitesAdminPage::header_style_for( array( 'header_style' => 'header-33' ), 'general-modern' ) );
		$this->assertSame( 'header-01', DemoSitesAdminPage::header_style_for( array( 'header_style' => 'bogus' ), 'general-modern' ) );
		$this->assertSame( 'header-22', DemoSitesAdminPage::header_style_for( null, 'fashion-modern' ) );
		$this->assertSame( '', DemoSitesAdminPage::header_style_for( null, 'no-such-template' ) );
		// Every bundled package header part gains its assigned
		// class on copy (comment + div), idempotently.
		$base     = dirname( __DIR__, 2 ) . '/templates/';
		$registry = json_decode( (string) file_get_contents( $base . 'registry.json' ), true );
		foreach ( $registry['templates'] as $entry ) {
			$slug     = $entry['id'];
			$manifest = json_decode( (string) file_get_contents( $base . $slug . '/manifest.json' ), true );
			$style    = DemoSitesAdminPage::header_style_for( $manifest, $slug );
			$part     = (string) file_get_contents( $base . $slug . '/parts/header.html' );
			$out      = DemoSitesAdminPage::with_header_style_class( $part, $style );
			$this->assertSame( 2, substr_count( $out, 'is-style-' . $style ), $slug );
			$this->assertSame( $out, DemoSitesAdminPage::with_header_style_class( $out, $style ), $slug );
		}
	}

	public function test_preview_image_prefers_screenshot_then_hero() {
		if ( ! defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR' ) ) {
			define( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
		}
		if ( ! defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ) {
			define( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL', 'https://example.test/wp-content/plugins/ecommerce-saas-manager/' );
		}
		$base = dirname( __DIR__, 2 ) . '/templates/';
		foreach ( array( 'general-modern', 'fashion-luxury', 'auto-bold' ) as $slug ) {
			$preview = DemoSitesAdminPage::preview_image_for( $slug );
			$this->assertNotSame( '', $preview, $slug );
			if ( is_file( $base . $slug . '/assets/screenshots/screenshot.png' ) ) {
				$this->assertStringEndsWith( 'templates/' . $slug . '/assets/screenshots/screenshot.png', $preview, $slug );
			} else {
				// No bundled screenshot yet: hero imageUrl fallback.
				$this->assertStringStartsWith( 'https://', $preview, $slug );
			}
		}
		$this->assertSame( '', DemoSitesAdminPage::preview_image_for( 'no-such-template' ) );
	}

	public function test_demo_notice_bar_only_on_demo_sites() {
		// Demo site, frontend: shows.
		$this->assertTrue( DemoSite::notice_bar_should_show( 24, 1, 'fashion-modern', false ) );
		// Real store (no demo marker): never.
		$this->assertFalse( DemoSite::notice_bar_should_show( 23, 1, '', false ) );
		// Main site: never, even with a stray marker.
		$this->assertFalse( DemoSite::notice_bar_should_show( 1, 1, 'fashion-modern', false ) );
		// Admin and customizer/editor screens: never.
		$this->assertFalse( DemoSite::notice_bar_should_show( 24, 1, 'fashion-modern', true ) );
		$this->assertFalse( DemoSite::notice_bar_should_show( 24, 1, 'fashion-modern', false, true ) );

		$html = DemoSite::notice_bar_html( 'fashion-modern', 'https://shopeyai.com/get-started/?template=fashion-modern' );
		$this->assertStringContainsString( 'esm-demo-notice-bar', $html );
		$this->assertStringContainsString( 'Demo template — orders cannot be placed or fulfilled here', $html );
		$this->assertStringContainsString( 'Build website with this template', $html );
		$this->assertStringContainsString( 'href="https://shopeyai.com/get-started/?template=fashion-modern"', $html );
		$this->assertStringContainsString( '.esm-demo-notice-bar{', DemoSite::notice_bar_css() );
	}

	public function test_get_started_preselect_exempt_and_preview_cards() {
		// JS regression guard (no JS harness in this suite): the
		// specialty filter must exempt the wanted/current template,
		// and the picker must render preview cards with demo links.
		$js = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/get-started.js' );
		$this->assertStringContainsString( 't.slug === state.wantedTemplate', $js );
		$this->assertStringContainsString( 't.slug === currentSlug', $js );
		$this->assertStringContainsString( 'data-gs-template-card', $js );
		$this->assertStringContainsString( 'templatePreviewImage', $js );
		$this->assertStringContainsString( 'templateDemoUrl', $js );
		$this->assertStringContainsString( 'target="_blank" rel="noopener">Preview</a>', $js );
		$this->assertStringContainsString( 'Selected ✓', $js );
		$this->assertStringContainsString( "['pizza','indian','nepali']", $js );
	}
}
