/* eslint-env jest */
/**
 * The setup opens on its first real step, and only steps that were on screen
 * are recorded: steps_viewed / last_step in admin/analytics.php and the
 * onboarding_abandoned event are read from these. Uses the real router, hooks
 * and state.
 */
jest.mock(
	'@bsf/force-ui',
	() => {
		const { createElement: h } = jest.requireActual( '@wordpress/element' );
		// Every component, compound parts included, just renders its children.
		const pass = () =>
			new Proxy( ( { children } ) => h( 'div', null, children ), {
				get: ( target, key ) =>
					/^(?!PropTypes)[A-Z]/.test( String( key ) )
						? pass()
						: target[ key ],
			} );
		return {
			Topbar: pass(),
			ProgressSteps: pass(),
			DropdownMenu: pass(),
			Button: pass(),
			Text: pass(),
			Container: pass(),
			Loader: () => h( 'i', { 'data-loader': true } ),
		};
	},
	{ virtual: true }
);
jest.mock( 'lucide-react', () => ( { XIcon: () => null } ) );
jest.mock(
	'@Admin/components/template-picker/components/icons',
	() => ( { logo: null } ),
	{ virtual: true }
);
const mockListSources = jest.fn();
jest.mock(
	'@Admin/settings/migration/api',
	() => ( { listSources: () => mockListSources() } ),
	{ virtual: true }
);
jest.mock( '@wordpress/api-fetch', () => jest.fn( () => Promise.resolve() ) );

import { createElement as h, createRoot, Fragment } from '@wordpress/element';
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import { MemoryRouter, Routes, Route } from 'react-router-dom';
import apiFetch from '@wordpress/api-fetch';

global.IS_REACT_ACT_ENVIRONMENT = true;
global.React = { createElement: h, Fragment };

// The state module reads srfm_admin as it loads.
window.srfm_admin = {};
const OnboardingLayout = require( '../onboarding-layout' ).default;

const PENDING = [ { key: 'wpforms', installed: true, pending_count: 2 } ];

let root;
let container;
const open = ( url ) => {
	container = document.createElement( 'div' );
	root = createRoot( container );
	act( () =>
		root.render(
			h(
				MemoryRouter,
				{
					initialEntries: [ url ],
					future: {
						v7_startTransition: true,
						v7_relativeSplatPath: true,
					},
				},
				h(
					Routes,
					null,
					h(
						Route,
						{ path: '/onboarding', element: h( OnboardingLayout ) },
						[ 'welcome', 'import-forms', 'goal', 'connect' ].map(
							( path ) =>
								h( Route, {
									key: path,
									path,
									element: h( 'b', null, `screen:${ path }` ),
								} )
						)
					)
				)
			)
		)
	);
};
const screen = () => container.querySelector( 'b' )?.textContent || 'loader';
const recorded = () =>
	apiFetch.mock.calls
		.filter( ( [ { path } ] ) => '/sureforms/v1/onboarding/step' === path )
		.map( ( [ { data } ] ) => data.step );

describe( 'first setup step', () => {
	let answer;
	beforeEach( () => {
		jest.useFakeTimers();
		apiFetch.mockClear();
		window.srfm_admin = { onboarding_hidden_steps: [] };
		mockListSources.mockReturnValue(
			new Promise( ( resolve, reject ) => {
				answer = { resolve, reject };
			} )
		);
	} );
	afterEach( () => {
		act( () => root.unmount() );
		jest.useRealTimers();
		delete window.srfm_admin;
	} );

	// The entry, an older link to the removed screen, a step outside this run.
	const ENTRIES = [
		'/onboarding',
		'/onboarding/welcome',
		'/onboarding/connect',
	];

	it.each( ENTRIES )( '%s opens Goal with nothing to import', async ( url ) => {
		open( url );
		expect( screen() ).toBe( 'loader' );
		expect( recorded() ).toEqual( [] );

		await act( async () => answer.resolve( { sources: [] } ) );
		expect( screen() ).toBe( 'screen:goal' );
		expect( recorded() ).toEqual( [ 'goal' ] );
	} );

	it.each( ENTRIES )( '%s opens Import with forms to import', async ( url ) => {
		open( url );
		await act( async () => answer.resolve( { sources: PENDING } ) );
		expect( screen() ).toBe( 'screen:import-forms' );
		expect( recorded() ).toEqual( [ 'import-forms' ] );
	} );

	it( 'records Goal alone when Import is opened with nothing to import', async () => {
		open( '/onboarding/import-forms' );
		expect( recorded() ).toEqual( [] );
		await act( async () => answer.resolve( { sources: [] } ) );
		expect( recorded() ).toEqual( [ 'goal' ] );
	} );

	it( 'opens Goal at once from a direct link', () => {
		open( '/onboarding/goal' );
		expect( screen() ).toBe( 'screen:goal' );
		expect( recorded() ).toEqual( [ 'goal' ] );
	} );

	it( 'opens Goal when the probe fails', async () => {
		open( '/onboarding' );
		await act( async () => answer.reject( new Error( 'offline' ) ) );
		expect( screen() ).toBe( 'screen:goal' );
	} );

	it( 'opens Goal when the probe hangs, and ignores a late answer', async () => {
		open( '/onboarding' );
		act( () => jest.advanceTimersByTime( 5000 ) );
		expect( screen() ).toBe( 'screen:goal' );
		await act( async () => answer.resolve( { sources: PENDING } ) );
		expect( screen() ).toBe( 'screen:goal' );
		expect( recorded() ).toEqual( [ 'goal' ] );
	} );
} );
