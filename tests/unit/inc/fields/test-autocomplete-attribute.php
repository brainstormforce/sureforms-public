<?php
/**
 * Tests for the autocomplete attribute on the text, email and phone fields.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Fields\Email_Markup;
use SRFM\Inc\Fields\Input_Markup;
use SRFM\Inc\Fields\Phone_Markup;

class Test_Autocomplete_Attribute extends TestCase {

	/**
	 * Common attributes for a field block.
	 *
	 * @param array $overrides Attributes to add or replace.
	 * @return array
	 */
	private function attributes( $overrides = [] ) {
		return array_merge(
			[
				'required'     => false,
				'fieldWidth'   => '',
				'label'        => 'Field',
				'help'         => '',
				'block_id'     => 'ac001',
				'formId'       => '1',
				'slug'         => 'field',
				'placeholder'  => '',
				'defaultValue' => '',
				'isUnique'     => false,
				'errorMsg'     => '',
				'duplicateMsg' => '',
				'readOnly'     => false,
			],
			$overrides
		);
	}

	public function test_text_field_has_no_autocomplete_by_default() {
		$markup = ( new Input_Markup( $this->attributes() ) )->markup();
		$this->assertStringNotContainsString( 'autocomplete=', $markup );
	}

	public function test_text_field_prints_the_chosen_token() {
		$markup = ( new Input_Markup( $this->attributes( [ 'autocomplete' => 'given-name' ] ) ) )->markup();
		$this->assertStringContainsString( 'autocomplete="given-name"', $markup );
	}

	public function test_unknown_token_is_dropped() {
		foreach ( [ 'foo', 'name" onfocus="alert(1)', [ 'name' ], 1 ] as $value ) {
			$markup = ( new Input_Markup( $this->attributes( [ 'autocomplete' => $value ] ) ) )->markup();
			$this->assertStringNotContainsString( 'autocomplete=', $markup );
		}
	}

	public function test_address_part_gets_its_token_from_the_address_component() {
		$markup = ( new Input_Markup( $this->attributes( [ 'addressComponent' => 'postal_code' ] ) ) )->markup();
		$this->assertStringContainsString( 'autocomplete="postal-code"', $markup );

		$markup = ( new Input_Markup(
			$this->attributes(
				[
					'addressComponent' => 'postal_code',
					'autocomplete'     => 'off',
				]
			)
		) )->markup();
		$this->assertStringContainsString( 'autocomplete="off"', $markup );
		$this->assertStringNotContainsString( 'postal-code', $markup );
	}

	public function test_email_fields_default_to_email() {
		$markup = ( new Email_Markup(
			$this->attributes(
				[
					'isConfirmEmail' => true,
					'confirmLabel'   => 'Confirm',
				]
			)
		) )->markup();
		$this->assertSame( 2, substr_count( $markup, 'autocomplete="email"' ) );
	}

	public function test_email_field_can_be_switched_off() {
		$markup = ( new Email_Markup( $this->attributes( [ 'autocomplete' => 'off' ] ) ) )->markup();
		$this->assertStringContainsString( 'autocomplete="off"', $markup );
		$this->assertStringNotContainsString( 'autocomplete="email"', $markup );
	}

	public function test_phone_field_defaults_to_tel() {
		$markup = ( new Phone_Markup(
			$this->attributes(
				[
					'autoCountry'    => false,
					'defaultCountry' => 'US',
				]
			)
		) )->markup();
		$this->assertStringContainsString( 'autocomplete="tel"', $markup );
	}
}
