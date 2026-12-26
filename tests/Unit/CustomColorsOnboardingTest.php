<?php
namespace EcommerceSaasManager\Tests\Unit;
use PHPUnit\Framework\TestCase;
class CustomColorsOnboardingTest extends TestCase {
	public function test_custom_primary_secondary_flow() {
		$root = dirname( __DIR__, 2 );
		$ui = file_get_contents( $root . '/modules/OwnerAuth/GetStartedShortcode.php' );
		$this->assertStringContainsString( 'value="custom"', $ui );
		$this->assertStringContainsString( 'Primary color', $ui );
		$this->assertStringContainsString( 'Secondary color', $ui );
		$this->assertStringContainsString( 'type="color"', $ui );
		$patterns = file_get_contents( $root . '/modules/Design/ColorPatterns.php' );
		$this->assertStringContainsString( "'primary' => \$primary, 'secondary' => \$secondary", $patterns );
		$prov = file_get_contents( $root . '/modules/Provisioning/StoreSetupTrait.php' );
		$this->assertStringContainsString( 'custom_palette_entries( $custom_primary, $custom_secondary )', $prov );
		$this->assertStringContainsString( 'ecommerce_saas_manager_custom_colors', $prov );
		$this->assertStringContainsString( 'function luminance', $patterns );
		$this->assertStringContainsString( 'luminance( $secondary ) > 0.65', $patterns );
	}
}
