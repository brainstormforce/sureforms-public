<?php
/**
 * Form Metadata Trait.
 *
 * Shared metadata override logic for form abilities.
 *
 * @package sureforms
 * @since 2.5.2
 */

namespace SRFM\Inc\Abilities\Forms;

use SRFM\Inc\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Trait Form_Metadata
 *
 * The `formMetaData` input schema and writer shared by Create_Form and
 * Update_Form, and the reader Get_Form uses to return settings in that shape.
 *
 * @since 2.5.2
 */
trait Form_Metadata {
	/**
	 * Notifications the last apply_metadata_overrides() call did not add because the form had reached max_notifications().
	 *
	 * @since 2.14.7
	 * @var int
	 */
	protected $notifications_not_added = 0;

	/**
	 * Whether the last apply_metadata_overrides() call left auto-delete off because no number of days is set.
	 *
	 * @since 2.14.7
	 * @var bool
	 */
	protected $auto_delete_needs_days = false;

	/**
	 * The spam protection the last apply_metadata_overrides() call did not turn on because its keys are not set, or ''.
	 *
	 * @since 2.14.7
	 * @var string
	 */
	protected $spam_protection_needs_keys = '';

	/**
	 * Get the `formMetaData` properties shared by the create-form and update-form input schemas.
	 *
	 * @since 2.14.7
	 * @return array<string,mixed>
	 */
	protected function get_form_metadata_schema() {
		$notification = [
			'status'       => [
				'type'        => 'boolean',
				'description' => __( 'Enable or disable the notification.', 'sureforms' ),
			],
			'name'         => [
				'type'        => 'string',
				'description' => __( 'Notification name.', 'sureforms' ),
			],
			'emailTo'      => [
				'type'        => 'string',
				'description' => __( 'Recipient email. Supports smart tags like {admin_email}.', 'sureforms' ),
			],
			'emailReplyTo' => [ 'type' => 'string' ],
			'fromName'     => [
				'type'        => 'string',
				'description' => __( 'Sender name. Supports smart tags like {site_title}.', 'sureforms' ),
			],
			'fromEmail'    => [ 'type' => 'string' ],
			'emailCc'      => [ 'type' => 'string' ],
			'emailBcc'     => [ 'type' => 'string' ],
			'subject'      => [
				'type'        => 'string',
				'description' => __( 'Email subject. Supports smart tags like {form_title}.', 'sureforms' ),
			],
			'emailBody'    => [
				'type'        => 'string',
				'description' => __( 'Email body. Supports smart tags like {all_data}.', 'sureforms' ),
			],
		];

		return [
			'formConfirmation'   => [
				'type'       => 'object',
				'properties' => [
					'confirmationMessage' => [
						'type'        => 'string',
						'description' => __( 'Message displayed after successful submission when the confirmation type is "same page".', 'sureforms' ),
					],
					'confirmationType'    => [
						'type'        => 'string',
						'description' => __( 'What happens after submission: show a message on the same page, or redirect to a page on this site or to a custom URL.', 'sureforms' ),
						'enum'        => [ 'same page', 'different page', 'custom url' ],
					],
					'pageUrl'             => [
						'type'        => 'string',
						'description' => __( 'URL of the page on this site to redirect to when the confirmation type is "different page".', 'sureforms' ),
					],
					'customUrl'           => [
						'type'        => 'string',
						'description' => __( 'URL to redirect to when the confirmation type is "custom url".', 'sureforms' ),
					],
					'submissionAction'    => [
						'type'        => 'string',
						'description' => __( 'After a "same page" submission, hide the form or reset it for another submission.', 'sureforms' ),
						'enum'        => [ 'hide form', 'reset form' ],
					],
				],
			],
			'compliance'         => [
				'type'       => 'object',
				'properties' => [
					'enableCompliance'      => [ 'type' => 'boolean' ],
					'neverStoreEntries'     => [ 'type' => 'boolean' ],
					'autoDeleteEntries'     => [
						'type'        => 'boolean',
						'description' => __( 'Delete entries after autoDeleteEntriesDays days. Needs that number to be set.', 'sureforms' ),
					],
					'autoDeleteEntriesDays' => [
						'type'        => 'string',
						'description' => __( 'Days to keep entries, 1 or more.', 'sureforms' ),
					],
				],
			],
			'instantForm'        => [
				'type'       => 'object',
				'properties' => [
					'instantForm'         => [ 'type' => 'boolean' ],
					'showTitle'           => [ 'type' => 'boolean' ],
					'formBackgroundColor' => [ 'type' => 'string' ],
					'formWidth'           => [ 'type' => 'integer' ],
				],
			],
			'general'            => [
				'type'       => 'object',
				'properties' => [
					'useLabelAsPlaceholder' => [ 'type' => 'boolean' ],
					'submitText'            => [ 'type' => 'string' ],
				],
			],
			'styling'            => [
				'type'       => 'object',
				'properties' => [
					'submitAlignment' => [ 'type' => 'string' ],
				],
			],
			'formStyling'        => [
				'type'        => 'object',
				'description' => __( 'Form styling settings including colors and spacing.', 'sureforms' ),
				'properties'  => [
					'primaryColor'         => [
						'type'        => 'string',
						'description' => __( 'Primary/accent color as hex (e.g. #111C44).', 'sureforms' ),
					],
					'textColor'            => [
						'type'        => 'string',
						'description' => __( 'Text color as hex (e.g. #1E1E1E).', 'sureforms' ),
					],
					'textColorOnPrimary'   => [
						'type'        => 'string',
						'description' => __( 'Text color on primary backgrounds as hex (e.g. #FFFFFF).', 'sureforms' ),
					],
					'fieldSpacing'         => [
						'type'        => 'string',
						'description' => __( 'Spacing between fields.', 'sureforms' ),
						'enum'        => [ 'small', 'medium', 'large' ],
					],
					'disableDefaultStyles' => [
						'type'        => 'boolean',
						'description' => __( 'When true, SureForms does not enqueue its default frontend styles for this form, so the active theme styling applies instead.', 'sureforms' ),
					],
				],
			],
			'emailNotification'  => [
				'type'        => 'object',
				'description' => __( 'Email notification settings for the first notification. Merges with existing.', 'sureforms' ),
				'properties'  => $notification,
			],
			'emailNotifications' => [
				'type'        => 'array',
				'description' => sprintf(
					/* translators: %d: maximum number of email notifications on a form. */
					__( 'Add, edit, or delete email notifications. An item with the `id` of an existing notification (from get-form) edits it, or deletes it when `delete` is true. An item without a known `id` adds a new notification, up to %d per form.', 'sureforms' ),
					$this->max_notifications()
				),
				// No maxItems: get-form returns every notification, and a form may already have more
				// than the add cap. The cap applies to adds only, in apply_metadata_overrides().
				'items'       => [
					'type'       => 'object',
					'properties' => array_merge(
						[
							'id'     => [
								'type'        => 'integer',
								'description' => __( 'ID of an existing notification to edit or delete.', 'sureforms' ),
							],
							'delete' => [
								'type'        => 'boolean',
								'description' => __( 'Delete the notification with this id.', 'sureforms' ),
							],
						],
						$notification
					),
				],
			],
			'formRestriction'    => [
				'type'        => 'object',
				'description' => __( 'Form submission restrictions and scheduling.', 'sureforms' ),
				'properties'  => [
					'status'                      => [
						'type'        => 'boolean',
						'description' => __( 'Enable entry limit restriction.', 'sureforms' ),
					],
					'maxEntries'                  => [
						'type'        => 'integer',
						'description' => __( 'Maximum number of entries allowed (0 = unlimited).', 'sureforms' ),
					],
					'date'                        => [
						'type'        => 'string',
						'description' => __( 'Expiry date (YYYY-MM-DD).', 'sureforms' ),
					],
					'hours'                       => [ 'type' => 'string' ],
					'minutes'                     => [ 'type' => 'string' ],
					'meridiem'                    => [
						'type' => 'string',
						'enum' => [ 'AM', 'PM' ],
					],
					'message'                     => [
						'type'        => 'string',
						'description' => __( 'Message shown when form is closed.', 'sureforms' ),
					],
					'schedulingStatus'            => [
						'type'        => 'boolean',
						'description' => __( 'Enable form scheduling.', 'sureforms' ),
					],
					'startDate'                   => [
						'type'        => 'string',
						'description' => __( 'Schedule start date (YYYY-MM-DD).', 'sureforms' ),
					],
					'startHours'                  => [ 'type' => 'string' ],
					'startMinutes'                => [ 'type' => 'string' ],
					'startMeridiem'               => [
						'type' => 'string',
						'enum' => [ 'AM', 'PM' ],
					],
					'schedulingNotStartedMessage' => [ 'type' => 'string' ],
					'schedulingEndedMessage'      => [ 'type' => 'string' ],
				],
			],
			'formCustomCss'      => [
				'type'        => 'string',
				'description' => __( 'Custom CSS for the form.', 'sureforms' ),
			],
			'spamProtection'     => [
				'type'        => 'string',
				'description' => __( 'CAPTCHA shown on the form. All but "none" need their site key and secret key saved in the "security" global settings first.', 'sureforms' ),
				'enum'        => array_merge( [ 'none' ], array_keys( $this->spam_protection_types() ) ),
			],
		];
	}

	/**
	 * Spam protection choices, each with its stored type, reCAPTCHA version and the prefix of its keys in the security settings.
	 *
	 * @since 2.14.7
	 * @return array<string,array{0: string, 1: string, 2: string}>
	 */
	protected function spam_protection_types() {
		return [
			'recaptcha-v2-checkbox'  => [ 'g-recaptcha', 'v2-checkbox', 'srfm_v2_checkbox_' ],
			'recaptcha-v2-invisible' => [ 'g-recaptcha', 'v2-invisible', 'srfm_v2_invisible_' ],
			'recaptcha-v3'           => [ 'g-recaptcha', 'v3-reCAPTCHA', 'srfm_v3_' ],
			'turnstile'              => [ 'cf-turnstile', 'none', 'srfm_cf_turnstile_' ],
			'hcaptcha'               => [ 'hcaptcha', 'none', 'srfm_hcaptcha_' ],
		];
	}

	/**
	 * Apply metadata overrides from ability input to post meta.
	 *
	 * @param array<string,mixed> $post_metas Default or current post meta values.
	 * @param array<string,mixed> $meta_data  Metadata from ability input.
	 * @since 2.5.2
	 * @return array<string,mixed>
	 */
	protected function apply_metadata_overrides( $post_metas, $meta_data ) {
		$this->notifications_not_added = 0;
		$this->auto_delete_needs_days  = false;

		$this->spam_protection_needs_keys = '';

		if ( empty( $meta_data ) ) {
			return $post_metas;
		}

		// General settings.
		$general = Helper::get_array_value( $meta_data['general'] ?? [] );
		if ( ! empty( $general ) ) {
			if ( isset( $general['submitText'] ) ) {
				$post_metas['_srfm_submit_button_text'] = sanitize_text_field( Helper::get_string_value( $general['submitText'] ) );
			}
			if ( isset( $general['useLabelAsPlaceholder'] ) ) {
				$post_metas['_srfm_use_label_as_placeholder'] = $this->to_bool( $general['useLabelAsPlaceholder'] );
			}
		}

		// Confirmation message, type and redirect.
		$form_confirmation = Helper::get_array_value( $meta_data['formConfirmation'] ?? [] );
		if ( ! empty( $form_confirmation ) ) {
			$confirmation_data = Helper::get_array_value( $post_metas['_srfm_form_confirmation'] ?? [] );
			$item              = ! empty( $confirmation_data[0] ) && is_array( $confirmation_data[0] )
				? $confirmation_data[0]
				: [
					'id'                => 1,
					'confirmation_type' => 'same page',
					'page_url'          => '',
					'custom_url'        => '',
					'message'           => '',
					'submission_action' => 'hide form',
				];

			$previous_type = $item['confirmation_type'] ?? 'same page';

			if ( isset( $form_confirmation['confirmationMessage'] ) ) {
				$item['message'] = Helper::kses_post( $form_confirmation['confirmationMessage'] );
			}
			if ( in_array( $form_confirmation['confirmationType'] ?? '', [ 'same page', 'different page', 'custom url' ], true ) ) {
				$item['confirmation_type'] = $form_confirmation['confirmationType'];
			}
			if ( isset( $form_confirmation['pageUrl'] ) ) {
				// A "different page" redirect stays on this site; other hosts are dropped.
				$page_url = esc_url_raw( Helper::get_string_value( $form_confirmation['pageUrl'] ) );
				if ( '' === $page_url || '' !== wp_validate_redirect( $page_url, '' ) ) {
					$item['page_url'] = $page_url;
				}
			}
			if ( isset( $form_confirmation['customUrl'] ) ) {
				$custom_url = esc_url_raw( Helper::get_string_value( $form_confirmation['customUrl'] ) );
				// Query parameters can carry submitted values, so they are not passed on to a different host.
				if ( wp_parse_url( $custom_url, PHP_URL_HOST ) !== wp_parse_url( Helper::get_string_value( $item['custom_url'] ?? '' ), PHP_URL_HOST ) ) {
					$item['enable_query_params'] = false;
				}
				$item['custom_url'] = $custom_url;
			}
			if ( in_array( $form_confirmation['submissionAction'] ?? '', [ 'hide form', 'reset form' ], true ) ) {
				$item['submission_action'] = $form_confirmation['submissionAction'];
			}
			// A redirect type without its URL would send visitors nowhere.
			$redirect_url = [
				'different page' => 'page_url',
				'custom url'     => 'custom_url',
			];
			$type         = Helper::get_string_value( $item['confirmation_type'] ?? 'same page' );
			if ( isset( $redirect_url[ $type ] ) && empty( $item[ $redirect_url[ $type ] ] ) ) {
				// Keep the previous type only when it still has its URL; otherwise show the message on the same page.
				$previous_type             = Helper::get_string_value( $previous_type );
				$previous_ok               = ! isset( $redirect_url[ $previous_type ] ) || ! empty( $item[ $redirect_url[ $previous_type ] ] );
				$item['confirmation_type'] = $previous_ok && '' !== $previous_type ? $previous_type : 'same page';
			}
			$confirmation_data[0] = $item;

			$post_metas['_srfm_form_confirmation'] = $confirmation_data;
		}

		// Instant form settings.
		$instant = Helper::get_array_value( $meta_data['instantForm'] ?? [] );
		if ( ! empty( $instant ) ) {
			$instant_settings = Helper::get_array_value( $post_metas['_srfm_instant_form_settings'] ?? [] );

			if ( isset( $instant['instantForm'] ) ) {
				$instant_settings['enable_instant_form'] = $this->to_bool( $instant['instantForm'] );
			}
			if ( isset( $instant['showTitle'] ) ) {
				$instant_settings['single_page_form_title'] = $this->to_bool( $instant['showTitle'] );
			}
			if ( ! empty( $instant['formWidth'] ) ) {
				$width = Helper::get_integer_value( $instant['formWidth'] );
				if ( $width >= 560 && $width <= 1000 ) {
					$instant_settings['form_container_width'] = $width;
				}
			}
			if ( ! empty( $instant['formBackgroundColor'] ) ) {
				$instant_settings['bg_color'] = $this->sanitize_color( $instant['formBackgroundColor'], $instant_settings['bg_color'] ?? '' );
			}

			$post_metas['_srfm_instant_form_settings'] = $instant_settings;
		}

		// Styling.
		$styling = Helper::get_array_value( $meta_data['styling'] ?? [] );
		if ( ! empty( $styling ) ) {
			if ( ! empty( $styling['submitAlignment'] ) ) {
				$valid_alignments = [ 'left', 'center', 'right', 'full-width' ];
				if ( in_array( $styling['submitAlignment'], $valid_alignments, true ) ) {
					$post_metas['_srfm_submit_alignment'] = sanitize_text_field( Helper::get_string_value( $styling['submitAlignment'] ) );
				}
			}

			if ( 'full-width' === ( $styling['submitAlignment'] ?? '' ) ) {
				$post_metas['_srfm_submit_width']         = '100%';
				$post_metas['_srfm_submit_width_backend'] = '100%';
			}
		}

		// Compliance settings.
		$compliance = Helper::get_array_value( $meta_data['compliance'] ?? [] );
		if ( ! empty( $compliance ) ) {
			$compliance_data = Helper::get_array_value( $post_metas['_srfm_compliance'] ?? [] );
			$item            = ! empty( $compliance_data[0] ) && is_array( $compliance_data[0] )
				? $compliance_data[0]
				: [
					'id'                   => 'gdpr',
					'gdpr'                 => false,
					'do_not_store_entries' => false,
					'auto_delete_entries'  => false,
					'auto_delete_days'     => '',
				];

			if ( isset( $compliance['enableCompliance'] ) ) {
				$item['gdpr'] = $this->to_bool( $compliance['enableCompliance'] );
			}
			// Never storing entries and auto-deleting them are exclusive; never storing wins.
			if ( isset( $compliance['autoDeleteEntries'] ) ) {
				$item['auto_delete_entries'] = $this->to_bool( $compliance['autoDeleteEntries'] );
				if ( $item['auto_delete_entries'] ) {
					$item['do_not_store_entries'] = false;
				}
			}
			if ( isset( $compliance['neverStoreEntries'] ) ) {
				$item['do_not_store_entries'] = $this->to_bool( $compliance['neverStoreEntries'] );
				if ( $item['do_not_store_entries'] ) {
					$item['auto_delete_entries'] = false;
				}
			}
			if ( ! empty( $compliance['autoDeleteEntriesDays'] ) ) {
				$item['auto_delete_days'] = sanitize_text_field( Helper::get_string_value( $compliance['autoDeleteEntriesDays'] ) );
			}

			// Auto-delete runs on the number of days, so it stays off until there is one.
			if ( ! empty( $item['auto_delete_entries'] ) && absint( $item['auto_delete_days'] ?? 0 ) < 1 ) {
				$item['auto_delete_entries']  = false;
				$this->auto_delete_needs_days = true;
			}

			$post_metas['_srfm_compliance'] = [ $item ];
		}

		// Form styling.
		$form_styling = Helper::get_array_value( $meta_data['formStyling'] ?? [] );
		if ( ! empty( $form_styling ) ) {
			$styling_data = Helper::get_array_value( $post_metas['_srfm_forms_styling'] ?? [] );

			$colors = [
				'primaryColor'       => 'primary_color',
				'textColor'          => 'text_color',
				'textColorOnPrimary' => 'text_color_on_primary',
			];
			foreach ( $colors as $input_key => $meta_key ) {
				if ( ! empty( $form_styling[ $input_key ] ) ) {
					$styling_data[ $meta_key ] = $this->sanitize_color( $form_styling[ $input_key ], $styling_data[ $meta_key ] ?? '' );
				}
			}
			if ( ! empty( $form_styling['fieldSpacing'] ) ) {
				$valid = [ 'small', 'medium', 'large' ];
				if ( in_array( $form_styling['fieldSpacing'], $valid, true ) ) {
					$styling_data['field_spacing'] = $form_styling['fieldSpacing'];
				}
			}
			if ( isset( $form_styling['disableDefaultStyles'] ) ) {
				$styling_data['disable_default_styles'] = $this->to_bool( $form_styling['disableDefaultStyles'] );
			}

			$post_metas['_srfm_forms_styling'] = $styling_data;
		}

		// Email notification — merges into first notification entry.
		$email = Helper::get_array_value( $meta_data['emailNotification'] ?? [] );
		if ( ! empty( $email ) ) {
			$notif_data    = Helper::get_array_value( $post_metas['_srfm_email_notification'] ?? [] );
			$item          = ! empty( $notif_data[0] ) && is_array( $notif_data[0] ) ? $notif_data[0] : $this->default_notification( 1 );
			$notif_data[0] = $this->merge_notification( $item, $email );

			$post_metas['_srfm_email_notification'] = $notif_data;
		}

		// Email notifications — edit, delete, or add by id.
		$notifications = Helper::get_array_value( $meta_data['emailNotifications'] ?? [] );
		if ( ! empty( $notifications ) ) {
			$notif_data = $this->with_notification_ids( Helper::get_array_value( $post_metas['_srfm_email_notification'] ?? [] ) );
			// Other settings can refer to a notification by id, so a deleted one's id is not given to a new one.
			$last_id = max( array_merge( [ 0 ], array_map( static fn( $n ) => Helper::get_integer_value( $n['id'] ?? 0 ), $notif_data ) ) );

			foreach ( $notifications as $notification ) {
				if ( ! is_array( $notification ) ) {
					continue;
				}

				$id    = Helper::get_integer_value( $notification['id'] ?? 0 );
				$index = null;
				foreach ( $notif_data as $i => $existing ) {
					if ( $id && Helper::get_integer_value( $existing['id'] ?? 0 ) === $id ) {
						$index = $i;
						break;
					}
				}

				if ( null !== $index ) {
					if ( $this->to_bool( $notification['delete'] ?? false ) ) {
						array_splice( $notif_data, $index, 1 );
						continue;
					}
					$notif_data[ $index ] = $this->merge_notification( $notif_data[ $index ], $notification );
					continue;
				}

				if ( $this->to_bool( $notification['delete'] ?? false ) ) {
					continue;
				}
				if ( count( $notif_data ) >= $this->max_notifications() ) {
					++$this->notifications_not_added;
					continue;
				}

				++$last_id;
				$notif_data[] = $this->merge_notification( $this->default_notification( $last_id ), $notification );
			}

			$post_metas['_srfm_email_notification'] = $notif_data;
		}

		// Form restriction — stored as JSON string.
		$restriction = Helper::get_array_value( $meta_data['formRestriction'] ?? [] );
		if ( ! empty( $restriction ) ) {
			$restriction_json = Helper::get_string_value( $post_metas['_srfm_form_restriction'] ?? '' );
			$restriction_data = ! empty( $restriction_json ) ? json_decode( $restriction_json, true ) : [];
			if ( ! is_array( $restriction_data ) ) {
				$restriction_data = [];
			}

			$bool_fields   = [ 'status', 'schedulingStatus' ];
			$int_fields    = [ 'maxEntries' ];
			$string_fields = [
				'date',
				'hours',
				'minutes',
				'meridiem',
				'message',
				'startDate',
				'startHours',
				'startMinutes',
				'startMeridiem',
				'schedulingNotStartedMessage',
				'schedulingEndedMessage',
			];

			foreach ( $bool_fields as $key ) {
				if ( isset( $restriction[ $key ] ) ) {
					$restriction_data[ $key ] = $this->to_bool( $restriction[ $key ] );
				}
			}
			foreach ( $int_fields as $key ) {
				if ( isset( $restriction[ $key ] ) ) {
					$restriction_data[ $key ] = absint( $restriction[ $key ] );
				}
			}
			// Messages keep their line breaks, as `_srfm_form_restriction` stores them.
			$textarea_fields = [ 'message', 'schedulingNotStartedMessage', 'schedulingEndedMessage' ];
			foreach ( $string_fields as $key ) {
				if ( isset( $restriction[ $key ] ) ) {
					$value                    = Helper::get_string_value( $restriction[ $key ] );
					$restriction_data[ $key ] = in_array( $key, $textarea_fields, true ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
				}
			}

			$post_metas['_srfm_form_restriction'] = wp_json_encode( $restriction_data );
		}

		// Form custom CSS.
		if ( isset( $meta_data['formCustomCss'] ) ) {
			$post_metas['_srfm_form_custom_css'] = wp_strip_all_tags( Helper::get_string_value( $meta_data['formCustomCss'] ) );
		}

		// Spam protection. A CAPTCHA without its keys can refuse every submission, so it is not turned on.
		$protection = Helper::get_string_value( $meta_data['spamProtection'] ?? '' );
		$types      = $this->spam_protection_types();
		if ( 'none' === $protection ) {
			$post_metas['_srfm_captcha_security_type'] = 'none';
			$post_metas['_srfm_form_recaptcha']        = 'none';
		} elseif ( isset( $types[ $protection ] ) ) {
			[ $type, $version, $prefix ] = $types[ $protection ];

			$keys = Helper::get_array_value( get_option( 'srfm_security_settings_options', [] ) );
			if ( '' === trim( Helper::get_string_value( $keys[ $prefix . 'site_key' ] ?? '' ) ) || '' === trim( Helper::get_string_value( $keys[ $prefix . 'secret_key' ] ?? '' ) ) ) {
				$this->spam_protection_needs_keys = $protection;
			} else {
				$post_metas['_srfm_captcha_security_type'] = $type;
				$post_metas['_srfm_form_recaptcha']        = $version;
			}
		}

		return $post_metas;
	}

	/**
	 * Read a boolean the way the input schema does, so the text "false" is off.
	 *
	 * @param mixed $value Value from ability input.
	 * @since 2.14.7
	 * @return bool
	 */
	protected function to_bool( $value ) {
		return is_scalar( $value ) && rest_sanitize_boolean( is_float( $value ) ? (int) $value : $value );
	}

	/**
	 * A new email notification with SureForms' defaults.
	 *
	 * @param int $id Notification id.
	 * @since 2.14.7
	 * @return array<string,mixed>
	 */
	protected function default_notification( $id ) {
		return [
			'id'             => $id,
			'status'         => true,
			'is_raw_format'  => false,
			'name'           => '',
			'email_to'       => '{admin_email}',
			'email_reply_to' => '{admin_email}',
			'from_name'      => '{site_title}',
			'from_email'     => '{admin_email}',
			'email_cc'       => '',
			'email_bcc'      => '',
			'subject'        => '',
			'email_body'     => '{all_data}',
		];
	}

	/**
	 * Map of ability notification keys to stored notification keys.
	 *
	 * @since 2.14.7
	 * @return array<string,string>
	 */
	protected function notification_field_map() {
		return [
			'status'       => 'status',
			'name'         => 'name',
			'emailTo'      => 'email_to',
			'emailReplyTo' => 'email_reply_to',
			'fromName'     => 'from_name',
			'fromEmail'    => 'from_email',
			'emailCc'      => 'email_cc',
			'emailBcc'     => 'email_bcc',
			'subject'      => 'subject',
			'emailBody'    => 'email_body',
		];
	}

	/**
	 * Most email notifications a form can have after an ability adds one.
	 *
	 * @since 2.14.7
	 * @return int
	 */
	protected function max_notifications() {
		return 20;
	}

	/**
	 * Every notification recipient and the redirect target of a form.
	 *
	 * Returned by the form write abilities so the client can show the user
	 * where submissions now go.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.7
	 * @return array<string,mixed>
	 */
	protected function delivery_settings( $form_id ) {
		$metadata      = $this->read_form_metadata( $form_id );
		$notifications = [];
		foreach ( Helper::get_array_value( $metadata['emailNotifications'] ) as $notification ) {
			$notification    = Helper::get_array_value( $notification );
			$notifications[] = array_intersect_key( $notification, array_flip( [ 'id', 'status', 'name', 'emailTo', 'emailCc', 'emailBcc', 'emailReplyTo' ] ) );
		}
		$confirmation = Helper::get_array_value( $metadata['formConfirmation'] );

		$settings = [
			'emailNotifications' => $notifications,
			'confirmation'       => array_intersect_key( $confirmation, array_flip( [ 'confirmationType', 'pageUrl', 'customUrl' ] ) ),
			'spamProtection'     => $metadata['spamProtection'],
		];
		$stored   = Helper::get_array_value( Helper::get_array_value( get_post_meta( $form_id, '_srfm_form_confirmation', true ) )[0] ?? [] );
		if ( ! empty( $stored['enable_query_params'] ) ) {
			$settings['confirmation']['queryParams'] = Helper::get_array_value( $stored['query_params'] ?? [] );
		}
		if ( $this->notifications_not_added > 0 ) {
			$settings['notificationsNotAdded'] = $this->notifications_not_added;
		}

		if ( $this->auto_delete_needs_days ) {
			$settings['autoDeleteNotEnabled'] = __( 'Auto-delete needs autoDeleteEntriesDays of 1 or more.', 'sureforms' );
		}

		if ( '' !== $this->spam_protection_needs_keys ) {
			/* translators: %s: spam protection type, such as "turnstile" */
			$settings['spamProtectionNotChanged'] = sprintf( __( 'The site key and secret key of "%s" are not both saved, so the spam protection of this form was not changed. They are added under SureForms > Settings > Spam Protection.', 'sureforms' ), $this->spam_protection_needs_keys );
		}

		return $settings;
	}

	/**
	 * Merge ability input into a stored notification, sanitized the way `_srfm_email_notification` is.
	 *
	 * @param array<string,mixed> $item  Stored notification.
	 * @param array<string,mixed> $input Notification from ability input.
	 * @since 2.14.7
	 * @return array<string,mixed>
	 */
	protected function merge_notification( $item, $input ) {
		foreach ( $this->notification_field_map() as $input_key => $meta_key ) {
			if ( ! isset( $input[ $input_key ] ) ) {
				continue;
			}
			if ( 'status' === $input_key ) {
				$item[ $meta_key ] = $this->to_bool( $input[ $input_key ] );
			} elseif ( 'emailBody' === $input_key ) {
				$item[ $meta_key ] = Helper::kses_post( $input[ $input_key ] );
			} else {
				$item[ $meta_key ] = sanitize_text_field( Helper::get_string_value( $input[ $input_key ] ) );
			}
		}

		return $item;
	}

	/**
	 * Sanitize a colour the way the form styling meta stores it: hex with or without alpha, or rgb()/rgba().
	 *
	 * @param mixed  $value   Colour from ability input.
	 * @param string $current Stored colour, kept when $value is not a colour.
	 * @since 2.14.7
	 * @return string
	 */
	protected function sanitize_color( $value, $current ) {
		$value = trim( Helper::get_string_value( $value ) );
		if ( preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^rgba?\(\s*\d{1,3}%?\s*,\s*\d{1,3}%?\s*,\s*\d{1,3}%?\s*(?:,\s*(?:0|1|0?\.\d+|\d{1,3}%)\s*)?\)$/i', $value ) ) {
			return $value;
		}

		return Helper::get_string_value( $current );
	}

	/**
	 * Notifications with an id on every item, so get-form and update-form refer to the same one.
	 *
	 * The WPForms and Gravity importers store notifications without an id, which the meta
	 * sanitizer keeps as 0. Each such item gets the next id after the highest stored one,
	 * in list order, so reading and writing number them the same way.
	 *
	 * @param array<mixed> $notifications Stored `_srfm_email_notification` value.
	 * @since 2.14.7
	 * @return array<int,array<string,mixed>>
	 */
	protected function with_notification_ids( $notifications ) {
		$notifications = array_values( array_filter( $notifications, 'is_array' ) );

		$max = 0;
		foreach ( $notifications as $notification ) {
			$max = max( $max, Helper::get_integer_value( $notification['id'] ?? 0 ) );
		}
		foreach ( $notifications as $i => $notification ) {
			if ( Helper::get_integer_value( $notification['id'] ?? 0 ) < 1 ) {
				++$max;
				$notifications[ $i ]['id'] = $max;
			}
		}

		return $notifications;
	}

	/**
	 * Read a form's settings in the shape of the `formMetaData` input, so get-form output can be edited and sent back to update-form.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.7
	 * @return array<string,mixed>
	 */
	protected function read_form_metadata( $form_id ) {
		$first = static function ( $meta_key ) use ( $form_id ) {
			$value = Helper::get_array_value( get_post_meta( $form_id, $meta_key, true ) );
			return Helper::get_array_value( $value[0] ?? [] );
		};

		$confirmation = $first( '_srfm_form_confirmation' );
		$compliance   = $first( '_srfm_compliance' );
		$instant      = Helper::get_array_value( get_post_meta( $form_id, '_srfm_instant_form_settings', true ) );
		$styling      = Helper::get_array_value( get_post_meta( $form_id, '_srfm_forms_styling', true ) );
		$restriction  = json_decode( Helper::get_string_value( get_post_meta( $form_id, '_srfm_form_restriction', true ) ), true );

		$notifications = [];
		foreach ( $this->with_notification_ids( Helper::get_array_value( get_post_meta( $form_id, '_srfm_email_notification', true ) ) ) as $item ) {
			$notification = [ 'id' => Helper::get_integer_value( $item['id'] ) ];
			foreach ( $this->notification_field_map() as $input_key => $meta_key ) {
				$notification[ $input_key ] = 'status' === $input_key ? ! empty( $item[ $meta_key ] ) : Helper::get_string_value( $item[ $meta_key ] ?? '' );
			}
			$notifications[] = $notification;
		}

		// Stored values outside the input enums (the sanitizers store '' for a missing key) are read
		// as the form's default, so get-form output can be sent back to update-form as it is.
		$in_enum = static function ( $value, $allowed, $default ) {
			$value = Helper::get_string_value( $value );
			return in_array( $value, $allowed, true ) ? $value : $default;
		};

		$form_styling = [
			'primaryColor'         => Helper::get_string_value( $styling['primary_color'] ?? '' ),
			'textColor'            => Helper::get_string_value( $styling['text_color'] ?? '' ),
			'textColorOnPrimary'   => Helper::get_string_value( $styling['text_color_on_primary'] ?? '' ),
			'fieldSpacing'         => $in_enum( $styling['field_spacing'] ?? '', [ 'small', 'medium', 'large' ], '' ),
			'disableDefaultStyles' => ! empty( $styling['disable_default_styles'] ),
		];
		if ( '' === $form_styling['fieldSpacing'] ) {
			unset( $form_styling['fieldSpacing'] );
		}

		$restriction = is_array( $restriction ) ? $restriction : [];
		foreach ( [ 'meridiem', 'startMeridiem' ] as $key ) {
			if ( ! in_array( $restriction[ $key ] ?? '', [ 'AM', 'PM' ], true ) ) {
				unset( $restriction[ $key ] );
			}
		}

		$stored_protection = [
			Helper::get_string_value( get_post_meta( $form_id, '_srfm_captcha_security_type', true ) ),
			Helper::get_string_value( get_post_meta( $form_id, '_srfm_form_recaptcha', true ) ),
		];

		$spam_protection = 'none';
		foreach ( $this->spam_protection_types() as $name => [ $type, $version ] ) {
			if ( $type === $stored_protection[0] && ( 'g-recaptcha' !== $type || $version === $stored_protection[1] ) ) {
				$spam_protection = $name;
			}
		}

		return [
			'general'            => [
				'submitText'            => Helper::get_string_value( get_post_meta( $form_id, '_srfm_submit_button_text', true ) ),
				'useLabelAsPlaceholder' => (bool) get_post_meta( $form_id, '_srfm_use_label_as_placeholder', true ),
			],
			'formConfirmation'   => [
				'confirmationMessage' => Helper::get_string_value( $confirmation['message'] ?? '' ),
				'confirmationType'    => $in_enum( $confirmation['confirmation_type'] ?? '', [ 'same page', 'different page', 'custom url' ], 'same page' ),
				'pageUrl'             => Helper::get_string_value( $confirmation['page_url'] ?? '' ),
				'customUrl'           => Helper::get_string_value( $confirmation['custom_url'] ?? '' ),
				'submissionAction'    => $in_enum( $confirmation['submission_action'] ?? '', [ 'hide form', 'reset form' ], 'hide form' ),
			],
			'compliance'         => [
				'enableCompliance'      => ! empty( $compliance['gdpr'] ),
				'neverStoreEntries'     => ! empty( $compliance['do_not_store_entries'] ),
				'autoDeleteEntries'     => ! empty( $compliance['auto_delete_entries'] ),
				'autoDeleteEntriesDays' => Helper::get_string_value( $compliance['auto_delete_days'] ?? '' ),
			],
			'instantForm'        => [
				'instantForm'         => ! empty( $instant['enable_instant_form'] ),
				'showTitle'           => ! empty( $instant['single_page_form_title'] ),
				'formBackgroundColor' => Helper::get_string_value( $instant['bg_color'] ?? '' ),
				'formWidth'           => Helper::get_integer_value( $instant['form_container_width'] ?? 0 ),
			],
			'styling'            => [
				'submitAlignment' => Helper::get_string_value( get_post_meta( $form_id, '_srfm_submit_alignment', true ) ),
			],
			'formStyling'        => $form_styling,
			'emailNotifications' => $notifications,
			'formRestriction'    => $restriction,
			'formCustomCss'      => Helper::get_string_value( get_post_meta( $form_id, '_srfm_form_custom_css', true ) ),
			'spamProtection'     => $spam_protection,
		];
	}
}
