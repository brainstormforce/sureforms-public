<?php
/**
 * Class Test_AI_Form_Builder
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\AI_Form_Builder\AI_Form_Builder;

class Test_AI_Form_Builder extends TestCase {

	protected $ai_form_builder;

	protected function setUp(): void {
		$this->ai_form_builder = new AI_Form_Builder();
	}

	public function test_class_exists() {
		$this->assertTrue( class_exists( 'SRFM\Inc\AI_Form_Builder\AI_Form_Builder' ) );
	}

	public function test_generate_ai_form_method_exists() {
		$this->assertTrue( method_exists( $this->ai_form_builder, 'generate_ai_form' ) );
	}

	/**
	 * A reconnect_required answer reaches the user as the reconnect message,
	 * not as "the AI did not return a form".
	 */
	public function test_generate_ai_form_reports_reconnect_required() {
		$filter = static function () {
			return [
				'response' => [ 'code' => 401 ],
				'body'     => wp_json_encode( [ 'code' => 'reconnect_required' ] ),
				'headers'  => [],
			];
		};
		add_filter( 'pre_http_request', $filter );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/generate-ai-form' );
		$request->set_param( 'message_array', [ [ 'role' => 'user', 'content' => 'Contact form' ] ] );

		ob_start();
		try {
			$this->ai_form_builder->generate_ai_form( $request );
		} catch ( \WPDieException $e ) {
			$data = (array) json_decode( ob_get_clean(), true );
		} finally {
			remove_filter( 'pre_http_request', $filter );
		}

		if ( ! isset( $data ) ) {
			ob_end_clean();
			$this->fail( 'Expected WPDieException was not thrown.' );
		}

		$this->assertFalse( $data['success'] );
		$this->assertSame( 'reconnect_required', $data['data']['code'] );
		$this->assertStringContainsString( 'reconnect', $data['data']['message'] );
	}
}
