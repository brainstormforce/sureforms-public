/* eslint-env jest */
/**
 * The after-publish panel: the "how easy" thanks, the held extras, the
 * "is now live" line, the test popup's footer and the test-recipient clear.
 */
jest.mock(
	'@bsf/force-ui',
	() => {
		const { createElement: h } = jest.requireActual( '@wordpress/element' );
		const pass = ( tag ) =>
			// eslint-disable-next-line no-unused-vars -- Props Force UI uses, not the DOM.
			( { children, size, weight, color, variant, icon, iconPosition, design, exitOnEsc, scrollLock, open, setOpen, ...props } ) =>
				h( tag, props, icon, children );
		const Button = ( { tag, children, onClick, href, disabled } ) =>
			h( tag || 'button', { onClick, href, disabled }, children );
		const Dialog = pass( 'div' );
		[ 'Backdrop', 'Panel', 'Header', 'Title', 'Description', 'Body' ].forEach(
			( key ) => ( Dialog[ key ] = pass( 'div' ) )
		);
		Dialog.CloseButton = ( { onClick } ) =>
			h( 'button', { onClick, 'data-close': '1' }, 'close' );
		return {
			Button,
			Checkbox: () => null,
			Dialog,
			Input: ( { value, onChange, id } ) =>
				h( 'input', {
					id,
					value: value || '',
					onChange: ( e ) => onChange( e.target.value ),
				} ),
			Label: pass( 'label' ),
			Loader: () => null,
			ProgressBar: () => null,
			Text: pass( 'span' ),
			Title: ( { title } ) => h( 'h3', null, title ),
		};
	},
	{ virtual: true }
);
jest.mock(
	'@wordpress/data',
	() => ( {
		useSelect: ( cb ) =>
			cb( () => ( {
				getPermalink: () => 'https://example.test/form/',
				getCurrentPostAttribute: () => global.srfmTestStatus,
				getEditedPostAttribute: ( key ) =>
					'meta' === key ? global.srfmTestMeta : 'Contact',
			} ) ),
		useDispatch: () => ( { editPost: () => {}, savePost: () => {} } ),
		select: () => ( { getEditedPostAttribute: () => ( {} ) } ),
	} ),
	{ virtual: true }
);
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( 'lucide-react', () => {
	const icon = () => null;
	return {
		AlertTriangle: icon,
		ArrowRight: icon,
		Check: icon,
		ExternalLink: icon,
		Sparkles: icon,
	};
} );
jest.mock(
	'@Admin/components/share-form/AddToSiteDialog',
	() => () => null,
	{ virtual: true }
);
jest.mock(
	'@Admin/components/share-form/utils',
	() => ( { trackShare: () => {}, useDialogRoot: () => global.document.body } ),
	{ virtual: true }
);
jest.mock( '@Utils/Helpers', () => ( { cn: () => '' } ), { virtual: true } );
jest.mock(
	'@Admin/components/get-started/step-copy',
	() => {
		const copy = () => ( { title: 'title', text: 'text', action: 'Add' } );
		return {
			countsTowardsDone: jest.requireActual(
				'../../components/get-started/step-copy'
			).countsTowardsDone,
			mailActionLabel: ( failed ) =>
				failed ? 'Fix email delivery' : 'Set up email delivery',
			mailStepCopy: copy,
			siteStepCopy: copy,
			stripeStepCopy: copy,
			testStepCopy: copy,
		};
	},
	{ virtual: true }
);
jest.mock( '../components/PraiseDialog', () => () => null );

import { createElement, createRoot, Fragment } from '@wordpress/element';
// eslint-disable-next-line import/no-extraneous-dependencies
import { act } from 'react';
import apiFetch from '@wordpress/api-fetch';
import PublishNextSteps from '../components/PublishNextSteps';

global.IS_REACT_ACT_ENVIRONMENT = true;
global.React = { createElement, Fragment };

let editorState;
let mailStatus;
let entries;

const flush = async ( ms = 0 ) => {
	await act( async () => {
		jest.advanceTimersByTime( ms );
		await Promise.resolve();
		await Promise.resolve();
		await Promise.resolve();
	} );
};

const mount = async () => {
	const container = document.createElement( 'div' );
	document.body.appendChild( container );
	const root = createRoot( container );
	await act( async () =>
		root.render( createElement( PublishNextSteps, { formId: 7 } ) )
	);
	await flush();
	return { container, root };
};

const click = async ( label ) => {
	const button = [ ...document.querySelectorAll( 'button' ) ].find(
		( el ) => el.textContent.trim() === label
	);
	if ( ! button ) {
		throw new Error( `No button "${ label }"` );
	}
	await act( async () => {
		button.dispatchEvent( new window.MouseEvent( 'click', { bubbles: true } ) );
	} );
	await flush();
};

const calls = ( path ) =>
	apiFetch.mock.calls
		.map( ( [ args ] ) => args )
		.filter( ( args ) => args.path === path );

beforeEach( () => {
	jest.useFakeTimers();
	document.body.innerHTML = '';
	global.srfmTestStatus = 'publish';
	global.srfmTestMeta = {
		_srfm_email_notification: [
			{ status: true, email_to: 'owner@example.test' },
		],
	};
	window.srfmPublishSteps = {
		ask_mood: true,
		ask_tips: false,
		ai_connected: true,
		entries_url: 'https://example.test/entries',
		mail_url: 'https://example.test/mail',
	};
	editorState = { embedded_on: null, mail_ok: true };
	mailStatus = { state: 'ready' };
	entries = { total: 0, entries: [] };
	apiFetch.mockReset();
	apiFetch.mockImplementation( ( { path } ) => {
		if ( path.startsWith( '/sureforms/v1/get-started/editor' ) ) {
			return Promise.resolve( editorState );
		}
		if ( path.startsWith( '/sureforms/v1/entries/list' ) ) {
			return Promise.resolve( entries );
		}
		if ( path === '/sureforms/v1/email-delivery/status' ) {
			return Promise.resolve( mailStatus );
		}
		if ( path === '/sureforms/v1/get-started/test-recipient' ) {
			return Promise.resolve( { token: 'tok' } );
		}
		return Promise.resolve( {} );
	} );
} );

afterEach( () => {
	jest.useRealTimers();
	delete window.srfmPublishSteps;
} );

const useTestAddress = async ( email ) => {
	await click( 'Change' );
	const input = document.getElementById( 'srfm-test-recipient' );
	await act( async () => {
		const setter = Object.getOwnPropertyDescriptor(
			window.HTMLInputElement.prototype,
			'value'
		).set;
		setter.call( input, email );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	await click( 'Use this address' );
};

describe( 'PublishNextSteps', () => {
	it( 'holds the extras and replaces "is now live" until the form is reachable', async () => {
		await mount();
		const text = document.body.textContent;
		expect( text ).not.toContain( 'How easy was it to create your form?' );
		expect( text ).toContain( 'Next up' );
		expect( text ).toContain(
			'Published. Add it to a page so visitors can reach it.'
		);
		expect( document.body.querySelector( 'style' ).textContent ).toContain(
			'.post-publish-panel__postpublish-header'
		);
	} );

	it( 'shows the extras and the page link once the form is on a page', async () => {
		editorState.embedded_on = {
			title: 'Contact us',
			url: 'https://example.test/contact/',
		};
		await mount();
		const text = document.body.textContent;
		expect( text ).toContain( 'How easy was it to create your form?' );
		expect( text ).toContain( 'On page: "Contact us"' );
		expect( text ).not.toContain( 'Next up' );
		expect( document.body.querySelector( 'style' ) ).toBeNull();
	} );

	it( 'thanks in place for "Neither", sends no reason, then the thanks goes', async () => {
		editorState.embedded_on = { title: 'Contact us', url: '' };
		await mount();
		await click( 'Neither easy nor difficult' );

		const [ mood ] = calls( '/sureforms/v1/get-started/mood' );
		expect( mood.data ).toEqual( { mood: 'okay', form_id: 7 } );
		expect( document.body.textContent ).toContain(
			'Thanks for your feedback.'
		);

		await flush( 4000 );
		expect( document.body.textContent ).not.toContain(
			'Thanks for your feedback.'
		);
		expect( document.body.textContent ).not.toContain(
			'How easy was it to create your form?'
		);
	} );

	it( 'offers email set-up after a test, and clears the test-only recipient', async () => {
		editorState.embedded_on = { title: 'Contact us', url: '' };
		mailStatus = { state: 'not_configured' };
		await mount();

		await click( 'Open form to test' );
		await click( 'Change' );
		const input = document.getElementById( 'srfm-test-recipient' );
		await act( async () => {
			const setter = Object.getOwnPropertyDescriptor(
				window.HTMLInputElement.prototype,
				'value'
			).set;
			setter.call( input, 'test@example.test' );
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await click( 'Use this address' );

		entries = { total: 1, entries: [ { ID: 3 } ] };
		await flush( 3000 );

		expect( document.body.textContent ).toContain(
			"Email delivery isn't set up, so no notification was sent."
		);
		expect( calls( '/sureforms/v1/get-started/test-recipient' ) ).toHaveLength(
			1
		);

		await click( 'Next: set up email delivery' );
		await flush( 0 );

		const clears = calls( '/sureforms/v1/get-started/test-recipient' ).filter(
			( args ) => args.data.clear
		);
		expect( clears ).toEqual( [
			expect.objectContaining( { data: { form_id: 7, clear: true } } ),
		] );
		// On to the email popup.
		expect( document.querySelector( 'iframe' ).getAttribute( 'src' ) ).toContain(
			'example.test/mail'
		);
	} );

	it( 'says where the notification went, and just closes, when email works', async () => {
		editorState.embedded_on = { title: 'Contact us', url: '' };
		await mount();
		await click( 'Open form to test' );
		entries = { total: 1, entries: [ { ID: 3 } ] };
		await flush( 3000 );

		expect( document.body.textContent ).toContain(
			'Notification sent to owner@example.test.'
		);
		await click( 'Done' );
		await flush( 0 );
		expect( document.querySelector( 'iframe' ) ).toBeNull();
		// No test-only recipient was set, so nothing to clear.
		expect(
			calls( '/sureforms/v1/get-started/test-recipient' )
		).toHaveLength( 0 );
		// The row is ticked (no "Try it" now), and links the response.
		expect( document.body.textContent ).not.toContain( 'Try it' );
		expect( document.body.textContent ).toContain( 'View test response' );
	} );

	it( 'keeps WordPress\'s own line for a scheduled form', async () => {
		global.srfmTestStatus = 'future';
		await mount();
		expect( document.body.textContent ).not.toContain(
			'Published. Add it to a page so visitors can reach it.'
		);
		expect( document.body.querySelector( 'style' ) ).toBeNull();
	} );

	it( 'names the test address when the popup closes before the test is seen', async () => {
		editorState.embedded_on = { title: 'Contact us', url: '' };
		await mount();
		await click( 'Open form to test' );
		await useTestAddress( 'test@example.test' );

		// Submitted, then closed before the next poll saw it.
		entries = { total: 1, entries: [ { ID: 3 } ] };
		await click( 'close' );
		await flush( 0 );

		expect( document.body.textContent ).toContain(
			'Your test response sent a notification to test@example.test.'
		);
		const clears = calls( '/sureforms/v1/get-started/test-recipient' ).filter(
			( args ) => args.data.clear
		);
		expect( clears ).toHaveLength( 1 );
	} );

	it( 'drops the test address when the popup closes with no test', async () => {
		editorState.embedded_on = { title: 'Contact us', url: '' };
		await mount();
		await click( 'Open form to test' );
		await useTestAddress( 'test@example.test' );

		await click( 'close' );
		await flush( 0 );

		expect( document.body.textContent ).toContain(
			'No test response received yet.'
		);
		expect( document.body.textContent ).not.toContain( 'test@example.test' );
	} );

	it( 'says the site could not send when delivery is set up but failing', async () => {
		editorState.embedded_on = { title: 'Contact us', url: '' };
		mailStatus = { state: 'attention' };
		await mount();
		await click( 'Open form to test' );
		entries = { total: 1, entries: [ { ID: 3 } ] };
		await flush( 3000 );

		const text = document.body.textContent;
		expect( text ).toContain( "Your site couldn't send the notification." );
		expect( text ).not.toContain( "Email delivery isn't set up" );
		await click( 'Next: fix email delivery' );
	} );

	it( 'leaves email delivery out of the count when it already works', async () => {
		editorState.embedded_on = { title: 'Contact us', url: '' };
		await mount();
		expect( document.body.textContent ).toContain( '2 of 2 checks complete' );
	} );
} );
