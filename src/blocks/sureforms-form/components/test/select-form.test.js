/* eslint-env jest */
jest.mock( '@wordpress/api-fetch', () =>
	jest.fn( () => Promise.resolve( [ { id: 7, title: 'Contact' } ] ) )
);

import { createElement, createRoot, Fragment } from '@wordpress/element';
// React's own act(): react-dom/test-utils' is deprecated in React 18.3.
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import SelectForm from '../SelectForm';

global.IS_REACT_ACT_ENVIRONMENT = true;
// The plugin's build provides React to JSX; the tests do it here.
global.React = { createElement, Fragment };

/*
 * The block editor renders blocks inside an iframe and re-dispatches clicks
 * made in it on the parent document, with the iframe element as the target.
 */
describe( 'SelectForm inside the editor iframe', () => {
	let iframe, root, frameDoc;

	const click = ( target ) =>
		act( () => {
			const view = target.ownerDocument.defaultView;
			target.dispatchEvent(
				new view.MouseEvent( 'click', { bubbles: true } )
			);
		} );

	const isOpen = () =>
		frameDoc
			.querySelector( '.srfm-form-select-options' )
			.classList.contains( 'srfm-form-arrow-open' );

	beforeEach( async () => {
		iframe = document.createElement( 'iframe' );
		document.body.appendChild( iframe );
		frameDoc = iframe.contentDocument;
		const container = frameDoc.createElement( 'div' );
		frameDoc.body.appendChild( container );

		await act( async () => {
			root = createRoot( container );
			root.render(
				<SelectForm
					label="title"
					id="id"
					formId={ 0 }
					selectedVal=""
					handleChange={ () => {} }
					setFormId={ () => {} }
				/>
			);
		} );

		click( frameDoc.querySelector( '.srfm-form-select-value input' ) );
	} );

	afterEach( () => {
		act( () => root.unmount() );
		iframe.remove();
	} );

	it( 'stays open when the click is forwarded to the parent document', () => {
		click( iframe );
		expect( isOpen() ).toBe( true );
	} );

	it( 'closes on a click elsewhere in the iframe', () => {
		click( frameDoc.body );
		expect( isOpen() ).toBe( false );
	} );

	it( 'closes on a click in the editor outside the iframe', () => {
		click( document.body );
		expect( isOpen() ).toBe( false );
	} );
} );
