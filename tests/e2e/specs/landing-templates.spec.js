/**
 * Starter templates and the "New landing page" link.
 *
 * Already covered by integration tests (tests/integration/KKLPMLandingPageModuleTest.php, KKLPMAdminScriptsTest.php,
 * KKLPMLandingTemplatesTest.php): the picker printed only for users with unfiltered_html, the template code passed
 * to the script, the filter, the link in the Pages menu and on the Plugins screen, Landing Page enabled on new
 * pages only, the texts of the template hint. Added here: the choice of a template and its insertion in the code
 * editors with its confirmation, the hints of the notice (template while the fields are empty, title while Save
 * draft is disabled), no button in the notice on a page without blocks, and the
 * "Choose a pattern" dialog of WordPress, which the meta box script closes on every page opened with Landing Page
 * enabled, new or existing.
 *
 * @package KKLPM
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, createUser, cleanupFixtures } = require( '../support/wp' );
const { openLandingBox, expandLandingBox, landingControls, codeEditorOf, signIn, setMetaBoxPane, editorCanvas } = require( '../support/editor' );

const HTML = '<main><h1>KKLPM E2E own content</h1></main>';
const CONFIRM = 'Replace the current HTML, CSS and JavaScript with this template?';
const TEMPLATE_HINT = 'Start from a template below.';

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
		replace: box.getByRole( 'button', { name: 'Replace with a template…' } ),
	};
}

test( 'a template replaces the raw code only after a confirmation', async ( { page } ) => {
	const landing = createPage( 'template-confirm', { enabled: true, html: HTML } );
	const box = await openLandingBox( page, landing.id );
	const controls = landingControls( box );
	const picker = templateControls( box );
	const answers = [];

	// The fields have code: the picker waits behind a button, which opens it.
	await expect( picker.select ).toBeHidden();
	await expect( picker.replace ).toHaveAttribute( 'aria-expanded', 'false' );
	await picker.replace.click();
	await expect( picker.replace ).toBeHidden();

	// Nothing chosen at first: Insert waits for a template.
	await expect( picker.select ).toBeVisible();
	await expect( picker.select ).toHaveValue( '' );
	await expect( picker.description ).toBeEmpty();
	await expect( picker.insert ).toBeDisabled();
	await picker.select.selectOption( { label: 'Simple call to action' } );
	await expect( picker.description ).toContainText( 'A minimal page' );
	await expect( picker.insert ).toBeEnabled();
	await picker.select.selectOption( { label: 'Launch with sign-up' } );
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
	// With code again, the picker goes back behind its button.
	await expect( picker.select ).toBeHidden();
	await expect( picker.replace ).toBeVisible();
} );

/**
 * Signs in a new administrator, who still has the "Choose a pattern" dialog of WordPress on, unlike the admin of
 * the suite. WordPress opens the dialog seconds after the editor, once its patterns are loaded: the page records
 * when the dialog is mounted, so that a test waits for it instead of checking too early.
 *
 * @param {import('@playwright/test').Browser} browser Browser.
 * @param {string}                             baseURL Base URL.
 * @param {string}                             name    Short name of the user.
 * @return {Promise<{context: Object, page: Object, patternDialog: Object, waitForPatternDialog: Function}>} Session.
 */
async function signInWithPatternDialog( browser, baseURL, name ) {
	const context = await signIn( browser, baseURL, createUser( name, { role: 'administrator' } ) );
	const page = await context.newPage();
	await page.addInitScript( () => {
		new window.MutationObserver( () => {
			if ( document.querySelector( '.editor-start-page-options__modal' ) ) {
				window.kklpmE2ePatternDialogMounted = true;
			}
		} ).observe( document, { childList: true, subtree: true } );
	} );

	return {
		context,
		page,
		patternDialog: page.getByRole( 'dialog', { name: 'Choose a pattern' } ),
		waitForPatternDialog: () => page.waitForFunction( () => true === window.kklpmE2ePatternDialogMounted ),
	};
}

test( 'the New landing page link opens a landing page without the pattern dialog', async ( { browser, baseURL } ) => {
	// Two block editor loads, the first one waiting for the patterns of WordPress.
	test.slow();

	const { context, page, patternDialog, waitForPatternDialog } = await signInWithPatternDialog( browser, baseURL, 'templates' );
	// Confirmations of the page are refused; the "Leave site?" warning of the browser is accepted.
	const answers = [];
	page.on( 'dialog', ( dialog ) => {
		answers.push( dialog.type() );
		return 'beforeunload' === dialog.type() ? dialog.accept() : dialog.dismiss();
	} );

	try {
		// The landing view of Pages opens the Landing Pages menu, with "New landing page" in it.
		await page.goto( '/wp-admin/edit.php?post_type=page&kklpm_landing_pages=1' );
		await expect( page.locator( '.subsubsub .current' ) ).toContainText( 'Landing pages' );
		await page.locator( '#adminmenu' ).getByRole( 'link', { name: 'New landing page' } ).click();
		await page.waitForURL( /post-new\.php\?post_type=page&kklpm_landing=1/ );

		const box = await expandLandingBox( page );
		const controls = landingControls( box );
		const notice = box.locator( '#kklpm-landing-content-notice' );
		const titleHint = notice.getByText( 'Add a page title to save this page.' );
		const saveDraft = page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: 'Save draft' } );
		await expect( controls.enabled ).toBeChecked();
		await expect( codeEditorOf( controls.html ) ).toBeVisible();
		// The editor of WordPress needs a title (or blocks) to save: the hint explains the disabled button.
		await expect( titleHint ).toBeVisible();
		await expect( saveDraft ).toBeDisabled();
		// Mounted by WordPress, closed at once by the meta box script.
		await waitForPatternDialog();
		await expect( patternDialog ).toHaveCount( 0 );

		// Empty fields: the notice points to the templates, and a template goes in without a confirmation.
		await expect( notice.getByText( TEMPLATE_HINT ) ).toBeVisible();
		await templateControls( box ).select.selectOption( { label: 'Simple call to action' } );
		await templateControls( box ).insert.click();
		await expect( controls.html ).toHaveValue( /Your headline/ );
		expect( answers ).toEqual( [] );
		await expect( notice.getByText( TEMPLATE_HINT ) ).toBeHidden();
		await expect( templateControls( box ).replace ).toBeVisible();

		// The code of the box does not count for the editor: the title does, and the title hint goes away.
		await expect( saveDraft ).toBeDisabled();
		await setMetaBoxPane( page, false );
		await ( await editorCanvas( page ) ).getByRole( 'textbox', { name: 'Add title' } ).fill( 'KKLPM E2E new landing' );
		await expect( saveDraft ).toBeEnabled();
		await setMetaBoxPane( page, true );
		await expect( titleHint ).toBeHidden();

		// The dialog was closed, not turned off: a normal new page still offers the patterns. Leaving with the
		// template not saved asks first.
		await page.goto( '/wp-admin/post-new.php?post_type=page' );
		expect( answers ).toEqual( [ 'beforeunload' ] );
		await expect( patternDialog ).toBeVisible();
	} finally {
		await context.close();
	}
} );

test( 'an existing landing page without blocks opens without the pattern dialog', async ( { browser, baseURL } ) => {
	// A block editor load waiting for the patterns of WordPress.
	test.slow();

	// Built in the Landing Page box: no blocks, so WordPress offers its starter patterns at every visit.
	const landing = createPage( 'template-reopen', { enabled: true, html: HTML, content: '' } );
	const { context, page, patternDialog, waitForPatternDialog } = await signInWithPatternDialog( browser, baseURL, 'reopen' );

	try {
		await page.goto( '/wp-admin/post.php?post=' + landing.id + '&action=edit' );
		const box = await expandLandingBox( page );
		await expect( landingControls( box ).enabled ).toBeChecked();
		await waitForPatternDialog();
		await expect( patternDialog ).toHaveCount( 0 );

		// Without blocks the notice has no button: it would show nothing.
		const notice = box.locator( '#kklpm-landing-content-notice' );
		await expect( notice ).toBeVisible();
		await expect( notice.getByRole( 'button' ) ).toHaveCount( 0 );
	} finally {
		await context.close();
	}
} );
