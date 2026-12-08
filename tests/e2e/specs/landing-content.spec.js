/**
 * The Landing Page box in the block editor: the notice and the hidden block content, the code editors and their
 * save, the warning on leaving with unsaved changes.
 *
 * Already covered by integration tests (tests/integration/KKLPMLandingPageModuleTest.php): saving with nonce and
 * capabilities, raw content kept when disabled, backslashes preserved, template switch. Added here: the fields
 * shown and hidden by the meta box script, and the real save of the block editor. The publish and the frontend are
 * in smoke.spec.js. The notice on pages without blocks or without title is checked in landing-templates.spec.js,
 * on the pages that test opens anyway.
 *
 * The notice about the block content not shown on the site is printed in the Landing Page box by PHP; the meta box
 * script keeps it in step with the checkbox, the title and the blocks, and hides the blocks of the canvas:
 * integration only checks the markup printed by PHP.
 * The code editors of the raw fields are set up in the browser: integration checks their settings (lint on
 * JavaScript only, none without unfiltered_html or with syntax highlighting disabled); here typing, lint
 * markers and the save of the hidden fields. The warning on leaving with unsaved changes of the box is a browser
 * dialog raised by the meta box script: only a browser shows it.
 *
 * @package KKLPM
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, cleanupFixtures } = require( '../support/wp' );
const { openLandingBox, landingControls, codeEditorOf, fillCode, savePage, setMetaBoxPane, editorCanvas } = require( '../support/editor' );

// Backslashes and quotes check that the raw content survives the save unchanged.
const HTML = '<main><h1>KKLPM E2E persistent landing</h1><p data-path="C:\\demo\\path">Raw "content"</p></main>';
const CSS = 'h1 { letter-spacing: 2px; }';
const JS = 'window.kklpmE2e = "C:\\\\demo";';

test.afterEach( () => {
	cleanupFixtures();
} );

/**
 * The notice of the Landing Page box, and any copy of it among the notices above the canvas (there must be none).
 *
 * @param {import('@playwright/test').Page}    page Page.
 * @param {import('@playwright/test').Locator} box  The meta box.
 * @return {{notice: import('@playwright/test').Locator, editorNotice: import('@playwright/test').Locator}} Locators.
 */
function landingNotices( page, box ) {
	return {
		notice: box.locator( '#kklpm-landing-content-notice' ),
		editorNotice: page.locator( '.components-notice' ).filter( { hasText: 'Landing page is enabled' } ),
	};
}

test( 'while Landing Page is enabled the block editor hides the block content behind a notice in the box', async ( { page } ) => {
	const landing = createPage( 'block-notice', { enabled: true, html: HTML } );
	const box = await openLandingBox( page, landing.id );
	const controls = landingControls( box );
	const { notice, editorNotice } = landingNotices( page, box );
	const toggleButton = ( name ) => notice.getByRole( 'button', { name } );

	// One informative (blue) notice, in the box under the checkbox and its description, and none above the canvas.
	// Only the short message and the button are shown: the hints are hidden (the page has a title and code).
	await expect( notice ).toBeVisible();
	await expect( notice ).toHaveClass( /\bnotice-info\b/ );
	await expect( notice ).toHaveText( /^\s*Landing page is enabled: the content of this page is not shown on the front end\.\s*Show block content\s*$/, { useInnerText: true } );
	expect( await notice.evaluate( ( element ) => element.previousElementSibling.id ) ).toBe( 'kklpm-landing-enabled-description' );
	await expect( editorNotice ).toHaveCount( 0 );

	const setPane = ( expanded ) => setMetaBoxPane( page, expanded );
	await setPane( false );
	const canvas = await editorCanvas( page );
	const title = canvas.getByRole( 'textbox', { name: 'Add title' } );
	const blockContent = canvas.getByText( 'Theme content of ' + landing.slug );

	// Enabled on load: title still editable, blocks hidden but kept.
	await expect( title ).toBeVisible();
	await expect( blockContent ).toBeHidden();

	await setPane( true );
	await toggleButton( 'Show block content' ).click();
	await setPane( false );
	await expect( blockContent ).toBeVisible();
	await setPane( true );
	await toggleButton( 'Hide block content' ).click();
	await setPane( false );
	await expect( blockContent ).toBeHidden();

	// Disabling Landing Page restores the editor as it is without the plugin; enabling it hides the blocks again.
	await setPane( true );
	await controls.enabled.uncheck();
	await expect( notice ).toBeHidden();
	await expect( codeEditorOf( controls.html ) ).toBeHidden();
	await setPane( false );
	await expect( blockContent ).toBeVisible();
	await setPane( true );
	await controls.enabled.check();
	await expect( notice ).toBeVisible();
	await expect( codeEditorOf( controls.html ) ).toBeVisible();
	await expect( toggleButton( 'Show block content' ) ).toBeVisible();
	await setPane( false );
	await expect( blockContent ).toBeHidden();
	await expect( title ).toBeVisible();
	await expect( editorNotice ).toHaveCount( 0 );
} );

test( 'the raw fields are code editors whose typed content is saved', async ( { page } ) => {
	// Two block editor loads, a save and the lint delay: close to the 60 s default (55 s on 2026-12-07).
	test.slow();

	const landing = createPage( 'code-editor', { enabled: true, html: HTML } );
	const controls = landingControls( await openLandingBox( page, landing.id ) );
	const htmlEditor = codeEditorOf( controls.html );
	const cssEditor = codeEditorOf( controls.css );

	// The label moves the focus to the editor, where typing updates the hidden field that the meta box saves.
	await expect( htmlEditor ).toBeVisible();
	await expect( controls.html ).toBeHidden();

	// The help line of the field and the help on leaving the editor from the keyboard, read with each editor;
	// editors resizable, HTML the tallest.
	await expect( page.locator( '#kklpm-code-editor-help' ) ).toBeVisible();
	await expect( htmlEditor.locator( '[role="textbox"]' ) ).toHaveAttribute( 'aria-describedby', 'kklpm-landing-html-help kklpm-code-editor-help' );
	await expect( htmlEditor ).toHaveCSS( 'resize', 'vertical' );
	expect( ( await htmlEditor.boundingBox() ).height ).toBeGreaterThan( ( await cssEditor.boundingBox() ).height );

	await page.locator( 'label[for="kklpm-landing-html"]' ).click();
	await page.keyboard.press( 'ControlOrMeta+End' );
	await page.keyboard.type( 'Typed in the editor' );
	await expect( controls.html ).toHaveValue( HTML + 'Typed in the editor' );

	// Lint marks errors in JavaScript only: not in the HTML fragment, not in CSS (CSSLint rejects modern CSS).
	await fillCode( controls.js, 'const = ;' );
	await expect( codeEditorOf( controls.js ).locator( '.CodeMirror-lint-marker-error' ).first() ).toBeVisible();
	await expect( htmlEditor.locator( '.CodeMirror-lint-markers' ) ).toHaveCount( 0 );
	await expect( cssEditor.locator( '.CodeMirror-lint-markers' ) ).toHaveCount( 0 );
	await fillCode( controls.js, JS );
	await fillCode( controls.css, CSS );

	await savePage( page );
	await openLandingBox( page, landing.id );
	await expect( controls.html ).toHaveValue( HTML + 'Typed in the editor' );
	await expect( controls.css ).toHaveValue( CSS );
	await expect( htmlEditor ).toContainText( 'Typed in the editor' );
} );

/**
 * Leaves the editor as closing its tab does and returns the "Leave site?" warning of the browser, dismissed so
 * that the page stays open, or null when the page closed without a warning.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<import('@playwright/test').Dialog|null>} The warning, or null.
 */
async function leaveEditor( page ) {
	const warning = page.waitForEvent( 'dialog', { timeout: 5000 } ).catch( () => null );
	await page.close( { runBeforeUnload: true } );
	const dialog = await warning;

	if ( dialog ) {
		expect( dialog.type() ).toBe( 'beforeunload' );
		await dialog.dismiss();
	}

	return dialog;
}

test( 'leaving with unsaved changes of the Landing Page box asks for confirmation', async ( { context } ) => {
	// Two block editor loads, a failed save and a save.
	test.slow();

	const landing = createPage( 'unsaved', { enabled: true, html: HTML } );

	// Nothing changed: no warning.
	const untouched = await context.newPage();
	await openLandingBox( untouched, landing.id );
	expect( await leaveEditor( untouched ) ).toBeNull();
	expect( untouched.isClosed() ).toBe( true );

	const page = await context.newPage();
	const controls = landingControls( await openLandingBox( page, landing.id ) );

	// Code typed in the box: the browser asks before leaving, the page stays.
	await page.locator( 'label[for="kklpm-landing-html"]' ).click();
	await page.keyboard.press( 'ControlOrMeta+End' );
	await page.keyboard.type( 'Not saved yet' );
	expect( await leaveEditor( page ) ).not.toBeNull();
	expect( page.isClosed() ).toBe( false );

	// The save of the box fails (the post itself is saved): the code is still not saved, and the browser still asks.
	const failBoxSave = ( route ) => ( 'POST' === route.request().method() ? route.fulfill( { status: 500, body: '' } ) : route.continue() );
	await page.route( /meta-box-loader=1/, failBoxSave );
	const failedSave = page.waitForResponse( ( response ) => response.url().includes( 'meta-box-loader=1' ) && 'POST' === response.request().method() );
	await page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: /^(Save|Update)$/ } ).click();
	expect( ( await failedSave ).status() ).toBe( 500 );
	await page.waitForFunction( () => ! window.wp.data.select( 'core/edit-post' ).isSavingMetaBoxes() );
	expect( await leaveEditor( page ) ).not.toBeNull();
	await page.unroute( /meta-box-loader=1/, failBoxSave );

	// Saved: nothing left to lose.
	await savePage( page );
	await page.waitForFunction( () => ! window.wp.data.select( 'core/edit-post' ).isSavingMetaBoxes() );

	// An option of the box changed counts too; set back as it was, it does not.
	await controls.themeHeaderFooter.check();
	expect( await leaveEditor( page ) ).not.toBeNull();
	await controls.themeHeaderFooter.uncheck();
	expect( await leaveEditor( page ) ).toBeNull();
	expect( page.isClosed() ).toBe( true );
} );
