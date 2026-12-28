import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
	HashRouter as Router,
	Routes,
	Route,
	Navigate,
} from 'react-router-dom';
import Dashboard from './Dashboard';
import EmailSetup from './EmailSetup';
import {
	OnboardingLayout,
	Ready,
	Goal,
	Connect,
	EmailDelivery,
	PremiumFeatures,
	UserDetails,
	ImportForms,
	CacheConflict,
	Done,
} from '../onboarding';
import '../tw-base.scss';
import '../onboarding/styles.scss';

// One definition for both Router branches below. Keeping two hand-maintained
// copies is how `cache-conflict` ended up registered in only one of them: a
// missing path falls through to `*`, which unmounts OnboardingLayout and wipes
// the wizard's state mid-flow.
const ONBOARDING_ROUTES = [
	// No screen of its own: kept so older links still open the first step.
	[ 'welcome', null ],
	[ 'goal', <Goal key="goal" /> ],
	[ 'ready', <Ready key="ready" /> ],
	[ 'connect', <Connect key="connect" /> ],
	[ 'email-delivery', <EmailDelivery key="email-delivery" /> ],
	[ 'premium-features', <PremiumFeatures key="premium-features" /> ],
	[ 'import-forms', <ImportForms key="import-forms" /> ],
	[ 'cache-conflict', <CacheConflict key="cache-conflict" /> ],
	[ 'user-details', <UserDetails key="user-details" /> ],
	[ 'done', <Done key="done" /> ],
];

const renderOnboardingRoutes = () => (
	<Route path="/onboarding" element={ <OnboardingLayout /> }>
		{ ONBOARDING_ROUTES.map( ( [ path, element ] ) => (
			<Route key={ path } path={ path } element={ element } />
		) ) }
	</Route>
);

const APP = () => {
	const { onboarding_completed, onboarding_redirect } = srfm_admin || {};

	// If onboarding is not completed and this is an activation redirect, show onboarding.
	const shouldShowOnboarding = ! onboarding_completed || onboarding_redirect;

	if ( shouldShowOnboarding ) {
		return (
			<Router>
				<Routes>
					{ renderOnboardingRoutes() }
					<Route path="/email-setup" element={ <EmailSetup /> } />
					<Route
						path="*"
						element={ <Navigate to="/onboarding" replace /> }
					/>
				</Routes>
			</Router>
		);
	}

	// Show regular dashboard if onboarding is completed
	return (
		<Router>
			<Routes>
				<Route path="/" element={ <Dashboard /> } />
				{ renderOnboardingRoutes() }
				<Route path="/email-setup" element={ <EmailSetup /> } />
				<Route path="*" element={ <Dashboard /> } />
			</Routes>
		</Router>
	);
};

/**
 * Where an AI sign-in that ran in the editor's own tab returns to: the page
 * it started from when that is on this site, else the dashboard.
 *
 * @since 2.14.5
 * @return {string} URL.
 */
const aiReturnUrl = () => {
	const fallback = window.location.pathname + '?page=sureforms_menu';
	let stored = '';
	try {
		stored = window.sessionStorage.getItem( 'srfm_ai_return' ) || '';
		window.sessionStorage.removeItem( 'srfm_ai_return' );
	} catch ( e ) {}
	try {
		const url = new URL( stored, window.location.href );
		return stored &&
			url.origin === window.location.origin &&
			[ 'http:', 'https:' ].includes( url.protocol )
			? url.href
			: fallback;
	} catch ( e ) {
		return fallback;
	}
};

/**
 * The AI sign-in popup opened by the editor's after-publish panel comes back
 * here (`srfm_ai_popup`). Save the key, tell the editor, and close.
 *
 * @since 2.14.5
 * @return {boolean} True when this page is that popup.
 */
const finishAiPopup = () => {
	const params = new URLSearchParams( window.location.search );
	if ( ! params.has( 'srfm_ai_popup' ) ) {
		return false;
	}

	const done = ( success ) => {
		if ( window.opener ) {
			window.opener.postMessage(
				{ type: 'srfm-ai-connected', success },
				window.location.origin
			);
			window.close();
			return;
		}
		// Popups were blocked, so the sign-in ran in the editor's own tab,
		// which can't be closed: go back to where it started. Only when that
		// tab stored where it was: a real popup can lose its opener on the
		// way (a sign-in page that isolates itself), and it just closes; the
		// editor sees the connection on its own.
		let hasReturn = false;
		try {
			hasReturn = !! window.sessionStorage.getItem( 'srfm_ai_return' );
		} catch ( e ) {}
		if ( hasReturn ) {
			window.location.replace( aiReturnUrl() );
			return;
		}
		window.close();
	};

	const accessKey = params.get( 'access_key' );
	if ( ! accessKey ) {
		done( false );
		return true;
	}
	apiFetch( {
		path: '/sureforms/v1/handle-access-key',
		method: 'POST',
		data: { accessKey },
	} )
		.then( ( response ) => done( !! response?.success ) )
		.catch( () => done( false ) );
	return true;
};

( function () {
	const app = document.getElementById( 'srfm-dashboard-container' );

	document.addEventListener( 'DOMContentLoaded', function () {
		if ( null === app ) {
			return;
		}
		if ( finishAiPopup() ) {
			// Shown only if the browser keeps the window open.
			app.textContent = __(
				'Connecting… You can close this window.',
				'sureforms'
			);
			return;
		}
		const root = createRoot( app );
		root.render( <APP /> );
	} );
}() );
