import { __ } from '@wordpress/i18n';
import { Text } from '@bsf/force-ui';

/**
 * The welcome banner at the top of the first setup screen, whichever step that
 * is. The copy holds for a second visit too, so it never says "first form".
 *
 * @since 2.14.8
 * @return {JSX.Element} The banner.
 */
const Intro = () => (
	<div className="flex items-center gap-4 rounded-lg bg-brand-background-50 px-5 py-4">
		<span
			className="srfm-onboarding-wave text-[32px] leading-10"
			aria-hidden="true"
		>
			👋
		</span>
		<div className="space-y-0.5">
			<Text
				as="h2"
				size={ 20 }
				lineHeight={ 28 }
				weight={ 600 }
				color="primary"
			>
				{ __( 'Welcome to SureForms', 'sureforms' ) }
			</Text>
			<Text as="p" size={ 14 } lineHeight={ 20 } color="secondary">
				{ __(
					'Create a form in about 2 minutes. No coding required, and it works with any theme.',
					'sureforms'
				) }
			</Text>
		</div>
	</div>
);

export default Intro;
