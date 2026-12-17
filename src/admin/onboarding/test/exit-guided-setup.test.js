/* eslint-env jest */
/**
 * Exit Guided Setup: "Something else" leaves straight away with reason
 * `other` (no comment box), and a setup opened again after it was done just
 * leaves, saving nothing over how the first run ended. The welcome heading
 * says "Create another form" once the site has a form.
 */
jest.mock(
	'@bsf/force-ui',
	() => {
		const { createElement: h } = jest.requireActual( '@wordpress/element' );
		// A fresh wrapper each time: the compound parts hang off it.
		const pass = () => ( { children } ) => h( 'div', null, children );
		const Button = ( { children, onClick, disabled } ) =>
			h( 'button', { onClick, disabled }, children );
		const Item = ( { children, onClick } ) =>
			h( 'button', { onClick, 'data-menu-item': true }, children );
		const Topbar = pass();
		Topbar.Left = pass();
		Topbar.Middle = pass();
		Topbar.Right = pass();
		Topbar.Item = pass();
		const DropdownMenu = pass();
		DropdownMenu.Trigger = pass();
		DropdownMenu.Portal = pass();
		DropdownMenu.ContentWrapper = pass();
		DropdownMenu.Content = pass();
		DropdownMenu.List = pass();
		DropdownMenu.Item = Item;
		DropdownMenu.Separator = () => null;
		const ProgressSteps = pass();
		ProgressSteps.Step = () => null;
		const Text = ( { children } ) => h( 'p', null, children );
		return { Topbar, ProgressSteps, Button, Text, DropdownMenu };
	},
	{ virtual: true }
);
jest.mock( 'lucide-react', () => ( { XIcon: () => null } ) );
jest.mock(
	'@Admin/components/template-picker/components/icons',
	() => ( { logo: null } ),
	{ virtual: true }
);
jest.mock(
	'@Admin/settings/migration/api',
	() => ( { listSources: () => Promise.resolve( { sources: [] } ) } ),
	{ virtual: true }
);
jest.mock( 'react-router-dom', () => ( {
	useLocation: () => ( { pathname: '/onboarding/goal' } ),
	useNavigate: () => () => {},
	Outlet: () => null,
} ) );
jest.mock( '../hooks', () => ( {
	useOnboardingNavigation: () => ( {
		getCurrentStepNumber: () => 1,
		getStepLabels: () => [ 'Welcome', 'Goal' ],
		getVisibleRoutes: () => [ {}, {} ],
	} ),
} ) );
const mockActions = {
	setExitedEarly: jest.fn(),
	clearStorage: jest.fn(),
};
jest.mock( '../onboarding-state', () => ( {
	OnboardingProvider: ( { children } ) => children,
	useOnboardingState: () => [ { analytics: { goal: 'contact' } }, mockActions ],
	clearOnboardingStorage: () => {},
} ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn( () => Promise.resolve() ) );
jest.mock( '../components', () => ( {} ) );
jest.mock( '../components/navigation-buttons', () => () => null );
jest.mock( '../illustrations/welcome-slides', () => ( {
	getWelcomeSlides: () => [],
} ) );

import { createElement, createRoot, Fragment } from '@wordpress/element';
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import apiFetch from '@wordpress/api-fetch';
import {
	NavBar,
	EXIT_REASONS,
	isSetupAlreadyDone,
} from '../onboarding-layout';
import { getWelcomeHeading, getWelcomeSubtitle } from '../pages/welcome';

global.IS_REACT_ACT_ENVIRONMENT = true;
global.React = { createElement, Fragment };

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

let mounted = null;
const mount = () => {
	const container = document.createElement( 'div' );
	const root = createRoot( container );
	act( () => root.render( createElement( NavBar ) ) );
	mounted = { container, root };
	return container;
};
const button = ( container, name ) =>
	Array.from( container.querySelectorAll( 'button' ) ).find(
		( el ) => el.textContent === name
	);

const { location } = window;

describe( 'Exit Guided Setup', () => {
	beforeEach( () => {
		apiFetch.mockClear();
		mockActions.setExitedEarly.mockClear();
		mockActions.clearStorage.mockClear();
		delete window.location;
		window.location = { href: '' };
		window.srfm_admin = {
			sureforms_dashboard_url: 'dashboard-url',
			ajax_url: 'ajax-url',
		};
	} );
	afterEach( () => {
		if ( mounted ) {
			act( () => mounted.root.unmount() );
			mounted = null;
		}
		window.location = location;
		delete window.srfm_admin;
	} );

	it( 'offers "Something else" as a plain answer, with no comment box', () => {
		expect( EXIT_REASONS.map( ( { value } ) => value ) ).toEqual( [
			'explore',
			'later',
			'other',
		] );
		const container = mount();
		expect( container.querySelector( 'textarea' ) ).toBeNull();
		expect( button( container, 'Send and exit' ) ).toBeUndefined();
	} );

	it( 'leaves straight away with reason other on "Something else"', async () => {
		const container = mount();
		act( () => button( container, 'Something else' ).click() );
		await act( flush );

		const save = apiFetch.mock.calls.find(
			( [ args ] ) => '/sureforms/v1/onboarding/set-status' === args.path
		);
		expect( save ).toBeDefined();
		const sent = save[ 0 ].data.analyticsData;
		expect( sent.exitReason ).toBe( 'other' );
		expect( sent.exitedEarly ).toBe( true );
		expect( sent ).not.toHaveProperty( 'exitComment' );
		expect( window.location.href ).toBe( 'dashboard-url' );
	} );

	it( 'asks again when the last run ended with an exit', () => {
		window.srfm_admin.onboarding_completed = true;
		window.srfm_admin.onboarding_exited_early = true;
		const container = mount();
		expect( button( container, 'Something else' ) ).toBeDefined();
	} );

	it( 'just leaves when setup was already done: no question, nothing saved', async () => {
		window.srfm_admin.onboarding_completed = true;
		const container = mount();
		expect( button( container, 'Something else' ) ).toBeUndefined();

		act( () => button( container, 'Exit Guided Setup' ).click() );
		await act( flush );

		expect( apiFetch ).not.toHaveBeenCalledWith(
			expect.objectContaining( {
				path: '/sureforms/v1/onboarding/set-status',
			} )
		);
		expect( mockActions.setExitedEarly ).not.toHaveBeenCalled();
		expect( window.location.href ).toBe( 'dashboard-url' );
	} );
} );

describe( 'isSetupAlreadyDone', () => {
	it.each( [
		[ {}, false ],
		[ { onboarding_completed: false }, false ],
		[ { onboarding_completed: true }, true ],
		// Left with "I'll do this later" and resumed: asked as before.
		[ { onboarding_completed: true, onboarding_resume: true }, false ],
		// Left with any other answer last time: asked again.
		[ { onboarding_completed: true, onboarding_exited_early: true }, false ],
		[ undefined, false ],
	] )( '%o is %s', ( admin, done ) => {
		expect( isSetupAlreadyDone( admin ) ).toBe( done );
	} );
} );

describe( 'getWelcomeSubtitle', () => {
	it( 'drops "first response" once the site has a form', () => {
		expect( getWelcomeSubtitle( true ) ).toBe(
			'Choose a starting point, make it yours, and test it.'
		);
		expect( getWelcomeSubtitle( false ) ).toBe(
			'Choose a starting point, make it yours, and test your first response.'
		);
	} );
} );

describe( 'getWelcomeHeading', () => {
	it( 'asks for another form once the site has one', () => {
		expect( getWelcomeHeading( false ) ).toBe(
			"Let's create your first form"
		);
		expect( getWelcomeHeading( true ) ).toBe( 'Create another form' );
	} );
} );
