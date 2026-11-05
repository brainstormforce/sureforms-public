import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useLayoutEffect, useState } from '@wordpress/element';
import { useLocation, useNavigate, Outlet } from 'react-router-dom';
import { Topbar, ProgressSteps, Button, Text } from '@bsf/force-ui';
import { XIcon } from 'lucide-react';
import { useOnboardingNavigation } from './hooks';
import {
	OnboardingProvider,
	useOnboardingState,
	clearOnboardingStorage,
} from './onboarding-state';
import apiFetch from '@wordpress/api-fetch';
import ICONS from '@Admin/components/template-picker/components/icons';
import { listSources } from '@Admin/settings/migration/api';

const NavBar = () => {
	const { getCurrentStepNumber, getVisibleRoutes } =
		useOnboardingNavigation();
	const { pathname } = useLocation();
	const [ onboardingState, actions ] = useOnboardingState();
	const [ isExiting, setIsExiting ] = useState( false );

	// Do not include the final thank-you page in progress indicators, and
	// hide the bar entirely once the user reaches it — there is nothing left
	// to track at that point.
	const totalSteps = Math.max( getVisibleRoutes().length - 1, 1 );
	const showProgress = pathname !== '/onboarding/done';

	// Function to handle exit with proper state updates
	const handleExit = () => {
		// Prevent multiple clicks
		if ( isExiting ) {
			return;
		}
		setIsExiting( true );

		// Mark as exited early
		actions.setExitedEarly( true );

		// Clear all onboarding storage data
		actions.clearStorage();

		// Run the sureforms_dismiss_pointer AJAX action to properly dismiss the pointer
		apiFetch( {
			url: srfm_admin?.ajax_url,
			method: 'POST',
			headers: {
				'Content-Type':
					'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: new URLSearchParams( {
				action: 'sureforms_dismiss_pointer',
				pointer_nonce: srfm_admin?.pointer_nonce,
			} ).toString(),
		} );

		// Use setTimeout to ensure state updates are processed
		setTimeout( () => {
			// Complete onboarding and save analytics data
			apiFetch( {
				path: '/sureforms/v1/onboarding/set-status',
				method: 'POST',
				data: {
					completed: 'yes',
					analyticsData: {
						...onboardingState.analytics,
						exitedEarly: true,
						completed: false,
					},
				},
			} ).then( () => {
				window.location.href = srfm_admin.sureforms_dashboard_url;
			} );
		}, 100 );
	};

	return (
		<Topbar className="p-5 bg-background-secondary">
			<Topbar.Left>
				<Topbar.Item>{ ICONS.logo }</Topbar.Item>
			</Topbar.Left>
			<Topbar.Middle align="center">
				{ showProgress && (
					<Topbar.Item className="md:block hidden">
						<ProgressSteps
							completedVariant="number"
							currentStep={ getCurrentStepNumber() }
							size="md"
							type="inline"
							variant="number"
							lineClassName="w-[128px]"
						>
							{ Array.from( { length: totalSteps }, ( _, index ) => (
								<ProgressSteps.Step key={ index } size="md" />
							) ) }
						</ProgressSteps>
					</Topbar.Item>
				) }
				{ showProgress && (
					<Topbar.Item>
						<Text size={ 12 } color="secondary">
							{ sprintf(
								/* translators: 1: current step number, 2: number of steps. */
								__( 'Step %1$d of %2$d', 'sureforms' ),
								getCurrentStepNumber(),
								totalSteps
							) }
						</Text>
					</Topbar.Item>
				) }
			</Topbar.Middle>
			<Topbar.Right>
				<Topbar.Item>
					<Button
						className="no-underline"
						onClick={ handleExit }
						icon={ <XIcon /> }
						size="xs"
						variant="ghost"
						iconPosition="right"
						disabled={ isExiting }
					>
						{ __( 'Exit Guided Setup', 'sureforms' ) }
					</Button>
				</Topbar.Item>
			</Topbar.Right>
		</Topbar>
	);
};

const NavigationGuard = () => {
	const location = useLocation();
	const navigate = useNavigate();
	const { checkRequiredStep } = useOnboardingNavigation();

	// Check if the user is authorized to access this step
	useLayoutEffect( () => {
		const redirectUrl = checkRequiredStep();
		if ( redirectUrl ) {
			navigate( redirectUrl, { replace: true } );
		}
	}, [ location.pathname, checkRequiredStep, navigate ] );

	return null;
};

// Inner component that uses onboarding state
const OnboardingContent = () => {
	const location = useLocation();
	const [ , actions ] = useOnboardingState();

	// Add body class for onboarding-specific styles
	useEffect( () => {
		document.body.classList.add( 'sureforms-onboarding-page' );

		return () => {
			document.body.classList.remove( 'sureforms-onboarding-page' );
		};
	}, [] );

	// Probe the migration sources REST endpoint once on boot so the
	// /onboarding/import-forms step can decide whether to render. We
	// fail-closed on errors (the step stays hidden; users still reach it
	// via Settings → Migration).
	useEffect( () => {
		let cancelled = false;
		listSources()
			.then( ( res ) => {
				if ( cancelled ) {
					return;
				}
				const sources = Array.isArray( res?.sources )
					? res.sources
					: [];
				actions.setMigrationSources( sources );
			} )
			.catch( () => {
				if ( cancelled ) {
					return;
				}
				actions.setMigrationSources( [] );
			} );
		return () => {
			cancelled = true;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	// Record each step as it is reached, for the steps_viewed / last_step
	// analytics properties. The step name is the last path segment.
	useEffect( () => {
		actions.markStepViewed(
			location.pathname.replace( /^\/onboarding\/?/, '' ) || 'welcome'
		);
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ location.pathname ] );

	// Clear when on the done page
	useEffect( () => {
		if ( location.pathname === '/onboarding/done' ) {
			actions.clearStorage();
		}
	}, [ location.pathname, actions ] );

	return (
		<div className="bg-background-secondary h-full space-y-7 pb-10 [@media(max-height:820px)]:space-y-3 [@media(max-height:820px)]:pb-4">
			{ /* Header */ }
			<NavBar />
			{ /* Content */ }
			<div className="p-7 w-full h-full [@media(max-height:820px)]:py-3">
				<div className="w-full h-full max-w-2xl border-0.5 border-solid border-border-subtle bg-background-primary shadow-sm rounded-xl mx-auto p-6">
					<Outlet />
				</div>
			</div>
		</div>
	);
};

// Main layout component that provides the context
const OnboardingLayout = () => {
	// Clear session storage when unmounting the entire layout
	useEffect( () => {
		return () => {
			// Use the imported clearOnboardingStorage directly
			clearOnboardingStorage();
		};
	}, [] );

	return (
		<OnboardingProvider>
			{ /* Navigation guard to check required state for each step */ }
			<NavigationGuard />
			<OnboardingContent />
		</OnboardingProvider>
	);
};

export default OnboardingLayout;
