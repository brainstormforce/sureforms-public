import { __ } from '@wordpress/i18n';
import { Button, Container, Label, Title } from '@bsf/force-ui';

/**
 * Shown after the owner left the guided setup with "I'll do this later":
 * one click takes them back to it. Gone once the setup is finished.
 *
 * @since 2.14.5
 */
const ResumeSetup = () => {
	if ( ! srfm_admin?.onboarding_resume ) {
		return null;
	}

	return (
		<Container
			direction="column"
			className="w-full gap-3 rounded-xl border-0.5 border-solid border-border-subtle bg-background-primary p-6 shadow-sm"
		>
			<Title
				size="sm"
				tag="h3"
				title={ __( 'Pick up where you left off', 'sureforms' ) }
			/>
			<Label size="sm" variant="neutral" className="font-normal">
				{ __(
					'The guided setup helps you choose a form type and start from a matching template.',
					'sureforms'
				) }
			</Label>
			<div>
				<Button
					size="sm"
					variant="primary"
					tag="a"
					className="no-underline hover:no-underline focus:no-underline"
					href={ `${ srfm_admin?.sureforms_dashboard_url }#/onboarding/welcome` }
				>
					{ __( 'Resume guided setup', 'sureforms' ) }
				</Button>
			</div>
		</Container>
	);
};

export default ResumeSetup;
