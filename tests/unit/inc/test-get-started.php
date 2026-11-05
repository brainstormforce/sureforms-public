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
		Helper::update_srfm_option( 'share_actions', [] );
		delete_option( Get_Started::FORMS_OPTION );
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
		Helper::update_srfm_option( 'share_actions', [] );
		delete_option( Get_Started::FORMS_OPTION );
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

	/**
	 * Every route as a user who is not an administrator, and every write
	 * without a nonce: all refused.
	 */
	public function test_routes_refuse_non_admins_and_writes_without_a_nonce() {
		$form   = $this->make_form( 'publish', 'template' );
		$routes = [
			[ 'GET', 'get-started/editor' ],
			[ 'GET', 'get-started/state' ],
			[ 'POST', 'get-started/test-recipient' ],
			[ 'POST', 'get-started/hide' ],
			[ 'POST', 'get-started/minimize' ],
			[ 'POST', 'get-started/show' ],
			[ 'POST', 'get-started/confirm' ],
			[ 'POST', 'get-started/mood' ],
			[ 'POST', 'get-started/praise' ],
		];
		do_action( 'rest_api_init' );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		foreach ( $routes as [ $method, $route ] ) {
			$request = new WP_REST_Request( $method, '/sureforms/v1/' . $route );
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			$request->set_param( 'form_id', $form );
			// 400 is a refusal too: argument checks run before the permission check.
			$this->assertContains( rest_do_request( $request )->get_status(), [ 400, 401, 403 ], "$route lets in a non-admin." );
		}

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		foreach ( $routes as [ $method, $route ] ) {
			if ( 'POST' !== $method ) {
				continue;
			}
			$request = new WP_REST_Request( $method, '/sureforms/v1/' . $route );
			$request->set_param( 'form_id', $form );
			$request->set_param( 'mood', 'easy' );
			$request->set_param( 'item', 'mail' );
			$this->assertContains( rest_do_request( $request )->get_status(), [ 400, 403 ], "$route accepts a write without a nonce." );
		}
		$this->assertSame( [], get_option( Get_Started::FORMS_OPTION, [] ), 'Nothing was saved.' );
	}

	/**
	 * Per-form answers only go to forms: another post's ID is refused and
	 * nothing is kept for it. (Editing any form needs manage_options: the
	 * form post type maps edit_post to it, with no per-post rule.)
	 */
	public function test_per_form_routes_refuse_an_id_that_is_not_a_form() {
		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );

		$this->assertSame( 404, $this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => $page ] )->get_status() );
		$this->assertSame( 404, $this->post( 'get-started/praise', [ 'praise' => 'review', 'form_id' => $page ] )->get_status() );
		$this->post( 'get-started/confirm', [ 'item' => 'mail', 'form_id' => $page ] );
		$this->assertSame( [], get_option( Get_Started::FORMS_OPTION, [] ), 'Nothing kept for a page.' );
	}

	public function test_mood_is_asked_once_per_form_and_totals_are_tracked() {
		$form  = $this->make_form( 'publish', 'ai' );
		$other = $this->make_form( 'publish', 'template' );

		$this->assertSame( 200, $this->post( 'get-started/mood', [ 'mood' => 'hard', 'form_id' => $form ] )->get_status() );
		$this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => $form ] );
		$this->post( 'get-started/mood', [ 'mood' => 'hard', 'form_id' => $form, 'reason' => 'fields' ] );

		$started = Get_Started::get_instance();
		$this->assertFalse( $started->get_editor_data( $form )['ask_mood'], 'Answered for this form.' );
		$this->assertTrue( $started->get_editor_data( $other )['ask_mood'], 'Another form is asked again.' );
		$this->assertFalse( $started->get_editor_data()['ask_mood'], 'No form, no question.' );

		$this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => $other ] );
		$this->assertFalse( $started->get_editor_data( $other )['ask_mood'] );

		// The one-time event keeps the site's first answer; the totals hold every form's.
		$this->assertSame( 'hard', $this->pending_event( 'publish_mood' )['event_value'] );
		$totals = $this->pending_event( 'publish_moods' );
		$this->assertSame( '2', $totals['event_value'] );
		$this->assertSame( '1', $totals['properties']['hard'] );
		$this->assertSame( '1', $totals['properties']['easy_template'] );
		$this->assertSame( '1', $totals['properties']['reason_fields'] );

		$this->assertSame( 404, $this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => 999999 ] )->get_status() );
	}

	public function test_praise_clicks_count_once_per_form_after_an_easy_answer() {
		$easy  = $this->make_form( 'publish', 'ai' );
		$hard  = $this->make_form( 'publish', 'ai' );
		$again = $this->make_form( 'publish', 'ai' );
		$this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => $easy ] );
		$this->post( 'get-started/mood', [ 'mood' => 'hard', 'form_id' => $hard ] );
		$this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => $again ] );

		// Only an "Easy" answer shows the popup.
		$this->post( 'get-started/praise', [ 'praise' => 'review', 'form_id' => $hard ] );
		$this->assertNull( $this->pending_event( 'publish_praise' ) );

		$this->assertSame( 200, $this->post( 'get-started/praise', [ 'praise' => 'review', 'form_id' => $easy ] )->get_status() );
		$this->post( 'get-started/praise', [ 'praise' => 'review', 'form_id' => $easy ] );
		$this->post( 'get-started/praise', [ 'praise' => 'review', 'form_id' => $again ] );
		$this->post( 'get-started/praise', [ 'praise' => 'upgrade', 'form_id' => $again ] );

		$event = $this->pending_event( 'publish_praise' );
		$this->assertSame( '3', $event['event_value'] );
		$this->assertSame( '2', $event['properties']['review'] );
		$this->assertSame( '1', $event['properties']['upgrade'] );
		$this->assertSame( 'no', $event['properties']['has_pro'] );
		$this->assertSame( 400, $this->post( 'get-started/praise', [ 'praise' => 'share', 'form_id' => $easy ] )->get_status() );

		$data = Get_Started::get_instance()->get_editor_data( $easy );
		$this->assertFalse( $data['has_pro'] );
		$this->assertStringContainsString( 'reviews/?rate=5', $data['review_url'] );
		$this->assertStringContainsString( 'utm_medium=publish-praise', $data['pricing_url'] );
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

	public function test_page_load_copy_leaves_out_the_queried_parts() {
		$form    = $this->make_form( 'publish', 'template' );
		$started = Get_Started::get_instance();

		$light = $started->get_editor_data( $form, false );
		$this->assertArrayNotHasKey( 'mail_ok', $light );
		$this->assertArrayNotHasKey( 'embedded_on', $light );
		$this->assertArrayHasKey( 'ask_mood', $light );

		$full = $started->get_editor_data( $form );
		$this->assertArrayHasKey( 'mail_ok', $full );
		$this->assertArrayHasKey( 'embedded_on', $full );
	}

	public function test_notification_email_is_confirmed_by_hand() {
		$this->assertFalse( Get_Started::get_instance()->get_editor_data()['mail_confirmed'] );
		$this->assertSame( 200, $this->post( 'get-started/confirm', [ 'item' => 'mail' ] )->get_status() );
		$this->assertTrue( Get_Started::get_instance()->get_editor_data()['mail_confirmed'] );
	}

	public function test_notification_email_is_confirmed_per_form() {
		$checked = $this->make_form( 'publish', 'template' );
		$other   = $this->make_form( 'publish', 'template' );

		$this->assertFalse( Get_Started::get_instance()->get_editor_data( $checked )['mail_confirmed_form'] );
		$this->assertSame( 200, $this->post( 'get-started/confirm', [ 'item' => 'mail', 'form_id' => $checked ] )->get_status() );

		$this->assertTrue( Get_Started::get_instance()->get_editor_data( $checked )['mail_confirmed_form'] );
		$this->assertFalse( Get_Started::get_instance()->get_editor_data( $other )['mail_confirmed_form'], 'One form\'s test does not vouch for another.' );
		$this->assertTrue( Get_Started::get_instance()->get_editor_data( $other )['mail_confirmed'], 'Site-wide, it is still confirmed.' );
	}

	public function test_per_form_answers_live_outside_srfm_options_and_go_with_the_form() {
		$form = $this->make_form( 'publish', 'template' );
		$this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => $form ] );
		$this->post( 'get-started/confirm', [ 'item' => 'mail', 'form_id' => $form ] );

		$saved = Helper::get_srfm_option( Get_Started::OPTION_KEY, [] );
		$this->assertArrayNotHasKey( 'moods', $saved );
		$this->assertArrayNotHasKey( 'mail_confirmed_forms', $saved );

		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Get_Started::FORMS_OPTION ) );
		$this->assertContains( $autoload, [ 'no', 'off' ], 'Not loaded on every request.' );

		wp_delete_post( $form, true );
		$this->assertArrayNotHasKey( $form, get_option( Get_Started::FORMS_OPTION, [] ), 'A deleted form leaves nothing behind.' );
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

	public function test_sharing_is_counted_per_way_and_place() {
		$this->post( 'get-started/share', [ 'share' => 'link_copied', 'surface' => 'editor' ] );
		$this->post( 'get-started/share', [ 'share' => 'link_copied', 'surface' => 'editor' ] );
		$this->post( 'get-started/share', [ 'share' => 'shortcode_copied', 'surface' => 'dashboard' ] );

		$event = $this->pending_event( 'form_share_actions' );
		$this->assertSame( '3', $event['event_value'] );
		$this->assertSame( '2', $event['properties']['link_copied_editor'] );
		$this->assertSame( '1', $event['properties']['shortcode_copied_dashboard'] );

		$first = $this->pending_event( 'first_form_shared' );
		$this->assertSame( 'link_copied', $first['event_value'], 'The first way the owner shared is kept.' );
		$this->assertSame( 'editor', $first['properties']['surface'] );
	}

	public function test_switching_instant_form_off_is_not_a_first_share() {
		$this->post( 'get-started/share', [ 'share' => 'instant_off', 'surface' => 'editor' ] );

		$this->assertNotNull( $this->pending_event( 'form_share_actions' ) );
		$this->assertNull( $this->pending_event( 'first_form_shared' ) );
	}

	public function test_unknown_share_actions_are_refused() {
		$this->assertSame( 400, $this->post( 'get-started/share', [ 'share' => 'tweeted', 'surface' => 'editor' ] )->get_status() );
		$this->assertSame( 400, $this->post( 'get-started/share', [ 'share' => 'link_copied', 'surface' => 'email' ] )->get_status() );
		$this->assertNull( $this->pending_event( 'form_share_actions' ) );
	}

	public function test_instant_form_is_switched_from_the_dashboard() {
		$form = $this->make_form( 'publish', 'template' );
		update_post_meta( $form, '_srfm_instant_form_settings', [ 'site_logo' => 'https://example.com/logo.png' ] );

		$response = $this->post( 'get-started/instant-form', [ 'form_id' => $form, 'enabled' => true ] );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( Get_Started::is_instant_form( $form ) );
		$this->assertSame( 'https://example.com/logo.png', get_post_meta( $form, '_srfm_instant_form_settings', true )['site_logo'], 'The rest of the design stays.' );
		$this->assertTrue( $this->items()['entry']['instant'] );
		$this->assertSame( '1', $this->pending_event( 'form_share_actions' )['properties']['instant_on_dashboard'] );

		$this->post( 'get-started/instant-form', [ 'form_id' => $form, 'enabled' => false ] );
		$this->assertFalse( Get_Started::is_instant_form( $form ) );
	}

	public function test_instant_form_needs_a_form() {
		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );

		$this->assertSame( 404, $this->post( 'get-started/instant-form', [ 'form_id' => $page, 'enabled' => true ] )->get_status() );
		$this->assertSame( '', get_post_meta( $page, '_srfm_instant_form_settings', true ) );
	}

	public function test_a_new_page_is_a_draft_with_the_form_on_it() {
		$form = $this->make_form( 'publish', 'template' );

		$response = $this->post( 'get-started/add-to-page', [ 'form_id' => $form, 'title' => 'Get a quote' ] );
		$page     = get_post( $response->get_data()['page_id'] );

		$this->assertSame( 'page', $page->post_type );
		$this->assertSame( 'draft', $page->post_status, 'Nothing goes live until the owner publishes it.' );
		$this->assertSame( 'Get a quote', $page->post_title );
		$this->assertStringContainsString( Get_Started::form_block( $form ), $page->post_content );
		$this->assertSame( '1', $this->pending_event( 'form_share_actions' )['properties']['page_new_editor'] );
	}

	public function test_an_existing_page_is_opened_with_the_form_to_add_and_left_unchanged() {
		$form    = $this->make_form( 'publish', 'template' );
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
			]
		);

		$response = $this->post( 'get-started/add-to-page', [ 'form_id' => $form, 'page_id' => $page_id, 'surface' => 'dashboard' ] );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( Get_Started::ADD_FORM_PARAM . '=' . $form, $response->get_data()['edit_url'] );
		$this->assertStringNotContainsString( 'srfm/form', get_post_field( 'post_content', $page_id ), 'The live page changes only when the owner updates it.' );
		$this->assertSame( '1', $this->pending_event( 'form_share_actions' )['properties']['page_existing_dashboard'] );
	}

	public function test_adding_to_a_page_needs_a_page() {
		$form  = $this->make_form( 'publish', 'template' );
		$other = $this->make_form( 'publish', 'template' );

		$this->assertSame( 404, $this->post( 'get-started/add-to-page', [ 'form_id' => $form, 'page_id' => $other ] )->get_status() );
		$this->assertNull( $this->pending_event( 'form_share_actions' ) );
	}

	public function test_the_site_step_is_done_once_visitors_can_reach_the_form() {
		$form = $this->make_form( 'publish', 'template' );
		$this->assertFalse( $this->items()['site']['done'] );

		update_post_meta( $form, '_srfm_instant_form_settings', [ 'enable_instant_form' => true ] );
		$this->assertTrue( $this->items()['site']['done'], 'Its own Instant Form page counts.' );

		update_post_meta( $form, '_srfm_instant_form_settings', [ 'enable_instant_form' => false ] );
		self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Contact',
				'post_content' => '<!-- wp:srfm/form {"id":' . $form . '} /-->',
			]
		);
		$site = $this->items()['site'];
		$this->assertTrue( $site['done'], 'So does a published page.' );
		$this->assertSame( 'Contact', $site['placed_on'] );
	}

	public function test_pages_list_says_which_already_show_the_form() {
		$form = $this->make_form( 'publish', 'template' );
		$with = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_title'   => 'Contact',
				'post_content' => '[sureforms id="' . $form . '"]',
			]
		);
		self::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_title'  => 'About',
				'post_status' => 'draft',
			]
		);

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$request = new WP_REST_Request( 'GET', '/sureforms/v1/get-started/pages' );
		$request->set_param( 'form_id', $form );
		$pages = array_column( rest_do_request( $request )->get_data(), null, 'id' );

		$this->assertCount( 2, $pages, 'Drafts are listed too.' );
		$this->assertTrue( $pages[ $with ]['has_form'] );
		$this->assertSame( '', $pages[ $with ]['builder'] );
	}

	public function test_opening_the_dialog_is_counted_but_is_not_a_share() {
		$this->post( 'get-started/share', [ 'share' => 'opened', 'surface' => 'editor' ] );

		$this->assertSame( '1', $this->pending_event( 'form_share_actions' )['properties']['opened_editor'] );
		$this->assertNull( $this->pending_event( 'first_form_shared' ) );
	}

	public function test_a_block_editor_page_opens_with_the_form_to_add() {
		$form = $this->make_form( 'publish', 'template' );
		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );

		$data = $this->post( 'get-started/add-to-page', [ 'form_id' => $form, 'page_id' => $page ] )->get_data();

		$this->assertSame( '', $data['builder'] );
		$this->assertStringContainsString( 'action=edit', $data['edit_url'] );
	}
}
