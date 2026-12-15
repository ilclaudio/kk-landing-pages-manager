<?php
/**
 * Integration tests for the landing page module behavior.
 *
 * @package KKLPM
 */

/**
 * Verifies landing page template switching and meta persistence behavior.
 */
class KKLPMLandingPageModuleTest extends WP_UnitTestCase {

	/**
	 * Landing page module instance under test.
	 *
	 * @var KKLPM_Landing_Page_Module
	 */
	protected $module;

	/**
	 * Test user without unfiltered_html but with page editing capabilities.
	 *
	 * @var int
	 */
	protected static $limited_editor_user_id = 0;

	/**
	 * Test user with page editing capabilities but without kklpm_manage_landing_pages.
	 *
	 * @var int
	 */
	protected static $no_landing_access_user_id = 0;

	/**
	 * Creates the custom roles required by the suite.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		unset( $factory );

		add_role(
			'kklpm_limited_editor',
			'KKLPM Limited Editor',
			array(
				'read'                       => true,
				'edit_pages'                 => true,
				'edit_published_pages'       => true,
				'publish_pages'              => true,
				'kklpm_manage_landing_pages' => true,
			)
		);

		self::$limited_editor_user_id = self::factory()->user->create(
			array(
				'role' => 'kklpm_limited_editor',
			)
		);

		add_role(
			'kklpm_no_landing_access',
			'KKLPM No Landing Access',
			array(
				'read'                 => true,
				'edit_pages'           => true,
				'edit_published_pages' => true,
				'publish_pages'        => true,
			)
		);

		self::$no_landing_access_user_id = self::factory()->user->create(
			array(
				'role' => 'kklpm_no_landing_access',
			)
		);
	}

	/**
	 * Removes the custom roles after the suite finishes.
	 *
	 * @return void
	 */
	public static function wpTearDownAfterClass() {
		remove_role( 'kklpm_limited_editor' );
		remove_role( 'kklpm_no_landing_access' );
	}

	/**
	 * Sets up the module instance for each test.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->module = new KKLPM_Landing_Page_Module();
		wp_set_current_user( 0 );
		$_POST = array();
	}

	/**
	 * Resets superglobals after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'kklpm_is_block_theme' );
		remove_all_filters( 'pre_get_block_template' );
		unset( $GLOBALS['kklpm_test_pll_current_language'] );
		unset( $GLOBALS['kklpm_test_pll_languages_list'] );
		unset( $GLOBALS['kklpm_test_pll_translations'] );
		unset( $GLOBALS['kklpm_test_pll_default_language'] );
		KKLPM_Language_Adapter_Resolver::reset();
		$_POST = array();
		unset( $_GET[ KKLPM_Landing_Page_Module::NEW_LANDING_ARG ] );
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Ensures the plugin template is used when the landing page is enabled, with no router mapping needed.
	 *
	 * @return void
	 */
	public function test_template_include_returns_plugin_template_for_enabled_page() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		update_post_meta( $page_id, KKLPM_Landing_Page_Meta::ENABLED, '1' );

		$this->go_to( get_permalink( $page_id ) );

		$resolved_template = $this->module->filter_template_include( 'theme-page.php' );

		$this->assertSame( KKLPM_PLUGIN_DIR . 'templates/landing-page.php', $resolved_template );
	}

	/**
	 * Ensures the original template remains when the landing page is disabled.
	 *
	 * @return void
	 */
	public function test_template_include_keeps_original_template_for_disabled_page() {
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		update_post_meta( $page_id, KKLPM_Landing_Page_Meta::ENABLED, '0' );

		$this->go_to( get_permalink( $page_id ) );

		$resolved_template = $this->module->filter_template_include( 'theme-page.php' );

		$this->assertSame( 'theme-page.php', $resolved_template );
	}

	/**
	 * Ensures a translation visited directly via its own native permalink
	 * (no Domain Router involved) still uses the plugin template when it has
	 * never configured landing mode itself but its default-language source
	 * page is enabled — the "silently falls back to the theme" bug.
	 *
	 * @return void
	 */
	public function test_template_include_returns_plugin_template_for_translation_inheriting_enabled_from_source() {
		KKLPM_Language_Adapter_Resolver::reset();

		$source_id     = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$translated_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		update_post_meta( $source_id, KKLPM_Landing_Page_Meta::ENABLED, '1' );

		$GLOBALS['kklpm_test_pll_default_language'] = 'en';
		$GLOBALS['kklpm_test_pll_translations']      = array(
			$translated_id => array( 'en' => $source_id ),
		);

		$this->go_to( get_permalink( $translated_id ) );

		$resolved_template = $this->module->filter_template_include( 'theme-page.php' );

		$this->assertSame( KKLPM_PLUGIN_DIR . 'templates/landing-page.php', $resolved_template );
	}

	/**
	 * Ensures an editor can explicitly opt a translation out of landing mode
	 * even when its source page is enabled — an explicit save always wins
	 * over inheritance.
	 *
	 * @return void
	 */
	public function test_template_include_keeps_original_template_when_translation_explicitly_disabled_despite_enabled_source() {
		KKLPM_Language_Adapter_Resolver::reset();

		$source_id     = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$translated_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		update_post_meta( $source_id, KKLPM_Landing_Page_Meta::ENABLED, '1' );
		update_post_meta( $translated_id, KKLPM_Landing_Page_Meta::ENABLED, '0' );

		$GLOBALS['kklpm_test_pll_default_language'] = 'en';
		$GLOBALS['kklpm_test_pll_translations']      = array(
			$translated_id => array( 'en' => $source_id ),
		);

		$this->go_to( get_permalink( $translated_id ) );

		$resolved_template = $this->module->filter_template_include( 'theme-page.php' );

		$this->assertSame( 'theme-page.php', $resolved_template );
	}

	/**
	 * Ensures saving the meta box stores every landing page setting: toggles and raw content.
	 *
	 * @return void
	 */
	public function test_save_meta_box_updates_toggles_and_raw_content_fields() {
		$post = $this->create_page_for_administrator();

		$_POST = $this->build_valid_post_payload(
			array(
				'kklpm_landing_enabled'             => '1',
				'kklpm_landing_theme_header_footer' => '1',
				'kklpm_landing_wp_assets'           => '1',
				'kklpm_landing_html'                => '<section>Hero</section>',
				'kklpm_landing_css'                 => 'body { color: red; }',
				'kklpm_landing_js'                  => 'console.log("hero");',
			)
		);

		$this->module->save_meta_box( $post->ID, $post );

		$this->assertSame( '1', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, true ) );
		$this->assertSame( '1', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, true ) );
		$this->assertSame( '1', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, true ) );
		$this->assertSame( '<section>Hero</section>', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, true ) );
		$this->assertSame( 'body { color: red; }', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, true ) );
		$this->assertSame( 'console.log("hero");', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, true ) );
	}

	/**
	 * Provides raw content containing backslashes that must survive the save round trip.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public function raw_content_with_backslashes_provider() {
		return array(
			'html with escaped json' => array(
				'kklpm_landing_html',
				KKLPM_Landing_Page_Meta::HTML,
				'<script type="application/json">{"quote":"say \"hi\"","path":"C:\\\\temp"}</script>',
			),
			'css with escaped unicode' => array(
				'kklpm_landing_css',
				KKLPM_Landing_Page_Meta::CSS,
				'blockquote::before { content: "\201C"; } .icon::after { content: "\\\\"; }',
			),
			'js with regex and escapes' => array(
				'kklpm_landing_js',
				KKLPM_Landing_Page_Meta::JS,
				'const re = /\d+\.\d+/; const text = "line\nnext \"quoted\"";',
			),
		);
	}

	/**
	 * Ensures raw fields keep backslashes when saved from a slashed request like WordPress provides.
	 *
	 * @dataProvider raw_content_with_backslashes_provider
	 *
	 * @param string $input_name Input field name.
	 * @param string $meta_key   Meta key.
	 * @param string $content    Raw content typed by the user.
	 * @return void
	 */
	public function test_save_meta_box_preserves_backslashes_in_raw_content( $input_name, $meta_key, $content ) {
		$post = $this->create_page_for_administrator();

		// WordPress adds slashes to $_POST (wp_magic_quotes) before admin handlers run.
		$_POST = wp_slash(
			$this->build_valid_post_payload(
				array(
					'kklpm_landing_enabled' => '1',
					$input_name             => $content,
				)
			)
		);

		$this->module->save_meta_box( $post->ID, $post );

		$this->assertSame( $content, get_post_meta( $post->ID, $meta_key, true ) );
	}

	/**
	 * Supplies malformed raw field values, including an explicit null distinct from an absent field.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function non_string_raw_input_provider() {
		return array(
			'nested array' => array( array( 'nested' => array( 'value' ) ) ),
			'integer'      => array( 7 ),
			'explicit null' => array( null ),
		);
	}

	/**
	 * Ensures malformed raw values cannot replace existing code despite valid authorization.
	 *
	 * @dataProvider non_string_raw_input_provider
	 *
	 * @param mixed $value Malformed submitted value.
	 * @return void
	 */
	public function test_save_meta_box_rejects_non_string_raw_fields( $value ) {
		$post   = $this->create_page_for_administrator();
		$fields = array(
			'kklpm_landing_html' => KKLPM_Landing_Page_Meta::HTML,
			'kklpm_landing_css'  => KKLPM_Landing_Page_Meta::CSS,
			'kklpm_landing_js'   => KKLPM_Landing_Page_Meta::JS,
		);
		$_POST = $this->build_valid_post_payload( array() );
		foreach ( $fields as $input => $meta_key ) {
			update_post_meta( $post->ID, $meta_key, 'original' );
			$_POST[ $input ] = $value;
		}
		$_POST = wp_slash( $_POST );
		$this->module->save_meta_box( $post->ID, $post );
		foreach ( $fields as $meta_key ) {
			$this->assertSame( 'original', get_post_meta( $post->ID, $meta_key, true ) );
		}
	}

	/**
	 * Supplies corrupt persisted values that cannot safely be cast to a code string.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function corrupt_raw_meta_provider() {
		return array(
			'array'  => array( array( 'nested' => array( 'value' ) ) ),
			'object' => array( (object) array( 'value' => 'corrupt' ) ),
		);
	}

	/**
	 * Ensures corrupt stored content is read safely without mutating persisted data.
	 *
	 * @dataProvider corrupt_raw_meta_provider
	 *
	 * @param mixed $value Corrupt persisted value.
	 * @return void
	 */
	public function test_get_content_ignores_corrupt_raw_meta_without_rewriting_it( $value ) {
		$post = $this->create_page_for_administrator();
		foreach ( array( KKLPM_Landing_Page_Meta::HTML, KKLPM_Landing_Page_Meta::CSS, KKLPM_Landing_Page_Meta::JS ) as $meta_key ) {
			update_post_meta( $post->ID, $meta_key, $value );
			$this->assertSame( '', KKLPM_Landing_Page_Meta::get_content( $post->ID, $meta_key ) );
			$this->assertEquals( $value, get_post_meta( $post->ID, $meta_key, true ) );
		}
	}

	/**
	 * Ensures explicit empty strings and absent fields retain the existing form contract.
	 *
	 * @return void
	 */
	public function test_save_meta_box_keeps_empty_and_absent_raw_field_behavior() {
		$post = $this->create_page_for_administrator();
		foreach ( array( KKLPM_Landing_Page_Meta::HTML, KKLPM_Landing_Page_Meta::CSS, KKLPM_Landing_Page_Meta::JS ) as $meta_key ) {
			update_post_meta( $post->ID, $meta_key, 'original' );
		}
		$_POST = $this->build_valid_post_payload( array( 'kklpm_landing_css' => '', 'kklpm_landing_js' => '0' ) );
		$this->module->save_meta_box( $post->ID, $post );
		$this->assertSame( '', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, true ) );
		$this->assertSame( '', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, true ) );
		$this->assertSame( '0', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, true ) );
	}

	/**
	 * Ensures enabling theme header/footer does not silently reset the stored wp_assets preference.
	 *
	 * @return void
	 */
	public function test_save_meta_box_preserves_wp_assets_when_theme_header_footer_disables_the_control() {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, '1' );

		$_POST = $this->build_valid_post_payload(
			array(
				'kklpm_landing_enabled'             => '1',
				'kklpm_landing_theme_header_footer' => '1',
			)
		);

		$this->module->save_meta_box( $post->ID, $post );

		$this->assertSame( '1', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, true ) );
		$this->assertSame( '1', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, true ) );
	}

	/**
	 * Ensures raw content is preserved when the landing page gets disabled.
	 *
	 * @return void
	 */
	public function test_save_meta_box_preserves_raw_content_when_landing_page_is_disabled() {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, '1' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '<section>Existing</section>' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, 'body { background: black; }' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, 'console.log("existing");' );

		$_POST = $this->build_valid_post_payload(
			array(
				'kklpm_landing_html' => '<section>Existing</section>',
				'kklpm_landing_css'  => 'body { background: black; }',
				'kklpm_landing_js'   => 'console.log("existing");',
			)
		);

		$this->module->save_meta_box( $post->ID, $post );

		$this->assertSame( '0', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, true ) );
		$this->assertSame( '<section>Existing</section>', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, true ) );
		$this->assertSame( 'body { background: black; }', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, true ) );
		$this->assertSame( 'console.log("existing");', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, true ) );
	}

	/**
	 * Supplies invalid and absent nonce values without loading WordPress.
	 *
	 * @return array<string, array{0: string|null}>
	 */
	public function refused_nonce_provider() {
		return array( 'invalid' => array( 'invalid' ), 'absent' => array( null ) );
	}

	/**
	 * Ensures an invalid or absent nonce blocks every landing page update.
	 *
	 * @dataProvider refused_nonce_provider
	 *
	 * @param string|null $nonce Nonce to submit, or null to omit it.
	 * @return void
	 */
	public function test_save_meta_box_rejects_invalid_nonce( $nonce ) {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, '0' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '<p>Original</p>' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, 'body { color: red; }' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, 'console.log("original");' );

		$_POST = array(
			'kklpm_landing_enabled'               => '1',
			'kklpm_landing_html'                  => '<p>Changed</p>',
			'kklpm_landing_css'                   => 'body { color: blue; }',
			'kklpm_landing_js'                    => 'console.log("changed");',
		);
		if ( null !== $nonce ) {
			$_POST[ KKLPM_Landing_Page_Module::NONCE_NAME ] = $nonce;
		}

		$this->module->save_meta_box( $post->ID, $post );

		$this->assertSame( '0', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, true ) );
		$this->assertSame( '<p>Original</p>', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, true ) );
		$this->assertSame( 'body { color: red; }', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, true ) );
		$this->assertSame( 'console.log("original");', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, true ) );
	}

	/**
	 * Ensures a user lacking edit permissions cannot save the landing settings.
	 *
	 * @return void
	 */
	public function test_save_meta_box_rejects_user_without_edit_post_capability() {
		$admin_user_id = self::factory()->user->create(
			array(
				'role' => 'administrator',
			)
		);
		$post          = self::factory()->post->create_and_get(
			array(
				'post_author' => $admin_user_id,
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$subscriber_id = self::factory()->user->create(
			array(
				'role' => 'subscriber',
			)
		);

		wp_set_current_user( $subscriber_id );

		$_POST = $this->build_valid_post_payload(
			array(
				'kklpm_landing_enabled' => '1',
				'kklpm_landing_html'    => '<p>Blocked</p>',
			)
		);

		$this->module->save_meta_box( $post->ID, $post );

		$this->assertSame( '', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, true ) );
		$this->assertSame( '', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, true ) );
	}

	/**
	 * Ensures users without unfiltered_html can toggle landing mode but not save raw fields.
	 *
	 * @return void
	 */
	public function test_save_meta_box_skips_raw_fields_without_unfiltered_html_capability() {
		$post = self::factory()->post->create_and_get(
			array(
				'post_author' => self::$limited_editor_user_id,
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '<p>Original</p>' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, 'body { color: red; }' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, 'console.log("original");' );

		wp_set_current_user( self::$limited_editor_user_id );

		$_POST = $this->build_valid_post_payload(
			array(
				'kklpm_landing_enabled' => '1',
				'kklpm_landing_html'    => '<p>Blocked</p>',
				'kklpm_landing_css'     => 'body { color: blue; }',
				'kklpm_landing_js'      => 'console.log("blocked");',
			)
		);

		$this->module->save_meta_box( $post->ID, $post );

		$this->assertSame( '1', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, true ) );
		$this->assertSame( '<p>Original</p>', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, true ) );
		$this->assertSame( 'body { color: red; }', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, true ) );
		$this->assertSame( 'console.log("original");', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, true ) );
	}

	/**
	 * Ensures the core constant denies raw writes even for an administrator.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_save_meta_box_honors_disallow_unfiltered_html() {
		$post = $this->create_page_for_administrator();
		$this->assertTrue( current_user_can( 'unfiltered_html' ) );
		define( 'DISALLOW_UNFILTERED_HTML', true );
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );

		$fields = array(
			'kklpm_landing_html' => KKLPM_Landing_Page_Meta::HTML,
			'kklpm_landing_css'  => KKLPM_Landing_Page_Meta::CSS,
			'kklpm_landing_js'   => KKLPM_Landing_Page_Meta::JS,
		);
		$_POST = $this->build_valid_post_payload( array( 'kklpm_landing_enabled' => '1' ) );
		foreach ( $fields as $input => $meta_key ) {
			update_post_meta( $post->ID, $meta_key, 'original' );
			$_POST[ $input ] = 'changed';
		}
		$this->module->save_meta_box( $post->ID, $post );
		foreach ( $fields as $meta_key ) {
			$this->assertSame( 'original', get_post_meta( $post->ID, $meta_key, true ) );
		}
		$this->assertSame( '1', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, true ) );
	}

	/**
	 * Ensures edit_post alone is not enough: kklpm_manage_landing_pages is required too.
	 *
	 * @return void
	 */
	public function test_save_meta_box_rejects_user_with_edit_post_but_without_landing_pages_capability() {
		$post = self::factory()->post->create_and_get(
			array(
				'post_author' => self::$no_landing_access_user_id,
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( self::$no_landing_access_user_id );

		$_POST = $this->build_valid_post_payload(
			array(
				'kklpm_landing_enabled' => '1',
				'kklpm_landing_html'    => '<p>Blocked</p>',
			)
		);

		$this->module->save_meta_box( $post->ID, $post );

		$this->assertSame( '', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, true ) );
		$this->assertSame( '', get_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, true ) );
	}

	/**
	 * Ensures a user without kklpm_manage_landing_pages never gets the meta box registered.
	 *
	 * @return void
	 */
	public function test_register_meta_box_skips_for_user_without_landing_pages_capability() {
		global $wp_meta_boxes;
		$wp_meta_boxes = array();

		$subscriber_id = self::factory()->user->create(
			array(
				'role' => 'subscriber',
			)
		);

		wp_set_current_user( $subscriber_id );

		$this->module->register_meta_box();

		$page_meta_boxes = isset( $wp_meta_boxes['page']['normal']['high'] ) ? $wp_meta_boxes['page']['normal']['high'] : array();

		$this->assertArrayNotHasKey( 'kklpm-landing-page-settings', $page_meta_boxes );
	}

	/**
	 * Ensures an editor with kklpm_manage_landing_pages gets the meta box registered.
	 *
	 * @return void
	 */
	public function test_register_meta_box_registers_for_editor_with_landing_pages_capability() {
		global $wp_meta_boxes;
		$wp_meta_boxes = array();

		$editor_id = self::factory()->user->create(
			array(
				'role' => 'editor',
			)
		);

		wp_set_current_user( $editor_id );

		$this->module->register_meta_box();

		$this->assertArrayHasKey( 'kklpm-landing-page-settings', $wp_meta_boxes['page']['normal']['high'] );
	}

	/**
	 * Ensures the meta box hides landing fields when the page is not enabled.
	 *
	 * @return void
	 */
	public function test_render_meta_box_hides_landing_fields_when_toggle_is_disabled() {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, '0' );

		$markup = $this->render_meta_box_markup( $post );

		$this->assertStringContainsString( 'Enable Landing Page', $markup );
		$this->assertStringContainsString( 'id="kklpm-landing-fields" hidden', $markup );
		$this->assertStringContainsString( 'Visitors see the HTML, CSS and JavaScript below instead of the page content. Disabling keeps your saved code and shows the normal theme page again. Without block content the page will be empty; its routes stay active.', $markup );
	}

	/**
	 * Ensures the meta box shows landing fields when the page is enabled.
	 *
	 * @return void
	 */
	public function test_render_meta_box_shows_landing_fields_when_toggle_is_enabled() {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, '1' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '<section>Visible</section>' );

		$markup = $this->render_meta_box_markup( $post );

		$this->assertStringContainsString( 'checked=\'checked\'', $markup );
		$this->assertStringContainsString( 'id="kklpm-landing-fields" >', $markup );
		$this->assertStringContainsString( '&lt;section&gt;Visible&lt;/section&gt;', $markup );
	}

	/**
	 * Ensures the notice about the hidden page content is shown only while Landing Page is enabled, under the Enable
	 * Landing Page checkbox and its description (above them, it would push the checkbox away from the pointer when it
	 * appears). It is the only copy in both editors: the same short message, the title hint shown by the block editor
	 * script, and the row of the content toggle button, which needs JavaScript and starts hidden.
	 *
	 * @return void
	 */
	public function test_render_meta_box_warns_that_page_content_is_not_shown_only_when_enabled() {
		$post = $this->create_page_for_administrator();

		foreach ( array( '0' => true, '1' => false ) as $enabled => $expected_hidden ) {
			update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, (string) $enabled );
			$markup = $this->render_meta_box_markup( $post );

			$this->assertStringContainsString( 'Landing page is enabled: the content of this page is not shown on the front end.', $markup );
			$this->assertStringNotContainsString( 'Edit the HTML, CSS and JavaScript in this box.', $markup );
			$this->assertStringNotContainsString( 'block content of this page', $markup );

			$checkbox    = strpos( $markup, 'id="kklpm-landing-enabled"' );
			$description = strpos( $markup, 'id="kklpm-landing-enabled-description"' );
			$notice_at   = strpos( $markup, 'id="kklpm-landing-content-notice"' );
			$this->assertGreaterThan( $checkbox, $description, 'Description before the checkbox.' );
			$this->assertGreaterThan( $description, $notice_at, 'Notice before the description of the checkbox.' );

			$notice = new WP_HTML_Tag_Processor( $markup );
			$this->assertTrue( $this->seek_id( $notice, 'kklpm-landing-content-notice' ), 'Notice not found.' );
			$this->assertSame( $expected_hidden, true === $notice->get_attribute( 'hidden' ), 'Notice visibility with enabled = ' . $enabled );
			$this->assertTrue( $notice->has_class( 'notice-info' ) );
			$this->assertNull( $notice->get_attribute( 'data-block-message' ) );
			$this->assertNull( $notice->get_attribute( 'data-block-title-hint' ) );
			$this->assertSame( 'Show block content', $notice->get_attribute( 'data-block-show-label' ) );
			$this->assertSame( 'Hide block content', $notice->get_attribute( 'data-block-hide-label' ) );
			$this->assertSame( 'Hide page content', $notice->get_attribute( 'data-hide-label' ) );

			$title_hint = new WP_HTML_Tag_Processor( $markup );
			$this->assertTrue( $this->seek_id( $title_hint, 'kklpm-landing-title-hint' ), 'Title hint not found.' );
			$this->assertTrue( $title_hint->get_attribute( 'hidden' ) );
			$this->assertStringContainsString( 'Add a page title to save this page.', $markup );

			$actions = new WP_HTML_Tag_Processor( $markup );
			$this->assertTrue( $this->seek_id( $actions, 'kklpm-landing-content-actions' ), 'Toggle row not found.' );
			$this->assertTrue( $actions->get_attribute( 'hidden' ) );
			$actions->next_tag();
			$this->assertSame( 'kklpm-landing-content-toggle', $actions->get_attribute( 'id' ), 'Toggle button not in its row.' );
			$this->assertStringContainsString( '>Show page content</button>', $markup );
		}
	}

	/**
	 * Ensures users who can edit raw code get, hidden until the code editors start, the help on leaving an editor
	 * from the keyboard; users without unfiltered_html, who keep disabled plain fields, do not.
	 *
	 * @return void
	 */
	public function test_render_meta_box_prints_code_editor_keyboard_help_only_for_raw_code_authors() {
		$post = $this->create_page_for_administrator();

		$help = new WP_HTML_Tag_Processor( $this->render_meta_box_markup( $post ) );
		$this->assertTrue( $this->seek_id( $help, 'kklpm-code-editor-help' ), 'Help not found.' );
		$this->assertTrue( $help->get_attribute( 'hidden' ) );
		$this->assertStringContainsString( 'press Esc and then Tab', $this->render_meta_box_markup( $post ) );

		$remove_unfiltered = static function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $remove_unfiltered, 10, 2 );
		try {
			$this->assertStringNotContainsString( 'kklpm-code-editor-help', $this->render_meta_box_markup( $post ) );
		} finally {
			remove_filter( 'map_meta_cap', $remove_unfiltered, 10 );
		}
	}

	/**
	 * Ensures users who can edit raw code can start from a template: a select of the starter templates with their
	 * descriptions and an Insert button that asks before replacing code, hidden until the meta box script runs.
	 * Nothing is chosen at first: the select starts on a neutral entry and Insert stays disabled until a template
	 * is chosen. The notice points to the templates while the raw fields are empty. Users without unfiltered_html, whose
	 * fields are disabled, get neither.
	 *
	 * @return void
	 */
	public function test_render_meta_box_offers_starter_templates_only_for_raw_code_authors() {
		$post   = $this->create_page_for_administrator();
		$markup = $this->render_meta_box_markup( $post );

		$box = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $this->seek_id( $box, 'kklpm-landing-templates' ), 'Templates not found.' );
		$this->assertTrue( $box->get_attribute( 'hidden' ) );
		$this->assertStringContainsString( 'Start from a template', $markup );
		$this->assertStringContainsString( '<option value="" selected>— Choose a template —</option>', $markup );
		$this->assertStringContainsString( '<option value="simple-cta"', $markup );
		$this->assertStringContainsString( '<option value="launch-signup"', $markup );
		$this->assertStringContainsString( 'A complete page: header, hero with calls to action', $markup );

		$insert = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $this->seek_id( $insert, 'kklpm-landing-template-insert' ), 'Insert button not found.' );
		$this->assertSame( 'Replace the current HTML, CSS and JavaScript with this template?', $insert->get_attribute( 'data-confirm' ) );
		$this->assertTrue( $insert->get_attribute( 'disabled' ) );
		$this->assertStringContainsString( '<p id="kklpm-landing-template-description" class="description"></p>', $markup );

		// Empty fields: the select is shown at once; with code, a button offers to replace it with a template.
		$this->assert_template_choice_shown( $markup, true );

		// The notice points to the templates while HTML, CSS and JavaScript are empty; the script keeps it updated.
		$hint = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $this->seek_id( $hint, 'kklpm-landing-template-hint' ), 'Template hint not found.' );
		$this->assertNull( $hint->get_attribute( 'hidden' ) );
		$this->assertStringContainsString( 'Start from a template below.', $markup );
		$this->assertStringNotContainsString( 'Landing Page box below', $markup );

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, 'body { color: red; }' );
		$markup = $this->render_meta_box_markup( $post );
		$hint   = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $this->seek_id( $hint, 'kklpm-landing-template-hint' ), 'Template hint not found.' );
		$this->assertTrue( $hint->get_attribute( 'hidden' ) );
		$this->assert_template_choice_shown( $markup, false );
		$this->assertStringContainsString( 'Replace with a template…', $markup );

		$remove_unfiltered = static function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $remove_unfiltered, 10, 2 );
		try {
			$markup = $this->render_meta_box_markup( $post );
			$this->assertStringNotContainsString( 'kklpm-landing-templates', $markup );
			$this->assertStringNotContainsString( 'kklpm-landing-template-hint', $markup );
		} finally {
			remove_filter( 'map_meta_cap', $remove_unfiltered, 10 );
		}
	}

	/**
	 * Ensures the "New landing page" link opens a new page with Landing Page already enabled; the argument does
	 * nothing on a page already created. The script skips the starter patterns of WordPress on any page opened with
	 * Landing Page enabled, so the page needs no other mark.
	 *
	 * @return void
	 */
	public function test_new_landing_link_enables_landing_page_on_new_pages_only() {
		$published = $this->create_page_for_administrator();
		$new_page  = self::factory()->post->create_and_get(
			array(
				'post_type'   => 'page',
				'post_status' => 'auto-draft',
			)
		);

		$this->assertStringNotContainsString( 'checked=\'checked\'', $this->render_meta_box_markup( $new_page ) );

		$_GET[ KKLPM_Landing_Page_Module::NEW_LANDING_ARG ] = '1';

		$markup = $this->render_meta_box_markup( $new_page );
		$this->assertStringContainsString( 'checked=\'checked\'', $markup );
		$this->assertStringContainsString( 'id="kklpm-landing-fields" >', $markup );
		$notice = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $this->seek_id( $notice, 'kklpm-landing-content-notice' ) );
		$this->assertNull( $notice->get_attribute( 'hidden' ) );
		$this->assertStringNotContainsString( 'data-new-landing', $markup );

		$markup = $this->render_meta_box_markup( $published );
		$this->assertStringNotContainsString( 'checked=\'checked\'', $markup );
		$this->assertStringNotContainsString( 'data-new-landing', $markup );
	}

	/**
	 * Ensures the "New landing page" link on the Plugins screen needs both the landing capability and the right to
	 * create pages. The menu entry is covered by KKLPMLandingPagesAdminTest.
	 *
	 * @return void
	 */
	public function test_new_landing_plugin_link_needs_landing_capability() {
		$this->create_page_for_administrator();
		set_current_screen( 'dashboard' );

		$this->assertStringContainsString( 'New landing page', implode( ' ', ( new KKLPM_Plugin() )->add_plugin_action_links( array() ) ) );

		$remove_landing = static function ( $caps, $cap ) {
			return 'kklpm_manage_landing_pages' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $remove_landing, 10, 2 );
		try {
			$links = ( new KKLPM_Plugin() )->add_plugin_action_links( array() );
		} finally {
			remove_filter( 'map_meta_cap', $remove_landing, 10 );
			set_current_screen( 'front' );
		}
		$this->assertStringNotContainsString( 'New landing page', implode( ' ', $links ) );
	}

	/**
	 * Asserts which part of the template picker the markup shows first: the choice of a template (empty raw fields)
	 * or the row with the button that offers to replace the code with a template.
	 *
	 * @param string $markup Markup of the meta box.
	 * @param bool   $shown  Whether the choice is shown (and the replace row hidden).
	 * @return void
	 */
	protected function assert_template_choice_shown( $markup, $shown ) {
		$choice = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $this->seek_id( $choice, 'kklpm-landing-template-choice' ), 'Template choice not found.' );
		$this->assertSame( ! $shown, true === $choice->get_attribute( 'hidden' ), 'Template choice visibility.' );

		$replace = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $this->seek_id( $replace, 'kklpm-landing-template-replace' ), 'Replace row not found.' );
		$this->assertSame( $shown, true === $replace->get_attribute( 'hidden' ), 'Replace row visibility.' );
		$replace->next_tag();
		$this->assertSame( 'kklpm-landing-template-replace-toggle', $replace->get_attribute( 'id' ) );
		$this->assertSame( 'kklpm-landing-template-choice', $replace->get_attribute( 'aria-controls' ) );
	}

	/**
	 * Moves a tag processor to the first tag with the given id.
	 *
	 * @param WP_HTML_Tag_Processor $processor Tag processor.
	 * @param string                $id        Element id.
	 * @return bool Whether the tag was found.
	 */
	protected function seek_id( WP_HTML_Tag_Processor $processor, $id ) {
		do {
			if ( $id === $processor->get_attribute( 'id' ) ) {
				return true;
			}
		} while ( $processor->next_tag() );

		return false;
	}

	/**
	 * Ensures raw code cannot close a textarea and inject script markup into the editor.
	 *
	 * @return void
	 */
	public function test_render_meta_box_escapes_raw_textarea_terminators() {
		$post    = $this->create_page_for_administrator();
		$payload = '</textarea><script>window.kklpmInjected=true</script><textarea>';
		foreach ( array( KKLPM_Landing_Page_Meta::HTML, KKLPM_Landing_Page_Meta::CSS, KKLPM_Landing_Page_Meta::JS ) as $meta_key ) {
			update_post_meta( $post->ID, $meta_key, $payload );
		}
		$markup = $this->render_meta_box_markup( $post );
		$this->assertSame( 3, substr_count( $markup, esc_textarea( $payload ) ) );
		$this->assertStringNotContainsString( $payload, $markup );
		$this->assertSame( 3, substr_count( $markup, '</textarea>' ) );
	}

	/**
	 * Ensures the wp_head/wp_footer toggle is disabled when theme header/footer is enabled, with a description that
	 * says why; both descriptions are printed for the meta box script, which swaps them with the toggle.
	 *
	 * @return void
	 */
	public function test_render_meta_box_disables_wp_assets_toggle_when_theme_header_footer_is_enabled() {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, '1' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, '1' );

		$enabled_text  = 'Adds the styles and scripts of WordPress and other plugins.';
		$disabled_text = 'Already included with the theme header/footer.';

		foreach ( array( '0' => $enabled_text, '1' => $disabled_text ) as $theme_header_footer => $expected ) {
			update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, (string) $theme_header_footer );
			$markup = $this->render_meta_box_markup( $post );

			$toggle = new WP_HTML_Tag_Processor( $markup );
			$this->assertTrue( $this->seek_id( $toggle, 'kklpm-landing-wp-assets' ), 'Toggle not found.' );
			$this->assertSame( '1' === (string) $theme_header_footer, null !== $toggle->get_attribute( 'disabled' ) );
			$this->assertSame( 'kklpm-landing-wp-assets-description', $toggle->get_attribute( 'aria-describedby' ) );

			$description = new WP_HTML_Tag_Processor( $markup );
			$this->assertTrue( $this->seek_id( $description, 'kklpm-landing-wp-assets-description' ), 'Description not found.' );
			$this->assertSame( $enabled_text, $description->get_attribute( 'data-enabled-text' ) );
			$this->assertSame( $disabled_text, $description->get_attribute( 'data-disabled-text' ) );
			$this->assertStringContainsString( '>' . $expected . '</p>', $markup );
		}
	}

	/**
	 * Ensures the box follows the order of who builds a page: Enable Landing Page with its description (what it does,
	 * what disabling keeps), the notice, the starter templates, the display options, then HTML, CSS and JavaScript
	 * each with a help line, and the routes at the end. "Template" no longer names the rendering of the plugin.
	 *
	 * @return void
	 */
	public function test_render_meta_box_orders_the_box_for_who_builds_the_page() {
		$post = $this->create_page_for_administrator();
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, '1' );
		$markup = $this->render_meta_box_markup( $post );

		$order = array(
			'id="kklpm-landing-enabled"',
			'id="kklpm-landing-enabled-description"',
			'id="kklpm-landing-content-notice"',
			'id="kklpm-landing-templates"',
			'<legend><strong>Display options</strong></legend>',
			'id="kklpm-landing-theme-header-footer"',
			'id="kklpm-landing-wp-assets"',
			'id="kklpm-code-editor-help"',
			'id="kklpm-landing-html-help"',
			'id="kklpm-landing-html"',
			'id="kklpm-landing-css-help"',
			'id="kklpm-landing-css"',
			'id="kklpm-landing-js-help"',
			'id="kklpm-landing-js"',
			'Manage routes',
		);
		$last  = -1;
		foreach ( $order as $needle ) {
			$position = strpos( $markup, $needle );
			$this->assertNotFalse( $position, $needle . ' not found.' );
			$this->assertGreaterThan( $last, $position, $needle . ' out of order.' );
			$last = $position;
		}

		$this->assertStringContainsString( 'Visitors see the HTML, CSS and JavaScript below instead of the page content. Disabling keeps your saved code and shows the normal theme page again. Without block content the page will be empty; its routes stay active.', $markup );
		$this->assertStringContainsString( 'Shows the page inside the header and footer of the active theme.', $markup );
		$this->assertStringContainsString( 'Only the content of the page body.', $markup );
		$this->assertStringContainsString( 'CSS rules only, without a style tag.', $markup );
		$this->assertStringContainsString( 'JavaScript only, without a script tag.', $markup );

		$checkbox = new WP_HTML_Tag_Processor( $markup );
		$this->assertTrue( $this->seek_id( $checkbox, 'kklpm-landing-enabled' ) );
		$this->assertSame( 'kklpm-landing-enabled-description', $checkbox->get_attribute( 'aria-describedby' ) );
		foreach ( array( 'html', 'css', 'js' ) as $field ) {
			$textarea = new WP_HTML_Tag_Processor( $markup );
			$this->assertTrue( $this->seek_id( $textarea, 'kklpm-landing-' . $field ) );
			$this->assertSame( 'kklpm-landing-' . $field . '-help', $textarea->get_attribute( 'aria-describedby' ) );
		}

		foreach ( array( 'plugin landing page template', 'isolated shell', 'Used only with the isolated', 'Disabling the landing page hides' ) as $old_text ) {
			$this->assertStringNotContainsString( $old_text, $markup );
		}
	}

	/**
	 * Ensures the meta box warns when translated pages exist but are not enabled as landing pages.
	 *
	 * @return void
	 */
	public function test_render_meta_box_warns_about_translations_without_landing_enabled() {
		$post          = $this->create_page_for_administrator();
		$translated_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Pagina Promo IT',
			)
		);

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, '1' );

		$GLOBALS['kklpm_test_pll_languages_list']   = array( 'it' );
		$GLOBALS['kklpm_test_pll_translations']     = array(
			$post->ID => array(
				'it' => $translated_id,
			),
		);
		$GLOBALS['kklpm_test_pll_current_language'] = 'en';
		KKLPM_Language_Adapter_Resolver::reset();

		$markup = $this->render_meta_box_markup( $post );

		$this->assertStringContainsString( 'Some translated pages exist but are not ready to be served as landing pages yet.', $markup );
		$this->assertStringContainsString( 'IT -&gt; Pagina Promo IT (#' . $translated_id . ') has Landing Page disabled', $markup );
	}

	/**
	 * Ensures the isolated template prints the placeholder when HTML is empty.
	 *
	 * @return void
	 */
	public function test_landing_page_template_outputs_placeholder_when_html_is_empty() {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, '' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, '' );

		$markup = $this->render_landing_template( $post );

		$this->assertStringContainsString( 'Landing page ready', $markup );
		$this->assertStringContainsString( 'Add HTML, CSS and JavaScript in the Landing Page box, or start from a template, to build this page.', $markup );
		$this->assertStringContainsString( 'class="kklpm-placeholder"', $markup );
	}

	/**
	 * Ensures the isolated template renders stored HTML, CSS, and JS values.
	 *
	 * @return void
	 */
	public function test_landing_page_template_outputs_saved_html_css_and_js() {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '<section class="hero">Hello</section>' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, 'body { color: green; }' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, 'console.log("hello");' );

		$markup = $this->render_landing_template( $post );

		$this->assertStringContainsString( '<section class="hero">Hello</section>', $markup );
		$this->assertStringContainsString( 'body { color: green; }', $markup );
		$this->assertStringContainsString( 'console.log("hello");', $markup );
		$this->assertStringNotContainsString( 'Landing page ready', $markup );
	}

	/**
	 * CSS and JavaScript are printed through the core APIs (WordPress.org review: no hand-written style or script
	 * elements); core keeps "</script>" in the code from ending the element, and a second rendering in the same
	 * request prints its own CSS.
	 *
	 * @return void
	 */
	public function test_landing_page_template_prints_css_and_js_through_core_apis() {
		$post = $this->create_page_for_administrator();

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '<p>Hello</p>' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, '.first { color: green; }' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, 'const tag = "</script>";' );

		$markup = $this->render_landing_template( $post );

		$this->assertMatchesRegularExpression( '~<style id=["\']kklpm-landing-inline-css["\']>\s*\.first \{ color: green; \}~', $markup );
		$this->assertStringContainsString( 'const tag = "</\\u0073cript>";', $markup );
		$this->assertSame( 1, substr_count( $markup, '</script>' ), 'Only the closing tag of the element itself.' );

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, '.second { color: red; }' );

		$second = $this->render_landing_template( $post );

		$this->assertStringContainsString( '.second { color: red; }', $second );
		$this->assertStringNotContainsString( '.first', $second );
	}

	/**
	 * Provides the rendering modes of the landing template.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function landing_rendering_modes_provider() {
		return array(
			'isolated shell'             => array( '0', '0' ),
			'isolated shell with wp_head' => array( '0', '1' ),
			'theme header and footer'    => array( '1', '0' ),
		);
	}

	/**
	 * Ensures a password-protected landing never sends stored raw content without the page password.
	 *
	 * @dataProvider landing_rendering_modes_provider
	 *
	 * @param string $theme_header_footer Theme header/footer toggle value.
	 * @param string $wp_assets           WordPress assets toggle value.
	 * @return void
	 */
	public function test_landing_page_template_shows_password_form_instead_of_raw_content_without_password( $theme_header_footer, $wp_assets ) {
		$post = $this->create_password_protected_landing( 'secret-pass' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, $theme_header_footer );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, $wp_assets );
		wp_set_current_user( 0 );

		if ( '1' === $wp_assets ) {
			// Same guards as the other wp_head() tests: the local test library ships an unbuilt `src/`.
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			$this->expect_inline_styles_notice_on_unbuilt_core();
		}

		$markup = $this->render_landing_template( $post );

		add_action( 'wp_head', 'print_emoji_detection_script', 7 );

		$this->assertStringContainsString( 'name="post_password"', $markup );
		$this->assertStringNotContainsString( 'kklpm-secret-html', $markup );
		$this->assertStringNotContainsString( 'kklpm-secret-css', $markup );
		$this->assertStringNotContainsString( 'kklpmSecretJs', $markup );
	}

	/**
	 * Ensures a wrong password cookie still hides the stored raw content.
	 *
	 * @return void
	 */
	public function test_landing_page_template_hides_raw_content_with_wrong_password_cookie() {
		$post = $this->create_password_protected_landing( 'secret-pass' );
		wp_set_current_user( 0 );
		$this->set_post_password_cookie( 'wrong-pass' );

		$markup = $this->render_landing_template( $post );

		$this->assertStringContainsString( 'name="post_password"', $markup );
		$this->assertStringNotContainsString( 'kklpm-secret-html', $markup );
	}

	/**
	 * Ensures the landing renders normally once the visitor supplied the right page password.
	 *
	 * @return void
	 */
	public function test_landing_page_template_outputs_raw_content_with_valid_password_cookie() {
		$post = $this->create_password_protected_landing( 'secret-pass' );
		wp_set_current_user( 0 );
		$this->set_post_password_cookie( 'secret-pass' );

		$markup = $this->render_landing_template( $post );

		$this->assertStringNotContainsString( 'name="post_password"', $markup );
		$this->assertStringContainsString( 'kklpm-secret-html', $markup );
		$this->assertStringContainsString( 'kklpm-secret-css', $markup );
		$this->assertStringContainsString( 'kklpmSecretJs', $markup );
	}

	/**
	 * Ensures the template calls get_header() and get_footer() when the toggle is enabled.
	 *
	 * @return void
	 */
	public function test_landing_page_template_calls_theme_header_and_footer_when_enabled() {
		$post = $this->create_page_for_administrator();
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, '1' );

		$header_called = false;
		$footer_called = false;

		add_action(
			'get_header',
			function () use ( &$header_called ) {
				$header_called = true;
			}
		);
		add_action(
			'get_footer',
			function () use ( &$footer_called ) {
				$footer_called = true;
			}
		);

		$this->render_landing_template( $post );

		$this->assertTrue( $header_called );
		$this->assertTrue( $footer_called );
	}

	/**
	 * Ensures the block theme branch outputs a complete document with WordPress hooks called once.
	 *
	 * Block themes render their header/footer template parts instead of calling the classic
	 * get_header()/get_footer(). The parts are rendered before wp_head(), like core's
	 * template-canvas.php, so that block assets they enqueue can be printed in the document head. The landing HTML
	 * goes in a plain wrapper: a main element there would nest with the one of a starter template or of the theme.
	 *
	 * @return void
	 */
	public function test_landing_page_template_outputs_complete_document_for_block_theme_parts() {
		$post = $this->create_page_for_administrator();
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, '1' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '<section class="kklpm-test-body">Landing body</section>' );

		// Same guards as the other wp_head() tests: the local test library ships an unbuilt `src/`.
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		$this->expect_inline_styles_notice_on_unbuilt_core();

		$events = array();

		add_filter( 'kklpm_is_block_theme', '__return_true' );
		$this->add_fake_block_template_parts( $events );

		foreach ( array( 'wp_head', 'wp_footer', 'get_header', 'get_footer' ) as $hook ) {
			add_action(
				$hook,
				function () use ( &$events, $hook ) {
					$events[] = $hook;
				}
			);
		}

		$this->go_to( get_permalink( $post ) );

		$markup = $this->render_landing_template( $post );

		add_action( 'wp_head', 'print_emoji_detection_script', 7 );

		// No get_header/get_footer event: the classic theme wrappers are never called.
		$this->assertSame( array( 'header-part', 'footer-part', 'wp_head', 'wp_footer' ), $events );
		$this->assertStringContainsString( 'class="kklpm-theme-header"', $markup );
		// A plain wrapper, not a main landmark: the landing HTML or the theme brings its own, and two would nest.
		$this->assertStringContainsString( '<div class="kklpm-landing-content">', $markup );
		$this->assertSame( 0, substr_count( $markup, '<main' ) );
		$this->assertStringContainsString( 'class="kklpm-theme-footer"', $markup );
		$this->assertMatchesRegularExpression( '/^\s*<!DOCTYPE html>/i', $markup );
		$this->assertSame( 1, substr_count( $markup, '<head>' ) );
		$this->assertSame( 1, substr_count( $markup, '</head>' ) );
		$this->assertSame( 1, preg_match_all( '/<body[\s>]/', $markup ) );
		$this->assertSame( 1, substr_count( $markup, 'rel="canonical"' ) );
		$this->assertStringContainsString( '<link rel="canonical" href="' . esc_url( get_permalink( $post ) ) . '" />', $markup );
		$this->assertMatchesRegularExpression( '#</body>\s*</html>\s*$#', $markup );

		$head_end    = strpos( $markup, '</head>' );
		$header_pos  = strpos( $markup, 'class="fake-block-header"' );
		$content_pos = strpos( $markup, 'class="kklpm-test-body"' );
		$footer_pos  = strpos( $markup, 'class="fake-block-footer"' );

		$this->assertNotFalse( $header_pos );
		$this->assertNotFalse( $content_pos );
		$this->assertNotFalse( $footer_pos );
		$this->assertGreaterThan( $head_end, $header_pos );
		$this->assertGreaterThan( $header_pos, $content_pos );
		$this->assertGreaterThan( $content_pos, $footer_pos );
	}

	/**
	 * Ensures the template skips get_header() and get_footer() when the toggle is disabled.
	 *
	 * @return void
	 */
	public function test_landing_page_template_skips_theme_header_and_footer_when_disabled() {
		$post = $this->create_page_for_administrator();
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, '0' );

		$header_called = false;
		$footer_called = false;

		add_action(
			'get_header',
			function () use ( &$header_called ) {
				$header_called = true;
			}
		);
		add_action(
			'get_footer',
			function () use ( &$footer_called ) {
				$footer_called = true;
			}
		);

		$this->render_landing_template( $post );

		$this->assertFalse( $header_called );
		$this->assertFalse( $footer_called );
	}

	/**
	 * Ensures the template calls wp_head() and wp_footer() when the toggle is enabled.
	 *
	 * @return void
	 */
	public function test_landing_page_template_outputs_wp_head_and_wp_footer_when_enabled() {
		$post = $this->create_page_for_administrator();
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, '1' );

		// The local WordPress test library ships an unbuilt `src/`, so the emoji
		// script is not on disk; skip it here, it is unrelated to what this test verifies.
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );

		// Same reason: block-library CSS is not built in this checkout, so
		// wp_maybe_inline_styles() triggers a doing_it_wrong() notice on read failure.
		$this->expect_inline_styles_notice_on_unbuilt_core();

		$head_called   = false;
		$footer_called = false;

		add_action(
			'wp_head',
			function () use ( &$head_called ) {
				$head_called = true;
			}
		);
		add_action(
			'wp_footer',
			function () use ( &$footer_called ) {
				$footer_called = true;
			}
		);

		$this->render_landing_template( $post );

		add_action( 'wp_head', 'print_emoji_detection_script', 7 );

		$this->assertTrue( $head_called );
		$this->assertTrue( $footer_called );
	}

	/**
	 * Ensures a request actually routed through a mapped URL emits exactly
	 * one canonical tag via wp_head(), using the mapping's canonical URL —
	 * not the page's native permalink — confirming both the duplicate-tag
	 * fix and the source-page-aware canonical lookup together.
	 *
	 * @return void
	 */
	public function test_landing_page_template_outputs_single_mapped_canonical_for_routed_request_via_wp_head() {
		$post = $this->create_page_for_administrator();
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, '1' );

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'subpath',
				'value'        => '/promo',
				'page_id'      => $post->ID,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		// A pretty permalink structure is required so WP's own rewrite
		// matching populates $wp->request for a path with no real underlying
		// content, before the Domain Router hook gets a chance to run.
		$this->set_permalink_structure( '/%postname%/' );

		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		$this->expect_inline_styles_notice_on_unbuilt_core();
		$this->go_to( home_url( '/promo/' ) );

		$markup = $this->render_landing_template( $post );

		add_action( 'wp_head', 'print_emoji_detection_script', 7 );

		// With a slashed permalink structure the canonical is the slashed address, the one that answers 200.
		$expected_tag = '<link rel="canonical" href="' . esc_url( home_url( '/promo/' ) ) . '" />';

		$this->assertSame( 1, substr_count( $markup, $expected_tag ) );
	}

	/**
	 * Ensures a direct visit declares the page's canonical mapping in every rendering mode.
	 *
	 * @dataProvider landing_rendering_modes_provider
	 *
	 * @param string $theme_header_footer Theme header/footer toggle.
	 * @param string $wp_assets           WordPress assets toggle.
	 * @return void
	 */
	public function test_direct_visit_canonical_uses_canonical_mapping_in_every_rendering_mode( $theme_header_footer, $wp_assets ) {
		$post = $this->create_page_for_administrator();

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $post->ID,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		$markup = $this->render_direct_visit_in_mode( $post, $theme_header_footer, $wp_assets );

		$this->assertSame( 1, substr_count( $markup, 'rel="canonical"' ) );
		$this->assertStringContainsString( '<link rel="canonical" href="http://landing.example.net/" />', $markup );
	}

	/**
	 * Ensures a direct visit without a canonical mapping declares the WordPress permalink in every rendering mode.
	 *
	 * The page has an active mapping that is not canonical: it must not be used.
	 *
	 * @dataProvider landing_rendering_modes_provider
	 *
	 * @param string $theme_header_footer Theme header/footer toggle.
	 * @param string $wp_assets           WordPress assets toggle.
	 * @return void
	 */
	public function test_direct_visit_canonical_falls_back_to_permalink_in_every_rendering_mode( $theme_header_footer, $wp_assets ) {
		$post = $this->create_page_for_administrator();

		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'subpath',
				'value'        => '/promo',
				'page_id'      => $post->ID,
				'active'       => 1,
				'is_canonical' => 0,
			)
		);

		$markup = $this->render_direct_visit_in_mode( $post, $theme_header_footer, $wp_assets );

		$this->assertSame( 1, substr_count( $markup, 'rel="canonical"' ) );
		$this->assertStringContainsString( '<link rel="canonical" href="' . esc_url( get_permalink( $post ) ) . '" />', $markup );
	}

	/**
	 * Ensures a direct visit to a translation keeps its own permalink, not the source page's canonical mapping.
	 *
	 * @dataProvider landing_rendering_modes_provider
	 *
	 * @param string $theme_header_footer Theme header/footer toggle.
	 * @param string $wp_assets           WordPress assets toggle.
	 * @return void
	 */
	public function test_direct_visit_to_translation_keeps_own_permalink_as_canonical( $theme_header_footer, $wp_assets ) {
		$source      = $this->create_page_for_administrator();
		$translation = self::factory()->post->create_and_get(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		update_post_meta( $source->ID, KKLPM_Landing_Page_Meta::ENABLED, '1' );
		KKLPM_Domain_Map_Repository::insert_mapping(
			array(
				'type'         => 'external',
				'value'        => 'landing.example.net',
				'page_id'      => $source->ID,
				'active'       => 1,
				'is_canonical' => 1,
			)
		);

		KKLPM_Language_Adapter_Resolver::reset();
		$GLOBALS['kklpm_test_pll_default_language'] = 'en';
		$GLOBALS['kklpm_test_pll_translations']      = array(
			$translation->ID => array( 'en' => $source->ID ),
		);

		$markup = $this->render_direct_visit_in_mode( $translation, $theme_header_footer, $wp_assets );

		$this->assertSame( 1, substr_count( $markup, 'rel="canonical"' ) );
		$this->assertStringContainsString( '<link rel="canonical" href="' . esc_url( get_permalink( $translation ) ) . '" />', $markup );
		$this->assertStringNotContainsString( 'landing.example.net', $markup );
	}

	/**
	 * Ensures the isolated template always gives the document one title (WCAG 2.4.2): its own without
	 * wp_head(), the one of WordPress with wp_head(), never both.
	 *
	 * @return void
	 */
	public function test_isolated_template_prints_exactly_one_document_title() {
		$post = $this->create_page_for_administrator();

		$markup = $this->render_direct_visit_in_mode( $post, '0', '0' );

		$this->assertSame( 1, substr_count( $markup, '<title>' ) );
		$this->assertMatchesRegularExpression( '#<title>[^<]*' . preg_quote( esc_html( get_the_title( $post ) ), '#' ) . '[^<]*</title>#', $markup );

		// A theme that lets WordPress print the title; registered late on purpose, hence the expected notice.
		$this->setExpectedIncorrectUsage( "add_theme_support( 'title-tag' )" );
		add_theme_support( 'title-tag' );
		$markup = $this->render_direct_visit_in_mode( $post, '0', '1' );
		remove_theme_support( 'title-tag' );

		$this->assertSame( 1, substr_count( $markup, '<title>' ) );
	}

	/**
	 * Ensures the isolated template with WordPress assets keeps a title when the theme does not support title-tag:
	 * wp_head() prints none in that case, and the theme header that would print it is not loaded.
	 *
	 * @return void
	 */
	public function test_isolated_template_with_assets_prints_title_without_theme_title_tag() {
		$post = $this->create_page_for_administrator();
		remove_theme_support( 'title-tag' );

		$markup = $this->render_direct_visit_in_mode( $post, '0', '1' );

		$this->assertSame( 1, substr_count( $markup, '<title>' ) );
		$this->assertMatchesRegularExpression( '#<title>[^<]*' . preg_quote( esc_html( get_the_title( $post ) ), '#' ) . '[^<]*</title>#', $markup );
	}

	/**
	 * Ensures the template skips wp_head() and wp_footer() when the toggle is disabled.
	 *
	 * @return void
	 */
	public function test_landing_page_template_skips_wp_head_and_wp_footer_when_disabled() {
		$post = $this->create_page_for_administrator();
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, '0' );

		$head_called   = false;
		$footer_called = false;

		add_action(
			'wp_head',
			function () use ( &$head_called ) {
				$head_called = true;
			}
		);
		add_action(
			'wp_footer',
			function () use ( &$footer_called ) {
				$footer_called = true;
			}
		);

		$this->render_landing_template( $post );

		$this->assertFalse( $head_called );
		$this->assertFalse( $footer_called );
	}

	/**
	 * Creates a page authored by an administrator and sets the current user.
	 *
	 * @return WP_Post
	 */
	protected function create_page_for_administrator() {
		$admin_user_id = self::factory()->user->create(
			array(
				'role' => 'administrator',
			)
		);

		wp_set_current_user( $admin_user_id );

		return self::factory()->post->create_and_get(
			array(
				'post_author' => $admin_user_id,
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Creates an enabled, password-protected landing with recognizable raw content.
	 *
	 * @param string $password Page password.
	 * @return WP_Post
	 */
	protected function create_password_protected_landing( $password ) {
		$post = $this->create_page_for_administrator();

		wp_update_post(
			array(
				'ID'            => $post->ID,
				'post_password' => $password,
			)
		);

		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::ENABLED, '1' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::HTML, '<section class="kklpm-secret-html">Private</section>' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::CSS, '.kklpm-secret-css { color: red; }' );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::JS, 'window.kklpmSecretJs = true;' );

		return get_post( $post->ID );
	}

	/**
	 * Simulates the cookie WordPress sets after a visitor submits a page password.
	 *
	 * @param string $password Password the visitor submitted.
	 * @return void
	 */
	protected function set_post_password_cookie( $password ) {
		require_once ABSPATH . WPINC . '/class-phpass.php';

		$hasher = new PasswordHash( 8, true );

		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = $hasher->HashPassword( $password );
	}

	/**
	 * Expects the wp_maybe_inline_styles incorrect-usage notice only on an unbuilt core.
	 *
	 * wordpress-develop's `src/` has no compiled block CSS, so wp_head() triggers that notice there;
	 * a release build of WordPress (the Docker environment) ships the files and triggers nothing.
	 *
	 * @return void
	 */
	protected function expect_inline_styles_notice_on_unbuilt_core() {
		if ( ! file_exists( ABSPATH . WPINC . '/css/dist/block-library/style.min.css' ) ) {
			$this->setExpectedIncorrectUsage( 'wp_maybe_inline_styles' );
		}
	}

	/**
	 * Renders a direct (non-routed) visit to the page's permalink in the given rendering mode.
	 *
	 * The theme header/footer mode uses the block theme branch with fake template
	 * parts, because it always runs wp_head() whatever the test theme does.
	 *
	 * @param WP_Post $post                Page to visit.
	 * @param string  $theme_header_footer Theme header/footer toggle.
	 * @param string  $wp_assets           WordPress assets toggle.
	 * @return string
	 */
	protected function render_direct_visit_in_mode( WP_Post $post, $theme_header_footer, $wp_assets ) {
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, $theme_header_footer );
		update_post_meta( $post->ID, KKLPM_Landing_Page_Meta::WP_ASSETS, $wp_assets );

		$runs_wp_head = '1' === $theme_header_footer || '1' === $wp_assets;

		if ( '1' === $theme_header_footer ) {
			$events = array();
			add_filter( 'kklpm_is_block_theme', '__return_true' );
			$this->add_fake_block_template_parts( $events );
		}

		if ( $runs_wp_head ) {
			// Same guards as the other wp_head() tests: the local test library ships an unbuilt `src/`.
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			$this->expect_inline_styles_notice_on_unbuilt_core();
		}

		$this->go_to( get_permalink( $post ) );

		$markup = $this->render_landing_template( $post );

		if ( $runs_wp_head ) {
			add_action( 'wp_head', 'print_emoji_detection_script', 7 );
		}

		return $markup;
	}

	/**
	 * Serves fake block theme header/footer template parts and records when each is rendered.
	 *
	 * @param array<int, string> $events Event log, appended by reference.
	 * @return void
	 */
	protected function add_fake_block_template_parts( array &$events ) {
		add_filter(
			'pre_get_block_template',
			function ( $template, $id, $template_type ) use ( &$events ) {
				unset( $template_type );

				foreach ( array( 'header', 'footer' ) as $part ) {
					if ( false !== strpos( $id, '//' . $part ) ) {
						$events[] = $part . '-part';

						return (object) array(
							'content' => sprintf( '<div class="fake-block-%1$s">%1$s part</div>', $part ),
						);
					}
				}

				return $template;
			},
			10,
			3
		);
	}

	/**
	 * Builds a valid POST payload for the landing page meta box save routine.
	 *
	 * @param array $overrides Field overrides.
	 * @return array
	 */
	protected function build_valid_post_payload( array $overrides ) {
		return array_merge(
			array(
				KKLPM_Landing_Page_Module::NONCE_NAME => wp_create_nonce( KKLPM_Landing_Page_Module::NONCE_ACTION ),
			),
			$overrides
		);
	}

	/**
	 * Renders the landing page meta box and returns the generated markup.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	protected function render_meta_box_markup( WP_Post $post ) {
		ob_start();
		$this->module->render_meta_box( $post );
		return (string) ob_get_clean();
	}

	/**
	 * Renders the isolated landing page template and returns the generated markup.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	protected function render_landing_template( WP_Post $post ) {
		$original_post = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;

		$GLOBALS['post'] = $post;
		setup_postdata( $post );

		ob_start();
		require KKLPM_PLUGIN_DIR . 'templates/landing-page.php';
		$markup = (string) ob_get_clean();

		if ( $original_post instanceof WP_Post ) {
			$GLOBALS['post'] = $original_post;
			setup_postdata( $original_post );
		} else {
			unset( $GLOBALS['post'] );
			wp_reset_postdata();
		}

		return $markup;
	}
}
