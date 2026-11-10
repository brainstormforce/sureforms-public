<?php
/**
 * Form Field Schema Trait.
 *
 * Shared field-type schema and sanitization for form abilities.
 *
 * @package sureforms
 * @since 2.5.2
 */

namespace SRFM\Inc\Abilities\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Trait Form_Field_Schema
 *
 * Provides reusable form-field schema definition and field sanitization
 * for Create_Form and Update_Form abilities.
 *
 * @since 2.5.2
 */
trait Form_Field_Schema {
	/**
	 * Get the form field items schema (field types + properties).
	 *
	 * @since 2.5.2
	 * @return array<string,mixed>
	 */
	protected function get_form_field_schema() {
		$field_types = [
			'input',
			'email',
			'url',
			'textarea',
			'multi-choice',
			'checkbox',
			'gdpr',
			'number',
			'phone',
			'dropdown',
			'address',
			'inline-button',
			'payment',
		];

		/**
		 * Filter the allowed field types for form abilities.
		 *
		 * Pro and third-party plugins can use this to add their own field types.
		 *
		 * @param array<string> $field_types Array of field type slugs.
		 * @since 2.5.2
		 */
		$field_types = apply_filters( 'srfm_ability_form_field_types', $field_types );

		// Core field properties.
		$field_properties = [
			'label'           => [
				'type'        => 'string',
				'description' => __( 'Field label. e.g. First Name', 'sureforms' ),
			],
			'required'        => [
				'type'        => 'boolean',
				'description' => __( 'Whether the field is required.', 'sureforms' ),
			],
			'fieldType'       => [
				'type'        => 'string',
				'description' => __( 'The field type.', 'sureforms' ),
				'enum'        => $field_types,
			],
			'helpText'        => [
				'type'        => 'string',
				'description' => __( 'Help text describing the field.', 'sureforms' ),
			],
			'defaultValue'    => [
				'type'        => 'string',
				'description' => __( 'Default value for the field.', 'sureforms' ),
			],
			'fieldOptions'    => [
				'type'        => 'array',
				'description' => __( 'Options for dropdown or multi-choice fields.', 'sureforms' ),
				'items'       => [
					'type'       => 'object',
					'properties' => [
						'optionTitle' => [ 'type' => 'string' ],
						'label'       => [ 'type' => 'string' ],
						'description' => [
							'type'        => 'string',
							'description' => __( 'Text shown under the option. Multiple Choice only; Dropdown ignores it.', 'sureforms' ),
						],
					],
				],
			],
			'singleSelection' => [
				'type'        => 'boolean',
				'description' => __( 'Allow only single selection in multi-choice field.', 'sureforms' ),
			],
			'isUnique'        => [
				'type'        => 'boolean',
				'description' => __( 'Whether the field value must be unique.', 'sureforms' ),
			],
			'textLength'      => [
				'type'        => 'integer',
				'description' => __( 'Maximum character length.', 'sureforms' ),
			],
			// `placeholder` — @since 2.10.0 (added alongside the HTML-form converter)
			'placeholder'     => [
				'type'        => 'string',
				'description' => __( 'Placeholder text shown inside the empty input/textarea or as the empty first option in a dropdown.', 'sureforms' ),
			],
			'className'       => [
				'type'        => 'string',
				'description' => __( 'Additional CSS class(es) for the field wrapper. Space-separate multiple classes, e.g. "vk-0 highlight".', 'sureforms' ),
			],
			'slug'            => [
				'type'        => 'string',
				'description' => __( 'Unique field slug, lowercase with hyphens, e.g. "customer-email". Other fields refer to this field by its slug.', 'sureforms' ),
			],
		];

		$amount_types = [ 'fixed', 'variable', 'user-choice' ];
		$amount       = static function ( $description ) {
			return [
				'type'        => 'number',
				'description' => $description,
			];
		};

		// Payment field settings, read by Field_Mapping for the `payment` field type.
		$field_properties += [
			'paymentType'                     => [
				'type'        => 'string',
				'description' => __( 'Payment field only. Charge once, as a recurring subscription, or let the user choose between both.', 'sureforms' ),
				'enum'        => [ 'one-time', 'subscription', 'both' ],
			],
			'amountType'                      => [
				'type'        => 'string',
				'description' => __( 'Payment field only. "fixed" charges fixedAmount, "variable" charges the value of the number field in variableAmountField, "user-choice" lets the user enter an amount of at least minimumAmount.', 'sureforms' ),
				'enum'        => $amount_types,
			],
			'fixedAmount'                     => $amount( __( 'Payment field only. Amount in major currency units, e.g. 49.99.', 'sureforms' ) ),
			'minimumAmount'                   => $amount( __( 'Payment field only. Lowest amount the user can enter when amountType is "user-choice".', 'sureforms' ) ),
			'amountLabel'                     => [
				'type'        => 'string',
				'description' => __( 'Payment field only. Label of the amount input when amountType is "user-choice".', 'sureforms' ),
			],
			'variableAmountField'             => [
				'type'        => 'string',
				'description' => __( 'Payment field only. Slug of the number field whose value is charged when amountType is "variable".', 'sureforms' ),
			],
			'customerNameField'               => [
				'type'        => 'string',
				'description' => __( 'Payment field only. Slug of the field holding the customer name.', 'sureforms' ),
			],
			'customerEmailField'              => [
				'type'        => 'string',
				'description' => __( 'Payment field only. Slug of the email field holding the customer email. Required for subscriptions.', 'sureforms' ),
			],
			'subscriptionPlan'                => [
				'type'        => 'object',
				'description' => __( 'Payment field only. Plan for "subscription" and "both" payment types.', 'sureforms' ),
				'properties'  => [
					'name'          => [ 'type' => 'string' ],
					'interval'      => [
						'type' => 'string',
						'enum' => [ 'day', 'week', 'month', 'quarter', 'year' ],
					],
					'billingCycles' => [
						'type'        => [ 'integer', 'string' ],
						'description' => __( 'Number of payments, or "ongoing" until cancelled.', 'sureforms' ),
					],
				],
			],
			'oneTimeLabel'                    => [
				'type'        => 'string',
				'description' => __( 'Payment type "both" only. Label of the one-time choice.', 'sureforms' ),
			],
			'subscriptionLabel'               => [
				'type'        => 'string',
				'description' => __( 'Payment type "both" only. Label of the subscription choice.', 'sureforms' ),
			],
			'defaultPaymentChoice'            => [
				'type'        => 'string',
				'description' => __( 'Payment type "both" only. Choice selected by default.', 'sureforms' ),
				'enum'        => [ 'one-time', 'subscription' ],
			],
			'oneTimeAmountType'               => [
				'type'        => 'string',
				'description' => __( 'Payment type "both" only. amountType of the one-time choice.', 'sureforms' ),
				'enum'        => $amount_types,
			],
			'oneTimeFixedAmount'              => $amount( __( 'Payment type "both" only. fixedAmount of the one-time choice.', 'sureforms' ) ),
			'oneTimeMinimumAmount'            => $amount( __( 'Payment type "both" only. minimumAmount of the one-time choice.', 'sureforms' ) ),
			'oneTimeVariableAmountField'      => [
				'type'        => 'string',
				'description' => __( 'Payment type "both" only. variableAmountField of the one-time choice.', 'sureforms' ),
			],
			'subscriptionAmountType'          => [
				'type'        => 'string',
				'description' => __( 'Payment type "both" only. amountType of the subscription choice.', 'sureforms' ),
				'enum'        => $amount_types,
			],
			'subscriptionFixedAmount'         => $amount( __( 'Payment type "both" only. fixedAmount of the subscription choice.', 'sureforms' ) ),
			'subscriptionMinimumAmount'       => $amount( __( 'Payment type "both" only. minimumAmount of the subscription choice.', 'sureforms' ) ),
			'subscriptionVariableAmountField' => [
				'type'        => 'string',
				'description' => __( 'Payment type "both" only. variableAmountField of the subscription choice.', 'sureforms' ),
			],
		];

		/**
		 * Filter additional field properties for form ability schemas.
		 *
		 * Pro and third-party plugins can use this to add field-specific
		 * properties (e.g. upload, rating, date-picker, time-picker options).
		 *
		 * @param array<string,array<string,mixed>> $properties Additional field properties. Default empty array.
		 * @since 2.5.2
		 */
		$additional_properties = apply_filters( 'srfm_ability_form_field_properties', [] );

		if ( ! empty( $additional_properties ) && is_array( $additional_properties ) ) {
			$field_properties = array_merge( $field_properties, $additional_properties );
		}

		return $field_properties;
	}

	/**
	 * Sanitize form field string properties before passing to Field_Mapping.
	 *
	 * @param array<int,array<string,mixed>> $fields Raw form fields from input.
	 * @since 2.5.2
	 * @return array<int,array<string,mixed>> Sanitized form fields.
	 */
	protected function sanitize_form_fields( array $fields ) {
		foreach ( $fields as $index => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			if ( isset( $field['label'] ) && is_string( $field['label'] ) ) {
				$fields[ $index ]['label'] = sanitize_text_field( $field['label'] );
			}
			if ( isset( $field['helpText'] ) && is_string( $field['helpText'] ) ) {
				$fields[ $index ]['helpText'] = sanitize_text_field( $field['helpText'] );
			}
			if ( isset( $field['defaultValue'] ) && is_string( $field['defaultValue'] ) ) {
				$fields[ $index ]['defaultValue'] = sanitize_text_field( $field['defaultValue'] );
			}
			if ( isset( $field['placeholder'] ) && is_string( $field['placeholder'] ) ) {
				$fields[ $index ]['placeholder'] = sanitize_text_field( $field['placeholder'] );
			}
			if ( isset( $field['className'] ) && is_string( $field['className'] ) ) {
				$classes                       = preg_split( '/\s+/', trim( $field['className'] ) );
				$fields[ $index ]['className'] = is_array( $classes )
					? implode( ' ', array_filter( array_map( 'sanitize_html_class', $classes ) ) )
					: '';
			}
			if ( ! empty( $field['fieldOptions'] ) && is_array( $field['fieldOptions'] ) ) {
				// @phpstan-ignore-next-line -- $field['fieldOptions'] is validated as array above.
				$field_options = $field['fieldOptions'];
				foreach ( $field_options as $opt_index => $option ) {
					if ( ! is_array( $option ) ) {
						continue;
					}
					if ( isset( $option['optionTitle'] ) && is_string( $option['optionTitle'] ) ) {
						$option['optionTitle'] = sanitize_text_field( $option['optionTitle'] );
					}
					if ( isset( $option['label'] ) && is_string( $option['label'] ) ) {
						$option['label'] = sanitize_text_field( $option['label'] );
					}
					if ( isset( $option['description'] ) && is_string( $option['description'] ) ) {
						$option['description'] = sanitize_text_field( $option['description'] );
					}
					$field_options[ $opt_index ] = $option;
				}
				$fields[ $index ]['fieldOptions'] = $field_options;
			}
		}
		return $fields;
	}
}
