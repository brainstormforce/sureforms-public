<?php
/**
 * Class Test_Class_Spec_Block_Helper
 *
 * Covers the CSS Spec_Block_Helper builds from raw block attributes, which reach
 * it straight from parse_blocks() with whatever JSON type the stored markup holds.
 *
 * Also covers the per-block CSS builders in Spec_Block_Helper when they run before
 * Spec_Gb_Helper's `init` callback has loaded the block defaults.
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

	/**
	 * Start every test with the defaults loaded, as after `init`.
	 */
	protected function set_up(): void {
		parent::set_up();
		Spec_Gb_Helper::init_block_attributes();
	}

	/**
	 * The getter returns the same CSS whether or not the defaults were loaded first.
	 *
	 * @param string              $getter Spec_Block_Helper method name.
	 * @param array<string,mixed> $attrs  Block attributes.
	 */
	private function assert_same_css_before_init( $getter, array $attrs ) {
		$after_init = Spec_Block_Helper::$getter( $attrs, 'abc123' );

		Spec_Gb_Helper::$block_list         = null;
		Spec_Block_Config::$block_attributes = null;

		$this->assertSame( $after_init, Spec_Block_Helper::$getter( $attrs, 'abc123' ) );
		$this->assertNotEmpty( Spec_Gb_Helper::$block_list, 'The getter loaded the defaults.' );
	}

	/**
	 * Icon CSS renders before the `init` callback.
	 */
	public function test_get_icon_css_before_init_callback(): void {
		$this->assert_same_css_before_init( 'get_icon_css', [ 'iconColor' => '#123456' ] );
	}

	/**
	 * Image CSS renders before the `init` callback.
	 */
	public function test_get_image_css_before_init_callback(): void {
		$this->assert_same_css_before_init(
			'get_image_css',
			[
				'imageBoxShadowColor'   => '#123456',
				'imageBoxShadowHOffset' => 5,
			]
		);
	}

	/**
	 * Heading CSS renders before the `init` callback.
	 */
	public function test_get_advanced_heading_css_before_init_callback(): void {
		$this->assert_same_css_before_init( 'get_advanced_heading_css', [ 'headingColor' => '#123456' ] );
	}

	/**
	 * Separator CSS renders before the `init` callback.
	 */
	public function test_get_separator_css_before_init_callback(): void {
		$this->assert_same_css_before_init( 'get_separator_css', [ 'separatorColor' => '#123456' ] );
	}
}
