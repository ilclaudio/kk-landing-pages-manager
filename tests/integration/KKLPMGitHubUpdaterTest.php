<?php
/**
 * Integration tests for the GitHub updater, with simulated HTTP answers.
 *
 * @package KKLPM
 */

/**
 * Covers new and equal versions, errors, rate limits, invalid answers, cache, "Check again", the User-Agent,
 * the "View details" window and the plugin folder.
 */
class KKLPMGitHubUpdaterTest extends WP_UnitTestCase {

	/**
	 * Updater under test.
	 *
	 * @var KKLPM_GitHub_Updater
	 */
	protected $updater;

	/**
	 * Requests sent during the test: URL and arguments.
	 *
	 * @var array<int, array{url: string, args: array<string, mixed>}>
	 */
	protected $requests = array();

	/**
	 * Simulated answers by URL: a response array or a WP_Error.
	 *
	 * @var array<string, array<string, mixed>|WP_Error>
	 */
	protected $answers = array();

	/**
	 * Installs the HTTP simulation and an administrator.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_site_transient( KKLPM_GitHub_Updater::CACHE_KEY );
		$this->updater  = new KKLPM_GitHub_Updater();
		$this->requests = array();
		$this->answers  = array();
		add_filter( 'pre_http_request', array( $this, 'simulate_http' ), 10, 3 );
		// The repository mounted in the test container is a Git working copy: treat it as an installed copy.
		add_filter( 'kklpm_is_vcs_checkout', '__return_false' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	/**
	 * Removes the simulation and the cache.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'simulate_http' ), 10 );
		remove_filter( 'kklpm_is_vcs_checkout', '__return_false' );
		delete_site_transient( KKLPM_GitHub_Updater::CACHE_KEY );
		unset( $_GET['force-check'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Answers the requests with the simulated responses and records them.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt Value of other filters.
	 * @param array<string, mixed>                $args    Request arguments.
	 * @param string                              $url     Request URL.
	 * @return array<string, mixed>|WP_Error
	 */
	public function simulate_http( $preempt, $args, $url ) {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
		);

		return $this->answers[ $url ] ?? new WP_Error( 'http_request_failed', 'No simulated answer.' );
	}

	/**
	 * Builds a simulated HTTP response.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Body.
	 * @return array<string, mixed>
	 */
	protected function response( $code, $body ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Simulates a published release and, optionally, the header of the main file at its tag.
	 *
	 * @param string      $version        Release version.
	 * @param string|null $header_version Version stated by the header at the tag; null for no header answer.
	 * @param string      $body           Release notes.
	 * @return void
	 */
	protected function publish_release( $version, $header_version = null, $body = 'Notes.' ) {
		$tag     = 'v' . $version;
		$name    = 'kk-landing-pages-manager-' . $version . '.zip';
		$release = array(
			'tag_name'     => $tag,
			'draft'        => false,
			'prerelease'   => false,
			'html_url'     => KKLPM_GitHub_Updater::REPO_URL . '/releases/tag/' . $tag,
			'published_at' => '2027-01-10T10:00:00Z',
			'body'         => $body,
			'assets'       => array(
				array(
					'name'                 => $name,
					'state'                => 'uploaded',
					'browser_download_url' => KKLPM_GitHub_Updater::REPO_URL . '/releases/download/' . $tag . '/' . $name,
				),
			),
		);

		$this->answers[ KKLPM_GitHub_Updater::API_URL ] = $this->response( 200, (string) wp_json_encode( $release ) );

		if ( null !== $header_version ) {
			$this->answers[ KKLPM_GitHub_Updater::RAW_URL . $tag . '/kk-landing-pages-manager.php' ] = $this->response(
				200,
				"<?php\n/**\n * Plugin Name: KK Landing Pages Manager\n * Requires at least: 7.2\n * Requires PHP:      8.4\n * Version:     {$header_version}\n */\n"
			);
		}
	}

	/**
	 * Calls the update filter as wp_update_plugins() does for this plugin.
	 *
	 * @param KKLPM_GitHub_Updater|null $updater Updater; the one of the test by default.
	 * @return array<string, mixed>|false
	 */
	protected function check( $updater = null ) {
		return ( $updater ?? $this->updater )->filter_update( false, array( 'Version' => KKLPM_VERSION ), plugin_basename( KKLPM_PLUGIN_FILE ) );
	}

	/**
	 * The updater answers on the core filters of the update cycle.
	 *
	 * @return void
	 */
	public function test_register_hooks_the_update_filters() {
		$this->updater->register();

		$this->assertNotFalse( has_filter( 'update_plugins_github.com', array( $this->updater, 'filter_update' ) ) );
		$this->assertNotFalse( has_filter( 'plugins_api', array( $this->updater, 'filter_plugins_api' ) ) );
		$this->assertNotFalse( has_filter( 'http_request_args', array( $this->updater, 'filter_http_request_args' ) ) );
		$this->assertNotFalse( has_filter( 'upgrader_source_selection', array( $this->updater, 'keep_plugin_folder' ) ) );
	}

	/**
	 * A newer release becomes an update with the attached ZIP and the requirements stated at its tag.
	 *
	 * @return void
	 */
	public function test_newer_release_offers_the_attached_zip_with_its_requirements() {
		$this->publish_release( '9.0.0', '9.0.0' );

		$this->assertSame(
			array(
				'slug'         => 'kk-landing-pages-manager',
				'version'      => '9.0.0',
				'url'          => KKLPM_GitHub_Updater::REPO_URL . '/releases/tag/v9.0.0',
				'package'      => KKLPM_GitHub_Updater::REPO_URL . '/releases/download/v9.0.0/kk-landing-pages-manager-9.0.0.zip',
				'requires'     => '7.2',
				'requires_php' => '8.4',
			),
			$this->check()
		);
		$this->assertCount( 2, $this->requests );

		// The core turns it into an update of this plugin.
		$this->updater->register();
		$plugin_data = get_plugin_data( KKLPM_PLUGIN_FILE, false, false );
		$this->assertSame( '9.0.0', apply_filters( 'update_plugins_github.com', false, $plugin_data, plugin_basename( KKLPM_PLUGIN_FILE ), array() )['version'] );
	}

	/**
	 * The release of the installed version is not an update and needs no second request.
	 *
	 * @return void
	 */
	public function test_release_of_the_installed_version_needs_no_requirements_request() {
		$this->publish_release( KKLPM_VERSION );

		$update = $this->check();

		$this->assertSame( KKLPM_VERSION, $update['version'] );
		$this->assertArrayNotHasKey( 'requires', $update );
		$this->assertCount( 1, $this->requests );
	}

	/**
	 * Network errors, rate limits and invalid answers show no update and are not cached.
	 *
	 * @return void
	 */
	public function test_errors_rate_limits_and_invalid_answers_show_no_update_and_are_not_cached() {
		$answers = array(
			'network error'       => new WP_Error( 'http_request_failed', 'Timeout.' ),
			'rate limit'          => $this->response( 403, '{"message":"API rate limit exceeded"}' ),
			'too many requests'   => $this->response( 429, '' ),
			'not json'            => $this->response( 200, '<html>' ),
			'no release'          => $this->response( 404, '{"message":"Not Found"}' ),
			'draft'               => $this->response( 200, '{"tag_name":"v9.0.0","draft":true}' ),
		);

		foreach ( $answers as $label => $answer ) {
			$this->answers[ KKLPM_GitHub_Updater::API_URL ] = $answer;

			$this->assertFalse( $this->check( new KKLPM_GitHub_Updater() ), $label );
			$this->assertFalse( get_site_transient( KKLPM_GitHub_Updater::CACHE_KEY ), $label );
		}

		// A newer release whose header is missing or states another version is not offered either.
		$this->publish_release( '9.0.0' );
		$this->assertFalse( $this->check( new KKLPM_GitHub_Updater() ) );
		$this->publish_release( '9.0.0', '8.0.0' );
		$this->assertFalse( $this->check( new KKLPM_GitHub_Updater() ) );
		$this->assertFalse( get_site_transient( KKLPM_GitHub_Updater::CACHE_KEY ) );
	}

	/**
	 * A valid answer is cached for 12 hours; "Check again" on Dashboard > Updates asks GitHub again.
	 *
	 * @return void
	 */
	public function test_valid_answer_is_cached_and_check_again_skips_the_cache() {
		$this->publish_release( '9.0.0', '9.0.0' );
		$this->check();
		$this->assertCount( 2, $this->requests );
		$this->assertSame( '9.0.0', get_site_transient( KKLPM_GitHub_Updater::CACHE_KEY )['version'] );
		$expires = (int) get_site_option( '_site_transient_timeout_' . KKLPM_GitHub_Updater::CACHE_KEY );
		$this->assertEqualsWithDelta( time() + 12 * HOUR_IN_SECONDS, $expires, 5 );

		// Another page load uses the cache.
		$this->publish_release( '9.1.0', '9.1.0' );
		$this->assertSame( '9.0.0', $this->check( new KKLPM_GitHub_Updater() )['version'] );
		$this->assertCount( 2, $this->requests );

		// "Check again" asks GitHub again and refreshes the cache. Only the state "inside load-update-core.php" is
		// simulated: running the action would also start the real core check against WordPress.org.
		global $wp_current_filter;
		$_GET['force-check'] = '1';
		$wp_current_filter[] = 'load-update-core.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulated running action.
		try {
			$checked = $this->check( new KKLPM_GitHub_Updater() );
		} finally {
			array_pop( $wp_current_filter );
		}

		$this->assertSame( '9.1.0', $checked['version'] );
		$this->assertCount( 4, $this->requests );
		$this->assertSame( '9.1.0', get_site_transient( KKLPM_GitHub_Updater::CACHE_KEY )['version'] );

		// The flag alone, outside the Updates screen, does not skip the cache.
		$this->publish_release( '9.2.0', '9.2.0' );
		$this->assertSame( '9.1.0', $this->check( new KKLPM_GitHub_Updater() )['version'] );
	}

	/**
	 * One page load asks GitHub at most once, even if the core checks several times.
	 *
	 * @return void
	 */
	public function test_one_page_load_asks_github_once() {
		$this->answers[ KKLPM_GitHub_Updater::API_URL ] = new WP_Error( 'http_request_failed', 'Timeout.' );

		$this->check();
		$this->check();

		$this->assertCount( 1, $this->requests );
	}

	/**
	 * Requests to GitHub, the ZIP download included, carry a generic User-Agent without the site address.
	 *
	 * @return void
	 */
	public function test_requests_use_a_generic_user_agent_without_the_site_address() {
		$this->publish_release( '9.0.0', '9.0.0' );
		$this->check();

		foreach ( $this->requests as $request ) {
			$this->assertSame( 'KK-Landing-Pages-Manager/' . KKLPM_VERSION, $request['args']['user-agent'], $request['url'] );
			$this->assertStringNotContainsString( wp_parse_url( home_url(), PHP_URL_HOST ), $request['args']['user-agent'] );
			$this->assertSame( 10, $request['args']['timeout'] );
		}

		$download = KKLPM_GitHub_Updater::REPO_URL . '/releases/download/v9.0.0/kk-landing-pages-manager-9.0.0.zip';
		$this->assertSame( 'KK-Landing-Pages-Manager/' . KKLPM_VERSION, $this->updater->filter_http_request_args( array( 'user-agent' => 'WordPress/7.2; ' . home_url() ), $download )['user-agent'] );

		$other = array( 'user-agent' => 'WordPress/7.2; ' . home_url() );
		$this->assertSame( $other, $this->updater->filter_http_request_args( $other, 'https://github.com/someone/else/releases/download/v1/x.zip' ) );
	}

	/**
	 * Other plugins with a GitHub Update URI are left to their own updater.
	 *
	 * @return void
	 */
	public function test_other_plugins_are_left_untouched() {
		$this->publish_release( '9.0.0', '9.0.0' );

		$this->assertSame( array( 'version' => '2.0' ), $this->updater->filter_update( array( 'version' => '2.0' ), array(), 'other/other.php' ) );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * A Git working copy is never offered updates: no request to GitHub, no update, no "View details".
	 *
	 * @return void
	 */
	public function test_git_working_copy_is_never_offered_updates() {
		$this->publish_release( '9.0.0', '9.0.0' );
		remove_filter( 'kklpm_is_vcs_checkout', '__return_false' );
		add_filter( 'kklpm_is_vcs_checkout', '__return_true' );

		$this->assertTrue( KKLPM_GitHub_Updater::is_vcs_checkout() );
		$this->assertFalse( $this->check() );
		$this->assertFalse( $this->updater->filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'kk-landing-pages-manager' ) ) );
		$this->assertCount( 0, $this->requests );

		remove_filter( 'kklpm_is_vcs_checkout', '__return_true' );
	}

	/**
	 * Without the filter, a plugin folder that contains .git counts as a Git working copy.
	 *
	 * @return void
	 */
	public function test_plugin_folder_with_git_counts_as_a_working_copy() {
		remove_filter( 'kklpm_is_vcs_checkout', '__return_false' );

		$this->assertSame( file_exists( KKLPM_PLUGIN_DIR . '.git' ), KKLPM_GitHub_Updater::is_vcs_checkout() );
	}

	/**
	 * "View details" shows version, requirements and the release notes as escaped text, with a link to GitHub.
	 *
	 * @return void
	 */
	public function test_view_details_shows_the_escaped_release_notes() {
		$this->publish_release( '9.0.0', '9.0.0', "Fixed <script>alert(1)</script> things.\n\nSecond paragraph." );

		$info = $this->updater->filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'kk-landing-pages-manager' ) );

		$this->assertSame( '9.0.0', $info->version );
		$this->assertSame( '7.2', $info->requires );
		$this->assertSame( '8.4', $info->requires_php );
		$this->assertStringNotContainsString( '<script>', $info->sections['changelog'] );
		$this->assertStringContainsString( '&lt;script&gt;', $info->sections['changelog'] );
		$this->assertStringContainsString( '<p>Second paragraph.</p>', $info->sections['changelog'] );
		$this->assertStringContainsString( 'href="' . KKLPM_GitHub_Updater::REPO_URL . '/releases/tag/v9.0.0"', $info->sections['changelog'] );

		// Other plugins and other actions are not answered.
		$this->assertFalse( $this->updater->filter_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		$this->assertFalse( $this->updater->filter_plugins_api( false, 'query_plugins', (object) array( 'slug' => 'kk-landing-pages-manager' ) ) );
	}

	/**
	 * The update keeps the folder of the installed plugin, and leaves other packages alone.
	 *
	 * @return void
	 */
	public function test_update_keeps_the_folder_of_the_installed_plugin() {
		global $wp_filesystem;

		require_once ABSPATH . 'wp-admin/includes/file.php';
		// During a real update the core prepares the filesystem; here direct access is forced.
		$direct = static fn() => 'direct';
		add_filter( 'filesystem_method', $direct );
		$this->assertTrue( WP_Filesystem() );
		remove_filter( 'filesystem_method', $direct );

		$remote = get_temp_dir() . 'kklpm-updater-' . wp_generate_password( 8, false );
		$source = $remote . '/unexpected-folder';
		wp_mkdir_p( $source );
		file_put_contents( $source . '/kk-landing-pages-manager.php', '<?php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

		$plugin = plugin_basename( KKLPM_PLUGIN_FILE );

		try {
			$this->assertSame( $source . '/', $this->updater->keep_plugin_folder( $source . '/', $remote, null, array( 'plugin' => 'other/other.php' ) ) );

			$moved = $this->updater->keep_plugin_folder( $source . '/', $remote, null, array( 'plugin' => $plugin ) );

			$this->assertSame( $remote . '/' . dirname( $plugin ) . '/', $moved );
			$this->assertFileExists( $moved . 'kk-landing-pages-manager.php' );
			$this->assertDirectoryDoesNotExist( $source );

			// A package that already has the right folder is returned as it is.
			$this->assertSame( $moved, $this->updater->keep_plugin_folder( $moved, $remote, null, array( 'plugin' => $plugin ) ) );
		} finally {
			$wp_filesystem->delete( $remote, true );
		}
	}
}
