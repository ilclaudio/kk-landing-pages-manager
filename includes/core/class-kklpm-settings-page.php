<?php
/**
 * Settings screen of Landing Pages Manager.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Landing Pages > Settings: whether the plugin checks GitHub for new releases, and whether caching plugins may store
 * the landing pages served at mapped addresses.
 *
 * Each section has its own capability and form. Updates apply to the whole installation, like the updates themselves:
 * a network option (a plain option on single sites) behind `update_plugins`, which multisite gives to super admins
 * only; the check is on until someone turns it off, and the `kklpm_github_updates_enabled` filter can force it.
 * Caching belongs to each site and to whoever manages its mappings: a site option behind the Domain Router
 * capability, off by default, which the `kklpm_allow_mapped_caching` filter can force. The screen opens for users
 * with either capability and shows each of them only their sections.
 */
class KKLPM_Settings_Page {

	/**
	 * Slug of the screen.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'kklpm-settings';

	/**
	 * Capability needed to see and save the Updates section.
	 *
	 * @var string
	 */
	const CAPABILITY = 'update_plugins';

	/**
	 * Capability needed to see and save the Caching section: the one that manages mappings.
	 *
	 * @var string
	 */
	const CACHING_CAPABILITY = KKLPM_Domain_Router_Admin_Page::CAPABILITY;

	/**
	 * Site option holding '1' (caching plugins may store mapped addresses) or '0' (they are asked not to).
	 *
	 * @var string
	 */
	const CACHING_OPTION = 'kklpm_allow_mapped_caching';

	/**
	 * Network option holding '1' (check on) or '0' (check off).
	 *
	 * @var string
	 */
	const UPDATES_OPTION = 'kklpm_github_updates';

	/**
	 * Action of the save request sent to admin-post.php.
	 *
	 * @var string
	 */
	const SAVE_ACTION = 'kklpm_save_settings';

	/**
	 * Nonce field of the save form.
	 *
	 * @var string
	 */
	const NONCE_NAME = 'kklpm_settings_nonce';

	/**
	 * Action of the Caching save request sent to admin-post.php.
	 *
	 * @var string
	 */
	const CACHING_SAVE_ACTION = 'kklpm_save_caching_settings';

	/**
	 * Nonce field of the Caching form.
	 *
	 * @var string
	 */
	const CACHING_NONCE_NAME = 'kklpm_caching_settings_nonce';

	/**
	 * Hooks the screen and its save handler.
	 *
	 * @return void
	 */
	public function register() {
		// After the router (priority 10), so the entry closes the Landing Pages menu.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 11 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::CACHING_SAVE_ACTION, array( $this, 'handle_save_caching' ) );
	}

	/**
	 * Whether the current user can open the screen: they can see at least one of its sections.
	 *
	 * @return bool
	 */
	public static function can_access() {
		return current_user_can( self::CAPABILITY ) || current_user_can( self::CACHING_CAPABILITY );
	}

	/**
	 * Capability of the menu entry: one the current user holds, so the entry appears for either section.
	 *
	 * @return string
	 */
	protected static function get_menu_capability() {
		return current_user_can( self::CAPABILITY ) ? self::CAPABILITY : self::CACHING_CAPABILITY;
	}

	/**
	 * Adds Landing Pages > Settings.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			KKLPM_Landing_Pages_Admin::MENU_SLUG,
			__( 'Settings', 'kk-landing-pages-manager' ),
			__( 'Settings', 'kk-landing-pages-manager' ),
			self::get_menu_capability(),
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Address of the screen.
	 *
	 * @param array<string, string> $args Extra query arguments.
	 * @return string
	 */
	public static function get_page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE_SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Whether the saved setting asks to check GitHub for updates; on by default.
	 *
	 * @return bool
	 */
	public static function is_updates_option_enabled() {
		return '0' !== (string) get_site_option( self::UPDATES_OPTION, '1' );
	}

	/**
	 * Whether the plugin checks GitHub for updates: the saved setting, unless code on the site forces it.
	 *
	 * @return bool
	 */
	public static function is_updates_enabled() {
		/**
		 * Filters whether KK Landing Pages Manager checks its GitHub releases for updates.
		 *
		 * @param bool $enabled Saved setting of Landing Pages > Settings.
		 */
		return (bool) apply_filters( 'kklpm_github_updates_enabled', self::is_updates_option_enabled() );
	}

	/**
	 * Whether the saved setting lets caching plugins store mapped addresses; off by default.
	 *
	 * @return bool
	 */
	public static function is_mapped_caching_option_enabled() {
		return '1' === (string) get_option( self::CACHING_OPTION, '0' );
	}

	/**
	 * Whether caching plugins may store the landing pages served at mapped addresses: the saved setting, unless code
	 * on the site forces it.
	 *
	 * @return bool
	 */
	public static function is_mapped_caching_allowed() {
		/**
		 * Filters whether caching plugins may store the landing pages served at mapped addresses.
		 *
		 * When false, the plugin asks caching plugins, servers and CDNs not to store those responses.
		 *
		 * @param bool $allowed Saved setting of Landing Pages > Settings.
		 */
		return (bool) apply_filters( 'kklpm_allow_mapped_caching', self::is_mapped_caching_option_enabled() );
	}

	/**
	 * Renders the screen: each section only for users who hold its capability.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! self::can_access() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'kk-landing-pages-manager' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag set by the save redirect.
		$updated = isset( $_GET['settings-updated'] ) && '1' === $_GET['settings-updated'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Settings', 'kk-landing-pages-manager' ); ?></h1>
			<?php if ( $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'kk-landing-pages-manager' ); ?></p></div>
			<?php endif; ?>
			<?php
			if ( current_user_can( self::CAPABILITY ) ) {
				$this->render_updates_section();
			}

			if ( current_user_can( self::CACHING_CAPABILITY ) ) {
				$this->render_caching_section();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Renders the Updates section and its form.
	 *
	 * @return void
	 */
	protected function render_updates_section() {
		$saved      = self::is_updates_option_enabled();
		$effective  = self::is_updates_enabled();
		$overridden = $saved !== $effective;
		?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>" />
				<?php wp_nonce_field( self::SAVE_ACTION, self::NONCE_NAME ); ?>
				<h2><?php esc_html_e( 'Updates', 'kk-landing-pages-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'GitHub updates', 'kk-landing-pages-manager' ); ?></th>
							<td>
								<label for="kklpm-github-updates">
									<input type="checkbox" name="kklpm_github_updates" id="kklpm-github-updates" value="1" aria-describedby="kklpm-github-updates-description"<?php checked( $effective ); ?><?php disabled( $overridden ); ?> />
									<?php esc_html_e( 'Check for updates on GitHub', 'kk-landing-pages-manager' ); ?>
								</label>
								<p class="description" id="kklpm-github-updates-description">
									<?php esc_html_e( 'During the WordPress update check, about twice a day, or when you click "Check again" in Dashboard > Updates, the plugin asks GitHub for new releases. GitHub receives the IP address of the server and the plugin version, not the address of the site. When this is off, install new versions manually from the releases page.', 'kk-landing-pages-manager' ); ?>
									<a href="<?php echo esc_url( KKLPM_GitHub_Updater::REPO_URL . '/releases' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Releases on GitHub', 'kk-landing-pages-manager' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'kk-landing-pages-manager' ); ?></span></a>
								</p>
								<?php if ( $overridden ) : ?>
									<p class="description"><?php esc_html_e( 'Code on this site sets this option with the kklpm_github_updates_enabled filter.', 'kk-landing-pages-manager' ); ?></p>
								<?php endif; ?>
								<?php if ( KKLPM_GitHub_Updater::is_vcs_checkout() ) : ?>
									<p class="description"><?php esc_html_e( 'The plugin folder is a Git working copy, so WordPress offers no updates for it, whatever this option says.', 'kk-landing-pages-manager' ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save update settings', 'kk-landing-pages-manager' ), 'primary', 'submit-updates' ); ?>
			</form>
		<?php
	}

	/**
	 * Renders the Caching section and its form.
	 *
	 * @return void
	 */
	protected function render_caching_section() {
		$saved      = self::is_mapped_caching_option_enabled();
		$effective  = self::is_mapped_caching_allowed();
		$overridden = $saved !== $effective;
		?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CACHING_SAVE_ACTION ); ?>" />
				<?php wp_nonce_field( self::CACHING_SAVE_ACTION, self::CACHING_NONCE_NAME ); ?>
				<h2><?php esc_html_e( 'Caching', 'kk-landing-pages-manager' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Mapped addresses', 'kk-landing-pages-manager' ); ?></th>
							<td>
								<label for="kklpm-allow-mapped-caching">
									<input type="checkbox" name="kklpm_allow_mapped_caching" id="kklpm-allow-mapped-caching" value="1" aria-describedby="kklpm-allow-mapped-caching-description"<?php checked( $effective ); ?><?php disabled( $overridden ); ?> />
									<?php esc_html_e( 'Allow caching plugins to store mapped addresses', 'kk-landing-pages-manager' ); ?>
								</label>
								<p class="description" id="kklpm-allow-mapped-caching-description">
									<?php esc_html_e( 'When unchecked, the plugin asks caching plugins, servers and CDNs not to store landing pages served at a mapped path, subdomain or domain, so changes appear at once. Check it only if these pages need caching for heavy traffic: after each change, clear the cache below.', 'kk-landing-pages-manager' ); ?>
								</p>
								<?php if ( $overridden ) : ?>
									<p class="description"><?php esc_html_e( 'Code on this site sets this option with the kklpm_allow_mapped_caching filter.', 'kk-landing-pages-manager' ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save caching settings', 'kk-landing-pages-manager' ), 'primary', 'submit-caching' ); ?>
			</form>
		<?php
	}

	/**
	 * Saves the screen; turning the check off also clears the cached release and any pending update notice.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'kk-landing-pages-manager' ), 403 );
		}

		$nonce = isset( $_POST[ self::NONCE_NAME ] ) && is_string( $_POST[ self::NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::SAVE_ACTION ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'kk-landing-pages-manager' ), 403 );
		}

		// A filter that forces the check disables the checkbox, which the browser then leaves out: keep the saved value.
		$enabled = self::is_updates_option_enabled() === self::is_updates_enabled()
			? isset( $_POST['kklpm_github_updates'] ) && '1' === $_POST['kklpm_github_updates']
			: self::is_updates_option_enabled();

		update_site_option( self::UPDATES_OPTION, $enabled ? '1' : '0' );
		delete_site_transient( KKLPM_GitHub_Updater::CACHE_KEY );

		if ( ! $enabled ) {
			self::forget_pending_update();
		}

		$this->redirect( self::get_page_url( array( 'settings-updated' => '1' ) ) );
	}

	/**
	 * Saves the Caching section.
	 *
	 * @return void
	 */
	public function handle_save_caching() {
		if ( ! current_user_can( self::CACHING_CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'kk-landing-pages-manager' ), 403 );
		}

		$nonce = isset( $_POST[ self::CACHING_NONCE_NAME ] ) && is_string( $_POST[ self::CACHING_NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::CACHING_NONCE_NAME ] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::CACHING_SAVE_ACTION ) ) {
			wp_die( esc_html__( 'The link you followed has expired. Please try again.', 'kk-landing-pages-manager' ), 403 );
		}

		// A filter that forces the value disables the checkbox, which the browser then leaves out: keep the saved value.
		$allowed = self::is_mapped_caching_option_enabled() === self::is_mapped_caching_allowed()
			? isset( $_POST['kklpm_allow_mapped_caching'] ) && '1' === $_POST['kklpm_allow_mapped_caching']
			: self::is_mapped_caching_option_enabled();

		update_option( self::CACHING_OPTION, $allowed ? '1' : '0' );

		$this->redirect( self::get_page_url( array( 'settings-updated' => '1' ) ) );
	}

	/**
	 * Removes this plugin from the update data WordPress keeps, so a notice found earlier disappears at once.
	 *
	 * @return void
	 */
	protected static function forget_pending_update() {
		$updates = get_site_transient( 'update_plugins' );
		$plugin  = plugin_basename( KKLPM_PLUGIN_FILE );

		if ( ! is_object( $updates ) ) {
			return;
		}

		foreach ( array( 'response', 'no_update' ) as $list ) {
			if ( isset( $updates->$list ) && is_array( $updates->$list ) ) {
				unset( $updates->$list[ $plugin ] );
			}
		}

		set_site_transient( 'update_plugins', $updates );
	}

	/**
	 * Redirects after saving.
	 *
	 * @param string $url Destination.
	 * @return void
	 */
	protected function redirect( $url ) {
		wp_safe_redirect( $url );
		exit;
	}
}
