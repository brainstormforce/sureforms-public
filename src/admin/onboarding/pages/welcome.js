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
					{ __( "Let's create your first form", 'sureforms' ) }
				</Text>
				<Text as="p" size={ 16 } color="secondary">
					{ __(
						'Choose a starting point, make it yours, and test your first response.',
						'sureforms'
					) }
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
