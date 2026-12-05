/**
 * Global setup of the end-to-end suite: checks that the wp-env E2E environment answers, removes the data left
 * by an interrupted run, turns off the welcome guide of the block editor and signs in the administrator once
 * (the session is reused by every test).
 *
 * @package LandingPageManager
 */

const { chromium } = require( '@playwright/test' );
const { wp, cleanupFixtures } = require( './wp' );
const { AUTH_FILE } = require( './paths' );

/**
 * @param {import('@playwright/test').FullConfig} config Configuration.
 */
module.exports = async function globalSetup( config ) {
	const { baseURL } = config.projects[ 0 ].use;

	try {
		await fetch( baseURL + '/wp-login.php' );
	} catch ( error ) {
		throw new Error( 'The wp-env E2E environment does not answer at ' + baseURL + ': run the suite with "composer test:e2e" (Docker Desktop must be running).' );
	}

	cleanupFixtures();

	// The welcome guide is a modal dialog that covers the editor on the first visit.
	wp( [ 'user', 'meta', 'update', 'admin', 'wp_persisted_preferences', '{"core/edit-post":{"welcomeGuide":false},"core":{"enableChoosePatternModal":false}}', '--format=json' ] );

	const browser = await chromium.launch();
	const page = await browser.newPage( { baseURL } );
	await page.goto( '/wp-login.php' );
	await page.getByLabel( 'Username or Email Address' ).fill( 'admin' );
	await page.getByLabel( 'Password', { exact: true } ).fill( 'password' );
	await page.getByRole( 'button', { name: 'Log In' } ).click();
	await page.waitForURL( /wp-admin/ );
	await page.context().storageState( { path: AUTH_FILE } );
	await browser.close();
};
