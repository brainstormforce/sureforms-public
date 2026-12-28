import { useParams, useNavigate, useSearchParams } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { useMemo, useEffect, useState } from '@wordpress/element';
import { Button, Text } from '@bsf/force-ui';
import { cn } from '@Utils/Helpers';
import {
	useEntryDetail,
	useUpdateEntriesReadStatus,
} from '../hooks/useEntriesQuery';
import EntryDataSection from '../components/EntryDataSection';
import SubmissionInfoSection from '../components/SubmissionInfoSection';
import NotesSection from '../components/NotesSection';
import PdfFilesSection from '../components/PdfFilesSection';
import EntryLogsSection from '../components/EntryLogsSection';
import EntryDetailSkeleton from '../components/EntryDetailSkeleton';
import EntryNavigation from '../components/EntryNavigation';
import TrashEntryButton from '../components/TrashEntryButton';
import ConfirmationDialog from '@Admin/components/ConfirmationDialog';
import { ArrowLeft } from 'lucide-react';
import UpgradeTooltip from '../components/UpgradeTooltip';
import { isViewingEntry, transformEntryDetail } from '../utils/entryHelpers';
import { toEntryId } from '../api/entriesApi';

/**
 * Button to send entry details via email
 *
 * @param {Object}   props                 - Component props
 * @param {Function} props.handleSendEmail - Function to handle sending email
 * @param {boolean}  props.isDisabled      - Whether the button is disabled
 * @return {JSX.Element} SendDetailsButton component
 */
const SendDetailsButton = ( { handleSendEmail, isDisabled = true } ) => {
	// If component is available (pro version), render without tooltip
	if ( ! isDisabled ) {
		return (
			<Button variant="primary" size="md" onClick={ handleSendEmail }>
				{ __( 'Resend Email Notification', 'sureforms' ) }
			</Button>
		);
	}

	// If component is not available (free version), render with upgrade tooltip
	return (
		<UpgradeTooltip
			heading={ __( 'Unlock Resend Email Notification', 'sureforms' ) }
			content={ __(
				'With SureForms Business, you can effortlessly resend email notifications, ensuring your important updates reach their recipients with ease.',
				'sureforms'
			) }
			utmMedium="entry_resend_email_notification"
			placement="top"
		>
			<Button
				variant="primary"
				size="md"
				onClick={ handleSendEmail }
				disabled
			>
				{ __( 'Resend Email Notification', 'sureforms' ) }
			</Button>
		</UpgradeTooltip>
	);
};

/**
 * EntryDetailPage Component
 * Displays detailed view of a single entry
 */
const EntryDetailPage = () => {
	const { id: routeId } = useParams();
	// Only a positive integer reaches REST paths and the components below.
	const id = toEntryId( routeId );
	const navigate = useNavigate();
	const [ searchParams, setSearchParams ] = useSearchParams();
	const { mutate: updateReadStatusMutation } = useUpdateEntriesReadStatus();

	// State for confirmation dialog
	const [ confirmationDialog, setConfirmationDialog ] = useState( {
		open: false,
		title: '',
		description: '',
		confirmLabel: '',
		onConfirm: null,
		isLoading: false,
		destructive: true,
	} );

	// State for resend notification modal
	const [ openResendNotificationModal, setOpenResendNotificationModal ] =
		useState( false );

	// Fetch entry details
	const { data: rawEntryData, isLoading } = useEntryDetail( id );

	// Transform entry data
	const entryData = useMemo( () => {
		return transformEntryDetail( rawEntryData );
	}, [ rawEntryData ] );

	// Navigation component props (reused for mobile and desktop)
	const navigationProps = useMemo(
		() => ( {
			previousEntryId: entryData?.navigation?.previousEntryId,
			nextEntryId: entryData?.navigation?.nextEntryId,
		} ),
		[ entryData?.navigation ]
	);

	// Get ResendNotificationModal component from filter (pro feature)
	const ResendNotificationModal = applyFilters(
		'srfm-pro.entry-details.render-resend-notification-modal'
	);

	// A dialog belongs to the entry it was opened on
	useEffect( () => {
		setConfirmationDialog( ( prev ) => ( { ...prev, open: false } ) );
	}, [ id ] );

	// Mark entry as read when viewed
	useEffect( () => {
		// If entry data is not loaded yet, wait
		if ( ! entryData ) {
			return;
		}

		// Only mark as read if the entry is currently unread
		if ( entryData.status !== 'unread' ) {
			return;
		}

		updateReadStatusMutation(
			{
				entry_ids: [ id ],
				action: 'read',
				skipToast: true,
			},
			{
				onSuccess: () => {
					// setSearchParams would navigate back to this entry.
					if ( ! isViewingEntry( id ) ) {
						return;
					}

					// Remove the read query param if present
					const readParam = searchParams.get( 'read' );
					if ( readParam ) {
						searchParams.delete( 'read' );
						setSearchParams( searchParams, { replace: true } );
					}
				},
			}
		);
	}, [
		id,
		entryData,
		updateReadStatusMutation,
		searchParams,
		setSearchParams,
	] );

	const handleSendEmail = () => {
		if ( ! ResendNotificationModal ) {
			return;
		}

		setOpenResendNotificationModal( true );
	};

	/**
	 * Navigate back to previous page or fallback to root
	 */
	const handleBackClick = () => {
		// Check if there's history to go back to
		if ( window.history.state && window.history.state.idx > 0 ) {
			navigate( -1 );
		} else {
			navigate( '/' );
		}
	};

	/**
	 * Handler function for triggering confirmation dialogs from child components
	 *
	 * @param {Object}   config              - Configuration object
	 * @param {string}   config.title        - Dialog title
	 * @param {string}   config.description  - Dialog description
	 * @param {string}   config.confirmLabel - Confirm button label
	 * @param {Function} config.onConfirm    - Function to call on confirm
	 * @param {boolean}  config.isLoading    - Whether action is loading
	 * @param {boolean}  config.destructive  - Whether action is destructive
	 */
	const handleConfirmation = ( config ) => {
		setConfirmationDialog( {
			open: true,
			title: config.title,
			description: config.description,
			confirmLabel: config.confirmLabel,
			onConfirm: async () => {
				try {
					await config.onConfirm();
					// Close the dialog after successful action
					setConfirmationDialog( ( prev ) => ( {
						...prev,
						open: false,
					} ) );
				} catch ( error ) {
					// Keep dialog open if there's an error
					console.error( 'Confirmation action failed:', error );
				}
			},
			isLoading: config.isLoading || false,
			destructive: config.destructive !== false, // Default to true
		} );
	};

	if ( isLoading ) {
		return <EntryDetailSkeleton />;
	}

	return (
		<>
			<div
				className={ cn(
					'px-8 pb-8 bg-background-secondary min-h-screen space-y-6',
					! window.srfm_admin?.notices?.length && 'pt-8'
				) }
			>
				{ /* Header */ }
				<div className="flex flex-wrap items-center justify-between gap-3 mx-auto max-w-[1500px]">
					<div className="flex items-center gap-3">
						<Button
							onClick={ handleBackClick }
							variant="ghost"
							size="md"
							className="p-1"
							icon={ <ArrowLeft /> }
						/>
						<Text size={ 24 } color="primary" weight={ 600 }>
							{ sprintf(
								// translators: %s is the entry ID
								__( 'Entry #%s', 'sureforms' ),
								id ?? ''
							) }
						</Text>
					</div>
					<div className="flex flex-wrap items-center gap-2">
						{ applyFilters(
							'srfm.entryDetail.extraNavActions',
							null,
							{ formId: entryData?.formId, entryId: id }
						) }
						<TrashEntryButton
							entry={ entryData }
							onConfirmation={ handleConfirmation }
							onBack={ handleBackClick }
						/>
						<EntryNavigation { ...navigationProps } />
					</div>
				</div>
				<div className="mx-auto max-w-[1500px]">
					<div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
						{ /* Left Column */ }
						<div className="lg:col-span-2 space-y-6">
							<EntryDataSection entryData={ entryData } />
							<SubmissionInfoSection entryData={ entryData } />
						</div>

						{ /* Right Column */ }
						<div className="space-y-4">
							<NotesSection
								key={ id }
								entryId={ id }
								onConfirmation={ handleConfirmation }
							/>
							<PdfFilesSection pdfLinks={ entryData?.pdfLinks } />
							<EntryLogsSection
								entryId={ id }
								onConfirmation={ handleConfirmation }
							/>
							{ /* Action buttons */ }
							<div className="ml-0.5 flex flex-wrap items-center gap-3">
								<SendDetailsButton
									handleSendEmail={ handleSendEmail }
									isDisabled={ ! ResendNotificationModal }
								/>
								{ applyFilters(
									'srfm.entryDetail.extraActions',
									null,
									{
										entryId: id,
										formId: entryData?.formId,
									}
								) }
							</div>
						</div>
					</div>
				</div>
			</div>

			<ConfirmationDialog
				isOpen={ confirmationDialog.open }
				onCancel={ () =>
					setConfirmationDialog( ( prev ) => ( {
						...prev,
						open: false,
					} ) )
				}
				onConfirm={ confirmationDialog.onConfirm }
				title={ confirmationDialog.title }
				description={ confirmationDialog.description }
				confirmButtonText={ confirmationDialog.confirmLabel }
				destructiveConfirmButton={ confirmationDialog.destructive }
			/>

			{ /* Render ResendNotificationModal if available */ }
			{ !! ResendNotificationModal && entryData?.formId && (
				<ResendNotificationModal
					open={ openResendNotificationModal }
					setOpen={ setOpenResendNotificationModal }
					entryIds={ [ id ] }
					formId={ entryData.formId }
				/>
			) }
		</>
	);
};

export default EntryDetailPage;
