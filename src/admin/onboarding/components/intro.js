import { __ } from '@wordpress/i18n';
import Header from './header';
import Divider from './divider';

/**
 * The short introduction at the top of the first setup screen, whichever step
 * that is. The copy holds for a second visit too, so it never says "first form".
 *
 * @since x.x.x
 * @return {JSX.Element} The introduction.
 */
const Intro = () => (
	<>
		<Header
			tag="h2"
			align="center"
			title={
				<>
					{ __( 'Welcome to SureForms', 'sureforms' ) }{ ' ' }
					<span className="srfm-onboarding-wave" aria-hidden="true">
						👋
					</span>
				</>
			}
			description={ __(
				'Create a form in about 2 minutes. No coding required, and it works with any theme.',
				'sureforms'
			) }
		/>
		<Divider />
	</>
);

export default Intro;
