<?php
/**
 * Integration tests for the starter templates and their filters.
 *
 * @package KKLPM
 */

/**
 * Verifies the templates offered by WordPress: the folders scanned (child theme, parent theme, uploads, plugin)
 * and their filter, the translated texts of the official templates, and the kklpm_landing_templates filter.
 */
class KKLPMLandingTemplatesTest extends WP_UnitTestCase {

	/**
	 * Temporary folders created by a test, removed after it.
	 *
	 * @var string[]
	 */
	private $temp_roots = array();

	/**
	 * Removes the temporary folders.
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( $this->temp_roots as $root ) {
			$this->remove_tree( $root );
		}

		$this->temp_roots = array();
		parent::tear_down();
	}

	/**
	 * By default the official templates, with their translated texts and in their order.
	 *
	 * @return void
	 */
	public function test_official_templates_use_their_translated_texts() {
		$templates = KKLPM_Landing_Templates::get_templates();

		$this->assertSame(
			array(
				'simple-cta'            => 'Simple call to action',
				'launch-signup'         => 'Launch with sign-up',
				'plugin-showcase'       => 'Plugin showcase',
				'consultant-quote'      => 'Consultant – request a quote',
				'workshop-registration' => 'Workshop with registration',
				'mobile-link-card'      => 'Mobile link card',
				'thank-you-next-steps'  => 'Thank you – next steps',
			),
			wp_list_pluck( $templates, 'label' )
		);

		foreach ( $templates as $slug => $template ) {
			$this->assertNotSame( '', $template['description'], $slug );
			$this->assertStringStartsWith( '<div class="lp">', $template['html'], $slug );
		}

		$this->assertStringContainsString( 'A complete page', $templates['launch-signup']['description'] );
	}

	/**
	 * Folders scanned, first wins: the child theme, the parent theme, uploads (which survive a theme switch), then
	 * the plugin; each one under kklpm-templates/. A parent theme equal to the child theme is listed once.
	 *
	 * @return void
	 */
	public function test_template_paths_list_theme_uploads_and_plugin() {
		$uploads = wp_upload_dir( null, false );
		$paths   = KKLPM_Landing_Templates::get_template_paths();

		$expected = array_values(
			array_unique(
				array(
					get_stylesheet_directory() . '/kklpm-templates',
					get_template_directory() . '/kklpm-templates',
					$uploads['basedir'] . '/kklpm-templates',
					KKLPM_Landing_Templates::get_bundled_root(),
				)
			)
		);
		$this->assertSame( $expected, $paths );
	}

	/**
	 * A folder of a site replaces an official template with the same slug and keeps its own texts; templates of
	 * the site join the list; the filter of the paths can drop a folder, such as uploads, or add one.
	 *
	 * @return void
	 */
	public function test_site_folders_add_and_replace_templates_through_the_paths_filter() {
		$theme   = $this->make_root();
		$uploads = $this->make_root();

		$this->make_template( $theme, 'launch-signup', array( 'template.json' => '{"label":"Our launch","order":1}' ) );
		$this->make_template( $theme, 'test-thanks' );
		$this->make_template( $uploads, 'test-thanks', array( 'template.json' => '{"label":"Uploads thanks"}' ) );
		$this->make_template( $uploads, 'test-workshop' );

		$paths = static function ( $paths ) use ( $theme, $uploads ) {
			return array( $theme, $uploads, end( $paths ) );
		};
		add_filter( KKLPM_Landing_Templates::PATHS_FILTER, $paths );

		try {
			$templates = KKLPM_Landing_Templates::get_templates();
		} finally {
			remove_filter( KKLPM_Landing_Templates::PATHS_FILTER, $paths );
		}

		// The replacement first (order 1), then the official templates, then the templates without an order.
		$slugs = array_keys( $templates );
		$this->assertSame( array( 'launch-signup', 'simple-cta' ), array_slice( $slugs, 0, 2 ) );
		$this->assertSame( array( 'test-thanks', 'test-workshop' ), array_slice( $slugs, -2 ) );
		$this->assertSame( 'Our launch', $templates['launch-signup']['label'] );
		$this->assertSame( '<p>launch-signup</p>', $templates['launch-signup']['html'] );
		$this->assertSame( 'Test thanks', $templates['test-thanks']['label'] );
		$this->assertSame( '<p>test-thanks</p>', $templates['test-thanks']['html'] );

		// Without uploads: only the theme and the plugin.
		$no_uploads = static function () use ( $theme ) {
			return array( $theme, 'not a path', array( 'x' ), KKLPM_Landing_Templates::get_bundled_root() );
		};
		add_filter( KKLPM_Landing_Templates::PATHS_FILTER, $no_uploads );

		try {
			$slugs = array_keys( KKLPM_Landing_Templates::get_templates() );
			$this->assertSame( 'test-thanks', end( $slugs ) );
			$this->assertNotContains( 'test-workshop', $slugs );
		} finally {
			remove_filter( KKLPM_Landing_Templates::PATHS_FILTER, $no_uploads );
		}
	}

	/**
	 * Themes and plugins can add and remove templates; what they return is cleaned up.
	 *
	 * @return void
	 */
	public function test_filter_adds_and_removes_templates() {
		$change = static function ( $templates ) {
			unset( $templates['simple-cta'] );
			$templates['agency-offer'] = array(
				'label' => 'Agency offer',
				'html'  => '<main>Offer</main>',
			);
			$templates['broken']       = 'not a template';
			return $templates;
		};
		add_filter( KKLPM_Landing_Templates::FILTER, $change );

		try {
			$templates = KKLPM_Landing_Templates::get_templates();
		} finally {
			remove_filter( KKLPM_Landing_Templates::FILTER, $change );
		}

		$this->assertArrayNotHasKey( 'simple-cta', $templates );
		$this->assertArrayNotHasKey( 'broken', $templates );
		$this->assertSame( 'agency-offer', array_key_last( $templates ) );
		$this->assertSame( '<main>Offer</main>', $templates['agency-offer']['html'] );
		$this->assertSame( '', $templates['agency-offer']['css'] );
	}

	/**
	 * Creates an empty temporary root of template folders.
	 *
	 * @return string
	 */
	private function make_root() {
		$root = get_temp_dir() . 'kklpm-templates-' . uniqid( '', true );
		mkdir( $root );
		$this->temp_roots[] = $root;

		return $root;
	}

	/**
	 * Creates a template folder with index.html and the given extra files.
	 *
	 * @param string                $root  Root folder.
	 * @param string                $slug  Folder name.
	 * @param array<string, string> $files Extra files by name.
	 * @return void
	 */
	private function make_template( $root, $slug, $files = array() ) {
		$folder = $root . '/' . $slug;
		mkdir( $folder );
		file_put_contents( $folder . '/index.html', '<p>' . $slug . '</p>' );

		foreach ( $files as $name => $content ) {
			file_put_contents( $folder . '/' . $name, $content );
		}
	}

	/**
	 * Removes a folder and its content.
	 *
	 * @param string $path Folder.
	 * @return void
	 */
	private function remove_tree( $path ) {
		if ( ! is_dir( $path ) ) {
			return;
		}

		foreach ( scandir( $path ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$child = $path . '/' . $entry;
			is_dir( $child ) ? $this->remove_tree( $child ) : unlink( $child );
		}

		rmdir( $path );
	}
}
