<?php
/**
 * Integration tests for the Domain Router admin page.
 *
 * @package KKLPM
 */

/**
 * Verifies CRUD actions and sanitization for the admin UI layer.
 */
class KKLPMDomainRouterAdminPageTest extends WP_UnitTestCase {

	/**
	 * Admin page instance under test.
	 *
	 * @var KKLPM_Domain_Router_Admin_Page
	 */
	protected $admin_page;

	/**
	 * Request method restored after each test.
	 *
	 * @var string|null
	 */
	protected $original_request_method;

	/**
	 * Prepare a clean state for each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->original_request_method = $_SERVER['REQUEST_METHOD'] ?? null;
		$_SERVER['REQUEST_METHOD']     = 'GET';
		KKLPM_Domain_Map_Repository::create_table();
		$this->truncate_domain_map_table();
		$this->admin_page = new KKLPM_Domain_Router_Admin_Page();
		wp_set_current_user(
			self::factory()->user->create(
				array(
					'role' => 'administrator',
				)
			)
		);
		$_GET  = array();
		$_POST = array();
	}

	/**
	 * Reset superglobals and table content after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->truncate_domain_map_table();
		wp_set_current_user( 0 );
		unset( $GLOBALS['kklpm_test_pll_current_language'] );
		unset( $GLOBALS['kklpm_test_pll_languages_list'] );
		unset( $GLOBALS['kklpm_test_pll_translations'] );
		unset( $GLOBALS['kklpm_test_pll_default_language'] );
		KKLPM_Language_Adapter_Resolver::reset();
		$_GET  = array();
		$_POST = array();
		set_current_screen( 'front' );
		if ( null === $this->original_request_method ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $this->original_request_method;
		}
		parent::tear_down();
	}

	/**
	 * Ensures create action persists sanitized mapping data.
	 *
	 * @return void
	 */
	public function test_handle_save_action_creates_mapping() {
		$page_id = $this->create_landing_page( 'admin-created' );

		$_POST = array(
			'action'                                      => 'kklpm_domain_router_save_mapping',
			'mapping_id'                                  => '0',
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'                                     => array(
				'type'         => 'subpath',
				'value'        => ' campaign/ ',
				'page_id'      => (string) $page_id,
				'active'       => '1',
				'is_canonical' => '1',
			),
		);

		$this->admin_page->handle_save_action();

		$mappings = KKLPM_Domain_Map_Repository::get_all_mappings();

		$this->assertCount( 1, $mappings );
		$this->assertSame( '/campaign', $mappings[0]['value'] );
		$this->assertSame( 'subpath', $mappings[0]['type'] );
		$this->assertSame( '1', $mappings[0]['is_canonical'] );
		$this->assertNull( $mappings[0]['lang'] );
	}

	/**
	 * Ensures a user without kklpm_manage_domain_router is denied the settings page.
	 *
	 * Editors get kklpm_manage_landing_pages by default but must not get
	 * kklpm_manage_domain_router, so this also verifies the two capabilities
	 * stay independent.
	 *
	 * @return void
	 */
	public function test_render_page_rejects_user_without_domain_router_capability() {
		wp_set_current_user(
			self::factory()->user->create(
				array(
					'role' => 'editor',
				)
			)
		);

		$this->expectException( WPDieException::class );

		$this->admin_page->render_page();
	}

	/**
	 * Ensures a user without kklpm_manage_domain_router cannot submit mapping changes.
	 *
	 * @return void
	 */
	public function test_handle_save_action_rejects_user_without_domain_router_capability() {
		$page_id = $this->create_published_page( 'admin-blocked' );

		wp_set_current_user(
			self::factory()->user->create(
				array(
					'role' => 'editor',
				)
			)
		);

		$_POST = array(
			'action'                                      => 'kklpm_domain_router_save_mapping',
			'mapping_id'                                  => '0',
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'                                     => array(
				'type'         => 'subpath',
				'value'        => 'blocked',
				'page_id'      => (string) $page_id,
				'active'       => '1',
				'is_canonical' => '0',
			),
		);

		$this->expectException( WPDieException::class );

		$this->admin_page->handle_save_action();
	}

	/**
	 * Ensures a scheme-prefixed Value is rejected instead of silently persisted.
	 *
	 * @return void
	 */
	public function test_handle_save_action_rejects_scheme_prefixed_value() {
		$page_id = $this->create_published_page( 'admin-scheme-rejected' );

		$_POST = array(
			'action'                                      => 'kklpm_domain_router_save_mapping',
			'mapping_id'                                  => '0',
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'                                     => array(
				'type'         => 'subdomain',
				'value'        => 'http://promo.example.com',
				'page_id'      => (string) $page_id,
				'active'       => '1',
				'is_canonical' => '0',
			),
		);

		// admin-post.php handlers normally exit() after wp_safe_redirect(); headers
		// are already sent in the test environment, so redirect_with_notice() just
		// returns instead, letting execution reach this assertion.
		$this->admin_page->handle_save_action();

		$this->assertCount( 0, KKLPM_Domain_Map_Repository::get_all_mappings() );
	}

	/**
	 * Ensures invalid subpaths cannot overwrite an existing mapping or its canonical flag.
	 *
	 * @return void
	 */
	public function test_handle_save_action_rejects_subpath_query_and_fragment() {
		$page_id = $this->create_published_page( 'admin-invalid-subpath' );
		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/original', 'page_id' => $page_id, 'active' => 1, 'is_canonical' => 1 )
		);
		$original = KKLPM_Domain_Map_Repository::get_mapping( $mapping_id );

		foreach ( array( '/promo?x=1', '/promo#details' ) as $value ) {
			foreach ( array( 0, $mapping_id ) as $submitted_id ) {
				$_POST = array(
					'mapping_id' => $submitted_id,
					KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
					'mapping' => array( 'type' => 'subpath', 'value' => $value, 'page_id' => $page_id, 'active' => 1, 'is_canonical' => 1 ),
				);
				$this->admin_page->handle_save_action();
				$this->assertSame( array( $original ), KKLPM_Domain_Map_Repository::get_all_mappings() );
			}
		}
	}

	/**
	 * Ensures a percent-encoded subpath is stored decoded, not stripped into a different path.
	 *
	 * @return void
	 */
	public function test_handle_save_action_decodes_percent_encoded_subpath() {
		$page_id = $this->create_landing_page( 'admin-encoded-subpath' );

		$_POST = array(
			'mapping_id' => '0',
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'    => array( 'type' => 'subpath', 'value' => '/citt%C3%A0', 'page_id' => (string) $page_id, 'active' => '1', 'is_canonical' => '0' ),
		);

		$this->admin_page->handle_save_action();

		$mappings = KKLPM_Domain_Map_Repository::get_all_mappings();
		$this->assertCount( 1, $mappings );
		$this->assertSame( '/città', $mappings[0]['value'] );
	}

	/**
	 * Provides invalid submissions with the notice each one must produce.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public function invalid_mapping_submission_provider() {
		return array(
			'missing page'        => array( array( 'page_id' => '999999' ), 'invalid_page' ),
			'post instead of page' => array( array( 'page_id' => 'post' ), 'invalid_page' ),
			'trashed page'        => array( array( 'page_id' => 'trash' ), 'invalid_page' ),
			'array as page'       => array( array( 'page_id' => array( '1' ) ), 'invalid_page' ),
			'negative page'       => array( array( 'page_id' => 'negative' ), 'invalid_page' ),
			'array as value'      => array( array( 'value' => array( '/promo' ) ), 'invalid_empty' ),
			'root subpath'        => array( array( 'value' => '/' ), 'invalid_root_path' ),
			'too long'            => array( array( 'value' => '/' . str_repeat( 'a', 255 ) ), 'invalid_too_long' ),
			'malformed host'      => array( array( 'type' => 'subdomain', 'value' => '-a..b-' ), 'invalid_host_format' ),
			'control character'   => array( array( 'value' => '/a%01b' ), 'invalid_control_chars' ),
			'null byte'           => array( array( 'value' => '/a%00b' ), 'invalid_control_chars' ),
		);
	}

	/**
	 * Ensures invalid submissions are rejected with a specific notice, without PHP warnings or saved rows.
	 *
	 * @dataProvider invalid_mapping_submission_provider
	 *
	 * @param array<string, mixed> $overrides       Fields that replace the valid defaults.
	 * @param string               $expected_notice Expected notice slug.
	 * @return void
	 */
	public function test_handle_save_action_rejects_invalid_submission( $overrides, $expected_notice ) {
		$page_id = $this->create_published_page( 'admin-invalid-submission' );

		if ( isset( $overrides['page_id'] ) && 'post' === $overrides['page_id'] ) {
			$overrides['page_id'] = (string) self::factory()->post->create( array( 'post_type' => 'post' ) );
		} elseif ( isset( $overrides['page_id'] ) && 'trash' === $overrides['page_id'] ) {
			$overrides['page_id'] = (string) self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'trash' ) );
		} elseif ( isset( $overrides['page_id'] ) && 'negative' === $overrides['page_id'] ) {
			// The negative of an existing page must stay invalid, not become that page (absint() would).
			$overrides['page_id'] = '-' . $page_id;
		}

		$admin = new class() extends KKLPM_Domain_Router_Admin_Page {
			/**
			 * Last notice slug passed to the redirect.
			 *
			 * @var string
			 */
			public $notice = '';

			/**
			 * Records the notice instead of redirecting.
			 *
			 * @param string $notice Notice slug.
			 * @return void
			 */
			protected function redirect_with_notice( $notice ) {
				$this->notice = $notice;
			}
		};

		$_POST = array(
			'mapping_id' => '0',
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'    => array_merge(
				array( 'type' => 'subpath', 'value' => '/valid-promo', 'page_id' => (string) $page_id, 'active' => '1', 'is_canonical' => '0' ),
				$overrides
			),
		);

		$admin->handle_save_action();

		$this->assertSame( $expected_notice, $admin->notice );
		$this->assertCount( 0, KKLPM_Domain_Map_Repository::get_all_mappings() );

		$_GET = array( 'kklpm_notice' => $expected_notice );
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'notice notice-error', $html );
		$this->assertStringNotContainsString( 'Unable to save the mapping. Check the submitted values.', $html );
	}

	/**
	 * A rejected value keeps the submitted form and the edit mode, and marks the Value field.
	 *
	 * @return void
	 */
	public function test_rejected_value_keeps_submitted_form_and_marks_value_field() {
		$page_id    = $this->create_landing_page( 'admin-kept-form' );
		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/original', 'page_id' => $page_id, 'active' => 1, 'is_canonical' => 1 )
		);
		$original   = KKLPM_Domain_Map_Repository::get_all_mappings();

		foreach ( array( 0, $mapping_id ) as $submitted_id ) {
			$admin = $this->recording_admin_page();
			$_POST = array(
				'mapping_id' => (string) $submitted_id,
				KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
				'mapping'    => array( 'type' => 'subpath', 'value' => '/promo?x=1', 'page_id' => (string) $page_id, 'active' => '1', 'is_canonical' => '1' ),
			);
			$admin->handle_save_action();

			$this->assertSame( 'invalid_path_format', $admin->notice );
			$this->assertArrayHasKey( 'kklpm_form', $admin->args );
			$this->assertArrayNotHasKey( 'value', $admin->args );
			$this->assertArrayNotHasKey( 'mapping', $admin->args );
			if ( $submitted_id > 0 ) {
				$this->assertSame( $mapping_id, $admin->args['edit'] );
			} else {
				$this->assertArrayNotHasKey( 'edit', $admin->args );
			}
			$this->assertSame( $original, KKLPM_Domain_Map_Repository::get_all_mappings() );

			$_GET = array_merge( $admin->args, array( 'kklpm_notice' => $admin->notice ) );
			ob_start();
			( new KKLPM_Domain_Router_Admin_Page() )->render_page();
			$html = (string) ob_get_clean();

			$this->assertStringContainsString( $submitted_id > 0 ? '>Edit Mapping</h2>' : '>Add Mapping</h2>', $html );
			$this->assertStringContainsString( 'name="mapping_id" value="' . $submitted_id . '"', $html );
			$this->assertStringContainsString( 'value="/promo?x=1"', $html );
			$this->assertStringContainsString( 'id="kklpm-form-error"', $html );
			$this->assertSame( array( 'true', 'kklpm-form-error', true ), $this->get_error_attributes( $html, 'input', 'kklpm-domain-value' ) );
			$this->assertSame( array( null, null, null ), $this->get_error_attributes( $html, 'select', 'kklpm-domain-page' ) );
			$this->assertSame( 1, substr_count( $html, '<tr class="form-invalid">' ) );

			delete_transient( 'kklpm_form_' . get_current_user_id() . '_' . $admin->args['kklpm_form'] );
		}

		// A notice code that does not exist in the URL marks no field.
		$_GET = array( 'kklpm_notice' => 'invalid_unknown' );
		ob_start();
		( new KKLPM_Domain_Router_Admin_Page() )->render_page();
		$html = (string) ob_get_clean();
		$this->assertSame( array( null, null, null ), $this->get_error_attributes( $html, 'input', 'kklpm-domain-value' ) );
		$this->assertStringNotContainsString( 'form-invalid', $html );
	}

	/**
	 * Provides rejected submissions with the type and value the kept form may hold.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string, 2: string}>
	 */
	public function rejected_form_draft_provider() {
		return array(
			'control character'   => array( array( 'type' => 'subpath', 'value' => '/a%01b' ), 'subpath', '' ),
			'too long'            => array( array( 'type' => 'subpath', 'value' => '/' . str_repeat( 'a', 300 ) ), 'subpath', '' ),
			'long value with URL' => array( array( 'type' => 'external', 'value' => 'https://' . str_repeat( 'a', 300 ) . '.example.com' ), 'external', '' ),
			'unknown type'        => array( array( 'type' => 'bogus', 'value' => '/bogus-promo' ), '', '/bogus-promo' ),
			'URL prefix'          => array( array( 'type' => 'subdomain', 'value' => 'https://promo.example.com' ), 'subdomain', 'https://promo.example.com' ),
		);
	}

	/**
	 * The kept form holds only values within the contract of a mapping: no control characters, no value longer
	 * than a mapping can be and no unknown type. Other rejected values stay, so the user can correct them.
	 *
	 * @dataProvider rejected_form_draft_provider
	 *
	 * @param array<string, string> $fields         Submitted type and value.
	 * @param string                $expected_type  Type kept in the form.
	 * @param string                $expected_value Value kept in the form.
	 * @return void
	 */
	public function test_rejected_form_keeps_only_values_within_the_mapping_contract( $fields, $expected_type, $expected_value ) {
		$page_id = $this->create_published_page( 'admin-form-draft' );
		$admin   = $this->recording_admin_page();
		$_POST   = array(
			'mapping_id' => '0',
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'    => array_merge( $fields, array( 'page_id' => (string) $page_id, 'active' => '1', 'is_canonical' => '0' ) ),
		);

		$admin->handle_save_action();

		$this->assertCount( 0, KKLPM_Domain_Map_Repository::get_all_mappings() );
		$this->assertArrayHasKey( 'kklpm_form', $admin->args );

		$key    = 'kklpm_form_' . get_current_user_id() . '_' . $admin->args['kklpm_form'];
		$stored = get_transient( $key );
		delete_transient( $key );

		$this->assertIsArray( $stored );
		$this->assertSame( $expected_type, $stored['mapping']['type'] );
		$this->assertSame( $expected_value, $stored['mapping']['value'] );
		$this->assertSame( $page_id, $stored['mapping']['page_id'] );
	}

	/**
	 * A rejected page keeps the submitted form and marks the Landing Page field.
	 *
	 * @return void
	 */
	public function test_rejected_page_keeps_submitted_form_and_marks_page_field() {
		// wp_dropdown_pages() prints no select at all when the site has no pages.
		$this->create_landing_page( 'admin-existing-page' );
		$admin = $this->recording_admin_page();
		$_POST = array(
			'mapping_id' => '0',
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'    => array( 'type' => 'subpath', 'value' => '/kept-promo', 'page_id' => '999999', 'active' => '1', 'is_canonical' => '0' ),
		);
		$admin->handle_save_action();

		$this->assertSame( 'invalid_page', $admin->notice );
		$this->assertArrayHasKey( 'kklpm_form', $admin->args );
		$this->assertCount( 0, KKLPM_Domain_Map_Repository::get_all_mappings() );

		$_GET = array_merge( $admin->args, array( 'kklpm_notice' => $admin->notice ) );
		ob_start();
		( new KKLPM_Domain_Router_Admin_Page() )->render_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'value="/kept-promo"', $html );
		$this->assertSame( array( 'true', 'kklpm-form-error', true ), $this->get_error_attributes( $html, 'select', 'kklpm-domain-page' ) );
		$this->assertSame( array( null, null, null ), $this->get_error_attributes( $html, 'input', 'kklpm-domain-value' ) );
		$this->assertSame( 1, substr_count( $html, '<tr class="form-invalid">' ) );

		delete_transient( 'kklpm_form_' . get_current_user_id() . '_' . $admin->args['kklpm_form'] );
	}

	/**
	 * An array in edit or kklpm_conflict is ignored: absint() would turn it into 1 and open mapping #1.
	 *
	 * @return void
	 */
	public function test_non_scalar_mapping_references_in_the_url_are_ignored() {
		global $wpdb;

		$page_id    = $this->create_published_page( 'spring-launch' );
		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/spring', 'page_id' => $page_id, 'active' => 1 )
		);
		// absint() turns any non-empty array into 1: the mapping must have that ID for the defect to show.
		$wpdb->update( KKLPM_Domain_Map_Repository::get_table_name(), array( 'id' => 1 ), array( 'id' => $mapping_id ) );
		$this->assertNotNull( KKLPM_Domain_Map_Repository::get_mapping( 1 ) );

		$_GET = array(
			'edit'           => array( '7' ),
			'kklpm_notice'   => 'conflict',
			'kklpm_conflict' => array( '7' ),
		);
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '>Add Mapping</h2>', $html );
		$this->assertStringNotContainsString( 'Editing <code>', $html );
		$this->assertStringNotContainsString( 'kklpm-mapping--editing', $html );
		$this->assertStringNotContainsString( '<code>/spring</code> →', $html );
	}

	/**
	 * Edit mode names the mapping, offers Cancel, highlights its row and focuses the Value field.
	 *
	 * @return void
	 */
	public function test_edit_mode_shows_mapping_context() {
		$page_id    = $this->create_published_page( 'spring-launch' );
		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/spring', 'page_id' => $page_id, 'active' => 1 )
		);
		KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/other', 'page_id' => $page_id, 'active' => 1 ) );
		$edit_url = esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url( array( 'edit' => $mapping_id ) ) ) . '#kklpm-mapping-form';

		// Add mode: no context, no Cancel, no highlighted row, no focus.
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'kklpm-mapping-context', $html );
		$this->assertStringNotContainsString( '>Cancel</a>', $html );
		$this->assertStringNotContainsString( 'kklpm-mapping--editing', $html );
		$this->assertSame( array( null, null, null ), $this->get_error_attributes( $html, 'input', 'kklpm-domain-value' ) );
		$this->assertStringContainsString( 'href="' . $edit_url . '"', $html );
		$this->assertStringContainsString( 'id="kklpm-mapping-form"', $html );

		// Edit mode.
		$_GET = array( 'edit' => (string) $mapping_id );
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '>Edit Mapping</h2>', $html );
		$this->assertStringContainsString( 'Editing <code>/spring</code> → Spring Launch (#' . $page_id . ').', $html );
		$this->assertStringContainsString( '<a href="' . esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url() ) . '" class="button">Cancel</a>', $html );
		$this->assertSame( 1, substr_count( $html, 'kklpm-mapping--editing' ) );
		$this->assertMatchesRegularExpression( '#<tr class="kklpm-mapping--editing" aria-current="true">\s*<td>' . $mapping_id . '</td>#', $html );
		$this->assertSame( true, $this->get_error_attributes( $html, 'input', 'kklpm-domain-value' )[2] );

		// An error field keeps the focus instead of Value.
		$_GET = array( 'edit' => (string) $mapping_id, 'kklpm_notice' => 'invalid_page' );
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();
		$this->assertNull( $this->get_error_attributes( $html, 'input', 'kklpm-domain-value' )[2] );
		$this->assertSame( true, $this->get_error_attributes( $html, 'select', 'kklpm-domain-page' )[2] );
	}

	/**
	 * Inactive mappings have a dimmed row and every status is a labelled badge.
	 *
	 * @return void
	 */
	public function test_inactive_mappings_are_recognizable_in_the_list() {
		$page_id  = $this->create_published_page( 'status-badges' );
		$active   = KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/on', 'page_id' => $page_id, 'active' => 1 ) );
		$inactive = KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/off', 'page_id' => $page_id, 'active' => 0 ) );

		// The inactive row is also the one being edited: both classes apply.
		$_GET = array( 'edit' => (string) $inactive );
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '#<tr>\s*<td>' . $active . '</td>#', $html );
		$this->assertMatchesRegularExpression( '#<tr class="kklpm-mapping--inactive kklpm-mapping--editing" aria-current="true">\s*<td>' . $inactive . '</td>#', $html );
		$this->assertSame( 1, substr_count( $html, 'kklpm-mapping--inactive' ) );
		$this->assertStringContainsString( '<span class="kklpm-badge kklpm-badge--active">Active</span>', $html );
		$this->assertStringContainsString( '<span class="kklpm-badge kklpm-badge--inactive">Inactive</span>', $html );
	}

	/**
	 * Only Disable carries a confirmation message, which names the route.
	 *
	 * @return void
	 */
	public function test_only_disable_asks_for_confirmation() {
		$page_id = $this->create_published_page( 'confirm-disable' );
		KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/spring', 'page_id' => $page_id, 'active' => 1 ) );
		KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/autumn', 'page_id' => $page_id, 'active' => 0 ) );

		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();

		$confirmations = array();
		$processor     = new WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$message = $processor->get_attribute( 'data-kklpm-confirm' );

			if ( null !== $message ) {
				$confirmations[] = array( $message, false !== strpos( (string) $processor->get_attribute( 'href' ), 'kklpm_domain_router_toggle_mapping' ) );
			}
		}

		$this->assertSame(
			array( array( 'Disable mapping /spring? The landing page will stop responding at this address.', true ) ),
			$confirmations
		);
	}

	/**
	 * Pages that are not public are marked in the select, warned about under it and flagged in the list.
	 *
	 * @return void
	 */
	public function test_pages_that_are_not_public_are_marked() {
		$public  = $this->create_published_page( 'public-landing' );
		$plain   = $this->create_published_page( 'plain-page' );
		$draft   = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Draft Landing' ) );
		$private = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'private', 'post_title' => 'Private Landing' ) );
		foreach ( array( $public, $draft, $private ) as $page_id ) {
			update_post_meta( $page_id, KKLPM_Landing_Page_Meta::ENABLED, '1' );
		}
		KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/public', 'page_id' => $public, 'active' => 1 ) );
		KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/plain', 'page_id' => $plain, 'active' => 1 ) );
		$draft_mapping = KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/draft', 'page_id' => $draft, 'active' => 1 ) );
		KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/private', 'page_id' => $private, 'active' => 0 ) );

		// Core filters list_pages on its privacy screen and needs a current screen, as in the real admin.
		set_current_screen( 'landing-pages_page_' . KKLPM_Domain_Router_Admin_Page::PAGE_SLUG );

		// Add mode: statuses in the select, warning present but hidden and not referenced.
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();

		$this->assertSame( array( '1', 'Public Landing' ), $this->get_page_option( $html, $public ) );
		$this->assertSame( array( '0', 'Draft Landing (Draft)' ), $this->get_page_option( $html, $draft ) );
		$this->assertSame( array( '0', 'Private Landing (Private)' ), $this->get_page_option( $html, $private ) );
		$this->assertMatchesRegularExpression( '#<p id="kklpm-page-status-warning" class="description kklpm-page-status-warning" hidden>#', $html );
		$this->assertNull( $this->get_error_attributes( $html, 'select', 'kklpm-domain-page' )[1] );

		// List: page status and disabled landing as badges, also on inactive mappings.
		$this->assertMatchesRegularExpression( '#Draft Landing \(\#' . $draft . '\)\s*<span class="kklpm-badge kklpm-badge--warning">Draft</span>#', $html );
		$this->assertMatchesRegularExpression( '#Private Landing \(\#' . $private . '\)\s*<span class="kklpm-badge kklpm-badge--warning">Private</span>#', $html );
		$this->assertMatchesRegularExpression( '#Plain Page \(\#' . $plain . '\)\s*<span class="kklpm-badge kklpm-badge--warning">Landing disabled</span>#', $html );
		$this->assertMatchesRegularExpression( '#Public Landing \(\#' . $public . '\)\s*</td>#', $html );

		// Editing a mapping to a draft: the warning is visible and describes the select.
		$_GET = array( 'edit' => (string) $draft_mapping );
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();
		$this->assertMatchesRegularExpression( '#<p id="kklpm-page-status-warning" class="description kklpm-page-status-warning">#', $html );
		$this->assertSame( 'kklpm-page-status-warning', $this->get_error_attributes( $html, 'select', 'kklpm-domain-page' )[1] );
	}

	/**
	 * Reads the data-public attribute and the label of a page option.
	 *
	 * @param string $html    Rendered page.
	 * @param int    $page_id Page ID.
	 * @return array{0: mixed, 1: string}
	 */
	protected function get_page_option( $html, $page_id ) {
		if ( ! preg_match( '#<option[^>]*value="' . $page_id . '"[^>]*>(.*?)</option>#s', $html, $match ) ) {
			$this->fail( 'Option for page #' . $page_id . ' not found.' );
		}

		$processor = new WP_HTML_Tag_Processor( $match[0] );
		$processor->next_tag( array( 'tag_name' => 'option' ) );

		return array( $processor->get_attribute( 'data-public' ), trim( html_entity_decode( $match[1] ) ) );
	}

	/**
	 * Success messages name the saved route; a mapping that no longer exists falls back to the generic text.
	 *
	 * @return void
	 */
	public function test_success_notices_name_the_route() {
		$page_id = $this->create_landing_page( 'notice-route' );
		$admin   = $this->recording_admin_page();
		$_POST   = array(
			'mapping_id' => '0',
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'    => array( 'type' => 'subpath', 'value' => '/spring', 'page_id' => (string) $page_id, 'active' => '1', 'is_canonical' => '0' ),
		);
		$admin->handle_save_action();
		$mapping_id = (int) KKLPM_Domain_Map_Repository::get_all_mappings()[0]['id'];
		$this->assertSame( 'created', $admin->notice );
		$this->assertSame( $mapping_id, $admin->args['kklpm_mapping'] );
		$this->assertStringContainsString( 'Mapping <code>/spring</code> created.', $this->render_with_query( $admin ) );

		$admin = $this->recording_admin_page();
		$_POST = array(
			'mapping_id' => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'    => array( 'type' => 'subpath', 'value' => '/summer', 'page_id' => (string) $page_id, 'active' => '1', 'is_canonical' => '0' ),
		);
		$admin->handle_save_action();
		$this->assertSame( 'updated', $admin->notice );
		$this->assertStringContainsString( 'Mapping <code>/summer</code> updated.', $this->render_with_query( $admin ) );

		foreach ( array( 'disabled', 'enabled' ) as $expected ) {
			$admin    = $this->recording_admin_page();
			$_REQUEST = array(
				'action'     => 'kklpm_domain_router_toggle_mapping',
				'mapping_id' => (string) $mapping_id,
				KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( 'kklpm_domain_router_toggle_mapping:' . $mapping_id ),
			);
			$admin->handle_toggle_action();
			$this->assertSame( $expected, $admin->notice );
			$this->assertStringContainsString( 'Mapping <code>/summer</code> ' . $expected . '.', $this->render_with_query( $admin ) );
		}

		$_GET = array( 'kklpm_notice' => 'updated', 'kklpm_mapping' => '999999' );
		ob_start();
		$this->admin_page->render_page();
		$this->assertStringContainsString( '<p>Mapping updated.</p>', (string) ob_get_clean() );
	}

	/**
	 * Renders the page with the query arguments of a recorded redirect.
	 *
	 * @param KKLPM_Domain_Router_Admin_Page $admin Recording admin page.
	 * @return string
	 */
	protected function render_with_query( $admin ) {
		// Query arguments arrive as strings, as in the real redirect URL.
		$_GET = array_map( 'strval', array_merge( $admin->args, array( 'kklpm_notice' => $admin->notice ) ) );
		ob_start();
		( new KKLPM_Domain_Router_Admin_Page() )->render_page();
		return (string) ob_get_clean();
	}

	/**
	 * Ensures update action overwrites an existing mapping safely.
	 *
	 * @return void
	 */
	public function test_handle_save_action_updates_existing_mapping() {
		$page_id    = $this->create_published_page( 'admin-updated' );
		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.org',
				'page_id' => $page_id,
				'active'  => 1,
				'lang'    => 'en',
			)
		);

		$_POST = array(
			'action'                                      => 'kklpm_domain_router_save_mapping',
			'mapping_id'                                  => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'                                     => array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => (string) $page_id,
				'active'       => '0',
				'is_canonical' => '1',
			),
		);

		$this->admin_page->handle_save_action();

		$mapping = KKLPM_Domain_Map_Repository::get_mapping( $mapping_id );

		$this->assertSame( 'external', $mapping['type'] );
		$this->assertSame( 'landing.example.net', $mapping['value'] );
		$this->assertSame( '0', $mapping['active'] );
		$this->assertSame( '1', $mapping['is_canonical'] );
		$this->assertSame( 'en', $mapping['lang'] );
	}

	/**
	 * Ensures toggle action flips the active flag.
	 *
	 * @return void
	 */
	public function test_handle_toggle_action_flips_mapping_status() {
		$page_id    = $this->create_published_page( 'toggle-target' );
		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.org',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$_REQUEST = array(
			'action'                                            => 'kklpm_domain_router_toggle_mapping',
			'mapping_id'                                        => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( 'kklpm_domain_router_toggle_mapping:' . $mapping_id ),
		);

		$this->admin_page->handle_toggle_action();

		$mapping = KKLPM_Domain_Map_Repository::get_mapping( $mapping_id );

		$this->assertSame( '0', $mapping['active'] );
	}

	/**
	 * Ensures saving a stale mapping ID reports "not found", creates nothing and keeps the canonical mapping.
	 *
	 * @return void
	 */
	public function test_handle_save_action_reports_not_found_for_missing_mapping() {
		$page_id      = $this->create_published_page( 'stale-save' );
		$canonical_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $page_id,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);
		$admin_page   = $this->create_notice_recording_admin_page();

		$_POST = array(
			'action'                                      => 'kklpm_domain_router_save_mapping',
			'mapping_id'                                  => (string) ( $canonical_id + 1000 ),
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'                                     => array(
				'type'         => 'subpath',
				'value'        => '/ghost',
				'page_id'      => (string) $page_id,
				'active'       => '1',
				'is_canonical' => '1',
			),
		);

		$admin_page->handle_save_action();

		$this->assertSame( 'not_found', $admin_page->recorded_notice );
		$this->assertCount( 1, KKLPM_Domain_Map_Repository::get_all_mappings() );
		$this->assertSame( '1', KKLPM_Domain_Map_Repository::get_mapping( $canonical_id )['is_canonical'] );
	}

	/**
	 * Ensures deleting and toggling a stale mapping ID report "not found".
	 *
	 * @dataProvider row_action_provider
	 *
	 * @param string $action  Admin-post action name.
	 * @param string $handler Handler method name.
	 * @return void
	 */
	public function test_row_actions_report_not_found_for_missing_mapping( $action, $handler ) {
		$admin_page = $this->create_notice_recording_admin_page();
		$mapping_id = 987654;

		$_REQUEST = array(
			'action'                                          => $action,
			'mapping_id'                                      => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( $action . ':' . $mapping_id ),
		);
		if ( 'handle_delete_action' === $handler ) {
			$_SERVER['REQUEST_METHOD']   = 'POST';
			$_POST                      = $_REQUEST;
			$_POST['kklpm_confirm_delete'] = '1';
		}

		$admin_page->$handler();

		$this->assertSame( 'not_found', $admin_page->recorded_notice );
	}

	/**
	 * Provides row actions that target an existing mapping.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function row_action_provider() {
		return array(
			'delete' => array( 'kklpm_domain_router_delete_mapping', 'handle_delete_action' ),
			'toggle' => array( 'kklpm_domain_router_toggle_mapping', 'handle_toggle_action' ),
		);
	}

	/**
	 * Ensures an unchanged update and a delete succeed, report their success notices and the delete removes the row.
	 *
	 * @return void
	 */
	public function test_update_and_delete_report_success_for_existing_mapping() {
		$page_id    = $this->create_published_page( 'existing-target' );
		update_post_meta( $page_id, KKLPM_Landing_Page_Meta::HTML, '<p>Keep this page</p>' );
		$data       = array(
			'type'    => 'subdomain',
			'value'   => 'promo.example.org',
			'page_id' => $page_id,
			'active'  => 1,
		);
		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping( $data );
		$admin_page = $this->create_notice_recording_admin_page();

		// Saving unchanged values must not be reported as a failure.
		$_POST = array(
			'action'                                      => 'kklpm_domain_router_save_mapping',
			'mapping_id'                                  => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'                                     => array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.org',
				'page_id' => (string) $page_id,
				'active'  => '1',
			),
		);
		$admin_page->handle_save_action();
		$this->assertSame( 'updated', $admin_page->recorded_notice );

		$_REQUEST = array(
			'action'                                          => 'kklpm_domain_router_delete_mapping',
			'mapping_id'                                      => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( 'kklpm_domain_router_delete_mapping:' . $mapping_id ),
		);
		$_SERVER['REQUEST_METHOD']     = 'POST';
		$_POST                        = $_REQUEST;
		$_POST['kklpm_confirm_delete'] = '1';
		$admin_page->handle_delete_action();
		$this->assertSame( 'deleted', $admin_page->recorded_notice );
		$this->assertNull( KKLPM_Domain_Map_Repository::get_mapping( $mapping_id ) );
		$this->assertInstanceOf( WP_Post::class, get_post( $page_id ) );
		$this->assertSame( '<p>Keep this page</p>', get_post_meta( $page_id, KKLPM_Landing_Page_Meta::HTML, true ) );
	}

	/**
	 * Creating, editing, toggling and deleting a mapping clear the caches of its old and new addresses, even while
	 * mapped addresses are not cached.
	 *
	 * @return void
	 */
	public function test_mapping_changes_always_clear_the_caches_of_their_addresses() {
		$this->assertFalse( KKLPM_Settings_Page::is_mapped_caching_allowed() );
		$page_id = $this->create_landing_page( 'purged-target' );
		$purges  = array();
		add_action(
			'kklpm_purge_page_cache',
			static function ( $urls ) use ( &$purges ) {
				$purges[] = $urls;
			}
		);
		// A fresh purger per change, as each change is its own request.
		$admin_page = new class() extends KKLPM_Domain_Router_Admin_Page {
			/**
			 * Purger with no caching plugin: only the kklpm_purge_page_cache action fires.
			 *
			 * @return KKLPM_Page_Cache_Purger
			 */
			protected function get_purger() {
				return new KKLPM_Page_Cache_Purger( array() );
			}

			/**
			 * Skips the redirect.
			 *
			 * @param string $notice Notice slug.
			 * @return void
			 */
			protected function redirect_with_notice( $notice ) {}
		};
		$save = static function ( $mapping_id, $value ) use ( $admin_page, $page_id ) {
			$_POST = array(
				'mapping_id' => (string) $mapping_id,
				KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
				'mapping'    => array(
					'type'    => 'subdomain',
					'value'   => $value,
					'page_id' => (string) $page_id,
					'active'  => '1',
				),
			);
			$admin_page->handle_save_action();
		};

		$save( 0, 'new.example.org' );
		$mapping_id = (int) KKLPM_Domain_Map_Repository::get_all_mappings()[0]['id'];
		$save( $mapping_id, 'moved.example.org' );

		$_REQUEST = array(
			'mapping_id' => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( 'kklpm_domain_router_toggle_mapping:' . $mapping_id ),
		);
		$admin_page->handle_toggle_action();

		$_REQUEST                      = array(
			'mapping_id' => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( 'kklpm_domain_router_delete_mapping:' . $mapping_id ),
		);
		$_SERVER['REQUEST_METHOD']     = 'POST';
		$_POST                         = $_REQUEST;
		$_POST['kklpm_confirm_delete'] = '1';
		$admin_page->handle_delete_action();

		$this->assertSame(
			array(
				array( 'http://new.example.org/' ),
				array( 'http://new.example.org/', 'http://moved.example.org/' ),
				array( 'http://moved.example.org/' ),
				array( 'http://moved.example.org/' ),
			),
			$purges
		);
		$this->assertSame( array(), KKLPM_Domain_Map_Repository::get_all_mappings() );
	}

	/**
	 * Ensures the first click and cancellation never mutate the mapping.
	 *
	 * @return void
	 */
	public function test_delete_confirmation_and_cancel_preserve_mapping() {
		$page_id = $this->create_published_page( 'confirm-target' );
		$id      = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/confirm-"<script>alert(1)</script>', 'page_id' => $page_id, 'active' => 1 )
		);
		$before  = KKLPM_Domain_Map_Repository::get_mapping( $id );
		$_GET    = array( 'delete' => (string) $id );
		ob_start();
		$this->admin_page->render_page();
		$markup = (string) ob_get_clean();
		$this->assertStringContainsString( 'id="kklpm-delete-confirmation"', $markup );
		$this->assertStringContainsString( esc_html( $before['value'] ), $markup );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $markup );
		$this->assertStringContainsString( 'Confirm Target', $markup );
		$this->assertStringContainsString( 'method="post"', $markup );
		$this->assertStringContainsString( 'name="kklpm_confirm_delete" value="1"', $markup );
		$this->assertStringContainsString( 'href="' . esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url() ) . '"', $markup );
		$this->assertSame( $before, KKLPM_Domain_Map_Repository::get_mapping( $id ) );
		$_GET = array();
		ob_start();
		$this->admin_page->render_page();
		$list = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'id="kklpm-delete-confirmation"', $list );
		$this->assertStringContainsString( esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url( array( 'delete' => $id ) ) ), $list );
		$this->assertSame( $before, KKLPM_Domain_Map_Repository::get_mapping( $id ) );
	}

	/**
	 * Supplies unconfirmed or unauthorized deletion requests.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool, 3: string}>
	 */
	public function refused_delete_provider() {
		return array(
			'GET with valid nonce' => array( 'GET', 'valid', true, 'administrator' ),
			'POST without confirmation' => array( 'POST', 'valid', false, 'administrator' ),
			'POST invalid nonce' => array( 'POST', 'invalid', true, 'administrator' ),
			'POST nonce for another mapping' => array( 'POST', 'other', true, 'administrator' ),
			'POST without capability' => array( 'POST', 'valid', true, 'editor' ),
		);
	}

	/**
	 * Ensures deletion requires POST, confirmation, the correct nonce and the router capability.
	 *
	 * @dataProvider refused_delete_provider
	 *
	 * @param string $method Request method.
	 * @param string $nonce_mode Nonce fixture type.
	 * @param bool   $confirmed Whether the confirmation button was submitted.
	 * @param string $role Current user's role.
	 * @return void
	 */
	public function test_delete_refuses_unsafe_requests( $method, $nonce_mode, $confirmed, $role ) {
		$id = KKLPM_Domain_Map_Repository::insert_mapping(
			array( 'type' => 'subpath', 'value' => '/keep', 'page_id' => $this->create_published_page( 'keep-target' ), 'active' => 1 )
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$nonce = 'invalid' === $nonce_mode ? 'invalid' : wp_create_nonce( 'kklpm_domain_router_delete_mapping:' . ( 'other' === $nonce_mode ? $id + 1 : $id ) );
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST = array(
			'action' => 'kklpm_domain_router_delete_mapping',
			'mapping_id' => (string) $id,
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => $nonce,
		);
		if ( $confirmed ) {
			$_POST['kklpm_confirm_delete'] = '1';
		}
		$_REQUEST = $_POST;
		if ( 'GET' === $method ) {
			$_GET = $_POST;
			$_POST = array();
		}
		try {
			$this->admin_page->handle_delete_action();
			$this->fail( 'Unsafe deletion must be refused.' );
		} catch ( WPDieException $error ) {
			$this->assertNotNull( KKLPM_Domain_Map_Repository::get_mapping( $id ) );
		}
	}

	/**
	 * Ensures mixed query/form input cannot delete a different mapping from the one confirmed.
	 *
	 * @return void
	 */
	public function test_confirmed_delete_uses_only_post_target() {
		$page_id = $this->create_published_page( 'delete-target' );
		$ids     = array();
		foreach ( array( '/delete-this', '/keep-this' ) as $value ) {
			$ids[] = KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => $value, 'page_id' => $page_id, 'active' => 1 ) );
		}
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = array(
			'action' => 'kklpm_domain_router_delete_mapping',
			'mapping_id' => (string) $ids[0],
			'kklpm_confirm_delete' => '1',
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( 'kklpm_domain_router_delete_mapping:' . $ids[0] ),
		);
		$_REQUEST = array(
			'action' => 'kklpm_domain_router_delete_mapping',
			'mapping_id' => (string) $ids[1],
			KKLPM_Domain_Router_Admin_Page::ACTION_NONCE_NAME => wp_create_nonce( 'kklpm_domain_router_delete_mapping:' . $ids[1] ),
		);
		$this->admin_page->handle_delete_action();
		$this->assertNull( KKLPM_Domain_Map_Repository::get_mapping( $ids[0] ) );
		$this->assertNotNull( KKLPM_Domain_Map_Repository::get_mapping( $ids[1] ) );
	}

	/**
	 * Ensures the mapping type labels are translated in the form select and in the mapping list.
	 *
	 * @return void
	 */
	public function test_render_page_translates_mapping_type_labels_in_form_and_list() {
		$page_id = $this->create_published_page( 'label-target' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'www.example.org',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$fake_translations = array(
			'Subdomain' => 'Sottodominio-tradotto',
			'Subpath'   => 'Percorso-tradotto',
			'External'  => 'Esterno-tradotto',
		);
		$translate         = function ( $translation, $text, $domain ) use ( $fake_translations ) {
			if ( 'kk-landing-pages-manager' === $domain && isset( $fake_translations[ $text ] ) ) {
				return $fake_translations[ $text ];
			}

			return $translation;
		};

		add_filter( 'gettext', $translate, 10, 3 );

		ob_start();
		$this->admin_page->render_page();
		$markup = (string) ob_get_clean();

		remove_filter( 'gettext', $translate, 10 );

		// Form select: one translated option per type, technical values unchanged.
		$this->assertMatchesRegularExpression( '#<option value="subdomain"[^>]*>\s*Sottodominio-tradotto\s*</option>#', $markup );
		$this->assertMatchesRegularExpression( '#<option value="subpath"[^>]*>\s*Percorso-tradotto\s*</option>#', $markup );
		$this->assertMatchesRegularExpression( '#<option value="external"[^>]*>\s*Esterno-tradotto\s*</option>#', $markup );

		// Mapping list: the Type column shows the translated label, not the raw value.
		$this->assertStringContainsString( '<td>Esterno-tradotto</td>', $markup );
		$this->assertStringNotContainsString( '<td>external</td>', $markup );
	}

	/**
	 * Ensures every mapping type renders its full URL in the list.
	 *
	 * @return void
	 */
	public function test_render_page_outputs_full_url_for_each_mapping_type() {
		$page_id = $this->create_published_page( 'copy-link-target' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subdomain',
				'value'   => 'promo.example.com',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'external',
				'value'   => 'www.example.org',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$this->set_permalink_structure( '/%postname%/' );

		ob_start();
		$this->admin_page->render_page();
		$markup = (string) ob_get_clean();

		$this->set_permalink_structure( '' );

		// Same address as the canonical: slashed, like the permalink structure.
		$this->assertStringContainsString( 'data-link="' . esc_url( home_url( '/promo/' ) ) . '"', $markup );
		$this->assertStringContainsString( 'data-link="http://promo.example.com/"', $markup );
		$this->assertStringContainsString( 'data-link="http://www.example.org/"', $markup );
	}

	/**
	 * Ensures each row offers "Edit mapping" (the form above) and "Edit page" (the page editor), the latter only
	 * for an existing page the current user can edit.
	 *
	 * @return void
	 */
	public function test_render_page_links_to_mapping_form_and_page_editor() {
		$page_id    = $this->create_published_page( 'edit-links-target' );
		$mapping_id = KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/edit-links',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/missing-page',
				'page_id' => 999999,
				'active'  => 0,
			)
		);

		ob_start();
		$this->admin_page->render_page();
		$markup = (string) ob_get_clean();

		$edit_mapping_url = esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url( array( 'edit' => (int) $mapping_id ) ) ) . '#kklpm-mapping-form';
		$edit_page_url    = esc_url( (string) get_edit_post_link( $page_id, 'raw' ) );

		$this->assertStringContainsString( '<a href="' . $edit_mapping_url . '">Edit mapping</a>', $markup );
		$this->assertMatchesRegularExpression( '#<a href="' . preg_quote( $edit_page_url, '#' ) . '">\s*Edit page\s*</a>#', $markup );
		$this->assertSame( 1, preg_match_all( '#>\s*Edit page\s*</a>#', $markup ), 'No editor link for a missing page.' );
		$this->assertDoesNotMatchRegularExpression( '#>\s*Edit\s*</a>#', $markup );

		// A user who manages mappings but cannot edit the page gets no editor link.
		$router_manager = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		get_userdata( $router_manager )->add_cap( KKLPM_Domain_Router_Admin_Page::CAPABILITY );
		wp_set_current_user( $router_manager );

		ob_start();
		$this->admin_page->render_page();
		$markup = (string) ob_get_clean();

		$this->assertStringContainsString( '>Edit mapping</a>', $markup );
		$this->assertDoesNotMatchRegularExpression( '#>\s*Edit page\s*</a>#', $markup );
	}

	/**
	 * Ensures the admin page warns when a mapped source page has translations without landing enabled.
	 *
	 * @return void
	 */
	public function test_render_page_warns_about_translation_landing_gaps() {
		$page_id       = $this->create_published_page( 'mapped-source' );
		$translated_id = $this->create_published_page( 'mapped-source-it' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'    => 'subpath',
				'value'   => '/promo',
				'page_id' => $page_id,
				'active'  => 1,
			)
		);

		$GLOBALS['kklpm_test_pll_languages_list']   = array( 'it' );
		$GLOBALS['kklpm_test_pll_translations']     = array(
			$page_id => array(
				'it' => $translated_id,
			),
		);
		$GLOBALS['kklpm_test_pll_current_language'] = 'en';
		KKLPM_Language_Adapter_Resolver::reset();

		ob_start();
		$this->admin_page->render_page();
		$markup = (string) ob_get_clean();

		$this->assertStringContainsString( 'Some mapped pages have translations that are not ready as landing pages yet.', $markup );
		$this->assertStringContainsString( 'Mapped Source (#' . $page_id . '): IT -&gt; Mapped Source It (#' . $translated_id . ') has Landing Page disabled', $markup );
	}

	/**
	 * The Landing Page select lists landing pages only, translations that inherit the flag included, and flags the
	 * saved destination of the mapping being edited when it is no longer a landing page.
	 *
	 * @return void
	 */
	public function test_page_select_lists_only_landing_pages_and_keeps_the_saved_destination() {
		$landing     = $this->create_landing_page( 'spring-landing' );
		$plain       = $this->create_published_page( 'plain-page' );
		$former      = $this->create_published_page( 'former-landing' );
		$mapping_id  = KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/former', 'page_id' => $former, 'active' => 1 ) );
		$translation = $this->create_published_page( 'spring-landing-it' );

		$GLOBALS['kklpm_test_pll_default_language'] = 'en';
		$GLOBALS['kklpm_test_pll_languages_list']   = array( 'en', 'it' );
		$GLOBALS['kklpm_test_pll_translations']     = array(
			$landing     => array(
				'en' => $landing,
				'it' => $translation,
			),
			$translation => array(
				'en' => $landing,
				'it' => $translation,
			),
		);
		KKLPM_Language_Adapter_Resolver::reset();
		set_current_screen( 'landing-pages_page_' . KKLPM_Domain_Router_Admin_Page::PAGE_SLUG );

		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();

		$this->assertSame( array( '1', 'Spring Landing' ), $this->get_page_option( $html, $landing ) );
		$this->assertSame( array( '1', 'Spring Landing It' ), $this->get_page_option( $html, $translation ) );
		$this->assertStringNotContainsString( 'value="' . $plain . '"', $html );
		$this->assertStringNotContainsString( 'value="' . $former . '"', $html );

		$_GET = array( 'edit' => (string) $mapping_id );
		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();

		$this->assertSame( array( '1', 'Former Landing (Landing disabled)' ), $this->get_page_option( $html, $former ) );
		$this->assertMatchesRegularExpression( '#<option[^>]*value="' . $former . '"[^>]*selected#', $html );
		$this->assertStringNotContainsString( 'value="' . $plain . '"', $html );
	}

	/**
	 * Without landing pages the select gives way to a message with the "New landing page" link, instead of
	 * listing every page.
	 *
	 * @return void
	 */
	public function test_page_select_without_landing_pages_links_to_a_new_landing_page() {
		$plain = $this->create_published_page( 'plain-page' );

		ob_start();
		$this->admin_page->render_page();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<select name="mapping[page_id]"', $html );
		$this->assertStringNotContainsString( 'value="' . $plain . '"', $html );
		$this->assertStringContainsString( 'There are no landing pages yet.', $html );
		$this->assertStringContainsString( 'href="' . esc_url( KKLPM_Landing_Page_Module::get_new_landing_url() ) . '"', $html );
		$this->assertStringContainsString( '<input type="hidden" name="mapping[page_id]" value="0" />', $html );
	}

	/**
	 * A new mapping or a new destination must be a landing page, checked on the server; a saved destination that
	 * is no longer a landing page is kept while other fields change.
	 *
	 * @return void
	 */
	public function test_save_accepts_only_landing_pages_as_new_destinations() {
		$landing    = $this->create_landing_page( 'spring-landing' );
		$plain      = $this->create_published_page( 'plain-page' );
		$former     = $this->create_published_page( 'former-landing' );
		$mapping_id = (int) KKLPM_Domain_Map_Repository::insert_mapping( array( 'type' => 'subpath', 'value' => '/former', 'page_id' => $former, 'active' => 1 ) );

		$this->assertSame( 'not_landing', $this->submit_mapping_form( 0, array( 'value' => '/plain', 'page_id' => (string) $plain ) ) );
		$this->assertCount( 1, KKLPM_Domain_Map_Repository::get_all_mappings() );

		$this->assertSame( 'not_landing', $this->submit_mapping_form( $mapping_id, array( 'value' => '/former', 'page_id' => (string) $plain ) ) );
		$this->assertSame( $former, (int) KKLPM_Domain_Map_Repository::get_mapping( $mapping_id )['page_id'] );

		$this->assertSame( 'updated', $this->submit_mapping_form( $mapping_id, array( 'value' => '/former-renamed', 'page_id' => (string) $former ) ) );
		$this->assertSame( '/former-renamed', KKLPM_Domain_Map_Repository::get_mapping( $mapping_id )['value'] );

		$this->assertSame( 'updated', $this->submit_mapping_form( $mapping_id, array( 'value' => '/former-renamed', 'page_id' => (string) $landing ) ) );
		$this->assertSame( $landing, (int) KKLPM_Domain_Map_Repository::get_mapping( $mapping_id )['page_id'] );

		$this->assertSame( 'created', $this->submit_mapping_form( 0, array( 'value' => '/spring', 'page_id' => (string) $landing ) ) );
		$this->assertCount( 2, KKLPM_Domain_Map_Repository::get_all_mappings() );
	}

	/**
	 * Creates an admin page whose redirects record the notice instead of sending headers.
	 *
	 * @return KKLPM_Domain_Router_Admin_Page
	 */
	protected function create_notice_recording_admin_page() {
		return new class() extends KKLPM_Domain_Router_Admin_Page {

			/**
			 * Notice passed to the last redirect.
			 *
			 * @var string|null
			 */
			public $recorded_notice = null;

			/**
			 * Records the notice.
			 *
			 * @param string $notice Notice key.
			 * @return void
			 */
			protected function redirect_with_notice( $notice ) {
				$this->recorded_notice = $notice;
			}
		};
	}

	/**
	 * Returns an admin page that records the redirect instead of sending it.
	 *
	 * @return KKLPM_Domain_Router_Admin_Page Instance with public $notice and $args.
	 */
	protected function recording_admin_page() {
		return new class() extends KKLPM_Domain_Router_Admin_Page {
			/**
			 * Last notice slug passed to the redirect.
			 *
			 * @var string
			 */
			public $notice = '';

			/**
			 * Query arguments of the last redirect.
			 *
			 * @var array<string, mixed>
			 */
			public $args = array();

			/**
			 * Records the notice and its arguments instead of redirecting.
			 *
			 * @param string $notice Notice slug.
			 * @return void
			 */
			protected function redirect_with_notice( $notice ) {
				$this->notice = $notice;
				$this->args   = $this->notice_args;
			}
		};
	}

	/**
	 * Reads the error attributes of a form field: aria-invalid, aria-describedby and autofocus.
	 *
	 * @param string $html Rendered page.
	 * @param string $tag  Field tag name.
	 * @param string $id   Field ID.
	 * @return array{0: mixed, 1: mixed, 2: mixed}
	 */
	protected function get_error_attributes( $html, $tag, $id ) {
		$processor = new WP_HTML_Tag_Processor( $html );

		while ( $processor->next_tag( array( 'tag_name' => $tag ) ) ) {
			if ( $id === $processor->get_attribute( 'id' ) ) {
				return array( $processor->get_attribute( 'aria-invalid' ), $processor->get_attribute( 'aria-describedby' ), $processor->get_attribute( 'autofocus' ) );
			}
		}

		$this->fail( 'Field #' . $id . ' not found.' );
	}

	/**
	 * Creates a published page with a fixed slug.
	 *
	 * @param string $slug Page slug.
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
	 * Creates a published page with a fixed slug and Landing Page enabled.
	 *
	 * @param string $slug Page slug.
	 * @return int
	 */
	protected function create_landing_page( $slug ) {
		$page_id = $this->create_published_page( $slug );
		update_post_meta( $page_id, KKLPM_Landing_Page_Meta::ENABLED, '1' );

		return $page_id;
	}

	/**
	 * Saves the mapping form through the admin page and returns the notice of the redirect.
	 *
	 * @param int                  $mapping_id Mapping being edited, or zero.
	 * @param array<string, mixed> $mapping    Submitted mapping fields.
	 * @return string
	 */
	protected function submit_mapping_form( $mapping_id, array $mapping ) {
		$admin = $this->recording_admin_page();
		$_POST = array(
			'mapping_id' => (string) $mapping_id,
			KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_NAME => wp_create_nonce( KKLPM_Domain_Router_Admin_Page::SAVE_NONCE_ACTION ),
			'mapping'    => array_merge( array( 'type' => 'subpath', 'active' => '1', 'is_canonical' => '0' ), $mapping ),
		);
		$admin->handle_save_action();

		if ( isset( $admin->args['kklpm_form'] ) ) {
			delete_transient( 'kklpm_form_' . get_current_user_id() . '_' . $admin->args['kklpm_form'] );
		}

		return $admin->notice;
	}

	/**
	 * Removes all rows from the custom mapping table.
	 *
	 * @return void
	 */
	protected function truncate_domain_map_table() {
		global $wpdb;
		$table_name = KKLPM_Domain_Map_Repository::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "DELETE FROM {$table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$_REQUEST = array();
	}
}
