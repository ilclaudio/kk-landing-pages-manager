<?php
/**
 * Clears the caches of the supported page caching plugins.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Asks the page caching plugins active on the site to clear their copies, mapped addresses included.
 *
 * The cache belongs to other plugins: this class only calls their public functions or fires their actions, as listed
 * by get_supported_plugins(). A plugin counts as present when its full purge is available: the function exists or the
 * action has listeners. Each present plugin clears its whole cache and, where it offers one, the copies of the given
 * URLs too, because some full purges cover only the host of the site and miss mapped subdomains and domains. Then the
 * `kklpm_purge_page_cache` action receives the URLs, for caches this list does not cover. No external HTTP request.
 *
 * One instance per request (see shared()) clears each cache at most once: later calls only clear URLs not seen yet.
 * Meant for admin requests that change landing pages, mappings or settings, never for the rendering of a landing.
 * The shared instance is also a plugin module: register() hooks the purges that follow page saves.
 *
 * @phpstan-type KKLPMCacheCall array{function?: non-empty-string, action?: non-empty-string, args?: list<mixed>, batch?: bool}
 * @phpstan-type KKLPMCachePlugin array{name: string, purge_all: KKLPMCacheCall, purge_url?: KKLPMCacheCall}
 */
class KKLPM_Page_Cache_Purger {

	/**
	 * Action fired with the purged URLs after the supported plugins are cleared.
	 *
	 * @var string
	 */
	const PURGE_ACTION = 'kklpm_purge_page_cache';

	/**
	 * Instance shared by the current request.
	 *
	 * @var self|null
	 */
	protected static $shared = null;

	/**
	 * Supported plugins, keyed by a stable slug.
	 *
	 * @var array<string, KKLPMCachePlugin>
	 */
	protected $plugins;

	/**
	 * Whether the full purges already ran in this request.
	 *
	 * @var bool
	 */
	protected $purged_all = false;

	/**
	 * Slugs of the plugins cleared so far.
	 *
	 * @var list<string>
	 */
	protected $purged = array();

	/**
	 * URLs already cleared, as keys.
	 *
	 * @var array<string, true>
	 */
	protected $purged_urls = array();

	/**
	 * Builds a purger for the given plugins.
	 *
	 * @param array<string, KKLPMCachePlugin>|null $plugins Supported plugins; null for get_supported_plugins().
	 */
	public function __construct( $plugins = null ) {
		$this->plugins = null === $plugins ? self::get_supported_plugins() : $plugins;
	}

	/**
	 * Instance shared by the current request, so each cache is cleared at most once.
	 *
	 * @return self
	 */
	public static function shared() {
		if ( null === self::$shared ) {
			self::$shared = new self();
		}

		return self::$shared;
	}

	/**
	 * Hooks the purge that follows the save of a page.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_after_insert_post', array( $this, 'handle_page_saved' ), 10, 2 );
	}

	/**
	 * Clears the caches after a page with active mappings is saved, when caching plugins may store mapped addresses.
	 *
	 * When they may not (the default), mapped addresses have no stored copies to clear. Runs after every change made
	 * through wp_insert_post() and wp_update_post(): editor saves, status changes, trash and restore. A translation
	 * counts for the mappings of its source page, which serve it too. Revisions, autosaves and auto-drafts are skipped.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Saved post.
	 * @return void
	 */
	public function handle_page_saved( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || 'auto-draft' === $post->post_status ) {
			return;
		}

		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ! KKLPM_Settings_Page::is_mapped_caching_allowed() ) {
			return;
		}

		$page_ids       = array( (int) $post_id );
		$source_page_id = KKLPM_Language_Adapter_Resolver::get_active_adapter()->get_source_page_id( (int) $post_id );

		if ( null !== $source_page_id ) {
			$page_ids[] = (int) $source_page_id;
		}

		$mappings = array();

		foreach ( $page_ids as $page_id ) {
			$mappings = array_merge( $mappings, KKLPM_Domain_Map_Repository::get_active_mappings_for_page( $page_id ) );
		}

		if ( array() !== $mappings ) {
			$this->purge( self::get_mapping_urls( $mappings ) );
		}
	}

	/**
	 * Page caching plugins the purger knows, with the public API each one offers.
	 *
	 * `purge_all` clears the whole cache and also tells whether the plugin is present; `purge_url`, when the plugin has
	 * it, clears one URL (or, with `batch`, a list of URLs). Each call is a `function` called with `args` (then the URL)
	 * or an `action` fired with them.
	 *
	 * @return array<string, KKLPMCachePlugin>
	 */
	public static function get_supported_plugins() {
		return array(
			'wp-super-cache'       => array(
				'name'      => 'WP Super Cache',
				// Blog ID 0 clears every host folder, mapped hosts included.
				'purge_all' => array(
					'function' => 'wp_cache_clear_cache',
					'args'     => array( 0 ),
				),
			),
			'w3-total-cache'       => array(
				'name'      => 'W3 Total Cache',
				'purge_all' => array( 'function' => 'w3tc_flush_all' ),
				'purge_url' => array( 'function' => 'w3tc_flush_url' ),
			),
			'wp-rocket'            => array(
				'name'      => 'WP Rocket',
				'purge_all' => array( 'function' => 'rocket_clean_domain' ),
				'purge_url' => array(
					'function' => 'rocket_clean_files',
					'batch'    => true,
				),
			),
			'litespeed-cache'      => array(
				'name'      => 'LiteSpeed Cache',
				'purge_all' => array( 'action' => 'litespeed_purge_all' ),
				'purge_url' => array( 'action' => 'litespeed_purge_url' ),
			),
			'wp-fastest-cache'     => array(
				'name'      => 'WP Fastest Cache',
				'purge_all' => array( 'action' => 'wpfc_clear_all_cache' ),
			),
			'cache-enabler'        => array(
				'name'      => 'Cache Enabler',
				'purge_all' => array( 'action' => 'cache_enabler_clear_complete_cache' ),
				'purge_url' => array( 'action' => 'cache_enabler_clear_page_cache_by_url' ),
			),
			'breeze'               => array(
				'name'      => 'Breeze',
				'purge_all' => array( 'action' => 'breeze_clear_all_cache' ),
			),
			'siteground-optimizer' => array(
				'name'      => 'SiteGround Optimizer',
				'purge_all' => array( 'function' => 'sg_cachepress_purge_everything' ),
				'purge_url' => array( 'function' => 'sg_cachepress_purge_cache' ),
			),
			'hummingbird'          => array(
				'name'      => 'Hummingbird',
				'purge_all' => array( 'action' => 'wphb_clear_page_cache' ),
			),
			'nginx-helper'         => array(
				'name'      => 'Nginx Helper',
				'purge_all' => array( 'action' => 'rt_nginx_helper_purge_all' ),
			),
		);
	}

	/**
	 * Names of the supported plugins present on the site, keyed by slug.
	 *
	 * @return array<string, string>
	 */
	public function get_available_plugins() {
		$available = array();

		foreach ( $this->plugins as $slug => $plugin ) {
			if ( self::is_call_available( $plugin['purge_all'] ) ) {
				$available[ $slug ] = $plugin['name'];
			}
		}

		return $available;
	}

	/**
	 * Name of a supported plugin, or an empty string for an unknown slug.
	 *
	 * @param string $slug Plugin slug.
	 * @return string
	 */
	public function get_plugin_name( $slug ) {
		return isset( $this->plugins[ $slug ] ) ? $this->plugins[ $slug ]['name'] : '';
	}

	/**
	 * Clears the caches of the plugins present and the copies of the given URLs.
	 *
	 * @param array<int, string> $urls Addresses whose copies must go, such as the current and old URLs of a mapping.
	 * @return list<string> Slugs of the plugins cleared in this request, in table order.
	 */
	public function purge( array $urls = array() ) {
		$new_urls = array();

		foreach ( $urls as $url ) {
			$url = (string) $url;
			if ( '' !== $url && ! isset( $this->purged_urls[ $url ] ) ) {
				$this->purged_urls[ $url ] = true;
				$new_urls[]                = $url;
			}
		}

		if ( $this->purged_all && array() === $new_urls ) {
			return $this->purged;
		}

		$first_run        = ! $this->purged_all;
		$this->purged_all = true;

		foreach ( $this->plugins as $slug => $plugin ) {
			if ( ! self::is_call_available( $plugin['purge_all'] ) ) {
				continue;
			}

			// A full purge runs once per request; later calls only clear new URLs of the plugins it cleared.
			$done = $first_run ? self::run_call( $plugin['purge_all'] ) : in_array( $slug, $this->purged, true );

			if ( $done && isset( $plugin['purge_url'] ) && array() !== $new_urls && self::is_call_available( $plugin['purge_url'] ) ) {
				self::run_url_call( $plugin['purge_url'], $new_urls );
			}

			if ( $done && ! in_array( $slug, $this->purged, true ) ) {
				$this->purged[] = $slug;
			}
		}

		/**
		 * Fires after the supported caching plugins are cleared, to clear other caches of the given addresses.
		 *
		 * @param list<string> $urls   Addresses not cleared before in this request; may be empty on the first purge.
		 * @param list<string> $purged Slugs of the supported plugins cleared in this request.
		 */
		do_action( 'kklpm_purge_page_cache', $new_urls, $this->purged );

		return $this->purged;
	}

	/**
	 * Front-end URLs of the given mappings, without duplicates.
	 *
	 * @param array<int, array<string, mixed>> $mappings Mapping rows or data.
	 * @return list<string>
	 */
	public static function get_mapping_urls( array $mappings ) {
		$urls = array();

		foreach ( $mappings as $mapping ) {
			$url = KKLPM_Domain_Router_Module::build_mapping_url( $mapping );
			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Whether a call can run: its function exists or its action has listeners.
	 *
	 * @param array<string, mixed> $call Call.
	 * @phpstan-param KKLPMCacheCall $call
	 * @return bool
	 */
	protected static function is_call_available( array $call ) {
		if ( isset( $call['function'] ) ) {
			return is_callable( $call['function'] );
		}

		return isset( $call['action'] ) && false !== has_action( $call['action'] );
	}

	/**
	 * Runs a call with its arguments plus the extra ones; an error of the other plugin does not stop the others.
	 *
	 * @param array<string, mixed> $call  Call.
	 * @param array<int, mixed>    $extra Arguments after the configured ones.
	 * @phpstan-param KKLPMCacheCall $call
	 * @phpstan-param list<mixed> $extra
	 * @return bool Whether the call ran without errors.
	 */
	protected static function run_call( array $call, array $extra = array() ) {
		$args = array_merge( isset( $call['args'] ) ? $call['args'] : array(), $extra );

		try {
			if ( isset( $call['function'] ) && is_callable( $call['function'] ) ) {
				call_user_func_array( $call['function'], $args );
			} elseif ( isset( $call['action'] ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Actions of the caching plugins.
				do_action( $call['action'], ...$args );
			}
		} catch ( \Throwable $error ) {
			return false;
		}

		return true;
	}

	/**
	 * Clears the given URLs: one call with the list for batch calls, one call per URL otherwise.
	 *
	 * @param array<string, mixed> $call Call.
	 * @param array<int, string>   $urls URLs.
	 * @phpstan-param KKLPMCacheCall $call
	 * @phpstan-param list<string> $urls
	 * @return void
	 */
	protected static function run_url_call( array $call, array $urls ) {
		if ( ! empty( $call['batch'] ) ) {
			self::run_call( $call, array( $urls ) );
			return;
		}

		foreach ( $urls as $url ) {
			self::run_call( $call, array( $url ) );
		}
	}
}
