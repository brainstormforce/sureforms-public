<?php
/**
 * Sureforms Submit Class file.
 *
 * @package sureforms.
 * @since 0.0.1
 */

namespace SRFM\Inc;

use SRFM\Inc\Compatibility\Multilingual\String_Translator;
use SRFM\Inc\Database\Tables\Entries;
use SRFM\Inc\Email_Delivery\Mailer;
use SRFM\Inc\Traits\Get_Instance;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Sureforms Helper Class.
 *
 * @since 0.0.1
 */
class Helper {
	use Get_Instance;

	/**
	 * Highest get_sanitize_cost() a submission may have, one to two seconds of work.
	 *
	 * @since 2.14.8
	 */
	public const MAX_SANITIZE_COST = 2000000000;

	/**
	 * Allowed HTML tags for SVG.
	 *
	 * @var array<string, array<string, bool>>
	 */
	public static $allowed_tags_svg = [
		'span' => [
			'class'       => true,
			'aria-hidden' => true,
		],
		'svg'  => [
			'xmlns'   => true,
			'width'   => true,
			'height'  => true,
			'viewBox' => true,
			'fill'    => true,
		],
		'path' => [
			'd'               => true,
			'stroke'          => true,
			'stroke-opacity'  => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		],
	];

	/**
	 * Sureforms SVGs.
	 *
	 * @var mixed srfm_svgs
	 */
	private static $srfm_svgs = null;

	/**
	 * Get common error message.
	 *
	 * @since 0.0.2
	 * @return array<string>
	 */
	public static function get_common_err_msg() {
		$translator = String_Translator::get_instance();
		return [
			'required' => $translator->translate_validation_message( 'srfm_required_field', __( 'This field is required.', 'sureforms' ) ),
			'unique'   => $translator->translate_validation_message( 'srfm_unique_field', __( 'Value needs to be unique.', 'sureforms' ) ),
		];
	}

	/**
	 * Convert a file URL to a file path.
	 *
	 * @param string $file_url The URL of the file.
	 *
	 * @since 1.3.0
	 * @return string The file path.
	 */
	public static function convert_fileurl_to_filepath( $file_url ) {
		static $upload_dir = null;
		if ( ! $upload_dir ) {
			// Internally cache the upload directory.
			$upload_dir = wp_get_upload_dir();
		}
		return wp_normalize_path( str_replace( $upload_dir['baseurl'], $upload_dir['basedir'], $file_url ) );
	}

	/**
	 * Checks if current value is string or else returns default value
	 *
	 * @param mixed $data data which need to be checked if is string.
	 *
	 * @since 0.0.1
	 * @return string
	 */
	public static function get_string_value( $data ) {
		if ( is_scalar( $data ) ) {
			return (string) $data;
		}
		if ( is_object( $data ) && method_exists( $data, '__toString' ) ) {
			return $data->__toString();
		}
		if ( is_null( $data ) ) {
			return '';
		}
			return '';
	}
	/**
	 * Checks if current value is number or else returns default value
	 *
	 * @param mixed $value data which need to be checked if is string.
	 * @param int   $base value can be set is $data is not a string, defaults to empty string.
	 *
	 * @since 0.0.1
	 * @return int
	 */
	public static function get_integer_value( $value, $base = 10 ) {
		if ( is_numeric( $value ) ) {
			return (int) $value;
		}
		if ( is_string( $value ) ) {
			$trimmed_value = trim( $value );
			return intval( $trimmed_value, $base );
		}
			return 0;
	}

	/**
	 * A post's title as plain text for the React screens: get_the_title()
	 * texturizes it ("Bob&#8217;s Form"), and React prints entities as typed.
	 *
	 * @param int|\WP_Post $post Post ID or object.
	 * @since 2.14.5
	 * @return string
	 */
	public static function plain_title( $post ) {
		return html_entity_decode( self::get_string_value( get_the_title( $post ) ), ENT_QUOTES, get_bloginfo( 'charset' ) );
	}

	/**
	 * Validate a date string in Y-m-d format.
	 *
	 * @param string $date The date string to validate.
	 * @since 2.6.0
	 * @return bool
	 */
	public static function validate_date( string $date ): bool {
		$d = \DateTime::createFromFormat( 'Y-m-d', $date );
		return $d && $d->format( 'Y-m-d' ) === $date;
	}

	/**
	 * Returns a boolean representation of the given value.
	 *
	 * @param mixed $data Data which needs to be converted to boolean.
	 *
	 * @since 2.5.2
	 * @return bool
	 */
	public static function get_boolean_value( $data ) {
		return (bool) $data;
	}

	/**
	 * Checks if current value is an array or else returns default value
	 *
	 * @param mixed $data Data which needs to be checked if it is an array.
	 *
	 * @since 0.0.3
	 * @return array
	 */
	public static function get_array_value( $data ) {
		if ( is_array( $data ) ) {
			return $data;
		}
		if ( is_null( $data ) ) {
			return [];
		}
			return (array) $data;
	}

	/**
	 * Extracts the field type from the dynamic field key ( or field slug ).
	 *
	 * @param string $field_key Dynamic field key.
	 * @since 0.0.6
	 * @return string Extracted field type.
	 */
	public static function get_field_type_from_key( $field_key ) {

		if ( false === strpos( $field_key, '-lbl-' ) ) {
			return '';
		}

		return trim( explode( '-', $field_key )[1] );
	}

	/**
	 * Extracts the field label from the dynamic field key ( or field slug ).
	 *
	 * ALWAYS escape the return value at the sink. The label is decoded from the
	 * submitted key via {@see self::decode()}, so it is submitter-controlled and
	 * unauthenticated — and this method is strictly more dangerous than decode()
	 * alone, because it additionally runs html_entity_decode(), which expands
	 * entities and therefore undoes any htmlspecialchars()-on-store defence.
	 * When a label's integrity matters, read it from the form's stored block
	 * definitions by block id instead of from the submitted key.
	 *
	 * @param string $field_key Dynamic field key.
	 * @since 1.1.1
	 * @return string Extracted field label.
	 */
	public static function get_field_label_from_key( $field_key ) {
		if ( false === strpos( $field_key, '-lbl-' ) ) {
			return '';
		}

		$label = explode( '-lbl-', $field_key )[1];
		// Getting the encoded label. we are removing the block slug here.
		$label = explode( '-', $label )[0];

		// The result is submitter-controlled and unauthenticated — escape it for its
		// context at the sink (esc_html, escape_csv_formula, ...), never trust it.
		return $label ? html_entity_decode( self::decode( $label ) ) : '';
	}

	/**
	 * Extracts the block ID from the dynamic field key ( or field slug ).
	 *
	 * @param string $field_key Dynamic field key.
	 * @since 1.6.1
	 * @return string Extracted block ID.
	 */
	public static function get_block_id_from_key( $field_key ) {
		// Check if the key contains the block ID identifier.
		if ( strpos( $field_key, 'srfm-' ) === 0 && strpos( $field_key, '-lbl-' ) === false ) {
			return '';  // Return empty if the key format is invalid.
		}

		$parts = explode( '-lbl-', $field_key );
		if ( isset( $parts[0] ) ) {
			$block_id = explode( '-', $parts[0] );
			if ( is_array( $block_id ) && ! empty( $block_id ) ) {
				return end( $block_id );
			}
		}
		return '';
	}

	/**
	 * Returns the proper sanitize callback functions according to the field type.
	 *
	 * @param string $field_type HTML field type.
	 * @since 0.0.6
	 * @return callable Returns sanitize callbacks according to the provided field type.
	 */
	public static function get_field_type_sanitize_function( $field_type ) {
		$callbacks = apply_filters(
			'srfm_field_type_sanitize_functions',
			[
				'url'      => 'esc_url_raw',
				'input'    => 'sanitize_text_field',
				'number'   => [ self::class, 'sanitize_number' ],
				'email'    => 'sanitize_email',
				'textarea' => [ self::class, 'sanitize_textarea_answer' ],
			]
		);

		return $callbacks[ $field_type ] ?? 'sanitize_text_field';
	}

	/**
	 * Sanitizes a numeric value.
	 *
	 * This function checks if the input value is numeric. If it is numeric, it sanitizes
	 * the value to ensure it's a float or integer, allowing for fractions and thousand separators.
	 * If the value is not numeric, it sanitizes it as a text field.
	 *
	 * @param mixed $value The value to be sanitized.
	 * @since 0.0.6
	 * @return int|float|string The sanitized value.
	 */
	public static function sanitize_number( $value ) {
		if ( ! is_numeric( $value ) ) {
			// phpcs:ignore /** @phpstan-ignore-next-line */
			return sanitize_text_field( $value ); // If it is not numeric, then let user get some sanitized data to view.
		}

		// phpcs:ignore /** @phpstan-ignore-next-line */
		return sanitize_text_field( filter_var( $value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION | FILTER_FLAG_ALLOW_THOUSAND ) );
	}

	/**
	 * Sanitize a CSS value to prevent injection.
	 *
	 * Strips characters that can break out of a CSS property value context
	 * and removes dangerous CSS functions while preserving safe ones
	 * (rgb, hsl, linear-gradient, etc.).
	 *
	 * @param mixed $value Raw CSS value.
	 * @return string Sanitized CSS value.
	 * @since 2.7.0
	 */
	public static function sanitize_css_value( $value ) {
		$value = self::get_string_value( $value );
		// Strip characters that can break out of a CSS property value context.
		$value = preg_replace( '/[{}<>;\\\\"\'`]/', '', $value ) ?? '';
		// Leave no CSS comment marker, so the value cannot comment out the declarations after it.
		while ( preg_match( '#/\*|\*/#', $value ) ) {
			$value = preg_replace( '#(/)(\*)|(\*)(/)#', '$1$3 $2$4', $value ) ?? '';
		}
		// Remove dangerous CSS functions (url, expression, import, etc.) while preserving safe ones (rgb, hsl, linear-gradient, etc.).
		return preg_replace( '/\b(url|expression|import|javascript)\s*\(/i', '(', $value ) ?? '';
	}

	/**
	 * Build a CSS url() value from a URL.
	 *
	 * The result is always a single unquoted url() token: esc_url_raw() drops
	 * characters a URL cannot hold, and the characters it keeps that would end the
	 * token or the declaration — ( ) ' ; — are percent-encoded. An empty or
	 * rejected URL gives 'none'.
	 *
	 * @param mixed $url Image URL.
	 * @return string CSS value, e.g. url(https://example.com/a.png).
	 * @since 2.14.7
	 */
	public static function get_css_url_value( $url ) {
		$url = esc_url_raw( self::get_string_value( $url ) );
		if ( '' === $url ) {
			return 'none';
		}
		return 'url(' . str_replace( [ '(', ')', "'", ';' ], [ '%28', '%29', '%27', '%3B' ], $url ) . ')';
	}

	/**
	 * This function sanitizes the submitted form data according to the field type.
	 *
	 * @param array<mixed> $form_data $form_data User submitted form data.
	 * @since 0.0.6
	 * @return array<mixed> $result Sanitized form data.
	 */
	public static function sanitize_by_field_type( $form_data ) {
		$result = [];

		if ( empty( $form_data ) || ! is_array( $form_data ) ) {
			return $result;
		}

		foreach ( $form_data as $field_key => &$value ) {
			$field_type        = self::get_field_type_from_key( $field_key );
			$sanitize_function = self::get_field_type_sanitize_function( $field_type );
			$sanitized_data    = is_array( $value ) ? self::sanitize_by_field_type( $value ) : call_user_func( $sanitize_function, $value );

			$result[ $field_key ] = $sanitized_data;
		}

		return $result;
	}

	/**
	 * Estimate how much work sanitize_by_field_type() does for the given data.
	 *
	 * Long plain text and base64 data score near zero, whatever their size.
	 *
	 * @param mixed $form_data Submitted form data.
	 * @since 2.14.8
	 * @return int|float Estimated cost, comparable with MAX_SANITIZE_COST.
	 */
	public static function get_sanitize_cost( $form_data ) {
		$cost = 0;

		if ( ! is_array( $form_data ) ) {
			return $cost;
		}

		foreach ( $form_data as $field_key => $value ) {
			if ( is_array( $value ) ) {
				$cost += self::get_sanitize_cost( $value );
			} elseif ( is_string( $value ) ) {
				$cost += 'textarea' === self::get_field_type_from_key( (string) $field_key )
					? self::get_textarea_sanitize_cost( $value )
					: self::get_text_sanitize_cost( $value );
			}
		}

		return $cost;
	}

	/**
	 * Whether sanitizing every key and value of a request as text would take too long.
	 *
	 * For handlers that read request values one by one. Call it before sanitizing anything,
	 * the token included. handle_form_submission() sanitizes by field type and has its own check.
	 *
	 * @param mixed $request Request data, such as $_POST.
	 * @since 2.14.8
	 * @return bool
	 */
	public static function is_request_too_costly( $request ) {
		if ( ! is_array( $request ) ) {
			return false;
		}

		// Without their keys, all values are estimated as text, also those named like a textarea.
		return self::get_sanitize_cost( [ array_keys( $request ), array_values( $request ) ] ) > self::get_max_sanitize_cost();
	}

	/**
	 * Highest get_sanitize_cost() a public request may have.
	 *
	 * @since 2.14.8
	 * @return int|float
	 */
	public static function get_max_sanitize_cost() {
		/**
		 * Filters the highest Helper::get_sanitize_cost() a public request, such as a submission, may have.
		 *
		 * @param int $max_cost Highest cost. The default is one to two seconds of work.
		 * @since 2.14.8
		 */
		$max_cost = apply_filters( 'srfm_max_sanitize_cost', self::MAX_SANITIZE_COST );

		return is_numeric( $max_cost ) ? $max_cost + 0 : self::MAX_SANITIZE_COST;
	}

	/**
	 * Sanitize a value based on its PHP type.
	 *
	 * Recursively sanitizes arrays while preserving native PHP types (bool, int, float).
	 * Use this for complex object metas with many properties where per-field callbacks are impractical.
	 *
	 * @param mixed $value The value to sanitize.
	 * @param int   $depth Current recursion depth. Values nested beyond 10 levels are discarded.
	 * @since 2.8.0
	 * @return mixed The sanitized value.
	 */
	public static function sanitize_by_type( $value, int $depth = 0 ) {
		if ( $depth > 10 ) {
			return '';
		}
		if ( is_array( $value ) ) {
			$sanitized = [];
			foreach ( $value as $key => $val ) {
				$sanitized[ sanitize_text_field( (string) $key ) ] = self::sanitize_by_type( $val, $depth + 1 );
			}
			return $sanitized;
		}
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) ) {
			return intval( $value );
		}
		if ( is_float( $value ) ) {
			return floatval( $value );
		}
		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}
		return '';
	}

	/**
	 * This function performs array_map for multi dimensional array
	 *
	 * @param string       $function function name to be applied on each element on array.
	 * @param array<mixed> $data_array array on which function needs to be performed.
	 * @return array<mixed>
	 * @since 0.0.1
	 */
	public static function sanitize_recursively( $function, $data_array ) {
		$response = [];
		if ( is_array( $data_array ) ) {
			if ( ! is_callable( $function ) ) {
				return $data_array;
			}
			foreach ( $data_array as $key => $data ) {
				$val              = is_array( $data ) ? self::sanitize_recursively( $function, $data ) : $function( $data );
				$response[ $key ] = $val;
			}
		}

		return $response;
	}

	/**
	 * Generates common markup liked label, etc
	 *
	 * @param int|string $form_id form id.
	 * @param string     $type Type of form markup.
	 * @param string     $label Label for the form markup.
	 * @param string     $slug Slug for the form markup.
	 * @param string     $block_id Block id for the form markup.
	 * @param bool       $required If field is required or not.
	 * @param string     $help Help for the form markup.
	 * @param string     $error_msg Error message for the form markup.
	 * @param bool       $is_unique Check if the field is unique.
	 * @param string     $duplicate_msg Duplicate message for field.
	 * @param bool       $override Override for error markup.
	 * @return string
	 * @since 0.0.1
	 */
	public static function generate_common_form_markup( $form_id, $type, $label = '', $slug = '', $block_id = '', $required = false, $help = '', $error_msg = '', $is_unique = false, $duplicate_msg = '', $override = false ) {
		$duplicate_msg = $duplicate_msg ? ' data-unique-msg="' . esc_attr( $duplicate_msg ) . '"' : '';

		$markup                     = '';
		$show_labels_as_placeholder = get_post_meta( self::get_integer_value( $form_id ), '_srfm_use_label_as_placeholder', true );
		$show_labels_as_placeholder = $show_labels_as_placeholder ? self::get_string_value( $show_labels_as_placeholder ) : false;

		$required_sign = apply_filters( 'srfm_value_after_label_placeholder', ' *' );

		if ( ! is_string( $required_sign ) ) {
			$required_sign = ' *';
		}

		switch ( $type ) {
			case 'label':
				if ( $label ) {
					ob_start();
					?>
					<label id="srfm-label-<?php echo esc_attr( $block_id ); ?>" for="srfm-<?php echo esc_attr( $slug ); ?>-<?php echo esc_attr( $block_id ); ?>" class="srfm-block-label">
						<?php echo esc_html( $label ); ?>
						<?php if ( $required ) { ?>
							<span class="srfm-required" aria-hidden="true"> *</span>
						<?php } ?>
					</label>
					<?php
					$markup = ob_get_clean();
				}
				break;
			case 'help':
				if ( $help ) {
					ob_start();
					?>
					<div class="srfm-description" id="srfm-description-<?php echo esc_attr( $block_id ); ?>">
						<?php echo esc_html( $help ); ?>
					</div>
					<?php
					$markup = ob_get_clean();
				}
				break;
			case 'error':
				if ( $required || $override ) {
					ob_start();
					?>
					<div class="srfm-error-message" data-srfm-id="srfm-error-<?php echo esc_attr( $block_id ); ?>" data-error-msg="<?php echo esc_attr( $error_msg ); ?>"<?php echo $duplicate_msg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<?php echo esc_html( $error_msg ); ?>
					</div>
					<?php
					$markup = ob_get_clean();
				}
				break;
			case 'is_unique':
				if ( $is_unique ) {
					ob_start();
					?>
					<div class="srfm-error">
						<?php echo esc_html( $duplicate_msg ); ?>
					</div>
					<?php
					$markup = ob_get_clean();
				}
				break;
			case 'placeholder':
				$markup = $label && '1' === $show_labels_as_placeholder ? esc_html( $label ) . ( $required ? esc_attr( $required_sign ) : '' ) : '';
				break;
			case 'label_text':
				// This has been added for generating label text for the form markup instead of adding it in the label tag.
				if ( $label ) {
					ob_start();
					?>
					<?php echo esc_html( $label ); ?>
					<?php if ( $required ) { ?>
						<span class="srfm-required" aria-hidden="true"> *</span>
					<?php } ?>
					<?php
					$markup = ob_get_clean();
				}
				break;
			default:
				$markup = '';
		}

		return is_string( $markup ) ? $markup : '';
	}

	/**
	 * Get an SVG Icon
	 *
	 * @since 0.0.1
	 * @param string $icon the icon name.
	 * @param string $class if the baseline class should be added.
	 * @param string $html Custom attributes inside svg wrapper.
	 * @return string
	 */
	public static function fetch_svg( $icon = '', $class = '', $html = '' ) {
		$class = $class ? ' ' . $class : '';

		if ( ! self::$srfm_svgs ) {
			ob_start();

			include_once SRFM_DIR . 'assets/svg/svgs.json';
			self::$srfm_svgs = json_decode( self::get_string_value( ob_get_clean() ), true );
			self::$srfm_svgs = apply_filters( 'srfm_svg_icons', self::$srfm_svgs );
		}

		ob_start();
		?>
		<span class="srfm-icon<?php echo esc_attr( $class ); ?>" <?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<?php echo self::$srfm_svgs[ $icon ] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</span>
		<?php
		$output = ob_get_clean();
		return is_string( $output ) ? $output : '';
	}

	/**
	 * Base64-encode a string for use inside a field key.
	 *
	 * Replaces encrypt(), which is retained as a deprecated alias. The encoding itself
	 * is unchanged since 0.0.1 — only the name is new.
	 *
	 * NOT ENCRYPTION. This is plain, unkeyed base64 (padding stripped) used only to
	 * carry a label inside a field key. There is no key, no HMAC and no integrity
	 * protection, so a value round-tripped through decode() is fully attacker-forgeable
	 * and must never be treated as authentic or trusted as a security boundary. When a
	 * label's integrity matters, look it up from the form's stored block definitions by
	 * block id instead of decoding it from the submitted key.
	 *
	 * Two behaviours worth knowing before relying on this pair:
	 *
	 * - The input is run through wp_strip_all_tags(), so this is not a lossless
	 *   round trip: decode( encode( $x ) ) !== $x whenever $x contains markup.
	 *   That stripping happens on this trusted side only — decode() returns raw
	 *   submitted bytes and does NOT strip anything, so every sink must escape for
	 *   its own context (esc_html(), escape_csv_formula(), ...).
	 * - Falsy input (including the string '0') returns '', not base64.
	 *
	 * @param string $input The input string to encode.
	 * @since 2.12.3
	 * @return string The base64-encoded string (padding removed).
	 */
	public static function encode( $input ) {
		// If the input is empty or not a string, then abandon ship.
		if ( empty( $input ) || ! is_string( $input ) ) {
			return '';
		}

		// Strip HTML tags to prevent them from being included in IDs and field names.
		$input = wp_strip_all_tags( $input );

		// Base64-encode the input and return it.
		$base_64 = base64_encode( $input ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return rtrim( $base_64, '=' );
	}

	/**
	 * Base64-encode a string.
	 *
	 * @deprecated 2.12.3 Use {@see self::encode()}. The name wrongly implied a security
	 *             boundary — this is unkeyed base64, not encryption.
	 *
	 * @param string $input The input string to encode.
	 * @since 0.0.1
	 * @return string The base64-encoded string.
	 */
	public static function encrypt( $input ) {
		return self::encode( $input );
	}

	/**
	 * Base64-decode a string produced by encode().
	 *
	 * Replaces decrypt(), which is retained as a deprecated alias. The decoding itself
	 * is unchanged since 0.0.1 — only the name is new.
	 *
	 * NOT DECRYPTION. See {@see self::encode()} — the result is unauthenticated and
	 * attacker-forgeable; do not trust it where integrity matters. The output is raw
	 * submitted bytes: no tag stripping, no sanitising. Escape it at the sink.
	 *
	 * @param string $input The input string to decode.
	 * @since 2.12.3
	 * @return string The decoded string.
	 */
	public static function decode( $input ) {
		// If the input is empty or not a string, then abandon ship.
		if ( empty( $input ) || ! is_string( $input ) ) {
			return '';
		}

		// Base64-decode the input and return it.
		$base_64 = $input . str_repeat( '=', strlen( $input ) % 4 );
		return base64_decode( $base_64 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	/**
	 * Base64-decode a string.
	 *
	 * @deprecated 2.12.3 Use {@see self::decode()}. The name wrongly implied a security
	 *             boundary — this is unkeyed base64, not decryption.
	 *
	 * @param string $input The input string to decode.
	 * @since 0.0.1
	 * @return string The decoded string.
	 */
	public static function decrypt( $input ) {
		return self::decode( $input );
	}

	/**
	 * Update an option from the database.
	 *
	 * @param string $key              The option key.
	 * @param mixed  $value            The value to update.
	 * @param bool   $network_override Whether to allow the network_override admin setting to be overridden on subsites.
	 * @since 0.0.1
	 * @return bool True if the option was updated, false otherwise.
	 */
	public static function update_admin_settings_option( $key, $value, $network_override = false ) {
		// Update the site-wide option if we're in the network admin, and return the updated status.
		return $network_override && is_multisite() ? update_site_option( $key, $value ) : update_option( $key, $value );
	}

	/**
	 * Update an option from the database.
	 *
	 * @param int|string $post_id post id / form id.
	 * @param string     $key meta key name.
	 * @param bool       $single single or multiple.
	 * @param mixed      $default default value.
	 *
	 * @since 0.0.1
	 * @return string Meta value.
	 */
	public static function get_meta_value( $post_id, $key, $single = true, $default = '' ) {
		$srfm_live_mode_data = self::get_instant_form_live_data();

		if ( isset( $srfm_live_mode_data[ $key ] ) ) {
			// Give priority to live mode data if we have one set from the Instant Form.
			return self::get_string_value( $srfm_live_mode_data[ $key ] );
		}

		return get_post_meta( self::get_integer_value( $post_id ), $key, $single ) ? self::get_string_value( get_post_meta( self::get_integer_value( $post_id ), $key, $single ) ) : self::get_string_value( $default );
	}

	/**
	 * Wrapper for the WordPress's get_post_meta function with the support for default values.
	 *
	 * @param int|string $post_id Post ID.
	 * @param string     $key The meta key to retrieve.
	 * @param mixed      $default Default value.
	 * @param bool       $single Optional. Whether to return a single value.
	 * @since 0.0.8
	 * @return mixed Meta value.
	 */
	public static function get_post_meta( $post_id, $key, $default = null, $single = true ) {
		$meta_value = get_post_meta( self::get_integer_value( $post_id ), $key, $single );
		return $meta_value ? $meta_value : $default;
	}

	/**
	 * Returns query params data for instant form live preview.
	 *
	 * @since 0.0.8
	 * @return array<mixed> Live preview data.
	 */
	public static function get_instant_form_live_data() {
		$srfm_live_mode_data = isset( $_GET['live_mode'] ) && self::current_user_can() ? self::sanitize_recursively( 'sanitize_text_field', wp_unslash( $_GET ) ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verification is not needed here.

		return $srfm_live_mode_data ? array_map(
			// Normalize falsy values.
			static function( $live_data ) {
				return 'false' === $live_data ? false : $live_data;
			},
			$srfm_live_mode_data
		) : [];
	}

	/**
	 * Default dynamic block value.
	 *
	 * @since 0.0.1
	 * @return array<string> Meta value.
	 */
	public static function default_dynamic_block_option() {

		$common_err_msg = self::get_common_err_msg();

		$default_values = [
			'srfm_url_block_required_text'          => $common_err_msg['required'],
			'srfm_input_block_required_text'        => $common_err_msg['required'],
			'srfm_input_block_unique_text'          => $common_err_msg['unique'],
			'srfm_address_block_required_text'      => $common_err_msg['required'],
			'srfm_phone_block_required_text'        => $common_err_msg['required'],
			'srfm_phone_block_unique_text'          => $common_err_msg['unique'],
			'srfm_number_block_required_text'       => $common_err_msg['required'],
			'srfm_textarea_block_required_text'     => $common_err_msg['required'],
			'srfm_multi_choice_block_required_text' => $common_err_msg['required'],
			'srfm_checkbox_block_required_text'     => $common_err_msg['required'],
			'srfm_gdpr_block_required_text'         => $common_err_msg['required'],
			'srfm_email_block_required_text'        => $common_err_msg['required'],
			'srfm_email_block_unique_text'          => $common_err_msg['unique'],
			'srfm_dropdown_block_required_text'     => $common_err_msg['required'],
			'srfm_rating_block_required_text'       => $common_err_msg['required'],
		];

		$default_values = array_merge( $default_values, Translatable::dynamic_validation_messages() );

		return apply_filters( 'srfm_default_dynamic_block_option', $default_values, $common_err_msg );
	}

	/**
	 * Get default dynamic block value.
	 *
	 * @param string $key meta key name.
	 * @since 0.0.1
	 * @return string Meta value.
	 */
	public static function get_default_dynamic_block_option( $key ) {
		$default_dynamic_values = self::default_dynamic_block_option();
		$option                 = get_option( 'srfm_default_dynamic_block_option', $default_dynamic_values );

		if ( is_array( $option ) && array_key_exists( $key, $option ) ) {
			return $option[ $key ];
		}
			return '';
	}

	/**
	 * Checks whether a given request has appropriate permissions.
	 *
	 * @return true|WP_Error True if the request has read access, WP_Error object otherwise.
	 * @since 0.0.1
	 */
	public static function get_items_permissions_check() {
		if ( self::current_user_can() ) {
			return true;
		}

		return new WP_Error(
			'rest_cannot_view',
			__( 'Sorry, you are not allowed to perform this action.', 'sureforms' ),
			[ 'status' => \rest_authorization_required_code() ]
		);
	}

	/**
	 * Resolve the submitting user, surviving REST's nonce-less de-authentication.
	 *
	 * The public form endpoints authenticate with the HMAC Submit_Token rather than
	 * a nonce, because the form markup is page-cacheable and core answers a nonce
	 * that fails verification with a hard 403 — a value baked into a cached page
	 * would break submissions once it aged out.
	 *
	 * The trade-off is that `rest_cookie_check_errors()` treats a cookie-carrying
	 * REST request with no nonce as anonymous and calls `wp_set_current_user( 0 )`
	 * before dispatch. So `get_current_user_id()` returns 0 during a submission even
	 * when the visitor is signed in, which silently drops entry attribution and
	 * blanks every `{user_*}` smart tag.
	 *
	 * `wp_validate_auth_cookie()` reads the logged-in cookie directly and is
	 * unaffected by that reset. It verifies the cookie's HMAC, so the identity is
	 * authenticated, not merely asserted — this is the same check core itself uses
	 * for cookie auth, and the pattern already used by the Pro login route.
	 *
	 * Returns 0 for genuinely anonymous submissions, so callers can keep treating
	 * falsy as "not logged in".
	 *
	 * @since 2.12.6
	 * @return int User ID, or 0 when the submitter is not signed in.
	 */
	public static function get_submitting_user_id() {
		$user_id = get_current_user_id();

		if ( $user_id ) {
			return $user_id;
		}

		return absint( wp_validate_auth_cookie( '', 'logged_in' ) );
	}

	/**
	 * Check if the current user has a given capability.
	 *
	 * @param string       $capability The capability to check.
	 * @param array<mixed> $args Optional. Additional arguments to pass to the capability check.
	 *
	 * @since 0.0.3
	 * @return bool Whether the current user has the given capability or role.
	 */
	public static function current_user_can( $capability = '', $args = [] ) {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}

		if ( ! is_string( $capability ) || empty( $capability ) ) {
			$capability = 'manage_options';
		}

		return ! empty( $args ) && is_array( $args ) && count( $args ) > 0
			? current_user_can( $capability, ...$args )
			: current_user_can( $capability );
	}

	/**
	 * Get all the entries for the given form ids. The entries are older than the given days_old.
	 *
	 * @param int        $days_old The number of days old the entries should be.
	 * @param array<int> $sf_form_ids The form ids for which the entries need to be fetched.
	 * @since 0.0.2
	 * @return array<mixed> the entries matching the criteria.
	 */
	public static function get_entries_from_form_ids( $days_old = 0, $sf_form_ids = [] ) {

		$entries       = [];
		$days_old_date = ( new \DateTime() )->modify( "-{$days_old} days" )->format( 'Y-m-d H:i:s' );

		foreach ( $sf_form_ids as $form_id ) {
			// args according to the get_all() function in the Entries class.
			$args = [
				'where' => [
					[
						[
							'key'     => 'form_id',
							'value'   => $form_id,
							'compare' => '=',
						],
						[
							'key'     => 'created_at',
							'value'   => $days_old_date,
							'compare' => '<=',
						],
					],
				],
			];

			// store all the entries in a single array.
			$entries = array_merge( $entries, Entries::get_all( $args, false ) );
		}
		return $entries;
	}

	/**
	 * Decode block attributes.
	 * The function reverses the effect of serialize_block_attributes()
	 *
	 * @link https://developer.wordpress.org/reference/functions/serialize_block_attributes/
	 * @param string $encoded_data the encoded block attribute.
	 * @since 0.0.2
	 * @return string decoded block attribute
	 */
	public static function decode_block_attribute( $encoded_data = '' ) {
		$decoded_data = preg_replace( '/\\\\u002d\\\\u002d/', '--', self::get_string_value( $encoded_data ) );
		$decoded_data = preg_replace( '/\\\\u003c/', '<', self::get_string_value( $decoded_data ) );
		$decoded_data = preg_replace( '/\\\\u003e/', '>', self::get_string_value( $decoded_data ) );
		$decoded_data = preg_replace( '/\\\\u0026/', '&', self::get_string_value( $decoded_data ) );
		$decoded_data = preg_replace( '/\\\\\\\\"/', '"', self::get_string_value( $decoded_data ) );
		return self::get_string_value( $decoded_data );
	}

	/**
	 * Map slugs to submission data.
	 *
	 * @param array<mixed> $submission_data submission_data.
	 * @since 0.0.3
	 * @return array<mixed>
	 */
	public static function map_slug_to_submission_data( $submission_data = [] ) {
		$mapped_data = [];
		foreach ( $submission_data as $key => $value ) {
			if ( false === strpos( $key, '-lbl-' ) ) {
				continue;
			}
			$label = explode( '-lbl-', $key )[1];
			$slug  = implode( '-', array_slice( explode( '-', $label ), 1 ) );
			$slug  = str_replace( ' ', '_', $slug );

			/**
			 * Filters whether a field should be skipped when mapping slugs to submission data.
			 *
			 * This filter allows plugins or custom code to determine if a field should be excluded
			 * from the mapped submission data array (such as for internal fields or extraneous meta).
			 *
			 * @since 2.0.0
			 *
			 * @param bool  $skip_this_field Whether to skip this field from processing. Default false.
			 * @param array $args {
			 *     Arguments used for this field.
			 *
			 *     @type string $key   The original key of the field in the submission data array.
			 *     @type string $slug  The mapped slug parsed from the field key.
			 *     @type mixed  $value The value assigned to this field.
			 * }
			 */
			$skip_this_field = apply_filters(
				'srfm_map_slug_to_submission_data_should_skip',
				false,
				[
					'key'   => $key,
					'slug'  => $slug,
					'value' => $value,
				]
			);

			if ( $skip_this_field ) {
				continue;
			}

			// Check if value is array to handle external package field functionality.
			// like repeater fields that need special processing.
			if ( is_array( $value ) && ! empty( $value ) ) {
				// Apply filter to allow external packages to process array values.
				// Returns processed data with 'is_processed' flag if successfully handled.
				$filtered_submission_data = apply_filters(
					'srfm_map_slug_to_submission_data_array',
					[
						'value' => $value,
						'key'   => $key,
						'slug'  => $slug,
					]
				);
				if ( isset( $filtered_submission_data['is_processed'] ) && true === $filtered_submission_data['is_processed'] ) {
					$mapped_data[ $slug ] = $filtered_submission_data['value'];
					continue;
				}
			}

			// If the value is an array (e.g. multi-upload field), decode each URL value.
			if ( is_array( $value ) ) {
				$mapped_data[ $slug ] = array_map(
					static function ( $val ) {
						return is_string( $val ) ? rawurldecode( $val ) : $val;
					},
					$value
				);
				continue;
			}

			$mapped_data[ $slug ] = is_string( $value ) ? html_entity_decode( esc_attr( $value ) ) : $value;
		}
		return $mapped_data;
	}

	/**
	 * Get forms options. Shows all the available forms in the dropdown.
	 *
	 * @since 0.0.5
	 * @param string $key Determines the type of data to return.
	 * @return array<mixed>
	 */
	public static function get_sureforms( $key = '' ) {
		$forms = get_posts(
			apply_filters(
				'srfm_get_sureforms_query_args',
				[
					'post_type'      => SRFM_FORMS_POST_TYPE,
					'posts_per_page' => -1,
					'post_status'    => 'publish',
				]
			)
		);

		$options = [];

		foreach ( $forms as $form ) {
			if ( $form instanceof WP_Post ) {
				if ( 'all' === $key ) {
					$options[ $form->ID ] = $form;
				} elseif ( ! empty( $key ) && is_string( $key ) && isset( $form->$key ) ) {
					$options[ $form->ID ] = $form->$key;
				} else {
					$options[ $form->ID ] = $form->post_title;
				}
			}
		}

		return $options;
	}

	/**
	 * Get all the forms.
	 *
	 * @since 0.0.5
	 * @return array<mixed>
	 */
	public static function get_sureforms_title_with_ids() {
		$form_options = self::get_sureforms();

		foreach ( $form_options as $key => $value ) {
			$form_options[ $key ] = $value . ' #' . $key;
		}

		return $form_options;
	}

	/**
	 * Get the CSS variables based on different field spacing sizes.
	 *
	 * @param string|null $field_spacing The field spacing size or boolean false to return complete sizes array.
	 *
	 * @since 0.0.7
	 * @return array<string|mixed>
	 */
	public static function get_css_vars( $field_spacing = null ) {
		/**
		 * $sizes - Field Spacing Sizes Variables.
		 * The array contains the CSS variables for different field spacing sizes.
		 * Each key corresponds to the field spacing size, and the value is an array of CSS variables.
		 *
		 * For future variables depending on the field spacing size, add the variable to the array respectively.
		 */
		$sizes = apply_filters(
			'srfm_css_vars_sizes',
			[
				'small'  => [
					'--srfm-row-gap-between-blocks'        => '16px',
					// Address block gap and spacing variables.
					'--srfm-address-label-font-size'       => '14px',
					'--srfm-address-label-line-height'     => '20px',
					'--srfm-address-description-font-size' => '12px',
					'--srfm-address-description-line-height' => '16px',
					'--srfm-col-gap-between-fields'        => '12px',
					'--srfm-row-gap-between-fields'        => '12px',
					'--srfm-gap-below-address-label'       => '12px',
					// Dropdown Variables.
					'--srfm-dropdown-font-size'            => '14px',
					'--srfm-dropdown-gap-between-input-menu' => '4px',
					'--srfm-dropdown-badge-padding'        => '2px 6px',
					'--srfm-dropdown-multiselect-font-size' => '12px',
					'--srfm-dropdown-multiselect-line-height' => '16px',
					'--srfm-dropdown-padding-right'        => '12px',
					// initial padding and from 20px - 12px for dropdown arrow width and 8px for gap before dropdown arrow.
					'--srfm-dropdown-padding-right-icon'   => 'calc( var( --srfm-dropdown-padding-right ) + 20px )',
					'--srfm-dropdown-multiselect-padding'  => '8px var( --srfm-dropdown-padding-right-icon ) 8px 8px',
					// Input Field Variables.
					'--srfm-input-height'                  => '40px',
					'--srfm-input-field-padding'           => '10px 12px',
					'--srfm-input-field-font-size'         => '14px',
					'--srfm-input-field-line-height'       => '20px',
					'--srfm-input-field-margin-top'        => '4px',
					'--srfm-input-field-margin-bottom'     => '4px',
					// Checkbox and GDPR Variables.
					'--srfm-checkbox-label-font-size'      => '14px',
					'--srfm-checkbox-label-line-height'    => '20px',
					'--srfm-checkbox-description-font-size' => '12px',
					'--srfm-checkbox-description-line-height' => '16px',
					'--srfm-check-ctn-width'               => '16px',
					'--srfm-check-ctn-height'              => '16px',
					'--srfm-check-svg-size'                => '10px',
					'--srfm-checkbox-margin-top-frontend'  => '2px',
					'--srfm-checkbox-margin-top-editor'    => '3px',
					'--srfm-check-gap'                     => '8px',
					'--srfm-checkbox-description-margin-left' => '24px',
					// Phone Number field variables.
					'--srfm-flag-section-padding'          => '10px 0 10px 12px',
					'--srfm-gap-between-icon-text'         => '8px',
					// Label Variables.
					'--srfm-label-font-size'               => '14px',
					'--srfm-label-line-height'             => '20px',
					// Description Variables.
					'--srfm-description-font-size'         => '12px',
					'--srfm-description-line-height'       => '16px',
					// Button Variables.
					'--srfm-btn-padding'                   => '8px 14px',
					'--srfm-btn-font-size'                 => '14px',
					'--srfm-btn-line-height'               => '20px',
					// Multi Choice Variables.
					'--srfm-multi-choice-horizontal-padding' => '16px',
					'--srfm-multi-choice-vertical-padding' => '16px',
					'--srfm-multi-choice-internal-option-gap' => '8px',
					'--srfm-multi-choice-vertical-svg-size' => '32px',
					'--srfm-multi-choice-horizontal-image-size' => '20px',
					'--srfm-multi-choice-vertical-image-size' => '100px',
					'--srfm-multi-choice-outer-padding'    => '0',
				],
				'medium' => [
					'--srfm-row-gap-between-blocks'        => '18px',
					// Address block gap and spacing variables.
					'--srfm-address-label-font-size'       => '16px',
					'--srfm-address-label-line-height'     => '24px',
					'--srfm-address-description-font-size' => '14px',
					'--srfm-address-description-line-height' => '20px',
					'--srfm-col-gap-between-fields'        => '16px',
					'--srfm-row-gap-between-fields'        => '16px',
					'--srfm-gap-below-address-label'       => '14px',
					// Input Field Variables.
					'--srfm-input-height'                  => '44px',
					'--srfm-input-field-font-size'         => '16px',
					'--srfm-input-field-line-height'       => '24px',
					'--srfm-input-field-margin-top'        => '6px',
					'--srfm-input-field-margin-bottom'     => '6px',
					// Checkbox and GDPR Variables.
					'--srfm-checkbox-label-font-size'      => '16px',
					'--srfm-checkbox-label-line-height'    => '24px',
					'--srfm-checkbox-description-font-size' => '14px',
					'--srfm-checkbox-description-line-height' => '20px',
					'--srfm-checkbox-margin-top-frontend'  => '4px',
					'--srfm-checkbox-margin-top-editor'    => '6px',
					'--srfm-checkbox-description-margin-left' => '24px',
					// Label Variables.
					'--srfm-label-font-size'               => '16px',
					'--srfm-label-line-height'             => '24px',
					// Description Variables.
					'--srfm-description-font-size'         => '14px',
					'--srfm-description-line-height'       => '20px',
					// Button Variables.
					'--srfm-btn-padding'                   => '10px 14px',
					'--srfm-btn-font-size'                 => '16px',
					'--srfm-btn-line-height'               => '24px',
					// Multi Choice Variables.
					'--srfm-multi-choice-horizontal-padding' => '20px',
					'--srfm-multi-choice-vertical-padding' => '20px',
					'--srfm-multi-choice-vertical-svg-size' => '40px',
					'--srfm-multi-choice-horizontal-image-size' => '24px',
					'--srfm-multi-choice-vertical-image-size' => '120px',
					'--srfm-multi-choice-outer-padding'    => '2px',
				],
				'large'  => [
					'--srfm-row-gap-between-blocks'        => '20px',
					// Address Block Gap and Spacing Variables.
					'--srfm-address-label-font-size'       => '18px',
					'--srfm-address-label-line-height'     => '28px',
					'--srfm-address-description-font-size' => '16px',
					'--srfm-address-description-line-height' => '24px',
					'--srfm-col-gap-between-fields'        => '16px',
					'--srfm-row-gap-between-fields'        => '20px',
					'--srfm-gap-below-address-label'       => '16px',
					// Dropdown Variables.
					'--srfm-dropdown-font-size'            => '16px',
					'--srfm-dropdown-gap-between-input-menu' => '6px',
					'--srfm-dropdown-badge-padding'        => '6px 6px',
					'--srfm-dropdown-multiselect-font-size' => '14px',
					'--srfm-dropdown-multiselect-line-height' => '20px',
					'--srfm-dropdown-padding-right'        => '14px',
					// Input Field Variables.
					'--srfm-input-height'                  => '48px',
					'--srfm-input-field-padding'           => '10px 14px',
					'--srfm-input-field-font-size'         => '18px',
					'--srfm-input-field-line-height'       => '28px',
					'--srfm-input-field-margin-top'        => '8px',
					'--srfm-input-field-margin-bottom'     => '8px',
					// Checkbox and GDPR Variables.
					'--srfm-checkbox-label-font-size'      => '18px',
					'--srfm-checkbox-label-line-height'    => '28px',
					'--srfm-checkbox-description-font-size' => '16px',
					'--srfm-checkbox-description-line-height' => '24px',
					'--srfm-check-ctn-width'               => '20px',
					'--srfm-check-ctn-height'              => '20px',
					'--srfm-check-svg-size'                => '14px',
					'--srfm-check-gap'                     => '10px',
					'--srfm-checkbox-margin-top-frontend'  => '4px',
					'--srfm-checkbox-margin-top-editor'    => '5px',
					'--srfm-checkbox-description-margin-left' => '30px',
					// Label Variables.
					'--srfm-label-font-size'               => '18px',
					'--srfm-label-line-height'             => '28px',
					// Description Variables.
					'--srfm-description-font-size'         => '16px',
					'--srfm-description-line-height'       => '24px',
					// Button Variables.
					'--srfm-btn-padding'                   => '10px 14px',
					'--srfm-btn-font-size'                 => '18px',
					'--srfm-btn-line-height'               => '28px',
					// Multi Choice Variables.
					'--srfm-multi-choice-horizontal-padding' => '24px',
					'--srfm-multi-choice-vertical-padding' => '24px',
					'--srfm-multi-choice-internal-option-gap' => '12px',
					'--srfm-multi-choice-vertical-svg-size' => '48px',
					'--srfm-multi-choice-horizontal-image-size' => '28px',
					'--srfm-multi-choice-vertical-image-size' => '140px',
					'--srfm-multi-choice-outer-padding'    => '4px',
				],
			]
		);
		// Return complete sizes array if field_spacing is false. Required in case of JS for Editor changes.
		if ( ! $field_spacing ) {
			return $sizes;
		}

		$selected_size = $sizes['small'];
		if ( 'small' !== $field_spacing && isset( $sizes[ $field_spacing ] ) ) {
			$selected_size = array_merge( $selected_size, $sizes[ $field_spacing ] );
		}

		return $selected_size;
	}

	/**
	 * Array of SureForms blocks which get have user input.
	 *
	 * @since 0.0.10
	 * @return array<string>
	 */
	public static function get_sureforms_blocks() {
		return apply_filters(
			'srfm_blocks',
			[
				'srfm/input',
				'srfm/email',
				'srfm/textarea',
				'srfm/number',
				'srfm/checkbox',
				'srfm/gdpr',
				'srfm/phone',
				'srfm/address',
				'srfm/dropdown',
				'srfm/multi-choice',
				'srfm/radio',
				'srfm/submit',
				'srfm/url',
				'srfm/payment',
			]
		);
	}

	/**
	 * Render a site key missing error message.
	 *
	 * @param string $provider_name Name of the captcha provider (e.g., HCaptcha, Google reCAPTCHA, Turnstile).
	 * @since 1.7.0
	 * @since 1.7.1 moved to inc/helper.php from inc/generate-form-markup.php
	 * @return void
	 */
	public static function render_missing_sitekey_error( $provider_name ) {
		$icon = self::fetch_svg( 'info_circle', '', 'aria-hidden="true"' );
		?>
		<p id="sitekey-error" class="srfm-common-error-message srfm-error-message">
			<?php echo wp_kses( $icon, self::$allowed_tags_svg ); ?>
			<span class="srfm-error-content">
				<?php
				echo esc_html(
					sprintf(
					/* translators: %s: Provider name like HCaptcha, Google reCAPTCHA, Turnstile */
						__( '%s sitekey is missing. Please contact your site administrator.', 'sureforms' ),
						$provider_name
					)
				);
				?>
			</span>
		</p>
		<?php
	}

	/**
	 * Parse and sanitize an email list string which may contain:
	 *
	 * @param string $input email addresses.
	 * @since 1.13.2
	 * @return string Sanitized email header string.
	 */
	public static function sanitize_email_header( $input ) {
		if ( empty( $input ) ) {
			return '';
		}

		$parts  = explode( ',', $input );
		$output = [];

		foreach ( $parts as $part ) {
			$part = trim( $part );

			// Match "Name <email>".
			if ( preg_match( '/^(.*)<(.+)>$/', $part, $matches ) ) {
				$name  = trim( $matches[1], "\" \t\n\r\0\x0B" ); // trim quotes.
				$email = sanitize_email( trim( $matches[2] ) );

				if ( is_email( $email ) ) {
					$safe_name = sanitize_text_field( $name );
					$output[]  = $safe_name . ' <' . $email . '>';
				}
			} else {
				// Plain email case.
				$email = sanitize_email( $part );
				if ( is_email( $email ) ) {
					$output[] = $email;
				}
			}
		}

		return ! empty( $output ) ? implode( ', ', $output ) : '';
	}

	/**
	 * Process blocks and inner blocks.
	 *
	 * @param array<mixed>  $blocks The block data.
	 * @param array<string> $slugs The array of existing slugs.
	 * @param bool          $updated The array of existing slugs.
	 * @param string        $prefix The array of existing slugs.
	 * @param bool          $skip_checking_existing_slug Skips the checking of existing slug if passed true. More information documented inside this function.
	 * @since 0.0.10
	 * @return array
	 */
	public static function process_blocks( $blocks, &$slugs, &$updated, $prefix = '', $skip_checking_existing_slug = false ) {

		if ( ! is_array( $blocks ) ) {
			return [ $blocks, $slugs, $updated ];
		}

		foreach ( $blocks as $index => $block ) {

			if ( ! is_array( $block ) ) {
				continue;
			}
			// Checking only for SureForms blocks which can have user input.
			if ( empty( $block['blockName'] ) || ! in_array( $block['blockName'], self::get_sureforms_blocks(), true ) ) {
				continue;
			}

			/**
			 * Lets continue if slug already exists.
			 * This will ensure that we don't update already existing slugs.
			 */
			if ( isset( $block['attrs'] ) && ! empty( $block['attrs']['slug'] ) && ! in_array( $block['attrs']['slug'], $slugs, true ) ) {

				// Made it associative array, so that we can directly check it using block_id rather than mapping or using "in_array" for the checks.
				$slugs[ $block['attrs']['block_id'] ] = self::get_string_value( $block['attrs']['slug'] );

				if ( is_array( $block['innerBlocks'] ) && ! empty( $block['innerBlocks'] ) ) {
					[ $blocks[ $index ]['innerBlocks'], $slugs, $updated ] = self::process_blocks( $block['innerBlocks'], $slugs, $updated, '' );
				}
				continue;
			}

			if ( $skip_checking_existing_slug && empty( $block['innerBlocks'] ) && isset( $slugs[ $block['attrs']['block_id'] ] ) ) {
				/**
				 * Skip re-processing of the already process or existing slugs if above parameter "$skip_checking_existing_slug" is passed as true.
				 * This is helpful in the scenarios where we need to compare and verify between already saved blocks and new unsaved blocks parsed
				 * from the contents.
				 *
				 * However, it is also necessary to make sure if that current block is not a parent / wrapper block
				 * by checking "$block['innerBlocks']" empty.
				 *
				 * And finally, checking if the block-id "$block['attrs']['block_id']" is already set in the list of "$slugs",
				 * making sure that we are only processing the new blocks.
				 */
				continue;
			}

			if ( is_array( $blocks[ $index ]['attrs'] ) ) {

				$blocks[ $index ]['attrs']['slug']    = self::generate_unique_block_slug( $block, $slugs, $prefix );
				$slugs[ $block['attrs']['block_id'] ] = $blocks[ $index ]['attrs']['slug']; // Made it associative array, so that we can directly check it using block_id rather than mapping or using "in_array" for the checks.
				$updated                              = true;
				if ( is_array( $block['innerBlocks'] ) && ! empty( $block['innerBlocks'] ) ) {

					[ $blocks[ $index ]['innerBlocks'], $slugs, $updated ] = self::process_blocks( $block['innerBlocks'], $slugs, $updated, $blocks[ $index ]['attrs']['slug'] );

				}
			}
		}
		return [ $blocks, $slugs, $updated ];
	}

	/**
	 * Generates slug based on the provided block and existing slugs.
	 *
	 * @param array<mixed>  $block The block data.
	 * @param array<string> $slugs The array of existing slugs.
	 * @param string        $prefix The array of existing slugs.
	 * @since 0.0.10
	 * @return string The generated unique block slug.
	 */
	public static function generate_unique_block_slug( $block, $slugs, $prefix ) {
		$slug = is_string( $block['blockName'] ) ? $block['blockName'] : '';

		if ( ! empty( $block['attrs']['label'] ) && is_string( $block['attrs']['label'] ) ) {
			$slug = sanitize_title( $block['attrs']['label'] );

			// If the label contains non-Latin characters (e.g. Japanese, Chinese),
			// sanitize_title() produces a percent-encoded slug like "%e3%83%95%e3%83%aa".
			// These are unstable and break conditional logic field matching.
			// Fall back to the block name to ensure a stable ASCII slug.
			if ( false !== strpos( $slug, '%' ) ) {
				$block_name = is_string( $block['blockName'] ) ? $block['blockName'] : '';
				// Strip the 'srfm/' namespace to match JS-side cleanForSlug() output.
				$block_name = (string) preg_replace( '/^srfm\//', '', $block_name );
				$slug       = sanitize_title( $block_name );
			}
		}

		if ( ! empty( $prefix ) ) {
			$slug = $prefix . '-' . $slug;
		}

		return self::generate_slug( $slug, $slugs );
	}

	/**
	 * This function ensures that the slug is unique.
	 * If the slug is already taken, it appends a number to the slug to make it unique.
	 *
	 * @param string        $slug test to be converted to slug.
	 * @param array<string> $slugs An array of existing slugs.
	 * @since 0.0.10
	 * @return string The unique slug.
	 */
	public static function generate_slug( $slug, $slugs ) {
		$slug = sanitize_title( $slug );

		if ( ! in_array( $slug, $slugs, true ) ) {
			return $slug;
		}

		$index = 1;

		while ( in_array( $slug . '-' . $index, $slugs, true ) ) {
			$index++;
		}

		return $slug . '-' . $index;
	}

	/**
	 * Encode data to JSON. This function will encode the data with JSON_UNESCAPED_SLASHES and JSON_UNESCAPED_UNICODE.
	 *
	 * @since 0.0.11
	 * @param array<mixed> $data The data to encode.
	 * @return string|false The JSON representation of the value on success or false on failure.
	 */
	public static function encode_json( $data ) {
		return wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Returns true if SureTriggers plugin is ready for the custom app.
	 *
	 * @since 1.0.3
	 * @return bool Returns true if SureTriggers plugin is ready for the custom app.
	 */
	public static function is_suretriggers_ready() {
		if ( ! defined( 'SURE_TRIGGERS_FILE' ) ) {
			// Probably plugin is de-activated or not installed at all.
			return false;
		}

		$suretriggers_data = get_option( 'suretrigger_options', [] );
		if ( ! is_array( $suretriggers_data ) || empty( $suretriggers_data['secret_key'] ) || ! is_string( $suretriggers_data['secret_key'] ) ) {
			// SureTriggers is not authenticated yet.
			return false;
		}

		return true;
	}

	/**
	 * Registers script translations for a specific handle.
	 *
	 * This function sets the script translations for a given script handle, allowing
	 * localization of JavaScript strings using the specified text domain and path.
	 *
	 * @param string $handle The script handle to apply translations to.
	 * @param string $domain Optional. The text domain for translations. Default is 'sureforms'.
	 * @param string $path   Optional. The path to the translation files. Default is the 'languages' folder in the SureForms directory.
	 *
	 * @since 1.0.5
	 * @return void
	 */
	public static function register_script_translations( $handle, $domain = 'sureforms', $path = SRFM_DIR . 'languages' ) {
		wp_set_script_translations( $handle, $domain, $path );
	}

	/**
	 * Validates whether the specified conditions or a single key-value pair exist in the request context.
	 *
	 * - If `$conditions` is provided as an array, it will validate all key-value pairs in `$conditions`
	 *   against the `$_REQUEST` superglobal.
	 * - If `$conditions` is empty, it validates a single key-value pair from `$key` and `$value`.
	 *
	 * @param string                $value      The expected value to match in the request if `$conditions` is not used.
	 * @param string                $key        The key to check for in the request if `$conditions` is not used.
	 * @param array<string, string> $conditions An optional associative array of key-value pairs to validate.
	 * @since 1.1.1
	 * @return bool Returns true if all conditions are met or the single key-value pair is valid, otherwise false.
	 */
	public static function validate_request_context( $value, $key = 'post_type', $conditions = [] ) {
		// If conditions are provided, validate all key-value pairs in the conditions array.
		if ( ! empty( $conditions ) ) {
			foreach ( $conditions as $condition_key => $condition_value ) {
				if ( ! isset( $_REQUEST[ $condition_key ] ) || $_REQUEST[ $condition_key ] !== $condition_value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is a controlled comparison of request values.
					// Return false if any condition is not satisfied.
					return false;
				}
			}
			// Return true if all conditions are satisfied.
			return true;
		}

		// Validate $value and $key when no conditions are provided.
		if ( empty( $key ) || empty( $value ) ) {
			return false;
		}

		// Validate a single key-value pair when no conditions are provided.
		return isset( $_REQUEST[ $key ] ) && $_REQUEST[ $key ] === $value; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verification is not needed here. Input is validated via strict comparison.
	}

	/**
	 * Retrieve the list of excluded fields for form data processing.
	 *
	 * This method returns an array of field keys that should be excluded when
	 * processing form data.
	 *
	 * @since 1.1.1
	 * @return array<string> Returns the string array of excluded fields.
	 */
	public static function get_excluded_fields() {
		$excluded_fields = [ 'srfm-honeypot-field', 'g-recaptcha-response', 'srfm-sender-email-field', 'form-id' ];

		return apply_filters( 'srfm_excluded_fields', $excluded_fields );
	}

	/**
	 * Check whether the current page is a SureForms admin page.
	 *
	 * @since 1.2.2
	 * @return bool Returns true if the current page is a SureForms admin page, otherwise false.
	 */
	public static function is_sureforms_admin_page() {
		$current_screen                    = get_current_screen();
		$is_screen_sureforms_menu          = self::validate_request_context( 'sureforms_menu', 'page' );
		$is_screen_add_new_form            = self::validate_request_context( 'add-new-form', 'page' );
		$is_screen_sureforms_form_settings = self::validate_request_context( 'sureforms_form_settings', 'page' );
		$is_screen_sureforms_entries       = self::validate_request_context( SRFM_ENTRIES, 'page' );
		$is_post_type_sureforms_form       = $current_screen && SRFM_FORMS_POST_TYPE === $current_screen->post_type;

		return $is_screen_sureforms_menu || $is_screen_add_new_form || $is_screen_sureforms_form_settings || $is_screen_sureforms_entries || $is_post_type_sureforms_form;
	}

	/**
	 * Filters and concatenates valid class names from an array.
	 *
	 * @param array<string> $class_names The array containing potential class names.
	 * @since 1.4.0
	 * @return string The concatenated string of valid class names separated by spaces.
	 */
	public static function join_strings( $class_names ) {
		// Filter the array to include only valid class names.
		$valid_class_names = array_filter(
			$class_names,
			static function ( $value ) {
				return is_string( $value ) && '' !== $value && false !== $value;
			}
		);

		// Concatenate the valid class names with spaces and return.
		return implode( ' ', $valid_class_names );
	}
	/**
	 * Get SureForms Website URL.
	 *
	 * @param string                $trail The URL trail to append to SureForms website URL. The parameter should not include a leading slash as the base URL already ends with a trailing slash.
	 * @param array<string, string> $utm_args Optional. An associative array of UTM parameters to append to the URL. Default empty array. Example: [ 'utm_medium' => 'dashboard'].
	 * @since 0.0.7
	 * @return string
	 */
	public static function get_sureforms_website_url( $trail, $utm_args = [] ) {
		$url = SRFM_WEBSITE;
		if ( ! empty( $trail ) && is_string( $trail ) ) {
			$url = SRFM_WEBSITE . $trail;
		}

		if ( ! is_array( $utm_args ) ) {
			$utm_args = [];
		}

		// SRFM-2709: deterministic UTM attribution — start.
		// When the caller opts into UTM tracking by passing any utm_args, fill in
		// SureForms' deterministic source/campaign defaults. Caller-provided keys
		// (including the placement passed via utm_medium) always win.
		if ( ! empty( $utm_args ) ) {
			$utm_args = array_merge(
				[
					'utm_source'   => 'sureforms_plugin',
					'utm_campaign' => 'core_plugin',
				],
				$utm_args
			);
		}
		// SRFM-2709: deterministic UTM attribution — end.

		if ( class_exists( 'BSF_UTM_Analytics' ) ) {
			$url = \BSF_UTM_Analytics::get_utm_ready_link( $url, 'sureforms', $utm_args );
		}

		// SRFM-2709: post-BSF_UTM_Analytics fallback — start.
		// BSF_UTM_Analytics returns the URL unchanged when no install referer is
		// recorded. Merge any caller UTM keys still missing from the final URL.
		if ( ! empty( $utm_args ) ) {
			$existing = [];
			$query    = wp_parse_url( $url, PHP_URL_QUERY );
			if ( is_string( $query ) && '' !== $query ) {
				parse_str( $query, $existing );
			}
			$missing = array_diff_key( $utm_args, $existing );
			if ( ! empty( $missing ) ) {
				$url = add_query_arg( $missing, $url );
			}
		}
		// SRFM-2709: post-BSF_UTM_Analytics fallback — end.

		return esc_url( $url );
	}

	/**
	 * Validates if the given string is a valid CSS class name.
	 *
	 * A valid CSS class name:
	 * - Does not start with a digit, hyphen, or underscore.
	 * - Can contain alphanumeric characters, underscores, hyphens, and Unicode letters.
	 *
	 * @param string $class_name The class name to validate.
	 *
	 * @since 1.3.1
	 * @return bool True if the class name is valid, otherwise false.
	 */
	public static function is_valid_css_class_name( $class_name ) {
		// Regular expression to validate a Unicode-aware CSS class name.
		$class_name_regex = '/^[^\d\-_][\w\p{L}\p{N}\-_]*$/u';

		// Check if the className matches the pattern.
		return preg_match( $class_name_regex, $class_name ) === 1;
	}

	/**
	 * Get the gradient css for given gradient parameters.
	 *
	 * @param string $type The type of gradient. Default 'linear'.
	 * @param string $color1 The first color of the gradient. Default '#FFC9B2'.
	 * @param string $color2 The second color of the gradient. Default '#C7CBFF'.
	 * @param int    $loc1 The location of the first color. Default 0.
	 * @param int    $loc2 The location of the second color. Default 100.
	 * @param int    $angle The angle of the gradient. Default 90.
	 *
	 * @since 1.4.4
	 * @return string The gradient css.
	 */
	public static function get_gradient_css( $type = 'linear', $color1 = '#FFC9B2', $color2 = '#C7CBFF', $loc1 = 0, $loc2 = 100, $angle = 90 ) {
		if ( 'linear' === $type ) {
			return "linear-gradient({$angle}deg, {$color1} {$loc1}%, {$color2} {$loc2}%)";
		}
			return "radial-gradient({$color1} {$loc1}%, {$color2} {$loc2}%)";
	}

	/**
	 * Return the classes based on background and overlay type to add to the form container.
	 *
	 * @param string $background_type The background type.
	 * @param string $overlay_type The overlay type.
	 * @param string $bg_image The background image url.
	 *
	 * @since 1.4.4
	 * @return string The classes to add to the form container.
	 */
	public static function get_background_classes( $background_type, $overlay_type, $bg_image = '' ) {
		if ( empty( $background_type ) ) {
			$background_type = 'color';
		}

		$background_type_class = '';
		$overlay_class         = 'image' === $background_type && ! empty( $bg_image ) && $overlay_type ? "srfm-overlay-{$overlay_type}" : '';

		// Set the class based on the background type.
		switch ( $background_type ) {
			case 'image':
				$background_type_class = 'srfm-bg-image';
				break;
			case 'gradient':
				$background_type_class = 'srfm-bg-gradient';
				break;
			default:
				$background_type_class = 'srfm-bg-color';
				break;
		}

		return self::join_strings( [ $background_type_class, $overlay_class ] );
	}

	/**
	 * Custom escape function for the textarea with rich text support.
	 *
	 * @param string $content The content submitted by the user in the textarea block.
	 * @since 1.7.1
	 *
	 * @return string Escaped content.
	 */
	public static function esc_textarea( $content ) {
		$content = wpautop( self::sanitize_textarea_answer( $content ) );

		return trim( str_replace( [ "\r\n", "\r", "\n" ], '', $content ) );
	}

	/**
	 * Sanitize a visitor's answer to a textarea field: sanitize_textarea() without blocks.
	 *
	 * @param string $content The visitor's answer.
	 * @since 2.14.8
	 * @return string Sanitized answer.
	 */
	public static function sanitize_textarea_answer( $content ) {
		return self::sanitize_textarea( $content, false );
	}

	/**
	 * Custom sanitization function for the textarea with rich text support.
	 *
	 * @param string $content     The content submitted by the user in the textarea block.
	 * @param bool   $keep_blocks Whether comments, and so block delimiters, stay live. Pass false for a visitor's value.
	 * @since 1.7.1
	 * @since 2.14.8 Added $keep_blocks.
	 *
	 * @return string Sanitized content.
	 */
	public static function sanitize_textarea( $content, $keep_blocks = true ) {
		$content = self::strip_script_style_elements( convert_invalid_entities( $content ) );

		// After the removal above, which can join the two halves of a comment start.
		if ( ! $keep_blocks ) {
			$content = self::neutralize_block_delimiters( $content );
		}

		// Disable the safe style attribute parsing for the textarea block.
		add_filter( 'safe_style_css', [ self::class, 'disable_style_attr_parsing' ], 10, 1 );
		$content = self::kses_post( $content );

		// Remove the filter after sanitization to avoid affecting other blocks.
		remove_filter( 'safe_style_css', [ self::class, 'disable_style_attr_parsing' ], 10 );

		// Ensure all tags are balanced.
		return force_balance_tags( $content );
	}

	/**
	 * Turn every comment start into text, so the block parsing kses runs finds no block delimiter.
	 *
	 * The bytes kses removes before it parses blocks are removed first. Then every `<!` becomes
	 * `&lt;!`, as does every `<` before another `<` or at the end, so no later removal of a tag or
	 * byte can join a new comment start. The same steps as neutralize_for_post_content() in
	 * SureForms Business. Run it again after any step that decodes the value.
	 *
	 * @param string $content Content.
	 * @since 2.14.8
	 * @return string
	 */
	public static function neutralize_block_delimiters( $content ) {
		$content = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $content );
		$content = str_replace( '<!', '&lt;!', $content );

		return (string) preg_replace( '/<(?=<|\z)/', '&lt;', $content );
	}

	/**
	 * Remove script and style elements, with their content, from a string.
	 *
	 * An element runs from the first start tag of its name to the first end tag after it. The
	 * output never holds a complete element, including one whose tags only came together when
	 * another was removed, so running it twice changes nothing. A start tag without an end tag
	 * is kept, with the text after it, for kses to handle. Any tag whose name begins with
	 * script or style counts as a start tag; an end tag must match exactly.
	 *
	 * The string is read once and compacted in place, so the cost is proportional to its length.
	 *
	 * @param mixed $content Content. Non-string values give what get_string_value() gives.
	 * @since 2.14.8
	 * @return string
	 */
	public static function strip_script_style_elements( $content ) {
		$content = self::get_string_value( $content );

		if ( false === stripos( $content, '</script>' ) && false === stripos( $content, '</style>' ) ) {
			return $content;
		}

		$length = strlen( $content );
		$kept   = 0; // Length of the output, which is built at the start of $content.
		$starts = []; // Per name, offset of the first start tag in the output.
		$closed = []; // Per name, set once a `>` has followed that start tag.

		for ( $i = 0; $i < $length; $i++ ) {
			$char             = $content[ $i ];
			$content[ $kept ] = $char;
			$kept++;

			// Only the last letter of a name below, or `>`, can complete a tag.
			if ( 't' !== $char && 'T' !== $char && 'e' !== $char && 'E' !== $char && '>' !== $char ) {
				continue;
			}

			foreach ( [ 'script', 'style' ] as $name ) {
				$size = strlen( $name );

				if ( '>' !== $char ) {
					if ( ! isset( $starts[ $name ] ) && $kept > $size && 0 === substr_compare( $content, '<' . $name, $kept - $size - 1, $size + 1, true ) ) {
						$starts[ $name ] = $kept - $size - 1;
					}
					continue;
				}

				if ( ! isset( $starts[ $name ] ) ) {
					continue;
				}

				if ( ! isset( $closed[ $name ] ) ) {
					$closed[ $name ] = true;
					continue;
				}

				if ( $kept < $size + 3 || 0 !== substr_compare( $content, '</' . $name . '>', $kept - $size - 3, $size + 3, true ) ) {
					continue;
				}

				// Drop the element, and any start tag inside it.
				$kept   = $starts[ $name ];
				$starts = array_filter(
					$starts,
					static function( $offset ) use ( $kept ) {
						return $offset < $kept;
					}
				);
				$closed = array_intersect_key( $closed, $starts );
				break;
			}
		}

		return substr( $content, 0, $kept );
	}

	/**
	 * Disable parsing of style attributes for the textarea block.
	 *
	 * @param array<string> $allowed_styles The allowed styles.
	 * @since 1.7.1
	 *
	 * @return array An empty array to disable style attribute parsing.
	 */
	public static function disable_style_attr_parsing( $allowed_styles ) {
		unset( $allowed_styles );
		// Disable parsing of style attributes.
		return [];
	}

	/**
	 * Follow every `{` and `[` in a string with a word joiner (U+2060), so the
	 * smart tag pass and do_shortcode() read no token in it. A character
	 * reference that decodes to either one is decoded and treated the same.
	 * The text reads the same. A word joiner, not a character reference,
	 * because kses decodes character references (in attribute values, and on
	 * WordPress 7.2+ in text too). Running it twice changes nothing.
	 *
	 * @param string $text Text.
	 * @since 2.14.3
	 * @return string
	 */
	public static function neutralize_tokens( $text ) {
		$text = (string) preg_replace_callback(
			'/&#?[a-z0-9]+;?/i',
			static function ( $reference ) {
				$decoded = class_exists( 'WP_HTML_Decoder' )
					? \WP_HTML_Decoder::decode_text_node( $reference[0] )
					: html_entity_decode( $reference[0], ENT_QUOTES | ENT_HTML5 );
				return false !== strpbrk( $decoded, '{[' ) ? $decoded : $reference[0];
			},
			self::get_string_value( $text )
		);

		// Byte pattern, not /u, so invalid UTF-8 cannot make it return nothing.
		return (string) preg_replace( '/[{\[](?!\xE2\x81\xA0)/', "\$0\u{2060}", $text );
	}

	/**
	 * Sanitizes HTML with wp_kses_post() and keeps the content that follows inline SVG or MathML.
	 *
	 * SVG and MathML are not in the post allowlist, so wp_kses_post() removes their tags on every
	 * WordPress version. From WordPress 7.2, wp_kses() also drops everything after an SVG or
	 * MathML element it cannot read as complete, such as one with an unclosed child element.
	 * Removing only the `<svg>` / `<math>` start and end tags before wp_kses_post() runs gives the
	 * output earlier versions gave: the tags go, and everything between and after them is left
	 * for kses as ordinary markup and text. Comments and the attribute values of other tags are
	 * read as part of their own token, so an `<svg` inside them is never treated as a tag. An
	 * element the post allowlist allows (core allows MathML from 7.2, and a site may allow SVG)
	 * is left to kses, so valid markup of that kind is kept.
	 *
	 * @param mixed $html HTML to sanitize. Non-string values give an empty string.
	 * @since 2.14.4
	 * @return string
	 */
	public static function kses_post( $html ) {
		$html    = self::get_string_value( $html );
		$allowed = wp_kses_allowed_html( 'post' );
		$tags    = [];

		foreach ( [ 'svg', 'math' ] as $tag ) {
			if ( ! isset( $allowed[ $tag ] ) && false !== stripos( $html, '<' . $tag ) ) {
				$tags[] = $tag;
			}
		}

		if ( empty( $tags ) ) {
			return wp_kses_post( $html );
		}

		// One token at a time: a comment, or a start/end tag with its quoted attribute values.
		// Possessive quantifiers keep the scan linear. On a regex failure the markup is kept
		// as is; wp_kses_post() still runs.
		$stripped = preg_replace_callback(
			'#<!--.*?(?:-->|$)|</?([a-zA-Z][^\s/<>]*+)(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>#s',
			static function( $match ) use ( $tags ) {
				return isset( $match[1] ) && in_array( strtolower( $match[1] ), $tags, true ) ? '' : $match[0];
			},
			$html
		);

		return wp_kses_post( is_string( $stripped ) ? $stripped : $html );
	}

	/**
	 * Icon for an admin bar node: core's SVG icon where WordPress has it (7.2+),
	 * otherwise the given Dashicon placed before the node title.
	 *
	 * @param string $icon_name Registered icon name, such as `core-admin/pencil`.
	 * @param string $dashicon  Dashicon class used when the icon is not registered.
	 * @since 2.14.4
	 * @return array{icon: string|false, prefix: string} `icon` for WP_Admin_Bar::add_node(), `prefix` for the start of the title.
	 */
	public static function admin_bar_icon( $icon_name, $dashicon ) {
		if ( class_exists( '\WP_Icons_Registry' ) && \WP_Icons_Registry::get_instance()->is_registered( $icon_name ) ) {
			return [
				'icon'   => $icon_name,
				'prefix' => '',
			];
		}

		return [
			'icon'   => false,
			'prefix' => '<span class="ab-icon dashicons ' . esc_attr( $dashicon ) . '" style="line-height:1.2;margin-right:4px;"></span>',
		];
	}

	/**
	 * Strips JavaScript attributes from HTML content.
	 *
	 * @param string $html               The HTML content to process.
	 * @param bool   $remove_link_target Optional. When true, removes target and strips noopener/noreferrer from rel on links. Default false.
	 * @since 1.7.1
	 * @since 2.5.2 Added $remove_link_target parameter.
	 * @return string The cleaned HTML content without JavaScript attributes.
	 */
	public static function strip_js_attributes( $html, $remove_link_target = false ) {
		$dom = new \DOMDocument();

		// Suppress warnings due to malformed HTML.
		libxml_use_internal_errors( true );
		$loaded = $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		if ( ! $loaded ) {
			return $html; // Return original HTML if loading fails.
		}

		$xpath = new \DOMXPath( $dom );

		// 1. Remove all <script> tags.
		$script_nodes = $xpath->query( '//script' );
		if ( $script_nodes instanceof \DOMNodeList ) {
			foreach ( $script_nodes as $script ) {
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- This is a DOM element.
				$parent_node = $script->parentNode;
				if ( $parent_node instanceof \DOMNode ) {
					$parent_node->removeChild( $script );
				}
			}
		}

		// 2. Remove all attributes that start with "on" (like onclick, onmouseover, etc.).
		$elements_with_on_attrs = $xpath->query( '//*[@*[starts-with(name(), "on")]]' );
		if ( $elements_with_on_attrs instanceof \DOMNodeList ) {
			foreach ( $elements_with_on_attrs as $element ) {
				if ( $element instanceof \DOMElement && $element->hasAttributes() ) {
					foreach ( iterator_to_array( $element->attributes ) as $attr ) {
						if ( $attr instanceof \DOMAttr && stripos( $attr->name, 'on' ) === 0 ) {
							$element->removeAttribute( $attr->name );
						}
					}
				}
			}
		}

		// 3. Optionally remove target and target-related rel values (noopener, noreferrer) from links.
		if ( $remove_link_target ) {
			$links = $xpath->query( '//a[@target]' );
			if ( $links instanceof \DOMNodeList ) {
				foreach ( $links as $link ) {
					if ( $link instanceof \DOMElement ) {
						$link->removeAttribute( 'target' );
						$rel = $link->getAttribute( 'rel' );
						if ( $rel ) {
							$cleaned_rel = trim( (string) preg_replace( '/\s+/', ' ', (string) preg_replace( '/\b(noopener|noreferrer)\b/i', '', $rel ) ) );
							if ( $cleaned_rel ) {
								$link->setAttribute( 'rel', $cleaned_rel );
							} else {
								$link->removeAttribute( 'rel' );
							}
						}
					}
				}
			}
		}

		// Return cleaned HTML.
		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( $body instanceof \DOMNode ) {
			$cleaned_html = $dom->saveHTML( $body );
			return is_string( $cleaned_html ) ? $cleaned_html : '';
		}
		return '';
	}

	/**
	 * Encodes the given string with base64.
	 * Moved from admin class to here.
	 *
	 * @param  string $logo contains svg's.
	 * @return string
	 */
	public static function encode_svg( $logo ) {
		return 'data:image/svg+xml;base64,' . base64_encode( $logo ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Get plugin status
	 *
	 * @since 0.0.1
	 * @since 1.7.0 moved to inc/helper.php from inc/admin-ajax.php
	 *
	 * @param  string $plugin_init_file Plugin init file.
	 * @return string
	 */
	public static function get_plugin_status( $plugin_init_file ) {

		$installed_plugins = get_plugins();

		if ( ! isset( $installed_plugins[ $plugin_init_file ] ) ) {
			return 'Install';
		}
		if ( is_plugin_active( $plugin_init_file ) ) {
			return 'Activated';
		}
			return 'Installed';
	}

	/**
	 * Return the first installed plugin from a list, or a default if none exist.
	 *
	 * @since 2.0.0
	 *
	 * @param array<string> $plugins_to_check Plugin file paths to check, in priority order.
	 * @param string        $default          Optional fallback plugin file path. Default empty string.
	 *
	 * @return string First installed plugin file path, or the default.
	 */
	public static function get_plugin_if_installed( $plugins_to_check, $default = '' ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();

		foreach ( self::get_array_value( $plugins_to_check ) as $plugin_file ) {
			if ( isset( $plugins[ $plugin_file ] ) ) {
				return $plugin_file;
			}
		}

		return $default;
	}

	/**
	 * Check which Starter Templates plugin is installed and return its main plugin file path.
	 *
	 * @since 1.7.3
	 *
	 * @return string The main plugin file path of the installed Starter Templates plugin.
	 */
	public static function check_starter_template_plugin() {
		return self::get_plugin_if_installed(
			[ 'astra-pro-sites/astra-pro-sites.php' ],
			'astra-sites/astra-sites.php'
		);
	}

	/**
	 * Get sureforms recommended integrations.
	 *
	 * @since 0.0.1
	 * @since 1.7.0 moved to inc/helper.php from inc/admin-ajax.php
	 *
	 * @return array<mixed>
	 */
	public static function sureforms_get_integration() {
		$suretrigger_connected  = apply_filters( 'suretriggers_is_user_connected', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- SureTriggers' own filter; the name must match SureTriggers exactly to integrate.
		$logo_sure_triggers     = file_get_contents( plugin_dir_path( SRFM_FILE ) . 'images/suretriggers.svg' );
		$logo_full              = file_get_contents( plugin_dir_path( SRFM_FILE ) . 'images/suretriggers_full.svg' );
		$logo_sure_mails        = file_get_contents( plugin_dir_path( SRFM_FILE ) . 'images/suremails.svg' );
		$logo_uae               = file_get_contents( plugin_dir_path( SRFM_FILE ) . 'images/uae.svg' );
		$logo_starter_templates = file_get_contents( plugin_dir_path( SRFM_FILE ) . 'images/starterTemplates.svg' );
		$logo_sure_rank         = file_get_contents( plugin_dir_path( SRFM_FILE ) . 'images/surerank.svg' );
		$logo_sure_contact      = file_get_contents( plugin_dir_path( SRFM_FILE ) . 'images/surecontact.svg' );
		$logo_sure_donation     = file_get_contents( plugin_dir_path( SRFM_FILE ) . 'images/suredonation.svg' );

		$integrations = [
			'sure_donation'     => [
				'title'                 => __( 'SureDonation', 'sureforms' ),
				'singleLineDescription' => __( 'Start Collecting Donations Today', 'sureforms' ),
				'subtitle'              => __( 'Want to accept donations too? SureDonation makes it easy to collect contributions right on your WordPress site.', 'sureforms' ),
				'status'                => self::get_plugin_status( 'suredonation/suredonation.php' ),
				'slug'                  => 'suredonation',
				'path'                  => 'suredonation/suredonation.php',
				'logo'                  => self::encode_svg( is_string( $logo_sure_donation ) ? $logo_sure_donation : '' ),
			],
			'sure_contact'      => [
				'title'                 => __( 'SureContact', 'sureforms' ),
				'singleLineDescription' => __( 'Turn Emails Into Revenue with a CRM Built for Your Website!', 'sureforms' ),
				'subtitle'              => __( 'Send newsletters, run campaigns, set up automations, manage contacts, and see exactly how much revenue your emails generate, all in one place.', 'sureforms' ),
				'status'                => self::get_plugin_status( 'surecontact/surecontact.php' ),
				'slug'                  => 'surecontact',
				'path'                  => 'surecontact/surecontact.php',
				'logo'                  => self::encode_svg( is_string( $logo_sure_contact ) ? $logo_sure_contact : '' ),
			],
			'sure_mails'        => [
				'title'                 => __( 'SureMail', 'sureforms' ),
				'singleLineDescription' => __( 'Boost Your Email Deliverability Instantly!', 'sureforms' ),
				'subtitle'              => __( 'Access a powerful, easy-to-use email delivery service that ensures your emails land in inboxes, not spam folders. Automate your WordPress email workflows confidently with SureMail.', 'sureforms' ),
				'status'                => self::get_plugin_status( 'suremails/suremails.php' ),
				'slug'                  => 'suremails',
				'path'                  => 'suremails/suremails.php',
				'logo'                  => self::encode_svg( is_string( $logo_sure_mails ) ? $logo_sure_mails : '' ),
			],
			'sure_triggers'     => [
				'title'                 => __( 'OttoKit', 'sureforms' ),
				'singleLineDescription' => __( 'Automate your WordPress workflows effortlessly.', 'sureforms' ),
				'subtitle'              => __( 'Connect your WordPress plugins and favourite apps, automate tasks, and sync data effortlessly using OttoKit’s clean, visual workflow builder — no coding or complex setup required.', 'sureforms' ),
				'status'                => self::get_plugin_status( 'suretriggers/suretriggers.php' ),
				'slug'                  => 'suretriggers',
				'path'                  => 'suretriggers/suretriggers.php',
				'logo'                  => self::encode_svg( is_string( $logo_sure_triggers ) ? $logo_sure_triggers : '' ),
				'logo_full'             => self::encode_svg( is_string( $logo_full ) ? $logo_full : '' ),
				'connected'             => $suretrigger_connected,
				'connection_url'        => admin_url( 'admin.php?page=suretriggers' ),
			],
			'starter_templates' => [
				'title'                 => __( 'Starter Templates', 'sureforms' ),
				'singleLineDescription' => __( 'Launch Beautiful Websites in Minutes!', 'sureforms' ),
				'subtitle'              => __( 'Choose from professionally designed templates, import with one click, and customize effortlessly to match your brand.', 'sureforms' ),
				'status'                => self::get_plugin_status( self::check_starter_template_plugin() ),
				'slug'                  => 'astra-sites',
				'path'                  => self::check_starter_template_plugin(),
				'logo'                  => self::encode_svg( is_string( $logo_starter_templates ) ? $logo_starter_templates : '' ),
			],
		];

		$elementor_installed = self::get_plugin_if_installed( [ 'elementor/elementor.php' ] );

		if ( $elementor_installed ) {
			$integrations['uae'] = [
				'title'                 => __( 'Ultimate Addons for Elementor', 'sureforms' ),
				'singleLineDescription' => __( 'Power Up Elementor to Build Stunning Websites Faster!', 'sureforms' ),
				'subtitle'              => __( 'Enhance Elementor with powerful widgets and templates. Build stunning, high-performing websites faster with creative design elements and seamless customization.', 'sureforms' ),
				'status'                => self::get_plugin_status( 'header-footer-elementor/header-footer-elementor.php' ),
				'slug'                  => 'header-footer-elementor',
				'path'                  => 'header-footer-elementor/header-footer-elementor.php',
				'logo'                  => self::encode_svg( is_string( $logo_uae ) ? $logo_uae : '' ),
			];
		} else {
			$integrations['sure_rank'] = [
				'title'                 => __( 'SureRank', 'sureforms' ),
				'singleLineDescription' => __( 'Elevate Your SEO and Climb Search Rankings Effortlessly!', 'sureforms' ),
				'subtitle'              => __( 'Boost your website\'s visibility with smart SEO automation. Optimize content, track keyword performance, and get actionable insights, all inside WordPress.', 'sureforms' ),
				'status'                => self::get_plugin_status( 'surerank/surerank.php' ),
				'slug'                  => 'surerank',
				'path'                  => 'surerank/surerank.php',
				'logo'                  => self::encode_svg( is_string( $logo_sure_rank ) ? $logo_sure_rank : '' ),
			];
		}

		return apply_filters( 'srfm_integrated_plugins', $integrations );
	}

	/**
	 * Get the current rotating plugin for the banner.
	 *
	 * Plugins rotate every 2 days. Only non-activated plugins are shown.
	 * Returns false if all plugins are activated.
	 *
	 * @since 2.0.0
	 * @return array<string, mixed>|false The current plugin data or false if all plugins are activated.
	 */
	public static function get_rotating_plugin_banner() {
		$all_plugins = self::sureforms_get_integration();

		if ( ! is_array( $all_plugins ) ) {
			return false;
		}

		$available_plugins = [];

		// Only include non-activated plugins.
		foreach ( $all_plugins as $plugin ) {
			if ( ! is_array( $plugin ) ) {
				continue;
			}
			if ( isset( $plugin['status'] ) && is_string( $plugin['status'] ) && 'Activated' !== $plugin['status'] ) {
				$available_plugins[] = $plugin;
			}
		}

		// Re-index the array to have sequential numeric keys.
		$available_plugins = array_values( $available_plugins );
		$total_plugins     = count( $available_plugins );

		// Hide section if all plugins are active.
		if ( 0 === $total_plugins ) {
			return false;
		}

		// Get stored rotation data.
		$rotation_data = self::get_srfm_option( 'plugin_banner_rotation', [] );

		if ( ! is_array( $rotation_data ) ) {
			$rotation_data = [];
		}

		// Initialize rotation data if empty.
		if ( empty( $rotation_data ) ) {
			$current_time = time();
			self::update_srfm_option(
				'plugin_banner_rotation',
				[
					'last_rotation_date' => $current_time,
					'plugin_index'       => 0,
				]
			);
			return isset( $available_plugins[0] ) && is_array( $available_plugins[0] ) ? $available_plugins[0] : false;
		}

		$last_rotation_date = isset( $rotation_data['last_rotation_date'] ) && is_int( $rotation_data['last_rotation_date'] ) ? $rotation_data['last_rotation_date'] : 0;
		$plugin_index       = isset( $rotation_data['plugin_index'] ) && is_numeric( $rotation_data['plugin_index'] ) ? intval( $rotation_data['plugin_index'] ) : 0;

		$current_time        = time();
		$days_since_rotation = ( $current_time - $last_rotation_date ) / DAY_IN_SECONDS;

		// Rotate every 2 days.
		if ( $days_since_rotation >= 2 ) {
			// Rotate to next plugin.
			++$plugin_index;
			$plugin_index %= $total_plugins;

			// Update the rotation data.
			self::update_srfm_option(
				'plugin_banner_rotation',
				[
					'last_rotation_date' => $current_time,
					'plugin_index'       => $plugin_index,
				]
			);
		}

		// Ensure the index is within bounds.
		if ( $plugin_index >= $total_plugins ) {
			$plugin_index = 0;
		}

		return isset( $available_plugins[ $plugin_index ] ) && is_array( $available_plugins[ $plugin_index ] ) ? $available_plugins[ $plugin_index ] : false;
	}

	/**
	 * Get a value from the srfm_options array.
	 *
	 * @param string $key The key to retrieve.
	 * @param mixed  $default The default value to return if the key does not exist.
	 * @since 1.8.0
	 * @return mixed
	 */
	public static function get_srfm_option( $key, $default = null ) {
		$options = get_option( 'srfm_options', [] );
		if ( ! is_array( $options ) ) {
			$options = [];
		}
		return array_key_exists( $key, $options ) ? $options[ $key ] : $default;
	}

	/**
	 * Update a value in the srfm_options array.
	 *
	 * @param string $key   The key to update.
	 * @param mixed  $value The value to set.
	 * @since 1.8.0
	 * @return void
	 */
	public static function update_srfm_option( $key, $value ) {
		// Every SureForms setting shares this one row, and a request that loaded
		// it earlier would write back its old copy, undoing any key another
		// request saved since (setup finishing while a step was being recorded
		// lost onboarding_completed). Read the row fresh, right before writing.
		// This narrows the race to the moment between that read and the write;
		// two requests writing at that same moment can still lose one key.
		global $wpdb;
		$fresh   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'srfm_options' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must bypass the options cache, which holds the copy loaded at the start of the request.
		$options = null === $fresh ? get_option( 'srfm_options', [] ) : maybe_unserialize( $fresh );
		if ( ! is_array( $options ) ) {
			$options = [];
		}
		$options[ $key ] = $value;
		update_option( 'srfm_options', $options );
	}

	/**
	 * Get the WordPress file types.
	 *
	 * @since 1.7.4
	 * @return array<string,mixed> An associative array representing the file types.
	 */
	public static function get_wp_file_types() {
		$formats = [];
		$mimes   = get_allowed_mime_types();
		$maxsize = wp_max_upload_size() / 1048576;
		if ( ! empty( $mimes ) ) {
			foreach ( $mimes as $type => $mime ) {
				$multiple = explode( '|', $type );
				foreach ( $multiple as $single ) {
					$formats[] = $single;
				}
			}
		}

		return [
			'formats' => $formats,
			'maxsize' => $maxsize,
		];
	}

	/**
	 * Determines if the SureForms Pro plugin is installed and active.
	 *
	 * Checks for the presence of the SRFM_PRO_VER constant.
	 *
	 * @since 1.8.0
	 *
	 * @return bool True if the Pro plugin is active; false otherwise.
	 */
	public static function has_pro() {
		return defined( 'SRFM_PRO_VER' );
	}

	/**
	 * The SureForms Pro plan this site runs: 'free', 'starter', 'pro' or 'business'.
	 *
	 * Read from the Pro build itself, which is what decides the features a site
	 * has; the licence does not. Builds before Pro 2.13.1 shipped a loader class
	 * per tier; from 2.13.1 there is one build, SureForms Business, so the product
	 * name it defines (SRFM_PRO_PRODUCT) is the signal (see tier_from_product()).
	 * Detected once per request, as checking a class loads it, so call it on
	 * `init` or later.
	 *
	 * @since 2.13.0
	 * @since 2.13.1 Reads SRFM_PRO_PRODUCT when the tier loader classes are absent.
	 * @return string
	 */
	public static function get_pro_tier() {
		static $detected = null;

		if ( null === $detected ) {
			if ( ! self::has_pro() ) {
				$detected = 'free';
			} elseif ( class_exists( 'SRFM_Pro\Inc\Business\Init' ) ) {
				$detected = 'business';
			} elseif ( class_exists( 'SRFM_Pro\Inc\Pro\Init' ) ) {
				$detected = 'pro';
			} else {
				$detected = self::tier_from_product( defined( 'SRFM_PRO_PRODUCT' ) ? constant( 'SRFM_PRO_PRODUCT' ) : '' );
			}
		}

		/**
		 * Filters the SureForms Pro plan tier. Applied on every call, after the
		 * detection is cached, so tests and custom builds can change it.
		 *
		 * @since 2.13.0
		 * @param string $tier 'free', 'starter', 'pro' or 'business'.
		 */
		$tier = self::get_string_value( apply_filters( 'srfm_pro_tier', $detected ) );

		return 0 === self::tier_rank( $tier ) ? 'free' : $tier;
	}

	/**
	 * The plan tier a Pro build's product name stands for.
	 *
	 * Each build defines SRFM_PRO_PRODUCT as its product name: 'SureForms Starter',
	 * 'SureForms Pro' or 'SureForms Business'. Any other value is read as
	 * 'starter', the lowest paid tier, so an unknown build unlocks nothing extra.
	 *
	 * @param mixed $product Value of SRFM_PRO_PRODUCT.
	 * @since 2.13.1
	 * @return string 'starter', 'pro' or 'business'.
	 */
	public static function tier_from_product( $product ) {
		$tiers = [
			'SureForms Starter'  => 'starter',
			'SureForms Pro'      => 'pro',
			'SureForms Business' => 'business',
		];
		return is_string( $product ) && isset( $tiers[ $product ] ) ? $tiers[ $product ] : 'starter';
	}

	/**
	 * Rank of a plan tier, for comparing tiers. Unknown tiers rank as 'free'.
	 *
	 * @param string $tier 'free', 'starter', 'pro' or 'business'.
	 * @since 2.13.0
	 * @return int 0 to 3.
	 */
	public static function tier_rank( $tier ) {
		$ranks = [
			'free'     => 0,
			'starter'  => 1,
			'pro'      => 2,
			'business' => 3,
		];
		return is_string( $tier ) && isset( $ranks[ $tier ] ) ? $ranks[ $tier ] : 0;
	}

	/**
	 * Whether this site's plan includes a tier.
	 *
	 * @param string $required 'free', 'starter', 'pro' or 'business'.
	 * @since 2.13.0
	 * @return bool
	 */
	public static function has_tier( $required ) {
		return self::tier_rank( self::get_pro_tier() ) >= self::tier_rank( $required );
	}

	/**
	 * Whether SureForms promotional content should be hidden.
	 *
	 * Covers review requests, cross-sell banners and announcements. The free
	 * plugin never hides them on its own; SureForms Pro's Distraction Free mode
	 * turns this on through the filter.
	 *
	 * @since 2.12.8
	 * @return bool
	 */
	public static function hide_promotions() {
		/**
		 * Filter whether SureForms hides its promotional content in wp-admin.
		 *
		 * @since 2.12.8
		 *
		 * @param bool $hide Default false.
		 */
		return (bool) apply_filters( 'srfm_hide_promotions', false );
	}

	/**
	 * Verifies the request by checking the nonce and user capabilities.
	 *
	 * @param string $request_type The type of request, either 'rest' or 'ajax'.
	 * @param string $nonce_action The action name for the nonce.
	 * @param string $nonce_name   The name of the nonce field.
	 * @param string $capability   The capability required to perform the action. Default is 'manage_options'.
	 *
	 * @since 1.10.0
	 * @return void
	 */
	public static function verify_nonce_and_capabilities( $request_type, $nonce_action, $nonce_name, $capability = 'manage_options' ) {

		if ( ! is_string( $nonce_action ) || ! is_string( $nonce_name ) || empty( $nonce_action ) || empty( $nonce_name ) ) {
			wp_send_json_error(
				[ 'message' => __( 'Invalid nonce action or name.', 'sureforms' ) ],
				400
			);
		}

		// Verify nonce for security.
		if ( 'rest' === $request_type ) {
			// For REST API requests, use the WP_REST_Request object to verify the nonce.
			if ( ! wp_verify_nonce( $nonce_action, $nonce_name ) ) {
				wp_send_json_error(
					[ 'message' => __( 'Invalid security token.', 'sureforms' ) ],
					403
				);
			}
		} elseif ( 'ajax' === $request_type ) {
			// For non-REST requests, use the standard nonce verification.
			if ( ! check_ajax_referer( $nonce_action, $nonce_name, false ) ) {
				wp_send_json_error(
					[ 'message' => __( 'Invalid security token.', 'sureforms' ) ],
					403
				);
			}
		} else {
			// If the request type is not recognized, return an error.
			wp_send_json_error(
				[ 'message' => __( 'Invalid request type.', 'sureforms' ) ],
				400
			);
		}

		// Check user capabilities.
		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error(
				[ 'message' => esc_html__( 'You do not have permission to perform this action.', 'sureforms' ) ],
				403
			);
		}
	}

	/**
	 * Get the block name from a field name by extracting the first two parts.
	 *
	 * @param string $field_name The full field name (e.g., 'srfm-text-lbl-123').
	 *
	 * @since 1.11.0
	 * @return string The block name (e.g., 'srfm-text').
	 */
	public static function get_block_name_from_field( $field_name ) {
		return implode( '-', array_slice( explode( '-', explode( '-lbl-', $field_name )[0] ), 0, 2 ) );
	}

	/**
	 * The active caching plugin, if there is one.
	 *
	 * Caching matters to SureForms because a cached page serves the same HTML to
	 * everyone: the submission token is embedded at render time, and an
	 * aggressively cached or JS-combining setup can serve a stale token or reorder
	 * the scripts a form depends on. This is what surfaces that to the site owner
	 * before it turns into "my form stopped working".
	 *
	 * @since 2.12.6
	 * @return string Human-readable plugin name, or '' when none is active.
	 */
	public static function get_active_caching_plugin() {
		$entry = self::get_active_caching_plugin_entry();

		return null === $entry ? '' : $entry[0];
	}

	/**
	 * Setup guide for the active caching plugin.
	 *
	 * Six of the recognised plugins have a guide of their own; the rest, and any
	 * site with none detected, get the general one. Sending someone to a page that
	 * names the plugin they actually run is the difference between advice they can
	 * follow and advice they have to translate.
	 *
	 * Falls back to the general guide rather than returning nothing, so the notice
	 * always has somewhere to send them.
	 *
	 * @since 2.12.7
	 * @param string $medium Placement the link is rendered in, used as utm_medium.
	 *                       Two surfaces show this guide -- the dashboard notice and
	 *                       the onboarding step -- and a shared value would make the
	 *                       two indistinguishable in reporting, which is the whole
	 *                       point of the attribution.
	 * @return string Absolute documentation URL.
	 */
	public static function get_caching_plugin_doc_url( $medium = 'form_checks_notice' ) {
		$entry = self::get_active_caching_plugin_entry();
		$slug  = null === $entry || '' === $entry[1] ? 'how-to-set-up-sureforms-with-caching-plugins' : $entry[1];

		// Through the central builder rather than hardcoding the domain, so the
		// link carries the same UTM attribution as every other doc link and a
		// domain change is one edit. utm_content is the slug, so the caller can be
		// told which guide people actually open.
		return self::get_sureforms_website_url(
			'docs/' . $slug . '/',
			[
				'utm_medium'  => self::get_string_value( $medium ),
				'utm_content' => $slug,
			]
		);
	}

	/**
	 * Check whether anything beyond PHP's own mail() carries wp_mail().
	 *
	 * @since 1.9.1
	 * @since 2.12.9 Delegates to Email_Delivery\Mailer, which also recognises a
	 *              redefined wp_mail() and no longer counts the Newsletter plugin.
	 * @return bool True if a mail plugin or wp_mail() override is active.
	 */
	public static function is_any_smtp_plugin_active() {
		return Mailer::has_mailer();
	}

	/**
	 * Apply a filter and return the filtered value only if it's a non-empty array.
	 * Otherwise, return the default array.
	 *
	 * @param string $filter_name The name of the filter to apply.
	 * @param mixed  $default     The default array to return if the filtered result is invalid.
	 * @param mixed  ...$args     Additional arguments to pass to the filter.
	 *
	 * @return array The filtered array if valid, otherwise the default.
	 */
	public static function apply_filters_as_array( $filter_name, $default, ...$args ) {
		// Ensure $default is an array.
		if ( ! is_array( $default ) ) {
			$default = [];
		}

		// Validate the filter name.
		if ( ! is_string( $filter_name ) || empty( $filter_name ) ) {
			return $default;
		}

		// Apply the filter with additional arguments.
		$filtered = apply_filters( $filter_name, $default, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Generic dynamic-filter dispatcher; the caller supplies the (already prefixed) hook name.

		// Return filtered result if it's a non-empty array.
		return is_array( $filtered ) && ! empty( $filtered ) ? $filtered : $default;
	}

	/**
	 * Get forms with entry counts for a specific time period.
	 *
	 * @param int  $timestamp The timestamp to get entries after.
	 * @param int  $limit     Maximum number of forms to return (0 for all).
	 * @param bool $sort      Whether to sort by entry count descending.
	 * @return array Array of form data with entry counts.
	 * @since 1.9.1
	 */
	public static function get_forms_with_entry_counts( $timestamp, $limit = 0, $sort = true ) {
		// Get all published forms with post objects for bulk title access.
		$args = [
			'post_type'              => SRFM_FORMS_POST_TYPE,
			'posts_per_page'         => -1,
			'post_status'            => 'publish',
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		];

		$query = new \WP_Query( $args );

		if ( ! $query->have_posts() ) {
			return [];
		}

		$all_forms = [];

		// Process posts directly from the query results without touching global $post.
		foreach ( $query->posts as $form ) {
			// Ensure we have a valid post object.
			if ( ! $form instanceof \WP_Post ) {
				continue;
			}

			$form_id = (int) $form->ID;
			if ( $form_id <= 0 ) {
				continue;
			}

			// Get entries count after the timestamp for this specific form.
			$entry_count = Entries::get_entries_count_after( $timestamp, $form_id );

			// Get form title directly from post object, use "Blank Form" if empty.
			$form_title = $form->post_title;
			if ( empty( trim( self::get_string_value( $form_title ) ) ) ) {
				$form_title = __( 'Blank Form', 'sureforms' );
			}

			$all_forms[] = [
				'form_id' => $form_id,
				'title'   => $form_title,
				'count'   => $entry_count,
			];
		}

		// Sort by count descending, then by form_id descending for consistency.
		if ( $sort ) {
			usort(
				$all_forms,
				static function( $a, $b ) {
					if ( $a['count'] === $b['count'] ) {
						return $b['form_id'] - $a['form_id'];
					}
					return $b['count'] - $a['count'];
				}
			);
		}

		// Return limited results if specified.
		if ( $limit > 0 ) {
			return array_slice( $all_forms, 0, $limit );
		}

		return $all_forms;
	}

	/**
	 * Check if the given form ID is valid SureForms form ID.
	 * A valid form ID is a numeric value that corresponds to an existing SureForms form in the database.
	 *
	 * @since 1.9.1
	 *
	 * @param int|string|mixed $form_id The form ID to validate.
	 * @return bool True if the form ID is valid, false otherwise.
	 */
	public static function is_valid_form( $form_id ) {

		// Check for a valid form ID.
		if ( empty( $form_id ) || ! is_numeric( $form_id ) ) {
			return false;
		}

		// Check if the form ID exists in the database.
		$form = get_post( self::get_integer_value( $form_id ) );

		// If the form does not exist or is not of the correct post type, return false.
		if ( ! $form || ! is_a( $form, 'WP_Post' ) || SRFM_FORMS_POST_TYPE !== $form->post_type ) {
			return false;
		}

		return true;
	}

	/**
	 * Get the timestamp from a string.
	 *
	 * This function uses WordPress's configured timezone (from Settings → General → Timezone)
	 * to ensure consistent behavior regardless of the server's timezone settings.
	 *
	 * @param string $date The date in YYYY-MM-DD format (e.g., '2026-01-10').
	 * @param string $hours The hours in 12-hour format (e.g., '12', '01'-'12').
	 * @param string $minutes The minutes (e.g., '00', '00'-'59').
	 * @param string $meridiem The meridiem (e.g., 'AM' or 'PM').
	 *
	 * @since 1.10.1
	 * @return int|false The timestamp if successful, false otherwise.
	 */
	public static function get_timestamp_from_string( $date, $hours = '12', $minutes = '00', $meridiem = 'AM' ) {

		if ( empty( $date ) || ! is_string( $date ) ) {
			return false; // Invalid input.
		}

		// Ensure the date is in a valid format of YYYY-MM-DD.
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false; // Invalid date format.
		}

		$time_string = $date . ' ' . $hours . ':' . $minutes . ' ' . $meridiem;

		// Convert to timestamp using WordPress timezone.
		// This ensures the date/time is interpreted in the site's configured timezone,
		// not the server's timezone or PHP's default timezone.
		try {
			$datetime = date_create( $time_string, wp_timezone() );

			if ( false === $datetime ) {
				return false;
			}

			$timestamp = $datetime->getTimestamp();

			if ( is_int( $timestamp ) && $timestamp > 0 ) {
				return $timestamp;
			}
		} catch ( \Exception $e ) {
			// If timezone conversion fails, return false.
			return false;
		}

		// If conversion fails, return false.
		return false;
	}

	/**
	 * Generate a unique ID for the saved form.
	 * Also ensures that the generated ID does not already exist in the database table.
	 *
	 * @param class-string $class  The class name where the get method is defined to check for existing IDs.
	 * @param int<1, max>  $length The length of the random bytes to generate. Default is 8.
	 * @return string
	 * @since 2.2.0
	 */
	public static function generate_unique_id( $class, $length = 8 ) {
		// Ensure length is at least 1.
		$length = max( 1, $length );

		do {
			$id = bin2hex( random_bytes( $length ) );
		} while ( is_callable( [ $class, 'get' ] ) && call_user_func( [ $class, 'get' ], $id ) );
		return $id;
	}

	/**
	 * Log error messages to the error log.
	 *
	 * This function checks if error_log function exists, validates the message,
	 * and logs it with the print_r second argument set to true.
	 *
	 * Logging is disabled by default. To enable logging, add this to wp-config.php:
	 * define( 'SRFM_LOG', true );
	 *
	 * @param mixed  $message The error message to log. Can be string or any type.
	 * @param string $prefix Optional prefix to add before the message. Default: 'Log :'.
	 *
	 * @since 2.0.0
	 * @return void
	 */
	public static function srfm_log( $message, $prefix = 'Log :' ) {
		// Check if logging is enabled via SRFM_LOG constant.
		if ( ! defined( 'SRFM_LOG' ) ) {
			return;
		}
		unset( $message, $prefix );
	}

	/**
	 * Encodes data to base64 after JSON encoding with validation.
	 *
	 * This function checks if the data is non-empty and valid for JSON encoding.
	 * If data is not valid, returns an empty string.
	 * Otherwise, it attempts to JSON encode and then base64 encode the result.
	 *
	 * @param mixed $data The data to JSON encode and then base64 encode.
	 * @return string The base64-encoded JSON string, or empty string on failure.
	 */
	public static function srfm_base64_json_encode( $data ) {
		if ( empty( $data ) || ! is_array( $data ) ) {
			return '';
		}

		$json = wp_json_encode( $data );
		if ( false === $json || '' === $json ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return base64_encode( $json );
	}

	/**
	 * Get the visitor's IP address.
	 *
	 * Single IP-resolution implementation for the plugin. Headers listed through
	 * `srfm_trusted_proxy_headers` are read first, for any connection. Otherwise the
	 * client address is the connection's REMOTE_ADDR unless the connection comes from a
	 * proxy (see get_proxied_client_ip()). A forwarded value resolves to its right-most
	 * address that is not a proxy hop (see get_forwarded_client_ip()), so entries a
	 * client prepends are never chosen over the address the proxy appended.
	 *
	 * Mirrored in SureForms Pro's form restrictions; change both together.
	 *
	 * @since 2.8.0
	 * @since 2.14.7 Forwarded headers are read only from proxy connections or when opted in via `srfm_trusted_proxy_headers`.
	 * @return string Validated IP address, or empty string if unavailable.
	 */
	public static function get_visitor_ip() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by FILTER_VALIDATE_IP in normalize_ip().
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? self::normalize_ip( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the $_SERVER keys of request headers set by a trusted reverse proxy or
		 * CDN, e.g. [ 'HTTP_X_FORWARDED_FOR' ] behind CloudFront. Listed headers are read first, in
		 * order, whatever address the request comes from. Not needed for Cloudflare, a
		 * proxy on a private/loopback address, or a proxy listed by srfm_trusted_proxies:
		 * their headers are read automatically. List only headers the proxy always sets or
		 * appends to. Shared with SureForms Pro,
		 * whose form restrictions also read a listed CDN country header such as
		 * 'HTTP_CLOUDFRONT_VIEWER_COUNTRY'.
		 *
		 * @since 2.14.7
		 *
		 * @param array<int,string> $headers $_SERVER keys. Default empty.
		 */
		$headers = apply_filters( 'srfm_trusted_proxy_headers', [] );
		$headers = is_array( $headers ) ? array_filter( $headers, 'is_string' ) : [];

		$ip = '';
		foreach ( $headers as $header ) {
			$ip = self::get_forwarded_client_ip( self::get_server_header( $header ) );
			if ( '' !== $ip ) {
				break;
			}
		}

		if ( '' === $ip && '' !== $remote ) {
			$ip = self::get_proxied_client_ip( $remote );
		}

		if ( '' === $ip ) {
			$ip = $remote;
		}

		if ( '' === $ip ) {
			return '';
		}

		/**
		 * Filters the detected visitor IP address.
		 *
		 * @since 2.8.0
		 *
		 * @param string $ip Validated IP address.
		 */
		return apply_filters( 'srfm_visitor_ip', $ip );
	}

	/**
	 * Whether the visitor's country may be looked up off-site and remembered in the browser.
	 *
	 * Follows the WP Consent API's answer for the 'preferences' category. That answer is
	 * also true in opt-out regions before a choice is made, and when no consent banner
	 * plugin is active. Without the WP Consent API there is nothing to ask, so it is true.
	 *
	 * @since 2.14.6
	 * @return bool
	 */
	public static function has_geo_consent() {
		return ! function_exists( 'wp_has_consent' ) || wp_has_consent( 'preferences', SRFM_BASENAME );
	}

	/**
	 * Detect the visitor's 2-letter country code via server-side IP geolocation.
	 *
	 * Prefers a CDN/server-provided country header (Cloudflare, CloudFront, mod_geoip)
	 * when present — free, instant and cache-safe. Otherwise calls the SureForms geo
	 * API (api.sureforms.com/geo) once per visitor IP and caches the result in a transient for 24 hours so subsequent
	 * lookups for the same IP resolve instantly. Failures are cached for a short TTL
	 * (see get_geo_failure_ttl()) to avoid retry storms while still self-healing, and
	 * a site-wide hourly cap (filterable via `srfm_geo_api_hourly_cap`, default 40)
	 * bounds outbound calls. Private/reserved IPs are rejected up front. When the WP
	 * Consent API is active, the API call is made only with 'preferences' consent.
	 *
	 * Intended to be called per-visitor (e.g. via the geo-country REST route) so
	 * the result is correct on full-page-cached sites instead of being baked into
	 * the cached HTML.
	 *
	 * Local testing: private/loopback IPs (e.g. 127.0.0.1) cannot be geolocated, so
	 * inject a public IP via the `srfm_visitor_ip` filter to exercise detection:
	 *
	 *     add_filter( 'srfm_visitor_ip', static fn() => '8.8.8.8' ); // US; try 1.1.1.1 etc.
	 *
	 * @param string $fallback Country code returned when detection is unavailable.
	 * @since 2.11.1
	 * @since 2.14.6 Skips the geo API call without WP Consent API 'preferences' consent.
	 * @return string Lowercase 2-letter country code.
	 */
	public static function get_geo_country( $fallback = 'us' ) {
		// Prefer a CDN/server-provided country header — free, instant, per-visitor
		// and cache-safe. It is independent of the connecting IP (it still resolves
		// when the visitor IP is private/loopback, e.g. local dev or behind a
		// proxy), so it must be checked before the IP-based path below.
		$cdn_country = self::get_cdn_country();
		if ( '' !== $cdn_country ) {
			return $cdn_country;
		}

		$ip = self::get_visitor_ip();
		if ( empty( $ip ) ) {
			return $fallback;
		}

		// Reject private/reserved IPs: the geo API cannot geolocate them, and accepting
		// them would let spoofed X-Forwarded-For headers flood the transient cache.
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return $fallback;
		}

		// Versioned key (v2) so stale failure transients written by older code
		// (which used the byte-identical 'srfm_geo_' key and a 1h TTL) don't shadow
		// the current CDN/fallback logic for the failure-TTL window after an upgrade.
		$cache_key = 'srfm_geo_v2_' . md5( $ip );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		// The lookup sends the visitor's IP off-site, so it needs consent.
		if ( ! self::has_geo_consent() ) {
			return $fallback;
		}

		// Site-wide hourly cap on outbound geo API calls; the counter rolls over
		// every hour (key includes YmdH) so it never needs an explicit reset.
		$quota_key = 'srfm_geo_quota_' . gmdate( 'YmdH' );
		$quota_cap = self::get_integer_value( apply_filters( 'srfm_geo_api_hourly_cap', 40 ) );
		$count     = self::get_integer_value( get_transient( $quota_key ) );
		if ( $count >= $quota_cap ) {
			self::srfm_log( $quota_cap, 'SRFM geo lookup skipped (hourly cap reached):' );
			// Do NOT cache a per-IP transient here: the hourly counter already
			// blocks outbound calls, and writing per IP is the one path not bounded
			// by the cap — it would let spoofed X-Forwarded-For headers churn
			// wp_options / the object cache under sustained traffic.
			return $fallback;
		}
		set_transient( $quota_key, $count + 1, HOUR_IN_SECONDS );

		// Pass the visitor's IP explicitly — the request originates from the server,
		// so without it the API would return the host's country.
		$url = 'https://api.sureforms.com/geo/?ip=' . rawurlencode( $ip );

		$response = wp_remote_get(
			$url,
			[
				'timeout'    => 3,
				'user-agent' => 'SureForms/' . SRFM_VER . ' (+https://sureforms.com)',
			]
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			$detail = is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response );
			self::srfm_log( $detail, 'SRFM geo lookup failed (transport):' );
			set_transient( $cache_key, $fallback, self::get_geo_failure_ttl() );
			return $fallback;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || empty( $body['country'] ) || ! is_string( $body['country'] ) ) {
			self::srfm_log( wp_remote_retrieve_response_code( $response ), 'SRFM geo lookup failed (no country):' );
			set_transient( $cache_key, $fallback, self::get_geo_failure_ttl() );
			return $fallback;
		}

		$country = strtolower( $body['country'] );

		// Validate the external API response is a valid 2-letter country code.
		if ( ! preg_match( '/^[a-z]{2}$/', $country ) ) {
			self::srfm_log( $country, 'SRFM geo lookup failed (invalid country code):' );
			set_transient( $cache_key, $fallback, self::get_geo_failure_ttl() );
			return $fallback;
		}

		set_transient( $cache_key, $country, DAY_IN_SECONDS );

		return $country;
	}

	/**
	 * Record one hit against a rate-limit bucket and return the bucket's count.
	 *
	 * The single counter behind the public rate limits (Form_Submit::is_rate_limited(),
	 * Form_Views::is_rate_limited()). Callers compare the result to their own ceiling.
	 *
	 * Window: fixed, one minute from the bucket's first hit. Later hits never extend it.
	 *
	 * Concurrency: with a persistent object cache, wp_cache_add() + wp_cache_incr() make
	 * the increment atomic. Without one the count lives in a transient, and the
	 * read-increment-write is serialized per bucket on a MySQL advisory lock taken with
	 * a zero timeout; a request that finds the lock held is answered as over the limit
	 * and is not counted. Only a host whose database lacks GET_LOCK() falls back to an
	 * unserialized read-increment-write.
	 *
	 * Failure: a cache increment error returns PHP_INT_MAX, so an unavailable backend
	 * denies rather than admits.
	 *
	 * @param string $prefix Bucket namespace, unique per endpoint. Also the cache group.
	 * @param string $key    Bucket key within the namespace (e.g. IP and form id).
	 * @since 2.14.3
	 * @return int The bucket's count after this hit, or PHP_INT_MAX when the hit is denied.
	 */
	public static function hit_rate_counter( $prefix, $key ) {
		$hash = md5( $key );

		if ( wp_using_ext_object_cache() ) {
			// add() only succeeds for the first caller, so exactly one request opens the
			// window and every other one increments atomically.
			wp_cache_add( $hash, 0, $prefix, MINUTE_IN_SECONDS );

			$count = wp_cache_incr( $hash, 1, $prefix );

			// false = backend error, or the key was evicted between add() and incr().
			return false === $count ? PHP_INT_MAX : self::get_integer_value( $count );
		}

		global $wpdb;

		$transient_key = $prefix . $hash;
		$lock          = substr( $transient_key, 0, 64 );
		$locked        = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory lock; nothing to cache.

		// '0' = another request holds this bucket right now. NULL or anything else means
		// the database does not support GET_LOCK(); continue without the lock rather
		// than deny every request on such a host.
		if ( '0' === (string) $locked ) {
			return PHP_INT_MAX;
		}

		try {
			$count = self::get_integer_value( get_transient( $transient_key ) ) + 1;
			$ttl   = MINUTE_IN_SECONDS;

			if ( $count > 1 ) {
				$remaining = self::get_integer_value( get_option( '_transient_timeout_' . $transient_key, 0 ) ) - time();
				$ttl       = max( 1, $remaining );
			}

			set_transient( $transient_key, $count, $ttl );
		} finally {
			if ( '1' === (string) $locked ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releasing the advisory lock; nothing to cache.
			}
		}

		return $count;
	}

	/**
	 * Read a hit_rate_counter() bucket's current count without writing anything.
	 *
	 * Reads the storage hit_rate_counter() writes for the same $prefix and $key.
	 * Absent or expired reads as 0.
	 *
	 * @param string $prefix Bucket namespace, as passed to hit_rate_counter().
	 * @param string $key    Bucket key, as passed to hit_rate_counter().
	 * @since 2.14.3
	 * @return int The bucket's current count.
	 */
	public static function peek_rate_counter( $prefix, $key ) {
		$hash = md5( $key );

		if ( wp_using_ext_object_cache() ) {
			return self::get_integer_value( wp_cache_get( $hash, $prefix ) );
		}

		return self::get_integer_value( get_transient( $prefix . $hash ) );
	}

	/**
	 * Resolve the client address from a forwarded header value.
	 *
	 * Entries are read right to left, skipping proxy hops (see is_proxy_hop()); the
	 * first other address is the client. A value made only of hops resolves to its
	 * left-most private/reserved address, or to an empty string when it has none. An
	 * invalid entry reached before the client resolves to an empty string.
	 *
	 * @param string $value Raw header value, e.g. "203.0.113.7, 10.0.0.2".
	 * @since 2.14.7
	 * @return string Validated IP address, or empty string.
	 */
	private static function get_forwarded_client_ip( $value ) {
		$internal = '';

		foreach ( array_reverse( explode( ',', $value ) ) as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}

			$ip = self::normalize_ip( $entry );
			if ( '' === $ip ) {
				return '';
			}
			if ( ! self::is_proxy_hop( $ip ) ) {
				return $ip;
			}
			if ( ! self::is_public_ip( $ip ) ) {
				$internal = $ip;
			}
		}

		return $internal;
	}

	/**
	 * Validate an IP address and unwrap an IPv4-mapped IPv6 address (::ffff:a.b.c.d)
	 * to its IPv4 form, so range checks see one representation.
	 *
	 * @param mixed $ip Candidate address.
	 * @since 2.14.7
	 * @return string Validated IP address, or empty string.
	 */
	private static function normalize_ip( $ip ) {
		$ip = is_string( $ip ) ? filter_var( trim( $ip ), FILTER_VALIDATE_IP ) : false;
		if ( ! is_string( $ip ) ) {
			return '';
		}

		$packed = inet_pton( $ip );
		if ( is_string( $packed ) && 16 === strlen( $packed ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
			return (string) inet_ntop( substr( $packed, 12 ) );
		}

		return $ip;
	}

	/**
	 * Resolve the client of a connection that comes from a proxy.
	 *
	 * - A Cloudflare edge: CF-Connecting-IP as sent, whatever address it holds, since
	 *   Cloudflare overwrites it. Nothing else, so without it the edge is the client.
	 * - A private/reserved address, or one listed by srfm_trusted_proxies: the address
	 *   X-Forwarded-For resolves to. When that is a Cloudflare edge, CF-Connecting-IP
	 *   names the client instead; without it, the edge is the client. When
	 *   X-Forwarded-For resolves to nothing, X-Real-IP is read.
	 * - Any other connection is not a proxy: an empty string.
	 *
	 * A proxy that sets only X-Real-IP (and does not add to X-Forwarded-For) should have
	 * HTTP_X_REAL_IP listed in srfm_trusted_proxy_headers, which is read first.
	 *
	 * @param string $remote REMOTE_ADDR from normalize_ip().
	 * @since 2.14.7
	 * @return string Validated IP address, or empty string.
	 */
	private static function get_proxied_client_ip( $remote ) {
		if ( self::is_cloudflare_ip( $remote ) ) {
			return self::normalize_ip( self::get_server_header( 'HTTP_CF_CONNECTING_IP' ) );
		}

		if ( ! self::is_proxy_hop( $remote ) ) {
			return '';
		}

		$hop = self::get_forwarded_client_ip( self::get_server_header( 'HTTP_X_FORWARDED_FOR' ) );
		if ( '' !== $hop && self::is_cloudflare_ip( $hop ) ) {
			$client = self::normalize_ip( self::get_server_header( 'HTTP_CF_CONNECTING_IP' ) );
			return '' !== $client ? $client : $hop;
		}

		return '' !== $hop ? $hop : self::get_forwarded_client_ip( self::get_server_header( 'HTTP_X_REAL_IP' ) );
	}

	/**
	 * Read a request header from $_SERVER as an unslashed string.
	 *
	 * @param string $key $_SERVER key, e.g. 'HTTP_X_FORWARDED_FOR'.
	 * @since 2.14.7
	 * @return string Raw value, or empty string when absent or not a string.
	 */
	private static function get_server_header( $key ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Callers validate with normalize_ip().
		return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ? wp_unslash( $_SERVER[ $key ] ) : '';
	}

	/**
	 * Whether a validated address is public (neither private nor reserved).
	 *
	 * @param string $ip Address from normalize_ip().
	 * @since 2.14.7
	 * @return bool
	 */
	private static function is_public_ip( $ip ) {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Whether a validated address belongs to a proxy rather than a visitor: private,
	 * reserved (loopback, link-local) or listed by srfm_trusted_proxies.
	 *
	 * @param string $ip Address from normalize_ip().
	 * @since 2.14.7
	 * @return bool
	 */
	private static function is_proxy_hop( $ip ) {
		if ( ! self::is_public_ip( $ip ) ) {
			return true;
		}

		/**
		 * Filters the addresses of the site's own proxies and CDN edges, as IPs or CIDR
		 * ranges, e.g. CloudFront's published ranges in front of a load balancer.
		 * A connection from a listed address has its X-Forwarded-For read, and listed
		 * addresses in X-Forwarded-For are skipped as proxy hops. Shared with SureForms
		 * Pro's form restrictions. Private, loopback and Cloudflare addresses need no entry.
		 *
		 * @since 2.14.7
		 *
		 * @param array<int,string> $ranges IPs or CIDR ranges. Default empty.
		 */
		$ranges = apply_filters( 'srfm_trusted_proxies', [] );

		return is_array( $ranges ) && self::ip_in_ranges( $ip, $ranges );
	}

	/**
	 * Whether a validated address is in Cloudflare's published edge ranges
	 * (https://www.cloudflare.com/ips/, checked 2026-12-10).
	 *
	 * @param string $ip Address from normalize_ip().
	 * @since 2.14.7
	 * @return bool
	 */
	private static function is_cloudflare_ip( $ip ) {
		$ranges = [
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		];

		return self::ip_in_ranges( $ip, $ranges );
	}

	/**
	 * Whether a validated address falls in any of the given IPs or CIDR ranges.
	 * Entries that are not a valid IP or range are ignored.
	 *
	 * @param string                  $ip     Address from normalize_ip().
	 * @param array<int|string,mixed> $ranges IPs or CIDR ranges, e.g. '104.16.0.0/13'.
	 * @since 2.14.7
	 * @return bool
	 */
	private static function ip_in_ranges( $ip, $ranges ) {
		$packed = inet_pton( $ip );
		if ( ! is_string( $packed ) ) {
			return false;
		}

		foreach ( $ranges as $range ) {
			if ( ! is_string( $range ) ) {
				continue;
			}
			$parts  = explode( '/', trim( $range ), 2 );
			$subnet = filter_var( $parts[0], FILTER_VALIDATE_IP ) ? inet_pton( $parts[0] ) : false;
			if ( ! is_string( $subnet ) || strlen( $subnet ) !== strlen( $packed ) ) {
				continue;
			}
			$bits = isset( $parts[1] ) ? filter_var(
				$parts[1],
				FILTER_VALIDATE_INT,
				[
					'options' => [
						'min_range' => 0,
						'max_range' => strlen( $packed ) * 8,
					],
				]
			) : strlen( $packed ) * 8;
			if ( ! is_int( $bits ) ) {
				continue;
			}
			$bytes = intdiv( $bits, 8 );
			$mask  = 0xFF << 8 - $bits % 8 & 0xFF;
			if ( substr( $packed, 0, $bytes ) === substr( $subnet, 0, $bytes ) && ( 0 === $mask || ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $subnet[ $bytes ] ) & $mask ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Read a visitor country code from a CDN / server geo header, if present.
	 *
	 * Many hosts sit behind Cloudflare, CloudFront or a geo-aware web server that
	 * injects the visitor's country as a request header. This is free, instant,
	 * per-visitor and works on full-page-cached sites, so we prefer it over an
	 * outbound API call. Returns '' when no usable header is present.
	 *
	 * NOTE: these headers are client-spoofable when the site is NOT actually behind
	 * the named CDN/proxy. The value is used only as a phone-field UI default (the
	 * pre-selected flag), never for access control, so spoofing has no security
	 * impact here — at worst a visitor sees a different default country.
	 *
	 * @since 2.11.1
	 * @return string Lowercase 2-letter country code, or '' when unavailable.
	 */
	private static function get_cdn_country() {
		$headers = [
			'HTTP_CF_IPCOUNTRY',              // Cloudflare.
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY', // AWS CloudFront.
			'GEOIP_COUNTRY_CODE',             // Apache/Nginx mod_geoip / MaxMind.
			'HTTP_X_GEO_COUNTRY',             // Some CDNs / reverse proxies.
			'HTTP_X_COUNTRY_CODE',            // Some CDNs.
		];

		foreach ( $headers as $header ) {
			if ( empty( $_SERVER[ $header ] ) ) {
				continue;
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by the regex below.
			$code = strtolower( trim( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) ) );

			// Cloudflare sends 'xx' for unknown and 't1' for Tor; reject non-ISO values.
			if ( preg_match( '/^[a-z]{2}$/', $code ) && 'xx' !== $code && 't1' !== $code ) {
				return $code;
			}
		}

		/**
		 * Filters the CDN-derived visitor country code, before the geo API fallback.
		 *
		 * Lets sites short-circuit detection with a server-side country code (e.g.
		 * from a custom header) without any outbound API call.
		 *
		 * @since 2.11.1
		 *
		 * @param string $code Lowercase 2-letter country code, or '' if none found.
		 */
		return apply_filters( 'srfm_cdn_country', '' );
	}

	/**
	 * TTL (in seconds) for caching a failed geo lookup.
	 *
	 * Short by default so a transient blip (rate-limit, timeout) self-heals on the
	 * next visit instead of pinning the fallback country for a full hour, while
	 * still preventing per-request retry storms. Filterable via `srfm_geo_failure_ttl`.
	 *
	 * @since 2.11.1
	 * @return int
	 */
	private static function get_geo_failure_ttl() {
		return self::get_integer_value( apply_filters( 'srfm_geo_failure_ttl', 5 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Caching plugins SureForms recognises, and the guide for each.
	 *
	 * `path => [ display name, doc slug ]`. An empty slug means there is no
	 * plugin-specific guide and the general one applies. Name and slug live in one
	 * array on purpose: keyed separately they drift, and a doc link that silently
	 * degrades to the generic page is the kind of regression nobody reports.
	 *
	 * Order is precedence: the first active plugin in this list wins. The six with
	 * their own guide are listed first on purpose, so a site running two caching
	 * plugins is pointed at the specific guide rather than whichever plugin the
	 * old alphabetical order happened to reach first. That flips the winner on a
	 * few pairs -- WP Fastest Cache over WP Super Cache, SiteGround Optimizer and
	 * Autoptimize over their partners -- and in each case the new winner is the
	 * one that has something to say. Reordering this array changes which guide a
	 * two-plugin site sees.
	 *
	 * @since 2.12.7
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function get_known_caching_plugins() {
		return [
			'litespeed-cache/litespeed-cache.php'        => [ 'LiteSpeed Cache', 'how-to-set-up-sureforms-with-litespeed-cache' ],
			'wp-rocket/wp-rocket.php'                    => [ 'WP Rocket', 'how-to-set-up-sureforms-with-wp-rocket' ],
			'w3-total-cache/w3-total-cache.php'          => [ 'W3 Total Cache', 'how-to-set-up-sureforms-with-w3-total-cache' ],
			'wp-fastest-cache/wpFastestCache.php'        => [ 'WP Fastest Cache', 'how-to-set-up-sureforms-with-wp-fastest-cache' ],
			'sg-cachepress/sg-cachepress.php'            => [ 'SiteGround Optimizer', 'how-to-set-up-sureforms-with-siteground-optimizer' ],
			'autoptimize/autoptimize.php'                => [ 'Autoptimize', 'how-to-set-up-sureforms-with-autoptimize' ],
			'wp-super-cache/wp-cache.php'                => [ 'WP Super Cache', '' ],
			'wp-optimize/wp-optimize.php'                => [ 'WP-Optimize', '' ],
			'cache-enabler/cache-enabler.php'            => [ 'Cache Enabler', '' ],
			'comet-cache/comet-cache.php'                => [ 'Comet Cache', '' ],
			'hummingbird-performance/wp-hummingbird.php' => [ 'Hummingbird', '' ],
			'breeze/breeze.php'                          => [ 'Breeze', '' ],
			'nitropack/main.php'                         => [ 'NitroPack', '' ],
			'swift-performance-lite/performance.php'     => [ 'Swift Performance Lite', '' ],
			'wp-cloudflare-page-cache/wp-cloudflare-page-cache.php' => [ 'Super Page Cache', '' ],
			'flying-press/flying-press.php'              => [ 'FlyingPress', '' ],
			'redis-cache/redis-cache.php'                => [ 'Redis Object Cache', '' ],
			'powered-cache/powered-cache.php'            => [ 'Powered Cache', '' ],
			'docket-cache/docket-cache.php'              => [ 'Docket Cache', '' ],
			'seraphinite-accelerator/plugin_root.php'    => [ 'Seraphinite Accelerator', '' ],
		];
	}

	/**
	 * The active caching plugin's entry, if there is one.
	 *
	 * Detection is by plugin path, mirroring is_any_smtp_plugin_active(), including
	 * the multisite network-active merge. First match in
	 * get_known_caching_plugins() wins; that array's order is the precedence.
	 *
	 * @since 2.12.7
	 * @return array{0:string,1:string}|null Name and doc slug, or null when none is active.
	 */
	private static function get_active_caching_plugin_entry() {
		$active_plugins = (array) get_option( 'active_plugins', [] );

		// For multisite, merge sitewide active plugins.
		if ( is_multisite() ) {
			$network_plugins = (array) get_site_option( 'active_sitewide_plugins', [] );
			$active_plugins  = array_merge( $active_plugins, array_keys( $network_plugins ) );
		}

		foreach ( self::get_known_caching_plugins() as $path => $entry ) {
			if ( in_array( $path, $active_plugins, true ) ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Estimate how much work the text, URL, email and number sanitizers do for a value,
	 * as submitted or with its entities decoded, whichever is more.
	 *
	 * @param string $value Submitted value.
	 * @since 2.14.8
	 * @return int|float
	 */
	private static function get_text_sanitize_cost( $value ) {
		$cost = self::get_plain_text_sanitize_cost( $value );

		if ( false === strpos( $value, '&' ) ) {
			return $cost;
		}

		// Stored values are decoded, and WordPress before 6.9 decodes an encoded `&` along with what follows it.
		$decoded = preg_replace( '/&(?:(?:amp|#0*+38|#x0*+26);)++/i', '&', $value );
		if ( null === $decoded ) {
			return INF; // Too long a run for the pattern, so it cannot be estimated.
		}

		return max( $cost, self::get_plain_text_sanitize_cost( html_entity_decode( $decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * Estimate how much work the text, URL, email and number sanitizers do for a value as it is.
	 *
	 * @param string $value Submitted value.
	 * @since 2.14.8
	 * @return int|float
	 */
	private static function get_plain_text_sanitize_cost( $value ) {
		// The value is searched again for each different percent code. There are 484, counting upper and lower case.
		$codes = preg_match_all( '/%[a-f0-9]{2}/i', $value );

		// And for each percent sign that can become a code once something after it is removed.
		$loose = preg_match_all( '/%(?![a-f0-9]{2}|[ .,;)]|\z)/i', $value );

		// And for each script or style tag. Other tags are removed in one pass.
		$tags = preg_match_all( '/<(?:script|style)/i', $value );

		if ( false === $codes || false === $loose || false === $tags ) {
			return INF; // A pattern failed, so the value cannot be estimated.
		}

		return ( 12 * ( min( $codes, 484 ) + $loose + $tags ) + substr_count( $value, '<' ) / 8 ) * strlen( $value );
	}

	/**
	 * Estimate how much work sanitize_textarea() does for a value.
	 *
	 * @param string $value Submitted value.
	 * @since 2.14.8
	 * @return int|float
	 */
	private static function get_textarea_sanitize_cost( $value ) {
		// Tags are matched against the tags before them. An encoded `<` counts, it is decoded later.
		$encoded = preg_match_all( '/&(?:amp;)*+(?:lt|#)/i', $value );

		// The data of a pasted image is only copied for each tag, not searched.
		$text = preg_replace( '#;base64,[a-z0-9+/=]++#i', '', $value );
		if ( false === $encoded || ! is_string( $text ) ) {
			return INF; // A pattern failed, so the value cannot be estimated.
		}

		// A run of spaces or backslashes is searched again from each of its characters.
		$runs = preg_match_all( '#(?<!\\\\)\\\\{1000,}+|(?<!\s)\s{1000,}+#', $text, $run_matches );

		// WordPress before 7.0 copies the rest of a tag for each of its attributes.
		$long_tags = preg_match_all( '#<[a-z][^<>]{1000,}+#i', $text, $tag_matches );

		// WordPress before 7.2 sanitizes a comment again until nothing changes, up to once per backslash in a row.
		$slashes = preg_match_all( '#\\\\++#', $text, $slash_matches );

		if ( false === $runs || false === $long_tags || false === $slashes ) {
			return INF;
		}

		$length = strlen( $text );
		$cost   = ( substr_count( $value, '<' ) + $encoded ) * ( $length + ( strlen( $value ) - $length ) / 8 );

		foreach ( $run_matches[0] as $run ) {
			$cost += strlen( $run ) ** 2;
		}

		foreach ( $tag_matches[0] as $tag ) {
			$cost += strlen( $tag ) ** 2 / 20;
		}

		if ( $slashes && false !== strpos( $text, '<!--' ) ) {
			$cost += 2000 * max( array_map( 'strlen', $slash_matches[0] ) ) * $length;
		}

		// Each string in the attributes of a block comment is sanitized on its own.
		if ( false !== strpos( $text, 'wp:' ) ) {
			$cost += 3000 * substr_count( $text, '"' );
		}

		return $cost;
	}
}
