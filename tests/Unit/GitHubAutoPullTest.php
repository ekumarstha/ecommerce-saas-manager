<?php
/**
 * GitHub auto-pull deploy (v1.20.247): push to GitHub =
 * deploy, no zip uploads. Live follows main, dev follows
 * dev; Manager installs only a strictly newer version;
 * child themes sync shopeyai-* folders only; token never
 * logged; kill switch + main-site-only + backup/rollback.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Updates\GitHubAutoPull;
use PHPUnit\Framework\TestCase;

class GitHubAutoPullTest extends TestCase {

	private function src( $rel ) {
		return file_get_contents( dirname( __DIR__, 2 ) . '/' . $rel );
	}

	public function test_branch_selection() {
		$this->assertSame( 'main', GitHubAutoPull::branch_for_env( false ) );
		$this->assertSame( 'dev', GitHubAutoPull::branch_for_env( true ) );
		$src = $this->src( 'modules/Updates/GitHubAutoPull.php' );
		$this->assertStringContainsString( 'DevEnvironment::is_dev()', $src );
	}

	public function test_never_downgrade() {
		$this->assertTrue( GitHubAutoPull::is_newer_version( '1.20.247', '1.20.246' ) );
		$this->assertFalse( GitHubAutoPull::is_newer_version( '1.20.246', '1.20.246' ) );
		$this->assertFalse( GitHubAutoPull::is_newer_version( '1.20.245', '1.20.246' ) );
		$this->assertFalse( GitHubAutoPull::is_newer_version( '', '1.20.246' ) );
		$this->assertFalse( GitHubAutoPull::is_newer_version( 'not-a-version', '1.20.246' ) );
		$this->assertFalse( GitHubAutoPull::is_newer_version( '1.20.247; rm -rf', '1.20.246' ) );
	}

	public function test_manager_package_validation() {
		$header = "<?php\n/**\n * Plugin Name: Shopeyai Manager\n * Version: 1.20.247\n * Network: true\n */\n";
		$files  = array( 'ecommerce-saas-manager.php', 'includes/Core/Plugin.php', 'modules/Updates/GitHubAutoPull.php' );
		$ok     = GitHubAutoPull::validate_manager_package( $header, $files, '1.20.246' );
		$this->assertTrue( $ok['ok'] );
		$this->assertSame( '1.20.247', $ok['version'] );

		$same = GitHubAutoPull::validate_manager_package( $header, $files, '1.20.247' );
		$this->assertFalse( $same['ok'], 'same version must not reinstall' );

		$wrong_name = GitHubAutoPull::validate_manager_package(
			str_replace( 'Shopeyai Manager', 'Something Else', $header ),
			$files,
			'1.20.246'
		);
		$this->assertFalse( $wrong_name['ok'] );

		$missing = GitHubAutoPull::validate_manager_package( $header, array( 'ecommerce-saas-manager.php' ), '1.20.246' );
		$this->assertFalse( $missing['ok'] );
	}

	public function test_only_child_themes_sync() {
		$style = "/*\nTheme Name: Book Store Org\nTemplate: saas-storefront\nVersion: 1.0.0\n*/\n";
		$this->assertTrue( GitHubAutoPull::is_syncable_theme( 'shopeyai-book-org', $style ) );
		$this->assertFalse( GitHubAutoPull::is_syncable_theme( 'tools', $style ) );
		$this->assertFalse( GitHubAutoPull::is_syncable_theme( 'assets', $style ) );
		$this->assertFalse( GitHubAutoPull::is_syncable_theme( 'shopeyai-book-org', '' ) );
		$this->assertFalse(
			GitHubAutoPull::is_syncable_theme( 'shopeyai-book-org', str_replace( 'saas-storefront', 'twentytwentyfive', $style ) ),
			'non-Storefront parent must not sync'
		);
		$this->assertFalse( GitHubAutoPull::is_syncable_theme( '../shopeyai-book-org', $style ) );
	}

	public function test_archive_root_and_parse_check() {
		$this->assertSame( 'ekumarstha-ecommerce-saas-manager-abc1234', GitHubAutoPull::archive_root( array( '.', '..', 'ekumarstha-ecommerce-saas-manager-abc1234' ) ) );
		$this->assertSame( '', GitHubAutoPull::archive_root( array( 'a', 'b' ) ) );
		$this->assertSame( '', GitHubAutoPull::php_parse_error( "<?php echo 'ok';" ) );
		$this->assertNotSame( '', GitHubAutoPull::php_parse_error( '<?php function broken( {' ) );
	}

	public function test_safety_wiring() {
		$src = $this->src( 'modules/Updates/GitHubAutoPull.php' );
		// Main site only, kill switch, DISALLOW_FILE_MODS.
		$this->assertStringContainsString( 'is_main_site()', $src );
		$this->assertStringContainsString( "defined( 'SHOPEYAI_AUTO_PULL' )", $src );
		$this->assertStringContainsString( "defined( 'DISALLOW_FILE_MODS' )", $src );
		// Token from constant or settings, Bearer header, never logged.
		$this->assertStringContainsString( 'SHOPEYAI_GITHUB_TOKEN', $src );
		$this->assertStringContainsString( "'Bearer ' . \$token", $src );
		$this->assertStringNotContainsString( 'log_result( $token', $src );
		// Hourly cron + manual pull + rollback + backups.
		$this->assertStringContainsString( "wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'esm_15min', self::CRON_HOOK )", $src );
		$this->assertStringContainsString( 'function rollback_manager()', $src );
		$this->assertStringContainsString( 'backup-manager-', $src );
		$this->assertStringContainsString( 'allowedthemes', $src );
		// Registered from Plugin init.
		$plugin = $this->src( 'includes/Core/Plugin.php' );
		$this->assertStringContainsString( 'new GitHubAutoPull()', $plugin );
		$this->assertStringContainsString( '$github_auto_pull->register()', $plugin );
	}
}
