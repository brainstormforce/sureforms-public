import { __ } from '@wordpress/i18n';
import { createPortal, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { Button, Dialog, Input, Loader, RadioButton, Text } from '@bsf/force-ui';
import { Search } from 'lucide-react';
import { openInNewTab, useDialogRoot } from './utils';

/**
 * Put a form on a page: a new draft page with the form in it, or an existing
 * page opened with the form added at the end (saved only when the owner
 * updates it). Either way the page opens in a new tab, so the owner keeps
 * their place here.
 *
 * @param {Object}   props           Props.
 * @param {string}   props.mode      new or existing.
 * @param {number}   props.formId    Form ID.
 * @param {string}   props.formTitle Form title, the new page's default title.
 * @param {string}   props.surface   editor or dashboard, for tracking.
 * @param {Function} props.onClose   Called when the dialog closes.
 * @param {Function} props.onAdded   Called with { page_id, edit_url }.
 */
const AddToPageDialog = ( {
	mode,
	formId,
	formTitle,
	surface,
	onClose,
	onAdded = () => {},
} ) => {
	const root = useDialogRoot();
	const isNew = 'new' === mode;
	const [ title, setTitle ] = useState( formTitle || '' );
	const [ search, setSearch ] = useState( '' );
	// null while the first list loads.
	const [ pages, setPages ] = useState( null );
	const [ pageId, setPageId ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	// Pages matching the search, newest first. Waits a moment after typing.
	useEffect( () => {
		if ( isNew ) {
			return;
		}
		const timer = setTimeout( () => {
			apiFetch( {
				path: addQueryArgs( '/wp/v2/pages', {
					search,
					per_page: 20,
					status: 'publish,draft,private',
					orderby: 'modified',
					_fields: 'id,title,status',
				} ),
			} )
				.then( ( res ) => setPages( Array.isArray( res ) ? res : [] ) )
				.catch( () => setPages( [] ) );
		}, 250 );
		return () => clearTimeout( timer );
	}, [ isNew, search ] );

	const submit = () => {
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
				onAdded( res );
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

	const statusLabel = {
		draft: __( 'Draft', 'sureforms' ),
		private: __( 'Private', 'sureforms' ),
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
		return (
			<div className="max-h-64 overflow-y-auto p-px">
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
									page.title?.rendered ||
									__( '(no title)', 'sureforms' ),
								description: statusLabel[ page.status ] || '',
							} }
						/>
					) ) }
				</RadioButton.Group>
			</div>
		);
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
			<Dialog.Panel className="max-w-md gap-0">
				<Dialog.Header>
					<div className="flex items-center justify-between">
						<Dialog.Title>
							{ isNew
								? __( 'Add to a new page', 'sureforms' )
								: __( 'Add to an existing page', 'sureforms' ) }
						</Dialog.Title>
						<Dialog.CloseButton onClick={ onClose } />
					</div>
					<Dialog.Description>
						{ isNew
							? __(
								'We create a draft page with your form on it and open it in a new tab. Publish the page when it is ready.',
								'sureforms'
							  )
							: __(
								'The page opens in a new tab with your form added at the end. Nothing changes for visitors until you update the page.',
								'sureforms'
							  ) }
					</Dialog.Description>
				</Dialog.Header>
				<Dialog.Body className="mt-3 space-y-3">
					{ isNew ? (
						<Input
							size="md"
							label={ __( 'Page title', 'sureforms' ) }
							value={ title }
							onChange={ setTitle }
						/>
					) : (
						<>
							<Input
								size="md"
								prefix={ <Search aria-hidden="true" /> }
								placeholder={ __( 'Search pages', 'sureforms' ) }
								aria-label={ __( 'Search pages', 'sureforms' ) }
								value={ search }
								onChange={ setSearch }
							/>
							{ pageList() }
						</>
					) }
					{ error && (
						<Text size={ 14 } color="error" role="alert">
							{ error }
						</Text>
					) }
				</Dialog.Body>
				<Dialog.Footer>
					<Button variant="outline" onClick={ onClose }>
						{ __( 'Cancel', 'sureforms' ) }
					</Button>
					<Button
						variant="primary"
						onClick={ submit }
						loading={ busy }
						disabled={
							busy || ( isNew ? ! title.trim() : ! pageId )
						}
					>
						{ isNew
							? __( 'Create page', 'sureforms' )
							: __( 'Add form to page', 'sureforms' ) }
					</Button>
				</Dialog.Footer>
			</Dialog.Panel>
		</Dialog>,
		root
	);
};

export default AddToPageDialog;
