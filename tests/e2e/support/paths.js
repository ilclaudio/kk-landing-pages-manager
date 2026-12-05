/**
 * Paths and addresses shared by the configuration and the support files of the end-to-end suite.
 *
 * @package LandingPageManager
 */

const path = require( 'node:path' );

module.exports = {
	// Address of the wp-env E2E environment (`.wp-env.e2etest.json`).
	BASE_URL: 'http://localhost:8892',

	// Session of the administrator of the disposable environment (public wp-env credentials, no real data).
	AUTH_FILE: path.resolve( __dirname, '..', '.auth', 'admin.json' ),
};
