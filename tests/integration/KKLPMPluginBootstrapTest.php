<?php
/**
 * Integration smoke tests for plugin bootstrap.
 *
 * @package KKLPM
 */

/**
 * Verifies that the plugin bootstrap loads in the WordPress test environment.
 */
class KKLPMPluginBootstrapTest extends WP_UnitTestCase {

	/**
	 * Ensure the plugin registers its landing page hooks without a manual text-domain loader.
	 *
	 * @return void
	 */
	public function test_plugin_registers_expected_core_hooks() {
		$this->assertFalse( $this->hook_has_callback( 'init', 'KKLPM_Plugin', 'load_textdomain' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_init', 'KKLPM_Plugin', 'grant_default_capabilities' ) );
		$this->assertTrue( $this->hook_has_callback( 'add_meta_boxes', 'KKLPM_Landing_Page_Module', 'register_meta_box' ) );
		$this->assertTrue( $this->hook_has_callback( 'save_post_page', 'KKLPM_Landing_Page_Module', 'save_meta_box' ) );
		$this->assertTrue( $this->hook_has_callback( 'template_include', 'KKLPM_Landing_Page_Module', 'filter_template_include' ) );
		$this->assertTrue( $this->hook_has_callback( 'parse_request', 'KKLPM_Domain_Router_Module', 'handle_parse_request' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_menu', 'KKLPM_Domain_Router_Admin_Page', 'register_menu' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_menu', 'KKLPM_Landing_Pages_Admin', 'register_menu' ) );
		$this->assertTrue( $this->hook_has_callback( 'views_edit-page', 'KKLPM_Landing_Pages_Admin', 'add_view' ) );
		$this->assertTrue( $this->hook_has_callback( 'pre_get_posts', 'KKLPM_Landing_Pages_Admin', 'filter_list_query' ) );
		$this->assertTrue( $this->hook_has_callback( 'display_post_states', 'KKLPM_Landing_Pages_Admin', 'add_post_state' ) );
		$this->assertFalse( $this->hook_has_callback( 'admin_menu', 'KKLPM_Landing_Page_Module', 'register_new_landing_menu' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_post_kklpm_domain_router_save_mapping', 'KKLPM_Domain_Router_Admin_Page', 'handle_save_action' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_post_kklpm_domain_router_delete_mapping', 'KKLPM_Domain_Router_Admin_Page', 'handle_delete_action' ) );
		$this->assertTrue( $this->hook_has_callback( 'admin_post_kklpm_domain_router_toggle_mapping', 'KKLPM_Domain_Router_Admin_Page', 'handle_toggle_action' ) );
	}

	/**
	 * The plugin header declares the GitHub repository as Update URI: WordPress then never offers an update from a
	 * WordPress.org plugin with the same slug, and the updater answers on the update_plugins_github.com filter.
	 *
	 * @return void
	 */
	public function test_plugin_header_declares_the_github_update_uri() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$data = get_plugin_data( KKLPM_PLUGIN_FILE, false, false );

		$this->assertSame( 'https://github.com/ilclaudio/kk-landing-pages-manager', $data['UpdateURI'] );
		$this->assertSame( 'github.com', wp_parse_url( $data['UpdateURI'], PHP_URL_HOST ) );
		$this->assertSame( KKLPM_VERSION, $data['Version'] );
	}

	/**
	 * Ensures single-site activation is unaffected by the network flag.
	 *
	 * @return void
	 */
	public function test_activate_provisions_single_site_whatever_the_network_flag() {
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
