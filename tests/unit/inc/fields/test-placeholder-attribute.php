<?php
/**
 * Placeholder and pre-escaped attribute fragments must survive output intact.
 *
 * @package sureforms
 */

use SRFM\Inc\Fields\Email_Markup;
use SRFM\Inc\Fields\Input_Markup;
use SRFM\Inc\Fields\Number_Markup;
use SRFM\Inc\Fields\Phone_Markup;
use SRFM\Inc\Fields\Textarea_Markup;
use SRFM\Inc\Fields\Url_Markup;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class Test_Placeholder_Attribute extends TestCase {

	/**
	 * Placeholder text with every character esc_attr() has to encode.
	 */
	private const PLACEHOLDER = 'Say "hi" & <more>';

	/**
	 * The placeholder as it must appear in the rendered attribute.
	 */
	private const ESCAPED = 'placeholder="Say &quot;hi&quot; &amp; &lt;more&gt;"';

	/**
	 * Attributes shared by every field under test.
	 *
	 * @param array<string,mixed> $extra Field-specific attributes.
	 * @return array<string,mixed>
	 */
	private function attributes( array $extra = [] ) {
		return array_merge(
			[
				'required'     => false,
				'fieldWidth'   => '',
				'label'        => 'Field',
				'help'         => '',
				'block_id'     => 'ph001',
				'formId'       => '1',
				'slug'         => 'field',
				'placeholder'  => self::PLACEHOLDER,
				'defaultValue' => '',
				'checked'      => '',
				'isUnique'     => false,
				'errorMsg'     => '',
				'duplicateMsg' => '',
				'readOnly'     => false,
			],
			$extra
		);
	}

	/**
	 * Field classes that render a placeholder attribute.
	 *
	 * @return array<string,array{0:class-string,1:array<string,mixed>}>
	 */
	public function fields_provider() {
		return [
			'input'    => [ Input_Markup::class, [ 'textLength' => '100', 'inputMask' => '' ] ],
			'email'    => [ Email_Markup::class, [ 'isConfirmEmail' => false, 'confirmLabel' => '' ] ],
			'phone'    => [ Phone_Markup::class, [] ],
			'textarea' => [ Textarea_Markup::class, [ 'maxLength' => '500', 'rows' => '5', 'isRichText' => false ] ],
			'url'      => [ Url_Markup::class, [] ],
			'number'   => [ Number_Markup::class, [ 'minValue' => '1', 'maxValue' => '100', 'formatType' => '' ] ],
		];
	}

	/**
	 * The full placeholder is rendered, entity-encoded, inside one attribute.
	 *
	 * @dataProvider fields_provider
	 * @param string              $class Field markup class.
	 * @param array<string,mixed> $extra Field-specific attributes.
	 */
	public function test_placeholder_with_quotes_is_rendered_in_full( $class, array $extra ) {
		$markup = ( new $class( $this->attributes( $extra ) ) )->markup();

		$this->assertStringContainsString( self::ESCAPED, $markup );
		$this->assertStringNotContainsString( 'placeholder="Say "', $markup );
	}

	/**
	 * The confirm-email input (label used as placeholder) keeps its full placeholder.
	 */
	public function test_confirm_email_label_placeholder_is_rendered_in_full() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Placeholder form',
			]
		);
		update_post_meta( $form_id, '_srfm_use_label_as_placeholder', '1' );

		$markup = ( new Email_Markup(
			$this->attributes(
				[
					'formId'         => (string) $form_id,
					'isConfirmEmail' => true,
					'confirmLabel'   => 'Confirm "it"',
				]
			)
		) )->markup();
		wp_delete_post( $form_id, true );

		$this->assertStringContainsString( 'placeholder="Confirm &quot;it&quot;"', $markup );
	}

	/**
	 * A default value with quotes keeps its full value attribute on the number field.
	 */
	public function test_number_default_value_with_quotes_is_rendered_in_full() {
		$markup = ( new Number_Markup(
			$this->attributes(
				[
					'defaultValue' => '5 "five"',
					'minValue'     => '1',
					'maxValue'     => '100',
					'formatType'   => '',
				]
			)
		) )->markup();

		$this->assertStringContainsString( 'value="5 &quot;five&quot;"', $markup );
	}
}
