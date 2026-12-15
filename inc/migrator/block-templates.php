<?php
/**
 * Block Templates — emits Gutenberg block markup for each SureForms field block.
 *
 * Acts as the canonical destination dictionary for the form migrator. Each
 * `template_*()` method returns a serialized Gutenberg block string that can
 * be concatenated into a SureForms form's `post_content`.
 *
 * Attribute schemas mirror `src/blocks/<block>/block.json` — only attributes
 * different from the block's defaults are emitted, to keep imported forms
 * indistinguishable from hand-built ones in the editor.
 *
 * @package sureforms
 * @since   2.11.0
 */

namespace SRFM\Inc\Migrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block_Templates
 *
 * @since 2.11.0
 */
class Block_Templates {
	/**
	 * Build a srfm/input block (text / email-as-text / password / date / hidden).
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args (label, placeholder, required, fieldType, etc.).
	 * @return string Serialized Gutenberg block markup.
	 */
	public static function input( array $args ) {
		$attrs = self::strip_empty(
			[
				'label'        => self::str( $args, 'label', 'Text Field' ),
				'placeholder'  => self::str( $args, 'placeholder' ),
				'defaultValue' => self::str( $args, 'default_value' ),
				'required'     => self::bool( $args, 'required' ),
				'help'         => self::str( $args, 'help' ),
				'errorMsg'     => self::str( $args, 'error_message' ),
				'textLength'   => self::int_or_null( $args, 'max_length' ),
				'inputMask'    => self::str( $args, 'input_mask', 'none' ),
				'slug'         => self::slug_from_args( $args, 'text-field' ),
				'block_id'     => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/input', $attrs );
	}

	/**
	 * Build a srfm/email block. When `confirm_email` is set, the block's
	 * native confirm-email mode (`isConfirmEmail`) is enabled — a second
	 * "Confirm Email" input on the same field — instead of the caller having
	 * to emit a separate email block.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args (incl. `confirm_email`,
	 *                                   `confirm_label`).
	 * @return string
	 */
	public static function email( array $args ) {
		$attrs = self::strip_empty(
			[
				'label'        => self::str( $args, 'label', 'Email' ),
				'placeholder'  => self::str( $args, 'placeholder' ),
				'defaultValue' => self::str( $args, 'default_value' ),
				'required'     => self::bool( $args, 'required' ),
				'help'         => self::str( $args, 'help' ),
				'errorMsg'     => self::str( $args, 'error_message' ),
				'slug'         => self::slug_from_args( $args, 'email' ),
				'block_id'     => self::block_id(),
			]
		);
		if ( self::bool( $args, 'confirm_email' ) ) {
			$attrs['isConfirmEmail'] = true;
			$confirm_label           = self::str( $args, 'confirm_label' );
			if ( '' !== $confirm_label ) {
				$attrs['confirmLabel'] = $confirm_label;
			}
		}
		return self::serialize_block( 'srfm/email', $attrs );
	}

	/**
	 * Build a srfm/url block.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return string
	 */
	public static function url( array $args ) {
		$attrs = self::strip_empty(
			[
				'label'        => self::str( $args, 'label', 'URL' ),
				'placeholder'  => self::str( $args, 'placeholder' ),
				'defaultValue' => self::str( $args, 'default_value' ),
				'required'     => self::bool( $args, 'required' ),
				'help'         => self::str( $args, 'help' ),
				'errorMsg'     => self::str( $args, 'error_message' ),
				'slug'         => self::slug_from_args( $args, 'url' ),
				'block_id'     => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/url', $attrs );
	}

	/**
	 * Build a srfm/phone block.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return string
	 */
	public static function phone( array $args ) {
		$attrs = self::strip_empty(
			[
				'label'       => self::str( $args, 'label', 'Phone Number' ),
				'placeholder' => self::str( $args, 'placeholder' ),
				'required'    => self::bool( $args, 'required' ),
				'help'        => self::str( $args, 'help' ),
				'errorMsg'    => self::str( $args, 'error_message' ),
				'slug'        => self::slug_from_args( $args, 'phone' ),
				'block_id'    => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/phone', $attrs );
	}

	/**
	 * Build a srfm/number block. Handles range/slider via min/max args.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return string
	 */
	public static function number( array $args ) {
		$attrs = self::strip_empty(
			[
				'label'        => self::str( $args, 'label', 'Number' ),
				'placeholder'  => self::str( $args, 'placeholder' ),
				'defaultValue' => self::str( $args, 'default_value' ),
				'required'     => self::bool( $args, 'required' ),
				'help'         => self::str( $args, 'help' ),
				'errorMsg'     => self::str( $args, 'error_message' ),
				'minValue'     => self::int_or_null( $args, 'min' ),
				'maxValue'     => self::int_or_null( $args, 'max' ),
				'prefix'       => self::str( $args, 'prefix' ),
				'suffix'       => self::str( $args, 'suffix' ),
				'slug'         => self::slug_from_args( $args, 'number' ),
				'block_id'     => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/number', $attrs );
	}

	/**
	 * Build a srfm/textarea block.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return string
	 */
	public static function textarea( array $args ) {
		$attrs = self::strip_empty(
			[
				'label'        => self::str( $args, 'label', 'Textarea' ),
				'placeholder'  => self::str( $args, 'placeholder' ),
				'defaultValue' => self::str( $args, 'default_value' ),
				'required'     => self::bool( $args, 'required' ),
				'help'         => self::str( $args, 'help' ),
				'errorMsg'     => self::str( $args, 'error_message' ),
				'minLength'    => self::int_or_null( $args, 'min_length' ),
				'maxLength'    => self::int_or_null( $args, 'max_length' ),
				'rows'         => self::int_or_null( $args, 'rows', 4 ),
				'slug'         => self::slug_from_args( $args, 'textarea' ),
				'block_id'     => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/textarea', $attrs );
	}

	/**
	 * Build a srfm/dropdown (single-select or multi-select) block.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args. Expects `options` => list of strings.
	 * @return string
	 */
	public static function dropdown( array $args ) {
		$options = self::format_options( $args, 'label' );
		$attrs   = self::strip_empty(
			[
				'label'              => self::str( $args, 'label', 'Dropdown' ),
				'placeholder'        => self::str( $args, 'placeholder' ),
				'required'           => self::bool( $args, 'required' ),
				'multiSelect'        => self::bool( $args, 'multiple' ),
				'help'               => self::str( $args, 'help' ),
				'errorMsg'           => self::str( $args, 'error_message' ),
				'options'            => $options,
				'preselectedOptions' => self::array_or_null( $args, 'preselected' ),
				'slug'               => self::slug_from_args( $args, 'dropdown' ),
				'block_id'           => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/dropdown', $attrs );
	}

	/**
	 * Build a srfm/multi-choice (radio / multiple-choice) block.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args. Expects `options` => list of strings.
	 * @return string
	 */
	public static function multi_choice( array $args ) {
		$options = self::format_options( $args, 'optionTitle' );
		$attrs   = self::strip_empty(
			[
				'label'              => self::str( $args, 'label', 'Multi Choice' ),
				'required'           => self::bool( $args, 'required' ),
				'singleSelection'    => ! self::bool( $args, 'multiple' ),
				'help'               => self::str( $args, 'help' ),
				'errorMsg'           => self::str( $args, 'error_message' ),
				'options'            => $options,
				'preselectedOptions' => self::array_or_null( $args, 'preselected' ),
				'slug'               => self::slug_from_args( $args, 'multi-choice' ),
				'block_id'           => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/multi-choice', $attrs );
	}

	/**
	 * Build a srfm/checkbox block.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return string
	 */
	public static function checkbox( array $args ) {
		$attrs = self::strip_empty(
			[
				'label'    => self::str( $args, 'label', 'Checkbox' ),
				'required' => self::bool( $args, 'required' ),
				'checked'  => self::bool( $args, 'checked' ),
				'help'     => self::str( $args, 'help' ),
				'errorMsg' => self::str( $args, 'error_message' ),
				'slug'     => self::slug_from_args( $args, 'checkbox' ),
				'block_id' => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/checkbox', $attrs );
	}

	/**
	 * Build a srfm/gdpr block.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Field args. Expects `label` (consent text).
	 * @return string
	 */
	public static function gdpr( array $args ) {
		$attrs = self::strip_empty(
			[
				'label'    => self::str( $args, 'label', 'I consent to have this website store my submitted information so they can respond to my inquiry.' ),
				'checked'  => self::bool( $args, 'checked' ),
				'help'     => self::str( $args, 'help' ),
				'errorMsg' => self::str( $args, 'error_message' ),
				'slug'     => self::slug_from_args( $args, 'consent' ),
				'block_id' => self::block_id(),
			]
		);
		return self::serialize_block( 'srfm/gdpr', $attrs );
	}

	/**
	 * Build a srfm/address container block with its inner sub-fields.
	 *
	 * The free `srfm/address` block is an InnerBlocks container whose saved
	 * markup must carry the sub-fields, so they are emitted here as nested
	 * `srfm/input` blocks plus a Country `srfm/dropdown` whose options come
	 * from the server-readable `inc/fields/countries.json`.
	 *
	 * Args:
	 *  - `label`, `help`, `slug`, `block_id` (optional, else generated), `required`.
	 *  - `fields` (optional) list of sub-fields, each
	 *    `{key, label, required, placeholder, slug, block_id, options}`. The
	 *    `country` key becomes a dropdown (country list when `options` is
	 *    empty). When omitted, the native six-field template is used, with
	 *    child slugs derived as `<parent slug>-<key>` so they stay unique.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return string Block markup with innerBlocks.
	 */
	public static function address( array $args ) {
		$required    = self::bool( $args, 'required' );
		$parent_slug = self::slug_from_args( $args, 'address' );
		$block_id    = self::str( $args, 'block_id' );
		$attrs       = self::strip_empty(
			[
				'label'    => self::str( $args, 'label', 'Address' ),
				'help'     => self::str( $args, 'help' ),
				'slug'     => $parent_slug,
				'block_id' => '' !== $block_id ? $block_id : self::block_id(),
			]
		);

		$fields = isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : [];
		if ( empty( $fields ) ) {
			$defaults = [
				'address_line_1' => 'Address Line 1',
				'address_line_2' => 'Address Line 2',
				'city'           => 'City',
				'state'          => 'State',
				'zip'            => 'Postal Code',
				'country'        => 'Country',
			];
			foreach ( $defaults as $key => $label ) {
				$fields[] = [
					'key'      => $key,
					'label'    => $label,
					'required' => 'address_line_2' === $key ? false : $required,
				];
			}
		}

		$children = '';
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$key        = self::str( $field, 'key', 'field' );
			$child_slug = self::str( $field, 'slug' );
			$child_id   = self::str( $field, 'block_id' );
			$child      = [
				'label'       => self::str( $field, 'label', 'Field' ),
				'placeholder' => self::str( $field, 'placeholder' ),
				'required'    => self::bool( $field, 'required' ),
				'fieldWidth'  => 50,
				'slug'        => '' !== $child_slug ? $child_slug : $parent_slug . '-' . str_replace( '_', '-', sanitize_title( $key ) ),
				'block_id'    => '' !== $child_id ? $child_id : self::block_id(),
			];
			if ( 'country' === $key ) {
				$options          = isset( $field['options'] ) && is_array( $field['options'] ) && ! empty( $field['options'] )
					? self::format_options( $field, 'label' )
					: self::country_options();
				$child['options'] = $options;
				$children        .= "\t" . self::serialize_block( 'srfm/dropdown', self::strip_empty( $child ) );
				continue;
			}
			$children .= "\t" . self::serialize_block( 'srfm/input', self::strip_empty( $child ) );
		}

		$json = self::encode_attrs( $attrs );
		return "<!-- wp:srfm/address {$json} -->\n{$children}<!-- /wp:srfm/address -->\n";
	}

	/**
	 * Build a srfm/advanced-heading block (title + optional description).
	 *
	 * Both strings are run through `wp_kses_post()` because the heading block
	 * prints `headingTitle` / `headingDesc` without escaping.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $args Args: `label` (title), `description`, `align`, `tag`, `block_id`.
	 * @return string
	 */
	public static function heading( array $args ) {
		$title    = wp_kses_post( self::str( $args, 'label' ) );
		$desc     = wp_kses_post( self::str( $args, 'description' ) );
		$align    = self::str( $args, 'align', 'left' );
		$tag      = self::str( $args, 'tag', 'h3' );
		$block_id = self::str( $args, 'block_id' );
		$attrs    = [
			'block_id'           => '' !== $block_id ? $block_id : self::block_id(),
			'headingTitleToggle' => '' !== $title,
			'headingTitle'       => $title,
			'headingTag'         => in_array( $tag, [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ], true ) ? $tag : 'h3',
			'headingAlign'       => in_array( $align, [ 'left', 'center', 'right' ], true ) ? $align : 'left',
		];
		if ( '' !== $desc ) {
			$attrs['headingDescToggle'] = true;
			$attrs['headingDesc']       = $desc;
		}
		return self::serialize_block( 'srfm/advanced-heading', $attrs );
	}

	/**
	 * Merge attributes into the FIRST block opener of a markup string.
	 *
	 * Lets importers post-process emitter output (deterministic `block_id`,
	 * `fieldWidth`, `isConditionalLogic`, block-specific extras) without each
	 * emitter growing an arg for every attribute. The merged attributes are
	 * re-encoded with the same JSON_HEX_* flags as every emitter, so hostile
	 * strings still cannot terminate the block comment. Only the first opener
	 * is touched — inner blocks of a container are left as-is. Markup without
	 * a parseable opener is returned unchanged.
	 *
	 * @since 2.14.4
	 *
	 * @param string              $markup Serialized block markup.
	 * @param array<string,mixed> $attrs  Attributes to merge (override existing keys).
	 * @return string
	 */
	public static function merge_attrs( $markup, array $attrs ) {
		$markup = (string) $markup;
		if ( empty( $attrs ) || ! preg_match( '/<!--\s+wp:([a-z0-9-]+(?:\/[a-z0-9-]+)?)(\s+(\{.*?\}))?\s+(\/)?-->/s', $markup, $m, PREG_OFFSET_CAPTURE ) ) {
			return $markup;
		}
		$existing = [];
		if ( isset( $m[3] ) && is_array( $m[3] ) && '' !== $m[3][0] ) {
			$decoded = json_decode( $m[3][0], true );
			if ( ! is_array( $decoded ) ) {
				return $markup;
			}
			/**
			 * Decoded attributes.
			 *
			 * @var array<string,mixed> $existing
			 */
			$existing = $decoded;
		}
		$merged      = array_merge( $existing, $attrs );
		$self_close  = isset( $m[4] ) && is_array( $m[4] ) && '/' === $m[4][0];
		$replacement = '<!-- wp:' . $m[1][0] . ' ' . self::encode_attrs( $merged ) . ( $self_close ? ' /-->' : ' -->' );
		return substr_replace( $markup, $replacement, (int) $m[0][1], strlen( $m[0][0] ) );
	}

	/**
	 * Generate a deterministic Gutenberg-style block id.
	 *
	 * @since 2.11.0
	 *
	 * @return string An 8-character lowercase hex slug.
	 */
	public static function block_id() {
		return substr( md5( wp_generate_uuid4() ), 0, 8 );
	}

	/**
	 * ISO-2 (upper-case) → country name map from `inc/fields/countries.json`.
	 *
	 * @since 2.14.4
	 *
	 * @return array<string,string>
	 */
	public static function countries() {
		static $cache = null;
		if ( is_array( $cache ) ) {
			return $cache;
		}
		$cache = [];
		$path  = SRFM_DIR . 'inc/fields/countries.json';
		// Local bundled catalogue — wp_remote_get() is for remote URLs only.
		$raw  = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$list = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( is_array( $list ) ) {
			foreach ( $list as $entry ) {
				if ( is_array( $entry ) && isset( $entry['name'], $entry['code'] ) && is_string( $entry['name'] ) && is_string( $entry['code'] ) ) {
					$cache[ strtoupper( $entry['code'] ) ] = $entry['name'];
				}
			}
		}
		return $cache;
	}

	/**
	 * Serialize a self-closing Gutenberg block with the given name and attributes.
	 *
	 * @since 2.11.0
	 *
	 * @param string              $name  Block name (e.g. 'srfm/input').
	 * @param array<string,mixed> $attrs Block attributes.
	 * @return string Block markup.
	 */
	private static function serialize_block( $name, array $attrs ) {
		$json = self::encode_attrs( $attrs );
		return "<!-- wp:{$name} {$json} /-->\n";
	}

	/**
	 * JSON-encode block attributes for Gutenberg comment delimiter.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $attrs Attributes to encode.
	 * @return string JSON string, or '{}' if empty.
	 */
	private static function encode_attrs( array $attrs ) {
		if ( empty( $attrs ) ) {
			return '{}';
		}
		// JSON_HEX_TAG/AMP/APOS/QUOT escape <, >, &, ', " as < etc. so attacker-controlled
		// strings (e.g. a CF7 label containing `-->`) cannot terminate the surrounding HTML block
		// comment delimiter and inject markup. Mirrors what core's serialize_block() does.
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		$json  = wp_json_encode( $attrs, $flags );
		return is_string( $json ) ? $json : '{}';
	}

	/**
	 * Drop keys whose value is null, empty string, or empty array.
	 *
	 * Keeps zero-valued numbers and `false` booleans, which are meaningful.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $arr Attribute array.
	 * @return array<string,mixed>
	 */
	private static function strip_empty( array $arr ) {
		return array_filter(
			$arr,
			static function ( $v ) {
				if ( null === $v ) {
					return false;
				}
				if ( '' === $v ) {
					return false;
				}
				if ( is_array( $v ) && empty( $v ) ) {
					return false;
				}
				return true;
			}
		);
	}

	/**
	 * Fetch a string from args with a default.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args    Args.
	 * @param string              $key     Key to fetch.
	 * @param string              $default Default if missing/empty.
	 * @return string
	 */
	private static function str( array $args, $key, $default = '' ) {
		if ( ! isset( $args[ $key ] ) ) {
			return $default;
		}
		$v = $args[ $key ];
		if ( ! is_string( $v ) && ! is_numeric( $v ) ) {
			return $default;
		}
		return (string) $v;
	}

	/**
	 * Fetch a boolean from args.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Args.
	 * @param string              $key  Key.
	 * @return bool
	 */
	private static function bool( array $args, $key ) {
		return ! empty( $args[ $key ] );
	}

	/**
	 * Fetch an integer or return null if missing.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args    Args.
	 * @param string              $key     Key.
	 * @param int|null            $default Default if missing.
	 * @return int|null
	 */
	private static function int_or_null( array $args, $key, $default = null ) {
		if ( ! isset( $args[ $key ] ) || '' === $args[ $key ] ) {
			return $default;
		}
		if ( ! is_numeric( $args[ $key ] ) ) {
			return $default;
		}
		return (int) $args[ $key ];
	}

	/**
	 * Fetch an array or return null if missing.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args Args.
	 * @param string              $key  Key.
	 * @return array<int,mixed>|null
	 */
	private static function array_or_null( array $args, $key ) {
		if ( ! isset( $args[ $key ] ) || ! is_array( $args[ $key ] ) || empty( $args[ $key ] ) ) {
			return null;
		}
		return array_values( $args[ $key ] );
	}

	/**
	 * Convert a label string to a URL-safe slug, lowercased.
	 *
	 * @since 2.11.0
	 *
	 * @param string $label Source label.
	 * @return string Slug — falls back to 'field' if empty.
	 */
	private static function slugify( $label ) {
		$slug = sanitize_title( $label );
		return $slug ? $slug : 'field';
	}

	/**
	 * Resolve the block slug from `$args`, honoring an explicit `slug` override
	 * (used by importers that need to dedupe collisions across the form).
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args     Block args.
	 * @param string              $fallback Slug fallback when label is empty.
	 * @return string
	 */
	private static function slug_from_args( array $args, $fallback ) {
		$override = self::str( $args, 'slug' );
		if ( '' !== $override ) {
			return $override;
		}
		return self::slugify( self::str( $args, 'label', $fallback ) );
	}

	/**
	 * Format a list of source-plugin choices into SureForms dropdown/multi-choice
	 * option shape.
	 *
	 * @since 2.11.0
	 *
	 * @param array<string,mixed> $args     Field args containing 'options'.
	 * @param string              $label_key Either 'label' (dropdown) or 'optionTitle' (multi-choice).
	 * @return array<int,array<string,string>>
	 */
	private static function format_options( array $args, $label_key ) {
		if ( empty( $args['options'] ) || ! is_array( $args['options'] ) ) {
			return [
				[ $label_key => 'Option 1' ],
			];
		}
		$out = [];
		foreach ( $args['options'] as $opt ) {
			if ( is_string( $opt ) ) {
				$out[] = [ $label_key => $opt ];
				continue;
			}
			if ( is_array( $opt ) && isset( $opt['label'] ) ) {
				$out[] = [ $label_key => (string) $opt['label'] ];
			}
		}
		return empty( $out ) ? [ [ $label_key => 'Option 1' ] ] : $out;
	}

	/**
	 * Country dropdown options read from the bundled `inc/fields/countries.json`.
	 *
	 * @since 2.14.4
	 *
	 * @return array<int,array<string,string>>
	 */
	private static function country_options() {
		$out = [];
		foreach ( self::countries() as $name ) {
			$out[] = [ 'label' => $name ];
		}
		return empty( $out ) ? [ [ 'label' => 'Option 1' ] ] : $out;
	}
}
