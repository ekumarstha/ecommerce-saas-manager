<?php
/**
 * Unit tests for the mu-plugin variation filter/search toolbar
 * (mu-plugins/shopeyai-variation-filter.php) — pure logic,
 * WordPress functions stubbed before including the file.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

class VariationFilterMuPluginTest extends TestCase {

	public static function setUpBeforeClass(): void {
		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', '/tmp/' );
		}
		if ( ! function_exists( 'add_action' ) ) {
			// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- stub.
			function add_action( ...$args ) {}
		}
		require_once dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-variation-filter.php';
	}

	public function test_clean_attribute_filters_keeps_size_and_colour() {
		$clean = shopeyai_vf_clean_attribute_filters(
			array(
				array(
					'key'     => 'pa_size',
					'label'   => 'Size',
					'options' => array(
						array(
							'value' => 'yxxs',
							'label' => 'YXXS',
						),
						array(
							'value' => 'al',
							'label' => 'AL',
						),
					),
				),
				array(
					'key'     => 'pa_colour',
					'label'   => 'Colour',
					'options' => array(
						array(
							'value' => 'red-and-white',
							'label' => 'RED AND WHITE',
						),
					),
				),
			)
		);
		$this->assertCount( 2, $clean );
		$this->assertSame( 'pa_size', $clean[0]['key'] );
		$this->assertSame( 'AL', $clean[0]['options'][1]['label'] );
		$this->assertSame( 'red-and-white', $clean[1]['options'][0]['value'] );
	}

	public function test_clean_attribute_filters_drops_empty_and_duplicates() {
		$clean = shopeyai_vf_clean_attribute_filters(
			array(
				array(
					'key'     => '',
					'label'   => 'No key',
					'options' => array(
						array(
							'value' => 'x',
							'label' => 'X',
						),
					),
				),
				array(
					'key'     => 'pa_size',
					'label'   => 'Size',
					'options' => array(
						array(
							'value' => '',
							'label' => 'Any Size',
						),
						array(
							'value' => 'al',
							'label' => 'AL',
						),
						array(
							'value' => 'al',
							'label' => 'AL again',
						),
						array(
							'value' => 'axl',
							'label' => '',
						),
					),
				),
				array(
					'key'     => 'pa_empty',
					'label'   => 'Empty',
					'options' => array(),
				),
			)
		);
		$this->assertCount( 1, $clean );
		$this->assertSame(
			array(
				array(
					'value' => 'al',
					'label' => 'AL',
				),
				array(
					'value' => 'axl',
					'label' => 'axl',
				),
			),
			$clean[0]['options']
		);
	}

	public function test_load_cap_covers_large_variation_lists() {
		$this->assertGreaterThanOrEqual( 250, SHOPEYAI_VF_LOAD_CAP );
	}

	public function test_no_partial_load_note_is_shown_to_users() {
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/mu-plugins/shopeyai-variation-filter.php' );
		$this->assertStringNotContainsString( 'partialLoad', $source );
		$this->assertStringNotContainsString( 'loaded variations.', $source );
		$this->assertSame( '1.0.1', SHOPEYAI_VF_VERSION );
	}

	public function test_variation_count_parse_takes_last_number() {
		// "1-15 of 55" must read as 55, not 11555 (which wrongly
		// showed the "first 500" note on a 55-variation product).
		$js = shopeyai_vf_js();
		$this->assertStringContainsString( 'numbers[numbers.length - 1]', $js );
		$this->assertStringNotContainsString( "replace(/[^0-9]/g, '')", $js );
		$this->assertStringContainsString( 'total = rows().length', $js );
	}
}
