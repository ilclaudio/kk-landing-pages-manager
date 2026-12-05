/**
 * Runs the integration suite in the wp-env test environment (`.wp-env.inttest.json`, port 8893).
 *
 * Steps:
 * 1. check where it runs and that the Docker engine answers (tests/bin/tools.mjs);
 * 2. `wp-env start`: creates the containers and installs WordPress when they do not exist, reuses them otherwise;
 * 3. create the dedicated database `kklpm_wordpress_test` in the MySQL server of the environment;
 * 4. run PHPUnit inside the CLI container with tests/integration/wp-tests-config.php, on a single site, and
 *    exit with its code.
 *
 * Started by `composer test:integration` (or `npm run test:integration`). Extra arguments go to PHPUnit,
 * for example `composer test:integration -- --filter Canonical`.
 * The guard of tests/bootstrap-integration.php refuses any database other than `kklpm_wordpress_test`.
 *
 * @package LandingPageManager
 */

import { bin, fail, node, pluginDir, preflight } from './tools.mjs';

const config = '--config=.wp-env.inttest.json';

preflight();

const wpEnv = bin( '@wordpress/env', 'wp-env' );

if ( 0 !== node( wpEnv, [ 'start', config ] ) ) {
	fail( 'The wp-env test environment could not start. See tests/integration/README.md.' );
}

if ( 0 !== node( wpEnv, [ 'run', config, 'cli', 'wp', 'db', 'query', 'CREATE DATABASE IF NOT EXISTS kklpm_wordpress_test' ] ) ) {
	fail( 'The database kklpm_wordpress_test could not be created in the wp-env test environment.' );
}

const status = node( wpEnv, [
	'run',
	config,
	'cli',
	'--env-cwd=' + pluginDir,
	'--',
	'env',
	// wp-env ships its own test configuration: the plugin's one (dedicated database) is used instead.
	'WP_TESTS_CONFIG_FILE_PATH=/var/www/html/' + pluginDir + '/tests/integration/wp-tests-config.php',
	'vendor/bin/phpunit',
	'-c',
	'phpunit-integration.xml',
	...process.argv.slice( 2 ),
] );

if ( 0 !== status ) {
	fail( 'The integration suite failed.', status );
}

console.log( '\nIntegration suite passed.' );
