<?php
/**
 * Tests for Form_Field_Schema trait.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Abilities\Forms\Update_Form;

/**
 * Test_Form_Field_Schema class.
 *
 * Uses Update_Form as a concrete class that uses the Form_Field_Schema trait.
 */
class Test_Form_Field_Schema extends TestCase {

	/**
	 * Ability instance that uses the trait.
	 *
	 * @var Update_Form
	 */
	protected $ability;

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ability = new Update_Form();
	}

	/**
	 * Test sanitize_form_fields sanitizes field data.
	 */
	public function test_sanitize_form_fields() {
		$reflection = new \ReflectionMethod( $this->ability, 'sanitize_form_fields' );
		$reflection->setAccessible( true );
		$result = $reflection->invoke( $this->ability, [] );
		$this->assertIsArray( $result );
	}

	/**
	 * Option descriptions are serialized into block markup like the titles are,
	 * so they go through the same sanitizer on the way in.
	 */
	public function test_sanitize_form_fields_sanitizes_option_descriptions() {
		$reflection = new \ReflectionMethod( $this->ability, 'sanitize_form_fields' );
		$reflection->setAccessible( true );

		$result = $reflection->invoke(
			$this->ability,
			[
				[
					'fieldType'    => 'multi-choice',
					'fieldOptions' => [
						[
							'optionTitle' => 'Early Bird',
							'description' => '<script>alert(1)</script>$149',
						],
					],
				],
			]
		);

		$this->assertSame( '$149', $result[0]['fieldOptions'][0]['description'] );
	}

	/**
	 * Test get_form_field_schema returns array with expected field types.
	 */
	public function test_get_form_field_schema() {
		// Access the protected method via reflection.
		$reflection = new \ReflectionMethod( $this->ability, 'get_form_field_schema' );
		$reflection->setAccessible( true );
		$schema = $reflection->invoke( $this->ability );

		$this->assertIsArray( $schema );
		$this->assertArrayHasKey( 'label', $schema );
		$this->assertArrayHasKey( 'fieldType', $schema );

		// Verify fieldType has enum with expected block types.
		$field_type_enum = $schema['fieldType']['enum'];
		$this->assertContains( 'input', $field_type_enum );
		$this->assertContains( 'email', $field_type_enum );
		$this->assertContains( 'textarea', $field_type_enum );
		$this->assertContains( 'number', $field_type_enum );
		$this->assertContains( 'dropdown', $field_type_enum );
	}

	/**
	 * Test the schema exposes a string `className` property.
	 */
	public function test_schema_exposes_class_name_property() {
		$reflection = new \ReflectionMethod( $this->ability, 'get_form_field_schema' );
		$reflection->setAccessible( true );
		$schema = $reflection->invoke( $this->ability );

		$this->assertArrayHasKey( 'className', $schema );
		$this->assertSame( 'string', $schema['className']['type'] );
	}

	/**
	 * Test sanitize_form_fields preserves a valid single className.
	 */
	public function test_sanitize_form_fields_preserves_single_class() {
		$reflection = new \ReflectionMethod( $this->ability, 'sanitize_form_fields' );
		$reflection->setAccessible( true );
		$result = $reflection->invoke(
			$this->ability,
			[
				[
					'label'     => 'Name',
					'className' => 'vk-0',
				],
			]
		);
		$this->assertSame( 'vk-0', $result[0]['className'] );
	}

	/**
	 * Test sanitize_form_fields keeps multiple space-separated classes.
	 */
	public function test_sanitize_form_fields_preserves_multiple_classes() {
		$reflection = new \ReflectionMethod( $this->ability, 'sanitize_form_fields' );
		$reflection->setAccessible( true );
		$result = $reflection->invoke(
			$this->ability,
			[
				[
					'label'     => 'Name',
					'className' => '  vk-0   highlight ',
				],
			]
		);
		$this->assertSame( 'vk-0 highlight', $result[0]['className'] );
	}

	/**
	 * Test sanitize_form_fields strips invalid CSS-class characters per token.
	 */
	public function test_sanitize_form_fields_strips_invalid_class_chars() {
		$reflection = new \ReflectionMethod( $this->ability, 'sanitize_form_fields' );
		$reflection->setAccessible( true );
		$result = $reflection->invoke(
			$this->ability,
			[
				[
					'label'     => 'Name',
					'className' => 'vk-0! <bad> ok_2',
				],
			]
		);
		// sanitize_html_class drops disallowed chars: "vk-0!" -> "vk-0", "<bad>" -> "bad", "ok_2" kept.
		$this->assertSame( 'vk-0 bad ok_2', $result[0]['className'] );
	}

	/**
	 * Test the schema declares the slug and the payment settings Field_Mapping reads.
	 */
	public function test_schema_exposes_slug_and_payment_properties() {
		$reflection = new \ReflectionMethod( $this->ability, 'get_form_field_schema' );
		$reflection->setAccessible( true );
		$schema = $reflection->invoke( $this->ability );

		$this->assertSame( 'string', $schema['slug']['type'] );
		$this->assertSame( [ 'one-time', 'subscription', 'both' ], $schema['paymentType']['enum'] );
		// Only amount types Field_Mapping saves; anything else is stored as a fixed charge.
		$this->assertSame( \SRFM\Inc\Payments\Payment_Helper::SUPPORTED_AMOUNT_TYPES, $schema['amountType']['enum'] );
		$this->assertSame( \SRFM\Inc\Payments\Payment_Helper::SUPPORTED_AMOUNT_TYPES, $schema['oneTimeAmountType']['enum'] );
		$this->assertSame( \SRFM\Inc\Payments\Payment_Helper::SUPPORTED_AMOUNT_TYPES, $schema['subscriptionAmountType']['enum'] );
		$this->assertStringNotContainsString( 'user-choice', wp_json_encode( $schema ) );
		$this->assertSame( 'number', $schema['fixedAmount']['type'] );
		$this->assertSame( [ 'day', 'week', 'month', 'quarter', 'year' ], $schema['subscriptionPlan']['properties']['interval']['enum'] );
		foreach ( [ 'customerNameField', 'customerEmailField', 'variableAmountField', 'oneTimeFixedAmount', 'subscriptionFixedAmount', 'defaultPaymentChoice' ] as $key ) {
			$this->assertArrayHasKey( $key, $schema );
		}
	}

	/**
	 * Text settings are added to the field types that have them, as plain text.
	 */
	public function test_add_text_settings() {
		$add = fn( $field ) => $this->ability->add_text_settings( [], $field );

		$this->assertSame(
			[ 'isUnique' => true, 'defaultValue' => 'Hi', 'textLength' => 8 ],
			$add( [ 'fieldType' => 'input', 'isUnique' => true, 'defaultValue' => '<b>Hi</b>', 'textLength' => 8 ] )
		);
		$this->assertSame( [ 'maxLength' => 8 ], $add( [ 'fieldType' => 'textarea', 'textLength' => 8 ] ) );
		$this->assertSame( [], $add( [ 'fieldType' => 'checkbox', 'isUnique' => true, 'defaultValue' => 'Hi', 'textLength' => 8 ] ) );
	}

	/**
	 * The text settings reach the markup, and the hook that adds them does not outlive the call.
	 */
	public function test_fields_markup() {
		$method = new \ReflectionMethod( $this->ability, 'fields_markup' );
		$method->setAccessible( true );
		$markup = $method->invoke( $this->ability, [ [ 'label' => 'Code', 'fieldType' => 'input', 'textLength' => 8 ] ] );

		$this->assertSame( 8, parse_blocks( $markup )[0]['attrs']['textLength'] );
		$this->assertFalse( has_filter( 'srfm_ai_form_builder_modify_merged_attributes', [ $this->ability, 'add_text_settings' ] ) );
	}

	/**
	 * Field widths are the ones the editor offers.
	 */
	public function test_field_widths() {
		$ability = new \SRFM\Inc\Abilities\Forms\Create_Form();
		$schema  = $ability->get_input_schema()['properties']['formFields']['items']['properties']['fieldWidth'];

		$this->assertTrue( rest_validate_value_from_schema( 50, $schema ) );
		$this->assertTrue( rest_validate_value_from_schema( 33.33, $schema ) );
		$this->assertInstanceOf( \WP_Error::class, rest_validate_value_from_schema( 40, $schema ) );

		$editor = file_get_contents( SRFM_DIR . 'src/blocks/blocks.js' );
		preg_match( '/\[ ([\d., ]+) \]\.map\(\s*\( width \)/', $editor, $match );
		$this->assertEqualsCanonicalizing( array_map( 'floatval', explode( ',', $match[1] ) ), $schema['enum'] );
	}
}
