import { __ } from '@wordpress/i18n';
import { createInterpolateElement } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Checkbox } from '@bsf/force-ui';
import { useOnboardingState } from '../onboarding-state';

/**
 * Save the usage tracking choice. A failed save leaves the setting as it was
 * and never gets in the way of setup.
 *
 * @since 2.14.8
 * @param {boolean} enabled Whether usage may be shared.
 * @return {Promise} Resolves when done, saved or not.
 */
export const saveUsageOptin = ( enabled ) =>
	apiFetch( {
		path: '/sureforms/v1/onboarding/usage-optin',
		method: 'POST',
		data: { enabled },
	} ).catch( () => {} );

/**
 * The usage tracking checkbox at the bottom of the second setup screen: the
 * templates, or the import result. Unticking it is saved straight away, so it
 * holds however the owner leaves. A tick only counts once they finish from
 * that screen, which saves it then.
 *
 * @since 2.14.8
 * @param {Object}  props
 * @param {boolean} props.disabled Whether setup is already closing.
 * @return {JSX.Element} The checkbox.
 */
const UsageOptin = ( { disabled } ) => {
	const [ { usageOptin }, actions ] = useOnboardingState();

	const handleChange = ( enabled ) => {
		actions.setUsageOptin( enabled );
		if ( ! enabled ) {
			saveUsageOptin( false );
		}
	};

	return (
		<Checkbox
			checked={ usageOptin }
			onChange={ handleChange }
			disabled={ disabled }
			size="sm"
			label={ {
				heading: (
					<span className="text-xs font-normal text-text-secondary">
						{ createInterpolateElement(
							__(
								'Stay in the loop and help shape SureForms! Get feature updates, and help us in betterment of SureForms by sharing how you use the plugin. <a>Privacy Policy</a>.',
								'sureforms'
							),
							{
								a: (
									<a
										href={
											srfm_admin?.privacy_policy_url ||
											'https://sureforms.com/privacy-policy/'
										}
										target="_blank"
										rel="noopener noreferrer"
										className="underline text-button-primary hover:text-button-primary-hover"
									>
										{ __( 'Privacy Policy', 'sureforms' ) }
									</a>
								),
							}
						) }
					</span>
				),
			} }
		/>
	);
};

export default UsageOptin;
