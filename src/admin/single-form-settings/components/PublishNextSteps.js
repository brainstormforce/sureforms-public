import { __, sprintf } from '@wordpress/i18n';
import {
	createInterpolateElement,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Modal,
	PanelRow,
	Spinner,
	TextControl,
} from '@wordpress/components';
import {
	AlertTriangle,
	ArrowRight,
	Check,
	ExternalLink,
	Sparkles,
} from 'lucide-react';

const POLL_MS = 3000;
const POLL_LIMIT = 200; // About ten minutes.
const OK_MAIL_STATES = [ 'ready', 'other_mailer' ];

/**
 * True when the last notification email failed after the last one that went
 * out (Email_Delivery_Status last_outcome).
 *
 * @param {Object} status Email delivery status.
 * @param {number} since  Unix time of the last fix from this panel: a failure
 *                        before it was sent by the setup it replaced.
 * @return {boolean} Whether the newest outcome is a failure.
 */
const lastMailFailed = ( status, since = 0 ) => {
	const failedAt = Number( status?.last_outcome?.failed_at ) || 0;
	const acceptedAt = Number( status?.last_outcome?.accepted_at ) || 0;
	return (
		'attention' === status?.state ||
		( failedAt > since && failedAt >= acceptedAt )
	);
};

// Fixes the setup's email screen handles (Get_Started::EMAIL_SETUP_ACTIONS):
// install SureMail, then a free SureContact account in one click.
const EMAIL_SETUP_ACTIONS = [ 'install_activate', 'activate', 'open_suremail' ];

// Easiest first. Values match Get_Started::MOODS.
const MOODS = [
	[ 'easy', '🙂', __( 'Easy', 'sureforms' ) ],
	[ 'okay', '😐', __( 'Neither easy nor difficult', 'sureforms' ) ],
	[ 'hard', '🙁', __( 'Difficult', 'sureforms' ) ],
];

// After "okay" or "hard": what slowed the owner down, the reply, and the help
// link's label. Keys match Get_Started::MOOD_REASONS, which has the links.
const MOOD_REASONS = [
	[
		'fields',
		__( 'Finding the right fields', 'sureforms' ),
		__( 'This guide covers every field and when to use it.', 'sureforms' ),
		__( 'Read the field guide', 'sureforms' ),
	],
	[
		'styling',
		__( 'Styling and layout', 'sureforms' ),
		__( 'Here is how to style your form in the editor.', 'sureforms' ),
		__( 'Read the styling guide', 'sureforms' ),
	],
	[
		'settings',
		__( 'Settings and notifications', 'sureforms' ),
		__( 'Here is how to set up who gets emailed, and what.', 'sureforms' ),
		__( 'Read the notifications guide', 'sureforms' ),
	],
	[
		'other',
		__( 'Something else', 'sureforms' ),
		__( 'Tell us what happened and our team will help.', 'sureforms' ),
		__( 'Contact support', 'sureforms' ),
	],
];

/**
 * The mark at the start of a checklist row.
 *
 * @param {Object} props       Props.
 * @param {string} props.state done, open, waiting or warning.
 */
const StepMark = ( { state } ) => {
	if ( 'waiting' === state ) {
		return (
			<span className="srfm-next-steps__mark is-waiting">
				<Spinner />
			</span>
		);
	}
	return (
		<span className={ `srfm-next-steps__mark is-${ state }` }>
			{ 'done' === state && <Check size={ 12 } strokeWidth={ 3 } /> }
			{ 'warning' === state && (
				<AlertTriangle size={ 12 } strokeWidth={ 2.5 } />
			) }
		</span>
	);
};

/**
 * One checklist row: a mark and a title. Only the row to do now is expanded,
 * with its help and its action; done and later rows stay one line.
 *
 * @param {Object}      props          Props.
 * @param {string}      props.state    done, open, waiting or warning.
 * @param {string}      props.title    What to do.
 * @param {string}      props.detail   Help, or the outcome.
 * @param {boolean}     props.optional Shows an "Optional" tag.
 * @param {boolean}     props.expanded Show the help and the action.
 * @param {JSX.Element} props.children The row's action.
 */
const Step = ( { state, title, detail, optional, expanded = true, children } ) => (
	<li
		className={ `srfm-next-steps__step is-${ state }${
			expanded ? '' : ' is-compact'
		}` }
	>
		<StepMark state={ state } />
		<div className="srfm-next-steps__body">
			<span className="srfm-next-steps__title">
				{ title }
				{ optional && (
					<span className="srfm-next-steps__tag">
						{ __( 'Optional', 'sureforms' ) }
					</span>
				) }
			</span>
			{ expanded && detail && (
				<span className="srfm-next-steps__detail">{ detail }</span>
			) }
			{ expanded && children && 'done' !== state && (
				<span className="srfm-next-steps__action">{ children }</span>
			) }
		</div>
	</li>
);

/**
 * Size and place of the AI sign-in window: big enough for the sign-in page's
 * card and its Connect button (it cuts them off below about 900×860),
 * centred on the editor, and never larger than the screen.
 *
 * @return {string} window.open() features.
 */
const signInWindowFeatures = () => {
	const width = Math.min( 900, window.screen?.availWidth || 900 );
	const height = Math.min( 860, window.screen?.availHeight || 860 );
	const left = Math.max(
		0,
		Math.round( window.screenX + ( ( window.outerWidth - width ) / 2 ) )
	);
	const top = Math.max(
		0,
		Math.round( window.screenY + ( ( window.outerHeight - height ) / 2 ) )
	);
	return `popup,width=${ width },height=${ height },left=${ left },top=${ top }`;
};

/**
 * The popup's address for a page: `srfm_popup` has the page drop the admin bar
 * and menu itself. The editor runs isolated (Document-Isolation-Policy), so it
 * cannot reach into the frame to do that.
 *
 * @param {string} url Same-site page.
 * @return {string} Address with the flag, before any #route.
 */
const popupUrl = ( url ) => {
	try {
		const next = new URL( url, window.location.href );
		next.searchParams.set( 'srfm_popup', '1' );
		return next.toString();
	} catch ( e ) {
		return url;
	}
};

/**
 * A page of this site in a modal over the editor: the live form for a test
 * entry, or an email delivery screen.
 *
 * @param {Object}      props          Props.
 * @param {string}      props.title    Modal title.
 * @param {string}      props.subtitle Line under the title.
 * @param {string}      props.url      Same-site page to show.
 * @param {Function}    props.onClose  Called when the modal closes.
 * @param {JSX.Element} props.toolbar  Shown under the subtitle, above the page.
 * @param {JSX.Element} props.children Shown in place of the page, e.g. once
 *                                     the test response is in.
 */
const FramePopup = ( { title, subtitle, url, onClose, toolbar, children } ) => {
	// 'loading' until the page says it is ready, 'failed' if it never does.
	const [ status, setStatus ] = useState( 'loading' );
	// Bumped by "Try again" to load the frame afresh.
	const [ attempt, setAttempt ] = useState( 0 );
	const frame = useRef( null );
	const settle = useRef( null );
	// Pages the frame has loaded, and how many of them said they were ready. A
	// good page says so before its `load`, so one left short is an error page,
	// whether the first page or one the popup moved on to (SureMail's screens).
	const loads = useRef( 0 );
	const readies = useRef( 0 );

	// Shown once the page says it is ready (Get_Started::print_popup_ready_script),
	// never on `load` alone: the browser fires `load` for its own error page too
	// (a request that failed or timed out), which would show the owner a broken
	// page. A `load` with no "ready" soon after is that error page.
	useEffect( () => {
		const onMessage = ( event ) => {
			if (
				event.origin === window.location.origin &&
				event.source === frame.current?.contentWindow &&
				'srfm-popup-ready' === event.data?.type
			) {
				readies.current += 1;
				clearTimeout( settle.current );
				setStatus( 'ready' );
			}
		};
		window.addEventListener( 'message', onMessage );
		// Nothing at all after this long: give the owner a way on.
		const giveUp = setTimeout(
			() => setStatus( ( now ) => ( 'loading' === now ? 'failed' : now ) ),
			20000
		);
		return () => {
			window.removeEventListener( 'message', onMessage );
			clearTimeout( giveUp );
			clearTimeout( settle.current );
		};
	}, [ attempt ] );

	const onFrameLoad = () => {
		loads.current += 1;
		clearTimeout( settle.current );
		settle.current = setTimeout( () => {
			if ( readies.current < loads.current ) {
				setStatus( 'failed' );
			}
		}, 3000 );
	};

	const retry = () => {
		loads.current = 0;
		readies.current = 0;
		setStatus( 'loading' );
		setAttempt( ( n ) => n + 1 );
	};

	return (
		<Modal
			title={ title }
			onRequestClose={ onClose }
			className="srfm-next-steps-popup"
			overlayClassName="srfm-next-steps-popup-overlay"
		>
			{ subtitle && (
				<p className="srfm-next-steps-popup__subtitle">{ subtitle }</p>
			) }
			{ toolbar }
			{ children }
			{ ! children && 'loading' === status && (
				<div className="srfm-next-steps-popup__loading">
					<Spinner />
				</div>
			) }
			{ ! children && 'failed' === status && (
				<div className="srfm-next-steps-popup__loading srfm-next-steps-popup__failed" role="alert">
					<span className="srfm-next-steps-popup__failed-title">
						{ __( 'This did not load', 'sureforms' ) }
					</span>
					<span className="srfm-next-steps-popup__failed-text">
						{ __(
							'The page could not be reached just now. Try again, or open it in a new tab.',
							'sureforms'
						) }
					</span>
					<span className="srfm-next-steps-popup__failed-actions">
						<Button variant="primary" onClick={ retry }>
							{ __( 'Try again', 'sureforms' ) }
						</Button>
						<Button
							variant="secondary"
							href={ url }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __( 'Open in a new tab', 'sureforms' ) }
						</Button>
					</span>
				</div>
			) }
			<iframe
				hidden={ !! children }
				key={ attempt }
				ref={ frame }
				src={ popupUrl( url ) }
				title={ title }
				onLoad={ onFrameLoad }
				className={ `srfm-next-steps-popup__frame${
					'ready' === status ? '' : ' is-loading'
				}` }
			/>
		</Modal>
	);
};

/**
 * After publishing: a short checklist for this form, driven by its state. It
 * is published (and where visitors can reach it); submit a test response;
 * check the notification email arrived. Only the next check is expanded. Then
 * AI, a one-tap "how easy was it", tips by email, and a link to the
 * dashboard's Get started list, which holds the rest.
 *
 * @since x.x.x
 * @param {Object} props        Props.
 * @param {number} props.formId Form ID.
 */
const PublishNextSteps = ( { formId } ) => {
	const data = window.srfmPublishSteps || {};
	const { permalink, notifications, instantForm } = useSelect(
		( select ) => {
			const editor = select( 'core/editor' );
			const meta = editor.getEditedPostAttribute( 'meta' ) || {};
			return {
				permalink: editor.getPermalink(),
				notifications: meta._srfm_email_notification,
				instantForm: !! meta._srfm_instant_form_settings
					?.enable_instant_form,
			};
		},
		[]
	);

	// Who this form's notifications go to: the switched-on notifications'
	// recipients, with {admin_email} shown as the address. Other smart tags
	// ({form:email}) are the visitor's own copy, not an inbox to check.
	const recipients = [
		...new Set(
			( Array.isArray( notifications ) ? notifications : [] )
				.filter( ( item ) => item?.status )
				.flatMap( ( item ) =>
					String( item?.email_to || '' ).split( ',' )
				)
				.map( ( address ) =>
					address
						.trim()
						.replace( '{admin_email}', data.admin_email || '' )
				)
				.filter( ( address ) => address && ! address.includes( '{' ) )
		),
	].join( ', ' );
	// The notification settings, opened by reloading the editor on them: the
	// form was just saved, so nothing is lost.
	const notificationsUrl = ( () => {
		const url = new URL( window.location.href );
		url.searchParams.set( 'srfm_focus', 'notifications' );
		return url.toString();
	} )();

	// A recipient for the test only, set in the test popup: the form's saved
	// notification settings stay as they are (Get_Started::use_test_recipient).
	const [ testEmail, setTestEmail ] = useState( '' );
	const [ testToken, setTestToken ] = useState( '' );
	const [ recipientDraft, setRecipientDraft ] = useState( null );
	const [ recipientError, setRecipientError ] = useState( '' );
	const testRecipient = testEmail || recipients || data.admin_email || '';
	const saveTestRecipient = () => {
		const email = ( recipientDraft || '' ).trim();
		setRecipientError( '' );
		apiFetch( {
			path: '/sureforms/v1/get-started/test-recipient',
			method: 'POST',
			data: { form_id: formId, email },
		} )
			.then( ( res ) => {
				setTestEmail( email );
				setTestToken( res?.token || '' );
				setRecipientDraft( null );
			} )
			.catch( () =>
				setRecipientError(
					__( 'Enter a valid email address.', 'sureforms' )
				)
			);
	};
	// The form in the popup, carrying the test recipient's token if there is one.
	const testUrl = ( () => {
		if ( ! permalink || ! testToken ) {
			return permalink;
		}
		try {
			const url = new URL( permalink, window.location.href );
			url.searchParams.set( 'srfm_test', testToken );
			return url.toString();
		} catch ( e ) {
			return permalink;
		}
	} )();

	// The owner checked the inbox: the notification email arrived.
	const [ mailConfirmed, setMailConfirmed ] = useState(
		!! data.mail_confirmed
	);
	const confirmMail = () => {
		setMailConfirmed( true );
		apiFetch( {
			path: '/sureforms/v1/get-started/confirm',
			method: 'POST',
			data: { item: 'mail' },
		} ).catch( () => {} );
	};

	// Test entry for this form: idle → waiting (form open in the popup) →
	// received, or missed when the popup closes or the wait runs out first.
	const [ test, setTest ] = useState( 'idle' );
	// The test response, for "View test response".
	const [ entryId, setEntryId ] = useState( 0 );
	// Live email delivery status; until it is read, the page-load data stands.
	const [ mail, setMail ] = useState( null );
	// Which popup is open: 'test', 'mail' or none.
	const [ popup, setPopup ] = useState( '' );
	const polls = useRef( 0 );

	const entriesPath = `/sureforms/v1/entries/list?form_id=${ formId }&status=all&per_page=1`;
	const readMail = () =>
		apiFetch( { path: '/sureforms/v1/email-delivery/status' } )
			.then( setMail )
			.catch( () => {} );

	const checkEntries = () =>
		apiFetch( { path: entriesPath } )
			.then( ( res ) => {
				if ( Number( res?.total ) > 0 ) {
					// Done: the popup stays open and says so.
					setEntryId( Number( res?.entries?.[ 0 ]?.ID ) || 0 );
					setTest( 'received' );
					return readMail();
				}
			} )
			.catch( () => {} );

	const openTest = () => {
		polls.current = 0;
		setTest( 'waiting' );
		setPopup( 'test' );
	};

	// Closed before an entry came in: check once more, else say none came.
	const closeTest = () => {
		setPopup( '' );
		if ( 'received' === test ) {
			return;
		}
		apiFetch( { path: entriesPath } )
			.then( ( res ) => {
				if ( Number( res?.total ) > 0 ) {
					setTest( 'received' );
					return readMail();
				}
				setTest( ( now ) => ( 'waiting' === now ? 'missed' : now ) );
			} )
			.catch( () => setTest( 'missed' ) );
	};

	// The form in the popup posts this with its success message (not on a
	// redirect): look now rather than at the next poll.
	useEffect( () => {
		const onMessage = ( event ) => {
			if (
				event.origin === window.location.origin &&
				'srfm-test-submitted' === event.data?.type
			) {
				setTimeout( checkEntries, 800 );
			}
		};
		window.addEventListener( 'message', onMessage );
		return () => window.removeEventListener( 'message', onMessage );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- checkEntries only reads entriesPath.
	}, [ entriesPath ] );

	// When the email popup last closed: failures before it came from the
	// setup the owner just replaced.
	const mailFixedAt = useRef( 0 );
	const closeMail = () => {
		mailFixedAt.current = Math.floor( Date.now() / 1000 );
		setPopup( '' );
		readMail();
	};

	// The email screen in the popup posts this when the owner continues or
	// skips: close it and show the new state.
	useEffect( () => {
		const onMessage = ( event ) => {
			if (
				event.origin === window.location.origin &&
				'srfm-mail-done' === event.data?.type
			) {
				closeMail();
			}
		};
		window.addEventListener( 'message', onMessage );
		return () => window.removeEventListener( 'message', onMessage );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- closeMail only sets state and reads.
	}, [] );

	// A form that already has an entry has been tried out.
	useEffect( () => {
		apiFetch( { path: entriesPath } )
			.then( ( res ) => {
				if ( Number( res?.total ) > 0 ) {
					setTest( ( now ) => ( 'idle' === now ? 'received' : now ) );
				}
			} )
			.catch( () => {} );
	}, [ entriesPath ] );

	useEffect( () => {
		if ( 'waiting' !== test ) {
			return;
		}
		const timer = setInterval( () => {
			polls.current += 1;
			if ( polls.current > POLL_LIMIT ) {
				clearInterval( timer );
				setTest( 'missed' );
				setPopup( '' );
				return;
			}
			checkEntries();
		}, POLL_MS );
		return () => clearInterval( timer );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- checkEntries only reads entriesPath.
	}, [ test, entriesPath ] );

	// Tips by email: a link that opens the form.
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

	// How was it? Asked once per site. "Easy" thanks and goes; "okay" or
	// "hard" asks what slowed the owner down and points to help for it.
	const [ mood, setMood ] = useState( data.ask_mood ? '' : 'given' );
	const [ moodReason, setMoodReason ] = useState( '' );
	const sendMood = ( value, reason = '' ) => {
		apiFetch( {
			path: '/sureforms/v1/get-started/mood',
			method: 'POST',
			data: { mood: value, form_id: formId, ...( reason && { reason } ) },
		} ).catch( () => {} );
	};
	const pickMood = ( value ) => {
		setMood( value );
		sendMood( value );
	};
	const pickReason = ( reason ) => {
		setMoodReason( reason );
		sendMood( mood, reason );
	};
	// "Easy": a thank-you, then the question goes so the panel stays short.
	useEffect( () => {
		if ( 'easy' !== mood ) {
			return;
		}
		const timer = setTimeout( () => setMood( 'given' ), 4000 );
		return () => clearTimeout( timer );
	}, [ mood ] );
	const reasonReply = MOOD_REASONS.find( ( [ key ] ) => key === moodReason );

	// AI sign-in runs on another site, so it gets a popup window rather than
	// the modal. The dashboard page it returns to posts back and closes it.
	const [ ai, setAi ] = useState( data.ai_connected ? 'done' : 'open' );
	const aiWindow = useRef( null );
	// Already connected: no offer at all. Connected from here: say so, then
	// drop it so the panel stays short.
	const [ aiGone, setAiGone ] = useState( !! data.ai_connected );
	useEffect( () => {
		if ( 'done' !== ai || aiGone ) {
			return;
		}
		const timer = setTimeout( () => setAiGone( true ), 6000 );
		return () => clearTimeout( timer );
	}, [ ai, aiGone ] );

	useEffect( () => {
		const onMessage = ( event ) => {
			if (
				event.origin !== window.location.origin ||
				'srfm-ai-connected' !== event.data?.type
			) {
				return;
			}
			setAi( event.data.success ? 'done' : 'failed' );
		};
		window.addEventListener( 'message', onMessage );
		return () => window.removeEventListener( 'message', onMessage );
	}, [] );

	// The window looks closed: closed by hand, or the sign-in (Google) cut its
	// link back to this page, so no message comes. Free the button at once, and
	// quietly ask the site for two minutes whether the sign-in went through.
	useEffect( () => {
		if ( 'connecting' !== ai ) {
			return;
		}
		const timer = setInterval( () => {
			if ( aiWindow.current?.closed ) {
				setAi( 'checking' );
			}
		}, 1000 );
		return () => clearInterval( timer );
	}, [ ai ] );

	useEffect( () => {
		if ( 'checking' !== ai ) {
			return;
		}
		let checks = 0;
		const check = () => {
			checks += 1;
			apiFetch( { path: '/sureforms/v1/get-started/editor' } )
				.then( ( res ) => {
					if ( res?.ai_connected ) {
						setAi( 'done' );
					} else if ( checks >= 30 ) {
						setAi( ( now ) => ( 'checking' === now ? 'open' : now ) );
					}
				} )
				.catch( () => {} );
		};
		check();
		const timer = setInterval( check, 4000 );
		return () => clearInterval( timer );
	}, [ ai ] );

	const connectAi = () => {
		// Opened in the click itself so popup blockers allow it.
		const win = window.open( '', 'srfm-ai-connect', signInWindowFeatures() );
		aiWindow.current = win;
		setAi( 'connecting' );
		apiFetch( {
			path: '/sureforms/v1/initiate-auth?source=popup',
			method: 'GET',
		} )
			.then( ( response ) => {
				if ( ! response?.success ) {
					throw response;
				}
				if ( win ) {
					win.location.href = response.data;
				} else {
					// Popups blocked: sign in in this tab instead.
					window.location.href = response.data;
				}
			} )
			.catch( () => {
				win?.close();
				setAi( 'failed' );
			} );
	};

	const mailFailed = !! mail && lastMailFailed( mail, mailFixedAt.current );
	const mailFixUrl =
		( mail && EMAIL_SETUP_ACTIONS.includes( mail.action?.type )
			? data.mail_setup
			: '' ) ||
		mail?.action?.url ||
		mail?.links?.setup ||
		data.mail_url;
	const mailFixLabel = mail?.action?.label;

	// Test entry row.
	let testState = 'open';
	let testDetail = __(
		'Fill in your form and check that the response is saved.',
		'sureforms'
	);
	if ( 'waiting' === test ) {
		testState = 'waiting';
		testDetail = __(
			'Fill in and submit the form. This updates on its own.',
			'sureforms'
		);
	} else if ( 'missed' === test ) {
		testDetail = __(
			'No test response received yet. Fill in and submit the form, then wait for this to update.',
			'sureforms'
		);
	} else if ( 'received' === test ) {
		testState = 'done';
	}

	// Email row, from the live status once it has been read.
	const mailOk = mail
		? OK_MAIL_STATES.includes( mail.state ) && ! mailFailed
		: data.mail_ok;
	// An email service is in place: what is left is checking the inbox.
	const mailCheck = mailOk && ! mailConfirmed;
	let mailState = 'open';
	if ( mailOk && mailConfirmed ) {
		mailState = 'done';
	} else if ( ! mailOk && ( mail ? mailFailed : data.mail_failed ) ) {
		mailState = 'warning';
	}

	let mailTitle = __( 'Set up email delivery', 'sureforms' );
	let mailDetail = __(
		'Many hosts block WordPress email. Set up a sender so you hear about every response.',
		'sureforms'
	);
	if ( mailCheck || 'done' === mailState ) {
		mailTitle = __( 'Check your notification email', 'sureforms' );
	} else if ( 'warning' === mailState ) {
		mailTitle = __( 'Fix email delivery', 'sureforms' );
		mailDetail = __(
			'Your site could not send the last notification email. Fix it so you hear about every response.',
			'sureforms'
		);
	}

	// Once the test response is in, its notification is what to look for.
	const mailCheckDetail =
		'received' === test
			? sprintf(
				/* translators: %s: email addresses. */
				__(
					'Your test response sent a notification to %s. Check that inbox.',
					'sureforms'
				),
				testRecipient
			  )
			: sprintf(
				/* translators: %s: email addresses. */
				__(
					'Notifications are sent to %s. Submit a test response, then check that inbox.',
					'sureforms'
				),
				testRecipient
			  );

	// The publish row says how visitors can reach the form now.
	let publishDetail = __(
		'Your form is available to add to a page.',
		'sureforms'
	);
	if ( data.embedded_on?.title ) {
		publishDetail = sprintf(
			/* translators: %s: title of the page the form is on. */
			__( 'Visitors can use it on %s.', 'sureforms' ),
			data.embedded_on.title
		);
	} else if ( instantForm ) {
		publishDetail = __(
			'Anyone with the form link can open it directly.',
			'sureforms'
		);
	}

	// Free sites get 10 more AI generations for connecting (the AI builder's
	// limit popup offers the same); Premium has its own, so no bonus there.
	const aiBonus = !! data.ai_bonus;
	const aiDetail =
		{
			done: aiBonus
				? __( 'Connected! 10 more AI forms are ready for you.', 'sureforms' )
				: __( 'Connected! AI is ready for your next form.', 'sureforms' ),
			// The window opens on "Login to Your Account": say a new account
			// is fine too, or a first-time owner may think it is not for them.
			connecting: __(
				'Sign in, or create a free account, in the window that opened. This updates on its own.',
				'sureforms'
			),
			failed: __( 'That did not connect. Please try again.', 'sureforms' ),
		}[ ai ] ||
		( aiBonus
			? __(
				'Connect a free SureForms AI account. Then describe your next form in one sentence and AI builds it.',
				'sureforms'
			  )
			: __(
				'Describe your next form in one sentence and AI builds it.',
				'sureforms'
			  ) );

	const required = [ 'done', testState, mailState ];
	const doneCount = required.filter( ( state ) => 'done' === state ).length;
	// The row to do now: the first one not done. The test comes first, as
	// the email check needs its response.
	const current = [ 'test', 'mail' ][
		[ testState, mailState ].findIndex( ( state ) => 'done' !== state )
	];

	return (
		<PanelRow className="srfm-next-steps-row">
			<div className="srfm-next-steps">
				<div className="srfm-next-steps__head">
					<span className="srfm-next-steps__heading">
						{ __( 'Check your form works', 'sureforms' ) }
					</span>
					<span className="srfm-next-steps__count">
						{ sprintf(
							/* translators: 1: checks done, 2: checks in all. */
							__( '%1$d of %2$d checks complete', 'sureforms' ),
							doneCount,
							required.length
						) }
					</span>
				</div>
				<div
					className="srfm-next-steps__bar"
					role="progressbar"
					aria-valuemin={ 0 }
					aria-valuemax={ required.length }
					aria-valuenow={ doneCount }
					aria-label={ __( 'Setup progress', 'sureforms' ) }
				>
					<span
						style={ {
							width: `${
								( doneCount / required.length ) * 100
							}%`,
						} }
					/>
				</div>

				<ul className="srfm-next-steps__list">
					<Step
						state="done"
						title={ __( 'Form published', 'sureforms' ) }
						detail={ publishDetail }
						expanded
					/>

					<Step
						state={ testState }
						title={ __( 'Submit a test response', 'sureforms' ) }
						detail={ testDetail }
						expanded={ 'test' === current }
					>
						{ permalink && (
							<Button
								variant="secondary"
								size="compact"
								onClick={ openTest }
							>
								{ {
									waiting: __( 'Open form again', 'sureforms' ),
									missed: __( 'Try again', 'sureforms' ),
								}[ test ] ||
									__( 'Open form to test', 'sureforms' ) }
							</Button>
						) }
						{ /* Said before the test, so the owner checks the right inbox. */ }
						<span className="srfm-next-steps__recipient">
							{ testEmail || recipients
								? sprintf(
									/* translators: %s: email addresses. */
									__( 'Notifications go to %s.', 'sureforms' ),
									testEmail || recipients
								  )
								: __(
									'This form sends no notification email.',
									'sureforms'
								  ) }
						</span>
					</Step>

					<Step
						state={ mailState }
						title={ mailTitle }
						detail={
							mailCheck ? mailCheckDetail : mailDetail
						}
						// A problem is never folded away behind the test.
						expanded={
							'mail' === current || 'warning' === mailState
						}
					>
						{ mailCheck ? (
							<span className="srfm-next-steps__buttons is-stacked">
								<Button
									variant="secondary"
									size="compact"
									onClick={ confirmMail }
								>
									{ __( 'I received the email', 'sureforms' ) }
								</Button>
								{ mailFixUrl && (
									<Button
										variant="link"
										className="srfm-next-steps__link"
										onClick={ () => setPopup( 'mail' ) }
									>
										{ __( "I didn't receive it", 'sureforms' ) }
									</Button>
								) }
								<a
									className="srfm-next-steps__help"
									href={ notificationsUrl }
								>
									{ __( 'Edit notification settings', 'sureforms' ) }
								</a>
							</span>
						) : (
							mailFixUrl && (
								<Button
									variant="secondary"
									size="compact"
									onClick={ () => setPopup( 'mail' ) }
								>
									{ mailFixLabel ||
										( 'warning' === mailState
											? __( 'Fix email delivery', 'sureforms' )
											: __( 'Set up email delivery', 'sureforms' ) ) }
								</Button>
							)
						) }
					</Step>
				</ul>

				{ /* Not a checklist row: a bonus offer, gone once AI is connected. */ }
				{ ! aiGone && (
					<div
						className={ `srfm-next-steps__ai is-${ ai }` }
						role="group"
						aria-labelledby="srfm-next-steps-ai-title"
					>
						<span className="srfm-next-steps__ai-icon" aria-hidden="true">
							{ 'done' === ai ? (
								<Check size={ 16 } strokeWidth={ 3 } />
							) : (
								<Sparkles size={ 16 } />
							) }
						</span>
						<div className="srfm-next-steps__body">
							<span className="srfm-next-steps__ai-tag">
								{ __( 'Free bonus', 'sureforms' ) }
							</span>
							<span
								id="srfm-next-steps-ai-title"
								className="srfm-next-steps__title"
							>
								{ aiBonus
									? __( 'Get 10 more AI forms, free', 'sureforms' )
									: __(
										'Build forms by describing them',
										'sureforms'
									  ) }
							</span>
							<span
								className="srfm-next-steps__detail"
								role={ 'done' === ai ? 'status' : undefined }
							>
								{ aiDetail }
							</span>
							{ 'done' !== ai && (
								<span className="srfm-next-steps__action">
									<Button
										variant="primary"
										size="compact"
										onClick={ connectAi }
										isBusy={ 'connecting' === ai }
										disabled={ 'connecting' === ai }
									>
										{ {
											failed: __( 'Try again', 'sureforms' ),
											connecting: __(
												'Waiting for sign-in…',
												'sureforms'
											),
										}[ ai ] ||
											__( 'Connect for free', 'sureforms' ) }
									</Button>
								</span>
							) }
						</div>
					</div>
				) }

				{ 'given' !== mood && (
					<div className="srfm-next-steps__extra" aria-live="polite">
						{ 'easy' === mood && (
							<span className="srfm-next-steps__extra-title">
								{ __( 'Thanks for your feedback.', 'sureforms' ) }
							</span>
						) }
						{ [ 'okay', 'hard' ].includes( mood ) && ! reasonReply && (
							<>
								<span
									id="srfm-next-steps-reason-title"
									className="srfm-next-steps__extra-title"
								>
									{ __( 'Thanks for your feedback.', 'sureforms' ) }
								</span>
								<span className="srfm-next-steps__detail">
									{ __(
										'Anything we could improve? (Optional)',
										'sureforms'
									) }
								</span>
								<div
									className="srfm-next-steps__reasons"
									role="group"
									aria-labelledby="srfm-next-steps-reason-title"
								>
									{ MOOD_REASONS.map( ( [ key, label ] ) => (
										<button
											key={ key }
											type="button"
											className="srfm-next-steps__mood"
											onClick={ () => pickReason( key ) }
										>
											{ label }
										</button>
									) ) }
								</div>
								<Button
									variant="link"
									className="srfm-next-steps__skip"
									onClick={ () => setMood( 'given' ) }
								>
									{ __( 'Skip', 'sureforms' ) }
								</Button>
							</>
						) }
						{ reasonReply && (
							<>
								<span className="srfm-next-steps__extra-title">
									{ __( 'Thanks, that helps us improve.', 'sureforms' ) }
								</span>
								<span className="srfm-next-steps__detail">
									{ reasonReply[ 2 ] }
								</span>
								{ data.mood_help?.[ moodReason ] && (
									<a
										className="srfm-next-steps__help"
										href={ data.mood_help[ moodReason ] }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ reasonReply[ 3 ] }
										<ExternalLink size={ 12 } aria-hidden="true" />
									</a>
								) }
							</>
						) }
						{ ! mood && (
							<span className="srfm-next-steps__extra-title">
								{ __(
									'How easy was it to create your form?',
									'sureforms'
								) }
							</span>
						) }
						{ mood ? null : (
							<div
								className="srfm-next-steps__moods"
								role="group"
								aria-label={ __(
									'How easy was it to create your form?',
									'sureforms'
								) }
							>
								{ MOODS.map( ( [ value, face, label ] ) => (
									<button
										key={ value }
										type="button"
										className="srfm-next-steps__mood"
										onClick={ () => pickMood( value ) }
									>
										<span aria-hidden="true">{ face }</span>
										{ label }
									</button>
								) ) }
							</div>
						) }
					</div>
				) }

				{ 'ask' === tips && (
					<div className="srfm-next-steps__extra">
						<span className="srfm-next-steps__extra-title">
							{ __( 'Want help with your next form?', 'sureforms' ) }
						</span>
						<span className="srfm-next-steps__detail">
							{ __(
								'Get practical SureForms tips by email.',
								'sureforms'
							) }
						</span>
						<Button
							variant="link"
							className="srfm-next-steps__link"
							onClick={ () => setTips( 'open' ) }
						>
							{ __( 'Get email tips', 'sureforms' ) }
						</Button>
					</div>
				) }
				{ 'open' === tips && (
					<div className="srfm-next-steps__extra srfm-next-steps__tips">
						<span className="srfm-next-steps__extra-title">
							{ __( 'Get form tips by email', 'sureforms' ) }
						</span>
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
						{ data.privacy_url && (
							<span className="srfm-next-steps__detail">
								{ createInterpolateElement(
									__(
										'We only use your name and email to send tips. <a>Privacy Policy</a>',
										'sureforms'
									),
									{
										a: (
											// eslint-disable-next-line jsx-a11y/anchor-has-content -- Text comes from the translation.
											<a
												href={ data.privacy_url }
												target="_blank"
												rel="noopener noreferrer"
											/>
										),
									}
								) }
							</span>
						) }
						<div className="srfm-next-steps__buttons">
							<Button
								variant="secondary"
								size="compact"
								disabled={ ! consent || ! email || ! firstName }
								onClick={ sendTips }
							>
								{ __( 'Send me tips', 'sureforms' ) }
							</Button>
							<Button
								variant="tertiary"
								size="compact"
								onClick={ () => setTips( 'done' ) }
							>
								{ __( 'No thanks', 'sureforms' ) }
							</Button>
						</div>
					</div>
				) }
				{ 'sent' === tips && (
					<div className="srfm-next-steps__extra">
						<span className="srfm-next-steps__detail">
							{ __( "You're on the list. Thanks!", 'sureforms' ) }
						</span>
					</div>
				) }

				{ 'test' === popup && (
					<FramePopup
						title={ __( 'Test your form', 'sureforms' ) }
						subtitle={
							'received' === test
								? ''
								: __(
									'Fill in and submit the form, then check that the response appears in Entries.',
									'sureforms'
								  )
						}
						url={ testUrl }
						onClose={ closeTest }
						toolbar={
							'received' !== test && (
								<div className="srfm-next-steps-popup__recipient">
									{ null === recipientDraft ? (
										<>
											<span>
												{ sprintf(
													/* translators: %s: email address. */
													__(
														'The test notification goes to %s.',
														'sureforms'
													),
													testRecipient
												) }
											</span>
											<Button
												variant="link"
												onClick={ () =>
													setRecipientDraft(
														testEmail ||
															testRecipient
													)
												}
											>
												{ __( 'Change', 'sureforms' ) }
											</Button>
										</>
									) : (
										<>
											<label
												className="srfm-next-steps-popup__recipient-label"
												htmlFor="srfm-test-recipient"
											>
												{ __(
													'Send the test notification to',
													'sureforms'
												) }
											</label>
											<span className="srfm-next-steps-popup__recipient-row">
												<TextControl
													__next40pxDefaultSize
													__nextHasNoMarginBottom
													id="srfm-test-recipient"
													type="email"
													hideLabelFromVision
													label={ __(
														'Send the test notification to',
														'sureforms'
													) }
													value={ recipientDraft }
													onChange={ setRecipientDraft }
												/>
												<Button
													__next40pxDefaultSize
													variant="primary"
													onClick={ saveTestRecipient }
													disabled={
														! recipientDraft.trim()
													}
												>
													{ __( 'Use this address', 'sureforms' ) }
												</Button>
												<Button
													__next40pxDefaultSize
													variant="tertiary"
													onClick={ () => {
														setRecipientDraft( null );
														setRecipientError( '' );
													} }
												>
													{ __( 'Cancel', 'sureforms' ) }
												</Button>
											</span>
											<span
												className={ `srfm-next-steps-popup__recipient-help${
													recipientError ? ' is-error' : ''
												}` }
												role={
													recipientError ? 'alert' : undefined
												}
											>
												{ recipientError ||
													__(
														'For this test only. Your notification settings stay the same.',
														'sureforms'
													) }
											</span>
										</>
									) }
								</div>
							)
						}
					>
						{ 'received' === test && (
							<div
								className="srfm-next-steps-popup__done"
								role="status"
							>
								<span className="srfm-next-steps-popup__done-mark">
									<Check size={ 22 } strokeWidth={ 3 } />
								</span>
								<span className="srfm-next-steps-popup__failed-title">
									{ __(
										'Your test response was saved',
										'sureforms'
									) }
								</span>
								<span className="srfm-next-steps-popup__failed-text">
									{ __(
										'Open it in Entries to see where new responses appear.',
										'sureforms'
									) }
								</span>
								<span className="srfm-next-steps-popup__failed-actions">
									<Button
										variant="secondary"
										href={ `${
											data.entries_url
										}#/entry/${ entryId || '' }` }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ __( 'View test response', 'sureforms' ) }
									</Button>
									<Button
										variant="primary"
										onClick={ closeTest }
									>
										{ 'warning' === mailState
											? __(
												'Next: fix email delivery',
												'sureforms'
											  )
											: __(
												'Next: check your notification email',
												'sureforms'
											  ) }
									</Button>
								</span>
							</div>
						) }
					</FramePopup>
				) }
				{ 'mail' === popup && (
					<FramePopup
						title={ __( 'Email delivery', 'sureforms' ) }
						url={ mailFixUrl }
						onClose={ closeMail }
					/>
				) }

				{ data.dashboard_url && (
					<a
						className="srfm-next-steps__footer"
						href={ data.dashboard_url }
					>
						{ __( 'View setup progress on dashboard', 'sureforms' ) }
						<ArrowRight size={ 14 } aria-hidden="true" />
					</a>
				) }
			</div>
		</PanelRow>
	);
};

export default PublishNextSteps;
