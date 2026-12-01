<?php
/**
 * Class Test_Class_Spec_Block_Helper
 *
 * Covers the CSS Spec_Block_Helper builds from raw block attributes, which reach
 * it straight from parse_blocks() with whatever JSON type the stored markup holds.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class Test_Class_Spec_Block_Helper extends TestCase {

	/**
	 * A custom mask whose shape is not an object with a string url emits no mask image.
	 *
	 * @dataProvider invalid_mask_custom_shape_provider
	 *
	 * @param mixed $shape maskCustomShape value.
	 */
	public function test_get_image_css_ignores_invalid_mask_custom_shape( $shape ) {
		$css = Spec_Block_Helper::get_image_css(
			[
				'maskShape'       => 'custom',
				'maskCustomShape' => $shape,
			],
			'm1'
		);

		$this->assertStringNotContainsString( 'mask-image', $css['desktop'] );
	}

	/**
	 * maskCustomShape values that do not carry a string url.
	 *
	 * @return array
	 */
	public function invalid_mask_custom_shape_provider() {
		return [
			'string'          => [ 'abc' ],
			'array, no url'   => [ [ 'id' => 3 ] ],
			'array url array' => [ [ 'url' => [ 'x' ] ] ],
			'absent'          => [ null ],
		];
	}

	/**
	 * A custom mask with a string url still emits the mask image.
	 */
	public function test_get_image_css_keeps_mask_custom_shape_url() {
		$css = Spec_Block_Helper::get_image_css(
			[
				'maskShape'       => 'custom',
				'maskCustomShape' => [ 'url' => 'https://example.test/mask.svg' ],
			],
			'm2'
		);

		$this->assertStringContainsString( 'mask-image: url(https://example.test/mask.svg)', $css['desktop'] );
	}
}
