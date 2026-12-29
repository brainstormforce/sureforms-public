/* eslint-env jest */
/**
 * Where the usage tracking checkbox is, and which exits save it: finishing
 * from the second screen does, Browse all templates on Goal does not.
 */
jest.mock(
	'@bsf/force-ui',
	() => {
		const { createElement: h } = jest.requireActual( '@wordpress/element' );
		const Box = ( { children } ) => h( 'div', null, children );
		return {
			Alert: Box,
			Container: Box,
			Skeleton: Box,
			Text: Box,
			Loader: Box,
			TextArea: () => null,
			Button: ( { children, onClick, disabled } ) =>
				h( 'button', { onClick, disabled }, children ),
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
jest.mock( 'lucide-react', () => new Proxy( {}, { get: () => () => null } ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn( () => Promise.resolve( {} ) ) );
jest.mock( '../components', () => ( {
	Divider: () => null,
	Header: () => null,
	Intro: () => null,
} ) );
jest.mock( '../components/navigation-buttons', () => ( {
	__esModule: true,
	default: ( { continueProps } ) => {
		const { createElement: h } = jest.requireActual( '@wordpress/element' );
		return continueProps
			? h( 'button', { onClick: continueProps.onClick }, continueProps.text )
			: null;
	},
} ) );
jest.mock( '../hooks', () => ( {
	useOnboardingNavigation: () => ( { navigateToNextRoute: jest.fn() } ),
} ) );
jest.mock( '../finish-setup', () => ( {
	__esModule: true,
	default: jest.fn( () => Promise.resolve() ),
} ) );
jest.mock( '../pages/ready', () => ( {
	loadTemplates: () => Promise.resolve(),
	prefetchGoal: () => {},
} ) );
jest.mock(
	'@Utils/form-start',
	() => ( { reloadAddNewForm: jest.fn(), setStartChoice: jest.fn() } ),
	{ virtual: true }
);
jest.mock( '@Utils/Helpers', () => ( { cn: () => '' } ), { virtual: true } );
jest.mock(
	'@Admin/settings/migration/api',
	() => ( {
		importForms: jest.fn( () =>
			Promise.resolve( { imported: [ { edit_url: '#edit' } ], failed: [], unsupported_fields: [] } )
		),
	} ),
	{ virtual: true }
);
jest.mock( '../components/source-migration-card', () => ( {
	__esModule: true,
	default: () => null,
} ) );

global.IS_REACT_ACT_ENVIRONMENT = true;
window.srfm_admin = { onboarding_usage_optin: true, site_url: '' };
global.srfm_admin = window.srfm_admin;

const { createElement: h, createRoot, Fragment, useEffect } = require( '@wordpress/element' );
// eslint-disable-next-line import/no-extraneous-dependencies
const { act } = require( 'react' );
global.React = { createElement: h, Fragment };
const apiFetch = require( '@wordpress/api-fetch' );
const finishSetup = require( '../finish-setup' ).default;
const { OnboardingProvider, useOnboardingState } = require( '../onboarding-state' );

const savedOptins = () =>
	apiFetch.mock.calls
		.filter( ( [ { path } ] ) => path?.includes( 'usage-optin' ) )
		.map( ( [ { data } ] ) => data.enabled );

const click = ( container, text ) =>
	act( async () => {
		[ ...container.querySelectorAll( 'button' ) ]
			.find( ( b ) => b.textContent.includes( text ) )
			.click();
	} );

describe( 'usage tracking checkbox per screen', () => {
	let root;
	let container;
	const show = ( screen ) => {
		container = document.createElement( 'div' );
		document.body.appendChild( container );
		root = createRoot( container );
		return act( async () =>
			root.render( h( OnboardingProvider, null, h( screen ) ) )
		);
	};

	beforeEach( () => jest.clearAllMocks() );
	afterEach( () => act( () => root.unmount() ) );

	it( 'is not on Goal, and Browse all templates turns nothing on', async () => {
		await show( require( '../pages/goal' ).default );
		expect( container.querySelector( 'input' ) ).toBeNull();

		await click( container, 'Browse all templates' );
		await click( container, 'See Templates' );
		expect( finishSetup ).toHaveBeenCalledTimes( 1 );
		expect( savedOptins() ).toEqual( [] );
	} );

	it( 'is on the import result, and is saved from there', async () => {
		const ImportForms = require( '../pages/import-forms' ).default;
		const Screen = () => {
			const [ { migrationDetectionLoaded }, actions ] = useOnboardingState();
			useEffect( () => {
				actions.setMigrationSources( [
					{ key: 'wpforms', title: 'WPForms', installed: true, form_count: 1, pending_count: 1 },
				] );
				// eslint-disable-next-line react-hooks/exhaustive-deps
			}, [] );
			return migrationDetectionLoaded ? h( ImportForms ) : null;
		};
		await show( Screen );
		expect( container.querySelector( 'input[type=checkbox]' ) ).toBeNull();

		await click( container, 'Import 1 form' );
		expect( container.querySelector( 'input[type=checkbox]' ).checked ).toBe( true );
		expect( savedOptins() ).toEqual( [] );

		await click( container, 'Review and publish it' );
		expect( savedOptins() ).toEqual( [ true ] );
	} );
} );
