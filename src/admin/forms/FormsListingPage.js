import { __, _n, sprintf } from '@wordpress/i18n';
import { useMemo, useState, useCallback, useEffect } from '@wordpress/element';
import { Container, toast } from '@bsf/force-ui';
import { useQueryClient } from '@tanstack/react-query';
import { exportForms } from './utils';
import Header from '../components/Header';
import FormsHeader from './components/FormsHeader';
import FormsTable from './components/FormsTable';
import EmptyState from './components/EmptyState';
import MigrationBanner from './components/MigrationBanner';
import ConfirmationDialog from '@Admin/components/ConfirmationDialog';
import AdminNotice from '@Admin/components/AdminNotice';
import { cn } from '@Utils/Helpers';
import {
	useForms,
	useBulkFormsAction,
	useDuplicateForm,
	formsKeys,
} from './hooks/useFormsQuery';
import { useFormsFilters } from './hooks/useFormsFilters';
import { useFormsSort } from './hooks/useFormsSort';
import { useFormsPagination } from './hooks/useFormsPagination';

const FormsListingPage = () => {
	// React Query client for cache invalidation
	const queryClient = useQueryClient();

	// URL-based state management
	const {
		statusFilter,
		setStatusFilter,
		searchQuery,
		setSearchQuery,
		dateRange,
		setDateRange,
		resetFilters: resetUrlFilters,
	} = useFormsFilters();

	const { sortBy, sortOrder, handleSort, getSortDirection, resetSort } =
		useFormsSort();

	const { currentPage, perPage, setCurrentPage, setPerPage } =
		useFormsPagination();

	// Local state management
	const [ selectedForms, setSelectedForms ] = useState( [] );

	// Dialog state
	const [ confirmDialog, setConfirmDialog ] = useState( {
		open: false,
		title: '',
		description: '',
		action: null,
		confirmButtonText: null,
		destructive: true,
		requireConfirmation: false,
	} );

	// Query parameters for API
	const queryParams = useMemo(
		() => ( {
			page: currentPage,
			...( perPage && { per_page: perPage } ),
			status: statusFilter,
			orderby: sortBy,
			order: sortOrder,
			...( searchQuery && { search: searchQuery } ),
			...( dateRange.from && {
				after: new Date( dateRange.from ).toISOString(),
			} ),
			...( dateRange.to && {
				before: new Date( dateRange.to ).toISOString(),
			} ),
		} ),
		[
			statusFilter,
			searchQuery,
			dateRange,
			sortBy,
			sortOrder,
			currentPage,
			perPage,
		]
	);

	// Fetch forms using React Query
	const {
		data: formsData,
		isLoading,
		isError,
		error,
	} = useForms( queryParams );

	// Extract data from API response
	const forms = formsData?.forms || [];

	// The selected forms each status change applies to: Switch to Draft takes
	// published forms, Publish takes the rest (drafts, pending, private).
	const selectedPublishedIds = forms
		.filter(
			( form ) =>
				selectedForms.includes( form.id ) && form.status === 'publish'
		)
		.map( ( form ) => form.id );
	const selectedUnpublishedIds = forms
		.filter(
			( form ) =>
				selectedForms.includes( form.id ) &&
				form.status !== 'publish' &&
				form.status !== 'trash'
		)
		.map( ( form ) => form.id );
	// Server-evaluated per request, so the columns and the rows always agree.
	const viewColumnsEnabled = Boolean( formsData?.views_enabled );

	// Whether the server actually ordered by the requested metric. It falls back to
	// date order both when the feature is switched off and when the site is past the
	// metric-sort ceiling (>500 forms) — in either case the header would otherwise
	// keep an active sort arrow on a column whose order was silently ignored, which
	// reads as a broken sort. Reset the sort once we know it was not applied.
	const metricSortApplied = Boolean( formsData?.metric_sort_applied );
	useEffect( () => {
		if (
			! isLoading &&
			formsData &&
			[ 'views', 'conversion_rate' ].includes( sortBy ) &&
			! metricSortApplied
		) {
			resetSort();
		}
	}, [ isLoading, formsData, metricSortApplied, sortBy, resetSort ] );
	const paginationData = {
		total: formsData?.total || 0,
		totalPages: Math.max( 1, formsData?.total_pages || 0 ),
		currentPage: formsData?.current_page || currentPage,
		perPage: formsData?.per_page || perPage,
	};

	// Handle pagination validation and redirect when needed
	useEffect( () => {
		if ( ! isLoading && formsData ) {
			const apiTotalPages = formsData.total_pages || 0;

			// Validate URL-based page parameter
			// If current page exceeds available pages, redirect to last valid page
			if ( currentPage > apiTotalPages && apiTotalPages > 0 ) {
				setCurrentPage( apiTotalPages );
				return;
			}

			// Handle case when all forms on current page are deleted
			// Only redirect if:
			// 1. Current page > 1 (don't redirect from page 1)
			// 2. No forms on current page
			// 3. Total pages from API is less than current page
			if (
				currentPage > 1 &&
				forms.length === 0 &&
				apiTotalPages < currentPage
			) {
				const targetPage = Math.max( 1, apiTotalPages );
				setCurrentPage( targetPage );
			}
		}
	}, [ isLoading, currentPage, forms.length, formsData, setCurrentPage ] );

	// Check for trash forms when "All Forms" is empty to detect if all forms are trashed
	const trashQueryParams = useMemo(
		() => ( {
			page: 1,
			per_page: 1, // Just need to check if any exist
			status: 'trash',
		} ),
		[]
	);

	const { data: trashData, isLoading: isTrashLoading } = useForms(
		trashQueryParams,
		{
			enabled:
				statusFilter === 'any' &&
				forms.length === 0 &&
				! isLoading &&
				! searchQuery.trim() &&
				! dateRange.from &&
				! dateRange.to,
		}
	);

	// Mutations
	const { mutate: bulkActionMutation } = useBulkFormsAction();
	const { mutateAsync: duplicateFormMutation } = useDuplicateForm();

	// Event handlers
	const handleSearch = ( searchTerm ) => {
		setSearchQuery( searchTerm );
		setCurrentPage( 1 );
	};

	const handleStatusFilter = ( status ) => {
		setStatusFilter( status );
		setCurrentPage( 1 );
	};

	const handleDateChange = ( dates ) => {
		setDateRange( dates );
		setCurrentPage( 1 );
	};

	const handleBulkExport = async () => {
		if ( selectedForms.length === 0 ) {
			return;
		}

		try {
			await exportForms( selectedForms );
			// Clear selected forms after successful export
			setSelectedForms( [] );
		} catch ( err ) {
			console.error( 'Bulk export error:', err );
		}
	};

	// Handle import success
	const handleImportSuccess = ( response ) => {
		if ( response.success ) {
			// Show success toast message
			const count = response.imported_count || 1;
			const message = sprintf(
				/* translators: %d: number of imported forms */
				_n(
					'%d form imported successfully.',
					'%d forms imported successfully.',
					count,
					'sureforms'
				),
				count
			);
			toast.success( message );

			// Invalidate cache to refresh the table
			queryClient.invalidateQueries( { queryKey: formsKeys.lists() } );
		}
	};

	// Pagination handlers
	const handlePageChange = ( page ) => {
		setCurrentPage( page );
	};

	const handlePerPageChange = ( perPageValue ) => {
		setPerPage( perPageValue );
	};

	const nextPage = useCallback( ( totalPages ) => {
		setCurrentPage( ( prev ) => Math.min( totalPages, prev + 1 ) );
	}, [] );

	const previousPage = useCallback( () => {
		setCurrentPage( ( prev ) => Math.max( 1, prev - 1 ) );
	}, [] );

	// Selection handlers
	const handleToggleAll = ( checked ) => {
		setSelectedForms( checked ? forms.map( ( form ) => form.id ) : [] );
	};

	const handleRowSelection = ( selected, item ) => {
		setSelectedForms( ( prev ) =>
			selected
				? [ ...prev, item.id ]
				: prev.filter( ( id ) => id !== item.id )
		);
	};

	// Bulk action handlers
	const handleBulkAction = ( action, formIds ) => {
		bulkActionMutation(
			{ action, form_ids: formIds },
			{
				onSuccess: () => {
					setSelectedForms( [] );
				},
			}
		);
	};

	const handleBulkTrash = () => {
		setConfirmDialog( {
			open: true,
			title: _n(
				'Move form to trash?',
				'Move forms to trash?',
				selectedForms.length,
				'sureforms'
			),
			description: sprintf(
				/* translators: %d: number of forms */
				_n(
					'%d form will be moved to trash and can be restored later.',
					'%d forms will be moved to trash and can be restored later.',
					selectedForms.length,
					'sureforms'
				),
				selectedForms.length
			),
			action: async () => {
				await new Promise( ( resolve ) => {
					handleBulkAction( 'trash', selectedForms );
					resolve();
				} );
				setConfirmDialog( ( prev ) => ( { ...prev, open: false } ) );
			},
			confirmButtonText: __( 'Move to Trash', 'sureforms' ),
			destructive: true,
			requireConfirmation: false,
		} );
	};

	const handleBulkRestore = () => {
		setConfirmDialog( {
			open: true,
			title: _n(
				'Restore Form',
				'Restore Forms',
				selectedForms.length,
				'sureforms'
			),
			description: sprintf(
				/* translators: %d: number of forms */
				_n(
					'%d form will be restored from trash.',
					'%d forms will be restored from trash.',
					selectedForms.length,
					'sureforms'
				),
				selectedForms.length
			),
			action: async () => {
				await new Promise( ( resolve ) => {
					handleBulkAction( 'restore', selectedForms );
					resolve();
				} );
				setConfirmDialog( ( prev ) => ( { ...prev, open: false } ) );
			},
			confirmButtonText: __( 'Restore', 'sureforms' ),
			destructive: false,
			requireConfirmation: false,
		} );
	};

	const handleBulkDelete = () => {
		setConfirmDialog( {
			open: true,
			title: _n(
				'Delete Form',
				'Delete Forms',
				selectedForms.length,
				'sureforms'
			),
			description: sprintf(
				/* translators: %d: number of forms */
				_n(
					'Are you sure you want to permanently delete %d form? This action cannot be undone.',
					'Are you sure you want to permanently delete %d forms? This action cannot be undone.',
					selectedForms.length,
					'sureforms'
				),
				selectedForms.length
			),
			action: async () => {
				await new Promise( ( resolve ) => {
					handleBulkAction( 'delete', selectedForms );
					resolve();
				} );
				setConfirmDialog( ( prev ) => ( { ...prev, open: false } ) );
			},
			confirmButtonText: __( 'Delete Permanently', 'sureforms' ),
			destructive: true,
			requireConfirmation: true,
		} );
	};

	const handleBulkDraft = () => {
		setConfirmDialog( {
			open: true,
			title: _n(
				'Switch form to draft?',
				'Switch forms to draft?',
				selectedPublishedIds.length,
				'sureforms'
			),
			description: sprintf(
				/* translators: %d: number of forms */
				_n(
					'%d form will be switched to draft and will no longer be publicly accessible.',
					'%d forms will be switched to draft and will no longer be publicly accessible.',
					selectedPublishedIds.length,
					'sureforms'
				),
				selectedPublishedIds.length
			),
			action: async () => {
				await new Promise( ( resolve ) => {
					handleBulkAction( 'draft', selectedPublishedIds );
					resolve();
				} );
				setConfirmDialog( ( prev ) => ( { ...prev, open: false } ) );
			},
			confirmButtonText: __( 'Switch to Draft', 'sureforms' ),
			destructive: false,
			requireConfirmation: false,
		} );
	};

	const handleBulkPublish = () => {
		handleBulkAction( 'publish', selectedUnpublishedIds );
	};

	// Individual form actions
	const handleFormEdit = ( form ) => {
		window.location.href = form.edit_url;
	};

	const handleFormTrash = ( form ) => {
		setConfirmDialog( {
			open: true,
			title: __( 'Move form to trash?', 'sureforms' ),
			description: __(
				'This form will be moved to trash and can be restored later.',
				'sureforms'
			),
			action: async () => {
				await new Promise( ( resolve ) => {
					handleBulkAction( 'trash', [ form.id ] );
					resolve();
				} );
				setConfirmDialog( ( prev ) => ( { ...prev, open: false } ) );
			},
			confirmButtonText: __( 'Move to Trash', 'sureforms' ),
			destructive: true,
			requireConfirmation: false,
		} );
	};

	const handleFormDraft = ( form ) => {
		setConfirmDialog( {
			open: true,
			title: __( 'Switch form to draft?', 'sureforms' ),
			description: __(
				'This form will be switched to draft and will no longer be publicly accessible.',
				'sureforms'
			),
			action: async () => {
				await new Promise( ( resolve ) => {
					handleBulkAction( 'draft', [ form.id ] );
					resolve();
				} );
				setConfirmDialog( ( prev ) => ( { ...prev, open: false } ) );
			},
			confirmButtonText: __( 'Switch to Draft', 'sureforms' ),
			destructive: false,
			requireConfirmation: false,
		} );
	};

	const handleFormPublish = ( form ) => {
		handleBulkAction( 'publish', [ form.id ] );
	};

	const handleFormRestore = ( form ) => {
		handleBulkAction( 'restore', [ form.id ] );
	};

	const handleFormDelete = ( form ) => {
		setConfirmDialog( {
			open: true,
			title: __( 'Delete form?', 'sureforms' ),
			description: __(
				'Are you sure you want to permanently delete this form? This action cannot be undone.',
				'sureforms'
			),
			action: async () => {
				await new Promise( ( resolve ) => {
					handleBulkAction( 'delete', [ form.id ] );
					resolve();
				} );
				setConfirmDialog( ( prev ) => ( { ...prev, open: false } ) );
			},
			confirmButtonText: __( 'Delete Permanently', 'sureforms' ),
			destructive: true,
			requireConfirmation: true,
		} );
	};

	const handleFormDuplicate = ( form ) => {
		setConfirmDialog( {
			open: true,
			title: __( 'Duplicate form?', 'sureforms' ),
			description: sprintf(
				/* translators: %s: form title */
				__(
					'This will create a copy of "%s" with all its settings.',
					'sureforms'
				),
				form.title || __( '(no title)', 'sureforms' )
			),
			action: async () => {
				try {
					await duplicateFormMutation( form.id );
					setConfirmDialog( ( prev ) => ( {
						...prev,
						open: false,
					} ) );
				} catch ( err ) {
					setConfirmDialog( ( prev ) => ( {
						...prev,
						open: false,
					} ) );
				}
			},
			confirmButtonText: __( 'Duplicate', 'sureforms' ),
			destructive: false,
			requireConfirmation: false,
		} );
	};

	const handleClearFilters = () => {
		resetUrlFilters();
		setCurrentPage( 1 );
	};

	// Computed values
	const hasActiveFilters = useMemo( () => {
		return (
			( statusFilter !== '' && statusFilter !== 'any' ) ||
			searchQuery.trim() !== '' ||
			dateRange.from ||
			dateRange.to
		);
	}, [ statusFilter, searchQuery, dateRange ] );

	// Check if there are any forms in trash
	const hasTrashForms = trashData?.total > 0;

	// Only show initial empty state when truly no forms exist anywhere
	const shouldShowInitialEmptyState = useMemo( () => {
		return (
			forms.length === 0 &&
			statusFilter === 'any' &&
			! searchQuery.trim() &&
			! dateRange.from &&
			! dateRange.to &&
			! isLoading &&
			! isTrashLoading &&
			! hasTrashForms // Only show initial state if no trash forms exist
		);
	}, [
		forms.length,
		statusFilter,
		searchQuery,
		dateRange,
		isLoading,
		isTrashLoading,
		hasTrashForms,
	] );

	// Show filtered empty state when filters are active but no results
	const shouldShowFilteredEmptyState = useMemo( () => {
		return hasActiveFilters && forms.length === 0 && ! isLoading;
	}, [ hasActiveFilters, forms.length, isLoading ] );

	const isIndeterminate =
		selectedForms.length > 0 && selectedForms.length < forms.length;

	// Error state
	if ( isError && forms.length === 0 ) {
		return (
			<Container className="p-6 bg-background-secondary rounded-lg">
				<FormsHeader />
				<div className="mt-6 text-text-error">
					{ __( 'Error loading forms', 'sureforms' ) }
					{ error?.message && `: ${ error.message }` }
				</div>
			</Container>
		);
	}

	return (
		<Container className="h-full" direction="column" gap={ 0 }>
			{ /* Header */ }
			<Header />

			<Container.Item className="px-5 pb-8 xl:px-8 w-full bg-background-secondary">
				{ /* Admin Notices - only render if notices exist */ }
				{ window.srfm_admin?.notices?.length > 0 && (
					<div className="py-4">
						<AdminNotice currentPage="sureforms_forms" />
					</div>
				) }
				<Container
					className={ cn(
						! window.srfm_admin?.notices?.length && 'pt-5 xl:pt-8'
					) }
					direction="column"
					gap="2xl"
				>
					{ /* Surface the migrator for switchers who completed
					     onboarding before this feature shipped, or who
					     skipped the dedicated step. Self-hides when
					     dismissed, when no sources are detected, or when
					     onboarding hasn't finished yet (the onboarding
					     step covers that audience). */ }
					<MigrationBanner />

					{ /* Content */ }
					{ shouldShowInitialEmptyState ? (
						<div className="bg-background-secondary rounded-lg shadow-sm border-0.5 border-solid border-border-subtle">
							<EmptyState
								onImportSuccess={ handleImportSuccess }
							/>
						</div>
					) : (
						<Container
							direction="column"
							className="w-full rounded-xl bg-background-primary border-0.5 border-solid border-border-subtle shadow-sm-blur-2 p-4 gap-2"
						>
							<Container.Item className="p-1">
								<FormsHeader
									searchQuery={ searchQuery }
									onSearchChange={ handleSearch }
									selectedForms={ selectedForms }
									onBulkTrash={ handleBulkTrash }
									onBulkDelete={ handleBulkDelete }
									onBulkExport={ handleBulkExport }
									onBulkRestore={ handleBulkRestore }
									onBulkDraft={ handleBulkDraft }
									onBulkPublish={ handleBulkPublish }
									canBulkDraft={
										selectedPublishedIds.length > 0
									}
									canBulkPublish={
										selectedUnpublishedIds.length > 0
									}
									onImportSuccess={ handleImportSuccess }
									statusFilter={ statusFilter }
									onStatusFilterChange={ handleStatusFilter }
									selectedDates={ dateRange }
									onDateChange={ handleDateChange }
									hasActiveFilters={ hasActiveFilters }
									onClearFilters={ handleClearFilters }
								/>
							</Container.Item>

							<Container.Item className="border-t border-border-subtle">
								{ shouldShowFilteredEmptyState ? (
									<EmptyState
										hasActiveFilters={ true }
										onClearFilters={ handleClearFilters }
										onImportSuccess={ handleImportSuccess }
									/>
								) : (
									<FormsTable
										data={ forms }
										showViewColumns={
											viewColumnsEnabled
										}
										selectedItems={ selectedForms }
										onToggleAll={ handleToggleAll }
										onChangeRowSelection={
											handleRowSelection
										}
										indeterminate={ isIndeterminate }
										onEdit={ handleFormEdit }
										onTrash={ handleFormTrash }
										onRestore={ handleFormRestore }
										onDraft={ handleFormDraft }
										onPublish={ handleFormPublish }
										onDelete={ handleFormDelete }
										onDuplicate={ handleFormDuplicate }
										isLoading={ isLoading }
										onSort={ handleSort }
										getSortDirection={ getSortDirection }
										paginationProps={ {
											currentPage:
												paginationData.currentPage,
											totalPages:
												paginationData.totalPages,
											perPage: paginationData.perPage,
											onPageChange: handlePageChange,
											onPerPageChange:
												handlePerPageChange,
											onNextPage: () =>
												nextPage(
													paginationData.totalPages
												),
											onPreviousPage: previousPage,
										} }
									/>
								) }
							</Container.Item>
						</Container>
					) }
				</Container>
			</Container.Item>

			<ConfirmationDialog
				isOpen={ confirmDialog.open }
				onCancel={ () =>
					setConfirmDialog( ( prev ) => ( { ...prev, open: false } ) )
				}
				title={ confirmDialog.title }
				description={ confirmDialog.description }
				onConfirm={ confirmDialog.action }
				confirmButtonText={
					confirmDialog.confirmButtonText ||
					__( 'Confirm', 'sureforms' )
				}
				cancelButtonText={ __( 'Cancel', 'sureforms' ) }
				destructiveConfirmButton={ confirmDialog.destructive !== false }
				requireConfirmation={
					confirmDialog.requireConfirmation || false
				}
			/>
		</Container>
	);
};

export default FormsListingPage;
