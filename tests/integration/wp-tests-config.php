<?php
/**
 * WordPress test framework configuration for the Docker (wp-env) integration environment.
 *
 * Used by tests/bin/integration.mjs through WP_TESTS_CONFIG_FILE_PATH. The values are the public
 * defaults of wp-env: the environment is disposable and holds no real data. The bootstrap refuses
 * any database other than `kklpm_wordpress_test`, because the framework empties it.
 *
 * Environment variables override the defaults: KKLPM_TEST_DB_HOST, KKLPM_TEST_DB_USER,
 * KKLPM_TEST_DB_PASSWORD, KKLPM_TEST_ABSPATH.
 *
 * @package LandingPageManager
 */

/**
 * Reads an environment variable with a default.
 *
 * @param string $name    Variable name.
 * @param string $default Default value.
 * @return string
 */
function kklpm_test_config_env( $name, $default ) {
	$value = getenv( $name );

	return ( false === $value || '' === $value ) ? $default : $value;
}

define( 'ABSPATH', rtrim( kklpm_test_config_env( 'KKLPM_TEST_ABSPATH', '/var/www/html' ), '/' ) . '/' );

define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', 'kklpm_wordpress_test' );
define( 'DB_USER', kklpm_test_config_env( 'KKLPM_TEST_DB_USER', 'root' ) );
define( 'DB_PASSWORD', kklpm_test_config_env( 'KKLPM_TEST_DB_PASSWORD', 'password' ) );
define( 'DB_HOST', kklpm_test_config_env( 'KKLPM_TEST_DB_HOST', 'mysql' ) );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Required by the WordPress test framework.

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );

define( 'WP_PHP_BINARY', 'php' );

define( 'WPLANG', '' );
