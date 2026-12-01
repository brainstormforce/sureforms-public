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
		delete_option( 'sureforms_usage_optin' );
		delete_option( 'srfm_ai_auth_user_email' );
		wp_delete_user( $this->admin_id );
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
	 * Data provider for the usage opt-in written by the access-key handshake.
	 *
	 * Each row: stored opt-in before the handshake (null = never set),
	 * is_subscribed in the payload (null = key absent), expected stored opt-in after.
	 *
	 * @return array<string, array{0: string|null, 1: mixed, 2: string|false}>
	 */
	public function usage_optin_handshake_provider() {
		return [
			'local opt-out kept on remote true'        => [ 'no', 'true', 'no' ],
			'local opt-out kept on remote bool true'   => [ 'no', true, 'no' ],
			'settings toggle off kept on remote true'  => [ '', 'true', '' ],
			'unset preference filled by remote true'   => [ null, 'true', 'yes' ],
			'unset preference filled by remote false'  => [ null, 'false', '' ],
			'local opt-in turned off by remote false'  => [ 'yes', 'false', '' ],
			'local opt-in kept on remote true'         => [ 'yes', 'true', 'yes' ],
			'missing is_subscribed leaves opt-out'     => [ 'no', null, 'no' ],
			'missing is_subscribed leaves unset'       => [ null, null, false ],
		];
	}

	/**
	 * The handshake may fill an unset usage opt-in or turn it off, but never turn on a stored refusal.
	 *
	 * @dataProvider usage_optin_handshake_provider
	 *
	 * @param string|null  $before        Stored opt-in before the handshake, null for none.
	 * @param mixed        $is_subscribed Payload is_subscribed value, null to omit the key.
	 * @param string|false $expected      Stored opt-in after the handshake.
	 */
	public function test_decrypt_access_key_usage_optin_respects_local_choice( $before, $is_subscribed, $expected ) {
		wp_set_current_user( $this->admin_id );
		delete_option( 'sureforms_usage_optin' );
		if ( null !== $before ) {
			update_option( 'sureforms_usage_optin', $before );
		}

		$payload = [
			'nonce'      => wp_create_nonce( 'ai_auth_nonce' ),
			'user_email' => 'admin@example.com',
		];
		if ( null !== $is_subscribed ) {
			$payload['is_subscribed'] = $is_subscribed;
		}

		$key  = 'abcdefghijklmnop';
		$iv   = '0123456789abcdef';
		$blob = base64_encode( $iv . '::' . openssl_encrypt( wp_json_encode( $payload ), 'AES-256-CBC', $key, 0, $iv ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		ob_start();
		try {
			$this->ai_auth->decrypt_access_key( $blob, $key );
		} catch ( \WPDieException $e ) {
			$data = json_decode( (string) ob_get_clean(), true );
			$this->assertTrue( $data['success'] );
			$this->assertSame( $expected, get_option( 'sureforms_usage_optin', false ) );
			return;
		}
		ob_end_clean();
		$this->fail( 'Expected WPDieException was not thrown.' );
	}
}
