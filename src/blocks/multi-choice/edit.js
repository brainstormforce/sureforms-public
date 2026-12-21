/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import { ToggleControl, Button } from '@wordpress/components';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { useState, useEffect, useRef } from '@wordpress/element';
import SRFMTextControl from '@Components/text-control';
import SRFMAdvancedPanelBody from '@Components/advanced-panel-body';
import InspectorTabs from '@Components/inspector-tabs/InspectorTabs.js';
import InspectorTab, {
	SRFMTabs,
} from '@Components/inspector-tabs/InspectorTab.js';
import {
	useErrMessage,
	checkInvalidCharacter,
	updateSelectedIndicesAfterReorder,
	indexAfterDelete,
} from '@Blocks/util';
import svgIcons from '@Svg/svgs.json';
import parse from 'html-react-parser';
import { MdDragIndicator } from 'react-icons/md';

/**
 * Component Dependencies
 */
import { DragDropContext, Droppable, Draggable } from 'react-beautiful-dnd';

import { useGetCurrentFormId } from '../../blocks-attributes/getFormId';
import { MultiChoiceComponent } from './components/default';
import AddInitialAttr from '@Controls/addInitialAttr';
import { compose } from '@wordpress/compose';
import { FieldsPreview } from '../FieldsPreview.jsx';
import ConditionalLogic from '@Components/conditional-logic';
import MultiButtonsControl from '@Components/multi-buttons-control';
import UAGIconPicker from '@Components/icon-picker';
import SRFMMediaPicker from '@Components/image';
import SRFMNumberControl from '@Components/number-control';
import { BulkInserterWithButton } from '@Components/bulk-inserter';
import {
	attributeOptionsWithFilter,
	afterAttributePanelBody,
	enhanceMultiChoiceOptions,
} from '@Components/hooks';
import { Trash2 } from 'lucide-react';
import {
	useOptionDescription,
	OptionDescriptionToggle,
	OptionDescriptionControl,
} from '@Components/option-description';

const Edit = ( props ) => {
	const { attributes, setAttributes, isSelected, clientId } = props;
	const {
		required,
		options,
		choiceWidth,
		singleSelection,
		help,
		block_id,
		errorMsg,
		formId,
		preview,
		verticalLayout,
		indicatorPosition,
		optionType,
		minValue,
		maxValue,
		showValues,
		showDescriptions,
		preselectedOptions = [],
		dynamicDefaultValue,
	} = attributes;

	// Turning the toggle off closes the open description, like deselecting.
	const { openDescription, setOpenDescription, openDescriptionRef } =
		useOptionDescription( isSelected && showDescriptions );

	const currentFormId = useGetCurrentFormId( clientId );
	const [ newOption, setNewOption ] = useState();
	const [ error, setError ] = useState( false );
	const blockProps = useBlockProps();
	const prevSingleSelection = useRef( singleSelection );

	const deleteOption = ( index ) => {
		const newOptions = options.filter(
			( _, thisIndex ) => thisIndex !== index
		);

		// Update preselected options when an option is deleted
		const newPreselected = preselectedOptions
			.map( ( i ) => indexAfterDelete( i, index ) )
			.filter( ( i ) => i !== null );

		setAttributes( {
			options: newOptions,
			preselectedOptions: newPreselected,
		} );
		// Keep the open description on the option it was opened for.
		setOpenDescription( indexAfterDelete( openDescription, index ) );
	};

	const changeOption = ( option, index ) => {
		const newEditOptions = options.map( ( item, thisIndex ) => {
			if ( index === thisIndex ) {
				item = { ...item, ...option };
			}
			return item;
		} );

		setAttributes( { options: newEditOptions } );
	};

	function editOption( value, i ) {
		if ( value === '' ) {
			deleteOption( i );
			return;
		}

		if ( checkInvalidCharacter( value ) ) {
			return;
		}

		const newEditOptions = options.map( ( item, thisIndex ) => {
			if ( i === thisIndex ) {
				item = { ...item, ...{ optionTitle: value } };
			}
			return item;
		} );

		setAttributes( { options: newEditOptions } );
	}

	const addOption = ( value ) => {
		setAttributes( {
			options: [
				...options,
				{
					optionTitle: value,
				},
			],
		} );
		setNewOption( '' );
	};

	const togglePreselection = ( index ) => {
		let newPreselected = [ ...preselectedOptions ];

		if ( singleSelection ) {
			// For radio mode, only allow one preselection
			newPreselected = newPreselected.includes( index ) ? [] : [ index ];
		} else if ( newPreselected.includes( index ) ) {
			// For checkbox mode, remove if already selected
			newPreselected = newPreselected.filter( ( i ) => i !== index );
		} else {
			// For checkbox mode, add to selection
			newPreselected.push( index );
		}

		setAttributes( { preselectedOptions: newPreselected } );
	};

	useEffect( () => {
		if ( formId !== currentFormId ) {
			setAttributes( { formId: currentFormId } );
		}
	}, [ formId, setAttributes, currentFormId ] );

	// Reset preselected options when switching between radio and checkbox mode
	useEffect( () => {
		// Only reset if singleSelection value actually changed (not on initial render)
		if ( prevSingleSelection.current !== singleSelection ) {
			prevSingleSelection.current = singleSelection;
			if ( preselectedOptions.length > 0 ) {
				setAttributes( { preselectedOptions: [] } );
			}
		}
	}, [ singleSelection, preselectedOptions, setAttributes ] );

	const {
		currentMessage: currentErrorMsg,
		setCurrentMessage: setCurrentErrorMsg,
	} = useErrMessage( 'srfm_multi_choice_block_required_text', errorMsg );

	// show the block preview on hover.
	if ( preview ) {
		const fieldName = srfm_fields_preview.multi_choice_preview;
		return <FieldsPreview fieldName={ fieldName } />;
	}

	// This function adds url of media chosen by user to an option.
	const onSelectImage = ( media, index ) => {
		const url = media?.url ? media.url : '';
		changeOption( { image: url }, index );
	};

	// Removes chose image from and option.
	const onRemoveImage = ( index ) => {
		changeOption( { image: '' }, index );
	};

	const minMaxValue = ! singleSelection && options.length > 1 && (
		<>
			<SRFMNumberControl
				label={ __( 'Minimum Selections', 'sureforms' ) }
				displayUnit={ false }
				data={ {
					value: minValue,
					label: 'minValue',
				} }
				min={ 1 }
				max={ ( maxValue || options.length ) - 1 }
				value={ minValue }
				onChange={ ( value ) => {
					if ( value >= maxValue ) {
						setError( true );
						setAttributes( {
							minValue: 0,
						} );
					} else {
						setError( false );
						setAttributes( {
							minValue: value,
						} );
					}
				} }
				showControlHeader={ false }
			/>
			<SRFMNumberControl
				label={ __( 'Maximum Selections', 'sureforms' ) }
				displayUnit={ false }
				data={ {
					value: maxValue,
					label: 'maxValue',
				} }
				min={ minValue + 1 || 1 }
				max={ options.length }
				value={ maxValue }
				onChange={ ( value ) => {
					if ( value <= minValue ) {
						setError( true );
						setAttributes( {
							maxValue: Number( minValue ) + 1,
						} );
					} else {
						setError( false );
						setAttributes( {
							maxValue: value,
						} );
					}
				} }
				showControlHeader={ false }
			/>
			{ error && (
				<p className="srfm-min-max-error-styles">
					{ __(
						'Please check the Minimum and Maximum value',
						'sureforms'
					) }
				</p>
			) }
		</>
	);

	const draggableItem = ( option, param, i ) => (
		<>
			<div>
				<span { ...param.dragHandleProps }>
					<MdDragIndicator
						style={ {
							width: '20px',
							height: '20px',
						} }
					/>
				</span>
				<div className="srfm-option-outer-text-control">
					<SRFMTextControl
						showHeaderControls={ false }
						key={ i }
						value={ option.optionTitle }
						data={ {
							value: option.optionTitle,
							label: 'option',
						} }
						onChange={ ( value ) => editOption( value, i ) }
					/>
				</div>
				{ optionType === 'icon' && (
					<div className="srfm-icon-picker">
						<UAGIconPicker
							label={ '' }
							value={ option.icon }
							onChange={ ( value ) =>
								changeOption( { icon: value }, i )
							}
							addIcon={ parse( svgIcons.custom_plus_icon ) }
						/>
					</div>
				) }
				{ optionType === 'image' && (
					<div className="srfm-media-picker">
						<SRFMMediaPicker
							onSelectImage={ ( e ) => {
								onSelectImage( e, i );
							} }
							backgroundImage={ option.image }
							onRemoveImage={ () => {
								onRemoveImage( i );
							} }
							disableLabel={ true }
						/>
					</div>
				) }
				{ showDescriptions && (
					<OptionDescriptionToggle
						blockId={ block_id }
						index={ i }
						optionLabel={ option.optionTitle }
						description={ option.description }
						openDescription={ openDescription }
						setOpenDescription={ setOpenDescription }
					/>
				) }
				<div className="srfm-options-delete">
					<Trash2
						style={ {
							width: '20px',
							height: '20px',
							color: '#6B7280',
						} }
						onClick={ () => deleteOption( i ) }
					/>
				</div>
			</div>
		</>
	);

	const draggableOptions = ( dragOptions ) =>
		dragOptions.map( ( option, i ) => (
			<Draggable key={ i } draggableId={ 'draggable-' + i } index={ i }>
				{ ( param ) => (
					<div
						ref={ param.innerRef }
						className="srfm-option-outer-wrapper"
						{ ...param.draggableProps }
					>
						<div className="srfm-preselection-control">
							<input
								type={ singleSelection ? 'radio' : 'checkbox' }
								checked={ preselectedOptions.includes( i ) }
								onClick={ () => togglePreselection( i ) }
								title={ __(
									'Preselect this option',
									'sureforms'
								) }
								aria-label={ __(
									'Preselect this option',
									'sureforms'
								) }
							/>
						</div>
						{ enhanceMultiChoiceOptions(
							draggableItem( option, param, i ),
							{
								props,
								option,
								param,
								i,
								editOption,
								changeOption,
								deleteOption,
							}
						) }
						{ showDescriptions && openDescription === i && (
							<OptionDescriptionControl
								blockId={ block_id }
								index={ i }
								optionLabel={ option.optionTitle }
								description={ option.description }
								openDescriptionRef={ openDescriptionRef }
								onChange={ ( value ) =>
									changeOption( { description: value }, i )
								}
							/>
						) }
					</div>
				) }
			</Draggable>
		) );

	const choicesOptions = (
		<div style={ { marginBottom: '8px' } }>
			{ options.length > 0 && (
				<>
					<MultiButtonsControl
						setAttributes={ setAttributes }
						label={ __( 'Option Type', 'sureforms' ) }
						data={ {
							value: optionType,
							label: 'optionType',
						} }
						options={ [
							{
								value: 'icon',
								label: __( 'Icon', 'sureforms' ),
							},
							{
								value: 'image',
								label: __( 'Image', 'sureforms' ),
							},
						] }
						showIcons={ false }
					/>
					<span className="srfm-control-label srfm-control__header">
						{ __( 'Edit Options', 'sureforms' ) }
					</span>
					<DragDropContext
						onDragEnd={ ( param ) => {
							const srcI = param.source.index;
							const destI = param.destination.index;
							if ( srcI !== destI ) {
								const newOptions = [ ...options ];
								newOptions.splice(
									destI,
									0,
									newOptions.splice( srcI, 1 )[ 0 ]
								);

								// Update preselected indices when options are reordered
								const updatedPreselected =
									updateSelectedIndicesAfterReorder(
										preselectedOptions,
										srcI,
										destI
									);

								setAttributes( {
									options: newOptions,
									preselectedOptions: updatedPreselected,
								} );
								if ( openDescription !== null ) {
									setOpenDescription(
										updateSelectedIndicesAfterReorder(
											[ openDescription ],
											srcI,
											destI
										)[ 0 ]
									);
								}
							}
						} }
					>
						<Droppable droppableId="droppable-1">
							{ ( provided ) => (
								<div
									ref={ provided.innerRef }
									{ ...provided.droppableProps }
								>
									{ draggableOptions( options ) }
									{ provided.placeholder }
								</div>
							) }
						</Droppable>
					</DragDropContext>
				</>
			) }
		</div>
	);

	const addNewOption = (
		<>
			<div
				className="sureform-add-option-container"
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' && newOption ) {
						addOption( newOption );
					}
				} }
			>
				<div className="sureform-add-option-input-wrapper">
					<SRFMTextControl
						showHeaderControls={ false }
						label={ __( 'Add New Option', 'sureforms' ) }
						value={ newOption }
						onChange={ ( value ) => {
							if ( checkInvalidCharacter( value ) ) {
								return;
							}

							setNewOption( value );
						} }
					/>
					<Button
						className="sureform-add-option-button"
						variant="secondary"
						onClick={ () => {
							if ( newOption ) {
								addOption( newOption );
							} else {
								// TODO: May be add a tooltip here
							}
						} }
					>
						{ __( 'ADD', 'sureforms' ) }
					</Button>
				</div>
				<BulkInserterWithButton
					options={ options }
					titleKey="optionTitle"
					insertOptions={ ( newOptions, closeModal ) => {
						setAttributes( {
							options: newOptions,
						} );
						closeModal();
					} }
				/>
			</div>
			<span className="srfm-control-label srfm-control__header" />
		</>
	);

	const attributeOptions = [
		{
			id: 'required',
			component: (
				<ToggleControl
					label={ __( 'Required', 'sureforms' ) }
					checked={ required }
					onChange={ ( checked ) =>
						setAttributes( { required: checked } )
					}
				/>
			),
		},
		{
			id: 'errorMsg',
			component: required && (
				<SRFMTextControl
					data={ {
						value: errorMsg,
						label: 'errorMsg',
					} }
					label={ __( 'Error Message', 'sureforms' ) }
					value={ currentErrorMsg }
					onChange={ ( value ) => {
						setCurrentErrorMsg( value );
						setAttributes( { errorMsg: value } );
					} }
				/>
			),
		},
		{
			id: 'help',
			component: (
				<SRFMTextControl
					variant="textarea"
					data={ {
						value: help,
						label: 'help',
					} }
					label={ __( 'Help Text', 'sureforms' ) }
					value={ help }
					onChange={ ( value ) => setAttributes( { help: value } ) }
				/>
			),
		},
		{
			id: 'verticalLayout',
			component: (
				<MultiButtonsControl
					setAttributes={ setAttributes }
					label={ __( 'Select Layout', 'sureforms' ) }
					data={ {
						value: verticalLayout,
						label: 'verticalLayout',
					} }
					options={ [
						{
							value: false,
							label: __( 'Horizontal', 'sureforms' ),
							icon: parse(
								! verticalLayout
									? svgIcons.horizontal_layout_on
									: svgIcons.horizontal_layout_faded
							),
						},
						{
							value: true,
							label: __( 'Vertical', 'sureforms' ),
							icon: parse(
								verticalLayout
									? svgIcons.vertical_layout_on
									: svgIcons.vertical_layout_faded
							),
						},
					] }
					showIcons={ true }
				/>
			),
		},
		{
			id: 'choiceWidth',
			component: (
				<MultiButtonsControl
					setAttributes={ setAttributes }
					label={ __( 'Number of Columns', 'sureforms' ) }
					data={ {
						value: choiceWidth,
						label: 'choiceWidth',
					} }
					options={ [
						{
							value: 100,
							label: '1',
						},
						{
							value: 50,
							label: '2',
						},
						{
							value: 33.33,
							label: '3',
						},
						{
							value: 25,
							label: '4',
						},
					] }
					showIcons={ false }
				/>
			),
		},
		{
			id: 'indicatorPosition',
			component: (
				<MultiButtonsControl
					setAttributes={ setAttributes }
					label={
						singleSelection
							? __( 'Radio Button Position', 'sureforms' )
							: __( 'Checkbox Position', 'sureforms' )
					}
					data={ {
						value: indicatorPosition,
						label: 'indicatorPosition',
					} }
					options={ [
						{
							value: 'left',
							label: __( 'Left', 'sureforms' ),
						},
						{
							value: 'right',
							label: __( 'Right', 'sureforms' ),
						},
					] }
					showIcons={ false }
				/>
			),
		},
		{
			id: 'separator-1',
			component: <div className="srfm-settings-separator" />,
		},
		{
			id: 'choicesOptions',
			component: choicesOptions,
		},
		{
			id: 'addNewOption',
			component: addNewOption,
		},
		{
			id: 'show-option-value',
			component: (
				<ToggleControl
					label={ __( 'Add Numeric Values to Options', 'sureforms' ) }
					checked={ showValues }
					onChange={ ( value ) =>
						setAttributes( { showValues: value } )
					}
				/>
			),
		},
		{
			id: 'show-descriptions',
			component: (
				<ToggleControl
					label={ __( 'Option Description', 'sureforms' ) }
					checked={ showDescriptions }
					onChange={ ( value ) =>
						setAttributes( { showDescriptions: value } )
					}
				/>
			),
		},
		{
			id: 'singleSelection',
			component: (
				<ToggleControl
					label={ __( 'Single Choice Only', 'sureforms' ) }
					checked={ singleSelection }
					onChange={ ( checked ) =>
						setAttributes( { singleSelection: checked } )
					}
				/>
			),
		},
		{
			id: 'dynamicDefaultValue',
			component: (
				<SRFMTextControl
					label={ __( 'Dynamic Default Value', 'sureforms' ) }
					className="srfm-with-dropdown"
					value={ dynamicDefaultValue }
					withSmartTagDropdown={ true }
					help={
						singleSelection
							? __(
								'Use a smart tag like {get_input:country}. The first option whose title matches the resolved value will be preselected.',
								'sureforms'
							)
							: __(
								'Use a smart tag like {get_input:colors} and pass pipe separated values in the URL (for example ?colors=Red|Blue). Every option whose title matches a value will be checked. You can also chain multiple smart tags separated by pipes.',
								'sureforms'
							)
					}
					data={ {
						value: dynamicDefaultValue,
						label: 'dynamicDefaultValue',
					} }
					onChange={ ( value ) =>
						setAttributes( { dynamicDefaultValue: value } )
					}
				/>
			),
		},
		{
			id: 'min-max',
			component: minMaxValue,
		},
		{
			id: 'control-label-span',

			component: (
				<span className="srfm-control-label srfm-control__header" />
			),
		},
	];

	const filterOptions = attributeOptionsWithFilter( attributeOptions, props );

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<InspectorTabs
					tabs={ [ 'general', 'advance' ] }
					defaultTab={ 'general' }
				>
					<InspectorTab { ...SRFMTabs.general }>
						<SRFMAdvancedPanelBody
							title={ __( 'Attributes', 'sureforms' ) }
							initialOpen={ true }
						>
							{ filterOptions.map(
								( option ) => option.component
							) }
						</SRFMAdvancedPanelBody>
						{ afterAttributePanelBody( props ).map(
							( panel ) => panel.component
						) }
					</InspectorTab>
					<InspectorTab { ...SRFMTabs.style }></InspectorTab>
					<InspectorTab { ...SRFMTabs.advance }>
						<ConditionalLogic
							{ ...{ setAttributes, attributes } }
						/>
					</InspectorTab>
				</InspectorTabs>
			</InspectorControls>
			<MultiChoiceComponent
				blockID={ block_id }
				{ ...{ attributes, isSelected, setAttributes, optionType } }
				openDescription={ openDescription }
				setOpenDescription={ setOpenDescription }
			/>
			<div className="srfm-error-wrap"></div>
		</div>
	);
};

export default compose( AddInitialAttr )( Edit );
