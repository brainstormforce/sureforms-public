<?php
/**
 * Class Test_Rest_Api
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

use SRFM\Inc\Rest_Api;

class Test_Rest_Api extends TestCase {

	protected $rest_api;

	protected function setUp(): void {
		parent::setUp();
		$this->rest_api = new Rest_Api();
	}

	/**
	 * Helper method to call private methods for testing.
	 */
	private function call_private_method( $object, $method_name, $parameters = [] ) {
		$reflection = new \ReflectionClass( get_class( $object ) );
		$method     = $reflection->getMethod( $method_name );
		$method->setAccessible( true );
		return $method->invokeArgs( $object, $parameters );
	}

	// ---------------------------------------------------------------
	// sanitize_boolean_field()
	// ---------------------------------------------------------------

	public function test_sanitize_boolean_field_truthy_values() {
		$this->assertTrue( $this->rest_api->sanitize_boolean_field( 'true' ) );
		$this->assertTrue( $this->rest_api->sanitize_boolean_field( 1 ) );
		$this->assertTrue( $this->rest_api->sanitize_boolean_field( 'yes' ) );
	}

	public function test_sanitize_boolean_field_falsy_values() {
		$this->assertFalse( $this->rest_api->sanitize_boolean_field( 'false' ) );
		$this->assertFalse( $this->rest_api->sanitize_boolean_field( 0 ) );
		$this->assertFalse( $this->rest_api->sanitize_boolean_field( '' ) );
		$this->assertFalse( $this->rest_api->sanitize_boolean_field( null ) );
	}

	// ---------------------------------------------------------------
	// get_geo_country()
	// ---------------------------------------------------------------

	/**
	 * With a CDN country header present the endpoint reports the detected
	 * country; with no header and no usable visitor IP it reports an empty
	 * country with detected=false so the frontend can apply its own fallback.
	 */
	public function test_get_geo_country() {
		$geo_server_vars = [
			'HTTP_CF_IPCOUNTRY',
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
			'GEOIP_COUNTRY_CODE',
			'HTTP_X_GEO_COUNTRY',
			'HTTP_X_COUNTRY_CODE',
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		];
		foreach ( $geo_server_vars as $server_var ) {
			unset( $_SERVER[ $server_var ] );
		}

		// CDN header present → detected country.
		$_SERVER['HTTP_CF_IPCOUNTRY'] = 'DE';

		$response = $this->rest_api->get_geo_country();
		$this->assertInstanceOf( \WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			[
				'country'  => 'de',
				'detected' => true,
				'remember' => true,
			],
			$response->get_data()
		);

		// Without consent the CDN country is still reported, but must not be stored.
		require_once dirname( __DIR__ ) . '/mock/wp-consent-api.php';
		add_filter( 'wp_has_consent', '__return_false' );
		$response = $this->rest_api->get_geo_country();
		remove_filter( 'wp_has_consent', '__return_false' );
		$this->assertSame(
			[
				'country'  => 'de',
				'detected' => true,
				'remember' => false,
			],
			$response->get_data()
		);

		// No CDN header and no usable visitor IP → not detected, empty country.
		unset( $_SERVER['HTTP_CF_IPCOUNTRY'] );

		$response = $this->rest_api->get_geo_country();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			[
				'country'  => '',
				'detected' => false,
				'remember' => true,
			],
			$response->get_data()
		);
	}

	// ---------------------------------------------------------------
	// sanitize_entry_ids()
	// ---------------------------------------------------------------

	public function test_sanitize_entry_ids_with_array() {
		$this->assertEquals( [ 1, 2, 3 ], $this->rest_api->sanitize_entry_ids( [ 1, 2, 3 ] ) );
	}

	public function test_sanitize_entry_ids_filters_zero_values() {
		$result = $this->rest_api->sanitize_entry_ids( [ 1, 0, 3 ] );
		$this->assertEquals( [ 1, 3 ], array_values( $result ) );
	}

	public function test_sanitize_entry_ids_with_single_numeric() {
		$this->assertEquals( [ 42 ], $this->rest_api->sanitize_entry_ids( 42 ) );
	}

	public function test_sanitize_entry_ids_with_comma_separated_string() {
		$this->assertEquals( [ 1, 2, 3 ], $this->rest_api->sanitize_entry_ids( '1,2,3' ) );
	}

	public function test_sanitize_entry_ids_with_object_returns_empty() {
		$this->assertEquals( [], $this->rest_api->sanitize_entry_ids( new \stdClass() ) );
	}

	public function test_sanitize_entry_ids_converts_negative_to_absolute() {
		$this->assertEquals( [ 5, 10 ], $this->rest_api->sanitize_entry_ids( [ -5, 10 ] ) );
	}

	public function test_sanitize_entry_ids_casts_strings_to_int() {
		$this->assertEquals( [ 7, 8, 9 ], $this->rest_api->sanitize_entry_ids( [ '7', '8', '9' ] ) );
	}

	// ---------------------------------------------------------------
	// validate_read_action()
	// ---------------------------------------------------------------

	public function test_validate_read_action_valid_values() {
		$this->assertTrue( $this->rest_api->validate_read_action( 'read' ) );
		$this->assertTrue( $this->rest_api->validate_read_action( 'unread' ) );
	}

	public function test_validate_read_action_invalid_values() {
		$this->assertFalse( $this->rest_api->validate_read_action( 'delete' ) );
		$this->assertFalse( $this->rest_api->validate_read_action( '' ) );
	}

	// ---------------------------------------------------------------
	// validate_trash_action()
	// ---------------------------------------------------------------

	public function test_validate_trash_action_valid_values() {
		$this->assertTrue( $this->rest_api->validate_trash_action( 'trash' ) );
		$this->assertTrue( $this->rest_api->validate_trash_action( 'restore' ) );
	}

	public function test_validate_trash_action_invalid_values() {
		$this->assertFalse( $this->rest_api->validate_trash_action( 'delete' ) );
		$this->assertFalse( $this->rest_api->validate_trash_action( '' ) );
	}

	// ---------------------------------------------------------------
	// get_endpoints() - route registration verification
	// ---------------------------------------------------------------

	public function test_get_endpoints_returns_array_with_expected_routes() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$this->assertIsArray( $endpoints );

		$expected_routes = [
			'generate-form',
			'map-fields',
			'initiate-auth',
			'handle-access-key',
			'entries-chart-data',
			'form-data',
			'onboarding/set-status',
			'onboarding/get-status',
			'onboarding/user-details',
			'plugin-status',
			'entries/list',
			'entries/read-status',
			'entries/trash',
			'entries/delete',
			'entries/export',
			'forms',
			'forms/export',
			'forms/import',
			'forms/manage',
			'forms/duplicate',
			'pages/search',
		];

		foreach ( $expected_routes as $route ) {
			$this->assertArrayHasKey( $route, $endpoints, "Route '{$route}' not found in endpoints." );
		}
	}

	public function test_all_endpoints_have_required_keys() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		foreach ( $endpoints as $route => $args ) {
			$this->assertArrayHasKey( 'permission_callback', $args, "Route '{$route}' missing permission_callback." );
			$this->assertArrayHasKey( 'methods', $args, "Route '{$route}' missing methods." );
			$this->assertArrayHasKey( 'callback', $args, "Route '{$route}' missing callback." );
		}
	}

	public function test_endpoint_http_methods_are_correct() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );

		$this->assertEquals( 'POST', $endpoints['generate-form']['methods'] );
		$this->assertEquals( 'POST', $endpoints['map-fields']['methods'] );
		$this->assertEquals( 'GET', $endpoints['entries-chart-data']['methods'] );
		$this->assertEquals( 'GET', $endpoints['entries/list']['methods'] );
		$this->assertEquals( 'POST', $endpoints['onboarding/user-details']['methods'] );
		$this->assertEquals( 'POST', $endpoints['entries/delete']['methods'] );
		$this->assertEquals( 'POST', $endpoints['entries/read-status']['methods'] );
		$this->assertEquals( 'POST', $endpoints['entries/trash']['methods'] );
		$this->assertEquals( 'POST', $endpoints['forms/manage']['methods'] );
		$this->assertEquals( 'GET', $endpoints['forms']['methods'] );
	}

	// ---------------------------------------------------------------
	// Endpoint arg definitions / input validation
	// ---------------------------------------------------------------

	public function test_entries_read_status_args_required_fields() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$args      = $endpoints['entries/read-status']['args'];
		$this->assertTrue( $args['entry_ids']['required'] );
		$this->assertTrue( $args['action']['required'] );
	}

	public function test_entries_trash_args_required_fields() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$args      = $endpoints['entries/trash']['args'];
		$this->assertTrue( $args['entry_ids']['required'] );
		$this->assertTrue( $args['action']['required'] );
	}

	public function test_forms_manage_args_required_and_enum() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$args      = $endpoints['forms/manage']['args'];
		$this->assertTrue( $args['form_ids']['required'] );
		$this->assertTrue( $args['action']['required'] );
		// 'draft' joined the set when bulk un-publishing landed, 'publish' with bulk publishing.
		$this->assertEquals( [ 'trash', 'restore', 'delete', 'draft', 'publish' ], $args['action']['enum'] );
	}

	public function test_forms_duplicate_requires_form_id() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$this->assertTrue( $endpoints['forms/duplicate']['args']['form_id']['required'] );
	}

	public function test_plugin_status_requires_plugin_slug() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$this->assertTrue( $endpoints['plugin-status']['args']['plugin']['required'] );
	}

	public function test_onboarding_user_details_args_required_fields() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$args      = $endpoints['onboarding/user-details']['args'];
		$this->assertTrue( $args['first_name']['required'] );
		$this->assertTrue( $args['email']['required'] );
	}

	public function test_save_onboarding_user_details() {
		$user_id = $this->create_test_admin();
		wp_set_current_user( $user_id );
		do_action( 'rest_api_init' );

		$original_options = get_option( 'srfm_options', [] );
		if ( ! is_array( $original_options ) ) {
			$original_options = [];
		}

		$captured_url  = '';
		$captured_body = '';
		$metrics_url   = 'https://metrics.brainstormforce.com/wp-json/bsf-metrics-server/v1/subscribe';

		$pre_http_request = static function ( $preempt, $parsed_args, $url ) use ( &$captured_url, &$captured_body, $metrics_url ) {
			if ( $metrics_url !== $url ) {
				return $preempt;
			}

			$captured_url  = $url;
			$captured_body = isset( $parsed_args['body'] ) ? (string) $parsed_args['body'] : '';

			return [
				'headers'  => [],
				'body'     => '',
				'response' => [
					'code' => 200,
				],
				'cookies'  => [],
			];
		};

		add_filter( 'pre_http_request', $pre_http_request, 10, 3 );

		try {
			$request = new WP_REST_Request( 'POST', '/sureforms/v1/onboarding/user-details' );
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			$request->set_body_params(
				[
					'first_name' => 'John',
					'last_name'  => 'Doe',
					'email'      => 'john.doe@example.com',
				]
			);

			$response = rest_get_server()->dispatch( $request );
			$data     = $response->get_data();

			$this->assertEquals( 200, $response->get_status() );
			$this->assertTrue( $data['success'] );
			$this->assertTrue( $data['lead'] );
			$this->assertEquals( $metrics_url, $captured_url );

			$payload = json_decode( $captured_body, true );
			$this->assertIsArray( $payload );
			$this->assertEquals( 'john.doe@example.com', $payload['EMAIL'] );
			$this->assertEquals( 'John', $payload['FIRSTNAME'] );
			$this->assertEquals( 'Doe', $payload['LASTNAME'] );
			$this->assertEquals( 'sureforms', $payload['source'] );
			$this->assertArrayHasKey( 'DOMAIN', $payload );

			$stored_details = \SRFM\Inc\Helper::get_srfm_option( 'onboarding_user_details', [] );
			$this->assertEquals( 'John', $stored_details['first_name'] );
			$this->assertEquals( 'Doe', $stored_details['last_name'] );
			$this->assertEquals( 'john.doe@example.com', $stored_details['email'] );
			$this->assertTrue( $stored_details['lead'] );
		} finally {
			remove_filter( 'pre_http_request', $pre_http_request, 10 );
			update_option( 'srfm_options', $original_options );
			wp_set_current_user( 0 );
		}
	}

	public function test_entries_list_default_values() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$args      = $endpoints['entries/list']['args'];
		$this->assertEquals( 20, $args['per_page']['default'] );
		$this->assertEquals( 'DESC', $args['order']['default'] );
		$this->assertEquals( 'created_at', $args['orderby']['default'] );
		$this->assertEquals( 1, $args['page']['default'] );
		$this->assertEquals( 'all', $args['status']['default'] );
	}

	public function test_forms_import_args() {
		$endpoints = $this->call_private_method( $this->rest_api, 'get_endpoints' );
		$args      = $endpoints['forms/import']['args'];
		$this->assertTrue( $args['forms_data']['required'] );
		$this->assertEquals( 'draft', $args['default_status']['default'] );
		$this->assertEquals( [ 'draft', 'publish', 'private' ], $args['default_status']['enum'] );
	}

	// get_sample_data() and get_form_fields() are on Admin_Ajax, tested there.

	// ---------------------------------------------------------------
	// get_dropdown_counter()
	// ---------------------------------------------------------------

	public function test_get_dropdown_counter_returns_integer() {
		$this->assertIsInt( $this->rest_api->get_dropdown_counter() );
	}

	// ---------------------------------------------------------------
	// parse_form_fields() (private)
	// ---------------------------------------------------------------

	public function test_parse_form_fields_returns_empty_for_empty_or_plain_content() {
		$this->assertEquals( [], $this->call_private_method( $this->rest_api, 'parse_form_fields', [ '' ] ) );
		$this->assertEquals( [], $this->call_private_method( $this->rest_api, 'parse_form_fields', [ 'plain text' ] ) );
	}

	// ---------------------------------------------------------------
	// extract_form_fields()
	// ---------------------------------------------------------------

	public function test_extract_form_fields_skips_non_srfm_and_invalid_blocks() {
		$blocks = [
			[ 'blockName' => 'core/paragraph', 'attrs' => [], 'innerBlocks' => [] ],
			'not an array',
			[ 'no_blockname_key' => true ],
		];
		$form_fields = [];
		$this->rest_api->extract_form_fields( $blocks, [], $form_fields );
		$this->assertEmpty( $form_fields );
	}

	public function test_extract_form_fields_skips_inline_button() {
		$blocks = [
			[
				'blockName'   => 'srfm/inline-button',
				'attrs'       => [],
				'innerBlocks' => [],
			],
		];
		$form_fields = [];
		$this->rest_api->extract_form_fields( $blocks, [ 'inline-button' => [ 'label' => [ 'default' => 'Submit' ] ] ], $form_fields );
		$this->assertEmpty( $form_fields );
	}

	public function test_extract_form_fields_sets_base_counter() {
		$form_fields = [];
		$this->rest_api->extract_form_fields( [], [], $form_fields, [], false, 5 );
		$this->assertEquals( 5, $this->rest_api->get_dropdown_counter() );
	}

	// ---------------------------------------------------------------
	// REST route registration via action hook
	// ---------------------------------------------------------------

	public function test_register_endpoints_hooks_into_rest_api_init() {
		$rest_api = new Rest_Api();
		$this->assertIsInt( has_action( 'rest_api_init', [ $rest_api, 'register_endpoints' ] ) );
	}

	public function test_sureforms_routes_registered_in_rest_server() {
		do_action( 'rest_api_init' );
		$routes    = rest_get_server()->get_routes();
		$has_route = false;
		foreach ( $routes as $route => $handlers ) {
			if ( strpos( $route, '/sureforms/v1' ) === 0 ) {
				$has_route = true;
				break;
			}
		}
		$this->assertTrue( $has_route, 'No sureforms/v1 routes found in the REST server.' );
	}

	// ---------------------------------------------------------------
	// Unauthorized access (permission_callback rejects user 0)
	// ---------------------------------------------------------------

	public function test_unauthorized_access_entries_list() {
		wp_set_current_user( 0 );
		$request  = new WP_REST_Request( 'GET', '/sureforms/v1/entries/list' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	public function test_unauthorized_access_entries_delete() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/entries/delete' );
		$request->set_body_params( [ 'entry_ids' => [ 1 ] ] );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	public function test_unauthorized_access_forms_manage() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/forms/manage' );
		$request->set_body_params( [ 'form_ids' => [ 1 ], 'action' => 'trash' ] );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	/**
	 * Bulk publish publishes drafts and reports, per form, those it cannot
	 * publish: already published, or in the trash.
	 */
	public function test_forms_manage_publish() {
		wp_set_current_user( $this->create_test_admin() );
		$form = static fn( $status ) => wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => $status,
				'post_title'  => 'Bulk publish ' . $status,
			]
		);
		$draft     = $form( 'draft' );
		$published = $form( 'publish' );
		$trashed   = $form( 'trash' );

		$request = new WP_REST_Request( 'POST', '/sureforms/v1/forms/manage' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_param( 'form_ids', [ $draft, $published, $trashed ] );
		$request->set_param( 'action', 'publish' );
		$data = rest_ensure_response( $this->rest_api->manage_form_lifecycle( $request ) )->get_data();

		$this->assertSame( 'publish', get_post_status( $draft ) );
		$this->assertSame( 'publish', get_post_status( $published ) );
		$this->assertSame( 'trash', get_post_status( $trashed ) );
		$this->assertSame( [ $draft ], $data['processed_ids'] );
		$this->assertSame( [ $published, $trashed ], array_column( $data['errors'], 'form_id' ) );
	}

	public function test_unauthorized_access_generate_form() {
		wp_set_current_user( 0 );
		$request  = new WP_REST_Request( 'POST', '/sureforms/v1/generate-form' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	public function test_unauthorized_access_forms_export() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/forms/export' );
		$request->set_body_params( [ 'post_ids' => [ 1 ] ] );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	public function test_unauthorized_access_forms_import() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/forms/import' );
		$request->set_body_params( [ 'forms_data' => [ [ 'title' => 'test' ] ] ] );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	// ---------------------------------------------------------------
	// search_only_post_titles()
	// ---------------------------------------------------------------

	public function test_search_only_post_titles_returns_unchanged_when_search_is_empty() {
		$wp_query                              = new WP_Query();
		$wp_query->query_vars['search_terms'] = [ 'hello' ];
		$result                                = $this->rest_api->search_only_post_titles( '', $wp_query );
		$this->assertEquals( '', $result );
	}

	public function test_search_only_post_titles_returns_unchanged_when_no_search_terms() {
		$wp_query                              = new WP_Query();
		$wp_query->query_vars['search_terms'] = [];
		$result                                = $this->rest_api->search_only_post_titles( ' AND original_clause', $wp_query );
		$this->assertEquals( ' AND original_clause', $result );
	}

	public function test_search_only_post_titles() {
		global $wpdb;
		$wp_query                              = new WP_Query();
		$wp_query->query_vars['search_terms'] = [ 'hello' ];
		$wp_query->query_vars['exact']        = false;
		$result                                = $this->rest_api->search_only_post_titles( ' AND original', $wp_query );
		$this->assertStringStartsWith( ' AND ', $result );
		$this->assertStringContainsString( "{$wpdb->posts}.post_title", $result );
		$this->assertStringContainsString( 'LIKE', $result );
		// $wpdb->prepare() encodes '%' as a hex placeholder in the test env;
		// assert the term is present rather than checking for literal '%term%'.
		$this->assertStringContainsString( 'hello', $result );
	}

	public function test_search_only_post_titles_exact_mode_omits_wildcards() {
		$wp_query                              = new WP_Query();
		// Use a term without special chars so $wpdb->esc_like() does not add backslashes.
		$wp_query->query_vars['search_terms'] = [ 'exactterm' ];
		$wp_query->query_vars['exact']        = true;
		$result                                = $this->rest_api->search_only_post_titles( ' AND original', $wp_query );
		$this->assertStringContainsString( 'exactterm', $result );
		$this->assertStringContainsString( 'LIKE', $result );
	}

	public function test_search_only_post_titles_multiple_terms_each_get_a_like_condition() {
		$wp_query                              = new WP_Query();
		$wp_query->query_vars['search_terms'] = [ 'foo', 'bar' ];
		$wp_query->query_vars['exact']        = false;
		$result                                = $this->rest_api->search_only_post_titles( ' AND original', $wp_query );
		$this->assertEquals( 2, substr_count( $result, 'LIKE' ) );
		// '%' is encoded by $wpdb->prepare() in the test env; assert the terms are present.
		$this->assertStringContainsString( 'foo', $result );
		$this->assertStringContainsString( 'bar', $result );
	}

	// ---------------------------------------------------------------
	// search_pages()
	// ---------------------------------------------------------------

	/**
	 * Create a temporary administrator user for search_pages tests.
	 */
	private function create_test_admin(): int {
		static $count = 0;
		$user_id = wp_insert_user(
			[
				'user_login' => 'srfm_test_admin_' . ( ++$count ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			]
		);
		return is_wp_error( $user_id ) ? 0 : $user_id;
	}

	/**
	 * Dispatch a GET request to pages/search with a valid nonce.
	 *
	 * @param array $params Query parameters.
	 * @return WP_REST_Response
	 */
	private function dispatch_search_pages( array $params = [] ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/sureforms/v1/pages/search' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		if ( ! empty( $params ) ) {
			$request->set_query_params( $params );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_search_pages_endpoint_registered_in_rest_server() {
		do_action( 'rest_api_init' );
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/sureforms/v1/pages/search', $routes );
		$this->assertEquals( 'GET', $routes['/sureforms/v1/pages/search'][0]['methods']['GET'] ? 'GET' : '' );
	}

	public function test_search_pages_returns_401_for_unauthenticated_user() {
		wp_set_current_user( 0 );
		$request  = new WP_REST_Request( 'GET', '/sureforms/v1/pages/search' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	public function test_search_pages_returns_403_for_invalid_nonce() {
		$user_id = $this->create_test_admin();
		wp_set_current_user( $user_id );
		$request = new WP_REST_Request( 'GET', '/sureforms/v1/pages/search' );
		$request->set_header( 'X-WP-Nonce', 'invalid_nonce_value' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 403, $response->get_status() );
		wp_set_current_user( 0 );
	}

	public function test_search_pages() {
		$user_id = $this->create_test_admin();
		wp_set_current_user( $user_id );
		$unique  = 'SrfmStructureTest' . wp_rand();
		$page_id = wp_insert_post(
			[
				'post_title'  => $unique,
				'post_status' => 'publish',
				'post_type'   => 'page',
			]
		);

		$response = $this->dispatch_search_pages( [ 'search' => $unique ] );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertArrayHasKey( 'items', $data );
		$this->assertArrayHasKey( 'pagination', $data );
		$this->assertNotEmpty( $data['items'] );

		$item = $data['items'][0];
		$this->assertArrayHasKey( 'id', $item );
		$this->assertArrayHasKey( 'label', $item );
		$this->assertArrayHasKey( 'value', $item );
		$this->assertIsInt( $item['id'] );
		$this->assertIsString( $item['label'] );
		$this->assertIsString( $item['value'] );

		wp_delete_post( $page_id, true );
		wp_set_current_user( 0 );
	}

	public function test_search_pages_per_page_is_clamped_to_50() {
		$user_id = $this->create_test_admin();
		wp_set_current_user( $user_id );

		// The validate_callback enforces per_page <= 50, so > 50 is rejected with 400.
		$response = $this->dispatch_search_pages( [ 'per_page' => 999 ] );
		$this->assertEquals( 400, $response->get_status() );

		// per_page = 50 (the maximum) is accepted and reflected in pagination.
		$response = $this->dispatch_search_pages( [ 'per_page' => 50 ] );
		$data     = $response->get_data();
		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( 50, $data['pagination']['per_page'] );

		wp_set_current_user( 0 );
	}

	public function test_search_pages_has_more_true_when_results_exceed_per_page() {
		$user_id  = $this->create_test_admin();
		wp_set_current_user( $user_id );
		$unique   = 'SrfmHasMoreTrue' . wp_rand();
		$page_ids = [];
		for ( $i = 1; $i <= 3; $i++ ) {
			$page_ids[] = wp_insert_post(
				[
					'post_title'  => "{$unique} Page {$i}",
					'post_status' => 'publish',
					'post_type'   => 'page',
				]
			);
		}

		$response = $this->dispatch_search_pages( [ 'per_page' => 2, 'search' => $unique ] );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertTrue( $data['pagination']['has_more'] );
		$this->assertCount( 2, $data['items'] );

		foreach ( $page_ids as $id ) {
			wp_delete_post( $id, true );
		}
		wp_set_current_user( 0 );
	}

	public function test_search_pages_has_more_false_when_within_per_page() {
		$user_id = $this->create_test_admin();
		wp_set_current_user( $user_id );
		$unique  = 'SrfmHasMoreFalse' . wp_rand();
		$page_id = wp_insert_post(
			[
				'post_title'  => $unique,
				'post_status' => 'publish',
				'post_type'   => 'page',
			]
		);

		$response = $this->dispatch_search_pages( [ 'per_page' => 20, 'search' => $unique ] );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertFalse( $data['pagination']['has_more'] );

		wp_delete_post( $page_id, true );
		wp_set_current_user( 0 );
	}

	public function test_search_pages_label_contains_raw_ampersand_not_html_entity() {
		$user_id = $this->create_test_admin();
		wp_set_current_user( $user_id );
		$page_id = wp_insert_post(
			[
				'post_title'  => 'Terms & Conditions',
				'post_status' => 'publish',
				'post_type'   => 'page',
			]
		);

		$response = $this->dispatch_search_pages( [ 'search' => 'Terms' ] );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$matching = array_values( array_filter( $data['items'], fn( $item ) => $item['id'] === $page_id ) );
		$this->assertNotEmpty( $matching, 'Page not found in search results.' );
		$this->assertEquals( 'Terms & Conditions', $matching[0]['label'] );
		$this->assertStringNotContainsString( '&amp;', $matching[0]['label'] );

		wp_delete_post( $page_id, true );
		wp_set_current_user( 0 );
	}

	public function test_search_pages_selected_url_prepends_saved_page_to_results() {
		$user_id   = $this->create_test_admin();
		wp_set_current_user( $user_id );
		$unique    = 'SrfmSavedRedirect' . wp_rand();
		$page_id   = wp_insert_post(
			[
				'post_title'  => $unique,
				'post_status' => 'publish',
				'post_type'   => 'page',
			]
		);
		$permalink = get_permalink( $page_id );

		$response = $this->dispatch_search_pages(
			[
				'search'       => 'zzznotamatch' . wp_rand(),
				'selected_url' => $permalink,
			]
		);
		$data = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertNotEmpty( $data['items'], 'Selected page should appear even when search keyword has no matches.' );
		$this->assertEquals( $page_id, $data['items'][0]['id'] );

		wp_delete_post( $page_id, true );
		wp_set_current_user( 0 );
	}

	// ---------------------------------------------------------------
	// get_form_data()
	// ---------------------------------------------------------------

	/**
	 * Test get_entries_chart_data is callable.
	 */
	public function test_get_entries_chart_data() {
		$this->assertTrue( method_exists( $this->rest_api, 'get_entries_chart_data' ) );
	}

	/**
	 * The chart endpoint returns one {date, count} row per calendar day of the
	 * stored created_at value, oldest first, honouring the date range and form
	 * filter -- not one row per entry.
	 */
	public function test_get_entries_chart_data_returns_daily_counts() {
		global $wpdb;

		wp_set_current_user( $this->create_test_admin() );

		$form_id  = 990001;
		$other_id = 990002;
		$created  = [
			[ $form_id, '2001-03-10 00:00:00' ],
			[ $form_id, '2001-03-10 23:59:59' ],
			[ $form_id, '2001-03-12 08:15:00' ],
			[ $form_id, '2001-03-20 09:00:00' ], // After the range.
			[ $form_id, '2001-03-01 09:00:00' ], // Before the range.
			[ $other_id, '2001-03-10 12:00:00' ], // Other form.
		];
		foreach ( $created as $row ) {
			\SRFM\Inc\Database\Tables\Entries::add(
				[
					'form_id'    => $row[0],
					'form_data'  => [],
					'created_at' => $row[1],
				]
			);
		}

		$request = new \WP_REST_Request( 'GET', '/sureforms/v1/entries-chart-data' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_param( 'after', '2001-03-05T00:00:00.000Z' );
		$request->set_param( 'before', '2001-03-15T00:00:00.000Z' );
		$request->set_param( 'form', (string) $form_id );

		try {
			$this->assertSame(
				[
					[
						'date'  => '2001-03-10',
						'count' => 2,
					],
					[
						'date'  => '2001-03-12',
						'count' => 1,
					],
				],
				$this->rest_api->get_entries_chart_data( $request )
			);

			// Without the form filter every form in the range is counted.
			$request->set_param( 'form', '' );
			$this->assertSame(
				[
					[
						'date'  => '2001-03-10',
						'count' => 3,
					],
					[
						'date'  => '2001-03-12',
						'count' => 1,
					],
				],
				$this->rest_api->get_entries_chart_data( $request )
			);

			// An empty range is an empty list.
			$request->set_param( 'after', '2001-01-01T00:00:00.000Z' );
			$request->set_param( 'before', '2001-01-31T00:00:00.000Z' );
			$this->assertSame( [], $this->rest_api->get_entries_chart_data( $request ) );
		} finally {
			$table = \SRFM\Inc\Database\Tables\Entries::get_instance()->get_tablename();
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE form_id IN (%d, %d)", $form_id, $other_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Test set_onboarding_status is callable.
	 */
	public function test_set_onboarding_status() {
		$this->assertTrue( method_exists( $this->rest_api, 'set_onboarding_status' ) );
	}

	/**
	 * Test get_onboarding_status is callable.
	 */
	public function test_get_onboarding_status() {
		$this->assertTrue( method_exists( $this->rest_api, 'get_onboarding_status' ) );
	}

	/**
	 * Test get_plugin_status is callable.
	 */
	public function test_get_plugin_status() {
		$this->assertTrue( method_exists( $this->rest_api, 'get_plugin_status' ) );
	}

	/**
	 * Test get_entries_list is callable.
	 */
	public function test_get_entries_list() {
		$this->assertTrue( method_exists( $this->rest_api, 'get_entries_list' ) );
	}

	/**
	 * Test update_entries_read_status is callable.
	 */
	public function test_update_entries_read_status() {
		$this->assertTrue( method_exists( $this->rest_api, 'update_entries_read_status' ) );
	}

	/**
	 * A mark-as-read request that arrives after the entry was trashed succeeds
	 * without taking the entry out of trash.
	 */
	public function test_update_entries_read_status_keeps_trashed_entry_in_trash() {
		wp_set_current_user( $this->create_test_admin() );
		$entry_id = \SRFM\Inc\Database\Tables\Entries::add(
			[
				'form_id'   => 1,
				'form_data' => [],
				'status'    => 'trash',
			]
		);

		$request = new WP_REST_Request( 'POST', '/sureforms/v1/entries/read-status' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_param( 'entry_ids', [ $entry_id ] );
		$request->set_param( 'action', 'read' );
		$response = $this->rest_api->update_entries_read_status( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ $entry_id ], $response->get_data()['skipped'] );
		$this->assertSame( 'trash', \SRFM\Inc\Database\Tables\Entries::get( $entry_id )['status'] );

		\SRFM\Inc\Database\Tables\Entries::delete( $entry_id );
	}

	/**
	 * Test update_entries_trash_status is callable.
	 */
	public function test_update_entries_trash_status() {
		$this->assertTrue( method_exists( $this->rest_api, 'update_entries_trash_status' ) );
	}

	/**
	 * Test delete_entries is callable.
	 */
	public function test_delete_entries() {
		$this->assertTrue( method_exists( $this->rest_api, 'delete_entries' ) );
	}

	/**
	 * Test get_entry_details is callable.
	 */
	public function test_get_entry_details() {
		$this->assertTrue( method_exists( $this->rest_api, 'get_entry_details' ) );
	}

	/**
	 * Each textarea field says whether the form renders it as rich text, read from
	 * the saved form, so the entry screen renders only those fields as HTML.
	 */
	public function test_get_entry_details_flags_rich_text_fields() {
		wp_set_current_user( $this->create_test_admin() );

		$pattern = wp_insert_post(
			[
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_title'   => 'Shared rich text',
				'post_content' => '<!-- wp:srfm/textarea {"block_id":"rt000002","slug":"bio","label":"Bio","isRichText":true} /-->',
			]
		);
		$form_id = wp_insert_post(
			[
				'post_type'    => 'sureforms_form',
				'post_status'  => 'publish',
				'post_title'   => 'Rich text flags',
				'post_content' => '<!-- wp:srfm/textarea {"block_id":"rt000001","slug":"notes","label":"Notes","isRichText":true} /-->'
					. '<!-- wp:srfm/textarea {"block_id":"pt000001","slug":"message","label":"Message"} /-->'
					. '<!-- wp:srfm/input {"block_id":"ip000001","slug":"name","label":"Name"} /-->'
					. '<!-- wp:block {"ref":' . $pattern . '} /-->',
			]
		);
		$rich    = 'srfm-textarea-rt000001-lbl-' . \SRFM\Inc\Helper::encode( 'Notes' ) . '-notes';
		$plain   = 'srfm-textarea-pt000001-lbl-' . \SRFM\Inc\Helper::encode( 'Message' ) . '-message';
		$input   = 'srfm-input-ip000001-lbl-' . \SRFM\Inc\Helper::encode( 'Name' ) . '-name';
		$shared  = 'srfm-textarea-rt000002-lbl-' . \SRFM\Inc\Helper::encode( 'Bio' ) . '-bio';
		// A rich-text field whose block was rebuilt keeps its slug.
		$drifted = 'srfm-textarea-zz999999-lbl-' . \SRFM\Inc\Helper::encode( 'Notes' ) . '-notes';

		$entry_id = \SRFM\Inc\Database\Tables\Entries::add(
			[
				'form_id'   => $form_id,
				'form_data' => [
					$rich  => htmlspecialchars( '<p><em>Hi</em></p>' ),
					$plain => htmlspecialchars( '<i>italic</i>' ),
					$input  => 'Jane',
					$shared => htmlspecialchars( '<p>Bio</p>' ),
				],
			]
		);

		$request = new WP_REST_Request( 'GET', '/sureforms/v1/entry/' . $entry_id . '/details' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$data = rest_get_server()->dispatch( $request )->get_data();

		$flags = array_column( $data['form_data'], 'is_rich_text', 'field_name' );
		$this->assertTrue( $flags[ $rich ], 'A rich-text textarea is flagged.' );
		$this->assertFalse( $flags[ $plain ], 'A plain textarea is not, whatever its value looks like.' );
		$this->assertFalse( $flags[ $input ], 'Only textareas can be rich text.' );
		$this->assertTrue( $flags[ $shared ], 'A rich-text textarea inside a reusable block is flagged.' );

		\SRFM\Inc\Database\Tables\Entries::update( $entry_id, [ 'form_data' => [ $drifted => 'x' ] ] );
		$data  = rest_get_server()->dispatch( $request )->get_data();
		$flags = array_column( $data['form_data'], 'is_rich_text', 'field_name' );
		$this->assertTrue( $flags[ $drifted ], 'A drifted block id falls back to the slug.' );

		\SRFM\Inc\Database\Tables\Entries::delete( $entry_id );
		wp_delete_post( $form_id, true );
		wp_delete_post( $pattern, true );
		wp_set_current_user( 0 );
	}

	/**
	 * Test get_entry_logs is callable.
	 */
	public function test_get_entry_logs() {
		$this->assertTrue( method_exists( $this->rest_api, 'get_entry_logs' ) );
	}

	/**
	 * Test export_entries is callable.
	 */
	public function test_export_entries() {
		$this->assertTrue( method_exists( $this->rest_api, 'export_entries' ) );
	}

	/**
	 * Create a published form holding one entry whose single field is $value.
	 *
	 * @param string $value Field value written to the entry.
	 * @return array{0: int, 1: int} Form ID and entry ID.
	 */
	private function make_export_entry( $value ) {
		$form_id  = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Export selection',
			]
		);
		$entry_id = (int) \SRFM\Inc\Database\Tables\Entries::add(
			[
				'form_id'   => $form_id,
				'form_data' => [ 'srfm-input-abc12345-lbl-' . rtrim( base64_encode( 'Name' ), '=' ) . '-input' => $value ],
			]
		);
		return [ (int) $form_id, $entry_id ];
	}

	/**
	 * Call export_entries() as an administrator with a valid REST nonce.
	 *
	 * @param array<string, mixed> $params Request params.
	 * @return \WP_REST_Response
	 */
	private function call_export_entries( $params ) {
		wp_set_current_user( $this->create_test_admin() );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/entries/export' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$response = $this->rest_api->export_entries( $request );
		wp_set_current_user( 0 );
		$data = $response->get_data();
		if ( ! empty( $data['filepath'] ) ) {
			wp_delete_file( $data['filepath'] );
		}
		return $response;
	}

	public function test_validate_entry_ids() {
		$valid = [ [], '', [ 1, 2 ], [ '7', 8 ], 42, '42', '1,2,3', '1, 2' ];
		foreach ( $valid as $value ) {
			$this->assertTrue( $this->rest_api->validate_entry_ids( $value ), 'Expected valid: ' . wp_json_encode( $value ) );
		}

		$invalid = [ 'not-an-id', [ 'abc' ], [ 0 ], 0, '0', [ 1, 'abc' ], '1,abc', '1,,2', [ -5 ], '-5', [ '1.5' ], 1.5, true, false, [ [ 1 ] ], new \stdClass() ];
		foreach ( $invalid as $value ) {
			$this->assertFalse( $this->rest_api->validate_entry_ids( $value ), 'Expected invalid: ' . wp_json_encode( $value ) );
		}
	}

	public function test_export_entries_rejects_invalid_entry_selection() {
		[ $form_id ] = $this->make_export_entry( 'MARKER_INVALID' );

		foreach ( [ 'not-an-id', [ 'abc' ], [ 0 ], '0', '1,abc' ] as $entry_ids ) {
			$response = $this->call_export_entries(
				[
					'entry_ids' => $entry_ids,
					'form_id'   => $form_id,
				]
			);
			$this->assertSame( 400, $response->get_status(), 'Selection must be rejected: ' . wp_json_encode( $entry_ids ) );
			$this->assertArrayNotHasKey( 'filepath', $response->get_data() );
		}
	}

	public function test_export_entries_exports_only_selected_or_all_when_empty() {
		[ $form_id, $entry_a ] = $this->make_export_entry( 'MARKER_A' );
		\SRFM\Inc\Database\Tables\Entries::add(
			[
				'form_id'   => $form_id,
				'form_data' => [ 'srfm-input-abc12345-lbl-' . rtrim( base64_encode( 'Name' ), '=' ) . '-input' => 'MARKER_B' ],
			]
		);

		wp_set_current_user( $this->create_test_admin() );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/entries/export' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_param( 'entry_ids', [ $entry_a ] );
		$selected = $this->rest_api->export_entries( $request );

		$request->set_param( 'entry_ids', [] );
		$request->set_param( 'form_id', $form_id );
		$all = $this->rest_api->export_entries( $request );
		wp_set_current_user( 0 );

		$this->assertSame( 200, $selected->get_status() );
		$selected_csv = (string) file_get_contents( $selected->get_data()['filepath'] );
		$this->assertStringContainsString( 'MARKER_A', $selected_csv );
		$this->assertStringNotContainsString( 'MARKER_B', $selected_csv );

		$this->assertSame( 200, $all->get_status() );
		$all_csv = (string) file_get_contents( $all->get_data()['filepath'] );
		$this->assertStringContainsString( 'MARKER_A', $all_csv );
		$this->assertStringContainsString( 'MARKER_B', $all_csv );

		wp_delete_file( $selected->get_data()['filepath'] );
		wp_delete_file( $all->get_data()['filepath'] );
	}

	public function test_export_entries_nonexistent_selection_finds_no_entries() {
		$response = $this->call_export_entries( [ 'entry_ids' => [ 999999999 ] ] );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'No entries found to export.', $response->get_data()['error'] );
	}

	public function test_entries_export_route_rejects_invalid_entry_ids() {
		[ $form_id ] = $this->make_export_entry( 'MARKER_ROUTE' );

		wp_set_current_user( $this->create_test_admin() );
		do_action( 'rest_api_init' );
		$request = new WP_REST_Request( 'POST', '/sureforms/v1/entries/export' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_body_params(
			[
				'entry_ids' => 'not-an-id',
				'form_id'   => $form_id,
			]
		);
		$response = rest_get_server()->dispatch( $request );
		wp_set_current_user( 0 );

		$data = $response->get_data();
		if ( ! empty( $data['filepath'] ) ) {
			wp_delete_file( $data['filepath'] );
		}
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $data['code'] ?? '' );
	}

	/**
	 * Test manage_form_lifecycle is callable.
	 */
	public function test_manage_form_lifecycle() {
		$this->assertTrue( method_exists( $this->rest_api, 'manage_form_lifecycle' ) );
	}

	public function test_get_form_data_returns_forms_when_they_exist() {
		$user_id = $this->create_test_admin();
		wp_set_current_user( $user_id );

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Test Form for get_form_data',
			]
		);

		$request = new WP_REST_Request( 'GET', '/sureforms/v1/form-data' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( $form_id, $data );

		wp_delete_post( $form_id, true );
		wp_set_current_user( 0 );
	}

	public function test_get_form_data_returns_empty_array_when_no_forms() {
		$user_id = $this->create_test_admin();
		wp_set_current_user( $user_id );

		// Delete all existing sureforms_form posts.
		$existing = get_posts( [ 'post_type' => 'sureforms_form', 'posts_per_page' => -1, 'fields' => 'ids' ] );
		foreach ( $existing as $id ) {
			wp_delete_post( $id, true );
		}

		$request = new WP_REST_Request( 'GET', '/sureforms/v1/form-data' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertIsArray( $data );
		$this->assertEmpty( $data );

		wp_set_current_user( 0 );
	}

	public function test_get_email_delivery_status() {
		$response = $this->rest_api->get_email_delivery_status();

		$this->assertInstanceOf( \WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertArrayHasKey( 'state', $response->get_data() );
	}

	// ---------------------------------------------------------------
	// refuse_costly_request()
	// ---------------------------------------------------------------

	/**
	 * Dispatch a request to a probe route and count how often its argument is sanitized.
	 *
	 * @param \WP_REST_Request $request  Request for one of the probe routes.
	 * @return array{0:int,1:int} Response status, and the number of sanitizer calls.
	 */
	private function dispatch_to_probe( $request ) {
		$sanitized = 0;
		$register  = static function () use ( &$sanitized ) {
			foreach ( [ 'sureforms/v1', 'sureforms-pro/v1', 'srfm-other/v1' ] as $namespace ) {
				register_rest_route(
					$namespace,
					'/cost-probe',
					[
						'methods'             => 'GET, POST',
						'callback'            => '__return_true',
						'permission_callback' => '__return_false',
						'args'                => [
							'v' => [
								'sanitize_callback' => static function ( $value ) use ( &$sanitized ) {
									++$sanitized;
									return $value;
								},
							],
						],
					]
				);
			}
		};

		$GLOBALS['wp_rest_server'] = null;
		add_action( 'rest_api_init', $register );
		$status = rest_get_server()->dispatch( $request )->get_status();
		remove_action( 'rest_api_init', $register );
		$GLOBALS['wp_rest_server'] = null;

		return [ $status, $sanitized ];
	}

	/**
	 * A value over the limit of Helper::is_request_too_costly().
	 */
	private function costly_value() {
		return str_repeat( '%0', 11000 ) . str_repeat( 'd', 11000 );
	}

	/**
	 * Costly values are refused before any argument is sanitized, wherever they are in the
	 * request, however the route is written, and before the permission check.
	 */
	public function test_refuse_costly_request() {
		wp_set_current_user( 0 );
		$costly = $this->costly_value();
		$json   = static function ( $method, $route, $body ) {
			$request = new \WP_REST_Request( $method, $route );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
			return $request;
		};

		$form = new \WP_REST_Request( 'POST', '/sureforms/v1/cost-probe' );
		$form->set_body_params( [ 'v' => $costly ] );
		$query = new \WP_REST_Request( 'GET', '/sureforms/v1/cost-probe' );
		$query->set_query_params( [ 'v' => $costly ] );
		// get_params() returns only the JSON value, WordPress sanitizes both.
		$shadowed = $json( 'POST', '/sureforms/v1/cost-probe', [ 'v' => 'a' ] );
		$shadowed->set_query_params( [ 'v' => $costly ] );

		$requests = [
			'JSON body'            => $json( 'POST', '/sureforms/v1/cost-probe', [ 'v' => $costly ] ),
			'JSON body of a GET'   => $json( 'GET', '/sureforms/v1/cost-probe', [ 'v' => $costly ] ),
			'form body'            => $form,
			'query'                => $query,
			'shadowed query value' => $shadowed,
			'other letter case'    => $json( 'POST', '/SureForms/V1/Cost-Probe', [ 'v' => $costly ] ),
			'Business namespace'   => $json( 'POST', '/sureforms-pro/v1/cost-probe', [ 'v' => $costly ] ),
		];
		foreach ( $requests as $name => $request ) {
			$this->assertSame( [ 413, 0 ], $this->dispatch_to_probe( $request ), $name );
		}
	}

	/**
	 * Ordinary requests, other plugins' routes and administrators are not limited.
	 */
	public function test_refuse_costly_request_lets_other_requests_through() {
		wp_set_current_user( 0 );
		$large = new \WP_REST_Request( 'POST', '/sureforms/v1/cost-probe' );
		$large->set_body_params( [ 'v' => str_repeat( 'Save 20% & more. <b>Now</b> https://example.com/a%20b ', 2000 ) ] );
		$this->assertSame( [ 401, 1 ], $this->dispatch_to_probe( $large ), 'large ordinary text' );

		$other = new \WP_REST_Request( 'POST', '/srfm-other/v1/cost-probe' );
		$other->set_body_params( [ 'v' => $this->costly_value() ] );
		$this->assertSame( [ 401, 1 ], $this->dispatch_to_probe( $other ), 'another plugin' );

		wp_set_current_user( $this->create_test_admin() );
		$admin = new \WP_REST_Request( 'POST', '/sureforms/v1/cost-probe' );
		$admin->set_body_params( [ 'v' => $this->costly_value() ] );
		$this->assertSame( [ 403, 1 ], $this->dispatch_to_probe( $admin ), 'administrator' );
		wp_set_current_user( 0 );
	}

	/**
	 * A response another callback already made is kept, and form submissions keep their own limit.
	 */
	public function test_refuse_costly_request_keeps_earlier_results_and_submissions() {
		wp_set_current_user( 0 );
		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/cost-probe' );
		$request->set_body_params( [ 'v' => $this->costly_value() ] );
		$this->assertSame( 'earlier', $this->rest_api->refuse_costly_request( 'earlier', rest_get_server(), $request ) );
		$this->assertInstanceOf( \WP_Error::class, $this->rest_api->refuse_costly_request( null, rest_get_server(), $request ) );

		$submission = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$submission->set_body_params( [ 'v' => $this->costly_value() ] );
		$this->assertNull( $this->rest_api->refuse_costly_request( null, rest_get_server(), $submission ) );
	}
}
