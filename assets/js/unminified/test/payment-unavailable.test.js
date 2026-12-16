/* eslint-env jest */
/**
 * A form whose visible payment block has no connected payment method must keep
 * its submit button disabled, and release it while conditional logic hides the
 * block.
 */

jest.mock( '../validation', () => ( {
	...jest.requireActual( '../validation' ),
	fieldValidation: jest.fn( async () => ( { validateResult: true } ) ),
} ) );

require( '../form-submit.js' );

// jsdom has no window.scroll(); showing a form error scrolls to it.
window.scroll = jest.fn();

const NOTICE =
	'<div class="srfm-block srfm-payment-unavailable" data-block-id="pay1"></div>';

/** Markup of Payment_Markup::render_unavailable_notice(). */
const RENDERED_NOTICE = `
	<div data-block-id="pay1" data-payment-available="0" class="srfm-block-single srfm-block srfm-payment-unavailable">
		<div class="srfm-payment-field-wrapper">
			<div id="srfm-payment-notice-pay1" class="srfm-payment-notice" role="status">Unavailable</div>
			<input type="hidden">
		</div>
	</div>`;

const DEFAULT_BUTTON = '<button id="srfm-submit-btn">Submit</button>';

const render = ( block, button = DEFAULT_BUTTON, captcha = '' ) => {
	document.body.innerHTML = `
		<div class="srfm-form-container">
			<form class="srfm-form" form-id="1" ajaxurl="/wp-admin/admin-ajax.php">
				<div class="srfm-loader"></div>
				${ block }
				${ captcha }
				<div class="srfm-common-error-message srfm-footer-error" hidden>
					<p class="srfm-error-content"></p>
				</div>
				${ button }
			</form>
		</div>`;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
	return {
		form: document.querySelector( 'form' ),
		block: document.querySelector( '.srfm-block' ),
		button: document.querySelector( 'button' ),
	};
};

const toggle = ( form, block, hidden ) => {
	block.classList.toggle( 'hide-element', hidden );
	document.dispatchEvent(
		new CustomEvent( 'srfm_form_conditional_logic', {
			detail: { status: hidden ? 'hide' : 'show', blockId: 'pay1', form },
		} )
	);
};

describe( 'payment block with no connected payment method', () => {
	it( 'disables the default and the custom submit button', () => {
		expect( render( NOTICE ).button.disabled ).toBe( true );
		expect(
			render(
				NOTICE,
				'<button class="srfm-custom-button">Submit</button>'
			).button.disabled
		).toBe( true );
	} );

	it( 'leaves a form with a usable payment block alone', () => {
		const { form, block, button } = render(
			'<div class="srfm-block srfm-payment-block"></div>'
		);
		expect( button.disabled ).toBe( false );

		// Disabled by a submission in progress: not ours to release.
		button.disabled = true;
		toggle( form, block, true );
		expect( button.disabled ).toBe( true );
	} );

	it( 'follows conditional logic', () => {
		const { form, block, button } = render( NOTICE );
		toggle( form, block, true );
		expect( button.disabled ).toBe( false );
		toggle( form, block, false );
		expect( button.disabled ).toBe( true );
	} );

	it( 'catches up with a button that was detached on another form step', () => {
		const { form, block, button } = render( NOTICE );

		// Pro's page break takes the button out of the form on a non-final step.
		button.remove();
		toggle( form, block, true );
		form.append( button );
		expect( button.disabled ).toBe( true );

		document.dispatchEvent(
			new CustomEvent( 'srfm_page_break_enable_submit_button', {
				detail: { form },
			} )
		);
		expect( button.disabled ).toBe( false );
	} );

	it( 'lets a form step holding the notice pass validation', async () => {
		const { fieldValidation } = jest.requireActual( '../validation' );
		const { form } = render( RENDERED_NOTICE );
		await expect(
			fieldValidation( '1', '/ajax', 'token', form )
		).resolves.toBeFalsy();
	} );

	it( 'does not submit when something else re-enables the button', async () => {
		const { form, button } = render( NOTICE );
		const started = jest.fn();
		document.addEventListener( 'srfm_form_submission_start', started );
		button.disabled = false;
		form.dispatchEvent(
			new Event( 'submit', { bubbles: true, cancelable: true } )
		);
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
		expect( started ).not.toHaveBeenCalled();
		expect( button.disabled ).toBe( true );

		const error = form.querySelector( '.srfm-footer-error' );
		expect( error.hasAttribute( 'hidden' ) ).toBe( false );
		expect( error.textContent ).toContain(
			'Payment gateways are not configured.'
		);
	} );

	it( 'does not submit from the reCAPTCHA v3 callback', () => {
		const { form, button } = render(
			NOTICE,
			'<button id="srfm-submit-btn" class="g-recaptcha" recaptcha-type="v3-reCAPTCHA">Submit</button>'
		);
		const started = jest.fn();
		document.addEventListener( 'srfm_form_submission_start', started );
		button.disabled = false;
		button.addEventListener( 'click', ( e ) => e.preventDefault() );
		button.click();
		window.recaptchaCallback( 'token' );

		expect( started ).not.toHaveBeenCalled();
		expect( button.disabled ).toBe( true );
		expect(
			form
				.querySelector( '.srfm-loader' )
				.classList.contains( 'srfm-active' )
		).toBe( false );
	} );

	it( 'does not submit from the reCAPTCHA v2 invisible callback', () => {
		const { button } = render(
			NOTICE,
			DEFAULT_BUTTON,
			'<div class="g-recaptcha" recaptcha-type="v2-invisible"></div>'
		);
		const started = jest.fn();
		document.addEventListener( 'srfm_form_submission_start', started );
		window.grecaptcha = { render: jest.fn() };
		window.recaptchaCallback();
		window.grecaptcha.render.mock.calls[ 0 ][ 1 ].callback();
		delete window.grecaptcha;

		expect( started ).not.toHaveBeenCalled();
		expect( button.disabled ).toBe( true );
	} );

	it( 'points the blocked button at the notice', () => {
		const { form, block, button } = render( RENDERED_NOTICE );
		expect( button.getAttribute( 'aria-describedby' ) ).toBe(
			'srfm-payment-notice-pay1'
		);
		toggle( form, block, true );
		expect( button.hasAttribute( 'aria-describedby' ) ).toBe( false );
	} );

	it( 'clears the blocked state when a submission ends after the block was hidden', async () => {
		const { form, block, button } = render( NOTICE );
		block.classList.add( 'hide-element' );
		window.fetch = jest.fn( async () => {
			throw new Error( 'offline' );
		} );
		// The marker comes back while the request runs.
		document.addEventListener(
			'srfm_form_submission_start',
			() => button.setAttribute( 'data-srfm-payment-blocked', '' ),
			{ once: true }
		);
		form.dispatchEvent(
			new Event( 'submit', { bubbles: true, cancelable: true } )
		);
		await new Promise( ( resolve ) => setTimeout( resolve, 50 ) );
		expect( button.disabled ).toBe( false );
		expect( button.hasAttribute( 'data-srfm-payment-blocked' ) ).toBe(
			false
		);
	} );
} );
