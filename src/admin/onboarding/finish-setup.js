import apiFetch from '@wordpress/api-fetch';
import { clearOnboardingStorage } from './onboarding-state';

/**
 * Close the setup for good and save what the owner chose.
 *
 * Shared by every way out of the one-screen setup: the server marks setup
 * done (so it stops opening on the dashboard) and keeps the analytics blob
 * for onboarding_completed.
 *
 * @since 2.14.5
 * @param {Object} analytics Onboarding analytics from state.
 * @param {Object} extra     Keys to add or override, e.g. setupChoice.
 * @return {Promise} Resolves once the server has saved it.
 */
const finishSetup = async ( analytics, extra = {} ) => {
	// One after the other: both requests rewrite the same srfm_options row, and
	// sent together the slower one could put back the copy it read before the
	// other saved, losing onboarding_completed.
	await apiFetch( {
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

	const saved = await apiFetch( {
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
	// The goal is kept for the tab session; a later setup starts clean.
	clearOnboardingStorage();
	return saved;
};

export default finishSetup;
