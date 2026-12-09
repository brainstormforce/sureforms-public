<?php
/**
 * Tests for the Number_Markup field class.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Fields\Number_Markup;

class Test_Number_Markup extends TestCase {

	protected $number_markup;

	protected function setUp(): void {
		$attributes = [
			'required'     => true,
			'fieldWidth'   => '',
			'label'        => 'Quantity',
			'help'         => '',
			'block_id'     => 'num001',
			'formId'       => '1',
			'slug'         => 'quantity',
			'placeholder'  => '0',
			'defaultValue' => '5',
			'checked'      => '',
			'isUnique'     => false,
			'minValue'     => '1',
			'maxValue'     => '100',
			'formatType'   => '',
			'prefix'       => '$',
			'suffix'       => 'USD',
			'errorMsg'     => 'Required',
			'readOnly'     => false,
		];
		$this->number_markup = new Number_Markup( $attributes );
	}

	/**
	 * Test markup contains number input with min/max attributes.
	 */
	public function test_markup_contains_number_input_with_constraints() {
		$markup = $this->number_markup->markup();
		$this->assertStringContainsString( 'srfm-input-number', $markup );
		$this->assertStringContainsString( 'min="1"', $markup );
		$this->assertStringContainsString( 'max="100"', $markup );
		$this->assertStringContainsString( 'value="5"', $markup );
		$this->assertStringContainsString( 'data-block-id="num001"', $markup );
	}

	/**
	 * A range of 0 renders as min/max; a cleared range (null) renders neither.
	 */
	public function test_zero_range_renders_and_null_does_not() {
		$zero = ( new Number_Markup( [ 'block_id' => 'num002', 'slug' => 'zero', 'minValue' => 0, 'maxValue' => 0 ] ) )->markup();
		$this->assertStringContainsString( 'min="0"', $zero );
		$this->assertStringContainsString( 'max="0"', $zero );

		$open = ( new Number_Markup( [ 'block_id' => 'num003', 'slug' => 'open', 'minValue' => null, 'maxValue' => null ] ) )->markup();
		$this->assertStringNotContainsString( 'min="', $open );
		$this->assertStringNotContainsString( 'max="', $open );
	}

	/**
	 * Test markup contains prefix and suffix elements.
	 */
	public function test_markup_contains_prefix_and_suffix() {
		$markup = $this->number_markup->markup();
		$this->assertStringContainsString( 'srfm-number-prefix', $markup );
		$this->assertStringContainsString( '$', $markup );
		$this->assertStringContainsString( 'srfm-number-suffix', $markup );
		$this->assertStringContainsString( 'USD', $markup );
	}
}
