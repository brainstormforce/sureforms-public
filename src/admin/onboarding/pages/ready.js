import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Navigate } from 'react-router-dom';
import { Sparkles } from 'lucide-react';
import { Button, Container, Loader, Text } from '@bsf/force-ui';
import { reloadAddNewForm, setStartChoice } from '@Utils/form-start';
import { useOnboardingNavigation } from '../hooks';
import { useOnboardingState } from '../onboarding-state';
import { Divider, Header } from '../components';
import NavigationButtons from '../components/navigation-buttons';
import finishSetup from '../finish-setup';
import { getAvailableGoals } from './next-step';

/**
 * Templates shown for the goal, best match first.
 */
const TEMPLATE_COUNT = 3;

/**
 * Fields drawn on each template card.
 */
const CARD_FIELD_COUNT = 4;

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

/**
 * The request the AI box starts with, written for the goal and the site.
 *
 * @param {string} goal Goal id.
 * @param {string} site Site name.
 * @return {string} AI request.
 */
const getPrompt = ( goal, site ) => {
	switch ( goal ) {
		case 'payments':
			return sprintf(
				/* translators: %s: site name. */
				__(
					'A payment form for %s where people choose an amount or product, enter their name and email, and pay by card.',
					'sureforms'
				),
				site
			);
		case 'signup':
			return sprintf(
				/* translators: %s: site name. */
				__(
					'A sign-up form for %s with first name, email and what they would like to hear about.',
					'sureforms'
				),
				site
			);
		case 'booking':
			return sprintf(
				/* translators: %s: site name. */
				__(
					'A booking form for %s where people choose a service, pick a preferred date and time, and leave their name, email and phone.',
					'sureforms'
				),
				site
			);
		case 'feedback':
			return sprintf(
				/* translators: %s: site name. */
				__(
					'A feedback survey for %s with a 1 to 5 rating, what they liked, what we could improve and an optional email.',
					'sureforms'
				),
				site
			);
		case 'quizzes':
			return sprintf(
				/* translators: %s: site name. */
				__(
					'A short five-question quiz for %s that shows the score at the end.',
					'sureforms'
				),
				site
			);
		default:
			return sprintf(
				/* translators: %s: site name. */
				__(
					'A contact form for %s with name, email, phone and a message, so visitors can ask a question or request a quote.',
					'sureforms'
				),
				site
			);
	}
};

/**
 * Guided setup, last step: templates for the goal picked on the step before,
 * or a request for AI written for this site. Picking either closes the setup
 * and opens the new form in the editor.
 *
 * @since x.x.x
 */
const Ready = () => {
	const { navigateToPreviousRoute } = useOnboardingNavigation();
	const [ onboardingState ] = useOnboardingState();
	const usable = srfm_admin?.onboarding_goal_templates;
	const goal = getAvailableGoals( usable ).find(
		( { id } ) =>
			id === onboardingState.analytics.goal && 'other' !== id
	);
	const site = srfm_admin?.site_title || __( 'my website', 'sureforms' );

	const [ templates, setTemplates ] = useState( null );
	const [ prompt, setPrompt ] = useState( () =>
		getPrompt( goal?.id, site )
	);
	const [ leaving, setLeaving ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ askSkip, setAskSkip ] = useState( false );

	useEffect( () => {
		if ( ! goal ) {
			return;
		}
		apiFetch( { path: '/sureforms/v1/form-templates' } )
			.then( ( res ) => {
				const list = Array.isArray( res?.templates )
					? res.templates
					: [];
				setTemplates(
					list
						.filter(
							( template ) =>
								template.category === goal.id &&
								! template.is_locked
						)
						.slice( 0, TEMPLATE_COUNT )
				);
			} )
			.catch( () => setTemplates( [] ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ goal?.id ] );

	// Reached without a goal (a reload, a typed URL): pick one first.
	if ( ! goal ) {
		return <Navigate to="/onboarding/goal" replace />;
	}

	const close = ( extra ) =>
		finishSetup( onboardingState.analytics, {
			goal: goal.id,
			...extra,
		} ).catch( () => {} );

	const pickTemplate = ( template ) => {
		if ( leaving ) {
			return;
		}
		setLeaving( template.id );
		setError( '' );
		apiFetch( {
			path: '/sureforms/v1/form-templates/create',
			method: 'POST',
			data: { template_id: template.id, start_choice: 'setup' },
		} )
			.then( ( res ) =>
				close( { setupChoice: 'goal_template' } ).then( () => {
					window.location.href = res.edit_url;
				} )
			)
			.catch( () => {
				setLeaving( '' );
				setError(
					__(
						'That template could not be opened. Try again, or pick another.',
						'sureforms'
					)
				);
			} );
	};

	const pickAi = () => {
		if ( leaving || ! prompt.trim() ) {
			return;
		}
		setLeaving( 'ai' );
		close( { setupChoice: 'ai' } ).then( () => {
			// Count the form started there as a setup form in the start funnel.
			setStartChoice( 'setup' );
			reloadAddNewForm(
				`${
					srfm_admin.site_url
				}/wp-admin/admin.php?page=add-new-form&view=ai&srfm_ai_dashboard_prompt=${ encodeURIComponent(
					prompt.trim()
				) }`
			);
		} );
	};

	const skip = ( reason ) => {
		if ( leaving ) {
			return;
		}
		setLeaving( 'skip' );
		close( {
			setupChoice: 'skip',
			skipReason: reason,
			completed: false,
		} ).then( () => {
			window.location.href = srfm_admin.sureforms_dashboard_url;
		} );
	};

	const stripeMissing =
		'payments' === goal.id && ! srfm_admin?.payments?.stripe_connected;

	return (
		<div className="space-y-5">
			<Header
				title={ sprintf(
					/* translators: %s: what the owner wants to build, e.g. "contact or lead form". */
					__( 'Your %s, ready to start', 'sureforms' ),
					goal.label.toLowerCase()
				) }
				description={ sprintf(
					/* translators: %s: site name. */
					__(
						'Picked for %s. Choose one and it opens in the editor.',
						'sureforms'
					),
					site
				) }
			/>

			{ null === templates && (
				<Container justify="center" className="py-10">
					<Loader variant="secondary" />
				</Container>
			) }

			{ templates && templates.length > 0 && (
				<div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
					{ templates.map( ( template, index ) => (
						<button
							key={ template.id }
							type="button"
							onClick={ () => pickTemplate( template ) }
							disabled={ !! leaving }
							className="flex cursor-pointer flex-col overflow-hidden rounded-lg border border-solid border-border-subtle bg-background-primary p-0 text-left transition-colors hover:border-border-interactive focus:outline-none focus-visible:ring-2 focus-visible:ring-focus disabled:cursor-wait"
						>
							<span
								className="flex w-full flex-col gap-1.5 bg-brand-background-50 p-3"
								aria-hidden="true"
							>
								{ ( template.card_fields || [] )
									.slice( 0, CARD_FIELD_COUNT )
									.map( ( field, fieldIndex ) => (
										<span
											key={ fieldIndex }
											className="truncate rounded border border-solid border-border-subtle bg-background-primary px-2 py-1.5 text-xs text-text-secondary"
										>
											{ field.l }
										</span>
									) ) }
							</span>
							<span className="flex w-full flex-col gap-1 p-3">
								<span className="flex items-center justify-between gap-2">
									<Text
										size={ 14 }
										weight={ 600 }
										color="primary"
									>
										{ template.title }
									</Text>
									{ 0 === index && (
										<span className="shrink-0 rounded-full bg-brand-background-50 px-2 py-0.5 text-xs font-medium text-text-primary">
											{ __( 'Best match', 'sureforms' ) }
										</span>
									) }
									{ leaving === template.id && (
										<Loader size="sm" variant="secondary" />
									) }
								</span>
								<Text size={ 13 } color="secondary">
									{ template.description }
								</Text>
							</span>
						</button>
					) ) }
				</div>
			) }

			{ error && (
				<Text size={ 13 } className="text-support-error">
					{ error }
				</Text>
			) }

			{ templates && templates.length > 0 && (
				<div className="flex items-center gap-3">
					<span className="h-px flex-1 bg-border-subtle" />
					<Text size={ 13 } color="tertiary">
						{ __( 'or', 'sureforms' ) }
					</Text>
					<span className="h-px flex-1 bg-border-subtle" />
				</div>
			) }

			<div className="space-y-3 rounded-lg border border-solid border-border-interactive bg-brand-background-50 p-4">
				<div className="flex flex-wrap items-center justify-between gap-2">
					<Text size={ 14 } weight={ 600 } color="primary">
						{ sprintf(
							/* translators: %s: site name. */
							__( 'Or let AI build it for %s', 'sureforms' ),
							site
						) }
					</Text>
					<Text size={ 13 } color="secondary">
						{ __( 'Edit the request first if you like', 'sureforms' ) }
					</Text>
				</div>
				<textarea
					value={ prompt }
					onChange={ ( event ) => setPrompt( event.target.value ) }
					rows={ 3 }
					aria-label={ __( 'Describe the form for AI', 'sureforms' ) }
					className="w-full rounded-md border border-solid border-border-subtle bg-background-primary p-3 text-sm text-text-primary focus:border-border-interactive focus:outline-none"
				/>
				<div className="flex flex-wrap items-center gap-3">
					<Button
						variant="primary"
						icon={ <Sparkles aria-hidden="true" /> }
						onClick={ pickAi }
						disabled={ !! leaving || ! prompt.trim() }
					>
						{ __( 'Generate with AI', 'sureforms' ) }
					</Button>
					<Text size={ 13 } color="secondary">
						{ __(
							'Asks for a free account only if this site has used its free generations.',
							'sureforms'
						) }
					</Text>
				</div>
			</div>

			{ stripeMissing && (
				<Text size={ 13 } color="secondary">
					{ __(
						'To take real payments, connect Stripe. Your dashboard checklist shows you how once the form is built.',
						'sureforms'
					) }
				</Text>
			) }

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
				<NavigationButtons
					backProps={ { onClick: navigateToPreviousRoute } }
					skipProps={ {
						onClick: () => setAskSkip( true ),
						text: __( 'Skip setup', 'sureforms' ),
					} }
				/>
			) }
		</div>
	);
};

export default Ready;
