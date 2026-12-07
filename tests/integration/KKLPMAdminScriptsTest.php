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
	 * In the block editor the meta box script depends on the data and notices packages, which it uses for the notice
	 * about the hidden block content; in the classic editor it loads without them.
	 *
	 * @return void
	 */
	public function test_meta_box_script_depends_on_notices_only_in_block_editor() {
		$module = new KKLPM_Landing_Page_Module();

		set_current_screen( 'page' );
		$screen = get_current_screen();
		// WP_Screen keeps one object per screen id: restore its flag for the tests that follow.
		$was_block_editor = $screen->is_block_editor();

		try {
			$screen->is_block_editor( false );
			$module->enqueue_meta_box_script( 'post.php' );
			$this->assertSame( array(), wp_scripts()->registered['kklpm-landing-meta-box']->deps );

			wp_deregister_script( 'kklpm-landing-meta-box' );
			$screen->is_block_editor( true );
			$module->enqueue_meta_box_script( 'post.php' );
			$this->assertSame( array( 'wp-data', 'wp-notices' ), wp_scripts()->registered['kklpm-landing-meta-box']->deps );
		} finally {
			$screen->is_block_editor( $was_block_editor );
		}
	}

	/**
	 * The router script and style load only on its settings page, whose markup carries the texts and has no inline script.
	 *
	 * @return void
	 */
	public function test_router_script_is_enqueued_only_on_its_page_and_markup_has_no_inline_script() {
		$page = new KKLPM_Domain_Router_Admin_Page();
		set_current_screen( 'dashboard' );
		$page->register_menu();

		$page->enqueue_page_script( 'index.php' );
		$this->assertFalse( wp_script_is( 'kklpm-domain-router-admin', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'kklpm-domain-router-admin', 'enqueued' ) );

		$page->enqueue_page_script( get_plugin_page_hookname( KKLPM_Domain_Router_Admin_Page::PAGE_SLUG, 'options-general.php' ) );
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
	}
}
