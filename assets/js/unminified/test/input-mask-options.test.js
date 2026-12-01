/* eslint-env jest */
/**
 * Input masking runs the bundled Inputmask library with the options built in
 * inputFieldMasking() and nothing else: it only masks the <input> elements
 * SureForms renders, and option attributes on the element
 * (data-inputmask, data-inputmask-*) are ignored.
 */

global.Inputmask = require( '../../minified/deps/inputmask.min.js' ).default;

require( '../blocks/input.js' );

beforeEach( () => {
	window.srfmMaskCallback = jest.fn();
} );

afterEach( () => {
	delete window.srfmMaskCallback;
} );

const render = ( html ) => {
	document.body.innerHTML = html;
	window.srfmInitializeInputField();
	return document.body.firstElementChild;
};

describe( 'input masking', () => {
	it( 'masks a SureForms input with the configured mask', () => {
		const input = render(
			'<input class="srfm-input-input" data-srfm-mask="(###) ###-####" value="1234567890" />'
		);

		expect( input.inputmask ).toBeDefined();
		expect( input.value ).toBe( '(123) 456-7890' );
	} );

	it( 'ignores mask option attributes on the element', () => {
		const input = render(
			'<input class="srfm-input-input" data-srfm-mask="(###) ###-####" data-inputmask-onbeforemask="srfmMaskCallback" data-inputmask="\'onBeforeWrite\': \'srfmMaskCallback\'" value="1234567890" />'
		);

		expect( input.inputmask ).toBeDefined();
		expect( input.inputmask.opts.onBeforeMask ).not.toBe(
			window.srfmMaskCallback
		);
		expect( window.srfmMaskCallback ).not.toHaveBeenCalled();
	} );

	it( 'leaves elements other than <input> unmasked', () => {
		const textarea = render(
			'<textarea class="srfm-input-input" data-srfm-mask="(###) ###-####">1234567890</textarea>'
		);

		expect( textarea.inputmask ).toBeUndefined();
	} );
} );
