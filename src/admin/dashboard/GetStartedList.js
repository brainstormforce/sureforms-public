import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Container, Label, Title } from '@bsf/force-ui';
import { Check, ChevronDown, ChevronUp, Copy, X } from 'lucide-react';
import { cn } from '@Utils/Helpers';
import AddToSiteDialog from '@Admin/components/share-form/AddToSiteDialog';
import getStartedIllustration from '@Image/sureforms-setup.svg';
import {
	countsTowardsDone,
	isRequiredStep,
	mailActionLabel,
	mailStepCopy,
	siteStepCopy,
	stripeStepCopy,
	testStepCopy,
} from '@Admin/components/get-started/step-copy';

/**
 * Copy for each item the server reports (Get_Started::get_state()).
 *
 * @param {Object} item One item: id, done, url, failed.
 * @return {Object} title, text and action label.
 */
const describe = ( item ) => {
	switch ( item.id ) {
		case 'build':
			return {
				title: __( 'Build your first form', 'sureforms' ),
				text: __( 'From a template, with AI, or blank', 'sureforms' ),
				action: __( 'Start', 'sureforms' ),
			};
		case 'imported':
			return {
				title: sprintf(
					/* translators: 1: number of forms, 2: plugin name, e.g. Contact Form 7. */
					_n(
						'Imported %1$d form from %2$s',
						'Imported %1$d forms from %2$s',
						item.count,
						'sureforms'
					),
					item.count,
					item.source
				),
				text: __( 'Your forms are now in SureForms', 'sureforms' ),
				action: '',
			};
		case 'publish_import':
			return {
				title: __( 'Publish your imported form', 'sureforms' ),
				text: item.done
					? sprintf(
						/* translators: %s: form title. */
						__( '%s is live', 'sureforms' ),
						item.title
					  )
					: sprintf(
						/* translators: %s: form title. */
						__(
							'%s is a draft. Check it looks right, then publish it',
							'sureforms'
						),
						item.title
					  ),
				action: __( 'Review and publish', 'sureforms' ),
			};
		case 'swap': {
			const pages = Array.isArray( item.pages ) ? item.pages : [];
			let text = sprintf(
				/* translators: %s: plugin name, e.g. Contact Form 7. */
				__(
					'Your pages now show the SureForms version instead of %s',
					'sureforms'
				),
				item.source
			);
			if ( 1 === pages.length ) {
				text = sprintf(
					/* translators: 1: page title, 2: plugin name. */
					__(
						'Your %1$s page still shows the %2$s form. Swap it for the SureForms block',
						'sureforms'
					),
					pages[ 0 ].title,
					item.source
				);
			} else if ( pages.length > 1 ) {
				text = sprintf(
					/* translators: 1: number of pages, 2: plugin name. */
					__(
						'%1$d pages still show the %2$s form. Swap each for the SureForms block',
						'sureforms'
					),
					pages.length,
					item.source
				);
			}
			return {
				title: __( 'Show the SureForms version on your pages', 'sureforms' ),
				text,
				action:
					pages.length > 1
						? __( 'Edit first page', 'sureforms' )
						: __( 'Edit page', 'sureforms' ),
			};
		}
		case 'publish':
			return {
				title: __( 'Publish it', 'sureforms' ),
				text: __(
					'Make it live so it can take responses.',
					'sureforms'
				),
				action: __( 'Open form', 'sureforms' ),
			};
		case 'test':
			return {
				...testStepCopy(),
				action: __( 'Open form', 'sureforms' ),
			};
		case 'mail':
			return {
				...mailStepCopy( item.failed ? 'fix' : 'setup' ),
				action: mailActionLabel( item.failed ),
			};
		case 'site':
			return siteStepCopy();
		case 'cache':
			return {
				title: sprintf(
					/* translators: %s: caching plugin name, e.g. WP Rocket. */
					__( 'Keep %s from caching your forms', 'sureforms' ),
					item.plugin
				),
				text: __(
					'Cached form pages can block submissions. Exclude the pages your forms are on',
					'sureforms'
				),
				action: __( 'View guide', 'sureforms' ),
			};
		case 'stripe':
			return stripeStepCopy();
		case 'entry':
			return {
				title: __( 'Get your first real entry', 'sureforms' ),
				text: __(
					'Share the page your form is on with a visitor or customer',
					'sureforms'
				),
				action: '',
			};
		case 'ai':
			return {
				title: __( 'Optional: try AI', 'sureforms' ),
				text: __(
					'Describe a form in a sentence and AI builds it',
					'sureforms'
				),
				action: __( 'Try AI', 'sureforms' ),
			};
		default:
			return { title: item.id, text: '', action: '' };
	}
};

/**
 * What a done step achieved, shown on its row.
 *
 * @param {Object} item One item from the server.
 * @return {string} The result, or '' when there is nothing to add.
 */
const describeResult = ( item ) => {
	switch ( item.id ) {
		case 'build':
			return item.title
				? sprintf(
					/* translators: %s: form title. */
					__( '%s created', 'sureforms' ),
					item.title
				  )
				: '';
		// Its title says it all once done ("Form published").
		case 'publish':
			return '';
		case 'site':
			if ( item.instant ) {
				return __( 'Instant Form on', 'sureforms' );
			}
			return item.placed_on
				? sprintf(
					/* translators: %s: page title. */
					__( 'On page "%s"', 'sureforms' ),
					item.placed_on
				  )
				: '';
		case 'test':
			return __( 'Test response received', 'sureforms' );
		case 'mail':
			return __( 'Email delivery working', 'sureforms' );
		default:
			return '';
	}
};

/**
 * Why a step can't be done yet: each one needs a form, then a published form.
 * Imported forms skip this; their list has its own order.
 *
 * @param {Object} item One item.
 * @param {Array}  all  Every item.
 * @return {string} The reason, or '' when the step is open to do.
 */
const lockReason = ( item, all ) => {
	const build = all.find( ( one ) => 'build' === one.id );
	if ( ! build ) {
		return '';
	}
	if ( ! build.done && [ 'publish', 'test', 'site' ].includes( item.id ) ) {
		return __( 'Available once you have a form', 'sureforms' );
	}
	const publish = all.find( ( one ) => 'publish' === one.id );
	if ( publish && ! publish.done && [ 'test', 'site' ].includes( item.id ) ) {
		return __( 'Available once your form is published', 'sureforms' );
	}
	return '';
};

/**
 * The dashboard's Get started list. It replaces the setup that used to
 * reopen on every dashboard visit: what is left to do sits here instead,
 * and the list hides itself once every required item is done.
 *
 * Open steps come first, the current one highlighted; done ones fold under
 * "Show completed steps". The first real entry is not a step: once the rest
 * is done it shows as its own prompt. Minimize folds the list to one line
 * that keeps the next step in view; the site remembers it.
 *
 * @since 2.14.5
 */
const GetStartedList = () => {
	const [ state, setState ] = useState( srfm_admin?.get_started || {} );
	// A step was opened in another tab: read the list again on the way back.
	const stepOpened = useRef( false );
	useEffect( () => {
		const refresh = () => {
			if ( ! stepOpened.current ) {
				return;
			}
			stepOpened.current = false;
			apiFetch( { path: '/sureforms/v1/get-started/state' } )
				.then( ( next ) => next?.items && setState( next ) )
				.catch( () => {} );
		};
		window.addEventListener( 'focus', refresh );
		return () => window.removeEventListener( 'focus', refresh );
	}, [] );
	const [ minimized, setMinimized ] = useState( !! state.minimized );
	const [ showDone, setShowDone ] = useState( false );
	// "Add your form to your site", opened from its step. Instant Form is
	// null until switched there, then what the site now has.
	const [ siteOpen, setSiteOpen ] = useState( false );
	const [ instant, setInstant ] = useState( null );
	const toggleInstant = ( formId, enabled ) =>
		apiFetch( {
			path: '/sureforms/v1/get-started/instant-form',
			method: 'POST',
			data: { form_id: formId, enabled, surface: 'dashboard' },
		} )
			.then( ( res ) => setInstant( !! res?.enabled ) )
			.catch( () => {} );
	// SureMail and a free SureContact account, set up on the setup's own
	// email screen (#/email-setup) rather than in SureMail's settings.
	// Opens in a new tab, like every step here, so the dashboard stays put.
	const setUpSureMail = () => {
		stepOpened.current = true;
		window.open(
			`${ srfm_admin?.sureforms_dashboard_url }#/email-setup`,
			'_blank',
			'noopener'
		);
	};
	// Items the owner ticked off here, before the next page load reports them.
	const [ confirmed, setConfirmed ] = useState( [] );
	// Email delivery counts once it needed work during this visit, and stays
	// counted (countsTowardsDone, shared with the editor's checklist).
	const mailNeededSetup = useRef( false );
	if (
		( Array.isArray( state.items ) ? state.items : [] ).some(
			( item ) => 'mail' === item.id && ! item.done
		)
	) {
		mailNeededSetup.current = true;
	}
	const [ readyDismissed, setReadyDismissed ] = useState(
		!! state.ready_dismissed
	);
	const [ copied, setCopied ] = useState( false );
	const copiedTimer = useRef( 0 );
	useEffect( () => () => clearTimeout( copiedTimer.current ), [] );
	const linkField = useRef( null );
	const allItems = ( Array.isArray( state.items ) ? state.items : [] ).map(
		( item ) =>
			confirmed.includes( item.id ) ? { ...item, done: true } : item
	);

	if ( ! allItems.length ) {
		return null;
	}
	const entry = allItems.find( ( item ) => 'entry' === item.id );
	const site = allItems.find( ( item ) => 'site' === item.id );
	const items = allItems.filter( ( item ) => 'entry' !== item.id );
	const importMode = ! items.some( ( item ) => 'build' === item.id );
	// A received test moves to the completed list like any step; it still
	// does not count (isRequiredStep leaves it out).
	const isOpen = ( item ) => ! item.done;
	const open = [
		...items.filter( ( item ) => isOpen( item ) && ! item.optional ),
		...items.filter( ( item ) => isOpen( item ) && item.optional ),
	];
	const completed = items.filter( ( item ) => ! isOpen( item ) );
	const counted = items.filter( ( item ) =>
		countsTowardsDone( item, mailNeededSetup.current )
	);
	const doneCount = counted.filter( ( item ) => item.done ).length;
	const requiredOpen = items.filter(
		( item ) => isRequiredStep( item ) && ! item.done
	);
	const current =
		requiredOpen.find( ( item ) => ! lockReason( item, items ) ) || null;
	// The setup is done once every required step is: then the first real
	// entry is what is left.
	const setupDone = ! requiredOpen.length;
	const showEntryPrompt = setupDone && entry && ! entry.done;

	// The link to share: the form's own page while Instant Form is on, else
	// the page it was placed on. Imported forms have no site row.
	const instantOn =
		null === instant ? !! ( entry?.instant || site?.instant ) : instant;
	let shareUrl = site?.placed_url || '';
	if ( instantOn && entry?.url ) {
		shareUrl = entry.url;
	}
	const copyLink = () => {
		// Select the link's text so it can be copied by hand.
		const select = () => {
			const node = linkField.current;
			if ( ! node ) {
				return;
			}
			const range = node.ownerDocument.createRange();
			range.selectNodeContents( node );
			const selection = node.ownerDocument.defaultView?.getSelection();
			selection?.removeAllRanges();
			selection?.addRange( range );
		};
		try {
			navigator.clipboard
				.writeText( shareUrl )
				.then( () => {
					setCopied( true );
					clearTimeout( copiedTimer.current );
					copiedTimer.current = setTimeout(
						() => setCopied( false ),
						2000
					);
				} )
				.catch( select );
		} catch ( e ) {
			// No clipboard here (plain http): select it to copy by hand.
			select();
		}
	};
	const dismissReady = () => {
		setReadyDismissed( true );
		apiFetch( {
			path: '/sureforms/v1/get-started/ready-dismiss',
			method: 'POST',
		} ).catch( () => {} );
	};

	const importFrom =
		! importMode &&
		state.import?.url &&
		Array.isArray( state.import.from ) &&
		state.import.from.length
			? state.import
			: null;

	let heading = __( 'Finish setting up', 'sureforms' );
	let subheading = '';
	if ( setupDone ) {
		// Nothing left to finish: the ready header below says what is next.
		heading = __( 'Get started', 'sureforms' );
	} else if ( ! doneCount ) {
		heading = __( 'Get started with SureForms', 'sureforms' );
		subheading = __(
			'Build a form first. Everything else follows from there.',
			'sureforms'
		);
	} else {
		subheading = current
			? sprintf(
				/* translators: 1: number of steps left, 2: the next step, e.g. "Publish it". */
				_n(
					'%1$d step to go. %2$s is next.',
					'%1$d steps to go. %2$s is next.',
					requiredOpen.length,
					'sureforms'
				),
				requiredOpen.length,
				describe( current ).title
			  )
			: sprintf(
				/* translators: %d: number of steps left. */
				_n(
					'%d step to go.',
					'%d steps to go.',
					requiredOpen.length,
					'sureforms'
				),
				requiredOpen.length
			  );
	}

	// For an item nothing on the site can detect, such as a cache exclusion.
	const confirm = ( id ) => {
		setConfirmed( ( now ) => [ ...now, id ] );
		apiFetch( {
			path: '/sureforms/v1/get-started/confirm',
			method: 'POST',
			data: { item: id },
		} ).catch( () => {} );
	};

	const toggleMinimized = () => {
		const next = ! minimized;
		setMinimized( next );
		apiFetch( {
			path: '/sureforms/v1/get-started/minimize',
			method: 'POST',
			data: { minimized: next },
		} ).catch( () => {} );
	};

	const count = sprintf(
		/* translators: 1: items done, 2: all items. */
		__( '%1$d of %2$d done', 'sureforms' ),
		doneCount,
		counted.length
	);

	// One line: the progress and what is next, with a way to open it again.
	if ( minimized ) {
		let next = '';
		if ( current ) {
			next = describe( current ).title;
		} else if ( showEntryPrompt ) {
			next = __( 'Get your first response', 'sureforms' );
		}
		return (
			<Container
				align="center"
				className="w-full gap-3 rounded-xl border-0.5 border-solid border-border-subtle bg-background-primary px-6 py-4 shadow-sm-blur-1"
			>
				<Title size="sm" tag="h3" title={ heading } />
				<Label size="sm" variant="neutral" className="font-normal">
					{ count }
				</Label>
				{ next && (
					<Label
						size="sm"
						variant="neutral"
						className="min-w-0 flex-1 truncate font-normal text-text-secondary"
					>
						{ sprintf(
							/* translators: %s: the next step, e.g. "Publish it". */
							__( 'Next: %s', 'sureforms' ),
							next
						) }
					</Label>
				) }
				<Button
					size="xs"
					variant="outline"
					className="ml-auto"
					icon={ <ChevronDown /> }
					iconPosition="right"
					aria-expanded={ false }
					onClick={ toggleMinimized }
				>
					{ __( 'Show', 'sureforms' ) }
				</Button>
			</Container>
		);
	}

	const renderItem = ( item ) => {
		const copy = describe( item );
		const isTest = 'test' === item.id;
		const isDone = !! item.done;
		const locked = lockReason( item, items );
		const isCurrent = current?.id === item.id;
		const canAct = ! locked && ! item.done;
		const showAction = canAct && copy.action && item.url;
		const result = item.done ? describeResult( item ) : '';
		// Until a test comes in, the test row is something to try, not a step
		// that counts: it gets a "Try it" badge.
		const mark = (
			<span
				className={ cn(
					'flex size-6 shrink-0 items-center justify-center rounded-full border border-solid',
					isDone
						? 'border-support-success bg-support-success text-text-on-color'
						: 'border-border-strong'
				) }
				aria-hidden="true"
			>
				{ isDone && <Check className="size-3.5" /> }
			</span>
		);
		return (
			<li
				key={ item.id }
				className={ cn(
					'm-0 flex items-center gap-3 border-0 border-t border-solid border-border-subtle first:border-t-0',
					isDone ? 'py-2' : 'py-3',
					// The step to do now stands out from the rest.
					isCurrent &&
						'-mx-3 rounded-lg border-t-0 bg-brand-background-50 px-3 [&+li]:border-t-0'
				) }
			>
				{ mark }
				<div className="min-w-0 flex-1">
					<p
						className={ cn(
							'm-0 text-sm',
							isDone
								? 'font-medium text-text-secondary'
								: 'font-semibold text-text-primary'
						) }
					>
						{ isDone && 'publish' === item.id
							? __( 'Form published', 'sureforms' )
							: copy.title }
						{ isTest && ! isDone && (
							<span className="ml-2 inline-block rounded-full border border-solid border-border-subtle px-2 align-middle text-xs font-medium leading-5 text-text-secondary">
								{ __( 'Try it', 'sureforms' ) }
							</span>
						) }
					</p>
					{ ( result || ! item.done ) && (
						<p
							className={ cn(
								'm-0 text-xs',
								item.failed && ! item.done
									? 'text-support-error'
									: 'text-text-secondary'
							) }
						>
							{ result || copy.text }
						</p>
					) }
				</div>
				{ locked && (
					<Label
						size="xs"
						variant="neutral"
						className="shrink-0 font-normal text-text-tertiary"
					>
						{ locked }
					</Label>
				) }
				{ canAct && item.install && (
					<Button
						size="sm"
						variant={ isCurrent ? 'primary' : 'outline' }
						onClick={ setUpSureMail }
					>
						{ copy.action }
					</Button>
				) }
				{ /* Nothing to place until a form is published. */ }
				{ canAct && 'site' === item.id && !! item.form_id && (
					<Button
						size="sm"
						variant={ isCurrent ? 'primary' : 'outline' }
						onClick={ () => setSiteOpen( true ) }
					>
						{ copy.action }
					</Button>
				) }
				{ showAction && ! item.install && 'site' !== item.id && (
					<Button
						size="sm"
						variant={ isCurrent ? 'primary' : 'outline' }
						tag="a"
						className="no-underline hover:no-underline focus:no-underline"
						href={ item.url }
						// A new tab, so the owner keeps the list and their place.
						target="_blank"
						rel="noopener noreferrer"
						onClick={ () => {
							stepOpened.current = true;
						} }
					>
						{ copy.action }
					</Button>
				) }
				{ canAct && item.confirm && (
					<Button
						size="sm"
						variant="ghost"
						onClick={ () => confirm( item.id ) }
					>
						{ __( 'Done', 'sureforms' ) }
					</Button>
				) }
			</li>
		);
	};

	return (
		<Container
			direction="column"
			className="w-full gap-4 rounded-xl border-0.5 border-solid border-border-subtle bg-background-primary p-6 shadow-sm-blur-1"
		>
			<Container justify="between" align="center" className="gap-3">
				<div className="flex min-w-0 items-center gap-5">
					<img
						src={ getStartedIllustration }
						alt=""
						aria-hidden="true"
						className="hidden h-24 w-auto shrink-0 md:block"
					/>
					<div className="flex min-w-0 flex-col gap-1">
						<Title size="md" tag="h3" title={ heading } />
						{ subheading && (
							<p className="m-0 text-sm text-text-secondary">
								{ subheading }
							</p>
						) }
					</div>
				</div>
				<Container align="center" className="shrink-0 gap-3">
					<Label size="sm" variant="neutral" className="font-normal">
						{ count }
					</Label>
					<Button
						size="xs"
						variant="ghost"
						icon={ <ChevronUp /> }
						iconPosition="right"
						aria-expanded={ true }
						onClick={ toggleMinimized }
					>
						{ __( 'Minimize', 'sureforms' ) }
					</Button>
				</Container>
			</Container>
			<div
				className="h-2 w-full overflow-hidden rounded-full bg-background-secondary"
				role="progressbar"
				aria-valuemin={ 0 }
				aria-valuemax={ counted.length }
				aria-valuenow={ doneCount }
				aria-label={ __( 'Get started progress', 'sureforms' ) }
			>
				<div
					className="h-full rounded-full bg-brand-primary-600"
					style={ {
						width: `${
							( 100 * doneCount ) / ( counted.length || 1 )
						}%`,
					} }
				/>
			</div>

			{ showEntryPrompt && ! readyDismissed && (
				<div className="flex flex-col gap-2 rounded-lg border border-solid border-alert-border-green bg-alert-background-green p-4">
					<div className="flex items-start gap-3">
						<div className="flex min-w-0 flex-1 flex-col gap-1">
							<p className="m-0 text-sm font-semibold text-text-primary">
								{ __(
									"You're ready to collect responses",
									'sureforms'
								) }
							</p>
							<p className="m-0 text-xs text-text-secondary">
								{ __(
									'Share the page your form is on, or its link, with a visitor or customer.',
									'sureforms'
								) }
							</p>
						</div>
						<Button
							size="xs"
							variant="ghost"
							icon={ <X aria-hidden="true" /> }
							aria-label={ __( 'Dismiss', 'sureforms' ) }
							onClick={ dismissReady }
						/>
					</div>
					{ shareUrl && (
						<div className="flex min-w-0 items-center gap-1">
							<a
								ref={ linkField }
								href={ shareUrl }
								target="_blank"
								rel="noopener noreferrer"
								className="min-w-0 truncate text-sm font-medium text-link-primary hover:underline"
							>
								{ shareUrl }
							</a>
							<Button
								size="xs"
								variant="ghost"
								className="shrink-0"
								icon={
									copied ? (
										<Check aria-hidden="true" />
									) : (
										<Copy aria-hidden="true" />
									)
								}
								onClick={ copyLink }
							>
								<span className="sr-only">
									{ __( 'Copy link', 'sureforms' ) }
								</span>
							</Button>
							{ /* Always mounted, so screen readers announce the change. */ }
							<span
								className="shrink-0 text-xs text-text-secondary"
								role="status"
							>
								{ copied ? __( 'Copied', 'sureforms' ) : '' }
							</span>
						</div>
					) }
				</div>
			) }

			{ open.length > 0 && (
				<ul className="m-0 list-none p-0">{ open.map( renderItem ) }</ul>
			) }

			{ completed.length > 0 && (
				<div className="flex flex-col">
					<Button
						size="xs"
						variant="ghost"
						className="self-start"
						aria-expanded={ showDone }
						onClick={ () => setShowDone( ( now ) => ! now ) }
					>
						{ showDone
							? __( 'Hide completed steps', 'sureforms' )
							: sprintf(
								/* translators: %d: number of completed steps. */
								__( 'Show completed steps (%d)', 'sureforms' ),
								completed.length
							  ) }
					</Button>
					{ showDone && (
						<ul className="m-0 mt-1 list-none p-0">
							{ completed.map( renderItem ) }
						</ul>
					) }
				</div>
			) }

			{ importFrom && (
				<div className="flex items-center gap-3 border-0 border-t border-solid border-border-subtle pt-4">
					<div className="min-w-0 flex-1">
						<p className="m-0 text-sm font-semibold text-text-primary">
							{ __(
								'Already collecting responses elsewhere?',
								'sureforms'
							) }
						</p>
						<p className="m-0 text-xs text-text-secondary">
							{ sprintf(
								/* translators: %s: plugin names, e.g. "WPForms, Contact Form 7". */
								__(
									'Bring your forms and entries across from %s.',
									'sureforms'
								),
								importFrom.from.join(
									/* translators: Separator between plugin names in a list. */
									_x( ', ', 'list separator', 'sureforms' )
								)
							) }
						</p>
					</div>
					<Button
						size="sm"
						variant="outline"
						tag="a"
						className="no-underline hover:no-underline focus:no-underline"
						href={ importFrom.url }
					>
						{ __( 'Import', 'sureforms' ) }
					</Button>
				</div>
			) }

			{ siteOpen && site && (
				<AddToSiteDialog
					formId={ site.form_id }
					formTitle={ site.title }
					url={ site.url }
					instant={ null === instant ? !! site.instant : instant }
					onToggleInstant={ ( enabled ) =>
						toggleInstant( site.form_id, enabled )
					}
					surface="dashboard"
					placement={ site.placed_on ? { title: site.placed_on } : null }
					onClose={ () => {
						setSiteOpen( false );
						// What changed in the dialog, or in a page opened from it.
						stepOpened.current = true;
						apiFetch( { path: '/sureforms/v1/get-started/state' } )
							.then( ( next ) => next?.items && setState( next ) )
							.catch( () => {} );
					} }
				/>
			) }
		</Container>
	);
};

export default GetStartedList;
