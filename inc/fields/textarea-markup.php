<?php
/**
 * Sureforms Textarea Markup Class file.
 *
 * @package sureforms.
 * @since 0.0.1
 */

namespace SRFM\Inc\Fields;

use SRFM\Inc\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Sureforms Textarea Markup Class.
 *
 * @since 0.0.1
 */
class Textarea_Markup extends Base {
	/**
	 * Minimum length of text required for the textarea.
	 *
	 * @var string
	 * @since 2.8.2
	 */
	protected $min_length;

	/**
	 * HTML attribute string for the minimum length.
	 *
	 * @var string
	 * @since 2.8.2
	 */
	protected $min_length_attr;

	/**
	 * Maximum length of text allowed for the textarea.
	 *
	 * @var string
	 * @since 0.0.2
	 */
	protected $max_length;

	/**
	 * HTML attribute string for the maximum length.
	 *
	 * @var string
	 * @since 0.0.2
	 */
	protected $max_length_attr;

	/**
	 * HTML string for displaying the maximum length in the UI.
	 *
	 * @var string
	 * @since 0.0.2
	 */
	protected $max_length_html;

	/**
	 * Number of rows for the textarea.
	 *
	 * @var string
	 * @since 0.0.2
	 */
	protected $rows;

	/**
	 * HTML attribute string for the number of rows.
	 *
	 * @var string
	 * @since 0.0.2
	 */
	protected $rows_attr;

	/**
	 * Indicates whether the textarea is a rich text editor.
	 *
	 * @var bool
	 * @since 1.7.1
	 */
	protected $is_richtext;

	/**
	 * Read-only attribute for the textarea field.
	 *
	 * @var bool
	 * @since 1.7.2
	 */
	protected $read_only;

	/**
	 * Append random ID to the textarea for uniqueness.
	 *
	 * @var int
	 * @since 1.7.3
	 */
	protected $random_id;

	/**
	 * Initialize the properties based on block attributes.
	 *
	 * @param array<mixed> $attributes Block attributes.
	 * @since 0.0.2
	 */
	public function __construct( $attributes ) {
		$this->set_properties( $attributes );
		$this->set_input_label( __( 'Textarea', 'sureforms' ) );
		$this->set_error_msg( $attributes, 'srfm_textarea_block_required_text' );
		$this->slug        = 'textarea';
		$this->is_richtext = $attributes['isRichText'] ?? false;
		// Min-length only applies to plain textareas; the rich-text submission contains HTML markup.
		$this->min_length = $this->is_richtext ? '' : ( $attributes['minLength'] ?? '' );
		$this->max_length = $attributes['maxLength'] ?? '';
		// Misconfiguration guard — if min exceeds max, drop min so the form stays submittable.
		// The editor already warns the form-builder when this happens.
		if (
			'' !== $this->min_length &&
			'' !== $this->max_length &&
			(int) $this->min_length > (int) $this->max_length
		) {
			$this->min_length = '';
		}
		$this->rows      = $attributes['rows'] ?? '';
		$this->read_only = ! empty( trim( $this->default ) ) && $attributes['readOnly'];
		// html attributes.
		$this->min_length_attr = $this->min_length ? ' data-minlength="' . esc_attr( $this->min_length ) . '" ' : '';
		$this->max_length_attr = $this->max_length ? ' maxLength="' . esc_attr( $this->max_length ) . '" ' : '';
		$this->rows_attr       = $this->rows ? ' rows="' . esc_attr( $this->rows ) . '" ' : '';
		$this->max_length_html = '' !== $this->max_length ? '0/' . $this->max_length : '';
		$this->random_id       = wp_rand( 1000, 9999 );
		$this->set_unique_slug();
		$this->set_field_name( $this->unique_slug );
		$this->set_markup_properties( $this->input_label . '-' . $this->random_id, ! empty( $this->min_length ) );
		$this->set_aria_described_by();
		$this->set_label_as_placeholder( $this->input_label );
	}

	/**
	 * Render the sureforms textarea classic styling
	 *
	 * @since 0.0.2
	 * @return string|bool
	 */
	public function markup() {
		$classes = [
			'srfm-block-single',
			'srfm-block',
			'srfm-' . $this->slug . '-block',
			'srf-' . $this->slug . '-' . $this->block_id . '-block',
			$this->block_width,
			$this->class_name,
			$this->conditional_class,
			$this->is_richtext ? 'srfm-richtext' : '',
			$this->read_only ? 'srfm-read-only' : '',
		];

		$classes       = Helper::join_strings( $classes );
		$random_id     = $this->unique_slug . '-' . $this->random_id;
		$has_counter   = ! $this->is_richtext && ( '' !== $this->min_length || '' !== $this->max_length );
		$display_limit = $has_counter ? ( '' !== $this->max_length ? $this->max_length : $this->min_length ) : '';

		ob_start(); ?>
		<div data-block-id="<?php echo esc_attr( $this->block_id ); ?>" class="<?php echo esc_attr( $classes ); ?>">
			<?php echo wp_kses_post( $this->label_markup ); ?>
			<?php echo wp_kses_post( $this->help_markup ); ?>
			<div class="srfm-block-wrap">
				<textarea
					class="srfm-input-common srfm-input-<?php echo esc_attr( $this->slug ); ?>"
					name="<?php echo esc_attr( $this->field_name ); ?>"
					id="<?php echo esc_attr( $random_id ); ?>"
					<?php echo ! empty( $this->aria_described_by ) ? "aria-describedby='" . esc_attr( trim( $this->aria_described_by ) ) . "'" : ''; ?> data-srfm-error-target
					data-required="<?php echo esc_attr( $this->data_require_attr ); ?>" aria-required="<?php echo esc_attr( $this->data_require_attr ); ?>" <?php echo $this->min_length_attr . $this->max_length_attr . $this->rows_attr . $this->placeholder_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute fragments built with esc_attr() in Base::set_properties() and the constructor. ?>
					<?php echo $this->is_richtext ? 'data-is-richtext="true"' : ''; ?>
					<?php echo $this->read_only ? 'readonly' : ''; ?>
					><?php echo $this->is_richtext ? esc_textarea( $this->default ) : esc_html( $this->default ); // The editor parses a rich text default as HTML, so character references stored in it must stay encoded. Smart tag values are filled in later; textarea.js sanitizes those. ?></textarea>
				<?php if ( $this->is_richtext ) { ?>
				<div class="quill-editor-container">
					<div id="quill-<?php echo esc_attr( $random_id ); ?>"></div>
				</div>
				<?php } ?>
			</div>
			<div class="srfm-error-wrap">
				<?php echo wp_kses_post( $this->error_msg_markup ); ?>
				<?php if ( $has_counter ) { ?>
				<div class="srfm-char-counter-wrap">
					<span class="srfm-char-counter"
						data-counter-limit="<?php echo esc_attr( $display_limit ); ?>"
						<?php if ( '' !== $this->min_length ) { ?>
						data-counter-min="<?php echo esc_attr( $this->min_length ); ?>"
						<?php } ?>
						aria-live="polite"
					>0/<?php echo esc_html( $display_limit ); ?></span>
				</div>
				<?php } ?>
			</div>
		</div>

		<?php
		return ob_get_clean();
	}
}
