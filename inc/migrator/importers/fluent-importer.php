<?php
/**
 * Fluent Forms importer — translates Fluent Forms (free + Pro) forms and their
 * settings into SureForms block markup and form metas.
 *
 * Fluent keeps every form in `{prefix}fluentform_forms` (field tree as JSON in
 * `form_fields`) and its settings in `{prefix}fluentform_form_meta` (one row
 * per key; `notifications` / `confirmations` repeat). Both are read directly
 * with $wpdb, so the import works even after Fluent Forms is deactivated or
 * deleted — Fluent ships no uninstall routine, the tables persist.
 *
 * Design notes (see the migration plan):
 *  - Block ids are deterministic: `substr( md5( "fluent:{form}:{name}[:{sub}]" ), 0, 8 )`,
 *    so a re-import keeps ids stable for already-imported entries and CL.
 *  - A per-form field map (`_srfm_migrator_field_map`) is persisted for the
 *    follow-up entries import.
 *  - Container columns become per-block `fieldWidth`, not `core/columns`.
 *  - Every CL target gets `isConditionalLogic: true` so the editor keeps the rules.
 *  - Settings are translated during `build_form_content()` so dry runs list
 *    meta-level notes too.
 *
 * @package sureforms
 * @since   2.14.4
 */

namespace SRFM\Inc\Migrator\Importers;

use SRFM\Inc\Migrator\Base_Migrator;
use SRFM\Inc\Migrator\Block_Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fluent_Importer
 *
 * @since 2.14.4
 */
class Fluent_Importer extends Base_Migrator {
	/**
	 * Recursion guard for containers / accordions / repeaters.
	 *
	 * @since 2.14.4
	 */
	private const MAX_NESTING_DEPTH = 5;

	/**
	 * Cap on OR-groups produced when container CL cascades onto a child.
	 *
	 * @since 2.14.4
	 */
	private const MAX_CL_GROUPS = 50;

	/**
	 * Fluent CL operator → SureForms field-CL operator.
	 *
	 * @since 2.14.4
	 */
	private const OPERATOR_MAP = [
		'='             => '==',
		'!='            => '!=',
		'>'             => '>',
		'<'             => '<',
		'>='            => '>=',
		'<='            => '<=',
		'contains'      => 'includes',
		'doNotContains' => '!includes',
		'startsWith'    => 'startWith',
		'endsWith'      => 'endWith',
		'test_regex'    => 'matchesPattern',
	];

	/**
	 * Fluent CL operator → date/time-picker operator.
	 *
	 * @since 2.14.4
	 */
	private const DATE_OPERATOR_MAP = [
		'>'  => 'isAfter',
		'<'  => 'isBefore',
		'>=' => 'isOnOrAfter',
		'<=' => 'isOnOrBefore',
	];

	/**
	 * Fluent CL operator → SureForms Pro email / confirmation rule operator.
	 *
	 * @since 2.14.4
	 */
	private const RULE_OPERATOR_MAP = [
		'='             => '_EQUAL_',
		'!='            => '_NOT_EQUAL_',
		'>'             => '_GREATER_',
		'>='            => '_GREATER_OR_EQUAL_',
		'<'             => '_LESSER_',
		'<='            => '_LESSER_OR_EQUAL_',
		'contains'      => '_CONTAINS_',
		'doNotContains' => '_NOT_CONTAINS_',
		'startsWith'    => '_STARTS_WITH_',
		'endsWith'      => '_ENDS_WITH_',
		'test_regex'    => '_REGEX_',
	];

	/**
	 * Allowed SureForms `fieldWidth` values.
	 *
	 * @since 2.14.4
	 */
	private const WIDTHS = [ 100, 75, 66.66, 50, 33.33, 25 ];

	/**
	 * Pro's per-form login / password / IP / country / keyword restriction meta.
	 *
	 * @since 2.14.4
	 */
	private const RESTRICTION_META = '_srfm_additional_form_restriction';

	/**
	 * Meta recording which metas the last import of a form wrote, so a
	 * re-import only clears settings it created itself.
	 *
	 * @since 2.14.4
	 */
	private const WRITTEN_META = '_srfm_migrator_written_metas';

	/**
	 * Form metas that come only from Fluent. On re-import (update) any of
	 * these the new import does not produce is deleted, so a setting removed
	 * in Fluent falls back to the SureForms default instead of lingering.
	 *
	 * @since 2.14.4
	 */
	private const OWNED_METAS = [
		'_srfm_conditional_confirmation',
		'_srfm_conditional_logic',
		'_srfm_email_conditional_meta',
		'_srfm_email_notification',
		'_srfm_form_confirmation',
		'_srfm_migrator_field_map',
		'_srfm_page_break_settings',
		'_srfm_submit_button_text',
		self::WRITTEN_META,
	];

	/**
	 * Form metas an admin may also set in SureForms after importing. A
	 * re-import clears one only when the previous import wrote it (see
	 * WRITTEN_META); otherwise the admin's choice is kept.
	 *
	 * @since 2.14.4
	 */
	private const SHARED_METAS = [
		'_srfm_captcha_security_type',
		'_srfm_compliance',
		'_srfm_form_recaptcha',
		'_srfm_form_restriction',
		'_srfm_recurring_entry_limit',
	];

	/**
	 * What builds without WRITTEN_META treated as owned (and so may have
	 * written), used for forms they imported.
	 *
	 * @since 2.14.4
	 */
	private const LEGACY_WRITTEN = [
		'_srfm_additional_form_restriction',
		'_srfm_captcha_security_type',
		'_srfm_compliance',
		'_srfm_form_recaptcha',
		'_srfm_form_restriction',
		'_srfm_recurring_entry_limit',
	];

	/**
	 * Request-scoped cache for exist().
	 *
	 * @var bool|null
	 */
	private $exist_cache = null;

	/**
	 * Current source form id.
	 *
	 * @var int
	 */
	private $src_id = 0;

	/**
	 * Current source form title.
	 *
	 * @var string
	 */
	private $src_title = '';

	/**
	 * Top-level markup segments for the current form (one block each).
	 *
	 * @var array<int,string>
	 */
	private $segments = [];

	/**
	 * Block ids already used in the current form.
	 *
	 * @var array<string,int>
	 */
	private $used_block_ids = [];

	/**
	 * CL / smart-code reference index: Fluent ref (`dropdown`, `names[first_name]`) → target info.
	 *
	 * @var array<string,array{block_id:string,slug:string,bucket:string,options:array<int|string,string>,label:string,multiple?:bool}>
	 */
	private $refs = [];

	/**
	 * Persisted field map (`_srfm_migrator_field_map`).
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private $field_map = [];

	/**
	 * Pending field CL: segment indexes + Fluent condition groups (OR of ANDs).
	 *
	 * @var array<int,array{segments:array<int,int>,groups:array<int,array<int,array<string,mixed>>>,label:string}>
	 */
	private $pending_cl = [];

	/**
	 * Pending calculation formulas: segment index → raw Fluent formula.
	 *
	 * @var array<int,string>
	 */
	private $pending_calc = [];

	/**
	 * Decimal places per pending calculation (segment index → places).
	 *
	 * @var array<int,int>
	 */
	private $pending_round = [];

	/**
	 * Fluent step titles (stepsWrapper.stepStart.settings.step_titles).
	 *
	 * @var array<int,string>
	 */
	private $step_titles = [];

	/**
	 * Number of page breaks emitted.
	 *
	 * @var int
	 */
	private $page_breaks = 0;

	/**
	 * Number of form_step elements seen.
	 *
	 * @var int
	 */
	private $steps_seen = 0;

	/**
	 * Next / previous button text from the first step boundary.
	 *
	 * @var array{next:string,back:string}
	 */
	private $step_buttons = [
		'next' => '',
		'back' => '',
	];

	/**
	 * Captcha element found in the form (`recaptcha`, `hcaptcha`, `turnstile`).
	 *
	 * @var string
	 */
	private $captcha = '';

	/**
	 * Submit button text.
	 *
	 * @var string
	 */
	private $submit_label = '';

	/**
	 * Submit button alignment from Fluent (`left` / `center` / `right`).
	 *
	 * @var string
	 */
	private $submit_align = '';

	/**
	 * Fluent's "require login" setting, applied once the form post exists
	 * (see apply_login_restriction()); null when the form has none.
	 *
	 * @var array{message:string}|null
	 */
	private $login_restriction = null;

	/**
	 * Smart codes removed during translation (deduped per form).
	 *
	 * @var array<string,int>
	 */
	private $dropped_codes = [];

	/**
	 * Whether any field puts its label beside the input (no SureForms equivalent).
	 *
	 * @var bool
	 */
	private $side_labels = false;

	/**
	 * Whether the form has a Payment Method field. Fluent then holds back
	 * `payment_success` notifications until the payment settles; payments
	 * are not imported, so those notifications must not send on submit.
	 *
	 * @var bool
	 */
	private $has_payment_method = false;

	/**
	 * Whether Fluent requires login but the restriction meta is not
	 * registered (SureForms Pro inactive). An existing restriction row is
	 * then left exactly as it is.
	 *
	 * @var bool
	 */
	private $login_unavailable = false;

	/**
	 * Fluent's IP / country / keyword restrictions, as slices of the Pro
	 * restriction meta (`ip`, `country`, `keyword`), merged after the post
	 * exists (see apply_guard_slices()).
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private $guard_slices = [];

	/**
	 * Whether Fluent has IP / country / keyword restrictions but the
	 * restriction meta is not registered (Premium inactive).
	 *
	 * @var bool
	 */
	private $guards_unavailable = false;

	/**
	 * Metas computed during build_form_content() for get_form_metas().
	 *
	 * @var array<string,mixed>
	 */
	private $metas = [];

	/**
	 * Set source identifiers.
	 *
	 * @since 2.14.4
	 */
	public function __construct() {
		$this->key   = 'fluent';
		$this->title = __( 'Fluent Forms', 'sureforms' );
	}

	/**
	 * Whether Fluent Forms data is available: the plugin is active, or its
	 * forms table still exists with at least one row (plugin deactivated or
	 * deleted). Cached per importer instance (one per request).
	 *
	 * @since 2.14.4
	 *
	 * @return bool
	 */
	public function exist() {
		if ( null !== $this->exist_cache ) {
			return $this->exist_cache;
		}
		if ( defined( 'FLUENTFORM' ) || function_exists( 'wpFluentForm' ) ) {
			$this->exist_cache = true;
			return true;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off detection probe.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $found !== $table ) {
			$this->exist_cache = false;
			return false;
		}
		// Table name is $wpdb->prefix + a literal; no user input.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_rows          = $wpdb->get_var( 'SELECT 1 FROM ' . esc_sql( $table ) . ' LIMIT 1' );
		$this->exist_cache = null !== $has_rows;
		return $this->exist_cache;
	}

	/**
	 * Fluent element → template method for the elements Free can render.
	 * Pro-only targets are also named here (Free asks the
	 * `srfm_migrator_block_template` filter for them); the map is extended
	 * through `srfm_migrator_tag_to_template_map`.
	 *
	 * @since 2.14.4
	 *
	 * @return array<string,string>
	 */
	public function default_field_map() {
		return [
			'input_text'         => 'input',
			'input_email'        => 'email',
			'textarea'           => 'textarea',
			'rich_text_input'    => 'textarea',
			'input_number'       => 'number',
			'input_url'          => 'url',
			'phone'              => 'phone',
			'select'             => 'dropdown',
			'select_country'     => 'dropdown',
			'dynamic_field'      => 'dropdown',
			'cpt_selection'      => 'dropdown',
			'input_radio'        => 'multi_choice',
			'input_checkbox'     => 'multi_choice',
			'input_password'     => 'input',
			'color_picker'       => 'input',
			'input_date'         => 'date_picker',
			'input_hidden'       => 'hidden_field',
			'input_file'         => 'upload',
			'input_image'        => 'upload',
			'ratings'            => 'rating',
			'net_promoter_score' => 'nps',
			'rangeslider'        => 'slider',
			'custom_html'        => 'html_block',
			'signature'          => 'signature',
		];
	}

	/**
	 * List Fluent forms — id + title only (the listing endpoint runs this for
	 * every source, so the heavy JSON is loaded lazily in build_form_content).
	 *
	 * @since 2.14.4
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_source_forms() {
		if ( ! $this->exist() ) {
			return [];
		}
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return [];
		}
		// Table name is $wpdb->prefix + a literal; no user input.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( 'SELECT id, title FROM ' . esc_sql( $table ) . ' ORDER BY id ASC', ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return [];
		}
		$out = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[] = [
				'id'   => (int) self::s( $row['id'] ?? 0 ),
				'name' => self::s( $row['title'] ?? '' ),
			];
		}
		return $out;
	}

	/**
	 * Fluent form id.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $form Source descriptor.
	 * @return int
	 */
	protected function get_source_form_id( array $form ) {
		return isset( $form['id'] ) && is_numeric( $form['id'] ) ? (int) $form['id'] : 0;
	}

	/**
	 * Fluent form title.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $form Source descriptor.
	 * @return string
	 */
	protected function get_source_form_name( array $form ) {
		$name = self::s( $form['name'] ?? '' );
		return '' !== $name ? $name : __( '(untitled Fluent form)', 'sureforms' );
	}

	/**
	 * Translate one Fluent form into block markup, and translate its settings
	 * (cached for get_form_metas) so dry runs surface meta-level notes too.
	 *
	 * The descriptor may be pre-hydrated with `form_fields` (JSON string or
	 * array) and `meta` (meta_key → value|list); otherwise both are loaded
	 * from Fluent's tables.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $form Source descriptor.
	 * @return string
	 */
	protected function build_form_content( array $form ) {
		$this->reset_form_state( $form );

		$fields_raw = array_key_exists( 'form_fields', $form ) ? $form['form_fields'] : $this->load_form_fields( $this->src_id );
		$data       = is_array( $fields_raw ) ? $fields_raw : json_decode( self::s( $fields_raw ), true );
		if ( ! is_array( $data ) ) {
			return '';
		}

		/**
		 * Filter the decoded Fluent `form_fields` tree before iteration.
		 *
		 * @since 2.14.4
		 *
		 * @param array<string,mixed> $data Decoded form_fields (`fields`, `submitButton`, `stepsWrapper`).
		 * @param string              $key  Migrator source key (`fluent`).
		 * @param array<string,mixed> $form Source descriptor.
		 */
		$data = (array) apply_filters( 'srfm_migrator_preprocess_template', $data, $this->key, $form );

		$steps_start        = self::a( self::get( $data, 'stepsWrapper.stepStart.settings' ) );
		$this->step_titles  = array_values( array_map( [ self::class, 's' ], self::a( $steps_start['step_titles'] ?? [] ) ) );
		$this->submit_label = self::s( self::get( $data, 'submitButton.settings.button_ui.text' ) );
		$this->submit_align = self::s( self::get( $data, 'submitButton.settings.align' ) );

		$ctx = [
			'width' => 100.0,
			'cl'    => null,
			'depth' => 0,
		];
		foreach ( self::a( $data['fields'] ?? [] ) as $element ) {
			if ( is_array( $element ) ) {
				$this->emit_element( $element, $ctx );
			}
		}

		$this->resolve_calculations();
		$cl_meta = $this->resolve_conditional_logic();

		$meta_raw    = array_key_exists( 'meta', $form ) ? self::a( $form['meta'] ) : $this->load_form_meta( $this->src_id );
		$this->metas = $this->translate_settings( $meta_raw, $steps_start );
		if ( ! empty( $cl_meta ) ) {
			$this->metas['_srfm_conditional_logic'] = $cl_meta;
		}
		if ( ! empty( $this->dropped_codes ) ) {
			$this->note(
				sprintf(
					/* translators: %s: comma-separated list of Fluent smart codes. */
					__( 'smart codes with no SureForms equivalent were removed: %s', 'sureforms' ),
					implode( ', ', array_keys( $this->dropped_codes ) )
				)
			);
		}

		return implode( '', $this->segments );
	}

	/**
	 * Return the metas computed by build_form_content(), plus the persisted
	 * field map. Every value is `wp_slash()`ed because `meta_input` goes
	 * through `update_metadata()`, which unslashes (JSON-string metas would
	 * otherwise lose their escapes).
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $form Source descriptor.
	 * @return array<string,mixed>
	 */
	protected function get_form_metas( array $form ) {
		unset( $form );
		$metas                             = $this->metas;
		$metas['_srfm_submit_button_text'] = '' !== $this->submit_label ? $this->submit_label : __( 'Submit', 'sureforms' );
		if ( in_array( $this->submit_align, [ 'center', 'right' ], true ) ) {
			// Left is SureForms' default. The renderer reads the alignment from
			// the styling meta, so start from its registered default.
			$registered                         = get_registered_meta_keys( 'post', SRFM_FORMS_POST_TYPE );
			$styling                            = self::a( $registered['_srfm_forms_styling']['default'] ?? [] );
			$styling['submit_button_alignment'] = $this->submit_align;
			$metas['_srfm_forms_styling']       = $styling;
		}
		$metas['_srfm_migrator_field_map'] = $this->field_map;

		$written = array_keys( $metas );
		if ( null !== $this->login_restriction || $this->login_unavailable || ! empty( $this->guard_slices ) ) {
			$written[] = self::RESTRICTION_META;
		}
		foreach ( array_keys( $this->guard_slices ) as $slice ) {
			$written[] = self::RESTRICTION_META . ':' . $slice;
		}
		$metas[ self::WRITTEN_META ] = array_values( array_diff( $written, [ '_srfm_migrator_field_map' ] ) );

		$slashed = wp_slash( $metas );
		return is_array( $slashed ) ? $slashed : $metas;
	}

	/**
	 * Re-import: drop metas the new import no longer produces, keep what the
	 * admin set in SureForms, then update as usual (meta_input only ever
	 * writes the keys it is given).
	 *
	 * - OWNED_METAS come only from Fluent and are cleared when absent.
	 * - SHARED_METAS are cleared only if the previous import wrote them.
	 * - The restriction meta is never deleted: login is switched on or off
	 *   inside it, keeping password / IP / country / keyword settings.
	 * - Styling is merged: only the submit alignment is changed.
	 *
	 * @since 2.14.4
	 *
	 * @param int                 $post_id Existing post id.
	 * @param array<string,mixed> $form    Source form descriptor.
	 * @param string              $markup  New post_content.
	 * @param array<string,mixed> $metas   Meta payload.
	 * @return int
	 */
	protected function update_form_post( $post_id, array $form, $markup, array $metas = [] ) {
		$post_id  = (int) $post_id;
		$previous = metadata_exists( 'post', $post_id, self::WRITTEN_META )
			? array_map( static fn( $v ) => self::s( $v ), self::a( get_post_meta( $post_id, self::WRITTEN_META, true ) ) )
			: self::LEGACY_WRITTEN;

		$clear = array_merge(
			array_diff( self::OWNED_METAS, array_keys( $metas ) ),
			array_diff( array_intersect( self::SHARED_METAS, $previous ), array_keys( $metas ) )
		);
		foreach ( $clear as $key ) {
			delete_post_meta( $post_id, $key );
		}

		$metas = $this->merge_styling( $post_id, $metas, in_array( '_srfm_forms_styling', $previous, true ) );

		if ( $this->guards_unavailable ) {
			// Slices an earlier import wrote stay owned, so a later re-import
			// with Premium active can still turn them off.
			$owned = array_filter( $previous, static fn( $k ) => 0 === strpos( $k, self::RESTRICTION_META . ':' ) );
			if ( ! empty( $owned ) ) {
				$metas[ self::WRITTEN_META ] = array_values( array_unique( array_merge( self::a( $metas[ self::WRITTEN_META ] ?? [] ), $owned, [ self::RESTRICTION_META ] ) ) );
			}
		}

		$updated = parent::update_form_post( $post_id, $form, $markup, $metas );
		if ( $updated ) {
			$this->apply_login_restriction( $updated, in_array( self::RESTRICTION_META, $previous, true ) );
			$this->apply_guard_slices( $updated, $previous );
		}
		return $updated;
	}

	/**
	 * Insert, then apply the login restriction (it needs the post to exist).
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $form        Source form descriptor.
	 * @param string              $markup      Block markup.
	 * @param array<string,mixed> $metas       Meta payload.
	 * @param string              $post_status `draft` / `publish`.
	 * @return int
	 */
	protected function insert_form_post( array $form, $markup, array $metas = [], $post_status = 'publish' ) {
		$post_id = parent::insert_form_post( $form, $markup, $metas, $post_status );
		if ( $post_id ) {
			$this->apply_login_restriction( $post_id );
			$this->apply_guard_slices( $post_id, [] );
		}
		return $post_id;
	}

	/**
	 * Whether the active SureForms Pro evaluates `_IN_` / `_NOT_IN_` (added
	 * in 2.7.1; older builds treat unknown operators as a match).
	 *
	 * @since 2.14.4
	 *
	 * @return bool
	 */
	protected function in_operators_available() {
		return defined( 'SRFM_PRO_VER' ) && version_compare( (string) SRFM_PRO_VER, '2.7.1', '>=' );
	}

	/**
	 * Whether SureForms Premium is active but predates its Fluent overlay.
	 *
	 * @since 2.14.4
	 *
	 * @return bool
	 */
	protected function premium_outdated() {
		return defined( 'SRFM_PRO_VER' ) && ! class_exists( 'SRFM_Pro\\Inc\\Extensions\\Migrator_Fluent' );
	}

	/**
	 * Merge Fluent's IP / country / keyword slices into the form's current
	 * restriction value (read through get_post_meta() so Premium's site-wide
	 * defaults are kept, as for login). A slice the previous import wrote
	 * that Fluent no longer has is switched off; the rest of the row stays.
	 * Nothing is touched while Premium is inactive.
	 *
	 * @since 2.14.4
	 *
	 * @param int               $post_id  Form post id.
	 * @param array<int,string> $previous What the previous import wrote.
	 * @return void
	 */
	private function apply_guard_slices( $post_id, array $previous ) {
		if ( $this->guards_unavailable ) {
			return;
		}
		$post_id = (int) $post_id;
		$stale   = [];
		foreach ( [ 'ip', 'country', 'keyword' ] as $slice ) {
			if ( ! isset( $this->guard_slices[ $slice ] ) && in_array( self::RESTRICTION_META . ':' . $slice, $previous, true ) ) {
				$stale[] = $slice;
			}
		}
		if ( empty( $this->guard_slices ) && ( empty( $stale ) || ! metadata_exists( 'post', $post_id, self::RESTRICTION_META ) ) ) {
			return;
		}
		$data = json_decode( self::s( get_post_meta( $post_id, self::RESTRICTION_META, true ) ), true );
		$data = is_array( $data ) ? $data : [];
		foreach ( $this->guard_slices as $slice => $values ) {
			$data[ $slice ] = array_merge( self::a( $data[ $slice ] ?? [] ), $values );
		}
		foreach ( $stale as $slice ) {
			if ( is_array( $data[ $slice ] ?? null ) ) {
				$data[ $slice ]['status'] = false;
			}
		}
		update_post_meta( $post_id, self::RESTRICTION_META, wp_slash( (string) wp_json_encode( $data ) ) );
	}

	/**
	 * Keep the form's current styling on re-import and change only the submit
	 * alignment. When the previous import set an alignment and Fluent is back
	 * to left (no styling produced), the alignment is reset to left.
	 *
	 * @since 2.14.4
	 *
	 * @param int                 $post_id       Existing post id.
	 * @param array<string,mixed> $metas         Meta payload (slashed).
	 * @param bool                $previous_wrote Whether the previous import wrote the styling.
	 * @return array<string,mixed>
	 */
	private function merge_styling( $post_id, array $metas, $previous_wrote ) {
		$current = get_post_meta( $post_id, '_srfm_forms_styling', true );
		if ( ! is_array( $current ) || empty( $current ) ) {
			return $metas;
		}
		if ( isset( $metas['_srfm_forms_styling'] ) ) {
			$align = '' !== $this->submit_align ? $this->submit_align : 'left';
		} elseif ( $previous_wrote ) {
			$align = 'left';
		} else {
			return $metas;
		}
		$current['submit_button_alignment'] = $align;
		$slashed                            = wp_slash( $current );
		$metas['_srfm_forms_styling']       = is_array( $slashed ) ? $slashed : $current;
		return $metas;
	}

	/**
	 * Turn on the login restriction on top of the form's current
	 * `_srfm_additional_form_restriction` value.
	 *
	 * Reading it through get_post_meta() matters: for a form with no row yet,
	 * the read returns Pro's registered default with the site-wide IP /
	 * country / keyword settings over it (Advanced_Restriction_Defaults hooks
	 * `default_post_metadata`). Writing only `{"login":…}` would create a row
	 * without them, and the form would silently lose those restrictions. On a
	 * re-import the read returns the admin's saved value, which is kept.
	 *
	 * When Fluent no longer requires login but the previous import turned it
	 * on, only `login.status` is switched off; the rest of the row stays.
	 *
	 * @since 2.14.4
	 *
	 * @param int  $post_id        Form post id.
	 * @param bool $previous_wrote Whether the previous import wrote the login restriction.
	 * @return void
	 */
	private function apply_login_restriction( $post_id, $previous_wrote = false ) {
		if ( null === $this->login_restriction ) {
			// Fluent still requires login and only Pro is missing: switching
			// login off here would open the form once Pro is back.
			if ( $this->login_unavailable || ! $previous_wrote || ! metadata_exists( 'post', (int) $post_id, self::RESTRICTION_META ) ) {
				return;
			}
			$row   = json_decode( self::s( get_post_meta( (int) $post_id, self::RESTRICTION_META, true ) ), true );
			$login = is_array( $row ) ? self::a( $row['login'] ?? [] ) : [];
			if ( ! is_array( $row ) || empty( $login['status'] ) ) {
				return;
			}
			$login['status'] = false;
			$row['login']    = $login;
			update_post_meta( (int) $post_id, self::RESTRICTION_META, wp_slash( (string) wp_json_encode( $row ) ) );
			return;
		}
		$current = json_decode( self::s( get_post_meta( (int) $post_id, self::RESTRICTION_META, true ) ), true );
		$data    = is_array( $current ) ? $current : [];
		$login   = self::a( $data['login'] ?? [] );

		$message = $this->login_restriction['message'];
		if ( '' === $message ) {
			$message = self::s( $login['message'] ?? '' );
		}
		if ( '' === $message ) {
			$registered = get_registered_meta_keys( 'post', SRFM_FORMS_POST_TYPE );
			$default    = json_decode( self::s( $registered[ self::RESTRICTION_META ]['default'] ?? '' ), true );
			$message    = self::s( self::get( self::a( $default ), 'login.message' ) );
		}

		$data['login'] = array_merge(
			$login,
			[
				'status'  => true,
				'message' => $message,
			]
		);
		update_post_meta( (int) $post_id, self::RESTRICTION_META, wp_slash( (string) wp_json_encode( $data ) ) );
	}

	// -------------------------------------------------------------------------
	// Loading.
	// -------------------------------------------------------------------------

	/**
	 * Reset per-form state.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $form Source descriptor.
	 * @return void
	 */
	private function reset_form_state( array $form ) {
		$this->used_slugs         = [];
		$this->src_id             = $this->get_source_form_id( $form );
		$this->src_title          = $this->get_source_form_name( $form );
		$this->segments           = [];
		$this->used_block_ids     = [];
		$this->refs               = [];
		$this->field_map          = [];
		$this->pending_cl         = [];
		$this->pending_calc       = [];
		$this->pending_round      = [];
		$this->step_titles        = [];
		$this->page_breaks        = 0;
		$this->steps_seen         = 0;
		$this->step_buttons       = [
			'next' => '',
			'back' => '',
		];
		$this->captcha            = '';
		$this->submit_label       = '';
		$this->submit_align       = '';
		$this->login_restriction  = null;
		$this->dropped_codes      = [];
		$this->side_labels        = false;
		$this->has_payment_method = false;
		$this->login_unavailable  = false;
		$this->guard_slices       = [];
		$this->guards_unavailable = false;
		$this->metas              = [];
	}

	/**
	 * Load `form_fields` JSON for one form.
	 *
	 * @since 2.14.4
	 *
	 * @param int $form_id Fluent form id.
	 * @return string
	 */
	private function load_form_fields( $form_id ) {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'fluentform_forms' );
		// Table name is $wpdb->prefix + a literal (esc_sql'd); the id is prepared.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT form_fields FROM {$table} WHERE id = %d", (int) $form_id ) );
		return self::s( $value );
	}

	/**
	 * Load and group `fluentform_form_meta` rows for one form. Repeating keys
	 * (`notifications`, `confirmations`, feeds) become lists; JSON values are
	 * decoded, scalars stay strings.
	 *
	 * @since 2.14.4
	 *
	 * @param int $form_id Fluent form id.
	 * @return array<string,mixed>
	 */
	private function load_form_meta( $form_id ) {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'fluentform_form_meta' );
		// `revision` rows hold full form snapshots and are never read; skip
		// them rather than load and decode each one.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, value FROM {$table} WHERE form_id = %d AND meta_key <> 'revision' ORDER BY id ASC", (int) $form_id ), ARRAY_A );
		$out  = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key   = self::s( $row['meta_key'] ?? '' );
			$raw   = self::s( $row['value'] ?? '' );
			$value = json_decode( $raw, true );
			$value = null === $value ? $raw : $value;
			if ( '' === $key ) {
				continue;
			}
			if ( $this->is_repeating_meta( $key ) ) {
				$list        = self::a( $out[ $key ] ?? [] );
				$list[]      = $value;
				$out[ $key ] = $list;
				continue;
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * Whether a Fluent meta key holds one row per item.
	 *
	 * @since 2.14.4
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private function is_repeating_meta( $key ) {
		return in_array( $key, [ 'notifications', 'confirmations', 'postFeeds', 'slack' ], true )
			|| (bool) preg_match( '/_feeds?$/', $key );
	}

	// -------------------------------------------------------------------------
	// Field emission.
	// -------------------------------------------------------------------------

	/**
	 * Translate one Fluent element (recursing into containers).
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el  Fluent element.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx Context.
	 * @return void
	 */
	private function emit_element( array $el, array $ctx ) {
		$type     = $this->normalise_element( self::s( $el['element'] ?? '' ) );
		$settings = self::a( $el['settings'] ?? [] );
		$label    = $this->label_of( $el );

		if ( $ctx['depth'] > self::MAX_NESTING_DEPTH ) {
			$this->note_field( __( 'Nested field', 'sureforms' ), $label );
			return;
		}

		if ( in_array( self::s( $settings['label_placement'] ?? '' ), [ 'left', 'right' ], true ) ) {
			$this->side_labels = true;
		}
		if ( 'payment_method' === self::s( $el['element'] ?? '' ) ) {
			$this->has_payment_method = true;
		}

		$own_groups = $this->fluent_groups( $settings['conditional_logics'] ?? [] );
		$groups     = $this->combine_groups( $own_groups, $ctx['cl'], $label );

		switch ( $type ) {
			case '':
				return;
			case 'container':
			case 'accordion':
				if ( 'accordion' === $type ) {
					$this->note_field( __( 'Accordion (children imported without the accordion)', 'sureforms' ), $label );
				}
				$this->emit_container( $el, $ctx, $groups );
				return;
			case 'recaptcha':
			case 'hcaptcha':
			case 'turnstile':
				$this->captcha = $type;
				return;
			case 'custom_submit_button':
				$text = self::s( self::get( $settings, 'button_ui.text' ) );
				if ( '' !== $text ) {
					$this->submit_label = $text;
				}
				if ( '' !== self::s( $settings['align'] ?? '' ) ) {
					$this->submit_align = self::s( $settings['align'] );
				}
				return;
			case 'form_step':
				$this->emit_step( $el );
				return;
			case 'input_name':
				$this->track_cl( $this->emit_name( $el, $ctx ), $groups, $label );
				return;
			case 'address':
				$this->track_cl( $this->emit_address( $el, $ctx ), $groups, $label );
				return;
			case 'tabular_grid':
				$this->track_cl( $this->emit_grid( $el, $ctx ), $groups, $label );
				return;
			case 'section_break':
				$this->track_cl( $this->emit_section( $el, $ctx ), $groups, $label );
				return;
			case 'terms_and_condition':
			case 'gdpr_agreement':
				$this->track_cl( $this->emit_consent( $el, $type, $ctx ), $groups, $label );
				return;
			case 'repeater_field':
			case 'repeater_container':
				$this->track_cl( $this->emit_repeater( $el, $ctx ), $groups, $label );
				return;
		}

		$unsupported = $this->unsupported_label( $type );
		if ( '' !== $unsupported ) {
			$this->note_field( $unsupported, $label );
			return;
		}

		$this->track_cl( $this->emit_simple( $el, $type, $ctx ), $groups, $label );
	}

	/**
	 * Flatten a container's columns row-wise, giving each child the column width.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el     Container element.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx    Context.
	 * @param array<int,array<int,array<string,mixed>>>|null                                 $groups Container CL (cascades to children).
	 * @return void
	 */
	private function emit_container( array $el, array $ctx, $groups ) {
		$columns = self::a( $el['columns'] ?? [] );
		if ( empty( $columns ) && isset( $el['fields'] ) ) {
			$columns = [
				[
					'width'  => 100,
					'fields' => $el['fields'],
				],
			];
		}
		$col_count = max( 1, count( $columns ) );
		$cells     = [];
		$max_rows  = 0;
		foreach ( array_values( $columns ) as $ci => $column ) {
			$column       = self::a( $column );
			$width        = is_numeric( $column['width'] ?? null ) && (float) $column['width'] > 0 ? (float) $column['width'] : 100 / $col_count;
			$fields       = array_values( self::a( $column['fields'] ?? [] ) );
			$cells[ $ci ] = [
				'width'  => min( $ctx['width'], $width * $ctx['width'] / 100 ),
				'fields' => $fields,
			];
			$max_rows     = max( $max_rows, count( $fields ) );
		}
		// Row-wise interleave so side-by-side fields stay paired in the flat flow.
		for ( $row = 0; $row < $max_rows; $row++ ) {
			foreach ( $cells as $cell ) {
				if ( ! isset( $cell['fields'][ $row ] ) || ! is_array( $cell['fields'][ $row ] ) ) {
					continue;
				}
				$this->emit_element(
					$cell['fields'][ $row ],
					[
						'width' => (float) $cell['width'],
						'cl'    => $groups,
						'depth' => $ctx['depth'] + 1,
					]
				);
			}
		}
	}

	/**
	 * Emit a page break for a `form_step` boundary.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el Step element.
	 * @return void
	 */
	private function emit_step( array $el ) {
		$settings = self::a( $el['settings'] ?? [] );
		++$this->steps_seen;
		if ( 1 === $this->steps_seen ) {
			$this->step_buttons = [
				'next' => self::s( self::get( $settings, 'next_btn.text' ) ),
				'back' => self::s( self::get( $settings, 'prev_btn.text' ) ),
			];
		}
		$title = $this->step_titles[ $this->steps_seen ] ?? '';
		if ( '' === $title ) {
			/* translators: %d: step number. */
			$title = sprintf( __( 'Step %d', 'sureforms' ), $this->steps_seen + 1 );
		}
		$args   = [
			'label' => $title,
			'slug'  => $this->reserve_slug( 'page-break' ),
		];
		$markup = $this->emit_via( 'page_break', $args );
		if ( '' === $markup ) {
			if ( 1 === $this->steps_seen ) {
				/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
				$this->note( sprintf( __( 'Multi-step layout (%s; all steps imported as one page)', 'sureforms' ), $this->premium_hint() ) );
			}
			return;
		}
		++$this->page_breaks;
		$this->add_segment( $this->finalize( $markup, 'step:' . $this->steps_seen, 100.0 )['markup'] );
	}

	/**
	 * Emit a Fluent name field as one input per visible sub-field.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el  Name element.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx Context.
	 * @return array<int,int> Segment indexes.
	 */
	private function emit_name( array $el, array $ctx ) {
		$name    = $this->field_name( $el, 'names' );
		$subs    = self::a( $el['fields'] ?? [] );
		$visible = [];
		foreach ( [ 'first_name', 'middle_name', 'last_name' ] as $sub_key ) {
			$sub = self::a( $subs[ $sub_key ] ?? [] );
			if ( empty( $sub ) ) {
				continue;
			}
			$vis = self::get( $sub, 'settings.visible' );
			if ( null !== $vis && ! self::truthy( $vis ) ) {
				continue;
			}
			$visible[ $sub_key ] = $sub;
		}
		$count = count( $visible );
		$width = $ctx['width'];
		if ( $ctx['width'] >= 100 && $count > 1 ) {
			$width = 2 === $count ? 50.0 : 33.33;
		}

		$segments  = [];
		$map_subs  = [];
		$first_ref = null;
		foreach ( $visible as $sub_key => $sub ) {
			$sub_label = $this->label_of( $sub );
			if ( '' === $sub_label ) {
				$sub_label = ucwords( str_replace( '_', ' ', $sub_key ) );
			}
			$args          = $this->common_args( $sub, $name . '-' . $sub_key );
			$args['label'] = $sub_label;
			$max           = self::s( self::get( $sub, 'attributes.maxlength' ) );
			if ( is_numeric( $max ) && (int) $max > 0 ) {
				$args['max_length'] = (int) $max;
			}
			$done                 = $this->finalize( Block_Templates::input( $args ), $name . ':' . $sub_key, $width );
			$segments[]           = $this->add_segment( $done['markup'] );
			$info                 = $this->register_ref( $name . '[' . $sub_key . ']', $done['block_id'], self::s( $args['slug'] ), 'text', [], $sub_label );
			$first_ref            = $first_ref ?? $info;
			$map_subs[ $sub_key ] = [
				'block_id' => $done['block_id'],
				'slug'     => self::s( $args['slug'] ),
				'label'    => $sub_label,
			];
		}
		if ( null !== $first_ref ) {
			$this->refs[ $name ] = $first_ref;
		}
		$this->field_map[ $name ] = [
			'block_id' => null !== $first_ref ? $first_ref['block_id'] : '',
			'slug'     => null !== $first_ref ? $first_ref['slug'] : '',
			'label'    => $this->label_of( $el ),
			'type'     => 'input_name',
			'subs'     => $map_subs,
		];
		return $segments;
	}

	/**
	 * Emit a Fluent address as the free srfm/address block.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el  Address element.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx Context.
	 * @return array<int,int>
	 */
	private function emit_address( array $el, array $ctx ) {
		$name     = $this->field_name( $el, 'address' );
		$label    = $this->label_of( $el );
		$slug     = $this->reserve_slug( str_replace( '_', '-', $name ) );
		$block_id = $this->make_block_id( $name );
		$subs     = self::a( $el['fields'] ?? [] );
		$order    = [];
		foreach ( self::a( self::get( $el, 'settings.field_order' ) ) as $item ) {
			$order[] = self::s( self::get( self::a( $item ), 'value' ) );
		}
		foreach ( array_keys( $subs ) as $sub_key ) {
			if ( ! in_array( (string) $sub_key, $order, true ) ) {
				$order[] = (string) $sub_key;
			}
		}
		$children = [];
		$map_subs = [];
		foreach ( $order as $sub_key ) {
			if ( '' === $sub_key || in_array( $sub_key, [ 'latitude', 'longitude' ], true ) || ! isset( $subs[ $sub_key ] ) ) {
				continue;
			}
			$sub = self::a( $subs[ $sub_key ] );
			$vis = self::get( $sub, 'settings.visible' );
			if ( null !== $vis && ! self::truthy( $vis ) ) {
				continue;
			}
			$sub_label  = $this->label_of( $sub );
			$sub_label  = '' !== $sub_label ? $sub_label : ucwords( str_replace( '_', ' ', $sub_key ) );
			$child_slug = $this->reserve_slug( $slug . '-' . str_replace( '_', '-', $sub_key ) );
			$child_id   = $this->make_block_id( $name . ':' . $sub_key );
			$child      = [
				'key'         => 'country' === $sub_key ? 'country' : $sub_key,
				'label'       => $sub_label,
				'required'    => $this->is_required( $sub ),
				'placeholder' => $this->placeholder_of( $sub ),
				'slug'        => $child_slug,
				'block_id'    => $child_id,
			];
			$options    = [];
			if ( 'country' === $sub_key ) {
				$options          = $this->country_options( $sub );
				$child['options'] = array_values( array_map( static fn( $l ) => [ 'label' => $l ], $options ) );
			}
			$children[] = $child;
			$this->register_ref( $name . '[' . $sub_key . ']', $child_id, $child_slug, 'country' === $sub_key ? 'list' : 'text', $options, $sub_label );
			$map_subs[ $sub_key ] = [
				'block_id' => $child_id,
				'slug'     => $child_slug,
				'label'    => $sub_label,
				'options'  => $options,
			];
		}
		$markup = Block_Templates::address(
			[
				'label'    => $label,
				'help'     => self::s( self::get( $el, 'settings.help_message' ) ),
				'slug'     => $slug,
				'block_id' => $block_id,
				'fields'   => $children,
			]
		);
		$done   = $this->finalize( $markup, $name, $ctx['width'], [], $block_id );
		$this->register_ref( $name, $done['block_id'], $slug, 'text', [], $label );
		$this->field_map[ $name ] = [
			'block_id' => $done['block_id'],
			'slug'     => $slug,
			'label'    => $label,
			'type'     => 'address',
			'subs'     => $map_subs,
		];
		return [ $this->add_segment( $done['markup'] ) ];
	}

	/**
	 * Emit a checkable grid as one multi-choice per row.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el  Grid element.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx Context.
	 * @return array<int,int>
	 */
	private function emit_grid( array $el, array $ctx ) {
		$name     = $this->field_name( $el, 'tabular_grid' );
		$label    = $this->label_of( $el );
		$settings = self::a( $el['settings'] ?? [] );
		$rows     = $this->string_map( $settings['grid_rows'] ?? [] );
		$cols     = $this->string_map( $settings['grid_columns'] ?? [] );
		$multiple = 'checkbox' === self::s( $settings['tabular_field_type'] ?? 'checkbox' );
		$required = $this->is_required( $el );
		$segments = [];
		$map_subs = [];
		foreach ( $rows as $row_key => $row_label ) {
			$args             = $this->common_args( $el, $name . '-' . $row_key );
			$args['label']    = '' !== $label ? $label . ' — ' . $row_label : $row_label;
			$args['required'] = $required;
			$args['multiple'] = $multiple;
			$args['options']  = array_values( array_map( static fn( $l ) => [ 'label' => $l ], $cols ) );
			$done             = $this->finalize( Block_Templates::multi_choice( $args ), $name . ':' . $row_key, $ctx['width'] );
			$segments[]       = $this->add_segment( $done['markup'] );
			$this->register_ref( $name . '[' . $row_key . ']', $done['block_id'], self::s( $args['slug'] ), 'list', $cols, self::s( $args['label'] ), (bool) $multiple );
			$map_subs[ $row_key ] = [
				'block_id' => $done['block_id'],
				'slug'     => self::s( $args['slug'] ),
				'label'    => self::s( $args['label'] ),
			];
		}
		$first                    = reset( $map_subs );
		$this->field_map[ $name ] = [
			'block_id' => is_array( $first ) ? $first['block_id'] : '',
			'slug'     => is_array( $first ) ? $first['slug'] : '',
			'label'    => $label,
			'type'     => 'tabular_grid',
			'subs'     => $map_subs,
			'grid'     => [
				'rows'     => $rows,
				'cols'     => $cols,
				'multiple' => $multiple,
			],
		];
		return $segments;
	}

	/**
	 * Emit a section break as srfm/advanced-heading.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el  Section element.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx Context.
	 * @return array<int,int>
	 */
	private function emit_section( array $el, array $ctx ) {
		unset( $ctx );
		$settings = self::a( $el['settings'] ?? [] );
		$key      = 'section:' . count( $this->segments );
		$markup   = Block_Templates::heading(
			[
				'label'       => self::s( $settings['label'] ?? '' ),
				'description' => self::s( $settings['description'] ?? '' ),
				'align'       => self::s( $settings['align'] ?? 'left' ),
				'block_id'    => $this->make_block_id( $key ),
			]
		);
		return [ $this->add_segment( $markup ) ];
	}

	/**
	 * Emit a terms / GDPR agreement. Required → srfm/gdpr (which has no
	 * required toggle and is always enforced); optional → srfm/checkbox.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el   Element.
	 * @param string                                                                         $type Element type.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx  Context.
	 * @return array<int,int>
	 */
	private function emit_consent( array $el, $type, array $ctx ) {
		$name     = $this->field_name( $el, 'gdpr_agreement' === $type ? 'gdpr-agreement' : 'terms-n-condition' );
		$settings = self::a( $el['settings'] ?? [] );
		$text     = wp_kses_post( self::s( $settings['tnc_html'] ?? '' ) );
		if ( '' === $text ) {
			$text = $this->label_of( $el );
		}
		if ( 'terms_and_condition' === $type && isset( $settings['has_checkbox'] ) && ! self::truthy( $settings['has_checkbox'] ) ) {
			$markup = Block_Templates::heading(
				[
					'description' => $text,
					'block_id'    => $this->make_block_id( $name ),
				]
			);
			return [ $this->add_segment( $markup ) ];
		}
		$required         = 'gdpr_agreement' === $type || $this->is_required( $el );
		$args             = $this->common_args( $el, $name );
		$args['label']    = $text;
		$args['required'] = $required;
		$markup           = $required ? Block_Templates::gdpr( $args ) : Block_Templates::checkbox( $args );
		$done             = $this->finalize( $markup, $name, $ctx['width'] );
		$this->register_ref( $name, $done['block_id'], self::s( $args['slug'] ), 'checkbox', [], $this->label_of( $el ) );
		$this->map_field( $name, $done['block_id'], self::s( $args['slug'] ), $this->label_of( $el ), $type );
		return [ $this->add_segment( $done['markup'] ) ];
	}

	/**
	 * Emit a repeater (Business tier). Without a subscriber the columns are
	 * inlined as top-level fields and noted.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el  Repeater element.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx Context.
	 * @return array<int,int>
	 */
	private function emit_repeater( array $el, array $ctx ) {
		$name    = $this->field_name( $el, 'repeater_field' );
		$label   = $this->label_of( $el );
		$slug    = $this->reserve_slug( str_replace( '_', '-', $name ) );
		$columns = self::a( $el['fields'] ?? [] );
		if ( empty( $columns ) ) {
			foreach ( self::a( $el['columns'] ?? [] ) as $col ) {
				foreach ( self::a( self::get( self::a( $col ), 'fields' ) ) as $f ) {
					$columns[] = $f;
				}
			}
		}
		$children = [];
		$cols_map = [];
		foreach ( array_values( $columns ) as $i => $col ) {
			$col           = self::a( $col );
			$ctype         = $this->normalise_element( self::s( $col['element'] ?? 'input_text' ) );
			$clab          = $this->label_of( $col );
			$clab          = '' !== $clab ? $clab : sprintf( /* translators: %d: column number. */ __( 'Column %d', 'sureforms' ), $i + 1 );
			$args          = $this->common_args( $col, $slug . '-' . $this->column_seed( $col, $clab, $i ) );
			$args['label'] = $clab;
			$method        = [
				'input_email'  => 'email',
				'input_number' => 'number',
				'select'       => 'dropdown',
				'input_url'    => 'url',
				'textarea'     => 'textarea',
			][ $ctype ] ?? 'input';
			if ( 'dropdown' === $method ) {
				$choices         = $this->choices( $col );
				$args['options'] = $choices['options'];
			}
			$done       = $this->finalize( $this->dispatch_template( $method, $args ), $name . ':' . $i, 100.0 );
			$children[] = $done['markup'];
			$cols_map[] = [
				'block_id' => $done['block_id'],
				'slug'     => self::s( $args['slug'] ),
				'label'    => $clab,
				'type'     => $ctype,
			];
		}
		$markup = $this->emit_via(
			'repeater_container',
			[
				'label'    => $label,
				'help'     => self::s( self::get( $el, 'settings.help_message' ) ),
				'slug'     => $slug,
				'children' => implode( '', $children ),
				'max_rows' => self::s( self::get( $el, 'settings.max_repeat_field' ) ),
			]
		);
		if ( '' === $markup ) {
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			$this->note_field( sprintf( __( 'Repeater (%s; columns imported as separate fields)', 'sureforms' ), $this->premium_hint() ), $label );
			$segments = [];
			foreach ( $children as $child ) {
				$segments[] = $this->add_segment( $child );
			}
			$this->field_map[ $name ] = [
				'block_id'      => '',
				'slug'          => $slug,
				'label'         => $label,
				'type'          => 'repeater_field',
				'repeater_cols' => $cols_map,
			];
			return $segments;
		}
		$done = $this->finalize( $markup, $name, $ctx['width'] );
		$this->register_ref( $name, $done['block_id'], $slug, 'default', [], $label );
		$this->field_map[ $name ] = [
			'block_id'      => $done['block_id'],
			'slug'          => $slug,
			'label'         => $label,
			'type'          => 'repeater_field',
			'repeater_cols' => $cols_map,
		];
		return [ $this->add_segment( $done['markup'] ) ];
	}

	/**
	 * Emit a single-block field through the field map.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed>                                                            $el   Element.
	 * @param string                                                                         $type Normalised element type.
	 * @param array{width:float,cl:array<int,array<int,array<string,mixed>>>|null,depth:int} $ctx  Context.
	 * @return array<int,int>
	 */
	private function emit_simple( array $el, $type, array $ctx ) {
		/**
		 * Filter the Fluent element → template-method map.
		 *
		 * @since 2.14.4
		 *
		 * @param array<string,string> $map Fluent element → method name.
		 * @param string               $key Migrator source key (`fluent`).
		 */
		$map      = (array) apply_filters( 'srfm_migrator_tag_to_template_map', $this->default_field_map(), $this->key );
		$method   = self::s( $map[ $type ] ?? '' );
		$label    = $this->label_of( $el );
		$name     = $this->field_name( $el, $type );
		$settings = self::a( $el['settings'] ?? [] );
		$attrs    = self::a( $el['attributes'] ?? [] );
		$args     = $this->common_args( $el, $name );
		$extras   = [];
		$bucket   = 'text';
		$options  = [];
		$late     = '';

		switch ( $type ) {
			case 'input_text':
			case 'input_password':
			case 'color_picker':
				$max = self::s( $attrs['maxlength'] ?? '' );
				if ( is_numeric( $max ) && (int) $max > 0 ) {
					$args['max_length'] = (int) $max;
				}
				$mask = self::s( $attrs['data-mask'] ?? '' );
				if ( '' !== $mask ) {
					$args['input_mask']        = 'custom-mask';
					$extras['customInputMask'] = $this->translate_mask( $mask );
				}
				if ( self::truthy( $settings['is_unique'] ?? '' ) ) {
					$extras['isUnique'] = true;
				}
				if ( 'input_password' === $type ) {
					$this->note_field( __( 'Password (imported as a plain text field)', 'sureforms' ), $label );
				} elseif ( 'color_picker' === $type ) {
					$this->note_field( __( 'Color Picker (imported as a text field)', 'sureforms' ), $label );
				}
				break;
			case 'input_email':
				if ( self::truthy( $settings['is_unique'] ?? '' ) ) {
					$extras['isUnique'] = true;
				}
				break;
			case 'textarea':
			case 'rich_text_input':
				$max = self::s( $attrs['maxlength'] ?? '' );
				if ( is_numeric( $max ) && (int) $max > 0 ) {
					$args['max_length'] = (int) $max;
				}
				if ( is_numeric( $attrs['rows'] ?? null ) ) {
					$args['rows'] = (int) $attrs['rows'];
				}
				if ( 'rich_text_input' === $type ) {
					$extras['isRichText'] = true;
				}
				break;
			case 'input_number':
				$bucket = 'number';
				foreach ( [ 'min', 'max' ] as $bound ) {
					$v = self::get( $settings, 'validation_rules.' . $bound . '.value' );
					if ( is_numeric( $v ) ) {
						$extras[ $bound . 'Value' ] = self::number( $v );
					}
				}
				$args['prefix'] = self::s( $settings['prefix_label'] ?? '' );
				$args['suffix'] = self::s( $settings['suffix_label'] ?? '' );
				break;
			case 'input_url':
				break;
			case 'phone':
				$extras = $this->phone_extras( $settings );
				break;
			case 'select':
			case 'dynamic_field':
			case 'cpt_selection':
			case 'input_radio':
			case 'input_checkbox':
			case 'select_country':
				$bucket  = 'list';
				$choice  = $this->choice_args( $el, $type, $method );
				$method  = $choice['method'];
				$args    = array_merge( $args, $choice['args'] );
				$extras  = $choice['extras'];
				$options = $choice['options'];
				break;
			case 'input_date':
				$format = self::s( $settings['date_format'] ?? 'm/d/Y' );
				$parts  = $this->date_parts( $format );
				if ( ! $parts['date'] && $parts['time'] ) {
					$method              = 'date_time_picker';
					$args['format']      = 'time';
					$args['time_format'] = $parts['twelve'] ? '12' : '24';
					$bucket              = 'timepicker';
				} else {
					$args['date_format'] = $this->normalise_date_format( $format );
					$bucket              = 'datepicker';
					$placeholder         = self::s( $attrs['placeholder'] ?? '' );
					if ( '' !== $placeholder ) {
						$extras['placeholder'] = $placeholder;
					}
					if ( $parts['time'] ) {
						$late = __( 'Date / Time (time part dropped; imported as a date picker)', 'sureforms' );
					}
				}
				break;
			case 'input_hidden':
				$args['label']         = '' !== $label ? $label : $name;
				$args['default_value'] = $this->translate_codes( self::s( $attrs['value'] ?? '' ), 'text' );
				break;
			case 'input_file':
			case 'input_image':
				$args = array_merge( $args, $this->upload_args( $settings, $type ) );
				break;
			case 'ratings':
				$count        = count( self::a( $el['options'] ?? [] ) );
				$args['icon'] = 'star';
				if ( $count > 5 ) {
					/* translators: %d: number of stars in the source rating. */
					$this->note_field( sprintf( __( 'Rating (%d-point scale imported as 5 stars)', 'sureforms' ), $count ), $label );
				}
				break;
			case 'net_promoter_score':
				$args['low_label']  = self::s( $settings['start_text'] ?? '' );
				$args['high_label'] = self::s( $settings['end_text'] ?? '' );
				break;
			case 'rangeslider':
				$bucket = 'number';
				foreach ( [ 'min', 'max' ] as $bound ) {
					if ( is_numeric( $attrs[ $bound ] ?? null ) ) {
						$args[ $bound ] = self::number( $attrs[ $bound ] );
					}
				}
				// Fluent steps by 1 and starts at `min` when unset; the
				// srfm/slider schema defaults (step 10, value '10') differ.
				$args['step'] = is_numeric( $settings['number_step'] ?? null ) ? self::number( $settings['number_step'] ) : 1;
				if ( is_numeric( $attrs['value'] ?? null ) ) {
					$args['default_value'] = self::s( $attrs['value'] );
				} else {
					$args['default_value'] = self::s( $args['min'] ?? 0 );
				}
				break;
			case 'custom_html':
				$args['label'] = '' !== $label ? $label : __( 'HTML', 'sureforms' );
				// Fluent prints custom HTML without running shortcodes; the
				// srfm/html block runs do_shortcode(). Brackets are encoded
				// (as Pro's encode_shortcode_brackets() does) so a shortcode
				// typed here still shows as text and never executes.
				$args['content'] = str_replace( [ '[', ']' ], [ '&#091;', '&#093;' ], self::s( $settings['html_codes'] ?? '' ) );
				break;
		}

		$markup = '' !== $method ? $this->dispatch_template( $method, $args ) : '';
		if ( '' === $markup ) {
			$markup = $this->emit_via( '' !== $method ? $method : $type, $args );
		}
		if ( '' === $markup && 'input_date' === $type ) {
			$late = '';
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			$this->note_field( sprintf( __( 'Date / Time (%s; imported as a text field)', 'sureforms' ), $this->premium_hint() ), $label );
			$markup = Block_Templates::input( $args );
			$bucket = 'text';
		}
		if ( '' === $markup ) {
			$this->note_field( $this->pro_label( $type ), '' !== $label ? $label : $name );
			return [];
		}
		if ( '' !== $late ) {
			$this->note_field( $late, $label );
		}

		$done = $this->finalize( $markup, $name, $ctx['width'], $extras );
		$slug = self::s( $args['slug'] ?? '' );
		$this->register_ref( $name, $done['block_id'], $slug, $bucket, $options, '' !== $label ? $label : $name, ! empty( $options ) && ! empty( $args['multiple'] ) );
		$this->map_field( $name, $done['block_id'], $slug, '' !== $label ? $label : $name, $type, $options );
		$segment = $this->add_segment( $done['markup'] );

		if ( 'input_number' === $type && self::truthy( self::get( $settings, 'calculation_settings.status' ) ) ) {
			$formula = self::s( self::get( $settings, 'calculation_settings.formula' ) );
			if ( '' !== $formula ) {
				$this->pending_calc[ $segment ] = $formula;
				// Fluent's `*_zero` number formats show no decimals; every
				// other format (or none) shows two. Pro rounds to 0 when unset.
				$format                          = self::s( $settings['numeric_formatter'] ?? '' );
				$this->pending_round[ $segment ] = '_zero' === substr( $format, -5 ) ? 0 : 2;
			}
		}
		return [ $segment ];
	}

	/**
	 * Choice-field args: options, preselection, multi-select, selection bounds.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el     Element.
	 * @param string              $type   Element type.
	 * @param string              $method Mapped method.
	 * @return array{method:string,args:array<string,mixed>,extras:array<string,mixed>,options:array<int|string,string>}
	 */
	private function choice_args( array $el, $type, $method ) {
		$settings = self::a( $el['settings'] ?? [] );
		$attrs    = self::a( $el['attributes'] ?? [] );
		$label    = $this->label_of( $el );
		$extras   = [];
		$args     = [];
		$multiple = false;

		if ( 'select_country' === $type ) {
			$options = $this->country_options( $el );
		} elseif ( 'cpt_selection' === $type ) {
			$options = $this->cpt_options( $settings );
			$this->note_field( __( 'Post selection (imported as a fixed list of the current posts)', 'sureforms' ), $label );
		} else {
			$options = $this->choices( $el )['map'];
		}

		switch ( $type ) {
			case 'input_checkbox':
				$multiple = true;
				$method   = 'multi_choice';
				break;
			case 'input_radio':
				$method = 'multi_choice';
				if ( self::truthy( $settings['enable_other_option'] ?? '' ) ) {
					$this->note_field( __( '"Other" option (not imported)', 'sureforms' ), $label );
				}
				break;
			case 'dynamic_field':
				$field_type = self::s( $settings['field_type'] ?? self::s( $attrs['type'] ?? 'select' ) );
				$multiple   = in_array( $field_type, [ 'multi_select', 'checkbox' ], true );
				$method     = in_array( $field_type, [ 'radio', 'checkbox' ], true ) ? 'multi_choice' : 'dropdown';
				$this->note_field( __( 'Dynamic field (imported with a fixed snapshot of its options)', 'sureforms' ), $label );
				break;
			default:
				$multiple = self::truthy( $attrs['multiple'] ?? false );
				$method   = '' !== $method ? $method : 'dropdown';
		}

		$preselected = [];
		$defaults    = $attrs['value'] ?? '';
		$defaults    = is_array( $defaults ) ? array_map( [ self::class, 's' ], $defaults ) : [ self::s( $defaults ) ];
		$i           = 0;
		foreach ( array_keys( $options ) as $value ) {
			if ( in_array( (string) $value, $defaults, true ) && '' !== (string) $value ) {
				$preselected[] = $i;
			}
			++$i;
		}

		$args['options']     = array_values( array_map( static fn( $l ) => [ 'label' => $l ], $options ) );
		$args['preselected'] = $preselected;
		$args['multiple']    = $multiple;

		if ( $multiple ) {
			foreach ( [
				'min_selection' => 'minValue',
				'max_selection' => 'maxValue',
			] as $rule => $attr ) {
				$v = self::get( $settings, 'validation_rules.' . $rule . '.value' );
				if ( ! is_numeric( $v ) && 'max_selection' === $rule ) {
					$v = $settings['max_selection'] ?? null;
				}
				if ( is_numeric( $v ) && (int) $v > 0 ) {
					$extras[ $attr ] = (int) $v;
				}
			}
		}
		if ( 'select_country' === $type ) {
			$extras['searchable'] = true;
		}

		return [
			'method'  => $method,
			'args'    => $args,
			'extras'  => $extras,
			'options' => $options,
		];
	}

	/**
	 * Fluent choices: `advanced_options` (incl. option groups), else the legacy
	 * `options` value→label map.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el Element.
	 * @return array{map:array<int|string,string>,options:array<int,array<string,string>>}
	 */
	private function choices( array $el ) {
		$map = $this->collect_options( self::a( self::get( $el, 'settings.advanced_options' ) ), 0 );
		if ( empty( $map ) ) {
			foreach ( self::a( $el['options'] ?? [] ) as $value => $label ) {
				$label                  = self::s( $label );
				$map[ (string) $value ] = '' !== $label ? $label : (string) $value;
			}
		}
		return [
			'map'     => $map,
			'options' => array_values( array_map( static fn( $l ) => [ 'label' => $l ], $map ) ),
		];
	}

	/**
	 * Flatten `advanced_options` (option groups recurse one level).
	 *
	 * @since 2.14.4
	 *
	 * @param array<mixed> $list  Options.
	 * @param int          $depth Depth guard.
	 * @return array<int|string,string> Value → label.
	 */
	private function collect_options( array $list, $depth ) {
		/**
		 * Value → label.
		 *
		 * @var array<int|string,string> $map
		 */
		$map = [];
		foreach ( $list as $opt ) {
			$opt = self::a( $opt );
			if ( 'group' === self::s( $opt['type'] ?? '' ) && is_array( $opt['options'] ?? null ) && $depth < 2 ) {
				// Loop, not array_merge(): numeric option values become int keys and would be renumbered.
				foreach ( $this->collect_options( $opt['options'], $depth + 1 ) as $k => $v ) {
					$map[ $k ] = $v;
				}
				continue;
			}
			$label = self::s( $opt['label'] ?? '' );
			$value = self::s( $opt['value'] ?? $label );
			if ( '' === $label && '' === $value ) {
				continue;
			}
			$map[ '' !== $value ? $value : $label ] = '' !== $label ? $label : $value;
		}
		return $map;
	}

	/**
	 * Country options (ISO-2 → name), filtered by Fluent's country_list.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el Element (select_country or address country sub-field).
	 * @return array<string,string>
	 */
	private function country_options( array $el ) {
		$all    = Block_Templates::countries();
		$config = self::a( self::get( $el, 'settings.country_list' ) );
		$active = self::s( $config['active_list'] ?? 'all' );
		$codes  = array_map( static fn( $c ) => strtoupper( self::s( $c ) ), self::a( $config[ 'visible_list' === $active ? 'visible_list' : 'hidden_list' ] ?? [] ) );
		if ( 'visible_list' === $active && ! empty( $codes ) ) {
			return array_intersect_key( $all, array_flip( $codes ) );
		}
		if ( 'hidden_list' === $active && ! empty( $codes ) ) {
			return array_diff_key( $all, array_flip( $codes ) );
		}
		return $all;
	}

	/**
	 * Snapshot of posts for a `cpt_selection` field (post id → title).
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $settings Element settings.
	 * @return array<int|string,string>
	 */
	private function cpt_options( array $settings ) {
		$post_type = sanitize_key( self::s( $settings['post_type_selection'] ?? 'post' ) );
		$post_type = '' !== $post_type ? $post_type : 'post';
		// The field ends up on a public form: never list a non-public type
		// (e.g. shop_coupon) that a Fluent form editor pointed it at.
		if ( ! post_type_exists( $post_type ) || ! is_post_type_viewable( $post_type ) ) {
			$this->note( sprintf( /* translators: %s: post type key */ __( 'Post selection for the non-public post type "%s" was imported empty', 'sureforms' ), $post_type ) );
			return [];
		}
		$posts = get_posts(
			[
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			]
		);
		/**
		 * Post id → title.
		 *
		 * @var array<int|string,string> $out
		 */
		$out = [];
		foreach ( $posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$out[ (string) $post->ID ] = '' !== $post->post_title ? $post->post_title : (string) $post->ID;
			}
		}
		return $out;
	}

	/**
	 * Phone block extras: auto country, default country, include/exclude filter.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $settings Element settings.
	 * @return array<string,mixed>
	 */
	private function phone_extras( array $settings ) {
		$extras  = [
			'autoCountry' => self::truthy( $settings['auto_select_country'] ?? 'no' ),
		];
		$default = strtolower( self::s( $settings['default_country'] ?? '' ) );
		if ( '' !== $default ) {
			$extras['defaultCountry'] = $default;
		}
		$list   = self::a( $settings['phone_country_list'] ?? [] );
		$active = self::s( $list['active_list'] ?? 'all' );
		if ( in_array( $active, [ 'visible_list', 'hidden_list' ], true ) ) {
			$codes = array_values( array_filter( array_map( static fn( $c ) => strtolower( self::s( $c ) ), self::a( $list[ $active ] ?? [] ) ) ) );
			if ( ! empty( $codes ) ) {
				$extras['enableCountryFilter'] = true;
				$extras['countryFilterType']   = 'visible_list' === $active ? 'include' : 'exclude';
				$extras[ 'visible_list' === $active ? 'includeCountries' : 'excludeCountries' ] = $codes;
			}
		}
		return $extras;
	}

	/**
	 * Upload args from Fluent validation rules.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $settings Element settings.
	 * @param string              $type     `input_file` / `input_image`.
	 * @return array<string,mixed>
	 */
	private function upload_args( array $settings, $type ) {
		$rules   = self::a( $settings['validation_rules'] ?? [] );
		$formats = [];
		$groups  = self::a( self::get( $rules, ( 'input_image' === $type ? 'allowed_image_types' : 'allowed_file_types' ) . '.value' ) );
		foreach ( $groups as $group ) {
			foreach ( explode( '|', self::s( $group ) ) as $ext ) {
				$ext = strtolower( trim( $ext ) );
				if ( '' !== $ext && false === strpos( $ext, '/' ) ) {
					$formats[ $ext ] = $ext;
				}
			}
		}
		if ( empty( $formats ) && 'input_image' === $type ) {
			$formats = [
				'jpg'  => 'jpg',
				'jpeg' => 'jpeg',
				'png'  => 'png',
				'gif'  => 'gif',
			];
		}
		$args  = [ 'allowed_formats' => array_values( $formats ) ];
		$bytes = self::get( $rules, 'max_file_size.value' );
		if ( is_numeric( $bytes ) && (float) $bytes > 0 ) {
			$args['file_size_limit'] = max( 1, (int) ceil( (float) $bytes / 1048576 ) );
			// SureForms limits are whole MB. Rounding down would reject files
			// Fluent accepted, so round up and say so.
			if ( (float) $args['file_size_limit'] * 1048576 !== (float) $bytes ) {
				$this->note_field(
					/* translators: %d: size limit in MB. */
					sprintf( __( 'Maximum file size rounded up to %d MB (SureForms sets limits in whole MB)', 'sureforms' ), $args['file_size_limit'] ),
					self::s( $settings['label'] ?? '' )
				);
			}
		}
		$count = self::get( $rules, 'max_file_count.value' );
		if ( is_numeric( $count ) && (int) $count > 0 ) {
			$args['max_files'] = (int) $count;
			$args['multiple']  = (int) $count > 1;
		}
		return $args;
	}

	/**
	 * Args shared by most fields.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el        Element.
	 * @param string              $slug_seed Slug seed (Fluent name).
	 * @return array<string,mixed>
	 */
	private function common_args( array $el, $slug_seed ) {
		$settings = self::a( $el['settings'] ?? [] );
		$attrs    = self::a( $el['attributes'] ?? [] );
		$required = self::get( $settings, 'validation_rules.required' );
		$error    = '';
		if ( is_array( $required ) && ! self::truthy( $required['global'] ?? false ) ) {
			$error = self::s( $required['message'] ?? '' );
		}
		$default = $attrs['value'] ?? '';
		return [
			'label'         => $this->label_of( $el ),
			'placeholder'   => $this->placeholder_of( $el ),
			'default_value' => is_array( $default ) ? '' : $this->translate_codes( self::s( $default ), 'text' ),
			'required'      => $this->is_required( $el ),
			'help'          => self::s( $settings['help_message'] ?? '' ),
			'error_message' => $error,
			'slug'          => $this->reserve_slug( str_replace( '_', '-', $slug_seed ) ),
		];
	}

	// -------------------------------------------------------------------------
	// Block post-processing helpers.
	// -------------------------------------------------------------------------

	/**
	 * Dispatch a method through the `srfm_migrator_block_template` filter.
	 *
	 * @since 2.14.4
	 *
	 * @param string              $method Template method.
	 * @param array<string,mixed> $args   Args.
	 * @return string
	 */
	private function emit_via( $method, array $args ) {
		return (string) apply_filters( 'srfm_migrator_block_template', '', $method, $args, $this->key );
	}

	/**
	 * Stamp the deterministic block id, width and extras onto the first opener.
	 *
	 * @since 2.14.4
	 *
	 * @param string              $markup   Emitted markup.
	 * @param string              $key      Id seed (`name` or `name:sub`).
	 * @param float               $width    Container width (percent).
	 * @param array<string,mixed> $extras   Extra attributes.
	 * @param string              $block_id Pre-computed id (address), else derived from `$key`.
	 * @return array{markup:string,block_id:string}
	 */
	private function finalize( $markup, $key, $width, array $extras = [], $block_id = '' ) {
		$block_id = '' !== $block_id ? $block_id : $this->make_block_id( $key );
		$attrs    = [ 'block_id' => $block_id ];
		$snapped  = self::snap_width( $width );
		if ( $snapped < 100 ) {
			$attrs['fieldWidth'] = $snapped;
		}
		return [
			'markup'   => Block_Templates::merge_attrs( $markup, array_merge( $attrs, $extras ) ),
			'block_id' => $block_id,
		];
	}

	/**
	 * Deterministic, form-unique 8-hex block id.
	 *
	 * @since 2.14.4
	 *
	 * @param string $key Seed (`name` or `name:sub`).
	 * @return string
	 */
	private function make_block_id( $key ) {
		$seed = 'fluent:' . $this->src_id . ':' . $key;
		$id   = substr( md5( $seed ), 0, 8 );
		$n    = 2;
		while ( isset( $this->used_block_ids[ $id ] ) ) {
			$id = substr( md5( $seed . '#' . $n ), 0, 8 );
			++$n;
		}
		$this->used_block_ids[ $id ] = 1;
		return $id;
	}

	/**
	 * Snap a percentage to the nearest SureForms fieldWidth.
	 *
	 * @since 2.14.4
	 *
	 * @param float $width Width percent.
	 * @return float|int
	 */
	private static function snap_width( $width ) {
		$best = 100;
		$diff = PHP_INT_MAX;
		foreach ( self::WIDTHS as $w ) {
			$d = abs( (float) $w - (float) $width );
			if ( $d < $diff ) {
				$diff = $d;
				$best = $w;
			}
		}
		return $best;
	}

	/**
	 * Append a top-level segment.
	 *
	 * @since 2.14.4
	 *
	 * @param string $markup Block markup.
	 * @return int Segment index.
	 */
	private function add_segment( $markup ) {
		$this->segments[] = $markup;
		return count( $this->segments ) - 1;
	}

	/**
	 * Register a CL / smart-code reference.
	 *
	 * @since 2.14.4
	 *
	 * @param string                   $ref      Fluent reference.
	 * @param string                   $block_id Block id.
	 * @param string                   $slug     Slug.
	 * @param string                   $bucket   CL bucket.
	 * @param array<int|string,string> $options  Value → label.
	 * @param string                   $label    Label.
	 * @param bool                     $multiple Whether the field submits several values (`A | B`).
	 * @return array{block_id:string,slug:string,bucket:string,options:array<int|string,string>,label:string,multiple?:bool}
	 */
	private function register_ref( $ref, $block_id, $slug, $bucket, array $options, $label, $multiple = false ) {
		$info               = [
			'block_id' => $block_id,
			'slug'     => $slug,
			'bucket'   => $bucket,
			'options'  => $options,
			'label'    => $label,
			'multiple' => $multiple,
		];
		$this->refs[ $ref ] = $info;
		return $info;
	}

	/**
	 * Record a simple field in the persisted field map.
	 *
	 * @since 2.14.4
	 *
	 * @param string                   $name     Fluent name.
	 * @param string                   $block_id Block id.
	 * @param string                   $slug     Slug.
	 * @param string                   $label    Label.
	 * @param string                   $type     Fluent element.
	 * @param array<int|string,string> $options  Value → label.
	 * @return void
	 */
	private function map_field( $name, $block_id, $slug, $label, $type, array $options = [] ) {
		$entry = [
			'block_id' => $block_id,
			'slug'     => $slug,
			'label'    => $label,
			'type'     => $type,
		];
		if ( ! empty( $options ) ) {
			$entry['options'] = $options;
		}
		$this->field_map[ $name ] = $entry;
	}

	// -------------------------------------------------------------------------
	// Conditional logic.
	// -------------------------------------------------------------------------

	/**
	 * Normalise Fluent `conditional_logics` to OR-of-AND groups, or null.
	 *
	 * @since 2.14.4
	 *
	 * @param mixed $cl Raw `conditional_logics` / `conditionals`.
	 * @return array<int,array<int,array<string,mixed>>>|null
	 */
	private function fluent_groups( $cl ) {
		$cl = self::a( $cl );
		if ( empty( $cl ) || ! self::truthy( $cl['status'] ?? false ) ) {
			return null;
		}
		$type   = self::s( $cl['type'] ?? 'all' );
		$groups = [];
		if ( 'group' === $type ) {
			foreach ( self::a( $cl['condition_groups'] ?? [] ) as $group ) {
				$rules = $this->clean_conditions( self::a( self::get( self::a( $group ), 'rules' ) ) );
				if ( ! empty( $rules ) ) {
					$groups[] = $rules;
				}
			}
		} else {
			$rules = $this->clean_conditions( self::a( $cl['conditions'] ?? [] ) );
			if ( 'any' === $type ) {
				foreach ( $rules as $rule ) {
					$groups[] = [ $rule ];
				}
			} elseif ( ! empty( $rules ) ) {
				$groups[] = $rules;
			}
		}
		return empty( $groups ) ? null : $groups;
	}

	/**
	 * Drop placeholder conditions (empty `field`).
	 *
	 * @since 2.14.4
	 *
	 * @param array<mixed> $conditions Raw conditions.
	 * @return array<int,array<string,mixed>>
	 */
	private function clean_conditions( array $conditions ) {
		$out = [];
		foreach ( $conditions as $c ) {
			$c = self::a( $c );
			if ( '' !== self::s( $c['field'] ?? '' ) ) {
				$out[] = $c;
			}
		}
		return $out;
	}

	/**
	 * Combine a field's own CL with its container's (AND of both).
	 *
	 * @since 2.14.4
	 *
	 * @param array<int,array<int,array<string,mixed>>>|null $own       Field groups.
	 * @param array<int,array<int,array<string,mixed>>>|null $container Container groups.
	 * @param string                                         $label     Field label (for notes).
	 * @return array<int,array<int,array<string,mixed>>>|null
	 */
	private function combine_groups( $own, $container, $label ) {
		if ( null === $own ) {
			return $container;
		}
		if ( null === $container ) {
			return $own;
		}
		$out = [];
		foreach ( $own as $a ) {
			foreach ( $container as $b ) {
				if ( count( $out ) >= self::MAX_CL_GROUPS ) {
					// Only now is a combination actually being dropped.
					$this->note_field( __( 'Conditional logic (too complex; partially imported)', 'sureforms' ), $label );
					return $out;
				}
				$out[] = array_merge( $a, $b );
			}
		}
		return $out;
	}

	/**
	 * Queue CL for emitted segments.
	 *
	 * @since 2.14.4
	 *
	 * @param array<int,int>                                 $segments Segment indexes.
	 * @param array<int,array<int,array<string,mixed>>>|null $groups   Fluent groups.
	 * @param string                                         $label    Label for notes.
	 * @return void
	 */
	private function track_cl( array $segments, $groups, $label ) {
		if ( null === $groups || empty( $segments ) ) {
			return;
		}
		$this->pending_cl[] = [
			'segments' => $segments,
			'groups'   => $groups,
			'label'    => $label,
		];
	}

	/**
	 * Build `_srfm_conditional_logic` and flag surviving targets with
	 * `isConditionalLogic: true` (the editor prunes rules otherwise).
	 *
	 * @since 2.14.4
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function resolve_conditional_logic() {
		$out = [];
		foreach ( $this->pending_cl as $pending ) {
			$logic = [];
			$lost  = false;
			foreach ( $pending['groups'] as $group ) {
				$rules = [];
				foreach ( $group as $condition ) {
					$rule = $this->convert_condition( $condition );
					if ( null === $rule ) {
						$lost = true;
						continue;
					}
					$rules[] = $rule;
				}
				if ( ! empty( $rules ) ) {
					$logic[] = $rules;
				}
			}
			if ( $lost ) {
				$this->note_field( __( 'Conditional logic (some rules could not be translated)', 'sureforms' ), $pending['label'] );
			}
			if ( empty( $logic ) ) {
				continue;
			}
			foreach ( $pending['segments'] as $idx ) {
				$segment = $this->segments[ $idx ] ?? '';
				if ( ! preg_match( '/"block_id":"([a-f0-9]{8})"/', $segment, $m ) ) {
					continue;
				}
				$this->segments[ $idx ] = Block_Templates::merge_attrs( $segment, [ 'isConditionalLogic' => true ] );
				$out[]                  = [
					$m[1] => [
						'action' => 'show',
						'logic'  => $logic,
					],
				];
			}
		}
		return $out;
	}

	/**
	 * Convert one Fluent condition to a SureForms field-CL rule.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $condition Fluent condition.
	 * @return array<string,mixed>|null
	 */
	private function convert_condition( array $condition ) {
		$info = $this->resolve_ref( self::s( $condition['field'] ?? '' ) );
		$op   = self::s( $condition['operator'] ?? '=' );
		$raw  = $condition['value'] ?? '';
		if ( null === $info || is_array( $raw ) ) {
			return null;
		}
		$value = self::s( $raw );
		if ( false !== strpos( $value, '{' ) ) {
			return null; // Field-to-field comparison has no SureForms equivalent.
		}
		$bucket = $info['bucket'];
		if ( 'checkbox' === $bucket ) {
			if ( ! in_array( $op, [ '=', '!=' ], true ) ) {
				return null;
			}
			$checked  = '' !== $value && ! in_array( strtolower( $value ), [ 'no', 'off', 'false', '0' ], true );
			$operator = ( '=' === $op ) === $checked ? 'isChecked' : '!isChecked';
			return [
				'field'    => $info['block_id'],
				'operator' => $operator,
				'value'    => '',
				'type'     => 'checkbox',
			];
		}
		if ( in_array( $bucket, [ 'datepicker', 'timepicker' ], true ) ) {
			$operator = '=' === $op ? ( 'datepicker' === $bucket ? 'datePickerIs' : 'timePickerIs' ) : ( self::DATE_OPERATOR_MAP[ $op ] ?? '' );
		} elseif ( '' === $value && in_array( $op, [ '=', '!=' ], true ) ) {
			if ( 'list' === $bucket ) {
				$operator = '=' === $op ? '!isSelected' : 'isSelected';
			} else {
				$operator = '=' === $op ? 'null' : '!null';
			}
		} else {
			$operator = self::OPERATOR_MAP[ $op ] ?? '';
		}
		if ( '' === $operator ) {
			return null;
		}
		$bucket = $this->resolve_cl_bucket( $operator, $bucket );
		if ( '' === $bucket ) {
			return null;
		}
		return [
			'field'    => $info['block_id'],
			'operator' => $operator,
			'value'    => $info['options'][ $value ] ?? $value,
			'type'     => $bucket,
		];
	}

	/**
	 * Resolve a Fluent field reference (`name`, `name[sub]`, `name.sub`).
	 *
	 * @since 2.14.4
	 *
	 * @param string $ref Reference.
	 * @return array{block_id:string,slug:string,bucket:string,options:array<int|string,string>,label:string,multiple?:bool}|null
	 */
	private function resolve_ref( $ref ) {
		$ref = trim( $ref );
		if ( '' === $ref ) {
			return null;
		}
		if ( isset( $this->refs[ $ref ] ) ) {
			return $this->refs[ $ref ];
		}
		if ( preg_match( '/^([^\[.]+)(?:\[([^\]]+)\]|\.(.+))$/', $ref, $m ) ) {
			$sub = '' !== ( $m[2] ?? '' ) ? $m[2] : ( $m[3] ?? '' );
			$key = $m[1] . '[' . $sub . ']';
			if ( isset( $this->refs[ $key ] ) ) {
				return $this->refs[ $key ];
			}
			return $this->refs[ $m[1] ] ?? null;
		}
		return null;
	}

	/**
	 * Merge translated calculation formulas onto number blocks (SureForms Pro attrs).
	 *
	 * @since 2.14.4
	 *
	 * @return void
	 */
	private function resolve_calculations() {
		foreach ( $this->pending_calc as $idx => $formula ) {
			$ok         = true;
			$translated = (string) preg_replace_callback(
				'/\{(?:input|select|checkbox|radio|repeat|payment)\.([^}]+)\}/',
				function ( $m ) use ( &$ok ) {
					$info = $this->resolve_ref( $m[1] );
					if ( null === $info ) {
						$ok = false;
						return '0';
					}
					return '{form:' . $info['slug'] . '}';
				},
				$formula
			);
			if ( ! $ok ) {
				$this->note( __( 'Calculation formula references a field that was not imported', 'sureforms' ) );
			}
			if ( preg_match( '/\{(?:select|checkbox|radio)\./', $formula ) ) {
				$this->note( __( 'Calculation uses choice "calc values"; verify the formula after import', 'sureforms' ) );
			}
			$this->segments[ $idx ] = Block_Templates::merge_attrs(
				$this->segments[ $idx ] ?? '',
				[
					'enableCalculation'  => true,
					'calculationFormula' => $translated,
					'calculationRound'   => $this->pending_round[ $idx ] ?? 2,
					'readOnly'           => true,
				]
			);
		}
	}

	// -------------------------------------------------------------------------
	// Settings.
	// -------------------------------------------------------------------------

	/**
	 * Translate Fluent form meta into SureForms metas.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $meta        Grouped Fluent meta.
	 * @param array<string,mixed> $steps_start stepStart settings.
	 * @return array<string,mixed>
	 */
	private function translate_settings( array $meta, array $steps_start ) {
		$metas    = [];
		$settings = self::a( $meta['formSettings'] ?? [] );

		$metas['_srfm_form_confirmation'] = [ $this->translate_confirmation( self::a( $settings['confirmation'] ?? [] ) ) ];

		$conditional = $this->translate_conditional_confirmations( self::a( $meta['confirmations'] ?? [] ) );
		if ( '' !== $conditional ) {
			$metas['_srfm_conditional_confirmation'] = $conditional;
		}

		// Fluent Pro's Admin Approval / Double Opt-in end the submit request
		// before any notification is sent; they go out only once the entry is
		// approved or confirmed. SureForms has neither.
		$review = '';
		if ( self::truthy( self::get( self::a( $meta['admin_approval_settings'] ?? [] ), 'status' ) ) ) {
			$review = __( 'admin approval', 'sureforms' );
		} elseif ( self::truthy( self::get( self::a( $meta['double_optin_settings'] ?? [] ), 'status' ) ) ) {
			$review = __( 'double opt-in confirmation', 'sureforms' );
		}
		$notifications = $this->translate_notifications( self::a( $meta['notifications'] ?? [] ), $review );
		if ( ! empty( $notifications['list'] ) ) {
			$metas['_srfm_email_notification'] = $notifications['list'];
		} else {
			// Fluent sent nothing for this form. Without a stored value the
			// registered meta default (an enabled admin email) would apply, so
			// store that default switched off — same behaviour, easy to enable.
			$metas['_srfm_email_notification'] = [
				[
					'id'             => 1,
					'status'         => false,
					'is_raw_format'  => false,
					'name'           => __( 'Admin Notification Email', 'sureforms' ),
					'email_to'       => '{admin_email}',
					'email_reply_to' => '{admin_email}',
					'from_name'      => '{site_title}',
					'from_email'     => '{admin_email}',
					'email_cc'       => '',
					'email_bcc'      => '',
					/* translators: %s: Form title smart tag */
					'subject'        => sprintf( __( 'New Form Submission - %s', 'sureforms' ), '{form_title}' ),
					'email_body'     => '{all_data}',
				],
			];
		}
		if ( ! empty( $notifications['conditions'] ) ) {
			$metas['_srfm_email_conditional_meta'] = (string) wp_json_encode( $notifications['conditions'] );
		}

		$metas = array_merge( $metas, $this->translate_restrictions( self::a( $settings['restrictions'] ?? [] ) ) );

		$delete_on_submit = self::truthy( $settings['delete_entry_on_submission'] ?? 'no' );
		$days             = $settings['auto_delete_days'] ?? ( $meta['auto_delete_days'] ?? null );
		$auto_delete      = self::truthy( $settings['delete_after_x_days'] ?? 'no' ) && is_numeric( $days ) && (int) $days > 0;
		if ( $delete_on_submit || $auto_delete ) {
			$metas['_srfm_compliance'] = [
				[
					'id'                   => 'gdpr',
					'gdpr'                 => true,
					'do_not_store_entries' => $delete_on_submit,
					'auto_delete_entries'  => $auto_delete,
					'auto_delete_days'     => $auto_delete ? (string) (int) $days : '',
				],
			];
		}

		if ( $this->page_breaks > 0 ) {
			$progress                           = self::s( $steps_start['progress_indicator'] ?? '' );
			$metas['_srfm_page_break_settings'] = [
				'is_page_break'           => true,
				'first_page_label'        => '' !== ( $this->step_titles[0] ?? '' ) ? $this->step_titles[0] : __( 'Step 1', 'sureforms' ),
				'progress_indicator_type' => '' === $progress ? 'none' : ( 'progress-bar' === $progress ? 'progress-bar' : 'steps' ),
				'toggle_label'            => ! empty( $this->step_titles ),
				'next_button_text'        => '' !== $this->step_buttons['next'] ? $this->step_buttons['next'] : __( 'Next', 'sureforms' ),
				'back_button_text'        => '' !== $this->step_buttons['back'] ? $this->step_buttons['back'] : __( 'Previous', 'sureforms' ),
				'auto_advance'            => false,
				'auto_advance_hide_next'  => false,
				'review_step'             => false,
				'review_step_label'       => '',
				'review_step_notice'      => '',
			];
		}

		$metas = array_merge( $metas, $this->translate_captcha() );

		$skipped = $this->skipped_settings( $meta );
		if ( ! empty( $skipped ) ) {
			$this->note(
				sprintf(
					/* translators: %s: comma-separated list of Fluent settings. */
					__( 'settings not imported: %s', 'sureforms' ),
					implode( ', ', $skipped )
				)
			);
		}
		return $metas;
	}

	/**
	 * Translate `formSettings.confirmation`.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $conf Fluent confirmation.
	 * @return array<string,mixed>
	 */
	private function translate_confirmation( array $conf ) {
		$message = wp_kses_post( $this->translate_codes( self::s( $conf['messageToShow'] ?? '' ), 'text' ) );
		$entry   = [
			'id'                  => 1,
			'confirmation_type'   => 'same page',
			'page_url'            => '',
			'custom_url'          => '',
			'message'             => '' !== trim( $message ) ? $message : $this->default_confirmation_message(),
			'submission_action'   => 'reset_form' === self::s( $conf['samePageFormBehavior'] ?? '' ) ? 'reset form' : 'hide form',
			'enable_query_params' => false,
			'query_params'        => [],
		];
		$mode    = self::s( $conf['redirectTo'] ?? 'samePage' );
		if ( 'customPage' === $mode ) {
			$page = is_numeric( $conf['customPage'] ?? null ) ? get_permalink( (int) $conf['customPage'] ) : false;
			if ( is_string( $page ) && '' !== $page ) {
				$entry['confirmation_type'] = 'different page';
				$entry['page_url']          = esc_url_raw( $page );
			} else {
				$this->note( __( 'Confirmation redirect page no longer exists (message shown instead)', 'sureforms' ) );
			}
		} elseif ( 'customUrl' === $mode ) {
			$raw = self::s( $conf['customUrl'] ?? '' );
			if ( false !== strpos( $raw, '{' ) ) {
				$this->note( __( 'Confirmation redirect URL contains smart codes (removed)', 'sureforms' ) );
			}
			$url = esc_url_raw( (string) preg_replace( '/\{[^}]*\}/', '', $raw ) );
			if ( '' !== $url ) {
				$entry['confirmation_type'] = 'custom url';
				$entry['custom_url']        = $url;
			}
		}
		if ( 'samePage' !== $mode && self::truthy( $conf['enable_query_string'] ?? 'no' ) ) {
			$params = $this->query_params( self::s( $conf['query_strings'] ?? '' ) );
			if ( ! empty( $params ) ) {
				$entry['enable_query_params'] = true;
				$entry['query_params']        = $params;
			}
		}
		return $entry;
	}

	/**
	 * Parse Fluent `query_strings` into `[ [ key => value ], … ]`.
	 *
	 * @since 2.14.4
	 *
	 * @param string $query Query string (smart codes allowed).
	 * @return array<int,array<string,string>>
	 */
	private function query_params( $query ) {
		$out = [];
		foreach ( explode( '&', ltrim( $query, '?' ) ) as $pair ) {
			if ( '' === trim( $pair ) ) {
				continue;
			}
			$parts = explode( '=', $pair, 2 );
			// Same sanitiser as the reader (generate-form-markup.php); sanitize_key() would lowercase `utm_Campaign`.
			$key = trim( sanitize_text_field( $parts[0] ) );
			if ( '' === $key ) {
				continue;
			}
			$out[] = [ $key => $this->translate_codes( $parts[1] ?? '', 'text' ) ];
		}
		return $out;
	}

	/**
	 * Translate Pro conditional confirmations (`confirmations` rows).
	 *
	 * @since 2.14.4
	 *
	 * @param array<mixed> $rows Fluent rows.
	 * @return string JSON (empty when none).
	 */
	private function translate_conditional_confirmations( array $rows ) {
		$out = [];
		foreach ( $rows as $i => $row ) {
			$row  = self::a( $row );
			$mode = self::s( $row['redirectTo'] ?? 'samePage' );
			$url  = '';
			$lab  = '';
			$to   = 'url';
			if ( 'customPage' === $mode && is_numeric( $row['customPage'] ?? null ) ) {
				$link = get_permalink( (int) $row['customPage'] );
				$url  = is_string( $link ) ? esc_url_raw( $link ) : '';
				$lab  = get_the_title( (int) $row['customPage'] );
				$to   = 'page';
			} elseif ( 'customUrl' === $mode ) {
				$url = esc_url_raw( (string) preg_replace( '/\{[^}]*\}/', '', self::s( $row['customUrl'] ?? '' ) ) );
				$lab = $url;
			}
			/* translators: %d: confirmation number. */
			$name  = '' !== self::s( $row['name'] ?? '' ) ? self::s( $row['name'] ) : sprintf( __( 'Confirmation %d', 'sureforms' ), (int) $i + 1 );
			$rules = $this->rule_list( $row['conditionals'] ?? [], $name );
			$lossy = self::is_lossy( $rules );
			if ( $lossy ) {
				/* translators: %s: confirmation name. */
				$this->note( sprintf( __( 'confirmation "%s" was imported switched off because some of its conditions could not be translated; review it before turning it on', 'sureforms' ), $name ) );
			}
			$cl_rules = null !== $rules ? $rules['rules'] : [];
			$cl_logic = null !== $rules ? $rules['logic'] : '_AND_';
			$out[]    = [
				// A row with looser conditions than in Fluent would replace the
				// default confirmation for submissions it never matched there.
				'status'              => self::truthy( $row['active'] ?? true ) && ! $lossy,
				'name'                => $name,
				'confirmationType'    => 'samePage' === $mode || '' === $url ? 'success_message' : 'redirect',
				'confirmationMessage' => wp_kses_post( $this->translate_codes( self::s( $row['messageToShow'] ?? '' ), 'text' ) ),
				'afterSubmission'     => 'reset_form' === self::s( $row['samePageFormBehavior'] ?? '' ) ? 'reset_form' : 'hide_form',
				'redirectTo'          => $to,
				'redirectUrl'         => [
					'label' => '' !== $lab ? $lab : $url,
					'value' => $url,
				],
				'enableQueryParams'   => false,
				'queryParams'         => [],
				'conditionalLogic'    => [
					'status' => ! empty( $cl_rules ),
					'logic'  => $cl_logic,
					'rules'  => $cl_rules,
				],
			];
		}
		return empty( $out ) ? '' : (string) wp_json_encode( $out );
	}

	/**
	 * Translate every notification row (routing rows fan out to one
	 * notification each, gated by `_srfm_email_conditional_meta`).
	 *
	 * @since 2.14.4
	 *
	 * @param array<mixed> $rows   Fluent notification rows.
	 * @param string       $review What Fluent waits for before sending ('' = nothing).
	 * @return array{list:array<int,array<string,mixed>>,conditions:array<int,array<string,mixed>>}
	 */
	private function translate_notifications( array $rows, $review = '' ) {
		$list       = [];
		$conditions = [];
		// Only Pro's Conditional Emails reads `_srfm_email_conditional_meta`,
		// and it registers that meta only while loaded. Without it, a
		// conditional or routed notification would send on every submission.
		$can_gate = registered_meta_key_exists( 'post', '_srfm_email_conditional_meta', SRFM_FORMS_POST_TYPE );
		foreach ( $rows as $row ) {
			$row     = self::a( $row );
			$name    = self::s( $row['name'] ?? '' );
			$send_to = self::a( $row['sendTo'] ?? [] );
			$type    = self::s( $send_to['type'] ?? 'email' );
			$base    = [
				// Fluent sends only rows with `enabled` explicitly true.
				'status'         => self::truthy( $row['enabled'] ?? false ),
				'is_raw_format'  => self::truthy( $row['asPlainText'] ?? 'no' ),
				'name'           => '' !== $name ? $name : __( 'Notification', 'sureforms' ),
				'email_to'       => '{admin_email}',
				'email_reply_to' => $this->or_default( $this->translate_codes( self::s( $row['replyTo'] ?? '' ), 'text' ), '{admin_email}' ),
				'from_name'      => $this->or_default( $this->translate_codes( self::s( $row['fromName'] ?? '' ), 'text' ), '{site_title}' ),
				'from_email'     => $this->or_default( $this->translate_codes( self::s( $row['fromEmail'] ?? '' ), 'text' ), '{admin_email}' ),
				'email_cc'       => $this->translate_codes( self::s( $row['cc'] ?? '' ), 'text' ),
				'email_bcc'      => $this->translate_codes( self::s( $row['bcc'] ?? '' ), 'text' ),
				'subject'        => $this->or_default( $this->translate_codes( self::s( $row['subject'] ?? '' ), 'text' ), sprintf( /* translators: %s: Form title smart tag */ __( 'New Form Submission - %s', 'sureforms' ), '{form_title}' ) ),
				'email_body'     => $this->or_default( wp_kses_post( $this->translate_codes( self::s( $row['message'] ?? '' ), 'email_body' ) ), '{all_data}' ),
			];
			if ( ! empty( $row['attachments'] ) || ! empty( $row['media_attachments'] ) || ! empty( $row['pdf_attachments'] ) ) {
				/* translators: %s: notification name. */
				$this->note( sprintf( __( 'attachments on notification "%s" (not imported)', 'sureforms' ), $base['name'] ) );
			}
			$own = $this->rule_list( $row['conditionals'] ?? [], $base['name'] );

			// Anything that would make a notification reach more people than it
			// did in Fluent stores it switched off (`off` = true) with a note, so
			// the admin reviews it before it sends anything.
			$targets = [];
			if ( 'field' === $type ) {
				$info      = $this->resolve_ref( self::s( $send_to['field'] ?? '' ) );
				$targets[] = [
					'to'   => null !== $info ? '{form:' . $info['slug'] . '}' : '{admin_email}',
					'rule' => null,
					'off'  => null === $info,
				];
				if ( null === $info ) {
					/* translators: %s: notification name. */
					$this->note( sprintf( __( 'the "send to" field of notification "%s" could not be found; it was imported switched off and set to the admin email', 'sureforms' ), $base['name'] ) );
				}
			} elseif ( 'routing' === $type ) {
				foreach ( self::a( $send_to['routing'] ?? [] ) as $route ) {
					$route     = self::a( $route );
					$address   = self::s( $route['input_value'] ?? ( $route['email'] ?? '' ) );
					$rule      = $this->convert_rule( $route );
					$to        = $this->translate_codes( $address, 'text' );
					$targets[] = [
						'to'   => $to,
						'rule' => $rule,
						'off'  => null === $rule || '' === trim( $to ),
					];
					if ( null === $rule ) {
						/* translators: %s: notification name. */
						$this->note( sprintf( __( 'a routing rule on notification "%s" could not be translated; that recipient was imported switched off', 'sureforms' ), $base['name'] ) );
					} elseif ( '' === trim( $to ) ) {
						/* translators: %s: notification name. */
						$this->note( sprintf( __( 'a routing recipient of notification "%s" could not be resolved; it was imported switched off and set to the admin email', 'sureforms' ), $base['name'] ) );
					}
				}
			} else {
				$raw       = self::s( $send_to['email'] ?? '' );
				$to        = $this->translate_codes( $raw, 'text' );
				$lost      = '' === trim( $to ) && '' !== trim( $raw );
				$empty     = '' === trim( $raw );
				$targets[] = [
					'to'   => $this->or_default( $to, '{admin_email}' ),
					'rule' => null,
					'off'  => $lost || $empty,
				];
				if ( $lost ) {
					/* translators: %s: notification name. */
					$this->note( sprintf( __( 'the "send to" address of notification "%s" could not be resolved; it was imported switched off and set to the admin email', 'sureforms' ), $base['name'] ) );
				} elseif ( $empty && $base['status'] ) {
					// Fluent sends nothing without a recipient.
					/* translators: %s: notification name. */
					$this->note( sprintf( __( 'notification "%s" has no recipient in Fluent Forms; it was imported switched off and set to the admin email', 'sureforms' ), $base['name'] ) );
				}
			}

			// Fluent sends a `payment_success` notification on a form with a
			// Payment Method field only once the payment settles. Payments are
			// not imported, so it would otherwise send on every submission.
			$held = $this->has_payment_method && 'payment_success' === self::s( $row['feed_trigger_event'] ?? '' ) && $base['status'];
			if ( $held ) {
				/* translators: %s: notification name. */
				$this->note( sprintf( __( 'notification "%s" is sent after a successful payment in Fluent Forms; payments are not imported, so it was imported switched off', 'sureforms' ), $base['name'] ) );
			} elseif ( '' !== $review && $base['status'] ) {
				$held = true;
				/* translators: 1: notification name, 2: "admin approval" or "double opt-in confirmation". */
				$this->note( sprintf( __( 'notification "%1$s" is sent only after %2$s in Fluent Forms, which SureForms does not have; it was imported switched off', 'sureforms' ), $base['name'], $review ) );
			}

			$own_lossy = self::is_lossy( $own );
			if ( $own_lossy ) {
				/* translators: %s: notification name. */
				$this->note( sprintf( __( 'notification "%s" was imported switched off because some of its conditions could not be translated; review it before turning it on', 'sureforms' ), $base['name'] ) );
			}

			foreach ( $targets as $n => $target ) {
				$id               = count( $list ) + 1;
				$item             = array_merge( [ 'id' => $id ], $base );
				$item['email_to'] = $this->or_default( $target['to'], '{admin_email}' );
				if ( count( $targets ) > 1 ) {
					$item['name'] = $base['name'] . ' (' . ( $n + 1 ) . ')';
				}
				$off = $target['off'] || $own_lossy || $held;

				$rules = [];
				$logic = '_AND_';
				if ( null !== $own ) {
					$rules = $own['rules'];
					$logic = $own['logic'];
				}
				if ( null !== $target['rule'] ) {
					if ( '_OR_' === $logic && count( $rules ) > 1 ) {
						// (A or B) and route can't be stored as one flat list;
						// keeping only the route would widen who gets the email.
						/* translators: %s: notification name. */
						$this->note( sprintf( __( 'notification "%s" combines "any" conditions with a routing rule, which cannot be imported as-is; it was imported switched off', 'sureforms' ), $item['name'] ) );
						$rules = [];
						$off   = true;
					}
					$rules[] = $target['rule'];
					$logic   = '_AND_';
				}
				if ( ! empty( $rules ) && ! $can_gate && ! $off && $item['status'] ) {
					/* translators: %s: notification name. */
					$this->note( sprintf( __( 'notification "%s" has conditions, which need Conditional Emails in SureForms Premium; it was imported switched off', 'sureforms' ), $item['name'] ) );
					$off = true;
				}
				if ( $off ) {
					$item['status'] = false;
				}
				$list[] = $item;
				if ( ! empty( $rules ) ) {
					$conditions[] = [
						'conditionalLogic' => [
							'id'     => $id,
							'status' => true,
							'logic'  => $logic,
							'rules'  => $rules,
						],
					];
				}
			}
		}
		return [
			'list'       => $list,
			'conditions' => $conditions,
		];
	}

	/**
	 * Convert Fluent `conditionals` into a flat `_AND_` / `_OR_` rule list
	 * (OR-of-ANDs with more than one multi-rule group can't be represented:
	 * the first group is kept and a note raised).
	 *
	 * Returns null only when the source has no conditions. When conditions
	 * exist but some (or all) could not be converted, `dropped` counts them so
	 * the caller can tell a looser rule set apart (see is_lossy()).
	 *
	 * @since 2.14.4
	 *
	 * @param mixed  $conditionals Fluent conditionals.
	 * @param string $owner        Name for notes.
	 * @return array{logic:string,rules:array<int,array<string,string>>,dropped:int}|null
	 */
	private function rule_list( $conditionals, $owner ) {
		$groups = $this->fluent_groups( $conditionals );
		if ( null === $groups ) {
			return null;
		}
		$multi = array_filter( $groups, static fn( $g ) => count( $g ) > 1 );
		if ( count( $groups ) > 1 && ! empty( $multi ) ) {
			/* translators: %s: notification / confirmation name. */
			$this->note( sprintf( __( 'grouped conditions on "%s" were reduced to the first group', 'sureforms' ), $owner ) );
			$groups = [ reset( $groups ) ];
		}
		$logic   = count( $groups ) > 1 ? '_OR_' : '_AND_';
		$rules   = [];
		$dropped = 0;
		foreach ( $groups as $group ) {
			foreach ( $group as $condition ) {
				$rule = $this->convert_rule( $condition );
				if ( null === $rule ) {
					/* translators: %s: notification / confirmation name. */
					$this->note( sprintf( __( 'a condition on "%s" could not be translated', 'sureforms' ), $owner ) );
					++$dropped;
					continue;
				}
				$rules[] = $rule;
			}
		}
		return [
			'logic'   => $logic,
			'rules'   => $rules,
			'dropped' => $dropped,
		];
	}

	/**
	 * Whether dropped conditions made a rule set match more than it did in
	 * Fluent. Dropping a branch of an `_OR_` only narrows the match, so that
	 * is kept; dropping from an `_AND_`, or dropping every rule, widens it
	 * (an empty set matches every submission).
	 *
	 * @since 2.14.4
	 *
	 * @param array{logic:string,rules:array<int,array<string,string>>,dropped:int}|null $rules rule_list() result.
	 * @return bool
	 */
	private static function is_lossy( $rules ) {
		if ( null === $rules || $rules['dropped'] < 1 ) {
			return false;
		}
		return '_AND_' === $rules['logic'] || empty( $rules['rules'] );
	}

	/**
	 * Convert one Fluent condition / routing row into a Pro email/confirmation rule.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $condition `{field, operator, value}`.
	 * @return array<string,string>|null
	 */
	private function convert_rule( array $condition ) {
		$info     = $this->resolve_ref( self::s( $condition['field'] ?? '' ) );
		$operator = self::RULE_OPERATOR_MAP[ self::s( $condition['operator'] ?? '=' ) ] ?? '';
		$value    = self::s( $condition['value'] ?? '' );
		if ( null === $info || '' === $operator || false !== strpos( $value, '{' ) ) {
			return null;
		}
		$value = $info['options'][ $value ] ?? $value;
		if ( ! empty( $info['multiple'] ) && in_array( $operator, [ '_EQUAL_', '_NOT_EQUAL_' ], true ) ) {
			// A multi-value field submits `A | B`; Fluent's `=` / `!=` test
			// whether the value is among the picks, which is Pro's `_IN_` /
			// `_NOT_IN_`. Those split the rule value on commas, so a value
			// with a comma can't be expressed and the rule is not converted.
			// Without them (no Pro, or Pro before 2.7.1) the rule would fall
			// through to "always true", so it is not converted either.
			if ( false !== strpos( $value, ',' ) || ! $this->in_operators_available() ) {
				return null;
			}
			$operator = '_EQUAL_' === $operator ? '_IN_' : '_NOT_IN_';
		}
		return [
			'field'    => '{form:' . $info['slug'] . '}',
			'operator' => $operator,
			'value'    => $value,
		];
	}

	/**
	 * Translate Fluent's IP / country / keyword restrictions into slices of
	 * the Premium restriction meta. Matching is the same on both sides:
	 * exact IPs, ISO country codes (Premium also accepts codes) and
	 * whole-word, case-insensitive keywords. Fluent treats anything but
	 * `fail_on_condition_met` as an allow list.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $restrict Fluent `restrictForm`.
	 * @return void
	 */
	private function translate_guards( array $restrict ) {
		$fields = self::a( $restrict['fields'] ?? [] );
		$slices = [];

		$ip  = self::a( $fields['ip'] ?? [] );
		$ips = implode( ', ', array_filter( array_map( 'trim', explode( ',', self::s( $ip['values'] ?? '' ) ) ) ) );
		if ( self::truthy( $ip['status'] ?? false ) && '' !== $ips ) {
			$slices['ip'] = [
				'status' => true,
				'mode'   => 'fail_on_condition_met' === self::s( $ip['validation_type'] ?? '' ) ? 'block' : 'allow',
				'ips'    => $ips,
			];
		}

		$country   = self::a( $fields['country'] ?? [] );
		$countries = implode( ', ', array_filter( array_map( static fn( $c ) => strtoupper( trim( self::s( $c ) ) ), self::a( $country['values'] ?? [] ) ) ) );
		if ( self::truthy( $country['status'] ?? false ) && '' !== $countries ) {
			$slices['country'] = [
				'status'    => true,
				'mode'      => 'fail_on_condition_met' === self::s( $country['validation_type'] ?? '' ) ? 'block' : 'allow',
				'countries' => $countries,
			];
		}

		$keyword  = self::a( $fields['keywords'] ?? [] );
		$keywords = implode( ', ', array_filter( array_map( 'trim', explode( ',', self::s( $keyword['values'] ?? '' ) ) ) ) );
		if ( self::truthy( $keyword['status'] ?? false ) && '' !== $keywords ) {
			$slices['keyword'] = [
				'status'   => true,
				'keywords' => $keywords,
			];
		}

		if ( empty( $slices ) ) {
			return;
		}
		if ( ! registered_meta_key_exists( 'post', self::RESTRICTION_META, SRFM_FORMS_POST_TYPE ) ) {
			$this->guards_unavailable = true;
			$this->note( __( 'IP / country / keyword restrictions (needs SureForms Premium; not imported)', 'sureforms' ) );
			return;
		}
		$messages = [
			'ip'      => $ip,
			'country' => $country,
			'keyword' => $keyword,
		];
		foreach ( $slices as $slice => $values ) {
			$message = wp_strip_all_tags( self::s( $messages[ $slice ]['message'] ?? '' ) );
			if ( '' !== $message ) {
				$values['message'] = $message;
			}
			$this->guard_slices[ $slice ] = $values;
		}
	}

	/**
	 * Translate entry limits, scheduling and login restriction.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $restrictions Fluent restrictions.
	 * @return array<string,mixed>
	 */
	private function translate_restrictions( array $restrictions ) {
		$metas    = [];
		$limit    = self::a( $restrictions['limitNumberOfEntries'] ?? [] );
		$schedule = self::a( $restrictions['scheduleForm'] ?? [] );
		$data     = [];

		if ( self::truthy( $limit['enabled'] ?? false ) && is_numeric( $limit['numberOfEntries'] ?? null ) ) {
			$data['status']     = true;
			$data['maxEntries'] = (int) $limit['numberOfEntries'];
			$msg                = self::s( $limit['limitReachedMsg'] ?? '' );
			if ( '' !== $msg ) {
				$data['message'] = wp_strip_all_tags( $msg );
			}
			$period = self::s( $limit['period'] ?? 'total' );
			if ( in_array( $period, [ 'day', 'week', 'month', 'year' ], true ) ) {
				$metas['_srfm_recurring_entry_limit'] = (string) wp_json_encode( [ 'period' => $period ] );
				/* translators: %s: period (day/week/month/year). */
				$this->note( sprintf( __( 'entry limit per %s imported; the recurring window needs SureForms Premium (otherwise the limit counts all entries)', 'sureforms' ), $period ) );
			}
		}

		if ( self::truthy( $schedule['enabled'] ?? false ) ) {
			$start = $this->schedule_parts( self::s( $schedule['start'] ?? '' ) );
			$end   = $this->schedule_parts( self::s( $schedule['end'] ?? '' ) );
			if ( null === $start && null === $end ) {
				$this->note( __( 'form schedule dates could not be read (not imported)', 'sureforms' ) );
			} else {
				$data['schedulingStatus'] = true;
				if ( null !== $start ) {
					$data['startDate']     = $start['date'];
					$data['startHours']    = $start['hours'];
					$data['startMinutes']  = $start['minutes'];
					$data['startMeridiem'] = $start['meridiem'];
				}
				if ( null !== $end ) {
					$data['date']     = $end['date'];
					$data['hours']    = $end['hours'];
					$data['minutes']  = $end['minutes'];
					$data['meridiem'] = $end['meridiem'];
				}
				$pending = self::s( $schedule['pendingMsg'] ?? '' );
				$expired = self::s( $schedule['expiredMsg'] ?? '' );
				if ( '' !== $pending ) {
					$data['schedulingNotStartedMessage'] = wp_strip_all_tags( $pending );
				}
				if ( '' !== $expired ) {
					$data['schedulingEndedMessage'] = wp_strip_all_tags( $expired );
				}
				$days = self::a( $schedule['selectedDays'] ?? [] );
				if ( ! empty( $days ) && count( $days ) < 7 ) {
					$this->note( __( 'schedule weekdays (not imported; the form is open every day in the window)', 'sureforms' ) );
				}
			}
		}

		if ( ! empty( $data ) ) {
			$metas['_srfm_form_restriction'] = (string) wp_json_encode(
				array_merge(
					[
						'status'           => false,
						'maxEntries'       => 0,
						'schedulingStatus' => false,
					],
					$data
				)
			);
		}

		$login = self::a( $restrictions['requireLogin'] ?? [] );
		if ( self::truthy( $login['enabled'] ?? false ) && ! registered_meta_key_exists( 'post', self::RESTRICTION_META, SRFM_FORMS_POST_TYPE ) ) {
			// Nothing reads the restriction without SureForms Pro, and a
			// login-only row would hide Pro's site-wide defaults once Pro is
			// activated, so nothing is written. A row from an earlier import
			// is left as it is (see apply_login_restriction()).
			$this->login_unavailable = true;
			$this->note( __( 'require login (needs SureForms Premium; not imported)', 'sureforms' ) );
		} elseif ( self::truthy( $login['enabled'] ?? false ) ) {
			// Written after the post exists, on top of the restriction value the
			// form already has (see apply_login_restriction()).
			$this->login_restriction = [
				'message' => wp_strip_all_tags( self::s( $login['requireLoginMsg'] ?? '' ) ),
			];
		}
		if ( self::truthy( self::get( $restrictions, 'denyEmptySubmission.enabled' ) ) ) {
			$this->note( __( 'empty-submission blocking (not imported)', 'sureforms' ) );
		}
		if ( self::truthy( self::get( $restrictions, 'restrictForm.enabled' ) ) ) {
			$this->translate_guards( self::a( $restrictions['restrictForm'] ) );
		}
		return $metas;
	}

	/**
	 * Split a Fluent schedule date-time into SureForms restriction parts.
	 *
	 * @since 2.14.4
	 *
	 * @param string $value Date-time string.
	 * @return array{date:string,hours:string,minutes:string,meridiem:string}|null
	 */
	private function schedule_parts( $value ) {
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}
		$dt = date_create( $value );
		if ( false === $dt ) {
			return null;
		}
		return [
			'date'     => $dt->format( 'Y-m-d' ),
			'hours'    => $dt->format( 'h' ),
			'minutes'  => $dt->format( 'i' ),
			'meridiem' => $dt->format( 'A' ),
		];
	}

	/**
	 * Captcha type — set only when SureForms already has keys for it, because
	 * a captcha type without keys makes every submission fail.
	 *
	 * @since 2.14.4
	 *
	 * @return array<string,string>
	 */
	private function translate_captcha() {
		if ( '' === $this->captcha ) {
			return [];
		}
		$options = get_option( 'srfm_security_settings_options' );
		$options = is_array( $options ) ? $options : [];
		$has     = static fn( $a, $b ) => '' !== self::s( $options[ $a ] ?? '' ) && '' !== self::s( $options[ $b ] ?? '' );
		$type    = '';
		$version = '';
		if ( 'recaptcha' === $this->captcha ) {
			$details = get_option( '_fluentform_reCaptcha_details' );
			$api     = is_array( $details ) ? self::s( $details['api_version'] ?? '' ) : '';
			$version = 'v3_invisible' === $api ? 'v3-reCAPTCHA' : 'v2-checkbox';
			$keys    = 'v3-reCAPTCHA' === $version ? [ 'srfm_v3_site_key', 'srfm_v3_secret_key' ] : [ 'srfm_v2_checkbox_site_key', 'srfm_v2_checkbox_secret_key' ];
			$type    = $has( $keys[0], $keys[1] ) ? 'g-recaptcha' : '';
		} elseif ( 'hcaptcha' === $this->captcha ) {
			$type = $has( 'srfm_hcaptcha_site_key', 'srfm_hcaptcha_secret_key' ) ? 'hcaptcha' : '';
		} elseif ( 'turnstile' === $this->captcha ) {
			$type = $has( 'srfm_cf_turnstile_site_key', 'srfm_cf_turnstile_secret_key' ) ? 'cf-turnstile' : '';
		}
		if ( '' === $type ) {
			$this->note( __( 'CAPTCHA (add the keys in SureForms → Settings → Security, then enable it on the form)', 'sureforms' ) );
			return [];
		}
		$out = [ '_srfm_captcha_security_type' => $type ];
		if ( 'g-recaptcha' === $type ) {
			$out['_srfm_form_recaptcha'] = $version;
		}
		return $out;
	}

	/**
	 * Labels for Fluent settings that are not imported.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $meta Grouped meta.
	 * @return array<int,string>
	 */
	private function skipped_settings( array $meta ) {
		$out    = [];
		$status = static fn( $v ) => self::truthy( self::get( self::a( $v ), 'status' ) );
		$checks = [
			'_ff_form_styles'              => [ __( 'Form styles (colours, fonts, spacing)', 'sureforms' ), static fn( $v ) => ! empty( $v ) ],
			'step_data_persistency_status' => [ __( 'Save progress between steps', 'sureforms' ), static fn( $v ) => 'yes' === self::s( $v ) ],
			'double_optin_settings'        => [ __( 'Double opt-in', 'sureforms' ), $status ],
			'admin_approval_settings'      => [ __( 'Admin approval', 'sureforms' ), $status ],
			'advancedValidationSettings'   => [ __( 'Advanced validation', 'sureforms' ), $status ],
			'_custom_form_css'             => [ __( 'Custom CSS', 'sureforms' ), static fn( $v ) => '' !== trim( self::s( $v ) ) ],
			'_custom_form_js'              => [ __( 'Custom JavaScript', 'sureforms' ), static fn( $v ) => '' !== trim( self::s( $v ) ) ],
			'_payment_settings'            => [ __( 'Payment settings', 'sureforms' ), static fn( $v ) => ! empty( $v ) ],
			'_quiz_settings'               => [ __( 'Quiz', 'sureforms' ), static fn( $v ) => ! empty( $v ) ],
			'is_conversion_form'           => [ __( 'Conversational form', 'sureforms' ), static fn( $v ) => 'yes' === self::s( $v ) ],
			'form_save_state_status'       => [ __( 'Save & Resume', 'sureforms' ), static fn( $v ) => 'yes' === self::s( $v ) ],
			'_landing_page_settings'       => [ __( 'Landing page', 'sureforms' ), $status ],
		];
		foreach ( $checks as $key => $check ) {
			if ( isset( $meta[ $key ] ) && ( $check[1] )( $meta[ $key ] ) ) {
				$out[] = $check[0];
			}
		}
		$form_label_side = in_array( self::s( self::get( self::a( $meta['formSettings'] ?? [] ), 'layout.labelPlacement' ) ), [ 'left', 'right' ], true );
		if ( $this->side_labels || $form_label_side ) {
			$out[] = __( 'Labels beside fields (SureForms shows labels above fields)', 'sureforms' );
		}
		foreach ( $meta as $key => $value ) {
			$key = (string) $key;
			if ( 'postFeeds' === $key || 'fluentform_webhook_feed' === $key || 'slack' === $key || preg_match( '/_feeds?$/', $key ) ) {
				$count = is_array( $value ) && isset( $value[0] ) ? count( $value ) : 1;
				$label = [
					'fluentform_webhook_feed' => __( 'Webhooks', 'sureforms' ),
					'postFeeds'               => __( 'Post creation', 'sureforms' ),
					'pdf_feeds'               => __( 'PDF feeds', 'sureforms' ),
					'_pdf_feeds'              => __( 'PDF feeds', 'sureforms' ),
					'slack'                   => __( 'Slack', 'sureforms' ),
				][ $key ] ?? ucwords( trim( str_replace( [ 'fluentform_', '_feeds', '_feed', '_' ], [ '', '', '', ' ' ], $key ) ) );
				$out[] = $label . ' (' . $count . ')';
			}
		}
		return $out;
	}

	// -------------------------------------------------------------------------
	// Smart codes.
	// -------------------------------------------------------------------------

	/**
	 * Translate Fluent smart codes to SureForms smart tags. Only Fluent-shaped
	 * tokens are touched; unknown Fluent codes are removed and noted once.
	 *
	 * @since 2.14.4
	 *
	 * @param string $text    Source text.
	 * @param string $context `email_body` (allows `{all_data}`) or `text`.
	 * @return string
	 */
	private function translate_codes( $text, $context ) {
		if ( '' === $text || false === strpos( $text, '{' ) ) {
			return $text;
		}
		$pattern = '/\{(inputs|labels|wp|date|embed_post|user|browser|submission|get|cookie|random_string|payment|pdf|post|render_images|chat_gpt_response|dynamic)\.([^{}\s]+)\}|\{(all_data|all_data_without_hidden_fields|form_title|ip|http_referer|quiz_result)\}/';
		$marker  = "\x00";
		$out     = (string) preg_replace_callback(
			$pattern,
			function ( $m ) use ( $context, $marker ) {
				$token = $m[0];
				$out   = '' !== ( $m[3] ?? '' ) ? $this->translate_bare_code( $m[3], $context ) : $this->translate_group_code( $m[1], $m[2] );
				if ( null === $out ) {
					$this->dropped_codes[ $token ] = 1;
					return $marker;
				}
				return $out;
			},
			$text
		);
		if ( false === strpos( $out, $marker ) ) {
			return $out;
		}
		// A dropped code that sat alone in brackets (Fluent's default
		// subject is `[{inputs.names}] New Form Submission`) would leave `[]`.
		$out = (string) preg_replace( '/[ \t]*[\[(]\x00[\])][ \t]*/', ' ', $out );
		$out = str_replace( $marker, '', $out );
		return 'text' === $context ? trim( $out ) : $out;
	}

	/**
	 * Translate a bare `{code}`.
	 *
	 * @since 2.14.4
	 *
	 * @param string $code    Code.
	 * @param string $context Context.
	 * @return string|null
	 */
	private function translate_bare_code( $code, $context ) {
		if ( in_array( $code, [ 'all_data', 'all_data_without_hidden_fields' ], true ) ) {
			return 'email_body' === $context ? '{all_data}' : null;
		}
		if ( in_array( $code, [ 'form_title', 'ip', 'http_referer' ], true ) ) {
			return '{' . $code . '}';
		}
		return null;
	}

	/**
	 * Translate a `{group.prop}` code.
	 *
	 * @since 2.14.4
	 *
	 * @param string $group Group.
	 * @param string $prop  Property path.
	 * @return string|null
	 */
	private function translate_group_code( $group, $prop ) {
		$static = [
			'wp.admin_email'        => '{admin_email}',
			'wp.site_title'         => '{site_title}',
			'wp.site_url'           => '{site_url}',
			'date.m/d/Y'            => '{date_mdy}',
			'date.d/m/Y'            => '{date_dmy}',
			'embed_post.ID'         => '{embed_post_id}',
			'embed_post.post_title' => '{embed_post_title}',
			'embed_post.permalink'  => '{embed_post_url}',
			'user.ID'               => '{user_id}',
			'user.display_name'     => '{user_display_name}',
			'user.first_name'       => '{user_first_name}',
			'user.last_name'        => '{user_last_name}',
			'user.user_email'       => '{user_email}',
			'user.user_login'       => '{user_login}',
			'browser.name'          => '{browser_name}',
			'browser.platform'      => '{browser_platform}',
			'submission.id'         => '{entry_id}',
		];
		$key    = $group . '.' . $prop;
		if ( isset( $static[ $key ] ) ) {
			return $static[ $key ];
		}
		if ( 'get' === $group && preg_match( '/^[A-Za-z0-9_-]+$/', $prop ) ) {
			return '{get_input:' . $prop . '}';
		}
		if ( 'cookie' === $group && preg_match( '/^[A-Za-z0-9_-]+$/', $prop ) ) {
			return '{get_cookie:' . $prop . '}';
		}
		if ( 'labels' === $group ) {
			$info = $this->resolve_ref( $prop );
			return null !== $info ? $info['label'] : null;
		}
		if ( 'inputs' === $group ) {
			return $this->input_tag( $prop );
		}
		return null;
	}

	/**
	 * `{inputs.name[.sub]}` → `{form:slug}` (composite fields expand to their subs).
	 *
	 * @since 2.14.4
	 *
	 * @param string $prop `name`, `name.sub`, `name.label`, `name.value`.
	 * @return string|null
	 */
	private function input_tag( $prop ) {
		$parts = explode( '.', $prop );
		$name  = $parts[0];
		$sub   = $parts[1] ?? '';
		if ( in_array( $sub, [ 'label', 'value' ], true ) ) {
			$sub = '';
		}
		$entry = self::a( $this->field_map[ $name ] ?? [] );
		$subs  = self::a( $entry['subs'] ?? [] );
		if ( '' !== $sub ) {
			$info = $this->refs[ $name . '[' . $sub . ']' ] ?? null;
			return null !== $info ? '{form:' . $info['slug'] . '}' : null;
		}
		if ( ! empty( $subs ) && in_array( self::s( $entry['type'] ?? '' ), [ 'input_name', 'address' ], true ) ) {
			$tags = [];
			foreach ( $subs as $s ) {
				$tags[] = '{form:' . self::s( self::get( self::a( $s ), 'slug' ) ) . '}';
			}
			return implode( 'address' === self::s( $entry['type'] ?? '' ) ? ', ' : ' ', $tags );
		}
		$slug = self::s( $entry['slug'] ?? '' );
		return '' !== $slug ? '{form:' . $slug . '}' : null;
	}

	// -------------------------------------------------------------------------
	// Small helpers.
	// -------------------------------------------------------------------------

	/**
	 * Translate a jQuery-mask pattern (0/9/A/S) to Inputmask tokens (9/a/*).
	 *
	 * @since 2.14.4
	 *
	 * @param string $mask Fluent mask.
	 * @return string
	 */
	private function translate_mask( $mask ) {
		return strtr(
			$mask,
			[
				'0' => '9',
				'A' => '*',
				'S' => 'a',
			]
		);
	}

	/**
	 * Detect date / time tokens in a PHP/flatpickr format.
	 *
	 * @since 2.14.4
	 *
	 * @param string $format Format.
	 * @return array{date:bool,time:bool,twelve:bool}
	 */
	private function date_parts( $format ) {
		return [
			'date'   => (bool) preg_match( '/[djmnMFYyDlJ]/', $format ),
			'time'   => (bool) preg_match( '/[HhGgiK]/', $format ),
			'twelve' => (bool) preg_match( '/[hgKA]/', $format ),
		];
	}

	/**
	 * Normalise a Fluent date format to one of SureForms' three.
	 *
	 * @since 2.14.4
	 *
	 * @param string $format Fluent format.
	 * @return string
	 */
	private function normalise_date_format( $format ) {
		$first = (string) preg_replace( '/[^djmnMFYy]/', '', $format );
		$first = '' !== $first ? $first[0] : 'm';
		if ( in_array( $first, [ 'd', 'j' ], true ) ) {
			return 'dd/mm/yyyy';
		}
		if ( in_array( $first, [ 'Y', 'y' ], true ) ) {
			return 'yyyy/mm/dd';
		}
		return 'mm/dd/yyyy';
	}

	/**
	 * Normalise element aliases.
	 *
	 * @since 2.14.4
	 *
	 * @param string $type Element key.
	 * @return string
	 */
	private function normalise_element( $type ) {
		$aliases = [
			'color-picker' => 'color_picker',
			'input_repeat' => 'repeater_field',
		];
		return $aliases[ $type ] ?? $type;
	}

	/**
	 * Translated label for Fluent elements SureForms cannot represent.
	 *
	 * @since 2.14.4
	 *
	 * @param string $type Element.
	 * @return string '' when supported.
	 */
	private function unsupported_label( $type ) {
		$labels = [
			'chained_select'       => __( 'Chained Select', 'sureforms' ),
			'input_ranking'        => __( 'Ranking', 'sureforms' ),
			'shortcode'            => __( 'Shortcode', 'sureforms' ),
			'action_hook'          => __( 'Action Hook', 'sureforms' ),
			'save_progress_button' => __( 'Save & Resume button', 'sureforms' ),
			'quiz_score'           => __( 'Quiz Score', 'sureforms' ),
			'chat'                 => __( 'ChatGPT chat', 'sureforms' ),
			'welcome_screen'       => __( 'Welcome Screen', 'sureforms' ),
			'payment_coupon'       => __( 'Coupon', 'sureforms' ),
		];
		if ( isset( $labels[ $type ] ) ) {
			return $labels[ $type ];
		}
		if ( in_array( $type, [ 'post_title', 'post_content', 'post_excerpt', 'featured_image', 'post_update', 'taxonomy' ], true ) ) {
			return __( 'Post field', 'sureforms' );
		}
		if ( in_array( $type, [ 'multi_payment_component', 'subscription_payment_component', 'custom_payment_component', 'item_quantity_component', 'payment_method', 'payment_summary_component', 'stripe_inline' ], true ) ) {
			return __( 'Payment field', 'sureforms' );
		}
		/** This filter is documented in emit_simple(). */
		$map = (array) apply_filters( 'srfm_migrator_tag_to_template_map', $this->default_field_map(), $this->key );
		return isset( $map[ $type ] ) ? '' : $type;
	}

	/**
	 * Label used when a Pro-only target had no subscriber.
	 *
	 * @since 2.14.4
	 *
	 * @param string $type Element.
	 * @return string
	 */
	private function pro_label( $type ) {
		$hint   = $this->premium_hint();
		$labels = [
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			'input_hidden'       => sprintf( __( 'Hidden field (%s)', 'sureforms' ), $hint ),
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			'input_file'         => sprintf( __( 'File upload (%s)', 'sureforms' ), $hint ),
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			'input_image'        => sprintf( __( 'Image upload (%s)', 'sureforms' ), $hint ),
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			'ratings'            => sprintf( __( 'Rating (%s)', 'sureforms' ), $hint ),
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			'net_promoter_score' => sprintf( __( 'Net Promoter Score (%s)', 'sureforms' ), $hint ),
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			'rangeslider'        => sprintf( __( 'Range slider (%s)', 'sureforms' ), $hint ),
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			'custom_html'        => sprintf( __( 'Custom HTML (%s)', 'sureforms' ), $hint ),
			/* translators: %s: "needs SureForms Premium" or "update SureForms Premium". */
			'signature'          => sprintf( __( 'Signature (%s)', 'sureforms' ), $hint ),
		];
		return $labels[ $type ] ?? $type;
	}

	/**
	 * Why a Premium-only part was not imported: Premium is missing, or it is
	 * active but older than the Fluent importer (its fields then drop too).
	 *
	 * @since 2.14.4
	 *
	 * @return string
	 */
	private function premium_hint() {
		return $this->premium_outdated()
			? __( 'update SureForms Premium to import it', 'sureforms' )
			: __( 'needs SureForms Premium', 'sureforms' );
	}

	/**
	 * Fluent field name (`attributes.name`) with a fallback.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el       Element.
	 * @param string              $fallback Fallback.
	 * @return string
	 */
	private function field_name( array $el, $fallback ) {
		$name = self::s( self::get( $el, 'attributes.name' ) );
		return '' !== $name ? $name : $fallback;
	}

	/**
	 * Slug seed for a repeater column. Fluent 6.2 columns usually have no
	 * `attributes.name`, so the label is used, unless it would slugify to
	 * percent-encoded text (non-Latin labels), which then appears inside
	 * `{form:…}` tags; such columns get `col-N` instead.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $col   Column element.
	 * @param string              $label Column label.
	 * @param int                 $index Zero-based column index.
	 * @return string
	 */
	private function column_seed( array $col, $label, $index ) {
		$name = self::s( self::get( $col, 'attributes.name' ) );
		if ( '' !== $name ) {
			return $name;
		}
		$slug = sanitize_title( $label );
		return '' !== $slug && false === strpos( $slug, '%' ) ? $label : 'col-' . ( $index + 1 );
	}

	/**
	 * Visible label: `settings.label`, else `admin_field_label`.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el Element.
	 * @return string
	 */
	private function label_of( array $el ) {
		$label = self::s( self::get( $el, 'settings.label' ) );
		return '' !== $label ? $label : self::s( self::get( $el, 'settings.admin_field_label' ) );
	}

	/**
	 * Placeholder: `settings.placeholder`, else `attributes.placeholder`.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el Element.
	 * @return string
	 */
	private function placeholder_of( array $el ) {
		$p = self::s( self::get( $el, 'settings.placeholder' ) );
		return '' !== $p ? $p : self::s( self::get( $el, 'attributes.placeholder' ) );
	}

	/**
	 * Whether `validation_rules.required.value` is set.
	 *
	 * @since 2.14.4
	 *
	 * @param array<string,mixed> $el Element.
	 * @return bool
	 */
	private function is_required( array $el ) {
		return self::truthy( self::get( $el, 'settings.validation_rules.required.value' ) );
	}

	/**
	 * Key → label string map from a Fluent object.
	 *
	 * @since 2.14.4
	 *
	 * @param mixed $value Raw map.
	 * @return array<string,string>
	 */
	private function string_map( $value ) {
		$out = [];
		foreach ( self::a( $value ) as $k => $v ) {
			$out[ (string) $k ] = self::s( $v );
		}
		return $out;
	}

	/**
	 * Fallback for empty strings.
	 *
	 * @since 2.14.4
	 *
	 * @param string $value   Value.
	 * @param string $default Default.
	 * @return string
	 */
	private function or_default( $value, $default ) {
		return '' !== trim( $value ) ? $value : $default;
	}

	/**
	 * Push a per-form note (prefixed with form title + id; the unsupported
	 * list is one flat list across all selected forms).
	 *
	 * @since 2.14.4
	 *
	 * @param string $detail Note text.
	 * @return void
	 */
	private function note( $detail ) {
		$this->note_unsupported(
			sprintf(
				/* translators: 1: form title, 2: Fluent form id, 3: what was not imported. */
				__( '%1$s (Fluent #%2$d): %3$s', 'sureforms' ),
				$this->src_title,
				$this->src_id,
				$detail
			)
		);
	}

	/**
	 * Note a field-level loss: "<what> '<label>'".
	 *
	 * @since 2.14.4
	 *
	 * @param string $what  Field kind / reason.
	 * @param string $label Field label.
	 * @return void
	 */
	private function note_field( $what, $label ) {
		$label = trim( wp_strip_all_tags( $label ) );
		$this->note( '' !== $label ? sprintf( "%s '%s'", $what, $label ) : $what );
	}

	/**
	 * Read a dot path from an array.
	 *
	 * @since 2.14.4
	 *
	 * @param array<mixed> $arr  Array.
	 * @param string       $path Dot path.
	 * @return mixed
	 */
	private static function get( array $arr, $path ) {
		$cur = $arr;
		foreach ( explode( '.', $path ) as $seg ) {
			if ( ! is_array( $cur ) || ! array_key_exists( $seg, $cur ) ) {
				return null;
			}
			$cur = $cur[ $seg ];
		}
		return $cur;
	}

	/**
	 * Coerce to array.
	 *
	 * @since 2.14.4
	 *
	 * @param mixed $value Value.
	 * @return array<mixed>
	 */
	private static function a( $value ) {
		return is_array( $value ) ? $value : [];
	}

	/**
	 * Coerce scalar to string.
	 *
	 * @since 2.14.4
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function s( $value ) {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Fluent truthiness (`true`, `"yes"`, `1`, `"on"`).
	 *
	 * @since 2.14.4
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function truthy( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		return in_array( strtolower( self::s( $value ) ), [ '1', 'yes', 'true', 'on' ], true );
	}

	/**
	 * Numeric value as int when whole, else float (keeps decimals).
	 *
	 * @since 2.14.4
	 *
	 * @param mixed $value Numeric value.
	 * @return int|float
	 */
	private static function number( $value ) {
		$f = (float) self::s( $value );
		return floor( $f ) === $f ? (int) $f : $f;
	}
}
