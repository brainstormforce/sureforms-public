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

	public function tearDown(): void {
		remove_all_filters( 'wp_kses_allowed_html' );
		parent::tearDown();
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
		add_filter(
			'wp_kses_allowed_html',
			static function ( $tags, $context ) {
				if ( 'post' === $context ) {
					$tags['svg']  = [ 'width' => true ];
					$tags['path'] = [ 'd' => true ];
				}
				return $tags;
			},
			10,
			2
		);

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
