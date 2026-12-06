<?php
/**
 * Unit test for the direct-access protection of the shipped PHP files.
 *
 * @package KKLPM
 */

use PHPUnit\Framework\TestCase;

/**
 * Ensures every runtime PHP file exits when it is requested directly, outside WordPress.
 */
class KKLPM_Direct_Access_Test extends TestCase {

	/**
	 * Every PHP file of the plugin runtime starts with an ABSPATH (or WP_UNINSTALL_PLUGIN) guard.
	 *
	 * @return void
	 */
	public function test_every_runtime_php_file_has_a_direct_access_guard() {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/kk-landing-pages-manager.php', $root . '/uninstall.php' );

		foreach ( array( 'includes', 'templates' ) as $directory ) {
			$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $directory, FilesystemIterator::SKIP_DOTS ) );

			foreach ( $iterator as $file ) {
				if ( 'php' === $file->getExtension() ) {
					$files[] = $file->getPathname();
				}
			}
		}

		$this->assertGreaterThan( 10, count( $files ) );

		foreach ( $files as $file ) {
			$this->assertMatchesRegularExpression(
				"/defined\\(\\s*'(ABSPATH|WP_UNINSTALL_PLUGIN)'\\s*\\)\\s*\\|\\|\\s*exit;/",
				(string) file_get_contents( $file ),
				'Missing direct-access guard: ' . substr( $file, strlen( $root ) + 1 )
			);
		}
	}
}
