import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { mailCalls, mailLogger, runDueCron, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no email (QUALITY §3, SPEC §13 "No outside connections", STANDARDS §1): the plugin
// names no wp_mail() call, so any mail it causes is a break. The test-only mu-plugin
// tests/e2e/fixtures/mail-logger.php logs every wp_mail() call (subject, recipients, call stack) and
// sends nothing. The flows: activation and the main flow, the print request, the calibration page,
// the offsets save and the "Keep print settings" box, and the due cron events. Any call fails the
// spec, ours or not: none of these flows makes core send mail.
const SCREEN = 'admin.php';
const SCREEN_QUERY = 'page=perflabels';
const SKUS = [ 'NO-EMAIL-ONE', 'NO-EMAIL-TWO' ];
const KEEP_LABEL = 'Keep print settings when the plugin is deleted';
const NO_MAIL = 'wp_mail() calls SPEC does not name (SPEC §13)';

async function createProducts( requestUtils: RequestUtils ): Promise< number[] > {
	const ids: number[] = [];
	for ( const sku of SKUS ) {
		const found = ( await requestUtils.rest( { method: 'GET', path: '/wc/v3/products', params: { sku, status: 'any' } } ) ) as { id: number }[];
		for ( const product of found ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ product.id }`, params: { force: true } } );
		}
		const product = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: `No email ${ sku }`, type: 'simple', regular_price: '2.00', sku },
		} );
		ids.push( ( product as { id: number } ).id );
	}
	return ids;
}

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	let ids: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		mailLogger( 'on' );
		await setPluginStatus( requestUtils, 'active' );
		ids = await createProducts( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( 'option delete perflabels_offsets perflabels_keep_data' );
		for ( const id of ids ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ id }`, params: { force: true } } );
		}
		await requestUtils.deleteAllPages();
		mailLogger( 'off' );
	} );

	test( 'activation, the main flow and due cron send no mail', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		mailCalls();

		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		runDueCron();

		expect( mailCalls(), NO_MAIL ).toEqual( [] );
	} );

	test( 'the print request and the calibration page send no mail', async ( { admin, page } ) => {
		mailCalls();
		await admin.visitAdminPage( SCREEN, `${ SCREEN_QUERY }&ids=${ ids.join( ',' ) }` );
		const [ tab ] = await Promise.all( [
			page.context().waitForEvent( 'page' ),
			page.getByRole( 'button', { name: 'Print labels' } ).click(),
		] );
		await tab.waitForLoadState();
		await expect( tab.locator( '.perflabels-cell' ) ).toHaveCount( 2 );
		await tab.close();

		const href = await page.getByRole( 'link', { name: 'Calibration page' } ).getAttribute( 'href' );
		const response = await page.goto( href as string );
		expect( response?.status(), 'the calibration page loads' ).toBe( 200 );

		expect( mailCalls(), NO_MAIL ).toEqual( [] );
	} );

	test( 'saving the offsets and the "Keep data" box send no mail', async ( { admin, page } ) => {
		mailCalls();
		// The save redirects to the picker without its ids, so the offsets block is shown again only after a visit with them.
		const picker = `${ SCREEN_QUERY }&ids=${ ids.join( ',' ) }`;
		const save = async () => Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Save offsets' } ).click() ] );

		await admin.visitAdminPage( SCREEN, picker );
		await page.locator( '.perflabels-offsets input[name="x"]' ).fill( '1.5' );
		await save();

		await admin.visitAdminPage( SCREEN, picker );
		await page.getByLabel( KEEP_LABEL ).check();
		await save();

		await admin.visitAdminPage( SCREEN, picker );
		await page.getByLabel( KEEP_LABEL ).uncheck();
		await save();

		expect( mailCalls(), NO_MAIL ).toEqual( [] );
	} );
} );
