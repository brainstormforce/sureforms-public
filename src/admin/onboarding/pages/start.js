import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import {
	CalendarDays,
	ClipboardList,
	CreditCard,
	LayoutTemplate,
	Mail,
	MessageSquareText,
	Plus,
	Sparkles,
	UserPlus,
} from 'lucide-react';
import { Button, Loader, Text } from '@bsf/force-ui';
import { cn } from '@Utils/Helpers';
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
 * A ready-to-send AI prompt per goal. It is only typed into the AI box;
 * nothing generates (and no credit is spent) until the owner presses
 * Generate.
 *
 * @since x.x.x
 */
export const GOAL_PROMPTS = {
	contact: __(
		'A contact form for my website with name, email, phone, a subject and a message, so visitors can send me enquiries.',
		'sureforms'
	),
	payments: __(
		'An order form where customers pick a product, enter their name, email and delivery address, and pay by card.',
		'sureforms'
	),
	signup: __(
		'A sign-up form for my newsletter with first name, last name, email and the topics they are interested in.',
		'sureforms'
	),
	booking: __(
		'A booking form where people pick a service, choose a preferred date and time, and leave their name, email and phone.',
		'sureforms'
	),
	feedback: __(
		'A customer feedback survey with a 1 to 5 rating, what they liked, what we could improve, and an optional email.',
		'sureforms'
	),
	quizzes: __(
		'A short five-question quiz about my business that shows the score at the end.',
		'sureforms'
	),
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
 * The whole setup on one screen: pick a goal (then a template or AI with a
 * prompt typed in), describe any form to AI, start blank, or skip with a
 * one-tap reason. Every way out closes the setup and lands where a form gets
 * built, or on the dashboard's Get started list.
 *
 * @since x.x.x
 */
const Start = () => {
	const [ onboardingState ] = useOnboardingState();
	const [ goal, setGoal ] = useState( '' );
	const [ askSkip, setAskSkip ] = useState( false );
	const [ leaving, setLeaving ] = useState( '' );
	const usable = srfm_admin?.onboarding_goal_templates;
	const goals = getAvailableGoals( usable ).filter(
		( { id } ) => 'other' !== id
	);
	const selected = goals.find( ( { id } ) => id === goal );
	const templateCount = Number( usable?.[ goal ] ) || 0;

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

	const pickTemplate = () => {
		const { path } = getNextStep(
			{ goal },
			Boolean( srfm_admin?.is_pro_active ),
			usable,
			true
		);
		leave(
			'template',
			{ goal, setupChoice: 'goal_template' },
			toAddNewForm( path )
		);
	};

	const pickGoalAi = () =>
		leave(
			'goal-ai',
			{ goal, setupChoice: 'goal_ai' },
			toAddNewForm(
				`${ AI_URL }&srfm_ai_prompt=${ encodeURIComponent(
					GOAL_PROMPTS[ goal ] || ''
				) }`
			)
		);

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

			<div
				role="radiogroup"
				aria-label={ __(
					'What do you want to build first?',
					'sureforms'
				) }
				className="grid grid-cols-1 gap-2 sm:grid-cols-2"
			>
				{ goals.map( ( { id, label } ) => {
					const isSelected = goal === id;
					const Icon = GOAL_ICONS[ id ];
					return (
						<button
							key={ id }
							type="button"
							role="radio"
							aria-checked={ isSelected }
							onClick={ () => setGoal( isSelected ? '' : id ) }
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

			{ selected && (
				<div
					className="space-y-3 rounded-lg border border-solid border-border-interactive bg-brand-background-50 p-4"
					role="group"
					aria-label={ sprintf(
						/* translators: %s: goal, e.g. "Contact or lead form". */
						__( 'How to start your %s', 'sureforms' ),
						selected.label
					) }
				>
					<Text size={ 14 } weight={ 600 } color="primary">
						{ __( 'How do you want to start?', 'sureforms' ) }
					</Text>
					<div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
						<button
							type="button"
							onClick={ pickTemplate }
							disabled={ !! leaving }
							className="flex cursor-pointer items-start gap-3 rounded-lg border border-solid border-border-subtle bg-background-primary p-3 text-left hover:border-border-strong focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
						>
							<LayoutTemplate
								className="mt-0.5 size-5 shrink-0 text-icon-interactive"
								aria-hidden="true"
							/>
							<span className="space-y-0.5">
								<Text
									size={ 14 }
									weight={ 600 }
									color="primary"
								>
									{ __(
										'Start from a template',
										'sureforms'
									) }
								</Text>
								<Text size={ 13 } color="secondary">
									{ sprintf(
										/* translators: %d: number of ready-made forms. */
										_n(
											'%d ready-made form to pick from',
											'%d ready-made forms to pick from',
											templateCount,
											'sureforms'
										),
										templateCount
									) }
								</Text>
							</span>
							{ busy( 'template' ) }
						</button>
						<button
							type="button"
							onClick={ pickGoalAi }
							disabled={ !! leaving }
							className="flex cursor-pointer items-start gap-3 rounded-lg border border-solid border-border-subtle bg-background-primary p-3 text-left hover:border-border-strong focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
						>
							<Sparkles
								className="mt-0.5 size-5 shrink-0 text-icon-interactive"
								aria-hidden="true"
							/>
							<span className="space-y-0.5">
								<Text
									size={ 14 }
									weight={ 600 }
									color="primary"
								>
									{ __( 'Create it with AI', 'sureforms' ) }
								</Text>
								<Text size={ 13 } color="secondary">
									{ __(
										'We type the request in for you. Press Generate, or change it first.',
										'sureforms'
									) }
								</Text>
							</span>
							{ busy( 'goal-ai' ) }
						</button>
					</div>
					<Text
						size={ 13 }
						color="secondary"
						className="rounded-md bg-background-primary px-3 py-2 italic"
					>
						{ `“${ GOAL_PROMPTS[ goal ] }”` }
					</Text>
				</div>
			) }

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
