<?php
/**
 * Helper::kses_post() keeps the content that follows inline SVG or MathML.
 *
 * @package sureforms
 */

use SRFM\Inc\Helper;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class Test_Kses_Post extends TestCase {

	/**
	 * SVG whose child element has no closing tag, as pasted from design tools.
	 */
	private const SVG_UNCLOSED_CHILD = '<p>Before</p><svg width="10" height="10"><path d="M0 0"></svg><p>After the SVG</p>';

	/**
	 * Filter added by test_leaves_svg_to_kses_when_the_site_allows_it().
	 *
	 * @var callable|null
	 */
	private $allow_svg_filter;

	public function tearDown(): void {
		if ( $this->allow_svg_filter ) {
			remove_filter( 'wp_kses_allowed_html', $this->allow_svg_filter, 10 );
			$this->allow_svg_filter = null;
		}
		parent::tearDown();
	}

	/**
	 * Inputs where an SVG tag sits next to content that must survive.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_svg_next_to_content() {
		return [
			'text between two SVGs, first unclosed' => [ 'A <svg> B <svg><path d="M0 0"></svg> C' ],
			'self-closing SVG'                      => [ '<p>x</p><svg/><p>after</p>' ],
			'svg-icon element before an SVG'        => [ '<svg-icon>i</svg-icon><p>mid</p><svg><path d="M0"></svg><p>after</p>' ],
			'uppercase tags'                        => [ '<p>a</p><SVG><PATH d="M0"></SVG><p>b</p>' ],
			'SVG start and end in different values' => [ '<p>v1 <svg></p><p>admin text</p><p>v2 </svg></p>' ],
			'unclosed child'                        => [ self::SVG_UNCLOSED_CHILD ],
			'text inside the SVG'                   => [ '<p>a</p><svg><text>Label</text></svg><p>b</p>' ],
			'SVG between serialized blocks'         => [ '<!-- wp:srfm/input {"label":"One"} /--><svg><path d="M0"><!-- wp:srfm/input {"label":"Two"} /--><svg><path d="M1"></svg><!-- wp:srfm/input {"label":"Three"} /-->' ],
		];
	}

	/**
	 * The output is what wp_kses_post() gave before WordPress 7.2: the SVG tags are
	 * removed and nothing between or after them is lost. Before 7.2 the legacy
	 * parser is the only parser, so this also checks the output there is unchanged.
	 *
	 * @dataProvider provide_svg_next_to_content
	 *
	 * @param string $html Input.
	 */
	public function test_matches_the_legacy_parser( $html ) {
		add_filter( 'wp_kses_force_legacy_parser', '__return_true', 99 );
		$legacy = wp_kses_post( $html );
		remove_filter( 'wp_kses_force_legacy_parser', '__return_true', 99 );

		$this->assertSame( $legacy, Helper::kses_post( $html ) );
	}

	/**
	 * Inputs where `<svg` is not an SVG tag, or where wp_kses_post() has no SVG problem.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_svg_text_that_is_not_a_tag() {
		return [
			'inside a comment'          => [ '<!-- <svg> --><p>after</p>' ],
			'inside an attribute value' => [ '<img alt="a <svg" src="x.png"><p>after</p>' ],
			'unterminated, in text'     => [ '2 <svg 3</p>' ],
		];
	}

	/**
	 * Text that only looks like an SVG tag is left alone, so the output is exactly
	 * what wp_kses_post() gives on the running WordPress version.
	 *
	 * @dataProvider provide_svg_text_that_is_not_a_tag
	 *
	 * @param string $html Input.
	 */
	public function test_leaves_svg_text_that_is_not_a_tag( $html ) {
		$this->assertSame( wp_kses_post( $html ), Helper::kses_post( $html ) );
	}

	public function test_import_keeps_every_block_around_an_svg() {
		$admin = wp_insert_user(
			[
				'user_login' => 'kses_import_admin',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			]
		);
		wp_set_current_user( $admin );

		$content = '<!-- wp:srfm/input {"block_id":"a1","label":"One"} /-->'
			. '<svg><path d="M0">'
			. '<!-- wp:srfm/input {"block_id":"b2","label":"Two"} /-->'
			. '<svg><path d="M1"></svg>'
			. '<!-- wp:srfm/input {"block_id":"c3","label":"Three"} /-->';

		$result = ( new \SRFM\Inc\Export() )->import_forms_with_meta(
			[
				[
					'post'      => [
						'ID'           => 4242,
						'post_title'   => 'SVG import',
						'post_content' => $content,
						'post_type'    => 'sureforms_form',
					],
					'post_meta' => [],
				],
			]
		);
		$this->assertIsArray( $result );

		$saved  = get_post( $result[4242] )->post_content;
		$labels = [];
		foreach ( parse_blocks( $saved ) as $block ) {
			if ( 'srfm/input' === $block['blockName'] ) {
				$labels[] = $block['attrs']['label'];
			}
		}
		wp_delete_post( $result[4242], true );
		wp_set_current_user( 0 );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $admin );

		$this->assertSame( [ 'One', 'Two', 'Three' ], $labels );
		$this->assertStringNotContainsString( '<svg', $saved );
	}

	public function test_keeps_content_after_svg_with_unclosed_child() {
		$out = Helper::kses_post( self::SVG_UNCLOSED_CHILD );

		$this->assertStringContainsString( '<p>Before</p>', $out );
		$this->assertStringContainsString( '<p>After the SVG</p>', $out );
		$this->assertStringNotContainsString( '<svg', $out );
	}

	public function test_keeps_content_after_nested_svg() {
		$out = Helper::kses_post( '<p>1</p><svg><svg><g><circle r="1"></g></svg></svg><p>2</p>' );

		$this->assertStringContainsString( '<p>1</p>', $out );
		$this->assertStringContainsString( '<p>2</p>', $out );
		$this->assertStringNotContainsString( 'svg', $out );
	}

	public function test_keeps_mathml_the_post_allowlist_allows() {
		if ( ! isset( wp_kses_allowed_html( 'post' )['math'] ) ) {
			$this->markTestSkipped( 'This WordPress version does not allow MathML in post content.' );
		}

		$out = Helper::kses_post( '<p>a</p><math><mi>x</mi></math><p>after</p>' );

		$this->assertStringContainsString( '<math><mi>x</mi></math>', $out );
		$this->assertStringContainsString( '<p>after</p>', $out );
	}

	public function test_keeps_content_after_svg_without_end_tag() {
		$out = Helper::kses_post( '<p>Before</p><svg><path d="M0"><p>After</p>' );

		$this->assertStringContainsString( '<p>After</p>', $out );
	}

	public function test_still_sanitizes_like_wp_kses_post() {
		$out = Helper::kses_post( '<p onclick="x()">Hi</p><script>alert(1)</script><svg><path></svg><a href="javascript:alert(1)">x</a>' );

		$this->assertStringNotContainsString( 'onclick', $out );
		$this->assertStringNotContainsString( '<script', $out );
		$this->assertStringNotContainsString( 'javascript:', $out );
		$this->assertStringContainsString( '<p>Hi</p>', $out );
	}

	public function test_leaves_svg_to_kses_when_the_site_allows_it() {
		$this->allow_svg_filter = static function ( $tags, $context ) {
			if ( 'post' === $context ) {
				$tags['svg']  = [ 'width' => true ];
				$tags['path'] = [ 'd' => true ];
			}
			return $tags;
		};
		add_filter( 'wp_kses_allowed_html', $this->allow_svg_filter, 10, 2 );

		$this->assertStringContainsString( '<svg', Helper::kses_post( '<svg width="10"><path d="M0"/></svg>' ) );
	}

	public function test_non_string_input_returns_empty_string() {
		$this->assertSame( '', Helper::kses_post( null ) );
		$this->assertSame( '', Helper::kses_post( [ 'x' ] ) );
	}

	public function test_saved_email_notification_body_keeps_content_after_svg() {
		$form_id = $this->create_form();
		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'id'         => 1,
					'status'     => true,
					'email_to'   => 'admin@example.com',
					'subject'    => 'New entry',
					'email_body' => self::SVG_UNCLOSED_CHILD,
				],
			]
		);
		$saved = get_post_meta( $form_id, '_srfm_email_notification', true );
		wp_delete_post( $form_id, true );

		$this->assertStringContainsString( 'After the SVG', $saved[0]['email_body'] );
	}

	public function test_saved_confirmation_message_keeps_content_after_svg() {
		$form_id = $this->create_form();
		update_post_meta(
			$form_id,
			'_srfm_form_confirmation',
			[
				[
					'id'                => 1,
					'confirmation_type' => 'same page',
					'message'           => self::SVG_UNCLOSED_CHILD,
				],
			]
		);
		$saved = get_post_meta( $form_id, '_srfm_form_confirmation', true );
		wp_delete_post( $form_id, true );

		$this->assertStringContainsString( 'After the SVG', $saved[0]['message'] );
	}

	/**
	 * @return int
	 */
	private function create_form() {
		return (int) wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Kses form',
			]
		);
	}
}
