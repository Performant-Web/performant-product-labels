import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, siteLanguage, testsCli } from '../utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, text domain (QUALITY §3, #80): in a non-English locale, WordPress 6.7+ logs a notice
// when a plugin's text domain loads before `init`. The plugin has no translation file in the repo, so
// the spec brings a test-only German one (tests/e2e/fixtures/, "Print labels" → "Etiketten drucken"),
// which makes WordPress load the domain just in time. Our screen's heading must then be translated,
// and the log must hold no early-load notice for our domain.
const LOCALE = 'de_DE';
const ENGLISH = 'en_US';
const HEADING = 'Etiketten drucken';
const FIXTURE = 'wp-content/plugins/performant-product-labels/tests/e2e/fixtures/performant-product-labels-de_DE.l10n.php';
const PLUGIN_TRANSLATION = 'wp-content/languages/plugins/performant-product-labels-de_DE.l10n.php';
// Core's own German file, a stand-in (as the Activity Log pilot does) so the tests site counts de_DE as installed.
const CORE_STAND_IN = 'wp-content/languages/de_DE.l10n.php';
const EARLY_LOAD = /triggered too early/;
const PRODUCTS = '/wp-admin/edit.php?post_type=product';

test.describe( 'Org pain suite: text domain', () => {
	test.beforeAll( () => {
		testsCli( `mkdir -p wp-content/languages/plugins && cp ${ FIXTURE } ${ PLUGIN_TRANSLATION } && cp ${ FIXTURE } ${ CORE_STAND_IN }` );
		siteLanguage( LOCALE );
	} );

	test.afterAll( () => {
		siteLanguage( ENGLISH );
		testsCli( `rm -f ${ PLUGIN_TRANSLATION } ${ CORE_STAND_IN }` );
	} );

	test( 'in de_DE: no early text-domain notice for our domain, and our screen heading is translated', async ( { page, browser, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();

		for ( const path of [ '/wp-admin/index.php', PRODUCTS, OUR_SCREEN as string ] ) {
			const response = await page.goto( path );
			expect( response?.status(), `${ path } loads` ).toBe( 200 );
		}
		const heading = await page.locator( '.wrap > h1' ).first().textContent();

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const visitor = await context.newPage();
		await visitor.goto( '/' );
		await context.close();

		const early = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => EARLY_LOAD.test( line ) && line.includes( 'performant-product-labels' ) );
		expect( early, 'no early text-domain notice for performant-product-labels in debug.log' ).toEqual( [] );
		expect( heading?.trim(), 'our screen heading is translated' ).toBe( HEADING );
	} );
} );
