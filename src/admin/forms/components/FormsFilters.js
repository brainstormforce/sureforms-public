import { __ } from '@wordpress/i18n';
import { useRef, useEffect, useMemo, useState } from '@wordpress/element';
import {
	Trash,
	Import,
	ArchiveRestore,
	Search,
	X,
	RotateCcw,
	FilePen,
	Send,
} from 'lucide-react';
import { Input, Button, Container, Select } from '@bsf/force-ui';
import DatePicker from '@Admin/components/DatePicker';
import ImportForm from './ImportForm';

// FormsFilters Component - Displays all filters: status dropdown, date picker, search, and import button
// Shows bulk actions when forms are selected
const FormsFilters = ( {
	searchQuery,
	onSearchChange,
	selectedForms = [],
	onBulkTrash,
	onBulkExport,
	onBulkRestore,
	onBulkDelete,
	onBulkDraft,
	onBulkPublish,
	canBulkDraft,
	canBulkPublish = false,
	statusFilter,
	onStatusFilterChange,
	selectedDates = { from: null, to: null },
	onDateChange,
	onImportSuccess,
	onClearFilters,
	hasActiveFilters = false,
} ) => {
	const searchInputRef = useRef( null );
	const [ isImportDialogOpen, setIsImportDialogOpen ] = useState( false );
	const [ localSearchValue, setLocalSearchValue ] = useState( searchQuery );

	// Check if any forms are selected
	const hasSelectedForms = useMemo(
		() => selectedForms.length > 0,
		[ selectedForms ]
	);

	// Offer each status change only when it applies to a selected form: Switch
	// to Draft for published ones, Publish for drafts.
	const showBulkDraft =
		statusFilter !== 'trash' && ( canBulkDraft ?? statusFilter !== 'draft' );
	const showBulkPublish =
		statusFilter !== 'trash' && canBulkPublish && Boolean( onBulkPublish );

	useEffect( () => {
		setLocalSearchValue( searchQuery );
	}, [ searchQuery ] );

	// Handle search functionality
	const handleSearchChange = ( value ) => {
		setLocalSearchValue( value );
	};

	const handleSearchKeyDown = ( event ) => {
		if ( event.key === 'Enter' ) {
			event.preventDefault();
			onSearchChange( localSearchValue );
		}
	};

	const handleImportForm = () => {
		setIsImportDialogOpen( true );
	};

	// Handle import success
	const handleImportSuccess = ( response ) => {
		onImportSuccess?.( response );
		setIsImportDialogOpen( false );
	};

	// Status options
	const statusOptions = [
		{
			key: 'any',
			label: __( 'All Forms', 'sureforms' ),
		},
		{
			key: 'publish',
			label: __( 'Published', 'sureforms' ),
		},
		{
			key: 'draft',
			label: __( 'Drafts', 'sureforms' ),
		},
		{
			key: 'trash',
			label: __( 'Trash', 'sureforms' ),
		},
	];

	const getStatusLabel = ( key ) => {
		const option = statusOptions.find( ( opt ) => opt.key === key );
		return option ? option.label : __( 'All Forms', 'sureforms' );
	};

	// Handle date picker
	const handleDateApply = ( dates ) => {
		const { from, to } = dates;

		if ( from && to ) {
			const fromDate = new Date( from );
			const toDate = new Date( to );

			if ( fromDate > toDate ) {
				onDateChange( { from: to, to: from } );
			} else {
				onDateChange( dates );
			}
		} else if ( from && ! to ) {
			onDateChange( { from, to: from } );
		} else {
			onDateChange( { from: null, to: null } );
		}
	};

	// Render bulk actions when forms are selected
	if ( hasSelectedForms ) {
		return (
			<Container direction="row" align="center" className="gap-3">
				{ statusFilter === 'trash' && (
					<Container.Item>
						<Button
							variant="outline"
							size="sm"
							icon={ <RotateCcw className="w-4 h-4" /> }
							iconPosition="left"
							onClick={ onBulkRestore }
						>
							{ __( 'Restore', 'sureforms' ) }
						</Button>
					</Container.Item>
				) }
				{ showBulkPublish && (
					<Container.Item>
						<Button
							variant="outline"
							size="sm"
							icon={ <Send className="w-4 h-4" /> }
							iconPosition="left"
							onClick={ onBulkPublish }
						>
							{ __( 'Publish', 'sureforms' ) }
						</Button>
					</Container.Item>
				) }
				{ showBulkDraft && (
					<Container.Item>
						<Button
							variant="outline"
							size="sm"
							icon={ <FilePen className="w-4 h-4" /> }
							iconPosition="left"
							onClick={ onBulkDraft }
						>
							{ __( 'Switch to Draft', 'sureforms' ) }
						</Button>
					</Container.Item>
				) }
				{ statusFilter === 'trash' ? (
					<Container.Item>
						<Button
							variant="outline"
							size="sm"
							icon={ <Trash className="w-4 h-4" /> }
							iconPosition="left"
							onClick={ onBulkDelete }
							destructive
						>
							{ __( 'Delete Permanently', 'sureforms' ) }
						</Button>
					</Container.Item>
				) : (
					<Container.Item>
						<Button
							variant="outline"
							size="sm"
							icon={ <Trash className="w-4 h-4" /> }
							iconPosition="left"
							onClick={ onBulkTrash }
							destructive
						>
							{ __( 'Trash', 'sureforms' ) }
						</Button>
					</Container.Item>
				) }
				<Container.Item>
					<Button
						variant="outline"
						size="sm"
						icon={ <ArchiveRestore className="w-4 h-4" /> }
						iconPosition="left"
						onClick={ onBulkExport }
					>
						{ __( 'Export', 'sureforms' ) }
					</Button>
				</Container.Item>
			</Container>
		);
	}

	// Render regular filters
	return (
		<Container direction="row" align="center" className="gap-3">
			{ /* Clear Filters button - shown when filters are active */ }
			{ hasActiveFilters && ! hasSelectedForms && (
				<Container.Item>
					<Button
						variant="outline"
						size="sm"
						onClick={ onClearFilters }
						icon={ <X className="w-4 h-4" /> }
						iconPosition="left"
						className="min-w-fit"
						destructive
					>
						{ __( 'Clear Filters', 'sureforms' ) }
					</Button>
				</Container.Item>
			) }

			{ /* Status Dropdown */ }
			<Container.Item>
				<div className="min-w-[160px]">
					<Select
						value={ statusFilter }
						onChange={ onStatusFilterChange }
						size="sm"
					>
						<Select.Button>
							{ getStatusLabel( statusFilter ) }
						</Select.Button>
						<Select.Options className="z-999999">
							{ statusOptions.map( ( option ) => (
								<Select.Option
									key={ option.key }
									value={ option.key }
								>
									{ option.label }
								</Select.Option>
							) ) }
						</Select.Options>
					</Select>
				</div>
			</Container.Item>

			{ /* Date Picker */ }
			<Container.Item>
				<div className="min-w-[200px]">
					<DatePicker
						value={ selectedDates }
						onApply={ handleDateApply }
					/>
				</div>
			</Container.Item>

			{ /* Search */ }
			<Container.Item>
				<Input
					ref={ searchInputRef }
					type="text"
					size="sm"
					placeholder={ __( 'Search forms…', 'sureforms' ) }
					value={ localSearchValue }
					onChange={ handleSearchChange }
					onKeyDown={ handleSearchKeyDown }
					prefix={
						<Search className="w-4 h-4 text-icon-secondary" />
					}
					className="min-w-[200px]"
				/>
			</Container.Item>

			{ /* Import Form Button */ }
			<Container.Item>
				<Button
					variant="outline"
					size="sm"
					icon={ <Import className="w-4 h-4" /> }
					iconPosition="left"
					onClick={ handleImportForm }
				>
					{ __( 'Import Form', 'sureforms' ) }
				</Button>
			</Container.Item>
			{ /* Import Form */ }
			<ImportForm
				open={ isImportDialogOpen }
				setOpen={ setIsImportDialogOpen }
				onImportSuccess={ handleImportSuccess }
			/>
		</Container>
	);
};

export default FormsFilters;
