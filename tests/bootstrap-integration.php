<?php
/**
 * Integration tests bootstrap.
 *
 * @package LandingPageManager
 */

if ( ! defined( 'KKLPM_RUNNING_TESTS' ) ) {
	define( 'KKLPM_RUNNING_TESTS', true );
}

// Get the WordPress tests framework directory (set by wp-env inside its containers).
$kklpm_tests_dir = rtrim( str_replace( '\\', '/', (string) getenv( 'WP_TESTS_DIR' ) ), '/' );

if ( '' === $kklpm_tests_dir ) {
	// Legacy local path, kept until the Docker suite replaces it.
	$kklpm_tests_dir = 'C:/WordpressDEV/wordpress-develop/tests/phpunit';
}

// Verify the path exists. Exit with an error code: a missing library must never look like a passing run.
if ( ! file_exists( $kklpm_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test library not found at: {$kklpm_tests_dir}\nRun the suite in Docker with `npm run test:integration` (see tests/integration/README.md).\n" );
	exit( 1 );
}

// Resolve the framework configuration the same way the framework does, unless one is given.
$kklpm_tests_config = (string) getenv( 'WP_TESTS_CONFIG_FILE_PATH' );

if ( '' === $kklpm_tests_config ) {
	$kklpm_tests_config = dirname( $kklpm_tests_dir ) . '/wp-tests-config.php';

	if ( ! file_exists( $kklpm_tests_config ) && 'phpunit' === basename( $kklpm_tests_dir ) && 'tests' === basename( dirname( $kklpm_tests_dir ) ) ) {
		$kklpm_tests_config = dirname( $kklpm_tests_dir, 2 ) . '/wp-tests-config.php';
	}
}

define( 'WP_TESTS_CONFIG_FILE_PATH', $kklpm_tests_config );

// Safety net: the framework drops every table of the configured database. Load the configuration
// first (the framework then skips it, it uses require_once) and refuse any database but the dedicated one.
if ( ! is_readable( WP_TESTS_CONFIG_FILE_PATH ) ) {
	fwrite( STDERR, 'WordPress test configuration not found: ' . WP_TESTS_CONFIG_FILE_PATH . "\n" );
	exit( 1 );
}

require_once WP_TESTS_CONFIG_FILE_PATH;

if ( ! defined( 'DB_NAME' ) || 'kklpm_wordpress_test' !== DB_NAME ) {
	fwrite( STDERR, "Refusing to run: DB_NAME must be 'kklpm_wordpress_test' (the test framework empties the database).\n" );
	exit( 1 );
}

// The framework requires the PHPUnit Polyfills; the copy shipped by wp-env has none, use the plugin's.
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) && is_dir( dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );
}

// Give access to tests_add_filter() function.
require_once $kklpm_tests_dir . '/includes/functions.php';

if ( ! class_exists( 'ACF' ) ) {
	/**
	 * Minimal ACF marker class for integration tests.
	 */
	class ACF {}
}

if ( ! function_exists( 'get_field' ) ) {
	/**
	 * Minimal get_field() shim for integration tests.
	 *
	 * @param string $field_name Field name.
	 * @param int    $post_id    Post ID.
	 * @return mixed
	 */
	function get_field( $field_name, $post_id ) {
		return get_post_meta( $post_id, $field_name, true );
	}
}

if ( ! function_exists( 'update_field' ) ) {
	/**
	 * Minimal update_field() shim for integration tests.
	 *
	 * Mimics ACF's no-op false return when the stored value is unchanged.
	 *
	 * @param string $field_name Field name.
	 * @param mixed  $value      Value to store.
	 * @param int    $post_id    Post ID.
	 * @return bool
	 */
	function update_field( $field_name, $value, $post_id ) {
		$current = get_post_meta( $post_id, $field_name, true );
		if ( $current === $value ) {
			return false;
		}

		return false !== update_post_meta( $post_id, $field_name, $value );
	}
}

if ( ! function_exists( 'get_field_objects' ) ) {
	/**
	 * Minimal get_field_objects() shim for integration tests.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	function get_field_objects( $post_id ) {
		unset( $post_id );
		return array();
	}
}

if ( ! function_exists( 'acf_add_local_field_group' ) ) {
	/**
	 * Minimal acf_add_local_field_group() shim for integration tests.
	 *
	 * @param array $field_group Field group definition.
	 * @return void
	 */
	function acf_add_local_field_group( $field_group ) {
		unset( $field_group );
	}
}

if ( ! function_exists( 'pll_current_language' ) ) {
	/**
	 * Minimal pll_current_language() shim for integration tests.
	 *
	 * Test classes control the return value via $GLOBALS['kklpm_test_pll_current_language'].
	 *
	 * @return string
	 */
	function pll_current_language() {
		return isset( $GLOBALS['kklpm_test_pll_current_language'] ) ? $GLOBALS['kklpm_test_pll_current_language'] : '';
	}
}

if ( ! function_exists( 'pll_languages_list' ) ) {
	/**
	 * Minimal pll_languages_list() shim for integration tests.
	 *
	 * Test classes control the return value via $GLOBALS['kklpm_test_pll_languages_list'].
	 *
	 * @return array
	 */
	function pll_languages_list() {
		return isset( $GLOBALS['kklpm_test_pll_languages_list'] ) ? $GLOBALS['kklpm_test_pll_languages_list'] : array();
	}
}

if ( ! function_exists( 'pll_default_language' ) ) {
	/**
	 * Minimal pll_default_language() shim for integration tests.
	 *
	 * Test classes control the return value via $GLOBALS['kklpm_test_pll_default_language'].
	 *
	 * @return string
	 */
	function pll_default_language() {
		return isset( $GLOBALS['kklpm_test_pll_default_language'] ) ? $GLOBALS['kklpm_test_pll_default_language'] : '';
	}
}

if ( ! function_exists( 'pll_get_post' ) ) {
	/**
	 * Minimal pll_get_post() shim for integration tests.
	 *
	 * Test classes control the translation map via $GLOBALS['kklpm_test_pll_translations'],
	 * keyed by source post ID, each value a `[ lang => translated_post_id ]` map.
	 *
	 * @param int    $post_id Source post ID.
	 * @param string $lang    Target language code.
	 * @return int
	 */
	function pll_get_post( $post_id, $lang ) {
		$translations = isset( $GLOBALS['kklpm_test_pll_translations'] ) ? $GLOBALS['kklpm_test_pll_translations'] : array();
		$map          = isset( $translations[ $post_id ] ) ? $translations[ $post_id ] : array();

		return isset( $map[ $lang ] ) ? (int) $map[ $lang ] : 0;
	}
}

/**
 * Manually load the plugin being tested.
 *
 * @return void
 */
function kklpm_manually_load_plugin() {
	$plugin_main_file = dirname( __DIR__ ) . '/landing-pages-manager.php';

	if ( ! file_exists( $plugin_main_file ) ) {
		die( "Plugin bootstrap not found at: {$plugin_main_file}\n" );
	}

	require $plugin_main_file;

	// Mirror activation: the Domain Router table must exist for every test,
	// not only for test classes that create it explicitly, since
	// KKLPM_Domain_Router_Module queries it on every parse_request.
	KKLPM_Domain_Map_Repository::create_table();

	// Mirror activation: default capabilities must be granted for every test,
	// since register_activation_hook never fires in this bootstrap.
	( new KKLPM_Plugin() )->grant_default_capabilities();
}

// Load the plugin before WordPress boots fully.
tests_add_filter( 'muplugins_loaded', 'kklpm_manually_load_plugin' );

// Start up the WP testing environment.
require $kklpm_tests_dir . '/includes/bootstrap.php';
