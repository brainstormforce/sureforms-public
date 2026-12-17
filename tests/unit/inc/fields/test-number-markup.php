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
	 * range() keeps a bound only when numeric, and drops a minimum above the maximum.
	 */
	public function test_range() {
		$range = static fn( $attrs ) => Number_Markup::range( $attrs );

		$this->assertSame( [ 'min' => null, 'max' => null ], $range( [] ), 'Absent.' );
		$this->assertSame( [ 'min' => null, 'max' => null ], $range( [ 'minValue' => null, 'maxValue' => '' ] ), 'Cleared.' );
		$this->assertSame( [ 'min' => null, 'max' => null ], $range( [ 'minValue' => 'abc', 'maxValue' => true ] ), 'Not numeric.' );
		$this->assertSame( [ 'min' => 0, 'max' => '0' ], $range( [ 'minValue' => 0, 'maxValue' => '0' ] ), 'Zero, as a number or a string.' );
		$this->assertSame( [ 'min' => -2.5, 'max' => 0.1 ], $range( [ 'minValue' => -2.5, 'maxValue' => 0.1 ] ), 'Negative and float.' );
		$this->assertSame( [ 'min' => null, 'max' => -5 ], $range( [ 'minValue' => 0, 'maxValue' => -5 ] ), 'Minimum above the maximum.' );
		$this->assertSame( [ 'min' => 0, 'max' => null ], $range( [ 'minValue' => 0 ] ), 'Minimum alone.' );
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

		$flip = ( new Number_Markup( [ 'block_id' => 'num004', 'slug' => 'flip', 'minValue' => 0, 'maxValue' => -5 ] ) )->markup();
		$this->assertStringNotContainsString( 'min="', $flip, 'A minimum above the maximum is dropped.' );
		$this->assertStringContainsString( 'max="-5"', $flip );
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
