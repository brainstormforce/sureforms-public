<?php
/**
 * Tests for AI_Helper class.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\AI_Form_Builder\AI_Helper;

/**
 * Test_AI_Helper class.
 */
class Test_AI_Helper extends TestCase {

	/**
	 * A valid account_ref fixture.
	 */
	const REF = '3f2a9c1e-5b7d-4e8a-9c21-7d4e5f6a8b90';

	/**
	 * This class has no DB rollback: drop the connection after every test.
	 */
	protected function tearDown(): void {
		delete_option( 'srfm_ai_auth_user_email' );
		parent::tearDown();
	}

	/**
	 * get_error_message() returns the display payload, not a bare string.
	 *
	 * An unrecognised error code falls through to the generic title/message pair,
	 * with the original code preserved so the caller can still report it.
	 */
	public function test_get_error_message() {
		$error  = new \WP_Error( 'test_error', 'Test error message' );
		$result = AI_Helper::get_error_message( $error );

		$this->assertIsArray( $result );
		$this->assertSame( 'test_error', $result['code'] );
		$this->assertSame( 'Unknown Error', $result['title'] );
		$this->assertSame( 'An unknown error occurred.', $result['message'] );
	}

	/**
	 * is_pro_license_active should return an empty string when the pro
	 * licensing class is unavailable.
	 */
	public function test_is_pro_license_active_returns_empty_when_pro_missing() {
		if ( class_exists( 'SRFM_Pro\\Admin\\Licensing' ) ) {
			$this->markTestSkipped( 'SureForms Pro is loaded in this environment; the no-pro branch cannot be exercised.' );
		}

		$this->assertSame( '', AI_Helper::is_pro_license_active() );
	}

	/**
	 * Invoke a protected static method on AI_Helper via reflection.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	protected function invoke_protected( $method, array $args ) {
		$ref = new ReflectionMethod( AI_Helper::class, $method );
		$ref->setAccessible( true );
		return $ref->invokeArgs( null, $args );
	}

	/**
	 * decode_json_response should return decoded array on well-formed JSON.
	 */
	public function test_decode_json_response_valid_json() {
		$result = $this->invoke_protected(
			'decode_json_response',
			[ '{"form":{"formTitle":"Test"}}', 200, 'generate/form' ]
		);
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'form', $result );
		$this->assertSame( 'Test', $result['form']['formTitle'] );
	}

	/**
	 * decode_json_response should return the error array when body is empty.
	 */
	public function test_decode_json_response_empty_body() {
		$result = $this->invoke_protected(
			'decode_json_response',
			[ '', 200, 'generate/form' ]
		);
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'error', $result );
	}

	/**
	 * decode_json_response should return the error array when JSON is malformed.
	 */
	public function test_decode_json_response_invalid_json() {
		$result = $this->invoke_protected(
			'decode_json_response',
			[ '{ not valid json', 500, 'generate/form' ]
		);
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'error', $result );
	}

	/**
	 * decode_json_response should return the error array when JSON is valid but not an array.
	 */
	public function test_decode_json_response_non_array_json() {
		$result = $this->invoke_protected(
			'decode_json_response',
			[ '"just a string"', 200, 'generate/form' ]
		);
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'error', $result );
	}

	/**
	 * decode_json_response should honour the supplied fallback message.
	 */
	public function test_decode_json_response_uses_custom_fallback() {
		$result = $this->invoke_protected(
			'decode_json_response',
			[ '', 200, 'usage', 'Custom fallback' ]
		);
		$this->assertSame( 'Custom fallback', $result['error'] );
	}

	/**
	 * log_ai_response_failure should short-circuit when WP_DEBUG is disabled.
	 * No return value — just verifying the call does not error.
	 */
	public function test_log_ai_response_failure_noop_without_wp_debug() {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$this->markTestSkipped( 'WP_DEBUG is enabled; noop path is not exercised in this environment.' );
		}

		$this->invoke_protected(
			'log_ai_response_failure',
			[ 'generate/form', 500, 'invalid_json', 'body' ]
		);
		$this->assertTrue( true );
	}

	/**
	 * log_ai_response_failure should accept a non-string body without error.
	 */
	public function test_log_ai_response_failure_handles_non_string_body() {
		$this->invoke_protected(
			'log_ai_response_failure',
			[ 'generate/form', 500, 'invalid_json', null ]
		);
		$this->assertTrue( true );
	}

	/**
	 * get_chat_completions_response should return the error-message array
	 * when wp_remote_post is short-circuited with a WP_Error via filter.
	 */
	public function test_get_chat_completions_response_returns_error_on_http_failure() {
		$filter = static function () {
			return new \WP_Error( 'http_request_failed', 'Network unreachable' );
		};
		add_filter( 'pre_http_request', $filter );

		$result = AI_Helper::get_chat_completions_response( [ 'query' => 'Contact form' ] );

		remove_filter( 'pre_http_request', $filter );

		$this->assertIsArray( $result );
	}

	/**
	 * get_chat_completions_response should pass valid JSON through decode_json_response.
	 */
	public function test_get_chat_completions_response_decodes_valid_response() {
		$payload = wp_json_encode( [ 'form' => [ 'formTitle' => 'Ping' ] ] );
		$filter  = static function () use ( $payload ) {
			return [
				'response' => [ 'code' => 200 ],
				'body'     => $payload,
				'headers'  => [],
			];
		};
		add_filter( 'pre_http_request', $filter );

		$result = AI_Helper::get_chat_completions_response( [ 'query' => 'Contact form' ] );

		remove_filter( 'pre_http_request', $filter );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'form', $result );
	}

	/**
	 * get_usage_response should return an error array when the HTTP call fails.
	 */
	public function test_get_usage_response_returns_error_on_http_failure() {
		$filter = static function () {
			return new \WP_Error( 'http_request_failed', 'Network unreachable' );
		};
		add_filter( 'pre_http_request', $filter );

		$result = AI_Helper::get_usage_response();

		remove_filter( 'pre_http_request', $filter );

		$this->assertIsArray( $result );
	}

	/**
	 * get_usage_response should return the decoded payload on a 200 with valid JSON.
	 */
	public function test_get_usage_response_decodes_valid_payload() {
		$payload = wp_json_encode( [ 'remaining' => 10, 'type' => 'registered' ] );
		$filter  = static function () use ( $payload ) {
			return [
				'response' => [ 'code' => 200 ],
				'body'     => $payload,
				'headers'  => [],
			];
		};
		add_filter( 'pre_http_request', $filter );

		$result = AI_Helper::get_usage_response();

		remove_filter( 'pre_http_request', $filter );

		$this->assertIsArray( $result );
		$this->assertSame( 10, $result['remaining'] );
	}

	/**
	 * sanitize_ai_error_message coerces non-strings to an empty string.
	 */
	public function test_sanitize_ai_error_message_returns_empty_for_non_string_input() {
		$this->assertSame( '', AI_Helper::sanitize_ai_error_message( null ) );
		$this->assertSame( '', AI_Helper::sanitize_ai_error_message( [ 'message' => 'x' ] ) );
		$this->assertSame( '', AI_Helper::sanitize_ai_error_message( 0 ) );
		$this->assertSame( '', AI_Helper::sanitize_ai_error_message( '' ) );
		$this->assertSame( '', AI_Helper::sanitize_ai_error_message( "   \n\t " ) );
	}

	/**
	 * sanitize_ai_error_message passes through messages without sensitive tokens.
	 */
	public function test_sanitize_ai_error_message_passes_through_clean_messages() {
		$message = 'Rate limit exceeded. Please retry in a few seconds.';

		// The wording survives intact; only trailing punctuation is trimmed, which
		// is what stops a message ending in " ." after a token has been redacted
		// out of the tail.
		$this->assertSame(
			'Rate limit exceeded. Please retry in a few seconds',
			AI_Helper::sanitize_ai_error_message( $message )
		);
	}

	/**
	 * sanitize_ai_error_message strips URLs, OpenAI-shape IDs, request IDs,
	 * API keys, Bearer tokens, and gpt model names. Whitespace is collapsed.
	 *
	 * The function does not mutate spaces inside parentheses or other
	 * structural punctuation — only outer whitespace and separator-class
	 * punctuation is trimmed — so test expectations preserve those gaps.
	 */
	public function test_sanitize_ai_error_message_strips_known_infra_patterns() {
		$cases = [
			'see https://api.openai.com/v1/error for details'   => 'see for details',
			'You have hit org-ABCDEF123456 quota'               => 'You have hit quota',
			'failed for user-zyxwvut0987654 today'              => 'failed for today',
			'rejected for req_abcDEF12345 reason'               => 'rejected for reason',
			'request id: abcDEF12345 was logged'                => 'was logged',
			'auth failed (key sk-abcdef0123456789ABCDEF) retry' => 'auth failed (key ) retry',
			'token Bearer abc123.def456-XYZ rejected'           => 'token rejected',
			'model gpt-4o-mini-2024-07-18 unavailable'          => 'model unavailable',
		];
		foreach ( $cases as $input => $expected ) {
			$this->assertSame(
				$expected,
				AI_Helper::sanitize_ai_error_message( $input ),
				sprintf( 'Failed sanitizing: %s', $input )
			);
		}
	}

	/**
	 * sanitize_ai_error_message returns an empty string when stripping consumes
	 * the entire message, so callers fall back to a canonical translated message.
	 */
	public function test_sanitize_ai_error_message_returns_empty_when_only_infra_remains() {
		$this->assertSame( '', AI_Helper::sanitize_ai_error_message( 'https://example.com' ) );
		$this->assertSame( '', AI_Helper::sanitize_ai_error_message( 'org-AAAAAA1111' ) );
	}

	/**
	 * Empty endpoint argument means we should not log; the public API still
	 * returns a sanitized message.
	 */
	public function test_sanitize_ai_error_message_does_not_log_when_endpoint_empty() {
		// Pre-condition: WP_DEBUG state should not influence the return value
		// when no endpoint is supplied. Just exercise the path without asserting
		// log output (PHPUnit can't easily inspect error_log destinations here).
		$result = AI_Helper::sanitize_ai_error_message( 'plain message' );
		$this->assertSame( 'plain message', $result );
	}

	/**
	 * has_ai_generated_forms() is false until a form carries the AI meta.
	 */
	public function test_has_ai_generated_forms_false_without_ai_forms() {
		// This suite does not roll back between tests, so clear AI flags left by others.
		delete_post_meta_by_key( '_srfm_is_ai_generated' );

		$post_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_title'  => 'Manual form',
				'post_status' => 'publish',
			]
		);

		$this->assertFalse( AI_Helper::has_ai_generated_forms() );

		wp_delete_post( $post_id, true );
	}

	/**
	 * has_ai_generated_forms() counts AI forms in any status, including drafts.
	 */
	public function test_has_ai_generated_forms_true_for_draft_ai_form() {
		// Clear AI flags left by other tests so only this draft can make it true.
		delete_post_meta_by_key( '_srfm_is_ai_generated' );
		$this->assertFalse( AI_Helper::has_ai_generated_forms() );

		$post_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_title'  => 'AI form',
				'post_status' => 'draft',
			]
		);
		update_post_meta( $post_id, '_srfm_is_ai_generated', true );

		$this->assertTrue( AI_Helper::has_ai_generated_forms() );

		wp_delete_post( $post_id, true );
	}

	/**
	 * Credential and personal values in an AI failure body never reach the debug log.
	 *
	 * Each case is [ input, secret that must be gone, diagnostic that must survive ].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public function provide_log_redaction_cases() {
		return [
			'plain bearer text'               => [ 'Provider rejected Bearer INERT_SYNTHETIC_01928374', 'INERT_SYNTHETIC_01928374', 'Provider rejected' ],
			'short bearer token'              => [ 'Provider rejected Bearer abc12 today', 'abc12', 'Provider rejected' ],
			'openai-shape api key'            => [ 'Invalid key sk-proj-INERTKEY0123456789 supplied', 'INERTKEY0123456789', 'Invalid key' ],
			'authorization header echo'       => [ 'Authorization: Bearer INERT.JWT.VALUE-01 denied', 'INERT.JWT.VALUE-01', 'denied' ],
			'api_key query echo'              => [ 'bad request api_key=INERTAPIKEY0001 for usage', 'INERTAPIKEY0001', 'bad request' ],
			'json token value'                => [ '{"error":"Unauthorized","token":"INERT_TOKEN_42"}', 'INERT_TOKEN_42', 'Unauthorized' ],
			'json value with escaped quote'   => [ '{"error":"Bad prompt","prompt":"make a \"INERT_PROMPT_TEXT\" form"}', 'INERT_PROMPT_TEXT', 'Bad prompt' ],
			'double-encoded json'             => [ '{\"error\":\"Quota\",\"license_key\":\"INERT_LICENSE_77\"}', 'INERT_LICENSE_77', 'Quota' ],
			'value crossing the 500-byte cut' => [ '{"error":"Too large","license_key":"INERT_LONG_LICENSE' . str_repeat( 'x', 600 ) . '"}', 'INERT_LONG_LICENSE', 'Too large' ],
			'malformed json, no close quote'  => [ '{"error":"Broken","email":"INERT_MAILBOX', 'INERT_MAILBOX', 'Broken' ],
			'bare email address'              => [ 'User inert.person@example.com is over quota', 'inert.person@example.com', 'is over quota' ],
			'backslash before raw newline'    => [ "{\"error\":\"Broken\",\"token\":\"abc\\\nINERT_AFTER_NL\"}", 'INERT_AFTER_NL', 'Broken' ],
		];
	}

	/**
	 * The debug-log line drops the secret and keeps the readable failure text.
	 *
	 * @dataProvider provide_log_redaction_cases
	 *
	 * @param string $input     Raw failure body.
	 * @param string $secret    Substring that must not survive.
	 * @param string $diagnosis Substring that must survive.
	 */
	public function test_format_failure_log_line_drops_secret_and_keeps_diagnosis( $input, $secret, $diagnosis ) {
		$line = $this->invoke_protected( 'format_failure_log_line', [ 'generate/form', 401, 'upstream_error', $input ] );

		$this->assertStringStartsWith( '[SureForms AI] generate/form upstream_error status=401 body=', $line );
		$this->assertStringNotContainsString( $secret, $line );
		$this->assertStringContainsString( $diagnosis, $line );
	}

	/**
	 * The debug-log line is one line, bounded, and tolerates a non-string body.
	 */
	public function test_format_failure_log_line_is_single_bounded_line() {
		$line = $this->invoke_protected( 'format_failure_log_line', [ 'usage', 500, 'invalid_json', "first line\r\n[forged] entry " . str_repeat( 'y', 3000 ) ] );

		$this->assertStringStartsWith( '[SureForms AI] usage invalid_json status=500 body=first line [forged] entry', $line );
		$this->assertDoesNotMatchRegularExpression( '/[\r\n]/', $line );
		$this->assertLessThanOrEqual( 600, strlen( $line ) );

		$this->assertSame(
			'[SureForms AI] usage non_array_json status=500 body=',
			$this->invoke_protected( 'format_failure_log_line', [ 'usage', 500, 'non_array_json', null ] )
		);
	}

	/**
	 * A bearer credential is removed whole from the client message, whatever its alphabet.
	 */
	public function test_sanitize_ai_error_message_strips_whole_bearer_credential() {
		$this->assertSame(
			'Provider rejected',
			AI_Helper::sanitize_ai_error_message( 'Provider rejected Bearer INERT/b64+token== ' )
		);
	}

	/**
	 * A bearer credential ends at a JSON delimiter, so the fields after it survive
	 * in both the debug-log line and the client message.
	 */
	public function test_bearer_redaction_keeps_following_json_fields() {
		$body    = '{"error":"Bearer abc","code":"invalid_token","status":401}';
		$line    = $this->invoke_protected( 'format_failure_log_line', [ 'generate/form', 401, 'upstream_error', $body ] );
		$message = AI_Helper::sanitize_ai_error_message( $body );

		foreach ( [ $line, $message ] as $text ) {
			$this->assertStringNotContainsString( 'abc', $text );
			$this->assertStringContainsString( '"code":"invalid_token"', $text );
			$this->assertStringContainsString( '"status":401', $text );
		}
	}

	/**
	 * Call the private get_user_token().
	 *
	 * @return string
	 */
	private function get_user_token() {
		$method = new \ReflectionMethod( AI_Helper::class, 'get_user_token' );
		$method->setAccessible( true );
		return $method->invoke( null );
	}

	/**
	 * Skip when a Pro license could supply the token first.
	 */
	private function skip_if_pro_licensed() {
		if ( defined( 'SRFM_PRO_VER' ) && AI_Helper::is_pro_license_active() ) {
			$this->markTestSkipped( 'An active Pro license takes precedence over the account token.' );
		}
	}

	/**
	 * A site that never connected uses the anonymous site tier.
	 */
	public function test_user_token_falls_back_to_site_url_when_not_connected() {
		$this->skip_if_pro_licensed();
		delete_option( 'srfm_ai_auth_user_email' );

		$this->assertSame( site_url(), $this->get_user_token() );
		$this->assertFalse( AI_Helper::is_account_connected() );
	}

	/**
	 * A connection saved before account_ref existed never sends the email; it
	 * counts as not connected so the user is asked to reconnect.
	 */
	public function test_user_token_never_sends_email_for_legacy_connection() {
		$this->skip_if_pro_licensed();
		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );

		$token = $this->get_user_token();

		$this->assertStringNotContainsString( 'owner@example.com', $token );
		$this->assertSame( site_url(), $token );
		$this->assertFalse( AI_Helper::is_account_connected() );

		delete_option( 'srfm_ai_auth_user_email' );
	}

	/**
	 * A connected account sends "ref:" + its account_ref, lowercased.
	 */
	public function test_user_token_uses_account_ref_when_connected() {
		$this->skip_if_pro_licensed();
		$ref = '3F2A9C1E-5B7D-4E8A-9C21-7D4E5F6A8B90';
		update_option(
			'srfm_ai_auth_user_email',
			[
				'user_email'  => 'owner@example.com',
				'account_ref' => $ref,
			]
		);

		$this->assertSame( 'ref:' . strtolower( $ref ), $this->get_user_token() );
		$this->assertTrue( AI_Helper::is_account_connected() );
		$this->assertSame( strtolower( $ref ), AI_Helper::get_account_ref() );

		delete_option( 'srfm_ai_auth_user_email' );
	}

	/**
	 * A malformed account_ref is ignored rather than sent.
	 */
	public function test_malformed_account_ref_is_ignored() {
		$this->skip_if_pro_licensed();
		update_option(
			'srfm_ai_auth_user_email',
			[
				'user_email'  => 'owner@example.com',
				'account_ref' => 'owner@example.com',
			]
		);

		$this->assertSame( '', AI_Helper::get_account_ref() );
		$this->assertSame( site_url(), $this->get_user_token() );

		delete_option( 'srfm_ai_auth_user_email' );
	}

	/**
	 * is_valid_account_ref() accepts only UUID v4.
	 */
	public function test_is_valid_account_ref() {
		$this->assertTrue( AI_Helper::is_valid_account_ref( wp_generate_uuid4() ) );
		$this->assertFalse( AI_Helper::is_valid_account_ref( 'owner@example.com' ) );
		$this->assertFalse( AI_Helper::is_valid_account_ref( '' ) );
		$this->assertFalse( AI_Helper::is_valid_account_ref( null ) );
		// UUID v1 (version nibble 1) is not an account_ref.
		$this->assertFalse( AI_Helper::is_valid_account_ref( '3f2a9c1e-5b7d-1e8a-9c21-7d4e5f6a8b90' ) );
	}

	/**
	 * The credits service's reconnect_required error asks the user to reconnect.
	 */
	public function test_get_error_message_reconnect_required() {
		$response = [
			'response' => [ 'code' => 401 ],
			'body'     => wp_json_encode( [ 'code' => 'reconnect_required' ] ),
		];

		$result = AI_Helper::get_error_message( $response );

		$this->assertSame( 'reconnect_required', $result['code'] );
		$this->assertSame( 'Reconnect Your Account', $result['title'] );
	}

	/**
	 * get_account_ref() returns the stored ref, lowercased, or '' when there is none.
	 */
	public function test_get_account_ref() {
		delete_option( 'srfm_ai_auth_user_email' );
		$this->assertSame( '', AI_Helper::get_account_ref() );

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
		$this->assertSame( '', AI_Helper::get_account_ref() );

		update_option( 'srfm_ai_auth_user_email', [ 'account_ref' => strtoupper( self::REF ) ] );
		$this->assertSame( self::REF, AI_Helper::get_account_ref() );
	}

	/**
	 * is_account_connected() is true only with a valid stored ref.
	 */
	public function test_is_account_connected() {
		delete_option( 'srfm_ai_auth_user_email' );
		$this->assertFalse( AI_Helper::is_account_connected() );

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
		$this->assertFalse( AI_Helper::is_account_connected() );

		$this->connect();
		$this->assertTrue( AI_Helper::is_account_connected() );
	}

	/**
	 * needs_reconnect() is true for a stored connection that holds no valid ref.
	 */
	public function test_needs_reconnect() {
		$this->skip_if_pro_licensed();
		delete_option( 'srfm_ai_auth_user_email' );
		$this->assertFalse( AI_Helper::needs_reconnect() );

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
		$this->assertTrue( AI_Helper::needs_reconnect() );

		$this->connect();
		$this->assertFalse( AI_Helper::needs_reconnect() );
	}

	/**
	 * A 401 reconnect_required answer to the ref token drops the stored ref.
	 */
	public function test_get_usage_response_forgets_ref_on_reconnect_required() {
		$this->skip_if_pro_licensed();
		$this->connect();

		$result = $this->with_http_response( 401, [ 'code' => 'reconnect_required' ], [ AI_Helper::class, 'get_usage_response' ] );

		$this->assertSame( 'reconnect_required', $result['code'] );
		$this->assertFalse( AI_Helper::is_account_connected() );
		$this->assertTrue( AI_Helper::needs_reconnect() );
		$this->assertSame( site_url(), $this->get_user_token() );
	}

	/**
	 * Any other failure keeps the stored ref.
	 */
	public function test_get_usage_response_keeps_ref_on_other_errors() {
		$this->skip_if_pro_licensed();

		foreach ( [ [ 401, 'invalid_token' ], [ 500, 'reconnect_required' ], [ 429, 'rate_limited' ] ] as $case ) {
			$this->connect();
			$this->with_http_response( $case[0], [ 'code' => $case[1] ], [ AI_Helper::class, 'get_usage_response' ] );
			$this->assertTrue( AI_Helper::is_account_connected(), "{$case[0]} {$case[1]} must keep the ref" );
		}

		$this->connect();
		$filter = static function () {
			return new \WP_Error( 'http_request_failed', 'Network unreachable' );
		};
		add_filter( 'pre_http_request', $filter );
		AI_Helper::get_usage_response();
		remove_filter( 'pre_http_request', $filter );
		$this->assertTrue( AI_Helper::is_account_connected() );
	}

	/**
	 * A reconnect_required answer to the anonymous site token touches nothing.
	 */
	public function test_get_usage_response_keeps_legacy_connection_without_ref() {
		$this->skip_if_pro_licensed();
		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );

		$this->with_http_response( 401, [ 'code' => 'reconnect_required' ], [ AI_Helper::class, 'get_usage_response' ] );

		$this->assertSame( [ 'user_email' => 'owner@example.com' ], get_option( 'srfm_ai_auth_user_email' ) );
	}

	/**
	 * Form generation drops the ref on reconnect_required too.
	 */
	public function test_get_chat_completions_response_forgets_ref_on_reconnect_required() {
		$this->skip_if_pro_licensed();
		$this->connect();

		$result = $this->with_http_response(
			401,
			[ 'code' => 'reconnect_required' ],
			static function () {
				return AI_Helper::get_chat_completions_response( [ 'query' => 'Contact form' ] );
			}
		);

		$this->assertSame( 'reconnect_required', $result['code'] );
		$this->assertFalse( AI_Helper::is_account_connected() );
	}

	/**
	 * The usage details tell the UI when the site has to reconnect.
	 */
	public function test_get_current_usage_details_flags_needs_reconnect() {
		$this->skip_if_pro_licensed();
		$usage = [
			'remaining' => 3,
			'type'      => 'non-registered',
		];

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
		$details = $this->with_http_response( 200, $usage, [ AI_Helper::class, 'get_current_usage_details' ] );
		$this->assertTrue( $details['needs_reconnect'] );

		$this->connect();
		$details = $this->with_http_response( 200, $usage, [ AI_Helper::class, 'get_current_usage_details' ] );
		$this->assertFalse( $details['needs_reconnect'] );
	}

	/**
	 * A site that has to reconnect is asked to, also when the credits service
	 * refuses its address: the account tier does not depend on the address.
	 */
	public function test_get_current_usage_details_asks_to_reconnect_when_site_address_is_refused() {
		$this->skip_if_pro_licensed();

		foreach ( [ 'domain_verification_failed', 'invalid_token' ] as $code ) {
			update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
			$details = $this->with_http_response( 400, [ 'code' => $code ], [ AI_Helper::class, 'get_current_usage_details' ] );

			$this->assertSame( 'reconnect_required', $details['code'], $code );
			$this->assertSame( 'Reconnect Your Account', $details['title'], $code );
			$this->assertStringContainsString( 'Please reconnect your SureForms account', $details['message'], $code );
			$this->assertTrue( $details['needs_reconnect'], $code );
		}
	}

	/**
	 * Reconnecting is offered only where it helps: other failures, and sites that
	 * never connected, keep their own error.
	 */
	public function test_get_current_usage_details_keeps_errors_reconnecting_cannot_fix() {
		$this->skip_if_pro_licensed();

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
		$details = $this->with_http_response( 500, [ 'code' => 'server_error' ], [ AI_Helper::class, 'get_current_usage_details' ] );
		$this->assertSame( 'server_error', $details['code'] );

		delete_option( 'srfm_ai_auth_user_email' );
		$details = $this->with_http_response( 400, [ 'code' => 'domain_verification_failed' ], [ AI_Helper::class, 'get_current_usage_details' ] );
		$this->assertSame( 'domain_verification_failed', $details['code'] );
		$this->assertFalse( $details['needs_reconnect'] );
	}

	/**
	 * An active Pro license supplies the token, so an old free connection left on
	 * the site never asks to reconnect.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_needs_reconnect_is_false_with_active_pro_license() {
		if ( class_exists( 'SRFM_Pro\\Admin\\Licensing' ) ) {
			$this->markTestSkipped( 'SureForms Pro is loaded; its licensing class cannot be replaced.' );
		}

		require_once dirname( __DIR__, 2 ) . '/mock/sureforms-pro/admin/licensing.php';
		if ( ! defined( 'SRFM_PRO_VER' ) ) {
			define( 'SRFM_PRO_VER', '1.0.0' );
		}

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );

		$this->assertSame( 'mock-license-key', $this->get_user_token() );
		$this->assertFalse( AI_Helper::needs_reconnect() );
		$this->assertTrue( AI_Helper::has_working_connection() );

		// A rejected license says nothing about the stored ref.
		$this->connect();
		$this->with_http_response( 401, [ 'code' => 'reconnect_required' ], [ AI_Helper::class, 'get_usage_response' ] );
		$this->assertSame( self::REF, AI_Helper::get_account_ref() );
	}

	/**
	 * A connection stored without an email still asks to reconnect after its ref
	 * is rejected, on every later load.
	 */
	public function test_needs_reconnect_after_rejection_without_email() {
		$this->skip_if_pro_licensed();
		update_option( 'srfm_ai_auth_user_email', [ 'account_ref' => self::REF ] );

		$this->with_http_response( 401, [ 'code' => 'reconnect_required' ], [ AI_Helper::class, 'get_usage_response' ] );

		$this->assertFalse( AI_Helper::is_account_connected() );
		$this->assertTrue( AI_Helper::needs_reconnect() );
	}

	/**
	 * A rejection drops only the ref that was sent, not one another request
	 * stored while it was running.
	 */
	public function test_rejection_keeps_a_ref_stored_during_the_request() {
		$this->skip_if_pro_licensed();
		$this->connect();
		$new_ref = '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d';

		// Write past this request's option cache, as another process would.
		$filter = static function () use ( $new_ref ) {
			global $wpdb;
			$wpdb->update(
				$wpdb->options,
				[ 'option_value' => maybe_serialize( [ 'account_ref' => $new_ref ] ) ],
				[ 'option_name' => 'srfm_ai_auth_user_email' ]
			);
			return [
				'response' => [ 'code' => 401 ],
				'body'     => '{"code":"reconnect_required"}',
				'headers'  => [],
			];
		};
		add_filter( 'pre_http_request', $filter );
		AI_Helper::get_usage_response();
		remove_filter( 'pre_http_request', $filter );

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'srfm_ai_auth_user_email', 'options' );
		$this->assertSame( $new_ref, AI_Helper::get_account_ref() );
	}

	/**
	 * With no generations left, a site that has to reconnect is asked to, rather
	 * than told it reached its limit.
	 */
	public function test_get_current_usage_details_asks_to_reconnect_at_zero_remaining() {
		$this->skip_if_pro_licensed();
		$usage = [
			'remaining' => 0,
			'type'      => 'non-registered',
		];

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
		$details = $this->with_http_response( 200, $usage, [ AI_Helper::class, 'get_current_usage_details' ] );
		$this->assertSame( 'reconnect_required', $details['code'] );

		foreach ( [ 'connected', 'never connected' ] as $state ) {
			delete_option( 'srfm_ai_auth_user_email' );
			if ( 'connected' === $state ) {
				$this->connect();
			}
			$details = $this->with_http_response( 200, $usage, [ AI_Helper::class, 'get_current_usage_details' ] );
			$this->assertArrayNotHasKey( 'code', $details, $state );
		}
	}

	/**
	 * Form generation asks to reconnect too when the site address is refused.
	 */
	public function test_get_chat_completions_response_asks_to_reconnect_when_site_address_is_refused() {
		$this->skip_if_pro_licensed();
		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );

		$result = $this->with_http_response( 400, [ 'code' => 'domain_verification_failed' ], [ AI_Helper::class, 'get_chat_completions_response' ] );

		$this->assertSame( 'reconnect_required', $result['code'] );
	}

	/**
	 * has_working_connection() is true only for a connection that needs no renewal.
	 */
	public function test_has_working_connection() {
		$this->skip_if_pro_licensed();

		delete_option( 'srfm_ai_auth_user_email' );
		$this->assertFalse( AI_Helper::has_working_connection() );

		update_option( 'srfm_ai_auth_user_email', [ 'user_email' => 'owner@example.com' ] );
		$this->assertFalse( AI_Helper::has_working_connection() );

		$this->connect();
		$this->assertTrue( AI_Helper::has_working_connection() );
	}

	/**
	 * Store a valid connection.
	 */
	private function connect() {
		update_option(
			'srfm_ai_auth_user_email',
			[
				'user_email'  => 'owner@example.com',
				'account_ref' => self::REF,
			]
		);
	}

	/**
	 * Run $callback while every HTTP request answers $code with $body as JSON.
	 *
	 * @param int      $code     HTTP status.
	 * @param array    $body     Response body.
	 * @param callable $callback Code to run.
	 * @return mixed
	 */
	private function with_http_response( $code, $body, $callback ) {
		$filter = static function () use ( $code, $body ) {
			return [
				'response' => [ 'code' => $code ],
				'body'     => wp_json_encode( $body ),
				'headers'  => [],
			];
		};
		add_filter( 'pre_http_request', $filter );
		try {
			return call_user_func( $callback );
		} finally {
			remove_filter( 'pre_http_request', $filter );
		}
	}
}
