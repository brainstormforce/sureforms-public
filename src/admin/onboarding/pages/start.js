import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import {
	CalendarDays,
	ClipboardList,
	CreditCard,
	Mail,
	MessageSquareText,
	Plus,
	Sparkles,
	UserPlus,
} from 'lucide-react';
import { Button, Loader, Text } from '@bsf/force-ui';
import { reloadAddNewForm, setStartChoice } from '@Utils/form-start';
import { useOnboardingState } from '../onboarding-state';
import { Divider, Header } from '../components';
import finishSetup from '../finish-setup';
import { getAvailableGoals, getNextStep } from './next-step';

const GOAL_ICONS = {
	contact: Mail,
	payments: CreditCard,
	signup: UserPlus,
	booking: CalendarDays,
	feedback: MessageSquareText,
	quizzes: ClipboardList,
};

/**
 * One-tap answers when setup is skipped. Values must match
 * Onboarding::SKIP_REASONS in inc/onboarding.php.
 */
const SKIP_REASONS = [
	{ value: 'exploring', label: __( 'Just exploring', 'sureforms' ) },
	{ value: 'build_myself', label: __( "I'll build it myself", 'sureforms' ) },
	{ value: 'too_many_steps', label: __( 'Too many steps', 'sureforms' ) },
	{
		value: 'something_else',
		label: __( 'Came for something else', 'sureforms' ),
	},
];

const AI_URL = 'admin.php?page=add-new-form&view=ai';
const SCRATCH_URL = 'post-new.php?post_type=sureforms_form&srfm_start=scratch';

/**
 * The whole setup on one screen: pick a goal (opens its templates),
 * describe any form to AI, start blank, or skip with a one-tap reason. Every way out closes the setup and lands where a form gets
 * built, or on the dashboard's Get started list.
 *
 * @since x.x.x
 */
const Start = () => {
	const [ onboardingState ] = useOnboardingState();
	const [ askSkip, setAskSkip ] = useState( false );
	const [ leaving, setLeaving ] = useState( '' );
	const usable = srfm_admin?.onboarding_goal_templates;
	const goals = getAvailableGoals( usable ).filter(
		( { id } ) => 'other' !== id
	);

	const leave = ( key, extra, go ) => {
		if ( leaving ) {
			return;
		}
		setLeaving( key );
		finishSetup( onboardingState.analytics, extra )
			.catch( () => {} )
			.then( go );
	};

	const toAddNewForm = ( path ) => () => {
		// Count the form started here as a setup form in the start funnel.
		setStartChoice( 'setup' );
		reloadAddNewForm( `${ srfm_admin.site_url }/wp-admin/${ path }` );
	};

	const pickGoal = ( goal ) => {
		const { path } = getNextStep(
			{ goal },
			Boolean( srfm_admin?.is_pro_active ),
			usable,
			true
		);
		leave(
			goal,
			{ goal, setupChoice: 'goal_template' },
			toAddNewForm( path )
		);
	};

	const pickAi = () =>
		leave( 'ai', { goal: '', setupChoice: 'ai' }, toAddNewForm( AI_URL ) );

	const pickBlank = () =>
		leave( 'blank', { goal: '', setupChoice: 'scratch' }, () => {
			setStartChoice( 'setup' );
			window.location.href = `${ srfm_admin.site_url }/wp-admin/${ SCRATCH_URL }`;
		} );

	const skip = ( reason ) =>
		leave(
			'skip',
			{
				goal: '',
				setupChoice: 'skip',
				skipReason: reason,
				completed: false,
			},
			() => {
				window.location.href = srfm_admin.sureforms_dashboard_url;
			}
		);

	const busy = ( key ) =>
		leaving === key ? <Loader size="sm" variant="secondary" /> : null;

	return (
		<div className="space-y-5">
			<Header
				title={ __( 'What do you want to build first?', 'sureforms' ) }
				description={ __(
					"Pick one and you'll be editing a ready-made form in a few seconds. You can change everything.",
					'sureforms'
				) }
			/>

			<div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
				{ goals.map( ( { id, label } ) => {
					const Icon = GOAL_ICONS[ id ];
					return (
						<button
							key={ id }
							type="button"
							onClick={ () => pickGoal( id ) }
							disabled={ !! leaving }
							className="flex w-full cursor-pointer items-center gap-3 rounded-lg border border-solid border-border-subtle bg-background-primary p-3 text-left transition-colors hover:border-border-interactive hover:bg-brand-background-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
						>
							<Icon
								className="size-5 shrink-0 text-icon-secondary"
								aria-hidden="true"
							/>
							<Text
								size={ 14 }
								weight={ 500 }
								color="primary"
								className="flex-1"
							>
								{ label }
							</Text>
							{ busy( id ) }
						</button>
					);
				} ) }
			</div>

			<div className="flex items-center gap-3">
				<span className="h-px flex-1 bg-border-subtle" />
				<Text size={ 13 } color="tertiary">
					{ __( 'or', 'sureforms' ) }
				</Text>
				<span className="h-px flex-1 bg-border-subtle" />
			</div>

			<div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
				<button
					type="button"
					onClick={ pickAi }
					disabled={ !! leaving }
					className="flex cursor-pointer items-start gap-3 rounded-lg border border-solid border-border-subtle bg-background-secondary p-3 text-left hover:border-border-strong focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
				>
					<Sparkles
						className="mt-0.5 size-5 shrink-0 text-icon-interactive"
						aria-hidden="true"
					/>
					<span className="space-y-0.5">
						<Text size={ 14 } weight={ 600 } color="primary">
							{ __( 'Describe any form to AI', 'sureforms' ) }
						</Text>
						<Text size={ 13 } color="secondary">
							{ __(
								'Type what you need in a sentence',
								'sureforms'
							) }
						</Text>
					</span>
					{ busy( 'ai' ) }
				</button>
				<button
					type="button"
					onClick={ pickBlank }
					disabled={ !! leaving }
					className="flex cursor-pointer items-start gap-3 rounded-lg border border-solid border-border-subtle bg-background-secondary p-3 text-left hover:border-border-strong focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
				>
					<Plus
						className="mt-0.5 size-5 shrink-0 text-icon-interactive"
						aria-hidden="true"
					/>
					<span className="space-y-0.5">
						<Text size={ 14 } weight={ 600 } color="primary">
							{ __( 'Start from a blank form', 'sureforms' ) }
						</Text>
						<Text size={ 13 } color="secondary">
							{ __( 'Add your own fields', 'sureforms' ) }
						</Text>
					</span>
					{ busy( 'blank' ) }
				</button>
			</div>

			<Divider />

			{ askSkip ? (
				<div
					className="space-y-3"
					role="group"
					aria-labelledby="srfm-skip-question"
				>
					<Text
						id="srfm-skip-question"
						size={ 14 }
						weight={ 600 }
						color="primary"
					>
						{ __(
							'No problem. What brings you here today?',
							'sureforms'
						) }
					</Text>
					<div className="flex flex-wrap gap-2">
						{ SKIP_REASONS.map( ( { value, label } ) => (
							<Button
								key={ value }
								size="sm"
								variant="outline"
								disabled={ !! leaving }
								onClick={ () => skip( value ) }
							>
								{ label }
							</Button>
						) ) }
						<Button
							size="sm"
							variant="ghost"
							disabled={ !! leaving }
							onClick={ () => skip( '' ) }
						>
							{ __( 'Skip without answering', 'sureforms' ) }
						</Button>
					</div>
				</div>
			) : (
				<div className="flex justify-end">
					<Button
						size="sm"
						variant="ghost"
						className="text-text-tertiary"
						onClick={ () => setAskSkip( true ) }
					>
						{ __( 'Skip for now', 'sureforms' ) }
					</Button>
				</div>
			) }
		</div>
	);
};

export default Start;
