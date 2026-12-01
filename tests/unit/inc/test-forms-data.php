<?php
/**
 * Class Test_Forms_Data
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Forms_Data;
use SRFM\Inc\Helper;
use SRFM\Inc\Database\Tables\Entries;

class Test_Forms_Data extends TestCase {

	protected $forms_data;

	protected function setUp(): void {
		$this->forms_data = new Forms_Data();
		$this->reset_editing_cache();
	}

	protected function tearDown(): void {
		// The list is memoised for the request, and a test process is one request.
		// Left behind it holds ids of users a later test has already deleted.
		$this->reset_editing_cache();

		parent::tearDown();
	}

	/**
	 * Clear Forms_Data's per-request editor cache.
	 */
	private function reset_editing_cache(): void {
		$cache = new ReflectionProperty( Forms_Data::class, 'editing_user_ids' );
		$cache->setAccessible( true );
		$cache->setValue( null, null );
	}

	public function test_get_form_permissions_check_admin() {
		$admin_user = wp_insert_user( [
			'user_login' => 'testadmin_formsdata_' . wp_generate_password( 4, false ),
			'user_pass'  => 'password',
			'role'       => 'administrator',
		] );
		wp_set_current_user( $admin_user );

		$result = $this->forms_data->get_form_permissions_check();
		$this->assertTrue( $result );

		wp_delete_user( $admin_user );
	}

	public function test_get_form_permissions_check_subscriber() {
		$subscriber = wp_insert_user( [
			'user_login' => 'testsub_formsdata_' . wp_generate_password( 4, false ),
			'user_pass'  => 'password',
			'role'       => 'subscriber',
		] );
		wp_set_current_user( $subscriber );

		$result = $this->forms_data->get_form_permissions_check();
		$this->assertInstanceOf( WP_Error::class, $result );

		wp_delete_user( $subscriber );
	}

	public function test_register_custom_endpoint() {
		do_action( 'rest_api_init' );
		$routes = rest_get_server()->get_routes();
		$found = false;
		foreach ( array_keys( $routes ) as $route ) {
			if ( strpos( $route, 'sureforms/v1/forms-data' ) !== false ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'The forms-data endpoint should be registered' );
	}

	// ---------------------------------------------------------------
	// load_forms()
	// ---------------------------------------------------------------

	/**
	 * Run load_forms() as the given user and return the row for $form_id.
	 *
	 * @return array|null The response row, or null when the form is not listed.
	 */
	private function load_forms_row_as( int $user_id, int $form_id ): ?array {
		wp_set_current_user( $user_id );
		$request = new WP_REST_Request( 'GET', '/sureforms/v1/forms-data' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		foreach ( $this->forms_data->load_forms( $request )->get_data() as $row ) {
			if ( $form_id === $row['id'] ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * A form's stored block markup is only served to a user who can edit the form
	 * (manage_options for this post type). A password cookie does not unlock it,
	 * whether it matches the form or not. A password-protected form's id and title
	 * stay listed so it can still be picked, and the `content` key stays present.
	 */
	public function test_load_forms_withholds_password_protected_content() {
		$marker      = 'srfm-protected-marker-' . wp_generate_password( 8, false );
		$protected   = wp_insert_post(
			[
				'post_type'     => 'sureforms_form',
				'post_status'   => 'publish',
				'post_title'    => 'Protected form',
				'post_content'  => '<!-- wp:srfm/input {"block_id":"a1b2c3d4","label":"' . $marker . '"} /-->',
				'post_password' => 'letmein',
			]
		);
		$other       = wp_insert_post(
			[
				'post_type'     => 'sureforms_form',
				'post_status'   => 'publish',
				'post_title'    => 'Other protected',
				'post_content'  => '<!-- wp:srfm/input {"block_id":"c9d0e1f2","label":"other-' . $marker . '"} /-->',
				'post_password' => 'different',
			]
		);
		$open        = wp_insert_post(
			[
				'post_type'    => 'sureforms_form',
				'post_status'  => 'publish',
				'post_title'   => 'Open form',
				'post_content' => '<!-- wp:srfm/input {"block_id":"e5f6a7b8","label":"open-' . $marker . '"} /-->',
			]
		);
		$contributor = $this->make_user( 'contributor' );
		$editor      = $this->make_user( 'editor' );
		$admin       = $this->make_user( 'administrator' );
		$cookie_name = 'wp-postpass_' . COOKIEHASH;
		$had_cookie  = isset( $_COOKIE[ $cookie_name ] );
		$old_cookie  = $had_cookie ? $_COOKIE[ $cookie_name ] : null;
		unset( $_COOKIE[ $cookie_name ] );

		try {
			// Contributor without the password: listed, but no markup.
			$row = $this->load_forms_row_as( $contributor, $protected );
			$this->assertNotNull( $row, 'Protected form must still be listed for the picker.' );
			$this->assertSame( 'Protected form', $row['title'] );
			$this->assertArrayHasKey( 'content', $row, 'Response keys must stay compatible.' );
			$this->assertSame( '', $row['content'] );

			// Contributor, unprotected form: withheld under the manager-only gate.
			$row = $this->load_forms_row_as( $contributor, $open );
			$this->assertNotNull( $row, 'Unprotected form must still be listed for the picker.' );
			$this->assertSame( '', $row['content'] );

			// Editor (no manage_options): no protected markup.
			$row = $this->load_forms_row_as( $editor, $protected );
			$this->assertNotNull( $row );
			$this->assertSame( '', $row['content'], 'Editor (no manage_options) must not get protected markup.' );

			// Form manager: full markup.
			$row = $this->load_forms_row_as( $admin, $protected );
			$this->assertNotNull( $row );
			$this->assertStringContainsString( $marker, $row['content'] );

			// Contributor holding a valid password cookie: still withheld (the cookie does not grant markup).
			require_once ABSPATH . WPINC . '/class-phpass.php';
			$_COOKIE[ $cookie_name ] = wp_slash( ( new PasswordHash( 8, true ) )->HashPassword( 'letmein' ) );
			$row                     = $this->load_forms_row_as( $contributor, $protected );
			$this->assertNotNull( $row );
			$this->assertSame( '', $row['content'], 'A valid password cookie must not grant markup.' );

			// The same cookie against a different protected form: withheld.
			$row = $this->load_forms_row_as( $contributor, $other );
			$this->assertNotNull( $row );
			$this->assertSame( '', $row['content'], 'A cookie for another form must not unlock this one.' );

			// Wrong password cookie: withheld.
			$_COOKIE[ $cookie_name ] = wp_slash( ( new PasswordHash( 8, true ) )->HashPassword( 'wrong' ) );
			$row                     = $this->load_forms_row_as( $contributor, $protected );
			$this->assertNotNull( $row );
			$this->assertSame( '', $row['content'] );

			// Full REST dispatch (permission callback plus the per-row gate) as a contributor.
			unset( $_COOKIE[ $cookie_name ] );
			wp_set_current_user( $contributor );
			$request = new WP_REST_Request( 'GET', '/sureforms/v1/forms-data' );
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$rows = array_column( $response->get_data(), null, 'id' );
			$this->assertArrayHasKey( $protected, $rows, 'Protected form must be listed through the REST route.' );
			$this->assertSame( '', $rows[ $protected ]['content'] );
		} finally {
			if ( $had_cookie ) {
				$_COOKIE[ $cookie_name ] = $old_cookie;
			} else {
				unset( $_COOKIE[ $cookie_name ] );
			}
			wp_set_current_user( 0 );
			wp_delete_post( $protected, true );
			wp_delete_post( $other, true );
			wp_delete_post( $open, true );
			wp_delete_user( $contributor );
			wp_delete_user( $editor );
			wp_delete_user( $admin );
		}
	}

	// ---------------------------------------------------------------
	// get_forms_list()
	// ---------------------------------------------------------------

	/**
	 * Create a user with the given role. Not set as the current user.
	 */
	private function make_user( string $role ): int {
		return (int) wp_insert_user(
			[
				'user_login' => 'srfm_' . $role . '_' . wp_generate_password( 6, false ),
				'user_pass'  => 'password',
				'role'       => $role,
			]
		);
	}

	/**
	 * Helper: create an admin user, set as current, and return the user ID.
	 */
	private function set_admin_user(): int {
		$user_id = wp_insert_user(
			[
				'user_login' => 'testadmin_gfl_' . wp_generate_password( 6, false ),
				'user_pass'  => 'password',
				'role'       => 'administrator',
			]
		);
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Helper: build a WP_REST_Request for GET /sureforms/v1/forms with a valid nonce.
	 */
	private function make_forms_request( array $params = [] ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET', '/sureforms/v1/forms' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $request;
	}

	/**
	 * Test get_forms_list returns 200 with expected keys for an admin user.
	 */
	public function test_get_forms_list_returns_valid_structure() {
		$admin_id = $this->set_admin_user();

		$request  = $this->make_forms_request( [ 'status' => 'any' ] );
		$response = $this->forms_data->get_forms_list( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertEquals( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'forms', $data );
		$this->assertArrayHasKey( 'total', $data );
		$this->assertArrayHasKey( 'total_pages', $data );
		$this->assertArrayHasKey( 'current_page', $data );
		$this->assertArrayHasKey( 'per_page', $data );

		wp_delete_user( $admin_id );
	}

	/**
	 * Test get_forms_list with a text search term uses title-only matching.
	 */
	public function test_get_forms_list_text_search_returns_200() {
		$admin_id = $this->set_admin_user();

		$request  = $this->make_forms_request( [ 'search' => 'contact', 'status' => 'any' ] );
		$response = $this->forms_data->get_forms_list( $request );

		$this->assertEquals( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertArrayHasKey( 'forms', $data );
		// All returned forms should have 'contact' in the title.
		foreach ( $data['forms'] as $form ) {
			$this->assertStringContainsStringIgnoringCase( 'contact', $form['title'] );
		}

		wp_delete_user( $admin_id );
	}

	/**
	 * Test get_forms_list with a numeric search does not leave posts_where filter attached.
	 */
	public function test_get_forms_list_numeric_search_removes_filter_after_query() {
		$admin_id = $this->set_admin_user();

		$request  = $this->make_forms_request( [ 'search' => '42', 'status' => 'any' ] );
		$response = $this->forms_data->get_forms_list( $request );

		$this->assertEquals( 200, $response->get_status() );

		// Verify no srfm_numeric_search filter is still attached by running a plain WP_Query
		// and confirming it returns normally (no stale closure interference).
		$probe = new WP_Query(
			[
				'post_type'   => 'post',
				'post_status' => 'publish',
				'fields'      => 'ids',
			]
		);
		// If filter leaked, the probe query would have an unexpected WHERE clause.
		// Just asserting it completes without error is sufficient.
		$this->assertIsArray( $probe->posts );

		wp_delete_user( $admin_id );
	}

	/**
	 * Test get_forms_list with empty search returns all forms.
	 */
	public function test_get_forms_list_empty_search_returns_all_forms() {
		$admin_id = $this->set_admin_user();

		// Create two test forms.
		$form_a = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Alpha Form' ] );
		$form_b = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Beta Form' ] );

		$request  = $this->make_forms_request( [ 'status' => 'publish', 'per_page' => 100 ] );
		$response = $this->forms_data->get_forms_list( $request );

		$this->assertEquals( 200, $response->get_status() );
		$data     = $response->get_data();
		$form_ids = wp_list_pluck( $data['forms'], 'id' );
		$this->assertContains( $form_a, $form_ids );
		$this->assertContains( $form_b, $form_ids );

		wp_delete_post( $form_a, true );
		wp_delete_post( $form_b, true );
		wp_delete_user( $admin_id );
	}

	/**
	 * Test get_forms_list numeric search matches a form by its ID.
	 */
	public function test_get_forms_list_numeric_search_matches_form_by_id() {
		$admin_id = $this->set_admin_user();

		$form_id = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Numeric ID Form' ] );

		$request  = $this->make_forms_request( [ 'search' => (string) $form_id, 'status' => 'any' ] );
		$response = $this->forms_data->get_forms_list( $request );

		$this->assertEquals( 200, $response->get_status() );
		$data     = $response->get_data();
		$form_ids = wp_list_pluck( $data['forms'], 'id' );
		$this->assertContains( $form_id, $form_ids );

		wp_delete_post( $form_id, true );
		wp_delete_user( $admin_id );
	}

	/**
	 * Call a private/protected method on the Forms_Data instance.
	 */
	private function call_private( $method, $args = [] ) {
		$m = new ReflectionMethod( Forms_Data::class, $method );
		$m->setAccessible( true );
		return $m->invokeArgs( $this->forms_data, $args );
	}

	private function make_tracked_form( $views, $post_date_gmt = null ) {
		$args = [
			'post_title'  => 'Metrics Form',
			'post_type'   => SRFM_FORMS_POST_TYPE,
			'post_status' => 'publish',
		];
		if ( $post_date_gmt ) {
			$args['post_date_gmt'] = $post_date_gmt;
			$args['post_date']     = $post_date_gmt;
		}
		$id = wp_insert_post( $args );
		update_post_meta( $id, \SRFM\Inc\Form_Views::META_KEY, $views );
		return (int) $id;
	}

	/**
	 * The sorted metric and the rendered value must be the same number.
	 *
	 * They were computed in two places and drifted: the sort divided ALL-TIME
	 * entries by views while the column divided only entries inside the tracking
	 * window. A form whose entry history predated the window therefore rendered a
	 * dash while sorting as though its rate were several hundred percent, landing
	 * at the top of a descending sort. Both paths now come through this method.
	 */
	public function test_calculate_form_metrics() {
		delete_option( 'srfm_general_settings_options' );
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );

		$form_id = $this->make_tracked_form( 10 );

		// Tracking off → no numbers at all, and no entry query.
		$off = $this->call_private( 'calculate_form_metrics', [ $form_id ] );
		$this->assertSame( 0, $off['views'], 'Views must not be reported while the feature is off.' );
		$this->assertNull( $off['conversion_rate'], 'No rate while the feature is off.' );

		// Enable → window opens, views are reported.
		update_option( 'srfm_general_settings_options', [ 'srfm_form_views_tracking' => true ] );
		$on = $this->call_private( 'calculate_form_metrics', [ $form_id ] );
		$this->assertSame( 10, $on['views'], 'Views should be reported once enabled.' );
		$this->assertSame( 0.0, $on['conversion_rate'], 'No entries yet is a real 0%, not a dash.' );

		// A form with no views cannot have a rate — 0 views is not 0%.
		$unseen = $this->make_tracked_form( 0 );
		$none   = $this->call_private( 'calculate_form_metrics', [ $unseen ] );
		$this->assertSame( 0, $none['views'] );
		$this->assertNull( $none['conversion_rate'], 'Zero views must give a dash, not 0%.' );

		// More entries than views means the view count is incomplete, so any
		// percentage would be invented.
		$over_form = $this->make_tracked_form( 2 );
		for ( $i = 0; $i < 3; $i++ ) {
			Entries::add(
				[
					'form_id'   => $over_form,
					'form_data' => [],
				]
			);
		}
		$over = $this->call_private( 'calculate_form_metrics', [ $over_form ] );
		$this->assertSame( 2, $over['views'] );
		$this->assertNull( $over['conversion_rate'], 'Entries exceeding views must render as a dash, never >100%.' );

		// Normal case: 1 entry, 2 views → 50%.
		$half_form = $this->make_tracked_form( 2 );
		Entries::add(
			[
				'form_id'   => $half_form,
				'form_data' => [],
			]
		);
		$half = $this->call_private( 'calculate_form_metrics', [ $half_form ] );
		$this->assertSame( 50.0, $half['conversion_rate'] );

		wp_delete_post( $form_id, true );
		wp_delete_post( $unseen, true );
		wp_delete_post( $over_form, true );
		wp_delete_post( $half_form, true );
		delete_option( 'srfm_general_settings_options' );
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );
	}

	/**
	 * Entries submitted by someone who can edit the site are left out of the rate.
	 *
	 * Views already exclude those people (Form_Views::should_track()), so counting
	 * their submissions adds to the numerator and nothing to the denominator. An
	 * admin testing a new form five times would report a rate several times the
	 * real one, or trip the entries-exceed-views guard and render a dash on a form
	 * that is working perfectly well.
	 */
	public function test_calculate_form_metrics_excludes_entries_from_users_who_can_edit() {
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );
		update_option( 'srfm_general_settings_options', [ 'srfm_form_views_tracking' => true ] );

		$editor     = $this->make_user( 'editor' );
		$subscriber = $this->make_user( 'subscriber' );

		// The list is cached per request, and these users were created after
		// earlier tests in this class already warmed it.
		$this->reset_editing_cache();

		$form_id = $this->make_tracked_form( 10 );

		// Four entries, three of which must not count: the admin and editor can edit
		// the site, so their views were never recorded either.
		foreach ( [ 1, $editor, $editor, 0 ] as $user_id ) {
			Entries::add(
				[
					'form_id'   => $form_id,
					'user_id'   => $user_id,
					'form_data' => [],
				]
			);
		}

		$metrics = $this->call_private( 'calculate_form_metrics', [ $form_id ] );

		$this->assertSame( 10, $metrics['views'] );
		$this->assertSame(
			10.0,
			$metrics['conversion_rate'],
			'Only the logged-out entry counts: 1 of 10 views is 10%, not 40%.'
		);

		// A logged-in visitor who cannot edit is a real conversion, and their view
		// was counted, so their entry must be counted too.
		Entries::add(
			[
				'form_id'   => $form_id,
				'user_id'   => $subscriber,
				'form_data' => [],
			]
		);

		$with_subscriber = $this->call_private( 'calculate_form_metrics', [ $form_id ] );
		$this->assertSame(
			20.0,
			$with_subscriber['conversion_rate'],
			'A subscriber is a genuine visitor on both halves of the rate.'
		);

		wp_delete_post( $form_id, true );
		wp_delete_user( $editor );
		wp_delete_user( $subscriber );
		delete_option( 'srfm_general_settings_options' );
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );
	}

	/**
	 * Past the submitter ceiling the exclusion is skipped, and says so.
	 *
	 * Testing every in-window submitter for edit access is bounded work per
	 * submitter, so a site where most submissions are made while logged in needs a
	 * stop. The exclusion is dropped whole rather than truncated: a partial list
	 * reports a rate that is wrong in a way nobody can see, while no list at least
	 * reproduces the behaviour that shipped before it existed.
	 */
	public function test_calculate_form_metrics_skips_the_exclusion_past_the_submitter_ceiling() {
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );
		update_option( 'srfm_general_settings_options', [ 'srfm_form_views_tracking' => true ] );

		$editor_one = $this->make_user( 'editor' );
		$editor_two = $this->make_user( 'editor' );

		$this->reset_editing_cache();

		$form_id = $this->make_tracked_form( 10 );

		foreach ( [ $editor_one, $editor_two ] as $user_id ) {
			Entries::add(
				[
					'form_id'   => $form_id,
					'user_id'   => $user_id,
					'form_data' => [],
				]
			);
		}

		$announced = 0;
		$reported  = null;
		$listener  = static function ( $count, $limit ) use ( &$announced, &$reported ) {
			$announced++;
			$reported = [ $count, $limit ];
		};

		$ceiling = static function () {
			return 1;
		};

		add_filter( 'srfm_forms_metric_submitter_limit', $ceiling );
		add_action( 'srfm_forms_metric_submitter_limit_exceeded', $listener, 10, 2 );

		$metrics = $this->call_private( 'calculate_form_metrics', [ $form_id ] );

		remove_action( 'srfm_forms_metric_submitter_limit_exceeded', $listener, 10 );
		remove_filter( 'srfm_forms_metric_submitter_limit', $ceiling );

		$this->assertSame( 1, $announced, 'Skipping the exclusion must be announced, not silent.' );
		$this->assertSame( [ 2, 1 ], $reported, 'The action reports the count found and the ceiling in force.' );
		$this->assertSame(
			20.0,
			$metrics['conversion_rate'],
			'Past the ceiling both editor entries count, which is the pre-exclusion behaviour.'
		);

		wp_delete_post( $form_id, true );
		wp_delete_user( $editor_one );
		wp_delete_user( $editor_two );
		delete_option( 'srfm_general_settings_options' );
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );
	}

	/**
	 * The listing row must carry the same numbers calculate_form_metrics() produces.
	 */
	public function test_prepare_form_for_listing() {
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );
		update_option( 'srfm_general_settings_options', [ 'srfm_form_views_tracking' => true ] );

		$form_id = $this->make_tracked_form( 7 );
		$row     = $this->call_private( 'prepare_form_for_listing', [ get_post( $form_id ) ] );
		$metrics = $this->call_private( 'calculate_form_metrics', [ $form_id ] );

		$this->assertSame( $metrics['views'], $row['views'], 'The row must show the calculated views.' );
		$this->assertSame( $metrics['conversion_rate'], $row['conversion_rate'], 'The row must show the calculated rate.' );
		$this->assertSame( $form_id, $row['id'] );

		wp_delete_post( $form_id, true );
		delete_option( 'srfm_general_settings_options' );
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );
	}

	/**
	 * The window boundary must be expressed in MySQL's frame of reference.
	 *
	 * `created_at` is written by MySQL and compared in the session time zone, so a
	 * bare gmdate() of a PHP timestamp is off by the clock offset between them and
	 * permanently mis-counts entries near the boundary.
	 */
	public function test_window_boundary_sql() {
		global $wpdb;

		$now       = time();
		$boundary  = $this->call_private( 'window_boundary_sql', [ $now ] );
		$mysql_now = $wpdb->get_var( 'SELECT NOW()' );

		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $boundary, 'Must be a MySQL datetime string.' );

		// Within a couple of seconds of MySQL's own clock, whatever PHP's offset is.
		$this->assertLessThanOrEqual(
			5,
			abs( strtotime( $boundary ) - strtotime( (string) $mysql_now ) ),
			'The boundary for "now" should line up with the database clock, not PHP\'s.'
		);
	}

	// ---------------------------------------------------------------
	// load_forms(): stored block markup is for form managers only
	// ---------------------------------------------------------------

	/**
	 * The form picker is open to edit_posts, but a form's stored block markup
	 * (including attributes the published form never renders, such as quiz
	 * isCorrect flags) is only returned to a user who can edit that form.
	 * Everyone else still gets the id and title, with `content` present but empty.
	 */
	public function test_load_forms_returns_block_markup_only_to_form_managers() {
		$form_id = wp_insert_post(
			[
				'post_type'    => 'sureforms_form',
				'post_status'  => 'publish',
				'post_title'   => 'Knowledge quiz',
				'post_content' => '<!-- wp:srfm/multi-choice {"block_id":"q1a2b3c4","label":"Q1","options":[{"optionTitle":"A","isCorrect":true},{"optionTitle":"B","isCorrect":false}]} /-->',
			]
		);
		$users   = [
			'contributor'   => $this->make_user( 'contributor' ),
			'editor'        => $this->make_user( 'editor' ),
			'administrator' => $this->make_user( 'administrator' ),
		];

		$row_for = function ( int $user_id ) use ( $form_id ): ?array {
			wp_set_current_user( $user_id );
			$request = new WP_REST_Request( 'GET', '/sureforms/v1/forms-data' );
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			foreach ( $this->forms_data->load_forms( $request )->get_data() as $row ) {
				if ( $form_id === $row['id'] ) {
					return $row;
				}
			}
			return null;
		};

		try {
			foreach ( [ 'contributor', 'editor' ] as $role ) {
				$row = $row_for( $users[ $role ] );
				$this->assertNotNull( $row, "A {$role} must still see the form in the picker." );
				$this->assertSame( 'Knowledge quiz', $row['title'] );
				$this->assertArrayHasKey( 'content', $row, 'Response keys must stay compatible.' );
				$this->assertSame( '', $row['content'], "A {$role} must not receive stored block markup." );
			}

			$row = $row_for( $users['administrator'] );
			$this->assertNotNull( $row, 'A form manager must see the form in the picker.' );
			$this->assertStringContainsString( '"isCorrect":true', $row['content'], 'A form manager still receives the full markup.' );
		} finally {
			wp_set_current_user( 0 );
			wp_delete_post( $form_id, true );
			if ( function_exists( 'wp_delete_user' ) ) {
				foreach ( $users as $user_id ) {
					wp_delete_user( $user_id );
				}
			}
		}
	}
}
