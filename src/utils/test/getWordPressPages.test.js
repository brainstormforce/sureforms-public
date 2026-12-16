/* eslint-env jest */
/**
 * getWordPressPages() backs the redirect-page search. Each keystroke aborts
 * the previous request, and the newer request owns the option list: an
 * aborted request must leave the list alone, or the open dropdown empties and
 * the selected page's label disappears until the newer response lands.
 */
jest.mock( '@wordpress/editor', () => ( { store: {} } ), { virtual: true } );
jest.mock( '@wordpress/block-editor', () => ( { store: {} } ), {
	virtual: true,
} );
jest.mock( '@wordpress/blocks', () => ( { store: {} } ), { virtual: true } );
jest.mock( '@bsf/force-ui', () => ( { toast: {} } ) );
jest.mock(
	'@wordpress/data',
	() => ( { select: () => ( {} ), useSelect: () => ( {} ) } ),
	{ virtual: true }
);
jest.mock( '@wordpress/api-fetch', () => jest.fn() );

import apiFetch from '@wordpress/api-fetch';
import { getWordPressPages } from '../Helpers';

describe( 'getWordPressPages', () => {
	beforeEach( () => apiFetch.mockReset() );

	it( 'leaves the options untouched when its request was aborted', async () => {
		const controller = new AbortController();
		controller.abort();
		apiFetch.mockRejectedValue(
			new DOMException( 'aborted', 'AbortError' )
		);
		const setPageOptions = jest.fn();

		await getWordPressPages( setPageOptions, {
			signal: controller.signal,
		} );

		expect( setPageOptions ).not.toHaveBeenCalled();
	} );

	it( 'clears the options when the request fails for another reason', async () => {
		apiFetch.mockRejectedValue( new Error( 'network' ) );
		const setPageOptions = jest.fn();

		await getWordPressPages( setPageOptions, {
			signal: new AbortController().signal,
		} );

		expect( setPageOptions ).toHaveBeenCalledWith( [] );
	} );

	it( 'sets the returned items', async () => {
		apiFetch.mockResolvedValue( {
			items: [ { label: 'Home', value: 'https://example.com/' } ],
		} );
		const setPageOptions = jest.fn();

		await getWordPressPages( setPageOptions );

		expect( setPageOptions ).toHaveBeenCalledWith( [
			{ label: 'Home', value: 'https://example.com/' },
		] );
	} );
} );
