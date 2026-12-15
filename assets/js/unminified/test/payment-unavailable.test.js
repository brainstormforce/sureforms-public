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

const NOTICE =
	'<div class="srfm-block srfm-payment-unavailable" data-block-id="pay1"></div>';

/** Markup of Payment_Markup::render_unavailable_notice(). */
const RENDERED_NOTICE = `
	<div data-block-id="pay1" data-payment-available="0" class="srfm-block-single srfm-block srfm-payment-unavailable">
		<div class="srfm-payment-field-wrapper">
			<div class="srfm-payment-notice" role="status">Unavailable</div>
			<input type="hidden">
		</div>
	</div>`;

const render = ( block, buttonClass = '' ) => {
	document.body.innerHTML = `
		<div class="srfm-form-container">
			<form class="srfm-form" form-id="1" ajaxurl="/wp-admin/admin-ajax.php">
				<div class="srfm-loader"></div>
				${ block }
				<button id="srfm-submit-btn" class="${ buttonClass }">Submit</button>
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
		expect( render( NOTICE, 'srfm-custom-button' ).button.disabled ).toBe(
			true
		);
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
	} );
} );
