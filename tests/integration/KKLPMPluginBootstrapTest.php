<?php
/**
 * Integration smoke tests for plugin bootstrap.
 *
 * @package LandingPageManager
 */

/**
 * Verifies that the plugin bootstrap loads in the WordPress test environment.
 */
class KKLPMPluginBootstrapTest extends WP_UnitTestCase {

	/**
	 * Ensure the plugin bootstrap defines expected constants and loads utilities.
	 *
	 * @return void
	 */
	public function test_plugin_bootstrap_loads_expected_constants_and_classes() {
		$this->assertTrue( defined( 'KKLPM_VERSION' ) );
		$this->assertSame( '0.0.1', KKLPM_VERSION );
		$this->assertTrue( defined( 'KKLPM_PLUGIN_FILE' ) );
		$this->assertTrue( defined( 'KKLPM_PLUGIN_DIR' ) );
		$this->assertTrue( defined( 'KKLPM_PLUGIN_URL' ) );
		$this->assertTrue( class_exists( 'KKLPM_Path_Utils' ) );
		$this->assertTrue( class_exists( 'KKLPM_Plugin' ) );
		$this->assertTrue( class_exists( 'KKLPM_Landing_Page_Module' ) );
		$this->assertTrue( class_exists( 'KKLPM_Domain_Router_Module' ) );
		$this->assertTrue( class_exists( 'KKLPM_Domain_Router_Admin_Page' ) );
		$this->assertSame( '/landing', KKLPM_Path_Utils::normalize_route_path( 'landing/' ) );
		$this->assertSame( '_kklpm_landing_enabled', KKLPM_Landing_Page_Meta::ENABLED );
	}

	/**
	 * Ensure the plugin registers its core i18n and landing page hooks.
	 *
	 * @return void
	 */
	public function test_plugin_registers_expected_core_hooks() {
		$this->assertTrue( $this->hook_has_callback( 'init', 'KKLPM_Plugin', 'load_textdomain' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_init', 'KKLPM_Plugin', 'grant_default_capabilities' ) );
		$this->assertTrue( $this->hook_has_callback( 'add_meta_boxes', 'KKLPM_Landing_Page_Module', 'register_meta_box' ) );
		$this->assertTrue( $this->hook_has_callback( 'save_post_page', 'KKLPM_Landing_Page_Module', 'save_meta_box' ) );
		$this->assertTrue( $this->hook_has_callback( 'template_include', 'KKLPM_Landing_Page_Module', 'filter_template_include' ) );
		$this->assertTrue( $this->hook_has_callback( 'parse_request', 'KKLPM_Domain_Router_Module', 'handle_parse_request' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_menu', 'KKLPM_Domain_Router_Admin_Page', 'register_menu' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_post_kklpm_domain_router_save_mapping', 'KKLPM_Domain_Router_Admin_Page', 'handle_save_action' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_post_kklpm_domain_router_delete_mapping', 'KKLPM_Domain_Router_Admin_Page', 'handle_delete_action' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_post_kklpm_domain_router_toggle_mapping', 'KKLPM_Domain_Router_Admin_Page', 'handle_toggle_action' ) );
	}

	/**
	 * Ensures network activation is refused on multisite before any provisioning runs.
	 *
	 * Runs only in a multisite test run (WP_MULTISITE=1).
	 *
	 * @return void
	 */
	public function test_activate_refuses_network_activation_on_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Requires a multisite test run (WP_MULTISITE=1).' );
		}

		get_role( 'editor' )->remove_cap( 'kklpm_manage_landing_pages' );

		$message = '';

		try {
			KKLPM_Plugin::activate( true );
		} catch ( WPDieException $exception ) {
			$message = $exception->getMessage();
		}

		$this->assertStringContainsString( 'cannot be network activated', $message );
		$this->assertFalse( get_role( 'editor' )->has_cap( 'kklpm_manage_landing_pages' ) );
	}

	/**
	 * Ensures per-site activation on multisite still provisions the current site.
	 *
	 * Runs only in a multisite test run (WP_MULTISITE=1).
	 *
	 * @return void
	 */
	public function test_activate_provisions_current_site_on_multisite_per_site_activation() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Requires a multisite test run (WP_MULTISITE=1).' );
		}

		get_role( 'editor' )->remove_cap( 'kklpm_manage_landing_pages' );

		KKLPM_Plugin::activate( false );

		$this->assertTrue( get_role( 'editor' )->has_cap( 'kklpm_manage_landing_pages' ) );
	}

	/**
	 * Ensures single-site activation is unaffected by the network flag.
	 *
	 * @return void
	 */
	public function test_activate_provisions_single_site_whatever_the_network_flag() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single-site behavior only.' );
		}

		get_role( 'editor' )->remove_cap( 'kklpm_manage_landing_pages' );

		KKLPM_Plugin::activate( true );

		$this->assertTrue( get_role( 'editor' )->has_cap( 'kklpm_manage_landing_pages' ) );
	}

	/**
	 * Ensures the default capabilities are granted to the expected core roles only.
	 *
	 * @return void
	 */
	public function test_grant_default_capabilities_assigns_expected_roles() {
		( new KKLPM_Plugin() )->grant_default_capabilities();

		$administrator = get_role( 'administrator' );
		$editor        = get_role( 'editor' );
		$subscriber    = get_role( 'subscriber' );

		$this->assertTrue( $administrator->has_cap( 'kklpm_manage_landing_pages' ) );
		$this->assertTrue( $administrator->has_cap( 'kklpm_manage_domain_router' ) );

		$this->assertTrue( $editor->has_cap( 'kklpm_manage_landing_pages' ) );
		$this->assertFalse( $editor->has_cap( 'kklpm_manage_domain_router' ) );

		$this->assertFalse( $subscriber->has_cap( 'kklpm_manage_landing_pages' ) );
		$this->assertFalse( $subscriber->has_cap( 'kklpm_manage_domain_router' ) );
	}

	/**
	 * Checks whether a WordPress hook contains a callback for a class method.
	 *
	 * @param string $hook_name   Hook name.
	 * @param string $class_name  Callback class name.
	 * @param string $method_name Callback method name.
	 * @return bool
	 */
	protected function hook_has_callback( $hook_name, $class_name, $method_name ) {
		global $wp_filter;

		if ( empty( $wp_filter[ $hook_name ] ) || ! $wp_filter[ $hook_name ] instanceof WP_Hook ) {
			return false;
		}

		foreach ( $wp_filter[ $hook_name ]->callbacks as $callbacks_at_priority ) {
			foreach ( $callbacks_at_priority as $callback ) {
				if ( ! is_array( $callback['function'] ) ) {
					continue;
				}

				if ( ! is_object( $callback['function'][0] ) ) {
					continue;
				}

				if ( $class_name !== get_class( $callback['function'][0] ) ) {
					continue;
				}

				if ( $method_name !== $callback['function'][1] ) {
					continue;
				}

				return true;
			}
		}

		return false;
	}
}
