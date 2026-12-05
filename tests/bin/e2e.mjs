/**
 * Runs the end-to-end suite: checks where it runs and that Docker answers, starts the wp-env E2E environment
 * (`.wp-env.e2etest.json`, port 8892; it is created the first time and reused afterwards), then runs Playwright.
 *
 * Started by `composer test:e2e` (or `npm run test:e2e`). Extra arguments go to Playwright, for example
 * `composer test:e2e -- -g "smoke"`; `npm run test:e2e:headed` and `npm run test:e2e:ui` pass `--headed` and `--ui`.
 *
 * @package LandingPageManager
 */

import { bin, fail, node, preflight } from './tools.mjs';

preflight();

if ( 0 !== node( bin( '@wordpress/env', 'wp-env' ), [ 'start', '--config=.wp-env.e2etest.json' ] ) ) {
	fail( 'The wp-env E2E environment could not start. See tests/e2e/README.md.' );
}

const status = node( bin( '@playwright/test', 'playwright' ), [ 'test', ...process.argv.slice( 2 ) ] );

if ( 0 !== status ) {
	fail( 'The end-to-end suite failed. Report: npm run test:e2e:report', status );
}
