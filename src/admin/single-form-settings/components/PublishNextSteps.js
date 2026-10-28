import { __ } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { initiateAuth } from '@Utils/Helpers';
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Notice,
	PanelRow,
	TextControl,
} from '@wordpress/components';

const POLL_MS = 4000;
const STEP_STYLE = { display: 'grid', gap: '8px', width: '100%' };
const ROW_STYLE = { display: 'flex', flexWrap: 'wrap', gap: '8px' };
const POLL_LIMIT = 150; // About ten minutes.

/**
 * True when the last notification email failed after the last one that went
 * out (Email_Delivery_Status last_outcome).
 *
 * @param {Object} status Email delivery status.
 * @return {boolean} Whether the newest outcome is a failure.
 */
const lastMailFailed = ( status ) => {
	const failedAt = Number( status?.last_outcome?.failed_at ) || 0;
	const acceptedAt = Number( status?.last_outcome?.accepted_at ) || 0;
	return (
		'attention' === status?.state ||
		( failedAt > 0 && failedAt >= acceptedAt )
	);
};

const MOODS = [
	[ 'easy', '🙂', __( 'Easy', 'sureforms' ) ],
	[ 'okay', '😐', __( 'Okay', 'sureforms' ) ],
	[ 'hard', '🙁', __( 'Hard', 'sureforms' ) ],
];

/**
 * After publishing: the jobs the old setup wizard did before a form existed,
 * now done with the form in hand. Send a test entry (and learn whether the
 * notification email went out), make sure emails arrive, connect AI, sign up
 * for tips, and say how building it went. Ends with a link to the dashboard's
 * Get started list, which holds the rest.
 *
 * @since x.x.x
 * @param {Object} props        Props.
 * @param {number} props.formId Form ID.
 */
const PublishNextSteps = ( { formId } ) => {
	const data = window.srfmPublishSteps || {};
	const permalink = useSelect(
		( select ) => select( 'core/editor' ).getPermalink(),
		[]
	);

	// Test entry: idle → waiting → received.
	const [ test, setTest ] = useState( data.test_done ? 'received' : 'idle' );
	const [ mail, setMail ] = useState( null );
	const polls = useRef( 0 );

	useEffect( () => {
		if ( 'waiting' !== test ) {
			return;
		}
		const timer = setInterval( () => {
			polls.current += 1;
			if ( polls.current > POLL_LIMIT ) {
				clearInterval( timer );
				setTest( 'idle' );
				return;
			}
			apiFetch( {
				path: `/sureforms/v1/entries/list?form_id=${ formId }&status=all&per_page=1`,
			} )
				.then( ( res ) => {
					if ( Number( res?.total ) > 0 ) {
						clearInterval( timer );
						setTest( 'received' );
						return apiFetch( {
							path: '/sureforms/v1/email-delivery/status',
						} ).then( setMail );
					}
				} )
				.catch( () => {} );
		}, POLL_MS );
		return () => clearInterval( timer );
	}, [ test, formId ] );

	// Tips by email.
	const [ tips, setTips ] = useState( data.ask_tips ? 'ask' : 'done' );
	const [ firstName, setFirstName ] = useState( data.lead?.first_name || '' );
	const [ email, setEmail ] = useState( data.lead?.email || '' );
	const [ consent, setConsent ] = useState( false );

	const sendTips = () => {
		setTips( 'sent' );
		apiFetch( {
			path: '/sureforms/v1/onboarding/user-details',
			method: 'POST',
			data: { first_name: firstName, last_name: '', email },
		} ).catch( () => {} );
	};

	// How was it?
	const [ mood, setMood ] = useState( data.ask_mood ? '' : 'given' );
	const sendMood = ( value ) => {
		setMood( value );
		apiFetch( {
			path: '/sureforms/v1/get-started/mood',
			method: 'POST',
			data: { mood: value, form_id: formId },
		} ).catch( () => {} );
	};

	const [ connecting, setConnecting ] = useState( false );
	const connectAi = () => {
		setConnecting( true );
		// Sends the page to the AI account sign-in; it returns to the dashboard.
		initiateAuth( 'dashboard' ).catch( () => setConnecting( false ) );
	};

	const mailFailed = mail && lastMailFailed( mail );
	const mailFixUrl = mail?.action?.url || mail?.links?.setup;

	return (
		<>
			<PanelRow>
				<div style={ STEP_STYLE }>
					<strong>
						{ __( 'Send yourself a test entry', 'sureforms' ) }
					</strong>
					{ 'idle' === test && (
						<>
							<p>
								{ __(
									'Open your form, fill it in once and submit it. We will check the notification email went out.',
									'sureforms'
								) }
							</p>
							<Button
								variant="secondary"
								href={ permalink }
								target="_blank"
								rel="noopener noreferrer"
								onClick={ () => {
									polls.current = 0;
									setTest( 'waiting' );
								} }
							>
								{ __( 'Open my form', 'sureforms' ) }
							</Button>
						</>
					) }
					{ 'waiting' === test && (
						<p>
							{ __(
								'Waiting for your test entry. Submit the form in the other tab.',
								'sureforms'
							) }
						</p>
					) }
					{ 'received' === test && ! mailFailed && (
						<p>
							{ mail
								? __(
									'Entry received, and the notification email went out.',
									'sureforms'
								  )
								: __( 'Test entry received.', 'sureforms' ) }
						</p>
					) }
					{ 'received' === test && mailFailed && (
						<Notice status="warning" isDismissible={ false }>
							<p>
								{ __(
									'Entry saved, but your site could not send the notification email. Many hosts block WordPress mail.',
									'sureforms'
								) }
							</p>
							{ mailFixUrl && (
								<ExternalLink href={ mailFixUrl }>
									{ mail?.action?.label ||
										__(
											'Fix email delivery',
											'sureforms'
										) }
								</ExternalLink>
							) }
						</Notice>
					) }
				</div>
			</PanelRow>

			{ ! data.mail_ok && ! mailFailed && (
				<PanelRow>
					<div style={ STEP_STYLE }>
						<strong>
							{ __(
								'Make sure notification emails arrive',
								'sureforms'
							) }
						</strong>
						<p>
							{ data.mail_failed
								? __(
									'Your site could not send the last notification email.',
									'sureforms'
								  )
								: __(
									'Many hosts block WordPress email. Check yours is set up so you hear about every entry.',
									'sureforms'
								  ) }
						</p>
						{ data.mail_url && (
							<ExternalLink href={ data.mail_url }>
								{ data.mail_failed
									? __( 'Fix email delivery', 'sureforms' )
									: __( 'Check email delivery', 'sureforms' ) }
							</ExternalLink>
						) }
					</div>
				</PanelRow>
			) }

			{ ! data.ai_connected && (
				<PanelRow>
					<div style={ STEP_STYLE }>
						<strong>
							{ __( 'Connect AI (free)', 'sureforms' ) }
						</strong>
						<p>
							{ __(
								'Build your next form by describing it in a sentence.',
								'sureforms'
							) }
						</p>
						<div style={ ROW_STYLE }>
							<Button
								variant="secondary"
								onClick={ connectAi }
								isBusy={ connecting }
								disabled={ connecting }
							>
								{ __( 'Connect AI', 'sureforms' ) }
							</Button>
						</div>
					</div>
				</PanelRow>
			) }

			{ 'ask' === tips && (
				<PanelRow>
					<div style={ STEP_STYLE }>
						<strong>
							{ __( 'Get form tips by email', 'sureforms' ) }
						</strong>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'First name', 'sureforms' ) }
							value={ firstName }
							onChange={ setFirstName }
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="email"
							label={ __( 'Email', 'sureforms' ) }
							value={ email }
							onChange={ setEmail }
						/>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __(
								'Send me SureForms tips and product news. Unsubscribe any time.',
								'sureforms'
							) }
							checked={ consent }
							onChange={ setConsent }
						/>
						<div style={ ROW_STYLE }>
							<Button
								variant="secondary"
								disabled={ ! consent || ! email || ! firstName }
								onClick={ sendTips }
							>
								{ __( 'Send me tips', 'sureforms' ) }
							</Button>
							<Button
								variant="tertiary"
								onClick={ () => setTips( 'done' ) }
							>
								{ __( 'No thanks', 'sureforms' ) }
							</Button>
						</div>
					</div>
				</PanelRow>
			) }
			{ 'sent' === tips && (
				<PanelRow>
					<p>{ __( "You're on the list. Thanks!", 'sureforms' ) }</p>
				</PanelRow>
			) }

			{ 'given' !== mood && (
				<PanelRow>
					<div style={ STEP_STYLE }>
						<strong>
							{ __( 'How was building this form?', 'sureforms' ) }
						</strong>
						{ mood ? (
							<p>
								{ __( 'Thanks for telling us.', 'sureforms' ) }
							</p>
						) : (
							<div
								style={ ROW_STYLE }
								role="group"
								aria-label={ __(
									'How was building this form?',
									'sureforms'
								) }
							>
								{ MOODS.map( ( [ value, face, label ] ) => (
									<Button
										key={ value }
										variant="secondary"
										onClick={ () => sendMood( value ) }
									>
										<span aria-hidden="true">{ face }</span>
										&nbsp;{ label }
									</Button>
								) ) }
							</div>
						) }
					</div>
				</PanelRow>
			) }
			{ data.dashboard_url && (
				<PanelRow>
					<div style={ STEP_STYLE }>
						<p>
							{ __(
								'Your SureForms dashboard has a short checklist for the rest.',
								'sureforms'
							) }
						</p>
						<div style={ ROW_STYLE }>
							<Button
								variant="link"
								href={ data.dashboard_url }
							>
								{ __(
									'See your setup checklist',
									'sureforms'
								) }
							</Button>
						</div>
					</div>
				</PanelRow>
			) }
		</>
	);
};

export default PublishNextSteps;
