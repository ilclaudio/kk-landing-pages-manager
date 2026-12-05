<?php
/**
 * Integration tests for runtime domain router behavior.
 *
 * @package LandingPageManager
 */

/**
 * Verifies request matching and fallback handling for the router module.
 */
class KKLPMDomainRouterModuleTest extends WP_UnitTestCase {

	/**
	 * Router module instance under test.
	 *
	 * @var KKLPM_Domain_Router_Module
	 */
	protected $module;

	/**
	 * Prepare a clean custom table and a fresh module instance.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		KKLPM_Domain_Map_Repository::create_table();
		$this->truncate_domain_map_table();
		$this->module = new KKLPM_Domain_Router_Module_Test_Double();
		$_SERVER['HTTP_HOST'] = 'example.org';
	}

	/**
	 * Reset table and server state after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->truncate_domain_map_table();
		unset( $_SERVER['HTTP_HOST'] );
		$this->set_permalink_structure( '' );
		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, '' );
		set_query_var( KKLPM_Domain_Router_Module::RESOLVED_PAGE_ID_QUERY_VAR, '' );
		parent::tear_down();
	}

	/**
	 * Ensures the router applies a mapped page request for a subdomain.
	 *
	 * @return void
	 */
	public function test_parse_request_routes_valid_subdomain_mapping() {
		$page_id = $this->create_published_page( 'promo-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.org',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$wp = new WP();
		$wp->request = '';
		$_SERVER['HTTP_HOST'] = 'promo.example.org';

		$this->module->handle_parse_request( $wp );

		$this->assertSame( $page_id, (int) $wp->query_vars['page_id'] );
		$this->assertSame( 'promo-page', $wp->query_vars['pagename'] );
		$this->assertSame( KKLPM_Domain_Router_Module::MATCHED_RULE, $wp->matched_rule );
	}

	/**
	 * Ensures the router applies a mapped page request for an external domain.
	 *
	 * @return void
	 */
	public function test_parse_request_routes_valid_external_mapping() {
		$page_id = $this->create_published_page( 'external-landing' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'landing.example.net',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$wp = new WP();
		$wp->request = '';
		$_SERVER['HTTP_HOST'] = 'landing.example.net';

		$this->module->handle_parse_request( $wp );

		$this->assertSame( $page_id, (int) $wp->query_vars['page_id'] );
		$this->assertSame( 'external-landing', $wp->query_vars['pagename'] );
	}

	/**
	 * Ensures the router applies a mapped page request for a subpath.
	 *
	 * @return void
	 */
	public function test_parse_request_routes_valid_subpath_mapping() {
		$page_id = $this->create_published_page( 'campaign' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$wp = new WP();
		$wp->request = 'promo/';

		$this->module->handle_parse_request( $wp );

		$this->assertSame( $page_id, (int) $wp->query_vars['page_id'] );
		$this->assertSame( 'campaign', $wp->query_vars['pagename'] );
	}

	/**
	 * Ensures non-landing mapped pages still route, but emit a warning log entry.
	 *
	 * @return void
	 */
	public function test_parse_request_routes_non_landing_mapping_and_logs_warning() {
		$page_id = $this->create_published_page( 'theme-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/theme-page-route',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$wp = new WP();
		$wp->request = 'theme-page-route';

		$this->module->handle_parse_request( $wp );

		$this->assertSame( $page_id, (int) $wp->query_vars['page_id'] );
		$this->assertSame( 'theme-page', $wp->query_vars['pagename'] );
		$this->assertCount( 1, $this->module->warning_messages );
		$this->assertStringContainsString( 'landing page mode is disabled', $this->module->warning_messages[0] );
		$this->assertStringContainsString( 'theme-page-route', $this->module->warning_messages[0] );
	}

	/**
	 * Ensures inactive mappings do not hijack normal requests.
	 *
	 * @return void
	 */
	public function test_parse_request_ignores_inactive_mapping() {
		$page_id = $this->create_published_page( 'inactive-target' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $page_id,
				'active'  => 0,
			)
		);

		$wp = new WP();
		$wp->request = 'promo/';

		$this->module->handle_parse_request( $wp );

		$this->assertArrayNotHasKey( 'page_id', $wp->query_vars );
		$this->assertEmpty( $wp->matched_rule );
	}

	/**
	 * Ensures invalid mapped targets trigger a controlled 404 state.
	 *
	 * @return void
	 */
	public function test_parse_request_marks_invalid_mapping_target_as_not_found() {
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'broken.example.net',
				'page_id' => 999999,
				'active'  => 1,
			)
		);

		$wp = new WP();
		$wp->request = '';
		$_SERVER['HTTP_HOST'] = 'broken.example.net';

		$this->module->handle_parse_request( $wp );

		$this->assertSame( '404', $wp->query_vars['error'] );
		$this->assertSame( KKLPM_Domain_Router_Module::MATCHED_RULE, $wp->matched_rule );
	}

	/**
	 * Ensures ordinary requests stay untouched when no mapping matches.
	 *
	 * @return void
	 */
	public function test_parse_request_keeps_normal_request_when_no_mapping_matches() {
		$page_id = $this->create_published_page( 'normal-page' );

		$wp = new WP();
		$wp->request = 'normal-page';
		$wp->query_vars = array(
			'pagename' => 'normal-page',
		);

		$this->module->handle_parse_request( $wp );

		$this->assertArrayNotHasKey( 'page_id', $wp->query_vars );
		$this->assertSame( 'normal-page', $wp->query_vars['pagename'] );
		$this->assertEmpty( $wp->matched_rule );
		$this->assertEmpty( $wp->matched_query );
		$this->assertEmpty( $wp->did_permalink );
		$this->assertNotEmpty( $page_id );
	}

	/**
	 * Ensures a subpath mapping does not hijack an existing native page path.
	 *
	 * @return void
	 */
	public function test_parse_request_keeps_native_page_when_subpath_mapping_collides() {
		$native_page_id = $this->create_published_page( 'promo' );
		$target_page_id = $this->create_published_page( 'mapped-target' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $target_page_id,
				'active'  => 1,
			)
		);

		$wp = new WP();
		$wp->request = 'promo';
		$wp->query_vars = array(
			'pagename' => 'promo',
		);

		$this->module->handle_parse_request( $wp );

		$this->assertArrayNotHasKey( 'page_id', $wp->query_vars );
		$this->assertSame( 'promo', $wp->query_vars['pagename'] );
		$this->assertNotSame( $target_page_id, $native_page_id );
	}

	/**
	 * Ensures a subpath mapping does not hijack a non-page post at the same path.
	 *
	 * @return void
	 */
	public function test_parse_request_keeps_native_post_when_subpath_mapping_collides_with_non_page_content() {
		$this->set_permalink_structure( '/%postname%/' );

		$native_post_id = self::factory()->post->create(
			array(
				'post_title'  => 'Promo',
				'post_name'   => 'promo',
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);
		$target_page_id = $this->create_published_page( 'mapped-target' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $target_page_id,
				'active'  => 1,
			)
		);

		$wp = new WP();
		$wp->request = 'promo';
		$wp->query_vars = array(
			'pagename' => 'promo',
		);

		$this->module->handle_parse_request( $wp );

		$this->assertArrayNotHasKey( 'page_id', $wp->query_vars );
		$this->assertSame( 'promo', $wp->query_vars['pagename'] );
		$this->assertNotSame( $target_page_id, $native_post_id );
	}

	/**
	 * Ensures get_canonical_url_for_request() overrides nothing when the
	 * current request was not routed by the Domain Router.
	 *
	 * @return void
	 */
	public function test_get_canonical_url_for_request_returns_empty_when_not_routed() {
		$this->assertSame( '', KKLPM_Domain_Router_Module::get_canonical_url_for_request() );
	}

	/**
	 * Ensures get_canonical_url_for_request() resolves the canonical mapping
	 * belonging to the routed request's mapped source page.
	 *
	 * @return void
	 */
	public function test_get_canonical_url_for_request_resolves_canonical_from_source_page() {
		$source_page_id = $this->create_published_page( 'source-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $source_page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, $source_page_id );

		$this->assertSame(
			'http://landing.example.net/',
			KKLPM_Domain_Router_Module::get_canonical_url_for_request()
		);
	}

	/**
	 * Ensures get_canonical_url_for_request() falls back to the source
	 * page's native permalink when no mapping is marked canonical.
	 *
	 * @return void
	 */
	public function test_get_canonical_url_for_request_falls_back_to_permalink_without_canonical_mapping() {
		$source_page_id = $this->create_published_page( 'source-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'subpath',
				'value'        => '/promo',
				'page_id'      => $source_page_id,
				'active'       => 1,
				'is_canonical' => 0,
			)
		);

		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, $source_page_id );

		$this->assertSame(
			get_permalink( $source_page_id ),
			KKLPM_Domain_Router_Module::get_canonical_url_for_request()
		);
	}

	/**
	 * Ensures a translated page resolved at runtime still finds its
	 * canonical through the mapped source page, never through its own ID —
	 * mappings are always keyed by the source page.
	 *
	 * @return void
	 */
	public function test_get_canonical_url_for_request_ignores_resolved_page_id_for_lookup() {
		$source_page_id     = $this->create_published_page( 'source-page' );
		$translated_page_id = $this->create_published_page( 'translated-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $source_page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, $source_page_id );
		set_query_var( KKLPM_Domain_Router_Module::RESOLVED_PAGE_ID_QUERY_VAR, $translated_page_id );

		// The translated page has no mapping of its own; a lookup keyed on
		// the resolved ID instead of the source ID would return '' here.
		$this->assertSame(
			'http://landing.example.net/',
			KKLPM_Domain_Router_Module::get_canonical_url_for_request()
		);
	}

	/**
	 * Ensures filter_canonical_url() leaves WordPress core's value untouched
	 * when the current request was not routed by the Domain Router.
	 *
	 * @return void
	 */
	public function test_filter_canonical_url_passes_through_when_not_routed() {
		$this->assertSame(
			'https://core.example.org/unrelated/',
			$this->module->filter_canonical_url( 'https://core.example.org/unrelated/' )
		);
	}

	/**
	 * Ensures filter_canonical_url() overrides WordPress core's value with
	 * the routed request's resolved canonical.
	 *
	 * @return void
	 */
	public function test_filter_canonical_url_overrides_when_routed() {
		$source_page_id = $this->create_published_page( 'source-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $source_page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, $source_page_id );

		$this->assertSame(
			'http://landing.example.net/',
			$this->module->filter_canonical_url( 'https://core.example.org/unrelated/' )
		);
	}

	/**
	 * Ensures the routed override applies only to the page being served, not to
	 * other posts whose canonical URL is computed during the same request.
	 *
	 * @return void
	 */
	public function test_filter_canonical_url_keeps_other_posts_untouched_when_routed() {
		$source_page_id = $this->create_published_page( 'source-page' );
		$other_post     = get_post( $this->create_published_page( 'other-page' ) );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $source_page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, $source_page_id );
		set_query_var( KKLPM_Domain_Router_Module::RESOLVED_PAGE_ID_QUERY_VAR, $source_page_id );

		$this->assertSame(
			'https://core.example.org/other-page/',
			$this->module->filter_canonical_url( 'https://core.example.org/other-page/', $other_post )
		);
		$this->assertSame(
			'http://landing.example.net/',
			$this->module->filter_canonical_url( 'https://core.example.org/source-page/', get_post( $source_page_id ) )
		);
	}

	/**
	 * Ensures a direct (non-routed) visit uses the page's own canonical mapping.
	 *
	 * @return void
	 */
	public function test_filter_canonical_url_uses_own_canonical_mapping_when_not_routed() {
		$page_id = $this->create_published_page( 'direct-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		$this->assertSame(
			'http://landing.example.net/',
			$this->module->filter_canonical_url( get_permalink( $page_id ), get_post( $page_id ) )
		);
	}

	/**
	 * Ensures the isolated-template helper prefers the routed request's
	 * mapped source page over the given fallback page ID.
	 *
	 * @return void
	 */
	public function test_get_canonical_url_for_current_page_prefers_routed_request_over_fallback() {
		$source_page_id    = $this->create_published_page( 'source-page' );
		$unrelated_page_id = $this->create_published_page( 'unrelated-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $source_page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, $source_page_id );

		$this->assertSame(
			'http://landing.example.net/',
			KKLPM_Domain_Router_Module::get_canonical_url_for_current_page( $unrelated_page_id )
		);
	}

	/**
	 * Ensures the isolated-template helper falls back to a direct lookup on
	 * the given page ID when the current request was not routed.
	 *
	 * @return void
	 */
	public function test_get_canonical_url_for_current_page_falls_back_when_not_routed() {
		$page_id = $this->create_published_page( 'source-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		$this->assertSame(
			'http://landing.example.net/',
			KKLPM_Domain_Router_Module::get_canonical_url_for_current_page( $page_id )
		);
	}

	/**
	 * Provides non-public page statuses that must stay hidden from anonymous visitors.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function non_public_status_provider() {
		return array(
			'draft'   => array( 'draft' ),
			'private' => array( 'private' ),
		);
	}

	/**
	 * Ensures a routed draft or private landing is never returned to an anonymous visitor.
	 *
	 * The router only rewrites the request; WordPress must still apply its post status rules.
	 *
	 * @dataProvider non_public_status_provider
	 *
	 * @param string $status Page status.
	 * @return void
	 */
	public function test_routed_non_public_landing_is_hidden_from_anonymous_visitor( $status ) {
		$page_id = $this->create_mapped_landing_with_status( 'hidden-landing', $status );
		wp_set_current_user( 0 );

		$query = $this->run_routed_main_query( 'hidden.example.net' );

		$this->assertSame( $page_id, (int) $query->get( 'page_id' ) );
		$this->assertSame( array(), $query->posts );
	}

	/**
	 * Ensures a routed private landing is returned to a user allowed to read private pages.
	 *
	 * @return void
	 */
	public function test_routed_private_landing_is_visible_to_editor() {
		$page_id = $this->create_mapped_landing_with_status( 'hidden-landing', 'private' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$query = $this->run_routed_main_query( 'hidden.example.net' );

		$this->assertCount( 1, $query->posts );
		$this->assertSame( $page_id, (int) $query->posts[0]->ID );
	}

	/**
	 * Creates an enabled landing with the given status, mapped to hidden.example.net.
	 *
	 * @param string $slug   Page slug.
	 * @param string $status Page status.
	 * @return int
	 */
	protected function create_mapped_landing_with_status( $slug, $status ) {
		$page_id = self::factory()->post->create(
			array(
				'post_title'  => ucwords( str_replace( '-', ' ', $slug ) ),
				'post_name'   => $slug,
				'post_type'   => 'page',
				'post_status' => $status,
			)
		);

		update_post_meta( $page_id, KKLPM_Landing_Page_Meta::ENABLED, '1' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'hidden.example.net',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		return $page_id;
	}

	/**
	 * Routes a request for the given host and runs the main query WordPress would run next.
	 *
	 * @param string $host Request host.
	 * @return WP_Query
	 */
	protected function run_routed_main_query( $host ) {
		$wp          = new WP();
		$wp->request = '';
		$_SERVER['HTTP_HOST'] = $host;

		$this->module->handle_parse_request( $wp );

		return new WP_Query( $wp->query_vars );
	}

	/**
	 * Creates a published page with a stable slug.
	 *
	 * @param string $slug Desired page slug.
	 * @return int
	 */
	protected function create_published_page( $slug ) {
		return self::factory()->post->create(
			array(
				'post_title'  => ucwords( str_replace( '-', ' ', $slug ) ),
				'post_name'   => $slug,
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Removes all rows from the plugin-owned custom table.
	 *
	 * @return void
	 */
	protected function truncate_domain_map_table() {
		global $wpdb;
		$table_name = KKLPM_Domain_Map_Repository::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "DELETE FROM {$table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}

/**
 * Test double that captures warning log messages instead of writing to PHP logs.
 */
class KKLPM_Domain_Router_Module_Test_Double extends KKLPM_Domain_Router_Module {

	/**
	 * Captured warning messages.
	 *
	 * @var string[]
	 */
	public $warning_messages = array();

	/**
	 * Always enable warning logging during integration tests.
	 *
	 * @return bool
	 */
	protected function should_log_non_landing_mapping_warning() {
		return true;
	}

	/**
	 * Captures warning messages for assertions.
	 *
	 * @param string $message Warning message.
	 * @return void
	 */
	protected function write_warning_log( $message ) {
		$this->warning_messages[] = (string) $message;
	}
}
