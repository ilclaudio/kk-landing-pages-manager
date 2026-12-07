<?php
/**
 * Unit tests for KKLPM_Landing_Templates.
 *
 * @package KKLPM
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers the bundled starter folders and the cleanup of the filtered template list.
 */
class KKLPM_Landing_Templates_Test extends TestCase {

	/**
	 * Every bundled template has its folder with HTML, CSS and JavaScript, and every folder is bundled.
	 *
	 * @return void
	 */
	public function test_bundled_templates_match_their_folders_and_have_three_files() {
		foreach ( KKLPM_Landing_Templates::BUNDLED as $slug ) {
			$code = KKLPM_Landing_Templates::read_folder( KKLPM_Landing_Templates::get_folder( $slug ) );

			$this->assertIsArray( $code, 'Missing or unreadable files in ' . $slug );
			$this->assertSame( array( 'html', 'css', 'js' ), array_keys( $code ) );
			// The body content and the styles stay inside .lp, so the theme header and footer keep their styles.
			$this->assertStringStartsWith( '<div class="lp">', $code['html'], $slug );
			$this->assertStringContainsString( '.lp', $code['css'], $slug );
			$this->assertNotSame( '', trim( $code['js'] ), $slug );
		}

		$folders = array_map( 'basename', glob( dirname( KKLPM_Landing_Templates::get_folder( 'x' ) ) . '/*', GLOB_ONLYDIR ) );
		sort( $folders );
		$bundled = KKLPM_Landing_Templates::BUNDLED;
		sort( $bundled );
		$this->assertSame( $bundled, $folders );
	}

	/**
	 * Bundled templates do not load anything from other sites.
	 *
	 * @return void
	 */
	public function test_bundled_templates_have_no_external_resources() {
		foreach ( KKLPM_Landing_Templates::BUNDLED as $slug ) {
			$code = KKLPM_Landing_Templates::read_folder( KKLPM_Landing_Templates::get_folder( $slug ) );

			$this->assertDoesNotMatchRegularExpression( '#(https?:)?//[a-z0-9.-]+\.[a-z]{2,}#i', implode( "\n", $code ), $slug );
		}
	}

	/**
	 * A folder without one of the three files is not a template.
	 *
	 * @return void
	 */
	public function test_read_folder_requires_all_three_files() {
		$folder = sys_get_temp_dir() . '/kklpm-template-' . uniqid();
		mkdir( $folder );

		try {
			file_put_contents( $folder . '/index.html', '<p>x</p>' );
			file_put_contents( $folder . '/style.css', 'p { color: red; }' );
			$this->assertNull( KKLPM_Landing_Templates::read_folder( $folder ) );

			file_put_contents( $folder . '/script.js', '' );
			$this->assertSame(
				array(
					'html' => '<p>x</p>',
					'css'  => 'p { color: red; }',
					'js'   => '',
				),
				KKLPM_Landing_Templates::read_folder( $folder )
			);
		} finally {
			array_map( 'unlink', glob( $folder . '/*' ) );
			rmdir( $folder );
		}

		$this->assertNull( KKLPM_Landing_Templates::read_folder( $folder ) );
	}

	/**
	 * The filtered list keeps well-formed templates only and fills the optional fields.
	 *
	 * @return void
	 */
	public function test_normalize_keeps_only_well_formed_templates() {
		$this->assertSame( array(), KKLPM_Landing_Templates::normalize( 'not an array' ) );

		$normalized = KKLPM_Landing_Templates::normalize(
			array(
				'valid'        => array(
					'label' => 'Valid',
					'html'  => '<p>x</p>',
					'css'   => array( 'not a string' ),
					'extra' => 'ignored',
				),
				'Bad Slug'     => array( 'label' => 'Bad slug' ),
				0              => array( 'label' => 'Numeric slug' ),
				'no-label'     => array( 'html' => '<p>x</p>' ),
				'empty-label'  => array( 'label' => '  ' ),
				'not-an-array' => 'Label',
			)
		);

		$this->assertSame(
			array(
				'valid' => array(
					'label'       => 'Valid',
					'description' => '',
					'html'        => '<p>x</p>',
					'css'         => '',
					'js'          => '',
				),
			),
			$normalized
		);
	}
}
