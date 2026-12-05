/**
 * Runs the integration suite in the wp-env test environment (`.wp-env.inttest.json`, port 8893).
 *
 * Steps:
 * 1. check that the Docker engine answers;
 * 2. `wp-env start`: creates the containers and installs WordPress when they do not exist, reuses them otherwise;
 * 3. create the dedicated database `kklpm_wordpress_test` in the MySQL server of the environment;
 * 4. run PHPUnit inside the CLI container with tests/integration/wp-tests-config.php, twice: single site, then
 *    multisite (`WP_MULTISITE=1`). Both always run; the script fails when either fails.
 *
 * Extra arguments go to PHPUnit in both runs, for example `npm run test:integration -- --filter Canonical`.
 * The guard of tests/bootstrap-integration.php refuses any database other than `kklpm_wordpress_test`.
 *
 * Commands get their arguments as arrays and never run through a shell.
 *
 * @package LandingPageManager
 */

import { spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..', '..' );
const wpEnvBin = path.join( root, 'node_modules', '@wordpress', 'env', 'bin', 'wp-env' );
const config = '--config=.wp-env.inttest.json';
const pluginDir = 'wp-content/plugins/' + path.basename( root );
const extraArgs = process.argv.slice( 2 );

/**
 * Runs a command with inherited output and returns its exit code.
 *
 * @param {string}   command Executable.
 * @param {string[]} args    Arguments.
 * @param {Object}   options spawnSync options.
 * @return {number} Exit code (1 when the command could not start).
 */
function exec( command, args, options = {} ) {
	const result = spawnSync( command, args, { cwd: root, stdio: 'inherit', shell: false, ...options } );

	if ( result.error ) {
		console.error( result.error.message );
		return 1;
	}

	return null === result.status ? 1 : result.status;
}

/**
 * Runs a wp-env command.
 *
 * @param {string[]} args wp-env arguments.
 * @return {number} Exit code.
 */
function wpEnv( args ) {
	return exec( process.execPath, [ wpEnvBin, ...args ] );
}

/**
 * Stops the script with a message.
 *
 * @param {string} message Error message.
 */
function fail( message ) {
	console.error( '\n' + message );
	process.exit( 1 );
}

// wp-env names the environment after the path of the plugin. A checkout on a Windows drive has two paths,
// C:\... from Windows and /mnt/c/... from WSL, so running from both creates two environments on the same port.
// Such a checkout runs from Windows (as in KK Content Exporter); Linux, macOS and WSL on its own file system
// have a single path and run as they are.
if ( 'linux' === process.platform && process.env.WSL_DISTRO_NAME && root.startsWith( '/mnt/' ) ) {
	fail( 'This checkout is on a Windows drive: run the integration suite from Windows (PowerShell or Git Bash), not from WSL.' );
}

if ( ! existsSync( wpEnvBin ) ) {
	fail( 'wp-env is not installed: run `npm install` in the plugin folder first.' );
}

if ( 0 !== exec( 'docker', [ 'info', '--format', '{{.ServerVersion}}' ], { stdio: 'ignore' } ) ) {
	fail( 'The Docker engine does not answer: start Docker Desktop and try again.' );
}

if ( 0 !== wpEnv( [ 'start', config ] ) ) {
	fail( 'The wp-env test environment could not start. See tests/integration/README.md.' );
}

if ( 0 !== wpEnv( [ 'run', config, 'cli', 'wp', 'db', 'query', 'CREATE DATABASE IF NOT EXISTS kklpm_wordpress_test' ] ) ) {
	fail( 'The database kklpm_wordpress_test could not be created in the wp-env test environment.' );
}

/**
 * Runs the PHPUnit integration suite inside the CLI container.
 *
 * @param {string[]} env Extra environment variables, as `NAME=value`.
 * @return {number} Exit code of PHPUnit.
 */
function phpunit( env ) {
	return wpEnv( [
		'run',
		config,
		'cli',
		'--env-cwd=' + pluginDir,
		'--',
		'env',
		// wp-env ships its own test configuration: the plugin's one (dedicated database) is used instead.
		'WP_TESTS_CONFIG_FILE_PATH=/var/www/html/' + pluginDir + '/tests/integration/wp-tests-config.php',
		...env,
		'vendor/bin/phpunit',
		'-c',
		'phpunit-integration.xml',
		...extraArgs,
	] );
}

const failed = [];

console.log( '\nIntegration suite, single site:' );
if ( 0 !== phpunit( [] ) ) {
	failed.push( 'single site' );
}

console.log( '\nIntegration suite, multisite (WP_MULTISITE=1):' );
if ( 0 !== phpunit( [ 'WP_MULTISITE=1' ] ) ) {
	failed.push( 'multisite' );
}

if ( failed.length ) {
	fail( 'The integration suite failed: ' + failed.join( ', ' ) + '.' );
}

console.log( '\nIntegration suite passed (single site and multisite).' );
