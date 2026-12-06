<?php
/**
 * Integration tests for the domain map repository.
 *
 * @package KKLPM
 */

/**
 * Verifies custom table CRUD and normalization behavior.
 */
class KKLPMDomainRouterRepositoryTest extends WP_UnitTestCase {

	/**
	 * Cleans the plugin-owned table before each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		KKLPM_Domain_Map_Repository::create_table();
		$this->truncate_domain_map_table();
	}

	/**
	 * Cleans the plugin-owned table after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->truncate_domain_map_table();
		parent::tear_down();
	}

	/**
	 * Ensures CRUD operations persist normalized data, including `lang`.
	 *
	 * @return void
	 */
	public function test_repository_insert_update_and_delete_mapping() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => ' Promo.Example.com:443 ',
				'page_id' => $page_id,
				'active'  => 1,
				'is_canonical' => 1,
				'lang'    => 'en',
			)
		);

		$this->assertIsInt( $mapping_id );

		$mapping = KKLPM_Domain_Map_Repository::get_mapping( $mapping_id );

		$this->assertSame( 'subdomain', $mapping['type'] );
		$this->assertSame( 'promo.example.com', $mapping['value'] );
		$this->assertSame( (string) $page_id, $mapping['page_id'] );
		$this->assertSame( '1', $mapping['active'] );
		$this->assertSame( '1', $mapping['is_canonical'] );
		$this->assertSame( 'en', $mapping['lang'] );

		$this->assertTrue(
			KKLPM_Domain_Map_Repository::update_mapping(
				$mapping_id,
				array(
					'type'    => 'subpath',
					'value'   => 'campaign/',
					'page_id' => $page_id,
					'active'  => 0,
					'is_canonical' => 0,
					'lang'    => '',
				)
			)
		);

		$updated_mapping = KKLPM_Domain_Map_Repository::get_mapping( $mapping_id );

		$this->assertSame( 'subpath', $updated_mapping['type'] );
		$this->assertSame( '/campaign', $updated_mapping['value'] );
		$this->assertSame( '0', $updated_mapping['active'] );
		$this->assertSame( '0', $updated_mapping['is_canonical'] );
		$this->assertNull( $updated_mapping['lang'] );

		$this->assertTrue( KKLPM_Domain_Map_Repository::delete_mapping( $mapping_id ) );
		$this->assertNull( KKLPM_Domain_Map_Repository::get_mapping( $mapping_id ) );
	}

	/**
	 * Ensures find_request_candidates() finds the active host and path matches in one call.
	 *
	 * Values are matched in their normalized form; inactive and unrelated mappings are left out.
	 *
	 * @return void
	 */
	public function test_find_request_candidates_matches_active_host_and_path_mappings_in_one_call() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		$subdomain_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'Promo.Example.org',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'promo.example.org',
				'page_id' => $page_id,
				'active'  => 0,
			)
		);

		$subpath_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'unrelated.example.net',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$candidates    = KKLPM_Domain_Map_Repository::find_request_candidates( 'promo.example.org', '/promo' );
		$candidate_ids = array_map( 'intval', wp_list_pluck( $candidates, 'id' ) );

		$this->assertCount( 2, $candidates );
		$this->assertContains( $subdomain_id, $candidate_ids );
		$this->assertContains( $subpath_id, $candidate_ids );
	}

	/**
	 * Ensures the canonical flag remains unique per page after inserts and updates.
	 *
	 * @return void
	 */
	public function test_repository_keeps_only_one_canonical_mapping_per_page() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		$first_mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.org',
				'page_id' => $page_id,
				'active'  => 1,
				'is_canonical' => 1,
			)
		);
		$second_mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'landing.example.net',
				'page_id' => $page_id,
				'active'  => 1,
				'is_canonical' => 1,
			)
		);

		// Insert: the newest canonical mapping takes the flag.
		$this->assertSame( '0', KKLPM_Domain_Map_Repository::get_mapping( $first_mapping_id )['is_canonical'] );
		$this->assertSame( '1', KKLPM_Domain_Map_Repository::get_mapping( $second_mapping_id )['is_canonical'] );
		$this->assertSame( $second_mapping_id, (int) KKLPM_Domain_Map_Repository::get_canonical_mapping_for_page( $page_id )['id'] );

		// Update: making the first mapping canonical again clears the flag from the second.
		$this->assertTrue(
			KKLPM_Domain_Map_Repository::update_mapping(
				$first_mapping_id,
				array(
					'type'         => 'subdomain',
					'value'        => 'promo.example.org',
					'page_id'      => $page_id,
					'active'       => 1,
					'is_canonical' => 1,
				)
			)
		);

		$this->assertSame( '1', KKLPM_Domain_Map_Repository::get_mapping( $first_mapping_id )['is_canonical'] );
		$this->assertSame( '0', KKLPM_Domain_Map_Repository::get_mapping( $second_mapping_id )['is_canonical'] );
	}

	/**
	 * Ensures updating or deleting a missing mapping fails and leaves the page's canonical mapping untouched.
	 *
	 * @return void
	 */
	public function test_update_and_delete_of_missing_mapping_return_false_and_keep_existing_canonical() {
		$page_id      = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$canonical_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		$updated = KKLPM_Domain_Map_Repository::update_mapping(
			$canonical_id + 1000,
			array(
				'type'         => 'subpath',
				'value'        => '/ghost',
				'page_id'      => $page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		$this->assertFalse( $updated );
		$this->assertFalse( KKLPM_Domain_Map_Repository::delete_mapping( $canonical_id + 1000 ) );
		$this->assertSame( '1', KKLPM_Domain_Map_Repository::get_mapping( $canonical_id )['is_canonical'] );
		$this->assertCount( 1, KKLPM_Domain_Map_Repository::get_all_mappings() );
	}

	/**
	 * Ensures saving an existing mapping without changes still counts as a successful update.
	 *
	 * @return void
	 */
	public function test_update_existing_mapping_without_changes_returns_true() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$data    = array(
			'type'         => 'subdomain',
			'value'        => 'promo.example.org',
			'page_id'      => $page_id,
			'active'       => 1,
			'is_canonical' => 0,
		);

		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping( $data );

		$this->assertTrue( KKLPM_Domain_Map_Repository::update_mapping( $mapping_id, $data ) );
	}

	/**
	 * Ensures unsupported mapping types are rejected early.
	 *
	 * @return void
	 */
	public function test_repository_rejects_unsupported_mapping_type() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		$this->assertFalse(
			KKLPM_Domain_Map_Repository::insert_mapping(
				array(
					'type'    => 'wildcard',
					'value'   => '*.example.org',
					'page_id' => $page_id,
					'active'  => 1,
				)
			)
		);
	}

	/**
	 * Ensures non-scalar fields are rejected without PHP warnings instead of being cast ("Array", page ID 1).
	 *
	 * @return void
	 */
	public function test_repository_rejects_non_scalar_fields() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$valid   = array( 'type' => 'subpath', 'value' => '/scalar-only', 'page_id' => $page_id, 'active' => 1 );

		foreach ( array( 'type', 'value', 'page_id', 'lang' ) as $field ) {
			$this->assertFalse( KKLPM_Domain_Map_Repository::insert_mapping( array_merge( $valid, array( $field => array( 'x' ) ) ) ), $field );
		}

		$this->assertCount( 0, KKLPM_Domain_Map_Repository::get_all_mappings() );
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
