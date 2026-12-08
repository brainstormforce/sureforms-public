import { useNavigate } from 'react-router-dom';
import { EmailDelivery } from '../onboarding';
import { OnboardingProvider } from '../onboarding/onboarding-state';

/**
 * The setup's email delivery step on its own (#/email-setup): install SureMail
 * and connect a free SureContact account, as setup used to. Opened in a popup
 * from the editor's after-publish panel and from the dashboard's Get started
 * list.
 *
 * In the popup it tells the editor it is done, which closes it; opened as a
 * page it goes back to the dashboard.
 *
 * @since 2.14.5
 * @return {JSX.Element} Email setup screen.
 */
const EmailSetup = () => {
	const navigate = useNavigate();
	const inPopup = window.parent !== window;

	const done = ( action ) => {
		if ( inPopup ) {
			window.parent.postMessage(
				{ type: 'srfm-mail-done', action },
				window.location.origin
			);
			return;
		}
		navigate( '/' );
	};

	return (
		<OnboardingProvider>
			<div className="bg-background-secondary min-h-full p-7 [@media(max-height:820px)]:py-3">
				<div className="w-full max-w-2xl border-0.5 border-solid border-border-subtle bg-background-primary shadow-sm rounded-xl mx-auto p-6">
					<EmailDelivery onLeave={ done } />
				</div>
			</div>
		</OnboardingProvider>
	);
};

export default EmailSetup;
