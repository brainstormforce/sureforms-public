import { __ } from '@wordpress/i18n';
import {
	CalendarDays,
	ClipboardList,
	CreditCard,
	HelpCircle,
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
import { Divider, Header } from '../components';
import NavigationButtons from '../components/navigation-buttons';
import { getAvailableGoals } from './next-step';
import { loadTemplates, prefetchGoal } from './ready';

const GOAL_ICONS = {
	contact: Mail,
	payments: CreditCard,
	signup: UserPlus,
	booking: CalendarDays,
	feedback: MessageSquareText,
	quizzes: ClipboardList,
	other: HelpCircle,
};

/**
 * Guided setup: what the owner wants to build. The answer picks the
 * templates and the AI request on the Ready step and is reported as `goal`.
 * "Something else" and "Not sure yet" close the setup on the Add New Form
 * screen, where AI, every template and a blank form are on offer.
 *
 * @since x.x.x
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

	// Close the setup and open the Add New Form screen.
	const toAddNewForm = ( goal ) => {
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
					`${ srfm_admin.site_url }/wp-admin/admin.php?page=add-new-form`
				);
			} );
	};

	const handleSkip = () => {
		actions.setGoal( '' );
		actions.markStepSkipped( 'goal' );
		toAddNewForm( '' );
	};

	const handleContinue = () => {
		actions.unmarkStepSkipped( 'goal' );
		if ( 'other' === selected ) {
			toAddNewForm( 'other' );
			return;
		}
		navigateToNextRoute();
	};

	return (
		<div className="space-y-4">
			<Header
				title={ __( 'What do you want to build first?', 'sureforms' ) }
				description={ __(
					"Pick the closest match. We'll open a ready-made starting point you can change.",
					'sureforms'
				) }
			/>

			<div
				role="radiogroup"
				aria-label={ __( 'What do you want to build first?', 'sureforms' ) }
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

			<NavigationButtons
				containerProps={ { justify: 'end' } }
				continueProps={ {
					onClick: handleContinue,
					text: __( 'Continue', 'sureforms' ),
					disabled: ! selected || leaving,
				} }
				skipProps={ {
					onClick: handleSkip,
					disabled: leaving,
					text: __( 'Not sure yet', 'sureforms' ),
				} }
			/>
		</div>
	);
};

export default Goal;
