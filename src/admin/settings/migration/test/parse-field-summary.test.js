/* eslint-env jest */
import { parseFieldSummary } from '../parseFieldSummary';

describe( 'parseFieldSummary', () => {
	it( 'uses headingTitle for heading blocks', () => {
		const markup =
			'<!-- wp:srfm/advanced-heading {"block_id":"a1","headingTitle":"About you"} /-->' +
			'<!-- wp:srfm/input {"block_id":"b2","label":"Name"} /-->';
		const { count, fields } = parseFieldSummary( markup );
		expect( count ).toBe( 2 );
		expect( fields.map( ( f ) => f.label ) ).toEqual( [
			'About you',
			'Name',
		] );
	} );

	it( 'prefers label, decodes escapes, and falls back to the type', () => {
		const markup =
			'<!-- wp:srfm/input {"label":"Caf\\u00e9 \\"A\\"","headingTitle":"x"} /-->' +
			'<!-- wp:srfm/email {"block_id":"c3"} /-->' +
			'<!-- wp:srfm/inline-button {"label":"Submit"} /-->';
		const { count, fields } = parseFieldSummary( markup );
		expect( count ).toBe( 2 );
		expect( fields[ 0 ].label ).toBe( 'Café "A"' );
		expect( fields[ 1 ].label ).toBe( fields[ 1 ].type );
	} );
} );
