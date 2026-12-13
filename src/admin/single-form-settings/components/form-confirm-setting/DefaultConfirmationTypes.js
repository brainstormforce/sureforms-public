import { useEffect, useRef } from '@wordpress/element';
import { useDebouncedCallback } from 'use-debounce';
import { ConfirmationFields } from '@Admin/shared-components/form-confirmation';
import { getWordPressPages } from '@Utils/Helpers';

/**
 * Form-Level Default Confirmation Types Component
 *
 * Uses shared ConfirmationFields component for consistency with global settings.
 * Adds form-specific features like query parameters and server-side page search.
 *
 * @param {Object}   props
 * @param {Object}   props.data              - Current confirmation data
 * @param {Function} props.setData           - Data setter
 * @param {Array}    props.pageOptions       - WordPress pages for dropdown
 * @param {Function} props.setPageOptions    - Page options setter, fed by the search
 * @param {string}   props.errorMessage      - Validation error message
 * @param {Function} props.setErrorMessage   - Error message setter
 * @param {Function} props.keyValueComponent - Query params UI renderer
 */
const DefaultConfirmationTypes = ( {
	data,
	setData,
	pageOptions,
	setPageOptions,
	setErrorMessage,
	errorMessage,
	keyValueComponent,
} ) => {
	const controllerRef = useRef( null );

	// Each search aborts the one still in flight, so only the latest keyword
	// updates the options. The saved page is always sent so its label stays.
	const handlePageSearch = useDebouncedCallback( ( keyword = '' ) => {
		controllerRef.current?.abort();
		controllerRef.current = new AbortController();
		getWordPressPages( setPageOptions, {
			search: keyword,
			selectedUrl: data?.page_url || '',
			signal: controllerRef.current.signal,
		} );
	}, 300 );

	useEffect( () => {
		return () => {
			handlePageSearch.cancel();
			controllerRef.current?.abort();
		};
	}, [ handlePageSearch ] );

	/**
	 * Handle field change and update parent state.
	 * @param {string} key
	 * @param {*}      value
	 */
	const handleChange = ( key, value ) => {
		setData( { ...data, [ key ]: value } );
	};

	return (
		<ConfirmationFields
			context="form"
			data={ data }
			onChange={ handleChange }
			pageOptions={ pageOptions }
			onPageSearch={ handlePageSearch }
			errorMessage={ errorMessage }
			setErrorMessage={ setErrorMessage }
			showQueryParams={ true }
			renderQueryParams={ keyValueComponent }
		/>
	);
};

export default DefaultConfirmationTypes;
