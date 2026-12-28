/* eslint-env jest */
/**
 * A captcha library that never loaded (blocked by a consent plugin, ad blocker
 * or JS optimizer) must be reported to the visitor, not thrown.
 */
import { handleCaptchaValidation } from '../validation';

const widget = () => document.createElement( 'div' );

describe( 'handleCaptchaValidation when the library did not load', () => {
	let errorElement;

	beforeEach( () => {
		window.srfm_submit = {
			messages: { srfm_captcha_not_loaded_message: 'Not loaded' },
		};
		errorElement = document.createElement( 'div' );
		errorElement.textContent = 'Verify';
	} );

	afterEach( () => {
		delete window.grecaptcha;
	} );

	it.each( [
		[ 'reCAPTCHA v2 checkbox', [ 'v2-checkbox', null, null ] ],
		[ 'hCaptcha', [ undefined, widget(), null ] ],
		[ 'Turnstile', [ undefined, null, widget() ] ],
	] )( 'blocks the submission and explains why for %s', ( _name, args ) => {
		expect( handleCaptchaValidation( ...args, errorElement ) ).toBe( false );
		expect( errorElement.textContent ).toBe( 'Not loaded' );
		expect( errorElement.style.display ).toBe( 'block' );
	} );

	it( 'restores the default message once the library is available', () => {
		handleCaptchaValidation( 'v2-checkbox', null, null, errorElement );
		window.grecaptcha = { getResponse: () => 'token' };

		expect(
			handleCaptchaValidation( 'v2-checkbox', null, null, errorElement )
		).toBe( true );
		expect( errorElement.textContent ).toBe( 'Verify' );
		expect( errorElement.style.display ).toBe( 'none' );
	} );
} );
