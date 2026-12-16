import { useLayoutEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

/**
 * Tailwind, and so Force UI, styles apply inside #srfm-dialog-root on every
 * SureForms screen, the block editor included: dialogs render there.
 *
 * @return {HTMLElement|null} Portal root, once it exists.
 */
export const useDialogRoot = () => {
	const [ root, setRoot ] = useState( null );
	useLayoutEffect( () => {
		let element = document.getElementById( 'srfm-dialog-root' );
		if ( ! element ) {
			element = document.createElement( 'div' );
			element.id = 'srfm-dialog-root';
			document.body.appendChild( element );
		}
		setRoot( element );
	}, [] );
	return root;
};

/**
 * Record a way the owner shared a form (Get_Started::SHARE_ACTIONS). Sent
 * only when the site allows usage tracking, like every SureForms event.
 *
 * @param {string} share   instant_on, instant_off, link_copied, live_viewed or shortcode_copied.
 * @param {string} surface editor or dashboard.
 */
export const trackShare = ( share, surface ) =>
	apiFetch( {
		path: '/sureforms/v1/get-started/share',
		method: 'POST',
		data: { share, surface },
	} ).catch( () => {} );

/**
 * A form's shortcode.
 *
 * @param {number} formId Form ID.
 * @return {string} Shortcode.
 */
export const formShortcode = ( formId ) => `[sureforms id="${ formId }"]`;

/**
 * Open a page in a new tab once its address is known. The tab is opened in
 * the click itself, so popup blockers allow it, and pointed at the page when
 * the request answers.
 *
 * @param {Function} request Returns a promise for { edit_url }.
 * @return {Promise} The request.
 */
export const openInNewTab = ( request ) => {
	const tab = window.open( '', '_blank' );
	return request()
		.then( ( res ) => {
			if ( ! res?.edit_url ) {
				throw res;
			}
			if ( tab ) {
				tab.opener = null;
				tab.location.href = res.edit_url;
			} else {
				window.location.href = res.edit_url;
			}
			return res;
		} )
		.catch( ( error ) => {
			tab?.close();
			throw error;
		} );
};
