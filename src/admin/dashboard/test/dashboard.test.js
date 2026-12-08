/* eslint-env jest */
jest.mock(
	'@bsf/force-ui',
	() => {
		const { createElement: h, forwardRef } = jest.requireActual(
			'@wordpress/element'
		);
		const Container = ( { children } ) => children;
		Container.Item = Container;
		// Enough of a button to click and to read its name.
		const Button = ( {
			children,
			onClick,
			href,
			icon,
			'aria-label': ariaLabel,
		} ) =>
			h(
				href ? 'a' : 'button',
				{ onClick, href, 'aria-label': ariaLabel },
				icon,
				children
			);
		const Label = ( { children } ) => h( 'span', null, children );
		const Title = ( { title } ) => h( 'h3', null, title );
		// eslint-disable-next-line no-unused-vars
		const Input = forwardRef( ( { size, onChange, ...rest }, ref ) =>
			h( 'input', { ...rest, ref } )
		);
		return { Button, Container, Input, Label, Title };
	},
	{ virtual: true }
);
jest.mock( '@Utils/Helpers', () => ( { cn: () => '' } ), { virtual: true } );
jest.mock(
	'@Utils/features',
	() => jest.requireActual( '../../../utils/features' ),
	{ virtual: true }
);
jest.mock(
	'@Admin/components/share-form/AddToSiteDialog',
	() => () => null,
	{ virtual: true }
);
jest.mock(
	'@Admin/components/get-started/step-copy',
	() => jest.requireActual( '../../components/get-started/step-copy' ),
	{ virtual: true }
);
// lucide-react ships ESM only, which this Jest setup doesn't transform.
jest.mock( 'lucide-react', () => {
	const icon = () => null;
	return {
		Check: icon,
		ChevronDown: icon,
		ChevronUp: icon,
		Copy: icon,
		ThumbsDown: icon,
		ThumbsUp: icon,
		X: icon,
	};
} );
jest.mock( '@wordpress/api-fetch', () => jest.fn( () => Promise.resolve() ) );
jest.mock( '../FormsOverview', () => () => 'forms-overview' );
// jest.mock() is only hoisted as a top-level call, so one per module.
jest.mock( '../GetStarted', () => () => null );
jest.mock( '../GetStartedList', () => () => null );
jest.mock( '../FirstEntryQuestion', () => () => null );
jest.mock( '../ResumeSetup', () => () => null );
jest.mock( '../ExtendTab', () => () => null );
jest.mock( '../ActionItems', () => () => null );
jest.mock( '../QuickAccessTab', () => () => null );
jest.mock( '../UpgradeToPro', () => () => null );
jest.mock( '../FestivePopup', () => () => null );
jest.mock( '../../components/Header', () => () => null );
jest.mock( '../../components/AdminNotice', () => () => null );
// Webpack resolves @Image; Jest has no alias for it.
jest.mock( '@Image/sureforms-setup.svg', () => 'sureforms-setup.svg', {
	virtual: true,
} );

import { createElement, createRoot, Fragment } from '@wordpress/element';
// React's own act(): react-dom/test-utils' is deprecated in React 18.3.
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import apiFetch from '@wordpress/api-fetch';
import Dashboard from '../Dashboard';

// Dashboard's own tests stub these two out; the ones below need the real ones.
const GetStartedList = jest.requireActual( '../GetStartedList' ).default;
const FirstEntryQuestion = jest.requireActual( '../FirstEntryQuestion' ).default;

global.IS_REACT_ACT_ENVIRONMENT = true;
// The plugin's build provides React to JSX; the tests do it here.
global.React = { createElement, Fragment };

const render = () => {
	const container = document.createElement( 'div' );
	const root = createRoot( container );
	act( () => root.render( createElement( Dashboard ) ) );
	const html = container.innerHTML;
	act( () => root.unmount() );
	return html;
};

describe( 'Dashboard', () => {
	beforeEach( () => {
		window.srfm_admin = {};
	} );
	afterEach( () => {
		delete window.srfm_admin;
		delete window.srfmIsFeatureEnabled;
	} );

	it( 'shows the entries chart while Entries is on', () => {
		expect( render() ).toContain( 'forms-overview' );
	} );

	// The chart reads the entries-chart-data route, which is gone while Entries is off.
	it( 'leaves the entries chart out while Entries is off', () => {
		window.srfmIsFeatureEnabled = ( key ) => 'entries' !== key;
		expect( render() ).not.toContain( 'forms-overview' );
	} );
} );

// Mounted, so tests can click; unmounted in afterEach.
let mounted = null;
const mount = ( Component ) => {
	const container = document.createElement( 'div' );
	const root = createRoot( container );
	act( () => root.render( createElement( Component ) ) );
	mounted = { container, root };
	return container;
};
const unmount = () => {
	if ( mounted ) {
		act( () => mounted.root.unmount() );
		mounted = null;
	}
};
const click = ( element ) =>
	act( () => {
		element.dispatchEvent( new window.MouseEvent( 'click', { bubbles: true } ) );
	} );
const buttonByText = ( container, text ) =>
	[ ...container.querySelectorAll( 'button, a' ) ].find(
		( button ) => button.textContent === text
	);

// Avinash's site: built, published, tested, placed; email not set up; AI not tried.
const items = ( overrides = {} ) =>
	[
		{ id: 'build', done: true, url: 'b', title: 'Contact' },
		{ id: 'publish', done: true, url: 'p' },
		{ id: 'test', done: true, url: 't' },
		{ id: 'mail', done: false, url: 'm' },
		{
			id: 'site',
			done: true,
			url: 's',
			form_id: 5,
			placed_on: 'Contact us',
		},
		{ id: 'entry', done: false, url: 'https://x.test/form/contact' },
		{ id: 'ai', done: false, url: 'a', optional: true },
	].map( ( item ) => ( { ...item, ...( overrides[ item.id ] || {} ) } ) );

describe( 'GetStartedList', () => {
	const list = ( state ) => {
		window.srfm_admin = { get_started: { show: true, ...state } };
		return mount( GetStartedList );
	};
	afterEach( () => {
		unmount();
		delete window.srfm_admin;
		apiFetch.mockClear();
	} );

	it( 'counts required steps only: not the test or optional rows', () => {
		const html = list( { items: items() } ).innerHTML;
		expect( html ).toContain( '3 of 4 done' );
		expect( html ).toContain( 'aria-valuenow="3"' );
		expect( html ).toContain( 'aria-valuemax="4"' );
		expect( html ).toContain( '1 step to go. Set up email delivery is next.' );
	} );

	it( 'gives the same count whether AI was tried or the test sent', () => {
		const html = list( {
			items: items( { ai: { done: true }, test: { done: false } } ),
		} ).innerHTML;
		expect( html ).toContain( '3 of 4 done' );
	} );

	it( 'leaves email out of the count when it already worked', () => {
		const html = list( {
			items: items( { mail: { done: true } } ),
		} ).innerHTML;
		expect( html ).toContain( '3 of 3 done' );
	} );

	it( 'keeps the same count in the minimised line', () => {
		const html = list( { items: items(), minimized: true } ).innerHTML;
		expect( html ).toContain( '3 of 4 done' );
		expect( html ).toContain( 'Next: Set up email delivery' );
	} );

	it( 'moves a received test to the completed list without counting it', () => {
		const container = list( { items: items() } );
		// Done, so no "Try it" and no button; listed with the completed steps.
		expect( container.textContent ).not.toContain( 'Try it' );
		expect( container.textContent ).toContain( 'Show completed steps (4)' );
		expect( container.textContent ).toContain( '3 of 4 done' );
		click( buttonByText( container, 'Show completed steps (4)' ) );
		expect( container.textContent ).toContain( 'Test response received' );
		expect( container.textContent ).not.toContain( 'Complete' );
	} );

	it( 'offers the test as something to try until one comes in', () => {
		const text = list( {
			items: items( { test: { done: false } } ),
		} ).textContent;
		expect( text ).toContain( 'Try it' );
		expect( text ).toContain( '3 of 4 done' );
	} );

	it( 'lists optional rows after the required open ones', () => {
		const text = list( {
			items: items( { site: { done: false } } ),
		} ).textContent;
		expect( text.indexOf( 'Optional: try AI' ) ).toBeGreaterThan(
			text.indexOf( 'Add your form to your site' )
		);
	} );

	it( 'names the email button the same as the editor', () => {
		const text = list( { items: items() } ).textContent;
		expect( text ).toContain( 'Set up email delivery' );
		expect( text ).not.toContain( 'SureMail (free)' );
	} );

	it( 'opens with the first step before any progress', () => {
		const text = list( {
			items: items( {
				build: { done: false },
				publish: { done: false },
				site: { done: false },
				test: { done: false },
			} ),
		} ).textContent;
		expect( text ).toContain( 'Get started with SureForms' );
		expect( text ).toContain(
			'Build a form first. Everything else follows from there.'
		);
	} );

	it( 'locks steps that need a form, then a published form', () => {
		let text = list( {
			items: items( {
				build: { done: false },
				publish: { done: false },
				site: { done: false },
				test: { done: false },
			} ),
		} ).textContent;
		expect( text ).toContain( 'Available once you have a form' );
		expect( text ).not.toContain( 'Open form' );
		unmount();

		text = list( {
			items: items( {
				publish: { done: false },
				site: { done: false },
				test: { done: false },
			} ),
		} ).textContent;
		expect( text ).toContain( 'Available once your form is published' );
		expect( text ).toContain( 'Publish it' );
		expect( text ).not.toContain( 'Add to your site' );
	} );

	it( 'shows what each done step achieved', () => {
		const container = list( { items: items() } );
		click( buttonByText( container, 'Show completed steps (4)' ) );
		const text = container.textContent;
		expect( text ).toContain( 'Contact created' );
		expect( text ).toContain( 'Form published' );
		expect( text ).toContain( 'On page "Contact us"' );
	} );

	it( 'offers the import row only when there is something to import', () => {
		const importState = { from: [ 'WPForms' ], url: 'imp' };
		let text = list( { items: items(), import: importState } ).textContent;
		expect( text ).toContain( 'Already collecting responses elsewhere?' );
		expect( text ).toContain(
			'Bring your forms and entries across from WPForms.'
		);
		unmount();
		text = list( { items: items(), import: null } ).textContent;
		expect( text ).not.toContain( 'Already collecting responses elsewhere?' );
	} );

	it( 'shows the ready header with the link once setup is done', () => {
		const container = list( {
			items: items( {
				mail: { done: true },
				entry: { instant: true },
			} ),
		} );
		expect( container.textContent ).toContain(
			"You're ready to collect responses"
		);
		const link = [ ...container.querySelectorAll( 'a' ) ].find(
			( a ) => a.textContent === 'https://x.test/form/contact'
		);
		expect( link.getAttribute( 'href' ) ).toBe( 'https://x.test/form/contact' );
		expect( link.getAttribute( 'target' ) ).toBe( '_blank' );
		expect( buttonByText( container, 'Copy link' ) ).toBeTruthy();
	} );

	it( 'copies the link, and copes when the browser refuses', async () => {
		const items0 = items( {
			mail: { done: true },
			entry: { instant: true },
		} );
		const writeText = jest.fn( () => Promise.resolve() );
		Object.defineProperty( window.navigator, 'clipboard', {
			value: { writeText },
			configurable: true,
		} );
		const container = list( { items: items0 } );
		await act( async () => {
			buttonByText( container, 'Copy link' ).click();
		} );
		expect( writeText ).toHaveBeenCalledWith( 'https://x.test/form/contact' );
		expect( container.textContent ).toContain( 'Copied' );
		unmount();

		writeText.mockImplementation( () => Promise.reject( new Error() ) );
		const again = list( { items: items0 } );
		await act( async () => {
			buttonByText( again, 'Copy link' ).click();
		} );
		expect( again.textContent ).not.toContain( 'Copied' );
		delete window.navigator.clipboard;
	} );

	it( 'counts email once it is fixed during the visit', async () => {
		window.open = jest.fn();
		const container = list( {
			items: items( { mail: { install: true } } ),
		} );
		expect( container.textContent ).toContain( '3 of 4 done' );
		click( buttonByText( container, 'Set up email delivery' ) );
		apiFetch.mockImplementationOnce( () =>
			Promise.resolve( { items: items( { mail: { done: true } } ) } )
		);
		await act( async () => {
			window.dispatchEvent( new window.Event( 'focus' ) );
		} );
		expect( container.textContent ).toContain( '4 of 4 done' );
		delete window.open;
	} );

	it( 'keeps email counted after it breaks and is fixed again', async () => {
		// A hash link: jsdom can't follow any other.
		const ai = { url: '#ai' };
		const container = list( { items: items( { mail: { done: true }, ai } ) } );
		expect( container.textContent ).toContain( '3 of 3 done' );
		const refresh = async ( mail ) => {
			// Back from a step opened in another tab.
			click( buttonByText( container, 'Try AI' ) );
			apiFetch.mockImplementationOnce( () =>
				Promise.resolve( { items: items( { mail, ai } ) } )
			);
			await act( async () => {
				window.dispatchEvent( new window.Event( 'focus' ) );
			} );
		};
		await refresh( { done: false, failed: true } );
		expect( container.textContent ).toContain( '3 of 4 done' );
		await refresh( { done: true } );
		expect( container.textContent ).toContain( '4 of 4 done' );
	} );

	it( 'keeps import mode free of locks and the import row', () => {
		const text = list( {
			items: [
				{
					id: 'imported',
					done: true,
					count: 2,
					source: 'WPForms',
				},
				{
					id: 'publish_import',
					done: false,
					url: 'r',
					title: 'Contact',
				},
				{ id: 'swap', done: false, url: 'w', source: 'WPForms' },
				{ id: 'test', done: false, url: 't' },
				{ id: 'mail', done: false, url: 'm' },
				{ id: 'entry', done: false, url: 'e' },
				{ id: 'ai', done: false, url: 'a', optional: true },
			],
			import: { from: [ 'WPForms' ], url: 'imp' },
		} ).textContent;
		expect( text ).not.toContain( 'Available once' );
		expect( text ).not.toContain( 'Already collecting responses elsewhere?' );
		expect( text ).toContain( '1 of 4 done' );
		expect( text ).toContain( 'Review and publish' );
	} );

	it( 'dismisses the ready header and tells the server', () => {
		const container = list( {
			items: items( { mail: { done: true } } ),
		} );
		click( container.querySelector( 'button[aria-label="Dismiss"]' ) );
		expect( container.textContent ).not.toContain(
			"You're ready to collect responses"
		);
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/sureforms/v1/get-started/ready-dismiss',
			method: 'POST',
		} );
	} );

	it( 'keeps the ready header away once dismissed', () => {
		const text = list( {
			items: items( { mail: { done: true } } ),
			ready_dismissed: true,
		} ).textContent;
		expect( text ).not.toContain( "You're ready to collect responses" );
	} );
} );

describe( 'FirstEntryQuestion', () => {
	beforeEach( () => {
		window.srfm_admin = { get_started: { ask_feedback: true } };
	} );
	afterEach( () => {
		unmount();
		delete window.srfm_admin;
		apiFetch.mockClear();
	} );

	it( 'asks with a thumb up and down, and no Premium pitch', () => {
		const container = mount( FirstEntryQuestion );
		expect( container.textContent ).toContain(
			'Is this form working for you?'
		);
		expect( container.querySelector( '[aria-label="Yes"]' ) ).toBeTruthy();
		expect( container.querySelector( '[aria-label="No"]' ) ).toBeTruthy();
		click( container.querySelector( '[aria-label="No"]' ) );
		expect( container.textContent ).not.toContain( 'Premium' );
	} );

	it.each( [
		[ 'Yes', 'up', 'Thanks. Glad it does the job.' ],
		[ 'No', 'down', 'Thanks for telling us. It helps us improve SureForms.' ],
	] )( 'sends %s as %s', ( label, value, reply ) => {
		const container = mount( FirstEntryQuestion );
		click( container.querySelector( `[aria-label="${ label }"]` ) );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/sureforms/v1/get-started/entry-feedback',
			method: 'POST',
			data: { answer: value },
		} );
		expect( container.textContent ).toContain( reply );
	} );
} );
