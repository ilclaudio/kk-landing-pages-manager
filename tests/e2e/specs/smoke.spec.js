/**
 * Smoke test: the essential path of the plugin through the real admin and frontend. An administrator creates
 * a page in the block editor, enables Landing Page with demo HTML, CSS and JavaScript, publishes, finds the
 * settings again after a reload, and the frontend serves the isolated landing instead of the theme.
 *
 * @package LandingPageManager
 */

const { test, expect } = require( '@playwright/test' );
const { cleanupFixtures } = require( '../support/wp' );

const TITLE = 'KKLPM E2E smoke';
const HTML = '<main><h1 id="kklpm-e2e-heading">KKLPM E2E landing</h1></main>';
const CSS = '#kklpm-e2e-heading { color: rgb(200, 30, 60); }';
const JS = 'document.body.setAttribute( "data-kklpm-e2e", "ready" );';

test.afterEach( () => {
	cleanupFixtures();
} );

/**
 * Title field of the block editor, inside the editor canvas iframe when WordPress uses one.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<import('@playwright/test').Locator>} The title field.
 */
async function titleField( page ) {
	const canvas = page.locator( 'iframe[name="editor-canvas"]' );
	await expect( canvas.or( page.locator( '.editor-post-title' ) ).first() ).toBeVisible();
	const scope = ( await canvas.count() ) ? page.frameLocator( 'iframe[name="editor-canvas"]' ) : page;
	return scope.getByRole( 'textbox', { name: 'Add title' } );
}

test( 'an administrator publishes a landing page that the frontend serves in place of the theme', async ( { page } ) => {
	await page.goto( '/wp-admin/post-new.php?post_type=page' );
	await ( await titleField( page ) ).fill( TITLE );

	// The block editor shows the meta boxes in a pane at the bottom, collapsed on the first visit. Its resize
	// handle covers the middle of the toggle, so the toggle is pressed from the keyboard.
	const box = page.locator( '#kklpm-landing-page-settings' );
	const pane = page.getByRole( 'button', { name: 'Meta Boxes' } );
	if ( 'false' === ( await pane.getAttribute( 'aria-expanded' ) ) ) {
		await pane.focus();
		await page.keyboard.press( 'Enter' );
		await expect( pane ).toHaveAttribute( 'aria-expanded', 'true' );
	}
	await expect( box ).toBeVisible();
	await box.getByLabel( 'Enable Landing Page' ).check();
	await box.getByLabel( 'HTML', { exact: true } ).fill( HTML );
	await box.getByLabel( 'CSS', { exact: true } ).fill( CSS );
	await box.getByLabel( 'JavaScript', { exact: true } ).fill( JS );

	// The block editor saves the post first, then posts the meta boxes in a separate request, which WordPress
	// answers with a redirect (302) to the edit screen. What was saved is checked after the reload.
	const metaBoxesSaved = page.waitForResponse( ( response ) => response.url().includes( 'meta-box-loader=1' ) && 'POST' === response.request().method() );
	await page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: 'Publish', exact: true } ).click();
	await page.getByRole( 'region', { name: 'Editor publish' } ).getByRole( 'button', { name: 'Publish', exact: true } ).click();
	expect( ( await metaBoxesSaved ).status() ).toBeLessThan( 400 );
	await expect( page.getByRole( 'region', { name: 'Editor publish' } ).getByText( 'is now live' ) ).toBeVisible();

	await page.waitForURL( /post\.php\?post=\d+&action=edit/ );
	const pageId = Number( new URL( page.url() ).searchParams.get( 'post' ) );

	await page.reload();
	await expect( box.getByLabel( 'Enable Landing Page' ) ).toBeChecked();
	await expect( box.getByLabel( 'HTML', { exact: true } ) ).toHaveValue( HTML );
	await expect( box.getByLabel( 'CSS', { exact: true } ) ).toHaveValue( CSS );
	await expect( box.getByLabel( 'JavaScript', { exact: true } ) ).toHaveValue( JS );

	await page.goto( '/?page_id=' + pageId );
	const heading = page.getByRole( 'heading', { name: 'KKLPM E2E landing', level: 1 } );
	await expect( heading ).toBeVisible();
	await expect( heading ).toHaveCSS( 'color', 'rgb(200, 30, 60)' );
	await expect( page.locator( 'body' ) ).toHaveAttribute( 'data-kklpm-e2e', 'ready' );
	await expect( page.locator( '.wp-site-blocks' ) ).toHaveCount( 0 );
} );
