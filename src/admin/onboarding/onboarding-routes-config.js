/**
 * The guided setup: Welcome, then what to build (or, when another form plugin
 * has forms to bring over, Import first), then a ready-to-start screen with
 * templates for the goal and AI. Testing, email delivery, AI and the other
 * checks moved to the editor's after-publish panel and the dashboard's Get
 * started list.
 *
 * `step` is the number shown in the progress bar. Import and Goal share step
 * 2: Import takes Goal's place, and "Create a new form" moves on to Goal.
 *
 * @since x.x.x
 */
const ONBOARDING_ROUTES_CONFIG = [
	{
		url: '/onboarding/welcome',
		index: true,
		step: 1,
	},
	{
		url: '/onboarding/import-forms',
		step: 2,
	},
	{
		url: '/onboarding/goal',
		step: 2,
	},
	{
		url: '/onboarding/ready',
		step: 3,
	},
];

export default ONBOARDING_ROUTES_CONFIG;
