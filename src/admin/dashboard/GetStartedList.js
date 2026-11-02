import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Container, Label, Title } from '@bsf/force-ui';
import { Check } from 'lucide-react';
import { cn } from '@Utils/Helpers';

/**
 * Copy for each item the server reports (Get_Started::get_state()).
 *
 * @param {Object} item One item: id, done, url, failed.
 * @return {Object} title, text, action label and whether it opens a new tab.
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
				newTab: true,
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
				newTab: true,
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
 * @since x.x.x
 */
const GetStartedList = () => {
	const state = srfm_admin?.get_started || {};
	const [ hidden, setHidden ] = useState( false );
	// SureMail and a free SureContact account, set up on the setup's own
	// email screen (#/email-setup) rather than in SureMail's settings.
	const setUpSureMail = () => {
		window.location.hash = '#/email-setup';
	};
	// Items the owner ticked off here, before the next page load reports them.
	const [ confirmed, setConfirmed ] = useState( [] );
	const items = ( Array.isArray( state.items ) ? state.items : [] ).map(
		( item ) =>
			confirmed.includes( item.id ) ? { ...item, done: true } : item
	);
	const done = items.filter( ( item ) => item.done ).length;

	if ( hidden || ! items.length ) {
		return null;
	}

	// For an item nothing on the site can detect, such as a cache exclusion.
	const confirm = ( id ) => {
		setConfirmed( ( current ) => [ ...current, id ] );
		apiFetch( {
			path: '/sureforms/v1/get-started/confirm',
			method: 'POST',
			data: { item: id },
		} ).catch( () => {} );
	};

	const hide = () => {
		setHidden( true );
		apiFetch( {
			path: '/sureforms/v1/get-started/hide',
			method: 'POST',
		} ).catch( () => {} );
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
				<Label size="sm" variant="neutral" className="font-normal">
					{ sprintf(
						/* translators: 1: items done, 2: all items. */
						__( '%1$d of %2$d done', 'sureforms' ),
						done,
						items.length
					) }
				</Label>
			</Container>
			<div
				className="h-2 w-full overflow-hidden rounded-full bg-background-secondary"
				role="progressbar"
				aria-valuemin={ 0 }
				aria-valuemax={ items.length }
				aria-valuenow={ done }
				aria-label={ __( 'Get started progress', 'sureforms' ) }
			>
				<div
					className="h-full rounded-full bg-brand-primary-600"
					style={ { width: `${ ( 100 * done ) / items.length }%` } }
				/>
			</div>
			<ul className="m-0 list-none p-0">
				{ items.map( ( item ) => {
					const copy = describe( item );
					const showAction = ! item.done && copy.action && item.url;
					return (
						<li
							key={ item.id }
							className="m-0 flex items-center gap-3 border-0 border-t border-solid border-border-subtle py-3 first:border-t-0"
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
										'm-0 text-sm font-semibold',
										item.done
											? 'text-text-tertiary line-through'
											: 'text-text-primary'
									) }
								>
									{ copy.title }
								</p>
								<p
									className={ cn(
										'm-0 text-xs',
										item.failed && ! item.done
											? 'text-support-error'
											: 'text-text-secondary'
									) }
								>
									{ copy.text }
								</p>
							</div>
							{ ! item.done && item.install && (
								<Button
									size="sm"
									variant="outline"
									onClick={ setUpSureMail }
								>
									{ __( 'Set up with SureMail (free)', 'sureforms' ) }
								</Button>
							) }
							{ showAction && ! item.install && (
								<Button
									size="sm"
									variant="outline"
									tag="a"
									href={ item.url }
									target={
										copy.newTab ? '_blank' : undefined
									}
									rel={
										copy.newTab
											? 'noopener noreferrer'
											: undefined
									}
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
				} ) }
			</ul>
			<Container justify="between" align="center" className="gap-3">
				<Label
					size="xs"
					variant="neutral"
					className="font-normal text-text-tertiary"
				>
					{ __(
						'This list goes away once everything is done.',
						'sureforms'
					) }
				</Label>
				<Button size="xs" variant="ghost" onClick={ hide }>
					{ __( 'Hide this list', 'sureforms' ) }
				</Button>
			</Container>
		</Container>
	);
};

export default GetStartedList;
