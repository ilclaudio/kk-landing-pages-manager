/**
 * What the permission model of the plugin means in the admin a user actually sees.
 *
 * Already covered by integration tests (KKLPMPluginBootstrapTest, KKLPMLandingPageModuleTest,
 * KKLPMDomainRouterAdminPageTest): roles granted by default, meta box registration, refused saves without
 * capability or nonce, raw fields without unfiltered_html, refused router handlers, meta box not registered
 * without the landing capability. Added here: the controls an Editor sees and can use, and the router screen
 * missing from the menu and refused by address.
 *
 * @package KKLPM
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, createUser, cleanupFixtures } = require( '../support/wp' );
const { openLandingBox, landingControls, codeEditorOf, signIn } = require( '../support/editor' );

test.afterEach( () => {
	cleanupFixtures();
} );

test( 'an Editor manages landing pages but cannot reach the Domain Router', async ( { browser, baseURL } ) => {
	const landing = createPage( 'permissions-editor', { enabled: true, html: '<main><h1>KKLPM E2E editor landing</h1></main>' } );
	const context = await signIn( browser, baseURL, createUser( 'editor', { role: 'editor' } ) );
	const page = await context.newPage();

	try {
		// On a single site the Editor holds unfiltered_html, so the raw fields are shown in their code editors.
		const controls = landingControls( await openLandingBox( page, landing.id ) );
		await expect( controls.enabled ).toBeChecked();
		await expect( codeEditorOf( controls.html ) ).toBeVisible();
		await expect( controls.html ).toBeEnabled();
		await expect( controls.html ).toHaveValue( '<main><h1>KKLPM E2E editor landing</h1></main>' );

		// The Landing Pages menu without the router entry.
		await page.goto( '/wp-admin/edit.php?post_type=page&kklpm_landing_pages=1' );
		const menu = page.locator( '#adminmenu' );
		await expect( menu.getByRole( 'link', { name: 'All landing pages' } ) ).toBeVisible();
		await expect( menu.getByRole( 'link', { name: 'Landing Domain Router' } ) ).toHaveCount( 0 );

		const response = await page.goto( '/wp-admin/admin.php?page=kklpm-domain-router' );
		expect( response.status() ).toBe( 403 );
		await expect( page.getByText( 'Sorry, you are not allowed to access this page.' ) ).toBeVisible();
	} finally {
		await context.close();
	}
} );
