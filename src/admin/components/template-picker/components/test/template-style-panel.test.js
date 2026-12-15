/* eslint-env jest */
jest.mock( 'lucide-react', () => new Proxy( {}, { get: () => () => null } ) );
jest.mock( '@Utils/Helpers', () => ( { cn: () => '' } ), { virtual: true } );

import { createElement, createRoot, Fragment } from '@wordpress/element';
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import TemplateStylePanel from '../TemplateStylePanel';

global.IS_REACT_ACT_ENVIRONMENT = true;
global.React = { createElement, Fragment };

const PRESETS = [
	{ id: 'ocean', background: '#FFFFFF', page: '#EEF4FF', accent: '#2563EB' },
	{ id: 'midnight', background: '#0F172A', page: '#020617', accent: '#38BDF8' },
];
const LOOKS = [
	{ id: 'classic', label: 'Classic', page: '#F8EFD6', accent: '#B45309', own: false },
	{ id: 'christmas', label: 'Christmas', page: '#4A0D17', accent: '#B91C1C', own: true },
];

// The section headings the panel shows, and its text.
const render = ( props ) => {
	const container = document.createElement( 'div' );
	const root = createRoot( container );
	act( () =>
		root.render(
			createElement( TemplateStylePanel, {
				style: {},
				onChange: () => {},
				theme: 'ocean',
				presets: PRESETS,
				...props,
			} )
		)
	);
	const text = container.textContent;
	act( () => root.unmount() );
	return text;
};

describe( 'TemplateStylePanel on a festive theme', () => {
	it( 'offers every option on a plain template', () => {
		const text = render( {} );
		expect( text ).toContain( 'Style' );
		expect( text ).toContain( 'Background' );
		expect( text ).toContain( 'Primary Color' );
	} );

	it( 'offers only the primary color while a festive theme shows', () => {
		const text = render( {
			looks: LOOKS,
			defaultLook: 'christmas',
			ownLook: true,
		} );
		expect( text ).toContain( 'Theme' );
		expect( text ).toContain( 'Primary Color' );
		expect( text ).not.toContain( 'Midnight' );
		expect( text ).not.toContain( 'Background' );
		expect( text ).toContain( 'Choose Classic for more styles.' );
	} );

	it( 'does not point to Classic when the template has none', () => {
		const text = render( {
			looks: [ LOOKS[ 1 ] ],
			ownLook: true,
		} );
		expect( text ).toContain( 'This theme sets its own background' );
		expect( text ).not.toContain( 'Choose Classic' );
	} );

	it( 'offers every option again on Classic', () => {
		const text = render( {
			looks: LOOKS,
			style: { look: 'classic' },
			ownLook: false,
		} );
		expect( text ).toContain( 'Midnight' );
		expect( text ).toContain( 'Background' );
	} );
} );
