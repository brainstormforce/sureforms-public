/* eslint-env jest */
import { getAutocompleteOptions } from '../index';

jest.mock( '@Components/select-control', () => () => null, { virtual: true } );

const labelFor = ( options, value ) =>
	options.find( ( option ) => option.value === value )?.label;

describe( 'getAutocompleteOptions', () => {
	it( 'labels the empty option None for a plain text field', () => {
		expect( labelFor( getAutocompleteOptions(), '' ) ).toBe( 'None' );
	} );

	it.each( [
		[ 'line1', 'Address line 1' ],
		[ 'line2', 'Address line 2' ],
		[ 'city', 'City' ],
		[ 'state', 'State or province' ],
		[ 'postal_code', 'Postal code' ],
	] )(
		'labels the empty option with the printed token for %s',
		( component, label ) => {
			expect(
				labelFor( getAutocompleteOptions( undefined, component ), '' )
			).toBe( `Default (${ label })` );
		}
	);

	it( 'keeps None for an address part with no token', () => {
		expect(
			labelFor( getAutocompleteOptions( undefined, 'country' ), '' )
		).toBe( 'None' );
	} );

	it( 'offers only the given tokens', () => {
		expect(
			getAutocompleteOptions( [ 'email', 'off' ] ).map( ( o ) => o.value )
		).toEqual( [ 'email', 'off' ] );
	} );
} );
