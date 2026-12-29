/* eslint-env jest */
/**
 * A captcha library that did not load is a fault the site owner has to hear
 * about, so it reaches the client error log. An unsolved captcha is for the
 * visitor to correct and must stay out of it.
 */

jest.mock( '../validation', () => ( {
	...jest.requireActual( '../validation' ),
	fieldValidation: jest.fn( async () => ( { validateResult: false } ) ),
} ) );

require( '../form-submit.js' );

// jsdom has no window.scroll(); showing the captcha error scrolls to it.
window.scroll = jest.fn();

const LOG_URL = '/wp-json/sureforms/v1/log-client-error';

const PROVIDERS = [
	[
		'grecaptcha',
		'<div class="g-recaptcha" recaptcha-type="v2-checkbox"></div>',
	],
	[ 'hcaptcha', '<div class="h-captcha"></div>' ],
	[ 'turnstile', '<div class="cf-turnstile"></div>' ],
];

const submit = async ( widget ) => {
	document.body.innerHTML = `
		<div class="srfm-form-container">
			<form class="srfm-form" form-id="7" ajaxurl="/wp-admin/admin-ajax.php">
				<div class="srfm-loader"></div>
				${ widget }
				<div id="captcha-error" style="display: none;">Verify</div>
				<button type="submit" id="srfm-submit-btn">Submit</button>
			</form>
		</div>`;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
	document
		.querySelector( 'form' )
		.dispatchEvent(
			new Event( 'submit', { bubbles: true, cancelable: true } )
		);
	await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
};

describe( 'client error log when a captcha stops the submission', () => {
	beforeEach( () => {
		window.srfm_submit = {
			logging_enabled: true,
			log_error_url: LOG_URL,
			messages: { srfm_captcha_not_loaded_message: 'Not loaded' },
		};
		window.fetch = jest.fn( async () => ( {} ) );
	} );

	afterEach( () => {
		PROVIDERS.forEach( ( [ library ] ) => delete window[ library ] );
	} );

	it.each( PROVIDERS )(
		'logs one error and sends nothing else when %s did not load',
		async ( library, widget ) => {
			await submit( widget );

			expect( window.fetch ).toHaveBeenCalledTimes( 1 );
			const [ url, request ] = window.fetch.mock.calls[ 0 ];
			expect( url ).toBe( LOG_URL );
			expect( JSON.parse( request.body ) ).toEqual( {
				form_id: 7,
				entries: [
					{
						type: 'error',
						message: `Submission aborted: ${ library } is not loaded`,
					},
				],
			} );
			expect(
				document.querySelector( '#captcha-error' ).textContent
			).toBe( 'Not loaded' );
			expect( document.querySelector( 'button' ).disabled ).toBe( false );
		}
	);

	it.each( PROVIDERS )(
		'does not log an unsolved captcha when %s is loaded',
		async ( library, widget ) => {
			window[ library ] = { getResponse: () => '' };

			await submit( widget );

			expect( window.fetch ).not.toHaveBeenCalled();
			expect(
				document.querySelector( '#captcha-error' ).style.display
			).toBe( 'block' );
		}
	);
} );
