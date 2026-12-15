<?php
/**
 * Unit tests for the pure helpers of the release build (bin/release-functions.php).
 *
 * @package KKLPM
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/bin/release-functions.php';

/**
 * Covers file selection, safety net and version checks of the release ZIP.
 */
class KKLPM_Release_Functions_Test extends TestCase {

	/**
	 * Ensure the real .distignore keeps the runtime files and drops the development ones.
	 *
	 * @return void
	 */
	public function test_project_distignore_keeps_runtime_files_and_drops_development_files() {
		$patterns = kklpm_release_parse_distignore( (string) file_get_contents( dirname( __DIR__, 2 ) . '/.distignore' ) );

		foreach ( array( 'kk-landing-pages-manager.php', 'uninstall.php', 'readme.txt', 'LICENSE', 'includes/core/class-kklpm-plugin.php', 'templates/landing-page.php', 'languages/kk-landing-pages-manager.pot' ) as $kept ) {
			$this->assertFalse( kklpm_release_is_excluded( $kept, $patterns ), $kept );
		}

		// Every file the main plugin file loads must ship: an unanchored "utils" once dropped includes/utils/.
		$required = kklpm_release_required_includes( (string) file_get_contents( dirname( __DIR__, 2 ) . '/kk-landing-pages-manager.php' ) );
		$this->assertContains( 'includes/utils/class-kklpm-path-utils.php', $required );
		foreach ( $required as $kept ) {
			$this->assertFalse( kklpm_release_is_excluded( $kept, $patterns ), $kept );
		}

		foreach ( array( 'utils/reload-local-router.ps1', 'utils/README.md', 'tests/unit/KKLPMPathUtilsTest.php', 'bin/build-zip.php','vendor/autoload.php', 'composer.json', 'composer.lock', 'package.json', 'phpstan.neon.dist', '.githooks/pre-commit', '.github/workflows/ci.yml', '.wp-env.inttest.json', 'README.md', 'DOC/Routing.md', 'languages/.gitkeep', 'languages/kk-landing-pages-manager-it_IT.po', 'languages/kk-landing-pages-manager-it_IT.mo', 'languages/kk-landing-pages-manager-it_IT.l10n.php' ) as $dropped ) {
			$this->assertTrue( kklpm_release_is_excluded( $dropped, $patterns ), $dropped );
		}
	}

	/**
	 * Ensure comments and blank lines are ignored and anchored patterns match only from the root.
	 *
	 * @return void
	 */
	public function test_anchored_and_unanchored_patterns() {
		$patterns = kklpm_release_parse_distignore( "# comment\n\n/docs\n*.log\r\ncache\n" );

		$this->assertSame( array( '/docs', '*.log', 'cache' ), $patterns );
		$this->assertTrue( kklpm_release_is_excluded( 'docs/a.md', $patterns ) );
		$this->assertFalse( kklpm_release_is_excluded( 'includes/docs/a.md', $patterns ) );
		$this->assertTrue( kklpm_release_is_excluded( 'includes/debug.log', $patterns ) );
		$this->assertTrue( kklpm_release_is_excluded( 'includes/cache/file.php', $patterns ) );
	}

	/**
	 * Ensure the safety net reports development files even when .distignore would let them through.
	 *
	 * @return void
	 */
	public function test_forbidden_files_safety_net() {
		$files = array( 'kk-landing-pages-manager.php', 'includes/core/class-kklpm-plugin.php', 'tests/bootstrap-unit.php', 'languages/.gitkeep', 'composer.lock', 'CLAUDE.MD', 'vendor/autoload.php', 'phpunit-integration.xml' );

		$this->assertSame(
			array( 'tests/bootstrap-unit.php', 'languages/.gitkeep', 'composer.lock', 'CLAUDE.MD', 'vendor/autoload.php', 'phpunit-integration.xml' ),
			kklpm_release_forbidden_files( $files )
		);
	}

	/**
	 * Ensure missing required files are reported.
	 *
	 * @return void
	 */
	public function test_missing_files() {
		$this->assertSame(
			array( 'LICENSE', 'templates/landing-page.php' ),
			kklpm_release_missing_files( array( 'kk-landing-pages-manager.php', 'uninstall.php', 'readme.txt', 'includes/core/class-kklpm-plugin.php' ) )
		);
	}

	/**
	 * Ensure the files loaded by the main plugin file are read from its require_once lines and become required.
	 *
	 * @return void
	 */
	public function test_required_includes_become_required_files() {
		$main = "<?php\nrequire_once KKLPM_PLUGIN_DIR . 'includes/utils/a.php';\n"
			. "require_once KKLPM_PLUGIN_DIR . \"includes/core/b.php\";\n"
			. "// require_once KKLPM_PLUGIN_DIR . 'includes/commented.php';\n"
			. "require_once ABSPATH . 'wp-admin/includes/plugin.php';\n";

		$this->assertSame( array( 'includes/utils/a.php', 'includes/core/b.php' ), kklpm_release_required_includes( $main ) );

		$base = array( 'kk-landing-pages-manager.php', 'uninstall.php', 'readme.txt', 'LICENSE', 'includes/core/class-kklpm-plugin.php', 'templates/landing-page.php' );

		$this->assertSame(
			array( 'includes/utils/a.php' ),
			kklpm_release_missing_files( array_merge( $base, array( 'includes/core/b.php' ) ), array( 'includes/utils/a.php', 'includes/core/b.php' ) )
		);
	}

	/**
	 * Ensure the versions of the four sources are read and compared.
	 *
	 * @return void
	 */
	public function test_versions_are_read_and_must_agree() {
		$main   = "<?php\n/**\n * Plugin Name: X\n * Version:     1.2.3\n */\ndefine( 'KKLPM_VERSION', '1.2.3' );\n";
		$readme = "=== X ===\nStable tag: 1.2.3\n";

		$versions = kklpm_release_versions( $main, $readme, "1.2.3\n" );
		$this->assertSame( array( 'VERSION.txt' => '1.2.3', 'plugin header' => '1.2.3', 'KKLPM_VERSION' => '1.2.3', 'readme.txt Stable tag' => '1.2.3' ), $versions );
		$this->assertTrue( kklpm_release_versions_agree( $versions ) );

		$this->assertFalse( kklpm_release_versions_agree( kklpm_release_versions( $main, "Stable tag: 1.2.4\n", '1.2.3' ) ) );
		$this->assertFalse( kklpm_release_versions_agree( kklpm_release_versions( '', '', '' ) ) );
	}
}
