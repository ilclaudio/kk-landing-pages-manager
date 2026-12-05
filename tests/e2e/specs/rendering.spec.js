/**
 * The two rendering options of the meta box: "Show theme header/footer" and "Load WordPress CSS/JS
 * (wp_head/wp_footer)".
 *
 * Already covered by integration tests (tests/integration/KKLPMLandingPageModuleTest.php): the output for each
 * option (theme header/footer, wp_head/wp_footer, block theme template parts) and the saved toggles. Added here
 * only what needs a browser: the meta box script disables the WordPress CSS/JS option while the theme header/footer
 * is on.
 *
 * @package LandingPageManager
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, cleanupFixtures } = require( '../support/wp' );
const { openLandingBox, landingControls } = require( '../support/editor' );

const HTML = '<main><h1>KKLPM E2E rendering</h1></main>';

test.afterEach( () => {
	cleanupFixtures();
} );

test( 'the WordPress CSS/JS option is unavailable while the theme header/footer is shown', async ( { page } ) => {
	const landing = createPage( 'rendering-toggles', { enabled: true, html: HTML } );
	const controls = landingControls( await openLandingBox( page, landing.id ) );

	await expect( controls.themeHeaderFooter ).not.toBeChecked();
	await expect( controls.wpAssets ).toBeEnabled();

	await controls.themeHeaderFooter.check();
	await expect( controls.wpAssets ).toBeDisabled();

	await controls.themeHeaderFooter.uncheck();
	await expect( controls.wpAssets ).toBeEnabled();
} );
