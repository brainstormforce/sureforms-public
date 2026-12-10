import { __, sprintf } from '@wordpress/i18n';
import { createPortal, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import {
	Badge,
	Button,
	Dialog,
	Input,
	Loader,
	RadioButton,
	Switch,
	Text,
} from '@bsf/force-ui';
import {
	ArrowLeft,
	Code,
	ExternalLink,
	FilePlus,
	Files,
	Link2,
} from 'lucide-react';
import { cn } from '@Utils/Helpers';
import CopyButton from './CopyButton';
import { formShortcode, openInNewTab, trackShare, useDialogRoot } from './utils';

const BUILDERS = {
	elementor: 'Elementor',
	bricks: 'Bricks',
};

/**
 * A way that works right in the dialog: Instant Form, the shortcode.
 *
 * @param {Object}      props          Props.
 * @param {JSX.Element} props.icon     Icon.
 * @param {string}      props.title    Title, unless the content has its own.
 * @param {string}      props.text     What it does.
 * @param {JSX.Element} props.children Its controls.
 */
const Panel = ( { icon, title, text, children } ) => (
	<div className="flex flex-col gap-3 rounded-md border border-solid border-border-subtle p-4">
		{ title && (
			<div className="flex items-start gap-3">
				<span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-brand-background-50 text-icon-interactive">
					{ icon }
				</span>
				<div className="flex min-w-0 flex-col gap-0.5">
					<Text size={ 14 } weight={ 600 } color="primary">
						{ title }
					</Text>
					<Text size={ 12 } color="secondary">
						{ text }
					</Text>
				</div>
			</div>
		) }
		{ children }
	</div>
);

/**
 * "Add your form to your site": every way to put a published form in front
 * of visitors, in one dialog. A page of the site (existing or new, in the
 * block editor or its page builder), its own Instant Form page, or a
 * shortcode. Each is tracked (Analytics::track_share_action).
 *
 * @since 2.14.5
 * @param {Object}   props                 Props.
 * @param {number}   props.formId          Form ID.
 * @param {string}   props.formTitle       Form title.
 * @param {string}   props.url             The form's own link.
 * @param {boolean}  props.instant         Whether Instant Form is on.
 * @param {Function} props.onToggleInstant Switches Instant Form; returns a promise.
 * @param {string}   props.surface         editor or dashboard.
 * @param {Object}   props.placement       { title, url } of a page the form is on.
 * @param {Function} props.onCustomize     Opens the Instant Form design settings.
 * @param {Function} props.onPageCreated   Called with { id, title, edit_url } of a new draft page.
 * @param {Function} props.onClose         Called when the dialog closes.
 */
const AddToSiteDialog = ( {
	formId,
	formTitle,
	url,
	instant,
	onToggleInstant,
	surface,
	placement,
	onCustomize,
	onPageCreated,
	onClose,
} ) => {
	const root = useDialogRoot();
	// choose, existing, new, or builder once a page builder's page opened.
	const [ view, setView ] = useState( 'choose' );
	const [ switching, setSwitching ] = useState( false );
	const [ title, setTitle ] = useState( formTitle || '' );
	const [ search, setSearch ] = useState( '' );
	// null while the list loads.
	const [ pages, setPages ] = useState( null );
	const [ pageId, setPageId ] = useState( '' );
	const [ builder, setBuilder ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		trackShare( 'opened', surface );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Once, when the dialog opens.
	}, [] );

	// Pages matching the search, newest first. Waits a moment after typing.
	useEffect( () => {
		if ( 'existing' !== view ) {
			return;
		}
		const timer = setTimeout( () => {
			apiFetch( {
				path: addQueryArgs( '/sureforms/v1/get-started/pages', {
					form_id: formId,
					search,
				} ),
			} )
				.then( ( res ) => setPages( Array.isArray( res ) ? res : [] ) )
				.catch( () => setPages( [] ) );
		}, 250 );
		return () => clearTimeout( timer );
	}, [ view, search, formId ] );

	const toggleInstant = ( enabled ) => {
		setSwitching( true );
		Promise.resolve( onToggleInstant( enabled ) ).finally( () =>
			setSwitching( false )
		);
	};

	const open = ( nextView ) => {
		setError( '' );
		setView( nextView );
	};

	const submit = () => {
		const isNew = 'new' === view;
		setBusy( true );
		setError( '' );
		openInNewTab( () =>
			apiFetch( {
				path: '/sureforms/v1/get-started/add-to-page',
				method: 'POST',
				data: {
					form_id: formId,
					page_id: isNew ? 0 : Number( pageId ),
					title: isNew ? title.trim() : '',
					surface,
				},
			} )
		)
			.then( ( res ) => {
				setBusy( false );
				// A page builder's page: the owner adds the form there.
				if ( res?.builder ) {
					setBuilder( res.builder );
					setView( 'builder' );
					return;
				}
				if ( isNew ) {
					onPageCreated?.( {
						id: res?.page_id,
						title: title.trim(),
						edit_url: res?.edit_url,
					} );
				}
				onClose();
			} )
			.catch( ( res ) => {
				setBusy( false );
				setError(
					res?.message ||
						__( 'That did not work. Please try again.', 'sureforms' )
				);
			} );
	};

	const pageList = () => {
		if ( null === pages ) {
			return (
				<div className="flex justify-center py-6">
					<Loader />
				</div>
			);
		}
		if ( ! pages.length ) {
			return (
				<Text size={ 14 } color="secondary" className="py-4">
					{ search
						? __( 'No pages match that search.', 'sureforms' )
						: __( 'This site has no pages yet.', 'sureforms' ) }
				</Text>
			);
		}
		const statusLabel = {
			draft: __( 'Draft', 'sureforms' ),
			pending: __( 'Pending', 'sureforms' ),
			private: __( 'Private', 'sureforms' ),
			future: __( 'Scheduled', 'sureforms' ),
		};
		return (
			<div className="max-h-72 overflow-y-auto p-px">
				<RadioButton.Group
					size="sm"
					value={ pageId }
					onChange={ ( value ) => setPageId( String( value ) ) }
					columns={ 1 }
					gapClassName="gap-1"
				>
					{ pages.map( ( page ) => (
						<RadioButton.Button
							key={ page.id }
							value={ String( page.id ) }
							borderOn
							label={ {
								heading:
									page.title || __( '(no title)', 'sureforms' ),
								description: statusLabel[ page.status ] || '',
							} }
							badgeItem={
								( page.has_form || page.builder ) && (
									<span className="flex gap-1">
										{ page.has_form && (
											<Badge
												size="xs"
												variant="green"
												label={ __( 'Has this form', 'sureforms' ) }
											/>
										) }
										{ BUILDERS[ page.builder ] && (
											<Badge
												size="xs"
												variant="neutral"
												label={ BUILDERS[ page.builder ] }
											/>
										) }
									</span>
								)
							}
						/>
					) ) }
				</RadioButton.Group>
			</div>
		);
	};

	const headings = {
		choose: [
			__( 'Add your form to your site', 'sureforms' ),
			__(
				'Choose where visitors will find it. You can use more than one way.',
				'sureforms'
			),
		],
		existing: [
			__( 'Add to an existing page', 'sureforms' ),
			__(
				'The page opens in a new tab with your form added at the end, or in its page builder. Nothing changes for visitors until you update the page.',
				'sureforms'
			),
		],
		new: [
			__( 'Create a new page', 'sureforms' ),
			__(
				'We create a draft page with your form on it and open it in a new tab. Publish the page when it is ready.',
				'sureforms'
			),
		],
		builder: [
			sprintf(
				/* translators: %s: page builder name, e.g. Elementor. */
				__( 'Finish in %s', 'sureforms' ),
				BUILDERS[ builder ] || builder
			),
			sprintf(
				/* translators: %s: page builder name, e.g. Elementor. */
				__(
					'This page is built with %s, so the form is added there. The page opened in a new tab.',
					'sureforms'
				),
				BUILDERS[ builder ] || builder
			),
		],
	};

	const choose = () => (
		<>
			{ placement?.title && (
				<div className="flex flex-wrap items-center gap-x-2 rounded-md bg-badge-background-green px-3 py-2">
					<Text size={ 14 } color="primary">
						{ sprintf(
							/* translators: %s: page title. */
							__( 'Your form is on %s.', 'sureforms' ),
							placement.title
						) }
					</Text>
					{ placement.url && (
						<Button
							size="sm"
							variant="link"
							tag="a"
							href={ placement.url }
							target="_blank"
							rel="noopener noreferrer"
							icon={ <ExternalLink aria-hidden="true" /> }
							iconPosition="right"
							className="no-underline hover:no-underline focus:no-underline"
						>
							{ __( 'View page', 'sureforms' ) }
						</Button>
					) }
				</div>
			) }
			<RadioButton.Group
				size="sm"
				columns={ 2 }
				value=""
				onChange={ ( value ) => open( String( value ) ) }
				gapClassName="gap-3"
			>
				<RadioButton.Button
					value="existing"
					hideSelection
					borderOn
					icon={ <Files className="size-5" aria-hidden="true" /> }
					label={ {
						heading: __( 'Add to an existing page', 'sureforms' ),
						description: __(
							'Pick one of your pages, such as Contact. The form goes at the end.',
							'sureforms'
						),
					} }
				/>
				<RadioButton.Button
					value="new"
					hideSelection
					borderOn
					icon={ <FilePlus className="size-5" aria-hidden="true" /> }
					label={ {
						heading: __( 'Create a new page', 'sureforms' ),
						description: __(
							'A new draft page with your form on it. Publish it when it is ready.',
							'sureforms'
						),
					} }
				/>
			</RadioButton.Group>
			<div className="flex flex-col gap-3">
				<Panel>
					{ /* Label left, switch right, in the same type as the other options. */ }
					<div className="flex items-start justify-between gap-3">
						<div className="flex min-w-0 items-start gap-3">
							<span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-brand-background-50 text-icon-interactive">
								<Link2 className="size-4" aria-hidden="true" />
							</span>
							<div className="flex min-w-0 flex-col gap-0.5">
								<Text
									as="label"
									htmlFor="srfm-add-to-site-instant"
									size={ 14 }
									weight={ 600 }
									color="primary"
								>
									{ __( 'Instant Form', 'sureforms' ) }
								</Text>
								<Text
									id="srfm-add-to-site-instant-text"
									size={ 12 }
									color="secondary"
								>
									{ __(
										'Your form on its own page, with no page or theme needed. Share the link anywhere.',
										'sureforms'
									) }
								</Text>
							</div>
						</div>
						<Switch
							id="srfm-add-to-site-instant"
							aria-describedby="srfm-add-to-site-instant-text"
							size="sm"
							value={ !! instant }
							disabled={ switching }
							onChange={ toggleInstant }
						/>
					</div>
					{ instant && url && (
						<>
							<div className="flex items-center gap-2">
								<div className="min-w-0 flex-1">
									<Input
										size="sm"
										value={ url }
										readOnly
										aria-label={ __( 'Instant Form link', 'sureforms' ) }
										className="w-full"
										onChange={ () => {} }
									/>
								</div>
								<CopyButton
									text={ url }
									label={ __( 'Copy', 'sureforms' ) }
									onCopy={ () => trackShare( 'link_copied', surface ) }
								/>
							</div>
							<div className="flex flex-wrap items-center gap-x-4 gap-y-1">
								<Button
									tag="a"
									href={ url }
									target="_blank"
									rel="noopener noreferrer"
									size="sm"
									variant="link"
									icon={ <ExternalLink aria-hidden="true" /> }
									iconPosition="right"
									className="no-underline hover:no-underline focus:no-underline"
									onClick={ () => trackShare( 'live_viewed', surface ) }
								>
									{ __( 'View live form', 'sureforms' ) }
								</Button>
								{ onCustomize && (
									<Button
										size="sm"
										variant="link"
										className="text-text-secondary no-underline hover:no-underline"
										onClick={ () => {
											onClose();
											onCustomize();
										} }
									>
										{ __( 'Customize its look', 'sureforms' ) }
									</Button>
								) }
							</div>
						</>
					) }
				</Panel>
				<Panel
					icon={ <Code className="size-4" aria-hidden="true" /> }
					title={ __( 'Shortcode', 'sureforms' ) }
					text={ __(
						'For Elementor, other page builders and classic pages.',
						'sureforms'
					) }
				>
					<div className="flex items-center gap-2">
						<div className="min-w-0 flex-1">
							<Input
								size="sm"
								value={ formShortcode( formId ) }
								readOnly
								aria-label={ __( 'Form shortcode', 'sureforms' ) }
								className="w-full"
								onChange={ () => {} }
							/>
						</div>
						<CopyButton
							text={ formShortcode( formId ) }
							label={ __( 'Copy', 'sureforms' ) }
							onCopy={ () => trackShare( 'shortcode_copied', surface ) }
						/>
					</div>
				</Panel>
			</div>
		</>
	);

	const builderSteps = () => (
		<div className="flex flex-col gap-3">
			<ol className="m-0 flex list-decimal flex-col gap-2 pl-5">
				<li>
					<Text size={ 14 } color="primary">
						{ sprintf(
							/* translators: %s: page builder name, e.g. Elementor. */
							__(
								'In the %s tab, search the widgets for “SureForms”.',
								'sureforms'
							),
							BUILDERS[ builder ] || builder
						) }
					</Text>
				</li>
				<li>
					<Text size={ 14 } color="primary">
						{ sprintf(
							/* translators: %s: form title. */
							__( 'Drag it onto the page and choose “%s”.', 'sureforms' ),
							formTitle
						) }
					</Text>
				</li>
				<li>
					<Text size={ 14 } color="primary">
						{ __( 'Update the page to show it to visitors.', 'sureforms' ) }
					</Text>
				</li>
			</ol>
			<div className="flex flex-col gap-2 rounded-md bg-background-secondary p-3">
				<Text size={ 12 } color="secondary">
					{ __( 'Or paste the shortcode into a Shortcode widget:', 'sureforms' ) }
				</Text>
				<div className="flex items-center gap-2">
					<div className="min-w-0 flex-1">
						<Input
							size="sm"
							value={ formShortcode( formId ) }
							readOnly
							aria-label={ __( 'Form shortcode', 'sureforms' ) }
							className="w-full"
							onChange={ () => {} }
						/>
					</div>
					<CopyButton
						text={ formShortcode( formId ) }
						label={ __( 'Copy', 'sureforms' ) }
						onCopy={ () => trackShare( 'shortcode_copied', surface ) }
					/>
				</div>
			</div>
		</div>
	);

	const body = {
		choose,
		existing: () => (
			<>
				<Input
					size="md"
					placeholder={ __( 'Search pages', 'sureforms' ) }
					aria-label={ __( 'Search pages', 'sureforms' ) }
					value={ search }
					onChange={ setSearch }
				/>
				{ pageList() }
			</>
		),
		new: () => (
			<Input
				size="md"
				label={ __( 'Page title', 'sureforms' ) }
				value={ title }
				onChange={ setTitle }
			/>
		),
		builder: builderSteps,
	}[ view ];

	if ( ! root ) {
		return null;
	}

	const isForm = 'existing' === view || 'new' === view;

	return createPortal(
		<Dialog
			design="simple"
			exitOnEsc
			scrollLock
			open
			setOpen={ ( isOpen ) => ! isOpen && onClose() }
			className="z-999999"
		>
			<Dialog.Backdrop />
			<Dialog.Panel
				className={ cn(
					'gap-0',
					// Wider for the four ways side by side.
					'choose' === view && 'w-[min(640px,calc(100vw-32px))]'
				) }
			>
				<Dialog.Header>
					<div className="flex items-center justify-between gap-2">
						<div className="flex items-center gap-1">
							{ isForm && (
								<Button
									size="xs"
									variant="ghost"
									icon={ <ArrowLeft aria-hidden="true" /> }
									aria-label={ __( 'Back', 'sureforms' ) }
									onClick={ () => open( 'choose' ) }
								/>
							) }
							<Dialog.Title>{ headings[ view ][ 0 ] }</Dialog.Title>
						</div>
						<Dialog.CloseButton onClick={ onClose } />
					</div>
					<Dialog.Description>{ headings[ view ][ 1 ] }</Dialog.Description>
				</Dialog.Header>
				<Dialog.Body className="mt-3 space-y-3">
					{ body() }
					{ error && (
						<Text size={ 14 } color="error" role="alert">
							{ error }
						</Text>
					) }
				</Dialog.Body>
				<Dialog.Footer>
					{ isForm ? (
						<>
							<Button variant="outline" onClick={ () => open( 'choose' ) }>
								{ __( 'Back', 'sureforms' ) }
							</Button>
							<Button
								variant="primary"
								onClick={ submit }
								loading={ busy }
								disabled={
									busy ||
									( 'new' === view ? ! title.trim() : ! pageId )
								}
							>
								{ 'new' === view
									? __( 'Create page', 'sureforms' )
									: __( 'Add form to page', 'sureforms' ) }
							</Button>
						</>
					) : (
						<Button variant="primary" onClick={ onClose }>
							{ __( 'Done', 'sureforms' ) }
						</Button>
					) }
				</Dialog.Footer>
			</Dialog.Panel>
		</Dialog>,
		root
	);
};

export default AddToSiteDialog;
