<?php
/**
 * Main plugin bootstrap class.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates module bootstrapping for the plugin.
 */
class KKLPM_Plugin {

	/**
	 * Plugin modules.
	 *
	 * @var list<object>
	 */
	protected $modules = array();

	/**
	 * Boots the plugin.
	 *
	 * @return void
	 */
	public static function bootstrap() {
		$plugin = new self();
		$plugin->register_modules();
		$plugin->register_hooks();
	}

	/**
	 * Runs plugin activation tasks.
	 *
	 * Network activation is refused: provisioning (mapping table and
	 * capabilities) only covers the current site, so the plugin must be
	 * activated on each site individually. Dying here aborts activate_plugin()
	 * before WordPress records the plugin as network-active.
	 *
	 * @param bool $network_wide Whether the plugin is being network activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			wp_die(
				esc_html__( 'KK Landing Pages Manager cannot be network activated. Activate it on each site individually from that site\'s Plugins screen.', 'kk-landing-pages-manager' ),
				esc_html__( 'Network activation not supported', 'kk-landing-pages-manager' ),
				array( 'back_link' => true )
			);
		}

		KKLPM_Domain_Map_Repository::create_table();
		( new self() )->grant_default_capabilities();
	}

	/**
	 * Registers plugin modules.
	 *
	 * @return void
	 */
	protected function register_modules() {
		$this->modules[] = new KKLPM_Landing_Page_Module();
		$this->modules[] = new KKLPM_Landing_Pages_Admin();
		$this->modules[] = new KKLPM_Domain_Router_Module();
		$this->modules[] = new KKLPM_Domain_Router_Admin_Page();
	}

	/**
	 * Registers hooks for all modules.
	 *
	 * @return void
	 */
	protected function register_hooks() {
		add_action( 'admin_init', array( $this, 'maybe_upgrade_domain_router_schema' ) );
		add_action( 'admin_init', array( $this, 'grant_default_capabilities' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KKLPM_PLUGIN_FILE ), array( $this, 'add_plugin_action_links' ) );

		foreach ( $this->modules as $module ) {
			if ( method_exists( $module, 'register' ) ) {
				$module->register();
			}
		}
	}

	/**
	 * Grants the plugin's default capabilities to core roles, if missing.
	 *
	 * Runs on activation and defensively on every admin_init, since
	 * register_activation_hook does not fire for already-active installs
	 * upgrading from a version predating these capabilities.
	 *
	 * @return void
	 */
	public function grant_default_capabilities() {
		$this->add_capability_if_missing( 'administrator', 'kklpm_manage_landing_pages' );
		$this->add_capability_if_missing( 'administrator', 'kklpm_manage_domain_router' );
		$this->add_capability_if_missing( 'editor', 'kklpm_manage_landing_pages' );
	}

	/**
	 * Keeps the custom domain-router table schema in sync on existing installs.
	 *
	 * @return void
	 */
	public function maybe_upgrade_domain_router_schema() {
		KKLPM_Domain_Map_Repository::create_table();
	}

	/**
	 * Adds a capability to a role only if it doesn't already have it.
	 *
	 * @param string $role_name  Role slug.
	 * @param string $capability Capability slug.
	 * @return void
	 */
	protected function add_capability_if_missing( $role_name, $capability ) {
		$role = get_role( $role_name );

		if ( $role && ! $role->has_cap( $capability ) ) {
			$role->add_cap( $capability );
		}
	}

	/**
	 * Adds "New landing page" and "Manage routes" links to the plugin row on the Plugins list page, each for users
	 * who can use it.
	 *
	 * @param string[] $links Existing plugin action links.
	 * @return string[]
	 */
	public function add_plugin_action_links( $links ) {
		$own_links = array();

		if ( KKLPM_Landing_Page_Module::can_create_landing() ) {
			$own_links[] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( KKLPM_Landing_Page_Module::get_new_landing_url() ),
				esc_html__( 'New landing page', 'kk-landing-pages-manager' )
			);
		}

		if ( current_user_can( KKLPM_Domain_Router_Admin_Page::CAPABILITY ) ) {
			$own_links[] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url() ),
				esc_html__( 'Manage routes', 'kk-landing-pages-manager' )
			);
		}

		return array_merge( $own_links, $links );
	}
}
