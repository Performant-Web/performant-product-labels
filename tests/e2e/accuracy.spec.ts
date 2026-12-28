import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { testsCli, wpCli } from './utils/debug-log';

// Accuracy (QUALITY §9, SPEC §8 F1, F3, F4): a known shop state, then every value on the Print labels
// screen and the print page compared with WooCommerce's own values read in the same run (never our classes).

type Truth = { name: string; sku: string; stock: number | null; price: string };
type Created = { id: number };

const OPTIONS = [ 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax', 'woocommerce_tax_display_shop' ];
const SKU_PREFIX = 'ACC';
const MU_PLUGIN = 'wp-content/mu-plugins/perflabels-max-labels.php';

const squash = ( text: string ) => text.replace( /\s+/g, ' ' ).trim();

// WooCommerce's own values for these ids, in this order.
function readTruth( ids: number[] ): Truth[] {
	const php =
		'$out = array(); foreach ( array(' + ids.join( ',' ) + ') as $id ) { $p = wc_get_product( $id ); ' +
		'$out[] = array( "name" => $p->get_name(), "sku" => $p->get_sku(), ' +
		'"stock" => $p->managing_stock() ? (int) $p->get_stock_quantity() : null, ' +
		'"price" => html_entity_decode( wp_strip_all_tags( wc_price( wc_get_price_to_display( $p ) ) ) ) ); } ' +
		'echo wp_json_encode( $out );';
	return JSON.parse( wpCli( `eval '${ php }'` ).trim() );
}

async function openPrintPage( page: Page ): Promise< Page > {
	const [ tab ] = await Promise.all( [
		page.context().waitForEvent( 'page' ),
		page.getByRole( 'button', { name: 'Print labels' } ).click(),
	] );
	await tab.waitForLoadState();
	return tab;
}

test.describe( 'accuracy against WooCommerce', () => {
	const saved: Record< string, string > = {};
	const productIds: number[] = [];
	let taxId = 0;
	let rows: number[] = []; // simple managed, simple unmanaged, then the variations.

	test.beforeAll( async ( { requestUtils } ) => {
		for ( const name of OPTIONS ) {
			saved[ name ] = wpCli( `option get ${ name }` ).trim();
		}
		wpCli( 'option update woocommerce_calc_taxes yes' );
		wpCli( 'option update woocommerce_prices_include_tax no' );
		wpCli( 'option update woocommerce_tax_display_shop incl' );
		const tax = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/taxes',
			data: { rate: '10.0000', name: 'Accuracy VAT', class: 'standard', country: '', state: '' },
		} ) ) as Created;
		taxId = tax.id;

		const make = async ( data: Record< string, unknown > ) =>
			( ( await requestUtils.rest( { method: 'POST', path: '/wc/v3/products', data } ) ) as Created ).id;

		const managed = await make( { name: 'Acc managed', type: 'simple', regular_price: '12.50', sku: `${ SKU_PREFIX }-M`, manage_stock: true, stock_quantity: 4 } );
		const unmanaged = await make( { name: 'Acc unmanaged', type: 'simple', regular_price: '7.00', sku: `${ SKU_PREFIX }-U`, manage_stock: false } );
		const variable = await make( {
			name: 'Acc variable',
			type: 'variable',
			attributes: [ { name: 'Size', visible: true, variation: true, options: [ 'S', 'M', 'L' ] } ],
		} );
		productIds.push( managed, unmanaged, variable );

		const variations: number[] = [];
		const specs = [ [ 'S', '5.00', 2 ], [ 'M', '8.20', 3 ], [ 'L', '9.99', 1 ] ] as const;
		for ( const [ size, price, stock ] of specs ) {
			const v = ( await requestUtils.rest( {
				method: 'POST',
				path: `/wc/v3/products/${ variable }/variations`,
				data: {
					regular_price: price,
					sku: `${ SKU_PREFIX }-V${ size }`,
					manage_stock: true,
					stock_quantity: stock,
					attributes: [ { name: 'Size', option: size } ],
				},
			} ) ) as Created;
			variations.push( v.id );
		}
		rows = [ managed, unmanaged, ...variations ];
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of productIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ id }`, params: { force: true } } );
		}
		if ( taxId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/taxes/${ taxId }`, params: { force: true } } );
		}
		for ( const name of OPTIONS ) {
			wpCli( saved[ name ] === '' ? `option delete ${ name }` : `option update ${ name } ${ saved[ name ] }` );
		}
		testsCli( `rm -f ${ MU_PLUGIN }` );
	} );

	test( 'the screen and the print page show what WooCommerce shows', async ( { admin, page } ) => {
		const truth = readTruth( rows );
		expect( truth[ 0 ].stock ).toBe( 4 );
		expect( truth[ 1 ].stock ).toBeNull();

		await admin.visitAdminPage( 'admin.php', `page=perflabels&ids=${ productIds.join( ',' ) }` );
		const body = page.locator( 'table.widefat tbody tr' );
		await expect( body ).toHaveCount( truth.length );
		for ( let i = 0; i < truth.length; i++ ) {
			const cells = body.nth( i ).locator( 'td' );
			await expect( cells.nth( 0 ) ).toHaveText( truth[ i ].name );
			await expect( cells.nth( 1 ) ).toHaveText( truth[ i ].sku );
			await expect( cells.nth( 2 ) ).toHaveText( null === truth[ i ].stock ? '—' : String( truth[ i ].stock ) );
		}

		await page.getByLabel( 'Show price' ).check();
		await page.getByLabel( 'One label per unit in stock' ).check();
		const tab = await openPrintPage( page );
		const labels = tab.locator( '.perflabels-cell' );
		const expectedTotal = truth.reduce( ( sum, t ) => sum + ( t.stock ?? 1 ), 0 );
		await expect( labels ).toHaveCount( expectedTotal );

		for ( const t of truth ) {
			const mine = labels.filter( { has: tab.locator( '.perflabels-sku', { hasText: new RegExp( `^${ t.sku }$` ) } ) } );
			await expect( mine ).toHaveCount( t.stock ?? 1 );
			for ( let i = 0; i < ( t.stock ?? 1 ); i++ ) {
				const cell = mine.nth( i );
				expect( squash( await cell.locator( '.perflabels-name' ).innerText() ) ).toBe( squash( t.name ) );
				expect( squash( await cell.locator( '.perflabels-price' ).innerText() ) ).toBe( squash( t.price ) );
			}
		}
		await tab.close();

		// Back to the default of no price on the next screen.
		await page.getByLabel( 'Show price' ).uncheck();
		await ( await openPrintPage( page ) ).close();
	} );

	test( 'the cap prints 5 labels and the leftover line counts the rest', async ( { admin, page } ) => {
		const truth = readTruth( rows );
		const total = truth.reduce( ( sum, t ) => sum + ( t.stock ?? 1 ), 0 );
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-product-labels/tests/e2e/fixtures/max-labels.php ${ MU_PLUGIN }` );

		await admin.visitAdminPage( 'admin.php', `page=perflabels&ids=${ productIds.join( ',' ) }` );
		await page.getByLabel( 'One label per unit in stock' ).check();
		const tab = await openPrintPage( page );
		await expect( tab.locator( '.perflabels-cell' ) ).toHaveCount( 5 );
		await expect( tab.locator( '.perflabels-toolbar' ) ).toContainText(
			`5 of ${ total } labels are on this page. Print these, then print the remaining ${ total - 5 }`
		);
		await tab.close();
	} );
} );
