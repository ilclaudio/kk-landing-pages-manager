<?php
/**
 * Integration tests for the Landing Pages menu and the landing view of the Pages list.
 *
 * @package KKLPM
 */

/**
 * Verifies the menu, the "Landing pages" view, its query and the "Landing page" state.
 */
class KKLPMLandingPagesAdminTest extends WP_UnitTestCase {

	/**
	 * Slug of the "All landing pages" entry.
	 *
	 * @var string
	 */
	const LIST_SLUG = 'edit.php?post_type=page&kklpm_landing_pages=1';

	/**
	 * Slug of the "New landing page" entry.
	 *
	 * @var string
	 */
	const NEW_SLUG = 'post-new.php?post_type=page&kklpm_landing=1';

	/**
	 * Object under test.
	 *
	 * @var KKLPM_Landing_Pages_Admin
	 */
	protected $admin;

	/**
	 * Sets an Administrator and a fresh admin menu.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->admin = new KKLPM_Landing_Pages_Admin();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'edit-page' );
		$this->reset_menu();
	}

	/**
	 * Restores the request, the menu, the language adapter and the screen.
	 *
	 * @return void
	 */
	public function tear_down() {
		$_GET = array();
		$this->reset_menu();
		remove_all_filters( 'kklpm_language_adapter_priority' );
		KKLPM_Language_Adapter_Resolver::reset();
		KKLPM_Test_Landing_List_Language_Adapter::$translations = array();
		KKLPM_Test_Landing_List_Language_Adapter::$source_pages = array();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * One menu groups Overview, the list, the new landing link and the router with their capabilities.
	 *
	 * @return void
	 */
	public function test_menu_groups_the_list_the_new_landing_link_and_the_router() {
		global $menu, $submenu;

		$this->admin->register_menu();
		( new KKLPM_Domain_Router_Admin_Page() )->register_menu();

		$top = array_values( array_filter( $menu, static fn( $item ) => KKLPM_Landing_Pages_Admin::MENU_SLUG === $item[2] ) );
		$this->assertCount( 1, $top );
		$this->assertSame( 'Landing Pages', $top[0][0] );
		$this->assertSame( 'edit_pages', $top[0][1] );
		$this->assertStringStartsWith( 'data:image/svg+xml;base64,', $top[0][6] );
		$this->assertStringContainsString( '<svg', (string) base64_decode( substr( $top[0][6], 26 ), true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads the menu icon.

		$entries = $submenu[ KKLPM_Landing_Pages_Admin::MENU_SLUG ];
		// The first entry has the slug of the menu, so WordPress keeps it as parent and links the router via admin.php.
		$this->assertSame( array( KKLPM_Landing_Pages_Admin::MENU_SLUG, self::LIST_SLUG, self::NEW_SLUG, KKLPM_Domain_Router_Admin_Page::PAGE_SLUG ), wp_list_pluck( $entries, 2 ) );
		$this->assertSame( admin_url( self::LIST_SLUG ), KKLPM_Landing_Pages_Admin::get_list_url() );
		$this->assertSame( array( 'Overview', 'All landing pages', 'New landing page', 'Landing Domain Router' ), wp_list_pluck( $entries, 0 ) );
		$this->assertSame( array( 'edit_pages', 'edit_pages', 'edit_pages', KKLPM_Domain_Router_Admin_Page::CAPABILITY ), wp_list_pluck( $entries, 1 ) );
		// Moved: no longer under Pages and Settings.
		$this->assertNotContains( self::NEW_SLUG, wp_list_pluck( $submenu['edit.php?post_type=page'] ?? array(), 2 ) );
		$this->assertNotContains( KKLPM_Domain_Router_Admin_Page::PAGE_SLUG, wp_list_pluck( $submenu['options-general.php'] ?? array(), 2 ) );
		$this->assertSame( admin_url( 'admin.php?page=kklpm-domain-router' ), KKLPM_Domain_Router_Admin_Page::get_page_url() );

		// Without the landing capability: the list stays, "New landing page" goes.
		$this->reset_menu();
		$remove_landing = static function ( $caps, $cap ) {
			return 'kklpm_manage_landing_pages' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $remove_landing, 10, 2 );
		try {
			$this->admin->register_menu();
		} finally {
			remove_filter( 'map_meta_cap', $remove_landing, 10 );
		}
		$this->assertSame( array( KKLPM_Landing_Pages_Admin::MENU_SLUG, self::LIST_SLUG ), wp_list_pluck( $submenu[ KKLPM_Landing_Pages_Admin::MENU_SLUG ], 2 ) );
	}

	/**
	 * Overview explains the workflow and shows navigation links only for actions the user can access.
	 *
	 * @return void
	 */
	public function test_overview_explains_the_workflow_and_respects_action_permissions() {
		$list_link   = 'href="' . esc_url( admin_url( self::LIST_SLUG ) ) . '"';
		$new_link    = 'href="' . esc_url( admin_url( self::NEW_SLUG ) ) . '"';
		$router_link = 'href="' . esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url() ) . '"';

		ob_start();
		$this->admin->render_overview();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<h1>KK Landing Pages Manager</h1>', $html );
		$this->assertStringContainsString( 'src="' . esc_url( KKLPM_PLUGIN_URL . 'assets/images/logo.svg' ) . '"', $html );
		$this->assertStringContainsString( 'Version ' . KKLPM_VERSION, $html );
		$this->assertSame( 6, substr_count( $html, '<li class="kklpm-overview__step">' ) );
		$this->assertMatchesRegularExpression( '#<li class="kklpm-overview__step">\s*<span class="dashicons dashicons-admin-page" aria-hidden="true"></span>\s*<p>\s*<strong>Create a page</strong>: Click &quot;New landing page&quot; and enter a title\.\s*</p>#', $html );
		$this->assertStringContainsString( 'DNS, hosting and HTTPS', $html );
		foreach ( array( 'System%20Configuration%20On%20Local.md', 'System%20Configuration%20With%20Xampp.md', 'System%20Configuration%20With%20Apache%20On%20Linux.md', 'Routing.md' ) as $guide ) {
			$this->assertStringContainsString( 'href="' . KKLPM_Landing_Pages_Admin::DOCS_URL . $guide . '" target="_blank" rel="noopener noreferrer"', $html );
		}
		$this->assertStringContainsString( 'href="' . KKLPM_Landing_Pages_Admin::REPO_URL . '/issues" target="_blank"', $html );
		// One link per destination: the E2E navigation clicks "All landing pages" by its name.
		$this->assertSame( 1, substr_count( $html, $list_link ) );
		$this->assertSame( 1, substr_count( $html, $new_link ) );
		$this->assertStringContainsString( 'class="button button-primary" ' . $new_link, $html );
		$this->assertSame( 1, substr_count( $html, $router_link ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		ob_start();
		$this->admin->render_overview();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( $list_link, $html );
		$this->assertStringContainsString( $new_link, $html );
		$this->assertStringNotContainsString( $router_link, $html );

		wp_get_current_user()->add_cap( 'kklpm_manage_landing_pages', false );
		ob_start();
		$this->admin->render_overview();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( $list_link, $html );
		$this->assertStringNotContainsString( $new_link, $html );
		$this->assertStringNotContainsString( $router_link, $html );
	}

	/**
	 * The Overview style loads on its screen only.
	 *
	 * @return void
	 */
	public function test_overview_style_loads_only_on_its_screen() {
		$this->admin->register();
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( $this->admin, 'enqueue_overview_style' ) ) );
		$this->admin->register_menu();

		$this->admin->enqueue_overview_style( 'index.php' );
		$this->assertFalse( wp_style_is( 'kklpm-overview', 'enqueued' ) );

		$this->admin->enqueue_overview_style( 'toplevel_page_' . KKLPM_Landing_Pages_Admin::MENU_SLUG );
		$this->assertTrue( wp_style_is( 'kklpm-overview', 'enqueued' ) );
	}

	/**
	 * The Overview callback refuses users without page editing access.
	 *
	 * @return void
	 */
	public function test_overview_refuses_users_without_page_editing_access() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->expectException( WPDieException::class );
		$this->admin->render_overview();
	}

	/**
	 * The view, its query and the state use the effective flag: explicit, or inherited by a translation never saved.
	 *
	 * @return void
	 */
	public function test_view_query_and_state_follow_the_effective_landing_flag() {
		$landing   = $this->create_page( 'publish', '1' );
		$draft     = $this->create_page( 'draft', '1' );
		$plain     = $this->create_page( 'publish', null );
		$disabled  = $this->create_page( 'publish', '0' );
		$trashed   = $this->create_page( 'trash', '1' );
		$source    = $this->create_page( 'publish', '1' );
		$inherits  = $this->create_page( 'publish', null );
		$opted_out = $this->create_page( 'publish', '0' );

		KKLPM_Test_Landing_List_Language_Adapter::$translations = array(
			$source => array(
				'it' => $inherits,
				'fr' => $opted_out,
			),
		);
		KKLPM_Test_Landing_List_Language_Adapter::$source_pages = array(
			$inherits  => $source,
			$opted_out => $source,
		);
		add_filter( 'kklpm_language_adapter_priority', static fn() => array( 'KKLPM_Test_Landing_List_Language_Adapter' ) );
		KKLPM_Language_Adapter_Resolver::reset();

		$expected = array( $landing, $draft, $source, $inherits );
		sort( $expected );
		$this->assertSame( $expected, KKLPM_Landing_Page_Meta::get_enabled_page_ids() );

		// The view: count and link, current only on its own request.
		$views = $this->admin->add_view( array( 'all' => 'All' ) );
		$this->assertSame( array( 'all', 'kklpm_landing' ), array_keys( $views ) );
		$this->assertStringContainsString( 'href="' . esc_url( admin_url( self::LIST_SLUG ) ) . '"', $views['kklpm_landing'] );
		$this->assertStringContainsString( 'Landing pages <span class="count">(4)</span>', $views['kklpm_landing'] );
		$this->assertStringNotContainsString( 'aria-current', $views['kklpm_landing'] );
		$_GET['kklpm_landing_pages'] = '1';
		$this->assertStringContainsString( 'class="current" aria-current="page"', $this->admin->add_view( array() )['kklpm_landing'] );

		// The main query of the list keeps only the landing pages.
		$this->assertSame( $expected, $this->list_page_ids() );
		unset( $_GET['kklpm_landing_pages'] );
		$all = array( $landing, $draft, $plain, $disabled, $source, $inherits, $opted_out );
		sort( $all );
		$this->assertSame( $all, $this->list_page_ids() );

		// The state next to the title.
		foreach ( $all as $page_id ) {
			$states = $this->admin->add_post_state( array( 'draft' => 'Draft' ), get_post( $page_id ) );
			$label  = in_array( $page_id, $expected, true ) ? array( 'kklpm_landing' => 'Landing page' ) : array();
			$this->assertSame( array_merge( array( 'draft' => 'Draft' ), $label ), $states, 'State of page ' . $page_id );
		}
		$this->assertSame( array(), $this->admin->add_post_state( array(), self::factory()->post->create_and_get() ) );
	}

	/**
	 * Without landing pages the view is hidden, unless it is the current one; only editors of pages get it.
	 *
	 * @return void
	 */
	public function test_view_is_hidden_when_empty_or_not_allowed() {
		$this->create_page( 'publish', null );
		$this->assertSame( array( 'all' => 'All' ), $this->admin->add_view( array( 'all' => 'All' ) ) );

		$_GET['kklpm_landing_pages'] = '1';
		$this->assertStringContainsString( '<span class="count">(0)</span>', $this->admin->add_view( array() )['kklpm_landing'] );
		// An empty result, not every page.
		$this->assertSame( array(), $this->list_page_ids() );

		$this->create_page( 'publish', '1' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( array(), $this->admin->add_view( array() ) );
	}

	/**
	 * Search and filters keep the view; the menu shows where the user is.
	 *
	 * @return void
	 */
	public function test_view_keeps_its_argument_and_the_menu_highlights_its_entries() {
		global $pagenow, $typenow, $submenu, $parent_file;

		$this->assertSame( '', $this->hidden_field( 'page', 'top' ) );
		$this->assertSame( 'edit.php?post_type=page', $this->admin->highlight_parent_file( 'edit.php?post_type=page' ) );

		$_GET['kklpm_landing_pages'] = '1';
		$this->assertSame( '<input type="hidden" name="kklpm_landing_pages" value="1" />', $this->hidden_field( 'page', 'top' ) );
		$this->assertSame( '', $this->hidden_field( 'page', 'bottom' ) );
		$this->assertSame( '', $this->hidden_field( 'post', 'top' ) );

		$saved_pagenow = $pagenow;
		$saved_typenow = $typenow;
		$saved_parent  = $parent_file;
		try {
			$pagenow = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulated admin screen.
			$typenow = 'page'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulated admin screen.
			$this->assertSame( KKLPM_Landing_Pages_Admin::MENU_SLUG, $this->admin->highlight_parent_file( 'edit.php?post_type=page' ) );
			$this->assertSame( self::LIST_SLUG, $this->admin->highlight_submenu_file( 'edit.php?post_type=page' ) );
			// WordPress 7.1 finds the parent again from the post type, after the filter: it must stay Landing Pages.
			$submenu['edit.php?post_type=page'] = array( array( 'All Pages', 'edit_pages', 'edit.php?post_type=page' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulated admin menu.
			$parent_file                        = KKLPM_Landing_Pages_Admin::MENU_SLUG; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulated admin screen.
			$this->assertSame( KKLPM_Landing_Pages_Admin::MENU_SLUG, get_admin_page_parent() );

			$_GET    = array(
				'post_type'     => 'page',
				'kklpm_landing' => '1',
			);
			$pagenow = 'post-new.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulated admin screen.
			$this->assertSame( KKLPM_Landing_Pages_Admin::MENU_SLUG, $this->admin->highlight_parent_file( 'edit.php?post_type=page' ) );
			$this->assertSame( self::NEW_SLUG, $this->admin->highlight_submenu_file( 'post-new.php?post_type=page' ) );

			// Only the exact value opens the view.
			$_GET    = array( 'kklpm_landing_pages' => 'yes' );
			$pagenow = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulated admin screen.
			$this->assertSame( 'edit.php?post_type=page', $this->admin->highlight_parent_file( 'edit.php?post_type=page' ) );
			$this->assertSame( 'edit.php?post_type=page', $this->admin->highlight_submenu_file( 'edit.php?post_type=page' ) );
		} finally {
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the admin screen.
			$pagenow     = $saved_pagenow;
			$typenow     = $saved_typenow;
			$parent_file = $saved_parent;
			// phpcs:enable
		}
	}

	/**
	 * Creates a page with an optional landing flag.
	 *
	 * @param string      $status  Post status.
	 * @param string|null $enabled Value of the flag, or null to leave it unset.
	 * @return int
	 */
	protected function create_page( $status, $enabled ) {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => $status,
			)
		);

		if ( null !== $enabled ) {
			update_post_meta( $page_id, KKLPM_Landing_Page_Meta::ENABLED, $enabled );
		}

		return $page_id;
	}

	/**
	 * IDs returned by the main query of the Pages list, run through the plugin hooks.
	 *
	 * @return int[]
	 */
	protected function list_page_ids() {
		global $wp_the_query;

		$saved        = $wp_the_query;
		$query        = new WP_Query();
		$wp_the_query = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Makes the query the main one, as in edit.php.
		try {
			$ids = $query->query(
				array(
					'post_type'   => 'page',
					'post_status' => 'any',
					'fields'      => 'ids',
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'nopaging'    => true,
				)
			);
		} finally {
			$wp_the_query = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the main query.
		}

		return array_map( 'intval', $ids );
	}

	/**
	 * Output of the hidden field printed in the filters of the list.
	 *
	 * @param string $post_type Post type of the list.
	 * @param string $which     Position of the filters: top or bottom.
	 * @return string
	 */
	protected function hidden_field( $post_type, $which ) {
		ob_start();
		$this->admin->keep_list_arg( $post_type, $which );
		return (string) ob_get_clean();
	}

	/**
	 * Empties the admin menu globals.
	 *
	 * @return void
	 */
	protected function reset_menu() {
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Test reset of the admin menu.
		$GLOBALS['menu']             = array();
		$GLOBALS['submenu']          = array();
		$GLOBALS['admin_page_hooks'] = array();
		$GLOBALS['_wp_real_parent_file'] = array();
		// phpcs:enable
	}
}

/**
 * Test double: an always-active adapter with two languages and configurable translations.
 */
class KKLPM_Test_Landing_List_Language_Adapter implements KKLPM_Language_Adapter_Interface {

	/**
	 * Translations: `[ source_page_id => [ lang => translated_page_id ] ]`.
	 *
	 * @var array<int, array<string, int>>
	 */
	public static $translations = array();

	/**
	 * Sources: `[ translated_page_id => source_page_id ]`.
	 *
	 * @var array<int, int>
	 */
	public static $source_pages = array();

	/**
	 * Always active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return true;
	}

	/**
	 * Not used by these tests.
	 *
	 * @return string|null
	 */
	public function get_current_language() {
		return null;
	}

	/**
	 * Two languages.
	 *
	 * @return string[]
	 */
	public function get_available_languages() {
		return array( 'it', 'fr' );
	}

	/**
	 * Configured translation of a page.
	 *
	 * @param int    $page_id Source page ID.
	 * @param string $lang    Language code.
	 * @return int|null
	 */
	public function get_translated_page_id( $page_id, $lang ) {
		return self::$translations[ $page_id ][ $lang ] ?? null;
	}

	/**
	 * Configured source of a translation.
	 *
	 * @param int $page_id Page ID.
	 * @return int|null
	 */
	public function get_source_page_id( $page_id ) {
		return self::$source_pages[ $page_id ] ?? null;
	}
}
