import { RichText } from '@wordpress/block-editor';
import IntlTelInput from 'intl-tel-input/reactWithUtils';
import { decodeHtmlEntities } from '@Blocks/util';
import HelpText from '@Components/misc/HelpText';
import countries from '../countries.json';

const countryCodes = Object.keys( countries );

// The stored codes intl-tel-input can list, in lowercase as it does.
const toCountryCodes = ( codes ) =>
	( Array.isArray( codes ) ? codes : [] )
		.map( ( code ) => String( code ).toLowerCase() )
		.filter( ( code ) => countryCodes.includes( code ) );

// Country from the site locale set on <html lang="en-US">. Only a final 2-letter
// subtag is a region: sr-Latn, zh-Hans and the like have none.
const getLocaleCountry = () => {
	const region = document.documentElement.lang?.split( '-' ).slice( 1 ).pop();
	return region?.length === 2 ? region.toLowerCase() : 'us';
};

export const PhoneComponent = ( { setAttributes, attributes, blockID } ) => {
	const {
		label,
		placeholder,
		required,
		autoCountry,
		defaultCountry,
		help,
		enableCountryFilter,
		countryFilterType,
		includeCountries,
		excludeCountries,
	} = attributes;

	const isRequired = required ? ' srfm-required' : '';
	const slug = 'phone';

	const included =
		enableCountryFilter && countryFilterType === 'include'
			? toCountryCodes( includeCountries )
			: [];
	const excluded =
		enableCountryFilter && countryFilterType === 'exclude'
			? toCountryCodes( excludeCountries )
			: [];

	// intl-tel-input throws when its initial country is not one it may list, so this
	// has to hold on the first render. Keep in step with validateCountryWithFilters()
	// in assets/js/unminified/blocks/phone.js, which does the same on the form.
	const isAllowed = ( code ) =>
		included.length ? included.includes( code ) : ! excluded.includes( code );
	const initialCountry =
		[
			( autoCountry ? getLocaleCountry() : defaultCountry || 'us' ).toLowerCase(),
			...included,
			...[ 'us', 'gb', 'ca', 'au', 'de', 'fr', 'in', 'jp' ],
		].find( ( code ) => countryCodes.includes( code ) && isAllowed( code ) ) || '';

	const initOptions = {
		initialCountry,
		separateDialCode: true,
		autoPlaceholder: 'off',
		countrySearch: true,
		formatOnDisplay: true,
		allowPhonewords: true,
		onlyCountries: included,
		excludeCountries: excluded,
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
			<div className="srfm-block-wrap">
				<IntlTelInput
					inputProps={ {
						className: `srfm-input-common srfm-input-${ slug }`,
						id: `srfm-input-${ slug }-${ blockID }`,
						placeholder: placeholder || '',
					} }
					initOptions={ initOptions }
				/>
			</div>
		</>
	);
};
