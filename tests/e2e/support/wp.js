/**
 * Helpers of the end-to-end suite that act on the wp-env E2E environment through WP-CLI.
 *
 * Arguments are passed as arrays to wp-env (never through a shell), so they behave the same on every system.
 *
 * @package LandingPageManager
 */

const { spawnSync } = require( 'node:child_process' );
const path = require( 'node:path' );

const ROOT = path.resolve( __dirname, '..', '..', '..' );
const WP_ENV_PACKAGE = require.resolve( '@wordpress/env/package.json', { paths: [ ROOT ] } );
const WP_ENV = path.join( path.dirname( WP_ENV_PACKAGE ), require( WP_ENV_PACKAGE ).bin[ 'wp-env' ] );
const FIXTURES = 'wp-content/plugins/' + path.basename( ROOT ) + '/tests/e2e/support/fixtures.php';

/**
 * Runs WP-CLI in the CLI container of the E2E environment.
 *
 * @param {string[]} args Arguments of `wp`.
 * @return {string} Standard output, trimmed.
 */
function wp( args ) {
	const result = spawnSync( process.execPath, [ WP_ENV, 'run', '--config=.wp-env.e2etest.json', 'cli', '--', 'wp', ...args ], { cwd: ROOT, encoding: 'utf8' } );
	if ( 0 !== result.status ) {
		throw new Error( 'WP-CLI failed: wp ' + args.join( ' ' ) + '\n' + result.stderr );
	}
	return result.stdout.trim();
}

/**
 * Reads the JSON printed on the last JSON line of an output (wp-env adds its own lines).
 *
 * @param {string} output Output of a command.
 * @return {Object} Decoded value.
 */
function lastJson( output ) {
	const lines = output.split( /\r?\n/ ).filter( ( line ) => line.trim().startsWith( '{' ) );
	if ( ! lines.length ) {
		throw new Error( 'No JSON in the output:\n' + output );
	}
	return JSON.parse( lines[ lines.length - 1 ] );
}

/**
 * Creates a published page of a test, with the `kklpm-e2e-` slug prefix.
 *
 * @param {string} name    Short name of the test (letters, digits, dashes).
 * @param {Object} options `title`, `content`, `enabled`, `theme_header_footer`, `wp_assets`, `html`, `css`, `js`.
 * @return {{id: number, slug: string, title: string, url: string}} The page.
 */
function createPage( name, options = {} ) {
	return lastJson( wp( [ 'eval-file', FIXTURES, 'create-page', name, JSON.stringify( options ) ] ) );
}

/**
 * Creates a Domain Router mapping; its value must contain `kklpm-e2e`.
 *
 * @param {Object} options `type`, `value`, `page_id`, `active`, `is_canonical`.
 * @return {{id: number, url: string}} The mapping.
 */
function createMapping( options ) {
	return lastJson( wp( [ 'eval-file', FIXTURES, 'create-mapping', JSON.stringify( options ) ] ) );
}

/**
 * Creates a user of a test, with the `kklpm-e2e-` login prefix.
 *
 * @param {string} name    Short name of the test (letters, digits, dashes).
 * @param {Object} options `role` and `deny` (capabilities denied on the user).
 * @return {{id: number, login: string, password: string}} The user.
 */
function createUser( name, options = {} ) {
	return lastJson( wp( [ 'eval-file', FIXTURES, 'create-user', name, JSON.stringify( options ) ] ) );
}

/**
 * Deletes every page, mapping and user of the suite (see tests/e2e/support/fixtures.php).
 *
 * @return {{pages: number, mappings: number, users: number}} Objects deleted.
 */
function cleanupFixtures() {
	return lastJson( wp( [ 'eval-file', FIXTURES, 'cleanup' ] ) );
}

module.exports = { wp, createPage, createMapping, createUser, cleanupFixtures };
