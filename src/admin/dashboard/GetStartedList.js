import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Container, Label, Title } from '@bsf/force-ui';
import { Check, ChevronDown, ChevronUp } from 'lucide-react';
import { cn } from '@Utils/Helpers';
import AddToSiteDialog from '@Admin/components/share-form/AddToSiteDialog';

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
					'Then add it to any page with the SureForms block',
					'sureforms'
				),
				action: __( 'Open form', 'sureforms' ),
			};
		case 'test':
			return {
				title: __( 'Send yourself a test entry', 'sureforms' ),
				text: __(
					'Fill in your form once to see exactly what you receive',
					'sureforms'
				),
				action: __( 'Open form', 'sureforms' ),
			};
		case 'mail':
			return {
				title: __(
					'Make sure notification emails arrive',
					'sureforms'
				),
				text: item.failed
					? __(
						'Your site could not send the last notification email',
						'sureforms'
					  )
					: __(
						'Many hosts block WordPress email. Check yours is set up',
						'sureforms'
					  ),
				action: item.failed
					? __( 'Fix it', 'sureforms' )
					: __( 'Check', 'sureforms' ),
			};
		case 'site':
			return {
				title: __( 'Add your form to your site', 'sureforms' ),
				text: __(
					'On a page, or on its own Instant Form page, so visitors can reach it',
					'sureforms'
				),
				action: __( 'Add to your site', 'sureforms' ),
			};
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
			return {
				title: __( 'Connect Stripe to take payments', 'sureforms' ),
				text: __(
					'Your payment form can only collect money once Stripe is connected',
					'sureforms'
				),
				action: __( 'Connect Stripe', 'sureforms' ),
			};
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
 * The dashboard's Get started list. It replaces the setup that used to
 * reopen on every dashboard visit: what is left to do sits here instead,
 * and the list hides itself once every required item is done.
 *
 * Open steps come first, the current one highlighted; done ones fold under
 * "Show completed steps". The first real entry is not a step: once the rest
 * is done it shows as its own prompt. Minimize folds the list to one line
 * that keeps the next step in view; the site remembers it.
 *
 * @since x.x.x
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
	const open = items.filter( ( item ) => ! item.done );
	const completed = items.filter( ( item ) => item.done );
	const current =
		open.find( ( item ) => ! item.optional ) || open[ 0 ] || null;
	// The setup is done once every required step is: then the first real
	// entry is what is left.
	const setupDone = ! open.some( ( item ) => ! item.optional );
	const showEntryPrompt = setupDone && entry && ! entry.done;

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
		completed.length,
		items.length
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
				<Title
					size="sm"
					tag="h3"
					title={ __( 'Get started', 'sureforms' ) }
				/>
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
		const isCurrent = current?.id === item.id;
		const showAction = ! item.done && copy.action && item.url;
		return (
			<li
				key={ item.id }
				className={ cn(
					'm-0 flex items-center gap-3 border-0 border-t border-solid border-border-subtle first:border-t-0',
					item.done ? 'py-2' : 'py-3',
					// The step to do now stands out from the rest.
					isCurrent &&
						'-mx-3 rounded-lg border-t-0 bg-brand-background-50 px-3 [&+li]:border-t-0'
				) }
			>
				<span
					className={ cn(
						'flex size-6 shrink-0 items-center justify-center rounded-full border border-solid',
						item.done
							? 'border-support-success bg-support-success text-text-on-color'
							: 'border-border-strong'
					) }
					aria-hidden="true"
				>
					{ item.done && <Check className="size-3.5" /> }
				</span>
				<div className="min-w-0 flex-1">
					<p
						className={ cn(
							'm-0 text-sm',
							item.done
								? 'font-medium text-text-secondary'
								: 'font-semibold text-text-primary'
						) }
					>
						{ copy.title }
					</p>
					{ ! item.done && (
						<p
							className={ cn(
								'm-0 text-xs',
								item.failed
									? 'text-support-error'
									: 'text-text-secondary'
							) }
						>
							{ copy.text }
						</p>
					) }
				</div>
				{ item.done && (
					<Label
						size="xs"
						variant="neutral"
						className="font-normal text-support-success"
					>
						{ __( 'Complete', 'sureforms' ) }
					</Label>
				) }
				{ ! item.done && item.install && (
					<Button
						size="sm"
						variant={ isCurrent ? 'primary' : 'outline' }
						onClick={ setUpSureMail }
					>
						{ __( 'Set up with SureMail (free)', 'sureforms' ) }
					</Button>
				) }
				{ ! item.done && 'site' === item.id && (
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
				{ ! item.done && item.confirm && (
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
				<Title
					size="md"
					tag="h3"
					title={ __( 'Get started', 'sureforms' ) }
				/>
				<Container align="center" className="gap-3">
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
				aria-valuemax={ items.length }
				aria-valuenow={ completed.length }
				aria-label={ __( 'Get started progress', 'sureforms' ) }
			>
				<div
					className="h-full rounded-full bg-brand-primary-600"
					style={ {
						width: `${
							( 100 * completed.length ) / ( items.length || 1 )
						}%`,
					} }
				/>
			</div>

			{ showEntryPrompt && (
				<div className="flex flex-col gap-1 rounded-lg bg-brand-background-50 p-4">
					<p className="m-0 text-sm font-semibold text-text-primary">
						{ __( 'Ready for your first response?', 'sureforms' ) }
					</p>
					<p className="m-0 text-xs text-text-secondary">
						{ __(
							'Share the page your form is on, or its link, with a visitor or customer.',
							'sureforms'
						) }
					</p>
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
