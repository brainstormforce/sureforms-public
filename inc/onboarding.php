<?php
/**
 * Onboarding Class
 *
 * Handles the onboarding process for the SureForms plugin.
 *
 * @package sureforms
 */

namespace SRFM\Inc;

use SRFM\Inc\Global_Settings\Global_Settings;
use SRFM\Inc\Traits\Get_Instance;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Onboarding Class
 *
 * Handles the onboarding process for the SureForms plugin.
 */
class Onboarding {
	use Get_Instance;

	/**
	 * User-meta key recording that the user dismissed the migration
	 * banner on the Forms listing page. The banner stays gone until a
	 * fresh install or a manual delete of the meta.
	 *
	 * @since 2.11.0
	 */
	public const MIGRATION_BANNER_DISMISSED_META_KEY = 'srfm_onboarding_migration_banner_dismissed';

	/**
	 * Option holding the steps reached so far, saved as each one opens.
	 *
	 * The analytics blob is only saved on Finish or Exit, so an owner who
	 * closes the tab mid-setup leaves no trace. This option fills that gap
	 * and feeds the `onboarding_abandoned` event in admin/analytics.php.
	 *
	 * @since 2.14.5
	 */
	public const PROGRESS_KEY = 'onboarding_progress';

	/**
	 * Step slugs the progress endpoint accepts. Anything else is dropped so
	 * the option can only ever hold known values. Slugs of steps that are no
	 * longer shown ('start', 'welcome') stay, so progress saved by an earlier
	 * version is still reported.
	 *
	 * @since 2.14.5
	 */
	public const STEPS = [
		'start',
		'welcome',
		'goal',
		'ready',
		'connect',
		'email-delivery',
		'premium-features',
		'import-forms',
		'cache-conflict',
		'user-details',
		'done',
	];

	/**
	 * Answers to "What made you leave?" on Exit Guided Setup.
	 *
	 * @since 2.14.5
	 */
	// build_now and no_account are no longer offered; kept so older answers
	// still validate.
	public const EXIT_REASONS = [ 'explore', 'later', 'build_now', 'no_account', 'other' ];

	/**
	 * Ways out of the setup: a template picked for the goal, AI, a blank form,
	 * the Add New Form screen (no goal, or "Something else"), the owner's
	 * imported forms, or skip.
	 *
	 * @since 2.14.5
	 */
	public const SETUP_CHOICES = [ 'goal_template', 'ai', 'scratch', 'add_new', 'import', 'skip' ];

	/**
	 * Answers to "What brings you here today?" when the setup is skipped.
	 *
	 * @since 2.14.5
	 */
	public const SKIP_REASONS = [ 'exploring', 'build_myself', 'too_many_steps', 'something_else' ];

	/**
	 * Onboarding completion setting key.
	 *
	 * @var string
	 */
	private $onboarding_status_key = 'onboarding_completed';

	/**
	 * Constructor — wire the dismiss-migration-banner REST endpoint via
	 * the existing `srfm_rest_api_endpoints` filter. Keeps the route
	 * registration consistent with the migrator + rest-api modules.
	 *
	 * @since 2.11.0
	 */
	public function __construct() {
		add_filter( 'srfm_rest_api_endpoints', [ $this, 'register_routes' ] );
	}

	/**
	 * Append onboarding-related REST routes to the SureForms registry.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,array<string,mixed>> $endpoints Existing registry.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_routes( $endpoints ) {
		if ( ! is_array( $endpoints ) ) {
			$endpoints = [];
		}
		$endpoints['user-meta/dismiss-migration-banner'] = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_dismiss_migration_banner' ],
			// Dismissing one's own banner is a per-user UX-preference write, so a
			// logged-in check is the right scope (not the heavier manage_options
			// the migrator endpoints need to create posts) — review #6.
			'permission_callback' => static function () {
				return is_user_logged_in();
			},
		];
		$endpoints['onboarding/step']        = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_record_step' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'step' => [
					'required' => true,
					'type'     => 'string',
					'enum'     => self::STEPS,
				],
				'goal' => [
					'required' => false,
					'type'     => 'string',
				],
			],
		];
		$endpoints['onboarding/usage-optin'] = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_save_usage_optin' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'enabled' => [
					'required' => true,
					'type'     => 'boolean',
				],
			],
		];
		return $endpoints;
	}

	/**
	 * Whether the usage tracking checkbox starts ticked: yes on a site that
	 * never chose or already shares usage, no on one that turned it off.
	 *
	 * @since 2.14.8
	 *
	 * @return bool
	 */
	public static function is_usage_optin_preselected() {
		return in_array( get_option( 'sureforms_usage_optin', false ), [ false, 'yes' ], true );
	}

	/**
	 * REST callback - save the usage tracking choice made in the setup. The
	 * same setting as Settings > General > "Help shape the future of SureForms".
	 *
	 * @since 2.14.8
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_save_usage_optin( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'srfm_invalid_nonce',
				__( 'Invalid or missing security token.', 'sureforms' ),
				[ 'status' => 403 ]
			);
		}

		// Anything but a real true turns tracking off.
		Global_Settings::update_bsf_analytics( true === $request->get_param( 'enabled' ) );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * REST callback - record that a setup step was shown.
	 *
	 * @since 2.14.5
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_record_step( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'srfm_invalid_nonce',
				__( 'Invalid or missing security token.', 'sureforms' ),
				[ 'status' => 403 ]
			);
		}

		$this->record_step(
			Helper::get_string_value( $request->get_param( 'step' ) ),
			$request->has_param( 'goal' ) ? Helper::get_string_value( $request->get_param( 'goal' ) ) : null
		);

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * Add a step to the saved progress and mark it as the latest one.
	 *
	 * Steps keep the order they were first reached; going back to an earlier
	 * step moves `last_step` but does not reorder the list.
	 *
	 * @since 2.14.5
	 *
	 * @param string      $step Step slug, one of self::STEPS.
	 * @param string|null $goal Goal picked so far ('' when cleared), or null to keep the saved one.
	 * @return void
	 */
	public function record_step( $step, $goal = null ) {
		if ( ! in_array( $step, self::STEPS, true ) ) {
			return;
		}

		$progress = $this->get_progress();
		$now      = time();

		if ( ! in_array( $step, $progress['steps'], true ) ) {
			$progress['steps'][] = $step;
		}
		$progress['last_step'] = $step;
		$progress['started']   = $progress['started'] ? $progress['started'] : $now;
		$progress['last_seen'] = $now;

		// Kept for onboarding_abandoned: the goal otherwise only lives in the
		// browser until setup is finished.
		if ( null !== $goal ) {
			$progress['goal'] = substr( sanitize_key( $goal ), 0, 32 );
		}

		Helper::update_srfm_option( self::PROGRESS_KEY, $progress );
	}

	/**
	 * The saved progress, with every key present and of a known type.
	 *
	 * @since 2.14.5
	 *
	 * @return array{steps: array<int,string>, last_step: string, started: int, last_seen: int, goal: string}
	 */
	public function get_progress() {
		$saved = Helper::get_srfm_option( self::PROGRESS_KEY, [] );
		$saved = is_array( $saved ) ? $saved : [];
		$steps = isset( $saved['steps'] ) && is_array( $saved['steps'] ) ? $saved['steps'] : [];

		return [
			'steps'     => array_values( array_intersect( $steps, self::STEPS ) ),
			'last_step' => isset( $saved['last_step'] ) && in_array( $saved['last_step'], self::STEPS, true ) ? $saved['last_step'] : '',
			'started'   => isset( $saved['started'] ) ? Helper::get_integer_value( $saved['started'] ) : 0,
			'last_seen' => isset( $saved['last_seen'] ) ? Helper::get_integer_value( $saved['last_seen'] ) : 0,
			'goal'      => isset( $saved['goal'] ) ? sanitize_key( Helper::get_string_value( $saved['goal'] ) ) : '',
		];
	}

	/**
	 * REST callback — persist the dismissal flag on the current user's
	 * meta so the migration banner stays gone across reloads.
	 *
	 * @since 2.11.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_dismiss_migration_banner( $request ) {
		// Verify the REST nonce, matching the migrator callbacks' convention
		// (the JS sends X-WP-Nonce via apiFetch) — review #3.
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'srfm_invalid_nonce',
				__( 'Invalid or missing security token.', 'sureforms' ),
				[ 'status' => 403 ]
			);
		}
		// permission_callback (is_user_logged_in) guarantees a real user here.
		update_user_meta( get_current_user_id(), self::MIGRATION_BANNER_DISMISSED_META_KEY, '1' );
		return new WP_REST_Response(
			[ 'dismissed' => true ],
			200
		);
	}

	/**
	 * Whether the current user has dismissed the migration banner.
	 * Surfaced to the admin React app via `srfm_admin.migration_banner_dismissed`.
	 *
	 * @since 2.11.0
	 *
	 * @return bool
	 */
	public function is_migration_banner_dismissed() {
		$user_id = get_current_user_id();
		if ( 0 === $user_id ) {
			return false;
		}
		return (bool) get_user_meta( $user_id, self::MIGRATION_BANNER_DISMISSED_META_KEY, true );
	}

	/**
	 * Set onboarding completion status.
	 *
	 * @since 1.9.1
	 * @param string $completed Whether the onboarding is completed.
	 * @return void
	 */
	public function set_onboarding_status( $completed = 'no' ) {
		Helper::update_srfm_option( $this->onboarding_status_key, $completed );
	}

	/**
	 * Get onboarding completion status.
	 *
	 * @since 1.9.1
	 * @return bool
	 */
	public function get_onboarding_status() {
		return Helper::get_srfm_option( $this->onboarding_status_key, 'no' ) === 'yes';
	}
}
