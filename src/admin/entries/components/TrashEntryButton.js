import { __ } from '@wordpress/i18n';
import { Trash } from 'lucide-react';
import { Button } from '@bsf/force-ui';
import { useNavigate } from 'react-router-dom';
import { useTrashEntries } from '../hooks/useEntriesQuery';
import { isViewingEntry } from '../utils/entryHelpers';

/**
 * Moves the entry being viewed to trash, then opens the next one to read.
 * Hidden for trashed entries; those are restored or deleted from the list.
 *
 * @since 2.14.8
 *
 * @param {Object}      props
 * @param {Object|null} props.entry          - Entry data from transformEntryDetail
 * @param {Function}    props.onConfirmation - Opens the page's confirmation dialog
 * @param {Function}    props.onBack         - Leaves the page when no other entry is left
 * @return {JSX.Element|null} TrashEntryButton component
 */
const TrashEntryButton = ( { entry, onConfirmation, onBack } ) => {
	const navigate = useNavigate();
	const { mutateAsync: trashEntries } = useTrashEntries();

	if ( ! entry?.id || entry.status === 'trash' ) {
		return null;
	}

	const handleTrash = async () => {
		await trashEntries( { entry_ids: [ entry.id ], action: 'trash' } );

		// The dialog can be dismissed mid-request; don't move a user who left.
		if ( ! isViewingEntry( entry.id ) ) {
			return;
		}

		// The list is newest first, so reading down it means the older entry.
		const { previousEntryId, nextEntryId } = entry.navigation;
		const entryToOpen = previousEntryId || nextEntryId;
		if ( entryToOpen ) {
			navigate( `/entry/${ entryToOpen }`, { replace: true } );
		} else {
			onBack();
		}
	};

	const handleClick = () => {
		// Repeated confirm clicks share one request; a failed one can be retried.
		let request = null;
		const confirmOnce = () => {
			request =
				request ||
				handleTrash().catch( ( error ) => {
					request = null;
					throw error;
				} );
			return request;
		};

		onConfirmation( {
			title: __( 'Move entry to trash?', 'sureforms' ),
			description: __(
				'This entry will be moved to trash and can be restored later.',
				'sureforms'
			),
			confirmLabel: __( 'Move to Trash', 'sureforms' ),
			onConfirm: confirmOnce,
		} );
	};

	return (
		<Button
			variant="outline"
			size="sm"
			icon={ <Trash className="w-4 h-4" /> }
			iconPosition="left"
			onClick={ handleClick }
			destructive
		>
			{ __( 'Move to Trash', 'sureforms' ) }
		</Button>
	);
};

export default TrashEntryButton;
