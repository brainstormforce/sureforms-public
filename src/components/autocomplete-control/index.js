import { __, sprintf } from '@wordpress/i18n';
import SRFMSelectControl from '@Components/select-control';

/**
 * Autocomplete tokens and their labels. The tokens must match
 * Base::AUTOCOMPLETE_TOKENS in inc/fields/base.php, which drops any other value.
 *
 * @since 2.14.5
 *
 * @return {Object} Label for each token; '' means no attribute is printed.
 */
const getTokenLabels = () => ( {
	'': __( 'None', 'sureforms' ),
	off: __( 'Off', 'sureforms' ),
	name: __( 'Full name', 'sureforms' ),
	'honorific-prefix': __( 'Name prefix (Mr, Ms, Dr)', 'sureforms' ),
	'given-name': __( 'First name', 'sureforms' ),
	'additional-name': __( 'Middle name', 'sureforms' ),
	'family-name': __( 'Last name', 'sureforms' ),
	'honorific-suffix': __( 'Name suffix (Jr, PhD)', 'sureforms' ),
	nickname: __( 'Nickname', 'sureforms' ),
	username: __( 'Username', 'sureforms' ),
	organization: __( 'Company or organization', 'sureforms' ),
	'organization-title': __( 'Job title', 'sureforms' ),
	email: __( 'Email', 'sureforms' ),
	tel: __( 'Phone number', 'sureforms' ),
	url: __( 'Website', 'sureforms' ),
	'street-address': __( 'Street address', 'sureforms' ),
	'address-line1': __( 'Address line 1', 'sureforms' ),
	'address-line2': __( 'Address line 2', 'sureforms' ),
	'address-level2': __( 'City', 'sureforms' ),
	'address-level1': __( 'State or province', 'sureforms' ),
	'postal-code': __( 'Postal code', 'sureforms' ),
	'country-name': __( 'Country', 'sureforms' ),
	bday: __( 'Birthday', 'sureforms' ),
} );

/**
 * Token the frontend prints for each address part when the field sets none.
 * Must match Base::ADDRESS_COMPONENT_AUTOCOMPLETE in inc/fields/base.php.
 *
 * @since 2.14.5
 */
const ADDRESS_COMPONENT_TOKENS = {
	line1: 'address-line1',
	line2: 'address-line2',
	city: 'address-level2',
	state: 'address-level1',
	postal_code: 'postal-code',
};

/**
 * Options for the autocomplete select. When the field is an address part, the
 * empty option is labelled with the token the frontend prints for it.
 *
 * @since 2.14.5
 *
 * @param {string[]} [tokens]           Tokens to offer; all of them by default.
 * @param {string}   [addressComponent] Address part the field collects, if any.
 * @return {Array<{label: string, value: string}>} Select options.
 */
export const getAutocompleteOptions = ( tokens, addressComponent ) => {
	const labels = getTokenLabels();
	const defaultToken = ADDRESS_COMPONENT_TOKENS[ addressComponent ];
	if ( defaultToken ) {
		labels[ '' ] = sprintf(
			/* translators: %s: autocomplete option label, e.g. "Address line 1". */
			__( 'Default (%s)', 'sureforms' ),
			labels[ defaultToken ]
		);
	}

	return ( tokens || Object.keys( labels ) ).map( ( token ) => ( {
		label: labels[ token ],
		value: token,
	} ) );
};

/**
 * Select for the field's autocomplete token, which tells browsers and assistive
 * technology what the field collects.
 *
 * @since 2.14.5
 *
 * @param {Object}   props                    Component props.
 * @param {string}   props.value              The current token.
 * @param {Function} props.setAttributes      Block attribute setter.
 * @param {string[]} [props.tokens]           Tokens to offer; all of them by default.
 * @param {string}   [props.addressComponent] Address part the field collects, if any.
 * @return {JSX.Element} The control.
 */
export default function AutocompleteControl( {
	value,
	setAttributes,
	tokens,
	addressComponent,
} ) {
	return (
		<SRFMSelectControl
			label={ __( 'Autocomplete', 'sureforms' ) }
			layout="stack"
			data={ { value, label: 'autocomplete' } }
			setAttributes={ setAttributes }
			options={ getAutocompleteOptions( tokens, addressComponent ) }
			help={ __(
				'What this field collects, so browsers and assistive technology can fill it in. Choose Off if it is not the visitor’s own information.',
				'sureforms'
			) }
		/>
	);
}
