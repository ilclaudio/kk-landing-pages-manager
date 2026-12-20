<?php
/**
 * Integration tests for the admin scripts of the meta box and the Domain Router page.
 *
 * @package KKLPM
 */

/**
 * Verifies that admin JavaScript is enqueued only where it is needed and never printed inline.
 */
class KKLPMAdminScriptsTest extends WP_UnitTestCase {

	/**
	 * Packages the meta box script needs in the block editor only: the editor stores, read to update the notice in
	 * the box, and the API fetch package, whose middleware sees whether the save of the meta boxes succeeded. The
	 * notices package is no longer used.
	 *
	 * @var string[]
	 */
	const BLOCK_EDITOR_DEPENDENCIES = array( 'wp-api-fetch', 'wp-data' );

	/**
	 * Log in an administrator and start from a clean script queue.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		KKLPM_Domain_Map_Repository::create_table();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_dequeue_script( 'kklpm-landing-meta-box' );
		wp_deregister_script( 'kklpm-landing-meta-box' );
		wp_dequeue_script( 'kklpm-domain-router-admin' );
		wp_dequeue_style( 'kklpm-domain-router-admin' );
	}

	/**
	 * Restore the global admin state.
	 *
	 * @return void
	 */
	public function tear_down() {
		global $wpdb;
		$wpdb->delete( KKLPM_Domain_Map_Repository::get_table_name(), array( 'value' => '/kklpm-admin-scripts' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Test cleanup of the plugin table.
		wp_dequeue_script( 'kklpm-landing-meta-box' );
		wp_deregister_script( 'kklpm-landing-meta-box' );
		wp_dequeue_script( 'kklpm-domain-router-admin' );
		wp_dequeue_style( 'kklpm-domain-router-admin' );
		set_current_screen( 'front' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * The meta box script loads on the page editor and not on the post editor.
	 *
	 * @return void
	 */
	public function test_meta_box_script_is_enqueued_only_on_page_editor() {
		$module = new KKLPM_Landing_Page_Module();

		set_current_screen( 'post' );
		$module->enqueue_meta_box_script( 'post.php' );
		$this->assertFalse( wp_script_is( 'kklpm-landing-meta-box', 'enqueued' ) );

		set_current_screen( 'page' );
		$module->enqueue_meta_box_script( 'edit.php' );
		$this->assertFalse( wp_script_is( 'kklpm-landing-meta-box', 'enqueued' ) );

		$module->enqueue_meta_box_script( 'post.php' );
		$this->assertTrue( wp_script_is( 'kklpm-landing-meta-box', 'enqueued' ) );
	}

	/**
	 * In the block editor the meta box script depends on the data and API fetch packages, which it uses to update the
	 * notice in the box and to follow the save of the meta boxes; in the classic editor it loads without them. In both editors it announces the notice through wp-a11y
	 * when Landing Page is enabled, and never uses the notices store of the block editor.
	 *
	 * @return void
	 */
	public function test_meta_box_script_depends_on_data_only_in_block_editor() {
		$module = new KKLPM_Landing_Page_Module();

		set_current_screen( 'page' );
		$screen = get_current_screen();
		// WP_Screen keeps one object per screen id: restore its flag for the tests that follow.
		$was_block_editor = $screen->is_block_editor();

		try {
			$screen->is_block_editor( false );
			$module->enqueue_meta_box_script( 'post.php' );
			$this->assertSame( array(), array_intersect( self::BLOCK_EDITOR_DEPENDENCIES, $this->meta_box_dependencies() ) );
			$this->assertContains( 'wp-a11y', $this->meta_box_dependencies() );
			$this->assertNotContains( 'wp-notices', $this->meta_box_dependencies() );

			wp_deregister_script( 'kklpm-landing-meta-box' );
			$screen->is_block_editor( true );
			$module->enqueue_meta_box_script( 'post.php' );
			$this->assertSame( self::BLOCK_EDITOR_DEPENDENCIES, array_values( array_intersect( $this->meta_box_dependencies(), self::BLOCK_EDITOR_DEPENDENCIES ) ) );
			$this->assertContains( 'wp-a11y', $this->meta_box_dependencies() );
			$this->assertNotContains( 'wp-notices', $this->meta_box_dependencies() );
		} finally {
			$screen->is_block_editor( $was_block_editor );
		}
	}

	/**
	 * Users who can write raw code get the code editor of WordPress on the three fields, with lint on JavaScript
	 * only (HTMLHint rejects a body fragment, CSSLint rejects valid modern CSS); without unfiltered_html, or with syntax highlighting disabled in the
	 * profile, the fields stay plain textareas.
	 *
	 * @return void
	 */
	public function test_meta_box_script_sets_up_code_editors_only_for_raw_code_authors() {
		$module = new KKLPM_Landing_Page_Module();
		set_current_screen( 'page' );

		$module->enqueue_meta_box_script( 'post.php' );
		$this->assertContains( 'code-editor', $this->meta_box_dependencies() );
		$editors = $this->inline_data( 'kklpmCodeEditors' );
		$this->assertSame( array( 'html', 'css', 'js' ), array_keys( $editors ) );
		$this->assertSame( 'htmlmixed', $editors['html']['codemirror']['mode'] );
		$this->assertSame( 'text/css', $editors['css']['codemirror']['mode'] );
		$this->assertSame( 'javascript', $editors['js']['codemirror']['mode'] );
		foreach ( array( 'html' => false, 'css' => false, 'js' => true ) as $field => $lint ) {
			$this->assertSame( $lint, $editors[ $field ]['codemirror']['lint'], 'Lint of ' . $field );
			$this->assertSame( $lint, in_array( 'CodeMirror-lint-markers', $editors[ $field ]['codemirror']['gutters'], true ), 'Lint gutter of ' . $field );
		}

		// Syntax highlighting disabled in the profile.
		wp_deregister_script( 'kklpm-landing-meta-box' );
		update_user_meta( get_current_user_id(), 'syntax_highlighting', 'false' );
		$module->enqueue_meta_box_script( 'post.php' );
		$this->assertNotContains( 'code-editor', $this->meta_box_dependencies() );
		$this->assertSame( array(), $this->inline_data( 'kklpmCodeEditors' ) );
		// The starter templates work with plain fields too.
		$this->assertArrayHasKey( 'launch-signup', $this->inline_data( 'kklpmLandingTemplates' ) );

		// Without unfiltered_html: an Editor on a site that disallows it is simulated by removing the capability.
		wp_deregister_script( 'kklpm-landing-meta-box' );
		update_user_meta( get_current_user_id(), 'syntax_highlighting', 'true' );
		$remove_unfiltered = static function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $remove_unfiltered, 10, 2 );
		try {
			$module->enqueue_meta_box_script( 'post.php' );
		} finally {
			remove_filter( 'map_meta_cap', $remove_unfiltered, 10 );
		}
		$this->assertTrue( wp_script_is( 'kklpm-landing-meta-box', 'enqueued' ) );
		$this->assertNotContains( 'code-editor', $this->meta_box_dependencies() );
		$this->assertSame( array(), $this->inline_data( 'kklpmCodeEditors' ) );
		$this->assertSame( array(), $this->inline_data( 'kklpmLandingTemplates' ) );
	}

	/**
	 * The code of the starter templates reaches the meta box script as JSON, only the fields it inserts.
	 *
	 * @return void
	 */
	public function test_meta_box_script_receives_starter_template_code() {
		set_current_screen( 'page' );
		( new KKLPM_Landing_Page_Module() )->enqueue_meta_box_script( 'post.php' );

		$templates = $this->inline_data( 'kklpmLandingTemplates' );
		$this->assertSame( array( 'simple-cta', 'launch-signup' ), array_slice( array_keys( $templates ), 0, 2 ) );
		$this->assertSame( array( 'html', 'css', 'js' ), array_keys( $templates['launch-signup'] ) );
		$this->assertStringStartsWith( '<div class="lp">', $templates['launch-signup']['html'] );
	}

	/**
	 * Dependencies of the registered meta box script.
	 *
	 * @return string[]
	 */
	protected function meta_box_dependencies() {
		return wp_scripts()->registered['kklpm-landing-meta-box']->deps;
	}

	/**
	 * Data passed to the meta box script as window.<name> before it, decoded; empty when not printed.
	 *
	 * @param string $name Global variable name.
	 * @return array<string, array<string, mixed>>
	 */
	protected function inline_data( $name ) {
		$before = wp_scripts()->get_data( 'kklpm-landing-meta-box', 'before' );

		foreach ( is_array( $before ) ? $before : array() as $script ) {
			if ( preg_match( '/^window\.' . preg_quote( $name, '/' ) . ' = (.*);$/s', (string) $script, $matches ) ) {
				return json_decode( $matches[1], true );
			}
		}

		return array();
	}

	/**
	 * The router script and style load only on its settings page, whose markup carries the texts and has no inline script.
	 *
	 * @return void
	 */
	public function test_router_script_is_enqueued_only_on_its_page_and_markup_has_no_inline_script() {
		$page = new KKLPM_Domain_Router_Admin_Page();
		set_current_screen( 'dashboard' );
		( new KKLPM_Landing_Pages_Admin() )->register_menu();
		$page->register_menu();

		$page->enqueue_page_script( 'index.php' );
		$this->assertFalse( wp_script_is( 'kklpm-domain-router-admin', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'kklpm-domain-router-admin', 'enqueued' ) );

		$page->enqueue_page_script( get_plugin_page_hookname( KKLPM_Domain_Router_Admin_Page::PAGE_SLUG, KKLPM_Landing_Pages_Admin::MENU_SLUG ) );
		$this->assertTrue( wp_script_is( 'kklpm-domain-router-admin', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'kklpm-domain-router-admin', 'enqueued' ) );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/kklpm-admin-scripts',
				'page_id' => self::factory()->post->create( array( 'post_type' => 'page' ) ),
				'active'  => 1,
			)
		);

		ob_start();
		$page->render_page();
		$markup = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<script', $markup );
		$this->assertStringContainsString( 'data-placeholder="/promo"', $markup );
		$this->assertStringContainsString( 'data-hint="', $markup );
		$this->assertStringContainsString( 'data-copied-label="Copied!"', $markup );
		$this->assertStringContainsString( 'data-copy-failed-label="Copy failed"', $markup );
	}
}
