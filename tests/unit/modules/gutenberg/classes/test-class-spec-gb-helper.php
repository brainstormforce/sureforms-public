<?php
/**
 * Class Test_Class_Spec_Gb_Helper
 *
 * Covers the CSS Spec_Gb_Helper builds from srfm block attributes, and the
 * icon markup it renders.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class Test_Class_Spec_Gb_Helper extends TestCase {

	/**
	 * Block name => colour attribute that always reaches a declaration.
	 *
	 * @var array<string, string>
	 */
	const COLOUR_ATTR = [
		'srfm/icon'             => 'iconColor',
		'srfm/image'            => 'imageBoxShadowColor',
		'srfm/separator'        => 'separatorColor',
		'srfm/advanced-heading' => 'headingColor',
	];

	/**
	 * Load the block attribute defaults the CSS builders read.
	 */
	protected function set_up(): void {
		parent::set_up();
		if ( empty( Spec_Gb_Helper::$block_list ) ) {
			Spec_Gb_Helper::init_block_attributes();
		}
	}

	/**
	 * Reset the static state get_block_css_and_js() accumulates.
	 */
	protected function tear_down(): void {
		foreach ( $this->created_posts as $id ) {
			wp_delete_post( $id, true );
		}
		$this->created_posts = [];
		$this->reset_seen_refs();
		Spec_Gb_Helper::$current_block_list = [];
		Spec_Gb_Helper::$srfm_flag          = false;
		Spec_Gb_Helper::$gfonts             = [];
		parent::tear_down();
	}

	/**
	 * Build the block's CSS for every device.
	 *
	 * @param string              $name  Block name.
	 * @param array<string,mixed> $attrs Block attributes.
	 * @return string
	 */
	private function css_for( $name, array $attrs ) {
		$assets = ( new ReflectionClass( Spec_Gb_Helper::class ) )->newInstanceWithoutConstructor()->get_block_css_and_js(
			[
				'blockName' => $name,
				'attrs'     => $attrs,
			]
		);
		unset( $assets['css']['common'] );

		return implode( '', $assets['css'] );
	}

	/**
	 * Hostile colour values for each block.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function hostile_value_provider() {
		$values = [
			'brace breakout'  => 'srfmprobe} body{display:none} x{color:blue',
			'semicolon'       => 'srfmprobe;display:none',
			'style close tag' => 'srfmprobe</style><b>',
			'escaped brace'   => 'srfmprobe\\7d body\\7b display:none',
			'comment'         => 'srfmprobe/*',
		];
		$cases  = [];
		foreach ( self::COLOUR_ATTR as $block => $attr ) {
			foreach ( $values as $label => $value ) {
				$cases[ "$block $label" ] = [ $block, $attr, $value ];
			}
		}
		return $cases;
	}

	/**
	 * A value that would leave its declaration is dropped.
	 *
	 * @dataProvider hostile_value_provider
	 *
	 * @param string $block Block name.
	 * @param string $attr  Colour attribute.
	 * @param string $value Attribute value.
	 */
	public function test_generate_css_drops_value_that_leaves_its_declaration( $block, $attr, $value ): void {
		$css = $this->css_for(
			$block,
			[
				'block_id'              => 'abc123',
				$attr                   => $value,
				// Box shadow only renders with a non-zero offset.
				'imageBoxShadowHOffset' => 5,
			]
		);

		$this->assertStringNotContainsString( 'display:none', $css );
		$this->assertStringNotContainsString( '</style', $css );
		$this->assertStringNotContainsString( '\\', $css );
		$this->assertStringNotContainsString( '/*', $css );
		$this->assertStringNotContainsString( 'srfmprobe', $css, 'The declaration carrying the value is dropped, not trimmed.' );
		$this->assert_every_rule_scoped_to( 'abc123', $css );
	}

	/**
	 * Each block with its colour attribute.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function colour_attr_provider() {
		$cases = [];
		foreach ( self::COLOUR_ATTR as $block => $attr ) {
			$cases[ $block ] = [ $block, $attr ];
		}
		return $cases;
	}

	/**
	 * The `init` callback loads defaults for every block the CSS builders read.
	 */
	public function test_init_block_attributes_loads_every_css_block(): void {
		Spec_Gb_Helper::$block_list = null;

		Spec_Gb_Helper::init_block_attributes();

		foreach ( array_keys( self::COLOUR_ATTR ) as $block ) {
			$this->assertNotEmpty( Spec_Gb_Helper::$block_list[ $block ]['attributes'], $block );
		}
	}

	/**
	 * Before the `init` callback, the accessor loads the list itself.
	 */
	public function test_get_block_defaults_loads_list_before_init_callback(): void {
		$expected = Spec_Gb_Helper::$block_list['srfm/image']['attributes'];

		Spec_Gb_Helper::$block_list = null;

		$this->assertSame( $expected, Spec_Gb_Helper::get_block_defaults( 'srfm/image' ) );
	}

	/**
	 * A block with no registered defaults gets an empty array, never null.
	 */
	public function test_get_block_defaults_unknown_block_is_empty_array(): void {
		$this->assertSame( [], Spec_Gb_Helper::get_block_defaults( 'srfm/not-a-block' ) );
	}

	/**
	 * An object where a colour string is expected emits neither its keys nor its values.
	 *
	 * @dataProvider colour_attr_provider
	 *
	 * @param string $block Block name.
	 * @param string $attr  Colour attribute.
	 */
	public function test_generate_css_drops_non_scalar_value( $block, $attr ): void {
		$css = $this->css_for(
			$block,
			[
				'block_id'              => 'abc123',
				$attr                   => [ 'x{}body{display:none}srfmprobe' => 'srfmprobe' ],
				'imageBoxShadowHOffset' => 5,
			]
		);

		$this->assertStringNotContainsString( 'display:none', $css );
		$this->assertStringNotContainsString( 'srfmprobe', $css );
		$this->assert_every_rule_scoped_to( 'abc123', $css );
	}

	/**
	 * Colour values the block controls produce.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function legit_value_provider() {
		$values = [
			'hex'      => '#ff00aa',
			'rgba'     => 'rgba(10, 20, 30, 0.5)',
			'var'      => 'var(--ast-global-color-0)',
			'gradient' => 'linear-gradient(90deg, rgba(6,147,227,1) 0%, rgb(155,81,224) 100%)',
		];
		$cases  = [];
		foreach ( self::COLOUR_ATTR as $block => $attr ) {
			foreach ( $values as $label => $value ) {
				$cases[ "$block $label" ] = [ $block, $attr, $value ];
			}
		}
		return $cases;
	}

	/**
	 * Legitimate values are emitted unchanged.
	 *
	 * @dataProvider legit_value_provider
	 *
	 * @param string $block Block name.
	 * @param string $attr  Colour attribute.
	 * @param string $value Attribute value.
	 */
	public function test_generate_css_keeps_legitimate_value( $block, $attr, $value ): void {
		$css = $this->css_for(
			$block,
			[
				'block_id'              => 'abc123',
				$attr                   => $value,
				'imageBoxShadowHOffset' => 5,
			]
		);

		$this->assertStringContainsString( $value, $css );
	}

	/**
	 * Hostile block ids and what each is reduced to.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function hostile_block_id_provider() {
		$ids   = [
			'selector list'  => [ 'x, body', 'xbody' ],
			'brace breakout' => [ 'x{} body{display:none} y', 'xbodydisplaynoney' ],
			'style close'    => [ 'x</style>', 'xstyle' ],
		];
		$cases = [];
		foreach ( array_keys( self::COLOUR_ATTR ) as $block ) {
			foreach ( $ids as $label => $pair ) {
				$cases[ "$block $label" ] = [ $block, $pair[0], $pair[1] ];
			}
		}
		return $cases;
	}

	/**
	 * The block id cannot change which elements a rule selects.
	 *
	 * @dataProvider hostile_block_id_provider
	 *
	 * @param string $block       Block name.
	 * @param string $block_id    Submitted block_id.
	 * @param string $expected_id block_id after sanitising.
	 */
	public function test_get_block_css_and_js_keeps_block_id_inside_selector( $block, $block_id, $expected_id ): void {
		$css = $this->css_for(
			$block,
			[
				'block_id'                  => $block_id,
				self::COLOUR_ATTR[ $block ] => '#000',
				'imageBoxShadowHOffset'     => 5,
				// The mask rule puts the block id inside a selector key too.
				'maskShape'                 => 'circle',
			]
		);

		$this->assertNotSame( '', $css );
		$this->assert_every_rule_scoped_to( $expected_id, $css );
	}

	/**
	 * A non-scalar block id is treated as empty.
	 */
	public function test_get_block_css_and_js_ignores_non_scalar_block_id(): void {
		$css = $this->css_for(
			'srfm/icon',
			[
				'block_id'  => [ 'x' ],
				'iconColor' => '#000',
			]
		);

		$this->assert_every_rule_scoped_to( '', $css );
	}

	/**
	 * block_id values and what sanitize_block_id() keeps.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function block_id_provider() {
		return [
			'saved hex id'   => [ 'a1b2c3d4', 'a1b2c3d4' ],
			'dash and score' => [ 'a-b_c', 'a-b_c' ],
			'integer'        => [ 123, '123' ],
			'selector chars' => [ 'x{} body, y</style>', 'xbodyystyle' ],
			'array'          => [ [ 'x' ], '' ],
			'null'           => [ null, '' ],
		];
	}

	/**
	 * Only identifier characters of a scalar block_id are kept.
	 *
	 * @dataProvider block_id_provider
	 *
	 * @param mixed  $block_id Saved block_id.
	 * @param string $expected Sanitised id.
	 */
	public function test_sanitize_block_id( $block_id, $expected ): void {
		$this->assertSame( $expected, Spec_Gb_Helper::sanitize_block_id( $block_id ) );
	}

	/**
	 * A non-scalar shadow colour is treated as unset.
	 */
	public function test_generate_shadow_css_ignores_non_scalar_color(): void {
		$shadow = [
			'horizontal' => 5,
			'color'      => [ 'x' => 'srfmprobe' ],
		];

		$this->assertSame( '', Spec_Gb_Helper::generate_shadow_css( $shadow ) );

		$shadow['alt_color'] = '#000';
		$this->assertSame( '5px 0 0 #000', Spec_Gb_Helper::generate_shadow_css( $shadow ) );
	}

	/**
	 * Each block's render_html() prints the same sanitised block id the CSS selectors use.
	 *
	 * @dataProvider hostile_block_id_provider
	 *
	 * @param string $block       Block name.
	 * @param string $block_id    Submitted block_id.
	 * @param string $expected_id block_id after sanitising.
	 */
	public function test_render_html_class_matches_css_block_id( $block, $block_id, $expected_id ): void {
		$html = render_block(
			[
				'blockName'    => $block,
				'attrs'        => [ 'block_id' => $block_id ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);

		$processor = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag(), "$block rendered no markup." );
		$this->assertTrue( $processor->has_class( 'uagb-block-' . $expected_id ), "$block wrapper class: " . $processor->get_attribute( 'class' ) );
	}

	/**
	 * The icon template emits only the markup Spec_Icon::ALLOWED_SVG_HTML keeps.
	 */
	public function test_render_svg_html_emits_only_allowlisted_markup(): void {
		$html = Spec_Gb_Helper::render_svg_html( 'circle-check', true );
		$this->assertIsString( $html );

		$allowed   = [
			'SVG'  => [ 'viewbox', 'xmlns' ],
			'PATH' => [ 'd' ],
		];
		$seen      = [];
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();
			$this->assertArrayHasKey( $tag, $allowed, "Unexpected <$tag> in the icon template." );
			$names = $processor->get_attribute_names_with_prefix( '' );
			sort( $names );
			$this->assertSame( $allowed[ $tag ], $names, "Unexpected attributes on <$tag>." );
			$this->assertNotEmpty( $processor->get_attribute( 'SVG' === $tag ? 'viewbox' : 'd' ) );
			$seen[] = $tag;
		}

		$this->assertSame( [ 'SVG', 'PATH' ], $seen );
	}

	/**
	 * Every selector in every rule must be a descendant of .uagb-block-{$id}.
	 *
	 * @param string $id  Expected block id.
	 * @param string $css Generated CSS.
	 */
	private function assert_every_rule_scoped_to( $id, $css ) {
		$this->assertSame( substr_count( $css, '{' ), substr_count( $css, '}' ), 'Braces stay balanced.' );
		preg_match_all( '/(?:^|})([^{}]+){/', $css, $m );
		$this->assertNotEmpty( $m[1] );
		foreach ( $m[1] as $prelude ) {
			foreach ( explode( ',', $prelude ) as $selector ) {
				$this->assertMatchesRegularExpression( '/^\.uagb-block-' . preg_quote( $id, '/' ) . '(?![\w-])/', ltrim( $selector ), "Selector escaped its block scope: $prelude" );
			}
		}
	}

	/**
	 * A synced-pattern reference nested in a container that points back at its
	 * own pattern is expanded exactly once.
	 *
	 * @return void
	 */
	public function test_get_block_css_and_js_expands_nested_self_ref_once() {
		$self_id = $this->create_ref_post( '' );
		wp_update_post(
			[
				'ID'           => $self_id,
				'post_content' => $this->nested_ref_markup( 'group', $self_id ),
			]
		);

		$this->assertSame( 2, $this->count_ref_expansions( $self_id ) );
	}

	/**
	 * Two synced patterns referencing each other through nested refs are each
	 * expanded once.
	 *
	 * @return void
	 */
	public function test_get_block_css_and_js_expands_mutual_nested_refs_once() {
		$a = $this->create_ref_post( '' );
		$b = $this->create_ref_post( $this->nested_ref_markup( 'columns', $a ) );
		wp_update_post(
			[
				'ID'           => $a,
				'post_content' => $this->nested_ref_markup( 'group', $b ),
			]
		);

		$this->assertSame( 3, $this->count_ref_expansions( $a ) );
	}

	/**
	 * Nested refs are expanded only for published, non-password wp_block posts.
	 *
	 * @return void
	 */
	public function test_get_block_css_and_js_skips_nested_ref_that_is_not_a_published_pattern() {
		$paragraph = '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->';

		$this->assertSame( 2, $this->count_ref_expansions( $this->create_ref_post( $paragraph ) ), 'Published wp_block must be expanded.' );
		$this->assertSame( 1, $this->count_ref_expansions( $this->create_ref_post( $paragraph, [ 'post_status' => 'draft' ] ) ), 'Draft wp_block must not be expanded.' );
		$this->assertSame( 1, $this->count_ref_expansions( $this->create_ref_post( $paragraph, [ 'post_type' => 'post' ] ) ), 'Non-wp_block post must not be expanded.' );
		$this->assertSame( 1, $this->count_ref_expansions( $this->create_ref_post( $paragraph, [ 'post_password' => 'pw' ] ) ), 'Password-protected wp_block must not be expanded.' );
	}

	/**
	 * A top-level ref goes through the same published-pattern policy as a nested one.
	 *
	 * @return void
	 */
	public function test_get_assets_skips_top_level_ref_that_is_not_a_published_pattern() {
		$draft = $this->create_ref_post( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->', [ 'post_status' => 'draft' ] );

		$this->reset_seen_refs();
		$blocks = parse_blocks( '<!-- wp:block {"ref":' . $draft . '} /-->' );
		$parses = $this->watch_parses();
		Spec_Gb_Helper::get_instance()->get_assets( $blocks );
		remove_filter( 'block_parser_class', $parses['filter'] );

		$this->assertSame( 0, $parses['count']->value );
	}

	/**
	 * Post IDs created by a test.
	 *
	 * @var int[]
	 */
	private $created_posts = [];

	/**
	 * Create a post a core/block ref can point at.
	 *
	 * @param string $content Post content.
	 * @param array  $args    Overrides for wp_insert_post().
	 * @return int
	 */
	private function create_ref_post( $content, array $args = [] ) {
		$id                    = wp_insert_post(
			array_merge(
				[
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_title'   => 'ref',
					'post_content' => $content,
				],
				$args
			)
		);
		$this->created_posts[] = $id;
		return $id;
	}

	/**
	 * Container block markup holding a core/block ref.
	 *
	 * @param string $container Core container block name.
	 * @param int    $ref       Referenced post ID.
	 * @return string
	 */
	private function nested_ref_markup( $container, $ref ) {
		return '<!-- wp:' . $container . ' --><div><!-- wp:block {"ref":' . $ref . '} /--></div><!-- /wp:' . $container . ' -->';
	}

	/**
	 * Walk a container holding a ref to $ref and return how many times block
	 * content was parsed (1 for the page itself, +1 per expanded ref).
	 *
	 * @param int $ref Referenced post ID.
	 * @return int
	 */
	private function count_ref_expansions( $ref ) {
		$this->reset_seen_refs();
		$parses = $this->watch_parses();
		try {
			$blocks = parse_blocks( $this->nested_ref_markup( 'group', $ref ) );
			Spec_Gb_Helper::get_instance()->get_assets( $blocks );
		} finally {
			remove_filter( 'block_parser_class', $parses['filter'] );
		}
		return $parses['count']->value;
	}

	/**
	 * Count parse_blocks() calls; abort an unbounded walk instead of exhausting memory.
	 *
	 * @return array{count: object, filter: callable}
	 */
	private function watch_parses() {
		$count  = (object) [ 'value' => 0 ];
		$filter = static function ( $class ) use ( $count ) {
			if ( ++$count->value > 50 ) {
				throw new RuntimeException( 'Block ref expansion is unbounded.' );
			}
			return $class;
		};
		add_filter( 'block_parser_class', $filter );
		return [
			'count'  => $count,
			'filter' => $filter,
		];
	}

	/**
	 * Empty the per-request seen-refs set.
	 *
	 * @return void
	 */
	private function reset_seen_refs() {
		$prop = new ReflectionProperty( Spec_Gb_Helper::class, 'seen_refs' );
		$prop->setAccessible( true );
		$prop->setValue( null, [] );
	}

	/**
	 * A font family that is not a string is not registered, and the block still renders.
	 *
	 * @dataProvider non_string_font_family_provider
	 *
	 * @param string $name  Block name.
	 * @param array  $attrs Block attributes.
	 */
	public function test_blocks_google_font_ignores_non_string_font_family( $name, $attrs ) {
		$backup                 = Spec_Gb_Helper::$gfonts;
		Spec_Gb_Helper::$gfonts = [];
		try {
			$result = Spec_Gb_Helper::get_instance()->get_block_css_and_js(
				[
					'blockName'   => $name,
					'attrs'       => $attrs,
					'innerBlocks' => [],
				]
			);

			$this->assertIsArray( $result['css'] );
			$this->assertSame( [], Spec_Gb_Helper::$gfonts );
		} finally {
			Spec_Gb_Helper::$gfonts = $backup;
		}
	}

	/**
	 * Font-family attributes of every block that loads Google fonts, holding a non-string.
	 *
	 * @return array
	 */
	public function non_string_font_family_provider() {
		return [
			'heading head, array'       => [ 'srfm/advanced-heading', [ 'block_id' => 'a1', 'headLoadGoogleFonts' => true, 'headFontFamily' => [ 1 ] ] ],
			'heading subhead, array'    => [ 'srfm/advanced-heading', [ 'block_id' => 'a2', 'subHeadLoadGoogleFonts' => true, 'subHeadFontFamily' => [ 1 ] ] ],
			'heading highlight, object' => [ 'srfm/advanced-heading', [ 'block_id' => 'a3', 'highLightLoadGoogleFonts' => true, 'highLightFontFamily' => [ 'k' => 'v' ] ] ],
			'image heading, array'      => [ 'srfm/image', [ 'block_id' => 'i1', 'headingLoadGoogleFonts' => true, 'headingFontFamily' => [ 'a' ] ] ],
			'image caption, object'     => [ 'srfm/image', [ 'block_id' => 'i2', 'captionLoadGoogleFonts' => true, 'captionFontFamily' => [ 'k' => 'v' ] ] ],
			'separator, array'          => [ 'srfm/separator', [ 'block_id' => 's1', 'elementTextLoadGoogleFonts' => true, 'elementTextFontFamily' => [ 'a' ] ] ],
			'heading head, empty'       => [ 'srfm/advanced-heading', [ 'block_id' => 'a4', 'headLoadGoogleFonts' => true, 'headFontFamily' => '' ] ],
		];
	}

	/**
	 * A string font family is still registered, with a scalar weight, and a non-scalar weight is dropped.
	 */
	public function test_blocks_google_font_registers_string_font_family() {
		$backup                 = Spec_Gb_Helper::$gfonts;
		Spec_Gb_Helper::$gfonts = [];
		try {
			Spec_Gb_Helper::blocks_google_font( true, 'Roboto', '700' );
			Spec_Gb_Helper::blocks_google_font( true, 'Roboto', 400 );
			Spec_Gb_Helper::blocks_google_font( true, 'Roboto', [ 'x' ] );
			Spec_Gb_Helper::blocks_google_font( true, 'Lato', [ 'x' ] );
			Spec_Gb_Helper::blocks_google_font( false, 'Inter', '400' );
			Spec_Gb_Helper::blocks_google_font( 'true', 'Inter', '400' );

			$this->assertSame(
				[
					'Roboto' => [
						'fontfamily'   => 'Roboto',
						'fontvariants' => [ '700', '400' ],
					],
					'Lato'   => [
						'fontfamily'   => 'Lato',
						'fontvariants' => [],
					],
				],
				Spec_Gb_Helper::$gfonts
			);
		} finally {
			Spec_Gb_Helper::$gfonts = $backup;
		}
	}
}
