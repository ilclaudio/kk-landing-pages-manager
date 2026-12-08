/**
 * Saving and persistence of the raw landing content through the editor: disabling Landing Page hides the fields
 * and serves the theme again, but keeps HTML, CSS and JavaScript; enabling it again brings them back unchanged.
 *
 * Already covered by integration tests (tests/integration/KKLPMLandingPageModuleTest.php): saving with nonce and
 * capabilities, raw content kept when disabled, backslashes preserved, template switch. Added here: the fields
 * shown and hidden by the meta box script, and the real save of the block editor followed by the frontend.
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
const { ANONYMOUS, openLandingBox, landingControls, codeEditorOf, fillCode, savePage } = require( '../support/editor' );

// Backslashes and quotes check that the raw content survives the save unchanged.
const HTML = '<main><h1>KKLPM E2E persistent landing</h1><p data-path="C:\\demo\\path">Raw "content"</p></main>';
const CSS = 'h1 { letter-spacing: 2px; }';
const JS = 'window.kklpmE2e = "C:\\\\demo";';

test.afterEach( () => {
	cleanupFixtures();
} );

/**
 * Expands or collapses the meta box pane of the block editor. Expanded, it can take the whole height of the
 * editor: collapse it to look at the canvas, expand it to use the box. It is pressed from the keyboard, as in
 * openLandingBox().
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {boolean}                         expanded Wanted state.
 */
async function setMetaBoxPane( page, expanded ) {
	const pane = page.getByRole( 'button', { name: 'Meta Boxes' } );
	if ( String( expanded ) !== ( await pane.getAttribute( 'aria-expanded' ) ) ) {
		await pane.focus();
		await page.keyboard.press( 'Enter' );
	}
	await expect( pane ).toHaveAttribute( 'aria-expanded', String( expanded ) );
}

/**
 * Scope of the editor canvas: its iframe when WordPress uses one, otherwise the page.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<import('@playwright/test').FrameLocator|import('@playwright/test').Page>} The canvas.
 */
async function editorCanvas( page ) {
	const frame = page.locator( 'iframe[name="editor-canvas"]' );
	await expect( frame.or( page.locator( '.editor-post-title' ) ).first() ).toBeVisible();
	return ( await frame.count() ) ? page.frameLocator( 'iframe[name="editor-canvas"]' ) : page;
}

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

	// One informative (blue) notice, in the box right under the checkbox, and none above the canvas.
	await expect( notice ).toBeVisible();
	await expect( notice ).toHaveClass( /\bnotice-info\b/ );
	await expect( notice ).toContainText( 'Landing page is enabled: the content of this page is not shown on the front end. Edit the HTML, CSS and JavaScript in this box.' );
	expect( await notice.evaluate( ( element ) => element.previousElementSibling.contains( document.getElementById( 'kklpm-landing-enabled' ) ) ) ).toBe( true );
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
	await setPane( false );
	await expect( blockContent ).toBeVisible();
	await setPane( true );
	await controls.enabled.check();
	await expect( notice ).toBeVisible();
	await expect( toggleButton( 'Show block content' ) ).toBeVisible();
	await setPane( false );
	await expect( blockContent ).toBeHidden();
	await expect( title ).toBeVisible();
	await expect( editorNotice ).toHaveCount( 0 );
} );

test( 'on a page without blocks the notice has no button to show them', async ( { page } ) => {
	const landing = createPage( 'block-notice-empty', { enabled: true, html: HTML, content: '' } );
	const box = await openLandingBox( page, landing.id );
	const { notice } = landingNotices( page, box );

	await expect( notice ).toBeVisible();
	await expect( notice.getByRole( 'button' ) ).toHaveCount( 0 );
} );

test( 'on a new page without title the notice explains why the page cannot be saved yet', async ( { page } ) => {
	const box = await openLandingBox( page );
	const controls = landingControls( box );
	const { notice, editorNotice } = landingNotices( page, box );
	const hint = 'Add a page title to save this page.';
	const saveDraft = page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: 'Save draft' } );

	await expect( notice ).toBeHidden();
	await controls.enabled.check();
	await expect( notice ).toBeVisible();
	await fillCode( controls.html, HTML );
	await expect( notice.getByText( hint ) ).toBeVisible();
	await expect( editorNotice ).toHaveCount( 0 );
	// The editor of WordPress needs a title (or blocks) to save: the hint explains the disabled button.
	await expect( saveDraft ).toBeDisabled();

	await setMetaBoxPane( page, false );
	const canvas = await editorCanvas( page );
	await canvas.getByRole( 'textbox', { name: 'Add title' } ).fill( 'KKLPM E2E new landing' );
	await expect( saveDraft ).toBeEnabled();
	await setMetaBoxPane( page, true );
	await expect( notice ).toBeVisible();
	await expect( notice.getByText( hint ) ).toBeHidden();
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

	// Help on leaving the editor from the keyboard, read with each editor; editors resizable, HTML the tallest.
	await expect( page.locator( '#kklpm-code-editor-help' ) ).toBeVisible();
	await expect( htmlEditor.locator( '[role="textbox"]' ) ).toHaveAttribute( 'aria-describedby', 'kklpm-code-editor-help' );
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
		await expect( codeEditorOf( controls.html ) ).toBeHidden();
		await expect( codeEditorOf( controls.css ) ).toBeHidden();
		await expect( codeEditorOf( controls.js ) ).toBeHidden();
		await savePage( page );

		await front.goto( landing.url );
		await expect( front.getByText( 'Theme content of ' + landing.slug ) ).toBeVisible();
		await expect( landingHeading ).toHaveCount( 0 );

		// After a reload the landing is still disabled and its fields hidden; enabling it shows the saved content.
		await openLandingBox( page, landing.id );
		await expect( controls.enabled ).not.toBeChecked();
		await expect( codeEditorOf( controls.html ) ).toBeHidden();
		await controls.enabled.check();
		await expect( codeEditorOf( controls.html ) ).toBeVisible();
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
	// Two block editor loads and a save.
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
