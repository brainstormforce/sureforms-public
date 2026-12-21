import { RichText } from '@wordpress/block-editor';
import { applyFilters } from '@wordpress/hooks';
import { decodeHtmlEntities } from '@Blocks/util';
import parse from 'html-react-parser';
import svgIcons from '@Svg/svgs.json';
import HelpText from '@Components/misc/HelpText';
import renderSVG from '@Components/icon-picker/renderIcon.js';

export const MultiChoiceComponent = ( {
	attributes,
	blockID,
	setAttributes,
	isSelected,
	openDescription,
	setOpenDescription,
} ) => {
	const {
		label,
		required,
		options,
		choiceWidth,
		help,
		singleSelection,
		verticalLayout,
		indicatorPosition,
		optionType,
		showDescriptions,
	} = attributes;
	const isRequired = required ? ' srfm-required' : '';
	const slug = 'multi-choice';
	const defaultChoiceWidth = '100';
	const choiceWidthString = choiceWidth
		? String( choiceWidth )
		: defaultChoiceWidth;
	const choiceWidthClass = choiceWidth
		? choiceWidthString.replace( '.', '-' )
		: defaultChoiceWidth;

	const View = () => {
		const selectionSvg = singleSelection
			? parse( svgIcons[ 'circle-unchecked' ] )
			: parse( svgIcons[ 'square-unchecked' ] );

		// Allow filtering the options view (e.g., to show a notice when dynamic options are empty).
		const filteredView = applyFilters(
			'srfm.multichoice.options.view',
			null,
			attributes
		);

		if ( filteredView ) {
			return filteredView;
		}

		return (
			<div
				className={ `srfm-block-wrap srfm-choice-width-${ choiceWidthClass }${
					verticalLayout ? ' srfm-vertical-layout' : ''
				}${
					indicatorPosition === 'left' ? ' srfm-indicator-left' : ''
				}${ showDescriptions ? ' srfm-descriptions-on' : '' }` }
			>
				{ options.map( ( option, key ) => {
					return (
						<label
							key={ key }
							className={ `srfm-multi-choice-single${
								openDescription === key ? ' srfm-editing' : ''
							}` }
						>
							<div
								className="srfm-block-content-wrap"
								// Clicking an option in the canvas opens that
								// same option's description in the inspector,
								// so the author can click what they see instead
								// of counting rows. Same gesture as the row's
								// menu button. Only once the block is selected,
								// so the click that selects it doesn't also
								// open a description and move focus.
								onClick={ () => {
									if (
										isSelected &&
										showDescriptions &&
										setOpenDescription
									) {
										setOpenDescription( key );
									}
								} }
								onKeyDown={ () => {} }
								role="presentation"
							>
								<div className="srfm-option-container">
									{ optionType === 'icon' && option.icon && (
										<span className="srfm-option-icon">
											{ ' ' }
											{ renderSVG( option.icon ) }{ ' ' }
										</span>
									) }
									{ optionType === 'image' &&
										option.image && (
										<span className="srfm-option-image">
											<img
												src={ option.image }
												alt={ option.optionTitle }
											/>
										</span>
									) }
									{ /* Mirrors the wrapper and span in
									     Multichoice_Markup::markup(). Tag, class
									     and placement must stay in sync with the
									     PHP, and an option without a description
									     renders the bare <p> it always did. */ }
									{ showDescriptions &&
									option.description?.trim() ? (
											<div className="srfm-option-text">
												<p>{ option.optionTitle }</p>
												<span className="srfm-option-description">
													{ option.description }
												</span>
											</div>
										) : (
											<p>{ option.optionTitle }</p>
										) }
								</div>
								<div className="srfm-icon-container">
									<span
										className={ `srfm-icon srfm-${ slug }-icon` }
									>
										{ selectionSvg }
									</span>
								</div>
							</div>
						</label>
					);
				} ) }
			</div>
		);
	};

	return (
		<>
			<RichText
				tagName="label"
				value={ label }
				onChange={ ( value ) => {
					setAttributes( { label: decodeHtmlEntities( value ) } );
				} }
				className={ `srfm-block-label${ isRequired }` }
				multiline={ false }
				id={ blockID }
				allowedFormats={ [] }
			/>
			<HelpText
				help={ help }
				setAttributes={ setAttributes }
				block_id={ blockID }
			/>
			<View />
		</>
	);
};
