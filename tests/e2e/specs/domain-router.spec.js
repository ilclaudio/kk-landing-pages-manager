/**
 * Life cycle of a subpath mapping through the Landing Domain Router screen, checked each time on the real site:
 * create, edit, disable, enable and delete. The mapped page is served without changing the URL, with one canonical
 * tag; requests the router does not own keep the behavior of WordPress.
 *
 * Already covered by integration tests (KKLPMDomainRouterAdminPageTest, KKLPMDomainRouterModuleTest,
 * KKLPMDomainRouterRepositoryTest): save, update, toggle and delete handlers with nonces and capabilities, one
 * canonical per page, collisions with native content, canonical policy. Added here: the screen used as an
 * administrator uses it, and the answers of the web server to the mapped and unmapped URLs.
 *
 * @package KKLPM
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, createMapping, cleanupFixtures } = require( '../support/wp' );
const { ANONYMOUS } = require( '../support/editor' );

const SCREEN = '/wp-admin/admin.php?page=kklpm-domain-router';

// Confirmation and cancellation must also work without browser scripting.
test.use( { javaScriptEnabled: false } );

// Canonical of a subpath mapping: with the final slash, like the permalink structure of the environment.
const MAPPED_CANONICAL = ( baseURL, name ) => baseURL + '/kklpm-e2e-' + name + '/';

test.afterEach( () => {
	cleanupFixtures();
} );

test( 'an administrator manages a subpath mapping and the site follows each change', async ( { page, browser, baseURL } ) => {
	// Six admin actions, each checked on the site: about 50 s on a quiet machine, close to the 60 s default.
	test.slow();

	const landing = createPage( 'router-landing', {
		title: 'KKLPM E2E router landing',
		enabled: true,
		html: '<main><h1>KKLPM E2E routed landing</h1></main>',
	} );
	const visitor = await browser.newContext( { baseURL, storageState: ANONYMOUS } );
	const front = await visitor.newPage();
	const routed = front.getByRole( 'heading', { name: 'KKLPM E2E routed landing' } );
	const row = ( value ) => page.getByRole( 'row' ).filter( { has: page.getByRole( 'cell', { name: value, exact: true } ) } );

	try {
		// Overview links to the list, where the new landing is listed with its state.
		await page.goto( '/wp-admin/admin.php?page=kklpm-landing-pages' );
		await expect( page.getByRole( 'heading', { name: 'KK Landing Pages Manager', exact: true } ) ).toBeVisible();
		await page.locator( '#wpbody-content' ).getByRole( 'link', { name: 'All landing pages', exact: true } ).click();
		await expect( page ).toHaveURL( /edit\.php\?post_type=page&kklpm_landing_pages=1/ );
		await expect( page.getByRole( 'row' ).filter( { hasText: 'KKLPM E2E router landing' } ) ).toContainText( 'Landing page' );
		await page.locator( '#adminmenu' ).getByRole( 'link', { name: 'Landing Domain Router' } ).click();
		await expect( page ).toHaveURL( /admin\.php\?page=kklpm-domain-router$/ );

		// Create.
		await page.goto( SCREEN );
		await page.getByLabel( 'Type' ).selectOption( { label: 'Subpath' } );
		await page.getByLabel( 'Value' ).fill( '/kklpm-e2e-promo' );
		await page.getByLabel( 'Landing Page' ).selectOption( { label: landing.title } );
		await expect( page.getByLabel( 'Enable this mapping' ) ).toBeChecked();
		await page.getByLabel( 'Use this mapping as the canonical URL for its page' ).check();
		await page.getByRole( 'button', { name: 'Add Mapping' } ).click();
		await expect( page.getByText( 'Mapping /kklpm-e2e-promo created.' ) ).toBeVisible();
		await expect( row( '/kklpm-e2e-promo' ) ).toContainText( 'Active' );

		// The mapped URL serves the landing, keeps its address and carries one canonical tag: the mapping itself,
		// at the address that answers 200 and not at one that WordPress redirects.
		let response = await front.goto( '/kklpm-e2e-promo/' );
		expect( response.status() ).toBe( 200 );
		expect( new URL( front.url() ).pathname ).toBe( '/kklpm-e2e-promo/' );
		await expect( routed ).toBeVisible();
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveCount( 1 );
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', MAPPED_CANONICAL( baseURL, 'promo' ) );
		const canonicalAnswer = await front.request.get( MAPPED_CANONICAL( baseURL, 'promo' ), { maxRedirects: 0 } );
		expect( canonicalAnswer.status() ).toBe( 200 );

		// The page visited at its own address points to the canonical mapping.
		await front.goto( landing.url );
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveCount( 1 );
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', MAPPED_CANONICAL( baseURL, 'promo' ) );

		// Edit: the new path answers, the old one does not.
		await row( '/kklpm-e2e-promo' ).getByRole( 'link', { name: 'Edit mapping', exact: true } ).click();
		await page.getByLabel( 'Value' ).fill( '/kklpm-e2e-offer' );
		await page.getByRole( 'button', { name: 'Update Mapping' } ).click();
		await expect( page.getByText( 'Mapping /kklpm-e2e-offer updated.' ) ).toBeVisible();
		response = await front.goto( '/kklpm-e2e-promo/' );
		expect( response.status() ).toBe( 404 );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 200 );
		await expect( routed ).toBeVisible();

		// Disable and enable.
		await row( '/kklpm-e2e-offer' ).getByRole( 'link', { name: 'Disable' } ).click();
		await expect( page.getByText( 'Mapping /kklpm-e2e-offer disabled.' ) ).toBeVisible();
		await expect( row( '/kklpm-e2e-offer' ) ).toContainText( 'Inactive' );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 404 );

		await row( '/kklpm-e2e-offer' ).getByRole( 'link', { name: 'Enable' } ).click();
		await expect( row( '/kklpm-e2e-offer' ) ).toContainText( 'Active' );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 200 );

		// Opening the confirmation and cancelling must preserve the live mapping.
		await row( '/kklpm-e2e-offer' ).getByRole( 'link', { name: 'Delete' } ).click();
		await expect( page.locator( '#kklpm-delete-confirmation' ) ).toBeVisible();
		await expect( page.getByText( '/kklpm-e2e-offer', { exact: true } ) ).toBeVisible();
		await expect( page.getByText( landing.title, { exact: false } ) ).toBeVisible();
		await page.getByRole( 'link', { name: 'Cancel', exact: true } ).click();
		await expect( row( '/kklpm-e2e-offer' ) ).toContainText( 'Active' );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 200 );

		// Only the confirmed POST deletes the mapping.
		await row( '/kklpm-e2e-offer' ).getByRole( 'link', { name: 'Delete' } ).click();
		await page.getByRole( 'button', { name: 'Delete mapping', exact: true } ).click();
		await expect( page.getByText( 'Mapping deleted.' ) ).toBeVisible();
		await expect( row( '/kklpm-e2e-offer' ) ).toHaveCount( 0 );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 404 );

		// Without mappings the page keeps its own address as canonical.
		await front.goto( landing.url );
		await expect( routed ).toBeVisible();
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', landing.url );
	} finally {
		await visitor.close();
	}
} );

test.describe( 'requests the router does not own', () => {
	test.use( { storageState: ANONYMOUS } );

	test( 'keep the canonical, the redirects and the 404 of WordPress', async ( { page } ) => {
		const landing = createPage( 'router-mapped', { enabled: true, html: '<main><h1>KKLPM E2E mapped</h1></main>' } );
		const other = createPage( 'router-other', { title: 'KKLPM E2E unrelated page' } );
		createMapping( { type: 'subpath', value: '/kklpm-e2e-mapped', page_id: landing.id, is_canonical: true } );

		// An unrelated page keeps its own canonical and its theme.
		let response = await page.goto( other.url );
		expect( response.status() ).toBe( 200 );
		await expect( page.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', other.url );
		await expect( page.getByText( 'Theme content of ' + other.slug ) ).toBeVisible();

		// The native redirect from the plain link to the pretty permalink still happens.
		await page.goto( '/?page_id=' + other.id );
		expect( page.url() ).toBe( other.url );

		// An unmapped path is a normal 404 of the theme.
		response = await page.goto( '/kklpm-e2e-unmapped/' );
		expect( response.status() ).toBe( 404 );
		await expect( page.getByRole( 'heading', { name: 'KKLPM E2E mapped' } ) ).toHaveCount( 0 );
	} );
} );
