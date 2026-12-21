/* eslint-env jest */
jest.mock(
	'@bsf/force-ui',
	() => {
		const Container = ( { children } ) => <div>{ children }</div>;
		Container.Item = ( { children } ) => <div>{ children }</div>;
		return {
			Button: ( { children, onClick } ) => (
				<button type="button" onClick={ onClick }>
					{ children }
				</button>
			),
			Container,
			Label: ( { children } ) => <span>{ children }</span>,
		};
	},
	{ virtual: true }
);
jest.mock( '../icons.js', () => ( {} ) );

import { createElement, createRoot, Fragment } from '@wordpress/element';
// React's own act(): react-dom/test-utils' is deprecated in React 18.3.
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import ErrorPopup from '../ErrorPopup';

global.IS_REACT_ACT_ENVIRONMENT = true;
// The plugin's build provides React to JSX; the tests do it here.
global.React = { createElement, Fragment };

const render = ( props ) => {
	const container = document.createElement( 'div' );
	const root = createRoot( container );
	act( () => root.render( <ErrorPopup { ...props } /> ) );
	return {
		button: container.querySelector( 'button' ),
		unmount: () => act( () => root.unmount() ),
	};
};

describe( 'ErrorPopup', () => {
	it( 'retries when the account is fine', () => {
		const onRetry = jest.fn();
		const { button, unmount } = render( { onRetry } );
		expect( button.textContent ).toBe( 'Try Again' );
		act( () => button.click() );
		expect( onRetry ).toHaveBeenCalledTimes( 1 );
		unmount();
	} );

	it( 'reconnects from the button, while Escape only closes', () => {
		const onRetry = jest.fn();
		const onReconnect = jest.fn();
		const { button, unmount } = render( { onRetry, onReconnect } );
		expect( button.textContent ).toBe( 'Reconnect' );
		act( () => button.click() );
		expect( onReconnect ).toHaveBeenCalledTimes( 1 );
		expect( onRetry ).not.toHaveBeenCalled();

		act( () => {
			document.dispatchEvent(
				new window.KeyboardEvent( 'keydown', { key: 'Escape' } )
			);
		} );
		expect( onRetry ).toHaveBeenCalledTimes( 1 );
		expect( onReconnect ).toHaveBeenCalledTimes( 1 );
		unmount();
	} );
} );
