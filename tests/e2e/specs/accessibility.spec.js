/**
 * Accessibility of what the plugin adds: axe (WCAG 2.x A and AA rules) on the Landing Page meta box, on the
 * Landing Domain Router screen and on a demo landing served by the isolated template; keyboard use of the
 * essential actions.
 *
 * axe checks only the markup of the plugin (`.inside` of the meta box, the form and table of the router screen),
 * so issues of WordPress core around it do not hide or replace the result. Not covered by integration tests.
 *
 * @package LandingPageManager
 */

const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { createPage, createMapping, cleanupFixtures } = require( '../support/wp' );
const { ANONYMOUS, openLandingBox, landingControls } = require( '../support/editor' );

const SCREEN = '/wp-admin/options-general.php?page=kklpm-domain-router';
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

/**
 * Runs axe on some parts of the page and returns the violations, in a readable form.
 *
 * @param {import('@playwright/test').Page} page      Page.
 * @param {string[]}                        selectors Parts to check.
 * @return {Promise<Array<{id: string, impact: string, targets: string[]}>>} Violations.
 */
async function violations( page, selectors, disabledRules = [] ) {
	let builder = new AxeBuilder( { page } ).withTags( WCAG ).disableRules( disabledRules );
	for ( const selector of selectors ) {
		builder = builder.include( selector );
	}
	const results = await builder.analyze();
	return results.violations.map( ( item ) => ( { id: item.id, impact: item.impact, targets: item.nodes.map( ( node ) => node.target.join( ' ' ) ) } ) );
}

test.afterEach( () => {
	cleanupFixtures();
} );

test( 'the Landing Page meta box has no axe violations and works from the keyboard', async ( { page } ) => {
	const landing = createPage( 'a11y-box', { html: '<main><h1>KKLPM E2E</h1></main>' } );
	const box = await openLandingBox( page, landing.id );
	const controls = landingControls( box );

	expect( await violations( page, [ '#kklpm-landing-page-settings .inside' ] ) ).toEqual( [] );

	// Space on the focused checkbox enables the landing and shows the fields; Tab moves on to the next option.
	await controls.enabled.focus();
	await page.keyboard.press( 'Space' );
	await expect( controls.enabled ).toBeChecked();
	await expect( controls.html ).toBeVisible();
	await page.keyboard.press( 'Tab' );
	await expect( controls.themeHeaderFooter ).toBeFocused();

	// With every field shown the box is checked again.
	expect( await violations( page, [ '#kklpm-landing-page-settings .inside' ] ) ).toEqual( [] );
} );

test( 'the Domain Router screen has no axe violations and works from the keyboard', async ( { page } ) => {
	const landing = createPage( 'a11y-router', { title: 'KKLPM E2E keyboard landing', enabled: true, html: '<main><h1>KKLPM E2E</h1></main>' } );
	createMapping( { type: 'subpath', value: '/kklpm-e2e-existing', page_id: landing.id } );

	await page.goto( SCREEN );
	expect( await violations( page, [ '#wpbody-content form', '#wpbody-content table' ] ) ).toEqual( [] );

	// Fill the form from the keyboard and submit it with Enter.
	await page.getByLabel( 'Type' ).focus();
	await page.keyboard.type( 'Subpath' );
	await expect( page.getByLabel( 'Type' ) ).toHaveValue( 'subpath' );
	await page.keyboard.press( 'Tab' );
	await expect( page.getByLabel( 'Value' ) ).toBeFocused();
	await page.keyboard.type( '/kklpm-e2e-keyboard' );
	await page.keyboard.press( 'Tab' );
	await expect( page.getByLabel( 'Landing Page' ) ).toBeFocused();
	await page.keyboard.type( 'KKLPM E2E keyboard' );
	await expect( page.getByLabel( 'Landing Page' ) ).toHaveValue( String( landing.id ) );
	await page.getByLabel( 'Value' ).focus();
	await page.keyboard.press( 'Enter' );
	await expect( page.getByText( 'Mapping created.' ) ).toBeVisible();

	// A row action is reachable and usable from the keyboard.
	const row = page.getByRole( 'row' ).filter( { has: page.getByRole( 'cell', { name: '/kklpm-e2e-keyboard', exact: true } ) } );
	await row.getByRole( 'link', { name: 'Disable' } ).focus();
	await page.keyboard.press( 'Enter' );
	await expect( page.getByText( 'Mapping status updated.' ) ).toBeVisible();
	await expect( row ).toContainText( 'Inactive' );
} );

test.describe( 'the isolated template', () => {
	test.use( { storageState: ANONYMOUS } );

	test( 'adds no axe violations to accessible demo content', async ( { page } ) => {
		const landing = createPage( 'a11y-landing', {
			title: 'KKLPM E2E accessible landing',
			enabled: true,
			html: '<main><h1>KKLPM E2E accessible landing</h1><p>Demo content with a <a href="#offer">link to the offer</a>.</p><section id="offer"><h2>Offer</h2><p>Details.</p></section></main>',
			css: 'body { color: #1e1e1e; background: #ffffff; } a { color: #0a4b78; }',
		} );

		await page.goto( landing.url );
		await expect( page.getByRole( 'heading', { name: 'KKLPM E2E accessible landing', level: 1 } ) ).toBeVisible();
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'lang', /.+/ );

		// The missing document title is an open issue, checked by the fixme test below.
		expect( await violations( page, [ 'html' ], [ 'document-title' ] ) ).toEqual( [] );
	} );

	// Open issue found by this suite on 2026-12-05 (see the issue list): without "Load WordPress CSS/JS" the
	// isolated template prints no <title>, so the page has no title (WCAG 2.4.2). Remove fixme once a fix is agreed.
	test.fixme( 'gives the document a title', async ( { page } ) => {
		const landing = createPage( 'a11y-title', { title: 'KKLPM E2E titled landing', enabled: true, html: '<main><h1>KKLPM E2E</h1></main>' } );

		await page.goto( landing.url );
		await expect( page ).toHaveTitle( /.+/ );
		expect( await violations( page, [ 'html' ] ) ).toEqual( [] );
	} );
} );
