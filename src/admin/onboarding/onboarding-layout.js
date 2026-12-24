import { __ } from '@wordpress/i18n';
import { useEffect, useLayoutEffect, useState } from '@wordpress/element';
import { useLocation, useNavigate, Outlet } from 'react-router-dom';
import {
	Topbar,
	ProgressSteps,
	Button,
	Text,
	DropdownMenu,
	Container,
	Loader,
} from '@bsf/force-ui';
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

/**
 * One-tap answers to "Why are you leaving?" on Exit Guided Setup, and where
 * each one takes the owner. The values must match Onboarding::EXIT_REASONS in
 * inc/onboarding.php.
 */
export const EXIT_REASONS = [
	{
		value: 'explore',
		label: __( 'I want to explore on my own', 'sureforms' ),
		// The Add New Form screen: start from scratch, AI or a template.
		url: 'admin.php?page=add-new-form',
	},
	{
		value: 'later',
		label: __( "I'll do this later", 'sureforms' ),
		// The dashboard, which then offers "Resume guided setup".
		url: null,
	},
	{
		value: 'other',
		label: __( 'Something else', 'sureforms' ),
		url: null,
	},
];

/**
 * Whether this run of Guided Setup was opened again after the owner already
 * finished it. Leaving it then just leaves: no exit question, and nothing
 * saved over the "completed" outcome (setup_outcome() in admin/analytics.php).
 * An owner whose last run ended with an exit (any answer, including "I'll do
 * this later", which the dashboard offers to resume) is asked as before.
 *
 * @param {Object} admin The localized srfm_admin data.
 * @return {boolean} Whether setup was already done.
 */
export const isSetupAlreadyDone = ( admin ) =>
	!! admin?.onboarding_completed &&
	! admin?.onboarding_resume &&
	! admin?.onboarding_exited_early;

// How long the first screen waits for the migration probe, in ms.
const PROBE_TIMEOUT = 5000;

/**
 * Save the step on the server. Fire and forget: a failed save must never get
 * in the way of setup.
 *
 * @param {string} step Step slug, the last path segment.
 * @param {string} goal Goal picked so far, '' for none.
 */
const recordStep = ( step, goal ) => {
	apiFetch( {
		path: '/sureforms/v1/onboarding/step',
		method: 'POST',
		data: { step, goal: goal || '' },
	} ).catch( () => {} );
};

export const NavBar = () => {
	const { getCurrentStepNumber, getStepLabels, getVisibleRoutes } =
		useOnboardingNavigation();
	const [ onboardingState, actions ] = useOnboardingState();
	const [ isExiting, setIsExiting ] = useState( false );
	const alreadyDone = isSetupAlreadyDone( window.srfm_admin );

	const currentStep = getCurrentStepNumber();
	const isMultiStep = getVisibleRoutes().length > 1;

	// Function to handle exit with proper state updates. exitReason is the
	// answer picked in the Exit menu, or null for "Exit without answering";
	// url is where that answer leads, the dashboard when empty. Once setup
	// was already done, it just goes to the dashboard (isSetupAlreadyDone).
	const handleExit = ( exitReason = null, url = null ) => {
		// Prevent multiple clicks
		if ( isExiting ) {
			return;
		}
		setIsExiting( true );

		if ( alreadyDone ) {
			actions.clearStorage();
			window.location.href = srfm_admin.sureforms_dashboard_url;
			return;
		}

		// Mark as exited early
		actions.setExitedEarly( true );

		// Clear all onboarding storage data
		actions.clearStorage();

		// Dismiss the pointer, then save the exit: one after the other, since
		// both rewrite the same srfm_options row.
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
		} )
			.catch( () => {} )
			.then( () =>
				apiFetch( {
					path: '/sureforms/v1/onboarding/set-status',
					method: 'POST',
					data: {
						completed: 'yes',
						analyticsData: {
							...onboardingState.analytics,
							exitedEarly: true,
							completed: false,
							exitReason,
						},
					},
				} )
			)
			// Leave even when the save fails (offline, expired nonce): the
			// owner asked to go, and a stuck Exit menu is worse than a lost
			// record.
			.catch( () => {} )
			.then( () => {
				window.location.href =
					url || srfm_admin.sureforms_dashboard_url;
			} );
	};

	return (
		<Topbar className="p-5 bg-background-secondary">
			<Topbar.Left>
				<Topbar.Item>{ ICONS.logo }</Topbar.Item>
			</Topbar.Left>
			<Topbar.Middle align="center">
				{ isMultiStep && (
					<Topbar.Item className="md:block hidden">
						<ProgressSteps
							completedVariant="number"
							currentStep={ currentStep }
							size="md"
							type="stack"
							variant="number"
							className="w-64"
						>
							{ getStepLabels().map( ( label, index ) => (
								<ProgressSteps.Step
									key={ index }
									size="md"
									labelText={ label }
								/>
							) ) }
						</ProgressSteps>
					</Topbar.Item>
				) }
			</Topbar.Middle>
			<Topbar.Right>
				{ /* Setup already done: nothing to ask, the button just leaves. */ }
				{ isMultiStep && alreadyDone && (
					<Topbar.Item>
						<Button
							className="no-underline"
							icon={ <XIcon /> }
							size="xs"
							variant="ghost"
							iconPosition="right"
							disabled={ isExiting }
							onClick={ () => handleExit() }
						>
							{ __( 'Exit Guided Setup', 'sureforms' ) }
						</Button>
					</Topbar.Item>
				) }
				{ isMultiStep && ! alreadyDone && (
					<Topbar.Item>
						<DropdownMenu placement="bottom-end">
							<DropdownMenu.Trigger>
								<Button
									className="no-underline"
									icon={ <XIcon /> }
									size="xs"
									variant="ghost"
									iconPosition="right"
									disabled={ isExiting }
								>
									{ __( 'Exit Guided Setup', 'sureforms' ) }
								</Button>
							</DropdownMenu.Trigger>
							<DropdownMenu.Portal id="srfm-dialog-root">
								<DropdownMenu.ContentWrapper>
									<DropdownMenu.Content className="w-80">
										<div className="px-2 pt-2 pb-1 space-y-0.5">
											<Text
												size={ 14 }
												weight={ 600 }
												color="primary"
											>
												{ __(
													'Why are you leaving?',
													'sureforms'
												) }
											</Text>
											<Text size={ 12 } color="secondary">
												{ __(
													'Optional. Pick an answer to exit, or exit without one.',
													'sureforms'
												) }
											</Text>
										</div>
										<DropdownMenu.List>
											{ EXIT_REASONS.map(
												( { value, label, url } ) => (
													<DropdownMenu.Item
														key={ value }
														onClick={ () =>
															handleExit(
																value,
																url
															)
														}
														className="text-sm font-normal text-text-primary cursor-pointer"
													>
														{ label }
													</DropdownMenu.Item>
												)
											) }
										</DropdownMenu.List>
										<DropdownMenu.Separator />
										<div className="p-2">
											<Button
												size="sm"
												variant="outline"
												className="w-full"
												disabled={ isExiting }
												onClick={ () => handleExit() }
											>
												{ __(
													'Exit without answering',
													'sureforms'
												) }
											</Button>
										</div>
									</DropdownMenu.Content>
								</DropdownMenu.ContentWrapper>
							</DropdownMenu.Portal>
						</DropdownMenu>
					</Topbar.Item>
				) }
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
	const [ onboardingState, actions ] = useOnboardingState();
	const { isStepReady } = useOnboardingNavigation();
	const stepReady = isStepReady();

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
	// via Settings → Migration). The first screen waits for the answer, so a
	// probe that hangs counts as "nothing to import" after PROBE_TIMEOUT.
	useEffect( () => {
		let cancelled = false;
		const timer = setTimeout( () => {
			cancelled = true;
			actions.setMigrationSources( [] );
		}, PROBE_TIMEOUT );
		listSources()
			.then( ( res ) => {
				if ( cancelled ) {
					return;
				}
				const sources = Array.isArray( res?.sources )
					? res.sources
					: [];
				clearTimeout( timer );
				actions.setMigrationSources( sources );
			} )
			.catch( () => {
				if ( cancelled ) {
					return;
				}
				clearTimeout( timer );
				actions.setMigrationSources( [] );
			} );
		return () => {
			cancelled = true;
			clearTimeout( timer );
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	// Record each step as it is reached, for the steps_viewed / last_step
	// analytics properties. The step name is the last path segment.
	// It is also saved on the server straight away: the analytics blob is only
	// written on Finish or Exit, and this is what still records where an owner
	// stopped when they close the tab instead (onboarding_abandoned).
	// The goal goes with it, and again whenever it changes, so an owner who
	// picks one and leaves is still reported with it.
	// Only a step that is on screen counts: not the entry URL, and not Import
	// before the probe says there is something to import.
	const goal = onboardingState.analytics?.goal || '';
	useEffect( () => {
		if ( ! stepReady ) {
			return;
		}
		const step = location.pathname.replace( /^\/onboarding\/?/, '' );
		actions.markStepViewed( step );
		recordStep( step, goal );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ location.pathname, goal, stepReady ] );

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
					{ stepReady ? (
						<Outlet />
					) : (
						<Container justify="center" className="py-10">
							<Loader variant="secondary" />
						</Container>
					) }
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
