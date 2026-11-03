<?php
/**
 * Class Test_Get_Started
 *
 * @package sureforms
 */

use SRFM\Admin\Analytics;
use SRFM\Inc\Get_Started;
use SRFM\Inc\Helper;


/**
 * Get started list, first entries and the two one-tap questions.
 */
class Test_Get_Started extends WP_UnitTestCase {

	/**
	 * Forms created by a test.
	 *
	 * @var array<int, int>
	 */
	private $form_ids = [];

	public function set_up() {
		parent::set_up();
		Helper::update_srfm_option( Get_Started::OPTION_KEY, [] );
		// Forms and an import map left by other test classes would count as the
		// owner's first form, or switch the list to import mode.
		delete_option( 'srfm_imported_forms_map' );
		$leftover = get_posts(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			]
		);
		foreach ( $leftover as $form_id ) {
			wp_delete_post( $form_id, true );
		}
		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();
	}

	public function tear_down() {
		foreach ( $this->form_ids as $form_id ) {
			wp_delete_post( $form_id, true );
		}
		$this->form_ids = [];
		Helper::update_srfm_option( Get_Started::OPTION_KEY, [] );
		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();
		wp_set_current_user( 0 );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		parent::tear_down();
	}

	/**
	 * A form with the given status and creation path.
	 *
	 * @param string $status      Post status.
	 * @param string $created_via `_srfm_created_via`, empty for an imported form.
	 * @return int
	 */
	private function make_form( $status, $created_via ) {
		$id = self::factory()->post->create(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => $status,
				'post_title'  => 'Quote Request',
			]
		);
		if ( $created_via ) {
			update_post_meta( $id, '_srfm_created_via', $created_via );
		}
		$this->form_ids[] = $id;
		return $id;
	}

	/**
	 * Items keyed by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function items() {
		return array_column( Get_Started::get_instance()->get_state()['items'], null, 'id' );
	}

	/**
	 * A pending event by name.
	 *
	 * @param string $name Event name.
	 * @return array<string, mixed>|null
	 */
	private function pending_event( $name ) {
		foreach ( Helper::get_srfm_option( 'usage_events_pending', [] ) as $event ) {
			if ( $name === ( $event['event_name'] ?? '' ) ) {
				return $event;
			}
		}
		return null;
	}

	/**
	 * Log a request in as the given user through the logged-in cookie, as a
	 * front-end form submission would carry it.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	private function login_cookie( $user_id ) {
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in' );
	}

	public function test_imported_forms_do_not_count_as_built() {
		$this->make_form( 'publish', '' );

		$items = $this->items();
		$this->assertFalse( $items['build']['done'] );
		$this->assertFalse( $items['publish']['done'] );
		$this->assertTrue( Get_Started::get_instance()->get_state()['show'] );
	}

	public function test_a_built_draft_then_a_published_form_tick_build_and_publish() {
		$this->make_form( 'draft', 'template' );
		$items = $this->items();
		$this->assertTrue( $items['build']['done'] );
		$this->assertFalse( $items['publish']['done'] );

		$this->make_form( 'publish', 'ai' );
		$items = $this->items();
		$this->assertTrue( $items['publish']['done'] );
		$this->assertNotEmpty( $items['test']['url'] );
	}

	public function test_an_admin_entry_is_a_test_and_a_visitor_entry_is_real() {
		$form  = $this->make_form( 'publish', 'template' );
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );

		$this->login_cookie( $admin );
		Get_Started::get_instance()->record_entry( 1, $form );
		$this->assertTrue( $this->items()['test']['done'] );
		$this->assertFalse( $this->items()['entry']['done'] );

		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		Get_Started::get_instance()->record_entry( 2, $form );
		$state = Get_Started::get_instance()->get_state();
		$this->assertTrue( $this->items()['entry']['done'] );
		$this->assertTrue( $state['ask_feedback'] );
		$this->assertSame( 'Quote Request', $state['feedback_form'] );
	}

	public function test_hidden_list_stays_hidden() {
		Helper::update_srfm_option( Get_Started::OPTION_KEY, [ 'hidden' => true ] );
		$this->assertFalse( Get_Started::get_instance()->get_state()['show'] );
	}

	public function test_state_route_returns_the_list() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		do_action( 'rest_api_init' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/sureforms/v1/get-started/state' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( Get_Started::get_instance()->get_state(), $response->get_data() );
	}

	public function test_a_test_recipient_replaces_only_the_owner_copy_of_that_form() {
		$form_id = $this->make_form( 'publish', 'template' );
		$other   = $this->make_form( 'publish', 'template' );

		$this->assertSame( 400, $this->post( 'get-started/test-recipient', [ 'form_id' => $form_id, 'email' => 'not-an-email' ] )->get_status() );
		$response = $this->post( 'get-started/test-recipient', [ 'form_id' => $form_id, 'email' => 'tester@example.com' ] );
		$this->assertSame( 200, $response->get_status() );
		$token = $response->get_data()['token'];

		$owner   = [ 'email_to' => '{admin_email}' ];
		$visitor = [ 'email_to' => '{form:email}' ];
		$parsed  = [ 'to' => 'admin@example.org' ];
		$started = Get_Started::get_instance();

		// No token: a real visitor's submission.
		$this->assertSame( $parsed, $started->use_test_recipient( $parsed, [], $owner, [ 'form-id' => $form_id ] ) );

		$_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] = $token;
		$this->assertSame( 'tester@example.com', $started->use_test_recipient( $parsed, [], $owner, [ 'form-id' => $form_id ] )['to'] );
		// The visitor's own copy and other forms keep their recipients.
		$this->assertSame( $parsed, $started->use_test_recipient( $parsed, [], $visitor, [ 'form-id' => $form_id ] ) );
		$this->assertSame( $parsed, $started->use_test_recipient( $parsed, [], $owner, [ 'form-id' => $other ] ) );

		// An unknown or expired token does nothing.
		$_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] = 'nope';
		$this->assertSame( $parsed, $started->use_test_recipient( $parsed, [], $owner, [ 'form-id' => $form_id ] ) );
		unset( $_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] );
	}

	public function test_the_list_can_be_minimized_and_opened_again() {
		$this->assertFalse( Get_Started::get_instance()->get_state()['minimized'] );

		$this->assertSame( 200, $this->post( 'get-started/minimize', [ 'minimized' => true ] )->get_status() );
		$this->assertTrue( Get_Started::get_instance()->get_state()['minimized'] );

		$this->assertSame( 200, $this->post( 'get-started/minimize', [ 'minimized' => false ] )->get_status() );
		$this->assertFalse( Get_Started::get_instance()->get_state()['minimized'] );
	}

	public function test_a_hidden_list_can_be_brought_back() {
		Helper::update_srfm_option( Get_Started::OPTION_KEY, [ 'hidden' => true ] );
		$this->assertTrue( Get_Started::get_instance()->get_state()['can_restore'] );

		$this->assertSame( 200, $this->post( 'get-started/show', [] )->get_status() );
		$state = Get_Started::get_instance()->get_state();
		$this->assertTrue( $state['show'] );
		$this->assertFalse( $state['can_restore'] );
	}

	/**
	 * Run a REST route as an admin with a valid nonce.
	 *
	 * @param string               $route Route under sureforms/v1.
	 * @param array<string, mixed> $body  Body params.
	 * @return WP_REST_Response
	 */
	private function post( $route, $body ) {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		do_action( 'rest_api_init' );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/' . $route );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		foreach ( $body as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	public function test_mood_is_saved_once_and_tracked() {
		$form = $this->make_form( 'publish', 'ai' );

		$this->assertSame( 200, $this->post( 'get-started/mood', [ 'mood' => 'hard', 'form_id' => $form ] )->get_status() );
		$this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => $form ] );

		$this->assertSame( 'hard', Helper::get_srfm_option( Get_Started::OPTION_KEY )['mood'] );
		$event = $this->pending_event( 'publish_mood' );
		$this->assertSame( 'hard', $event['event_value'] );
		$this->assertSame( 'ai', $event['properties']['created_via'] );
		$this->assertFalse( Get_Started::get_instance()->get_editor_data()['ask_mood'] );
	}

	public function test_cache_item_shows_only_with_a_caching_plugin_and_is_ticked_by_hand() {
		$this->assertArrayNotHasKey( 'cache', $this->items() );

		$active = get_option( 'active_plugins', [] );
		update_option( 'active_plugins', [ 'wp-rocket/wp-rocket.php' ] );

		$items = $this->items();
		$this->assertFalse( $items['cache']['done'] );
		$this->assertSame( 'WP Rocket', $items['cache']['plugin'] );
		$this->assertTrue( $items['cache']['confirm'] );

		$this->assertSame( 200, $this->post( 'get-started/confirm', [ 'item' => 'cache' ] )->get_status() );
		$this->assertTrue( $this->items()['cache']['done'] );
		$this->assertSame( 400, $this->post( 'get-started/confirm', [ 'item' => 'stripe' ] )->get_status() );

		update_option( 'active_plugins', $active );
	}

	public function test_editor_panel_knows_the_page_the_form_is_on() {
		$form_id = $this->make_form( 'publish', 'template' );
		$data    = Get_Started::get_instance()->get_editor_data( $form_id );
		$this->assertNull( $data['embedded_on'] );
		$this->assertSame( get_option( 'admin_email' ), $data['admin_email'] );

		// A page with form 1{id} must not count for this form.
		self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/form {"id":' . $form_id . '9} /-->',
			]
		);
		$this->assertNull( Get_Started::get_instance()->get_editor_data( $form_id )['embedded_on'] );

		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Contact',
				'post_content' => '<!-- wp:srfm/form {"id":' . $form_id . ',"formTitle":"x"} /-->',
			]
		);
		$on = Get_Started::get_instance()->get_editor_data( $form_id )['embedded_on'];
		$this->assertSame( 'Contact', $on['title'] );
		$this->assertSame( get_permalink( $page_id ), $on['url'] );

		wp_update_post(
			[
				'ID'           => $page_id,
				'post_content' => '[sureforms id="' . $form_id . '"]',
			]
		);
		$this->assertSame( 'Contact', Get_Started::get_instance()->get_editor_data( $form_id )['embedded_on']['title'] );
	}

	public function test_notification_email_is_confirmed_by_hand() {
		$this->assertFalse( Get_Started::get_instance()->get_editor_data()['mail_confirmed'] );
		$this->assertSame( 200, $this->post( 'get-started/confirm', [ 'item' => 'mail' ] )->get_status() );
		$this->assertTrue( Get_Started::get_instance()->get_editor_data()['mail_confirmed'] );
	}

	public function test_stripe_item_shows_for_a_payments_goal_or_a_payment_form() {
		$this->assertArrayNotHasKey( 'stripe', $this->items() );

		Helper::update_srfm_option( 'onboarding_analytics', [ 'goal' => 'payments' ] );
		$this->assertArrayHasKey( 'stripe', $this->items() );
		Helper::update_srfm_option( 'onboarding_analytics', [] );

		$form = $this->make_form( 'draft', 'template' );
		wp_update_post(
			[
				'ID'           => $form,
				'post_content' => '<!-- wp:srfm/payment {"block_id":"a1"} /-->',
			]
		);
		$this->assertArrayHasKey( 'stripe', $this->items() );
	}

	public function test_unknown_answers_are_refused() {
		$this->assertSame( 400, $this->post( 'get-started/mood', [ 'mood' => 'meh' ] )->get_status() );
		$this->assertSame( 400, $this->post( 'get-started/entry-feedback', [ 'answer' => 'maybe' ] )->get_status() );
	}

	public function test_entry_feedback_is_tracked_with_the_goal() {
		$blob = Helper::get_srfm_option( 'onboarding_analytics', [] );
		Helper::update_srfm_option( 'onboarding_analytics', [ 'goal' => 'contact' ] );

		$this->post( 'get-started/entry-feedback', [ 'answer' => 'partly' ] );
		Helper::update_srfm_option( 'onboarding_analytics', $blob );

		$event = $this->pending_event( 'first_entry_feedback' );
		$this->assertSame( 'partly', $event['event_value'] );
		$this->assertSame( 'contact', $event['properties']['goal'] );
	}
}
