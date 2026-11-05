import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Container, Label, Title } from '@bsf/force-ui';

/**
 * One Premium feature per setup goal, offered once the first real entry has
 * arrived: the moment the free form has proved itself.
 */
const NEXT_FEATURE = {
	contact: [
		__( 'Send leads to your CRM', 'sureforms' ),
		__(
			'Premium connects entries to tools like FluentCRM and MailPoet.',
			'sureforms'
		),
	],
	payments: [
		__( 'Take PayPal payments', 'sureforms' ),
		__( 'Premium adds PayPal next to Stripe.', 'sureforms' ),
	],
	signup: [
		__( 'Register users from your form', 'sureforms' ),
		__(
			'Premium turns a sign-up form into a WordPress account.',
			'sureforms'
		),
	],
	booking: [
		__( 'Split long bookings into steps', 'sureforms' ),
		__( 'Premium multi-step forms keep long forms short.', 'sureforms' ),
	],
	feedback: [
		__( 'Ask one question at a time', 'sureforms' ),
		__(
			'Premium conversational forms show one question per screen.',
			'sureforms'
		),
	],
	default: [
		__( 'Show fields only when they apply', 'sureforms' ),
		__(
			'Premium conditional logic hides what is not needed.',
			'sureforms'
		),
	],
};

const ANSWERS = [
	[ 'yes', __( 'Yes', 'sureforms' ) ],
	[ 'partly', __( 'Partly', 'sureforms' ) ],
	[ 'no', __( 'No', 'sureforms' ) ],
];

/**
 * After the first real (non-admin) entry: "Did this form do what you
 * needed?", once, then one Premium feature that fits the setup goal.
 *
 * @since x.x.x
 */
const FirstEntryQuestion = () => {
	const state = srfm_admin?.get_started || {};
	const [ answer, setAnswer ] = useState( '' );

	if ( ! state.ask_feedback && ! answer ) {
		return null;
	}

	const send = ( value ) => {
		setAnswer( value );
		apiFetch( {
			path: '/sureforms/v1/get-started/entry-feedback',
			method: 'POST',
			data: { answer: value },
		} ).catch( () => {} );
	};

	const [ featureTitle, featureText ] =
		NEXT_FEATURE[ state.goal ] || NEXT_FEATURE.default;
	const showFeature = answer && ! srfm_admin?.is_pro_active;

	return (
		<Container
			direction="column"
			className="w-full gap-3 rounded-xl border border-solid border-alert-border-green bg-alert-background-green p-6"
		>
			<Title
				size="sm"
				tag="h3"
				title={
					state.feedback_form
						? sprintf(
							/* translators: %s: form title. */
							__(
								'%s got its first real entry',
								'sureforms'
							),
							state.feedback_form
						  )
						: __(
							'Your form got its first real entry',
							'sureforms'
						  )
				}
			/>
			{ answer ? (
				<Label size="sm" variant="neutral" className="font-normal">
					{ 'yes' === answer
						? __( 'Thanks. Glad it does the job.', 'sureforms' )
						: __(
							'Thanks for telling us. It helps us improve SureForms.',
							'sureforms'
						  ) }
				</Label>
			) : (
				<>
					<Label size="sm" variant="neutral">
						{ __(
							'Did this form do what you needed?',
							'sureforms'
						) }
					</Label>
					<Container className="flex-wrap gap-2">
						{ ANSWERS.map( ( [ value, label ] ) => (
							<Button
								key={ value }
								size="sm"
								variant="outline"
								onClick={ () => send( value ) }
							>
								{ label }
							</Button>
						) ) }
					</Container>
				</>
			) }
			{ showFeature && (
				<Container
					direction="column"
					className="gap-1 border-0 border-t border-solid border-border-subtle pt-3"
				>
					<Label
						size="sm"
						variant="neutral"
						className="font-semibold"
					>
						{ sprintf(
							/* translators: %s: a Premium feature, e.g. "Send leads to your CRM". */
							__( 'A next step for this form: %s', 'sureforms' ),
							featureTitle
						) }
					</Label>
					<Label size="sm" variant="neutral" className="font-normal">
						{ featureText }
					</Label>
					<div>
						<Button
							size="sm"
							variant="link"
							tag="a"
							href={ srfm_admin?.sureforms_pricing_page }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __( 'See Premium', 'sureforms' ) }
						</Button>
					</div>
				</Container>
			) }
		</Container>
	);
};

export default FirstEntryQuestion;
