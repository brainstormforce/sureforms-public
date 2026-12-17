import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Gift } from 'lucide-react';
import { Text } from '@bsf/force-ui';
import { Divider, Header } from '../components';
import NavigationButtons from '../components/navigation-buttons';
import { useOnboardingState } from '../onboarding-state';
import apiFetch from '@wordpress/api-fetch';
import { getFreeEmails } from '@Utils/Helpers';
import { reloadAddNewForm, setStartChoice } from '@Utils/form-start';
import { getNextStep } from './next-step';

const Done = () => {
	const [ onboardingState, actions ] = useOnboardingState();
	const [ isCompleting, setIsCompleting ] = useState( false );
	const nextStep = getNextStep(
		onboardingState.analytics,
		Boolean( srfm_admin?.is_pro_active ),
		srfm_admin?.onboarding_goal_templates,
		Boolean( srfm_admin?.payments?.stripe_connected )
	);
	// Only an account created in the email step comes with the free emails;
	// skipping it, or choosing another provider, does not.
	const freeEmails =
		'created' === onboardingState.analytics?.emailDelivery?.provision
			? getFreeEmails()
			: 0;

	const handleBuildForm = () => {
		// Prevent multiple clicks
		if ( isCompleting ) {
			return;
		}
		setIsCompleting( true );

		// Mark as completed
		actions.setCompleted( true );

		// Clear all onboarding storage data
		actions.clearStorage();

		// Run the sureforms_accept_cta AJAX action to track user accepting the CTA
		apiFetch( {
			url: srfm_admin.ajax_url,
			method: 'POST',
			headers: {
				'Content-Type':
					'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: new URLSearchParams( {
				action: 'sureforms_accept_cta',
				pointer_nonce: srfm_admin.pointer_nonce,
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
						completed: true,
						exitedEarly: false,
					},
				},
			} )
				// Move on even when the save fails, as finishSetup does.
				.catch( () => {} )
				.then( () => {
					const url = `${ srfm_admin.site_url }/wp-admin/${ nextStep.path }`;
					if ( nextStep.fromSetup ) {
						// Count the form started here as a setup form in the
						// start funnel; it skips the start screen.
						setStartChoice( 'setup' );
						reloadAddNewForm( url );
						return;
					}
					window.location.href = url;
				} );
		}, 100 );
	};

	return (
		<div className="space-y-4">
			<Header
				title={ __( "You're Ready to Build 🚀", 'sureforms' ) }
				description={ nextStep.description }
			/>

			{ freeEmails > 0 && (
				<div className="flex items-center gap-3 rounded-lg border border-solid border-alert-border-green bg-alert-background-green p-3">
					<Gift
						className="size-5 shrink-0 text-support-success"
						aria-hidden="true"
					/>
					<Text size={ 14 } weight={ 400 } color="primary">
						{ sprintf(
							/* translators: %d: number of free emails. */
							_n(
								'You get %d free email notification, sent to your inbox with a form submission.',
								'You get %d free email notifications, sent to your inbox with every form submission.',
								freeEmails,
								'sureforms'
							),
							freeEmails
						) }
					</Text>
				</div>
			) }

			<Divider />

			<NavigationButtons
				containerProps={ { justify: 'start' } }
				continueProps={ {
					onClick: handleBuildForm,
					text: nextStep.text,
					disabled: isCompleting,
				} }
			/>
		</div>
	);
};

export default Done;
