/**
 * Saving and persistence of the raw landing content through the editor: disabling Landing Page hides the fields
 * and serves the theme again, but keeps HTML, CSS and JavaScript; enabling it again brings them back unchanged.
 *
 * Already covered by integration tests (tests/integration/KKLPMLandingPageModuleTest.php): saving with nonce and
 * capabilities, raw content kept when disabled, backslashes preserved, template switch. Added here: the fields
 * shown and hidden by the meta box script, and the real save of the block editor followed by the frontend.
 *
 * @package LandingPageManager
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, cleanupFixtures } = require( '../support/wp' );
const { ANONYMOUS, openLandingBox, landingControls, savePage } = require( '../support/editor' );

// Backslashes and quotes check that the raw content survives the save unchanged.
const HTML = '<main><h1>KKLPM E2E persistent landing</h1><p data-path="C:\\demo\\path">Raw "content"</p></main>';
const CSS = 'h1 { letter-spacing: 2px; }';
const JS = 'window.kklpmE2e = "C:\\\\demo";';

test.afterEach( () => {
	cleanupFixtures();
} );

test( 'disabling and enabling Landing Page keeps the raw content and switches the frontend', async ( { page, browser, baseURL } ) => {
	// Three block editor loads and two saves: close to the 60 s default on a slower run (timed out once on 2026-12-05).
	test.slow();

	const landing = createPage( 'persistence', { enabled: true, html: HTML, css: CSS, js: JS } );
	const visitor = await browser.newContext( { baseURL, storageState: ANONYMOUS } );
	const front = await visitor.newPage();
	const landingHeading = front.getByRole( 'heading', { name: 'KKLPM E2E persistent landing' } );

	try {
		const box = await openLandingBox( page, landing.id );
		const controls = landingControls( box );
		await expect( controls.enabled ).toBeChecked();
		await expect( controls.html ).toHaveValue( HTML );

		// Disabling hides the fields at once, before saving.
		await controls.enabled.uncheck();
		await expect( controls.html ).toBeHidden();
		await expect( controls.css ).toBeHidden();
		await expect( controls.js ).toBeHidden();
		await savePage( page );

		await front.goto( landing.url );
		await expect( front.getByText( 'Theme content of ' + landing.slug ) ).toBeVisible();
		await expect( landingHeading ).toHaveCount( 0 );

		// After a reload the landing is still disabled and its fields hidden; enabling it shows the saved content.
		await openLandingBox( page, landing.id );
		await expect( controls.enabled ).not.toBeChecked();
		await expect( controls.html ).toBeHidden();
		await controls.enabled.check();
		await expect( controls.html ).toHaveValue( HTML );
		await expect( controls.css ).toHaveValue( CSS );
		await expect( controls.js ).toHaveValue( JS );
		await savePage( page );

		await openLandingBox( page, landing.id );
		await expect( controls.enabled ).toBeChecked();
		await expect( controls.html ).toHaveValue( HTML );
		await expect( controls.js ).toHaveValue( JS );

		await front.goto( landing.url );
		await expect( landingHeading ).toBeVisible();
		await expect( front.locator( 'p[data-path]' ) ).toHaveAttribute( 'data-path', 'C:\\demo\\path' );
		expect( await front.evaluate( () => window.kklpmE2e ) ).toBe( 'C:\\demo' );
	} finally {
		await visitor.close();
	}
} );
