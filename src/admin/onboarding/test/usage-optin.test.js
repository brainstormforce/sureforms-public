/* eslint-env jest */
/**
 * The usage tracking checkbox: it follows the site's saved choice, an untick
 * is saved at once, a tick waits for the owner to continue, and a failed save never
 * throws into the setup.
 */
jest.mock(
	'@bsf/force-ui',
	() => {
		const { createElement: h } = jest.requireActual( '@wordpress/element' );
		return {
			Checkbox: ( { checked, onChange } ) =>
				h( 'input', {
					type: 'checkbox',
					checked,
					onChange: ( e ) => onChange( e.target.checked ),
				} ),
		};
	},
	{ virtual: true }
);
jest.mock( '@wordpress/api-fetch', () => jest.fn( () => Promise.resolve() ) );

global.IS_REACT_ACT_ENVIRONMENT = true;

// The state module reads srfm_admin as it loads, so everything, React
// included, is loaded per test.
let act;
const mount = ( preselected ) => {
	jest.resetModules();
	window.srfm_admin = { onboarding_usage_optin: preselected };
	const { createElement: h, createRoot, Fragment } = require( '@wordpress/element' );
	// eslint-disable-next-line import/no-extraneous-dependencies
	act = require( 'react' ).act;
	global.React = { createElement: h, Fragment };
	const apiFetch = require( '@wordpress/api-fetch' );
	apiFetch.mockClear();
	const { OnboardingProvider } = require( '../onboarding-state' );
	const { default: UsageOptin, saveUsageOptin } = require( '../components/usage-optin' );
	const container = document.createElement( 'div' );
	document.body.appendChild( container );
	const root = createRoot( container );
	act( () =>
		root.render( h( OnboardingProvider, null, h( UsageOptin ) ) )
	);
	return {
		root,
		apiFetch,
		saveUsageOptin,
		box: container.querySelector( 'input' ),
	};
};

describe( 'usage tracking checkbox', () => {
	let view;
	afterEach( () => {
		act( () => view.root.unmount() );
		document.body.innerHTML = '';
		delete window.srfm_admin;
	} );

	it( 'starts as the server says and saves nothing by being shown', () => {
		view = mount( true );
		expect( view.box.checked ).toBe( true );
		expect( view.apiFetch ).not.toHaveBeenCalled();
		act( () => view.root.unmount() );

		view = mount( false );
		expect( view.box.checked ).toBe( false );
	} );

	it( 'saves an untick at once, and leaves a tick for the continue button', () => {
		view = mount( true );
		act( () => view.box.click() );
		expect( view.box.checked ).toBe( false );
		expect( view.apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( view.apiFetch.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			path: '/sureforms/v1/onboarding/usage-optin',
			data: { enabled: false },
		} );

		act( () => view.box.click() );
		expect( view.box.checked ).toBe( true );
		expect( view.apiFetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'resolves when the save fails', async () => {
		view = mount( true );
		view.apiFetch.mockImplementationOnce( () =>
			Promise.reject( new Error( 'offline' ) )
		);
		await expect( view.saveUsageOptin( true ) ).resolves.toBeUndefined();
	} );
} );
