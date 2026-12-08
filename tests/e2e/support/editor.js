/**
 * Helpers of the end-to-end suite for the WordPress admin: the Landing Page meta box in the block editor and the
 * code editors of its raw fields, saving a page, signing in another user and the anonymous visitor.
 *
 * @package KKLPM
 */

const { expect } = require( '@playwright/test' );

// Storage state of a visitor without a session: `test.use( { storageState: ANONYMOUS } )`.
const ANONYMOUS = { cookies: [], origins: [] };

/**
 * Opens a page in the block editor and returns the Landing Page meta box, expanded.
 *
 * The block editor shows the meta boxes in a pane at the bottom, collapsed on the first visit. Its resize handle
 * covers the middle of the toggle, so the toggle is pressed from the keyboard.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {number|null}                     pageId Page to edit; null opens a new page.
 * @return {Promise<import('@playwright/test').Locator>} The meta box.
 */
async function openLandingBox( page, pageId = null ) {
	await page.goto( null === pageId ? '/wp-admin/post-new.php?post_type=page' : '/wp-admin/post.php?post=' + pageId + '&action=edit' );

	return expandLandingBox( page );
}

/**
 * Returns the Landing Page meta box of the block editor already open, expanding its pane (see openLandingBox()).
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<import('@playwright/test').Locator>} The meta box.
 */
async function expandLandingBox( page ) {
	const box = page.locator( '#kklpm-landing-page-settings' );
	const pane = page.getByRole( 'button', { name: 'Meta Boxes' } );
	await expect( pane ).toBeVisible();
	if ( 'false' === ( await pane.getAttribute( 'aria-expanded' ) ) ) {
		await pane.focus();
		await page.keyboard.press( 'Enter' );
		await expect( pane ).toHaveAttribute( 'aria-expanded', 'true' );
	}
	await expect( box ).toBeVisible();

	return box;
}

/**
 * Controls of the Landing Page meta box, by label.
 *
 * @param {import('@playwright/test').Locator} box The meta box.
 * @return {Object<string, import('@playwright/test').Locator>} Controls.
 */
function landingControls( box ) {
	return {
		enabled: box.getByLabel( 'Enable Landing Page' ),
		themeHeaderFooter: box.getByLabel( 'Show theme header/footer' ),
		wpAssets: box.getByLabel( 'Load WordPress CSS/JS (wp_head/wp_footer)' ),
		// The raw fields by id: their label also names the code editor that replaces them on screen (codeEditorOf()).
		html: box.locator( '#kklpm-landing-html' ),
		css: box.locator( '#kklpm-landing-css' ),
		js: box.locator( '#kklpm-landing-js' ),
	};
}

/**
 * Code editor (CodeMirror of WordPress) that replaces a raw field on screen. The textarea stays in the page,
 * hidden and kept up to date: its value is what the meta box saves, so `toHaveValue()` still reads it.
 *
 * @param {import('@playwright/test').Locator} field A raw field from landingControls().
 * @return {import('@playwright/test').Locator} The visible editor.
 */
function codeEditorOf( field ) {
	return field.locator( 'xpath=following-sibling::div[contains(concat(" ", @class, " "), " CodeMirror ")][1]' );
}

/**
 * Replaces the content of a raw field through its code editor, as a paste would.
 *
 * @param {import('@playwright/test').Locator} field A raw field from landingControls().
 * @param {string}                             code  New content.
 */
async function fillCode( field, code ) {
	await expect( codeEditorOf( field ) ).toBeVisible();
	await codeEditorOf( field ).evaluate( ( editor, value ) => editor.CodeMirror.setValue( value ), code );
	await expect( field ).toHaveValue( code );
}

/**
 * Saves an existing page from the top bar of the block editor and waits for the meta boxes to be saved.
 *
 * The block editor saves the post first, then posts the meta boxes in a separate request, which WordPress answers
 * with a redirect (302) to the edit screen.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function savePage( page ) {
	const metaBoxesSaved = page.waitForResponse( ( response ) => response.url().includes( 'meta-box-loader=1' ) && 'POST' === response.request().method() );
	await page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: /^(Save|Update)$/ } ).click();
	expect( ( await metaBoxesSaved ).status() ).toBeLessThan( 400 );
}

/**
 * Signs in a user in a new browser context, which the caller closes.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {string}                             baseURL Base URL.
 * @param {{login: string, password: string}}  user    User.
 * @return {Promise<import('@playwright/test').BrowserContext>} The context of the user.
 */
async function signIn( browser, baseURL, user ) {
	const context = await browser.newContext( { baseURL, storageState: ANONYMOUS, locale: 'en-US' } );
	const page = await context.newPage();
	await page.goto( '/wp-login.php' );
	await page.getByLabel( 'Username or Email Address' ).fill( user.login );
	await page.getByLabel( 'Password', { exact: true } ).fill( user.password );
	await page.getByRole( 'button', { name: 'Log In' } ).click();
	await page.waitForURL( /wp-admin/ );
	await page.close();
	return context;
}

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

module.exports = { ANONYMOUS, openLandingBox, expandLandingBox, landingControls, codeEditorOf, fillCode, savePage, signIn, setMetaBoxPane, editorCanvas };
