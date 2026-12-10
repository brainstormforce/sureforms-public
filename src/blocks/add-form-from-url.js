import { createBlock } from '@wordpress/blocks';
import { dispatch, select, subscribe } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

// Set by "Add to an existing page" after publishing a form
// (Get_Started::ADD_FORM_PARAM). Read now, before the editor rewrites the
// address and drops parameters it does not know.
const PARAM = 'srfm_add_form';
const formId = parseInt(
	new URLSearchParams( window.location.search ).get( PARAM ),
	10
);

/**
 * Adds the form to the end of the page that opened with it, unsaved, so
 * nothing changes on a live page until the owner updates it. A page that
 * already has the form is left as it is.
 */
const addFormFromUrl = () => {
	if ( ! formId ) {
		return;
	}

	// A reload must not add it twice.
	const url = new URL( window.location.href );
	url.searchParams.delete( PARAM );
	window.history.replaceState( window.history.state, '', url.toString() );

	const unsubscribe = subscribe( () => {
		const editor = select( 'core/editor' );
		if ( ! editor?.__unstableIsEditorReady?.() ) {
			return;
		}
		// The editor's own blocks, which the block list is filled from: a block
		// put straight into the list is replaced when the list first loads.
		// Never before the page's content is in them, or it would be lost.
		const blocks = editor.getEditorBlocks();
		if (
			! blocks.length &&
			String( editor.getCurrentPostAttribute( 'content' ) || '' ).trim()
		) {
			return;
		}
		unsubscribe();
		const hasForm = ( list ) =>
			list.some(
				( block ) =>
					( 'srfm/form' === block.name &&
						Number( block.attributes?.id ) === formId ) ||
					hasForm( block.innerBlocks || [] )
			);
		const { createSuccessNotice } = dispatch( 'core/notices' );

		if ( hasForm( blocks ) ) {
			createSuccessNotice(
				__( 'This page already shows your form.', 'sureforms' ),
				{ type: 'snackbar' }
			);
			return;
		}

		// An edit like any other: the page needs updating before visitors see it.
		const block = createBlock( 'srfm/form', { id: formId } );
		dispatch( 'core/editor' ).resetEditorBlocks( [ ...blocks, block ] );
		// Selected once the list has it, so the editor scrolls to it.
		setTimeout(
			() => dispatch( 'core/block-editor' ).selectBlock( block.clientId ),
			300
		);
		createSuccessNotice(
			__(
				'Your form was added at the end of this page. Update the page to show it to visitors.',
				'sureforms'
			),
			{ type: 'snackbar' }
		);
	} );
};

addFormFromUrl();
