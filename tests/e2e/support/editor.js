/**
 * Helpers of the end-to-end suite for the WordPress admin: the Landing Page meta box in the block editor,
 * saving a page, signing in another user and the anonymous visitor.
 *
 * @package LandingPageManager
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
		html: box.getByLabel( 'HTML', { exact: true } ),
		css: box.getByLabel( 'CSS', { exact: true } ),
		js: box.getByLabel( 'JavaScript', { exact: true } ),
	};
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

module.exports = { ANONYMOUS, openLandingBox, landingControls, savePage, signIn };
