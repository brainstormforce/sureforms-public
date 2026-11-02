import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Navigate } from 'react-router-dom';
import { ChevronLeft, ChevronRight, Sparkles } from 'lucide-react';
import {
	Alert,
	Button,
	Container,
	Skeleton,
	Text,
	TextArea,
} from '@bsf/force-ui';
import { cn } from '@Utils/Helpers';
import { reloadAddNewForm, setStartChoice } from '@Utils/form-start';
import TemplateCard from '@Admin/components/template-picker/components/TemplateCard.js';
import { MAX_PROMPT_LENGTH } from '@Admin/components/template-picker/utils/starter-prompts';
import { useOnboardingNavigation } from '../hooks';
import { useOnboardingState } from '../onboarding-state';
import { Divider, Header } from '../components';
import NavigationButtons from '../components/navigation-buttons';
import finishSetup from '../finish-setup';
import { getAvailableGoals } from './next-step';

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
 * The request the AI builder opens with, written for the goal and the site.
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
 * The template library, asked for once per page: the Goal step starts the
 * request so the Ready step usually has it by the time it opens.
 *
 * @since x.x.x
 */
let templatesRequest = null;
export const loadTemplates = () => {
	if ( ! templatesRequest ) {
		templatesRequest = apiFetch( {
			path: '/sureforms/v1/form-templates',
		} ).catch( ( e ) => {
			templatesRequest = null;
			throw e;
		} );
	}
	return templatesRequest;
};

/**
 * Every template for a goal this site can use: the free ones, and the Premium
 * ones once Premium is active.
 *
 * @param {Object} res  Library response.
 * @param {string} goal Goal id.
 * @return {Array} Templates.
 */
const getGoalTemplates = ( res, goal ) =>
	( Array.isArray( res?.templates ) ? res.templates : [] ).filter(
		( template ) => template.category === goal && ! template.is_locked
	);

/**
 * Loads the pictures of the cards in view first (two), so the cards replace
 * their placeholders whole instead of drawing in piece by piece. Gives up
 * after `wait` ms; a slow picture then loads in place.
 *
 * @param {Array}  list Templates.
 * @param {number} wait Most ms to wait.
 * @return {Promise} Resolves when they are in or the wait is over.
 */
const preloadPictures = ( list, wait = 2000 ) =>
	Promise.race( [
		Promise.all(
			list
				.slice( 0, 2 )
				.filter( ( template ) => template.thumbnail )
				.map(
					( template ) =>
						new Promise( ( resolve ) => {
							const img = new window.Image();
							img.onload = resolve;
							img.onerror = resolve;
							img.src = template.thumbnail;
						} )
				)
		),
		new Promise( ( resolve ) => setTimeout( resolve, wait ) ),
	] );

/**
 * Starts loading a goal's templates and first pictures as soon as it is picked.
 *
 * @since x.x.x
 * @param {string} goal Goal id.
 */
export const prefetchGoal = ( goal ) => {
	loadTemplates()
		.then( ( res ) => preloadPictures( getGoalTemplates( res, goal ) ) )
		.catch( () => {} );
};

// Card sizes in the template row: one card wide on phones, two from sm up.
const slotClass = 'shrink-0 min-w-0 w-full sm:w-[calc(50%-0.5rem)]';

/**
 * Stand-in for a template card while the row loads, the same size as
 * TemplateCard (260px picture, title and description lines) so nothing moves
 * when the cards arrive.
 */
const CardPlaceholder = () => (
	<div className={ slotClass } aria-hidden="true">
		<div className="flex flex-col overflow-hidden bg-background-primary border border-solid border-[#E5E7EB] rounded-[10px]">
			<Skeleton className="h-[260px] w-full rounded-none" />
			<div className="flex flex-col gap-[5px] pt-[15px] px-4 pb-4 border-0 border-t border-solid border-[#E5E7EB]">
				<div className="flex items-center h-[21.75px]">
					<Skeleton className="h-3.5 w-1/2" />
				</div>
				<div className="flex items-center h-[18.85px]">
					<Skeleton className="h-3 w-4/5" />
				</div>
			</div>
		</div>
	</div>
);

/**
 * Guided setup, last step: templates for the goal picked on the step before,
 * or the AI builder with a request for this site filled in. Picking either closes the setup
 * and opens the new form in the editor.
 *
 * @since x.x.x
 */
const Ready = () => {
	const { navigateToPreviousRoute } = useOnboardingNavigation();
	const [ onboardingState ] = useOnboardingState();
	const usable = srfm_admin?.onboarding_goal_templates;
	const goal = getAvailableGoals( usable ).find(
		( { id } ) => id === onboardingState.analytics.goal && 'other' !== id
	);
	const site = srfm_admin?.site_title || __( 'my website', 'sureforms' );

	const [ templates, setTemplates ] = useState( null );
	const [ presets, setPresets ] = useState( undefined );
	const [ leaving, setLeaving ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ askSkip, setAskSkip ] = useState( false );
	// The AI box opens from the "Generate with AI" link.
	const [ aiOpen, setAiOpen ] = useState( false );
	const aiBox = useRef( null );
	// Put the cursor in the request as soon as the box opens.
	useEffect( () => {
		if ( aiOpen ) {
			aiBox.current?.querySelector( 'textarea' )?.focus();
		}
	}, [ aiOpen ] );
	const [ prompt, setPrompt ] = useState( () => getPrompt( goal?.id, site ) );

	// The template row: two cards in view, scrolled sideways for the rest.
	const row = useRef( null );
	const [ canScroll, setCanScroll ] = useState( {
		back: false,
		next: false,
	} );
	const updateScroll = () => {
		const el = row.current;
		if ( ! el ) {
			return;
		}
		setCanScroll( {
			back: el.scrollLeft > 4,
			next: el.scrollLeft + el.clientWidth < el.scrollWidth - 4,
		} );
	};
	useEffect( updateScroll, [ templates ] );
	const scrollRow = ( direction ) =>
		row.current?.scrollBy( {
			left: direction * row.current.clientWidth,
			behavior: 'smooth',
		} );

	useEffect( () => {
		if ( ! goal ) {
			return;
		}
		let live = true;
		loadTemplates()
			.then( ( res ) => {
				const list = getGoalTemplates( res, goal.id );
				return preloadPictures( list ).then( () => {
					if ( live ) {
						// The library's styles, so each card draws in its own colours.
						setPresets( res?.themes );
						setTemplates( list );
					}
				} );
			} )
			.catch( () => live && setTemplates( [] ) );
		return () => {
			live = false;
		};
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

	// With no template for the goal, AI is the only way on, so the box is open.
	const showAiBox = aiOpen || ( templates && 0 === templates.length );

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
				<div className="flex gap-4 overflow-hidden" aria-busy="true">
					<span className="sr-only">
						{ __( 'Loading templates…', 'sureforms' ) }
					</span>
					<CardPlaceholder />
					<CardPlaceholder />
				</div>
			) }

			{ templates && templates.length > 0 && (
				<div className="relative">
					<div
						ref={ row }
						onScroll={ updateScroll }
						className={ cn(
							'flex gap-4 overflow-x-auto snap-x snap-mandatory scroll-smooth [scrollbar-width:none] [&::-webkit-scrollbar]:hidden',
							leaving && 'pointer-events-none opacity-60'
						) }
						aria-busy={ !! leaving }
					>
						{ /* The template library's own cards: the real form, its name and description. */ }
						{ templates.map( ( template ) => (
							<div
								key={ template.id }
								className={ cn( slotClass, 'snap-start overflow-hidden' ) }
							>
								<TemplateCard
									template={ template }
									presets={ presets }
									onSelect={ () => pickTemplate( template ) }
								/>
							</div>
						) ) }
					</div>
					{ canScroll.back && (
						<Button
							variant="outline"
							size="sm"
							icon={ <ChevronLeft /> }
							aria-label={ __(
								'Previous templates',
								'sureforms'
							) }
							onClick={ () => scrollRow( -1 ) }
							className="absolute -left-4 top-[130px] -translate-y-1/2 z-10 rounded-full bg-background-primary shadow-md"
						/>
					) }
					{ canScroll.next && (
						<Button
							variant="outline"
							size="sm"
							icon={ <ChevronRight /> }
							aria-label={ __( 'More templates', 'sureforms' ) }
							onClick={ () => scrollRow( 1 ) }
							className="absolute -right-4 top-[130px] -translate-y-1/2 z-10 rounded-full bg-background-primary shadow-md"
						/>
					) }
				</div>
			) }

			{ error && (
				<Text size={ 13 } className="text-support-error">
					{ error }
				</Text>
			) }

			{ /* Shown while the cards load too, so the page below them holds still. */ }
			{ ! showAiBox && (
				<div className="flex justify-center">
					<Button
						variant="link"
						size="md"
						icon={ <Sparkles className="size-4" /> }
						iconPosition="left"
						onClick={ () => setAiOpen( true ) }
						disabled={ !! leaving }
						className="[box-shadow:none] focus:[box-shadow:none] no-underline hover:underline"
					>
						{ __( 'Generate with AI', 'sureforms' ) }
					</Button>
				</div>
			) }

			{ showAiBox && (
				<div ref={ aiBox } className="space-y-2">
					<Text size={ 14 } weight={ 600 } color="primary">
						{ __(
							'Describe the form and AI builds it',
							'sureforms'
						) }
					</Text>
					{ /* Same box as the AI form builder. */ }
					<div
						className="relative rounded-lg shadow-lg p-[2px]"
						style={ {
							background:
								'linear-gradient(180deg, #FF5811 0%, #8B2E16 5%, #000000 10%, #000000 100%)',
						} }
					>
						<div className="relative bg-white rounded-[calc(0.5rem-1px)]">
							<TextArea
								aria-label={ __(
									'Describe the form you want to create',
									'sureforms'
								) }
								value={ prompt }
								size="lg"
								className="border-none focus:[box-shadow:none] focus:outline-none resize-none w-full min-h-[96px] max-h-[200px] text-text-primary pt-3 px-4 pb-2 rounded-[calc(0.5rem-1px)]"
								onChange={ ( value ) =>
									setPrompt(
										'string' === typeof value
											? value
											: value?.target?.value ?? ''
									)
								}
								maxLength={ MAX_PROMPT_LENGTH }
							/>
							<Container
								className="flex-wrap gap-y-2 py-2 px-4"
								align="center"
								justify="between"
							>
								<Text size={ 12 } color="tertiary">
									{ __(
										'Asks for a free account only if this site has used its free generations.',
										'sureforms'
									) }
								</Text>
								<Container.Item className="ml-auto gap-3 flex flex-row items-center">
									<span className="text-xs font-normal tabular-nums text-field-helper">
										{ sprintf(
											/* translators: 1: current prompt length, 2: maximum prompt length. */
											__( '%1$d/%2$d', 'sureforms' ),
											prompt.length,
											MAX_PROMPT_LENGTH
										) }
									</span>
									<Button
										className="gap-1"
										icon={
											<Sparkles className="w-4 h-4" />
										}
										iconPosition="left"
										size="md"
										variant="primary"
										onClick={ pickAi }
										disabled={
											!! leaving || ! prompt.trim()
										}
									>
										{ __( 'Generate', 'sureforms' ) }
									</Button>
								</Container.Item>
							</Container>
						</div>
					</div>
				</div>
			) }

			{ stripeMissing && (
				<Alert
					variant="info"
					title={ __( 'Connect Stripe to take real payments.', 'sureforms' ) }
					content={ __(
						'Your dashboard checklist shows you how once the form is built.',
						'sureforms'
					) }
				/>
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
