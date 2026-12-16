<?php
/**
 * Sureforms Smart Tags.
 *
 * @package sureforms.
 * @since 0.0.1
 */

namespace SRFM\Inc;

use SRFM\Inc\Database\Tables\Payments;
use SRFM\Inc\Lib\Browser\Browser;
use SRFM\Inc\Traits\Get_Instance;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Sureforms Smart Tags Class.
 *
 * @since 0.0.1
 */
class Smart_Tags {
	use Get_Instance;

	/**
	 * Smart tags whose value differs between visitors of the same URL. {get_cookie:*}
	 * is matched by prefix in smart_tags_callback().
	 *
	 * @since 2.14.3
	 */
	private const PER_VISITOR_TAGS = [
		'{ip}',
		'{http_referer}',
		'{browser_name}',
		'{browser_platform}',
		'{user_id}',
		'{user_display_name}',
		'{user_first_name}',
		'{user_last_name}',
		'{user_email}',
		'{user_login}',
	];

	/**
	 * Constructor
	 *
	 * @since  0.0.1
	 */
	public function __construct() {
		add_filter( 'render_block', [ $this, 'render_form' ], 10, 2 );
	}

	/**
	 * Smart Tag Render Function.
	 *
	 * Smart tags resolve only in SureForms form content. Any other block is returned as stored.
	 *
	 * @param string       $block_content Entire Block Content.
	 * @param array<mixed> $block Block Properties As An Array.
	 * @since 0.0.1
	 * @return string
	 */
	public function render_form( $block_content, $block ) {
		if ( false === strpos( $block_content, '{' ) ) {
			return $block_content;
		}

		$form_id = $this->get_block_form_id( $block );

		if ( ! $form_id || ! preg_match( '/\{[^\}]+\}/', $block_content ) ) {
			return $block_content;
		}

		// Form content renders inside the_content, whose do_shortcode() runs after the
		// blocks, and render_block runs this filter again over markup it already resolved
		// (nested blocks, then the srfm/form block itself). A resolved value therefore must
		// carry neither shortcode brackets nor smart tag braces: values such as
		// {get_input:*}, {user_first_name} and {embed_post_title} come from visitors, users
		// or post authors. Only the resolved values are encoded; shortcodes and tags written
		// into the form still run.
		return Helper::get_string_value(
			self::process_smart_tags( $block_content, null, [ 'form-id' => $form_id ], true )
		);
	}

	/**
	 * Check Form By ID.
	 *
	 * @param int|false $id Form id.
	 * @since 0.0.1
	 * @since 2.12.9 True only for a SureForms form post.
	 * @return bool
	 */
	public function check_form_by_id( $id ) {
		$id = Helper::get_integer_value( $id );

		return $id > 0 && SRFM_FORMS_POST_TYPE === get_post_type( $id );
	}

	/**
	 * Smart Tag List.
	 *
	 * @since 0.0.1
	 * @return array<mixed>
	 */
	public static function smart_tag_list() {
		return apply_filters(
			'srfm_smart_tag_list',
			[
				'{site_url}'               => __( 'Site URL', 'sureforms' ),
				'{current_page_url}'       => __( 'Current Page URL', 'sureforms' ),
				'{admin_email}'            => __( 'Admin Email', 'sureforms' ),
				'{site_title}'             => __( 'Site Title', 'sureforms' ),
				'{form_title}'             => __( 'Form Title', 'sureforms' ),
				'{ip}'                     => __( 'IP Address', 'sureforms' ),
				'{http_referer}'           => __( 'HTTP Referer URL', 'sureforms' ),
				'{date_mdy}'               => __( 'Date (mm/dd/yyyy)', 'sureforms' ),
				'{date_dmy}'               => __( 'Date (dd/mm/yyyy)', 'sureforms' ),
				'{user_id}'                => __( 'User ID', 'sureforms' ),
				'{user_display_name}'      => __( 'User Display Name', 'sureforms' ),
				'{user_first_name}'        => __( 'User First Name', 'sureforms' ),
				'{user_last_name}'         => __( 'User Last Name', 'sureforms' ),
				'{user_email}'             => __( 'User Email', 'sureforms' ),
				'{user_login}'             => __( 'User Username', 'sureforms' ),
				'{browser_name}'           => __( 'Browser Name', 'sureforms' ),
				'{browser_platform}'       => __( 'Browser Platform', 'sureforms' ),
				'{embed_post_id}'          => __( 'Embedded Post/Page ID', 'sureforms' ),
				'{embed_post_title}'       => __( 'Embedded Post/Page Title', 'sureforms' ),
				'{entry_id}'               => __( 'Entry ID', 'sureforms' ),
				'{get_input:param}'        => __( 'Populate by GET Param', 'sureforms' ),
				'{get_cookie:cookie_name}' => __( 'Cookie Value', 'sureforms' ),
			]
		);
	}

	/**
	 * Email smart Tag List.
	 *
	 * @since 0.0.1
	 * @return array<mixed>
	 */
	public static function email_smart_tag_list() {
		return [
			'{admin_email}' => __( 'Admin Email', 'sureforms' ),
			'{user_email}'  => __( 'User Email', 'sureforms' ),
		];
	}

	/**
	 * Process Start Tag.
	 *
	 * @param string            $content Form content.
	 * @param array<mixed>|null $submission_data data from submission.
	 * @param array<mixed>|null $form_data data from form.
	 * @param bool              $encode_shortcode_brackets Encode `[`, `]`, `{` and `}` in each resolved value,
	 *                                                     for page content that do_shortcode() and later
	 *                                                     smart tag passes run over next.
	 * @since 0.0.1 - return string
	 * @since 1.11.0 - return array<mixed>
	 * @since 2.13.0 - $encode_shortcode_brackets
	 * @since 2.14.3 - $encode_shortcode_brackets also encodes `{` and `}`; tags are replaced in one pass, so a tag inside a resolved value is not expanded
	 * @return string|array<mixed>
	 */
	public function process_smart_tags( $content, $submission_data = null, $form_data = null, $encode_shortcode_brackets = false ) {

		if ( ! $content ) {
			return $content;
		}

		preg_match_all( '/{(.*?)}/', $content, $matches );

		if ( empty( $matches[0] ) ) {
			return $content;
		}

		$get_smart_tag_list = self::smart_tag_list();
		$replacements       = [];

		foreach ( $matches[0] as $tag ) {
			if ( isset( $replacements[ $tag ] ) ) {
				continue;
			}

			$is_valid_tag = isset( $get_smart_tag_list[ $tag ] ) ||
			self::is_request_tag( $tag ) ||
			0 === strpos( $tag, '{form:' ) ||
			0 === strpos( $tag, '{form-payment:' );

			/**
			 * Filter whether a smart tag should be treated as valid for processing.
			 *
			 * Allows plugins to register dynamic tag prefixes (e.g. {survey_results:field_slug})
			 * that are not in the static smart tag list.
			 *
			 * Note: Plugins that hook this filter to register custom tags must also hook
			 * 'srfm_parse_smart_tags' to resolve their values. See smart_tags_callback() below.
			 *
			 * @since 2.8.0
			 *
			 * @param bool            $is_valid_tag Whether the tag passed built-in validation.
			 * @param string          $tag          The smart tag being validated (e.g. '{survey_results:my-field}').
			 * @param array<mixed>|null $form_data   The form configuration data.
			 */
			$is_valid_tag = apply_filters( 'srfm_is_valid_smart_tag', $is_valid_tag, $tag, $form_data );

			if ( ! $is_valid_tag ) {
				continue;
			}

			// Get the only smart tag value.
			$smart_tag_value = self::smart_tags_callback( $tag, $submission_data, $form_data );

			/**
			 * Check if smart tag value is an array, which can happen for special field types
			 * like repeater fields that need to preserve their array structure.
			 */
			if ( is_array( $smart_tag_value ) ) {
				/**
				 * Filters whether a smart tag value should be returned as an array.
				 *
				 * Default is false to maintain backwards compatibility.
				 * Filter must explicitly return true to allow array values.
				 *
				 * @since 1.11.0
				 *
				 * @param bool  $is_verified_value Default false
				 * @param array $args {
				 *     Arguments passed to the filter.
				 *
				 *     @type string     $tag             The smart tag being processed
				 *     @type array|null $submission_data The form submission data
				 *     @type array|null $form_data       The form configuration data
				 *     @type mixed      $value           The smart tag value
				 * }
				 */
				$is_verified_value = apply_filters(
					'srfm_is_smart_tag_value_verified_as_array',
					false,
					[
						'tag'             => $tag,
						'submission_data' => $submission_data,
						'form_data'       => $form_data,
						'value'           => $smart_tag_value,
					]
				);

				/**
				 * If filter verification passes, return the original array value.
				 * This allows special field types to maintain their data structure.
				 */
				if ( true === $is_verified_value ) {
					return $smart_tag_value;
				}
			}

			$replace = Helper::get_string_value( $smart_tag_value );
			if ( $encode_shortcode_brackets ) {
				// A value resolved for the page is text: no later shortcode or smart tag pass
				// over the same markup may read a shortcode or a tag inside it.
				$replace = str_replace( [ '[', ']', '{', '}' ], [ '&#91;', '&#93;', '&#123;', '&#125;' ], $replace );
			}
			$replacements[ $tag ] = $replace;
		}

		// One pass: strtr() never rescans replaced text, so a tag inside a resolved value
		// (a visitor's submission, a post title) stays text.
		$content = strtr( Helper::get_string_value( $content ), $replacements );

		// Replace <p> around block-level elements with <div>.
		$content = preg_replace(
			'/<p\b([^>]*)>\s*(<(table|div|h[1-6]|ul|ol|style|script)\b)/i',
			'<div$1>$2',
			Helper::get_string_value( $content )
		);

		$content = preg_replace(
			'/(<\/(table|div|h[1-6]|ul|ol|style|script)>)\s*<\/p\b[^>]*>/i',
			'$1</div>',
			Helper::get_string_value( $content )
		);

		return Helper::get_string_value( $content );
	}

	/**
	 *  Smart Tag Callback.
	 *
	 * @param string            $tag smart tag.
	 * @param array<mixed>|null $submission_data data from submission.
	 * @param array<mixed>|null $form_data data from form.
	 * @since 0.0.1
	 * @since 2.14.3 Marks the page as not cacheable for a per-visitor tag.
	 * @return mixed
	 */
	public static function smart_tags_callback( $tag, $submission_data = null, $form_data = null ) {
		// These tags resolve from the current visitor's request or session, so a page
		// that carries one must not be stored in a shared page cache. Signalled before
		// the filter, so a filtered value is covered too.
		if ( in_array( $tag, self::PER_VISITOR_TAGS, true ) || 0 === strpos( $tag, '{get_cookie:' ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard page-cache opt-out constant.
			}
			if ( ! headers_sent() ) {
				nocache_headers();
			}
		}

		$parsed_tag = apply_filters( 'srfm_parse_smart_tags', null, compact( 'tag', 'submission_data', 'form_data' ) );

		if ( ! is_null( $parsed_tag ) ) {
			return $parsed_tag;
		}

		switch ( $tag ) {
			case '{site_url}':
				return site_url();

			case '{admin_email}':
				return get_option( 'admin_email' );

			case '{site_title}':
				return get_option( 'blogname' );

			case '{form_title}':
				if ( ! empty( $form_data ) && is_array( $form_data ) && ! empty( $form_data['form-id'] ) ) {
					$id   = absint( $form_data['form-id'] );
					$post = get_post( $id );

					if ( $post instanceof \WP_Post ) {
						return esc_html( $post->post_title ) ?? '';
					}
				}

				return '';

			case '{http_referer}':
				return wp_get_referer();

			case '{ip}':
				return self::get_the_user_ip();

			case '{date_dmy}':
			case '{date_mdy}':
				return self::parse_date( $tag );

			case '{user_id}':
			case '{user_display_name}':
			case '{user_first_name}':
			case '{user_last_name}':
			case '{user_email}':
			case '{user_login}':
				return self::parse_user_props( $tag );

			case '{browser_name}':
			case '{browser_platform}':
				return self::parse_browser_props( $tag );

			case '{embed_post_id}':
			case '{embed_post_title}':
			case '{embed_post_url}':
				return self::parse_post_props( $tag );
			case '{entry_id}':
				// Check $form_data first (normal submission path).
				if ( ! empty( $form_data ) && is_array( $form_data ) && ! empty( $form_data['entry_id'] ) ) {
					return absint( $form_data['entry_id'] );
				}
				// Webhooks pass form_data as $submission_data; check there too.
				if ( ! empty( $submission_data ) && is_array( $submission_data ) && ! empty( $submission_data['entry_id'] ) ) {
					return absint( $submission_data['entry_id'] );
				}
				return '';

			case '{current_page_url}':
				if ( isset( $form_data['_wp_http_referer'] ) ) {
					$request_uri = sanitize_text_field( Helper::get_string_value( wp_unslash( $form_data['_wp_http_referer'] ) ) );
					return self::get_front_end_url( $request_uri );
				}

				// During REST API requests (e.g. email notifications triggered by form submission),
				// REQUEST_URI points to the REST endpoint, not the originating page.
				// HTTP_REFERER contains the actual page URL the form was submitted from.
				// Nonce verification is not required here as this is a read-only operation that retrieves the referring page URL from the browser-set HTTP_REFERER header for display purposes in email notifications.
				if ( defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_SERVER['HTTP_REFERER'] ) && ! empty( $_SERVER['HTTP_REFERER'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$referer_url = sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					return esc_url( $referer_url );
				}

				if ( isset( $_SERVER['REQUEST_URI'] ) ) {
					$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
					return self::get_front_end_url( $request_uri );
				}
				return '';

			default:
				if ( self::is_request_tag( $tag ) ) {
					return self::parse_request_param( $tag );
				}

				if ( 0 === strpos( $tag, '{form:' ) ) {
					return self::parse_form_input( $tag, $submission_data, $form_data );
				}

				if ( 0 === strpos( $tag, '{form-payment:' ) ) {
					return self::parse_payment_smart_tag( $tag, $submission_data, $form_data );
				}
				break;
		}
	}

	/**
	 * Get User IP.
	 *
	 * @since  0.0.1
	 * @return string
	 */
	public static function get_the_user_ip() {
		$ip = '';
		if ( isset( $_SERVER['HTTP_CLIENT_IP'] ) ) {
			$ip = filter_var( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ), FILTER_VALIDATE_IP );
		} elseif ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ip = filter_var( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ), FILTER_VALIDATE_IP );
		} elseif ( isset( $_SERVER['HTTP_X_FORWARDED'] ) ) {
			$ip = filter_var( wp_unslash( $_SERVER['HTTP_X_FORWARDED'] ), FILTER_VALIDATE_IP );
		} elseif ( isset( $_SERVER['HTTP_FORWARDED_FOR'] ) ) {
			$ip = filter_var( wp_unslash( $_SERVER['HTTP_FORWARDED_FOR'] ), FILTER_VALIDATE_IP );
		} elseif ( isset( $_SERVER['HTTP_FORWARDED'] ) ) {
			$ip = filter_var( wp_unslash( $_SERVER['HTTP_FORWARDED'] ), FILTER_VALIDATE_IP );
		} elseif ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP );
		} else {
			$ip = 'UNKNOWN';
		}

		return apply_filters( 'srfm_get_the_ip', $ip );
	}

	/**
	 * Parse Request Query properties.
	 *
	 * @param string $value tag.
	 * @since  0.0.1
	 * @return array<mixed>|string
	 */
	public static function parse_request_param( $value ) {
		if ( ! is_string( $value ) || ! self::is_request_tag( $value ) ) {
			return '';
		}

		$exploded = explode( ':', $value );
		$param    = array_pop( $exploded );

		if ( ! $param ) {
			return '';
		}

		$param = str_replace( '}', '', $param );

		if ( $param && strpos( $value, 'get_input:' ) !== false ) {
			$var = '';
			if ( isset( $_SERVER['QUERY_STRING'] ) ) {
				$var = Helper::get_string_value( filter_var( wp_unslash( $_SERVER['QUERY_STRING'] ), FILTER_SANITIZE_URL ) );
			}
			parse_str( $var, $parameters );
			return isset( $parameters[ $param ] ) ? self::neutralize_request_value( esc_attr( sanitize_text_field( Helper::get_string_value( $parameters[ $param ] ) ) ) ) : '';
		}

		if ( $param && strpos( $value, 'get_cookie:' ) !== false ) {
			// WordPress' own cookies carry the session and the comment author identity.
			// Reading them here would hand them to whoever can place the tag, server
			// side, which is why being HttpOnly does not protect them.
			if ( preg_match( '/^(?:wordpress_|wp-|wp_|comment_author)/i', $param ) ) {
				return '';
			}

			return isset( $_COOKIE[ $param ] ) ? self::neutralize_request_value( esc_attr( sanitize_text_field( wp_unslash( $_COOKIE[ $param ] ) ) ) ) : '';
		}

		return '';
	}

	/**
	 * Parse User Input in the Form Submission.
	 *
	 * @param string            $value tag.
	 * @param array<mixed>|null $submission_data data from submission.
	 * @param array<mixed>|null $form_data data from form.
	 * @since  0.0.3
	 * @return mixed
	 */
	public static function parse_form_input( $value, $submission_data = null, $form_data = null ) {

		if ( ! $submission_data && ! $form_data ) {
			return $value;
		}

		if ( ! preg_match( '/\{form:(.*?)}/', $value, $matches ) ) {
			return $value;
		}

		$target_slug      = $matches[1];
		$replacement_data = '';
		if ( ! is_array( $submission_data ) ) {
			return $replacement_data;
		}
		foreach ( $submission_data as $submission_item_key => $submission_item_value ) {
			// If submission item key has not "-lbl-" then continue.
			if ( strpos( $submission_item_key, '-lbl-' ) === false ) {
				continue;
			}

			$label      = explode( '-lbl-', $submission_item_key )[1];
			$slug       = implode( '-', array_slice( explode( '-', $label ), 1 ) );
			$slug       = str_replace( ' ', '_', $slug );
			$block_type = explode( '-lbl-', $submission_item_key )[0];
			if ( $slug === $target_slug ) {

				/**
				 * Filter to allow external processing of specific block types.
				 *
				 * Allows other components to process certain block types differently by providing
				 * their own processing logic. If a block is processed externally, the filter should
				 * return an array containing 'processed_value'.
				 *
				 * @param array $args {
				 *     Arguments passed to the filter.
				 *
				 *     @type string       $submission_item_key   The key of the current submission item
				 *     @type mixed        $submission_item_value The value of the current submission item
				 *     @type string       $target_slug          The target field slug being processed
				 *     @type string       $block_type           The type of block being processed
				 *     @type array        $form_data            The complete form configuration data
				 *     @type array        $submission_data      The complete form submission data
				 *     @type string       $value                The original smart tag value
				 * }
				 */
				$is_processed_externally = Helper::apply_filters_as_array(
					'srfm_smart_tags_is_block_processed_externally',
					[
						'submission_item_key'   => $submission_item_key,
						'submission_item_value' => $submission_item_value,
						'target_slug'           => $target_slug,
						'block_type'            => $block_type,
						'form_data'             => $form_data,
						'submission_data'       => $submission_data,
						'value'                 => $value,
					]
				);

				if ( isset( $is_processed_externally['processed_value'] ) ) {
					$replacement_data = $is_processed_externally['processed_value'];
					break;
				}

					// if $submission_item_value is an array, make a tag for each item.
				if ( 0 === strpos( $block_type, 'srfm-upload' ) && is_array( $submission_item_value ) ) {
					// Implemented key upload_format_type to determine what to return for urls.
					// for raw urls are return as comma separated strings.
					if ( ! empty( $form_data['upload_format_type'] ) && 'raw' === $form_data['upload_format_type'] ) {
						$replacement_data = implode( ', ', array_map( 'rawurldecode', $submission_item_value ) );
					} else {
						if ( count( $submission_item_value ) === 1 ) {
							$decoded_value    = rawurldecode( reset( $submission_item_value ) );
							$replacement_data = '<a rel="noopener noreferrer" href="' . esc_url( $decoded_value ) . '" target="_blank">' . esc_html( $decoded_value ) . '</a>';
						} else {
							$replacement_data = '<ul style="margin: 0;">';
							foreach ( $submission_item_value as $file_url ) {
								$decoded_value     = rawurldecode( $file_url );
								$replacement_data .= '<li><a rel="noopener noreferrer" href="' . esc_url( $decoded_value ) . '" target="_blank">' . esc_html( $decoded_value ) . '</a></li>';
							}
							$replacement_data .= '</ul>';
						}
					}
				} elseif ( 0 === strpos( $block_type, 'srfm-textarea' ) ) {
					// Special handling for textarea blocks to preserve HTML formatting.
					// Step 1 - Sanitize raw input.
					$sanitized_content = Helper::sanitize_textarea( Helper::get_string_value( $submission_item_value ) );
					// Step 2 - Decode HTML entities to preserve formatting.
					$decoded_content = html_entity_decode( $sanitized_content );
					// Step 3 - Convert newlines to <br> tags so line breaks render in HTML emails.
					$replacement_data .= nl2br( $decoded_content );
				} else {
					// Check if we should skip auto-linking (e.g., when building redirect URLs with query params).
					$smart_tag_context = is_array( $form_data ) && ! empty( $form_data['smart_tag_context'] ) ? $form_data['smart_tag_context'] : '';

					// if $submission_item_value is a url then add <a> tag. with view text.
					if ( 'redirect' !== $smart_tag_context && is_string( $submission_item_value ) && filter_var( $submission_item_value, FILTER_VALIDATE_URL ) ) {
						ob_start();
						?>
						<a href="<?php echo esc_url( urldecode( $submission_item_value ) ); ?>" target="_blank"><?php echo esc_html( esc_url( $submission_item_value ) ); ?></a>
						<?php
						$view_link = ob_get_clean();

						// Add filter to modify the view link.
						$view_link = apply_filters(
							'srfm_smart_tag_view_link',
							$view_link,
							[
								'submission_item_key'   => $submission_item_key,
								'submission_item_value' => $submission_item_value,
								'target_slug'           => $target_slug,
								'block_type'            => $block_type,
								'form_data'             => $form_data,
								'submission_data'       => $submission_data,
								'value'                 => $value,
							]
						);

						$replacement_data .= $view_link;
					} else {
						if ( 0 === strpos( $block_type, 'srfm-input-multi-choice' ) && is_string( $submission_item_value ) && strpos( $submission_item_value, '|' ) !== false ) {
							$options           = array_map( 'trim', explode( '|', $submission_item_value ) );
							$replacement_data .= implode( '<br>', array_map( 'esc_html', $options ) );
						} else {
							$replacement_data .= $submission_item_value;
						}
					}
				}

				break;
			}
		}
		return $replacement_data;
	}

	/**
	 * Parse Payment Smart Tag.
	 *
	 * Parses payment smart tags in the format: {form-payment:slug:property}
	 * where property can be: order-id, amount, email, name, status
	 *
	 * @param string            $value tag.
	 * @param array<mixed>|null $submission_data data from submission.
	 * @param array<mixed>|null $form_data smart-tag context (expects 'form-id' of the form being rendered).
	 * @since  2.0.0
	 * @return string
	 */
	public static function parse_payment_smart_tag( $value, $submission_data = null, $form_data = null ) {
		if ( ! $submission_data ) {
			return '';
		}

		// Extract slug and property from tag: {form-payment:slug:property}.
		if ( ! preg_match( '/\{form-payment:(.*?):(.*?)}/', $value, $matches ) ) {
			return '';
		}

		$target_slug = $matches[1];
		$property    = $matches[2];

		// Valid properties for payment smart tags.
		$valid_properties = [ 'order-id', 'amount', 'email', 'name', 'status', 'description' ];
		if ( ! in_array( $property, $valid_properties, true ) ) {
			return '';
		}

		if ( ! is_array( $submission_data ) ) {
			return '';
		}

		// Find payment entry ID from submission data.
		$payment_entry_id = null;

		foreach ( $submission_data as $submission_item_key => $submission_item_value ) {
			// Check if this is a payment field.
			if ( strpos( $submission_item_key, '-lbl-' ) === false ) {
				continue;
			}

			// Split to get block type and label.
			$name_parts = explode( '-lbl-', $submission_item_key );
			if ( count( $name_parts ) < 2 ) {
				continue;
			}

			// Check if it's a payment block.
			if ( strpos( $name_parts[0], 'srfm-payment-' ) !== 0 ) {
				continue;
			}

			// Get the slug from the label part.
			$label = $name_parts[1];
			$slug  = implode( '-', array_slice( explode( '-', $label ), 1 ) );

			// Check if this is the payment block we're looking for.
			if ( $slug === $target_slug ) {
				// The submission value should be the payment entry ID.
				$payment_entry_id = is_numeric( $submission_item_value ) ? intval( $submission_item_value ) : null;
				break;
			}
		}

		// If no payment entry found, return empty.
		if ( ! $payment_entry_id ) {
			return '';
		}

		// Load the Payments class if not already loaded.
		if ( ! class_exists( 'SRFM\Inc\Database\Tables\Payments' ) ) {
			return '';
		}

		// Get payment entry from database.
		$payment_entry = Payments::get( $payment_entry_id );

		if ( ! $payment_entry || ! is_array( $payment_entry ) ) {
			return '';
		}

		// A payment row is only resolved for the form being rendered, identified by the
		// caller's 'form-id' context. The row id comes from submission data, which not
		// every consumer has verified, so a row is never read without that binding:
		// a missing or non-numeric context resolves nothing.
		$context_form_id = is_array( $form_data ) && isset( $form_data['form-id'] ) && is_numeric( $form_data['form-id'] ) ? absint( $form_data['form-id'] ) : 0;
		$entry_form_id   = isset( $payment_entry['form_id'] ) && is_numeric( $payment_entry['form_id'] ) ? absint( $payment_entry['form_id'] ) : 0;
		if ( 0 === $context_form_id || $context_form_id !== $entry_form_id ) {
			return '';
		}

		// Return the requested property.
		switch ( $property ) {
			case 'order-id':
				// Return formatted order ID: SF-#{srfm_txn_id} or SF-#{id}.
				$order_id = ! empty( $payment_entry['srfm_txn_id'] ) ? $payment_entry['srfm_txn_id'] : $payment_entry['id'];
				$order_id = sanitize_text_field( $order_id );
				return ! empty( $order_id ) ? 'SF-#' . $order_id : '';

			case 'amount':
				// Return formatted amount with currency symbol.
				$amount           = ! empty( $payment_entry['total_amount'] ) ? floatval( $payment_entry['total_amount'] ) : 0;
				$currency         = ! empty( $payment_entry['currency'] ) ? strtoupper( $payment_entry['currency'] ) : 'USD';
				$currency_symbol  = \SRFM\Inc\Payments\Stripe\Stripe_Helper::get_currency_symbol( $currency );
				$formatted_amount = Helper::get_string_value( number_format( $amount, 2 ) );
				return ! empty( $currency_symbol ) ? $currency_symbol . $formatted_amount : $currency . ' ' . $formatted_amount;

			case 'email':
				// Return customer email.
				return ! empty( $payment_entry['customer_email'] ) ? sanitize_email( $payment_entry['customer_email'] ) : '';

			case 'name':
				// Return customer name.
				return ! empty( $payment_entry['customer_name'] ) ? sanitize_text_field( $payment_entry['customer_name'] ) : '';

			case 'status':
				// Return payment status or subscription status based on type.
				if ( 'subscription' === $payment_entry['type'] && ! empty( $payment_entry['subscription_status'] ) ) {
					return sanitize_text_field( $payment_entry['subscription_status'] );
				}
				return ! empty( $payment_entry['status'] ) ? sanitize_text_field( $payment_entry['status'] ) : '';

			case 'description':
				// Read paymentDescription from the payment block attribute in form post content.
				$form_id  = ! empty( $payment_entry['form_id'] ) ? absint( $payment_entry['form_id'] ) : 0;
				$block_id = ! empty( $payment_entry['block_id'] ) ? sanitize_text_field( $payment_entry['block_id'] ) : '';

				if ( empty( $form_id ) || empty( $block_id ) ) {
					return '';
				}

				$form_post = get_post( $form_id );
				if ( ! $form_post || empty( $form_post->post_content ) ) {
					return '';
				}

				$blocks      = parse_blocks( $form_post->post_content );
				$description = self::find_payment_block_description( $blocks, $block_id );
				return sanitize_text_field( $description );

			default:
				return '';
		}
	}

	/**
	 * Get the form a rendered block belongs to.
	 *
	 * @param array<mixed> $block Block Properties As An Array.
	 * @since 2.12.9
	 * @return int Form ID, or 0 when the block is not form content.
	 */
	private function get_block_form_id( $block ) {
		// Blocks of a form that get_form_markup() is rendering (block, shortcode, page builders).
		$form_id = Generate_Form_Markup::get_rendering_form_id();
		if ( $form_id ) {
			return $form_id;
		}

		if ( isset( $block['blockName'] ) && 'srfm/form' === $block['blockName'] && ! empty( $block['attrs']['id'] ) ) {
			// The form block itself, after its markup has rendered.
			$form_id = Helper::get_integer_value( $block['attrs']['id'] );
		} elseif ( is_singular( SRFM_FORMS_POST_TYPE ) && get_queried_object_id() === get_the_ID() ) {
			// The form post's own page, such as the Instant Form page. Tied to the queried
			// object so that a loop rendering forms inside another post cannot borrow it:
			// in that case the queried object is the outer post, not the form.
			$form_id = Helper::get_integer_value( get_the_ID() );
		}

		return $this->check_form_by_id( $form_id ) ? $form_id : 0;
	}

	/**
	 * Whether a tag is a request smart tag: {get_input:name} or {get_cookie:name}, matched in full.
	 *
	 * @param string $tag Smart tag.
	 * @since 2.12.9
	 * @return bool
	 */
	private static function is_request_tag( $tag ) {
		return 1 === preg_match( '/^\{get_(?:input|cookie):[\p{L}\p{M}\p{N}_-]+\}\z/u', $tag );
	}

	/**
	 * Make an escaped request value safe to place in form content.
	 *
	 * The value can land in an href or src attribute, where esc_attr() keeps the scheme
	 * intact. Browsers decode character references, at any code point, and ignore
	 * whitespace and control characters in a scheme, so the check does the same; a value
	 * with a script scheme is dropped. Braces are returned as character references so a
	 * later smart tag pass over the same markup cannot read a tag inside the value.
	 *
	 * @param string $value Escaped request value.
	 * @since 2.12.9
	 * @return string The value, or an empty string when it carries a script scheme.
	 */
	private static function neutralize_request_value( $value ) {
		$decoded = html_entity_decode( wp_kses_decode_entities( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$scheme  = strtolower( Helper::get_string_value( preg_replace( '/[\t\r\n]+/', '', ltrim( $decoded, "\x00..\x20" ) ) ) );

		if ( preg_match( '/^(?:javascript|vbscript|data):/', $scheme ) ) {
			return '';
		}

		return str_replace( [ '{', '}' ], [ '&#123;', '&#125;' ], $value );
	}

	/**
	 * Find paymentDescription attribute from a payment block by block_id.
	 *
	 * Recursively searches parsed blocks (including innerBlocks) for a
	 * srfm/payment block matching the given block_id and returns its
	 * paymentDescription attribute.
	 *
	 * @param array<mixed> $blocks   Parsed blocks array from parse_blocks().
	 * @param string       $block_id The block_id to match.
	 * @since 2.7.1
	 * @return string The payment description or empty string.
	 */
	private static function find_payment_block_description( $blocks, $block_id ) {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$attrs = (array) ( $block['attrs'] ?? [] );

			if ( 'srfm/payment' === ( $block['blockName'] ?? '' ) &&
				isset( $attrs['block_id'] ) &&
				$attrs['block_id'] === $block_id
			) {
				return (string) ( $attrs['paymentDescription'] ?? '' );
			}

			// Search innerBlocks recursively.
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = self::find_payment_block_description( (array) $block['innerBlocks'], $block_id );
				if ( '' !== $found ) {
					return $found;
				}
			}
		}

		return '';
	}

	/**
	 * Parse Date Properties.
	 *
	 * @param string $value date tag.
	 * @since  0.0.1
	 * @return string
	 */
	private static function parse_date( $value ) {

		$format = '';

		if ( '{date_mdy}' === $value ) {
			$format = 'm/d/Y';
		}

		if ( '{date_dmy}' === $value ) {
			$format = 'd/m/Y';
		}

		$date = gmdate( $format, Helper::get_integer_value( strtotime( current_time( 'mysql' ) ) ) );
		return $date ? $date : '';
	}

	/**
	 * Parse user properties.
	 *
	 * @param string $value user tag.
	 * @since  0.0.1
	 * @return mixed
	 */
	private static function parse_user_props( $value ) {
		// Resolved via Helper rather than wp_get_current_user(): these tags are parsed
		// during submission, on a REST request that carries no nonce, which core
		// de-authenticates before dispatch. wp_get_current_user() therefore returns the
		// ID-0 placeholder even for a signed-in submitter, and every tag below would
		// render empty in notifications.
		$user_id = Helper::get_submitting_user_id();

		if ( ! $user_id ) {
			return '';
		}

		$user = get_userdata( $user_id );

		if ( ! $user instanceof \WP_User ) {
			return '';
		}

		$user_info = get_user_meta( $user->ID );

		if ( ! $user_info ) {
			return '';
		}

		if ( '{user_id}' === $value ) {
			return null !== $user->ID ? $user->ID : '';
		}

		if ( '{user_display_name}' === $value ) {
			return esc_attr( $user->data->display_name ?? '' );
		}

		if ( '{user_first_name}' === $value ) {
			return is_array( $user_info ) && isset( $user_info['first_name'][0] ) ? esc_attr( $user_info['first_name'][0] ) : '';
		}

		if ( '{user_last_name}' === $value ) {
			return is_array( $user_info ) && isset( $user_info['last_name'][0] ) ? esc_attr( $user_info['last_name'][0] ) : '';
		}

		if ( '{user_email}' === $value ) {
			return $user->data->user_email ?? '';
		}

		if ( '{user_login}' === $value ) {
			return $user->data->user_login ?? '';
		}

		return '';
	}

	/**
	 * Front-end URL for a request path.
	 *
	 * REQUEST_URI and the `_wp_http_referer` field hold the path from the host
	 * root, so the URL is the home URL's scheme, host and port followed by that
	 * path: site_url() would add the WordPress core directory and home_url()
	 * would repeat a home subdirectory. The path is always joined after a slash,
	 * so the host can only come from the home URL.
	 *
	 * @param string $path Request path from the host root.
	 * @since 2.14.6
	 * @return string Escaped URL.
	 */
	private static function get_front_end_url( $path ) {
		$home = wp_parse_url( home_url() );
		if ( ! is_array( $home ) || empty( $home['host'] ) ) {
			return esc_url( home_url( '/' ) );
		}

		$origin = ( $home['scheme'] ?? 'http' ) . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		return esc_url( $origin . '/' . ltrim( $path, '/\\' ) );
	}

	/**
	 * Parse Post properties.
	 *
	 * @param string $value post tag.
	 * @since  0.0.1
	 * @return string
	 */
	private static function parse_post_props( $value ) {
		global $post;

		if ( ! $post ) {
			return '';
		}

		if ( '{embed_post_url}' === $value && isset( $_SERVER['REQUEST_URI'] ) ) {
			$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			return self::get_front_end_url( $request_uri );
		}

		if ( '{embed_post_title}' === $value ) {
			$value = 'post_title';
		}

		if ( '{embed_post_id}' === $value ) {
			$value = 'ID';
		}

		if ( property_exists( $post, $value ) ) {
			// Escaped here because a field default is escaped while it is still the
			// literal tag, so this value is pasted in after that happened.
			return esc_attr( Helper::get_string_value( $post->{$value} ) );
		}

		return '';
	}

	/**
	 * Parse browser/user-agent properties.
	 *
	 * @param string $value browser tag.
	 * @since  0.0.1
	 * @return string
	 */
	private static function parse_browser_props( $value ) {
		$browser = new Browser();

		if ( '{browser_name}' === $value ) {
			return sanitize_text_field( $browser->getBrowser() );
		}

		if ( '{browser_platform}' === $value ) {
			return sanitize_text_field( $browser->getPlatform() );
		}

		return '';
	}
}
