import { test, expect, type TestInfo } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import path from 'path';

// A SKU per test run without the clock: worker and repeat indexes differ between concurrent or repeated runs.
function skuFor( testInfo: TestInfo, prefix: string ): string {
	return `${ prefix }-w${ testInfo.workerIndex }-r${ testInfo.repeatEachIndex }`;
}

// Deletes every product with this SKU, including trashed ones, so an earlier aborted run cannot block the create.
async function removeProductsWithSku( requestUtils: RequestUtils, sku: string ): Promise< void > {
	const found = ( await requestUtils.rest( {
		method: 'GET',
		path: '/wc/v3/products',
		params: { sku, status: 'any' },
	} ) ) as { id: number }[];
	for ( const product of found ) {
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wc/v3/products/${ product.id }`,
			params: { force: true },
		} );
	}
}

// The main flow (SPEC §8 F1, §12): empty state, search a SKU, add, count 3, print.
test( 'pick a product by SKU, set 3 labels and print', async ( { admin, page, requestUtils }, testInfo ) => {
	const sku = skuFor( testInfo, 'FLOW' );
	await removeProductsWithSku( requestUtils, sku );

	try {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Flow product', type: 'simple', regular_price: '4.50', sku },
		} );

		await admin.visitAdminPage( 'admin.php', 'page=perflabels' );
		await expect( page.getByText( 'Pick products to print labels' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Print labels' } ) ).toHaveCount( 0 );

		await page.getByLabel( 'Find products by name or SKU' ).fill( sku );
		await page.getByRole( 'button', { name: 'Search' } ).click();
		await page.getByRole( 'link', { name: 'Add', exact: true } ).click();
		await page.locator( 'input[name^="picks["]' ).fill( '3' );

		const [ tab ] = await Promise.all( [
			page.context().waitForEvent( 'page' ),
			page.getByRole( 'button', { name: 'Print labels' } ).click(),
		] );
		await tab.waitForLoadState();
		const cells = tab.locator( '.perflabels-cell' );
		await expect( cells ).toHaveCount( 3 );
		for ( let i = 0; i < 3; i++ ) {
			await expect( cells.nth( i ) ).toContainText( sku );
			await expect( cells.nth( i ).locator( 'svg' ) ).toHaveCount( 1 );
		}
	} finally {
		await removeProductsWithSku( requestUtils, sku );
	}

	const left = ( await requestUtils.rest( {
		method: 'GET',
		path: '/wc/v3/products',
		params: { sku, status: 'any' },
	} ) ) as unknown[];
	expect( left ).toEqual( [] );
} );

// F1 from the product list: select three products, apply "Print labels", the screen lists them with count 1 (SPEC §8 F1, #24).
test( 'select three products in the list and apply Print labels', async ( { admin, page, requestUtils }, testInfo ) => {
	const skus = [ 'BULK-A', 'BULK-B', 'BULK-C' ].map( ( s ) => skuFor( testInfo, s ) );
	for ( const sku of skus ) {
		await removeProductsWithSku( requestUtils, sku );
	}
	const ids: number[] = [];

	try {
		for ( const sku of skus ) {
			const product = await requestUtils.rest( {
				method: 'POST',
				path: '/wc/v3/products',
				data: { name: `Bulk ${ sku }`, type: 'simple', regular_price: '2.00', sku },
			} );
			ids.push( ( product as { id: number } ).id );
		}

		await admin.visitAdminPage( 'edit.php', 'post_type=product' );
		for ( const id of ids ) {
			await page.locator( `input[name="post[]"][value="${ id }"]` ).check();
		}
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'perflabels_print' );
		await page.locator( '#doaction' ).click();

		await expect( page ).toHaveURL( /page=perflabels/ );
		for ( const sku of skus ) {
			await expect( page.getByText( sku, { exact: false } ).first() ).toBeVisible();
		}
		const counts = page.locator( 'input[name^="picks["]' );
		await expect( counts ).toHaveCount( 3 );
		for ( let i = 0; i < 3; i++ ) {
			await expect( counts.nth( i ) ).toHaveValue( '1' );
		}
	} finally {
		for ( const id of ids ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wc/v3/products/${ id }`,
				params: { force: true },
			} );
		}
	}

	for ( const sku of skus ) {
		const left = ( await requestUtils.rest( {
			method: 'GET',
			path: '/wc/v3/products',
			params: { sku, status: 'any' },
		} ) ) as unknown[];
		expect( left ).toEqual( [] );
	}
} );

// Opens the print page from the picker's "Print labels" button; the page opens in a new tab.
async function openPrintPage( page: Page ): Promise< Page > {
	const [ tab ] = await Promise.all( [
		page.context().waitForEvent( 'page' ),
		page.getByRole( 'button', { name: 'Print labels' } ).click(),
	] );
	await tab.waitForLoadState();
	return tab;
}

// v0.2 (F7, F8, F9, SPEC §12): Code 39 on a 40 × 30 mm roll, then UPC-A on a 100 × 50 mm roll, from the picker's options.
test( 'print Code 39, UPC-A and a new roll size', async ( { admin, page, requestUtils } ) => {
	const products = [
		{ name: 'Code 39 product', sku: 'PL-CODE39' },
		{ name: 'Lowercase product', sku: 'pl-lower' },
		{ name: 'UPC product', sku: '036000291452' },
	];
	for ( const { sku } of products ) {
		await removeProductsWithSku( requestUtils, sku );
	}
	const ids: number[] = [];

	try {
		for ( const { name, sku } of products ) {
			const product = await requestUtils.rest( {
				method: 'POST',
				path: '/wc/v3/products',
				data: { name, type: 'simple', regular_price: '2.00', sku },
			} );
			ids.push( ( product as { id: number } ).id );
		}

		await admin.visitAdminPage( 'edit.php', 'post_type=product' );
		for ( const id of ids ) {
			await page.locator( `input[name="post[]"][value="${ id }"]` ).check();
		}
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'perflabels_print' );
		await page.locator( '#doaction' ).click();
		await expect( page ).toHaveURL( /page=perflabels/ );

		// Step 1: Code 39 on the 40 × 30 mm roll. The lowercase SKU cannot be Code 39 without the capitals box.
		await page.locator( 'select[name="layout"]' ).selectOption( 'roll-40x30' );
		await page.getByRole( 'radio', { name: 'Code 39', exact: true } ).check();
		const code39Tab = await openPrintPage( page );
		const code39Cells = code39Tab.locator( '.perflabels-cell' );
		await expect( code39Cells ).toHaveCount( 3 );
		await expect( code39Cells.filter( { hasText: 'Code 39 product' } ).locator( 'svg' ) ).toHaveCount( 1 );
		const lower = code39Cells.filter( { hasText: 'Lowercase product' } );
		await expect( lower ).toContainText( 'Barcode not possible: SKU has characters Code 39 cannot hold' );
		await expect( lower.locator( 'svg' ) ).toHaveCount( 0 );
		await code39Tab.close();

		// Step 2: UPC-A on the 100 × 50 mm roll; the UPC label has an SVG and the page size is 100 mm × 50 mm.
		await page.locator( 'select[name="layout"]' ).selectOption( 'roll-100x50' );
		await page.getByRole( 'radio', { name: 'UPC-A', exact: true } ).check();
		const upcTab = await openPrintPage( page );
		await expect( upcTab.locator( '.perflabels-cell' ).filter( { hasText: 'UPC product' } ).locator( 'svg' ) ).toHaveCount( 1 );

		// Step 3: the @page size comes from the print page's own style, not from a screenshot.
		const css = ( await upcTab.locator( 'style' ).allTextContents() ).join( '\n' );
		expect( css ).toMatch( /@page\s*\{\s*size:\s*100(\.0+)?mm\s+50(\.0+)?mm/ );
		await upcTab.close();

		// Step 4: GS1-128 from the UPC product's SKU (a GTIN-12): bars and the (01) line.
		await page.getByRole( 'radio', { name: 'GS1-128', exact: true } ).check();
		const gs1Tab = await openPrintPage( page );
		const gs1Cell = gs1Tab.locator( '.perflabels-cell' ).filter( { hasText: 'UPC product' } );
		await expect( gs1Cell.locator( 'svg' ) ).toHaveCount( 1 );
		await expect( gs1Cell ).toContainText( '(01) 00036000291452' );
		await gs1Tab.close();
	} finally {
		// Each print saves the user's preferences, so the defaults go back before the next test opens the picker.
		if ( page.url().includes( 'page=perflabels' ) ) {
			await page.locator( 'select[name="layout"]' ).selectOption( 'a4-3x8' );
			await page.getByRole( 'radio', { name: 'Code 128', exact: true } ).check();
			const restoreTab = await openPrintPage( page );
			await restoreTab.close();
		}
		for ( const id of ids ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wc/v3/products/${ id }`,
				params: { force: true },
			} );
		}
	}

	for ( const { sku } of products ) {
		const left = ( await requestUtils.rest( {
			method: 'GET',
			path: '/wc/v3/products',
			params: { sku, status: 'any' },
		} ) ) as unknown[];
		expect( left ).toEqual( [] );
	}
} );

// v0.3 (SPEC §12): add a 70 × 40 mm custom sheet size, print with it, delete it.
test( 'add a custom sheet size, print with it and delete it', async ( { admin, page, requestUtils }, testInfo ) => {
	const sku = skuFor( testInfo, 'CUSTOM' );
	await removeProductsWithSku( requestUtils, sku );
	let id = 0;

	try {
		const product = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Custom size product', type: 'simple', regular_price: '2.00', sku },
		} );
		id = ( product as { id: number } ).id;

		await admin.visitAdminPage( 'admin.php', `page=perflabels&ids=${ id }` );
		await page.getByText( 'Custom sheet sizes', { exact: true } ).click();
		const fill = async ( label: string, value: string ) => page.getByLabel( label, { exact: true } ).fill( value );
		await fill( 'Name', 'E2E tag 70x40' );
		for ( const [ label, value ] of [
			[ 'Page width mm', '70' ], [ 'Page height mm', '40' ], [ 'Columns', '1' ], [ 'Rows', '1' ],
			[ 'Label width mm', '70' ], [ 'Label height mm', '40' ], [ 'Top margin mm', '0' ], [ 'Left margin mm', '0' ],
			[ 'Horizontal gap mm', '0' ], [ 'Vertical gap mm', '0' ],
		] ) {
			await fill( label, value );
		}
		await page.getByRole( 'button', { name: 'Add sheet size' } ).click();
		await expect( page.getByText( 'Sheet size saved. It is in the Layout list.' ) ).toBeVisible();

		await page.goto( `/wp-admin/admin.php?page=perflabels&ids=${ id }` );
		const value = await page.locator( 'select[name="layout"] option', { hasText: 'E2E tag 70x40' } ).getAttribute( 'value' );
		await page.locator( 'select[name="layout"]' ).selectOption( value as string );
		const tab = await openPrintPage( page );
		const css = ( await tab.locator( 'style' ).allTextContents() ).join( '\n' );
		expect( css ).toContain( '@page' );
		expect( css ).toMatch( /size:\s*70\.00mm\s+40\.00mm/ );
		await tab.close();

		await page.getByText( 'Custom sheet sizes', { exact: true } ).click();
		await page.getByRole( 'button', { name: 'Delete' } ).click();
		await expect( page.getByText( 'Sheet size deleted.' ) ).toBeVisible();
		await expect( page.locator( 'select[name="layout"] option', { hasText: 'E2E tag 70x40' } ) ).toHaveCount( 0 );
	} finally {
		await removeProductsWithSku( requestUtils, sku );
	}
} );

// The layout's image is drawn in the first cell and loads from this site (SPEC §7 v0.3, #99).
test( 'print with an image chosen for the layout', async ( { admin, page, requestUtils }, testInfo ) => {
	const sku = skuFor( testInfo, 'LOGO' );
	await removeProductsWithSku( requestUtils, sku );
	const media = await requestUtils.uploadMedia( path.resolve( __dirname, 'fixtures/logo.png' ) );

	let productId = 0;
	try {
		const product = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: 'Logo product', type: 'simple', regular_price: '4.50', sku },
		} ) ) as { id: number };
		productId = product.id;

		// The image form shows with a pick list; saving it redirects, so pick again by id afterwards.
		await admin.visitAdminPage( 'admin.php', `page=perflabels&ids=${ product.id }` );
		// The media modal's script fills the ID and submits; do the same without the modal.
		await page.locator( '#perflabels-logo-id' ).evaluate( ( field: HTMLInputElement, id: string ) => {
			field.value = id;
			field.form?.submit();
		}, String( media.id ) );
		await page.waitForURL( /perflabels_notice=logo_saved/ );

		await admin.visitAdminPage( 'admin.php', `page=perflabels&ids=${ product.id }` );

		const [ tab ] = await Promise.all( [
			page.context().waitForEvent( 'page' ),
			page.getByRole( 'button', { name: 'Print labels' } ).click(),
		] );
		await tab.waitForLoadState( 'load' );
		const image = tab.locator( '.perflabels-cell' ).first().locator( '.perflabels-logo img' );
		await expect( image ).toHaveCount( 1 );
		expect( await image.evaluate( ( img: HTMLImageElement ) => img.naturalWidth ) ).toBeGreaterThan( 0 );
	} finally {
		await admin.visitAdminPage( 'admin.php', `page=perflabels&ids=${ productId }` );
		const remove = page.getByRole( 'button', { name: 'Remove image' } );
		if ( await remove.count() ) {
			await remove.click();
		}
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/media/${ media.id }`, params: { force: true } } );
		await removeProductsWithSku( requestUtils, sku );
	}
} );
