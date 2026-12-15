/* eslint-env jest */

describe( 'dropdown announcements', () => {
	it( 'speaks the visible text, not the submitted value', () => {
		const speak = jest.fn();
		let config;
		global.wp = { a11y: { speak } };
		window.srfm = { srfmUtility: { prepareValue: ( v ) => v.join( ' | ' ) } };
		global.TomSelect = function ( _element, settings ) {
			config = settings;
			throw new Error( 'only the settings are needed' );
		};
		document.body.innerHTML = `
			<div class="srfm-dropdown-block">
				<input class="srfm-input-dropdown-hidden" />
				<div class="srfm-dropdown-common-wrap">
					<select class="srfm-dropdown-common" name="plan">
						<option value="Basic">Einfach</option>
					</select>
				</div>
			</div>`;
		require( '../blocks/dropdown.js' );
		expect( () => window.srfmInitializeDropdownField() ).toThrow();

		const instance = { options: { Basic: { text: 'Einfach' } } };
		config.onChange.call( instance, 'Basic' );
		config.onChange.call( instance, [ 'Basic', 'Gone' ] );

		expect( speak.mock.calls.flat() ).toEqual( [
			'Einfach',
			'Einfach',
			'Gone',
		] );
		expect(
			document.querySelector( '.srfm-input-dropdown-hidden' ).value
		).toBe( 'Basic | Gone' );
	} );
} );
