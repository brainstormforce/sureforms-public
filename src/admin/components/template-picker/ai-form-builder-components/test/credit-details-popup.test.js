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
// lucide-react ships ESM, which the unit-test transform does not compile.
jest.mock( 'lucide-react', () => new Proxy( {}, { get: () => () => null } ) );
jest.mock(
	'@Utils/Helpers',
	() => ( { addQueryParam: () => '', initiateAuth: jest.fn() } ),
	{ virtual: true }
);

import { createElement, createRoot, Fragment } from '@wordpress/element';
// React's own act(): react-dom/test-utils' is deprecated in React 18.3.
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import { initiateAuth } from '@Utils/Helpers';
import CreditDetailsPopup from '../CreditDetailsPopup';

global.IS_REACT_ACT_ENVIRONMENT = true;
// The plugin's build provides React to JSX; the tests do it here.
global.React = { createElement, Fragment };

const render = () => {
	const container = document.createElement( 'div' );
	act( () => {
		createRoot( container ).render(
			<CreditDetailsPopup
				finalFormCreationCountRemaining={ 5 }
				setShowCreditDetailsPopup={ () => {} }
				showCreditDetailsPopup={ false }
				type="non-registered"
				features={ [] }
			/>
		);
	} );
	return container;
};

describe( 'CreditDetailsPopup', () => {
	afterEach( () => {
		delete window.srfm_admin;
	} );

	it( 'asks a site whose connection needs renewing to reconnect', () => {
		window.srfm_admin = {
			srfm_ai_usage_details: { needs_reconnect: true },
		};
		const container = render();
		expect( container.textContent ).toContain(
			'Reconnect your SureForms account'
		);
		const button = container.querySelector( 'button' );
		expect( button.textContent ).toBe( 'Reconnect' );
		act( () => button.click() );
		expect( initiateAuth ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows nothing for a site with credits left and no stale connection', () => {
		window.srfm_admin = {
			srfm_ai_usage_details: { needs_reconnect: false },
		};
		expect( render().innerHTML ).toBe( '' );
	} );
} );
