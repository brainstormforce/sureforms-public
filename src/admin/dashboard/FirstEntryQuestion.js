import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Container, Label, Title } from '@bsf/force-ui';
import { ThumbsDown, ThumbsUp } from 'lucide-react';

const ANSWERS = [
	[ 'up', __( 'Yes', 'sureforms' ), ThumbsUp ],
	[ 'down', __( 'No', 'sureforms' ), ThumbsDown ],
];

/**
 * After the first real (non-admin) entry: "Is this form working for you?",
 * once, answered with a thumb up or down.
 *
 * @since 2.14.5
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
					{ 'up' === answer
						? __( 'Thanks. Glad it does the job.', 'sureforms' )
						: __(
							'Thanks for telling us. It helps us improve SureForms.',
							'sureforms'
						  ) }
				</Label>
			) : (
				<>
					<Label size="sm" variant="neutral">
						{ __( 'Is this form working for you?', 'sureforms' ) }
					</Label>
					<Container className="flex-wrap gap-2">
						{ ANSWERS.map( ( [ value, label, Icon ] ) => (
							<Button
								key={ value }
								size="sm"
								variant="outline"
								icon={ <Icon aria-hidden="true" /> }
								aria-label={ label }
								title={ label }
								onClick={ () => send( value ) }
							/>
						) ) }
					</Container>
				</>
			) }
		</Container>
	);
};

export default FirstEntryQuestion;
