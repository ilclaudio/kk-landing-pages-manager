<?php
/**
 * Updates from the public releases of the GitHub repository.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Offers the plugin updates published as GitHub releases, through the core update screens.
 *
 * The plugin header declares `Update URI: https://github.com/ilclaudio/kk-landing-pages-manager`, so WordPress asks
 * this class, on the `update_plugins_github.com` filter, instead of WordPress.org. Only the latest published release
 * is read (GitHub leaves out drafts and pre-releases); it is accepted with a stable version tag and the ZIP built by
 * `composer build:zip` attached. For a newer version, the header of the main plugin file at that tag gives the
 * WordPress and PHP requirements and must state the same version.
 *
 * Landing Pages > Settings can turn the check off (KKLPM_Settings_Page::is_updates_enabled()), and a copy of the
 * plugin that is a Git working copy is never offered updates (is_vcs_checkout()). Requests run only in
 * the core update cycle, never while serving a landing page. A valid answer is cached for
 * 12 hours; "Check again" on Dashboard > Updates skips the cache. Errors, rate limits and invalid answers show
 * no update and are not cached: the next core check tries again. Requests identify themselves with a generic
 * User-Agent, without the address of the site.
 */
class KKLPM_GitHub_Updater {

	/**
	 * Address of the repository; also the Update URI of the plugin header.
	 *
	 * @var string
	 */
	const REPO_URL = 'https://github.com/ilclaudio/kk-landing-pages-manager';

	/**
	 * GitHub API address of the latest published release.
	 *
	 * @var string
	 */
	const API_URL = 'https://api.github.com/repos/ilclaudio/kk-landing-pages-manager/releases/latest';

	/**
	 * Base address of the raw files of a tag.
	 *
	 * @var string
	 */
	const RAW_URL = 'https://raw.githubusercontent.com/ilclaudio/kk-landing-pages-manager/';

	/**
	 * Plugin slug: folder, text domain and prefix of the release ZIP.
	 *
	 * @var string
	 */
	const SLUG = 'kk-landing-pages-manager';

	/**
	 * Site transient holding the last valid release.
	 *
	 * @var string
	 */
	const CACHE_KEY = 'kklpm_github_release';

	/**
	 * Lifetime of the cached release, in seconds: 12 hours, the cycle of the core update check. A plain number,
	 * so the parsers also load without WordPress.
	 *
	 * @var int
	 */
	const CACHE_TTL = 43200;

	/**
	 * Timeout of each request to GitHub, in seconds.
	 *
	 * @var int
	 */
	const TIMEOUT = 10;

	/**
	 * Release read during the current request, so one page load asks GitHub at most once.
	 *
	 * @var array<string, string>|null
	 */
	protected $release = null;

	/**
	 * Whether $release holds the result of this request.
	 *
	 * @var bool
	 */
	protected $loaded = false;

	/**
	 * Hooks the updater into the core update cycle.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'update_plugins_github.com', array( $this, 'filter_update' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'filter_plugins_api' ), 10, 3 );
		add_filter( 'http_request_args', array( $this, 'filter_http_request_args' ), 10, 2 );
		add_filter( 'upgrader_source_selection', array( $this, 'keep_plugin_folder' ), 10, 4 );
	}

	/**
	 * Generic User-Agent of the requests to GitHub: plugin name and version, no site address.
	 *
	 * @return string
	 */
	public static function get_user_agent() {
		return 'KK-Landing-Pages-Manager/' . KKLPM_VERSION;
	}

	/**
	 * Whether the plugin folder is a Git working copy (it contains `.git`, a folder or the file of a worktree).
	 *
	 * Such a copy is never offered updates, so an update or an auto-update cannot overwrite a development checkout.
	 * WordPress checks only the plugins folder and its parents (WP_Automatic_Updater::is_vcs_checkout()), not the
	 * folder of each plugin. The `kklpm_is_vcs_checkout` filter can change the answer.
	 *
	 * @return bool
	 */
	public static function is_vcs_checkout() {
		/**
		 * Filters whether the plugin folder counts as a Git working copy, which is never offered updates.
		 *
		 * @param bool $is_checkout True when the plugin folder contains `.git`.
		 */
		return (bool) apply_filters( 'kklpm_is_vcs_checkout', file_exists( KKLPM_PLUGIN_DIR . '.git' ) );
	}

	/**
	 * Whether the updater answers the core update screens: check enabled and not a Git working copy.
	 *
	 * @return bool
	 */
	protected static function is_active() {
		return KKLPM_Settings_Page::is_updates_enabled() && ! self::is_vcs_checkout();
	}

	/**
	 * Validates a release read from the GitHub API and returns what the updater needs.
	 *
	 * Rejects drafts, pre-releases, tags that are not a stable version (v1.2.3 or 1.2.3), release pages of other
	 * repositories and releases without the expected ZIP (kk-landing-pages-manager-1.2.3.zip, fully uploaded, from
	 * the download address of this repository).
	 *
	 * @param mixed $data Decoded JSON of the release.
	 * @return array{version: string, tag: string, package: string, url: string, notes: string, published: string}|null
	 */
	public static function parse_release( $data ) {
		if ( ! is_array( $data ) || ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return null;
		}

		$tag = isset( $data['tag_name'] ) && is_string( $data['tag_name'] ) ? $data['tag_name'] : '';

		if ( ! preg_match( '/^v?(\d+\.\d+\.\d+)$/', $tag, $match ) ) {
			return null;
		}

		$version = $match[1];
		$url     = isset( $data['html_url'] ) && is_string( $data['html_url'] ) ? $data['html_url'] : '';

		if ( self::REPO_URL . '/releases/tag/' . $tag !== $url ) {
			return null;
		}

		$name    = self::SLUG . '-' . $version . '.zip';
		$package = self::REPO_URL . '/releases/download/' . $tag . '/' . $name;
		$found   = false;

		foreach ( isset( $data['assets'] ) && is_array( $data['assets'] ) ? $data['assets'] : array() as $asset ) {
			if ( is_array( $asset ) && isset( $asset['name'], $asset['state'], $asset['browser_download_url'] )
				&& $name === $asset['name'] && 'uploaded' === $asset['state'] && $package === $asset['browser_download_url'] ) {
				$found = true;
				break;
			}
		}

		if ( ! $found ) {
			return null;
		}

		return array(
			'version'   => $version,
			'tag'       => $tag,
			'package'   => $package,
			'url'       => $url,
			'notes'     => isset( $data['body'] ) && is_string( $data['body'] ) ? $data['body'] : '',
			'published' => isset( $data['published_at'] ) && is_string( $data['published_at'] ) ? $data['published_at'] : '',
		);
	}

	/**
	 * Reads version and requirements from the header of the main plugin file, as get_file_data() does.
	 *
	 * @param string $contents Contents of the main plugin file.
	 * @return array{version: string, requires: string, requires_php: string}
	 */
	public static function parse_plugin_header( $contents ) {
		$fields = array(
			'version'      => 'Version',
			'requires'     => 'Requires at least',
			'requires_php' => 'Requires PHP',
		);
		$header = array();

		foreach ( $fields as $key => $label ) {
			$value = '';

			if ( preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( $label, '/' ) . ':(.*)$/mi', (string) $contents, $match ) ) {
				$value = trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) );
			}

			$header[ $key ] = $value;
		}

		return $header;
	}

	/**
	 * Answers the core update check for this plugin with the latest valid release.
	 *
	 * WordPress compares the version with the installed one: a newer release becomes an update, any other goes to
	 * the "no update" list.
	 *
	 * @param array<string, mixed>|false $update      Update data from other filters, or false.
	 * @param array<string, string>      $plugin_data Plugin headers.
	 * @param string                     $plugin_file Plugin path relative to the plugins folder.
	 * @return array<string, mixed>|false
	 */
	public function filter_update( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( KKLPM_PLUGIN_FILE ) !== $plugin_file || ! self::is_active() ) {
			return $update;
		}

		$release = $this->get_release();

		if ( null === $release ) {
			return $update;
		}

		$data = array(
			'slug'    => self::SLUG,
			'version' => $release['version'],
			'url'     => $release['url'],
			'package' => $release['package'],
		);

		foreach ( array( 'requires', 'requires_php' ) as $key ) {
			if ( ! empty( $release[ $key ] ) ) {
				$data[ $key ] = $release[ $key ];
			}
		}

		return $data;
	}

	/**
	 * Fills the "View details" window of the update notice with the release notes.
	 *
	 * @param false|object|array<string, mixed> $result Result from other filters.
	 * @param string                            $action Requested plugins_api() action.
	 * @param object                            $args   Request arguments.
	 * @return false|object|array<string, mixed>
	 */
	public function filter_plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || self::SLUG !== $args->slug || ! self::is_active() ) {
			return $result;
		}

		$release = $this->get_release();

		if ( null === $release ) {
			return $result;
		}

		$notes = '' !== trim( $release['notes'] ) ? wpautop( esc_html( $release['notes'] ) ) : '';
		$link  = sprintf(
			'<p><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>',
			esc_url( $release['url'] ),
			esc_html__( 'View the release on GitHub', 'kk-landing-pages-manager' )
		);

		return (object) array(
			'name'          => 'KK Landing Pages Manager',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => '<a href="https://www.claudiobattaglino.it">IoClaudio</a>',
			'homepage'      => self::REPO_URL,
			'requires'      => $release['requires'] ?? '',
			'requires_php'  => $release['requires_php'] ?? '',
			'last_updated'  => $release['published'],
			'download_link' => $release['package'],
			'sections'      => array(
				'changelog' => $notes . $link,
			),
		);
	}

	/**
	 * Gives the download of the release ZIP the same generic User-Agent as the other requests to GitHub.
	 *
	 * @param array<string, mixed> $args HTTP request arguments.
	 * @param string               $url  Request URL.
	 * @return array<string, mixed>
	 */
	public function filter_http_request_args( $args, $url ) {
		if ( is_string( $url ) && str_starts_with( $url, self::REPO_URL . '/releases/download/' ) ) {
			$args['user-agent'] = self::get_user_agent();
		}

		return $args;
	}

	/**
	 * Keeps the folder of the installed plugin when the release ZIP uses another name.
	 *
	 * The ZIP holds `kk-landing-pages-manager/`; a site that installed the plugin in a renamed folder would
	 * otherwise get a second copy and lose the active state.
	 *
	 * @param string|WP_Error      $source        Folder of the unpacked package.
	 * @param string               $remote_source Folder that contains it.
	 * @param mixed                $upgrader      Upgrader instance.
	 * @param array<string, mixed> $hook_extra    Extra arguments of the upgrade.
	 * @return string|WP_Error
	 */
	public function keep_plugin_folder( $source, $remote_source, $upgrader = null, $hook_extra = array() ) {
		global $wp_filesystem;

		$plugin = plugin_basename( KKLPM_PLUGIN_FILE );

		if ( ! is_string( $source ) || ! is_array( $hook_extra ) || ! isset( $hook_extra['plugin'] ) || $plugin !== $hook_extra['plugin'] ) {
			return $source;
		}

		$folder = dirname( $plugin );

		if ( '.' === $folder || basename( untrailingslashit( $source ) ) === $folder ) {
			return $source;
		}

		$target = trailingslashit( $remote_source ) . $folder;

		if ( ! $wp_filesystem instanceof WP_Filesystem_Base || ! $wp_filesystem->move( untrailingslashit( $source ), $target, true ) ) {
			return new WP_Error( 'kklpm_update_folder', __( 'The update could not keep the folder name of the installed plugin.', 'kk-landing-pages-manager' ) );
		}

		return trailingslashit( $target );
	}

	/**
	 * Latest valid release: from this request, from the cache, or asked to GitHub.
	 *
	 * @return array<string, string>|null
	 */
	protected function get_release() {
		if ( $this->loaded ) {
			return $this->release;
		}

		$cached = self::is_force_check() ? false : get_site_transient( self::CACHE_KEY );

		if ( is_array( $cached ) && isset( $cached['version'], $cached['package'] ) ) {
			$this->release = $cached;
		} else {
			$this->release = $this->fetch_release();

			if ( null !== $this->release ) {
				set_site_transient( self::CACHE_KEY, $this->release, self::CACHE_TTL );
			}
		}

		$this->loaded = true;

		return $this->release;
	}

	/**
	 * Whether the user asked "Check again" on Dashboard > Updates.
	 *
	 * @return bool
	 */
	protected static function is_force_check() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag of the core "Check again" link, which has no nonce.
		return doing_action( 'load-update-core.php' ) && ! empty( $_GET['force-check'] ) && current_user_can( 'update_plugins' );
	}

	/**
	 * Asks GitHub for the latest release and, when it is newer, for the requirements stated at its tag.
	 *
	 * @return array<string, string>|null Release, or null on any error or invalid answer.
	 */
	protected function fetch_release() {
		$body    = $this->request( self::API_URL, 'application/vnd.github+json' );
		$release = null === $body ? null : self::parse_release( json_decode( $body, true ) );

		if ( null === $release || ! version_compare( $release['version'], KKLPM_VERSION, '>' ) ) {
			return $release;
		}

		$file = $this->request( self::RAW_URL . rawurlencode( $release['tag'] ) . '/' . self::SLUG . '.php', 'text/plain' );

		if ( null === $file ) {
			return null;
		}

		$header = self::parse_plugin_header( $file );

		if ( $header['version'] !== $release['version'] ) {
			return null;
		}

		$release['requires']     = $header['requires'];
		$release['requires_php'] = $header['requires_php'];

		return $release;
	}

	/**
	 * Sends a GET request to GitHub with the generic User-Agent.
	 *
	 * @param string $url    Request URL.
	 * @param string $accept Accepted media type.
	 * @return string|null Response body, or null on errors and non-200 answers (rate limits included).
	 */
	protected function request( $url, $accept ) {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'user-agent'          => self::get_user_agent(),
				'limit_response_size' => MB_IN_BYTES,
				'headers'             => array(
					'Accept' => $accept,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		return wp_remote_retrieve_body( $response );
	}
}
