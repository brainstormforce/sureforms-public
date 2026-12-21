<?php
/**
 * Class Test_Form_Styling
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

use SRFM\Inc\Form_Styling;

/**
 * Tests for the Form_Styling class.
 */
class Test_Form_Styling extends TestCase {

	/**
	 * Existing form styling used as base for tests.
	 *
	 * @var array<string,mixed>
	 */
	private $base_styling;

	protected function setUp(): void {
		parent::setUp();

		$this->base_styling = [
			'primary_color' => '#000000',
			'text_color'    => '#333333',
		];
	}

	protected function tearDown(): void {
		remove_all_filters( 'srfm_embed_block_attrs_to_styling' );
		remove_all_filters( 'srfm_apply_form_theme_styling' );
		parent::tearDown();
	}

	// ─── map_block_attrs_to_styling ───────────────────────────────

	/**
	 * Test that empty block attributes return original styling unchanged.
	 */
	public function test_map_block_attrs_returns_original_when_attrs_empty() {
		$result = Form_Styling::map_block_attrs_to_styling( $this->base_styling, [] );
		$this->assertSame( $this->base_styling, $result );
	}

	/**
	 * Test color attributes are mapped correctly.
	 */
	public function test_map_block_attrs_maps_colors() {
		$attrs = [
			'primaryColor'       => '#FF0000',
			'textColor'          => '#00FF00',
			'textOnPrimaryColor' => '#FFFFFF',
		];

		$result = Form_Styling::map_block_attrs_to_styling( $this->base_styling, $attrs );

		$this->assertSame( '#FF0000', $result['primary_color'] );
		$this->assertSame( '#00FF00', $result['text_color'] );
		$this->assertSame( '#FFFFFF', $result['text_color_on_primary'] );
	}

	/**
	 * Test padding attributes are mapped and cast to float.
	 */
	public function test_map_block_attrs_maps_padding() {
		$attrs = [
			'formPaddingTop'    => '10',
			'formPaddingRight'  => 20,
			'formPaddingBottom' => '30.5',
			'formPaddingLeft'   => 0,
			'formPaddingUnit'   => 'px',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 10.0, $result['form_padding_top'] );
		$this->assertSame( 20.0, $result['form_padding_right'] );
		$this->assertSame( 30.5, $result['form_padding_bottom'] );
		$this->assertSame( 0.0, $result['form_padding_left'] );
		$this->assertSame( 'px', $result['form_padding_unit'] );
	}

	/**
	 * Test that padding zero value is accepted (isset check, not empty).
	 */
	public function test_map_block_attrs_accepts_zero_padding() {
		$attrs = [
			'formPaddingTop' => 0,
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertArrayHasKey( 'form_padding_top', $result );
		$this->assertSame( 0.0, $result['form_padding_top'] );
	}

	/**
	 * Test that non-scalar padding values are skipped.
	 */
	public function test_map_block_attrs_skips_non_scalar_padding() {
		$attrs = [
			'formPaddingTop' => [ 10 ],
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertArrayNotHasKey( 'form_padding_top', $result );
	}

	/**
	 * Test border radius attributes are mapped and cast to float.
	 */
	public function test_map_block_attrs_maps_border_radius() {
		$attrs = [
			'formBorderRadiusTop'    => '5',
			'formBorderRadiusRight'  => 10,
			'formBorderRadiusBottom' => '15.5',
			'formBorderRadiusLeft'   => 0,
			'formBorderRadiusUnit'   => 'rem',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 5.0, $result['form_border_radius_top'] );
		$this->assertSame( 10.0, $result['form_border_radius_right'] );
		$this->assertSame( 15.5, $result['form_border_radius_bottom'] );
		$this->assertSame( 0.0, $result['form_border_radius_left'] );
		$this->assertSame( 'rem', $result['form_border_radius_unit'] );
	}

	/**
	 * Test that non-scalar border radius values are skipped.
	 */
	public function test_map_block_attrs_skips_non_scalar_border_radius() {
		$attrs = [
			'formBorderRadiusTop' => [ 5 ],
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertArrayNotHasKey( 'form_border_radius_top', $result );
	}

	/**
	 * Test that invalid padding unit is rejected by in_array() validation.
	 */
	public function test_map_block_attrs_rejects_invalid_padding_unit() {
		$attrs = [
			'formPaddingTop'  => 10,
			'formPaddingUnit' => 'evil-unit',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 10.0, $result['form_padding_top'] );
		$this->assertArrayNotHasKey( 'form_padding_unit', $result );
	}

	/**
	 * Test that invalid border radius unit is rejected.
	 */
	public function test_map_block_attrs_rejects_invalid_border_radius_unit() {
		$attrs = [
			'formBorderRadiusTop'  => 5,
			'formBorderRadiusUnit' => '<script>',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 5.0, $result['form_border_radius_top'] );
		$this->assertArrayNotHasKey( 'form_border_radius_unit', $result );
	}

	/**
	 * Test all valid CSS units are accepted for padding.
	 */
	public function test_map_block_attrs_accepts_all_valid_units() {
		$valid_units = [ 'px', 'em', 'rem', '%', 'vw', 'vh' ];

		foreach ( $valid_units as $unit ) {
			$attrs  = [ 'formPaddingUnit' => $unit ];
			$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

			$this->assertSame( $unit, $result['form_padding_unit'], "Unit '{$unit}' should be accepted" );
		}
	}

	/**
	 * Test partial dimension attributes — only provided sides are mapped.
	 */
	public function test_map_block_attrs_maps_partial_dimensions() {
		$attrs = [
			'formPaddingTop'  => 10,
			'formPaddingLeft' => 20,
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 10.0, $result['form_padding_top'] );
		$this->assertSame( 20.0, $result['form_padding_left'] );
		$this->assertArrayNotHasKey( 'form_padding_right', $result );
		$this->assertArrayNotHasKey( 'form_padding_bottom', $result );
		$this->assertArrayNotHasKey( 'form_padding_unit', $result );
	}

	/**
	 * Test that zero border radius is accepted alongside a valid unit.
	 */
	public function test_map_block_attrs_accepts_zero_border_radius_with_unit() {
		$attrs = [
			'formBorderRadiusTop'   => 0,
			'formBorderRadiusRight' => 0,
			'formBorderRadiusUnit'  => '%',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 0.0, $result['form_border_radius_top'] );
		$this->assertSame( 0.0, $result['form_border_radius_right'] );
		$this->assertSame( '%', $result['form_border_radius_unit'] );
	}

	/**
	 * Test background attributes are mapped correctly.
	 */
	public function test_map_block_attrs_maps_background() {
		$attrs = [
			'bgType'            => 'image',
			'bgColor'           => '#EEEEEE',
			'bgGradient'        => 'linear-gradient(90deg, #000, #fff)',
			'bgImage'           => 'https://example.com/image.jpg',
			'bgImagePosition'   => 'center center',
			'bgImageSize'       => 'cover',
			'bgImageRepeat'     => 'no-repeat',
			'bgImageAttachment' => 'fixed',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 'image', $result['bg_type'] );
		$this->assertSame( '#EEEEEE', $result['bg_color'] );
		$this->assertSame( 'linear-gradient(90deg, #000, #fff)', $result['bg_gradient'] );
		$this->assertSame( 'https://example.com/image.jpg', $result['bg_image'] );
		// A string (the shape the page-builder widgets send) is not an x/y map, so it falls back to the centre.
		$this->assertSame( [ 'x' => 0.5, 'y' => 0.5 ], $result['bg_image_position'] );
		$this->assertSame( 'cover', $result['bg_image_size'] );
		$this->assertSame( 'no-repeat', $result['bg_image_repeat'] );
		$this->assertSame( 'fixed', $result['bg_image_attachment'] );
	}

	/**
	 * Test field spacing and button alignment are mapped.
	 */
	public function test_map_block_attrs_maps_spacing_and_alignment() {
		$attrs = [
			'fieldSpacing'    => 'medium',
			'buttonAlignment' => 'center',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 'medium', $result['field_spacing'] );
		$this->assertSame( 'center', $result['submit_button_alignment'] );
	}

	/**
	 * Test that empty string attributes are not mapped (empty check).
	 */
	public function test_map_block_attrs_skips_empty_string_values() {
		$attrs = [
			'primaryColor'    => '',
			'bgType'          => '',
			'fieldSpacing'    => '',
			'buttonAlignment' => '',
		];

		$result = Form_Styling::map_block_attrs_to_styling( $this->base_styling, $attrs );

		// Original values should be preserved, empty ones not overwritten.
		$this->assertSame( '#000000', $result['primary_color'] );
		$this->assertArrayNotHasKey( 'bg_type', $result );
		$this->assertArrayNotHasKey( 'field_spacing', $result );
		$this->assertArrayNotHasKey( 'submit_button_alignment', $result );
	}

	/**
	 * Test that original styling keys are preserved alongside new ones.
	 */
	public function test_map_block_attrs_preserves_existing_styling() {
		$existing = [
			'custom_key'    => 'custom_value',
			'primary_color' => '#000000',
		];

		$attrs = [
			'textColor' => '#FF0000',
		];

		$result = Form_Styling::map_block_attrs_to_styling( $existing, $attrs );

		$this->assertSame( 'custom_value', $result['custom_key'] );
		$this->assertSame( '#000000', $result['primary_color'] );
		$this->assertSame( '#FF0000', $result['text_color'] );
	}

	/**
	 * Test form theme attribute triggers apply_theme_styling.
	 */
	public function test_map_block_attrs_maps_form_theme() {
		$attrs = [
			'formTheme' => 'modern',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( 'modern', $result['form_theme'] );
	}

	/**
	 * Test the srfm_embed_block_attrs_to_styling filter is applied.
	 */
	public function test_map_block_attrs_applies_embed_filter() {
		add_filter(
			'srfm_embed_block_attrs_to_styling',
			function ( $form_styling, $block_attrs ) {
				$form_styling['from_filter'] = true;
				return $form_styling;
			},
			10,
			2
		);

		$result = Form_Styling::map_block_attrs_to_styling( [], [ 'primaryColor' => '#FF0000' ] );

		$this->assertTrue( $result['from_filter'] );
	}

	/**
	 * Test map_block_attrs_to_styling maps all supported attributes.
	 */
	public function test_map_block_attrs_to_styling_with_all_supported_attrs() {
		$attrs = [
			'primaryColor'       => '#FF0000',
			'textColor'          => '#00FF00',
			'textOnPrimaryColor' => '#0000FF',
			'formPaddingTop'     => 10,
			'formPaddingUnit'    => 'px',
			'bgType'             => 'color',
			'bgColor'            => '#FFFFFF',
			'fieldSpacing'       => 'medium',
			'buttonAlignment'    => 'center',
		];

		$result = Form_Styling::map_block_attrs_to_styling( [], $attrs );

		$this->assertSame( '#FF0000', $result['primary_color'] );
		$this->assertSame( '#00FF00', $result['text_color'] );
		$this->assertSame( '#0000FF', $result['text_color_on_primary'] );
		$this->assertSame( 10.0, $result['form_padding_top'] );
		$this->assertSame( 'px', $result['form_padding_unit'] );
		$this->assertSame( 'color', $result['bg_type'] );
		$this->assertSame( '#FFFFFF', $result['bg_color'] );
		$this->assertSame( 'medium', $result['field_spacing'] );
		$this->assertSame( 'center', $result['submit_button_alignment'] );
	}

	/**
	 * A malformed bgImagePosition is normalised to bounded floats before it reaches the CSS arithmetic.
	 */
	public function test_map_block_attrs_normalises_bg_image_position() {
		$result = Form_Styling::map_block_attrs_to_styling( [], [ 'bgImagePosition' => [ 'x' => 'left', 'y' => [ 1 ] ] ] );
		$this->assertSame( [ 'x' => 0.5, 'y' => 0.5 ], $result['bg_image_position'] );

		$result = Form_Styling::map_block_attrs_to_styling( [], [ 'bgImagePosition' => [ 'x' => 0.25, 'y' => '0.75' ] ] );
		$this->assertSame( [ 'x' => 0.25, 'y' => 0.75 ], $result['bg_image_position'] );
	}

	/**
	 * @return array<string,array{0:mixed,1:array{x:float,y:float}}>
	 */
	public function bg_image_position_provider() {
		return [
			'valid floats'          => [ [ 'x' => 0.3, 'y' => 0.7 ], [ 'x' => 0.3, 'y' => 0.7 ] ],
			'zero is kept'          => [ [ 'x' => 0, 'y' => 0 ], [ 'x' => 0.0, 'y' => 0.0 ] ],
			'numeric strings'       => [ [ 'x' => '1', 'y' => '0.2' ], [ 'x' => 1.0, 'y' => 0.2 ] ],
			'clamped to 0..1'       => [ [ 'x' => -3, 'y' => 42 ], [ 'x' => 0.0, 'y' => 1.0 ] ],
			'non-numeric string'    => [ [ 'x' => 'left', 'y' => '<b>top</b>' ], [ 'x' => 0.5, 'y' => 0.5 ] ],
			'nested array'          => [ [ 'x' => [ 1 ], 'y' => [ 'a' => 1 ] ], [ 'x' => 0.5, 'y' => 0.5 ] ],
			'missing keys'          => [ [], [ 'x' => 0.5, 'y' => 0.5 ] ],
			'one key missing'       => [ [ 'x' => 0.1 ], [ 'x' => 0.1, 'y' => 0.5 ] ],
			'bool and null'         => [ [ 'x' => true, 'y' => null ], [ 'x' => 0.5, 'y' => 0.5 ] ],
			'non-finite'            => [ [ 'x' => NAN, 'y' => INF ], [ 'x' => 0.5, 'y' => 0.5 ] ],
			'string, not an array'  => [ 'center center', [ 'x' => 0.5, 'y' => 0.5 ] ],
			'null, not an array'    => [ null, [ 'x' => 0.5, 'y' => 0.5 ] ],
			'object, not an array'  => [ (object) [ 'x' => 0.1 ], [ 'x' => 0.5, 'y' => 0.5 ] ],
		];
	}

	/**
	 * @dataProvider bg_image_position_provider
	 *
	 * @param mixed                  $input    Raw position value.
	 * @param array{x:float,y:float} $expected Normalised position.
	 */
	public function test_sanitize_bg_position( $input, $expected ) {
		$this->assertSame( $expected, Form_Styling::sanitize_bg_position( $input ) );
	}

	// ─── apply_theme_styling ──────────────────────────────────────

	/**
	 * Test empty theme slug returns original styling.
	 */
	public function test_apply_theme_styling_returns_original_for_empty_slug() {
		$result = Form_Styling::apply_theme_styling( $this->base_styling, '' );
		$this->assertSame( $this->base_styling, $result );
	}

	/**
	 * Test 'default' theme slug returns original styling.
	 */
	public function test_apply_theme_styling_returns_original_for_default_slug() {
		$result = Form_Styling::apply_theme_styling( $this->base_styling, 'default' );
		$this->assertSame( $this->base_styling, $result );
	}

	/**
	 * Test non-default theme slug applies the filter.
	 */
	public function test_apply_theme_styling_applies_filter_for_non_default_theme() {
		add_filter(
			'srfm_apply_form_theme_styling',
			function ( $form_styling, $theme_slug ) {
				$form_styling['theme_applied'] = $theme_slug;
				return $form_styling;
			},
			10,
			2
		);

		$result = Form_Styling::apply_theme_styling( $this->base_styling, 'modern' );

		$this->assertSame( 'modern', $result['theme_applied'] );
		// Original values are still present since the filter merges.
		$this->assertSame( '#000000', $result['primary_color'] );
	}

	/**
	 * Test that without a filter, the styling is returned unchanged for non-default theme.
	 */
	public function test_apply_theme_styling_returns_unchanged_without_filter() {
		$result = Form_Styling::apply_theme_styling( $this->base_styling, 'modern' );

		$this->assertSame( $this->base_styling, $result );
	}

	/**
	 * Test 'inherit' theme slug returns original styling unchanged.
	 */
	public function test_apply_theme_styling_returns_original_for_inherit_slug() {
		$result = Form_Styling::apply_theme_styling( $this->base_styling, 'inherit' );
		$this->assertSame( $this->base_styling, $result );
	}

	// ─── has_custom_styling ───────────────────────────────────────

	/**
	 * Test returns true when formTheme is 'default'.
	 */
	public function test_has_custom_styling_returns_true_when_form_theme_default() {
		$attrs = [ 'formTheme' => 'default' ];

		$this->assertTrue( Form_Styling::has_custom_styling( $attrs ) );
	}

	/**
	 * Test returns true when formTheme is 'custom'.
	 */
	public function test_has_custom_styling_returns_true_when_form_theme_custom() {
		$attrs = [ 'formTheme' => 'custom' ];

		$this->assertTrue( Form_Styling::has_custom_styling( $attrs ) );
	}

	/**
	 * Test returns false when formTheme is 'inherit'.
	 */
	public function test_has_custom_styling_returns_false_when_form_theme_inherit() {
		$attrs = [ 'formTheme' => 'inherit' ];

		$this->assertFalse( Form_Styling::has_custom_styling( $attrs ) );
	}

	/**
	 * Test returns false when formTheme is not set (defaults to 'inherit').
	 */
	public function test_has_custom_styling_returns_false_when_not_set() {
		$this->assertFalse( Form_Styling::has_custom_styling( [] ) );
	}

	// ─── disable default styling ──────────────────────────────────

	/**
	 * Test is_default_styling_disabled() reads the form styling meta correctly.
	 */
	public function test_is_default_styling_disabled() {
		// Invalid form IDs are never treated as disabled.
		$this->assertFalse( Form_Styling::is_default_styling_disabled( 0 ) );
		$this->assertFalse( Form_Styling::is_default_styling_disabled( '' ) );

		$form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Styling Test Form',
			]
		);

		// Explicitly enabled default styling.
		update_post_meta( $form_id, '_srfm_forms_styling', [ 'disable_default_styles' => false ] );
		$this->assertFalse( Form_Styling::is_default_styling_disabled( $form_id ) );

		// Styling meta without the key keeps default styling.
		update_post_meta( $form_id, '_srfm_forms_styling', [ 'primary_color' => '#000000' ] );
		$this->assertFalse( Form_Styling::is_default_styling_disabled( $form_id ) );

		update_post_meta( $form_id, '_srfm_forms_styling', [ 'disable_default_styles' => true ] );
		$this->assertTrue( Form_Styling::is_default_styling_disabled( $form_id ) );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Test the srfm_disable_default_styles filter overrides the stored meta both ways.
	 */
	public function test_is_default_styling_disabled_filter_override() {
		$form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Styling Filter Form',
			]
		);

		// Meta says disabled; a filter returning false re-enables default styling.
		update_post_meta( $form_id, '_srfm_forms_styling', [ 'disable_default_styles' => true ] );
		add_filter( 'srfm_disable_default_styles', '__return_false' );
		$this->assertFalse( Form_Styling::is_default_styling_disabled( $form_id ) );
		remove_all_filters( 'srfm_disable_default_styles' );

		// Meta says enabled (default); a filter returning true disables default styling.
		update_post_meta( $form_id, '_srfm_forms_styling', [ 'disable_default_styles' => false ] );
		add_filter( 'srfm_disable_default_styles', '__return_true' );
		$this->assertTrue( Form_Styling::is_default_styling_disabled( $form_id ) );
		remove_all_filters( 'srfm_disable_default_styles' );

		// The filter receives the form ID as the second argument.
		$received_form_id = 0;
		add_filter(
			'srfm_disable_default_styles',
			static function ( $disabled, $id ) use ( &$received_form_id ) {
				$received_form_id = $id;
				return $disabled;
			},
			10,
			2
		);
		Form_Styling::is_default_styling_disabled( $form_id );
		$this->assertSame( $form_id, $received_form_id );
		remove_all_filters( 'srfm_disable_default_styles' );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Test get_form_ids_from_content() finds top-level blocks, nested blocks and shortcodes.
	 */
	public function test_get_form_ids_from_content() {
		if ( ! shortcode_exists( 'sureforms' ) ) {
			add_shortcode( 'sureforms', '__return_empty_string' );
		}

		$this->assertSame( [], Form_Styling::get_form_ids_from_content( '' ) );
		$this->assertSame( [], Form_Styling::get_form_ids_from_content( '<p>No forms here.</p>' ) );

		// Top-level block.
		$this->assertSame( [ 11 ], Form_Styling::get_form_ids_from_content( '<!-- wp:srfm/form {"id":11} /-->' ) );

		// Nested block, another top-level block, shortcodes and a duplicate ID.
		$content  = '<!-- wp:group --><div class="wp-block-group"><!-- wp:srfm/form {"id":11} /--></div><!-- /wp:group -->';
		$content .= '<!-- wp:srfm/form {"id":22} /-->';
		$content .= '[sureforms id="33"][sureforms id="22"]';

		$form_ids = Form_Styling::get_form_ids_from_content( $content );
		sort( $form_ids );

		$this->assertSame( [ 11, 22, 33 ], $form_ids );
	}

	/**
	 * Test should_skip_frontend_styles() only skips when every form on the post disables styling.
	 */
	public function test_should_skip_frontend_styles() {
		$disabled_form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Unstyled Form',
			]
		);
		update_post_meta( $disabled_form_id, '_srfm_forms_styling', [ 'disable_default_styles' => true ] );

		$styled_form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Styled Form',
			]
		);

		// Single form views.
		$this->assertTrue( Form_Styling::should_skip_frontend_styles( get_post( $disabled_form_id ) ), 'Single view of a form with disabled styling should skip the stylesheets.' );
		$this->assertFalse( Form_Styling::should_skip_frontend_styles( get_post( $styled_form_id ) ), 'Single view of a styled form should keep the stylesheets.' );

		// Page embedding only the unstyled form.
		$page_id = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Embeds',
				'post_content' => '<!-- wp:srfm/form {"id":' . $disabled_form_id . '} /-->',
			]
		);
		$this->assertTrue( Form_Styling::should_skip_frontend_styles( get_post( $page_id ) ), 'A page whose only form has disabled styling should skip the stylesheets.' );

		// Page mixing an unstyled and a styled form keeps the stylesheets.
		wp_update_post(
			[
				'ID'           => $page_id,
				'post_content' => '<!-- wp:srfm/form {"id":' . $disabled_form_id . '} /--><!-- wp:srfm/form {"id":' . $styled_form_id . '} /-->',
			]
		);
		$this->assertFalse( Form_Styling::should_skip_frontend_styles( get_post( $page_id ) ), 'A page mixing styled and unstyled forms should keep the stylesheets.' );

		// When no forms can be determined, keep the stylesheets as the safe default.
		wp_update_post(
			[
				'ID'           => $page_id,
				'post_content' => '<p>Nothing detectable.</p>',
			]
		);
		$this->assertFalse( Form_Styling::should_skip_frontend_styles( get_post( $page_id ) ), 'A post without detectable forms should keep the stylesheets.' );

		wp_delete_post( $disabled_form_id, true );
		wp_delete_post( $styled_form_id, true );
		wp_delete_post( $page_id, true );
	}

	/**
	 * A form embedded only through a reusable/synced pattern (core/block ref)
	 * is detected by get_form_ids_from_content().
	 */
	public function test_get_form_ids_resolves_reusable_block_refs() {
		$ref_id = wp_insert_post(
			[
				'post_title'   => 'Pattern with form',
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/form {"id":4242} /-->',
			]
		);

		$content = '<!-- wp:srfm/form {"id":111} /--><!-- wp:block {"ref":' . $ref_id . '} /-->';
		$this->assertSame( [ 111, 4242 ], Form_Styling::get_form_ids_from_content( $content ) );

		// A page with ONLY the pattern (no inline srfm/form) is detected too —
		// the has_block( 'srfm/form' ) gate alone would have missed it.
		$this->assertSame( [ 4242 ], Form_Styling::get_form_ids_from_content( '<!-- wp:block {"ref":' . $ref_id . '} /-->' ) );

		wp_delete_post( $ref_id, true );
	}

	/**
	 * Self-referencing reusable blocks terminate (cycle guard) instead of recursing forever.
	 */
	public function test_get_form_ids_reusable_block_cycle_terminates() {
		$ref_id = wp_insert_post(
			[
				'post_title'  => 'Self-referencing pattern',
				'post_type'   => 'wp_block',
				'post_status' => 'publish',
			]
		);
		wp_update_post(
			[
				'ID'           => $ref_id,
				'post_content' => '<!-- wp:block {"ref":' . $ref_id . '} /-->',
			]
		);

		$this->assertSame( [], Form_Styling::get_form_ids_from_content( '<!-- wp:block {"ref":' . $ref_id . '} /-->' ) );

		wp_delete_post( $ref_id, true );
	}
}
