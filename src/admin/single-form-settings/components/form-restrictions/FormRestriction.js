import { __ } from '@wordpress/i18n';
import {
	useCallback,
	useContext,
	createInterpolateElement,
	isValidElement,
	useMemo,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { select, useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { decodeJson } from '@Utils/Helpers';
import { FormRestrictionContext } from './context';
import {
	Container,
	Input,
	Title,
	Switch,
	Label,
	TextArea,
	Tooltip,
} from '@bsf/force-ui';
import { Info } from 'lucide-react';
import TabContentWrapper from '@Components/tab-content-wrapper';
import DatePickerModal from '@Components/force-ui-components/DatePickerModal';
import TimePicker from '@Components/force-ui-components/TimePicker';
import { applyFilters } from '@wordpress/hooks';
import { srfmEditFormMeta } from '@Components/tab-content-wrapper/edit-form-meta';
import { STORE_NAME as SRFM_STORE_NAME } from '@Store/constants';
import { notify } from '@Utils/notify';
import { isFeatureEnabled } from '@Utils/features';
import { getAdminUrl } from '@Utils/admin-url';

const FormRestriction = ( { setHasValidationErrors } ) => {
	const { updateMeta, preserveMetaData, rawMeta, editMeta, setPreserveMetaData } =
		useContext( FormRestrictionContext );

	// Tab-owned in-flight save flag. TabContentWrapper toggles this via
	// `onSavingChange` around the POST so the Save button locks during
	// the network call.
	const [ isSaving, setIsSaving ] = useState( false );

	// `preserveMetaData` (from context) is the live editing state;
	// `rawMeta` is the last-saved post-meta baseline. isDirty compares
	// the two; after a successful Save the response.meta updates
	// `rawMeta` and `onSaveSuccess` re-syncs `preserveMetaData` to it.
	const localIsDirty = useMemo(
		() =>
			JSON.stringify( preserveMetaData ) !== JSON.stringify( rawMeta ),
		[ preserveMetaData, rawMeta ]
	);

	// Per-slot dirty contributions from filter-driven extension panels
	// (e.g. pro modules rendered via `srfm_form_restriction_additional_settings`).
	// The setter below is passed through the filter's second arg so panels
	// can push their own dirty boolean up without needing cross-bundle
	// React Context or extra Redux state. Slots auto-clean on unmount via
	// the panel's effect cleanup (`registerExtensionDirty(slot, false)`).
	const [ extensionDirtyMap, setExtensionDirtyMap ] = useState( {} );
	const registerExtensionDirty = useCallback( ( slot, value ) => {
		if ( ! slot ) {
			return;
		}
		setExtensionDirtyMap( ( prev ) => {
			if ( prev[ slot ] === value ) {
				return prev;
			}
			return { ...prev, [ slot ]: value };
		} );
	}, [] );
	const extensionsIsDirty = useMemo(
		() => Object.values( extensionDirtyMap ).some( Boolean ),
		[ extensionDirtyMap ]
	);

	// Sibling-panel dirty contributions via the Redux per-slot map.
	// Compliance Settings is a Dialog.js-level sibling (not a child of
	// this component) and pushes its own slot via
	// `setTabDirtyContribution`. We OR-fold the aggregate into the
	// Save button's `isDirty` so the same button responds to those
	// edits without restructuring the dialog tree.
	const tabSiblingsIsDirty = useSelect(
		( s ) =>
			s( SRFM_STORE_NAME )?.selectTabDirtyContributionsAggregate?.() ||
			false,
		[]
	);

	const isDirty = localIsDirty || extensionsIsDirty || tabSiblingsIsDirty;

	// Push the local dirty signal into the store so the dialog's
	// unsaved-changes guard can read it.
	const { setSingleFormSettingUnsave } = useDispatch( SRFM_STORE_NAME );
	useEffect( () => {
		setSingleFormSettingUnsave( isDirty );
	}, [ isDirty, setSingleFormSettingUnsave ] );

	// Unmount cleanup — covers every exit path so the central flag
	// doesn't leak past a discard / tab switch.
	useEffect( () => {
		return () => {
			setSingleFormSettingUnsave( false );
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	// Listen for the discard signal dispatched by the dialog's "Discard
	// & continue" branch. Each bump is one discard event; the ref skips
	// the initial render so the tab doesn't reset on mount.
	const discardCounter = useSelect(
		( s ) =>
			s( SRFM_STORE_NAME )?.selectSingleFormSettingDiscardCounter?.() ||
			0,
		[]
	);
	const lastDiscardCounter = useRef( discardCounter );
	useEffect( () => {
		if ( discardCounter === lastDiscardCounter.current ) {
			return;
		}
		lastDiscardCounter.current = discardCounter;
		editMeta();
	}, [ discardCounter ] );

	// Read compliance meta directly — it lives in a separate post-meta key
	// (`_srfm_compliance`) outside FormRestrictionContext. When GDPR + Never
	// Store are both on, `Form_Submit` returns before inserting an entry
	// (inc/form-submit.php:538), so the entries-table-driven cap (and any
	// recurring extension that hooks `srfm_form_restriction_entries_count`)
	// has no row to count and silently does not enforce.
	const isNeverStoreEntriesEnabled = useSelect( ( wpSelect ) => {
		const meta = wpSelect( 'core/editor' ).getEditedPostAttribute( 'meta' );
		const compliance = Array.isArray( meta?._srfm_compliance )
			? meta._srfm_compliance[ 0 ]
			: null;
		return !! ( compliance?.gdpr && compliance?.do_not_store_entries );
	}, [] );

	// Validate that start date/time is before end date/time
	const dateTimeValidationError = useMemo( () => {
		// Only validate if scheduling is enabled and both dates are set
		if (
			! preserveMetaData?.schedulingStatus ||
			! preserveMetaData?.startDate ||
			! preserveMetaData?.date
		) {
			return null;
		}

		// Helper function to convert date string and time to Date object
		const createDateTime = ( dateStr, hours, minutes, meridiem ) => {
			if ( ! dateStr ) {
				return null;
			}

			// Parse the date string (assuming format: YYYY-MM-DD or MM/DD/YYYY)
			const date = new Date( dateStr );
			if ( isNaN( date.getTime() ) ) {
				return null;
			}

			// Convert 12-hour format to 24-hour format
			let hour24 = parseInt( hours, 10 );
			if ( meridiem === 'PM' && hour24 !== 12 ) {
				hour24 += 12;
			} else if ( meridiem === 'AM' && hour24 === 12 ) {
				hour24 = 0;
			}

			date.setHours( hour24, parseInt( minutes, 10 ), 0, 0 );
			return date;
		};

		const startDateTime = createDateTime(
			preserveMetaData.startDate,
			preserveMetaData.startHours ?? '12',
			preserveMetaData.startMinutes ?? '00',
			preserveMetaData.startMeridiem ?? 'AM'
		);

		const endDateTime = createDateTime(
			preserveMetaData.date,
			preserveMetaData.hours ?? '12',
			preserveMetaData.minutes ?? '00',
			preserveMetaData.meridiem ?? 'PM'
		);

		// Validate both dates were created successfully
		if ( ! startDateTime || ! endDateTime ) {
			return null;
		}

		// Check if start is before end
		if ( startDateTime >= endDateTime ) {
			return __(
				'The start date and time must be before the end date and time.',
				'sureforms'
			);
		}

		return null;
	}, [
		preserveMetaData?.schedulingStatus,
		preserveMetaData?.startDate,
		preserveMetaData?.startHours,
		preserveMetaData?.startMinutes,
		preserveMetaData?.startMeridiem,
		preserveMetaData?.date,
		preserveMetaData?.hours,
		preserveMetaData?.minutes,
		preserveMetaData?.meridiem,
	] );

	// Mirror the date/time validation error into the parent's flag so
	// any downstream consumers know there's an issue. Toast is now
	// surfaced from `validateBeforeSave` at Save click (not on every
	// keystroke) — matches the EmailConfirmation pattern.
	useEffect( () => {
		if ( setHasValidationErrors ) {
			setHasValidationErrors( !! dateTimeValidationError );
		}
	}, [ dateTimeValidationError, setHasValidationErrors ] );

	// Returns null on valid; an error string for TabContentWrapper to
	// surface as a toast otherwise. Stages the in-flight preserveMetaData
	// into Redux `values` so `handleSave` reads the right payload.
	const validateBeforeSave = () => {
		if ( dateTimeValidationError ) {
			return dateTimeValidationError;
		}
		srfmEditFormMeta(
			'_srfm_form_restriction',
			JSON.stringify( preserveMetaData || {} )
		);
		return null;
	};

	// After a successful Save the response.meta updates the editor
	// store → re-sync the preserve buffer to the just-saved value so
	// isDirty drops to false.
	//
	// IMPORTANT: read the latest meta imperatively from
	// `select(editorStore)` rather than relying on the closure's
	// `rawMeta`. `handleSave` dispatches `editPost(response.meta)` and
	// `commitSavedMeta(...)` synchronously right before invoking
	// `onSaveSuccess`, but those dispatches haven't yet propagated to a
	// re-render — so the closure's `rawMeta` still reflects the
	// pre-save value. Calling `editMeta()` (which closes over the
	// stale `rawMeta`) would reset `preserveMetaData` to the pre-save
	// baseline, making the just-saved field appear to revert in the
	// UI.
	const onSaveSuccess = () => {
		const latestMeta =
			select( editorStore ).getEditedPostAttribute( 'meta' ) || {};
		setPreserveMetaData(
			decodeJson( latestMeta?._srfm_form_restriction ) || {}
		);
		notify.success( __( 'Form settings saved.', 'sureforms' ) );
	};

	// Apply filter and sanitize for security.
	// The 2nd arg is a context bag forwarded to every callback so
	// extension panels (e.g. pro IP restriction) can push their own
	// `isDirty` boolean via `registerExtensionDirty(slot, isDirty)`.
	// This avoids cross-bundle React Context — the setter is a stable
	// `useCallback` reference and crosses the bundle boundary as a
	// plain function prop, which works because the @wordpress/hooks
	// registry is shared between bundles via `wp.hooks`.
	let additionalSettings = applyFilters(
		'srfm_form_restriction_additional_settings',
		[],
		{ registerExtensionDirty }
	);

	// Lightweight security validation for admin context
	if ( ! Array.isArray( additionalSettings ) ) {
		additionalSettings = [];
	} else {
		additionalSettings = additionalSettings.filter( ( setting ) => {
			// Basic validation: must be object with valid component
			return (
				setting &&
				typeof setting === 'object' &&
				setting.component &&
				isValidElement( setting.component )
			);
		} );
	}

	return (
		<>
			<TabContentWrapper
				title={ __( 'Advanced Settings', 'sureforms' ) }
				showTitleHelpText={ true }
				titleHelpText={ __(
					'Set limits on how many times a form can be submitted and manage compliance options, including GDPR and data retention.',
					'sureforms'
				) }
				tabId="advanced-settings"
				showSaveButton={ true }
				validate={ validateBeforeSave }
				isDirty={ isDirty }
				isSaving={ isSaving }
				onSavingChange={ setIsSaving }
				onSaveSuccess={ onSaveSuccess }
				// Advanced Settings hosts the pro Password Protection
				// sub-panel, which writes the form's password to
				// `post.password` (WP's native password field) rather
				// than to our meta blob. Flush the entity record after
				// the meta POST so password changes actually persist
				// server-side — without this, the user types a password,
				// clicks Save, sees the success toast, but reload shows
				// the password unchanged because only meta was POSTed.
				commitEntityOnSave={ true }
			>
				<div id="srfm-form-restriction-panel" />
				<Title
					size="xs"
					className="mb-4"
					title={ __( 'Form Restriction', 'sureforms' ) }
				/>

				<Container direction="column" className="gap-6">
					<Switch
						size="sm"
						label={ {
							heading: __(
								'Maximum Number of Entries',
								'sureforms'
							),
							description: __(
								'Set the total number of submissions allowed for this form.',
								'sureforms'
							),
						} }
						checked={ preserveMetaData?.status ?? false }
						onChange={ ( checked ) => {
							updateMeta( 'status', checked );
						} }
					/>

					{ preserveMetaData?.status && (
						<>
							{ ( isNeverStoreEntriesEnabled ||
								! isFeatureEnabled( 'entries' ) ) && (
								<Container className="w-full p-3 gap-2 border border-solid border-alert-border-warning bg-alert-background-warning rounded-lg">
									<span className="size-5">
										<Info
											size={ 20 }
											className="text-yellow-600"
										/>
									</span>
									<span className="text-sm font-normal">
										{ isFeatureEnabled( 'entries' )
											? __(
												'The entry cap relies on stored entries to count submissions. While Compliance Settings has "Never store entry data after form submission" enabled, this limit will not be enforced. Disable that option, or remove the entry limit, to use this feature.',
												'sureforms'
											)
											: __(
												'The entry cap relies on stored entries to count submissions. Entries is turned off in Settings → Features, so this limit is not enforced until it is turned back on.',
												'sureforms'
											) }
									</span>
								</Container>
							) }
							<div className="flex gap-2 w-full items-end">
								<div className="w-full">
									<Input
										size="md"
										type="number"
										className="w-full"
										value={
											preserveMetaData?.maxEntries ?? 0
										}
										label={ __(
											'Maximum Entries',
											'sureforms'
										) }
										onChange={ ( value ) => {
											let parsedValue = parseInt(
												value,
												10
											);
											if (
												isNaN( parsedValue ) ||
												parsedValue < 0
											) {
												parsedValue = 0;
											}
											updateMeta(
												'maxEntries',
												parsedValue
											);
										} }
									/>
								</div>
								{ /*
								  * Slot for extensions to render a control aligned
								  * to the right of the Maximum Entries input — used
								  * by SureForms Pro to expose a Total / Per Day /
								  * Per Week / Per Month / Per Year period selector.
								  *
								  * Filter contract: callbacks receive whatever the
								  * previous callback returned (initially `null`)
								  * and are expected to return a JSX node. To stay
								  * a good citizen alongside other extensions a
								  * callback should compose with the previous return
								  * rather than replacing it, e.g.:
								  *
								  *   addFilter(
								  *     'srfm_form_restriction_max_entries_after',
								  *     'my-plugin/extra',
								  *     ( prev ) => <>{ prev }<MyControl /></>
								  *   );
								  *
								  * Last-registered-callback-wins is acceptable when
								  * only one extension is active, which is the
								  * current single-vendor reality (SureForms Pro).
								  */ }
								{ applyFilters(
									'srfm_form_restriction_max_entries_after',
									null
								) }
							</div>

							<div>
								<Label className="mb-1.5">
									{ __(
										'Response Description After Maximum Entries',
										'sureforms'
									) }
								</Label>
								<TextArea
									size="md"
									className="w-full"
									value={
										preserveMetaData?.message ??
										__(
											'This form is now closed as the maximum number of entries has been received.',
											'sureforms'
										)
									}
									onChange={ ( value ) => {
										updateMeta( 'message', value );
									} }
								/>
							</div>
						</>
					) }
				</Container>

				{ additionalSettings.map( ( setting, index ) => {
					// Generate safe key - prefer setting.id, fallback to title-based or index
					const safeKey =
						setting.id ||
						( setting.title
							? `title-${ setting.title.replace(
								/[^a-zA-Z0-9]/g,
								'-'
							  ) }-${ index }`
							: `setting-${ index }` );

					// Basic title sanitization - remove HTML tags if present
					const safeTitle =
						setting.title && typeof setting.title === 'string'
							? setting.title.replace( /<[^>]*>/g, '' ).trim()
							: setting.title;

					return (
						<div key={ safeKey } className="mt-6">
							{ safeTitle && (
								<Title
									size="xs"
									className="mb-4"
									title={ safeTitle }
								/>
							) }
							{ setting.component }
						</div>
					);
				} ) }
			</TabContentWrapper>

			<TabContentWrapper className="!mt-0">
				<div id="srfm-form-scheduling-panel" />
				<Title
					size="xs"
					className="mb-4"
					title={ __( 'Form Scheduling', 'sureforms' ) }
				/>

				<Container direction="column" className="gap-6">
					<Switch
						size="sm"
						label={ {
							heading: __(
								'Enable Form Scheduling',
								'sureforms'
							),
							description: __(
								'Set a time period during which this form will be available for submissions.',
								'sureforms'
							),
						} }
						checked={ preserveMetaData?.schedulingStatus ?? false }
						onChange={ ( checked ) => {
							updateMeta( 'schedulingStatus', checked );
						} }
					/>

					{ preserveMetaData?.schedulingStatus && (
						<>
							{ dateTimeValidationError && (
								<Container className="w-full p-3 gap-2 border border-solid border-alert-border-danger bg-alert-background-danger rounded-lg">
									<span className="size-5">
										<Info
											size={ 20 }
											className="text-red-600"
										/>
									</span>
									<span className="text-sm font-normal">
										{ dateTimeValidationError }
									</span>
								</Container>
							) }

							<div className="flex gap-2 w-1/2">
								<div className="w-2/3">
									<DatePickerModal
										label={
											<Label className="mb-1.5 flex items-center gap-1">
												{ __(
													'Start Date & Time',
													'sureforms'
												) }
												<Tooltip
													tooltipPortalId="srfm-form-scheduling-panel"
													arrow
													interactive
													content={
														<span>
															{ createInterpolateElement(
																__(
																	"The Time Period setting works according to your WordPress site's time zone. <a>Click here</a> to open your WordPress General Settings, where you can check and update it.",
																	'sureforms'
																),
																{
																	a: (
																		<a
																			href={
																				srfm_admin?.general_settings_url ||
																				getAdminUrl(
																					'options-general.php'
																				)
																			}
																			target="_blank"
																			rel="noopener noreferrer"
																			className="tooltip-link text-link-inverse text-xs font-semibold no-underline hover:no-underline"
																		>
																			{ __(
																				'Click here',
																				'sureforms'
																			) }
																		</a>
																	),
																}
															) }
														</span>
													}
													placement="top"
													triggers={ [
														'hover',
														'focus',
													] }
													variant="dark"
												>
													<Info className="size-4 !text-icon-secondary" />
												</Tooltip>
											</Label>
										}
										date={ preserveMetaData?.startDate }
										onDateChange={ ( formattedDate ) => {
											updateMeta(
												'startDate',
												formattedDate
											);
										} }
									/>
								</div>

								{ preserveMetaData?.startDate && (
									<div className="w-1/3">
										<TimePicker
											hours={
												preserveMetaData?.startHours ??
												'12'
											}
											minutes={
												preserveMetaData?.startMinutes ??
												'00'
											}
											meridiem={
												preserveMetaData?.startMeridiem ??
												'AM'
											}
											onChange={ ( key, value ) => {
												if ( key === 'hours' ) {
													updateMeta(
														'startHours',
														value
													);
												} else if (
													key === 'minutes'
												) {
													updateMeta(
														'startMinutes',
														value
													);
												} else if (
													key === 'meridiem'
												) {
													updateMeta(
														'startMeridiem',
														value
													);
												}
											} }
										/>
									</div>
								) }
							</div>

							<div className="flex gap-2 w-1/2">
								<div className="w-2/3">
									<DatePickerModal
										label={
											<Label className="mb-1.5 flex items-center gap-1">
												{ __(
													'End Date & Time',
													'sureforms'
												) }
												<Tooltip
													tooltipPortalId="srfm-form-scheduling-panel"
													arrow
													interactive
													content={
														<span>
															{ createInterpolateElement(
																__(
																	"The Time Period setting works according to your WordPress site's time zone. <a>Click here</a> to open your WordPress General Settings, where you can check and update it.",
																	'sureforms'
																),
																{
																	a: (
																		<a
																			href={
																				srfm_admin?.general_settings_url ||
																				getAdminUrl(
																					'options-general.php'
																				)
																			}
																			target="_blank"
																			rel="noopener noreferrer"
																			className="tooltip-link text-link-inverse text-xs font-semibold no-underline hover:no-underline"
																		>
																			{ __(
																				'Click here',
																				'sureforms'
																			) }
																		</a>
																	),
																}
															) }
														</span>
													}
													placement="top"
													triggers={ [
														'hover',
														'focus',
													] }
													variant="dark"
												>
													<Info className="size-4 !text-icon-secondary" />
												</Tooltip>
											</Label>
										}
										date={ preserveMetaData?.date }
										onDateChange={ ( formattedDate ) => {
											updateMeta( 'date', formattedDate );
										} }
									/>
								</div>

								{ preserveMetaData?.date && (
									<div className="w-1/3">
										<TimePicker
											hours={
												preserveMetaData?.hours ?? '12'
											}
											minutes={
												preserveMetaData?.minutes ??
												'00'
											}
											meridiem={
												preserveMetaData?.meridiem ??
												'PM'
											}
											onChange={ updateMeta }
										/>
									</div>
								) }
							</div>

							<div>
								<Label className="mb-1.5">
									{ __(
										'Response Description Before Start Date',
										'sureforms'
									) }
								</Label>
								<TextArea
									size="md"
									className="w-full"
									value={
										preserveMetaData?.schedulingNotStartedMessage ??
										__(
											'This form is not yet available. Please check back after the scheduled start time.',
											'sureforms'
										)
									}
									onChange={ ( value ) => {
										updateMeta(
											'schedulingNotStartedMessage',
											value
										);
									} }
								/>
							</div>

							<div>
								<Label className="mb-1.5">
									{ __(
										'Response Description After End Date',
										'sureforms'
									) }
								</Label>
								<TextArea
									size="md"
									className="w-full"
									value={
										preserveMetaData?.schedulingEndedMessage ??
										__(
											'This form is no longer accepting submissions. The submission period has ended.',
											'sureforms'
										)
									}
									onChange={ ( value ) => {
										updateMeta(
											'schedulingEndedMessage',
											value
										);
									} }
								/>
							</div>
						</>
					) }
				</Container>
			</TabContentWrapper>
		</>
	);
};

export default FormRestriction;
