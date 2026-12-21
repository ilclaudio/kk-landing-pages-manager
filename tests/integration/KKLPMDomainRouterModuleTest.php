<?php
/**
 * Integration tests for runtime domain router behavior.
 *
 * @package KKLPM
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
		delete_option( KKLPM_Settings_Page::CACHING_OPTION );
		unset( $_SERVER['HTTP_HOST'] );
		$this->set_permalink_structure( '' );
		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, '' );
		set_query_var( KKLPM_Domain_Router_Module::RESOLVED_PAGE_ID_QUERY_VAR, '' );
		parent::tear_down();
	}

	/**
	 * Provides one valid mapping per type with the request that matches it.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public function valid_mapping_provider() {
		return array(
			'subdomain' => array( 'subdomain', 'promo.example.org', 'promo.example.org', '' ),
			'external'  => array( 'external', 'landing.example.net', 'landing.example.net', '' ),
			'subpath'   => array( 'subpath', '/promo', 'example.org', 'promo/' ),
			// WordPress keeps the request path percent-encoded, as the browser sends it.
			'subpath with non-ASCII characters' => array( 'subpath', '/città', 'example.org', 'citt%C3%A0/' ),
		);
	}

	/**
	 * Ensures the router applies a mapped page request for each mapping type.
	 *
	 * @dataProvider valid_mapping_provider
	 *
	 * @param string $type    Mapping type.
	 * @param string $value   Mapping value.
	 * @param string $host    Host header of the request.
	 * @param string $request Request path, as WordPress parses it.
	 * @return void
	 */
	public function test_parse_request_routes_valid_mapping( $type, $value, $host, $request ) {
		$page_id = $this->create_published_page( 'mapped-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => $type,
				'value'   => $value,
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$wp = new WP();
		$wp->request = $request;
		$_SERVER['HTTP_HOST'] = $host;

		$this->module->handle_parse_request( $wp );

		$this->assertSame( $page_id, (int) $wp->query_vars['page_id'] );
		$this->assertSame( 'mapped-page', $wp->query_vars['pagename'] );
		$this->assertSame( KKLPM_Domain_Router_Module::MATCHED_RULE, $wp->matched_rule );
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
	 * Ensures visitor-controlled request data cannot add lines to the warning log: a subdomain mapping matches
	 * any path, and the decoded path of %0D%0A would otherwise become a raw line break in the message.
	 *
	 * @return void
	 */
	public function test_warning_log_neutralizes_control_characters_from_the_request() {
		$page_id = $this->create_published_page( 'theme-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.org',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$_SERVER['HTTP_HOST'] = 'promo.example.org';
		$wp                   = new WP();
		$wp->request          = 'x%0D%0AKKLPM%20fake%20line';

		$this->module->handle_parse_request( $wp );

		$this->assertSame( $page_id, (int) $wp->query_vars['page_id'] );
		$this->assertCount( 1, $this->module->warning_messages );
		$this->assertDoesNotMatchRegularExpression( '/[\x00-\x1F\x7F]/', $this->module->warning_messages[0] );
		$this->assertStringContainsString( 'KKLPM fake line', $this->module->warning_messages[0] );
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
	 * Ensures every mapped response, valid or invalid, gets all the non-cache signals by default.
	 *
	 * @dataProvider valid_mapping_provider
	 *
	 * @param string $type    Mapping type.
	 * @param string $value   Mapping value.
	 * @param string $host    Host header of the request.
	 * @param string $request Request path, as WordPress parses it.
	 * @return void
	 */
	public function test_parse_request_marks_mapped_response_not_cacheable( $type, $value, $host, $request ) {
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => $type,
				'value'   => $value,
				'page_id' => $this->create_published_page( 'cached-page' ),
				'active'  => 1,
			)
		);

		$this->assert_response_marked_not_cacheable( $this->handle_request_and_record_nocache( $host, $request ) );
	}

	/**
	 * Ensures the 404 of an invalid mapping gets the non-cache signals too.
	 *
	 * @return void
	 */
	public function test_parse_request_marks_invalid_mapping_response_not_cacheable() {
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'broken.example.net',
				'page_id' => 999999,
				'active'  => 1,
			)
		);

		$this->assert_response_marked_not_cacheable( $this->handle_request_and_record_nocache( 'broken.example.net', '' ) );
	}

	/**
	 * Ensures requests without a matching mapping, such as the landing permalink, stay cacheable.
	 *
	 * @return void
	 */
	public function test_parse_request_keeps_unmapped_response_cacheable() {
		$this->create_published_page( 'normal-page' );

		$this->assert_response_left_cacheable( $this->handle_request_and_record_nocache( 'example.org', 'normal-page' ) );
	}

	/**
	 * Ensures the saved setting and the filter let caching plugins store mapped addresses.
	 *
	 * @return void
	 */
	public function test_parse_request_keeps_mapped_response_cacheable_when_caching_is_allowed() {
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.org',
				'page_id' => $this->create_published_page( 'cached-page' ),
				'active'  => 1,
			)
		);

		update_option( KKLPM_Settings_Page::CACHING_OPTION, '1' );
		$this->assert_response_left_cacheable( $this->handle_request_and_record_nocache( 'promo.example.org', '' ) );

		delete_option( KKLPM_Settings_Page::CACHING_OPTION );
		add_filter( 'kklpm_allow_mapped_caching', '__return_true' );
		$this->assert_response_left_cacheable( $this->handle_request_and_record_nocache( 'promo.example.org', '' ) );
	}

	/**
	 * Ensures a subpath mapping does not hijack an existing native page path.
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
	 * Ensures a native page with a non-ASCII slug keeps precedence over a subpath mapping on the same path.
	 *
	 * @return void
	 */
	public function test_parse_request_keeps_native_page_when_non_ascii_subpath_mapping_collides() {
		// Cyrillic, not accented Latin: WordPress transliterates "città" to the slug "citta" on save.
		$native_page_id = $this->create_published_page( 'акция' );
		$target_page_id = $this->create_published_page( 'mapped-target' );

		$this->assertSame( strtolower( rawurlencode( 'акция' ) ), get_post_field( 'post_name', $native_page_id ) );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/акция',
				'page_id' => $target_page_id,
				'active'  => 1,
			)
		);

		$wp             = new WP();
		$wp->request    = rawurlencode( 'акция' );
		$wp->query_vars = array(
			'pagename' => 'акция',
		);

		$this->module->handle_parse_request( $wp );

		$this->assertArrayNotHasKey( 'page_id', $wp->query_vars );
		$this->assertSame( 'акция', $wp->query_vars['pagename'] );
		$this->assertNotSame( $target_page_id, $native_page_id );
	}

	/**
	 * Ensures a canonical subpath mapping that native content overrides is not declared as canonical:
	 * the router serves the native page there, so the landing keeps its own permalink.
	 *
	 * @return void
	 */
	public function test_canonical_ignores_subpath_mapping_that_collides_with_native_content() {
		$this->set_permalink_structure( '/%postname%/' );
		$this->create_published_page( 'promo' );
		$landing_id = $this->create_published_page( 'landing-b' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'subpath',
				'value'        => '/promo',
				'page_id'      => $landing_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		$permalink = (string) get_permalink( $landing_id );

		$this->assertSame( $permalink, KKLPM_Domain_Router_Module::get_canonical_url_for_page( $landing_id ) );
		$this->assertSame( $permalink, KKLPM_Domain_Router_Module::apply_canonical_policy( $permalink, get_post( $landing_id ) ) );
	}

	/**
	 * Ensures content that visitors cannot see does not take a subpath away from its mapping: a draft or
	 * private page with the same slug answers 404 to visitors, so the router keeps serving the landing there
	 * and the mapping stays the landing's canonical URL.
	 *
	 * @dataProvider hidden_status_provider
	 *
	 * @param string $status Status of the native page that shares the slug.
	 * @return void
	 */
	public function test_subpath_mapping_ignores_native_page_visitors_cannot_see( $status ) {
		$this->set_permalink_structure( '/%postname%/' );
		self::factory()->post->create(
			array(
				'post_title'  => 'Promo',
				'post_name'   => 'promo',
				'post_type'   => 'page',
				'post_status' => $status,
			)
		);
		$landing_id = $this->create_published_page( 'landing-b' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'subpath',
				'value'        => '/promo',
				'page_id'      => $landing_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);
		$mapping = KKLPM_Domain_Map_Repository::get_canonical_mapping_for_page( $landing_id );
		$this->assertIsArray( $mapping );

		$wp             = new WP();
		$wp->request    = 'promo';
		$wp->query_vars = array(
			'pagename' => 'promo',
		);

		$this->module->handle_parse_request( $wp );

		$this->assertSame( $landing_id, (int) $wp->query_vars['page_id'] );
		$this->assertSame( KKLPM_Domain_Router_Module::build_mapping_url( $mapping ), KKLPM_Domain_Router_Module::get_canonical_url_for_page( $landing_id ) );
	}

	/**
	 * Statuses that hide a page from visitors.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function hidden_status_provider() {
		return array(
			'draft'   => array( 'draft' ),
			'private' => array( 'private' ),
		);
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
	 * Ensures a subpath URL follows the final-slash rule of the permalink structure, like WordPress itself:
	 * the canonical and the copied link name the address that answers 200, not one that WordPress redirects.
	 *
	 * @return void
	 */
	public function test_build_mapping_url_follows_the_final_slash_of_the_permalink_structure() {
		$mapping = array(
			'type'  => 'subpath',
			'value' => '/promo',
		);

		$this->set_permalink_structure( '/%postname%/' );
		$this->assertSame( home_url( '/promo/' ), KKLPM_Domain_Router_Module::build_mapping_url( $mapping ) );

		$this->set_permalink_structure( '/%postname%' );
		$this->assertSame( home_url( '/promo' ), KKLPM_Domain_Router_Module::build_mapping_url( $mapping ) );
	}

	/**
	 * Provides mappings whose request must keep its address when the target is the static front page.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public function front_page_mapping_provider() {
		return array(
			'subpath'   => array( 'subpath', '/promo', 'example.org', '/promo/' ),
			'subdomain' => array( 'subdomain', 'promo.example.org', 'promo.example.org', '/' ),
		);
	}

	/**
	 * Ensures WordPress does not redirect a routed request to the home URL when the target is the static front page.
	 *
	 * @dataProvider front_page_mapping_provider
	 *
	 * @param string $type  Mapping type.
	 * @param string $value Mapping value.
	 * @param string $host  Host header of the request.
	 * @param string $path  Requested path.
	 * @return void
	 */
	public function test_redirect_canonical_keeps_routed_request_to_static_front_page( $type, $value, $host, $path ) {
		$this->set_permalink_structure( '/%postname%/' );
		$front_id = $this->create_published_page( 'front-landing' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front_id );
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => $type,
				'value'   => $value,
				'page_id' => $front_id,
				'active'  => 1,
			)
		);

		$_SERVER['HTTP_HOST'] = $host;
		$requested_url        = 'http://' . $host . $path;
		$this->go_to( $requested_url );

		$this->assertSame( $front_id, get_queried_object_id() );
		$this->assertNull( redirect_canonical( $requested_url, false ) );
	}

	/**
	 * Ensures a routed request keeps the native redirects that preserve its address, such as the final slash.
	 *
	 * @return void
	 */
	public function test_redirect_canonical_keeps_trailing_slash_redirect_for_routed_subpath() {
		$this->set_permalink_structure( '/%postname%/' );
		$landing_id = $this->create_published_page( 'routed-landing' );
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $landing_id,
				'active'  => 1,
			)
		);

		$requested_url = 'http://example.org/promo';
		$this->go_to( $requested_url );

		$this->assertSame( $landing_id, get_queried_object_id() );
		$this->assertSame( 'http://example.org/promo/', redirect_canonical( $requested_url, false ) );
	}

	/**
	 * Ensures a routed subpath request on the www variant of the home host keeps the native www/non-www redirect,
	 * while the same path on an unrelated host is not sent to the home host.
	 *
	 * @return void
	 */
	public function test_redirect_canonical_keeps_www_normalization_for_routed_subpath() {
		$this->set_permalink_structure( '/%postname%/' );
		$landing_id = $this->create_published_page( 'routed-landing' );
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $landing_id,
				'active'  => 1,
			)
		);

		$_SERVER['HTTP_HOST'] = 'www.example.org';
		$requested_url        = 'http://www.example.org/promo/';
		$this->go_to( $requested_url );

		$this->assertSame( $landing_id, get_queried_object_id() );
		$this->assertSame( 'http://example.org/promo/', redirect_canonical( $requested_url, false ) );

		$this->assertSame(
			'http://example.org/promo/',
			$this->module->filter_redirect_canonical( 'http://example.org/promo/', 'http://www.example.org/promo/' )
		);
		$this->assertFalse(
			$this->module->filter_redirect_canonical( 'http://example.org/promo/', 'http://other.example.net/promo/' )
		);
	}

	/**
	 * Ensures requests the router did not handle keep the native front-page redirect.
	 *
	 * @return void
	 */
	public function test_redirect_canonical_keeps_native_redirect_for_unrouted_front_page_request() {
		$this->set_permalink_structure( '/%postname%/' );
		$front_id = $this->create_published_page( 'front-landing' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front_id );

		$requested_url = home_url( '/?page_id=' . $front_id );
		$this->go_to( $requested_url );

		$this->assertSame( home_url( '/' ), redirect_canonical( $requested_url, false ) );
	}

	/**
	 * Ensures a subpath with non-ASCII characters produces a percent-encoded URL, valid as canonical and copied link.
	 *
	 * @return void
	 */
	public function test_build_mapping_url_percent_encodes_non_ascii_subpath() {
		$this->set_permalink_structure( '/%postname%/' );

		$this->assertSame(
			home_url( '/citt%C3%A0/offerta/' ),
			KKLPM_Domain_Router_Module::build_mapping_url(
				array(
					'type'  => 'subpath',
					'value' => '/città/offerta',
				)
			)
		);
	}

	/**
	 * Ensures get_canonical_url_for_request() returns nothing for a request the Domain Router did not route,
	 * and the source page's native permalink for a routed request when no mapping is marked canonical.
	 *
	 * @return void
	 */
	public function test_get_canonical_url_for_request_is_empty_when_not_routed_and_falls_back_to_permalink() {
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

		$this->assertSame( '', KKLPM_Domain_Router_Module::get_canonical_url_for_request() );

		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, $source_page_id );

		$this->assertSame(
			get_permalink( $source_page_id ),
			KKLPM_Domain_Router_Module::get_canonical_url_for_request()
		);
	}

	/**
	 * Ensures a routed request resolves the canonical mapping of its mapped source page, also when a translated
	 * page is resolved at runtime: the lookup never uses the translation's own ID, because mappings are always
	 * keyed by the source page.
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
	 * Ensures filter_canonical_url() leaves WordPress core's value untouched when the request was not routed,
	 * and overrides it with the routed request's resolved canonical.
	 *
	 * @return void
	 */
	public function test_filter_canonical_url_overrides_only_when_routed() {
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

		$this->assertSame(
			'https://core.example.org/unrelated/',
			$this->module->filter_canonical_url( 'https://core.example.org/unrelated/' )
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
	 * Ensures the isolated-template helper looks up the given page when the request was not routed, and
	 * prefers the routed request's mapped source page over it.
	 *
	 * @return void
	 */
	public function test_get_canonical_url_for_current_page_prefers_routed_request_over_given_page() {
		$source_page_id = $this->create_published_page( 'source-page' );
		$given_page_id  = $this->create_published_page( 'given-page' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $source_page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'given.example.net',
				'page_id'      => $given_page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		$this->assertSame(
			'http://given.example.net/',
			KKLPM_Domain_Router_Module::get_canonical_url_for_current_page( $given_page_id )
		);

		set_query_var( KKLPM_Domain_Router_Module::SOURCE_PAGE_ID_QUERY_VAR, $source_page_id );

		$this->assertSame(
			'http://landing.example.net/',
			KKLPM_Domain_Router_Module::get_canonical_url_for_current_page( $given_page_id )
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
	 * Handles a request with a fresh module and records the non-cache signals it sent.
	 *
	 * @param string $host    Host header of the request.
	 * @param string $request Request path, as WordPress parses it.
	 * @return array{constant: int, headers: array<string, string|false>, litespeed: string[]}
	 */
	protected function handle_request_and_record_nocache( $host, $request ) {
		$module    = new KKLPM_Domain_Router_Module_Test_Double();
		$litespeed = array();
		$recorder  = static function ( $reason ) use ( &$litespeed ) {
			$litespeed[] = (string) $reason;
		};

		add_action( 'litespeed_control_set_nocache', $recorder );

		$wp          = new WP();
		$wp->request = $request;
		$_SERVER['HTTP_HOST'] = $host;
		$module->handle_parse_request( $wp );

		/** This filter is documented in wp-includes/class-wp.php */
		$headers = apply_filters( 'wp_headers', array(), $wp );

		remove_action( 'litespeed_control_set_nocache', $recorder );
		remove_filter( 'wp_headers', array( $module, 'filter_no_cache_headers' ) );

		return array(
			'constant'  => $module->do_not_cache_page_calls,
			'headers'   => $headers,
			'litespeed' => $litespeed,
		);
	}

	/**
	 * Asserts that a response got every non-cache signal.
	 *
	 * @param array{constant: int, headers: array<string, string|false>, litespeed: string[]} $signals Recorded signals.
	 * @return void
	 */
	protected function assert_response_marked_not_cacheable( array $signals ) {
		$nocache = wp_get_nocache_headers();

		$this->assertSame( 1, $signals['constant'] );
		$this->assertArrayHasKey( 'Cache-Control', $signals['headers'] );
		$this->assertSame( $nocache['Cache-Control'], $signals['headers']['Cache-Control'] );
		$this->assertSame( array( 'KK Landing Pages Manager: mapped address' ), $signals['litespeed'] );
	}

	/**
	 * Asserts that a response got none of the non-cache signals.
	 *
	 * @param array{constant: int, headers: array<string, string|false>, litespeed: string[]} $signals Recorded signals.
	 * @return void
	 */
	protected function assert_response_left_cacheable( array $signals ) {
		$this->assertSame( 0, $signals['constant'] );
		$this->assertArrayNotHasKey( 'Cache-Control', $signals['headers'] );
		$this->assertSame( array(), $signals['litespeed'] );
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
	 * Number of times the module asked to define DONOTCACHEPAGE.
	 *
	 * @var int
	 */
	public $do_not_cache_page_calls = 0;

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

	/**
	 * Counts the request instead of defining a constant that would leak into later tests.
	 *
	 * @return void
	 */
	protected function define_do_not_cache_page() {
		++$this->do_not_cache_page_calls;
	}
}
