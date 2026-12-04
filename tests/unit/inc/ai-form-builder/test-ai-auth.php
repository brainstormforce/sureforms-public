<?php
/**
 * Class Test_AI_Auth
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\AI_Form_Builder\AI_Auth;

class Test_AI_Auth extends TestCase {

	protected $ai_auth;

	/**
	 * Admin user ID for tests that need authentication.
	 *
	 * @var int
	 */
	protected $admin_id;

	protected function setUp(): void {
		$this->ai_auth  = new AI_Auth();
		$this->admin_id = wp_insert_user(
			[
				'user_login' => 'ai_auth_admin_' . wp_rand(),
				'user_pass'  => 'test',
				'role'       => 'administrator',
			]
		);
	}

	protected function tearDown(): void {
		wp_set_current_user( 0 );
		delete_transient( 'srfm_ai_auth_key_' . $this->admin_id );
		wp_delete_user( $this->admin_id );
		delete_option( 'srfm_ai_auth_user_email' );
		delete_option( 'sureforms_usage_optin' );
	}

	public function test_decrypt_access_key_empty_data() {
		$result = $this->ai_auth->decrypt_access_key( '', 'somekey' );
		$this->assertFalse( $result );
	}

	public function test_decrypt_access_key_method_exists() {
		$this->assertTrue( method_exists( $this->ai_auth, 'decrypt_access_key' ) );
	}

	/**
	 * Test that get_auth_url rejects requests without a valid nonce.
	 */
	public function test_get_auth_url_rejects_invalid_nonce() {
		$request = new \WP_REST_Request( 'GET', '/sureforms/v1/ai-auth' );

		ob_start();
		try {
			$this->ai_auth->get_auth_url( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );
			$this->assertIsArray( $data );
			$this->assertFalse( $data['success'] );
			return;
		}
		ob_end_clean();
		$this->fail( 'Expected WPDieException was not thrown.' );
	}

	/**
	 * Test that get_auth_url stores a transient and returns a billing portal URL.
	 */
	public function test_get_auth_url_stores_transient_and_returns_url() {
		wp_set_current_user( $this->admin_id );
		$nonce = wp_create_nonce( 'wp_rest' );

		$request = new \WP_REST_Request( 'GET', '/sureforms/v1/ai-auth' );
		$request->set_header( 'X-WP-Nonce', $nonce );

		ob_start();
		try {
			$this->ai_auth->get_auth_url( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );
			$this->assertIsArray( $data );
			$this->assertTrue( $data['success'] );
			$this->assertStringContainsString( 'auth/?token=', $data['data'] );

			// Verify transient was stored with a 16-char key.
			$stored_key = get_transient( 'srfm_ai_auth_key_' . $this->admin_id );
			$this->assertNotEmpty( $stored_key );
			$this->assertEquals( 16, strlen( $stored_key ) );
			return;
		}
		ob_end_clean();
		$this->fail( 'Expected WPDieException was not thrown.' );
	}

	/**
	 * Test that handle_access_key rejects requests without a valid nonce.
	 */
	public function test_handle_access_key_rejects_invalid_nonce() {
		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/ai-auth/access-key' );

		ob_start();
		try {
			$this->ai_auth->handle_access_key( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );
			$this->assertIsArray( $data );
			$this->assertFalse( $data['success'] );
			return;
		}
		ob_end_clean();
		$this->fail( 'Expected WPDieException was not thrown.' );
	}

	/**
	 * Test that handle_access_key rejects an empty body.
	 */
	public function test_handle_access_key_rejects_empty_body() {
		wp_set_current_user( $this->admin_id );
		$nonce = wp_create_nonce( 'wp_rest' );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/ai-auth/access-key' );
		$request->set_header( 'X-WP-Nonce', $nonce );
		// Empty body — no JSON payload.

		ob_start();
		try {
			$this->ai_auth->handle_access_key( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );
			$this->assertIsArray( $data );
			$this->assertFalse( $data['success'] );
			return;
		}
		ob_end_clean();
		$this->fail( 'Expected WPDieException was not thrown.' );
	}

	/**
	 * Test that handle_access_key rejects when auth session has expired (no transient).
	 */
	public function test_handle_access_key_rejects_expired_session() {
		wp_set_current_user( $this->admin_id );
		$nonce = wp_create_nonce( 'wp_rest' );

		// Ensure no transient exists.
		delete_transient( 'srfm_ai_auth_key_' . $this->admin_id );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/ai-auth/access-key' );
		$request->set_header( 'X-WP-Nonce', $nonce );
		$request->set_body( wp_json_encode( [ 'accessKey' => 'some-encrypted-data' ] ) );

		ob_start();
		try {
			$this->ai_auth->handle_access_key( $request );
		} catch ( \WPDieException $e ) {
			$output = ob_get_clean();
			$data   = json_decode( $output, true );
			$this->assertIsArray( $data );
			$this->assertFalse( $data['success'] );
			$this->assertStringContainsString( 'expired', $data['data']['message'] );
			return;
		}
		ob_end_clean();
		$this->fail( 'Expected WPDieException was not thrown.' );
	}

	/**
	 * Build an access key exactly as the billing portal does: random 16-char IV,
	 * AES-256-CBC with the site's own key, "IV::ciphertext", base64.
	 *
	 * @param array  $payload Payload.
	 * @param string $key     The site's key.
	 * @return string
	 */
	private function build_access_key( $payload, $key ) {
		$iv        = bin2hex( random_bytes( 8 ) );
		$encrypted = openssl_encrypt( wp_json_encode( $payload ), 'AES-256-CBC', $key, 0, $iv );
		return base64_encode( $iv . '::' . $encrypted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Run decrypt_access_key() and return the JSON it sends.
	 *
	 * @param string $access_key Access key.
	 * @param string $key        Key.
	 * @return array
	 */
	private function run_decrypt( $access_key, $key ) {
		ob_start();
		try {
			$this->ai_auth->decrypt_access_key( $access_key, $key );
		} catch ( \WPDieException $e ) {
			return (array) json_decode( ob_get_clean(), true );
		}
		ob_end_clean();
		$this->fail( 'Expected WPDieException was not thrown.' );
	}

	/**
	 * A billing-portal payload with account_ref is stored, without the nonce.
	 */
	public function test_decrypt_access_key_stores_account_ref() {
		wp_set_current_user( $this->admin_id );
		delete_option( 'srfm_ai_auth_user_email' );
		$key = wp_generate_password( 16, false );
		$ref = wp_generate_uuid4();

		$data = $this->run_decrypt(
			$this->build_access_key(
				[
					'user_email'    => 'owner@example.com',
					'account_ref'   => $ref,
					'nonce'         => wp_create_nonce( 'ai_auth_nonce' ),
					'is_subscribed' => false,
				],
				$key
			),
			$key
		);

		$this->assertTrue( $data['success'] );
		$stored = get_option( 'srfm_ai_auth_user_email' );
		$this->assertSame( $ref, $stored['account_ref'] );
		$this->assertArrayNotHasKey( 'nonce', $stored );
		$this->assertTrue( \SRFM\Inc\AI_Form_Builder\AI_Helper::is_account_connected() );

		delete_option( 'srfm_ai_auth_user_email' );
	}

	/**
	 * A malformed account_ref is refused, even next to an email: the connection
	 * would not reach the account tier, so reporting success would mislead.
	 */
	public function test_decrypt_access_key_drops_malformed_account_ref() {
		wp_set_current_user( $this->admin_id );
		delete_option( 'srfm_ai_auth_user_email' );
		$key = wp_generate_password( 16, false );

		$data = $this->run_decrypt(
			$this->build_access_key(
				[
					'user_email'  => 'owner@example.com',
					'account_ref' => 'not-a-uuid',
					'nonce'       => wp_create_nonce( 'ai_auth_nonce' ),
				],
				$key
			),
			$key
		);

		$this->assertFalse( $data['success'] );
		$this->assertFalse( get_option( 'srfm_ai_auth_user_email' ) );
	}

	/**
	 * An email-only payload (a store without account_ref) is refused instead of
	 * saved as a connection that cannot reach the account tier.
	 */
	public function test_decrypt_access_key_rejects_email_without_account_ref() {
		wp_set_current_user( $this->admin_id );
		delete_option( 'srfm_ai_auth_user_email' );
		$key = wp_generate_password( 16, false );

		$data = $this->run_decrypt(
			$this->build_access_key(
				[
					'user_email' => 'owner@example.com',
					'nonce'      => wp_create_nonce( 'ai_auth_nonce' ),
				],
				$key
			),
			$key
		);

		$this->assertFalse( $data['success'] );
		$this->assertFalse( get_option( 'srfm_ai_auth_user_email' ) );
	}

	/**
	 * After the cutoff the billing portal can drop the email: a payload with
	 * only account_ref still connects.
	 */
	public function test_decrypt_access_key_accepts_account_ref_without_email() {
		wp_set_current_user( $this->admin_id );
		delete_option( 'srfm_ai_auth_user_email' );
		$key = wp_generate_password( 16, false );
		$ref = wp_generate_uuid4();

		$data = $this->run_decrypt(
			$this->build_access_key(
				[
					'account_ref' => $ref,
					'nonce'       => wp_create_nonce( 'ai_auth_nonce' ),
				],
				$key
			),
			$key
		);

		$this->assertTrue( $data['success'] );
		$this->assertSame( $ref, get_option( 'srfm_ai_auth_user_email' )['account_ref'] );

		delete_option( 'srfm_ai_auth_user_email' );
	}

	/**
	 * A payload with neither an email nor a valid account_ref is refused.
	 */
	public function test_decrypt_access_key_rejects_payload_without_account_details() {
		wp_set_current_user( $this->admin_id );
		delete_option( 'srfm_ai_auth_user_email' );
		$key = wp_generate_password( 16, false );

		$data = $this->run_decrypt(
			$this->build_access_key(
				[
					'account_ref' => 'not-a-uuid',
					'nonce'       => wp_create_nonce( 'ai_auth_nonce' ),
				],
				$key
			),
			$key
		);

		$this->assertFalse( $data['success'] );
		$this->assertFalse( get_option( 'srfm_ai_auth_user_email' ) );
	}
}
