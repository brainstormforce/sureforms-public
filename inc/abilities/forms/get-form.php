<?php
/**
 * Get Form Ability.
 *
 * @package sureforms
 * @since 2.5.2
 */

namespace SRFM\Inc\Abilities\Forms;

use SRFM\Inc\Abilities\Abstract_Ability;
use SRFM\Inc\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get_Form ability class.
 *
 * Retrieves detailed information about a specific SureForms form,
 * including its field structure parsed from Gutenberg blocks.
 *
 * @since 2.5.2
 */
class Get_Form extends Abstract_Ability {
	use Form_Field_Schema;
	use Form_Metadata;

	/**
	 * Block attributes whose name differs from the field property that sets them.
	 */
	public const INPUT_NAMES = [
		'textarea'    => [ 'maxLength' => 'textLength' ],
		'upload'      => [
			'fileSizeLimit' => 'uploadSize',
			'multiple'      => 'multiUpload',
			'maxFiles'      => 'multiFilesNumber',
		],
		'date-picker' => [
			'min' => 'minDate',
			'max' => 'maxDate',
		],
		'time-picker' => [
			'min' => 'minTime',
			'max' => 'maxTime',
		],
		'rating'      => [ 'showText' => 'showTooltip' ],
	];

	/**
	 * Constructor.
	 *
	 * @since 2.5.2
	 */
	public function __construct() {
		$this->id          = 'sureforms/get-form';
		$this->tool_type   = 'read';
		$this->resource    = 'forms';
		$this->label       = __( 'Get SureForms Form Details', 'sureforms' );
		$this->description = __( 'Retrieve detailed information about a specific SureForms form including its fields, settings, and shortcode. `formMetaData` holds every form setting (confirmation, email notifications, compliance, scheduling and restrictions, styling, custom CSS) in the same shape update-form accepts, so read it here before changing a setting.', 'sureforms' );
		$this->capability  = 'manage_options';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 2.14.7
	 */
	public function get_examples() {
		return [
			'What fields does my contact form have?',
			'Show me the details of form 42',
			'Which fields are required on this form?',
			'Describe the Job Application form',
			'What is the submit button text on this form?',
			'Who gets the email notifications for this form?',
			'Is GDPR compliance on for my contact form?',
		];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_annotations() {
		return [
			'readonly'      => true,
			'destructive'   => false,
			'idempotent'    => true,
			'priority'      => 1.0,
			'openWorldHint' => false,
		];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_input_schema() {
		return [
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => [
				'form_id' => [
					'type'        => 'integer',
					'description' => __( 'The ID of the form to retrieve.', 'sureforms' ),
				],
			],
			'required'             => [ 'form_id' ],
		];
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_output_schema() {
		return [
			'type'       => 'object',
			'properties' => [
				'form_id'      => [ 'type' => 'integer' ],
				'title'        => [ 'type' => 'string' ],
				'status'       => [ 'type' => 'string' ],
				'fields'       => [
					'type'  => 'array',
					'items' => [
						'type'        => 'object',
						'properties'  => [
							'type'     => [ 'type' => 'string' ],
							'label'    => [ 'type' => 'string' ],
							'slug'     => [ 'type' => 'string' ],
							'required' => [ 'type' => 'boolean' ],
						],
						'description' => __( 'A field and its settings, named as in the create-form and update-form input, where `type` is `fieldType`.', 'sureforms' ),
					],
				],
				'settings'     => [ 'type' => 'object' ],
				'formMetaData' => [
					'type'        => 'object',
					'description' => __( 'All form settings in the shape of the update-form `formMetaData` input. Each email notification carries the `id` that update-form uses to edit or delete it.', 'sureforms' ),
				],
				'shortcode'    => [ 'type' => 'string' ],
			],
		];
	}

	/**
	 * Execute the get-form ability.
	 *
	 * @param array<string,mixed> $input Validated input data.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function execute( $input ) {
		$form_id = Helper::get_integer_value( $input['form_id'] ?? 0 );
		$post    = get_post( $form_id );

		if ( ! $post || SRFM_FORMS_POST_TYPE !== $post->post_type ) {
			return new \WP_Error(
				'srfm_form_not_found',
				__( 'Form not found.', 'sureforms' ),
				[ 'status' => 404 ]
			);
		}

		// Parse blocks to extract field structure.
		$blocks = parse_blocks( $post->post_content );
		$fields = $this->extract_fields_from_blocks( $blocks, $this->get_form_field_schema() );

		// Gather form settings from post meta.
		$settings = [
			'submit_button_text'       => Helper::get_meta_value( $form_id, '_srfm_submit_button_text' ),
			'use_label_as_placeholder' => Helper::get_meta_value( $form_id, '_srfm_use_label_as_placeholder' ),
			'form_container_width'     => Helper::get_meta_value( $form_id, '_srfm_form_container_width' ),
			'instant_form'             => Helper::get_meta_value( $form_id, '_srfm_instant_form' ),
			'submit_alignment'         => Helper::get_meta_value( $form_id, '_srfm_submit_alignment' ),
			'form_recaptcha'           => Helper::get_meta_value( $form_id, '_srfm_form_recaptcha' ),
		];

		return [
			'form_id'      => $form_id,
			'title'        => $post->post_title,
			'status'       => $post->post_status,
			'fields'       => $fields,
			'settings'     => $settings,
			'formMetaData' => $this->read_form_metadata( $form_id ),
			'shortcode'    => sprintf( '[sureforms id="%d"]', $form_id ),
		];
	}

	/**
	 * Extract field information from parsed Gutenberg blocks.
	 *
	 * Each field also carries the settings the form abilities accept, under their input
	 * names, when the stored value is one the input takes.
	 *
	 * @param array<mixed>        $blocks Parsed blocks array.
	 * @param array<string,mixed> $schema Field properties of the form abilities.
	 * @since 2.5.2
	 * @return array<array<string,mixed>>
	 */
	private function extract_fields_from_blocks( $blocks, $schema ) {
		$fields = [];

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$block_name = Helper::get_string_value( $block['blockName'] ?? '' );

			if ( empty( $block_name ) ) {
				continue;
			}

			$inner_blocks = Helper::get_array_value( $block['innerBlocks'] ?? [] );

			// Only process srfm/* blocks.
			if ( 0 !== strpos( $block_name, 'srfm/' ) ) {
				// Check inner blocks for nested structures.
				if ( ! empty( $inner_blocks ) ) {
					$fields = array_merge( $fields, $this->extract_fields_from_blocks( $inner_blocks, $schema ) );
				}
				continue;
			}

			// Skip the form wrapper block itself.
			if ( 'srfm/form' === $block_name ) {
				if ( ! empty( $inner_blocks ) ) {
					$fields = array_merge( $fields, $this->extract_fields_from_blocks( $inner_blocks, $schema ) );
				}
				continue;
			}

			$attrs = Helper::get_array_value( $block['attrs'] ?? [] );

			// Saved markup leaves out attributes at their default, so read them the way the block renders.
			$block_type = \WP_Block_Type_Registry::get_instance()->get_registered( $block_name );
			if ( $block_type ) {
				$attrs = $block_type->prepare_attributes_for_render( $attrs );
			}

			$field = [
				'type'     => str_replace( 'srfm/', '', $block_name ),
				'label'    => $attrs['label'] ?? '',
				'slug'     => $attrs['slug'] ?? '',
				'required' => ! empty( $attrs['required'] ),
			];

			$attrs['helpText']     = $attrs['help'] ?? '';
			$attrs['fieldOptions'] = $attrs['options'] ?? [];
			$attrs['allowedTypes'] = implode( ',', array_column( Helper::get_array_value( $attrs['allowedFormats'] ?? [] ), 'value' ) );
			foreach ( self::INPUT_NAMES[ $field['type'] ] ?? [] as $attribute => $property ) {
				$attrs[ $property ] = $attrs[ $attribute ] ?? '';
				unset( $attrs[ $attribute ] );
			}
			foreach ( array_intersect_key( $attrs, array_diff_key( $schema, $field ) ) as $key => $value ) {
				if ( '' !== $value && [] !== $value && true === rest_validate_value_from_schema( $value, Helper::get_array_value( $schema[ $key ] ), $key ) ) {
					$field[ $key ] = $value;
				}
			}

			$fields[] = $field;
		}

		return $fields;
	}
}
