/**
 * Subdomain and external mappings over HTTP: the browser asks for another host name and the web server of the
 * environment answers, so the router sees the real Host header of the request.
 *
 * Chromium resolves the test host names to 127.0.0.1 with a host resolver rule, without touching the hosts file
 * or the DNS of the machine. The port of the environment stays in the address (the router ignores the port of the
 * Host header). Not covered here: real DNS records, TLS certificates and SNI, and the configuration of a production
 * web server; they belong to the release checks.
 *
 * Already covered by integration tests (KKLPMDomainRouterModuleTest): matching of subdomain and external mappings
 * with a simulated Host header, inactive mappings, invalid targets. Added here: the whole HTTP path.
 *
 * @package LandingPageManager
 */

const { test, expect } = require( '@playwright/test' );
const { createPage, createMapping, cleanupFixtures } = require( '../support/wp' );
const { ANONYMOUS } = require( '../support/editor' );

const PORT = 8892;

test.use( {
	storageState: ANONYMOUS,
	launchOptions: { args: [ '--host-resolver-rules=MAP *.kklpm-e2e.test 127.0.0.1, MAP kklpm-e2e-external.test 127.0.0.1' ] },
} );

test.afterEach( () => {
	cleanupFixtures();
} );

test( 'a subdomain and an external domain serve their landing pages at their own address', async ( { page } ) => {
	const promo = createPage( 'host-subdomain', { enabled: true, html: '<main><h1>KKLPM E2E subdomain landing</h1></main>' } );
	const external = createPage( 'host-external', { enabled: true, html: '<main><h1>KKLPM E2E external landing</h1></main>' } );
	createMapping( { type: 'subdomain', value: 'promo.kklpm-e2e.test', page_id: promo.id, is_canonical: true } );
	createMapping( { type: 'external', value: 'kklpm-e2e-external.test', page_id: external.id } );

	let response = await page.goto( 'http://promo.kklpm-e2e.test:' + PORT + '/' );
	expect( response.status() ).toBe( 200 );
	expect( new URL( page.url() ).host ).toBe( 'promo.kklpm-e2e.test:' + PORT );
	await expect( page.getByRole( 'heading', { name: 'KKLPM E2E subdomain landing' } ) ).toBeVisible();
	await expect( page.locator( 'link[rel="canonical"]' ) ).toHaveCount( 1 );
	await expect( page.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', 'http://promo.kklpm-e2e.test/' );

	response = await page.goto( 'http://kklpm-e2e-external.test:' + PORT + '/' );
	expect( response.status() ).toBe( 200 );
	expect( new URL( page.url() ).host ).toBe( 'kklpm-e2e-external.test:' + PORT );
	await expect( page.getByRole( 'heading', { name: 'KKLPM E2E external landing' } ) ).toBeVisible();
} );
