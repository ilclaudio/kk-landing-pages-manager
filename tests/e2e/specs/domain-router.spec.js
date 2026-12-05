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
 * @package LandingPageManager
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, createMapping, cleanupFixtures } = require( '../support/wp' );
const { ANONYMOUS } = require( '../support/editor' );

const SCREEN = '/wp-admin/options-general.php?page=kklpm-domain-router';

// Canonical of a subpath mapping, with or without the final slash (open issue, see the fixme test).
const MAPPED_CANONICAL = ( baseURL, name ) => new RegExp( '^' + ( baseURL + '/kklpm-e2e-' + name ).replace( /[.*+?^${}()|[\]\\/]/g, '\\$&' ) + '/?$' );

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
		// Create.
		await page.goto( SCREEN );
		await page.getByLabel( 'Type' ).selectOption( { label: 'Subpath' } );
		await page.getByLabel( 'Value' ).fill( '/kklpm-e2e-promo' );
		await page.getByLabel( 'Landing Page' ).selectOption( { label: landing.title } );
		await expect( page.getByLabel( 'Enable this mapping' ) ).toBeChecked();
		await page.getByLabel( 'Use this mapping as the canonical URL for its page' ).check();
		await page.getByRole( 'button', { name: 'Add Mapping' } ).click();
		await expect( page.getByText( 'Mapping created.' ) ).toBeVisible();
		await expect( row( '/kklpm-e2e-promo' ) ).toContainText( 'Active' );

		// The mapped URL serves the landing, keeps its address and carries one canonical tag: the mapping itself.
		// The form of the canonical (with or without the final slash) is an open issue: see the fixme test below.
		let response = await front.goto( '/kklpm-e2e-promo/' );
		expect( response.status() ).toBe( 200 );
		expect( new URL( front.url() ).pathname ).toBe( '/kklpm-e2e-promo/' );
		await expect( routed ).toBeVisible();
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveCount( 1 );
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', MAPPED_CANONICAL( baseURL, 'promo' ) );

		// The page visited at its own address points to the canonical mapping.
		await front.goto( landing.url );
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveCount( 1 );
		await expect( front.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', MAPPED_CANONICAL( baseURL, 'promo' ) );

		// Edit: the new path answers, the old one does not.
		await row( '/kklpm-e2e-promo' ).getByRole( 'link', { name: 'Edit' } ).click();
		await page.getByLabel( 'Value' ).fill( '/kklpm-e2e-offer' );
		await page.getByRole( 'button', { name: 'Update Mapping' } ).click();
		await expect( page.getByText( 'Mapping updated.' ) ).toBeVisible();
		response = await front.goto( '/kklpm-e2e-promo/' );
		expect( response.status() ).toBe( 404 );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 200 );
		await expect( routed ).toBeVisible();

		// Disable and enable.
		await row( '/kklpm-e2e-offer' ).getByRole( 'link', { name: 'Disable' } ).click();
		await expect( page.getByText( 'Mapping status updated.' ) ).toBeVisible();
		await expect( row( '/kklpm-e2e-offer' ) ).toContainText( 'Inactive' );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 404 );

		await row( '/kklpm-e2e-offer' ).getByRole( 'link', { name: 'Enable' } ).click();
		await expect( row( '/kklpm-e2e-offer' ) ).toContainText( 'Active' );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 200 );

		// Delete.
		await row( '/kklpm-e2e-offer' ).getByRole( 'link', { name: 'Delete' } ).click();
		await expect( page.getByText( 'Mapping deleted.' ) ).toBeVisible();
		await expect( row( '/kklpm-e2e-offer' ) ).toHaveCount( 0 );
		response = await front.goto( '/kklpm-e2e-offer/' );
		expect( response.status() ).toBe( 404 );

		// Without mappings the page keeps its own address as canonical.
		await front.goto( landing.url );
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

// Open issue found by this suite on 2026-12-05 (see the issue list): WordPress redirects a mapped subpath without
// the final slash to the slashed address (301, X-Redirect-By: WordPress), while the canonical tag names the address
// without the slash. The canonical must name the address that answers 200. Remove fixme once a fix is agreed.
test.describe( 'canonical of a subpath mapping', () => {
	test.use( { storageState: ANONYMOUS } );

	test.fixme( 'names the address that answers 200, not one that redirects', async ( { page, request } ) => {
		const landing = createPage( 'router-canonical', { enabled: true, html: '<main><h1>KKLPM E2E canonical</h1></main>' } );
		createMapping( { type: 'subpath', value: '/kklpm-e2e-canonical', page_id: landing.id, is_canonical: true } );

		await page.goto( '/kklpm-e2e-canonical/' );
		const canonical = await page.locator( 'link[rel="canonical"]' ).getAttribute( 'href' );
		const answer = await request.get( canonical, { maxRedirects: 0 } );
		expect( answer.status() ).toBe( 200 );
	} );
} );
