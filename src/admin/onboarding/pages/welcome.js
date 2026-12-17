import { __ } from '@wordpress/i18n';
import { Text } from '@bsf/force-ui';
import { useOnboardingNavigation } from '../hooks';
import { Divider, FeatureList, FeatureCarousel } from '../components';
import NavigationButtons from '../components/navigation-buttons';
import { getWelcomeSlides } from '../illustrations/welcome-slides';

const trustItems = [
	__( 'Create in 2 Mins', 'sureforms' ),
	__( 'No Coding Required', 'sureforms' ),
	__( 'Works With Any Theme', 'sureforms' ),
];

/**
 * The welcome heading: Guided Setup opened again on a site that already has
 * a form is for another one.
 *
 * @param {boolean} hasForm Whether a form was created on this site.
 * @return {string} Heading.
 */
export const getWelcomeHeading = ( hasForm ) =>
	hasForm
		? __( 'Create another form', 'sureforms' )
		: __( "Let's create your first form", 'sureforms' );

/**
 * The line under the welcome heading: a second form has no first response.
 *
 * @since 2.14.5
 * @param {boolean} hasForm The site already has a form.
 * @return {string} Subtitle.
 */
export const getWelcomeSubtitle = ( hasForm ) =>
	hasForm
		? __( 'Choose a starting point, make it yours, and test it.', 'sureforms' )
		: __(
			'Choose a starting point, make it yours, and test your first response.',
			'sureforms'
		  );

const Welcome = () => {
	const { navigateToNextRoute } = useOnboardingNavigation();

	return (
		<div className="space-y-6">
			<div className="space-y-2 text-center">
				<Text
					as="h2"
					size={ 30 }
					lineHeight={ 38 }
					weight={ 600 }
					color="primary"
				>
					{ getWelcomeHeading( !! srfm_admin?.is_first_form_created ) }
				</Text>
				<Text as="p" size={ 16 } color="secondary">
					{ getWelcomeSubtitle( !! srfm_admin?.is_first_form_created ) }
				</Text>
			</div>

			<FeatureCarousel slides={ getWelcomeSlides() } />

			<NavigationButtons
				containerProps={ { justify: 'center' } }
				continueProps={ {
					onClick: navigateToNextRoute,
					text: __( 'Start building', 'sureforms' ),
				} }
			/>

			<Divider />

			<FeatureList inline size={ 12 } items={ trustItems } />
		</div>
	);
};

export default Welcome;
