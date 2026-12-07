/**
 * Starter templates and the "New landing page" link.
 *
 * Already covered by integration tests (tests/integration/KKLPMLandingPageModuleTest.php, KKLPMAdminScriptsTest.php,
 * KKLPMLandingTemplatesTest.php): the picker printed only for users with unfiltered_html, the template code passed
 * to the script, the filter, the link in the Pages menu and on the Plugins screen, Landing Page enabled on new
 * pages only. Added here: the insertion in the code editors with its confirmation, and the "Choose a pattern"
 * dialog of WordPress, which the meta box script closes on pages created from the link.
 *
 * @package KKLPM
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, createUser, cleanupFixtures } = require( '../support/wp' );
const { openLandingBox, expandLandingBox, landingControls, codeEditorOf, signIn } = require( '../support/editor' );

const HTML = '<main><h1>KKLPM E2E own content</h1></main>';
const CONFIRM = 'Replace the current HTML, CSS and JavaScript with this template?';

test.afterEach( () => {
	cleanupFixtures();
} );

/**
 * Controls of the template picker.
 *
 * @param {import('@playwright/test').Locator} box The meta box.
 * @return {Object<string, import('@playwright/test').Locator>} Controls.
 */
function templateControls( box ) {
	return {
		select: box.getByLabel( 'Start from a template' ),
		insert: box.getByRole( 'button', { name: 'Insert template' } ),
		description: box.locator( '#kklpm-landing-template-description' ),
	};
}

test( 'a template replaces the raw code only after a confirmation', async ( { page } ) => {
	const landing = createPage( 'template-confirm', { enabled: true, html: HTML } );
	const box = await openLandingBox( page, landing.id );
	const controls = landingControls( box );
	const picker = templateControls( box );
	const answers = [];

	await expect( picker.select ).toBeVisible();
	await expect( picker.description ).toContainText( 'A minimal page' );
	await picker.select.selectOption( { label: 'Product launch' } );
	await expect( picker.description ).toContainText( 'A complete page' );

	// The browser confirmation: dismissed first, accepted then.
	page.on( 'dialog', ( dialog ) => {
		answers.push( dialog.message() );
		return 1 === answers.length ? dialog.dismiss() : dialog.accept();
	} );

	await picker.insert.click();
	await expect.poll( () => answers.length ).toBe( 1 );
	expect( answers[ 0 ] ).toBe( CONFIRM );
	await expect( controls.html ).toHaveValue( HTML );

	await picker.insert.click();
	await expect.poll( () => answers.length ).toBe( 2 );
	await expect( controls.html ).toHaveValue( /^<div class="lp">/ );
	await expect( controls.html ).toHaveValue( /Get early access/ );
	await expect( controls.css ).toHaveValue( /\.lp/ );
	await expect( controls.js ).toHaveValue( /data-lp-year/ );
	// Inserted through the code editor, which shows the code and keeps the hidden field up to date.
	await expect( codeEditorOf( controls.html ) ).toContainText( 'Get early access' );
	await expect( codeEditorOf( controls.html ) ).toHaveClass( /\bCodeMirror-focused\b/ );
} );

test( 'the New landing page link opens a landing page without the pattern dialog', async ( { browser, baseURL } ) => {
	// Two block editor loads, the first one waiting for the patterns of WordPress.
	test.slow();

	// A new administrator still has the "Choose a pattern" dialog on, unlike the admin of the suite.
	const context = await signIn( browser, baseURL, createUser( 'templates', { role: 'administrator' } ) );
	const page = await context.newPage();
	// WordPress opens the dialog seconds after the editor, once its patterns are loaded: record when it is mounted,
	// so that the test waits for it instead of checking too early.
	await page.addInitScript( () => {
		new window.MutationObserver( () => {
			if ( document.querySelector( '.editor-start-page-options__modal' ) ) {
				window.kklpmE2ePatternDialogMounted = true;
			}
		} ).observe( document, { childList: true, subtree: true } );
	} );
	const patternDialog = page.getByRole( 'dialog', { name: 'Choose a pattern' } );
	const answers = [];
	page.on( 'dialog', ( dialog ) => {
		answers.push( dialog.message() );
		return dialog.dismiss();
	} );

	try {
		await page.goto( '/wp-admin/edit.php?post_type=page' );
		await page.locator( '#adminmenu' ).getByRole( 'link', { name: 'New landing page' } ).click();
		await page.waitForURL( /post-new\.php\?post_type=page&kklpm_landing=1/ );

		const box = await expandLandingBox( page );
		const controls = landingControls( box );
		await expect( controls.enabled ).toBeChecked();
		await expect( codeEditorOf( controls.html ) ).toBeVisible();
		// Mounted by WordPress, closed at once by the meta box script.
		await page.waitForFunction( () => true === window.kklpmE2ePatternDialogMounted );
		await expect( patternDialog ).toHaveCount( 0 );

		// Empty fields: the template goes in without a confirmation.
		await templateControls( box ).insert.click();
		await expect( controls.html ).toHaveValue( /Your headline/ );
		expect( answers ).toEqual( [] );

		// The dialog was closed, not turned off: a normal new page still offers the patterns.
		await page.goto( '/wp-admin/post-new.php?post_type=page' );
		await expect( patternDialog ).toBeVisible();
	} finally {
		await context.close();
	}
} );
