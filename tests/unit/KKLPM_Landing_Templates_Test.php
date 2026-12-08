<?php
/**
 * Unit tests for KKLPM_Landing_Templates.
 *
 * @package KKLPM
 */

use PHPUnit\Framework\TestCase;

/**
 * Covers the bundled starter folders, the discovery of template folders, their metadata, their order and the
 * cleanup of the filtered template list. Paths of the theme and of uploads, the filters and the translated texts
 * need WordPress: see tests/integration/KKLPMLandingTemplatesTest.php.
 */
class KKLPM_Landing_Templates_Test extends TestCase {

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
	protected function tearDown(): void {
		foreach ( $this->temp_roots as $root ) {
			$this->remove_tree( $root );
		}

		$this->temp_roots = array();
		parent::tearDown();
	}

	/**
	 * Every bundled folder is a template: body content and styles inside .lp, metadata with a label and an order.
	 *
	 * @return void
	 */
	public function test_bundled_folders_are_complete_templates() {
		$root    = KKLPM_Landing_Templates::get_bundled_root();
		$folders = KKLPM_Landing_Templates::find_folders( array( $root ) );

		$this->assertSame( array( 'consultant-quote', 'launch-signup', 'mobile-link-card', 'plugin-showcase', 'simple-cta', 'thank-you-next-steps', 'workshop-registration' ), array_keys( $folders ) );

		foreach ( $folders as $slug => $folder ) {
			$code = KKLPM_Landing_Templates::read_folder( $folder );
			$meta = KKLPM_Landing_Templates::read_metadata( $folder );

			$this->assertIsArray( $code, 'Missing or unreadable files in ' . $slug );
			// The body content and the styles stay inside .lp, so the theme header and footer keep their styles.
			$this->assertStringStartsWith( '<div class="lp">', $code['html'], $slug );
			$this->assertStringContainsString( '.lp', $code['css'], $slug );
			$this->assertNotSame( '', $meta['label'] ?? '', $slug );
			$this->assertIsInt( $meta['order'] ?? null, $slug );
		}
	}

	/**
	 * Shown on its own (body > .lp), a template has no browser margin around it; templates with a full background
	 * fill the window. Inside the theme header and footer .lp is not a child of body, and neither rule applies.
	 *
	 * @return void
	 */
	public function test_bundled_templates_fill_the_page_only_when_shown_on_their_own() {
		$full_background = array( 'mobile-link-card', 'simple-cta', 'thank-you-next-steps' );

		foreach ( KKLPM_Landing_Templates::find_folders( array( KKLPM_Landing_Templates::get_bundled_root() ) ) as $slug => $folder ) {
			$css = KKLPM_Landing_Templates::read_folder( $folder )['css'];

			$this->assertMatchesRegularExpression( '/body:has\(> \.lp\)\s*\{\s*margin:\s*0;\s*\}/', $css, $slug );
			$fills = 1 === preg_match( '/body:has\(> \.lp\) > \.lp\s*\{[^}]*min-height:\s*100vh;/', $css );
			$this->assertSame( in_array( $slug, $full_background, true ), $fills, 'Full height of ' . $slug );
			// Never on .lp itself: inside the theme the page would grow past its footer.
			$this->assertDoesNotMatchRegularExpression( '/(^|\})\s*\.lp\s*\{[^}]*min-height/', $css, $slug );
		}
	}

	/**
	 * Bundled templates are examples: no form that looks like it sends something, and every placeholder link (#)
	 * comes with a comment, on the line before, that says what to put there.
	 *
	 * @return void
	 */
	public function test_bundled_templates_mark_their_placeholder_links_and_have_no_forms() {
		foreach ( KKLPM_Landing_Templates::find_folders( array( KKLPM_Landing_Templates::get_bundled_root() ) ) as $slug => $folder ) {
			$code  = KKLPM_Landing_Templates::read_folder( $folder );
			$lines = preg_split( '/\R/', $code['html'] );

			$this->assertDoesNotMatchRegularExpression( '/<form\b/i', $code['html'], $slug );

			foreach ( $lines as $index => $line ) {
				if ( false === strpos( $line, 'href="#"' ) ) {
					continue;
				}

				$this->assertGreaterThan( 0, $index, $slug );
				$this->assertMatchesRegularExpression( '/<!--\s*Replace\b/', $lines[ $index - 1 ], $slug . ', line ' . ( $index + 1 ) );
			}
		}
	}

	/**
	 * Bundled templates do not load anything from other sites.
	 *
	 * @return void
	 */
	public function test_bundled_templates_have_no_external_resources() {
		foreach ( KKLPM_Landing_Templates::find_folders( array( KKLPM_Landing_Templates::get_bundled_root() ) ) as $slug => $folder ) {
			$code = KKLPM_Landing_Templates::read_folder( $folder );

			$this->assertDoesNotMatchRegularExpression( '#(https?:)?//[a-z0-9.-]+\.[a-z]{2,}#i', implode( "\n", $code ), $slug );
		}
	}

	/**
	 * A folder is a template with index.html; the styles and the script are optional and default to empty code.
	 *
	 * @return void
	 */
	public function test_read_folder_needs_only_the_html() {
		$folder = $this->make_template( $this->make_root(), 'demo', array( 'style.css' => 'p { color: red; }' ) );
		unlink( $folder . '/index.html' );
		$this->assertNull( KKLPM_Landing_Templates::read_folder( $folder ) );

		file_put_contents( $folder . '/index.html', '<p>x</p>' );
		$this->assertSame(
			array(
				'html' => '<p>x</p>',
				'css'  => 'p { color: red; }',
				'js'   => '',
			),
			KKLPM_Landing_Templates::read_folder( $folder )
		);

		$this->assertNull( KKLPM_Landing_Templates::read_folder( $folder . '/missing' ) );
	}

	/**
	 * The folders of the roots, by slug: the first root wins for a slug, folders with an invalid slug or without
	 * index.html are skipped (they do not hide a template of a later root), missing roots are ignored.
	 *
	 * @return void
	 */
	public function test_find_folders_gives_precedence_to_the_first_root() {
		$first  = $this->make_root();
		$second = $this->make_root();

		$this->make_template( $first, 'shared' );
		$this->make_template( $first, 'Bad Slug' );
		mkdir( $first . '/no-html' );
		$this->make_template( $second, 'shared' );
		$this->make_template( $second, 'no-html' );
		$this->make_template( $second, 'only-second' );
		file_put_contents( $second . '/not-a-folder', 'x' );

		$folders = KKLPM_Landing_Templates::find_folders( array( $first, $first . '/missing-root', $second ) );

		$this->assertSame(
			array(
				'shared'      => $first . '/shared',
				'no-html'     => $second . '/no-html',
				'only-second' => $second . '/only-second',
			),
			$folders
		);
	}

	/**
	 * Metadata are optional: label, description and order of the right type are kept, anything else is dropped;
	 * missing or invalid JSON gives no metadata, never an error.
	 *
	 * @return void
	 */
	public function test_read_metadata_keeps_valid_fields_only() {
		$root = $this->make_root();

		$valid = $this->make_template( $root, 'valid', array( 'template.json' => '{"label":"Thank you page","description":"After a sign-up.","order":30,"extra":true}' ) );
		$this->assertSame(
			array(
				'label'       => 'Thank you page',
				'description' => 'After a sign-up.',
				'order'       => 30,
			),
			KKLPM_Landing_Templates::read_metadata( $valid )
		);

		$typed = $this->make_template( $root, 'typed', array( 'template.json' => '{"label":"  ","description":["x"],"order":"5"}' ) );
		$this->assertSame( array(), KKLPM_Landing_Templates::read_metadata( $typed ) );

		$broken = $this->make_template( $root, 'broken', array( 'template.json' => '{"label": "unclosed' ) );
		$this->assertSame( array(), KKLPM_Landing_Templates::read_metadata( $broken ) );

		$list = $this->make_template( $root, 'list', array( 'template.json' => '["label"]' ) );
		$this->assertSame( array(), KKLPM_Landing_Templates::read_metadata( $list ) );

		$this->assertSame( array(), KKLPM_Landing_Templates::read_metadata( $this->make_template( $root, 'none' ) ) );
	}

	/**
	 * Without a label, the slug is made readable.
	 *
	 * @return void
	 */
	public function test_label_from_slug() {
		$this->assertSame( 'Thank you', KKLPM_Landing_Templates::label_from_slug( 'thank-you' ) );
		$this->assertSame( 'Link in bio', KKLPM_Landing_Templates::label_from_slug( 'link_in_bio' ) );
		$this->assertSame( 'Event 2027', KKLPM_Landing_Templates::label_from_slug( 'event--2027' ) );
	}

	/**
	 * Templates are sorted by order, then by label; templates without an order come last. The translated texts of
	 * the official templates win over their metadata, only for the folders of the plugin: a template of the theme
	 * that replaces an official one keeps its own texts.
	 *
	 * @return void
	 */
	public function test_build_sorts_templates_and_prefers_official_texts() {
		$official = $this->make_root();
		$theme    = $this->make_root();

		$this->make_template( $official, 'blank', array( 'template.json' => '{"label":"Blank (JSON)","order":10}' ) );
		$this->make_template( $official, 'launch', array( 'template.json' => '{"label":"Launch (JSON)","description":"JSON text.","order":20}' ) );
		$this->make_template( $theme, 'launch', array( 'template.json' => '{"label":"Our launch","order":5}' ) );
		$this->make_template( $theme, 'zeta-page' );
		$this->make_template( $theme, 'alpha-page' );
		$this->make_template( $theme, 'middle', array( 'template.json' => '{"label":"Middle","description":"Theme text.","order":15}' ) );

		$texts = array(
			'blank'  => array(
				'label'       => 'Blank (PHP)',
				'description' => 'PHP text.',
			),
			'launch' => array(
				'label'       => 'Launch (PHP)',
				'description' => 'PHP text.',
			),
		);

		$templates = KKLPM_Landing_Templates::build(
			KKLPM_Landing_Templates::find_folders( array( $theme, $official ) ),
			$texts,
			$official
		);

		$this->assertSame( array( 'launch', 'blank', 'middle', 'alpha-page', 'zeta-page' ), array_keys( $templates ) );
		$this->assertSame( 'Our launch', $templates['launch']['label'] );
		$this->assertSame( '', $templates['launch']['description'] );
		$this->assertSame( 'Blank (PHP)', $templates['blank']['label'] );
		$this->assertSame( 'PHP text.', $templates['blank']['description'] );
		$this->assertSame( 'Theme text.', $templates['middle']['description'] );
		$this->assertSame( 'Alpha page', $templates['alpha-page']['label'] );
		$this->assertSame( array( 'label', 'description', 'html', 'css', 'js' ), array_keys( $templates['zeta-page'] ) );
		$this->assertSame( '<p>zeta-page</p>', $templates['zeta-page']['html'] );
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

	/**
	 * Creates an empty temporary root of template folders.
	 *
	 * @return string
	 */
	private function make_root() {
		$root = sys_get_temp_dir() . '/kklpm-templates-' . uniqid( '', true );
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
	 * @return string The folder.
	 */
	private function make_template( $root, $slug, $files = array() ) {
		$folder = $root . '/' . $slug;
		mkdir( $folder );
		file_put_contents( $folder . '/index.html', '<p>' . $slug . '</p>' );

		foreach ( $files as $name => $content ) {
			file_put_contents( $folder . '/' . $name, $content );
		}

		return $folder;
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
