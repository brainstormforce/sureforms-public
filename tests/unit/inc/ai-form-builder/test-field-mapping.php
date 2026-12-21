<?php
/**
 * Class Test_Field_Mapping
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\AI_Form_Builder\Field_Mapping;

class Test_Field_Mapping extends TestCase {

	public function test_generate_gutenberg_fields_empty_request() {
		$request = new WP_REST_Request();
		$request->set_param( 'form_data', [] );

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'srfm_ai_mapping_missing_form_data', $result->get_error_code() );
	}

	/**
	 * Test generate_gutenberg_fields_from_questions handles fields without helpText.
	 */
	public function test_generate_gutenberg_fields_from_questions() {
		$request = new WP_REST_Request();
		$request->set_param(
			'form_data',
			[
				'form' => [
					'formFields' => [
						[
							'label'     => 'Name',
							'fieldType' => 'input',
							'required'  => true,
							// helpText intentionally omitted.
						],
					],
				],
			]
		);

		// Should not produce any PHP warnings for missing helpText.
		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'wp:srfm/input', $result );
	}

	/**
	 * Builds Multiple Choice markup from the given fieldOptions.
	 *
	 * @param array $field_options fieldOptions for one multi-choice field.
	 * @return string
	 */
	private function multi_choice_markup( array $field_options ) {
		$request = new WP_REST_Request();
		$request->set_param(
			'form_data',
			[
				'form' => [
					'formFields' => [
						[
							'label'        => 'Ticket',
							'fieldType'    => 'multi-choice',
							'required'     => false,
							'fieldOptions' => $field_options,
						],
					],
				],
			]
		);

		return Field_Mapping::generate_gutenberg_fields_from_questions( $request );
	}

	/**
	 * A description sent by the AI builder or the Abilities API turns the
	 * descriptions on, or it is stored but never rendered.
	 */
	public function test_generate_gutenberg_fields_from_questions_enables_option_descriptions() {
		$result = $this->multi_choice_markup(
			[
				[
					'optionTitle' => 'Early Bird',
					'description' => '$149 until 1 March<script>x</script>',
				],
				[ 'optionTitle' => 'Standard' ],
			]
		);

		$this->assertStringContainsString( '"showDescriptions":true', $result );
		$this->assertStringContainsString( '"description":"$149 until 1 March"', $result );
		// Every option keeps its own title.
		$this->assertStringContainsString( '"optionTitle":"Standard"', $result );
		$this->assertSame( 1, substr_count( $result, '"optionTitle":"Early Bird"' ) );
	}

	/**
	 * Blank or whitespace-only descriptions leave the toggle at its default.
	 */
	public function test_generate_gutenberg_fields_from_questions_ignores_blank_option_descriptions() {
		$result = $this->multi_choice_markup(
			[
				[
					'optionTitle' => 'Early Bird',
					'description' => '   ',
				],
				[ 'optionTitle' => 'Standard' ],
			]
		);

		$this->assertStringContainsString( 'wp:srfm/multi-choice', $result );
		$this->assertStringNotContainsString( 'showDescriptions', $result );
	}

	/**
	 * Test generate_gutenberg_fields includes helpText when provided.
	 */
	public function test_generate_gutenberg_fields_with_help_text() {
		$request = new WP_REST_Request();
		$request->set_param(
			'form_data',
			[
				'form' => [
					'formFields' => [
						[
							'label'     => 'Email',
							'fieldType' => 'email',
							'required'  => true,
							'helpText'  => 'Enter your email address',
						],
					],
				],
			]
		);

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertNotEmpty( $result );
		$this->assertStringContainsString( 'wp:srfm/email', $result );
		$this->assertStringContainsString( 'Enter your email address', $result );
	}

	/**
	 * Test that a field's className is forwarded into the block attributes.
	 */
	public function test_generate_gutenberg_fields_forwards_class_name() {
		$request = new WP_REST_Request();
		$request->set_param(
			'form_data',
			[
				'form' => [
					'formFields' => [
						[
							'label'     => 'Name',
							'fieldType' => 'input',
							'required'  => true,
							'className' => 'vk-name',
						],
					],
				],
			]
		);

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertStringContainsString( 'wp:srfm/input', $result );
		$this->assertStringContainsString( '"className"', $result );
		$this->assertStringContainsString( 'vk-name', $result );
	}

	/**
	 * Test that an empty/blank className is not added to the block attributes.
	 */
	public function test_generate_gutenberg_fields_skips_blank_class_name() {
		$request = new WP_REST_Request();
		$request->set_param(
			'form_data',
			[
				'form' => [
					'formFields' => [
						[
							'label'     => 'Name',
							'fieldType' => 'input',
							'required'  => true,
							'className' => '   ',
						],
					],
				],
			]
		);

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertStringContainsString( 'wp:srfm/input', $result );
		$this->assertStringNotContainsString( '"className"', $result );
	}

	/**
	 * Test that form_data set to a non-array value returns the
	 * srfm_ai_mapping_invalid_form_data error code.
	 */
	public function test_invalid_form_data_returns_wp_error() {
		$request = new WP_REST_Request();
		$request->set_param( 'form_data', 'not-an-array' );

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'srfm_ai_mapping_invalid_form_data', $result->get_error_code() );
	}

	/**
	 * Test that a missing or empty form key returns the
	 * srfm_ai_mapping_missing_form error code.
	 */
	public function test_missing_form_returns_wp_error() {
		$request = new WP_REST_Request();
		$request->set_param(
			'form_data',
			[
				// 'form' key intentionally absent.
				'meta' => [ 'something' => 'else' ],
			]
		);

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'srfm_ai_mapping_missing_form', $result->get_error_code() );
	}

	/**
	 * Test that an empty or missing formFields array returns the
	 * srfm_ai_mapping_missing_form_fields error code.
	 */
	public function test_missing_form_fields_returns_wp_error() {
		$request = new WP_REST_Request();
		$request->set_param(
			'form_data',
			[
				'form' => [
					'formTitle'  => 'Untitled',
					'formFields' => [],
				],
			]
		);

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'srfm_ai_mapping_missing_form_fields', $result->get_error_code() );
	}

	/**
	 * Test that a malformed individual field returns the
	 * srfm_ai_mapping_invalid_field error code.
	 */
	public function test_invalid_field_returns_wp_error() {
		$request = new WP_REST_Request();
		$request->set_param(
			'form_data',
			[
				'form' => [
					'formFields' => [
						// Non-array entry breaks the per-field invariant.
						'not-a-field-array',
					],
				],
			]
		);

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'srfm_ai_mapping_invalid_field', $result->get_error_code() );
	}

	/**
	 * Test that the WP_Error returned for missing form data carries the
	 * documented HTTP status (400) so the REST layer surfaces it.
	 */
	public function test_wp_error_carries_400_status() {
		$request = new WP_REST_Request();
		$request->set_param( 'form_data', [] );

		$result = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$this->assertInstanceOf( WP_Error::class, $result );
		$data = $result->get_error_data();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'status', $data );
		$this->assertSame( 400, $data['status'] );
	}

	/**
	 * Business fields follow the site's plan tier, which Pro 2.13.1 reports
	 * through SRFM_PRO_PRODUCT rather than a per-tier loader class.
	 */
	public function test_has_business_fields_follows_the_site_tier() {
		if ( defined( 'SRFM_PRO_VER' ) ) {
			$this->markTestSkipped( 'Pro is loaded in this run.' );
		}

		$method = new ReflectionMethod( Field_Mapping::class, 'has_business_fields' );
		$method->setAccessible( true );

		$this->assertFalse( $method->invoke( null ), 'Without Pro there are no Business fields.' );

		$business = static fn() => 'business';
		add_filter( 'srfm_pro_tier', $business );
		$this->assertTrue( $method->invoke( null ), 'A Business plan emits Business fields.' );
		remove_filter( 'srfm_pro_tier', $business );

		$pro = static fn() => 'pro';
		add_filter( 'srfm_pro_tier', $pro );
		$this->assertFalse( $method->invoke( null ), 'The Pro plan does not include Business fields.' );
		remove_filter( 'srfm_pro_tier', $pro );
	}

	/**
	 * Text of a field, or of a field inside it, stays inside the block comment and reads back as it was sent.
	 */
	public function test_field_text_stays_inside_the_block_markup() {
		$text    = 'A & "B" --> <b>C</b>';
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param( 'form_data', [ 'form' => [ 'formFields' => [
			[ 'label' => $text, 'fieldType' => 'input' ],
			[ 'label' => 'Address', 'fieldType' => 'address', 'innerFields' => [ [ 'label' => $text, 'fieldType' => 'input' ] ] ],
		] ] ] );

		$markup = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		$blocks = array_values( array_filter( parse_blocks( $markup ), static fn( $block ) => null !== $block['blockName'] ) );

		$this->assertStringNotContainsString( '<b>', $markup );
		$this->assertCount( 2, $blocks );
		$this->assertSame( sanitize_text_field( $text ), sanitize_text_field( $blocks[0]['attrs']['label'] ) );
		$this->assertSame( sanitize_text_field( $text ), sanitize_text_field( $blocks[1]['innerBlocks'][0]['attrs']['label'] ) );
	}

	/**
	 * A slider keeps decimal limits and steps.
	 */
	public function test_slider_keeps_decimals() {
		add_filter( 'srfm_ai_field_mapping_has_pro', '__return_true' );
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param( 'form_data', [ 'form' => [ 'formFields' => [ [ 'label' => 'Rate', 'fieldType' => 'slider', 'min' => 1, 'max' => 2.5, 'step' => 0.5 ] ] ] ] );
		$markup = Field_Mapping::generate_gutenberg_fields_from_questions( $request );
		remove_filter( 'srfm_ai_field_mapping_has_pro', '__return_true' );

		$this->assertStringContainsString( '"min":1,"max":2.5,"step":0.5', $markup );
	}
}
