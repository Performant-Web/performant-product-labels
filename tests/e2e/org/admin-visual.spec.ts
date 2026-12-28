import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, visual (QUALITY §2, #79): screenshots of our screens, left-to-right and right-to-left.
// Baselines are made only by `bin/check --baselines` (visual-baselines.yml), never by hand.
//
// Right-to-left: no RTL locale ships in the dev image, so the test-only mu-plugin
// tests/e2e/fixtures/force-rtl.php sets the locale's text direction, as core's RTL Tester does. The
// spec copies it in for the RTL half and removes it in afterAll.
//
// Admin screens capture #wpbody-content only (core's menu and admin bar aren't ours); the calibration
// and print pages are standalone documents and capture the full page.
const SCREEN = 'admin.php';
const SCREEN_QUERY = 'page=perflabels';
const RTL_PLUGIN = 'wp-content/mu-plugins/perflabels-force-rtl.php';
const PRODUCTS = [
	{ sku: 'VIS-ONE', name: 'Visual Alpha', price: '4.50' },
	{ sku: 'VIS-TWO', name: 'מוצר בדיקה חזותי', price: '12.00' },
];
// Anything that differs per run: nonces and product IDs in links and hidden fields.
const maskFor = ( page: Page ) => [ page.locator( 'input[type="hidden"]' ), page.locator( 'a[href*="_wpnonce"]' ) ];

async function removeProductsWithSku( requestUtils: RequestUtils, sku: string ): Promise< void > {
	const found = ( await requestUtils.rest( { method: 'GET', path: '/wc/v3/products', params: { sku, status: 'any' } } ) ) as { id: number }[];
	for ( const product of found ) {
		await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ product.id }`, params: { force: true } } );
	}
}

for ( const direction of [ 'ltr', 'rtl' ] as const ) {
	test.describe( `Org pain suite: visual, ${ direction }`, () => {
		let ids: number[] = [];

		test.beforeAll( async ( { requestUtils } ) => {
			await setPluginStatus( requestUtils, 'active' );
			if ( direction === 'rtl' ) {
				testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-product-labels/tests/e2e/fixtures/force-rtl.php ${ RTL_PLUGIN }` );
			}
			wpCli( `eval 'delete_option( "perflabels_offsets" );'` );
			ids = [];
			for ( const { sku, name, price } of PRODUCTS ) {
				await removeProductsWithSku( requestUtils, sku );
				const product = await requestUtils.rest( {
					method: 'POST',
					path: '/wc/v3/products',
					data: { name, type: 'simple', regular_price: price, sku },
				} );
				ids.push( ( product as { id: number } ).id );
			}
		} );

		test.afterAll( async ( { requestUtils } ) => {
			testsCli( `rm -f ${ RTL_PLUGIN }` );
			wpCli( `eval 'delete_option( "perflabels_offsets" );'` );
			for ( const id of ids ) {
				await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ id }`, params: { force: true } } );
			}
		} );

		test( 'the Print labels screen, empty', async ( { admin, page } ) => {
			await admin.visitAdminPage( SCREEN, SCREEN_QUERY );
			await expect( page.getByText( 'Pick products to print labels' ) ).toBeVisible();
			if ( direction === 'rtl' ) {
				await expect( page.locator( 'body' ) ).toHaveClass( /\brtl\b/ );
			} else {
				await expect( page.locator( 'body' ) ).not.toHaveClass( /\brtl\b/ );
			}

			await expect( page.locator( '#wpbody-content' ) ).toHaveScreenshot( `picker-empty-${ direction }.png`, {
				animations: 'disabled',
				mask: maskFor( page ),
			} );
		} );

		test( 'the Print labels screen, two picks with the offsets block', async ( { admin, page } ) => {
			await admin.visitAdminPage( SCREEN, `${ SCREEN_QUERY }&ids=${ ids.join( ',' ) }` );
			await expect( page.locator( 'input[name^="picks["]' ) ).toHaveCount( 2 );
			await expect( page.locator( '.perflabels-offsets' ) ).toBeVisible();

			await expect( page.locator( '#wpbody-content' ) ).toHaveScreenshot( `picker-picks-${ direction }.png`, {
				animations: 'disabled',
				mask: maskFor( page ),
			} );
		} );

		test( 'the calibration page', async ( { admin, page } ) => {
			await admin.visitAdminPage( SCREEN, `${ SCREEN_QUERY }&ids=${ ids.join( ',' ) }` );
			const href = await page.getByRole( 'link', { name: 'Calibration page' } ).getAttribute( 'href' );
			expect( href, 'the calibration link has a target' ).toBeTruthy();
			const response = await page.goto( href as string );
			expect( response?.status(), 'the calibration page loads' ).toBe( 200 );

			await expect( page ).toHaveScreenshot( `calibration-${ direction }.png`, { animations: 'disabled', fullPage: true } );
		} );

		test( 'the print page, 3 labels of one product', async ( { admin, page } ) => {
			await admin.visitAdminPage( SCREEN, `${ SCREEN_QUERY }&ids=${ ids[ 1 ] }` );
			await page.locator( 'input[name^="picks["]' ).fill( '3' );
			await expect( page.locator( 'input[name^="picks["]' ) ).toHaveValue( '3' );
			const [ tab ] = await Promise.all( [
				page.waitForEvent( 'popup', { timeout: 30000 } ),
				// Submit the form rather than click: with the forced right-to-left direction core's admin menu backdrop sits over the button, so a pointer click never lands.
				page.locator( 'form[target="_blank"]' ).evaluate( ( form: HTMLFormElement ) => form.requestSubmit() ),
			] );
			await tab.waitForLoadState();
			await expect( tab.locator( '.perflabels-cell' ) ).toHaveCount( 3 );

			await expect( tab ).toHaveScreenshot( `print-page-${ direction }.png`, { animations: 'disabled', fullPage: true } );
			await tab.close();
		} );
	} );
}
