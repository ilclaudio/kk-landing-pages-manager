<?php
/**
 * Landing page meta keys and helpers.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Provides a single source of truth for landing page meta keys.
 *
 * @phpstan-type KKLPMTranslationGap array{lang: string, page_id: int, reason: 'invalid'|'not_enabled', title: string}
 */
class KKLPM_Landing_Page_Meta {

	/**
	 * Toggle meta key.
	 *
	 * @var string
	 */
	const ENABLED = '_kklpm_landing_enabled';

	/**
	 * HTML content meta key.
	 *
	 * @var string
	 */
	const HTML = '_kklpm_landing_html';

	/**
	 * CSS content meta key.
	 *
	 * @var string
	 */
	const CSS = '_kklpm_landing_css';

	/**
	 * JavaScript content meta key.
	 *
	 * @var string
	 */
	const JS = '_kklpm_landing_js';

	/**
	 * Theme header/footer toggle meta key.
	 *
	 * @var string
	 */
	const THEME_HEADER_FOOTER = '_kklpm_landing_theme_header_footer';

	/**
	 * WordPress head/footer assets toggle meta key.
	 *
	 * @var string
	 */
	const WP_ASSETS = '_kklpm_landing_wp_assets';

	/**
	 * Whether the landing page is enabled for a post.
	 *
	 * When this page has never had the flag saved explicitly (e.g. a
	 * translation just created by a multilingual plugin, never opened in
	 * the Landing Page meta box), it inherits the value from the
	 * default-language source page instead of defaulting to disabled — a
	 * translation of an enabled landing page is a landing page too until an
	 * editor explicitly says otherwise. Any explicit save (even leaving the
	 * checkbox unchecked) writes a real value and stops the inheritance.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_enabled( $post_id ) {
		if ( metadata_exists( 'post', $post_id, self::ENABLED ) ) {
			return '1' === get_post_meta( $post_id, self::ENABLED, true );
		}

		$source_page_id = KKLPM_Language_Adapter_Resolver::get_active_adapter()->get_source_page_id( (int) $post_id );

		return null !== $source_page_id && '1' === get_post_meta( $source_page_id, self::ENABLED, true );
	}

	/**
	 * IDs of the pages that are landing pages, with the same rule as is_enabled().
	 *
	 * Pages with the flag saved as enabled, plus their translations that inherit it (never saved explicitly). Trashed
	 * pages and auto-drafts are left out, as in the "All" view of the Pages list.
	 *
	 * get_posts() already suppresses the query filters by default, so translation plugins that filter queries by
	 * the current language do not narrow the list; Polylang works through pre_get_posts and needs 'lang' => ''.
	 *
	 * @return int[] Page IDs, ascending.
	 */
	public static function get_enabled_page_ids() {
		$explicit = get_posts(
			array(
				'post_type'     => 'page',
				'post_status'   => 'any',
				'fields'        => 'ids',
				'nopaging'      => true,
				'no_found_rows' => true,
				'lang'          => '', // Polylang: every language.
				'meta_key'      => self::ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin list only.
				'meta_value'    => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin list only.
			)
		);
		$ids      = array_map( 'intval', $explicit );
		$adapter  = KKLPM_Language_Adapter_Resolver::get_active_adapter();
		$langs    = array_filter( (array) $adapter->get_available_languages(), 'is_string' );

		foreach ( $ids as $page_id ) {
			foreach ( $langs as $lang ) {
				$translated_id = $adapter->get_translated_page_id( $page_id, $lang );

				if ( ! is_numeric( $translated_id ) || (int) $translated_id <= 0 || in_array( (int) $translated_id, $ids, true ) ) {
					continue;
				}

				$translated_id = (int) $translated_id;
				$status        = get_post_status( $translated_id );

				if ( 'page' === get_post_type( $translated_id ) && ! in_array( $status, array( false, 'trash', 'auto-draft' ), true ) && self::is_enabled( $translated_id ) ) {
					$ids[] = $translated_id;
				}
			}
		}

		$ids = array_values( array_unique( $ids ) );
		sort( $ids );

		return $ids;
	}

	/**
	 * Whether the theme header/footer should wrap the landing page.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_theme_header_footer_enabled( $post_id ) {
		return '1' === get_post_meta( $post_id, self::THEME_HEADER_FOOTER, true );
	}

	/**
	 * Whether WordPress head/footer assets should load on the landing page.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_wp_assets_enabled( $post_id ) {
		return '1' === get_post_meta( $post_id, self::WP_ASSETS, true );
	}

	/**
	 * Returns a landing page content value.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $meta_key  Meta key to fetch.
	 * @return string
	 */
	public static function get_content( $post_id, $meta_key ) {
		$content = get_post_meta( $post_id, $meta_key, true );

		return is_string( $content ) ? $content : '';
	}

	/**
	 * Returns translation targets that are not ready to serve as landing pages.
	 *
	 * Since is_enabled() now inherits from the default-language source page
	 * for translations that have never been saved explicitly, this only
	 * flags translations that are genuinely not usable: missing/invalid
	 * pages, or ones an editor explicitly disabled despite an enabled source.
	 *
	 * @param int $page_id Source page ID.
	 * @return list<KKLPMTranslationGap>
	 */
	public static function get_translation_landing_gaps( $page_id ) {
		$page_id = (int) $page_id;

		if ( $page_id <= 0 || ! class_exists( 'KKLPM_Language_Adapter_Resolver' ) ) {
			return array();
		}

		$adapter   = KKLPM_Language_Adapter_Resolver::get_active_adapter();
		$languages = $adapter instanceof KKLPM_Language_Adapter_Interface ? $adapter->get_available_languages() : array();
		$gaps      = array();

		if ( empty( $languages ) || ! is_array( $languages ) ) {
			return array();
		}

		foreach ( $languages as $lang ) {
			$lang = is_string( $lang ) ? trim( $lang ) : '';

			if ( '' === $lang ) {
				continue;
			}

			$translated_id = $adapter->get_translated_page_id( $page_id, $lang );

			if ( ! is_numeric( $translated_id ) ) {
				continue;
			}

			$translated_id = (int) $translated_id;

			if ( $translated_id <= 0 || $translated_id === $page_id ) {
				continue;
			}

			$translated_page = get_post( $translated_id );

			if ( ! $translated_page instanceof WP_Post || 'page' !== $translated_page->post_type || 'trash' === $translated_page->post_status ) {
				$gaps[] = array(
					'lang'    => $lang,
					'page_id' => $translated_id,
					'reason'  => 'invalid',
					'title'   => '',
				);
				continue;
			}

			if ( self::is_enabled( $translated_id ) ) {
				continue;
			}

			$gaps[] = array(
				'lang'    => $lang,
				'page_id' => $translated_id,
				'reason'  => 'not_enabled',
				'title'   => get_the_title( $translated_id ),
			);
		}

		return $gaps;
	}
}
