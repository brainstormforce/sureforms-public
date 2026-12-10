import { __ } from '@wordpress/i18n';

/**
 * Goals in the order shown. Each `id` is a template category id
 * (Form_Templates::all_categories()), so the last step can open the template
 * library filtered to it; `other` opens the regular Add New Form screen.
 *
 * @since 2.14.5
 */
export const GOALS = [
	{
		id: 'contact',
		label: __( 'Contact or enquiry', 'sureforms' ),
	},
	{
		id: 'payments',
		label: __( 'Payment or order', 'sureforms' ),
	},
	{
		id: 'signup',
		label: __( 'Application or sign-up', 'sureforms' ),
	},
	{
		id: 'booking',
		label: __( 'Event registration or booking request', 'sureforms' ),
	},
	{
		id: 'feedback',
		label: __( 'Survey or feedback', 'sureforms' ),
	},
	{
		id: 'quizzes',
		label: __( 'Quiz or poll', 'sureforms' ),
	},
	{
		id: 'other',
		label: __( 'Browse all templates', 'sureforms' ),
	},
];

/**
 * Goals this site can start from: those whose template category has at
 * least one template it can use (Form_Templates::get_usable_counts()), plus
 * `other`. A free site is never offered a goal that only has locked
 * templates. Without the counts, every goal is offered.
 *
 * @since 2.14.5
 * @param {Object|undefined} usableCounts Category id => usable templates.
 * @return {Array} Goals to show.
 */
export const getAvailableGoals = ( usableCounts ) => {
	if ( ! usableCounts || 'object' !== typeof usableCounts ) {
		return GOALS;
	}
	return GOALS.filter(
		( { id } ) => 'other' === id || Number( usableCounts[ id ] ) > 0
	);
};

/**
 * Where the first form starts, from what the owner did in the setup: open
 * the forms they imported, browse templates for the goal they picked, or the
 * regular Add New Form screen.
 *
 * @since 2.14.5
 * @param {Object}  analytics       Onboarding analytics state.
 * @param {boolean} isPremiumSite   Whether a paid plan is active; free sites open on free templates.
 * @param {Object}  usableCounts    Usable templates per category, as for getAvailableGoals().
 * @param {boolean} stripeConnected Whether Stripe is connected; payment forms need it to take money.
 * @return {{text: string, description: string, path: string, fromSetup: (boolean|undefined)}} Next step; `fromSetup` when the form starts straight from the setup.
 */
export const getNextStep = (
	analytics,
	isPremiumSite = false,
	usableCounts = undefined,
	stripeConnected = true
) => {
	if ( analytics?.migrationResult?.imported > 0 ) {
		return {
			text: __( 'Open Your Imported Forms', 'sureforms' ),
			description: __(
				'Your forms are in SureForms now. Your original forms stay unchanged. Review one, then publish it when it looks right.',
				'sureforms'
			),
			path: 'admin.php?page=sureforms_forms',
		};
	}

	const goal = getAvailableGoals( usableCounts ).find(
		( { id } ) => id === analytics?.goal && 'other' !== id
	);
	if ( goal ) {
		// Payment templates can't take money until Stripe is connected; say
		// so now rather than after the form is built.
		let description = __(
			'SureForms is set up. Pick a ready-made template to start from, then change anything you like.',
			'sureforms'
		);
		if ( 'payments' === goal.id && ! stripeConnected ) {
			description = __(
				'SureForms is set up. Pick a payment template to start from. To take real payments, connect Stripe; the form shows you how once it is built.',
				'sureforms'
			);
		}
		return {
			text: __( 'Choose a Starting Template', 'sureforms' ),
			description,
			// A free site opens on its free templates only, so the first
			// thing it sees is something it can use.
			path: `admin.php?page=add-new-form&view=templates&category=${
				goal.id
			}${ isPremiumSite ? '' : '&plan=free' }`,
			fromSetup: true,
		};
	}

	return {
		text: __( 'Build Your First Form', 'sureforms' ),
		description: __(
			'SureForms is set up. Create your first form with AI, from a template, or from scratch.',
			'sureforms'
		),
		path: 'admin.php?page=add-new-form',
	};
};
