/**
 * The setup is one screen (pages/start.js). The wizard steps it replaced stay
 * in the codebase but are no longer routed: their jobs moved to the
 * dashboard's Get started list and the editor's after-publish panel.
 *
 * @since x.x.x
 */
const ONBOARDING_ROUTES_CONFIG = [
	{
		url: '/onboarding/start',
		index: true,
	},
];

export default ONBOARDING_ROUTES_CONFIG;
