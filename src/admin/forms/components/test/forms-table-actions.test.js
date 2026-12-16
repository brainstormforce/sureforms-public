/* eslint-env jest */
jest.mock( 'lucide-react', () => new Proxy( {}, { get: () => () => null } ) );
jest.mock(
	'@bsf/force-ui',
	() => {
		const { createElement: el } = require( '@wordpress/element' );
		const Pass = ( { children } ) => children ?? null;
		return {
			// The action's label is its tooltip: render it on the button.
			Tooltip: ( { content, children } ) =>
				el( 'span', { 'data-label': content }, children ),
			Button: ( { onClick } ) => el( 'button', { onClick } ),
			Container: Pass,
			Badge: Pass,
			Text: Pass,
		};
	},
	{ virtual: true }
);
// Renders only the Actions cell of the first row.
jest.mock(
	'@Admin/common/listing/components/Table',
	() => ( { columns, data } ) => {
		const column = columns.find( ( c ) => 'actions' === c.key );
		return column.render( data[ 0 ] );
	},
	{ virtual: true }
);
jest.mock( '@Utils/Helpers', () => ( { formatDateTime: () => '' } ), {
	virtual: true,
} );
jest.mock( '@Utils/features', () => ( { isFeatureEnabled: () => true } ), {
	virtual: true,
} );
jest.mock( '../../utils', () => ( { exportForms: () => {} } ) );

import { createElement, createRoot } from '@wordpress/element';
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import FormsTable from '../FormsTable';

global.IS_REACT_ACT_ENVIRONMENT = true;
global.React = { createElement };

const renderActions = ( form, props = {} ) => {
	const container = document.createElement( 'div' );
	const root = createRoot( container );
	act( () =>
		root.render(
			createElement( FormsTable, { data: [ form ], ...props } )
		)
	);
	const labels = [ ...container.querySelectorAll( '[data-label]' ) ].map(
		( node ) => node.getAttribute( 'data-label' )
	);
	const click = ( label ) =>
		act( () =>
			container
				.querySelector( `[data-label="${ label }"] button` )
				.click()
		);
	return { labels, click, unmount: () => act( () => root.unmount() ) };
};

describe( 'FormsTable status actions', () => {
	it( 'offers Switch to Draft, not Publish, on a published form', () => {
		const { labels, unmount } = renderActions(
			{ id: 1, status: 'publish' },
			{ onDraft: () => {}, onPublish: () => {} }
		);
		expect( labels ).toContain( 'Switch to Draft' );
		expect( labels ).not.toContain( 'Publish' );
		unmount();
	} );

	it( 'offers Publish, not Switch to Draft, on a draft', () => {
		const onPublish = jest.fn();
		const form = { id: 2, status: 'draft' };
		const { labels, click, unmount } = renderActions( form, {
			onDraft: () => {},
			onPublish,
		} );
		expect( labels ).toContain( 'Publish' );
		expect( labels ).not.toContain( 'Switch to Draft' );
		click( 'Publish' );
		expect( onPublish ).toHaveBeenCalledWith( form );
		unmount();
	} );

	it( 'offers no Publish without a handler', () => {
		const { labels, unmount } = renderActions( { id: 3, status: 'draft' } );
		expect( labels ).not.toContain( 'Publish' );
		unmount();
	} );
} );
