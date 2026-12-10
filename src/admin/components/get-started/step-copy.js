import { __ } from '@wordpress/i18n';

/**
 * Wording for the steps that show both in the editor's after-publish
 * checklist and in the dashboard's Get started list, so the two say the
 * same thing for the same step.
 *
 * @since 2.14.5
 */

/**
 * The test response step.
 *
 * @since 2.14.5
 * @return {{title: string, text: string}} Title and detail.
 */
export const testStepCopy = () => ( {
	title: __( 'Submit a test response', 'sureforms' ),
	text: __(
		'Fill in your form and check that the response is saved.',
		'sureforms'
	),
} );

/**
 * The email delivery step.
 *
 * @since 2.14.5
 * @param {'setup'|'fix'|'check'} state Set up a sender, fix a failed one, or
 *                                      check the inbox.
 * @return {{title: string, text: string}} Title and detail.
 */
export const mailStepCopy = ( state ) => {
	if ( 'fix' === state ) {
		return {
			title: __( 'Fix email delivery', 'sureforms' ),
			text: __(
				'Your site could not send the last notification email. Fix it so you hear about every response.',
				'sureforms'
			),
		};
	}
	return {
		title:
			'check' === state
				? __( 'Check your notification email', 'sureforms' )
				: __( 'Set up email delivery', 'sureforms' ),
		text: __(
			'Many hosts block WordPress email. Set up a sender so you hear about every response.',
			'sureforms'
		),
	};
};

/**
 * The email delivery step's button. One label everywhere; SureMail is named
 * on the screen it opens, not here.
 *
 * @since 2.14.5
 * @param {boolean} failed The last notification email could not be sent.
 * @return {string} Button label.
 */
export const mailActionLabel = ( failed ) =>
	failed
		? __( 'Fix email delivery', 'sureforms' )
		: __( 'Set up email delivery', 'sureforms' );

/**
 * The step a payment form needs before it can take money.
 *
 * @since 2.14.5
 * @return {{title: string, text: string, action: string}} Title, detail and button.
 */
export const stripeStepCopy = () => ( {
	title: __( 'Connect Stripe to take payments', 'sureforms' ),
	text: __(
		'Your payment form can only collect money once Stripe is connected',
		'sureforms'
	),
	action: __( 'Connect Stripe', 'sureforms' ),
} );

/**
 * The step that puts the form where visitors can reach it.
 *
 * @since 2.14.5
 * @return {{title: string, text: string, action: string}} Title, detail and button.
 */
export const siteStepCopy = () => ( {
	title: __( 'Add your form to your site', 'sureforms' ),
	text: __(
		'Put it on a page, or turn on its own Instant Form page, so visitors can reach it.',
		'sureforms'
	),
	action: __( 'Add to your site', 'sureforms' ),
} );

/**
 * Whether a step is one the setup needs. The AI offer is optional, and the
 * test response keeps its place in the list but never holds it open: many
 * owners skip it. The server's Get_Started::get_state() uses the same rule
 * to decide whether the dashboard list shows.
 *
 * @since 2.14.5
 * @param {{id: string, optional?: boolean}} item A step.
 * @return {boolean} The step is required.
 */
export const isRequiredStep = ( item ) =>
	! item?.optional && 'test' !== item?.id;

/**
 * Whether a step counts in "N of M done", the one rule the dashboard list and
 * the editor's checklist share.
 *
 * Email delivery counts only once it has needed setting up or fixing during
 * this visit (`mailNeededSetup`, kept true once set): a site where it always
 * worked has no email step to do, and fixing it moves the bar forward
 * instead of dropping the step.
 *
 * @since 2.14.5
 * @param {{id: string, optional?: boolean}} item            A step.
 * @param {boolean}                          mailNeededSetup Email delivery needed work during this visit.
 * @return {boolean} The step counts.
 */
export const countsTowardsDone = ( item, mailNeededSetup ) =>
	isRequiredStep( item ) && ( 'mail' !== item.id || !! mailNeededSetup );
