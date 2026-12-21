<?php
/**
 * Integration tests for Landing Pages > Settings.
 *
 * @package KKLPM
 */

/**
 * Covers menu entry, permissions, saving, the effect on the updater, the filters, the Caching section and the links
 * to the screen.
 */
class KKLPMSettingsPageTest extends WP_UnitTestCase {

	/**
	 * Prepares an administrator and a clean setting.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_site_option( KKLPM_Settings_Page::UPDATES_OPTION );
		delete_option( KKLPM_Settings_Page::CACHING_OPTION );
		delete_site_transient( KKLPM_GitHub_Updater::CACHE_KEY );
		// The repository mounted in the test container is a Git working copy: treat it as an installed copy.
		add_filter( 'kklpm_is_vcs_checkout', '__return_false' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
		$_POST = array();
		$_GET  = array();
	}

	/**
	 * Restores the state.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'kklpm_is_vcs_checkout', '__return_false' );
		delete_site_option( KKLPM_Settings_Page::UPDATES_OPTION );
		delete_option( KKLPM_Settings_Page::CACHING_OPTION );
		delete_site_transient( KKLPM_GitHub_Updater::CACHE_KEY );
		delete_site_transient( 'update_plugins' );
		$_POST = array();
		$_GET  = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * A settings page whose redirect is recorded instead of sent.
	 *
	 * @return KKLPM_Settings_Page
	 */
	protected function recording_page() {
		return new class() extends KKLPM_Settings_Page {
			/**
			 * Destination of the last redirect.
			 *
			 * @var string
			 */
			public $redirected_to = '';

			/**
			 * Records the destination.
			 *
			 * @param string $url Destination.
			 * @return void
			 */
			protected function redirect( $url ) {
				$this->redirected_to = $url;
			}
		};
	}

	/**
	 * Submits the form with the given checkbox state.
	 *
	 * @param KKLPM_Settings_Page $page    Page.
	 * @param bool                $checked Whether the checkbox is sent.
	 * @return void
	 */
	protected function submit( $page, $checked ) {
		$_POST = array( KKLPM_Settings_Page::NONCE_NAME => wp_create_nonce( KKLPM_Settings_Page::SAVE_ACTION ) );
		if ( $checked ) {
			$_POST['kklpm_github_updates'] = '1';
		}
		$page->handle_save();
	}

	/**
	 * Submits the Caching form with the given checkbox state.
	 *
	 * @param KKLPM_Settings_Page $page    Page.
	 * @param bool                $checked Whether the checkbox is sent.
	 * @return void
	 */
	protected function submit_caching( $page, $checked ) {
		$_POST = array( KKLPM_Settings_Page::CACHING_NONCE_NAME => wp_create_nonce( KKLPM_Settings_Page::CACHING_SAVE_ACTION ) );
		if ( $checked ) {
			$_POST['kklpm_allow_mapped_caching'] = '1';
		}
		$page->handle_save_caching();
	}

	/**
	 * Logs in an editor who may also manage the Domain Router, but not update plugins.
	 *
	 * @return void
	 */
	protected function log_in_router_manager() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$user->add_cap( KKLPM_Settings_Page::CACHING_CAPABILITY );
		wp_set_current_user( $user->ID );
	}

	/**
	 * Renders the screen.
	 *
	 * @return string
	 */
	protected function render() {
		ob_start();
		( new KKLPM_Settings_Page() )->render_page();
		return (string) ob_get_clean();
	}

	/**
	 * The screen closes the Landing Pages menu and needs the capability to update plugins.
	 *
	 * @return void
	 */
	public function test_menu_entry_follows_the_landing_pages_menu() {
		global $submenu;

		$page = new KKLPM_Settings_Page();
		$page->register();
		$this->assertSame( 11, has_action( 'admin_menu', array( $page, 'register_menu' ) ) );
		$this->assertSame( 10, has_action( 'admin_post_' . KKLPM_Settings_Page::SAVE_ACTION, array( $page, 'handle_save' ) ) );

		( new KKLPM_Landing_Pages_Admin() )->register_menu();
		( new KKLPM_Domain_Router_Admin_Page() )->register_menu();
		$page->register_menu();

		$entries = $submenu[ KKLPM_Landing_Pages_Admin::MENU_SLUG ];
		$last    = end( $entries );
		$this->assertSame( array( 'Settings', 'update_plugins', KKLPM_Settings_Page::PAGE_SLUG ), array_slice( $last, 0, 3 ) );
	}

	/**
	 * The check is on by default; the screen explains what GitHub receives.
	 *
	 * @return void
	 */
	public function test_check_is_on_by_default_and_the_screen_explains_it() {
		$this->assertTrue( KKLPM_Settings_Page::is_updates_enabled() );

		$html = $this->render();

		$this->assertMatchesRegularExpression( '#<input type="checkbox" name="kklpm_github_updates" id="kklpm-github-updates" value="1"[^>]*checked#', $html );
		$this->assertStringContainsString( 'GitHub receives the IP address of the server and the plugin version, not the address of the site.', $html );
		$this->assertStringContainsString( 'name="' . KKLPM_Settings_Page::NONCE_NAME . '"', $html );
		$this->assertStringNotContainsString( 'Settings saved.', $html );
		$this->assertStringNotContainsString( 'Git working copy', $html );
	}

	/**
	 * On a Git working copy the screen says that WordPress offers no updates.
	 *
	 * @return void
	 */
	public function test_screen_notes_a_git_working_copy() {
		remove_filter( 'kklpm_is_vcs_checkout', '__return_false' );
		add_filter( 'kklpm_is_vcs_checkout', '__return_true' );

		$this->assertStringContainsString( 'The plugin folder is a Git working copy, so WordPress offers no updates for it', $this->render() );

		remove_filter( 'kklpm_is_vcs_checkout', '__return_true' );
	}

	/**
	 * Turning the check off stops every request to GitHub and removes a pending update notice; turning it on again
	 * lets the next check ask GitHub.
	 *
	 * @return void
	 */
	public function test_turning_the_check_off_stops_requests_and_clears_pending_notices() {
		$plugin = plugin_basename( KKLPM_PLUGIN_FILE );
		set_site_transient( KKLPM_GitHub_Updater::CACHE_KEY, array( 'version' => '9.0.0', 'package' => 'x' ), HOUR_IN_SECONDS );
		set_site_transient(
			'update_plugins',
			(object) array(
				'last_checked' => time(),
				'response'     => array( $plugin => (object) array( 'new_version' => '9.0.0' ) ),
				'no_update'    => array(),
			)
		);

		$page = $this->recording_page();
		$this->submit( $page, false );

		$this->assertSame( '0', get_site_option( KKLPM_Settings_Page::UPDATES_OPTION ) );
		$this->assertFalse( KKLPM_Settings_Page::is_updates_enabled() );
		$this->assertFalse( get_site_transient( KKLPM_GitHub_Updater::CACHE_KEY ) );
		$this->assertArrayNotHasKey( $plugin, get_site_transient( 'update_plugins' )->response );
		$this->assertSame( KKLPM_Settings_Page::get_page_url( array( 'settings-updated' => '1' ) ), $page->redirected_to );

		// No request at all while the check is off.
		$requests = 0;
		$count    = static function () use ( &$requests ) {
			++$requests;
			return new WP_Error( 'http_request_failed', 'Blocked.' );
		};
		add_filter( 'pre_http_request', $count );
		$updater = new KKLPM_GitHub_Updater();
		$this->assertFalse( $updater->filter_update( false, array(), $plugin ) );
		$this->assertFalse( $updater->filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'kk-landing-pages-manager' ) ) );
		$this->assertSame( 0, $requests );

		// On again: the next check asks GitHub.
		$this->submit( $this->recording_page(), true );
		$this->assertSame( '1', get_site_option( KKLPM_Settings_Page::UPDATES_OPTION ) );
		( new KKLPM_GitHub_Updater() )->filter_update( false, array(), $plugin );
		remove_filter( 'pre_http_request', $count );
		$this->assertSame( 1, $requests );

		$_GET = array( 'settings-updated' => '1' );
		$this->assertStringContainsString( 'Settings saved.', $this->render() );
	}

	/**
	 * Saving needs a valid nonce and the capability to update plugins.
	 *
	 * @return void
	 */
	public function test_saving_needs_a_valid_nonce_and_the_capability() {
		$_POST = array( KKLPM_Settings_Page::NONCE_NAME => 'invalid' );
		try {
			$this->recording_page()->handle_save();
			$this->fail( 'An invalid nonce was accepted.' );
		} catch ( WPDieException $exception ) {
			$this->assertFalse( get_site_option( KKLPM_Settings_Page::UPDATES_OPTION ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( WPDieException::class );
		$this->submit( $this->recording_page(), false );
	}

	/**
	 * Editors cannot open the screen.
	 *
	 * @return void
	 */
	public function test_screen_refuses_users_who_cannot_update_plugins() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		// The refusal comes before any output: no buffer to open.
		$this->expectException( WPDieException::class );
		( new KKLPM_Settings_Page() )->render_page();
	}

	/**
	 * A filter that forces the check disables the checkbox, says why, and saving keeps the stored value.
	 *
	 * @return void
	 */
	public function test_filter_overrides_the_setting_and_saving_keeps_the_stored_value() {
		add_filter( 'kklpm_github_updates_enabled', '__return_false' );

		try {
			$this->assertFalse( KKLPM_Settings_Page::is_updates_enabled() );
			$html = $this->render();
			$this->assertMatchesRegularExpression( '#id="kklpm-github-updates"[^>]*disabled#', $html );
			$this->assertStringContainsString( 'kklpm_github_updates_enabled filter', $html );

			// The disabled checkbox is not sent: the stored "on" stays.
			$this->submit( $this->recording_page(), false );
			$this->assertSame( '1', get_site_option( KKLPM_Settings_Page::UPDATES_OPTION ) );
		} finally {
			remove_filter( 'kklpm_github_updates_enabled', '__return_false' );
		}
	}

	/**
	 * Overview links to the screen for users who can open it.
	 *
	 * @return void
	 */
	public function test_overview_links_to_the_screen() {
		$link = 'href="' . esc_url( KKLPM_Settings_Page::get_page_url() ) . '"';

		ob_start();
		( new KKLPM_Landing_Pages_Admin() )->render_overview();
		$this->assertStringContainsString( 'class="button" ' . $link . '>Settings</a>', (string) ob_get_clean() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		ob_start();
		( new KKLPM_Landing_Pages_Admin() )->render_overview();
		$this->assertStringNotContainsString( $link, (string) ob_get_clean() );
	}

	/**
	 * The plugin row shows "Overview | Settings" before the core links, each for users who can open it.
	 *
	 * @return void
	 */
	public function test_plugin_row_shows_overview_and_settings_before_the_core_links() {
		$overview = '<a href="' . esc_url( admin_url( 'admin.php?page=' . KKLPM_Landing_Pages_Admin::MENU_SLUG ) ) . '">Overview</a>';
		$settings = '<a href="' . esc_url( KKLPM_Settings_Page::get_page_url() ) . '">Settings</a>';
		$core     = array( 'deactivate' => '<a href="#">Deactivate</a>' );

		$this->assertSame( array( $overview, $settings, 'deactivate' => '<a href="#">Deactivate</a>' ), ( new KKLPM_Plugin() )->add_plugin_action_links( $core ) );

		// Editors open Overview but not Settings.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( array( $overview, 'deactivate' => '<a href="#">Deactivate</a>' ), ( new KKLPM_Plugin() )->add_plugin_action_links( $core ) );

		// Users who cannot edit pages get only the core links.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( $core, ( new KKLPM_Plugin() )->add_plugin_action_links( $core ) );
	}

	/**
	 * Caching plugins are asked not to store mapped addresses until someone allows it; saving stores the choice.
	 *
	 * @return void
	 */
	public function test_mapped_caching_is_off_by_default_and_saving_stores_the_choice() {
		$this->assertFalse( KKLPM_Settings_Page::is_mapped_caching_allowed() );

		$html = $this->render();
		$this->assertMatchesRegularExpression( '#<input type="checkbox" name="kklpm_allow_mapped_caching" id="kklpm-allow-mapped-caching" value="1" aria-describedby="kklpm-allow-mapped-caching-description" />#', $html );
		$this->assertStringContainsString( 'Allow caching plugins to store mapped addresses', $html );
		$this->assertStringContainsString( 'the plugin asks caching plugins, servers and CDNs not to store landing pages', $html );
		$this->assertStringContainsString( 'name="' . KKLPM_Settings_Page::CACHING_NONCE_NAME . '"', $html );

		$page = $this->recording_page();
		$this->submit_caching( $page, true );
		$this->assertSame( '1', get_option( KKLPM_Settings_Page::CACHING_OPTION ) );
		$this->assertTrue( KKLPM_Settings_Page::is_mapped_caching_allowed() );
		$this->assertSame( KKLPM_Settings_Page::get_page_url( array( 'settings-updated' => '1' ) ), $page->redirected_to );

		$this->submit_caching( $this->recording_page(), false );
		$this->assertSame( '0', get_option( KKLPM_Settings_Page::CACHING_OPTION ) );
		$this->assertFalse( KKLPM_Settings_Page::is_mapped_caching_allowed() );
	}

	/**
	 * Who manages the Domain Router without updating plugins opens the screen, its menu entry and links, and sees
	 * only the Caching section; the Updates form refuses them.
	 *
	 * @return void
	 */
	public function test_router_manager_sees_only_the_caching_section() {
		global $submenu;

		$this->log_in_router_manager();
		$this->assertTrue( KKLPM_Settings_Page::can_access() );

		$html = $this->render();
		$this->assertStringContainsString( 'id="kklpm-allow-mapped-caching"', $html );
		$this->assertStringNotContainsString( 'kklpm-github-updates', $html );
		$this->assertStringNotContainsString( 'name="' . KKLPM_Settings_Page::NONCE_NAME . '"', $html );

		( new KKLPM_Landing_Pages_Admin() )->register_menu();
		( new KKLPM_Settings_Page() )->register_menu();
		$entries = $submenu[ KKLPM_Landing_Pages_Admin::MENU_SLUG ];
		$last    = end( $entries );
		$this->assertSame( array( 'Settings', KKLPM_Settings_Page::CACHING_CAPABILITY, KKLPM_Settings_Page::PAGE_SLUG ), array_slice( $last, 0, 3 ) );

		$settings = '<a href="' . esc_url( KKLPM_Settings_Page::get_page_url() ) . '">Settings</a>';
		$this->assertContains( $settings, ( new KKLPM_Plugin() )->add_plugin_action_links( array() ) );

		$this->expectException( WPDieException::class );
		$this->submit( $this->recording_page(), false );
	}

	/**
	 * Saving the Caching section needs a valid nonce and the Domain Router capability.
	 *
	 * @return void
	 */
	public function test_saving_caching_needs_a_valid_nonce_and_the_router_capability() {
		$_POST = array(
			KKLPM_Settings_Page::CACHING_NONCE_NAME => 'invalid',
			'kklpm_allow_mapped_caching'            => '1',
		);
		try {
			$this->recording_page()->handle_save_caching();
			$this->fail( 'An invalid nonce was accepted.' );
		} catch ( WPDieException $exception ) {
			$this->assertFalse( get_option( KKLPM_Settings_Page::CACHING_OPTION ) );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( WPDieException::class );
		$this->submit_caching( $this->recording_page(), true );
	}

	/**
	 * A filter that forces the Caching value disables the checkbox, says why, and saving keeps the stored value.
	 *
	 * @return void
	 */
	public function test_filter_overrides_mapped_caching_and_saving_keeps_the_stored_value() {
		add_filter( 'kklpm_allow_mapped_caching', '__return_true' );

		try {
			$this->assertTrue( KKLPM_Settings_Page::is_mapped_caching_allowed() );
			$html = $this->render();
			$this->assertMatchesRegularExpression( '#id="kklpm-allow-mapped-caching"[^>]*checked[^>]*disabled#', $html );
			$this->assertStringContainsString( 'kklpm_allow_mapped_caching filter', $html );

			// The disabled checkbox is not sent: the stored "off" stays.
			$this->submit_caching( $this->recording_page(), false );
			$this->assertFalse( KKLPM_Settings_Page::is_mapped_caching_option_enabled() );
		} finally {
			remove_filter( 'kklpm_allow_mapped_caching', '__return_true' );
		}
	}

	/**
	 * A settings page that clears the given purger and records the redirect.
	 *
	 * @param KKLPM_Page_Cache_Purger $purger Purger with fake plugins.
	 * @return KKLPM_Settings_Page
	 */
	protected function clearing_page( KKLPM_Page_Cache_Purger $purger ) {
		return new class( $purger ) extends KKLPM_Settings_Page {
			/**
			 * Destination of the last redirect.
			 *
			 * @var string
			 */
			public $redirected_to = '';

			/**
			 * Purger used by the page.
			 *
			 * @var KKLPM_Page_Cache_Purger
			 */
			protected $purger;

			/**
			 * Keeps the purger.
			 *
			 * @param KKLPM_Page_Cache_Purger $purger Purger.
			 */
			public function __construct( KKLPM_Page_Cache_Purger $purger ) {
				$this->purger = $purger;
			}

			/**
			 * Returns the fake purger.
			 *
			 * @return KKLPM_Page_Cache_Purger
			 */
			protected function get_purger() {
				return $this->purger;
			}

			/**
			 * Records the destination.
			 *
			 * @param string $url Destination.
			 * @return void
			 */
			protected function redirect( $url ) {
				$this->redirected_to = $url;
			}
		};
	}

	/**
	 * Submits the form that clears the caching plugins and renders the screen it redirects to.
	 *
	 * @param KKLPM_Settings_Page $page Page from clearing_page().
	 * @return string
	 */
	protected function clear_caches_and_render( $page ) {
		$_POST = array( KKLPM_Settings_Page::CLEAR_CACHE_NONCE_NAME => wp_create_nonce( KKLPM_Settings_Page::CLEAR_CACHE_ACTION ) );
		$page->handle_clear_caches();

		$query = (string) wp_parse_url( $page->redirected_to, PHP_URL_QUERY );
		parse_str( $query, $_GET );

		ob_start();
		$page->render_page();
		return (string) ob_get_clean();
	}

	/**
	 * The button clears the plugins found, mapped addresses included, and the notice names them.
	 *
	 * @return void
	 */
	public function test_clearing_caches_reports_the_cleared_plugins() {
		$this->log_in_router_manager();
		$urls = array();
		add_action( 'kklpm_test_settings_purge_all', '__return_true' );
		add_action(
			'kklpm_purge_page_cache',
			static function ( $purged_urls ) use ( &$urls ) {
				$urls = $purged_urls;
			}
		);
		KKLPM_Domain_Map_Repository::create_table();
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.org',
				'page_id' => self::factory()->post->create( array( 'post_type' => 'page' ) ),
				'active'  => 0,
			)
		);
		$page = $this->clearing_page(
			new KKLPM_Page_Cache_Purger(
				array(
					'fake-cache' => array(
						'name'      => 'Fake Cache',
						'purge_all' => array( 'action' => 'kklpm_test_settings_purge_all' ),
					),
				)
			)
		);

		$html = $this->clear_caches_and_render( $page );

		$this->assertSame( 'fake-cache', $_GET[ KKLPM_Settings_Page::CACHES_CLEARED_ARG ] );
		$this->assertStringContainsString( 'Cache cleared: Fake Cache.', $html );
		$this->assertStringContainsString( 'Caching plugins found: Fake Cache.', $html );
		$this->assertContains( 'http://promo.example.org/', $urls );
	}

	/**
	 * Without supported plugins the screen says so before and after clicking the button.
	 *
	 * @return void
	 */
	public function test_clearing_caches_without_plugins_says_none_was_found() {
		$html = $this->clear_caches_and_render( $this->clearing_page( new KKLPM_Page_Cache_Purger( array() ) ) );

		$this->assertSame( 'none', $_GET[ KKLPM_Settings_Page::CACHES_CLEARED_ARG ] );
		$this->assertStringContainsString( 'Clear caching plugins', $html );
		$this->assertStringContainsString( 'No supported caching plugin found on this site.', $html );
		$this->assertStringContainsString( 'No supported caching plugin was found, so no cache was cleared.', $html );
	}

	/**
	 * Clearing needs a valid nonce and the Domain Router capability.
	 *
	 * @return void
	 */
	public function test_clearing_caches_needs_a_valid_nonce_and_the_router_capability() {
		$cleared = 0;
		add_action(
			'kklpm_test_settings_purge_all',
			static function () use ( &$cleared ) {
				++$cleared;
			}
		);
		$page = $this->clearing_page(
			new KKLPM_Page_Cache_Purger(
				array(
					'fake-cache' => array(
						'name'      => 'Fake Cache',
						'purge_all' => array( 'action' => 'kklpm_test_settings_purge_all' ),
					),
				)
			)
		);

		$_POST = array( KKLPM_Settings_Page::CLEAR_CACHE_NONCE_NAME => 'invalid' );
		try {
			$page->handle_clear_caches();
			$this->fail( 'An invalid nonce was accepted.' );
		} catch ( WPDieException $exception ) {
			$this->assertSame( 0, $cleared );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_POST = array( KKLPM_Settings_Page::CLEAR_CACHE_NONCE_NAME => wp_create_nonce( KKLPM_Settings_Page::CLEAR_CACHE_ACTION ) );
		try {
			$page->handle_clear_caches();
			$this->fail( 'A user without the router capability cleared the caches.' );
		} catch ( WPDieException $exception ) {
			$this->assertSame( 0, $cleared );
		}
	}
}
