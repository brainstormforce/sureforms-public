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
	window.srfmOptionAttrCallback = jest.fn();
	window.srfmJsonAttrCallback = jest.fn();
} );

afterEach( () => {
	delete window.srfmOptionAttrCallback;
	delete window.srfmJsonAttrCallback;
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

	it( 'masks a SureForms input with a date alias mask', () => {
		const input = render(
			'<input class="srfm-input-input" data-srfm-mask="custom-mask" data-custom-srfm-mask="date: dd/mm/yyyy" value="25122026" />'
		);

		expect( input.inputmask.opts.alias ).toBe( 'datetime' );
		expect( input.inputmask.opts.inputFormat ).toBe( 'dd/mm/yyyy' );
		expect( input.value ).toBe( '25/12/2026' );
	} );

	it( 'ignores data-inputmask-* option attributes on the element', () => {
		const input = render(
			'<input class="srfm-input-input" data-srfm-mask="(###) ###-####" data-inputmask-onbeforemask="srfmOptionAttrCallback" value="1234567890" />'
		);

		expect( input.inputmask ).toBeDefined();
		expect( input.inputmask.opts.onBeforeMask ).toBeNull();
		expect( window.srfmOptionAttrCallback ).not.toHaveBeenCalled();
	} );

	it( 'ignores the data-inputmask JSON attribute on the element', () => {
		const input = render(
			`<input class="srfm-input-input" data-srfm-mask="(###) ###-####" data-inputmask="'onBeforeWrite': 'srfmJsonAttrCallback'" value="1234567890" />`
		);

		expect( input.inputmask ).toBeDefined();
		expect( input.inputmask.opts.onBeforeWrite ).toBeNull();
		expect( window.srfmJsonAttrCallback ).not.toHaveBeenCalled();
	} );

	it( 'leaves elements other than <input> unmasked', () => {
		const textarea = render(
			'<textarea class="srfm-input-input" data-srfm-mask="(###) ###-####">1234567890</textarea>'
		);

		expect( textarea.inputmask ).toBeUndefined();
	} );
} );
