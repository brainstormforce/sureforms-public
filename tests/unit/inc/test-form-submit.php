<?php
/**
 * Class Test_Form_Submit
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

use SRFM\Inc\Client_Logger;
use SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager;
use SRFM\Inc\Compatibility\Multilingual\Providers\Provider;
use SRFM\Inc\Compatibility\Multilingual\String_Translator;
use SRFM\Inc\Database\Tables\Entries as EntriesTable;
use SRFM\Inc\Email_Delivery\Lost_Submissions;
use SRFM\Inc\Email_Delivery\Status as Email_Delivery_Status;
use SRFM\Inc\Form_Submit;
use SRFM\Inc\Helper;
use SRFM\Inc\Submit_Token;

/**
 * Tests Plugin Initialization.
 *
 */
class Test_Form_Submit extends SRFM_Unit_Test_Case {

	protected $form_submit;

	/**
	 * Decoded JSON of the last captcha submission sent by recaptcha_submission_rejected().
	 *
	 * @var array<mixed>|null
	 */
	private $last_captcha_response;

	/**
	 * Callback injecting the multilingual stub, kept so tearDown() can remove it.
	 *
	 * @var callable|null
	 */
	private $language_stub_filter;

	protected function setUp(): void {
		$this->form_submit = new Form_Submit();
	}

	/**
	 * Drop any HTTP mock and captcha settings a test registered, even when it
	 * exits through an unexpected exception before its own cleanup runs.
	 */
	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		$this->drop_language_stub();
		delete_option( 'srfm_security_settings_options' );
		parent::tearDown();
	}

	/**
	 * Test recaptcha_error_message method.
	 * This function tests various scenarios for the recaptcha_error_message method.
	 * It includes cases where:
	 * 1. No error code provided.
	 * 2. Error code provided and captcha type is g-recaptcha.
	 * 3. Error code provided and captcha type is hcaptcha.
	 * 4. Error code provided and captcha type is cf-turnstile.
	 * 5. Error code provided and captcha type is unknown.
	 *
	 */
	public function test_recaptcha_error_message() {

		// Test case 1: No error code provided
		$api_response = [];
		$expected = [
			'detail_message' => 'Captcha validation failed. No error code provided.',
			'message'        => 'Captcha validation failed.',
		];
		$result = $this->form_submit->recaptcha_error_message('g-recaptcha', $api_response);
		$this->assertEquals($expected, $result, 'Failed asserting when no error code provided.');

		// Test case 2: g-recaptcha
		$api_response = [ 'error-codes' => [ 'missing-input-secret' ] ];
		$expected = [
			'log_message' => 'Google reCAPTCHA: The secret parameter is missing. <br> Error Code: missing-input-secret',
			'message'     => 'Google reCAPTCHA verification failed. Please contact your site administrator.',
		];
		$result = $this->form_submit->recaptcha_error_message('g-recaptcha', $api_response);
		$this->assertEquals($expected, $result, 'Failed asserting for g-recaptcha error.');

		// Test case 3: hcaptcha
		$api_response = [ 'error-codes' => [ 'invalid-input-secret' ] ];
		$expected = [
			'log_message' => 'hCaptcha: Your secret key is invalid or malformed. <br> Error Code: invalid-input-secret',
			'message'     => 'hCaptcha verification failed. Please contact your site administrator.',
		];
		$result = $this->form_submit->recaptcha_error_message('hcaptcha', $api_response);
		$this->assertEquals($expected, $result, 'Failed asserting for hcaptcha error.');

		// Test case 4: cf-turnstile
		$api_response = [ 'error-codes' => [ 'timeout-or-duplicate' ] ];
		$expected = [
			'log_message' => 'Cloudflare Turnstile: The response parameter (token) has already been validated before. This means that the token was issued five minutes ago and is no longer valid, or it was already redeemed. <br> Error Code: timeout-or-duplicate',
			'message'     => 'Cloudflare Turnstile verification failed. Please contact your site administrator.',
		];
		$result = $this->form_submit->recaptcha_error_message('cf-turnstile', $api_response);
		$this->assertEquals($expected, $result, 'Failed asserting for cf-turnstile error.');

		// Test case 5: Unknown captcha type
		$api_response = [ 'error-codes' => [ 'missing-input-response' ] ];
		$expected = [
			'log_message' => 'Unknown Captcha: Invalid captcha type. <br> Error Code: missing-input-response',
			'message'     => 'Unknown Captcha verification failed. Please contact your site administrator.',
		];
		$result = $this->form_submit->recaptcha_error_message('unknown-captcha', $api_response);
		$this->assertEquals($expected, $result, 'Failed asserting for unknown captcha type.');
	}

	/**
	 * Test process_form_fields method.
	 */
	public function test_process_form_fields() {

		// Test case 1: Valid sureforms fields with -lbl-
		$form_data = [
			'text-lbl-field-name' => 'John Doe',
			'email-lbl-field-email' => 'john@example.com'
		];
		$expected = [
			'text-lbl-field-name' => 'John Doe',
			'email-lbl-field-email' => 'john@example.com'
		];
		$result = $this->call_private_method($this->form_submit, 'process_form_fields', [$form_data]);
		$this->assertEquals($expected, $result);

		// Test case 2: Form data without -lbl- fields (should be filtered out)
		$form_data = [
			'form-id' => '123',
			'nonce' => 'test_nonce',
			'regular_field' => 'value'
		];
		$result = $this->call_private_method($this->form_submit, 'process_form_fields', [$form_data]);
		$this->assertEquals([], $result);

		// Test case 3: Array values (like file uploads)
		$form_data = [
			'upload-lbl-field-files' => ['file1.jpg', 'file2.pdf']
		];
		$expected = [
			'upload-lbl-field-files' => ['file1.jpg', 'file2.pdf']
		];
		$result = $this->call_private_method($this->form_submit, 'process_form_fields', [$form_data]);
		$this->assertEquals($expected, $result);

		// Test case 4: HTML special characters sanitization
		$form_data = [
			'text-lbl-field-content' => '<script>alert("xss")</script>'
		];
		$expected = [
			'text-lbl-field-content' => '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;'
		];
		$result = $this->call_private_method($this->form_submit, 'process_form_fields', [$form_data]);
		$this->assertEquals($expected, $result);
	}

	/**
	 * Test validate_turnstile_token with empty secret key.
	 */
	public function test_validate_turnstile_token_empty_secret_key() {
		$result = Form_Submit::validate_turnstile_token( '', 'some-response', '127.0.0.1' );
		$this->assertIsArray( $result );
		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'secret key is invalid', $result['error'] );
	}

	/**
	 * Test validate_turnstile_token with non-string secret key.
	 */
	public function test_validate_turnstile_token_non_string_secret() {
		$result = Form_Submit::validate_turnstile_token( 123, 'some-response', '127.0.0.1' );
		$this->assertIsArray( $result );
		$this->assertFalse( $result['success'] );
	}

	/**
	 * Test validate_turnstile_token with empty response.
	 */
	public function test_validate_turnstile_token_empty_response() {
		$result = Form_Submit::validate_turnstile_token( 'valid-secret', '', '127.0.0.1' );
		$this->assertIsArray( $result );
		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'response is missing', $result['error'] );
	}

	/**
	 * Test validate_hcaptcha_token with empty secret key.
	 */
	public function test_validate_hcaptcha_token_empty_secret_key() {
		$result = Form_Submit::validate_hcaptcha_token( '', 'some-response', '127.0.0.1' );
		$this->assertIsArray( $result );
		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'secret key is invalid', $result['error'] );
	}

	/**
	 * Test validate_hcaptcha_token with non-string secret key.
	 */
	public function test_validate_hcaptcha_token_non_string_secret() {
		$result = Form_Submit::validate_hcaptcha_token( 456, 'some-response', '127.0.0.1' );
		$this->assertIsArray( $result );
		$this->assertFalse( $result['success'] );
	}

	/**
	 * Test validate_hcaptcha_token with empty response.
	 */
	public function test_validate_hcaptcha_token_empty_response() {
		$result = Form_Submit::validate_hcaptcha_token( 'valid-secret', '', '127.0.0.1' );
		$this->assertIsArray( $result );
		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'response is missing', $result['error'] );
	}

	/**
	 * Test validate_hcaptcha_token with false response.
	 */
	public function test_validate_hcaptcha_token_false_response() {
		$result = Form_Submit::validate_hcaptcha_token( 'valid-secret', false, '127.0.0.1' );
		$this->assertIsArray( $result );
		$this->assertFalse( $result['success'] );
	}

	/**
	 * Test validate_turnstile_token with false response.
	 */
	public function test_validate_turnstile_token_false_response() {
		$result = Form_Submit::validate_turnstile_token( 'valid-secret', false, '127.0.0.1' );
		$this->assertIsArray( $result );
		$this->assertFalse( $result['success'] );
	}

	/**
	 * Test recaptcha_error_message with multiple error codes returns first.
	 */
	public function test_recaptcha_error_message_multiple_error_codes() {
		$api_response = [ 'error-codes' => [ 'bad-request', 'timeout-or-duplicate' ] ];
		$result = $this->form_submit->recaptcha_error_message( 'g-recaptcha', $api_response );
		$this->assertArrayHasKey( 'log_message', $result );
		$this->assertStringContainsString( 'bad-request', $result['log_message'] );
	}

	/**
	 * Test recaptcha_error_message with empty error-codes array.
	 */
	public function test_recaptcha_error_message_empty_error_codes_array() {
		$api_response = [ 'error-codes' => [] ];
		$result = $this->form_submit->recaptcha_error_message( 'g-recaptcha', $api_response );
		$this->assertArrayHasKey( 'detail_message', $result );
		$this->assertStringContainsString( 'No error code provided', $result['detail_message'] );
	}

	/**
	 * Test recaptcha_error_message with non-array error-codes.
	 */
	public function test_recaptcha_error_message_non_array_error_codes() {
		$api_response = [ 'error-codes' => 'string-value' ];
		$result = $this->form_submit->recaptcha_error_message( 'g-recaptcha', $api_response );
		$this->assertArrayHasKey( 'detail_message', $result );
		$this->assertStringContainsString( 'No error code provided', $result['detail_message'] );
	}

	/**
	 * Test process_form_fields with empty array.
	 */
	public function test_process_form_fields_empty_array() {
		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ [] ] );
		$this->assertIsArray( $result );
		$this->assertEmpty( $result );
	}

	/**
	 * An array field holding nested arrays keeps its scalar items, encoded, and
	 * drops the nested ones instead of failing the submission.
	 */
	public function test_process_form_fields_drops_nested_array_items() {
		$form_data = [
			'srfm-upload-abc123-lbl-files' => [ 'a b.jpg', [ 'nested' ], 'c.pdf' ],
			'srfm-text-def456-lbl-name'    => [ [ 'x' => [ 'y' ] ] ],
		];

		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );

		$this->assertSame( [ 0 => 'a%20b.jpg', 2 => 'c.pdf' ], $result['srfm-upload-abc123-lbl-files'] );
		$this->assertSame( [], $result['srfm-text-def456-lbl-name'] );
	}

	/**
	 * A value a srfm_process_field_value callback marked processed is stored as
	 * returned, even when empty (e.g. a repeater with no valid rows).
	 */
	public function test_process_form_fields_keeps_empty_processed_value() {
		$callback = static function ( $value, $args ) {
			if ( 'srfm-repeater' !== $args['field_block_name'] ) {
				return $value;
			}
			return [
				'value'        => [],
				'is_processed' => true,
			];
		};
		add_filter( 'srfm_process_field_value', $callback, 10, 2 );

		$form_data = [
			// The scalar item would survive the generic array fallback, so [] proves the processed value was kept.
			'srfm-repeater-abc123-lbl-rows' => [
				'__INDEX__' => [ 'srfm-input-x' => 'template' ],
				'stray',
			],
		];

		try {
			$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );
		} finally {
			remove_filter( 'srfm_process_field_value', $callback, 10 );
		}

		$this->assertSame( [], $result['srfm-repeater-abc123-lbl-rows'] );
	}

	/**
	 * A submitted value shaped like a processed result is not one: no callback
	 * produced it, so it is encoded like any other array value.
	 */
	public function test_process_form_fields_ignores_submitted_processed_shape() {
		$form_data = [
			'srfm-text-abc123-lbl-name' => [
				'is_processed' => '1',
				'value'        => '<b>x</b>',
			],
		];

		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );

		$this->assertSame(
			[
				'is_processed' => '1',
				'value'        => '%3Cb%3Ex%3C%2Fb%3E',
			],
			$result['srfm-text-abc123-lbl-name']
		);
	}

	/**
	 * Test process_form_fields with mixed valid and invalid keys.
	 */
	public function test_process_form_fields_mixed_keys() {
		$form_data = [
			'text-lbl-field-name' => 'John',
			'form-id'             => '123',
			'email-lbl-field-email' => 'test@test.com',
			'nonce'               => 'abc',
		];
		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );
		$this->assertCount( 2, $result );
	}

	/**
	 * Test prepare_submission_data with basic fields.
	 */
	public function test_prepare_submission_data_basic() {
		$submission_data = [
			'srfm-text-abc123-lbl-first-name' => 'John Doe',
		];
		$result = $this->form_submit->prepare_submission_data( $submission_data );
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'name', $result );
		$this->assertEquals( 'John Doe', $result['name'] );
	}

	/**
	 * Test prepare_submission_data with upload field arrays.
	 */
	public function test_prepare_submission_data_upload_field() {
		$submission_data = [
			'srfm-upload-abc123-lbl-upload-resume' => [ 'https://example.com/file1.pdf', 'https://example.com/file2.pdf' ],
		];
		$result = $this->form_submit->prepare_submission_data( $submission_data );
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'resume', $result );
		$this->assertStringContainsString( ',', $result['resume'] );
	}

	/**
	 * Test prepare_submission_data with empty submission data.
	 */
	public function test_prepare_submission_data_empty() {
		$result = $this->form_submit->prepare_submission_data( [] );
		$this->assertIsArray( $result );
		$this->assertEmpty( $result );
	}

	/**
	 * Test prepare_submission_data properly decodes rawurlencode'd upload URLs.
	 */
	public function test_prepare_submission_data_upload_field_decodes_encoded_urls() {
		$submission_data = [
			'srfm-upload-abc123-lbl-upload-resume' => [
				rawurlencode( 'https://example.com/uploads/my file.pdf' ),
				rawurlencode( 'https://example.com/uploads/doc (2).pdf' ),
			],
		];
		$result = $this->form_submit->prepare_submission_data( $submission_data );
		$this->assertArrayHasKey( 'resume', $result );
		$this->assertSame( 'https://example.com/uploads/my file.pdf, https://example.com/uploads/doc (2).pdf', $result['resume'] );
	}

	/**
	 * Values that take too long to sanitize.
	 */
	public static function costly_values(): array {
		$percent = str_repeat( '%0', 30000 ) . str_repeat( 'd', 30000 );
		$tags    = str_repeat( '<div>', 18000 ) . str_repeat( '</b>', 18000 );
		return [
			'url field'       => [ [ 'srfm-url-x-lbl-y' => $percent ] ],
			'text field'      => [ [ 'srfm-input-x-lbl-y' => $percent ] ],
			'unknown key'     => [ [ 'anything' => str_repeat( '<script>', 11250 ) ] ],
			'textarea'        => [ [ 'srfm-textarea-x-lbl-y' => $tags ] ],
			'one tag, spaces' => [ [ 'srfm-textarea-x-lbl-y' => '<a' . str_repeat( ' ', 100000 ) . '/x>' ] ],
			'one tag, slash'  => [ [ 'srfm-textarea-x-lbl-y' => '<a href="' . str_repeat( '\\', 100000 ) . 'x0">' ] ],
			'comment, slash'  => [ [ 'srfm-textarea-x-lbl-y' => '<!--><a title="' . str_repeat( '&lt;', 1400 ) . str_repeat( '\\', 1400 ) . '"> x-->' ] ],
			'many attributes' => [ [ 'srfm-textarea-x-lbl-y' => '<a' . str_repeat( ' a', 200000 ) . '>' ] ],
			'block strings'   => [ [ 'srfm-textarea-x-lbl-y' => '<!-- wp:a {"a":[' . str_repeat( '"x",', 500000 ) . '"x"]} /-->' ] ],
			'repeater row'    => [ [ 'srfm-repeater-x-lbl-y' => [ [ 'srfm-url-x-lbl-y' => $percent ] ] ] ],
			'many small ones' => [ array_fill( 0, 100, str_repeat( '%0', 1000 ) ) ],
		];
	}

	/**
	 * Large answers a real visitor can send.
	 */
	public static function large_normal_values(): array {
		$base64 = 'data:image/png;base64,' . str_repeat( 'iVBORw0K', 340000 ); // 2.7 MB, a 2 MB image.
		$rich   = str_repeat( '<p>A <strong>bold</strong> line &amp; a <a href="https://example.com/?a=1&amp;b=2">link</a>.</p>', 1300 );
		return [
			'signature'            => [ [ 'srfm-signature-x-lbl-y' => $base64 ] ],
			'pasted image'         => [ [ 'srfm-textarea-x-lbl-y' => str_repeat( '<p>text</p>', 50 ) . '<img src="' . $base64 . '">' ] ],
			'two images, long'     => [ [ 'srfm-textarea-x-lbl-y' => str_repeat( '<p>A <b>bold</b> &amp; line</p>', 185 ) . str_repeat( '<img src="' . $base64 . '">', 2 ) ] ],
			'html in a text field' => [ [ 'srfm-input-x-lbl-y' => str_repeat( '<p>A <strong>bold</strong> line.</p>', 1700 ) ] ],
			'long rich text'       => [ [ 'srfm-textarea-x-lbl-y' => $rich ] ],
			'long plain text'      => [ [ 'srfm-input-x-lbl-y' => str_repeat( 'A line with 5% & more. ', 2000 ) ] ],
			'pasted server log'    => [ [ 'srfm-textarea-x-lbl-y' => str_repeat( "GET /a?x=1&y=2 200 OK\n", 45000 ) ] ],
			'encoded query string' => [ [ 'srfm-hidden-x-lbl-y' => str_repeat( 'q=%E6%97%A5&', 15000 ) ] ],
			'comment and a path'   => [ [ 'srfm-textarea-x-lbl-y' => '<!--[if mso]--><p>\\\\server\\share</p>' . str_repeat( 'plain text ', 10000 ) ] ],
			'percent-encoded link' => [ [ 'srfm-url-x-lbl-y' => 'https://example.com/' . str_repeat( '%E3%81%82', 900 ) ] ],
		];
	}

	/**
	 * Submit values to a published form and return the error message, or '' when none is given.
	 *
	 * @param array $values Submitted values.
	 */
	private function submit_and_get_error( array $values ): string {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
			]
		);
		update_post_meta( $form_id, '_srfm_captcha_security_type', 'none' );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params( [ 'form-id' => (string) $form_id ] + $values );

		$output = '';
		ob_start();
		try {
			$this->form_submit->handle_form_submission( $request );
		} catch ( \WPDieException $e ) {
			$output = (string) ob_get_contents();
		}
		ob_end_clean();
		wp_delete_post( $form_id, true );

		$data = json_decode( $output, true );
		return $data['data']['message'] ?? '';
	}

	/**
	 * A submission that takes too long to sanitize is refused before it is sanitized.
	 *
	 * @dataProvider costly_values
	 */
	public function test_handle_form_submission_rejects_costly_values( array $values ) {
		$sanitized = 0;
		$count     = static function ( $callbacks ) use ( &$sanitized ) {
			++$sanitized;
			return $callbacks;
		};
		add_filter( 'srfm_field_type_sanitize_functions', $count );
		// Keep a missing limit from running for minutes: the count above still fails the test.
		add_filter( 'srfm_field_type_sanitize_functions', static fn() => array_fill_keys( [ '', 'url', 'input', 'textarea' ], 'strval' ), 99 );

		$message = $this->submit_and_get_error( $values );
		remove_all_filters( 'srfm_field_type_sanitize_functions' );

		$this->assertStringContainsString( 'too long', $message );
		$this->assertSame( 0, $sanitized, 'No value may be sanitized before the limit is checked.' );
	}

	/**
	 * @dataProvider large_normal_values
	 */
	public function test_handle_form_submission_accepts_large_normal_values( array $values ) {
		// Stop right after the field checks: the value itself would be larger than some database servers accept.
		add_filter( 'srfm_form_submit_data', '__return_empty_array' );
		$message = $this->submit_and_get_error( $values );
		remove_filter( 'srfm_form_submit_data', '__return_empty_array' );

		$this->assertSame( 'Form data was not found.', $message );
	}

	/**
	 * A site can raise or lower the limit, and an unusable value keeps the default.
	 */
	public function test_handle_form_submission_limit_is_filterable() {
		$costly = self::costly_values()['textarea'][0];
		$small  = [ 'srfm-input-x-lbl-y' => '<b>' ];
		add_filter( 'srfm_form_submit_data', '__return_empty_array' );
		// The raised limit must not make this test run the slow sanitizers.
		add_filter( 'srfm_field_type_sanitize_functions', static fn() => array_fill_keys( [ '', 'input', 'textarea' ], 'strval' ) );

		$cases = [
			[ PHP_INT_MAX, $costly, 'not found' ],
			[ 0, $small, 'too long' ],
			[ [], $costly, 'too long' ],
			[ [], $small, 'not found' ],
		];
		foreach ( $cases as [ $limit, $values, $expected ] ) {
			$callback = static fn() => $limit;
			add_filter( 'srfm_max_sanitize_cost', $callback );
			$message = $this->submit_and_get_error( $values );
			remove_filter( 'srfm_max_sanitize_cost', $callback );
			$this->assertStringContainsString( $expected, $message );
		}
		remove_all_filters( 'srfm_field_type_sanitize_functions' );
		remove_filter( 'srfm_form_submit_data', '__return_empty_array' );
	}

	/**
	 * Test handle_form_submission rejects when honeypot is enabled but field is missing.
	 */
	public function test_handle_form_submission_rejects_missing_honeypot_when_enabled() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Honeypot Test Form',
			]
		);

		update_post_meta( $form_id, '_srfm_captcha_security_type', 'none' );
		update_option(
			'srfm_security_settings_options',
			[ 'srfm_honeypot' => true ]
		);

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params(
			[
				'form-id' => (string) $form_id,
				// Intentionally omitting srfm-honeypot-field to simulate bot stripping it.
			]
		);

		ob_start();
		try {
			$this->form_submit->handle_form_submission( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );
			$this->assertIsArray( $data );
			$this->assertFalse( $data['success'] );
			$this->assertStringContainsString( 'spam', $data['data']['message'] );

			// Cleanup.
			wp_delete_post( $form_id, true );
			delete_option( 'srfm_security_settings_options' );
			return;
		}
		ob_end_clean();

		// Cleanup.
		wp_delete_post( $form_id, true );
		delete_option( 'srfm_security_settings_options' );
		$this->fail( 'Expected WPDieException was not thrown for missing honeypot field.' );
	}

	/**
	 * Test handle_form_submission allows submission when honeypot is disabled and field is absent.
	 */
	public function test_handle_form_submission_allows_missing_honeypot_when_disabled() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Honeypot Disabled Test Form',
			]
		);

		update_post_meta( $form_id, '_srfm_captcha_security_type', 'none' );
		update_option(
			'srfm_security_settings_options',
			[ 'srfm_honeypot' => false ]
		);

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params(
			[
				'form-id' => (string) $form_id,
				// No honeypot field — should be allowed since honeypot is disabled.
			]
		);

		ob_start();
		try {
			$result = $this->form_submit->handle_form_submission( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );

			// If it dies, it should NOT be the spam message — it could be a captcha or entry processing error.
			if ( is_array( $data ) && isset( $data['data']['message'] ) ) {
				$this->assertStringNotContainsString( 'spam', $data['data']['message'], 'Should not reject as spam when honeypot is disabled.' );
			}

			// Cleanup.
			wp_delete_post( $form_id, true );
			delete_option( 'srfm_security_settings_options' );
			return;
		}
		ob_end_clean();

		// If we reach here, form processed successfully (no die) — that's the
		// expected behavior, and it is worth saying so rather than ending the
		// test having asserted nothing at all.
		$this->assertNotInstanceOf(
			\WP_Error::class,
			$result,
			'A form with honeypot disabled and no honeypot field must not be rejected.'
		);

		wp_delete_post( $form_id, true );
		delete_option( 'srfm_security_settings_options' );
	}

	/**
	 * A siteverify body that does not decode to an array proves nothing, so the
	 * submission must be rejected rather than treated as verified.
	 *
	 * @dataProvider provide_unverifiable_siteverify_bodies
	 *
	 * @param string $security_type  Captcha the form is configured with.
	 * @param string $secret_option  Global settings key holding the secret.
	 * @param string $token_field    Request field carrying the visitor's token.
	 * @param string $body           Raw body Cloudflare/hCaptcha replies with.
	 */
	public function test_handle_form_submission_rejects_unverifiable_captcha_response( $security_type, $secret_option, $token_field, $body ) {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Captcha Test Form',
			]
		);

		update_post_meta( $form_id, '_srfm_captcha_security_type', $security_type );
		update_option( 'srfm_security_settings_options', [ $secret_option => 'secret-key' ] );

		$siteverify = static function () use ( $body ) {
			return [
				'headers'  => [],
				'body'     => $body,
				'response' => [
					'code'    => 200,
					'message' => 'OK',
				],
			];
		};
		add_filter( 'pre_http_request', $siteverify );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params(
			[
				'form-id'               => (string) $form_id,
				'srfm-honeypot-field'   => '',
				$token_field            => 'visitor-token',
			]
		);

		ob_start();
		try {
			$this->form_submit->handle_form_submission( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );

			remove_filter( 'pre_http_request', $siteverify );
			wp_delete_post( $form_id, true );
			delete_option( 'srfm_security_settings_options' );

			$this->assertIsArray( $data );
			$this->assertFalse( $data['success'] );
			$this->assertStringContainsString( 'Captcha validation failed', $data['data']['detail_message'] );
			return;
		}
		ob_end_clean();

		remove_filter( 'pre_http_request', $siteverify );
		wp_delete_post( $form_id, true );
		delete_option( 'srfm_security_settings_options' );
		$this->fail( 'A siteverify response that does not prove success must not be accepted.' );
	}

	/**
	 * The happy path still passes: a success:true response is accepted, so the
	 * stricter guard cannot be satisfied by rejecting everything.
	 */
	public function test_handle_form_submission_accepts_verified_captcha() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Verified Captcha Form',
			]
		);

		update_post_meta( $form_id, '_srfm_captcha_security_type', 'cf-turnstile' );
		update_option( 'srfm_security_settings_options', [ 'srfm_cf_turnstile_secret_key' => 'secret-key' ] );

		$siteverify = static function () {
			return [
				'headers'  => [],
				'body'     => '{"success":true}',
				'response' => [
					'code'    => 200,
					'message' => 'OK',
				],
			];
		};
		add_filter( 'pre_http_request', $siteverify );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params(
			[
				'form-id'               => (string) $form_id,
				'srfm-honeypot-field'   => '',
				'cf-turnstile-response' => 'visitor-token',
			]
		);

		ob_start();
		try {
			$result = $this->form_submit->handle_form_submission( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );

			remove_filter( 'pre_http_request', $siteverify );
			wp_delete_post( $form_id, true );
			delete_option( 'srfm_security_settings_options' );

			// The submission may still stop for unrelated reasons, but never
			// because the captcha was treated as unverified.
			$this->assertIsArray( $data );
			$this->assertArrayNotHasKey( 'detail_message', (array) $data['data'], 'A verified captcha must not be reported as a captcha failure.' );
			return;
		}
		ob_end_clean();

		remove_filter( 'pre_http_request', $siteverify );
		wp_delete_post( $form_id, true );
		delete_option( 'srfm_security_settings_options' );

		$this->assertNotInstanceOf( \WP_Error::class, $result, 'A verified captcha must let the submission through.' );
	}

	/**
	 * Bodies that decode to something other than a success:true array.
	 *
	 * @return array<string,array<string>>
	 */
	public function provide_unverifiable_siteverify_bodies() {
		return [
			'turnstile empty body'    => [ 'cf-turnstile', 'srfm_cf_turnstile_secret_key', 'cf-turnstile-response', '' ],
			'turnstile malformed'     => [ 'cf-turnstile', 'srfm_cf_turnstile_secret_key', 'cf-turnstile-response', '<html>503</html>' ],
			'turnstile no success'    => [ 'cf-turnstile', 'srfm_cf_turnstile_secret_key', 'cf-turnstile-response', '{"error-codes":[]}' ],
			'turnstile success null'  => [ 'cf-turnstile', 'srfm_cf_turnstile_secret_key', 'cf-turnstile-response', '{"success":null}' ],
			'hcaptcha empty body'     => [ 'hcaptcha', 'srfm_hcaptcha_secret_key', 'h-captcha-response', '' ],
			'hcaptcha malformed'      => [ 'hcaptcha', 'srfm_hcaptcha_secret_key', 'h-captcha-response', '<html>503</html>' ],
			'hcaptcha no success'     => [ 'hcaptcha', 'srfm_hcaptcha_secret_key', 'h-captcha-response', '{"error-codes":[]}' ],
		];
	}

	/**
	 * Submit a Google reCAPTCHA form whose siteverify call returns $body.
	 *
	 * @param string $version          Form's reCAPTCHA variant (v2-checkbox, v3-reCAPTCHA, ...).
	 * @param string $body             Raw siteverify response body.
	 * @param bool   $honeypot_present Whether the request carries an empty honeypot field.
	 * @param array  $extra_options    Additional global security settings to store.
	 * @return bool True when the submission was rejected as a captcha failure.
	 */
	private function recaptcha_submission_rejected( $version, $body, $honeypot_present, $extra_options = [] ) {
		$secret_keys = [
			'v2-checkbox'  => 'srfm_v2_checkbox_secret_key',
			'v2-invisible' => 'srfm_v2_invisible_secret_key',
			'v3-reCAPTCHA' => 'srfm_v3_secret_key',
		];

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'reCAPTCHA Test Form',
			]
		);
		update_post_meta( $form_id, '_srfm_captcha_security_type', 'g-recaptcha' );
		update_post_meta( $form_id, '_srfm_form_recaptcha', $version );
		update_option(
			'srfm_security_settings_options',
			array_merge(
				[
					$secret_keys[ $version ] => 'secret-key',
					'srfm_honeypot'          => false,
				],
				$extra_options
			)
		);

		$verified   = false;
		$siteverify = static function () use ( $body, &$verified ) {
			$verified = true;
			return [
				'headers'  => [],
				'body'     => $body,
				'response' => [
					'code'    => 200,
					'message' => 'OK',
				],
			];
		};
		add_filter( 'pre_http_request', $siteverify );

		$params = [
			'form-id'              => (string) $form_id,
			'g-recaptcha-response' => 'visitor-token',
		];
		if ( $honeypot_present ) {
			$params['srfm-honeypot-field'] = '';
		}
		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params( $params );

		$rejected = false;
		ob_start();
		try {
			$this->form_submit->handle_form_submission( $request );
			ob_end_clean();
		} catch ( \WPDieException $e ) {
			$data = json_decode( (string) ob_get_clean(), true );
			// Entry processing may still stop for unrelated reasons; only a
			// captcha error response counts: recaptcha_error_message() alone sets
			// detail_message (no provider code) or log_message (with one).
			$rejected = is_array( $data ) && ( isset( $data['data']['detail_message'] ) || isset( $data['data']['log_message'] ) );

			$this->last_captcha_response = is_array( $data ) ? $data : null;
		}

		remove_filter( 'pre_http_request', $siteverify );
		wp_delete_post( $form_id, true );
		delete_option( 'srfm_security_settings_options' );

		// Every verdict must come from the captcha gate, not an earlier exit.
		$this->assertTrue( $verified, 'The submission never reached reCAPTCHA siteverify.' );

		return $rejected;
	}

	/**
	 * A v3 token is only a pass when Google scored it at or above the threshold.
	 *
	 * @dataProvider provide_recaptcha_verdicts
	 *
	 * @param string $version       Form's reCAPTCHA variant.
	 * @param string $body          Raw siteverify response body.
	 * @param bool   $want_rejected Expected verdict.
	 */
	public function test_handle_form_submission_recaptcha_verdict( $version, $body, $want_rejected ) {
		foreach ( [ true, false ] as $honeypot_present ) {
			$this->assertSame(
				$want_rejected,
				$this->recaptcha_submission_rejected( $version, $body, $honeypot_present ),
				sprintf( '%s with honeypot %s', $body, $honeypot_present ? 'present' : 'absent' )
			);
		}
	}

	/**
	 * Siteverify bodies and whether each must be rejected.
	 *
	 * @return array<string,array<mixed>>
	 */
	public function provide_recaptcha_verdicts() {
		return [
			'v3 score 0.0'          => [ 'v3-reCAPTCHA', '{"success":true,"score":0.0,"action":"submit"}', true ],
			'v3 score 0.4'          => [ 'v3-reCAPTCHA', '{"success":true,"score":0.4}', true ],
			'v3 score missing'      => [ 'v3-reCAPTCHA', '{"success":true}', true ],
			'v3 score null'         => [ 'v3-reCAPTCHA', '{"success":true,"score":null}', true ],
			'v3 score non-numeric'  => [ 'v3-reCAPTCHA', '{"success":true,"score":"high"}', true ],
			'v3 score array'        => [ 'v3-reCAPTCHA', '{"success":true,"score":[0.9]}', true ],
			'v3 high score failed'  => [ 'v3-reCAPTCHA', '{"success":false,"score":0.9}', true ],
			'v3 malformed body'     => [ 'v3-reCAPTCHA', '<html>503</html>', true ],
			'v3 score 0.5'          => [ 'v3-reCAPTCHA', '{"success":true,"score":0.5}', false ],
			'v3 score 0.9'          => [ 'v3-reCAPTCHA', '{"success":true,"score":0.9,"action":"submit"}', false ],
			'v2 checkbox no score'  => [ 'v2-checkbox', '{"success":true}', false ],
			'v2 invisible no score' => [ 'v2-invisible', '{"success":true}', false ],
			'v2 checkbox failed'    => [ 'v2-checkbox', '{"success":false}', true ],
			'v2 checkbox malformed' => [ 'v2-checkbox', '<html>503</html>', true ],
		];
	}

	/**
	 * A v3 rejection for a low score is reported with its own reason code, while a
	 * rejection Google explains keeps Google's code.
	 */
	public function test_handle_form_submission_recaptcha_v3_low_score_reason_code() {
		$this->assertTrue( $this->recaptcha_submission_rejected( 'v3-reCAPTCHA', '{"success":true,"score":0.1}', true ) );
		$this->assertSame( [ 'score-threshold-not-met' ], $this->last_captcha_response['data']['api_response']['error-codes'] );
		$this->assertStringContainsString( 'The reCAPTCHA v3 score was below the accepted threshold.', $this->last_captcha_response['data']['log_message'] );
		$this->assertStringContainsString( 'Error Code: score-threshold-not-met', $this->last_captcha_response['data']['log_message'] );

		$this->assertTrue( $this->recaptcha_submission_rejected( 'v3-reCAPTCHA', '{"success":false,"error-codes":["timeout-or-duplicate"]}', true ) );
		$this->assertSame( [ 'timeout-or-duplicate' ], $this->last_captcha_response['data']['api_response']['error-codes'] );

		$this->assertTrue( $this->recaptcha_submission_rejected( 'v2-checkbox', '{"success":false}', true ) );
		$this->assertArrayNotHasKey( 'error-codes', $this->last_captcha_response['data']['api_response'] );
	}

	/**
	 * The v3 threshold is filterable per form; a bad filter return keeps the default.
	 */
	public function test_handle_form_submission_recaptcha_v3_threshold_filter() {
		$strict = static function () {
			return 0.95;
		};
		add_filter( 'srfm_recaptcha_v3_score_threshold', $strict );
		$this->assertTrue( $this->recaptcha_submission_rejected( 'v3-reCAPTCHA', '{"success":true,"score":0.9}', true ) );
		remove_filter( 'srfm_recaptcha_v3_score_threshold', $strict );

		$garbage = static function () {
			return 'not-a-number';
		};
		add_filter( 'srfm_recaptcha_v3_score_threshold', $garbage );
		$this->assertTrue( $this->recaptcha_submission_rejected( 'v3-reCAPTCHA', '{"success":true,"score":0.1}', true ) );
		remove_filter( 'srfm_recaptcha_v3_score_threshold', $garbage );
	}

	/**
	 * The v3 threshold saved in global settings decides the verdict, in both
	 * acceptance branches; an unusable stored value falls back to 0.5.
	 *
	 * @dataProvider provide_stored_v3_thresholds
	 *
	 * @param mixed  $stored        Stored srfm_v3_score_threshold value.
	 * @param string $body          Raw siteverify response body.
	 * @param bool   $want_rejected Expected verdict.
	 */
	public function test_handle_form_submission_recaptcha_v3_stored_threshold( $stored, $body, $want_rejected ) {
		foreach ( [ true, false ] as $honeypot_present ) {
			$this->assertSame(
				$want_rejected,
				$this->recaptcha_submission_rejected( 'v3-reCAPTCHA', $body, $honeypot_present, [ 'srfm_v3_score_threshold' => $stored ] ),
				sprintf( 'threshold %s, %s, honeypot %s', var_export( $stored, true ), $body, $honeypot_present ? 'present' : 'absent' )
			);
		}
	}

	/**
	 * Stored thresholds, siteverify bodies and whether each must be rejected.
	 *
	 * @return array<string,array<mixed>>
	 */
	public function provide_stored_v3_thresholds() {
		return [
			'lowered 0.3 accepts 0.4'      => [ 0.3, '{"success":true,"score":0.4}', false ],
			'lowered 0.3 rejects 0.2'      => [ 0.3, '{"success":true,"score":0.2}', true ],
			'raised 0.9 rejects 0.8'       => [ 0.9, '{"success":true,"score":0.8}', true ],
			'raised 0.9 accepts 0.9'       => [ 0.9, '{"success":true,"score":0.9}', false ],
			'numeric string 0.7'           => [ '0.7', '{"success":true,"score":0.6}', true ],
			'non-numeric falls back 0.5'   => [ 'abc', '{"success":true,"score":0.4}', true ],
			'empty string falls back 0.5'  => [ '', '{"success":true,"score":0.4}', true ],
			'array falls back 0.5'         => [ [ 0.1 ], '{"success":true,"score":0.4}', true ],
			'above 1 clamps to 1'          => [ 5, '{"success":true,"score":0.9}', true ],
			'below 0 clamps to 0'          => [ -1, '{"success":true,"score":0.0}', false ],
		];
	}

	/**
	 * The filter receives the stored threshold as its default and still wins.
	 */
	public function test_handle_form_submission_recaptcha_v3_filter_overrides_stored_threshold() {
		$seen   = null;
		$strict = static function ( $threshold ) use ( &$seen ) {
			$seen = $threshold;
			return 0.95;
		};
		add_filter( 'srfm_recaptcha_v3_score_threshold', $strict );
		$rejected = $this->recaptcha_submission_rejected( 'v3-reCAPTCHA', '{"success":true,"score":0.9}', true, [ 'srfm_v3_score_threshold' => 0.3 ] );
		remove_filter( 'srfm_recaptcha_v3_score_threshold', $strict );

		$this->assertTrue( $rejected );
		$this->assertSame( 0.3, $seen );
	}

	/**
	 * A filter return that is not a finite number falls back to the stored threshold.
	 *
	 * @dataProvider provide_unusable_filter_thresholds
	 *
	 * @param mixed $returned Value the filter returns.
	 */
	public function test_handle_form_submission_recaptcha_v3_unusable_filter_uses_stored_threshold( $returned ) {
		$filter = static function () use ( $returned ) {
			return $returned;
		};
		add_filter( 'srfm_recaptcha_v3_score_threshold', $filter );
		$accepts_0_4 = ! $this->recaptcha_submission_rejected( 'v3-reCAPTCHA', '{"success":true,"score":0.4}', true, [ 'srfm_v3_score_threshold' => 0.3 ] );
		$rejects_0_2 = $this->recaptcha_submission_rejected( 'v3-reCAPTCHA', '{"success":true,"score":0.2}', true, [ 'srfm_v3_score_threshold' => 0.3 ] );
		remove_filter( 'srfm_recaptcha_v3_score_threshold', $filter );

		$this->assertTrue( $accepts_0_4, 'Score 0.4 must pass the stored 0.3.' );
		$this->assertTrue( $rejects_0_2, 'Score 0.2 must fail the stored 0.3.' );
	}

	/**
	 * Filter returns that are not a finite number.
	 *
	 * @return array<string,array<mixed>>
	 */
	public function provide_unusable_filter_thresholds() {
		return [
			'non-numeric' => [ 'not-a-number' ],
			'null'        => [ null ],
			'nan'         => [ NAN ],
			'infinity'    => [ INF ],
		];
	}

	/**
	 * A form set to Google reCAPTCHA whose stored version has a site key but no usable
	 * secret renders the widget yet cannot verify it, so it is rejected before
	 * siteverify and before any entry, with the honeypot field present, absent, or
	 * filled.
	 *
	 * @dataProvider provide_recaptcha_missing_secret_configs
	 *
	 * @param mixed $version Stored _srfm_form_recaptcha value.
	 * @param mixed $options Stored srfm_security_settings_options value, or null to leave it unset.
	 */
	public function test_handle_form_submission_recaptcha_missing_secret_rejected( $version, $options ) {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'reCAPTCHA Missing Secret Form',
			]
		);
		update_post_meta( $form_id, '_srfm_captcha_security_type', 'g-recaptcha' );
		update_post_meta( $form_id, '_srfm_form_recaptcha', $version );
		if ( null !== $options ) {
			update_option( 'srfm_security_settings_options', $options );
		}

		$verified   = false;
		$siteverify = static function () use ( &$verified ) {
			$verified = true;
			return new \WP_Error( 'http_request_failed', 'blocked in test' );
		};
		add_filter( 'pre_http_request', $siteverify );

		$entries_before = EntriesTable::get_total_entries_by_status( 'all', $form_id );

		foreach ( [ 'present' => '', 'absent' => null, 'filled' => 'bot' ] as $label => $honeypot ) {
			$params = [
				'form-id'              => (string) $form_id,
				'g-recaptcha-response' => 'visitor-token',
			];
			if ( null !== $honeypot ) {
				$params['srfm-honeypot-field'] = $honeypot;
			}
			$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
			$request->set_body_params( $params );

			$data = null;
			ob_start();
			try {
				$this->form_submit->handle_form_submission( $request );
				ob_end_clean();
			} catch ( \WPDieException $e ) {
				$data = json_decode( (string) ob_get_clean(), true );
			}

			$this->assertIsArray( $data, "Honeypot {$label}: the submission must be stopped." );
			$this->assertFalse( $data['success'] );
			$this->assertSame( [ 'secret-not-configured' ], $data['data']['api_response']['error-codes'] ?? null, "Honeypot {$label}: must be rejected as an unconfigured reCAPTCHA." );
		}

		remove_filter( 'pre_http_request', $siteverify );

		$this->assertFalse( $verified, 'A missing secret must not reach siteverify.' );
		$this->assertSame( $entries_before, EntriesTable::get_total_entries_by_status( 'all', $form_id ), 'No entry may be stored.' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Stored reCAPTCHA configurations that leave no secret for the form's version.
	 *
	 * @return array<string,array<mixed>>
	 */
	public function provide_recaptcha_missing_secret_configs() {
		return [
			'v2 checkbox, empty secret'       => [ 'v2-checkbox', [ 'srfm_v2_checkbox_site_key' => 'site-key', 'srfm_v2_checkbox_secret_key' => '' ] ],
			'v2 checkbox, secret unset'       => [ 'v2-checkbox', [ 'srfm_v2_checkbox_site_key' => 'site-key' ] ],
			'v2 invisible, empty secret'      => [ 'v2-invisible', [ 'srfm_v2_invisible_site_key' => 'site-key', 'srfm_v2_invisible_secret_key' => '' ] ],
			'v3, empty secret'                => [ 'v3-reCAPTCHA', [ 'srfm_v3_site_key' => 'site-key', 'srfm_v3_secret_key' => '' ] ],
			'v3, whitespace secret'           => [ 'v3-reCAPTCHA', [ 'srfm_v3_site_key' => 'site-key', 'srfm_v3_secret_key' => '   ' ] ],
			'v3, array secret'                => [ 'v3-reCAPTCHA', [ 'srfm_v3_site_key' => 'site-key', 'srfm_v3_secret_key' => [ 'secret-key' ] ] ],
			'v3, only another version secret' => [ 'v3-reCAPTCHA', [ 'srfm_v3_site_key' => 'site-key', 'srfm_v2_checkbox_secret_key' => 'secret-key' ] ],
		];
	}

	/**
	 * A form set to Google reCAPTCHA with neither key saved for its stored version shows
	 * no widget, so there is nothing a visitor could complete. The submission is not
	 * refused; it is accepted without a CAPTCHA check, as it was before reCAPTCHA keys
	 * were required, and the form is recorded for the admin notice.
	 *
	 * @dataProvider provide_recaptcha_unconfigured_configs
	 *
	 * @param mixed $version Stored _srfm_form_recaptcha value.
	 * @param mixed $options Stored srfm_security_settings_options value, or null to leave it unset.
	 */
	public function test_handle_form_submission_recaptcha_without_keys_is_accepted_and_flagged( $version, $options ) {
		delete_option( 'srfm_recaptcha_unprotected_forms' );
		$form_id = wp_insert_post(
			[
				'post_type'    => 'sureforms_form',
				'post_status'  => 'publish',
				'post_title'   => 'reCAPTCHA Without Keys Form',
				'post_content' => '<!-- wp:srfm/input {"block_id":"a1b2c3d4","slug":"name","label":"Name"} /-->',
			]
		);
		update_post_meta( $form_id, '_srfm_captcha_security_type', 'g-recaptcha' );
		update_post_meta( $form_id, '_srfm_form_recaptcha', $version );
		if ( null === $options ) {
			delete_option( 'srfm_security_settings_options' );
		} else {
			update_option( 'srfm_security_settings_options', $options );
		}

		$verified   = false;
		$siteverify = static function () use ( &$verified ) {
			$verified = true;
			return new \WP_Error( 'http_request_failed', 'blocked in test' );
		};
		add_filter( 'pre_http_request', $siteverify );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params(
			[
				'form-id'             => (string) $form_id,
				'srfm-honeypot-field' => '',
			]
		);

		$data = null;
		ob_start();
		try {
			$this->form_submit->handle_form_submission( $request );
			ob_end_clean();
		} catch ( \WPDieException $e ) {
			$data = json_decode( (string) ob_get_clean(), true );
		}

		remove_filter( 'pre_http_request', $siteverify );

		$this->assertArrayNotHasKey( 'api_response', is_array( $data ) && is_array( $data['data'] ?? null ) ? $data['data'] : [], 'A form with no reCAPTCHA keys must not get a captcha error.' );
		$this->assertFalse( $verified, 'There is no secret to verify against.' );
		$this->assertSame( [ $form_id ], get_option( 'srfm_recaptcha_unprotected_forms' ), 'The form is recorded for the admin notice.' );

		delete_option( 'srfm_recaptcha_unprotected_forms' );
		delete_option( 'srfm_security_settings_options' );
		wp_delete_post( $form_id, true );
	}

	/**
	 * Stored reCAPTCHA configurations with neither key for the form's version.
	 *
	 * @return array<string,array<mixed>>
	 */
	public function provide_recaptcha_unconfigured_configs() {
		$secrets_only = [
			'srfm_v2_checkbox_secret_key'  => 'secret-key',
			'srfm_v2_invisible_secret_key' => 'secret-key',
			'srfm_v3_secret_key'           => 'secret-key',
		];

		return [
			'v2 checkbox, option unset'         => [ 'v2-checkbox', null ],
			'v2 checkbox, option not array'     => [ 'v2-checkbox', 'garbage' ],
			'v2 checkbox, both keys empty'      => [ 'v2-checkbox', [ 'srfm_v2_checkbox_site_key' => '', 'srfm_v2_checkbox_secret_key' => '' ] ],
			'v3, whitespace site key, no secret' => [ 'v3-reCAPTCHA', [ 'srfm_v3_site_key' => '  ' ] ],
			'version empty'                     => [ '', $secrets_only ],
			'version unknown'                   => [ 'v4', $secrets_only ],
		];
	}

	/**
	 * The admin notice names a recorded form only while it is still set to reCAPTCHA
	 * without keys, only to users who manage options, and forgets fixed forms.
	 */
	public function test_recaptcha_unprotected_notice() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Contact <b>Us</b>',
			]
		);
		update_post_meta( $form_id, '_srfm_captcha_security_type', 'g-recaptcha' );
		update_post_meta( $form_id, '_srfm_form_recaptcha', 'v2-checkbox' );
		delete_option( 'srfm_security_settings_options' );
		update_option( 'srfm_recaptcha_unprotected_forms', [ $form_id ] );

		$render = function () {
			ob_start();
			$this->form_submit->recaptcha_unprotected_notice();
			return (string) ob_get_clean();
		};

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertSame( '', $render(), 'Only users who manage options see it.' );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$html = $render();
		$this->assertStringContainsString( 'Contact &lt;b&gt;Us&lt;/b&gt;', $html, 'The form is named, escaped.' );
		$this->assertStringContainsString( 'tab=security-settings', $html );

		// Keys saved for the form's version: the notice goes away and the record is cleared.
		update_option( 'srfm_security_settings_options', [ 'srfm_v2_checkbox_site_key' => 'site-key', 'srfm_v2_checkbox_secret_key' => 'secret-key' ] );
		$this->assertSame( '', $render() );
		$this->assertFalse( get_option( 'srfm_recaptcha_unprotected_forms' ) );

		wp_set_current_user( 0 );
		delete_option( 'srfm_security_settings_options' );
		wp_delete_post( $form_id, true );
	}

	/**
	 * Forms that do not use Google reCAPTCHA are not affected by the missing-secret
	 * guard, even with no reCAPTCHA secret saved anywhere.
	 */
	public function test_handle_form_submission_recaptcha_missing_secret_ignores_other_providers() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'No Captcha Form',
			]
		);
		update_post_meta( $form_id, '_srfm_captcha_security_type', 'none' );
		update_post_meta( $form_id, '_srfm_form_recaptcha', 'v2-checkbox' );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params(
			[
				'form-id'             => (string) $form_id,
				'srfm-honeypot-field' => '',
			]
		);

		$data = null;
		ob_start();
		try {
			$this->form_submit->handle_form_submission( $request );
			ob_end_clean();
		} catch ( \WPDieException $e ) {
			$data = json_decode( (string) ob_get_clean(), true );
		}

		wp_delete_post( $form_id, true );

		$this->assertArrayNotHasKey( 'api_response', is_array( $data ) ? (array) $data['data'] : [], 'A form without reCAPTCHA must not get a captcha error.' );
	}

	/**
	 * Test parse_email_notification_template returns expected structure.
	 */
	public function test_parse_email_notification_template() {
		$submission_data = [
			'srfm-text-abc123-lbl-first-name' => 'John Doe',
		];
		$item = [
			'email_to'   => 'admin@example.com',
			'subject'    => 'New Submission',
			'email_body' => '<p>Hello World</p>',
		];

		$result = Form_Submit::parse_email_notification_template( $submission_data, $item );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'to', $result );
		$this->assertArrayHasKey( 'subject', $result );
		$this->assertArrayHasKey( 'message', $result );
		$this->assertArrayHasKey( 'headers', $result );
		$this->assertEquals( 'admin@example.com', $result['to'] );
		$this->assertEquals( 'New Submission', $result['subject'] );
		$this->assertStringContainsString( 'Hello World', $result['message'] );
		$this->assertStringContainsString( 'Content-Type: text/html', $result['headers'] );
	}

	/**
	 * A custom smart tag that reads the request context ($form_data) resolves
	 * the same way in every recipient field as it does in the subject.
	 */
	public function test_parse_email_notification_template_passes_form_data_to_recipient_tags() {
		$this->add_page_email_tag();

		$result = Form_Submit::parse_email_notification_template(
			[],
			[
				'email_to'       => '{acf_email}',
				'subject'        => 'To {acf_email}',
				'email_body'     => 'Body',
				'email_reply_to' => '{acf_email}',
				'email_cc'       => '{acf_email}',
				'email_bcc'      => '{acf_email}',
				'from_email'     => '{acf_email}',
			],
			[ '_wp_http_referer' => '/consultant-a/' ]
		);

		$this->remove_page_email_tag();

		$this->assertSame( 'To consultant@example.com', $result['subject'] );
		$this->assertSame( 'consultant@example.com', $result['to'] );
		$this->assertStringContainsString( "Reply-To: consultant@example.com\r\n", $result['headers'] );
		$this->assertStringContainsString( "Cc: consultant@example.com\r\n", $result['headers'] );
		$this->assertStringContainsString( "Bcc: consultant@example.com\r\n", $result['headers'] );
		$this->assertStringContainsString( '<consultant@example.com>', $result['headers'] );
	}

	/**
	 * A recipient tag resolving to something that is not an address is still
	 * dropped from the Reply-To / Cc / Bcc headers.
	 */
	public function test_parse_email_notification_template_drops_invalid_resolved_recipient() {
		$tag = static function ( $parsed, $context ) {
			return '{bad_email}' === $context['tag'] && ! empty( $context['form_data'] ) ? 'not-an-email' : $parsed;
		};
		$list = static function ( $tags ) {
			return $tags + [ '{bad_email}' => 'Bad Email' ];
		};
		add_filter( 'srfm_smart_tag_list', $list );
		add_filter( 'srfm_parse_smart_tags', $tag, 10, 2 );

		$result = Form_Submit::parse_email_notification_template(
			[],
			[
				'email_to'   => 'admin@example.com',
				'subject'    => 'S',
				'email_body' => 'B',
				'email_cc'   => '{bad_email}, cc@example.com',
				'email_bcc'  => '{bad_email}',
			],
			[ 'form-id' => '1' ]
		);

		remove_filter( 'srfm_parse_smart_tags', $tag, 10 );
		remove_filter( 'srfm_smart_tag_list', $list );

		$this->assertStringNotContainsString( 'not-an-email', $result['headers'] );
		$this->assertStringContainsString( "Cc: cc@example.com\r\n", $result['headers'] );
	}

	/**
	 * The From address resolves smart tags with the same request context as
	 * the rest of the notification.
	 */
	public function test_add_from_data_in_header() {
		$this->add_page_email_tag();
		$method = new \ReflectionMethod( Form_Submit::class, 'add_from_data_in_header' );
		$method->setAccessible( true );

		$header = $method->invoke(
			null,
			[],
			[
				'from_name'  => 'Site',
				'from_email' => '{acf_email}',
			],
			\SRFM\Inc\Smart_Tags::get_instance(),
			[ '_wp_http_referer' => '/consultant-a/' ]
		);

		$this->remove_page_email_tag();

		$this->assertSame( "From: Site <consultant@example.com>\r\n", $header );
	}

	/**
	 * A From address whose smart tag resolves to something that is not an email
	 * falls back to admin_email, as an invalid typed From address does.
	 */
	public function test_add_from_data_in_header_falls_back_to_admin_email_for_invalid_resolved_tag() {
		$this->add_page_email_tag();
		$method = new \ReflectionMethod( Form_Submit::class, 'add_from_data_in_header' );
		$method->setAccessible( true );

		$header = $method->invoke(
			null,
			[],
			[
				'from_name'  => 'Site',
				'from_email' => '{acf_email}',
			],
			\SRFM\Inc\Smart_Tags::get_instance(),
			[ '_wp_http_referer' => '/another-page/' ]
		);

		$this->remove_page_email_tag();

		$this->assertSame( 'From: Site <' . get_option( 'admin_email' ) . ">\r\n", $header );
	}

	/**
	 * A From Name resolved from a textarea {form:} tag stays a single header
	 * line: the submitter's line breaks never start a header of their own once
	 * wp_mail() splits the header string on "\n".
	 */
	public function test_add_from_data_in_header_keeps_textarea_from_name_on_one_line() {
		$result = Form_Submit::parse_email_notification_template(
			[ 'srfm-textarea-lbl-TWVzc2FnZQ-message' => htmlspecialchars( "Hello\r\nBcc: bcc@example.test, x\nFrom: Other\x0B" ) ],
			[
				'email_to'   => 'admin@example.com',
				'subject'    => 'S',
				'email_body' => 'B',
				'from_name'  => '{form:message}',
				'from_email' => 'site@example.com',
			],
			[ 'form-id' => '1' ]
		);

		// Split the way wp_mail() does before it reads each header name.
		$names = [];
		foreach ( explode( "\n", str_replace( "\r\n", "\n", $result['headers'] ) ) as $line ) {
			if ( '' !== trim( $line ) ) {
				$names[] = strtolower( trim( strtok( $line, ':' ) ) );
			}
		}

		$this->assertSame( [ 'x-mailer', 'content-type', 'from' ], $names );
		$this->assertStringContainsString( "From: Hello Bcc: bcc@example.test, x From: Other <site@example.com>\r\n", $result['headers'] );
	}

	/**
	 * Callbacks registered by add_page_email_tag().
	 *
	 * @var array<string,callable>
	 */
	private $page_email_tag = [];

	/**
	 * Register a custom {acf_email} smart tag, the way a site adds one through
	 * srfm_smart_tag_list + srfm_parse_smart_tags, that (like a per-page ACF
	 * lookup) can only resolve from the request context passed as $form_data.
	 */
	private function add_page_email_tag() {
		$this->page_email_tag = [
			'srfm_smart_tag_list'   => static function ( $tags ) {
				return $tags + [ '{acf_email}' => 'ACF Email' ];
			},
			'srfm_parse_smart_tags' => static function ( $parsed, $context ) {
				if ( '{acf_email}' !== $context['tag'] ) {
					return $parsed;
				}
				$referer = is_array( $context['form_data'] ) ? ( $context['form_data']['_wp_http_referer'] ?? '' ) : '';
				return '/consultant-a/' === $referer ? 'consultant@example.com' : '';
			},
		];
		add_filter( 'srfm_smart_tag_list', $this->page_email_tag['srfm_smart_tag_list'] );
		add_filter( 'srfm_parse_smart_tags', $this->page_email_tag['srfm_parse_smart_tags'], 10, 2 );
	}

	/**
	 * Remove the callbacks added by add_page_email_tag().
	 */
	private function remove_page_email_tag() {
		remove_filter( 'srfm_smart_tag_list', $this->page_email_tag['srfm_smart_tag_list'] );
		remove_filter( 'srfm_parse_smart_tags', $this->page_email_tag['srfm_parse_smart_tags'], 10 );
	}

	/**
	 * Test submit_form_permissions_check rejects request with missing token.
	 */
	public function test_submit_form_permissions_check_rejects_missing_token() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Token Test Form',
			]
		);

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params( [ 'form-id' => (string) $form_id ] );

		$result = $this->form_submit->submit_form_permissions_check( $request );
		$this->assertInstanceOf( \WP_Error::class, $result, 'Missing token should return WP_Error.' );
		$this->assertSame( 'srfm_token_invalid', $result->get_error_code() );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Test submit_form_permissions_check rejects request with invalid token.
	 */
	public function test_submit_form_permissions_check_rejects_invalid_token() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Token Test Form',
			]
		);

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params( [ 'form-id' => (string) $form_id ] );
		$request->set_header( 'X-WP-Submit-Token', 'invalid-token-value' );

		$result = $this->form_submit->submit_form_permissions_check( $request );
		$this->assertInstanceOf( \WP_Error::class, $result, 'Invalid token should return WP_Error.' );
		$this->assertSame( 'srfm_token_invalid', $result->get_error_code() );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Test submit_form_permissions_check accepts a valid HMAC token.
	 */
	public function test_submit_form_permissions_check_accepts_valid_token() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Token Test Form',
			]
		);

		$token   = \SRFM\Inc\Submit_Token::generate( $form_id );
		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params( [ 'form-id' => (string) $form_id ] );
		$request->set_header( 'X-WP-Submit-Token', $token );

		$result = $this->form_submit->submit_form_permissions_check( $request );
		$this->assertTrue( $result, 'Valid HMAC token should pass permissions check.' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Test submit_form_permissions_check rejects token for wrong form.
	 */
	public function test_submit_form_permissions_check_rejects_wrong_form_token() {
		$form_id_a = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Form A',
			]
		);
		$form_id_b = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Form B',
			]
		);

		// Generate token for form A but submit to form B.
		$token   = \SRFM\Inc\Submit_Token::generate( $form_id_a );
		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params( [ 'form-id' => (string) $form_id_b ] );
		$request->set_header( 'X-WP-Submit-Token', $token );

		$result = $this->form_submit->submit_form_permissions_check( $request );
		$this->assertInstanceOf( \WP_Error::class, $result, 'Token for form A should not work for form B.' );

		wp_delete_post( $form_id_a, true );
		wp_delete_post( $form_id_b, true );
	}

	/**
	 * A token minted while a form was published is refused once the form leaves
	 * `publish`, with an "unavailable" error instead of the refresh-and-retry one:
	 * refreshing cannot help, and only a holder of a genuine token for this form
	 * reaches this branch.
	 *
	 * @dataProvider unpublished_status_provider
	 *
	 * @param string $status Status the form is moved to after the token is minted.
	 */
	public function test_submit_form_permissions_check_rejects_unpublished_form( $status ) {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Unpublished Form',
			]
		);

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$request->set_body_params( [ 'form-id' => (string) $form_id ] );
		$request->set_header( 'X-WP-Submit-Token', \SRFM\Inc\Submit_Token::generate( $form_id ) );

		$this->assertTrue( $this->form_submit->submit_form_permissions_check( $request ), 'Precondition: published form accepts the token.' );

		if ( 'trash' === $status ) {
			wp_trash_post( $form_id );
		} else {
			$future = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
			wp_update_post(
				[
					'ID'            => $form_id,
					'post_status'   => $status,
					'post_date'     => 'future' === $status ? $future : '',
					'post_date_gmt' => 'future' === $status ? $future : '',
				]
			);
		}
		$this->assertSame( $status, get_post_status( $form_id ), 'Precondition: status change applied.' );

		$result = $this->form_submit->submit_form_permissions_check( $request );
		$this->assertInstanceOf( \WP_Error::class, $result, "A {$status} form must not accept submissions." );
		$this->assertSame( 'srfm_form_unavailable', $result->get_error_code() );
		$this->assertSame( 'This form is currently unavailable.', $result->get_error_message() );
		$this->assertSame( 403, $result->get_error_data()['status'] );

		// Without a genuine token the response stays the generic one, so the
		// endpoint does not report a form's publication status to arbitrary callers.
		$forged = new \WP_REST_Request( 'POST', '/sureforms/v1/submit-form' );
		$forged->set_body_params( [ 'form-id' => (string) $form_id ] );
		$forged->set_header( 'X-WP-Submit-Token', str_repeat( 'a', 64 ) );
		$this->assertSame( 'srfm_token_invalid', $this->form_submit->submit_form_permissions_check( $forged )->get_error_code() );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Statuses that take a form offline.
	 *
	 * @return array<string, array<string>>
	 */
	public function unpublished_status_provider() {
		return [
			'draft'   => [ 'draft' ],
			'pending' => [ 'pending' ],
			'private' => [ 'private' ],
			'future'  => [ 'future' ],
			'trash'   => [ 'trash' ],
		];
	}

	/**
	 * Test register_custom_endpoint registers the submit-form REST route.
	 */
	public function test_register_custom_endpoint() {
		do_action( 'rest_api_init' );
		$routes = rest_get_server()->get_routes();
		$found  = false;
		foreach ( array_keys( $routes ) as $route ) {
			if ( strpos( $route, 'sureforms/v1/submit-form' ) !== false ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'The submit-form REST endpoint should be registered.' );
	}

	/**
	 * Test register_custom_endpoint no longer registers the refresh-nonces route.
	 */
	public function test_register_custom_endpoint_no_refresh_nonces() {
		do_action( 'rest_api_init' );
		$routes = rest_get_server()->get_routes();
		$found  = false;
		foreach ( array_keys( $routes ) as $route ) {
			if ( strpos( $route, 'sureforms/v1/refresh-nonces' ) !== false ) {
				$found = true;
				break;
			}
		}
		$this->assertFalse( $found, 'The refresh-nonces REST endpoint should no longer be registered.' );
	}

	/**
	 * permissions_check() returns true for a capable user and a WP_Error otherwise.
	 *
	 * It is a REST permission_callback, so the denial has to carry the 401/403
	 * status - returning a bare false would surrender that.
	 */
	public function test_permissions_check() {
		$previous_user = get_current_user_id();

		wp_set_current_user( 0 );
		$denied = $this->form_submit->permissions_check();
		$this->assertInstanceOf( \WP_Error::class, $denied );
		$this->assertSame( 'rest_forbidden', $denied->get_error_code() );
		$this->assertSame( rest_authorization_required_code(), $denied->get_error_data()['status'] );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertTrue( $this->form_submit->permissions_check() );

		wp_set_current_user( $previous_user );
	}

	/**
	 * Test handle_form_entry is callable.
	 */
	public function test_handle_form_entry() {
		$this->assertTrue( method_exists( $this->form_submit, 'handle_form_entry' ) );
	}

	/**
	 * The submission path restores a checkbox the browser never posted.
	 *
	 * The unit tests for backfill_unsubmitted_fields() prove the function works; this
	 * one proves it runs. Without it the only coverage would stay green with the call
	 * deleted from handle_form_entry(), which is where the field actually goes missing.
	 *
	 * The data is captured from srfm_before_fields_processing, the first filter after
	 * the back-fill, so the assertion does not depend on entry storage or email.
	 */
	public function test_handle_form_entry_restores_an_unticked_checkbox() {
		$form_id = wp_insert_post(
			[
				'post_type'    => 'sureforms_form',
				'post_status'  => 'publish',
				'post_title'   => 'Consent Form',
				'post_content' => '<!-- wp:srfm/checkbox {"block_id":"cb123456","slug":"seasonal-offers","label":"Seasonal offers"} /-->',
			]
		);

		$captured = null;
		$capture  = static function ( $data ) use ( &$captured ) {
			$captured = $data;
			return $data;
		};
		add_filter( 'srfm_before_fields_processing', $capture );

		ob_start();
		try {
			$this->form_submit->handle_form_entry( [ 'form-id' => (string) $form_id ] );
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// The handler terminates the request once it is done; the filter has
			// already run by then.
		}
		ob_end_clean();

		remove_filter( 'srfm_before_fields_processing', $capture );

		$key = 'srfm-checkbox-cb123456-lbl-' . Helper::encode( 'Seasonal offers' ) . '-seasonal-offers';

		$this->assertIsArray( $captured, 'the submission reached field processing' );
		$this->assertArrayHasKey( $key, $captured, 'an unticked checkbox must still reach the entry' );
		$this->assertSame( '', $captured[ $key ] );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Test send_email is callable.
	 */
	public function test_send_email() {
		$this->assertTrue( method_exists( Form_Submit::class, 'send_email' ) );
	}

	/**
	 * A notification getting through clears the notification fault.
	 *
	 * Nothing else retired that category. Client_Logger::clear_category() had one
	 * caller, reset_fault_streak(), hardcoded to 'submission', and the notice is
	 * deliberately not dismissible -- so a site that had fixed its SMTP kept an
	 * undismissable banner on every admin page until somebody opened a support
	 * ticket. wp_mail() is short-circuited rather than actually sent, because the
	 * assertion is about what a success does, not about delivery.
	 */
	public function test_send_email_clears_the_notification_fault_on_success() {
		delete_option( Client_Logger::FAILURES_OPTION );

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Notification Recovery',
				'post_status' => 'publish',
			]
		);

		// Recorded against this form: clearing is scoped to the form the fault
		// belongs to, because the counter is per category and the notice names a
		// form.
		Client_Logger::record_failure( 'notification', $form_id, 'Notification Recovery' );

		$this->assertArrayHasKey(
			'notification',
			Client_Logger::get_open_failures(),
			'Precondition: the fault is standing before the send.'
		);

		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'     => 1,
					'status' => true,
				],
			]
		);

		// Fixed, valid message, so the test does not depend on the template
		// parser; and a short-circuited wp_mail(), so nothing is actually sent.
		$parsed = static function () {
			return [
				'to'      => 'owner@example.com',
				'subject' => 'New entry',
				'message' => 'An entry arrived.',
				'headers' => [],
			];
		};
		$sent   = static function () {
			return true;
		};

		add_filter( 'srfm_email_notification', $parsed, 99 );
		add_filter( 'pre_wp_mail', $sent, 99 );

		Form_Submit::send_email( $form_id, [] );

		remove_filter( 'pre_wp_mail', $sent, 99 );
		remove_filter( 'srfm_email_notification', $parsed, 99 );

		$this->assertArrayNotHasKey(
			'notification',
			Client_Logger::get_open_failures(),
			'A notification that sent must retire the notification fault.'
		);

		wp_delete_post( $form_id, true );
		delete_option( Client_Logger::FAILURES_OPTION );
	}

	/**
	 * A different form's notification succeeding must not clear the fault.
	 *
	 * send_email() runs on the public submit path and the counter is per category
	 * rather than per form, so without the scoping an anonymous submission of a
	 * working form retires a standing fault on a broken one -- repeatable once per
	 * admin page load, by anyone. The notice names a form, so this is visible.
	 */
	public function test_send_email_does_not_clear_another_forms_notification_fault() {
		delete_option( Client_Logger::FAILURES_OPTION );

		$broken  = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Broken Form',
				'post_status' => 'publish',
			]
		);
		$working = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Working Form',
				'post_status' => 'publish',
			]
		);

		Client_Logger::record_failure( 'notification', $broken, 'Broken Form' );

		update_post_meta(
			$working,
			'_srfm_email_notification',
			[
				[
					'id'     => 1,
					'status' => true,
				],
			]
		);

		$parsed = static function () {
			return [
				'to'      => 'owner@example.com',
				'subject' => 'New entry',
				'message' => 'An entry arrived.',
				'headers' => [],
			];
		};
		$sent   = static function () {
			return true;
		};

		add_filter( 'srfm_email_notification', $parsed, 99 );
		add_filter( 'pre_wp_mail', $sent, 99 );

		Form_Submit::send_email( $working, [] );

		remove_filter( 'pre_wp_mail', $sent, 99 );
		remove_filter( 'srfm_email_notification', $parsed, 99 );

		$this->assertArrayHasKey(
			'notification',
			Client_Logger::get_open_failures(),
			"A working form's success must not retire another form's fault."
		);

		wp_delete_post( $broken, true );
		wp_delete_post( $working, true );
		delete_option( Client_Logger::FAILURES_OPTION );
	}

	/**
	 * The email notification log written during a submission reaches the stored entry.
	 *
	 * send_email() runs after Entries::add() so {entry_id} resolves, and records its
	 * log on the in-memory Entries instance. handle_form_entry() must persist that
	 * log to the entry it just created, exactly once.
	 */
	public function test_handle_form_entry_persists_the_email_notification_log() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Entry Log Form',
				'post_status' => 'publish',
			]
		);

		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'     => 1,
					'status' => true,
				],
			]
		);

		$parsed = static function () {
			return [
				'to'      => 'owner@example.com',
				'subject' => 'New entry',
				'message' => 'An entry arrived.',
				'headers' => [],
			];
		};
		$sent   = static function () {
			return true;
		};

		add_filter( 'srfm_email_notification', $parsed, 99 );
		add_filter( 'pre_wp_mail', $sent, 99 );

		// The instance is a per-request singleton; start from a clean request.
		EntriesTable::get_instance()->reset_logs();

		$response = $this->form_submit->handle_form_entry( [ 'form-id' => (string) $form_id ] );

		remove_filter( 'pre_wp_mail', $sent, 99 );
		remove_filter( 'srfm_email_notification', $parsed, 99 );

		$this->assertTrue( $response['success'] );

		$entry_id = Helper::get_integer_value( $response['data']['submission_id'] );
		$logs     = Helper::get_array_value( EntriesTable::get( $entry_id )['logs'] );
		$email    = array_values(
			array_filter(
				$logs,
				static function ( $log ) {
					return 'Email notification passed to the sending server' === $log['title'];
				}
			)
		);

		$this->assertCount( 1, $email, 'The notification log must be stored on the entry exactly once.' );
		$this->assertSame( [ 'Email notification recipient: owner@example.com' ], $email[0]['messages'] );

		EntriesTable::delete( $entry_id );
		wp_delete_post( $form_id, true );
	}

	/**
	 * srfm_submission_accepted fires with the stored entry id, before any mail is sent.
	 *
	 * Listeners use it to stop follow-up work for an unfinished copy of the form, so it
	 * must not wait behind a slow mail transport, and it must carry the non-field keys the
	 * client sent with the submission.
	 */
	public function test_handle_form_entry_fires_submission_accepted_before_mail() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Accepted Hook Form',
				'post_status' => 'publish',
			]
		);
		update_post_meta( $form_id, '_srfm_email_notification', [ [ 'id' => 1, 'status' => true ] ] );

		$calls   = [];
		$mailed  = false;
		$listen  = static function ( $entry_id, $hook_form_id, $form_data ) use ( &$calls, &$mailed ) {
			$calls[] = [ $entry_id, $hook_form_id, $form_data, $mailed ];
		};
		$parsed  = static function () {
			return [
				'to'      => 'owner@example.com',
				'subject' => 'New entry',
				'message' => 'An entry arrived.',
				'headers' => [],
			];
		};
		$sending = static function () use ( &$mailed ) {
			$mailed = true;
			return true;
		};

		add_action( 'srfm_submission_accepted', $listen, 10, 3 );
		add_filter( 'srfm_email_notification', $parsed, 99 );
		add_filter( 'pre_wp_mail', $sending, 99 );

		$response = $this->form_submit->handle_form_entry(
			[
				'form-id'                 => (string) $form_id,
				'srfm_partial_session_id' => 'abc-123',
			]
		);

		remove_filter( 'pre_wp_mail', $sending, 99 );
		remove_filter( 'srfm_email_notification', $parsed, 99 );
		remove_action( 'srfm_submission_accepted', $listen, 10 );

		$entry_id = Helper::get_integer_value( $response['data']['submission_id'] );

		$this->assertTrue( $mailed, 'The notification must still be sent.' );
		$this->assertCount( 1, $calls );
		$this->assertSame( $entry_id, $calls[0][0] );
		$this->assertSame( $form_id, $calls[0][1] );
		$this->assertSame( 'abc-123', $calls[0][2]['srfm_partial_session_id'] );
		$this->assertFalse( $calls[0][3], 'The hook must fire before mail is handed to the transport.' );

		EntriesTable::delete( $entry_id );
		wp_delete_post( $form_id, true );
	}

	/**
	 * A submission accepted without storing an entry still fires the hook, with entry id 0.
	 *
	 * Otherwise a completed no-store form would look unfinished to every listener.
	 */
	public function test_handle_form_entry_fires_submission_accepted_when_not_stored() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'No Store Form',
				'post_status' => 'publish',
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_compliance',
			[
				[
					'gdpr'                 => true,
					'do_not_store_entries' => true,
				],
			]
		);

		$calls  = [];
		$listen = static function ( $entry_id, $hook_form_id ) use ( &$calls ) {
			$calls[] = [ $entry_id, $hook_form_id ];
		};
		add_action( 'srfm_submission_accepted', $listen, 10, 2 );

		$response = $this->form_submit->handle_form_entry( [ 'form-id' => (string) $form_id ] );

		remove_action( 'srfm_submission_accepted', $listen, 10 );

		$this->assertTrue( $response['success'] );
		$this->assertSame( [ [ 0, $form_id ] ], $calls );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Without a stored entry, srfm_after_submission_process gets no field that
	 * srfm_before_prepare_submission_data removed, the same as the stored path.
	 *
	 * The filter stands in for Pro's password strip. Fields it keeps reach the
	 * listeners unchanged, along with the non-field keys and form_id.
	 */
	public function test_handle_form_entry_no_entry_dispatch_drops_fields_removed_by_processing() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'No Store Registration',
				'post_status' => 'publish',
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_compliance',
			[
				[
					'gdpr'                 => true,
					'do_not_store_entries' => true,
				],
			]
		);

		$name_key    = 'srfm-input-11112222-lbl-TmFtZQ-name';
		$pass_key    = 'srfm-password-33334444-lbl-UGFzc3dvcmQ-password';
		$confirm_key = 'srfm-password-confirm-33334444-lbl-Q29uZmlybSBQYXNzd29yZA';

		$strip = static function ( $submission_data ) {
			foreach ( array_keys( $submission_data ) as $key ) {
				if ( 0 === strpos( (string) $key, 'srfm-password' ) ) {
					unset( $submission_data[ $key ] );
				}
			}
			return $submission_data;
		};
		add_filter( 'srfm_before_prepare_submission_data', $strip );

		$dispatched = null;
		$listen     = static function ( $data ) use ( &$dispatched ) {
			$dispatched = $data;
		};
		add_action( 'srfm_after_submission_process', $listen, 1 );

		try {
			$response = $this->form_submit->handle_form_entry(
				[
					'form-id'    => (string) $form_id,
					$name_key    => 'Dummy Name',
					$pass_key    => 'DummyPw#9',
					$confirm_key => 'DummyPw#9',
				]
			);
		} finally {
			remove_filter( 'srfm_before_prepare_submission_data', $strip );
			remove_action( 'srfm_after_submission_process', $listen, 1 );
			wp_delete_post( $form_id, true );
		}

		$this->assertTrue( $response['success'] );
		$this->assertIsArray( $dispatched );
		$this->assertArrayNotHasKey( $pass_key, $dispatched );
		$this->assertArrayNotHasKey( $confirm_key, $dispatched );
		$this->assertSame( 'Dummy Name', $dispatched[ $name_key ] );
		$this->assertSame( (string) $form_id, $dispatched['form-id'] );
		$this->assertSame( $form_id, $dispatched['form_id'] );
	}

	/**
	 * srfm_submission_accepted gets no field that srfm_before_prepare_submission_data
	 * removed, whether or not the entry is stored. Non-field keys still reach it.
	 */
	public function test_handle_form_entry_submission_accepted_drops_fields_removed_by_processing() {
		$name_key = 'srfm-input-11112222-lbl-TmFtZQ-name';
		$pass_key = 'srfm-password-33334444-lbl-UGFzc3dvcmQ-password';

		$strip = static function ( $submission_data ) {
			foreach ( array_keys( $submission_data ) as $key ) {
				if ( 0 === strpos( (string) $key, 'srfm-password' ) ) {
					unset( $submission_data[ $key ] );
				}
			}
			return $submission_data;
		};
		add_filter( 'srfm_before_prepare_submission_data', $strip );

		$accepted = null;
		$listen   = static function ( $entry_id, $form_id, $data ) use ( &$accepted ) {
			$accepted = $data;
		};
		add_action( 'srfm_submission_accepted', $listen, 1, 3 );

		try {
			foreach ( [ 'no-store' => false, 'stored' => true ] as $path => $stored ) {
				$accepted = null;
				$form_id  = wp_insert_post(
					[
						'post_type'   => 'sureforms_form',
						'post_title'  => 'Accepted ' . $path,
						'post_status' => 'publish',
					]
				);
				if ( ! $stored ) {
					update_post_meta(
						$form_id,
						'_srfm_compliance',
						[
							[
								'gdpr'                 => true,
								'do_not_store_entries' => true,
							],
						]
					);
				}

				$this->form_submit->handle_form_entry(
					[
						'form-id'                 => (string) $form_id,
						'srfm_partial_session_id' => 'session-1',
						$name_key                 => 'Dummy Name',
						$pass_key                 => 'DummyPw#9',
					]
				);
				wp_delete_post( $form_id, true );

				$this->assertIsArray( $accepted, $path );
				$this->assertArrayNotHasKey( $pass_key, $accepted, $path );
				$this->assertSame( 'Dummy Name', $accepted[ $name_key ], $path );
				$this->assertSame( 'session-1', $accepted['srfm_partial_session_id'], $path );
			}
		} finally {
			remove_filter( 'srfm_before_prepare_submission_data', $strip );
			remove_action( 'srfm_submission_accepted', $listen, 1 );
		}
	}

	/**
	 * One recipient succeeding while another fails is still a failure.
	 *
	 * This is the case the flag is hoisted out of the loop for, and the one
	 * nothing covered: with the clear inside the loop, the succeeding recipient
	 * would retire a fault the failing one had just recorded. Two notifications on
	 * one form, the first delivering and the second not.
	 */
	public function test_send_email_keeps_the_notification_fault_on_a_mixed_loop() {
		delete_option( Client_Logger::FAILURES_OPTION );

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Mixed Notifications',
				'post_status' => 'publish',
			]
		);

		Client_Logger::record_failure( 'notification', $form_id, 'Mixed Notifications' );

		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'     => 1,
					'status' => true,
				],
				[
					'id'     => 2,
					'status' => true,
				],
			]
		);

		$calls  = 0;
		$parsed = static function () use ( &$calls ) {
			$calls++;

			return [
				'to'      => 'owner@example.com',
				'subject' => 'New entry',
				'message' => 'An entry arrived.',
				'headers' => [],
			];
		};

		// Only the first send is accepted. With no raw mail() fallback, a false
		// from wp_mail() is the failure in every environment.
		$sent = static function () use ( &$calls ) {
			return 1 === $calls;
		};

		add_filter( 'srfm_email_notification', $parsed, 99 );
		add_filter( 'pre_wp_mail', $sent, 99 );

		Form_Submit::send_email( $form_id, [] );

		remove_filter( 'pre_wp_mail', $sent, 99 );
		remove_filter( 'srfm_email_notification', $parsed, 99 );

		$this->assertSame( 2, $calls, 'Both notifications must have been attempted.' );
		$this->assertArrayHasKey(
			'notification',
			Client_Logger::get_open_failures(),
			'One recipient failing leaves the fault standing, however many succeeded.'
		);

		wp_delete_post( $form_id, true );
		delete_option( Client_Logger::FAILURES_OPTION );
	}

	/**
	 * A notification still failing leaves the fault standing.
	 *
	 * The mirror of the test above, and the reason the flag is read after the loop
	 * rather than inside it: one recipient succeeding while another fails is still
	 * a failure, and clearing on the success would erase the report.
	 *
	 * wp_mail() is short-circuited to false. There is no raw mail() fallback
	 * behind it any more, so that is the failure on every machine.
	 */
	public function test_send_email_keeps_the_notification_fault_on_failure() {
		delete_option( Client_Logger::FAILURES_OPTION );
		Client_Logger::record_failure( 'notification', 0, 'Contact Form' );

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Notification Still Broken',
				'post_status' => 'publish',
			]
		);

		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'     => 1,
					'status' => true,
				],
			]
		);

		$parsed = static function () {
			return [
				'to'      => 'owner@example.com',
				'subject' => 'New entry',
				'message' => 'An entry arrived.',
				'headers' => [],
			];
		};
		$failed = static function () {
			return false;
		};

		add_filter( 'srfm_email_notification', $parsed, 99 );
		add_filter( 'pre_wp_mail', $failed, 99 );

		Form_Submit::send_email( $form_id, [] );

		remove_filter( 'pre_wp_mail', $failed, 99 );
		remove_filter( 'srfm_email_notification', $parsed, 99 );

		$this->assertArrayHasKey(
			'notification',
			Client_Logger::get_open_failures(),
			'A notification that did not send must leave the fault standing.'
		);

		wp_delete_post( $form_id, true );
		delete_option( Client_Logger::FAILURES_OPTION );
	}

	/**
	 * Run send_email() for a fresh form with one active notification.
	 *
	 * @param callable $pre_wp_mail pre_wp_mail callback deciding the outcome.
	 * @return array{form_id:int,response:array<mixed>,logs:array<mixed>}
	 */
	private function send_one_notification( $pre_wp_mail, $to = 'owner@example.com', $form_id = 0, $email_to = 'owner@example.com', $submission_data = [] ) {
		$keep    = $form_id > 0;
		$form_id = $keep ? $form_id : wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Delivery Form',
				'post_status' => 'publish',
			]
		);

		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'       => 1,
					'status'   => true,
					'email_to' => $email_to,
				],
			]
		);

		$parsed = static function () use ( $to ) {
			return [
				'to'      => $to,
				'subject' => 'New entry',
				'message' => 'An entry arrived.',
				'headers' => [],
			];
		};

		add_filter( 'srfm_email_notification', $parsed, 99 );
		add_filter( 'pre_wp_mail', $pre_wp_mail, 99, 2 );

		EntriesTable::get_instance()->reset_logs();
		$response = Form_Submit::send_email( $form_id, $submission_data );
		$logs     = EntriesTable::get_instance()->get_logs();

		remove_filter( 'pre_wp_mail', $pre_wp_mail, 99 );
		remove_filter( 'srfm_email_notification', $parsed, 99 );
		if ( ! $keep ) {
			wp_delete_post( $form_id, true );
		}

		return [
			'form_id'  => $form_id,
			'response' => $response,
			'logs'     => $logs,
		];
	}

	/**
	 * Every message on the notification log, flattened.
	 *
	 * @param array<mixed> $logs Entry logs.
	 * @return string
	 */
	private function notification_log_text( $logs ) {
		$text = '';
		foreach ( $logs as $log ) {
			$text .= implode( ' ', Helper::get_array_value( $log['messages'] ?? [] ) ) . ' ';
		}
		return $text;
	}

	/**
	 * Reset the email-delivery state these tests touch.
	 */
	private function reset_email_delivery_state() {
		remove_all_filters( 'pre_option_active_plugins' );
		remove_all_filters( 'srfm_allow_php_mail_fallback' );
		delete_option( Email_Delivery_Status::OUTCOMES_OPTION );
		delete_option( Client_Logger::FAILURES_OPTION );
		Email_Delivery_Status::reset();
	}

	/**
	 * A rejected notification is recorded as the site's email state, and raw
	 * mail() is not tried unless the owner opts in.
	 */
	public function test_send_email_does_not_fall_back_to_php_mail_by_default() {
		$this->reset_email_delivery_state();
		add_filter(
			'pre_option_active_plugins',
			static function () {
				return [];
			}
		);

		$asked = 0;
		add_filter(
			'srfm_allow_php_mail_fallback',
			static function ( $allow ) use ( &$asked ) {
				$asked++;
				return $allow;
			}
		);

		$result   = $this->send_one_notification( '__return_false' );
		$outcomes = Email_Delivery_Status::get_outcomes();

		$this->assertSame( 1, $asked, 'With no mail plugin, the opt-in filter is consulted.' );
		$this->assertFalse( $result['response']['success'] );
		$this->assertSame( 'failure', $outcomes['last_result'] );
		$this->assertSame( $result['form_id'], $outcomes['last_failure_form_id'] );
		$this->assertSame( 'php_mail_failed', $outcomes['last_failure_reason'] );
		$this->assertStringContainsString( 'No SMTP plugin detected', $this->notification_log_text( $result['logs'] ) );

		$this->reset_email_delivery_state();
	}

	/**
	 * With a mail plugin active, raw mail() would bypass its routing and logs --
	 * and SureMail, which retries a rejected email itself, would send it twice.
	 * The opt-in is not even consulted.
	 */
	public function test_php_mail_fallback_is_never_consulted_with_a_mail_plugin() {
		$this->reset_email_delivery_state();
		add_filter(
			'pre_option_active_plugins',
			static function () {
				return [ 'suremails/suremails.php' ];
			}
		);

		$asked = 0;
		add_filter(
			'srfm_allow_php_mail_fallback',
			static function () use ( &$asked ) {
				$asked++;
				return true;
			}
		);

		$result = $this->send_one_notification( '__return_false' );

		$this->assertSame( 0, $asked );
		$this->assertFalse( $result['response']['success'] );
		$this->assertSame( 'suremail_rejected', Email_Delivery_Status::get_outcomes()['last_failure_reason'] );
		$this->assertStringContainsString( 'SureMail did not accept this email', $this->notification_log_text( $result['logs'] ) );

		$this->reset_email_delivery_state();
	}

	/**
	 * The mailer's own error, reported through wp_mail_failed, is what the log
	 * records -- not "unknown reason". The listener is scoped to the one send.
	 */
	public function test_send_email_records_the_mailers_own_reason() {
		$this->reset_email_delivery_state();
		add_filter(
			'pre_option_active_plugins',
			static function () {
				return [ 'wp-mail-smtp/wp_mail_smtp.php' ];
			}
		);

		$listeners_before = has_action( 'wp_mail_failed' ) ? count( $GLOBALS['wp_filter']['wp_mail_failed']->callbacks, COUNT_RECURSIVE ) : 0;

		$result = $this->send_one_notification(
			static function () {
				do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'SMTP Error: Could not authenticate.' ) );
				return false;
			}
		);

		$listeners_after = has_action( 'wp_mail_failed' ) ? count( $GLOBALS['wp_filter']['wp_mail_failed']->callbacks, COUNT_RECURSIVE ) : 0;

		$this->assertStringContainsString( 'Could not authenticate', $this->notification_log_text( $result['logs'] ) );
		$this->assertSame( 'mailer_error', Email_Delivery_Status::get_outcomes()['last_failure_reason'] );
		$this->assertSame( $listeners_before, $listeners_after, 'The wp_mail_failed listener must not outlive the send.' );

		$this->reset_email_delivery_state();
	}

	/**
	 * An accepted notification after a failure records the recovery, so the
	 * email delivery status stops asking for attention.
	 */
	public function test_send_email_records_recovery_after_a_failure() {
		$this->reset_email_delivery_state();
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Recovering Form',
				'post_status' => 'publish',
			]
		);
		Email_Delivery_Status::record_outcome( false, $form_id, 'mailer_rejected' );

		$result = $this->send_one_notification( '__return_true', 'owner@example.com', $form_id );

		$this->assertTrue( $result['response']['success'] );
		$this->assertSame( 'success', Email_Delivery_Status::get_outcomes()['last_result'] );
		$this->assertArrayNotHasKey( $form_id, Email_Delivery_Status::get_outcomes()['open_forms'] );

		wp_delete_post( $form_id, true );
		$this->reset_email_delivery_state();
	}

	/**
	 * A recipient from a field the visitor filled in ({form:*}) that PHPMailer
	 * rejects is logged on the entry, but must not put the whole site into
	 * "attention" -- a visitor could otherwise hold the dashboard there. The
	 * same rejection of an address the owner typed still counts.
	 */
	public function test_send_email_does_not_open_site_attention_for_a_bad_recipient() {
		$this->reset_email_delivery_state();

		$invalid_to = static function () {
			do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'Invalid address:  (to): not-an-address' ) );
			return false;
		};

		$result = $this->send_one_notification(
			$invalid_to,
			'not-an-address',
			0,
			'{form:email}',
			[ 'srfm-email-abc123-lbl-email-email' => 'not-an-address' ]
		);

		$this->assertStringContainsString( 'Invalid address', $this->notification_log_text( $result['logs'] ) );
		$this->assertSame( [], Email_Delivery_Status::get_outcomes()['open_forms'], 'The visitor typed it.' );

		// The owner typed the same bad address into the notification: theirs to fix.
		$this->send_one_notification( $invalid_to, 'not-an-address', 0, 'not-an-address' );
		$this->assertNotEmpty( Email_Delivery_Status::get_outcomes()['open_forms'], 'The owner typed it.' );
		$this->reset_email_delivery_state();

		// A broken From address is the site's problem and still counts.
		$this->send_one_notification(
			static function () {
				do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'Invalid address:  (From): wordpress@localhost' ) );
				return false;
			}
		);
		$this->assertNotEmpty( Email_Delivery_Status::get_outcomes()['open_forms'] );

		$this->reset_email_delivery_state();
	}

	/**
	 * On a form that never stores entries, a failed notification loses the
	 * submission. The visitor still sees success -- from their side it was sent --
	 * but the failure is recorded as a lost submission, not a missed email.
	 */
	public function test_notification_failure_on_a_form_without_entries_is_recorded_as_lost() {
		$this->reset_email_delivery_state();

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Private Form',
				'post_status' => 'publish',
			]
		);

		update_post_meta(
			$form_id,
			'_srfm_compliance',
			[
				[
					'gdpr'                 => true,
					'do_not_store_entries' => true,
				],
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'     => 1,
					'status' => true,
				],
			]
		);

		$parsed = static function () {
			return [
				'to'      => 'owner@example.com',
				'subject' => 'New entry',
				'message' => 'An entry arrived.',
				'headers' => [],
			];
		};

		add_filter( 'srfm_email_notification', $parsed, 99 );
		add_filter( 'pre_wp_mail', '__return_false', 99 );

		EntriesTable::get_instance()->reset_logs();
		$response = $this->form_submit->handle_form_entry( [ 'form-id' => (string) $form_id ] );

		remove_filter( 'pre_wp_mail', '__return_false', 99 );
		remove_filter( 'srfm_email_notification', $parsed, 99 );

		$this->assertTrue( $response['success'], 'The visitor is not shown an error for a notification failure.' );
		$this->assertArrayNotHasKey( 'submission_id', $response['data'], 'Precondition: no entry was stored.' );

		$open = Client_Logger::get_open_failures();
		$this->assertArrayHasKey( 'notification', $open );
		$this->assertFalse( $open['notification']['entry_saved'] );
		$this->assertFalse( Email_Delivery_Status::get_outcomes()['last_failure_entry_saved'] );

		wp_delete_post( $form_id, true );
		$this->reset_email_delivery_state();
	}

	/**
	 * A notification that only a visitor's own address refused loses nothing:
	 * the owner would not have received that copy anyway. It must not add to
	 * the "submissions were lost" count, which shows on every admin screen.
	 * A refusal of the owner's address on the same never-stored form does.
	 */
	public function test_send_email_records_a_lost_submission_only_for_a_site_failure() {
		$this->reset_email_delivery_state();
		Lost_Submissions::acknowledge();

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Private Form',
				'post_status' => 'publish',
			]
		);
		$send    = static function ( $email_to, $to, $refusal ) use ( $form_id ) {
			update_post_meta(
				$form_id,
				'_srfm_email_notification',
				[
					[
						'id'       => 1,
						'status'   => true,
						'email_to' => $email_to,
					],
				]
			);
			$parsed = static function () use ( $to ) {
				return [
					'to'      => $to,
					'subject' => 'New entry',
					'message' => 'An entry arrived.',
					'headers' => [],
				];
			};
			$refuse = static function () use ( $refusal ) {
				do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', $refusal ) );
				return false;
			};
			add_filter( 'srfm_email_notification', $parsed, 99 );
			add_filter( 'pre_wp_mail', $refuse, 99 );
			Form_Submit::send_email(
				$form_id,
				[ 'srfm-email-abc123-lbl-email-email' => $to ],
				[],
				[ 'entry_saved' => false ]
			);
			remove_filter( 'pre_wp_mail', $refuse, 99 );
			remove_filter( 'srfm_email_notification', $parsed, 99 );
		};

		// The visitor's own mailbox does not exist.
		$send(
			'{form:email}',
			'typo@example.org',
			'SMTP Error: The following recipients failed: typo@example.org: <typo@example.org>: Recipient address rejected: User unknown in virtual mailbox table'
		);
		$this->assertSame( 0, Lost_Submissions::get()['count'], 'Only the visitor\'s address was refused.' );

		// The relay refuses the owner's address: the submission is gone.
		$send(
			'owner@example.com',
			'owner@example.com',
			'SMTP Error: The following recipients failed: owner@example.com: <owner@example.com>: Relay access denied'
		);
		$this->assertSame( 1, Lost_Submissions::get()['count'] );
		$this->assertSame( [ $form_id ], Lost_Submissions::get()['form_ids'] );

		wp_delete_post( $form_id, true );
		Lost_Submissions::acknowledge();
		$this->reset_email_delivery_state();
	}

	/**
	 * A mailer that throws must not leave the wp_mail_failed listener on for
	 * the next send, or an output buffer open on the submit response.
	 */
	public function test_dispatch_notification_cleans_up_when_the_mailer_throws() {
		$listeners = has_action( 'wp_mail_failed' ) ? count( $GLOBALS['wp_filter']['wp_mail_failed']->callbacks, COUNT_RECURSIVE ) : 0;
		$level     = ob_get_level();
		$throw     = static function () {
			throw new \RuntimeException( 'Mailer exploded' );
		};
		add_filter( 'pre_wp_mail', $throw, 99 );

		$dispatch = new \ReflectionMethod( Form_Submit::class, 'dispatch_notification' );
		$dispatch->setAccessible( true );
		$thrown = null;
		try {
			$dispatch->invoke(
				null,
				[
					'to'      => 'owner@example.com',
					'subject' => 'New entry',
					'message' => 'An entry arrived.',
					'headers' => [],
				],
				1
			);
		} catch ( \RuntimeException $e ) {
			$thrown = $e;
		}
		remove_filter( 'pre_wp_mail', $throw, 99 );

		$this->assertInstanceOf( \RuntimeException::class, $thrown );
		$this->assertSame( $level, ob_get_level(), 'The output buffer was closed.' );
		$after = has_action( 'wp_mail_failed' ) ? count( $GLOBALS['wp_filter']['wp_mail_failed']->callbacks, COUNT_RECURSIVE ) : 0;
		$this->assertSame( $listeners, $after, 'The wp_mail_failed listener was removed.' );
	}

	/**
	 * Test field_unique_validation is callable.
	 */
	public function test_field_unique_validation() {
		$this->assertTrue( method_exists( $this->form_submit, 'field_unique_validation' ) );
	}

	/**
	 * Build a SureForms field key for a block.
	 *
	 * @param string $block_id Block ID.
	 * @param string $label    Field label.
	 * @param string $slug     Block slug suffix.
	 * @return string
	 */
	private function make_field_key( $block_id, $label, $slug ) {
		return 'srfm-input-' . $block_id . '-lbl-' . rtrim( base64_encode( $label ), '=' ) . '-' . $slug;
	}

	/**
	 * No-op wp_die handler so wp_send_json() returns instead of ending the process.
	 *
	 * @return callable
	 */
	public function get_noop_die_handler() {
		return static function () {};
	}

	/**
	 * The quick action sidebar toggle saves only for a user who manages options with a
	 * valid nonce, and stores 'enabled' or 'disabled' and nothing else.
	 */
	public function test_srfm_global_sidebar_enabled() {
		$admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$editor = self::factory()->user->create( [ 'role' => 'editor' ] );

		$call = function ( $user_id, $post ) {
			wp_set_current_user( $user_id );
			$previous_post    = $_POST;
			$previous_request = $_REQUEST;
			// check_ajax_referer() reads the nonce from $_REQUEST.
			$_POST    = $post;
			$_REQUEST = $post;
			$die      = static function () {
				return static function () {
					throw new \WPDieException( 'ajax die' );
				};
			};
			add_filter( 'wp_doing_ajax', '__return_true' );
			add_filter( 'wp_die_ajax_handler', $die );

			ob_start();
			try {
				$this->form_submit->srfm_global_sidebar_enabled();
			} catch ( \WPDieException $e ) {
				unset( $e );
			}
			$json = (string) ob_get_clean();

			remove_filter( 'wp_die_ajax_handler', $die );
			remove_filter( 'wp_doing_ajax', '__return_true' );
			$_POST    = $previous_post;
			$_REQUEST = $previous_request;

			return json_decode( $json, true );
		};

		update_option( 'srfm_enable_quick_action_sidebar', 'unchanged' );

		wp_set_current_user( $admin );
		$nonce = wp_create_nonce( 'srfm_ajax_nonce' );

		$result = $call( $editor, [ 'security' => $nonce, 'enableQuickActionSidebar' => 'enabled' ] );
		$this->assertFalse( $result['success'] ?? null, 'A user who cannot manage options is refused.' );
		$this->assertSame( 'unchanged', get_option( 'srfm_enable_quick_action_sidebar' ) );

		$result = $call( $admin, [ 'security' => 'bad-nonce', 'enableQuickActionSidebar' => 'enabled' ] );
		$this->assertFalse( $result['success'] ?? null, 'An invalid nonce is refused.' );
		$this->assertSame( 'unchanged', get_option( 'srfm_enable_quick_action_sidebar' ) );

		$result = $call( $admin, [ 'security' => $nonce ] );
		$this->assertFalse( $result['success'] ?? null, 'A request without a value is refused.' );
		$this->assertSame( 'unchanged', get_option( 'srfm_enable_quick_action_sidebar' ) );

		$result = $call( $admin, [ 'security' => $nonce, 'enableQuickActionSidebar' => 'enabled' ] );
		$this->assertTrue( $result['success'] ?? null );
		$this->assertSame( 'enabled', get_option( 'srfm_enable_quick_action_sidebar' ) );

		$result = $call( $admin, [ 'security' => $nonce, 'enableQuickActionSidebar' => '<script>' ] );
		$this->assertTrue( $result['success'] ?? null );
		$this->assertSame( 'disabled', get_option( 'srfm_enable_quick_action_sidebar' ), 'Any other value is stored as disabled.' );

		wp_set_current_user( 0 );
		delete_option( 'srfm_enable_quick_action_sidebar' );
	}

	/**
	 * Invoke the AJAX uniqueness check and return its decoded response.
	 *
	 * wp_send_json() calls die() outright unless the request is an AJAX one, so the
	 * call is framed as AJAX and wp_die() is neutralised for the duration.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string,string> $fields  Field keys/values to probe.
	 * @return array<mixed>
	 */
	private function call_unique_validation( $form_id, $fields ) {
		$previous_post = $_POST;
		$_POST         = array_merge(
			[
				'action' => 'validation_ajax_action',
				'token'  => Submit_Token::generate( $form_id ),
				'id'     => $form_id,
			],
			$fields
		);

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', [ $this, 'get_noop_die_handler' ] );

		ob_start();
		$this->form_submit->field_unique_validation();
		$json = ob_get_clean();

		remove_filter( 'wp_die_ajax_handler', [ $this, 'get_noop_die_handler' ] );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		$_POST = $previous_post;

		return json_decode( Helper::get_string_value( $json ), true );
	}

	/**
	 * The uniqueness check must only probe fields the form itself marks unique.
	 *
	 * Without that restriction the nopriv handler answers "does an entry exist whose
	 * field X equals Y?" for arbitrary X and Y — an existence oracle over every
	 * stored submission value. See #2997.
	 */
	public function test_field_unique_validation_only_probes_fields_marked_unique() {
		remove_all_actions( 'wp_insert_post_data' );

		$unique_key   = $this->make_field_key( 'uniq1234', 'Email', 'email' );
		$ordinary_key = $this->make_field_key( 'plain567', 'Phone', 'phone' );

		$form_id = wp_insert_post(
			[
				'post_title'   => 'Unique Field Form',
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/input {"block_id":"uniq1234","isUnique":true} /--><!-- wp:srfm/input {"block_id":"plain567"} /-->',
			]
		);

		EntriesTable::add(
			[
				'form_id'   => $form_id,
				'form_data' => [
					$unique_key   => 'taken@example.com',
					$ordinary_key => '5551234567',
				],
			]
		);

		// The feature still works for the field the form marks unique.
		$response = $this->call_unique_validation( $form_id, [ $unique_key => 'taken@example.com' ] );
		$this->assertSame( [ [ $unique_key => 'not unique' ] ], $response['data'] );

		// A field that exists on the form but is NOT marked unique leaks nothing,
		// even though the value demonstrably exists in an entry.
		$response = $this->call_unique_validation( $form_id, [ $ordinary_key => '5551234567' ] );
		$this->assertSame( [], $response['data'], 'Fields the form does not mark unique must not be probeable.' );

		// An invented key that never belonged to the form leaks nothing either.
		$invented = $this->make_field_key( 'ghost999', 'Anything', 'x' );
		$response = $this->call_unique_validation( $form_id, [ $invented => 'taken@example.com' ] );
		$this->assertSame( [], $response['data'] );

		wp_delete_post( $form_id, true );
	}

	/**
	 * The uniqueness check runs at most one entries lookup per unique block, however
	 * many keys in the request resolve to that block, and still one per distinct block.
	 */
	public function test_field_unique_validation_one_lookup_per_unique_block() {
		remove_all_actions( 'wp_insert_post_data' );

		$email_key = $this->make_field_key( 'uniqa111', 'Email', 'email' );
		$phone_key = $this->make_field_key( 'uniqb222', 'Phone', 'phone' );

		$form_id = wp_insert_post(
			[
				'post_title'   => 'Two Unique Fields Form',
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/input {"block_id":"uniqa111","isUnique":true} /--><!-- wp:srfm/input {"block_id":"uniqb222","isUnique":true} /-->',
			]
		);

		EntriesTable::add(
			[
				'form_id'   => $form_id,
				'form_data' => [
					$email_key => 'taken@example.com',
					$phone_key => '5551234567',
				],
			]
		);

		$lookups = 0;
		$counter = static function ( $query ) use ( &$lookups ) {
			if ( false !== strpos( $query, 'JSON_EXTRACT(form_data' ) ) {
				++$lookups;
			}
			return $query;
		};
		add_filter( 'query', $counter );

		try {
			$this->assert_unique_lookup_counts( $form_id, $email_key, $phone_key, $lookups );
		} finally {
			remove_filter( 'query', $counter );
			wp_delete_post( $form_id, true );
		}
	}

	/**
	 * Assertions for test_field_unique_validation_one_lookup_per_unique_block().
	 *
	 * @param int    $form_id   Form ID.
	 * @param string $email_key First unique field key.
	 * @param string $phone_key Second unique field key.
	 * @param int    $lookups   Lookup counter, incremented by the query filter.
	 * @return void
	 */
	private function assert_unique_lookup_counts( $form_id, $email_key, $phone_key, &$lookups ) {
		// Twenty keys that all resolve to the same unique block.
		$fields = [];
		for ( $i = 0; $i < 20; $i++ ) {
			$fields[ $this->make_field_key( 'uniqa111', 'Alias ' . $i, 'slug' . $i ) ] = 'taken@example.com';
		}
		$this->call_unique_validation( $form_id, $fields );
		$this->assertSame( 1, $lookups, 'Keys resolving to one block must cost one lookup.' );

		// Two distinct unique blocks are both still checked and both reported.
		$lookups  = 0;
		$response = $this->call_unique_validation(
			$form_id,
			[
				$email_key => 'taken@example.com',
				$phone_key => '5551234567',
			]
		);
		$this->assertSame( 2, $lookups );
		$this->assertSame( [ [ $email_key => 'not unique' ], [ $phone_key => 'not unique' ] ], $response['data'] );
	}

	/**
	 * A form with no unique fields answers with an empty result set for any probe.
	 */
	public function test_field_unique_validation_form_without_unique_fields() {
		remove_all_actions( 'wp_insert_post_data' );

		$field_key = $this->make_field_key( 'plain567', 'Phone', 'phone' );
		$form_id   = wp_insert_post(
			[
				'post_title'   => 'No Unique Fields Form',
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/input {"block_id":"plain567"} /-->',
			]
		);

		EntriesTable::add(
			[
				'form_id'   => $form_id,
				'form_data' => [ $field_key => '5551234567' ],
			]
		);

		$response = $this->call_unique_validation( $form_id, [ $field_key => '5551234567' ] );
		$this->assertSame( [], $response['data'] );

		wp_delete_post( $form_id, true );
	}

	/**
	 * A srfm_unique_field_block_ids callback returning a plain list must add to the set,
	 * not silently wipe it — the lookup is isset( $set[ $id ] ), so an un-normalised
	 * list would disable uniqueness for the whole form.
	 */
	public function test_get_unique_field_block_ids_normalizes_filter_shapes() {
		remove_all_actions( 'wp_insert_post_data' );

		$form_id = wp_insert_post(
			[
				'post_title'   => 'Filter Shape Form',
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/input {"block_id":"derived1","isUnique":true} /-->',
			]
		);

		// List shape from an add-on.
		$as_list = static function () {
			return [ 'fromlist' ];
		};
		add_filter( 'srfm_unique_field_block_ids', $as_list );
		$ids = $this->call_private_method( $this->form_submit, 'get_unique_field_block_ids', [ $form_id ] );
		remove_filter( 'srfm_unique_field_block_ids', $as_list );

		$this->assertArrayHasKey( 'fromlist', $ids, 'A list-shaped filter return must be normalised to a map.' );
		$this->assertTrue( $ids['fromlist'] );

		// A broken filter must not wipe the derived set.
		$as_garbage = static function () {
			return 'not-an-array';
		};
		add_filter( 'srfm_unique_field_block_ids', $as_garbage );
		$ids = $this->call_private_method( $this->form_submit, 'get_unique_field_block_ids', [ $form_id ] );
		remove_filter( 'srfm_unique_field_block_ids', $as_garbage );

		$this->assertArrayHasKey( 'derived1', $ids, 'A non-array filter return must fall back to the derived set.' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * The unique-field set is derived from the stored form, including nested blocks
	 * and reusable patterns, and ignores non-unique fields.
	 */
	public function test_get_unique_field_block_ids_derives_set_from_form() {
		remove_all_actions( 'wp_insert_post_data' );

		$pattern_id = wp_insert_post(
			[
				'post_title'   => 'Reusable field',
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/input {"block_id":"inpattern","isUnique":true} /-->',
			]
		);

		$form_id = wp_insert_post(
			[
				'post_title'   => 'Nested Unique Form',
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/input {"block_id":"toplevel","isUnique":true} /-->'
					. '<!-- wp:group --><!-- wp:srfm/input {"block_id":"nested01","isUnique":true} /--><!-- /wp:group -->'
					. '<!-- wp:srfm/input {"block_id":"notuniq1"} /-->'
					. '<!-- wp:block {"ref":' . $pattern_id . '} /-->',
			]
		);

		$block_ids = $this->call_private_method( $this->form_submit, 'get_unique_field_block_ids', [ $form_id ] );

		$this->assertArrayHasKey( 'toplevel', $block_ids );
		$this->assertArrayHasKey( 'nested01', $block_ids, 'Fields inside container blocks must be found.' );
		$this->assertArrayHasKey( 'inpattern', $block_ids, 'Fields inside reusable patterns must be found.' );
		$this->assertArrayNotHasKey( 'notuniq1', $block_ids, 'Fields without isUnique must not be included.' );

		// A form that does not exist yields an empty set.
		$this->assertSame( [], $this->call_private_method( $this->form_submit, 'get_unique_field_block_ids', [ 999999 ] ) );

		wp_delete_post( $form_id, true );
		wp_delete_post( $pattern_id, true );
	}

	/**
	 * Helper method to call private methods for testing.
	 */
	private function call_private_method($object, $method_name, $parameters = []) {
		$reflection = new \ReflectionClass(get_class($object));
		$method = $reflection->getMethod($method_name);
		$method->setAccessible(true);
		return $method->invokeArgs($object, $parameters);
	}

	/**
	* Test process_form_fields with form-id handling.
	* Tests the new logic for passing form-id through the filter.
	*/
	public function test_process_form_fields_with_form_id() {
		// Test case 1: Form data with form-id should pass it to filter and then remove it
		$form_data = [
			'form-id'             => '19',
			'text-lbl-field-name' => 'Test User',
		];

		// Mock the filter to verify form_id is passed via context array.
		$received_context = null;
		$callback         = function( $data, $context ) use ( &$received_context ) {
			$received_context = $context;
			return $data;
		};
		add_filter( 'srfm_before_prepare_submission_data', $callback, 10, 2 );

		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );

		// Verify form_id was passed via the context array.
		$this->assertIsArray( $received_context, 'Context array should be passed to the filter' );
		$this->assertArrayHasKey( 'form_id', $received_context, 'Context should contain form_id' );
		$this->assertEquals( 19, $received_context['form_id'] );

		// Verify form-id is not present in submission data (it should never be injected).
		$this->assertArrayNotHasKey( 'form-id', $result );

		// Verify other fields are present.
		$this->assertArrayHasKey( 'text-lbl-field-name', $result );
		$this->assertEquals( 'Test User', $result['text-lbl-field-name'] );

		// Remove only this specific callback, not all filters on the hook.
		remove_filter( 'srfm_before_prepare_submission_data', $callback, 10 );
	}

	/**
	 * Test that a filter callback can modify submission data without affecting the context array.
	 */
	public function test_process_form_fields_filter_modifies_submission_data() {
		$form_data = [
			'form-id'             => '19',
			'text-lbl-field-name' => 'Test User',
		];

		// Simulate a filter that adds a custom key to submission data.
		$callback = function( $data ) {
			$data['custom-key'] = 'custom-value';
			return $data;
		};
		add_filter( 'srfm_before_prepare_submission_data', $callback, 10, 1 );

		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );

		// Custom key added by the filter should be present.
		$this->assertArrayHasKey( 'custom-key', $result );
		$this->assertEquals( 'custom-value', $result['custom-key'] );

		// Other fields should be unaffected.
		$this->assertArrayHasKey( 'text-lbl-field-name', $result );
		$this->assertEquals( 'Test User', $result['text-lbl-field-name'] );

		remove_filter( 'srfm_before_prepare_submission_data', $callback, 10 );
	}

	/**
	 * Test process_form_fields with non-numeric form-id.
	 */
	public function test_process_form_fields_with_non_numeric_form_id() {
		$form_data = [
			'form-id'             => 'invalid-id',
			'text-lbl-field-name' => 'Test User',
		];

		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );

		// Should not include form-id in result
		$this->assertArrayNotHasKey( 'form-id', $result );
	}

	/**
	 * Test process_form_fields with missing form-id.
	 */
	public function test_process_form_fields_without_form_id() {
		$form_data = [
			'text-lbl-field-name' => 'Test User',
		];

		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );

		// Should process normally without errors
		$this->assertArrayHasKey( 'text-lbl-field-name', $result );
		$this->assertEquals( 'Test User', $result['text-lbl-field-name'] );
	}

	/**
	 * Test process_form_fields with zero form-id.
	 */
	public function test_process_form_fields_with_zero_form_id() {
		$form_data = [
			'form-id'             => '0',
			'text-lbl-field-name' => 'Test User',
		];

		$result = $this->call_private_method( $this->form_submit, 'process_form_fields', [ $form_data ] );

		// form-id = 0 is valid but should be removed from result
		$this->assertArrayNotHasKey( 'form-id', $result );
	}

	/**
	 * is_known_language() returns false for an empty string regardless of
	 * provider state — empty is never a valid stored value.
	 */
	public function test_is_known_language_rejects_empty_string() {
		$result = $this->call_private_method( $this->form_submit, 'is_known_language', [ '' ] );
		$this->assertFalse( $result );
	}

	/**
	 * On non-WPML / non-Polylang sites the multilingual manager resolves to
	 * Null_Provider. is_known_language() should then accept the shape-validated
	 * code so we don't drop legitimate submissions just because no multilingual
	 * plugin is active.
	 */
	public function test_is_known_language_accepts_when_provider_inactive() {
		$result = $this->call_private_method( $this->form_submit, 'is_known_language', [ 'hi' ] );
		$this->assertTrue( $result );
	}

	/**
	 * When the wpml_active_languages filter exposes a known set, the helper
	 * should still accept codes not in that set when the active provider
	 * reports is_active() === false (Null_Provider case in the test env). This
	 * test pins that fallback path so the filter alone doesn't cause valid
	 * submissions to be rejected on non-multilingual sites.
	 */
	public function test_is_known_language_does_not_reject_when_provider_inactive_even_with_filter() {
		$listener = static function () {
			return [ 'en' => [ 'language_code' => 'en' ] ];
		};
		add_filter( 'wpml_active_languages', $listener );

		// 'hi' is NOT in the filter list, but the provider is inactive — so
		// is_known_language() should still return true (defence-in-depth applies
		// to the active-provider path only).
		$result = $this->call_private_method( $this->form_submit, 'is_known_language', [ 'hi' ] );
		$this->assertTrue( $result );

		remove_filter( 'wpml_active_languages', $listener );
	}

	/**
	 * Regression for the WPML permalink bug: a same-origin referer with a
	 * percent-encoded (non-ASCII) slug must keep its octets, NOT be collapsed to
	 * hyphens the way sanitize_text_field() did.
	 */
	public function test_normalize_submission_url_preserves_multibyte_percent_encoding() {
		$home = home_url();
		$path = '/' . rawurlencode( 'परीक्षण' ) . '/';
		$url  = $home . $path;

		$result = $this->call_private_method( $this->form_submit, 'normalize_submission_url', [ $url ] );

		$this->assertStringContainsString( '%E0%A4', $result, 'Percent-encoded octets must be preserved.' );
		$this->assertStringNotContainsString( '--', $result, 'Slug must not collapse to bare hyphens.' );
	}

	/**
	 * normalize_submission_url() rejects cross-origin, non-http(s) and overlong
	 * referers, returning an empty string.
	 */
	public function test_normalize_submission_url_rejects_invalid_referers() {
		// Cross-origin.
		$this->assertSame(
			'',
			$this->call_private_method( $this->form_submit, 'normalize_submission_url', [ 'https://evil.example.com/x/' ] )
		);
		// Non-http scheme.
		$this->assertSame(
			'',
			$this->call_private_method( $this->form_submit, 'normalize_submission_url', [ 'javascript:alert(1)' ] )
		);
		// Empty.
		$this->assertSame(
			'',
			$this->call_private_method( $this->form_submit, 'normalize_submission_url', [ '' ] )
		);
		// Overlong (>2048).
		$this->assertSame(
			'',
			$this->call_private_method( $this->form_submit, 'normalize_submission_url', [ home_url( '/' . str_repeat( 'a', 2100 ) ) ] )
		);
	}

	/**
	 * normalize_submission_url() keeps a legitimate same-origin URL and drops the
	 * fragment/userinfo by rebuilding from parsed parts.
	 */
	public function test_normalize_submission_url_accepts_same_origin_and_strips_fragment() {
		$result = $this->call_private_method( $this->form_submit, 'normalize_submission_url', [ home_url( '/form/6/?lang=hi#frag' ) ] );

		$this->assertStringContainsString( '/form/6/', $result );
		$this->assertStringContainsString( 'lang=hi', $result );
		$this->assertStringNotContainsString( '#frag', $result, 'Fragment must be dropped.' );
	}

	// ---------------------------------------------------------------
	// Client error log route
	// ---------------------------------------------------------------

	/**
	 * The enabled check must run first and answer 404, not 403.
	 *
	 * It is the only thing that actually stops logging: the frontend flag is baked
	 * into cached HTML and can be a whole cache TTL out of date, so switching the
	 * setting off does not stop already-cached pages from posting. 404 rather than
	 * 403 so the route is indistinguishable from one that does not exist.
	 */
	public function test_client_error_log_permissions_check() {
		$this->set_client_logging( false );

		$request = new WP_REST_Request( 'POST', '/sureforms/v1/log-client-error' );
		$request->set_param( 'form_id', 7 );
		$request->set_header( 'X-WP-Submit-Token', Submit_Token::generate( 7 ) );

		$result = Form_Submit::get_instance()->client_error_log_permissions_check( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 404, $result->get_error_data()['status'] );
	}

	/**
	 * With logging on, a valid token passes and a bad one is refused. The token is
	 * per-form, so one issued for another form must not be accepted here either.
	 */
	public function test_client_error_log_permissions_check_requires_a_valid_token() {
		$this->set_client_logging( true );

		// Tokens verify only for a published SureForms form.
		$form_id       = $this->factory()->post->create( [ 'post_type' => 'sureforms_form' ] );
		$other_form_id = $this->factory()->post->create( [ 'post_type' => 'sureforms_form' ] );

		$request = new WP_REST_Request( 'POST', '/sureforms/v1/log-client-error' );
		$request->set_param( 'form_id', $form_id );
		$request->set_header( 'X-WP-Submit-Token', Submit_Token::generate( $form_id ) );

		$this->assertTrue( Form_Submit::get_instance()->client_error_log_permissions_check( $request ) );

		$wrong_form = new WP_REST_Request( 'POST', '/sureforms/v1/log-client-error' );
		$wrong_form->set_param( 'form_id', $form_id );
		$wrong_form->set_header( 'X-WP-Submit-Token', Submit_Token::generate( $other_form_id ) );

		$refused = Form_Submit::get_instance()->client_error_log_permissions_check( $wrong_form );

		$this->assertInstanceOf( WP_Error::class, $refused );
		$this->assertSame( 403, $refused->get_error_data()['status'] );

		$this->set_client_logging( false );
	}

	/**
	 * The route answers 204 whatever happens, and writes only entries that survive
	 * the schema. A response that distinguished "written" from "dropped" would
	 * report back whether logging is on, whether the log is full, and whether the
	 * caller is being throttled.
	 */
	public function test_handle_client_error_log() {
		$this->set_client_logging( true );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
		Client_Logger::clear();

		$request = new WP_REST_Request( 'POST', '/sureforms/v1/log-client-error' );
		$request->set_param( 'form_id', 7 );
		$request->set_param(
			'entries',
			[
				[ 'type' => 'error', 'message' => 'TypeError: Failed to fetch' ],
				[ 'type' => 'not_a_real_type', 'message' => 'should be dropped' ],
			]
		);

		$response = Form_Submit::get_instance()->handle_client_error_log( $request );

		$this->assertSame( 204, $response->get_status() );

		$path  = Client_Logger::get_log_path( false );
		$lines = file_exists( $path ) ? file( $path, FILE_SKIP_EMPTY_LINES ) : [];

		$this->assertCount( 1, $lines, 'Only the entry matching the schema may be written.' );
		$this->assertStringContainsString( 'Failed to fetch', $lines[0] );

		Client_Logger::clear();
		$this->set_client_logging( false );
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	/**
	 * A batch must not be able to consume the file in one request.
	 */
	public function test_handle_client_error_log_caps_the_batch() {
		$this->set_client_logging( true );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
		Client_Logger::clear();

		$entries = array_fill( 0, 40, [ 'type' => 'error', 'message' => 'repeated failure' ] );

		$request = new WP_REST_Request( 'POST', '/sureforms/v1/log-client-error' );
		$request->set_param( 'form_id', 7 );
		$request->set_param( 'entries', $entries );

		Form_Submit::get_instance()->handle_client_error_log( $request );

		$path  = Client_Logger::get_log_path( false );
		$lines = file_exists( $path ) ? file( $path, FILE_SKIP_EMPTY_LINES ) : [];

		$this->assertCount( 10, $lines );

		Client_Logger::clear();
		$this->set_client_logging( false );
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	/**
	 * Anonymous reports cannot use up the log. However many requests arrive, and
	 * whatever characters they carry, an integration failure recorded afterwards
	 * is still written and still reaches the support excerpt.
	 */
	public function test_handle_client_error_log_leaves_room_for_a_later_integration_failure() {
		$this->set_client_logging( true );
		Client_Logger::clear();
		delete_option( Client_Logger::FAILURES_OPTION );

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Budget Form',
				'post_status' => 'publish',
			]
		);

		$emoji = str_repeat( "\u{1F600}", Client_Logger::MAX_TEXT_LENGTH );
		$ascii = str_repeat( 'a', Client_Logger::MAX_TEXT_LENGTH );

		$payloads = [
			[
				'type'       => 'network',
				'message'    => $emoji,
				'source'     => $emoji,
				'body'       => $emoji,
				'field_keys' => array_fill( 0, 100, str_repeat( "\u{1F600}", Client_Logger::MAX_KEY_LENGTH ) ),
			],
			[
				'type'       => 'network',
				'message'    => $ascii,
				'source'     => $ascii,
				'body'       => $ascii,
				'field_keys' => array_fill( 0, 100, str_repeat( 'k', Client_Logger::MAX_KEY_LENGTH ) ),
			],
		];

		// A fresh address per request, as a caller rotating IPs would, so the rate
		// limit is not what stops the fill.
		for ( $i = 0; $i < 40; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '198.51.100.' . ( $i + 1 );

			$request = new WP_REST_Request( 'POST', '/sureforms/v1/log-client-error' );
			$request->set_param( 'form_id', $form_id );
			$request->set_param( 'entries', array_fill( 0, 10, $payloads[ 0 === $i ? 0 : 1 ] ) );

			Form_Submit::get_instance()->handle_client_error_log( $request );

			if ( 0 === $i ) {
				$this->assertLessThan( Client_Logger::MAX_FILE_SIZE / 4, Client_Logger::get_file_size(), 'One request must not come near the cap.' );
			}
		}

		$this->assertFalse( Client_Logger::is_full() );
		$this->assertSame( [], Client_Logger::get_open_failures(), 'Statusless network lines are not faults.' );

		do_action( 'srfm_integration_failed', $form_id, 'HubSpot 401' );

		$this->assertStringContainsString( 'HubSpot 401', (string) file_get_contents( Client_Logger::get_log_path( false ) ) );
		$this->assertStringContainsString( 'HubSpot 401', Client_Logger::get_tail( 1200 )['text'] );

		wp_delete_post( $form_id, true );
		Client_Logger::clear();
		delete_option( Client_Logger::FAILURES_OPTION );
		$this->set_client_logging( false );
		unset( $_SERVER['REMOTE_ADDR'] );
	}

	/**
	 * A failed notification is written to the debug log even after browser
	 * reports have used their whole share of it.
	 */
	public function test_send_email_logs_the_failure_after_browser_lines_fill_their_share() {
		$this->reset_email_delivery_state();
		$this->set_client_logging( true );
		Client_Logger::clear();

		$blob = str_repeat( 'a', Client_Logger::MAX_TEXT_LENGTH );

		for ( $i = 0; $i < 5000; $i++ ) {
			if ( ! Client_Logger::append( [ 'type' => 'network', 'status' => 400, 'message' => $blob ] ) ) {
				break;
			}
		}

		$this->send_one_notification( '__return_false' );

		$this->assertStringContainsString( 'Email notification failed to send', Client_Logger::get_tail( 1200 )['text'] );

		Client_Logger::clear();
		delete_option( Client_Logger::FAILURES_OPTION );
		$this->set_client_logging( false );
		$this->reset_email_delivery_state();
	}

	/**
	 * Switch the client log setting on or off.
	 *
	 * @param bool $enabled Whether logging should be on.
	 * @return void
	 */
	private function set_client_logging( $enabled ) {
		$general                     = (array) get_option( 'srfm_general_settings_options', [] );
		$general['srfm_enable_logs'] = $enabled;
		update_option( 'srfm_general_settings_options', $general );

	}


	/**
	 * The bridge for pro's integrations.
	 *
	 * Pro writes webhook and native-integration outcomes to the entry's own log,
	 * which nobody reads until a ticket is already open. This records the failure
	 * against its own category so it surfaces on the dashboard instead, naming the
	 * form it happened on.
	 */
	public function test_record_integration_failure() {
		$this->set_client_logging( true );
		Client_Logger::clear();
		delete_option( Client_Logger::FAILURES_OPTION );

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Integration Test Form',
				'post_status' => 'publish',
			]
		);

		// Through the action, so the wiring is covered and not just the method.
		do_action( 'srfm_integration_failed', $form_id, 'Webhook returned 500.' );

		$open = Client_Logger::get_open_failures();

		$this->assertArrayHasKey( 'integration', $open );
		$this->assertSame( 'Integration Test Form', $open['integration']['form_title'] );
		$this->assertArrayNotHasKey( 'submission', $open, 'An integration failure is not a submission failure.' );

		$path  = Client_Logger::get_log_path( false );
		$lines = file_exists( $path ) ? (string) file_get_contents( $path ) : '';

		$this->assertStringContainsString( 'Integration failed. Webhook returned 500.', $lines );

		wp_delete_post( $form_id, true );
		Client_Logger::clear();
		delete_option( Client_Logger::FAILURES_OPTION );
		$this->set_client_logging( false );
	}

	public function test_get_visitor_recipients_tells_visitor_fields_from_owner_addresses() {
		$method = new \ReflectionMethod( Form_Submit::class, 'get_visitor_recipients' );
		$method->setAccessible( true );

		$owner = $method->invoke( null, [ 'email_to' => '{admin_email}, owner@example.com' ], [] );
		$this->assertFalse( $owner['only_visitor'] );
		$this->assertSame( [], $owner['addresses'] );

		$visitor = $method->invoke( null, [ 'email_to' => '{form:email}', 'email_cc' => '', 'email_bcc' => ' ' ], [] );
		$this->assertTrue( $visitor['only_visitor'], 'Only a visitor field: a missing recipient is the visitor\'s.' );

		$mixed = $method->invoke( null, [ 'email_to' => '{form:email}', 'email_bcc' => 'owner@example.com' ], [] );
		$this->assertFalse( $mixed['only_visitor'] );
	}

	/**
	 * A host's SMTP refusing outside domains words it as a recipient failure.
	 * The refused address is the owner's, so the site goes into "attention".
	 */
	public function test_send_email_counts_relay_denied_as_a_site_failure() {
		$this->reset_email_delivery_state();

		$this->send_one_notification(
			static function () {
				do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', "SMTP Error: The following recipients failed: owner@example.com: <owner@example.com>: Relay access denied\r\n" ) );
				return false;
			}
		);

		$this->assertNotEmpty( Email_Delivery_Status::get_outcomes()['open_forms'] );
		$this->reset_email_delivery_state();
	}

	/**
	 * Whether the submission was stored comes from the server, never the
	 * request: on the "do not store entries" path a POST that carries an
	 * entry_id must still be recorded as not saved.
	 */
	public function test_entry_saved_is_decided_by_the_server_on_both_paths() {
		$this->reset_email_delivery_state();
		$fail = static function () {
			do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', 'SMTP Error: Could not authenticate.' ) );
			return false;
		};
		add_filter( 'pre_wp_mail', $fail, 99 );

		foreach ( [ 'no-store' => false, 'stored' => true ] as $path => $saved ) {
			$form_id = wp_insert_post(
				[
					'post_type'   => 'sureforms_form',
					'post_title'  => 'Entry Saved ' . $path,
					'post_status' => 'publish',
				]
			);
			update_post_meta(
				$form_id,
				'_srfm_email_notification',
				[
					[
						'id'         => 1,
						'status'     => true,
						'email_to'   => 'owner@example.com',
						'subject'    => 'New entry',
						'email_body' => 'An entry arrived.',
					],
				]
			);
			if ( ! $saved ) {
				update_post_meta(
					$form_id,
					'_srfm_compliance',
					[
						[
							'gdpr'                 => true,
							'do_not_store_entries' => true,
						],
					]
				);
			}

			// The visitor's POST claims an entry was stored.
			$this->form_submit->handle_form_entry(
				[
					'form-id'  => (string) $form_id,
					'entry_id' => '1',
				]
			);

			$outcomes = Email_Delivery_Status::get_outcomes();
			$this->assertArrayHasKey( $form_id, $outcomes['open_forms'], $path );
			$this->assertSame( $saved, $outcomes['open_details'][ $form_id ]['entry_saved'], $path );

			wp_delete_post( $form_id, true );
			$this->reset_email_delivery_state();
		}

		remove_filter( 'pre_wp_mail', $fail, 99 );
}

	/**
	 * An address the owner set stays the owner's, even when a visitor also
	 * typed it into the form.
	 */
	public function test_get_visitor_recipients_leaves_owner_addresses_out() {
		$method = new \ReflectionMethod( Form_Submit::class, 'get_visitor_recipients' );
		$method->setAccessible( true );

		$result = $method->invoke(
			null,
			[
				'email_to'  => '{form:email}',
				'email_bcc' => 'Owner@Example.com',
			],
			[ 'srfm-email-abc123-lbl-email-email' => 'owner@example.com' ]
		);

		$this->assertSame( [], $result['addresses'] );
		$this->assertFalse( $result['only_visitor'] );
	}

	/**
	 * An owner recipient set through a custom tag that needs the request
	 * context is resolved with it, so it is still recognised as the owner's.
	 */
	public function test_get_visitor_recipients_resolves_owner_tags_with_form_data() {
		$this->add_page_email_tag();
		$method = new \ReflectionMethod( Form_Submit::class, 'get_visitor_recipients' );
		$method->setAccessible( true );

		$result = $method->invoke(
			null,
			[
				'email_to'  => '{form:email}',
				'email_bcc' => '{acf_email}',
			],
			[ 'srfm-email-abc123-lbl-email-email' => 'consultant@example.com' ],
			[ '_wp_http_referer' => '/consultant-a/' ]
		);

		$this->remove_page_email_tag();

		$this->assertSame( [], $result['addresses'] );
		$this->assertFalse( $result['only_visitor'] );
	}

	/**
	 * Install a multilingual provider that follows switch_language() and tags
	 * every translated string with the language and string name it was read in,
	 * plus WPML-shaped language and permalink filters.
	 *
	 * @return Provider&object The stub, so a test can read its current language.
	 */
	private function use_language_stub() {
		$stub = new class() implements Provider {
			/**
			 * Language strings are currently read in.
			 *
			 * @var string
			 */
			public $language = 'en';

			/**
			 * Languages to return to, most recent last.
			 *
			 * @var array<int,string>
			 */
			private $stack = [];

			public function is_active(): bool {
				return true;
			}

			public function current_language(): string {
				return $this->language;
			}

			public function default_language(): string {
				return 'en';
			}

			public function register_string( string $name, string $value, string $domain = 'sureforms' ): void {
				unset( $name, $value, $domain );
			}

			public function translate( string $value, string $name, string $domain = 'sureforms', ?string $language = null ): string {
				unset( $value, $domain, $language );
				return strtoupper( $this->language ) . ': ' . $name;
			}

			public function switch_language( string $language ): void {
				$this->stack[]  = $this->language;
				$this->language = $language;
			}

			public function restore_language(): void {
				if ( $this->stack ) {
					$this->language = array_pop( $this->stack );
				}
			}

			public function render_language_switcher(): string {
				return '';
			}

			public function supports_packages(): bool {
				return true;
			}

			public function start_package( array $package ): void {
				unset( $package );
			}

			public function finish_package( array $package ): void {
				unset( $package );
			}

			public function register_package_string( array $package, string $name, string $value, string $title = '', string $type = 'LINE' ): void {
				unset( $package, $name, $value, $title, $type );
			}

			public function translate_package_string( array $package, string $name, string $value ): string {
				unset( $package, $value );
				return strtoupper( $this->language ) . ': ' . $name;
			}

			public function delete_package( array $package ): void {
				unset( $package );
			}
		};

		$this->language_stub_filter = static function () use ( $stub ) {
			return $stub;
		};
		add_filter( 'srfm_multilingual_provider', $this->language_stub_filter );
		add_filter( 'wpml_active_languages', [ $this, 'stub_active_languages' ] );
		add_filter( 'wpml_permalink', [ $this, 'stub_permalink' ], 10, 3 );
		$this->reset_multilingual_singletons();

		return $stub;
	}

	/**
	 * Undo use_language_stub().
	 */
	private function drop_language_stub() {
		if ( null === $this->language_stub_filter ) {
			return;
		}
		remove_filter( 'srfm_multilingual_provider', $this->language_stub_filter );
		remove_filter( 'wpml_active_languages', [ $this, 'stub_active_languages' ] );
		remove_filter( 'wpml_permalink', [ $this, 'stub_permalink' ], 10 );
		$this->language_stub_filter = null;
		$this->reset_multilingual_singletons();
	}

	/**
	 * Languages the stub site has.
	 *
	 * @return array<string,array<string,string>>
	 */
	public function stub_active_languages() {
		return [
			'en' => [ 'code' => 'en' ],
			'es' => [ 'code' => 'es' ],
		];
	}

	/**
	 * WPML-shaped permalink filter: resolves to "<url><lang>/" only when asked to
	 * resolve the object behind the URL, as WPML does for its third argument.
	 *
	 * @param string      $url      URL.
	 * @param string|null $lang     Language.
	 * @param bool        $absolute Whether to resolve the translated object.
	 * @return string
	 */
	public function stub_permalink( $url, $lang = null, $absolute = false ) {
		return $absolute ? $url . $lang . '/' : $url;
	}

	/**
	 * Drop the cached provider so the next lookup re-resolves it.
	 */
	private function reset_multilingual_singletons() {
		foreach ( [ Multilingual_Manager::class, String_Translator::class ] as $class ) {
			$prop = ( new \ReflectionClass( $class ) )->getProperty( 'instance' );
			$prop->setAccessible( true );
			$prop->setValue( null, null );
		}
	}

	/**
	 * Notification subject, body and "From" name are sent in the language the
	 * strings are read in, each looked up by its own notification's index.
	 *
	 * The strings are registered per notification index, so a disabled first
	 * notification must not shift the second one onto the first one's strings.
	 */
	public function test_send_email_sends_translated_notification_strings() {
		$stub           = $this->use_language_stub();
		$stub->language = 'es';

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Translated Notification',
				'post_status' => 'publish',
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'         => 1,
					'status'     => false,
					'email_to'   => 'owner@example.com',
					'subject'    => 'Disabled',
					'email_body' => 'Disabled',
				],
				[
					'id'         => 2,
					'status'     => true,
					'email_to'   => 'owner@example.com',
					'subject'    => 'New entry',
					'email_body' => 'An entry arrived.',
					'from_name'  => 'My Site',
				],
			]
		);

		$mail    = [];
		$capture = static function ( $short_circuit, $atts ) use ( &$mail ) {
			unset( $short_circuit );
			$mail[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $capture, 99, 2 );

		Form_Submit::send_email( $form_id, [] );

		remove_filter( 'pre_wp_mail', $capture, 99 );
		wp_delete_post( $form_id, true );

		$this->assertCount( 1, $mail );
		$this->assertSame( 'ES: notification_1_subject', $mail[0]['subject'] );
		$this->assertStringContainsString( 'ES: notification_1_body', $mail[0]['message'] );
		$this->assertStringContainsString( 'From: ES: notification_1_from_name <', implode( "\n", (array) $mail[0]['headers'] ) );
	}

	/**
	 * Create a form with one enabled notification and a "Different page" confirmation.
	 *
	 * @param bool $store Whether the form stores entries.
	 * @return int Form ID.
	 */
	private function create_multilingual_form( $store ) {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_title'  => 'Multilingual Form',
				'post_status' => 'publish',
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'         => 1,
					'status'     => true,
					'email_to'   => 'owner@example.com',
					'subject'    => 'New entry',
					'email_body' => 'An entry arrived.',
				],
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_form_confirmation',
			[
				[
					'confirmation_type' => 'different page',
					'page_url'          => 'https://example.com/thank-you/',
					'custom_url'        => '',
				],
			]
		);
		if ( ! $store ) {
			update_post_meta(
				$form_id,
				'_srfm_compliance',
				[
					[
						'gdpr'                 => true,
						'do_not_store_entries' => true,
					],
				]
			);
		}

		return $form_id;
	}

	/**
	 * Submit a form in Spanish and return the response and the mail sent.
	 *
	 * @param int $form_id Form ID.
	 * @return array{0:array<mixed>,1:array<int,array<mixed>>}
	 */
	private function submit_in_spanish( $form_id ) {
		$mail    = [];
		$capture = static function ( $short_circuit, $atts ) use ( &$mail ) {
			unset( $short_circuit );
			$mail[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $capture, 99, 2 );

		$response = $this->form_submit->handle_form_entry(
			[
				'form-id'            => (string) $form_id,
				'srfm-form-language' => 'es',
			]
		);

		remove_filter( 'pre_wp_mail', $capture, 99 );

		return [ $response, $mail ];
	}

	/**
	 * A stored submission redirects to the "Different page" in the visitor's language.
	 */
	public function test_handle_form_entry_redirects_to_the_page_in_the_visitor_language() {
		$stub    = $this->use_language_stub();
		$form_id = $this->create_multilingual_form( true );

		[ $response, $mail ] = $this->submit_in_spanish( $form_id );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'https://example.com/thank-you/es/', $response['redirect_url'] );
		$this->assertSame( 'ES: notification_0_subject', $mail[0]['subject'] );
		$this->assertSame( 'en', $stub->language, 'The request language must be restored after the submission.' );

		EntriesTable::delete( Helper::get_integer_value( $response['data']['submission_id'] ) );
		wp_delete_post( $form_id, true );
	}

	/**
	 * A form that stores no entries sends its notification and redirect in the
	 * visitor's language too, not only the stored-entry path.
	 */
	public function test_handle_form_entry_uses_the_visitor_language_when_not_stored() {
		$stub    = $this->use_language_stub();
		$form_id = $this->create_multilingual_form( false );

		[ $response, $mail ] = $this->submit_in_spanish( $form_id );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'https://example.com/thank-you/es/', $response['redirect_url'] );
		$this->assertSame( 'ES: notification_0_subject', $mail[0]['subject'] );
		$this->assertSame( 'en', $stub->language, 'The request language must be restored after the submission.' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * An exception thrown while the visitor's language is switched in must not
	 * leave the request in that language, on either submission path.
	 *
	 * @dataProvider stores_entries_provider
	 * @param bool $store_entries Whether the form stores entries.
	 */
	public function test_handle_form_entry_restores_the_language_when_sending_throws( $store_entries ) {
		$stub    = $this->use_language_stub();
		$form_id = $this->create_multilingual_form( $store_entries );
		$throw   = static function () {
			throw new \RuntimeException( 'mailer failed' );
		};
		// Runs while the email is built, which is when the language is switched.
		add_filter( 'srfm_email_notification', $throw, 100 );

		$thrown = null;
		try {
			$this->submit_in_spanish( $form_id );
		} catch ( \RuntimeException $e ) {
			$thrown = $e;
		}
		remove_filter( 'srfm_email_notification', $throw, 100 );

		$this->assertInstanceOf( \RuntimeException::class, $thrown );
		$this->assertSame( 'en', $stub->language, 'The request language must be restored when sending throws.' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Entry logs are read by the site's admins, so they are written in the site's default
	 * language while the email itself is in the visitor's, whatever the request's own is.
	 *
	 * @dataProvider mail_result_provider
	 * @param bool   $sent     Whether the mailer accepts the email.
	 * @param string $request  Language of the submit request.
	 * @param string $expected Start of the logged result.
	 */
	public function test_handle_form_entry_logs_in_the_default_language( $sent, $request, $expected ) {
		$stub           = $this->use_language_stub();
		$stub->language = $request;

		$form_id = $this->create_multilingual_form( true );
		$gettext = static function ( $translation ) use ( $stub ) {
			return 'es' === $stub->language ? 'ES: ' . $translation : $translation;
		};
		$result  = static function () use ( $sent ) {
			return $sent;
		};
		add_filter( 'gettext', $gettext );
		add_filter( 'pre_wp_mail', $result, 100 );

		[ $response, $mail ] = $this->submit_in_spanish( $form_id );

		remove_filter( 'pre_wp_mail', $result, 100 );
		remove_filter( 'gettext', $gettext );

		$entry_id = Helper::get_integer_value( $response['data']['submission_id'] );
		$logs     = EntriesTable::get( $entry_id )['logs'];

		$this->assertSame( 'ES: notification_0_subject', $mail[0]['subject'] );
		$this->assertSame( 'Email notification passed to the sending server', $logs[0]['title'] );
		$this->assertStringStartsWith( $expected, $logs[0]['messages'][0] );
		$this->assertStringNotContainsString( 'ES: ', wp_json_encode( $logs ) );
		$this->assertSame( $request, $stub->language, 'The request language must be restored.' );

		EntriesTable::delete( $entry_id );
		wp_delete_post( $form_id, true );
	}

	/**
	 * Whether the mailer accepts the email, the request's language, and how the logged result starts.
	 *
	 * @return array<string,array{0:bool,1:string,2:string}>
	 */
	public function mail_result_provider() {
		return [
			'sent'                           => [ true, 'en', 'Email notification recipient:' ],
			'rejected'                       => [ false, 'en', 'Email server was unable to send the email notification.' ],
			'sent, request in Spanish'       => [ true, 'es', 'Email notification recipient:' ],
			'rejected, request in Spanish'   => [ false, 'es', 'Email server was unable to send the email notification.' ],
		];
	}

	/**
	 * Both submission paths: entries stored and not stored.
	 *
	 * @return array<string,array{0:bool}>
	 */
	public function stores_entries_provider() {
		return [
			'entry stored'     => [ true ],
			'entry not stored' => [ false ],
		];
	}

	/**
	 * The submission language is stored on the entry, so a later resend can
	 * send the notification in the same language.
	 */
	public function test_handle_form_entry_stores_the_visitor_language_on_the_entry() {
		$this->use_language_stub();
		$form_id = $this->create_multilingual_form( true );

		[ $response ] = $this->submit_in_spanish( $form_id );

		$entry_id = Helper::get_integer_value( $response['data']['submission_id'] );
		$extras   = Helper::get_array_value( EntriesTable::get( $entry_id )['extras'] );

		$this->assertSame( 'es', $extras['language'] ?? null );

		EntriesTable::delete( $entry_id );
		wp_delete_post( $form_id, true );
	}

	/**
	 * The compact address map reaches srfm_before_submission only for the form's own
	 * address blocks, as scalars, and never replaces a validated field.
	 *
	 * Runs the no-store branch so the response returns without a stored entry; the
	 * map is applied in prepare_submission_data(), before the store/no-store split.
	 */
	public function test_handle_form_entry_limits_compact_addresses_to_address_blocks() {
		$form_id = $this->make_compact_address_form(
			'<!-- wp:srfm/input {"block_id":"ref11111","slug":"reference","label":"Reference"} /-->'
			. '<!-- wp:srfm/address {"block_id":"addr1111","slug":"home-address"} -->'
			. '<!-- wp:srfm/input {"block_id":"line1111","slug":"address-line-1","label":"Line 1"} /-->'
			. '<!-- /wp:srfm/address -->'
			. '<!-- wp:srfm/address {"block_id":"addr2222","slug":"work-address"} /-->'
		);

		$hook_data = $this->submit_with_compact_addresses(
			$form_id,
			[
				'reference'    => 'overridden',
				'invented'     => 'extra',
				'home-address' => '1 Main St, Springfield',
				'work-address' => [ 'nested' => 'value' ],
			]
		);

		$this->assertSame( 'original', $hook_data['reference'] ?? null, 'a validated field keeps its submitted value' );
		$this->assertArrayNotHasKey( 'invented', $hook_data, 'a key that is not an address block is dropped' );
		$this->assertSame( '1 Main St, Springfield', $hook_data['home-address'] ?? null, 'a real address block keeps its compact string' );
		$this->assertArrayNotHasKey( 'work-address', $hook_data, 'a non-scalar address value is dropped' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Without an active multilingual plugin there is no language to keep.
	 */
	public function test_handle_form_entry_stores_no_language_without_a_multilingual_plugin() {
		$form_id = $this->create_multilingual_form( true );

		[ $response ] = $this->submit_in_spanish( $form_id );

		$entry_id = Helper::get_integer_value( $response['data']['submission_id'] );
		$extras   = Helper::get_array_value( EntriesTable::get( $entry_id )['extras'] );

		$this->assertArrayNotHasKey( 'language', $extras );

		EntriesTable::delete( $entry_id );
		wp_delete_post( $form_id, true );
	}

	/**
	 * A srfm_before_entry_data filter that replaces extras keeps its own keys
	 * and does not drop the stored language.
	 */
	public function test_handle_form_entry_keeps_the_language_when_a_filter_replaces_extras() {
		$this->use_language_stub();
		$form_id = $this->create_multilingual_form( true );
		$replace = static function ( $data ) {
			$data['extras'] = [ 'site_key' => 'kept' ];
			return $data;
		};
		add_filter( 'srfm_before_entry_data', $replace );

		[ $response ] = $this->submit_in_spanish( $form_id );

		remove_filter( 'srfm_before_entry_data', $replace );

		$entry_id = Helper::get_integer_value( $response['data']['submission_id'] );
		$extras   = Helper::get_array_value( EntriesTable::get( $entry_id )['extras'] );

		$this->assertSame( 'es', $extras['language'] ?? null );
		$this->assertSame( 'kept', $extras['site_key'] ?? null );

		EntriesTable::delete( $entry_id );
		wp_delete_post( $form_id, true );
	}

	/**
	 * The stored-entry path hands srfm_form_submit the same limited map: the address
	 * block's compact value, no invented key, and the validated field untouched.
	 */
	public function test_handle_form_entry_limits_compact_addresses_in_stored_entry_submit_data() {
		$form_id = $this->make_compact_address_form(
			'<!-- wp:srfm/input {"block_id":"ref11111","slug":"reference","label":"Reference"} /-->'
			. '<!-- wp:srfm/address {"block_id":"addr1111","slug":"home-address"} /-->'
		);
		delete_post_meta( $form_id, '_srfm_compliance' );

		$captured = null;
		$capture  = static function ( $response ) use ( &$captured ) {
			$captured = $response;
		};
		add_action( 'srfm_form_submit', $capture );
		$response = $this->form_submit->handle_form_entry(
			[
				'form-id'                                          => (string) $form_id,
				$this->make_field_key( 'ref11111', 'Reference', 'reference' ) => 'original',
				'srfm_addresses'                                   => wp_slash(
					wp_json_encode(
						[
							'reference'    => 'overridden',
							'invented'     => 'extra',
							'home-address' => '1 Main St, Springfield',
						]
					)
				),
			]
		);
		remove_action( 'srfm_form_submit', $capture );

		$this->assertNotEmpty( $captured['entry_id'] ?? null, 'Precondition: the entry was stored.' );
		$this->assertSame(
			[
				'reference'    => 'original',
				'home-address' => '1 Main St, Springfield',
			],
			$captured['data']
		);

		EntriesTable::delete( Helper::get_integer_value( $response['data']['submission_id'] ) );
		wp_delete_post( $form_id, true );
	}

	/**
	 * A form with no address block takes nothing from the compact address map, and the
	 * map from one submission does not carry into the next on the same instance.
	 */
	public function test_handle_form_entry_ignores_compact_addresses_without_address_blocks() {
		$form_id = $this->make_compact_address_form(
			'<!-- wp:srfm/input {"block_id":"ref11111","slug":"reference","label":"Reference"} /-->'
		);

		$hook_data = $this->submit_with_compact_addresses(
			$form_id,
			[
				'reference'    => 'overridden',
				'home-address' => '1 Main St',
			]
		);

		$this->assertSame( [ 'reference' => 'original' ], $hook_data );

		$this->assertSame( [ 'reference' => 'original' ], $this->submit_with_compact_addresses( $form_id, null ), 'nothing carries over from the previous submission' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * get_compact_addresses() fails closed on every malformed input.
	 */
	public function test_get_compact_addresses() {
		$form_id = $this->make_compact_address_form( '<!-- wp:srfm/address {"block_id":"addr1111","slug":"home-address"} /-->' );
		$get     = function ( $raw, $id = null ) use ( $form_id ) {
			return $this->call_private_method( $this->form_submit, 'get_compact_addresses', [ $raw, $id ?? $form_id ] );
		};

		$this->assertSame( [ 'home-address' => '1 Main St' ], $get( wp_slash( '{"home-address":"1 Main St"}' ) ) );
		$this->assertSame( [ 'home-address' => '7' ], $get( '{"home-address":7}' ), 'a numeric value is kept as a string' );
		$this->assertSame( [], $get( '' ), 'absent' );
		$this->assertSame( [], $get( [ 'home-address' => 'x' ] ), 'not a string' );
		$this->assertSame( [], $get( 'not json' ), 'undecodable' );
		$this->assertSame( [], $get( '"home-address"' ), 'decodes to a scalar' );
		$this->assertSame( [], $get( '{"home-address":null}' ), 'null value' );
		$this->assertSame( [], $get( '{"home-address":"x"}', 0 ), 'no form' );
		$this->assertSame( [], $get( '{"home-address":"x"}', $form_id + 999 ), 'another form' );

		$limit = static fn() => 1000;
		add_filter( 'srfm_max_sanitize_cost', $limit );
		$over = $get( wp_slash( '{"home-address":"' . str_repeat( '\\u00254', 20 ) . '"}' ) );
		remove_filter( 'srfm_max_sanitize_cost', $limit );
		$this->assertSame( [], $over, 'over the sanitizing limit once decoded' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * A published no-store form with the given block markup.
	 *
	 * @param string $content Block markup.
	 * @return int
	 */
	private function make_compact_address_form( $content ) {
		$form_id = wp_insert_post(
			[
				'post_type'    => 'sureforms_form',
				'post_status'  => 'publish',
				'post_title'   => 'Compact Address Form',
				'post_content' => $content,
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_compliance',
			[
				[
					'gdpr'                 => true,
					'do_not_store_entries' => true,
				],
			]
		);

		return $form_id;
	}

	/**
	 * Submit `reference=original` plus an optional compact address map, and return
	 * the data srfm_before_submission received.
	 *
	 * @param int                $form_id   Form id.
	 * @param array<mixed>|null  $addresses Map to send as srfm_addresses, or null to omit it.
	 * @return array<mixed>|null
	 */
	private function submit_with_compact_addresses( $form_id, $addresses ) {
		$form_data = [
			'form-id'                                          => (string) $form_id,
			$this->make_field_key( 'ref11111', 'Reference', 'reference' ) => 'original',
		];
		if ( null !== $addresses ) {
			$form_data['srfm_addresses'] = wp_slash( wp_json_encode( $addresses ) );
		}

		$captured = null;
		$capture  = static function ( $data ) use ( &$captured ) {
			$captured = $data['data'];
		};
		add_action( 'srfm_before_submission', $capture );
		$this->form_submit->handle_form_entry( $form_data );
		remove_action( 'srfm_before_submission', $capture );

		return $captured;
	}

	/**
	 * Costly request data is refused before the token or anything else is sanitized.
	 *
	 * @dataProvider data_public_routes_refuse_costly_requests
	 *
	 * @param array<string,string> $post Request data.
	 */
	public function test_field_unique_validation_refuses_costly_requests( $post ) {
		$sanitized = 0;
		$count     = static function ( $value ) use ( &$sanitized ) {
			++$sanitized;
			return $value;
		};
		foreach ( [ 'field_unique_validation' ] as $method ) {
			$_POST  = $post;
			$output = '';
			add_filter( 'sanitize_text_field', $count );
			ob_start();
			try {
				$this->form_submit->$method();
			} catch ( \WPDieException $e ) {
				$output = (string) ob_get_contents();
			}
			ob_end_clean();
			remove_filter( 'sanitize_text_field', $count );
			$_POST = [];

			$this->assertStringContainsString( 'too long', $output, $method );
			$this->assertSame( 0, $sanitized, $method );
		}
	}

	/**
	 * Data: the costly part is the token, a value, a value named like a textarea, or a name.
	 *
	 * @return array<string,array{0:array<string,string>}>
	 */
	public function data_public_routes_refuse_costly_requests() {
		// Long enough to be refused, short enough to fail in seconds without the check.
		$costly = str_repeat( '%0', 11000 ) . str_repeat( 'd', 11000 );
		return [
			'token'                => [ [ 'token' => $costly ] ],
			'value'                => [ [ 'customer_name' => $costly ] ],
			'textarea-named value' => [ [ 'srfm-textarea-x-lbl-y' => $costly ] ],
			'field name'           => [ [ $costly => 'x' ] ],
		];
	}
}
