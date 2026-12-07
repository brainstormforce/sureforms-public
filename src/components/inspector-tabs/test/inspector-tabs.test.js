/* eslint-env jest */
jest.mock( '../editor.lazy.scss', () => ( {
	use: jest.fn(),
	unuse: jest.fn(),
} ) );
jest.mock( '@Controls/getSRFMEditorStateLocalStorage', () => () => null, {
	virtual: true,
} );
jest.mock(
	'@wordpress/data',
	() => ( { select: () => ( { getSelectedBlock: () => null } ) } ),
	{ virtual: true }
);

import { createElement, createRoot, Fragment } from '@wordpress/element';
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import InspectorTabs from '../InspectorTabs';

global.IS_REACT_ACT_ENVIRONMENT = true;
global.React = { createElement, Fragment };

const Tab = ( { type } ) =>
	createElement( 'div', { className: `srfm-tab-content-${ type }` } );

// The form-level inspector (document sidebar) has no Advanced tab; field
// blocks do. On WP 7.2 both are mounted at the same time.
const formTabs = () =>
	createElement(
		InspectorTabs,
		{ tabs: [ 'general', 'style' ] },
		createElement( Tab, { key: 'general', type: 'general' } ),
		createElement( Tab, { key: 'style', type: 'style' } )
	);

const blockTabs = () =>
	createElement(
		InspectorTabs,
		{ tabs: [ 'general', 'advance' ] },
		createElement( Tab, { key: 'general', type: 'general' } ),
		createElement( Tab, { key: 'advance', type: 'advance' } )
	);

describe( 'InspectorTabs ordering', () => {
	let roots = [];

	afterEach( () => {
		// Reset even when an unmount throws, so one test's leftover nodes
		// cannot hide a failure in the next.
		try {
			act( () => roots.forEach( ( root ) => root.unmount() ) );
		} finally {
			roots = [];
			document.body.innerHTML = '';
		}
	} );

	const mount = ( element ) => {
		const host = document.createElement( 'div' );
		document.body.appendChild( host );
		const root = createRoot( host );
		roots.push( root );
		act( () => root.render( element ) );
		return host;
	};

	it( 'leaves the block inspector’s panels in the block inspector', () => {
		mount( formTabs() );
		const block = mount( blockTabs() );

		expect(
			block.querySelectorAll( ':scope > .srfm-tab-content-advance' )
		).toHaveLength( 1 );
		expect(
			block.querySelectorAll( ':scope > .srfm-tab-content-general' )
		).toHaveLength( 1 );
	} );

	it( 'unmounts the block inspector cleanly while the form inspector stays', () => {
		mount( formTabs() );
		mount( blockTabs() );
		const blockRoot = roots.pop();
		// A failed removeChild throws out of act() and is also reported
		// through console.error.
		const consoleError = jest
			.spyOn( console, 'error' )
			.mockImplementation( () => {} );

		try {
			expect( () => act( () => blockRoot.unmount() ) ).not.toThrow();
			expect( consoleError ).not.toHaveBeenCalled();
		} finally {
			consoleError.mockRestore();
		}
	} );

	it( 'keeps its own tab bar ahead of its own panels', () => {
		const own = mount( blockTabs() );

		expect(
			[ ...own.children ].map( ( el ) => el.className.split( ' ' )[ 0 ] )
		).toEqual( [
			'srfm-inspector-tabs-container',
			'srfm-tab-content-general',
			'srfm-tab-content-advance',
		] );
	} );
} );
