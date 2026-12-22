import { __ } from '@wordpress/i18n';
import {
	CalendarDays,
	ClipboardList,
	CreditCard,
	LayoutGrid,
	Mail,
	MessageSquareText,
	UserPlus,
} from 'lucide-react';
import { Text } from '@bsf/force-ui';
import { useEffect, useState } from '@wordpress/element';
import { cn } from '@Utils/Helpers';
import { reloadAddNewForm, setStartChoice } from '@Utils/form-start';
import finishSetup from '../finish-setup';
import { useOnboardingNavigation } from '../hooks';
import { useOnboardingState } from '../onboarding-state';
import { Divider, Header, Intro } from '../components';
import NavigationButtons from '../components/navigation-buttons';
import UsageOptin, { saveUsageOptin } from '../components/usage-optin';
import { getAvailableGoals } from './next-step';
import { loadTemplates, prefetchGoal } from './ready';

const GOAL_ICONS = {
	contact: Mail,
	payments: CreditCard,
	signup: UserPlus,
	booking: CalendarDays,
	feedback: MessageSquareText,
	quizzes: ClipboardList,
	other: LayoutGrid,
};

/**
 * Guided setup: what the owner wants to build. The answer picks the
 * templates and the AI request on the Ready step and is reported as `goal`.
 * "Browse all templates" closes the setup on the template library with no
 * category picked, where AI and a blank form are on offer too.
 *
 * @since 2.14.5
 */
const Goal = () => {
	const { navigateToNextRoute } = useOnboardingNavigation();
	const [ onboardingState, actions ] = useOnboardingState();
	const goals = getAvailableGoals( srfm_admin?.onboarding_goal_templates );
	// A goal kept from an earlier visit may not be on offer any more.
	const selected = goals.some(
		( { id } ) => id === onboardingState.analytics.goal
	)
		? onboardingState.analytics.goal
		: '';

	// Import opens the setup when there is something to bring over, and has
	// the introduction and the usage tracking checkbox then.
	const cameFromImport =
		onboardingState.analytics.stepsViewed.includes( 'import-forms' );

	const [ leaving, setLeaving ] = useState( false );

	// Fetch the templates now, and the picked goal's first pictures, so the
	// next step opens with its cards rather than a wait.
	useEffect( () => {
		loadTemplates().catch( () => {} );
	}, [] );
	useEffect( () => {
		if ( selected && 'other' !== selected ) {
			prefetchGoal( selected );
		}
	}, [ selected ] );

	// Close the setup and open the template library on every category. A free
	// site opens on its free templates, as a picked goal does.
	const toAllTemplates = ( goal ) => {
		setLeaving( true );
		finishSetup( onboardingState.analytics, {
			goal,
			setupChoice: 'add_new',
		} )
			.catch( () => {} )
			.then( () => {
				// Count the form started there as a setup form in the start funnel.
				setStartChoice( 'setup' );
				reloadAddNewForm(
					`${
						srfm_admin.site_url
					}/wp-admin/admin.php?page=add-new-form&view=templates${
						srfm_admin?.is_pro_active ? '' : '&plan=free'
					}`
				);
			} );
	};

	const handleContinue = () => {
		actions.unmarkStepSkipped( 'goal' );
		if ( ! cameFromImport ) {
			saveUsageOptin( onboardingState.usageOptin );
		}
		if ( 'other' === selected ) {
			toAllTemplates( 'other' );
			return;
		}
		navigateToNextRoute();
	};

	return (
		<div className="space-y-4">
			{ ! cameFromImport && <Intro /> }
			<Header
				size={ cameFromImport ? 'lg' : 'sm' }
				className={ cameFromImport ? '' : 'pt-2' }
				title={ __(
					'What kind of form do you want to create?',
					'sureforms'
				) }
				description={ __(
					'Choose a type to see matching templates. You can change your choice later.',
					'sureforms'
				) }
			/>

			<div
				role="radiogroup"
				aria-label={ __(
					'What kind of form do you want to create?',
					'sureforms'
				) }
				className="grid grid-cols-1 gap-2 sm:grid-cols-2"
			>
				{ goals.map( ( { id, label } ) => {
					const isSelected = selected === id;
					const Icon = GOAL_ICONS[ id ];
					return (
						<button
							key={ id }
							type="button"
							role="radio"
							aria-checked={ isSelected }
							onClick={ () => actions.setGoal( id ) }
							className={ cn(
								'flex w-full cursor-pointer items-center gap-3 rounded-lg border border-solid bg-background-primary p-3 text-left transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-focus',
								isSelected
									? 'border-border-interactive bg-brand-background-50'
									: 'border-border-subtle hover:border-border-strong'
							) }
						>
							<Icon
								className={ cn(
									'size-5 shrink-0',
									isSelected
										? 'text-icon-interactive'
										: 'text-icon-secondary'
								) }
								aria-hidden="true"
							/>
							<Text size={ 14 } weight={ 500 } color="primary">
								{ label }
							</Text>
						</button>
					);
				} ) }
			</div>

			<Divider />

			{ ! cameFromImport && <UsageOptin disabled={ leaving } /> }

			<NavigationButtons
				containerProps={ { justify: 'end' } }
				continueProps={ {
					onClick: handleContinue,
					text: __( 'See Templates', 'sureforms' ),
					disabled: ! selected || leaving,
				} }
			/>
		</div>
	);
};

export default Goal;
