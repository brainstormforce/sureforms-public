/* eslint-env jest */
/**
 * The phone block in the editor, with "Restrict Country Codes" on. intl-tel-input
 * throws when its first country is not one of the countries it is allowed to list.
 */
import * as element from '@wordpress/element';
import { PhoneComponent } from '../../blocks/phone/components/default';

jest.mock( '@wordpress/block-editor', () => ( { RichText: () => null } ), {
	virtual: true,
} );
jest.mock( '@Components/misc/HelpText', () => () => null, { virtual: true } );
jest.mock(
	'@Blocks/util',
	() => ( { decodeHtmlEntities: ( text ) => text } ),
	{ virtual: true }
);

const render = ( attributes ) => {
	const container = document.createElement( 'div' );
	const root = element.createRoot( container );
	element.flushSync( () =>
		root.render(
			<PhoneComponent
				attributes={ {
					autoCountry: true,
					defaultCountry: '',
					enableCountryFilter: true,
					countryFilterType: 'include',
					includeCountries: [],
					excludeCountries: [],
					...attributes,
				} }
				setAttributes={ () => {} }
				blockID="abc"
			/>
		)
	);
	return container
		.querySelector( '.iti__selected-country .iti__flag' )
		.className.replace( /^iti__flag iti__/, '' );
};

describe( 'phone block country filter', () => {
	beforeAll( () => {
		// WordPress provides this global in the editor.
		global.React = element;
		document.documentElement.lang = 'en-US';
	} );

	it.each( [
		[ 'no filter', { enableCountryFilter: false }, 'us' ],
		[ 'empty list', {}, 'us' ],
		[ 'allowed, site country listed', { includeCountries: [ 'gb', 'us' ] }, 'us' ],
		[ 'allowed, site country missing', { includeCountries: [ 'gb', 'de' ] }, 'gb' ],
		[ 'allowed, capitals', { includeCountries: [ 'GB', 'DE' ] }, 'gb' ],
		[ 'allowed, unknown code first', { includeCountries: [ 'uk', 'de' ] }, 'de' ],
		[ 'allowed, only unknown codes', { includeCountries: [ 'uk', 'zz' ] }, 'us' ],
		[ 'allowed, not strings', { includeCountries: [ { value: 'gb' }, null ] }, 'us' ],
		[ 'allowed, default country missing', { autoCountry: false, defaultCountry: 'fr', includeCountries: [ 'gb', 'de' ] }, 'gb' ],
		[ 'blocked, site country', { countryFilterType: 'exclude', excludeCountries: [ 'us' ] }, 'gb' ],
		[ 'blocked, capitals', { countryFilterType: 'exclude', excludeCountries: [ 'US' ] }, 'gb' ],
		[ 'blocked, site and fallback country', { countryFilterType: 'exclude', excludeCountries: [ 'us', 'gb' ] }, 'ca' ],
	] )( 'renders with %s', ( _name, attributes, flag ) => {
		expect( render( attributes ) ).toBe( flag );
	} );
} );
