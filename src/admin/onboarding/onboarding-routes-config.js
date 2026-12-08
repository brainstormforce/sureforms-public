import { __ } from '@wordpress/i18n';

/**
 * The guided setup: Welcome, then what to build (or, when another form plugin
 * has forms to bring over, Import first), then a ready-to-start screen with
 * templates for the goal and AI. Testing, email delivery, AI and the other
 * checks moved to the editor's after-publish panel and the dashboard's Get
 * started list.
 *
 * `step` is the number shown in the progress bar and `label` the text under
 * it. Welcome is step 0: the bar starts on the next screen. Import and Goal
 * share step 1: Import takes Goal's place, and "Create a new form" moves on
 * to Goal.
 *
 * @since 2.14.5
 */
const ONBOARDING_ROUTES_CONFIG = [
	{
		url: '/onboarding/welcome',
		index: true,
		step: 0,
	},
	{
		url: '/onboarding/import-forms',
		step: 1,
		label: __( 'Import', 'sureforms' ),
	},
	{
		url: '/onboarding/goal',
		step: 1,
		label: __( 'Goal', 'sureforms' ),
	},
	{
		url: '/onboarding/ready',
		step: 2,
		label: __( 'Template', 'sureforms' ),
	},
];

export default ONBOARDING_ROUTES_CONFIG;
