/**
 * Integration tests cover address equivalence, canonical safety and repository locking.
 * This browser test covers the actual redirect, retained form and corrective row actions.
 *
 * @package KKLPM
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, createMapping } = require( '../support/wp' );

const SCREEN = '/wp-admin/options-general.php?page=kklpm-domain-router';

test( 'conflicting mappings retain the form and allow an inactive replacement', async ( { page } ) => {
	// Two fixture pages and a complete edit/create/toggle flow need more than the default minute on Windows.
	test.slow();
	const firstPage = createPage( 'conflict-first', { enabled: true, html: '<h1>KKLPM first conflict target</h1>' } );
	const nextPage = createPage( 'conflict-next', { enabled: true, html: '<h1>KKLPM replacement target</h1>' } );
	const first = createMapping( { type: 'subpath', value: '/kklpm-e2e-reserved', page_id: firstPage.id, active: true } );
	const editable = createMapping( { type: 'subpath', value: '/kklpm-e2e-editable', page_id: nextPage.id, active: true } );
	const row = ( value ) => page.getByRole( 'row' ).filter( { has: page.getByRole( 'cell', { name: value, exact: true } ) } );
	const error = page.locator( '.notice-error' );

	await page.goto( SCREEN );
	await row( '/kklpm-e2e-editable' ).getByRole( 'link', { name: 'Edit mapping', exact: true } ).click();
	await page.getByLabel( 'Value' ).fill( '/kklpm-e2e-reserved/' );
	await page.getByLabel( 'Use this mapping as the canonical URL for its page' ).check();
	await page.getByRole( 'button', { name: 'Update Mapping' } ).click();

	await expect( error ).toContainText( 'already handled by active mapping #' + first.id );
	await expect( error.getByRole( 'link', { name: 'Edit existing mapping' } ) ).toHaveAttribute( 'href', new RegExp( '[?&]edit=' + first.id + '(?:[&#]|$)' ) );
	await expect( page.getByRole( 'heading', { name: 'Edit Mapping', exact: true } ) ).toBeVisible();
	await expect( page.getByLabel( 'Value' ) ).toHaveValue( '/kklpm-e2e-reserved/' );
	await expect( page.getByLabel( 'Landing Page' ) ).toHaveValue( String( nextPage.id ) );
	await expect( page.getByLabel( 'Use this mapping as the canonical URL for its page' ) ).toBeChecked();
	await expect( page.locator( 'input[name="mapping_id"]' ) ).toHaveValue( String( editable.id ) );
	await expect( row( '/kklpm-e2e-editable' ) ).toContainText( nextPage.title );

	// Correct the edit without re-entering the other fields.
	await page.getByLabel( 'Value' ).fill( '/kklpm-e2e-corrected' );
	await page.getByRole( 'button', { name: 'Update Mapping' } ).click();
	await expect( page.getByText( 'Mapping /kklpm-e2e-corrected updated.', { exact: true } ) ).toBeVisible();
	await expect( row( '/kklpm-e2e-corrected' ) ).toContainText( nextPage.title );

	// Create at the same address: active is rejected, inactive is allowed with the same retained form.
	await page.getByLabel( 'Type' ).selectOption( 'subpath' );
	await page.getByLabel( 'Value' ).fill( '/kklpm-e2e-reserved' );
	await page.getByLabel( 'Landing Page' ).selectOption( String( nextPage.id ) );
	await page.getByRole( 'button', { name: 'Add Mapping' } ).click();
	await expect( error ).toContainText( 'already handled by active mapping #' + first.id );
	await expect( page.getByLabel( 'Value' ) ).toHaveValue( '/kklpm-e2e-reserved' );
	await page.getByLabel( 'Enable this mapping' ).uncheck();
	await page.getByRole( 'button', { name: 'Add Mapping' } ).click();
	await expect( page.getByText( 'Mapping /kklpm-e2e-reserved created.', { exact: true } ) ).toBeVisible();

	const replacement = row( '/kklpm-e2e-reserved' ).filter( { hasText: nextPage.title } );
	const original = row( '/kklpm-e2e-reserved' ).filter( { hasText: firstPage.title } );
	await expect( replacement ).toContainText( 'Inactive' );
	await replacement.getByRole( 'link', { name: 'Enable', exact: true } ).click();
	await expect( error ).toContainText( 'already handled by active mapping #' + first.id );
	await expect( replacement ).toContainText( 'Inactive' );
	// Disable asks for a confirmation in the browser.
	page.once( 'dialog', ( dialog ) => dialog.accept() );
	await original.getByRole( 'link', { name: 'Disable', exact: true } ).click();
	await replacement.getByRole( 'link', { name: 'Enable', exact: true } ).click();
	await expect( page.getByText( 'Mapping /kklpm-e2e-reserved enabled.', { exact: true } ) ).toBeVisible();
	await expect( replacement.getByRole( 'link', { name: 'Disable', exact: true } ) ).toBeVisible();
	const response = await page.request.get( '/kklpm-e2e-reserved/' );
	expect( response.status() ).toBe( 200 );
	expect( await response.text() ).toContain( '<h1>KKLPM replacement target</h1>' );
} );
