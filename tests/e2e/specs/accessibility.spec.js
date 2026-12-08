/**
 * Accessibility of what the plugin adds: axe (WCAG 2.x A and AA rules) on the Landing Page meta box, on the
 * Landing Domain Router screen and on a demo landing served by the isolated template; keyboard use of the
 * essential actions. The Landing Page box also checks that the WordPress CSS/JS option is disabled while the theme
 * header/footer is shown, which needs the meta box script.
 *
 * axe checks only the markup of the plugin (`.inside` of the meta box, the form and table of the router screen),
 * so issues of WordPress core around it do not hide or replace the result. Not covered by integration tests.
 *
 * @package KKLPM
 */

const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { createPage, createMapping, cleanupFixtures } = require( '../support/wp' );
const { ANONYMOUS, openLandingBox, landingControls, codeEditorOf } = require( '../support/editor' );

const SCREEN = '/wp-admin/options-general.php?page=kklpm-domain-router';
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

/**
 * Runs axe on some parts of the page and returns the violations, in a readable form.
 *
 * @param {import('@playwright/test').Page} page      Page.
 * @param {string[]}                        selectors Parts to check.
 * @return {Promise<Array<{id: string, impact: string, targets: string[]}>>} Violations.
 */
async function violations( page, selectors ) {
	let builder = new AxeBuilder( { page } ).withTags( WCAG );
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

	// Space on the focused checkbox enables the landing and shows the fields. Tab follows the visual order: the
	// button of the notice (the page has blocks), the button that opens the templates (the fields have code), then
	// the display options.
	await controls.enabled.focus();
	await page.keyboard.press( 'Space' );
	await expect( controls.enabled ).toBeChecked();
	await expect( codeEditorOf( controls.html ) ).toBeVisible();
	await page.keyboard.press( 'Tab' );
	await expect( box.getByRole( 'button', { name: 'Show block content' } ) ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await expect( box.getByRole( 'button', { name: 'Replace with a template…' } ) ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await expect( controls.themeHeaderFooter ).toBeFocused();

	// The meta box script disables "Load WordPress CSS/JS" while the theme header/footer is shown (the output of
	// each option is covered by integration tests).
	await expect( controls.wpAssets ).toBeEnabled();
	await page.keyboard.press( 'Space' );
	await expect( controls.themeHeaderFooter ).toBeChecked();
	await expect( controls.wpAssets ).toBeDisabled();

	// With every field shown, the WordPress CSS/JS option disabled included, the box is checked again.
	expect( await violations( page, [ '#kklpm-landing-page-settings .inside' ] ) ).toEqual( [] );
} );

test( 'the Domain Router screen has no axe violations and works from the keyboard', async ( { page } ) => {
	const landing = createPage( 'a11y-router', { title: 'KKLPM E2E keyboard landing', enabled: true, html: '<main><h1>KKLPM E2E</h1></main>' } );
	createMapping( { type: 'subpath', value: '/kklpm-e2e-existing', page_id: landing.id } );
	const draft = createPage( 'a11y-draft', { status: 'draft', title: 'KKLPM E2E unpublished landing', enabled: true } );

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
	await expect( page.getByText( 'Mapping /kklpm-e2e-keyboard created.' ) ).toBeVisible();

	// A row action is reachable and usable from the keyboard; Disable asks for a confirmation first.
	const row = page.getByRole( 'row' ).filter( { has: page.getByRole( 'cell', { name: '/kklpm-e2e-keyboard', exact: true } ) } );
	const confirmations = [];
	page.once( 'dialog', ( dialog ) => {
		confirmations.push( dialog.message() );
		dialog.dismiss();
	} );
	await row.getByRole( 'link', { name: 'Disable' } ).focus();
	await page.keyboard.press( 'Enter' );
	await expect.poll( () => confirmations ).toEqual( [ 'Disable mapping /kklpm-e2e-keyboard? The landing page will stop responding at this address.' ] );
	await expect( row.locator( '.kklpm-badge--active' ) ).toHaveText( 'Active' );
	page.once( 'dialog', ( dialog ) => dialog.accept() );
	await page.keyboard.press( 'Enter' );
	await expect( page.getByText( 'Mapping /kklpm-e2e-keyboard disabled.' ) ).toBeVisible();
	await expect( row ).toContainText( 'Inactive' );

	// The dimmed inactive row and the status badges keep enough contrast.
	expect( await violations( page, [ '#wpbody-content table' ] ) ).toEqual( [] );

	// Choosing an unpublished page shows a warning tied to the select; a published page hides it again.
	const pageField = page.getByLabel( 'Landing Page' );
	const warning = page.locator( '#kklpm-page-status-warning' );
	await expect( pageField.locator( 'option', { hasText: draft.title + ' (Draft)' } ) ).toHaveAttribute( 'data-public', '0' );
	await expect( warning ).toBeHidden();
	await pageField.selectOption( String( draft.id ) );
	await expect( warning ).toBeVisible();
	await expect( pageField ).toHaveAttribute( 'aria-describedby', 'kklpm-page-status-warning' );
	expect( await violations( page, [ '#wpbody-content form' ] ) ).toEqual( [] );
	await pageField.selectOption( String( landing.id ) );
	await expect( warning ).toBeHidden();
	await expect( pageField ).not.toHaveAttribute( 'aria-describedby', /kklpm-page-status-warning/ );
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
		await expect( page ).toHaveTitle( /KKLPM E2E accessible landing/ );

		expect( await violations( page, [ 'html' ] ) ).toEqual( [] );
	} );
} );
