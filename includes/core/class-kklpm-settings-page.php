<?php
/**
 * Settings screen of Landing Pages Manager.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Landing Pages > Settings: for now, whether the plugin checks GitHub for new releases.
 *
 * The choice applies to the whole installation, like the updates themselves: it is stored as a network option
 * (a plain option on single sites) and the screen needs the `update_plugins` capability, which multisite gives to
 * super admins only. The check is on until someone turns it off; developers can force it with the
 * `kklpm_github_updates_enabled` filter.
 */
class KKLPM_Settings_Page {

	/**
	 * Slug of the screen.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'kklpm-settings';

	/**
	 * Capability needed to see and save the screen.
	 *
	 * @var string
	 */
	const CAPABILITY = 'update_plugins';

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
	 * Hooks the screen and its save handler.
	 *
	 * @return void
	 */
	public function register() {
		// After the router (priority 10), so the entry closes the Landing Pages menu.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 11 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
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
			self::CAPABILITY,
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
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'kk-landing-pages-manager' ) );
		}

		$saved      = self::is_updates_option_enabled();
		$effective  = self::is_updates_enabled();
		$overridden = $saved !== $effective;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag set by the save redirect.
		$updated = isset( $_GET['settings-updated'] ) && '1' === $_GET['settings-updated'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Settings', 'kk-landing-pages-manager' ); ?></h1>
			<?php if ( $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'kk-landing-pages-manager' ); ?></p></div>
			<?php endif; ?>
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
				<?php submit_button(); ?>
			</form>
		</div>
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
