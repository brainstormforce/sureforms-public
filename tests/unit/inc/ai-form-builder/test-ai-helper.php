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
}
