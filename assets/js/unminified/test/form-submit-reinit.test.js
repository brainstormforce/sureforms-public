/* eslint-env jest */
/**
 * initializeFormHandlers() re-runs for every form on the page whenever a popup
 * opens or `srfm_form_initialize` fires. Each form must still submit exactly
 * once, and a form copied from another form's outerHTML (how Elementor Pro
 * builds a popup) must still get its own submit handler.
 */

const mockFieldValidation = jest.fn( async () => ( { validateResult: true } ) );

jest.mock( '../validation', () => ( {
	...jest.requireActual( '../validation' ),
	fieldValidation: ( ...args ) => mockFieldValidation( ...args ),
} ) );

require( '../form-submit.js' );

const FORM = ( id ) => `
	<div class="srfm-form-container">
		<form class="srfm-form" form-id="${ id }" ajaxurl="/wp-admin/admin-ajax.php">
			<div class="srfm-loader"></div>
			<button type="submit" id="srfm-submit-btn">Submit</button>
		</form>
	</div>`;

const submit = async ( form ) => {
	form.dispatchEvent(
		new Event( 'submit', { bubbles: true, cancelable: true } )
	);
	await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
};

const callsFor = ( form ) =>
	mockFieldValidation.mock.calls.filter( ( args ) => args.includes( form ) )
		.length;

describe( 'form handlers initialised more than once', () => {
	beforeEach( () => {
		mockFieldValidation.mockClear();
		document.body.innerHTML = `${ FORM( 1 ) }<div class="popup">${ FORM(
			2
		) }</div>`;
		document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
	} );

	it( 'submits a page form once after a popup opens and srfm_form_initialize fires', async () => {
		const popup = document.querySelector( '.popup' );
		window.dispatchEvent(
			new CustomEvent( 'elementor/popup/show', {
				detail: { instance: { $element: [ popup ] } },
			} )
		);
		document.dispatchEvent( new CustomEvent( 'srfm_form_initialize' ) );

		const pageForm = document.querySelector( '.srfm-form[form-id="1"]' );
		await submit( pageForm );

		expect( callsFor( pageForm ) ).toBe( 1 );
	} );

	it( 'binds a popup form copied from outerHTML, once', async () => {
		const popup = document.querySelector( '.popup' );
		const html = popup.outerHTML;
		popup.remove();

		const modal = document.createElement( 'div' );
		modal.innerHTML = html;
		document.body.appendChild( modal );
		const show = () =>
			window.dispatchEvent(
				new CustomEvent( 'elementor/popup/show', {
					detail: { instance: { $element: [ modal.firstElementChild ] } },
				} )
			);
		show();
		show();

		const copy = modal.querySelector( '.srfm-form' );
		await submit( copy );

		expect( callsFor( copy ) ).toBe( 1 );
	} );
} );
