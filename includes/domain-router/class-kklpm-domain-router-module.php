<?php
/**
 * Runtime routing module for landing page domain mappings.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves incoming requests against configured landing page mappings.
 *
 * @phpstan-import-type KKLPMMappingRow from KKLPM_Domain_Map_Repository
 */
class KKLPM_Domain_Router_Module {

	/**
	 * Custom marker used when the router applies a mapped page request.
	 *
	 * @var string
	 */
	const MATCHED_RULE = 'kklpm-domain-router';

	/**
	 * Query var holding the mapped source page ID for the current routed request.
	 *
	 * Always the page a mapping was configured against, even when the
	 * request actually renders a translated page. Mappings are keyed by
	 * source page, so canonical lookups must use this, not the resolved ID.
	 *
	 * @var string
	 */
	const SOURCE_PAGE_ID_QUERY_VAR = 'kklpm_source_page_id';

	/**
	 * Query var holding the final resolved page ID for the current routed request.
	 *
	 * The page ID actually applied to the main query — the source page, or
	 * its translation when one was resolved.
	 *
	 * @var string
	 */
	const RESOLVED_PAGE_ID_QUERY_VAR = 'kklpm_resolved_page_id';

	/**
	 * Registers module hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'parse_request', array( $this, 'handle_parse_request' ) );
		add_filter( 'get_canonical_url', array( $this, 'filter_canonical_url' ), 10, 2 );
		add_filter( 'redirect_canonical', array( $this, 'filter_redirect_canonical' ), 10, 2 );
	}

	/**
	 * Keeps the address of a request the router served, cancelling a WordPress canonical redirect that would leave it.
	 *
	 * Without this, redirect_canonical() sends a mapping that targets the static front page to
	 * home_url( '/' ) before rendering. A redirect that keeps the mapped address is preserved: the same
	 * path on the same host (such as adding the final slash) or on the www/non-www variant of the home host. Only requests with a resolved routed page are affected:
	 * every other request, including the 404 of an invalid mapping, keeps the native redirects.
	 *
	 * @param string|false $redirect_url  Redirect URL computed by WordPress, or false.
	 * @param string       $requested_url Requested URL.
	 * @return string|false
	 */
	public function filter_redirect_canonical( $redirect_url, $requested_url = '' ) {
		if ( ! $redirect_url || (int) get_query_var( self::RESOLVED_PAGE_ID_QUERY_VAR, 0 ) <= 0 ) {
			return $redirect_url;
		}

		return self::keeps_mapped_address( (string) $redirect_url, (string) $requested_url ) ? $redirect_url : false;
	}

	/**
	 * Whether a canonical redirect keeps the mapped address: the same path, ignoring percent-encoding and the
	 * final slash, on the same host or, moving to the home host, on its www/non-www variant.
	 *
	 * @param string $redirect_url  Redirect URL computed by WordPress.
	 * @param string $requested_url Requested URL.
	 * @return bool
	 */
	protected static function keeps_mapped_address( $redirect_url, $requested_url ) {
		$redirect  = wp_parse_url( $redirect_url );
		$requested = wp_parse_url( $requested_url );

		if ( ! is_array( $redirect ) || ! is_array( $requested ) ) {
			return false;
		}

		$redirect_host  = KKLPM_Domain_Router_Matcher::normalize_host( isset( $redirect['host'] ) ? $redirect['host'] : '' );
		$requested_host = KKLPM_Domain_Router_Matcher::normalize_host( isset( $requested['host'] ) ? $requested['host'] : '' );
		$redirect_path  = KKLPM_Domain_Router_Matcher::normalize_incoming_request_path( isset( $redirect['path'] ) ? $redirect['path'] : '' );
		$requested_path = KKLPM_Domain_Router_Matcher::normalize_incoming_request_path( isset( $requested['path'] ) ? $requested['path'] : '' );

		if ( '' === $redirect_host || $redirect_path !== $requested_path ) {
			return false;
		}

		if ( $redirect_host === $requested_host ) {
			return true;
		}

		$home_host = KKLPM_Domain_Router_Matcher::normalize_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		return $redirect_host === $home_host
			&& ( 'www.' . $redirect_host === $requested_host || 'www.' . $requested_host === $redirect_host );
	}

	/**
	 * Maps a request to a landing page before the main query runs.
	 *
	 * @param WP $wp Current WordPress request object.
	 * @return void
	 */
	public function handle_parse_request( $wp ) {
		if ( ! $wp instanceof WP || $this->should_bypass_request() ) {
			return;
		}

		$host    = $this->get_request_host();
		$path    = $this->get_request_path( $wp );
		$context = $this->resolve_target_page_context( $host, $path );

		if ( null === $context ) {
			return;
		}

		if ( ! KKLPM_Settings_Page::is_mapped_caching_allowed() ) {
			$this->mark_response_not_cacheable();
		}

		if ( false === $context ) {
			$this->apply_not_found( $wp );
			return;
		}

		$this->apply_page_request( $wp, $context['source_page_id'], $context['resolved_page_id'] );
	}

	/**
	 * Asks caching plugins, servers and CDNs not to store the response of a mapped address.
	 *
	 * Page caches store a copy per host and path, so a mapped address would keep showing an old
	 * version after the landing page or its mapping changes. All the signals are sent together,
	 * whatever caching plugin the site uses: the DONOTCACHEPAGE constant (WP Super Cache,
	 * W3 Total Cache, WP Rocket and most others), the no-cache headers of nocache_headers()
	 * (plugins such as WP Fastest Cache, servers and CDNs) and the LiteSpeed Cache action.
	 * The permalink of the landing page is not routed and stays cacheable.
	 *
	 * @return void
	 */
	protected function mark_response_not_cacheable() {
		$this->define_do_not_cache_page();
		add_filter( 'wp_headers', array( $this, 'filter_no_cache_headers' ) );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.
		do_action( 'litespeed_control_set_nocache', 'KK Landing Pages Manager: mapped address' );
	}

	/**
	 * Defines the DONOTCACHEPAGE constant read by page caching plugins.
	 *
	 * @return void
	 */
	protected function define_do_not_cache_page() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared constant read by page caching plugins.
			define( 'DONOTCACHEPAGE', true );
		}
	}

	/**
	 * Adds the WordPress no-cache headers to the response of a mapped address.
	 *
	 * Hooked on `wp_headers`, applied by WP::send_headers() after parse_request: the same headers
	 * nocache_headers() would send, without sending them before WordPress builds the response.
	 *
	 * @param array<string, string|false> $headers Headers WordPress is about to send.
	 * @return array<string, string|false>
	 */
	public function filter_no_cache_headers( $headers ) {
		return array_merge( (array) $headers, wp_get_nocache_headers() );
	}

	/**
	 * Resolve the landing page ID for the current host/path pair.
	 *
	 * Thin convenience wrapper around resolve_target_page_context() for
	 * callers that only need the final resolved page ID, not the source page
	 * a translated result was resolved from.
	 *
	 * Returns:
	 * - `null` when no mapping matches the request
	 * - `false` when a mapping matches but its target page is invalid
	 * - `int` when a valid target page exists
	 *
	 * @param string $host Request host.
	 * @param string $path Request path.
	 * @return int|false|null
	 */
	public function resolve_target_page_id( $host, $path ) {
		$context = $this->resolve_target_page_context( $host, $path );

		if ( ! is_array( $context ) ) {
			return $context;
		}

		return $context['resolved_page_id'];
	}

	/**
	 * Resolve the landing page context for the current host/path pair.
	 *
	 * Unlike resolve_target_page_id(), this also exposes the mapped source
	 * page ID alongside the final (possibly translated) resolved page ID, so
	 * callers that need to look up mappings — which are always keyed by the
	 * source page, never by a translated page — do not have to re-derive it.
	 *
	 * Returns:
	 * - `null` when no mapping matches the request
	 * - `false` when a mapping matches but its target page is invalid
	 * - `array{source_page_id: int, resolved_page_id: int}` when a valid target page exists
	 *
	 * @param string $host Request host.
	 * @param string $path Request path.
	 * @return array{source_page_id: int, resolved_page_id: int}|false|null
	 */
	protected function resolve_target_page_context( $host, $path ) {
		$normalized_path = KKLPM_Domain_Router_Matcher::normalize_request_path( $path );
		$match           = $this->find_matching_mapping( $host, $normalized_path );

		if ( null === $match ) {
			return null;
		}

		$page_id = isset( $match['page_id'] ) ? (int) $match['page_id'] : 0;

		if ( $this->is_colliding_subpath_mapping( $match, $normalized_path, $page_id ) ) {
			return null;
		}

		if ( ! $this->is_valid_routed_page( $page_id ) ) {
			return false;
		}

		$this->maybe_log_non_landing_mapping_warning( $match, $page_id, $host, $normalized_path );

		return array(
			'source_page_id'   => $page_id,
			'resolved_page_id' => $this->resolve_translated_page_id( $page_id, $match, $host, $normalized_path ),
		);
	}

	/**
	 * Logs a warning when a mapping targets a page without landing mode enabled.
	 *
	 * @param array  $matched_mapping Matched mapping row.
	 * @param int    $page_id         Matched page ID.
	 * @param string $host            Request host.
	 * @param string $normalized_path Normalized request path.
	 * @phpstan-param KKLPMMappingRow $matched_mapping
	 * @return void
	 */
	protected function maybe_log_non_landing_mapping_warning( array $matched_mapping, $page_id, $host, $normalized_path ) {
		if ( ! $this->should_log_non_landing_mapping_warning() || KKLPM_Landing_Page_Meta::is_enabled( $page_id ) ) {
			return;
		}

		$this->write_warning_log(
			sprintf(
				'KKLPM warning: matched mapping "%1$s:%2$s" to page %3$d, but landing page mode is disabled for that page. Request host="%4$s" path="%5$s".',
				isset( $matched_mapping['type'] ) ? (string) $matched_mapping['type'] : '',
				isset( $matched_mapping['value'] ) ? self::format_log_value( $matched_mapping['value'] ) : '',
				(int) $page_id,
				self::format_log_value( $host ),
				self::format_log_value( $normalized_path )
			)
		);
	}

	/**
	 * Whether non-landing mapping warnings should be written to the PHP log.
	 *
	 * @return bool
	 */
	protected function should_log_non_landing_mapping_warning() {
		if ( defined( 'KKLPM_RUNNING_TESTS' ) && KKLPM_RUNNING_TESTS ) {
			return false;
		}

		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Escapes control characters in a value written to a log message, so request data such as a decoded
	 * %0D%0A cannot start a new, forged log line. Visible characters are kept for diagnosis.
	 *
	 * @param mixed $value Value to include in the message.
	 * @return string
	 */
	protected static function format_log_value( $value ) {
		return addcslashes( is_scalar( $value ) ? (string) $value : '', "\0..\37\177" );
	}

	/**
	 * Writes a warning message to the PHP error log.
	 *
	 * @param string $message Warning message.
	 * @return void
	 */
	protected function write_warning_log( $message ) {
		error_log( (string) $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug warning for misconfigured mapped pages when WP_DEBUG is enabled.
	}

	/**
	 * Resolves the translated page ID for the current language, when available.
	 *
	 * Falls back to the source page ID when no multilingual plugin is active,
	 * or when the active adapter has no translation for the current language.
	 *
	 * @param int    $page_id         Source page ID matched by the router.
	 * @param array  $matched_mapping Matched mapping row.
	 * @param string $host            Request host.
	 * @param string $normalized_path Normalized request path.
	 * @phpstan-param KKLPMMappingRow $matched_mapping
	 * @return int
	 */
	protected function resolve_translated_page_id( $page_id, array $matched_mapping, $host, $normalized_path ) {
		$adapter = KKLPM_Language_Adapter_Resolver::get_active_adapter();
		$lang    = $this->get_language_override();

		if ( null === $lang ) {
			$lang = $adapter->get_current_language();
		}

		if ( null === $lang ) {
			return $page_id;
		}

		$translated_id = $adapter->get_translated_page_id( $page_id, $lang );

		if ( null === $translated_id || (int) $translated_id === (int) $page_id ) {
			return $page_id;
		}

		$translated_id = (int) $translated_id;

		if ( ! $this->is_valid_routed_page( $translated_id ) ) {
			$this->maybe_log_invalid_translated_page_warning( $matched_mapping, $page_id, $translated_id, $lang, $host, $normalized_path );

			return $page_id;
		}

		if ( ! KKLPM_Landing_Page_Meta::is_enabled( $translated_id ) ) {
			$this->maybe_log_non_landing_translation_warning( $matched_mapping, $page_id, $translated_id, $lang, $host, $normalized_path );

			return $page_id;
		}

		return $translated_id;
	}

	/**
	 * Whether a page ID can be served safely by the router.
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	protected function is_valid_routed_page( $page_id ) {
		$page = $page_id ? get_post( $page_id ) : null;

		return $page instanceof WP_Post && 'page' === $page->post_type && 'trash' !== $page->post_status;
	}

	/**
	 * Logs a warning when a translated page cannot be served safely.
	 *
	 * @param array  $matched_mapping Matched mapping row.
	 * @param int    $source_page_id  Source page ID.
	 * @param int    $translated_id   Translated page ID returned by the adapter.
	 * @param string $lang            Requested language code.
	 * @param string $host            Request host.
	 * @param string $normalized_path Normalized request path.
	 * @phpstan-param KKLPMMappingRow $matched_mapping
	 * @return void
	 */
	protected function maybe_log_invalid_translated_page_warning( array $matched_mapping, $source_page_id, $translated_id, $lang, $host, $normalized_path ) {
		if ( ! $this->should_log_non_landing_mapping_warning() ) {
			return;
		}

		$this->write_warning_log(
			sprintf(
				'KKLPM warning: translation fallback to source page %1$d because translated page %2$d for language "%3$s" is invalid for mapping "%4$s:%5$s". Request host="%6$s" path="%7$s".',
				(int) $source_page_id,
				(int) $translated_id,
				self::format_log_value( $lang ),
				isset( $matched_mapping['type'] ) ? (string) $matched_mapping['type'] : '',
				isset( $matched_mapping['value'] ) ? self::format_log_value( $matched_mapping['value'] ) : '',
				self::format_log_value( $host ),
				self::format_log_value( $normalized_path )
			)
		);
	}

	/**
	 * Logs a warning when a translated page exists but is not configured as a landing page.
	 *
	 * @param array  $matched_mapping Matched mapping row.
	 * @param int    $source_page_id  Source page ID.
	 * @param int    $translated_id   Translated page ID returned by the adapter.
	 * @param string $lang            Requested language code.
	 * @param string $host            Request host.
	 * @param string $normalized_path Normalized request path.
	 * @phpstan-param KKLPMMappingRow $matched_mapping
	 * @return void
	 */
	protected function maybe_log_non_landing_translation_warning( array $matched_mapping, $source_page_id, $translated_id, $lang, $host, $normalized_path ) {
		if ( ! $this->should_log_non_landing_mapping_warning() ) {
			return;
		}

		$this->write_warning_log(
			sprintf(
				'KKLPM warning: translation fallback to source page %1$d because translated page %2$d for language "%3$s" is not enabled as a landing page for mapping "%4$s:%5$s". Request host="%6$s" path="%7$s".',
				(int) $source_page_id,
				(int) $translated_id,
				self::format_log_value( $lang ),
				isset( $matched_mapping['type'] ) ? (string) $matched_mapping['type'] : '',
				isset( $matched_mapping['value'] ) ? self::format_log_value( $matched_mapping['value'] ) : '',
				self::format_log_value( $host ),
				self::format_log_value( $normalized_path )
			)
		);
	}

	/**
	 * Reads an explicit visitor-requested language override, when present.
	 *
	 * Lets a visitor pick a specific language for a mapped request (e.g. via a
	 * manually authored switcher link or a direct link) instead of relying on
	 * the active adapter's own current-language detection.
	 *
	 * @return string|null
	 */
	protected function get_language_override() {
		if ( empty( $_GET['kklpm_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only language selector, not a state-changing action.
			return null;
		}

		$override = sanitize_text_field( wp_unslash( $_GET['kklpm_lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only language selector, not a state-changing action.

		return '' !== $override ? $override : null;
	}

	/**
	 * Apply a resolved page request to the main `WP` object.
	 *
	 * @param WP  $wp               Current WordPress request object.
	 * @param int $source_page_id   Mapped source page ID (owner of the mapping table row).
	 * @param int $resolved_page_id Final page ID to actually render (source or its translation).
	 * @return void
	 */
	public function apply_page_request( $wp, $source_page_id, $resolved_page_id ) {
		// The resolved page was validated before (is_valid_routed_page()): get_page_uri() is false only for a missing post.
		$page_path         = get_page_uri( $resolved_page_id );
		$page_path         = false === $page_path ? '' : $page_path;
		$wp->query_vars    = array(
			'page_id'                        => $resolved_page_id,
			'pagename'                       => $page_path,
			'post_type'                      => 'page',
			self::SOURCE_PAGE_ID_QUERY_VAR   => (int) $source_page_id,
			self::RESOLVED_PAGE_ID_QUERY_VAR => (int) $resolved_page_id,
		);
		$wp->query_string  = 'page_id=' . $resolved_page_id;
		$wp->request       = $page_path;
		$wp->matched_rule  = self::MATCHED_RULE;
		$wp->matched_query = 'page_id=' . $resolved_page_id;
		$wp->did_permalink = true;
	}

	/**
	 * Mark the request as not found when a mapping exists but is unusable.
	 *
	 * @param WP $wp Current WordPress request object.
	 * @return void
	 */
	public function apply_not_found( $wp ) {
		$wp->query_vars    = array(
			'error' => '404',
		);
		$wp->query_string  = 'error=404';
		$wp->matched_rule  = self::MATCHED_RULE;
		$wp->matched_query = 'error=404';
	}

	/**
	 * Overrides WordPress core's canonical URL for the current routed request.
	 *
	 * Hooked on `get_canonical_url`, WP core's own canonical extension point
	 * (applied by `wp_get_canonical_url()`, consumed by `rel_canonical()` on
	 * `wp_head`). Integrating here — instead of printing a second tag
	 * directly on `wp_head` — guarantees exactly one canonical tag whenever
	 * `wp_head()` runs, letting WP core (or any theme/plugin that also
	 * respects this filter) do the actual printing.
	 *
	 * @param string       $canonical_url Canonical URL WordPress core computed.
	 * @param WP_Post|null $post          Post the canonical URL is computed for.
	 * @return string
	 */
	public function filter_canonical_url( $canonical_url, $post = null ) {
		return self::apply_canonical_policy( $canonical_url, $post );
	}

	/**
	 * Applies the plugin canonical policy to a canonical URL computed by WordPress.
	 *
	 * Policy (decided 2026-12-05), identical in every rendering mode:
	 * - routed request: the mapped source page's canonical, only for the page being served;
	 * - otherwise, a page with an active canonical mapping declares that mapping's URL;
	 * - otherwise WordPress' own URL is kept, so a translation visited directly keeps its permalink.
	 *
	 * @param string       $canonical_url Canonical URL computed by WordPress.
	 * @param WP_Post|null $post          Post the canonical URL is computed for.
	 * @return string
	 */
	public static function apply_canonical_policy( $canonical_url, $post = null ) {
		$post_id          = $post instanceof WP_Post ? (int) $post->ID : 0;
		$resolved_page_id = (int) get_query_var( self::RESOLVED_PAGE_ID_QUERY_VAR, 0 );

		if ( $post_id <= 0 || $resolved_page_id <= 0 || $post_id === $resolved_page_id ) {
			$routed_canonical = self::get_canonical_url_for_request();

			if ( '' !== $routed_canonical ) {
				return $routed_canonical;
			}
		}

		if ( $post_id > 0 ) {
			$canonical_mapping = self::get_reachable_canonical_mapping( $post_id );

			if ( is_array( $canonical_mapping ) ) {
				return self::build_mapping_url( $canonical_mapping );
			}
		}

		return $canonical_url;
	}

	/**
	 * Resolves the canonical URL for the current routed request.
	 *
	 * Single source of truth for "which page ID do I resolve the canonical
	 * from" for the current request, so no call site has to guess or
	 * re-derive it independently. Mappings — and therefore canonical
	 * ownership — always belong to the source page a request was routed
	 * from (see SOURCE_PAGE_ID_QUERY_VAR), never to a translated page
	 * resolved at runtime, even when the translation is what actually
	 * renders.
	 *
	 * @return string Empty string when the current request is not KKLPM-routed
	 *                or has no resolvable canonical.
	 */
	public static function get_canonical_url_for_request() {
		$source_page_id = (int) get_query_var( self::SOURCE_PAGE_ID_QUERY_VAR, 0 );

		if ( $source_page_id <= 0 ) {
			return '';
		}

		return self::get_canonical_url_for_page( $source_page_id );
	}

	/**
	 * Resolves the canonical URL for a page with active router mappings.
	 *
	 * @param int $page_id Page ID.
	 * @return string
	 */
	public static function get_canonical_url_for_page( $page_id ) {
		$page_id = (int) $page_id;

		if ( $page_id <= 0 ) {
			return '';
		}

		$canonical_mapping = self::get_reachable_canonical_mapping( $page_id );

		if ( is_array( $canonical_mapping ) ) {
			return self::build_mapping_url( $canonical_mapping );
		}

		$active_mappings = KKLPM_Domain_Map_Repository::get_active_mappings_for_page( $page_id );

		if ( empty( $active_mappings ) ) {
			return '';
		}

		$permalink = get_permalink( $page_id );

		return is_string( $permalink ) ? $permalink : '';
	}

	/**
	 * Returns the page's active canonical mapping, unless native content overrides its address.
	 *
	 * A subpath that collides with native content serves that content, not the page (see
	 * is_colliding_subpath_mapping()), so it must not be declared as the page's canonical URL.
	 * The collision is checked at render time, so content created after the mapping is covered too.
	 *
	 * @param int $page_id Page ID.
	 * @return array<string, mixed>|null
	 */
	protected static function get_reachable_canonical_mapping( $page_id ) {
		$canonical_mapping = KKLPM_Domain_Map_Repository::get_canonical_mapping_for_page( $page_id );

		if ( ! is_array( $canonical_mapping ) ) {
			return null;
		}

		$normalized_path = KKLPM_Domain_Router_Matcher::normalize_request_path( (string) $canonical_mapping['value'] );

		if ( self::is_colliding_subpath_mapping( $canonical_mapping, $normalized_path, (int) $page_id ) ) {
			return null;
		}

		return $canonical_mapping;
	}

	/**
	 * Renders a canonical link tag for a page when a canonical URL exists.
	 *
	 * @param int $page_id Page ID.
	 * @return void
	 */
	public static function render_canonical_tag_for_page( $page_id ) {
		$canonical_url = self::get_canonical_url_for_page( $page_id );

		if ( '' === $canonical_url ) {
			return;
		}

		printf(
			'<link rel="canonical" href="%s" />' . "\n",
			esc_url( $canonical_url )
		);
	}

	/**
	 * Resolves the canonical URL for the isolated template branch, which
	 * skips `wp_head()` and must print its own tag directly.
	 *
	 * Starts from wp_get_canonical_url() — the same value rel_canonical()
	 * prints when wp_head() runs — and applies apply_canonical_policy(), so
	 * every rendering mode declares the same canonical. Returns an empty
	 * string when WordPress declares none (e.g. unpublished pages).
	 *
	 * @param int $fallback_page_id Page being rendered.
	 * @return string
	 */
	public static function get_canonical_url_for_current_page( $fallback_page_id ) {
		$canonical_url = wp_get_canonical_url( $fallback_page_id );

		if ( ! is_string( $canonical_url ) || '' === $canonical_url ) {
			return '';
		}

		// The get_canonical_url filter usually applied the policy already; it is idempotent.
		return self::apply_canonical_policy( $canonical_url, get_post( $fallback_page_id ) );
	}

	/**
	 * Renders a canonical link tag for the current page request, preferring
	 * the routed request's mapped source page over the given fallback ID.
	 *
	 * Intended for the isolated landing page template branch — see
	 * get_canonical_url_for_current_page() for the resolution order.
	 *
	 * @param int $fallback_page_id Page ID to use when the request isn't routed.
	 * @return void
	 */
	public static function render_canonical_tag_for_current_page( $fallback_page_id ) {
		$canonical_url = self::get_canonical_url_for_current_page( $fallback_page_id );

		if ( '' === $canonical_url ) {
			return;
		}

		printf(
			'<link rel="canonical" href="%s" />' . "\n",
			esc_url( $canonical_url )
		);
	}

	/**
	 * Whether the current request should bypass custom routing.
	 *
	 * @return bool
	 */
	protected function should_bypass_request() {
		if ( is_admin() || wp_doing_ajax() ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		return false;
	}

	/**
	 * Get the current request host from server state.
	 *
	 * @return string
	 */
	protected function get_request_host() {
		if ( empty( $_SERVER['HTTP_HOST'] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );
	}

	/**
	 * Get the current request path from the `WP` request object.
	 *
	 * @param WP $wp Current WordPress request object.
	 * @return string
	 */
	protected function get_request_path( $wp ) {
		$request = (string) $wp->request;

		return KKLPM_Domain_Router_Matcher::normalize_incoming_request_path( $request );
	}

	/**
	 * Find the first mapping matching the current request.
	 *
	 * @param string $host Request host.
	 * @param string $path Request path.
	 * @return KKLPMMappingRow|null
	 */
	protected function find_matching_mapping( $host, $path ) {
		$normalized_host = KKLPM_Domain_Router_Matcher::normalize_host( $host );
		$normalized_path = KKLPM_Domain_Router_Matcher::normalize_request_path( $path );
		$candidates      = KKLPM_Domain_Map_Repository::find_request_candidates( $normalized_host, $normalized_path );

		return KKLPM_Domain_Router_Matcher::match_request(
			$normalized_host,
			$normalized_path,
			$candidates
		);
	}

	/**
	 * Whether a matched subpath mapping collides with existing WordPress content.
	 *
	 * Checks both a direct page-path lookup (works regardless of permalink
	 * structure) and `url_to_postid()` (also covers other public post types and
	 * archives, but only resolves when the site uses pretty permalinks).
	 * Both lookups also return drafts and private posts, which visitors cannot
	 * see there, so only publicly viewable content takes the path.
	 *
	 * @param array  $matched_mapping Matched mapping row.
	 * @param string $normalized_path Normalized request path.
	 * @param int    $target_page_id  Target mapped page ID.
	 * @phpstan-param KKLPMMappingRow $matched_mapping
	 * @return bool
	 */
	protected static function is_colliding_subpath_mapping( array $matched_mapping, $normalized_path, $target_page_id ) {
		if ( 'subpath' !== (string) $matched_mapping['type'] ) {
			return false;
		}

		$requested_path = trim( $normalized_path, '/' );

		if ( '' === $requested_path ) {
			return false;
		}

		$existing_page    = get_page_by_path( $requested_path );
		$existing_post_id = $existing_page instanceof WP_Post && is_post_publicly_viewable( $existing_page ) ? (int) $existing_page->ID : 0;

		if ( ! $existing_post_id ) {
			$url_post_id      = url_to_postid( home_url( $normalized_path ) );
			$existing_post_id = $url_post_id && is_post_publicly_viewable( $url_post_id ) ? $url_post_id : 0;
		}

		return 0 !== $existing_post_id && $existing_post_id !== $target_page_id;
	}

	/**
	 * Builds the absolute front-end URL represented by a mapping.
	 *
	 * Single shared source of truth for mapping-to-URL construction, used by
	 * both the runtime canonical resolver and the admin "Copy link" action, so
	 * the two never diverge on scheme-fallback behavior again.
	 *
	 * @param array<string, mixed> $mapping Mapping data.
	 * @return string
	 */
	public static function build_mapping_url( array $mapping ) {
		$type  = isset( $mapping['type'] ) ? (string) $mapping['type'] : '';
		$value = isset( $mapping['value'] ) ? (string) $mapping['value'] : '';

		if ( '' === $value ) {
			return '';
		}

		if ( 'subpath' === $type ) {
			// Values are stored decoded (e.g. /città): encode each segment so the URL is valid as canonical and link.
			$encoded_path = implode( '/', array_map( 'rawurlencode', explode( '/', $value ) ) );

			// Same final-slash rule as WordPress (redirect_canonical() uses it too), so the URL is the one
			// that answers 200 and not one that WordPress redirects.
			return home_url( user_trailingslashit( $encoded_path ) );
		}

		$scheme = is_ssl() ? 'https' : wp_parse_url( home_url(), PHP_URL_SCHEME );

		if ( ! is_string( $scheme ) || '' === $scheme ) {
			$scheme = 'http';
		}

		return $scheme . '://' . $value . '/';
	}
}
