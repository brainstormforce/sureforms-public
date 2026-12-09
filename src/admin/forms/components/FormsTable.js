import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import {
	Edit3,
	Trash,
	RotateCcw,
	Eye,
	Share,
	Copy,
	Check,
	FilePen,
	Send,
} from 'lucide-react';
import { Button, Container, Badge, Text, Tooltip } from '@bsf/force-ui';
import Table from '@Admin/common/listing/components/Table';
import { exportForms } from '../utils';
import { formatDateTime } from '@Utils/Helpers';
import { isFeatureEnabled } from '@Utils/features';

/**
 * FormsTable Component
 * Displays the forms table with headers and rows
 *
 * @param {Object}   props
 * @param {Array}    props.data                 - Array of data objects (forms)
 * @param {Array}    props.columns              - Array of column definitions
 * @param {Array}    props.selectedItems        - Array of selected item IDs
 * @param {Function} props.onToggleAll          - Handler for toggle all checkbox
 * @param {Function} props.onChangeRowSelection - Handler for row selection change
 * @param {boolean}  props.indeterminate        - Whether the header checkbox is indeterminate
 * @param {boolean}  props.isLoading            - Whether data is loading
 * @param {Function} props.onSort               - Handler for sort column change
 * @param {Function} props.getSortDirection     - Function to get sort direction for a column
 * @param {string}   props.emptyMessage         - Message to display when no data
 * @param {Function} props.onEdit               - Handler for edit action
 * @param {Function} props.onTrash              - Handler for trash action
 * @param {Function} props.onRestore            - Handler for restore action
 * @param {Function} props.onPublish            - Handler for publish action (draft forms)
 * @param {Function} props.onDelete             - Handler for delete action
 * @param {Function} props.onDuplicate          - Handler for duplicate action
 * @param {Object}   props.paginationProps      - Props for pagination component
 */

const FormsTable = ( {
	data = [],
	selectedItems = [],
	onToggleAll,
	onChangeRowSelection,
	indeterminate = false,
	isLoading = false,
	onSort,
	getSortDirection,
	emptyMessage = __( 'No forms found', 'sureforms' ),
	onEdit,
	onTrash,
	onRestore,
	onDelete,
	onDuplicate,
	onDraft,
	onPublish,
	paginationProps,
	// Comes from the list payload, not from the page-load localized flag: the
	// setting can be changed in another tab, and gating on a stale snapshot would
	// keep rendering columns while every row came back empty — which reads as data
	// loss rather than as a disabled feature. Defaults to hidden when absent.
	showViewColumns = false,
} ) => {
	// State to track which shortcode was recently copied
	const [ copiedFormId, setCopiedFormId ] = useState( null );

	// Handle copy shortcode
	const handleCopyShortcode = async ( form ) => {
		try {
			await navigator.clipboard.writeText(
				`[sureforms id='${ form.id }']`
			);
			// Show copied feedback
			setCopiedFormId( form.id );
			// Reset after 2 seconds
			setTimeout( () => {
				setCopiedFormId( null );
			}, 1000 );
		} catch ( err ) {
			// Fallback for older browsers
			const textArea = document.createElement( 'textarea' );
			textArea.value = `[sureforms id='${ form.id }']`;
			document.body.appendChild( textArea );
			textArea.select();
			document.execCommand( 'copy' );
			document.body.removeChild( textArea );
			// Show copied feedback for fallback too
			setCopiedFormId( form.id );
			setTimeout( () => {
				setCopiedFormId( null );
			}, 1000 );
		}
	};

	// Handle export action
	const handleExport = async ( form ) => {
		try {
			await exportForms( form.id );
		} catch ( error ) {
			console.error( 'Export error:', error );
		}
	};

	// Handle view action
	const handleView = ( form ) => {
		if ( form.frontend_url ) {
			window.open( form.frontend_url, '_blank' );
		}
	};

	const defaultColumns = [
		{
			label: __( 'Title', 'sureforms' ),
			key: 'title',
			sortable: true,
			headerClassName: 'w-auto',
			render: ( form ) => (
				<div>
					<a
						href={ form.edit_url }
						onClick={ ( e ) => {
							if ( e.ctrlKey || e.metaKey || e.which === 2 ) {
								return;
							}
							e.preventDefault();
							onEdit( form );
						} }
						className="cursor-pointer no-underline hover:text-link-primary hover:underline focus:outline-none focus:ring-0"
					>
						<Text
							size={ 14 }
							color="secondary"
							className="cursor-pointer no-underline hover:text-link-primary hover:underline"
						>
							{ form.title || __( '(no title)', 'sureforms' ) }{ ' ' }
							<span className="font-semibold">
								{ form.status === 'draft' &&
									__( '(Draft)', 'sureforms' ) }
							</span>
						</Text>
					</a>
				</div>
			),
		},
		{
			label: __( 'Shortcode', 'sureforms' ),
			key: 'shortcode',
			headerClassName: 'w-[15%]',
			render: ( form ) => (
				<div
					onClick={ () => handleCopyShortcode( form ) }
					className="cursor-pointer w-fit"
				>
					<Badge
						label={ form.shortcode }
						size="xs"
						variant="neutral"
						icon={
							copiedFormId === form.id ? (
								<Check className="w-3 h-3 text-green-600" />
							) : (
								<Copy className="w-3 h-3" />
							)
						}
						className="hover:bg-background-secondary rounded-sm"
						title={
							copiedFormId === form.id
								? __( 'Copied!', 'sureforms' )
								: __( 'Copy Shortcode', 'sureforms' )
						}
					/>
				</div>
			),
		},
		{
			label: __( 'Entries', 'sureforms' ),
			key: 'entries_count',
			headerClassName: 'w-[8%]',
			render: ( form ) =>
				// The entries page is not registered while Entries is off.
				isFeatureEnabled( 'entries' ) ? (
					<Button
						variant="link"
						size="sm"
						onClick={ () =>
							window.open(
								`admin.php?page=sureforms_entries#/?form=${ form.id }`,
								'_self'
							)
						}
						className="text-text-primary hover:text-text-primary-hover p-0 h-auto font-medium"
					>
						{ String( form.entries_count ?? 0 ) }
					</Button>
				) : (
					<span className="text-sm font-medium text-text-primary">
						{ String( form.entries_count ?? 0 ) }
					</span>
				),
		},
		// Views and Conversion Rate only appear once the feature has been switched
		// on. The flag travels with the rows so the columns and the data they show
		// are always decided by the same evaluation.
		...( ! showViewColumns
			? []
			: [
				{
					label: __( 'Views', 'sureforms' ),
					key: 'views',
					sortable: true,
					headerClassName: 'w-[8%]',
					render: ( form ) => (
						<span className="text-sm font-normal text-text-secondary">
							{ Number( form.views ?? 0 ).toLocaleString() }
						</span>
					),
				},
				{
					label: __( 'Conversion Rate', 'sureforms' ),
					key: 'conversion_rate',
					sortable: true,
					headerClassName: 'w-[10%]',
					render: ( form ) => {
						// Catches undefined as well as null, so a payload missing the
						// key renders the dash rather than a fabricated 0% via
						// Number( undefined ?? 0 ). A real 0 is a measurement and
						// still renders as 0%.
						if ( null === ( form.conversion_rate ?? null ) ) {
							return (
								<span className="text-sm font-normal text-text-tertiary">
									<span aria-hidden="true">—</span>
									<span className="sr-only">
										{ __(
											'No conversion data yet',
											'sureforms'
										) }
									</span>
								</span>
							);
						}
						return (
							<span className="text-sm font-normal text-text-secondary">
								{ new Intl.NumberFormat( undefined, {
									style: 'percent',
									maximumFractionDigits: 1,
								} ).format( form.conversion_rate / 100 ) }
							</span>
						);
					},
				},
			  ] ),
		{
			label: __( 'Date & Time', 'sureforms' ),
			key: 'date',
			sortable: true,
			headerClassName: 'w-[18%]',
			render: ( form ) => {
				const { shortFormat, fullFormat } = formatDateTime(
					form.date_created
				);
				return (
					<Tooltip
						content={ <span>{ fullFormat }</span> }
						placement="top"
						variant="dark"
						arrow
						interactive
						tooltipPortalId="srfm-settings-container"
						className="z-999999"
					>
						<span className="text-sm font-normal text-text-secondary">
							{ shortFormat }
						</span>
					</Tooltip>
				);
			},
		},
		{
			label: __( 'Actions', 'sureforms' ),
			key: 'actions',
			align: 'right',
			headerClassName: 'w-[160px]',
			render: ( form ) => {
				// Build action buttons based on form status
				const actions = [];

				if ( form.status !== 'trash' ) {
					// Edit action
					actions.push( {
						key: 'edit',
						label: __( 'Edit', 'sureforms' ),
						icon: <Edit3 className="size-4" />,
						onClick: () => onEdit?.( form ),
						isEdit: true,
					} );

					// View action
					actions.push( {
						key: 'view',
						label: __( 'View Form', 'sureforms' ),
						icon: <Eye className="size-4" />,
						onClick: () => handleView( form ),
					} );

					// Export action
					actions.push( {
						key: 'export',
						label: __( 'Export', 'sureforms' ),
						icon: <Share className="size-4" />,
						onClick: () => handleExport( form ),
					} );

					// Duplicate action
					actions.push( {
						key: 'duplicate',
						label: __( 'Duplicate', 'sureforms' ),
						icon: <Copy className="size-4" />,
						onClick: () => onDuplicate?.( form ),
					} );

					// Switch to Draft for published forms, Publish for the rest.
					if ( form.status === 'publish' ) {
						actions.push( {
							key: 'draft',
							label: __( 'Switch to Draft', 'sureforms' ),
							icon: <FilePen className="size-4" />,
							onClick: () => onDraft?.( form ),
						} );
					} else if ( onPublish ) {
						actions.push( {
							key: 'publish',
							label: __( 'Publish', 'sureforms' ),
							icon: <Send className="size-4" />,
							onClick: () => onPublish( form ),
						} );
					}

					// Delete action
					actions.push( {
						key: 'delete',
						label: __( 'Move to Trash', 'sureforms' ),
						icon: <Trash className="size-4" />,
						onClick: () => onTrash?.( form ),
					} );
				} else {
					// Restore action for trashed items
					actions.push( {
						key: 'restore',
						label: __( 'Restore', 'sureforms' ),
						icon: <RotateCcw className="size-4" />,
						onClick: () => onRestore?.( form ),
					} );

					// Delete permanently action for trashed items
					actions.push( {
						key: 'delete-permanent',
						label: __( 'Delete Permanently', 'sureforms' ),
						icon: <Trash className="size-4" />,
						onClick: () => onDelete?.( form ),
					} );
				}

				return (
					<Container className="gap-2 justify-end">
						{ actions.map( ( action ) => (
							<Tooltip
								key={ action.key }
								content={ action.label }
								placement="top"
								variant="dark"
								tooltipPortalId="srfm-settings-container"
								arrow
							>
								<Button
									variant="ghost"
									size="xs"
									icon={ action.icon }
									className="p-1.5 text-text-primary [&>svg]:size-4"
									{ ...( action.isEdit
										? {
											tag: 'a',
											href: form.edit_url,
										  }
										: {} ) }
									onClick={ ( e ) => {
										if (
											action.isEdit &&
											( e.ctrlKey ||
												e.metaKey ||
												e.which === 2 )
										) {
											return;
										}
										action.onClick?.( e );
									} }
								/>
							</Tooltip>
						) ) }
					</Container>
				);
			},
		},
	];

	return (
		<Table
			data={ data }
			columns={ defaultColumns }
			selectedItems={ selectedItems }
			onToggleAll={ onToggleAll }
			onChangeRowSelection={ onChangeRowSelection }
			indeterminate={ indeterminate }
			isLoading={ isLoading }
			onSort={ onSort }
			getSortDirection={ getSortDirection }
			emptyMessage={ emptyMessage }
			paginationProps={ paginationProps }
		/>
	);
};

export default FormsTable;
