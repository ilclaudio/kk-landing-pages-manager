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
	 * Slug of the top-level menu and of its first entry, "All landing pages": a screen that sends to the view of
	 * the Pages list. With its own screen WordPress keeps the slug as parent and links the router through admin.php.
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
	 * Adds the Landing Pages menu: All landing pages and New landing page. The router adds its own entry.
	 *
	 * Every entry keeps its capability; WordPress hides the entries the user cannot open and moves the menu to the
	 * first one left.
	 *
	 * @return void
	 */
	public function register_menu() {
		$hook = add_menu_page(
			__( 'Landing Pages', 'kk-landing-pages-manager' ),
			__( 'Landing Pages', 'kk-landing-pages-manager' ),
			'edit_pages',
			self::MENU_SLUG,
			array( $this, 'render_list_link' ),
			self::get_menu_icon(),
			21
		);
		add_action( 'load-' . $hook, array( $this, 'redirect_to_list' ) );

		// Same slug as the menu: the first entry, and no copy of the menu added by WordPress.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'All landing pages', 'kk-landing-pages-manager' ),
			__( 'All landing pages', 'kk-landing-pages-manager' ),
			'edit_pages',
			self::MENU_SLUG,
			array( $this, 'render_list_link' )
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
	 * Sends the screen of the menu to the "Landing pages" view of the Pages list.
	 *
	 * @return void
	 */
	public function redirect_to_list() {
		wp_safe_redirect( self::get_list_url() );
		exit;
	}

	/**
	 * Fallback of the menu screen, shown only if the redirect did not happen.
	 *
	 * @return void
	 */
	public function render_list_link() {
		printf(
			'<div class="wrap"><p><a href="%1$s">%2$s</a></p></div>',
			esc_url( self::get_list_url() ),
			esc_html__( 'All landing pages', 'kk-landing-pages-manager' )
		);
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
			return self::MENU_SLUG;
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
