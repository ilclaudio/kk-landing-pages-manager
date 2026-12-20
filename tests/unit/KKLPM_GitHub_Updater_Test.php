<?php
/**
 * Unit tests for the pure parsers of KKLPM_GitHub_Updater.
 *
 * @package KKLPM
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers the validation of a GitHub release and the reading of the plugin header.
 */
class KKLPM_GitHub_Updater_Test extends TestCase {

	/**
	 * A valid release of the repository, as returned by the GitHub API.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 * @return array<string, mixed>
	 */
	protected function release( array $overrides = array() ) {
		return array_merge(
			array(
				'tag_name'     => 'v1.0.3',
				'draft'        => false,
				'prerelease'   => false,
				'html_url'     => 'https://github.com/ilclaudio/kk-landing-pages-manager/releases/tag/v1.0.3',
				'published_at' => '2027-01-10T10:00:00Z',
				'body'         => "Fixes.\n\n- One",
				'assets'       => array(
					array(
						'name'                 => 'Other.zip',
						'state'                => 'uploaded',
						'browser_download_url' => 'https://github.com/ilclaudio/kk-landing-pages-manager/releases/download/v1.0.3/Other.zip',
					),
					array(
						'name'                 => 'kk-landing-pages-manager-1.0.3.zip',
						'state'                => 'uploaded',
						'browser_download_url' => 'https://github.com/ilclaudio/kk-landing-pages-manager/releases/download/v1.0.3/kk-landing-pages-manager-1.0.3.zip',
					),
				),
			),
			$overrides
		);
	}

	/**
	 * A published release with the expected ZIP gives version, tag, package, page, notes and date.
	 *
	 * @return void
	 */
	public function test_parse_release_reads_a_valid_release() {
		$this->assertSame(
			array(
				'version'   => '1.0.3',
				'tag'       => 'v1.0.3',
				'package'   => 'https://github.com/ilclaudio/kk-landing-pages-manager/releases/download/v1.0.3/kk-landing-pages-manager-1.0.3.zip',
				'url'       => 'https://github.com/ilclaudio/kk-landing-pages-manager/releases/tag/v1.0.3',
				'notes'     => "Fixes.\n\n- One",
				'published' => '2027-01-10T10:00:00Z',
			),
			KKLPM_GitHub_Updater::parse_release( $this->release() )
		);

		// A tag without "v" is accepted too.
		$release = $this->release(
			array(
				'tag_name' => '1.0.3',
				'html_url' => 'https://github.com/ilclaudio/kk-landing-pages-manager/releases/tag/1.0.3',
			)
		);
		$release['assets'][1]['browser_download_url'] = 'https://github.com/ilclaudio/kk-landing-pages-manager/releases/download/1.0.3/kk-landing-pages-manager-1.0.3.zip';
		$this->assertSame( '1.0.3', KKLPM_GitHub_Updater::parse_release( $release )['version'] );
	}

	/**
	 * Drafts, pre-releases, unexpected tags and pages of other repositories are rejected.
	 *
	 * @return void
	 */
	public function test_parse_release_rejects_drafts_prereleases_and_unexpected_values() {
		$this->assertNull( KKLPM_GitHub_Updater::parse_release( 'not an array' ) );
		$this->assertNull( KKLPM_GitHub_Updater::parse_release( $this->release( array( 'draft' => true ) ) ) );
		$this->assertNull( KKLPM_GitHub_Updater::parse_release( $this->release( array( 'prerelease' => true ) ) ) );

		foreach ( array( 'v1.0', 'v1.0.3-beta', 'latest', '../v1.0.3', array( 'v1.0.3' ) ) as $tag ) {
			$message = var_export( $tag, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Assertion message.
			$this->assertNull( KKLPM_GitHub_Updater::parse_release( $this->release( array( 'tag_name' => $tag ) ) ), $message );
		}

		$this->assertNull( KKLPM_GitHub_Updater::parse_release( $this->release( array( 'html_url' => 'https://github.com/someone/else/releases/tag/v1.0.3' ) ) ) );
	}

	/**
	 * Only the ZIP of this repository with the expected name, fully uploaded, is accepted as package.
	 *
	 * @return void
	 */
	public function test_parse_release_requires_the_expected_zip_of_the_repository() {
		$this->assertNull( KKLPM_GitHub_Updater::parse_release( $this->release( array( 'assets' => array() ) ) ) );

		$release = $this->release();
		$release['assets'][1]['name'] = 'kk-landing-pages-manager-1.0.2.zip';
		$this->assertNull( KKLPM_GitHub_Updater::parse_release( $release ) );

		$release = $this->release();
		$release['assets'][1]['state'] = 'starter';
		$this->assertNull( KKLPM_GitHub_Updater::parse_release( $release ) );

		$release = $this->release();
		$release['assets'][1]['browser_download_url'] = 'https://example.com/kk-landing-pages-manager-1.0.3.zip';
		$this->assertNull( KKLPM_GitHub_Updater::parse_release( $release ) );

		$release = $this->release();
		$release['assets'][1]['browser_download_url'] = 'https://github.com/someone/else/releases/download/v1.0.3/kk-landing-pages-manager-1.0.3.zip';
		$this->assertNull( KKLPM_GitHub_Updater::parse_release( $release ) );
	}

	/**
	 * Missing notes or date become empty strings.
	 *
	 * @return void
	 */
	public function test_parse_release_defaults_missing_notes_and_date() {
		$release = $this->release();
		unset( $release['body'], $release['published_at'] );

		$parsed = KKLPM_GitHub_Updater::parse_release( $release );

		$this->assertSame( '', $parsed['notes'] );
		$this->assertSame( '', $parsed['published'] );
	}

	/**
	 * The header of the main plugin file gives version and requirements, as get_file_data() reads them.
	 *
	 * @return void
	 */
	public function test_parse_plugin_header_reads_version_and_requirements() {
		$contents = "<?php\n/**\n * Plugin Name: KK Landing Pages Manager\n * Requires at least: 7.1\n * Requires PHP:      8.3\n * Version:     1.0.3\n */\n";

		$this->assertSame(
			array(
				'version'      => '1.0.3',
				'requires'     => '7.1',
				'requires_php' => '8.3',
			),
			KKLPM_GitHub_Updater::parse_plugin_header( $contents )
		);

		$this->assertSame(
			array(
				'version'      => '',
				'requires'     => '',
				'requires_php' => '',
			),
			KKLPM_GitHub_Updater::parse_plugin_header( 'no header here' )
		);
	}
}

