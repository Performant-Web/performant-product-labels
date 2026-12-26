import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// The Print labels screen's main flow (SPEC §8 F1, §12): empty state, search a SKU, add, count 3, print.
test( 'pick a product by SKU, set 3 labels and print', async ( { admin, page, requestUtils } ) => {
	const sku = `FLOW-${ Date.now() }`;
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
} );
