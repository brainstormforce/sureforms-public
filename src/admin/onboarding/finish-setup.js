import apiFetch from '@wordpress/api-fetch';

/**
 * Close the setup for good and save what the owner chose.
 *
 * Shared by every way out of the one-screen setup: the server marks setup
 * done (so it stops opening on the dashboard) and keeps the analytics blob
 * for onboarding_completed.
 *
 * @since x.x.x
 * @param {Object} analytics Onboarding analytics from state.
 * @param {Object} extra     Keys to add or override, e.g. setupChoice.
 * @return {Promise} Resolves once the server has saved it.
 */
const finishSetup = ( analytics, extra = {} ) => {
	apiFetch( {
		url: srfm_admin.ajax_url,
		method: 'POST',
		headers: {
			'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
		},
		body: new URLSearchParams( {
			action: 'sureforms_accept_cta',
			pointer_nonce: srfm_admin.pointer_nonce,
		} ).toString(),
	} ).catch( () => {} );

	return apiFetch( {
		path: '/sureforms/v1/onboarding/set-status',
		method: 'POST',
		data: {
			completed: 'yes',
			analyticsData: {
				...analytics,
				completed: true,
				exitedEarly: false,
				...extra,
			},
		},
	} );
};

export default finishSetup;
