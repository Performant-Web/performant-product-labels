import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, accessibility (QUALITY §3, SPEC §6 F2, CORE C3, #78): axe-core on each of our screens,
// failing on any violation of impact serious or critical. Moderate and minor ones are attached to the
// test's report, not failed on.
//
// axe-core is injected from node_modules (the dev image's copy, which CI's dev-check uses too), not
// through @axe-core/playwright: the image doesn't have that wrapper, and calling axe.run() ourselves is
// all the wrapper would do here.
//
// The admin screens check #wpbody-content, without WordPress core's chrome around it (admin bar, admin
// menu, footer), which isn't ours to fix. The calibration and print pages are standalone documents
// with no core chrome, so they check the whole document.
const SCREEN = 'admin.php';
const SCREEN_QUERY = 'page=perflabels';
const AXE = require.resolve( 'axe-core/axe.min.js' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const FAIL_ON = [ 'serious', 'critical' ];
const ADMIN_SCREEN = [ '#wpbody-content' ];
const WHOLE_DOCUMENT = [ 'html' ];
const SKUS = [ 'A11Y-ONE', 'A11Y-TWO' ];
const CLAMPED = 'Offsets saved, limited to 10 mm either way.';

type Violation = { id: string; impact: string | null; help: string; nodes: string[] };

async function axeViolations( page: Page, include: string[] ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate( async ( { tags, selectors } ) => {
		// @ts-expect-error axe is the global the injected script defines.
		const results = await window.axe.run( { include: selectors.map( ( s: string ) => [ s ] ) }, { runOnly: { type: 'tag', values: tags } } );
		return results.violations.map( ( v: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] } ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: v.nodes.map( ( node ) => node.target.join( ' ' ) ),
		} ) );
	}, { tags: TAGS, selectors: include } );
}

async function expectAccessible( page: Page, name: string, include: string[] = ADMIN_SCREEN ): Promise< void > {
	const violations = await axeViolations( page, include );
	await test.info().attach( `axe-${ name }`, { body: JSON.stringify( violations, null, '\t' ), contentType: 'application/json' } );
	const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
	expect( blocking, `serious or critical axe violations on ${ name }` ).toEqual( [] );
}

// Deletes leftovers from an aborted earlier run, so the SKUs are free before the create.
async function removeProductsWithSku( requestUtils: RequestUtils, sku: string ): Promise< void > {
	const found = ( await requestUtils.rest( {
		method: 'GET',
		path: '/wc/v3/products',
		params: { sku, status: 'any' },
	} ) ) as { id: number }[];
	for ( const product of found ) {
		await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ product.id }`, params: { force: true } } );
	}
}

test.describe( 'Org pain suite: accessibility', () => {
	let ids: number[] = [];

	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( `eval 'delete_option( "perflabels_offsets" );'` );
		ids = [];
		for ( const sku of SKUS ) {
			await removeProductsWithSku( requestUtils, sku );
			const product = await requestUtils.rest( {
				method: 'POST',
				path: '/wc/v3/products',
				data: { name: `A11y ${ sku }`, type: 'simple', regular_price: '2.00', sku },
			} );
			ids.push( ( product as { id: number } ).id );
		}
	} );

	test.afterEach( async ( { requestUtils } ) => {
		wpCli( `eval 'delete_option( "perflabels_offsets" );'` );
		for ( const id of ids ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ id }`, params: { force: true } } );
		}
	} );

	test( 'the Print labels screen, empty', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN, SCREEN_QUERY );
		await expect( page.getByText( 'Pick products to print labels' ) ).toBeVisible();

		await expectAccessible( page, 'picker-empty' );
	} );

	test( 'the Print labels screen, two picks with the options and offsets block', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN, `${ SCREEN_QUERY }&ids=${ ids.join( ',' ) }` );
		await expect( page.locator( 'input[name^="picks["]' ) ).toHaveCount( 2 );
		await expect( page.locator( '.perflabels-offsets' ) ).toBeVisible();

		await expectAccessible( page, 'picker-with-picks' );
	} );

	test( 'the Print labels screen, after an offset saved past 10 mm', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN, `${ SCREEN_QUERY }&ids=${ ids.join( ',' ) }` );
		// The inputs stop a 15 in the browser (min/max 10 mm). Skip that check so the request reaches the server, whose clamp is what this state shows.
		await page.locator( '.perflabels-offsets form' ).evaluate( ( form: HTMLFormElement ) => {
			form.noValidate = true;
		} );
		await page.locator( '.perflabels-offsets input[name="x"]' ).fill( '15' );
		await page.getByRole( 'button', { name: 'Save offsets' } ).click();
		await expect( page.locator( '.notice', { hasText: CLAMPED } ) ).toBeVisible();

		await expectAccessible( page, 'picker-after-clamped-save' );
	} );

	test( 'the calibration page', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN, `${ SCREEN_QUERY }&ids=${ ids.join( ',' ) }` );
		const href = await page.getByRole( 'link', { name: 'Calibration page' } ).getAttribute( 'href' );
		expect( href, 'the calibration link has a target' ).toBeTruthy();
		const response = await page.goto( href as string );
		expect( response?.status(), 'the calibration page loads' ).toBe( 200 );

		await expectAccessible( page, 'calibration-page', WHOLE_DOCUMENT );
	} );

	test( 'the print page', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN, `${ SCREEN_QUERY }&ids=${ ids.join( ',' ) }` );
		const [ tab ] = await Promise.all( [
			page.context().waitForEvent( 'page' ),
			page.getByRole( 'button', { name: 'Print labels' } ).click(),
		] );
		await tab.waitForLoadState();
		await expect( tab.locator( '.perflabels-cell' ) ).toHaveCount( 2 );

		await expectAccessible( tab, 'print-page', WHOLE_DOCUMENT );
		await tab.close();
	} );
} );
