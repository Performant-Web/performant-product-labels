import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext, APIResponse } from '@playwright/test';
import { securityProbe, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { submitLoginForm } from '../utils/login';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. The PR that adds an entry point
// (a REST route, an admin-ajax or admin-post action) lists it here and adds its refusals: anonymous, a
// subscriber with their own valid nonce, and the administrator with a missing or wrong one.
// tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's own nonce for an
// action (`nonce_for`).
const REST: string[] = [];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [ 'admin_post_perflabels_calibration', 'admin_post_perflabels_layout_delete', 'admin_post_perflabels_layout_save', 'admin_post_perflabels_logo', 'admin_post_perflabels_offsets', 'admin_post_perflabels_print' ];

// The admin-post actions: how each is called, and what it would change or show.
const ACTIONS = [
	{ action: 'perflabels_calibration', method: 'GET' },
	{ action: 'perflabels_layout_delete', method: 'POST' },
	{ action: 'perflabels_layout_save', method: 'POST' },
	{ action: 'perflabels_logo', method: 'POST' },
	{ action: 'perflabels_offsets', method: 'POST' },
	{ action: 'perflabels_print', method: 'POST' },
] as const;
const SUBSCRIBER = 'perflabels_e2e_subscriber';
const SUBSCRIBER_PASSWORD = 'perflabels-e2e-subscriber-pass';
const WRONG_NONCE = '0000000000';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

async function send( context: APIRequestContext, action: string, method: 'GET' | 'POST', nonce: string | null ): Promise< APIResponse > {
	const fields: Record< string, string > = { action, layout: 'no-such-layout', x: '9', y: '9', 'picks[0]': '1' };
	if ( null !== nonce ) {
		fields._wpnonce = nonce;
	}
	if ( 'GET' === method ) {
		return context.get( '/wp-admin/admin-post.php', { params: fields, maxRedirects: 0 } );
	}
	return context.post( '/wp-admin/admin-post.php', { form: fields, maxRedirects: 0 } );
}

/** A refusal: nothing was saved (no redirect to our screen) and no label or calibration page was served. */
async function expectRefused( response: APIResponse, what: string ): Promise< void > {
	expect( [ 302, 303 ], `${ what } is not redirected as a success` ).not.toContain( response.status() );
	expect( await response.text(), `${ what } serves no sheet` ).not.toContain( '@page' );
}

async function nonceFor( context: APIRequestContext, action: string ): Promise< string > {
	const response = await context.get( '/wp-admin/admin-ajax.php', { params: { action: 'e2e_security_probe', nonce_for: action } } );
	expect( response.status(), 'the security probe answers' ).toBe( 200 );
	return ( ( await response.json() ) as Probe ).nonce;
}

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		wpCli( `user delete ${ SUBSCRIBER } --yes` );
		wpCli( `user create ${ SUBSCRIBER } ${ SUBSCRIBER }@example.test --role=subscriber --user_pass=${ SUBSCRIBER_PASSWORD }` );
	} );

	test.afterAll( () => {
		securityProbe( 'off' );
		wpCli( `user delete ${ SUBSCRIBER } --yes` );
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'refuse anonymous users, subscribers and a missing or wrong nonce, and change nothing', async ( { page, browser, playwright } ) => {
		const baseURL = test.info().project.use.baseURL;
		const anonymous = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );

		const subscriberBrowser = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		await submitLoginForm( await subscriberBrowser.newPage(), SUBSCRIBER, SUBSCRIBER_PASSWORD );
		const subscriber = subscriberBrowser.request;

		const before = wpCli( 'option get perflabels_offsets --format=json' );
		for ( const { action, method } of ACTIONS ) {
			// No admin_post_nopriv_* hook exists (the plugin adds none), so core answers a logged-out call with
			// wp_die( '', 400 ): wp-admin/admin-post.php, lines 46-47 in WordPress 7.2.
			const loggedOut = await send( anonymous, action, method, null );
			expect( loggedOut.status(), `${ action } as anonymous` ).toBe( 400 );
			await expectRefused( loggedOut, `${ action } as anonymous` );

			// A subscriber with a nonce that is valid for them: the capability check refuses.
			const own = await nonceFor( subscriber, action );
			const refused = await send( subscriber, action, method, own );
			expect( refused.status(), `${ action } as a subscriber with their own nonce` ).toBe( 403 );
			await expectRefused( refused, `${ action } as a subscriber` );

			// The administrator without a nonce, and with a wrong one.
			for ( const nonce of [ null, WRONG_NONCE ] ) {
				const response = await send( page.request, action, method, nonce );
				expect( response.status(), `${ action } as the administrator with ${ null === nonce ? 'no' : 'a wrong' } nonce` ).toBe( 403 );
				await expectRefused( response, `${ action } with ${ null === nonce ? 'no' : 'a wrong' } nonce` );
			}
		}
		expect( wpCli( 'option get perflabels_offsets --format=json' ), 'the saved offsets are unchanged' ).toBe( before );

		await anonymous.dispose();
		await subscriberBrowser.close();
	} );
} );
