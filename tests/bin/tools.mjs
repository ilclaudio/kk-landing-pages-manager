/**
 * Shared helpers of the Node runners of the test suites (integration and end-to-end): the root of the plugin,
 * the checks that run before wp-env, and how a command runs.
 *
 * Commands get their arguments as arrays and never run through a shell, so they behave the same on Windows,
 * Linux and macOS. Their output goes to the terminal as it is.
 *
 * @package LandingPageManager
 */

import { spawnSync } from 'node:child_process';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire( import.meta.url );

/**
 * Root folder of the plugin.
 */
export const root = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..', '..' );

/**
 * Path of the plugin inside the WordPress of the wp-env containers.
 */
export const pluginDir = 'wp-content/plugins/' + path.basename( root );

/**
 * Stops the script with a message.
 *
 * @param {string} message Error message.
 * @param {number} status  Exit code.
 */
export function fail( message, status = 1 ) {
	console.error( '\n' + message );
	process.exit( status );
}

/**
 * Path of the executable that a package declares in its `bin` field. Stops the script when the package is missing.
 *
 * @param {string} name    Package name.
 * @param {string} command Name of the executable.
 * @return {string} Absolute path.
 */
export function bin( name, command ) {
	let manifest;

	try {
		manifest = require.resolve( name + '/package.json', { paths: [ root ] } );
	} catch ( error ) {
		fail( name + ' is not installed: run `npm install` in the plugin folder first.' );
	}

	const declared = require( manifest ).bin;
	return path.join( path.dirname( manifest ), 'string' === typeof declared ? declared : declared[ command ] );
}

/**
 * Runs a command from the root of the plugin, with inherited output, and returns its exit code.
 *
 * @param {string}   command Executable.
 * @param {string[]} args    Arguments.
 * @param {Object}   options spawnSync options.
 * @return {number} Exit code (1 when the command could not start or did not end normally).
 */
export function exec( command, args, options = {} ) {
	const result = spawnSync( command, args, { cwd: root, stdio: 'inherit', shell: false, ...options } );

	if ( result.error ) {
		console.error( result.error.message );
		return 1;
	}

	return null === result.status ? 1 : result.status;
}

/**
 * Runs a Node executable (such as wp-env or Playwright) with the Node that runs the script.
 *
 * @param {string}   file Executable.
 * @param {string[]} args Arguments.
 * @return {number} Exit code.
 */
export function node( file, args ) {
	return exec( process.execPath, [ file, ...args ] );
}

/**
 * Checks that run before wp-env is used. Stops the script when one fails.
 *
 * wp-env names the environment after the path of the plugin. A checkout on a Windows drive has two paths,
 * C:\... from Windows and /mnt/c/... from WSL, so running from both creates two environments on the same port.
 * Such a checkout runs from Windows (as in KK Content Exporter); Linux, macOS and WSL on its own file system
 * have a single path and run as they are.
 *
 * wp-env trusts the state it saved, so with Docker stopped it can fail later with an error that does not name
 * Docker: the engine is checked first.
 */
export function preflight() {
	if ( 'linux' === process.platform && process.env.WSL_DISTRO_NAME && root.startsWith( '/mnt/' ) ) {
		fail( 'This checkout is on a Windows drive: run the test suites from Windows (PowerShell or Git Bash), not from WSL.' );
	}

	if ( 0 !== exec( 'docker', [ 'info', '--format', '{{.ServerVersion}}' ], { stdio: 'ignore' } ) ) {
		fail( 'The Docker engine does not answer: start Docker Desktop (or the Docker daemon) and try again.' );
	}
}
