<?php
/**
 * PHPStan stubs of the multilingual plugin functions the language adapters call (read by `scanFiles`, never executed).
 *
 * Add here only functions the code calls, always behind a `function_exists()` check in the adapters. WPML (filters)
 * and TranslatePress (global and option) need no stub.
 *
 * @package LandingPageManager
 */

/*
 * Polylang: copied from the signatures and documentation of Polylang 3.9.2 (`src/api.php`). The `PLL_Language`
 * object return is left out: the adapters always ask for the default `'slug'` field.
 */

/**
 * Returns the current language.
 *
 * @param string $field Optional, the language field to return, defaults to `'slug'`.
 * @return string|int|bool|string[] The requested field for the current language, `false` if the field isn't set or
 *                                  if the current language doesn't exist yet.
 */
function pll_current_language( $field = 'slug' ) {}

/**
 * Returns the default language.
 *
 * @param string $field Optional, the language field to return, defaults to `'slug'`.
 * @return string|int|bool|string[] The requested field for the default language, `false` if the field isn't set or
 *                                  if the default language doesn't exist yet.
 */
function pll_default_language( $field = 'slug' ) {}

/**
 * Among the post and its translations, returns the ID of the post in the given language.
 *
 * @param int    $post_id Post ID.
 * @param string $lang    Optional language slug, defaults to the current language.
 * @return int The translation post ID if it exists; 0 if not translated, if the post has no language or if the
 *             language doesn't exist.
 *
 * @phpstan-return int<0, max>
 */
function pll_get_post( $post_id, $lang = '' ) {}

/**
 * Returns the list of available languages.
 *
 * @param array{hide_empty?: bool, hide_default?: bool, fields?: string} $args Optional arguments.
 * @return string[]
 */
function pll_languages_list( $args = array() ) {}

/*
 * Weglot and MultilingualPress: their sources were not available to verify the contracts, so the return types are
 * left `mixed` on purpose. The adapters validate every value they read.
 */

/**
 * Returns the current Weglot language code.
 *
 * @return mixed
 */
function weglot_get_current_language() {}

/**
 * Returns the elements linked to an element across the MultilingualPress network.
 *
 * @param int $element_id Element ID.
 * @return mixed
 */
function mlp_get_linked_elements( $element_id = 0 ) {}
