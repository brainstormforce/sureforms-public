<?php
/**
 * Class Test_Block_Templates
 *
 * Smoke tests for each Block_Templates emitter — every public method must
 * return a Gutenberg block-comment string for the corresponding srfm/* block.
 * Function names follow the project's coverage-naming convention so the
 * `check-test-coverage` action recognises them as covering each method.
 *
 * @package sureforms
 */

use SRFM\Inc\Migrator\Block_Templates;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class Test_Block_Templates extends TestCase {

	/**
	 * @return void
	 */
	public function test_input() {
		$markup = Block_Templates::input( [ 'label' => 'Name', 'required' => true ] );
		$this->assertStringContainsString( 'wp:srfm/input', $markup );
		$this->assertStringContainsString( '"label":"Name"', $markup );
		$this->assertStringContainsString( '"required":true', $markup );
	}

	/**
	 * @return void
	 */
	public function test_email() {
		$markup = Block_Templates::email( [ 'label' => 'Email' ] );
		$this->assertStringContainsString( 'wp:srfm/email', $markup );
		$this->assertStringContainsString( '"label":"Email"', $markup );
	}

	/**
	 * @return void
	 */
	public function test_url() {
		$markup = Block_Templates::url( [ 'label' => 'Website' ] );
		$this->assertStringContainsString( 'wp:srfm/url', $markup );
		$this->assertStringContainsString( '"label":"Website"', $markup );
	}

	/**
	 * @return void
	 */
	public function test_phone() {
		$markup = Block_Templates::phone( [ 'label' => 'Phone' ] );
		$this->assertStringContainsString( 'wp:srfm/phone', $markup );
		$this->assertStringContainsString( '"label":"Phone"', $markup );
	}

	/**
	 * @return void
	 */
	public function test_number() {
		$markup = Block_Templates::number( [ 'label' => 'Age', 'min' => 1, 'max' => 99 ] );
		$this->assertStringContainsString( 'wp:srfm/number', $markup );
		$this->assertStringContainsString( '"minValue":1', $markup );
		$this->assertStringContainsString( '"maxValue":99', $markup );
	}

	/**
	 * @return void
	 */
	public function test_textarea() {
		$markup = Block_Templates::textarea( [ 'label' => 'Notes', 'max_length' => 200 ] );
		$this->assertStringContainsString( 'wp:srfm/textarea', $markup );
		$this->assertStringContainsString( '"label":"Notes"', $markup );
	}

	/**
	 * @return void
	 */
	public function test_dropdown() {
		$markup = Block_Templates::dropdown(
			[ 'label' => 'Country', 'options' => [ 'USA', 'Canada' ] ]
		);
		$this->assertStringContainsString( 'wp:srfm/dropdown', $markup );
		$this->assertStringContainsString( 'USA', $markup );
		$this->assertStringContainsString( 'Canada', $markup );
	}

	/**
	 * @return void
	 */
	public function test_multi_choice() {
		$markup = Block_Templates::multi_choice(
			[ 'label' => 'Gender', 'options' => [ 'Male', 'Female' ], 'multiple' => false ]
		);
		$this->assertStringContainsString( 'wp:srfm/multi-choice', $markup );
		$this->assertStringContainsString( '"singleSelection":true', $markup );
		$this->assertStringContainsString( 'Male', $markup );
	}

	/**
	 * @return void
	 */
	public function test_checkbox() {
		$markup = Block_Templates::checkbox( [ 'label' => 'I agree' ] );
		$this->assertStringContainsString( 'wp:srfm/checkbox', $markup );
		$this->assertStringContainsString( '"label":"I agree"', $markup );
	}

	/**
	 * @return void
	 */
	public function test_gdpr() {
		$markup = Block_Templates::gdpr( [ 'label' => 'Consent to processing' ] );
		$this->assertStringContainsString( 'wp:srfm/gdpr', $markup );
		$this->assertStringContainsString( 'Consent to processing', $markup );
	}

	/**
	 * @return void
	 */
	public function test_block_id() {
		$id1 = Block_Templates::block_id();
		$id2 = Block_Templates::block_id();
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{8}$/', $id1 );
		// Two consecutive calls should produce distinct ids — the function is
		// the source of uniqueness for emitted block markers.
		$this->assertNotSame( $id1, $id2 );
	}

	/**
	 * merge_attrs merges into the FIRST opener only, overrides existing keys,
	 * keeps the hex-escaping, and handles wrapper + attr-less openers.
	 *
	 * @return void
	 */
	public function test_merge_attrs() {
		$markup = Block_Templates::input( [ 'label' => 'Name', 'slug' => 'name' ] ) . Block_Templates::email( [ 'label' => 'Mail' ] );
		$out    = Block_Templates::merge_attrs(
			$markup,
			[
				'block_id'   => 'abcdef12',
				'fieldWidth' => 33.33,
				'label'      => 'Evil --> <script>',
			]
		);
		$blocks = parse_blocks( $out );
		$this->assertSame( 'abcdef12', $blocks[0]['attrs']['block_id'] );
		$this->assertSame( 33.33, $blocks[0]['attrs']['fieldWidth'] );
		$this->assertSame( 'Evil --> <script>', $blocks[0]['attrs']['label'] );
		$this->assertSame( 'name', $blocks[0]['attrs']['slug'] );
		$this->assertStringNotContainsString( '-->' . ' <script>', $out );
		$this->assertStringNotContainsString( '<script>', $out );
		// Second block untouched.
		$this->assertStringNotContainsString( 'abcdef12', substr( $out, strpos( $out, 'wp:srfm/email' ) ) );
		// formId stamping still works (opener starts with `{"`).
		$this->assertMatchesRegularExpression( '/<!-- wp:srfm\/input \{"/', $out );

		// Wrapper opener keeps its non-self-closing form.
		$wrapped = Block_Templates::merge_attrs( "<!-- wp:srfm/address {\"label\":\"A\"} -->\n<!-- /wp:srfm/address -->", [ 'isConditionalLogic' => true ] );
		$this->assertStringContainsString( '<!-- wp:srfm/address {"label":"A","isConditionalLogic":true} -->', $wrapped );

		// Attribute-less opener.
		$this->assertSame( '<!-- wp:srfm/page-break {"block_id":"x"} /-->', Block_Templates::merge_attrs( '<!-- wp:srfm/page-break /-->', [ 'block_id' => 'x' ] ) );

		// Non-block markup and empty attrs pass through.
		$this->assertSame( 'plain', Block_Templates::merge_attrs( 'plain', [ 'a' => 1 ] ) );
		$this->assertSame( $markup, Block_Templates::merge_attrs( $markup, [] ) );
	}

	/**
	 * @return void
	 */
	public function test_address() {
		$default = Block_Templates::address( [ 'label' => 'Home', 'slug' => 'home' ] );
		$blocks  = parse_blocks( $default );
		$this->assertSame( 'srfm/address', $blocks[0]['blockName'] );
		$this->assertCount( 6, $blocks[0]['innerBlocks'] );
		$slugs = array_map( static fn( $b ) => $b['attrs']['slug'], $blocks[0]['innerBlocks'] );
		$this->assertSame( [ 'home-address-line-1', 'home-address-line-2', 'home-city', 'home-state', 'home-zip', 'home-country' ], $slugs );
		$country = $blocks[0]['innerBlocks'][5];
		$this->assertSame( 'srfm/dropdown', $country['blockName'] );
		$this->assertGreaterThan( 200, count( $country['attrs']['options'] ) );
		$this->assertSame( 50, $country['attrs']['fieldWidth'] );

		$custom = parse_blocks(
			Block_Templates::address(
				[
					'label'    => 'Ship',
					'block_id' => 'aaaaaaaa',
					'fields'   => [
						[ 'key' => 'city', 'label' => 'Town', 'slug' => 'ship-city', 'block_id' => 'bbbbbbbb', 'required' => true ],
						[ 'key' => 'country', 'label' => 'Land', 'options' => [ [ 'label' => 'India' ] ] ],
					],
				]
			)
		);
		$this->assertSame( 'aaaaaaaa', $custom[0]['attrs']['block_id'] );
		$this->assertCount( 2, $custom[0]['innerBlocks'] );
		$this->assertSame( 'bbbbbbbb', $custom[0]['innerBlocks'][0]['attrs']['block_id'] );
		$this->assertTrue( $custom[0]['innerBlocks'][0]['attrs']['required'] );
		$this->assertSame( [ [ 'label' => 'India' ] ], $custom[0]['innerBlocks'][1]['attrs']['options'] );
	}

	/**
	 * @return void
	 */
	public function test_heading() {
		$blocks = parse_blocks(
			Block_Templates::heading(
				[
					'label'       => 'Step <b>1</b><script>x</script>',
					'description' => 'More',
					'align'       => 'center',
					'tag'         => 'bogus',
				]
			)
		);
		$attrs  = $blocks[0]['attrs'];
		$this->assertSame( 'srfm/advanced-heading', $blocks[0]['blockName'] );
		// WP trunk's kses also drops <script> contents; older versions keep `x`.
		$this->assertStringStartsWith( 'Step <b>1</b>', $attrs['headingTitle'] );
		$this->assertStringNotContainsString( '<script', $attrs['headingTitle'] );
		$this->assertTrue( $attrs['headingDescToggle'] );
		$this->assertSame( 'center', $attrs['headingAlign'] );
		$this->assertSame( 'h3', $attrs['headingTag'] );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{8}$/', $attrs['block_id'] );
	}

	/**
	 * @return void
	 */
	public function test_countries() {
		$countries = Block_Templates::countries();
		$this->assertSame( 'India', $countries['IN'] );
		$this->assertArrayHasKey( 'US', $countries );
	}
}
