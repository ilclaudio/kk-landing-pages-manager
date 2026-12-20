<?php
/**
 * Landing Pages menu and the landing view of the Pages list.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Landing Pages menu, the "Landing pages" view of the Pages list and the "Landing page" state.
 *
 * Landing pages stay WordPress pages: the view filters the Pages list, it is not a separate list.
 */
class KKLPM_Landing_Pages_Admin {

	/**
	 * Slug of the top-level menu and its Overview screen.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'kklpm-landing-pages';

	/**
	 * Query argument of the "Landing pages" view of the Pages list.
	 *
	 * @var string
	 */
	const LIST_ARG = 'kklpm_landing_pages';

	/**
	 * Key of the view and of the post state.
	 *
	 * @var string
	 */
	const VIEW_KEY = 'kklpm_landing';

	/**
	 * Address of the plugin repository on GitHub.
	 *
	 * @var string
	 */
	const REPO_URL = 'https://github.com/ilclaudio/kk-landing-pages-manager';

	/**
	 * Base address of the guides on GitHub: the DOC folder is not part of the plugin ZIP.
	 *
	 * @var string
	 */
	const DOCS_URL = self::REPO_URL . '/blob/main/DOC/';

	/**
	 * Hook suffix of the Overview screen, set when the menu is registered.
	 *
	 * @var string
	 */
	protected $overview_hook = '';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register() {
		// Before the router (priority 10), which adds its screen to this menu.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 9 );
		add_filter( 'views_edit-page', array( $this, 'add_view' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_list_query' ) );
		add_filter( 'display_post_states', array( $this, 'add_post_state' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'keep_list_arg' ), 10, 2 );
		add_filter( 'parent_file', array( $this, 'highlight_parent_file' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_submenu_file' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_overview_style' ) );
	}

	/**
	 * URL of the "Landing pages" view of the Pages list.
	 *
	 * @return string
	 */
	public static function get_list_url() {
		return admin_url( self::get_list_slug() );
	}

	/**
	 * Adds Overview, All landing pages and New landing page. The router adds its own entry.
	 *
	 * Every entry keeps its capability; WordPress hides the entries the user cannot open and moves the menu to the
	 * first one left.
	 *
	 * @return void
	 */
	public function register_menu() {
		$this->overview_hook = (string) add_menu_page(
			__( 'Landing Pages', 'kk-landing-pages-manager' ),
			__( 'Landing Pages', 'kk-landing-pages-manager' ),
			'edit_pages',
			self::MENU_SLUG,
			array( $this, 'render_overview' ),
			self::get_menu_icon(),
			21
		);

		// Same slug as the menu: the first entry, and no copy of the menu added by WordPress.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Overview', 'kk-landing-pages-manager' ),
			__( 'Overview', 'kk-landing-pages-manager' ),
			'edit_pages',
			self::MENU_SLUG,
			array( $this, 'render_overview' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'All landing pages', 'kk-landing-pages-manager' ),
			__( 'All landing pages', 'kk-landing-pages-manager' ),
			'edit_pages',
			self::get_list_slug()
		);

		if ( KKLPM_Landing_Page_Module::can_create_landing() ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'New landing page', 'kk-landing-pages-manager' ),
				__( 'New landing page', 'kk-landing-pages-manager' ),
				'edit_pages',
				self::get_new_landing_slug()
			);
		}
	}

	/**
	 * Loads the Overview style on its screen only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_overview_style( $hook_suffix ) {
		if ( '' === $this->overview_hook || $hook_suffix !== $this->overview_hook ) {
			return;
		}

		wp_enqueue_style( 'kklpm-overview', KKLPM_PLUGIN_URL . 'assets/css/overview.css', array(), KKLPM_VERSION );
	}

	/**
	 * Links of the Resources box on Overview: label and address on GitHub.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	protected static function get_resources() {
		return array(
			array( __( 'Setup with Local on Windows', 'kk-landing-pages-manager' ), self::DOCS_URL . rawurlencode( 'System Configuration On Local.md' ) ),
			array( __( 'Setup with XAMPP on Windows', 'kk-landing-pages-manager' ), self::DOCS_URL . rawurlencode( 'System Configuration With Xampp.md' ) ),
			array( __( 'Setup with Apache on Linux', 'kk-landing-pages-manager' ), self::DOCS_URL . rawurlencode( 'System Configuration With Apache On Linux.md' ) ),
			array( __( 'How routing works', 'kk-landing-pages-manager' ), self::DOCS_URL . 'Routing.md' ),
			array( __( 'Permissions', 'kk-landing-pages-manager' ), self::DOCS_URL . 'Permissions.md' ),
			array( __( 'Multilingual sites', 'kk-landing-pages-manager' ), self::DOCS_URL . 'Multilingual.md' ),
			array( __( 'Changelog', 'kk-landing-pages-manager' ), self::REPO_URL . '/blob/main/CHANGELOG.md' ),
			array( __( 'Report an issue', 'kk-landing-pages-manager' ), self::REPO_URL . '/issues' ),
		);
	}

	/**
	 * Steps of the Overview guide: Dashicons class, short name and what to do.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string}>
	 */
	protected static function get_guide_steps() {
		return array(
			array( 'dashicons-admin-page', __( 'Create a page', 'kk-landing-pages-manager' ), __( 'Click "New landing page" and enter a title.', 'kk-landing-pages-manager' ) ),
			array( 'dashicons-yes-alt', __( 'Enable landing mode', 'kk-landing-pages-manager' ), __( 'Make sure "Enable Landing Page" is selected in the Landing Page box.', 'kk-landing-pages-manager' ) ),
			array( 'dashicons-editor-code', __( 'Add your content', 'kk-landing-pages-manager' ), __( 'Choose a starter template or enter your HTML, CSS and JavaScript. Landing mode displays this content instead of the page\'s block content.', 'kk-landing-pages-manager' ) ),
			array( 'dashicons-admin-appearance', __( 'Choose display options', 'kk-landing-pages-manager' ), __( 'Optionally include your theme\'s header and footer or load WordPress styles and scripts.', 'kk-landing-pages-manager' ) ),
			array( 'dashicons-visibility', __( 'Publish and check', 'kk-landing-pages-manager' ), __( 'Publish the page, then use "View Page" to check the result.', 'kk-landing-pages-manager' ) ),
			array( 'dashicons-admin-site-alt3', __( 'Optionally configure an address', 'kk-landing-pages-manager' ), __( 'Open "Landing Domain Router", create a mapping to the page and activate it.', 'kk-landing-pages-manager' ) ),
		);
	}

	/**
	 * Renders Overview: header with logo and version, the numbered guide as cards, then the Manage box with the
	 * action buttons and the Resources box. Every action link follows the permissions of its destination.
	 *
	 * @return void
	 */
	public function render_overview() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'kk-landing-pages-manager' ) );
		}

		$new_tab = '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'kk-landing-pages-manager' ) . '</span>';
		?>
		<div class="wrap kklpm-overview">
			<div class="kklpm-overview__header">
				<img class="kklpm-overview__logo" src="<?php echo esc_url( KKLPM_PLUGIN_URL . 'assets/images/logo.svg' ); ?>" width="96" height="67" alt="" />
				<div class="kklpm-overview__title">
					<h1>KK Landing Pages Manager</h1>
					<p class="kklpm-overview__version">
						<?php
						/* translators: %s: plugin version number. */
						printf( esc_html__( 'Version %s', 'kk-landing-pages-manager' ), esc_html( KKLPM_VERSION ) );
						?>
					</p>
					<p class="kklpm-overview__intro"><?php esc_html_e( 'Create landing pages with their own HTML, CSS and JavaScript, independently of your active theme. Publish them at their WordPress address or map custom paths, subdomains and domains to them.', 'kk-landing-pages-manager' ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end" />

			<h2><?php esc_html_e( 'How to create a landing page', 'kk-landing-pages-manager' ); ?></h2>
			<ol class="kklpm-overview__steps">
				<?php foreach ( self::get_guide_steps() as $step ) : ?>
					<li class="kklpm-overview__step">
						<span class="dashicons <?php echo esc_attr( $step[0] ); ?>" aria-hidden="true"></span>
						<p>
							<?php
							/* translators: 1: short name of a step, such as "Create a page", 2: what to do in that step. */
							printf( esc_html__( '%1$s: %2$s', 'kk-landing-pages-manager' ), '<strong>' . esc_html( $step[1] ) . '</strong>', esc_html( $step[2] ) );
							?>
						</p>
					</li>
				<?php endforeach; ?>
			</ol>

			<div class="kklpm-overview__boxes">
				<div class="kklpm-overview__box">
					<h2><?php esc_html_e( 'Manage', 'kk-landing-pages-manager' ); ?></h2>
					<p><?php esc_html_e( 'Landing pages stay WordPress Pages: find them in their own view of the Pages list, and give them custom addresses with the Domain Router.', 'kk-landing-pages-manager' ); ?></p>
					<p class="kklpm-overview__actions">
						<?php if ( KKLPM_Landing_Page_Module::can_create_landing() ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( KKLPM_Landing_Page_Module::get_new_landing_url() ); ?>"><?php esc_html_e( 'New landing page', 'kk-landing-pages-manager' ); ?></a>
						<?php endif; ?>
						<a class="button" href="<?php echo esc_url( self::get_list_url() ); ?>"><?php esc_html_e( 'All landing pages', 'kk-landing-pages-manager' ); ?></a>
						<?php if ( current_user_can( KKLPM_Domain_Router_Admin_Page::CAPABILITY ) ) : ?>
							<a class="button" href="<?php echo esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url() ); ?>"><?php esc_html_e( 'Landing Domain Router', 'kk-landing-pages-manager' ); ?></a>
						<?php endif; ?>
						<?php if ( current_user_can( KKLPM_Settings_Page::CAPABILITY ) ) : ?>
							<a class="button" href="<?php echo esc_url( KKLPM_Settings_Page::get_page_url() ); ?>"><?php esc_html_e( 'Settings', 'kk-landing-pages-manager' ); ?></a>
						<?php endif; ?>
					</p>
					<p class="description"><?php esc_html_e( 'Custom domains and subdomains also require DNS, hosting and HTTPS configuration. The plugin does not configure these services.', 'kk-landing-pages-manager' ); ?></p>
				</div>
				<div class="kklpm-overview__box">
					<h2><?php esc_html_e( 'Resources', 'kk-landing-pages-manager' ); ?></h2>
					<ul class="kklpm-overview__resources">
						<?php foreach ( self::get_resources() as $resource ) : ?>
							<li><a href="<?php echo esc_url( $resource[1] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $resource[0] ); ?><?php echo $new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?><span class="dashicons dashicons-external" aria-hidden="true"></span></a></li>
						<?php endforeach; ?>
					</ul>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Adds "Landing pages (N)" to the views of the Pages list; hidden when there are none, unless it is open.
	 *
	 * @param array<string, string> $views Views by key.
	 * @return array<string, string>
	 */
	public function add_view( $views ) {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return $views;
		}

		$count   = count( KKLPM_Landing_Page_Meta::get_enabled_page_ids() );
		$current = self::is_list_request();

		if ( 0 === $count && ! $current ) {
			return $views;
		}

		$views[ self::VIEW_KEY ] = sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
			esc_url( self::get_list_url() ),
			$current ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Landing pages', 'kk-landing-pages-manager' ),
			esc_html( number_format_i18n( $count ) )
		);

		return $views;
	}

	/**
	 * Keeps only landing pages in the main query of the "Landing pages" view.
	 *
	 * @param WP_Query $query Query being prepared.
	 * @return void
	 */
	public function filter_list_query( $query ) {
		if ( ! is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() || 'page' !== $query->get( 'post_type' ) || ! self::is_list_request() ) {
			return;
		}

		$ids = KKLPM_Landing_Page_Meta::get_enabled_page_ids();
		// An empty post__in means no restriction: 0 matches no page.
		$query->set( 'post__in', empty( $ids ) ? array( 0 ) : $ids );
	}

	/**
	 * Adds "Landing page" next to the title of a landing page in the Pages list.
	 *
	 * @param array<string, string> $states States by key.
	 * @param WP_Post|mixed         $post   Listed post.
	 * @return array<string, string>
	 */
	public function add_post_state( $states, $post ) {
		if ( $post instanceof WP_Post && 'page' === $post->post_type && KKLPM_Landing_Page_Meta::is_enabled( $post->ID ) ) {
			$states[ self::VIEW_KEY ] = esc_html__( 'Landing page', 'kk-landing-pages-manager' );
		}

		return $states;
	}

	/**
	 * Keeps the view in the form of the list, so that search and filters stay inside it.
	 *
	 * @param string $post_type Post type of the list.
	 * @param string $which     Position of the filters: top or bottom.
	 * @return void
	 */
	public function keep_list_arg( $post_type, $which = 'top' ) {
		if ( 'page' !== $post_type || 'top' !== $which || ! self::is_list_request() ) {
			return;
		}

		printf( '<input type="hidden" name="%s" value="1" />', esc_attr( self::LIST_ARG ) );
	}

	/**
	 * Opens the Landing Pages menu on its view and on a new landing page, instead of Pages.
	 *
	 * @param string $parent_file Parent menu file.
	 * @return string
	 */
	public function highlight_parent_file( $parent_file ) {
		global $_wp_real_parent_file;

		if ( null === self::get_current_entry() ) {
			return $parent_file;
		}

		/*
		 * Right after this filter, get_admin_page_parent() finds the parent again from the post type ("Pages" for
		 * edit.php?post_type=page and post-new.php?post_type=page) and passes it through $_wp_real_parent_file:
		 * on these two screens only, Pages leads to the Landing Pages menu.
		 */
		$_wp_real_parent_file['edit.php?post_type=page'] = self::MENU_SLUG; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only on the landing view and on a new landing page.

		return self::MENU_SLUG;
	}

	/**
	 * Marks the entry of the Landing Pages menu that is open.
	 *
	 * @param string|null $submenu_file Submenu file.
	 * @param string      $parent_file  Parent menu file.
	 * @return string|null
	 */
	public function highlight_submenu_file( $submenu_file, $parent_file = '' ) {
		unset( $parent_file );
		$entry = self::get_current_entry();

		return null !== $entry ? $entry : $submenu_file;
	}

	/**
	 * Entry of the Landing Pages menu shown by the current screen, if any.
	 *
	 * @return string|null
	 */
	protected static function get_current_entry() {
		global $pagenow;

		if ( 'edit.php' === $pagenow && self::is_list_request() ) {
			return self::get_list_slug();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: chooses the open menu entry.
		$new_landing = isset( $_GET[ KKLPM_Landing_Page_Module::NEW_LANDING_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ KKLPM_Landing_Page_Module::NEW_LANDING_ARG ] ) ) : '';

		if ( 'post-new.php' === $pagenow && '1' === $new_landing ) {
			return self::get_new_landing_slug();
		}

		return null;
	}

	/**
	 * Whether the request opens the "Landing pages" view.
	 *
	 * @return bool
	 */
	protected static function is_list_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view of the list.
		$value = isset( $_GET[ self::LIST_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::LIST_ARG ] ) ) : '';

		return '1' === $value;
	}

	/**
	 * Menu slug of the view, relative to wp-admin.
	 *
	 * @return string
	 */
	protected static function get_list_slug() {
		return 'edit.php?post_type=page&' . self::LIST_ARG . '=1';
	}

	/**
	 * Menu slug of "New landing page", relative to wp-admin.
	 *
	 * @return string
	 */
	protected static function get_new_landing_slug() {
		return 'post-new.php?post_type=page&' . KKLPM_Landing_Page_Module::NEW_LANDING_ARG . '=1';
	}

	/**
	 * Rocket icon of the menu, one color: WordPress paints it with the colors of the admin scheme.
	 *
	 * @return string Data URI.
	 */
	protected static function get_menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">'
			. '<path fill="black" fill-rule="evenodd" d="M10 1c2.6 1.8 4 4.6 4 8v5H6V9c0-3.4 1.4-6.2 4-8zm0 4.6a1.6 1.6 0 1 0 0 3.2 1.6 1.6 0 0 0 0-3.2zM6 10.2 3 13.4V17l3-1.8zm8 0 3 3.2V17l-3-1.8zM8 15h4l-2 4z"/>'
			. '</svg>';

		// The admin menu colors only base64 SVG icons; the source is the readable markup above.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Menu icon, see above.
	}
}
