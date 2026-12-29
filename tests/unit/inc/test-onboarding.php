<?php
/**
 * Class Test_Onboarding_Migration_Banner_Rest
 *
 * Covers the dismiss-migration-banner REST endpoint registered by the
 * Onboarding class. The endpoint persists a per-user flag the Forms
 * listing page reads to keep the migration banner hidden after dismissal.
 *
 * @package sureforms
 */

use SRFM\Inc\Helper;
use SRFM\Inc\Onboarding;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class Test_Onboarding_Migration_Banner_Rest extends TestCase {
	/**
	 * Saved setup progress before the test, put back afterwards: this class
	 * has no DB rollback.
	 *
	 * @var mixed
	 */
	private $progress_backup;

	/**
	 * Start every test with no saved setup progress.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->progress_backup = Helper::get_srfm_option( Onboarding::PROGRESS_KEY, [] );
		Helper::update_srfm_option( Onboarding::PROGRESS_KEY, [] );
	}

	/**
	 * @return void
	 */
	public function tear_down() {
		Helper::update_srfm_option( Onboarding::PROGRESS_KEY, $this->progress_backup );
		delete_user_meta( 1, Onboarding::MIGRATION_BANNER_DISMISSED_META_KEY );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * register_routes() appends the dismiss-migration-banner route to the
	 * SureForms REST endpoint registry passed in via the filter.
	 *
	 * @return void
	 */
	public function test_register_routes() {
		$endpoints = $this->instance()->register_routes( [] );
		$this->assertArrayHasKey(
			'user-meta/dismiss-migration-banner',
			$endpoints
		);
		$this->assertSame(
			'POST',
			$endpoints['user-meta/dismiss-migration-banner']['methods']
		);
	}

	/**
	 * register_routes() preserves any pre-existing endpoints — it must be
	 * additive so other modules wired to the same filter keep working.
	 *
	 * @return void
	 */
	public function test_register_routes_preserves_existing_endpoints() {
		$endpoints = $this->instance()->register_routes(
			[
				'existing/endpoint' => [
					'methods'             => 'GET',
					'callback'            => '__return_true',
					'permission_callback' => '__return_true',
				],
			]
		);
		$this->assertArrayHasKey( 'existing/endpoint', $endpoints );
		$this->assertArrayHasKey(
			'user-meta/dismiss-migration-banner',
			$endpoints
		);
	}

	/**
	 * rest_dismiss_migration_banner() persists the flag for the logged-in
	 * user and returns a 200 response with `dismissed: true`.
	 *
	 * @return void
	 */
	public function test_rest_dismiss_migration_banner_persists_flag() {
		$response = $this->instance()->rest_dismiss_migration_banner(
			$this->authed_request()
		);
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['dismissed'] );
		$this->assertTrue(
			$this->instance()->is_migration_banner_dismissed()
		);
	}

	/**
	 * A request without a valid REST nonce is rejected with a 403 — the
	 * endpoint verifies X-WP-Nonce like its sibling migrator callbacks.
	 * (Anonymous callers are blocked earlier by the route's
	 * is_user_logged_in permission_callback.)
	 *
	 * @return void
	 */
	public function test_rest_dismiss_migration_banner_requires_nonce() {
		wp_set_current_user( 1 );
		$request  = new WP_REST_Request(); // No X-WP-Nonce header.
		$response = $this->instance()->rest_dismiss_migration_banner( $request );
		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame(
			403,
			$response->get_error_data()['status']
		);
	}

	/**
	 * is_migration_banner_dismissed() returns false when the meta is
	 * absent and true after it has been set.
	 *
	 * @return void
	 */
	public function test_is_migration_banner_dismissed_reflects_meta() {
		wp_set_current_user( 1 );
		$this->assertFalse( $this->instance()->is_migration_banner_dismissed() );
		update_user_meta(
			1,
			Onboarding::MIGRATION_BANNER_DISMISSED_META_KEY,
			'1'
		);
		$this->assertTrue( $this->instance()->is_migration_banner_dismissed() );
	}

	/**
	 * The onboarding/step route is registered for POST, only accepts the
	 * known step slugs and is closed to users who cannot manage SureForms.
	 *
	 * @return void
	 */
	public function test_rest_record_step_route_is_limited_to_admins() {
		$route = $this->instance()->register_routes( [] )['onboarding/step'];

		$this->assertSame( 'POST', $route['methods'] );
		$this->assertSame( [ $this->instance(), 'rest_record_step' ], $route['callback'] );
		$this->assertSame( Onboarding::STEPS, $route['args']['step']['enum'] );
		$this->assertTrue( $route['args']['step']['required'] );

		$subscriber = (int) wp_insert_user(
			[
				'user_login' => 'srfm_onboarding_sub_' . wp_rand(),
				'user_pass'  => wp_generate_password(),
				'role'       => 'subscriber',
			]
		);
		wp_set_current_user( $subscriber );
		$denied = call_user_func( $route['permission_callback'] );
		wp_set_current_user( 1 );
		$allowed = call_user_func( $route['permission_callback'] );
		wp_delete_user( $subscriber );

		$this->assertInstanceOf( WP_Error::class, $denied );
		$this->assertTrue( $allowed );
	}

	/**
	 * The step REST callback saves the step and goal sent and answers success.
	 *
	 * @return void
	 */
	public function test_rest_record_step_saves_the_step_and_goal() {
		$request = $this->authed_request();
		$request->set_param( 'step', 'goal' );
		$request->set_param( 'goal', 'Booking' );

		$response = $this->instance()->rest_record_step( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ 'success' => true ], $response->get_data() );

		$progress = $this->instance()->get_progress();
		$this->assertSame( [ 'goal' ], $progress['steps'] );
		$this->assertSame( 'goal', $progress['last_step'] );
		$this->assertSame( 'booking', $progress['goal'] );
	}

	/**
	 * A step sent without a goal keeps the goal saved earlier.
	 *
	 * @return void
	 */
	public function test_rest_record_step_without_a_goal_keeps_the_saved_one() {
		$this->instance()->record_step( 'goal', 'contact' );

		$request = $this->authed_request();
		$request->set_param( 'step', 'ready' );
		$this->instance()->rest_record_step( $request );

		$progress = $this->instance()->get_progress();
		$this->assertSame( [ 'goal', 'ready' ], $progress['steps'] );
		$this->assertSame( 'ready', $progress['last_step'] );
		$this->assertSame( 'contact', $progress['goal'] );
	}

	/**
	 * Without a valid REST nonce the step is refused with a 403 and nothing
	 * is saved.
	 *
	 * @return void
	 */
	public function test_rest_record_step_requires_nonce() {
		wp_set_current_user( 1 );
		$request = new WP_REST_Request();
		$request->set_header( 'X-WP-Nonce', 'not-a-nonce' );
		$request->set_param( 'step', 'welcome' );

		$response = $this->instance()->rest_record_step( $request );

		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'srfm_invalid_nonce', $response->get_error_code() );
		$this->assertSame( 403, $response->get_error_data()['status'] );
		$this->assertSame( [], $this->instance()->get_progress()['steps'] );
	}

	/**
	 * Recording a step keeps the first-reached order, moves last_step on a
	 * revisit, keeps the start time and ignores unknown slugs.
	 *
	 * @return void
	 */
	public function test_record_step_keeps_order_and_start_time() {
		$started = time() - HOUR_IN_SECONDS;
		Helper::update_srfm_option(
			Onboarding::PROGRESS_KEY,
			[
				'steps'     => [ 'welcome' ],
				'last_step' => 'welcome',
				'started'   => $started,
				'last_seen' => $started,
			]
		);

		$this->instance()->record_step( 'connect' );
		$this->instance()->record_step( 'welcome' );
		$this->instance()->record_step( 'not-a-step' );

		$progress = $this->instance()->get_progress();
		$this->assertSame( [ 'welcome', 'connect' ], $progress['steps'] );
		$this->assertSame( 'welcome', $progress['last_step'] );
		$this->assertSame( $started, $progress['started'], 'The start time is kept from the first step.' );
		$this->assertGreaterThan( $started, $progress['last_seen'] );
	}

	/**
	 * Recording a step sanitizes the goal and caps it at 32 characters; an
	 * unknown step saves nothing, goal included.
	 *
	 * @return void
	 */
	public function test_record_step_sanitizes_and_caps_the_goal() {
		$this->instance()->record_step( 'nope', 'ignored' );
		$this->assertSame( [], Helper::get_srfm_option( Onboarding::PROGRESS_KEY, [] ), 'An unknown step writes nothing.' );

		$this->instance()->record_step( 'goal', str_repeat( 'Ab', 30 ) . '<script>' );

		$saved = Helper::get_srfm_option( Onboarding::PROGRESS_KEY, [] );
		$this->assertSame( str_repeat( 'ab', 16 ), $saved['goal'] );
		$this->assertSame( 32, strlen( $saved['goal'] ) );
	}

	/**
	 * The saved progress has every key with its type when nothing is saved.
	 *
	 * @return void
	 */
	public function test_get_progress_defaults_when_nothing_is_saved() {
		$expected = [
			'steps'     => [],
			'last_step' => '',
			'started'   => 0,
			'last_seen' => 0,
			'goal'      => '',
		];
		$this->assertSame( $expected, $this->instance()->get_progress() );

		Helper::update_srfm_option( Onboarding::PROGRESS_KEY, 'corrupted' );
		$this->assertSame( $expected, $this->instance()->get_progress() );
	}

	/**
	 * The saved progress drops unknown steps, casts the times and sanitizes the
	 * goal of a tampered option.
	 *
	 * @return void
	 */
	public function test_get_progress_cleans_a_tampered_option() {
		Helper::update_srfm_option(
			Onboarding::PROGRESS_KEY,
			[
				'steps'     => [ 'welcome', '<img>', 'done' ],
				'last_step' => 'hacked',
				'started'   => '1700000000',
				'last_seen' => '1700000100',
				'goal'      => 'Lead Gen!',
			]
		);

		$this->assertSame(
			[
				'steps'     => [ 'welcome', 'done' ],
				'last_step' => '',
				'started'   => 1700000000,
				'last_seen' => 1700000100,
				'goal'      => 'leadgen',
			],
			$this->instance()->get_progress()
		);
	}

	/**
	 * @return Onboarding
	 */
	private function instance() {
		return Onboarding::get_instance();
	}

	/**
	 * @return WP_REST_Request
	 */
	private function authed_request() {
		wp_set_current_user( 1 );
		$nonce   = wp_create_nonce( 'wp_rest' );
		$request = new WP_REST_Request();
		$request->set_header( 'X-WP-Nonce', $nonce );
		return $request;
	}

	/**
	 * The checkbox starts ticked unless the site turned usage tracking off:
	 * 'no' from the notice, '' from the settings toggle.
	 *
	 * @return void
	 */
	public function test_is_usage_optin_preselected() {
		$backup = get_option( 'sureforms_usage_optin', false );

		delete_option( 'sureforms_usage_optin' );
		$never_chosen = Onboarding::is_usage_optin_preselected();
		$results      = [];
		foreach ( [ 'yes', 'no', '' ] as $value ) {
			update_option( 'sureforms_usage_optin', $value );
			$results[ $value ] = Onboarding::is_usage_optin_preselected();
		}
		$this->restore_usage_optin( $backup );

		$this->assertTrue( $never_chosen );
		$this->assertSame( [ 'yes' => true, 'no' => false, '' => false ], $results );
	}

	/**
	 * The choice is saved to the setting that turns tracking on, only for an
	 * administrator with a valid nonce, and only a real true turns it on.
	 *
	 * @return void
	 */
	public function test_rest_save_usage_optin() {
		$backup = get_option( 'sureforms_usage_optin', false );
		$route  = $this->instance()->register_routes( [] )['onboarding/usage-optin'];
		$this->assertInstanceOf( WP_Error::class, call_user_func( $route['permission_callback'] ) );
		$this->assertTrue( $route['args']['enabled']['required'] );

		$save = function ( $enabled, $nonce ) {
			$request = new WP_REST_Request( 'POST', '/sureforms/v1/onboarding/usage-optin' );
			$request->set_header( 'X-WP-Nonce', $nonce );
			if ( null !== $enabled ) {
				$request->set_param( 'enabled', $enabled );
			}
			return $this->instance()->rest_save_usage_optin( $request );
		};

		wp_set_current_user( 1 );
		$nonce = wp_create_nonce( 'wp_rest' );

		delete_option( 'sureforms_usage_optin' );
		$denied       = $save( true, 'bad' );
		$after_denied = get_option( 'sureforms_usage_optin', false );

		$save( true, $nonce );
		$after_true = get_option( 'sureforms_usage_optin' );
		// The library itself, without its constructor's hooks.
		$library  = ( new ReflectionClass( BSF_Analytics::class ) )->newInstanceWithoutConstructor();
		$entities = new ReflectionProperty( BSF_Analytics::class, 'entities' );
		$entities->setAccessible( true );
		$entities->setValue( $library, [ 'sureforms' => [] ] );
		$enabled = $library->is_tracking_enabled();

		$after_other = [];
		foreach ( [ false, null, 'false', [] ] as $value ) {
			update_option( 'sureforms_usage_optin', 'yes' );
			$save( $value, $nonce );
			$after_other[] = get_option( 'sureforms_usage_optin' );
		}
		$this->restore_usage_optin( $backup );

		$this->assertInstanceOf( WP_Error::class, $denied );
		$this->assertFalse( $after_denied );
		$this->assertSame( 'yes', $after_true );
		$this->assertTrue( $enabled, 'The analytics library must read the saved choice as on.' );
		$this->assertSame( [ '', '', '', '' ], $after_other );
	}

	/**
	 * Put the usage tracking option back: this class has no DB rollback.
	 *
	 * @param mixed $value Value before the test, false for none.
	 * @return void
	 */
	private function restore_usage_optin( $value ) {
		if ( false === $value ) {
			delete_option( 'sureforms_usage_optin' );
			return;
		}
		update_option( 'sureforms_usage_optin', $value );
	}
}
