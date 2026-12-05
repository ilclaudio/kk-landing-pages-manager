<?php
/**
 * Integration coverage for conflicting domain mappings.
 *
 * @package LandingPageManager
 */

/**
 * Exercises address uniqueness without changing routing precedence.
 */
class KKLPMDomainMappingConflictTest extends WP_UnitTestCase {

	/**
	 * Creates the plugin table and isolates each scenario.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		KKLPM_Domain_Map_Repository::create_table();
		$this->clear_mappings();
	}

	/**
	 * Removes only disposable mappings.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->clear_mappings();
		wp_set_current_user( 0 );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * A second active rule must not silently lose to an older rule.
	 *
	 * @return void
	 */
	public function test_duplicate_active_subpath_is_rejected_without_changing_canonical() {
		$first_page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$second_page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$first_id    = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/promo', 'page_id' => $first_page, 'active' => 1 )
		);
		$canonical   = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/original', 'page_id' => $second_page, 'active' => 1, 'is_canonical' => 1 )
		);

		$result = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/promo/', 'page_id' => $second_page, 'active' => 1, 'is_canonical' => 1 )
		);

		$this->assertFalse( $result );
		$this->assertCount( 2, KKLPM_Domain_Map_Repository::get_all_mappings() );
		$this->assertSame( (string) $first_page, KKLPM_Domain_Map_Repository::get_mapping( $first_id )['page_id'] );
		$this->assertSame( (string) $canonical, KKLPM_Domain_Map_Repository::get_canonical_mapping_for_page( $second_page )['id'] );
	}

	/**
	 * Uses runtime equivalence rather than SQL collation or mapping type alone.
	 *
	 * @dataProvider address_provider
	 * @param string $first_type  Existing type.
	 * @param string $first_value Existing address.
	 * @param string $next_type   New type.
	 * @param string $next_value  New address.
	 * @param bool   $conflicts   Whether both address the same route.
	 * @return void
	 */
	public function test_address_equivalence( $first_type, $first_value, $next_type, $next_value, $conflicts ) {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$first   = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => $first_type, 'value' => $first_value, 'page_id' => $page_id, 'active' => 1 )
		);
		$result  = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => $next_type, 'value' => $next_value, 'page_id' => $page_id, 'active' => 1 )
		);

		$this->assertIsInt( $first );

		if ( $conflicts ) {
			$this->assertFalse( $result );
			$this->assertSame( 'mapping_conflict', KKLPM_Domain_Map_Repository::get_last_write_error()->get_error_code() );
			$this->assertSame( (string) $first, KKLPM_Domain_Map_Repository::get_last_write_error()->get_error_data()['id'] );
		} else {
			$this->assertIsInt( $result );
			$this->assertNull( KKLPM_Domain_Map_Repository::get_last_write_error() );
		}
	}

	/**
	 * Supplies normalized duplicates and legitimate distinct addresses.
	 *
	 * @return array
	 */
	public function address_provider() {
		return array(
			'slashes'       => array( 'subpath', '/promo', 'subpath', 'promo/', true ),
			'path case'     => array( 'subpath', '/Promo', 'subpath', '/promo', false ),
			'host case'     => array( 'external', 'www.example.org', 'external', 'WWW.Example.org.', true ),
			'host types'    => array( 'subdomain', 'promo.example.org', 'external', 'PROMO.example.org', true ),
			'reverse types' => array( 'external', 'promo.example.org', 'subdomain', 'promo.example.org', true ),
			'host and path' => array( 'external', 'promo.example.org', 'subpath', '/promo.example.org', false ),
		);
	}

	/**
	 * An inactive replacement is allowed but cannot take over until the old rule is disabled.
	 *
	 * @return void
	 */
	public function test_inactive_alternative_requires_old_mapping_to_be_disabled() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$data    = array( 'type' => 'external', 'value' => 'promo.example.org', 'page_id' => $page_id, 'active' => 1 );
		$first   = KKLPM_Domain_Map_Repository::insert_mapping( $data );
		$next    = KKLPM_Domain_Map_Repository::insert_mapping( array_merge( $data, array( 'active' => 0 ) ) );

		$this->assertIsInt( $next );
		$this->assertTrue( KKLPM_Domain_Map_Repository::update_mapping( $first, $data ) );
		$this->assertFalse( KKLPM_Domain_Map_Repository::update_mapping( $next, $data ) );
		$this->assertSame( '0', KKLPM_Domain_Map_Repository::get_mapping( $next )['active'] );
		$this->assertTrue( KKLPM_Domain_Map_Repository::update_mapping( $first, array_merge( $data, array( 'active' => 0 ) ) ) );
		$this->assertTrue( KKLPM_Domain_Map_Repository::update_mapping( $next, $data ) );
		$this->assertNull( KKLPM_Domain_Map_Repository::get_last_write_error() );
	}

	/**
	 * A rejected edit must leave both the old address and canonical flags untouched.
	 *
	 * @return void
	 */
	public function test_conflicting_update_keeps_existing_rows_unchanged() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$data    = array( 'type' => 'subpath', 'value' => '/occupied', 'page_id' => $page_id, 'active' => 1, 'is_canonical' => 1 );
		KKLPM_Domain_Map_Repository::insert_mapping( $data );
		$second = KKLPM_Domain_Map_Repository::insert_mapping( array_merge( $data, array( 'value' => '/editable', 'is_canonical' => 0 ) ) );
		$before = KKLPM_Domain_Map_Repository::get_all_mappings();

		$this->assertFalse( KKLPM_Domain_Map_Repository::update_mapping( $second, $data ) );
		$this->assertSame( $before, KKLPM_Domain_Map_Repository::get_all_mappings() );
		$this->assertTrue( KKLPM_Domain_Map_Repository::update_mapping( $second, array_merge( $data, array( 'value' => '/free' ) ) ) );
		$this->assertSame( '/free', KKLPM_Domain_Map_Repository::get_mapping( $second )['value'] );
	}

	/**
	 * Old duplicate rows are reported without changing which page wins.
	 *
	 * @return void
	 */
	public function test_existing_duplicates_are_warned_and_can_be_disabled() {
		global $wpdb;
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$data    = array( 'type' => 'subpath', 'value' => '/legacy', 'page_id' => $page_id, 'active' => 1 );
		$first   = KKLPM_Domain_Map_Repository::insert_mapping( $data );
		// Simulate data written before conflict protection existed.
		$wpdb->insert( KKLPM_Domain_Map_Repository::get_table_name(), $data );
		$second = (int) $wpdb->insert_id;
		$before = KKLPM_Domain_Map_Repository::get_all_mappings();
		$groups = KKLPM_Domain_Map_Repository::get_duplicate_active_mappings( $before );
		$this->assertCount( 1, $groups );
		$this->assertCount( 2, $groups[0] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		( new KKLPM_Domain_Router_Admin_Page() )->render_page();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Multiple active mappings handle the same address.', $html );
		$this->assertStringContainsString( 'Mapping #' . $first, $html );
		$this->assertStringContainsString( 'Mapping #' . $second, $html );
		$this->assertSame( $before, KKLPM_Domain_Map_Repository::get_all_mappings() );
		$matched = KKLPM_Domain_Router_Matcher::match_request( 'example.org', '/legacy', $before );
		$this->assertSame( (string) $first, $matched['id'] );
		$this->assertTrue( KKLPM_Domain_Map_Repository::update_mapping( $second, array_merge( $data, array( 'active' => 0 ) ) ) );
		$this->assertSame( array(), KKLPM_Domain_Map_Repository::get_duplicate_active_mappings( KKLPM_Domain_Map_Repository::get_all_mappings() ) );
	}

	/**
	 * A real second database connection cannot write while the first holds the lock.
	 *
	 * @return void
	 */
	public function test_busy_lock_refuses_writes_and_success_releases_the_lock() {
		$other      = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$lock_query = '';
		$intercept  = function ( $query ) use ( $other, &$lock_query, &$intercept ) {
			if ( false !== strpos( $query, 'SELECT GET_LOCK(' ) ) {
				remove_filter( 'query', $intercept );
				$lock_query = $query;
				$this->assertSame( '1', (string) $other->get_var( $query ) );
			}
			return $query;
		};
		$data = array( 'type' => 'subpath', 'value' => '/locked', 'page_id' => 42, 'active' => 1 );

		try {
			add_filter( 'query', $intercept );
			$this->assertFalse( KKLPM_Domain_Map_Repository::insert_mapping( $data ) );
			$this->assertSame( 'mapping_busy', KKLPM_Domain_Map_Repository::get_last_write_error()->get_error_code() );
			$this->assertCount( 0, KKLPM_Domain_Map_Repository::get_all_mappings() );
			$other->get_var( 'SELECT RELEASE_ALL_LOCKS()' );
			$this->assertIsInt( KKLPM_Domain_Map_Repository::insert_mapping( $data ) );
			$this->assertSame( '1', (string) $other->get_var( $lock_query ), 'A successful write must release the lock.' );
		} finally {
			remove_filter( 'query', $intercept );
			$other->get_var( 'SELECT RELEASE_ALL_LOCKS()' );
			$other->close();
		}
	}

	/**
	 * Conflict feedback preserves the edit and is scoped to the submitting user.
	 *
	 * @return void
	 */
	public function test_admin_conflict_preserves_form_and_points_to_existing_mapping() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		$page_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$data    = array( 'type' => 'subpath', 'value' => '/reserved', 'page_id' => $page_id, 'active' => 1 );
		$first   = KKLPM_Domain_Map_Repository::insert_mapping( $data );
		$second  = KKLPM_Domain_Map_Repository::insert_mapping( array_merge( $data, array( 'value' => '/editable' ) ) );
		$admin   = $this->recording_admin_page();
		$_POST   = array(
			'mapping_id' => $second,
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping' => array_merge( $data, array( 'value' => '/reserved/', 'is_canonical' => 1 ) ),
		);
		$admin->handle_save_action();
		$this->assertSame( 'conflict', $admin->notice );
		$this->assertSame( $first, $admin->args['kklpm_conflict'] );
		$this->assertSame( $second, $admin->args['edit'] );
		$this->assertArrayNotHasKey( 'mapping', $admin->args );
		$this->assertArrayNotHasKey( 'value', $admin->args );
		$_GET = array_merge( $admin->args, array( 'kklpm_notice' => $admin->notice ) );

		try {
			ob_start();
			( new KKLPM_Domain_Router_Admin_Page() )->render_page();
			$html = (string) ob_get_clean();
			$this->assertStringContainsString( 'already handled by active mapping #' . $first, $html );
			$this->assertStringContainsString( esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url( array( 'edit' => $first ) ) ), $html );
			$this->assertStringContainsString( 'name="mapping_id" value="' . $second . '"', $html );
			$this->assertStringContainsString( 'value="/reserved/"', $html );
			$this->assertSame( '/editable', KKLPM_Domain_Map_Repository::get_mapping( $second )['value'] );
			// The same token does not recover another administrator's submitted values.
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			ob_start();
			( new KKLPM_Domain_Router_Admin_Page() )->render_page();
			$other_html = (string) ob_get_clean();
			$this->assertStringNotContainsString( 'value="/reserved/"', $other_html );
			$this->assertStringContainsString( 'value="/editable"', $other_html );
		} finally {
			delete_transient( 'kklpm_form_' . $user_id . '_' . $admin->args['kklpm_form'] );
		}
	}

	/**
	 * The row action cannot bypass repository conflict protection.
	 *
	 * @return void
	 */
	public function test_admin_toggle_refuses_an_active_address_conflict() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$data    = array( 'type' => 'external', 'value' => 'promo.example.org', 'page_id' => $page_id, 'active' => 1 );
		$first   = KKLPM_Domain_Map_Repository::insert_mapping( $data );
		$next    = KKLPM_Domain_Map_Repository::insert_mapping( array_merge( $data, array( 'active' => 0 ) ) );
		$before  = KKLPM_Domain_Map_Repository::get_all_mappings();
		$admin   = $this->recording_admin_page();
		$_REQUEST = array(
			'action' => 'kklpm_domain_router_toggle_mapping',
			'mapping_id' => $next,
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( 'kklpm_domain_router_toggle_mapping:' . $next ),
		);

		$admin->handle_toggle_action();

		$this->assertSame( 'conflict', $admin->notice );
		$this->assertSame( $first, $admin->args['kklpm_conflict'] );
		$this->assertSame( $before, KKLPM_Domain_Map_Repository::get_all_mappings() );
	}

	/**
	 * Captures redirects while exercising the real form recovery implementation.
	 *
	 * @return KKLPM_Domain_Router_Admin_Page
	 */
	protected function recording_admin_page() {
		return new class() extends KKLPM_Domain_Router_Admin_Page {
			public $notice;
			public $args;
			protected function redirect_with_notice( $notice ) {
				$this->notice = $notice;
				$this->args   = $this->notice_args;
			}
		};
	}

	/**
	 * Clears the plugin-owned fixture table.
	 *
	 * @return void
	 */
	protected function clear_mappings() {
		global $wpdb;
		$table = KKLPM_Domain_Map_Repository::get_table_name();
		$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
