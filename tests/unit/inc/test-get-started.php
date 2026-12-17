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
		unset( $_GET['srfm_popup'], $_GET['srfm_test'], $_GET['page'], $_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] );
		// Filters added by a test go with parent::tear_down() (hooks are
		// restored), even when an assertion failed first; the status is
		// cached, so read it again next time.
		\SRFM\Inc\Email_Delivery\Status::reset();
		$this->set_importers( null );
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

	public function test_pages_still_showing_an_imported_form_are_found_past_posts_about_the_plugin() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		// The page that still embeds the old WPForms form: the oldest post, no marker in its title.
		$page = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Contact',
				'post_content' => '[wpforms id="5"]',
				'post_date'    => '2020-01-01 00:00:00',
			]
		);
		// Newer posts that only talk about the plugin: a relevance search ranks them first.
		for ( $i = 0; $i < 25; $i++ ) {
			self::factory()->post->create(
				[
					'post_status'  => 'publish',
					'post_title'   => 'WPForms review ' . $i,
					'post_content' => 'Why we moved off wpforms.',
				]
			);
		}

		$method = new ReflectionMethod( Get_Started::class, 'get_pages_with_imported_sources' );
		$method->setAccessible( true );
		$pages = $method->invoke(
			Get_Started::get_instance(),
			[
				[
					'source_key' => 'wpforms',
					'source_id'  => '5',
				],
			]
		);

		$this->assertCount( 1, $pages );
		$this->assertSame( 'Contact', $pages[0]['title'] );
		$this->assertStringContainsString( 'post=' . $page, $pages[0]['edit_url'] );
	}

	/**
	 * The page scan is cached until a post is saved, and a saved post makes
	 * the next read scan again.
	 */
	public function test_forget_swap_pages() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$imported = [
			[
				'source_key' => 'ninja',
				'source_id'  => '3',
			],
		];
		$method   = new ReflectionMethod( Get_Started::class, 'get_pages_with_imported_sources' );
		$method->setAccessible( true );
		// A post that only mentions the plugin is not read at all.
		self::factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'We tried ninja forms once.',
			]
		);
		$this->assertSame( [], $method->invoke( Get_Started::get_instance(), $imported ) );

		// Cached: a page added without save_post is not seen yet.
		global $wpdb;
		$wpdb->insert(
			$wpdb->posts,
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Contact',
				'post_content' => '[ninja_form id=3]',
			]
		);
		$this->assertSame( [], $method->invoke( Get_Started::get_instance(), $imported ) );

		Get_Started::forget_swap_pages();
		$this->assertCount( 1, $method->invoke( Get_Started::get_instance(), $imported ) );

		// A page past the first batch still counts: 500 older embeds of
		// another form fill the first read.
		for ( $i = 0; $i < 500; $i++ ) {
			$wpdb->insert(
				$wpdb->posts,
				[
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'Old ' . $i,
					'post_content' => '[ninja_form id=99]',
				]
			);
		}
		$wpdb->insert(
			$wpdb->posts,
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Newer',
				'post_content' => '[ninja_form id=3]',
			]
		);
		Get_Started::forget_swap_pages();
		$this->assertCount( 2, $method->invoke( Get_Started::get_instance(), $imported ) );

		// Deleting a post clears the cache.
		set_transient( 'srfm_get_started_swap_pages', [ 'regex' => 'x', 'pages' => [] ] );
		wp_delete_post( self::factory()->post->create(), true );
		$this->assertFalse( get_transient( 'srfm_get_started_swap_pages' ) );

		// Saving any post clears it too.
		set_transient( 'srfm_get_started_swap_pages', [ 'regex' => 'x', 'pages' => [] ] );
		self::factory()->post->create();
		$this->assertFalse( get_transient( 'srfm_get_started_swap_pages' ) );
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

	public function test_record_entry_an_admin_entry_is_a_test_and_a_visitor_entry_is_real() {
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

	public function test_get_state_hidden_list_stays_hidden() {
		Helper::update_srfm_option( Get_Started::OPTION_KEY, [ 'hidden' => true ] );
		$this->assertFalse( Get_Started::get_instance()->get_state()['show'] );
	}

	public function test_rest_state_returns_the_list() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		do_action( 'rest_api_init' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/sureforms/v1/get-started/state' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( Get_Started::get_instance()->get_state(), $response->get_data() );
	}

	public function test_use_test_recipient_replaces_only_the_owner_copy_of_that_form() {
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
		// Only the test address: the form's CC and BCC lines are dropped, the rest kept.
		$headers = "X-Mailer: PHP/8\r\nContent-Type: text/html; charset=utf-8\r\nCc: boss@example.org\r\nBcc: audit@example.org\r\nReply-To: a@example.org\r\n";
		$tested  = $started->use_test_recipient( $parsed + [ 'headers' => $headers ], [], $owner, [ 'form-id' => $form_id ] );
		$this->assertStringNotContainsString( 'example.org', str_replace( 'a@example.org', '', $tested['headers'] ) );
		$this->assertStringContainsString( "Content-Type: text/html; charset=utf-8\r\nReply-To: a@example.org\r\n", $tested['headers'] );
		// The visitor's own copy and other forms keep their recipients.
		$this->assertSame( $parsed, $started->use_test_recipient( $parsed, [], $visitor, [ 'form-id' => $form_id ] ) );
		$this->assertSame( $parsed, $started->use_test_recipient( $parsed, [], $owner, [ 'form-id' => $other ] ) );

		// An unknown or expired token does nothing.
		$_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] = 'nope';
		$this->assertSame( $parsed, $started->use_test_recipient( $parsed, [], $owner, [ 'form-id' => $form_id ] ) );
		unset( $_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] );
	}

	public function test_rest_minimize_folds_the_list_and_opens_it_again() {
		$this->assertFalse( Get_Started::get_instance()->get_state()['minimized'] );

		$this->assertSame( 200, $this->post( 'get-started/minimize', [ 'minimized' => true ] )->get_status() );
		$this->assertTrue( Get_Started::get_instance()->get_state()['minimized'] );

		$this->assertSame( 200, $this->post( 'get-started/minimize', [ 'minimized' => false ] )->get_status() );
		$this->assertFalse( Get_Started::get_instance()->get_state()['minimized'] );
	}

	public function test_rest_show_brings_a_hidden_list_back() {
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
			[ 'POST', 'get-started/ready-dismiss' ],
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

	public function test_rest_mood_is_asked_once_per_form_and_totals_are_tracked() {
		$form  = $this->make_form( 'publish', 'ai' );
		$other = $this->make_form( 'publish', 'template' );

		$this->assertSame( 200, $this->post( 'get-started/mood', [ 'mood' => 'hard', 'form_id' => $form ] )->get_status() );
		$this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => $form ] );
		// The old follow-up's `reason` is ignored: nothing saved, no event.
		$this->post( 'get-started/mood', [ 'mood' => 'hard', 'form_id' => $form, 'reason' => 'fields' ] );
		$this->assertArrayNotHasKey( 'reason', get_option( Get_Started::FORMS_OPTION )[ $form ]['mood'] );
		$this->assertNull( $this->pending_event( 'publish_mood_reason' ) );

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
		$this->assertArrayNotHasKey( 'reason_fields', $totals['properties'] );

		$this->assertSame( 404, $this->post( 'get-started/mood', [ 'mood' => 'easy', 'form_id' => 999999 ] )->get_status() );
	}

	public function test_rest_praise_counts_once_per_form_after_an_easy_answer() {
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

	/**
	 * AI counts as connected only while the stored connection still works.
	 */
	public function test_ai_connected_needs_a_working_connection() {
		$started = Get_Started::get_instance();

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
		$legacy = $started->get_editor_data()['ai_connected'];
		update_option( 'srfm_ai_auth_user_email', [ 'account_ref' => '3f2a9c1e-5b7d-4e8a-9c21-7d4e5f6a8b90' ] );
		$current = $started->get_editor_data()['ai_connected'];
		delete_option( 'srfm_ai_auth_user_email' );

		$this->assertFalse( $legacy );
		$this->assertTrue( $current );
	}

	public function test_get_editor_data_page_load_copy_leaves_out_the_queried_parts() {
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

	public function test_rest_confirm_mail_is_kept_per_form() {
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

	/**
	 * Without Stripe a payment form keeps the entry but takes no money: that
	 * is not the form working, so it is not its first real entry. Once Stripe
	 * is connected it is.
	 */
	public function test_record_entry_a_payment_form_without_stripe_is_not_a_real_entry() {
		$form = $this->make_form( 'publish', 'template' );
		wp_update_post(
			[
				'ID'           => $form,
				'post_content' => '<!-- wp:srfm/payment {"block_id":"a1"} /-->',
			]
		);
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );

		Get_Started::get_instance()->record_entry( 1, $form );
		$this->assertFalse( $this->items()['entry']['done'], 'No money taken, no first real entry.' );
		$this->assertFalse( Get_Started::get_instance()->get_state()['ask_feedback'] );

		Helper::update_srfm_option( 'payment_settings', [ 'stripe' => [ 'stripe_connected' => true ] ] );
		Get_Started::get_instance()->record_entry( 2, $form );
		$this->assertTrue( $this->items()['entry']['done'] );
	}

	/**
	 * A PayPal-only payment form takes money once PayPal is connected: its
	 * real entries count, and the payment steps are done, without Stripe.
	 */
	public function test_record_entry_a_paypal_payment_form_counts_once_paypal_is_connected() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$form = $this->make_form( 'publish', 'template' );
		wp_update_post(
			[
				'ID'           => $form,
				'post_content' => '<!-- wp:srfm/payment {"block_id":"a1","paymentMethods":["paypal"]} /-->',
			]
		);
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$paypal = static function ( $methods ) {
			$methods['paypal'] = [
				'id'      => 'paypal',
				'enabled' => true,
			];
			return $methods;
		};

		Get_Started::get_instance()->record_entry( 1, $form );
		$this->assertFalse( $this->items()['entry']['done'], 'PayPal not connected yet.' );

		add_filter( 'srfm_payment_methods_registry', $paypal );
		$this->assertTrue( $this->items()['stripe']['done'] );
		$this->assertTrue( Get_Started::get_instance()->get_editor_data( $form )['stripe']['connected'] );
		Get_Started::get_instance()->record_entry( 2, $form );
		remove_filter( 'srfm_payment_methods_registry', $paypal );

		$this->assertTrue( $this->items()['entry']['done'] );
	}

	/**
	 * With Payments switched off, a payment form is an ordinary one: no
	 * payment step anywhere, and its entries count.
	 */
	public function test_get_state_has_no_payment_step_while_payments_is_off() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		Helper::update_srfm_option( 'onboarding_analytics', [ 'goal' => 'payments' ] );
		$form = $this->make_form( 'publish', 'template' );
		wp_update_post(
			[
				'ID'           => $form,
				'post_content' => '<!-- wp:srfm/payment {"block_id":"a1"} /-->',
			]
		);
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$off = static function ( $enabled, $key ) {
			return 'payments' === $key ? false : $enabled;
		};
		add_filter( 'srfm_feature_enabled', $off, 10, 2 );
		\SRFM\Inc\Features::reset();

		$items  = $this->items();
		$editor = Get_Started::get_instance()->get_editor_data( $form );
		Get_Started::get_instance()->record_entry( 1, $form );
		$entry = $this->items()['entry']['done'];

		remove_filter( 'srfm_feature_enabled', $off, 10 );
		\SRFM\Inc\Features::reset();
		Helper::update_srfm_option( 'onboarding_analytics', [] );

		$this->assertArrayNotHasKey( 'stripe', $items );
		$this->assertNull( $editor['stripe'] );
		$this->assertTrue( $entry );
	}

	/**
	 * The editor panel gets a Stripe step for a payment form only, done once
	 * Stripe is connected.
	 */
	public function test_get_editor_data_has_a_stripe_step_for_a_payment_form_only() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$plain = $this->make_form( 'publish', 'template' );
		$this->assertNull( Get_Started::get_instance()->get_editor_data( $plain )['stripe'] );

		$paid = $this->make_form( 'publish', 'template' );
		wp_update_post(
			[
				'ID'           => $paid,
				'post_content' => '<!-- wp:srfm/payment {"block_id":"a1"} /-->',
			]
		);
		$stripe = Get_Started::get_instance()->get_editor_data( $paid )['stripe'];
		$this->assertFalse( $stripe['connected'] );
		$this->assertNotEmpty( $stripe['url'] );

		Helper::update_srfm_option( 'payment_settings', [ 'stripe' => [ 'stripe_connected' => true ] ] );
		$this->assertTrue( Get_Started::get_instance()->get_editor_data( $paid )['stripe']['connected'] );
	}

	public function test_unknown_answers_are_refused() {
		$this->assertSame( 400, $this->post( 'get-started/mood', [ 'mood' => 'meh' ] )->get_status() );
		$this->assertSame( 400, $this->post( 'get-started/entry-feedback', [ 'answer' => 'maybe' ] )->get_status() );
		// The old Yes / Partly / No answers are gone.
		foreach ( [ 'yes', 'partly', 'no' ] as $old ) {
			$this->assertSame( 400, $this->post( 'get-started/entry-feedback', [ 'answer' => $old ] )->get_status(), $old );
		}
	}

	public function test_rest_entry_feedback_is_tracked_with_the_goal() {
		$blob = Helper::get_srfm_option( 'onboarding_analytics', [] );
		Helper::update_srfm_option( 'onboarding_analytics', [ 'goal' => 'contact' ] );

		$this->post( 'get-started/entry-feedback', [ 'answer' => 'down' ] );
		Helper::update_srfm_option( 'onboarding_analytics', $blob );

		$event = $this->pending_event( 'first_entry_feedback' );
		$this->assertSame( 'down', $event['event_value'] );
		$this->assertSame( 'contact', $event['properties']['goal'] );
	}

	public function test_rest_share_counts_per_way_and_place() {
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

	public function test_rest_instant_form_is_switched_from_the_dashboard() {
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

	public function test_rest_add_to_page_makes_a_new_draft_page_with_the_form() {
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
		$this->assertSame( '', $this->items()['site']['placed_url'], 'Not on a page yet.' );

		update_post_meta( $form, '_srfm_instant_form_settings', [ 'enable_instant_form' => true ] );
		$this->assertTrue( $this->items()['site']['done'], 'Its own Instant Form page counts.' );

		update_post_meta( $form, '_srfm_instant_form_settings', [ 'enable_instant_form' => false ] );
		$page = self::factory()->post->create(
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
		$this->assertSame( get_permalink( $page ), $site['placed_url'] );
	}

	/**
	 * The editor gets the newest unpublished page holding the form ("Draft
	 * page created · Publish it"), by its own block only, and none once the
	 * form is on a published page.
	 */
	public function test_editor_data_draft_page_until_the_form_is_on_a_published_page() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$form  = $this->make_form( 'publish', 'template' );
		$other = $this->make_form( 'publish', 'template' );
		$this->assertNull( Get_Started::get_instance()->get_editor_data( $form )['draft_page'] );
		$this->assertArrayNotHasKey( 'draft_page', Get_Started::get_instance()->get_editor_data( $form, false ) );

		$page = function ( $status, $content, $title = 'Draft' ) {
			return self::factory()->post->create(
				[
					'post_type'    => 'page',
					'post_status'  => $status,
					'post_title'   => $title,
					'post_content' => $content,
				]
			);
		};
		// Another form's block next to an image with this form's ID: not it.
		$page( 'draft', Get_Started::form_block( $other ) . '<!-- wp:image {"id":' . $form . '} /-->' );
		$this->assertNull( Get_Started::get_instance()->get_editor_data( $form )['draft_page'] );

		$page( 'draft', Get_Started::form_block( $form ), 'Older' );
		$newest = $page( 'pending', '<!-- wp:srfm/form {"blockId":"x","id":' . $form . '} /-->', 'Contact us' );
		$this->assertSame(
			[
				'id'       => $newest,
				'title'    => 'Contact us',
				'edit_url' => get_edit_post_link( $newest, 'raw' ),
			],
			Get_Started::get_instance()->get_editor_data( $form )['draft_page']
		);

		$page( 'publish', Get_Started::form_block( $form ), 'Live' );
		$data = Get_Started::get_instance()->get_editor_data( $form );
		$this->assertSame( 'Live', $data['embedded_on']['title'] );
		$this->assertNull( $data['draft_page'] );
	}

	public function test_rest_pages_says_which_already_show_the_form() {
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

	/**
	 * The popup view needs the `srfm_popup` flag and an administrator.
	 */
	public function test_is_popup_view_needs_the_flag_and_an_admin() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertFalse( Get_Started::is_popup_view(), 'No flag, no popup.' );

		$_GET['srfm_popup'] = '1';
		$this->assertTrue( Get_Started::is_popup_view() );

		$_GET['srfm_popup'] = '0';
		$this->assertFalse( Get_Started::is_popup_view(), 'An empty flag does not count.' );

		$_GET['srfm_popup'] = '1';
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertFalse( Get_Started::is_popup_view(), 'Only administrators get the bare page.' );
	}

	/**
	 * Outside the popup nothing is hooked; inside it the chrome is hidden and
	 * the ready and form scripts are printed, plus SureMail's bar on its page.
	 */
	public function test_popup_view_hooks_only_inside_the_popup() {
		$started = Get_Started::get_instance();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$started->popup_view();
		$this->assertFalse( has_action( 'wp_footer', [ $started, 'print_popup_form_script' ] ), 'Nothing hooked outside the popup.' );

		$_GET['srfm_popup'] = '1';
		$started->popup_view();
		$this->assertNotFalse( has_filter( 'show_admin_bar', '__return_false' ) );
		$this->assertNotFalse( has_action( 'admin_head', [ $started, 'print_popup_admin_styles' ] ) );
		$this->assertSame( 999, has_action( 'admin_bar_menu', [ $started, 'remove_popup_account_menu' ] ) );
		$this->assertNotFalse( has_action( 'admin_footer', [ $started, 'print_popup_ready_script' ] ) );
		$this->assertNotFalse( has_action( 'wp_footer', [ $started, 'print_popup_ready_script' ] ) );
		$this->assertNotFalse( has_action( 'wp_footer', [ $started, 'print_popup_form_script' ] ) );
		$this->assertFalse( has_action( 'admin_footer', [ $started, 'print_popup_suremail_script' ] ), 'SureMail bar only on its page.' );

		$_GET['page'] = 'suremail';
		$started->popup_view();
		$this->assertNotFalse( has_action( 'admin_footer', [ $started, 'print_popup_suremail_script' ] ) );
	}

	/**
	 * A test token that was never issued does not become the test cookie.
	 */
	public function test_popup_view_ignores_an_unknown_test_token() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$_GET['srfm_popup'] = '1';
		$_GET['srfm_test']  = 'notissued';

		Get_Started::get_instance()->popup_view();

		$this->assertArrayNotHasKey( Get_Started::TEST_RECIPIENT_COOKIE, $_COOKIE );
	}

	/**
	 * SureMail's popup bar: the config carries the status route, the way back
	 * to the email setup in the popup, and the states that close it.
	 */
	public function test_print_popup_suremail_script_prints_the_bar_and_status_watch() {
		ob_start();
		Get_Started::get_instance()->print_popup_suremail_script();
		$out = ob_get_clean();

		$this->assertStringContainsString( '<style id="srfm-popup-suremail">', $out );
		$this->assertStringContainsString( '<script id="srfm-popup-suremail">', $out );
		$this->assertStringContainsString( 'srfm-mail-done', $out );
		$this->assertMatchesRegularExpression( '/\} \)\( (\{.*\}) \);/s', $out );

		preg_match( '/\} \)\( (\{.*\}) \);/s', $out, $match );
		$config = json_decode( $match[1], true );
		$this->assertStringContainsString( 'sureforms/v1/email-delivery/status', $config['statusUrl'] );
		$this->assertSame( [ 'ready', 'other_mailer' ], $config['okStates'] );
		$this->assertStringContainsString( 'srfm_popup=1', $config['backUrl'] );
		$this->assertStringContainsString( '#/email-setup', $config['backUrl'] );
		$this->assertSame( 'Back to email setup', $config['backLabel'] );
		$this->assertNotEmpty( $config['nonce'] );
	}

	/**
	 * The account menu (with its Gravatar images) goes; other nodes stay.
	 */
	public function test_remove_popup_account_menu_drops_only_the_account_node() {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$bar = new WP_Admin_Bar();
		$bar->add_node(
			[
				'id'    => 'my-account',
				'title' => 'Howdy',
			]
		);
		$bar->add_node(
			[
				'id'    => 'site-name',
				'title' => 'Site',
			]
		);

		Get_Started::get_instance()->remove_popup_account_menu( $bar );

		$this->assertNull( $bar->get_node( 'my-account' ) );
		$this->assertNotNull( $bar->get_node( 'site-name' ) );
	}

	/**
	 * The ready script posts `srfm-popup-ready` to the same origin once the
	 * DOM is built.
	 */
	public function test_print_popup_ready_script_posts_ready_to_the_parent() {
		ob_start();
		Get_Started::get_instance()->print_popup_ready_script();
		$out = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<script[^>]*id="srfm-popup-ready"/', $out );
		$this->assertStringContainsString( "type:'srfm-popup-ready'", $out );
		$this->assertStringContainsString( 'window.location.origin', $out );
		$this->assertStringContainsString( 'DOMContentLoaded', $out );
	}

	/**
	 * Admin screens in the popup hide the bar, the menu and notices.
	 */
	public function test_print_popup_admin_styles_hides_admin_chrome() {
		ob_start();
		Get_Started::get_instance()->print_popup_admin_styles();
		$out = ob_get_clean();

		$this->assertStringStartsWith( '<style id="srfm-popup-view">', $out );
		$this->assertStringContainsString( '#wpadminbar', $out );
		$this->assertStringContainsString( '#adminmenumain', $out );
		$this->assertStringContainsString( '.notice', $out );
		$this->assertStringContainsString( 'display:none!important', $out );
	}

	/**
	 * The form in the popup reports its success message to the editor.
	 */
	public function test_print_popup_form_script_reports_a_submission() {
		ob_start();
		Get_Started::get_instance()->print_popup_form_script();
		$out = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<script[^>]*id="srfm-popup-form"/', $out );
		$this->assertStringContainsString( "addEventListener('srfm_form_submission_success'", $out );
		$this->assertStringContainsString( "type:'srfm-test-submitted'", $out );
		$this->assertStringContainsString( 'window.location.origin', $out );
	}

	/**
	 * Only the first entry of each kind is kept: a later real entry does not
	 * move the time or the form the feedback card names.
	 */
	public function test_record_entry_keeps_the_first_of_each_kind() {
		$first  = $this->make_form( 'publish', 'template' );
		$second = $this->make_form( 'publish', 'template' );

		Get_Started::get_instance()->record_entry( 0, $first );
		$saved = Helper::get_srfm_option( Get_Started::OPTION_KEY, [] );
		$this->assertSame( $first, $saved['real_entry_form'] );
		$this->assertArrayNotHasKey( 'test_entry_at', $saved, 'A visitor entry is not a test.' );

		Helper::update_srfm_option( Get_Started::OPTION_KEY, array_merge( $saved, [ 'real_entry_at' => 12345 ] ) );
		Get_Started::get_instance()->record_entry( 0, $second );
		$saved = Helper::get_srfm_option( Get_Started::OPTION_KEY, [] );
		$this->assertSame( 12345, $saved['real_entry_at'] );
		$this->assertSame( $first, $saved['real_entry_form'] );
	}

	/**
	 * Every Get started route is added to the registry, admin-only, and the
	 * routes already there are kept.
	 */
	public function test_register_routes_adds_every_route_and_keeps_existing_ones() {
		$started = Get_Started::get_instance();
		$routes  = $started->register_routes( [ 'other/route' => [ 'methods' => 'GET' ] ] );

		$this->assertArrayHasKey( 'other/route', $routes );
		$expected = [
			'get-started/editor'         => 'GET',
			'get-started/test-recipient' => 'POST',
			'get-started/state'          => 'GET',
			'get-started/hide'           => 'POST',
			'get-started/minimize'       => 'POST',
			'get-started/show'           => 'POST',
			'get-started/ready-dismiss'  => 'POST',
			'get-started/confirm'        => 'POST',
			'get-started/mood'           => 'POST',
			'get-started/praise'         => 'POST',
			'get-started/entry-feedback' => 'POST',
			'get-started/share'          => 'POST',
			'get-started/instant-form'   => 'POST',
			'get-started/pages'          => 'GET',
			'get-started/add-to-page'    => 'POST',
		];
		foreach ( $expected as $route => $method ) {
			$this->assertArrayHasKey( $route, $routes );
			$this->assertSame( $method, $routes[ $route ]['methods'], $route );
			$this->assertSame( [ Helper::class, 'get_items_permissions_check' ], $routes[ $route ]['permission_callback'], $route );
			$this->assertSame( $started, $routes[ $route ]['callback'][0], $route );
		}
		$this->assertSame( Get_Started::CONFIRMABLE_ITEMS, $routes['get-started/confirm']['args']['item']['enum'] );
		$this->assertSame( Get_Started::ENTRY_ANSWERS, $routes['get-started/entry-feedback']['args']['answer']['enum'] );
		$this->assertArrayNotHasKey( 'reason', $routes['get-started/mood']['args'] );

		$this->assertCount( count( $expected ), $started->register_routes( 'not an array' ), 'A bad registry starts empty.' );
	}

	/**
	 * A site with no forms when the plugin updates gets the list, and keeps
	 * it as forms come; one that already had forms never gets it, and its
	 * email-setup card stays.
	 */
	public function test_note_existing_site() {
		Get_Started::note_existing_site();
		$this->assertFalse( Helper::get_srfm_option( Get_Started::OPTION_KEY, [] )['existing_site'] );
		$this->assertTrue( Get_Started::get_instance()->get_state()['show'] );

		// Noted once: forms made later do not change it.
		$this->make_form( 'draft', 'template' );
		Get_Started::note_existing_site();
		$this->assertFalse( Helper::get_srfm_option( Get_Started::OPTION_KEY, [] )['existing_site'] );
		$this->assertTrue( Get_Started::get_instance()->get_state()['show'] );

		// A site that had forms (made before `_srfm_created_via` existed).
		Helper::update_srfm_option( Get_Started::OPTION_KEY, [] );
		$this->form_ids[] = self::factory()->post->create(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
			]
		);
		Get_Started::note_existing_site();
		$state = Get_Started::get_instance()->get_state();
		$this->assertTrue( Helper::get_srfm_option( Get_Started::OPTION_KEY, [] )['existing_site'] );
		$this->assertFalse( $state['show'] );
		$this->assertFalse( $state['can_restore'] );
		$this->assertFalse( Get_Started::get_instance()->is_list_kept() );
	}

	/**
	 * The list is kept until the owner hides it.
	 */
	public function test_is_list_kept_until_hidden() {
		$this->assertTrue( Get_Started::get_instance()->is_list_kept() );

		Helper::update_srfm_option( Get_Started::OPTION_KEY, [ 'hidden' => true ] );
		$this->assertFalse( Get_Started::get_instance()->is_list_kept() );
	}

	/**
	 * Hiding saves the flag and takes the list off the dashboard; without a
	 * nonce it is refused and nothing changes.
	 */
	public function test_rest_hide_saves_the_flag_and_needs_a_nonce() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$denied = Get_Started::get_instance()->rest_hide( new WP_REST_Request( 'POST', '/sureforms/v1/get-started/hide' ) );
		$this->assertWPError( $denied );
		$this->assertSame( 403, $denied->get_error_data()['status'] );
		$this->assertTrue( Get_Started::get_instance()->is_list_kept() );

		$response = $this->post( 'get-started/hide', [] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ 'success' => true ], $response->get_data() );
		$this->assertTrue( Helper::get_srfm_option( Get_Started::OPTION_KEY, [] )['hidden'] );
		$this->assertFalse( Get_Started::get_instance()->get_state()['show'] );
	}

	/**
	 * A test recipient is stored under a fresh token for that form; an ID that
	 * is not a form is refused and nothing is stored.
	 */
	public function test_rest_test_recipient_stores_the_address_under_a_token() {
		$form = $this->make_form( 'publish', 'template' );
		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );

		$response = $this->post( 'get-started/test-recipient', [ 'form_id' => $form, 'email' => 'tester@example.com' ] );
		$this->assertSame( 200, $response->get_status() );
		$token = $response->get_data()['token'];
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{24}$/', $token );
		$this->assertSame(
			[
				'form_id' => $form,
				'email'   => 'tester@example.com',
			],
			get_transient( Get_Started::TEST_RECIPIENT_PREFIX . $token )
		);

		$refused = $this->post( 'get-started/test-recipient', [ 'form_id' => $page, 'email' => 'tester@example.com' ] );
		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 'srfm_invalid_test_recipient', $refused->get_data()['code'] );
	}

	/**
	 * `clear` drops this browser's test recipient for that form (the test
	 * popup closed): the transient and the cookie. One for another form stays,
	 * and without `clear` an address is still needed.
	 */
	public function test_rest_test_recipient_clear_drops_the_address_for_that_form() {
		$form  = $this->make_form( 'publish', 'template' );
		$other = $this->make_form( 'publish', 'template' );
		$token = $this->post( 'get-started/test-recipient', [ 'form_id' => $form, 'email' => 'tester@example.com' ] )->get_data()['token'];

		$this->assertSame( 400, $this->post( 'get-started/test-recipient', [ 'form_id' => $form ] )->get_status(), 'No address, no clear: refused.' );

		$_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] = $token;
		$response = $this->post(
			'get-started/test-recipient',
			[
				'form_id' => $other,
				'clear'   => true,
			]
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertNotFalse( get_transient( Get_Started::TEST_RECIPIENT_PREFIX . $token ), 'Another form keeps it.' );
		$this->assertSame( $token, $_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] );

		$response = $this->post(
			'get-started/test-recipient',
			[
				'form_id' => $form,
				'clear'   => true,
			]
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ 'success' => true ], $response->get_data() );
		$this->assertFalse( get_transient( Get_Started::TEST_RECIPIENT_PREFIX . $token ) );
		$this->assertArrayNotHasKey( Get_Started::TEST_RECIPIENT_COOKIE, $_COOKIE );

		// Nothing left to clear is fine too.
		$this->assertSame(
			200,
			$this->post(
				'get-started/test-recipient',
				[
					'form_id' => $form,
					'clear'   => true,
				]
			)->get_status()
		);
	}

	/**
	 * The test's notification still goes to the test address, then the
	 * address is dropped once the submission is done (srfm_form_submit), so
	 * the next one goes to the form's own recipients. The entry is recorded
	 * (srfm_submission_accepted) before the emails, so that is too early.
	 */
	public function test_a_test_submission_clears_its_recipient_after_the_emails() {
		$form  = $this->make_form( 'publish', 'template' );
		$other = $this->make_form( 'publish', 'template' );
		$token = $this->post( 'get-started/test-recipient', [ 'form_id' => $form, 'email' => 'tester@example.com' ] )->get_data()['token'];
		$this->login_cookie( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] = $token;

		$started = Get_Started::get_instance();
		$owner   = [ 'email_to' => '{admin_email}' ];
		$parsed  = [ 'to' => 'admin@example.org' ];

		do_action( 'srfm_submission_accepted', 1, $form, [] );
		$this->assertTrue( $this->items()['test']['done'] );
		$this->assertSame( 'tester@example.com', $started->use_test_recipient( $parsed, [], $owner, [ 'form-id' => $form ] )['to'] );

		// Another form's submission leaves it.
		do_action( 'srfm_form_submit', [ 'form_id' => $other ] );
		$this->assertNotFalse( get_transient( Get_Started::TEST_RECIPIENT_PREFIX . $token ) );

		do_action( 'srfm_form_submit', [ 'form_id' => $form ] );
		$this->assertFalse( get_transient( Get_Started::TEST_RECIPIENT_PREFIX . $token ) );
		$this->assertArrayNotHasKey( Get_Started::TEST_RECIPIENT_COOKIE, $_COOKIE );
		$this->assertSame( $parsed, $started->use_test_recipient( $parsed, [], $owner, [ 'form-id' => $form ] ) );
	}

	/**
	 * Through the real submit handler: the test's notification goes to the
	 * test address, and only then (srfm_form_submit, after send_email()) is
	 * the address dropped. If the action ever moved ahead of the emails, the
	 * test notification would go to the form's own recipients and this fails.
	 */
	public function test_clear_used_test_recipient() {
		$form = $this->make_form( 'publish', 'template' );
		update_post_meta( $form, '_srfm_captcha_security_type', 'none' );
		update_option( 'srfm_security_settings_options', [ 'srfm_honeypot' => false ] );
		update_post_meta( $form, '_srfm_form_confirmation', [ [ 'confirmation_type' => 'same page', 'message' => 'Thanks' ] ] );
		update_post_meta(
			$form,
			'_srfm_email_notification',
			[
				[
					'id'         => 1,
					'status'     => true,
					'name'       => 'Admin notification',
					'email_to'   => '{admin_email}',
					'subject'    => 'New response',
					'email_body' => '{all_data}',
				],
			]
		);
		$token = $this->post( 'get-started/test-recipient', [ 'form_id' => $form, 'email' => 'tester@example.com' ] )->get_data()['token'];
		$_COOKIE[ Get_Started::TEST_RECIPIENT_COOKIE ] = $token;

		// Where each email went, and whether the address was still set then.
		$sent = [];
		add_filter(
			'pre_wp_mail',
			static function ( $short, $atts ) use ( &$sent, $token ) {
				$sent[] = [ $atts['to'], false !== get_transient( Get_Started::TEST_RECIPIENT_PREFIX . $token ) ];
				return true;
			},
			10,
			2
		);

		$request = new WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params( [ 'form-id' => (string) $form ] );
		ob_start();
		try {
			$response = \SRFM\Inc\Form_Submit::get_instance()->handle_form_submission( $request );
		} catch ( \WPDieException $e ) {
			$response = json_decode( (string) ob_get_contents(), true );
		}
		ob_end_clean();
		delete_option( 'srfm_security_settings_options' );
		if ( $response instanceof \WP_REST_Response ) {
			$response = $response->get_data();
		}

		$this->assertTrue( ! empty( $response['success'] ), 'The submission went through: ' . wp_json_encode( $response ) );
		$this->assertSame( [ [ 'tester@example.com', true ] ], $sent, 'Sent to the test address, before it was dropped.' );
		$this->assertFalse( get_transient( Get_Started::TEST_RECIPIENT_PREFIX . $token ), 'Dropped once the emails were sent.' );
		$this->assertArrayNotHasKey( Get_Started::TEST_RECIPIENT_COOKIE, $_COOKIE );
	}

	/**
	 * Closing the "You're all set" banner is kept for the site.
	 */
	public function test_rest_ready_dismiss_keeps_the_banner_closed() {
		$this->assertFalse( Get_Started::get_instance()->get_state()['ready_dismissed'] );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$denied = Get_Started::get_instance()->rest_ready_dismiss( new WP_REST_Request( 'POST', '/sureforms/v1/get-started/ready-dismiss' ) );
		$this->assertWPError( $denied );
		$this->assertFalse( Get_Started::get_instance()->get_state()['ready_dismissed'] );

		$response = $this->post( 'get-started/ready-dismiss', [] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ 'success' => true ], $response->get_data() );
		$this->assertIsInt( Helper::get_srfm_option( Get_Started::OPTION_KEY, [] )['ready_dismissed_at'] );
		$this->assertTrue( Get_Started::get_instance()->get_state()['ready_dismissed'] );
	}

	/**
	 * Titles go to the React screens as plain text: get_the_title()
	 * texturizes them, and React would print "Bob&#8217;s Form" as typed.
	 */
	public function test_plain_title() {
		$form = self::factory()->post->create(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => "Bob's Q&A",
			]
		);
		$this->form_ids[] = $form;
		update_post_meta( $form, '_srfm_created_via', 'template' );

		$this->assertStringContainsString( '&#', get_the_title( $form ), 'WordPress encodes it.' );
		$this->assertSame( "Bob\u{2019}s Q&A", Helper::plain_title( $form ) );
		$this->assertSame( "Bob\u{2019}s Q&A", $this->items()['build']['title'], 'As the dashboard gets it.' );
	}

	/**
	 * Build and Publish carry the first form's title, for their done rows.
	 */
	public function test_build_and_publish_carry_the_first_form_title() {
		$items = $this->items();
		$this->assertSame( '', $items['build']['title'] );
		$this->assertSame( '', $items['publish']['title'] );

		$this->make_form( 'draft', 'template' );
		$items = $this->items();
		$this->assertSame( 'Quote Request', $items['build']['title'] );
		$this->assertSame( 'Quote Request', $items['publish']['title'] );
	}

	/**
	 * The test response is never required: with every other required step
	 * done the list goes, though the test is still open, and a hidden list
	 * is not offered back. The entry step still holds it until a real entry.
	 */
	public function test_an_open_test_step_does_not_keep_the_list() {
		$form = $this->make_form( 'publish', 'template' );
		update_post_meta( $form, '_srfm_instant_form_settings', [ 'enable_instant_form' => true ] );
		$mail_ok = static function () {
			return [ 'state' => 'ready' ];
		};
		add_filter( 'srfm_email_delivery_status', $mail_ok );
		\SRFM\Inc\Email_Delivery\Status::reset();

		Helper::update_srfm_option( Get_Started::OPTION_KEY, [] );
		$this->assertTrue( Get_Started::get_instance()->get_state()['show'], 'No real entry yet.' );

		Helper::update_srfm_option( Get_Started::OPTION_KEY, [ 'real_entry_at' => time() ] );
		$state = Get_Started::get_instance()->get_state();
		$items = array_column( $state['items'], null, 'id' );

		Helper::update_srfm_option( Get_Started::OPTION_KEY, [ 'real_entry_at' => time(), 'hidden' => true ] );
		$hidden = Get_Started::get_instance()->get_state();

		$this->assertFalse( $items['test']['done'] );
		$this->assertFalse( $state['show'] );
		$this->assertFalse( $hidden['can_restore'] );
	}

	/**
	 * "Already collecting responses elsewhere?": the plugins the migrator can
	 * import from, by name (from the migrator's own list), and its screen.
	 * Not offered without one, while the list is hidden, in import mode, or
	 * once forms were imported.
	 */
	public function test_import_offer_names_the_plugins_the_migrator_can_import_from() {
		// None of the form plugins: no offer.
		$this->set_importers( [] );
		$this->assertNull( Get_Started::get_instance()->get_state()['import'], 'No form plugin: no offer.' );

		// Fluent Forms found (a stand-in importer, so no real table is made).
		$this->set_importers( [ 'fluent' => Test_Get_Started_Fluent_Importer::class ] );
		$offer = Get_Started::get_instance()->get_state()['import'];
		$this->assertSame(
			[
				'from' => [ 'Fluent Forms' ],
				'url'  => admin_url( 'admin.php?page=sureforms_form_settings&tab=migration-settings' ),
			],
			$offer
		);

		// Not read while the list is hidden: the dashboard does not show it.
		Helper::update_srfm_option( Get_Started::OPTION_KEY, [ 'hidden' => true ] );
		$this->assertNull( Get_Started::get_instance()->get_state()['import'], 'List hidden.' );
		Helper::update_srfm_option( Get_Started::OPTION_KEY, [] );

		// A form built here still gets the offer...
		$this->make_form( 'publish', 'template' );
		$this->assertSame( [ 'Fluent Forms' ], Get_Started::get_instance()->get_state()['import']['from'] );

		// ...until forms were imported.
		$imported = $this->make_form( 'draft', '' );
		update_option( 'srfm_imported_forms_map', [ $imported => [ 'source_key' => 'fluent', 'source_id' => '1' ] ] );
		$this->assertNull( Get_Started::get_instance()->get_state()['import'], 'Already imported.' );

		// Import mode (only imported forms): no offer either.
		foreach ( $this->form_ids as $form_id ) {
			if ( $form_id !== $imported ) {
				wp_delete_post( $form_id, true );
			}
		}
		$state = Get_Started::get_instance()->get_state();
		$this->assertSame( 'imported', $state['items'][0]['id'] );
		$this->assertSame( 'Fluent Forms', $state['items'][0]['source'], 'Named by the migrator.' );
		$this->assertNull( $state['import'], 'Import mode.' );
		delete_option( 'srfm_imported_forms_map' );
	}

	/**
	 * Swap the migrator's importer list, or put the real one back (null).
	 *
	 * @param array<string,string>|null $classes Source key => importer class.
	 * @return void
	 */
	private function set_importers( $classes ) {
		static $real = null;
		$bootstrap = \SRFM\Inc\Migrator\Bootstrap::get_instance();
		$property  = new \ReflectionProperty( $bootstrap, 'importer_classes' );
		$property->setAccessible( true );
		if ( null === $real ) {
			$real = $property->getValue( $bootstrap );
		}
		$property->setValue( $bootstrap, null === $classes ? $real : $classes );
	}

	/**
	 * The editor route returns the full panel data, with this form's own
	 * parts only when a form is given.
	 */
	public function test_rest_editor_data_returns_the_full_panel_data() {
		$form = $this->make_form( 'publish', 'template' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		do_action( 'rest_api_init' );

		$request = new WP_REST_Request( 'GET', '/sureforms/v1/get-started/editor' );
		$request->set_param( 'form_id', $form );
		$response = rest_do_request( $request );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey( 'mail_ok', $data, 'The queried parts are included.' );
		$this->assertArrayHasKey( 'embedded_on', $data );
		$this->assertTrue( $data['ask_mood'] );
		$this->assertSame( Get_Started::email_setup_url(), $data['mail_setup'] );

		$data = rest_do_request( new WP_REST_Request( 'GET', '/sureforms/v1/get-started/editor' ) )->get_data();
		$this->assertFalse( $data['ask_mood'], 'No form, no question.' );
		$this->assertNull( $data['embedded_on'] );
	}

	/**
	 * Confirming an item stamps it; mail for a form is also kept per form,
	 * and a write without a nonce is refused.
	 */
	public function test_rest_confirm_stamps_the_item() {
		$form = $this->make_form( 'publish', 'template' );

		$this->assertSame( 200, $this->post( 'get-started/confirm', [ 'item' => 'mail', 'form_id' => $form ] )->get_status() );
		$saved = Helper::get_srfm_option( Get_Started::OPTION_KEY, [] );
		$this->assertIsInt( $saved['mail_confirmed_at'] );
		$this->assertArrayNotHasKey( 'cache_confirmed_at', $saved );
		$this->assertIsInt( get_option( Get_Started::FORMS_OPTION )[ $form ]['mail_confirmed'] );

		$denied = Get_Started::get_instance()->rest_confirm( new WP_REST_Request( 'POST', '/sureforms/v1/get-started/confirm' ) );
		$this->assertSame( 403, $denied->get_error_data()['status'] );
	}

	/**
	 * A deleted form's answers go; other forms' stay, and an unknown ID
	 * changes nothing.
	 */
	public function test_forget_form_drops_only_that_form() {
		update_option(
			Get_Started::FORMS_OPTION,
			[
				11 => [ 'mood' => [ 'mood' => 'easy' ] ],
				12 => [ 'mail_confirmed' => 1 ],
			],
			false
		);
		$started = Get_Started::get_instance();

		$started->forget_form( 11 );
		$this->assertSame( [ 12 => [ 'mail_confirmed' => 1 ] ], get_option( Get_Started::FORMS_OPTION ) );

		$started->forget_form( 99 );
		$this->assertSame( [ 12 => [ 'mail_confirmed' => 1 ] ], get_option( Get_Started::FORMS_OPTION ) );
	}

	/**
	 * The entry question is answered once per site: a second answer keeps
	 * the first.
	 */
	public function test_rest_entry_feedback_keeps_the_first_answer() {
		$this->assertSame( 200, $this->post( 'get-started/entry-feedback', [ 'answer' => 'up' ] )->get_status() );
		$this->assertSame( 200, $this->post( 'get-started/entry-feedback', [ 'answer' => 'down' ] )->get_status() );

		$this->assertSame( 'up', Helper::get_srfm_option( Get_Started::OPTION_KEY, [] )['entry_feedback'] );
		$this->assertSame( 'up', Get_Started::get_instance()->get_state()['feedback'] );
		$this->assertFalse( Get_Started::get_instance()->get_state()['ask_feedback'] );
	}

	/**
	 * A fresh site: the list shows, starting at Build, with every step open
	 * and AI optional.
	 */
	public function test_get_state_on_a_fresh_site() {
		$state = Get_Started::get_instance()->get_state();

		$this->assertTrue( $state['show'] );
		$this->assertFalse( $state['minimized'] );
		$this->assertFalse( $state['can_restore'] );
		$this->assertFalse( $state['ask_feedback'] );
		$this->assertSame( '', $state['feedback_form'] );

		$ids = array_column( $state['items'], 'id' );
		$this->assertSame( [ 'build', 'publish', 'test', 'mail', 'site', 'entry', 'ai' ], array_values( array_diff( $ids, [ 'cache', 'stripe' ] ) ) );
		$items = array_column( $state['items'], null, 'id' );
		$this->assertFalse( $items['build']['done'] );
		$this->assertStringContainsString( '#/onboarding/goal', $items['build']['url'] );
		$this->assertSame( '', $items['publish']['url'] );
		$this->assertTrue( $items['ai']['optional'] );
	}

	/**
	 * With Entries off, responses are not stored and the Entries page is
	 * gone, so the panel gets no link to it.
	 */
	public function test_get_editor_data_has_no_entries_link_while_entries_is_off() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$off = static function ( $enabled, $key ) {
			return 'entries' === $key ? false : $enabled;
		};
		add_filter( 'srfm_feature_enabled', $off, 10, 2 );
		\SRFM\Inc\Features::reset();

		$data = Get_Started::get_instance()->get_editor_data();

		remove_filter( 'srfm_feature_enabled', $off, 10 );
		\SRFM\Inc\Features::reset();
		$this->assertSame( '', $data['entries_url'] );
	}

	/**
	 * The full editor copy holds the panel's links, the admin address and
	 * the "what slowed you down" help, as plain URLs for JS.
	 */
	public function test_get_editor_data_holds_the_panel_links() {
		$admin = self::factory()->user->create(
			[
				'role'       => 'administrator',
				'first_name' => 'Ada',
				'user_email' => 'ada@example.com',
			]
		);
		wp_set_current_user( $admin );

		$data = Get_Started::get_instance()->get_editor_data();

		$this->assertSame( admin_url( 'admin.php?page=sureforms_menu' ), $data['dashboard_url'] );
		$this->assertSame( admin_url( 'admin.php?page=sureforms_entries' ), $data['entries_url'] );
		// The mood question has no follow-up, so no help links for it.
		$this->assertArrayNotHasKey( 'mood_help', $data );
		$this->assertSame(
			[
				'first_name' => 'Ada',
				'email'      => 'ada@example.com',
			],
			$data['lead']
		);
		$this->assertTrue( $data['ask_tips'] );
		$this->assertFalse( $data['mail_confirmed_form'] );
	}

	/**
	 * The email setup is the dashboard's own email-setup route.
	 */
	public function test_email_setup_url_points_to_the_dashboard_route() {
		$this->assertSame( admin_url( 'admin.php?page=sureforms_menu#/email-setup' ), Get_Started::email_setup_url() );
	}

	/**
	 * A share without a nonce is refused and not counted.
	 */
	public function test_rest_share_needs_a_nonce() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/get-started/share' );
		$request->set_param( 'share', 'link_copied' );
		$request->set_param( 'surface', 'editor' );

		$denied = Get_Started::get_instance()->rest_share( $request );
		$this->assertSame( 403, $denied->get_error_data()['status'] );
		$this->assertNull( $this->pending_event( 'form_share_actions' ) );

		$this->assertSame( [ 'success' => true ], $this->post( 'get-started/share', [ 'share' => 'live_viewed', 'surface' => 'dashboard' ] )->get_data() );
	}

	/**
	 * The response says the new state and the form's link.
	 */
	public function test_rest_instant_form_returns_the_state_and_link() {
		$form = $this->make_form( 'publish', 'template' );

		$data = $this->post( 'get-started/instant-form', [ 'form_id' => $form, 'enabled' => true ] )->get_data();

		$this->assertTrue( $data['success'] );
		$this->assertTrue( $data['enabled'] );
		$this->assertSame( get_permalink( $form ), $data['url'] );
	}

	/**
	 * Pages are listed only for a form, and a search narrows them.
	 */
	public function test_rest_pages_needs_a_form_and_searches() {
		$form = $this->make_form( 'publish', 'template' );
		self::factory()->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'Contact us',
			]
		);
		self::factory()->post->create(
			[
				'post_type'  => 'page',
				'post_title' => 'About',
			]
		);
		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		do_action( 'rest_api_init' );

		$request = new WP_REST_Request( 'GET', '/sureforms/v1/get-started/pages' );
		$request->set_param( 'form_id', $page );
		$this->assertSame( 404, rest_do_request( $request )->get_status() );

		$request->set_param( 'form_id', $form );
		$request->set_param( 'search', 'Contact' );
		$pages = rest_do_request( $request )->get_data();
		$this->assertCount( 1, $pages );
		$this->assertSame( 'Contact us', $pages[0]['title'] );
		$this->assertSame( 'publish', $pages[0]['status'] );
		$this->assertFalse( $pages[0]['has_form'] );
	}

	/**
	 * A new page with no title takes the form's, and without a nonce nothing
	 * is created.
	 */
	public function test_rest_add_to_page_uses_the_form_title_and_needs_a_nonce() {
		$form = $this->make_form( 'publish', 'template' );

		$data = $this->post( 'get-started/add-to-page', [ 'form_id' => $form ] )->get_data();
		$this->assertSame( 'Quote Request', get_the_title( $data['page_id'] ) );
		$this->assertStringContainsString( 'post=' . $data['page_id'], $data['edit_url'] );

		$before  = wp_count_posts( 'page' )->draft;
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/get-started/add-to-page' );
		$request->set_param( 'form_id', $form );
		$denied = Get_Started::get_instance()->rest_add_to_page( $request );
		$this->assertSame( 403, $denied->get_error_data()['status'] );
		wp_cache_delete( _count_posts_cache_key( 'page' ), 'counts' );
		$this->assertSame( $before, wp_count_posts( 'page' )->draft );
	}

	/**
	 * The form block carries the form ID as a whole number.
	 */
	public function test_form_block_markup() {
		$this->assertSame( '<!-- wp:srfm/form {"id":42} /-->', Get_Started::form_block( 42 ) );
		$this->assertSame( '<!-- wp:srfm/form {"id":7} /-->', Get_Started::form_block( '7' ) );
		$this->assertSame( '<!-- wp:srfm/form {"id":5} /-->', Get_Started::form_block( -5 ) );
	}

	/**
	 * Instant Form is on only when its setting says so.
	 */
	public function test_is_instant_form_reads_the_setting() {
		$form = $this->make_form( 'publish', 'template' );
		$this->assertFalse( Get_Started::is_instant_form( $form ), 'No settings: off.' );

		update_post_meta( $form, '_srfm_instant_form_settings', [ 'site_logo' => 'x' ] );
		$this->assertFalse( Get_Started::is_instant_form( $form ) );

		update_post_meta( $form, '_srfm_instant_form_settings', [ 'enable_instant_form' => true ] );
		$this->assertTrue( Get_Started::is_instant_form( $form ) );
		$this->assertTrue( Get_Started::is_instant_form( (string) $form ) );
	}
}

/**
 * Fluent Forms' importer, found on the site without a real Fluent table.
 */
class Test_Get_Started_Fluent_Importer extends \SRFM\Inc\Migrator\Importers\Fluent_Importer {
	/**
	 * The plugin is on the site.
	 *
	 * @return bool
	 */
	public function exist() {
		return true;
	}
}
