<?php
/**
 * Tests for the Textarea_Markup field class.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Fields\Textarea_Markup;

class Test_Textarea_Markup extends TestCase {

	protected $textarea_markup;

	protected function setUp(): void {
		$attributes = [
			'required'     => false,
			'fieldWidth'   => '',
			'label'        => 'Message',
			'help'         => '',
			'block_id'     => 'ta001',
			'formId'       => '1',
			'slug'         => 'message',
			'placeholder'  => 'Type your message',
			'defaultValue' => '',
			'checked'      => '',
			'isUnique'     => false,
			'maxLength'    => '500',
			'rows'         => '5',
			'errorMsg'     => '',
			'isRichText'   => false,
			'readOnly'     => false,
		];
		$this->textarea_markup = new Textarea_Markup( $attributes );
	}

	/**
	 * Test markup contains textarea element with correct attributes.
	 */
	public function test_markup_contains_textarea_element() {
		$markup = $this->textarea_markup->markup();
		$this->assertStringContainsString( '<textarea', $markup );
		$this->assertStringContainsString( 'srfm-input-textarea', $markup );
		$this->assertStringContainsString( 'data-block-id="ta001"', $markup );
		$this->assertStringContainsString( 'maxLength="500"', $markup );
		$this->assertStringContainsString( 'rows="5"', $markup );
	}

	/**
	 * Test markup with rich text editor enabled.
	 */
	public function test_markup_with_richtext_enabled() {
		$attributes = [
			'required'     => false,
			'fieldWidth'   => '',
			'label'        => 'Rich Message',
			'help'         => '',
			'block_id'     => 'ta002',
			'formId'       => '1',
			'slug'         => 'rich-message',
			'placeholder'  => '',
			'defaultValue' => '',
			'checked'      => '',
			'isUnique'     => false,
			'maxLength'    => '',
			'rows'         => '',
			'errorMsg'     => '',
			'isRichText'   => true,
			'readOnly'     => false,
		];
		$textarea = new Textarea_Markup( $attributes );
		$markup   = $textarea->markup();
		$this->assertStringContainsString( 'data-is-richtext="true"', $markup );
		$this->assertStringContainsString( 'srfm-richtext', $markup );
		$this->assertStringContainsString( 'quill-editor-container', $markup );
	}

	/**
	 * A rich text default is HTML the editor parses, so character references in it
	 * must reach the browser as references: decoding the textarea once gives back
	 * exactly the stored default, never new markup.
	 *
	 * @dataProvider richtext_defaults
	 *
	 * @param string $default Stored default value.
	 */
	public function test_richtext_default_keeps_encoded_markup_encoded( $default ) {
		$markup = ( new Textarea_Markup(
			[
				'label'        => 'Message',
				'block_id'     => 'ta003',
				'formId'       => '1',
				'slug'         => 'message',
				'defaultValue' => $default,
				'isRichText'   => true,
				'readOnly'     => false,
			]
		) )->markup();

		$this->assertSame( 1, preg_match( '#<textarea[^>]*>(.*?)</textarea>#s', $markup, $matches ) );
		$this->assertStringNotContainsString( '<', $matches[1] );
		$this->assertSame( $default, html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Defaults for test_richtext_default_keeps_encoded_markup_encoded().
	 *
	 * @return array<string,array<string>>
	 */
	public static function richtext_defaults() {
		return [
			'named references'   => [ '&lt;img src=x onerror=alert(1)&gt;' ],
			'numeric references' => [ '&#60;img src=x onerror=alert(1)&#x3e;' ],
			'markup'             => [ '<p><strong>Tom</strong> &amp; "Jerry"</p>' ],
			'plain text'         => [ "Tom & Jerry it's 5 < 6" ],
		];
	}
}
