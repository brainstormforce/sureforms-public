import { __, sprintf } from '@wordpress/i18n';
import {
	createInterpolateElement,
	createPortal,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { select as selectStore, useDispatch, useSelect } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Checkbox,
	Dialog,
	Input,
	Label,
	Loader,
	ProgressBar,
	Text,
	Title,
} from '@bsf/force-ui';
import {
	AlertTriangle,
	ArrowRight,
	Check,
	ExternalLink,
	Sparkles,
} from 'lucide-react';
import AddToSiteDialog from '@Admin/components/share-form/AddToSiteDialog';
import PraiseDialog from './PraiseDialog';
import { trackShare, useDialogRoot } from '@Admin/components/share-form/utils';
import { cn } from '@Utils/Helpers';
import {
	countsTowardsDone,
	mailActionLabel,
	mailStepCopy,
	siteStepCopy,
	stripeStepCopy,
	testStepCopy,
} from '@Admin/components/get-started/step-copy';

const POLL_MS = 3000;
const POLL_LIMIT = 200; // About ten minutes.
const OK_MAIL_STATES = [ 'ready', 'other_mailer' ];

/**
 * Whether a message came from a frame on this page (the popups post to
 * `window.parent`), not from another window or tab of the same site.
 *
 * @since 2.14.5
 * @param {MessageEvent} event Message event.
 * @return {boolean} True for a frame of this window.
 */
const isFromOwnFrame = ( event ) => {
	try {
		return !! event.source && event.source.parent === window;
	} catch ( e ) {
		return false;
	}
};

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

// How long the thanks for an "okay" or "hard" answer stays.
const MOOD_THANKS_MS = 4000;

/**
 * The mark at the start of a checklist row.
 *
 * @param {Object} props       Props.
 * @param {string} props.state done, open, waiting, warning or try.
 */
const StepMark = ( { state } ) => {
	if ( 'waiting' === state ) {
		return (
			<span className="flex size-5 shrink-0 items-center justify-center">
				<Loader size="sm" />
			</span>
		);
	}
	if ( 'warning' === state ) {
		return (
			<span className="flex size-5 shrink-0 items-center justify-center text-icon-interactive">
				<AlertTriangle className="size-4" aria-hidden="true" />
			</span>
		);
	}
	return (
		<span
			className={ cn(
				'flex size-5 shrink-0 items-center justify-center rounded-full',
				'done' === state
					? 'bg-support-success text-text-on-color'
					: 'border border-solid border-border-strong bg-background-primary'
			) }
		>
			{ 'done' === state && (
				<Check className="size-3" strokeWidth={ 3 } aria-hidden="true" />
			) }
		</span>
	);
};

/**
 * One checklist row: a mark and a title. Only the row to do now is expanded,
 * with its help and its action; done and later rows stay one line.
 *
 * @param {Object}      props            Props.
 * @param {string}      props.state      done, open, waiting or warning.
 * @param {string}      props.mark       The mark's state, when not the row's.
 * @param {string}      props.title      What to do.
 * @param {string}      props.badge      A small label after the title, such as "Try it".
 * @param {JSX.Element} props.detail     Help, or the outcome.
 * @param {boolean}     props.expanded   Show the help and the action.
 * @param {boolean}     props.keepAction Show the action on a done row too.
 * @param {boolean}     props.current    The one required row to do next.
 * @param {JSX.Element} props.children   The row's action.
 */
const Step = ( {
	state,
	mark,
	title,
	badge = '',
	detail,
	expanded = true,
	keepAction = false,
	current = false,
	children,
} ) => (
	<li
		className={ cn(
			'm-0 flex gap-2.5 border-0 border-t border-solid border-border-subtle py-2.5 first:border-t-0 first:pt-0 last:pb-0',
			current &&
				'-mx-2 rounded-md border-t-0 bg-brand-background-50 px-2 first:pt-2.5 last:pb-2.5'
		) }
	>
		<StepMark state={ mark || state } />
		<div className="flex min-w-0 flex-1 flex-col gap-1">
			{ current && (
				<Text size={ 12 } weight={ 600 } className="text-brand-800">
					{ __( 'Next up', 'sureforms' ) }
				</Text>
			) }
			<Text
				size={ 14 }
				weight={ expanded && 'done' !== state ? 600 : 500 }
				color={ 'done' === state ? 'secondary' : 'primary' }
			>
				{ title }
				{ badge && (
					<span className="ml-1.5 inline-block rounded-full border border-solid border-border-subtle bg-background-secondary px-1.5 align-middle text-[11px] font-semibold leading-4 text-text-tertiary">
						{ badge }
					</span>
				) }
			</Text>
			{ expanded && detail && (
				<Text size={ 12 } color="secondary">
					{ detail }
				</Text>
			) }
			{ expanded && children && ( keepAction || 'done' !== state ) && (
				<div className="mt-1 flex flex-col items-start gap-2">
					{ children }
				</div>
			) }
		</div>
	</li>
);

/**
 * A titled block of the panel.
 *
 * @param {Object}      props           Props.
 * @param {string}      props.className Extra classes.
 * @param {JSX.Element} props.children  Content.
 */
const Card = ( { className, children, ...props } ) => (
	<div
		className={ cn(
			'flex flex-col gap-3 rounded-lg border border-solid border-border-subtle bg-background-primary p-4',
			className
		) }
		{ ...props }
	>
		{ children }
	</div>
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
 * A page of this site in a dialog over the editor: the live form for a test
 * entry, or an email delivery screen.
 *
 * @param {Object}      props          Props.
 * @param {string}      props.title    Dialog title.
 * @param {string}      props.subtitle Line under the title.
 * @param {string}      props.url      Same-site page to show.
 * @param {Function}    props.onClose  Called when the dialog closes.
 * @param {JSX.Element} props.toolbar  Shown under the subtitle, above the page.
 * @param {JSX.Element} props.children Shown in place of the page, e.g. once
 *                                     the test response is in.
 */
const FramePopup = ( { title, subtitle, url, onClose, toolbar, children } ) => {
	const root = useDialogRoot();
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

	if ( ! root ) {
		return null;
	}

	return createPortal(
		<Dialog
			design="simple"
			exitOnEsc
			scrollLock
			open
			setOpen={ ( open ) => ! open && onClose() }
			className="z-999999"
		>
			<Dialog.Backdrop />
			<Dialog.Panel className="h-[min(820px,calc(100vh-64px))] w-[min(960px,calc(100vw-32px))] max-w-none gap-0">
				<Dialog.Header>
					<div className="flex items-center justify-between">
						<Dialog.Title>{ title }</Dialog.Title>
						<Dialog.CloseButton onClick={ onClose } />
					</div>
					{ subtitle && (
						<Dialog.Description>{ subtitle }</Dialog.Description>
					) }
					{ toolbar }
				</Dialog.Header>
				<Dialog.Body className="relative flex min-h-0 flex-1 flex-col p-0">
					{ children }
					{ ! children && 'loading' === status && (
						<div className="absolute inset-0 flex items-center justify-center">
							<Loader size="lg" />
						</div>
					) }
					{ ! children && 'failed' === status && (
						<div
							className="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-background-primary p-6 text-center"
							role="alert"
						>
							<Text size={ 16 } weight={ 600 } color="primary">
								{ __( 'This did not load', 'sureforms' ) }
							</Text>
							<Text size={ 14 } color="secondary">
								{ __(
									'The page could not be reached just now. Try again, or open it in a new tab.',
									'sureforms'
								) }
							</Text>
							<div className="mt-2 flex gap-2">
								<Button variant="primary" onClick={ retry }>
									{ __( 'Try again', 'sureforms' ) }
								</Button>
								<Button
									variant="outline"
									tag="a"
									href={ url }
									target="_blank"
									rel="noopener noreferrer"
									className="no-underline hover:no-underline focus:no-underline"
								>
									{ __( 'Open in a new tab', 'sureforms' ) }
								</Button>
							</div>
						</div>
					) }
					<iframe
						hidden={ !! children }
						key={ attempt }
						ref={ frame }
						src={ popupUrl( url ) }
						title={ title }
						onLoad={ onFrameLoad }
						className={ cn(
							// `hidden` alone loses to the display class.
							children ? 'hidden' : 'block',
							'min-h-0 w-full flex-1 border-0 transition-opacity',
							'ready' === status ? 'opacity-100' : 'opacity-0'
						) }
					/>
				</Dialog.Body>
			</Dialog.Panel>
		</Dialog>,
		root
	);
};

/**
 * After publishing: a short checklist for this form, driven by its state. It
 * is published; submit a test response (in sequence, not counted); email
 * delivery, shown only when there is something to do (set it up, fix it, or
 * check this form's test notification); add it to the site, whose action
 * always shows. Then
 * AI, a one-tap "how easy was it", tips by email, and a link to the
 * dashboard's Get started list, which holds the rest.
 *
 * @since 2.14.5
 * @param {Object} props        Props.
 * @param {number} props.formId Form ID.
 */
const PublishNextSteps = ( { formId } ) => {
	// The page-load copy leaves out email delivery and the page the form is
	// on (they cost queries on every editor load); they are read here, once
	// the panel opens.
	const [ data, setData ] = useState( window.srfmPublishSteps || {} );
	const { permalink, notifications, instantForm, formTitle, postStatus } =
		useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			const meta = editor.getEditedPostAttribute( 'meta' ) || {};
			return {
				postStatus: editor.getCurrentPostAttribute( 'status' ),
				permalink: editor.getPermalink(),
				notifications: meta._srfm_email_notification,
				instantForm: !! meta._srfm_instant_form_settings
					?.enable_instant_form,
				formTitle: editor.getEditedPostAttribute( 'title' ),
			};
		}, [] );

	// Instant Form, switched from here: saved at once, like the header's
	// switch would be once the form is updated, so the link works right away.
	const { editPost, savePost } = useDispatch( 'core/editor' );
	const toggleInstant = ( enabled ) => {
		const meta =
			selectStore( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		editPost( {
			meta: {
				_srfm_instant_form_settings: {
					...( meta._srfm_instant_form_settings || {} ),
					enable_instant_form: enabled,
				},
			},
		} );
		trackShare( enabled ? 'instant_on' : 'instant_off', 'editor' );
		return savePost();
	};
	// Where visitors find the form. Read again when the owner comes back from
	// a page opened from "Add your form to your site": they may have updated it.
	const [ placement, setPlacement ] = useState( data.embedded_on || null );
	// Not known until the editor state is read: the page-load copy leaves the
	// placement out, so a placed form would flash "not reachable" otherwise.
	const [ placementKnown, setPlacementKnown ] = useState(
		undefined !== data.embedded_on
	);
	// A draft page made from "Create a new page": { id, title, edit_url }. From
	// the dialog in this session, or the server's `draft_page` after a reload.
	const [ draftPage, setDraftPage ] = useState( data.draft_page || null );
	const siteOpened = useRef( false );
	// Stripe is connected in another tab, so it is read again on return too.
	const stripeOpened = useRef( false );
	useEffect( () => {
		apiFetch( {
			path: `/sureforms/v1/get-started/editor?form_id=${ formId }`,
		} )
			.then( ( res ) => {
				if ( ! res ) {
					return;
				}
				setData( ( now ) => ( { ...now, ...res } ) );
				setPlacement( res.embedded_on || null );
				setPlacementKnown( true );
				if ( undefined !== res.draft_page ) {
					setDraftPage( res.draft_page || null );
				}
			} )
			.catch( () => setPlacementKnown( true ) );
	}, [ formId ] );
	useEffect( () => {
		const refresh = () => {
			if ( ! siteOpened.current && ! stripeOpened.current ) {
				return;
			}
			apiFetch( {
				path: `/sureforms/v1/get-started/editor?form_id=${ formId }`,
			} )
				.then( ( res ) => {
					if ( ! res ) {
						return;
					}
					setPlacement( res.embedded_on || null );
					if ( undefined !== res.draft_page ) {
						setDraftPage( res.draft_page || null );
					}
					setData( ( now ) => ( { ...now, stripe: res.stripe } ) );
				} )
				.catch( () => {} );
		};
		window.addEventListener( 'focus', refresh );
		return () => window.removeEventListener( 'focus', refresh );
	}, [ formId ] );
	const openSite = () => {
		siteOpened.current = true;
		setPopup( 'site' );
	};
	// The header's Instant Form button opens its design settings.
	const customizeInstant = () =>
		document.querySelector( '.srfm-instant-form-button' )?.click();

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
	// Read by the wait's timer, which outlives the render that started it.
	const testTokenRef = useRef( '' );
	testTokenRef.current = testToken;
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

	// The owner checked the inbox for this form's test notification. Kept per
	// form: another form's "I received it" does not tick this one, and this
	// one is not asked again.
	const [ mailConfirmed, setMailConfirmed ] = useState(
		!! data.mail_confirmed_form
	);
	const confirmMail = () => {
		setMailConfirmed( true );
		apiFetch( {
			path: '/sureforms/v1/get-started/confirm',
			method: 'POST',
			data: { item: 'mail', form_id: formId },
		} ).catch( () => {} );
	};

	// Test entry for this form: idle → waiting (form open in the popup) →
	// received, or missed when the popup closes or the wait runs out first.
	const [ test, setTest ] = useState( 'idle' );
	// The test response, for "View test response".
	const [ entryId, setEntryId ] = useState( 0 );
	// Live email delivery status; until it is read, the page-load data stands.
	const [ mail, setMail ] = useState( null );
	// Which popup is open: 'test', 'mail', 'site' or none.
	const [ popup, setPopup ] = useState( '' );
	const polls = useRef( 0 );
	// The newest entry when the test opened: only a newer one is the test,
	// not a response the form already had.
	const entryBefore = useRef( 0 );
	const newEntryId = ( res ) => {
		const id = Number( res?.entries?.[ 0 ]?.ID ) || 0;
		return Number( res?.total ) > 0 && id > entryBefore.current ? id : 0;
	};

	const entriesPath = `/sureforms/v1/entries/list?form_id=${ formId }&status=all&per_page=1`;
	// Read again after a test: until then the popup does not say whether
	// its notification went out.
	const [ mailRead, setMailRead ] = useState( false );
	const readMail = () =>
		apiFetch( { path: '/sureforms/v1/email-delivery/status' } )
			.then( setMail )
			.catch( () => {} )
			.finally( () => setMailRead( true ) );

	// Entries off: responses are not stored and the entries route is gone,
	// so the form's own "submitted" message is the only signal.
	const storesEntries = !! data.entries_url;

	const checkEntries = () =>
		! storesEntries
			? Promise.resolve()
			: apiFetch( { path: entriesPath } )
				.then( ( res ) => {
					const id = newEntryId( res );
					if ( id ) {
					// Done: the popup stays open and says so.
						setEntryId( id );
						setTest( 'received' );
						return readMail();
					}
				} )
				.catch( () => {} );

	const openTest = () => {
		polls.current = 0;
		entryBefore.current = entryId;
		setMailRead( false );
		setTest( 'waiting' );
		setPopup( 'test' );
	};

	// The test-only recipient ends with the popup, so a later real response
	// notifies the saved recipients. The address a received test went to is
	// kept for the inbox check. `keepEmail`: the caller still has to find out
	// whether a test came in, and drops the address itself if none did.
	const clearTestRecipient = ( keepEmail = false ) => {
		if ( ! testTokenRef.current ) {
			return;
		}
		testTokenRef.current = '';
		apiFetch( {
			path: '/sureforms/v1/get-started/test-recipient',
			method: 'POST',
			data: { form_id: formId, clear: true },
		} ).catch( () => {} );
		setTestToken( '' );
		if ( ! keepEmail && 'received' !== test ) {
			setTestEmail( '' );
		}
	};

	// Closed before an entry came in: check once more, else say none came.
	// `next` is the popup to open instead, e.g. email delivery.
	const closeTest = ( next = '' ) => {
		// The address stays until the check below knows whether the test
		// came in: a test submitted just before closing still went there.
		clearTestRecipient( true );
		setPopup( next );
		if ( 'received' === test ) {
			return;
		}
		const missed = () => {
			setTestEmail( '' );
			setTest( ( now ) => ( 'waiting' === now ? 'missed' : now ) );
		};
		if ( ! storesEntries ) {
			missed();
			return;
		}
		apiFetch( { path: entriesPath } )
			.then( ( res ) => {
				const id = newEntryId( res );
				if ( id ) {
					setEntryId( id );
					setTest( 'received' );
					return readMail();
				}
				missed();
			} )
			.catch( missed );
	};

	// The form in the popup posts this with its success message (not on a
	// redirect): look now rather than at the next poll.
	useEffect( () => {
		const onMessage = ( event ) => {
			if (
				event.origin === window.location.origin &&
				isFromOwnFrame( event ) &&
				'srfm-test-submitted' === event.data?.type
			) {
				if ( storesEntries ) {
					setTimeout( checkEntries, 800 );
					return;
				}
				setTest( 'received' );
				readMail();
			}
		};
		window.addEventListener( 'message', onMessage );
		return () => window.removeEventListener( 'message', onMessage );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- checkEntries only reads entriesPath.
	}, [ entriesPath, storesEntries ] );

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
				isFromOwnFrame( event ) &&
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
		if ( ! storesEntries ) {
			return;
		}
		apiFetch( { path: entriesPath } )
			.then( ( res ) => {
				if ( Number( res?.total ) > 0 ) {
					setEntryId( Number( res?.entries?.[ 0 ]?.ID ) || 0 );
					setTest( ( now ) => ( 'idle' === now ? 'received' : now ) );
				}
			} )
			.catch( () => {} );
	}, [ entriesPath, storesEntries ] );

	useEffect( () => {
		if ( 'waiting' !== test ) {
			return;
		}
		const timer = setInterval( () => {
			polls.current += 1;
			if ( polls.current > POLL_LIMIT ) {
				clearInterval( timer );
				clearTestRecipient();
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

	// How was it? Asked once per form. "Easy" opens a congratulations popup
	// with a review ask; "okay" or "hard" says thanks in the question's place,
	// at the question's height so nothing below slides under the cursor right
	// after the click, then the thanks and its place go.
	const [ mood, setMood ] = useState( data.ask_mood ? '' : 'given' );
	const moodSlot = useRef( null );
	const [ moodHeight, setMoodHeight ] = useState( 0 );
	const pickMood = ( value ) => {
		if ( 'easy' !== value ) {
			setMoodHeight( moodSlot.current?.offsetHeight || 0 );
		}
		setMood( value );
		apiFetch( {
			path: '/sureforms/v1/get-started/mood',
			method: 'POST',
			data: { mood: value, form_id: formId },
		} ).catch( () => {} );
	};
	useEffect( () => {
		if ( ! [ 'okay', 'hard' ].includes( mood ) ) {
			return;
		}
		const timer = setTimeout( () => setMood( 'given' ), MOOD_THANKS_MS );
		return () => clearTimeout( timer );
	}, [ mood ] );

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
		// Opened in the click itself so popup blockers allow it. `opener` is
		// kept on purpose: the dashboard page the sign-in returns to posts
		// `srfm-ai-connected` back through it and closes the window. The
		// sign-in page is SureForms' own billing site, so the reverse-
		// tabnabbing risk of an open opener is accepted here.
		// A return address left by an abandoned sign-in in this tab must not
		// reach the popup, which starts with a copy of this tab's storage.
		try {
			window.sessionStorage.removeItem( 'srfm_ai_return' );
		} catch ( e ) {}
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
					// Popups blocked: sign in in this tab instead. The page the
					// sign-in returns to can't close a tab no script opened, so
					// it brings the owner back here (same tab, same origin).
					try {
						window.sessionStorage.setItem(
							'srfm_ai_return',
							window.location.href
						);
					} catch ( e ) {}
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

	// Test entry row.
	let testState = 'open';
	let testDetail = testStepCopy().text;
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
		testDetail = __( 'Test response received.', 'sureforms' );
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

	let mailCopy = mailStepCopy( 'setup' );
	if ( mailCheck || 'done' === mailState ) {
		mailCopy = mailStepCopy( 'check' );
	} else if ( 'warning' === mailState ) {
		mailCopy = mailStepCopy( 'fix' );
	}
	const { title: mailTitle, text: mailDetail } = mailCopy;

	// The test response's notification is what to look for.
	const mailCheckDetail = sprintf(
		/* translators: %s: email addresses. */
		__(
			'Your test response sent a notification to %s. Check that inbox.',
			'sureforms'
		),
		testRecipient
	);
	// Shown only when there is something to do: email delivery to set up or
	// fix, or this form's test notification to check. A row with nothing to
	// do, or ticked before the owner did anything, says nothing.
	// Until delivery is known (read when the panel opens), the row waits
	// rather than flash "Set up email delivery" on a site where it works.
	const mailKnown = !! mail || undefined !== data.mail_ok;
	const showMail =
		mailKnown &&
		( 'warning' === mailState ||
			! mailOk ||
			'received' === test ||
			mailConfirmed );

	// Visitors can reach the form: it is on a published page, or its own
	// Instant Form page is on.
	const siteState = placement || instantForm ? 'done' : 'open';
	// Only on a payment form: it takes no money until Stripe is connected.
	let stripeState = null;
	if ( data.stripe ) {
		stripeState = data.stripe.connected ? 'done' : 'open';
	}
	let siteDetail = siteStepCopy().text;
	if ( placement?.title ) {
		// The title goes in as a node, never through the translation's markup.
		siteDetail = createInterpolateElement(
			__( 'On page: <a/>', 'sureforms' ),
			{
				a: placement.url ? (
					<a
						className="inline-flex items-center gap-0.5 text-link-primary"
						href={ placement.url }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ sprintf(
							/* translators: %s: title of the page the form is on. */
							__( '"%s"', 'sureforms' ),
							placement.title
						) }
						<ExternalLink className="size-3" aria-hidden="true" />
					</a>
				) : (
					<span>
						{ sprintf(
							/* translators: %s: title of the page the form is on. */
							__( '"%s"', 'sureforms' ),
							placement.title
						) }
					</span>
				),
			}
		);
	} else if ( instantForm ) {
		siteDetail = __(
			'Instant Form is on: anyone with the link can open it.',
			'sureforms'
		);
	} else if ( draftPage?.edit_url ) {
		// Made from "Create a new page", not published yet: visitors cannot
		// see it until it is.
		siteDetail = createInterpolateElement(
			__( 'Draft page created · <a>Publish it</a>', 'sureforms' ),
			{
				a: (
					// eslint-disable-next-line jsx-a11y/anchor-has-content -- Text comes from the translation.
					<a
						className="text-link-primary"
						href={ draftPage.edit_url }
						target="_blank"
						rel="noopener noreferrer"
						// Published in that tab: read the page again on return.
						onClick={ () => {
							siteOpened.current = true;
						} }
					/>
				),
			}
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

	// The test response keeps its place in the list but not in the count: many
	// owners skip it, and the list should still read as complete. The inbox
	// check that follows a test is left out with it, or sending a test would
	// add a step and move the bar backwards ("1 of 2" to "1 of 3"). Email
	// delivery to set up or fix is a step of its own and counts.
	// Once counted it stays counted, done when delivery works, so fixing it
	// moves the bar forward instead of dropping the step.
	const mailNeededSetup = useRef( false );
	if ( mailKnown && ! mailOk ) {
		mailNeededSetup.current = true;
	}
	const required = [
		{ id: 'publish', done: true },
		{ id: 'mail', done: !! mailOk },
		...( stripeState ? [ { id: 'stripe', done: 'done' === stripeState } ] : [] ),
		{ id: 'site', done: 'done' === siteState },
	].filter( ( item ) => countsTowardsDone( item, mailNeededSetup.current ) );
	const doneCount = required.filter( ( item ) => item.done ).length;

	// The one required row to do next, highlighted: email delivery to set up,
	// then Stripe, then the site.
	let current = '';
	if ( mailNeededSetup.current && ! mailOk ) {
		current = 'mail';
	} else if ( 'open' === stripeState ) {
		current = 'stripe';
	} else if ( 'open' === siteState ) {
		current = 'site';
	}
	// The AI offer, the "how easy" question and tips wait until the required
	// checks are done. Once shown they stay: a later failure (a test whose
	// notification bounced, Instant Form switched off) must not pull them
	// away mid-answer.
	const extrasShown = useRef( false );
	if ( doneCount === required.length ) {
		extrasShown.current = true;
	}
	const showExtras = extrasShown.current;

	// WordPress's own "… is now live" line is not true while visitors cannot
	// reach the form: hidden, and ours says what is left, until it is on a
	// published page or Instant Form is on. Unknown until the placement is read.
	// Scheduled or private forms keep WordPress's own line ("is now scheduled").
	const notReachable =
		placementKnown && 'open' === siteState && 'publish' === postStatus;

	// After a test: did its notification go out? Only claimed for a form that
	// notifies someone, once delivery was read after the test.
	const notifyTo = testEmail || recipients;
	const mailBroken = mailKnown && ! mailOk;

	return (
		// Tailwind, and so Force UI, styles apply inside #srfm-next-steps.
		<div id="srfm-next-steps">
			<div className="flex w-full flex-col gap-4">
				{ notReachable && (
					<>
						<style>
							{ '.post-publish-panel__postpublish-header{display:none}' }
						</style>
						<Text size={ 14 } weight={ 500 } color="primary">
							{ __(
								'Published. Add it to a page so visitors can reach it.',
								'sureforms'
							) }
						</Text>
					</>
				) }
				<Card>
					<div className="flex flex-col gap-0.5">
						<Title
							tag="h3"
							size="xs"
							title={ __( 'Check your form works', 'sureforms' ) }
						/>
						<Text size={ 12 } color="secondary">
							{ sprintf(
							/* translators: 1: checks done, 2: checks in all. */
								__( '%1$d of %2$d checks complete', 'sureforms' ),
								doneCount,
								required.length
							) }
						</Text>
					</div>
					<div
						role="progressbar"
						aria-valuemin={ 0 }
						aria-valuemax={ required.length }
						aria-valuenow={ doneCount }
						aria-label={ __( 'Setup progress', 'sureforms' ) }
					>
						<ProgressBar
							progress={ ( doneCount / required.length ) * 100 }
						/>
					</div>

					<ul className="m-0 list-none p-0">
						<Step
							state="done"
							title={ __( 'Form published', 'sureforms' ) }
							expanded={ false }
						/>

						<Step
							state={ testState }
							// Ticked once a test comes in, though it is not one of
							// the checks; until then an open circle and "Try it".
							mark={ [ 'waiting', 'done' ].includes( testState ) ? testState : 'open' }
							title={ testStepCopy().title }
							badge={ 'done' === testState ? '' : __( 'Try it', 'sureforms' ) }
							detail={ testDetail }
							keepAction
						>
							{ 'done' === testState && storesEntries && (
								<Button
									size="sm"
									variant="link"
									tag="a"
									href={
										entryId
											? `${ data.entries_url }#/entry/${ entryId }`
											: data.entries_url
									}
									target="_blank"
									rel="noopener noreferrer"
									className="no-underline hover:no-underline focus:no-underline"
								>
									{ __( 'View test response', 'sureforms' ) }
								</Button>
							) }
							{ 'done' !== testState && permalink && (
								<Button size="sm" variant="outline" onClick={ openTest }>
									{ {
										waiting: __( 'Open form again', 'sureforms' ),
										missed: __( 'Try again', 'sureforms' ),
									}[ test ] || __( 'Open form to test', 'sureforms' ) }
								</Button>
							) }
							{ /* Said before the test, so the owner checks the right inbox. */ }
							{ 'done' !== testState && (
								<Text size={ 12 } color="tertiary">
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
								</Text>
							) }
						</Step>

						{ showMail && (
							<Step
								state={ mailState }
								title={ mailTitle }
								detail={ mailCheck ? mailCheckDetail : mailDetail }
								// Its action shows until it is done: never folded away
								// behind the test.
								expanded={ 'done' !== mailState }
								current={ 'mail' === current }
							>
								{ mailCheck ? (
									<>
										<Button size="sm" variant="outline" onClick={ confirmMail }>
											{ __( 'I received the email', 'sureforms' ) }
										</Button>
										{ mailFixUrl && (
											<Button
												size="sm"
												variant="link"
												onClick={ () => setPopup( 'mail' ) }
											>
												{ __( "I didn't receive it", 'sureforms' ) }
											</Button>
										) }
										<Button
											size="sm"
											variant="link"
											tag="a"
											href={ notificationsUrl }
											className="no-underline hover:no-underline focus:no-underline"
										>
											{ __( 'Edit notification settings', 'sureforms' ) }
										</Button>
									</>
								) : (
									mailFixUrl && (
										<Button
											size="sm"
											variant="outline"
											onClick={ () => setPopup( 'mail' ) }
										>
											{ /* One label on every screen; the popup names the plugin. */ }
											{ mailActionLabel( 'warning' === mailState ) }
										</Button>
									)
								) }
							</Step>
						) }

						{ stripeState && (
							<Step
								state={ stripeState }
								title={ stripeStepCopy().title }
								detail={ stripeStepCopy().text }
								current={ 'stripe' === current }
							>
								<Button
									size="sm"
									variant="outline"
									tag="a"
									href={ data.stripe.url }
									target="_blank"
									rel="noopener noreferrer"
									onClick={ () => {
										stripeOpened.current = true;
									} }
									className="no-underline hover:no-underline focus:no-underline"
								>
									{ stripeStepCopy().action }
								</Button>
							</Step>
						) }

						<Step
							state={ siteState }
							title={ siteStepCopy().title }
							detail={ siteDetail }
							// Always open: a test response is optional, getting the
							// form in front of visitors is not.
							keepAction
							current={ 'site' === current }
						>
							<Button
								size="sm"
								variant={ 'done' === siteState ? 'link' : 'outline' }
								onClick={ openSite }
							>
								{ 'done' === siteState
									? __( 'More ways to share', 'sureforms' )
									: siteStepCopy().action }
							</Button>
						</Step>
					</ul>
				</Card>

				{ /* Not a checklist row: a bonus offer, gone once AI is connected. */ }
				{ showExtras && ! aiGone && (
					<Card
						className={ cn(
							'flex-row items-start border-brand-200 bg-gradient-to-br from-brand-background-50 to-background-primary',
							'done' === ai && 'border-badge-border-green from-badge-background-green'
						) }
						role="group"
						aria-labelledby="srfm-next-steps-ai-title"
					>
						<span
							className={ cn(
								'flex size-7 shrink-0 items-center justify-center rounded-full text-text-on-color',
								'done' === ai ? 'bg-support-success' : 'bg-brand-800'
							) }
							aria-hidden="true"
						>
							{ 'done' === ai ? (
								<Check className="size-4" strokeWidth={ 3 } />
							) : (
								<Sparkles className="size-4" />
							) }
						</span>
						<div className="flex min-w-0 flex-1 flex-col gap-1">
							<Text size={ 12 } weight={ 600 } className="text-brand-800">
								{ __( 'Free bonus', 'sureforms' ) }
							</Text>
							<Text
								id="srfm-next-steps-ai-title"
								size={ 14 }
								weight={ 600 }
								color="primary"
							>
								{ aiBonus
									? __( 'Get 10 more AI forms, free', 'sureforms' )
									: __( 'Build forms by describing them', 'sureforms' ) }
							</Text>
							<Text
								size={ 12 }
								color="secondary"
								role={ 'done' === ai ? 'status' : undefined }
							>
								{ aiDetail }
							</Text>
							{ 'done' !== ai && (
								<Button
									size="sm"
									variant="primary"
									className="mt-1 self-start"
									onClick={ connectAi }
									loading={ 'connecting' === ai }
									disabled={ 'connecting' === ai }
								>
									{ {
										failed: __( 'Try again', 'sureforms' ),
										connecting: __( 'Waiting for sign-in…', 'sureforms' ),
									}[ ai ] || __( 'Connect for free', 'sureforms' ) }
								</Button>
							) }
						</div>
					</Card>
				) }

				{ showExtras && 'given' !== mood && (
					<div
						ref={ moodSlot }
						className="flex flex-col gap-2"
						aria-live="polite"
						style={ moodHeight ? { minHeight: moodHeight } : undefined }
					>
						{ 'easy' === mood && (
							<PraiseDialog
								formId={ formId }
								reviewUrl={ data.review_url }
								pricingUrl={ data.has_pro ? '' : data.pricing_url }
								// The question goes with it, so the panel stays short.
								onClose={ () => setMood( 'given' ) }
							/>
						) }
						{ [ 'okay', 'hard' ].includes( mood ) && (
							<Text size={ 14 } weight={ 600 } color="primary">
								{ __( 'Thanks for your feedback.', 'sureforms' ) }
							</Text>
						) }
						{ ! mood && (
							<>
								<Text size={ 14 } weight={ 600 } color="primary">
									{ __( 'How easy was it to create your form?', 'sureforms' ) }
								</Text>
								<div
									className="flex flex-col gap-2"
									role="group"
									aria-label={ __(
										'How easy was it to create your form?',
										'sureforms'
									) }
								>
									{ MOODS.map( ( [ value, face, label ] ) => (
										<Button
											key={ value }
											size="sm"
											variant="outline"
											className="w-full justify-start"
											icon={ <span aria-hidden="true">{ face }</span> }
											onClick={ () => pickMood( value ) }
										>
											{ label }
										</Button>
									) ) }
								</div>
							</>
						) }
					</div>
				) }

				{ showExtras && 'ask' === tips && (
					<div className="flex flex-col items-start gap-1">
						<Text size={ 14 } weight={ 600 } color="primary">
							{ __( 'Want help with your next form?', 'sureforms' ) }
						</Text>
						<Text size={ 12 } color="secondary">
							{ __( 'Get practical SureForms tips by email.', 'sureforms' ) }
						</Text>
						<Button size="sm" variant="link" onClick={ () => setTips( 'open' ) }>
							{ __( 'Get email tips', 'sureforms' ) }
						</Button>
					</div>
				) }
				{ showExtras && 'open' === tips && (
					<Card>
						<Text size={ 14 } weight={ 600 } color="primary">
							{ __( 'Get form tips by email', 'sureforms' ) }
						</Text>
						<Input
							size="md"
							label={ __( 'First name', 'sureforms' ) }
							value={ firstName }
							onChange={ setFirstName }
						/>
						<Input
							size="md"
							type="email"
							label={ __( 'Email', 'sureforms' ) }
							value={ email }
							onChange={ setEmail }
						/>
						<Checkbox
							size="sm"
							checked={ consent }
							onChange={ setConsent }
							label={ {
								description: __(
									'Send me SureForms tips and product news. Unsubscribe any time.',
									'sureforms'
								),
							} }
						/>
						{ data.privacy_url && (
							<Text size={ 12 } color="secondary">
								{ createInterpolateElement(
									__(
										'We only use your name and email to send tips. <a>Privacy Policy</a>',
										'sureforms'
									),
									{
										a: (
										// eslint-disable-next-line jsx-a11y/anchor-has-content -- Text comes from the translation.
											<a
												className="text-link-primary"
												href={ data.privacy_url }
												target="_blank"
												rel="noopener noreferrer"
											/>
										),
									}
								) }
							</Text>
						) }
						<div className="flex gap-2">
							<Button
								size="sm"
								variant="primary"
								disabled={ ! consent || ! email || ! firstName }
								onClick={ sendTips }
							>
								{ __( 'Send me tips', 'sureforms' ) }
							</Button>
							<Button size="sm" variant="outline" onClick={ () => setTips( 'done' ) }>
								{ __( 'No thanks', 'sureforms' ) }
							</Button>
						</div>
					</Card>
				) }
				{ 'sent' === tips && (
					<Text size={ 12 } color="secondary">
						{ __( "You're on the list. Thanks!", 'sureforms' ) }
					</Text>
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
						onClose={ () => closeTest() }
						toolbar={
							'received' !== test && (
								<div className="mt-3 flex flex-col gap-1.5 rounded-md bg-background-secondary p-3">
									{ null === recipientDraft ? (
										<div className="flex flex-wrap items-center gap-x-2">
											<Text size={ 14 } color="secondary">
												{ sprintf(
												/* translators: %s: email address. */
													__( 'The test notification goes to %s.', 'sureforms' ),
													testRecipient
												) }
											</Text>
											<Button
												size="sm"
												variant="link"
												onClick={ () =>
													setRecipientDraft( testEmail || testRecipient )
												}
											>
												{ __( 'Change', 'sureforms' ) }
											</Button>
										</div>
									) : (
										<>
											<Label size="sm" htmlFor="srfm-test-recipient">
												{ __( 'Send the test notification to', 'sureforms' ) }
											</Label>
											<div className="flex items-center gap-2">
												<div className="w-80 max-w-full">
													<Input
														id="srfm-test-recipient"
														size="md"
														type="email"
														className="w-full"
														value={ recipientDraft }
														onChange={ setRecipientDraft }
														error={ !! recipientError }
													/>
												</div>
												<Button
													size="md"
													variant="primary"
													onClick={ saveTestRecipient }
													disabled={ ! recipientDraft.trim() }
												>
													{ __( 'Use this address', 'sureforms' ) }
												</Button>
												<Button
													size="md"
													variant="outline"
													onClick={ () => {
														setRecipientDraft( null );
														setRecipientError( '' );
													} }
												>
													{ __( 'Cancel', 'sureforms' ) }
												</Button>
											</div>
											<Text
												size={ 12 }
												color={ recipientError ? 'error' : 'tertiary' }
												role={ recipientError ? 'alert' : undefined }
											>
												{ recipientError ||
												__(
													'For this test only. Your notification settings stay the same.',
													'sureforms'
												) }
											</Text>
										</>
									) }
								</div>
							)
						}
					>
						{ 'received' === test && (
							<div
								className="flex flex-1 flex-col items-center justify-center gap-2 p-6 text-center"
								role="status"
							>
								<span className="mb-2 flex size-12 items-center justify-center rounded-full bg-support-success text-text-on-color">
									<Check className="size-6" strokeWidth={ 3 } aria-hidden="true" />
								</span>
								<Text size={ 16 } weight={ 600 } color="primary">
									{ storesEntries
										? __( 'Your test response was saved', 'sureforms' )
										: __( 'Your test response was sent', 'sureforms' ) }
								</Text>
								<Text size={ 14 } color="secondary">
									{ storesEntries
										? __(
											'Open it in Entries to see where new responses appear.',
											'sureforms'
										)
										: __(
											'Entries are turned off, so responses arrive by email only.',
											'sureforms'
										) }
								</Text>
								{ mailRead && notifyTo && ! mailBroken && (
									<Text size={ 14 } color="secondary">
										{ sprintf(
											/* translators: %s: email addresses. */
											__( 'Notification sent to %s.', 'sureforms' ),
											notifyTo
										) }
									</Text>
								) }
								{ mailRead && notifyTo && mailBroken && (
									<div className="flex items-center gap-1.5">
										<AlertTriangle
											className="size-4 shrink-0 text-icon-interactive"
											aria-hidden="true"
										/>
										<Text size={ 14 } color="secondary">
											{ 'warning' === mailState
												? __(
													"Your site couldn't send the notification.",
													'sureforms'
												)
												: __(
													"Email delivery isn't set up, so no notification was sent.",
													'sureforms'
												) }
										</Text>
									</div>
								) }
								<div className="mt-2 flex gap-2">
									{ storesEntries && (
										<Button
											variant="outline"
											tag="a"
											// Without an ID, the entries list rather than an empty entry.
											href={
												entryId
													? `${ data.entries_url }#/entry/${ entryId }`
													: data.entries_url
											}
											target="_blank"
											rel="noopener noreferrer"
											className="no-underline hover:no-underline focus:no-underline"
										>
											{ __( 'View test response', 'sureforms' ) }
										</Button>
									) }
									{ mailRead && (
										<Button
											variant="primary"
											onClick={ ( event ) => {
												// The dialog went away inside this click, so its
												// target was detached while the click still bubbled
												// (through the React tree to the editor too): the
												// editor took it as a click on the canvas. Keep it
												// here, and close once it is over.
												event.preventDefault();
												event.stopPropagation();
												// Straight on to email delivery when it isn't working.
												const next = mailBroken && mailFixUrl ? 'mail' : '';
												setTimeout( () => closeTest( next ), 0 );
											} }
										>
											{ mailBroken && mailFixUrl && 'warning' === mailState && __( 'Next: fix email delivery', 'sureforms' ) }
											{ mailBroken && mailFixUrl && 'warning' !== mailState && __( 'Next: set up email delivery', 'sureforms' ) }
											{ ! ( mailBroken && mailFixUrl ) && __( 'Done', 'sureforms' ) }
										</Button>
									) }
								</div>
							</div>
						) }
					</FramePopup>
				) }
				{ 'site' === popup && (
					<AddToSiteDialog
						formId={ formId }
						formTitle={ formTitle }
						url={ permalink }
						instant={ instantForm }
						onToggleInstant={ toggleInstant }
						surface="editor"
						placement={ placement }
						onCustomize={ customizeInstant }
						// { id, title, edit_url } of a page made by "Create a new page".
						onPageCreated={ setDraftPage }
						onClose={ () => setPopup( '' ) }
					/>
				) }
				{ 'mail' === popup && (
					<FramePopup
						title={ __( 'Email delivery', 'sureforms' ) }
						url={ mailFixUrl }
						onClose={ closeMail }
					/>
				) }

				{ data.dashboard_url && (
					<Button
						tag="a"
						href={ data.dashboard_url }
						size="sm"
						variant="ghost"
						icon={ <ArrowRight aria-hidden="true" /> }
						iconPosition="right"
						className="justify-between no-underline hover:no-underline focus:no-underline"
					>
						{ __( 'View setup progress on dashboard', 'sureforms' ) }
					</Button>
				) }
			</div>
		</div>
	);
};

/*
 * The post-publish panel unmounts its content while the form saves (switching
 * Instant Form on saves it). So the steps are mounted once, into a node kept
 * for the whole editor session, and the panel only holds the place they show
 * in: open popups, the test and the email results survive a save.
 */
const stepsNode = document.createElement( 'div' );
const shownListeners = new Set();
let stepsShown = false;

/**
 * Where the steps show: inside the post-publish panel.
 *
 * @since 2.14.5
 */
export const PublishNextStepsSlot = () => {
	const slot = useRef( null );
	useLayoutEffect( () => {
		slot.current?.appendChild( stepsNode );
		if ( ! stepsShown ) {
			stepsShown = true;
			shownListeners.forEach( ( listener ) => listener() );
		}
		return () => stepsNode.remove();
	}, [] );
	return <div ref={ slot } />;
};

/**
 * Keeps the steps mounted from the first time the panel shows them.
 *
 * @since 2.14.5
 * @param {Object} props        Props.
 * @param {number} props.formId Form ID.
 */
export const PublishNextStepsHost = ( { formId } ) => {
	const [ shown, setShown ] = useState( stepsShown );
	useEffect( () => {
		const listener = () => setShown( true );
		shownListeners.add( listener );
		if ( stepsShown ) {
			setShown( true );
		}
		return () => shownListeners.delete( listener );
	}, [] );
	return shown
		? createPortal( <PublishNextSteps formId={ formId } />, stepsNode )
		: null;
};

export default PublishNextSteps;
