<?php
/**
 * Abstract Ability Base Class.
 *
 * Provides the foundation for all SureForms abilities registered
 * with the WordPress Abilities API (WP 6.9+).
 *
 * @package sureforms
 * @since 2.5.2
 */

namespace SRFM\Inc\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Abstract_Ability class.
 *
 * All SureForms abilities must extend this class and implement
 * the abstract methods: get_input_schema(), get_output_schema(), and execute().
 *
 * @since 2.5.2
 */
abstract class Abstract_Ability {
	/**
	 * Minimum required capability for registration policy enforcement.
	 *
	 * @since 2.5.2
	 */
	private const MIN_CAPABILITY = 'manage_options';

	/**
	 * Admin screens an AI agent should favour each resource's abilities on.
	 *
	 * @since 2.14.7
	 */
	private const BOOST_SCREENS = [
		'forms'     => [ 'toplevel_page_sureforms_menu', 'sureforms_page_sureforms_forms', SRFM_FORMS_POST_TYPE ],
		'entries'   => [ 'toplevel_page_sureforms_menu', 'sureforms_page_' . SRFM_ENTRIES ],
		'settings'  => [ 'sureforms_page_sureforms_form_settings' ],
		'analytics' => [ 'toplevel_page_sureforms_menu', 'sureforms_page_sureforms_forms' ],
	];
	/**
	 * Unique ability identifier.
	 *
	 * @var string
	 * @since 2.5.2
	 */
	protected $id = '';

	/**
	 * Human-readable label.
	 *
	 * @var string
	 * @since 2.5.2
	 */
	protected $label = '';

	/**
	 * Ability description.
	 *
	 * @var string
	 * @since 2.5.2
	 */
	protected $description = '';

	/**
	 * Ability category.
	 *
	 * @var string
	 * @since 2.5.2
	 */
	protected $category = 'sureforms';

	/**
	 * Required WordPress capability.
	 *
	 * @var string
	 * @since 2.5.2
	 */
	protected $capability = 'manage_options';

	/**
	 * Option gate key.
	 *
	 * When non-empty, the ability is disabled only if the option is explicitly set to '0'.
	 * Abilities default to enabled — they are only gated off when an admin explicitly
	 * disables them via the AI settings page.
	 *
	 * @var string
	 * @since 2.6.0
	 */
	protected $gated = '';

	/**
	 * Kind of operation, as AI agents classify tools: read, list, search, write or delete.
	 *
	 * Left empty, get_tool_type() derives it from the readonly annotation.
	 *
	 * @var string
	 * @since 2.14.7
	 */
	protected $tool_type = '';

	/**
	 * Data the ability operates on: forms, entries, settings or analytics.
	 *
	 * Abilities sharing a resource let an agent read before it writes.
	 *
	 * @var string
	 * @since 2.14.7
	 */
	protected $resource = '';

	/**
	 * Get the JSON Schema for ability input.
	 *
	 * @since 2.5.2
	 * @return array<string,mixed>
	 */
	abstract public function get_input_schema();

	/**
	 * Get the JSON Schema for ability output.
	 *
	 * @since 2.5.2
	 * @return array<string,mixed>
	 */
	abstract public function get_output_schema();

	/**
	 * Execute the ability.
	 *
	 * @param array<string,mixed> $input Validated input data.
	 * @since 2.5.2
	 * @return array<string,mixed>|\WP_Error
	 */
	abstract public function execute( $input );

	/**
	 * Check whether this ability is enabled based on its option gate.
	 *
	 * Returns false when the ability has a gate key and the corresponding
	 * option is falsy. Used by the registrar to skip registration of
	 * disabled abilities so they don't appear in MCP listings.
	 *
	 * @since 2.6.0
	 * @return bool
	 */
	public function is_enabled() {
		if ( ! empty( $this->gated ) && ! get_option( $this->gated, true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Permission callback.
	 *
	 * Delegates to current_user_can() with the configured capability.
	 *
	 * @since 2.5.2
	 * @return bool
	 */
	public function permission_callback() {
		if ( ! get_option( 'srfm_abilities_api', false ) ) {
			return false;
		}

		if ( ! $this->is_enabled() ) {
			return false;
		}

		return current_user_can( $this->capability );
	}

	/**
	 * Check if this ability meets the minimum capability policy.
	 *
	 * Prevents third-party abilities registered via srfm_register_abilities
	 * from downgrading the required capability below manage_options.
	 *
	 * @since 2.5.2
	 * @return bool
	 */
	public function meets_capability_policy() {
		return self::MIN_CAPABILITY === $this->capability;
	}

	/**
	 * Get ability annotations.
	 *
	 * Returns MCP-compatible annotations for readonly, destructive, idempotent,
	 * priority, and openWorldHint flags. Subclasses should override to customize.
	 *
	 * @since 2.5.2
	 * @return array<string,bool|float|string>
	 */
	public function get_annotations() {
		return [
			'readonly'      => false,
			'destructive'   => false,
			'idempotent'    => false,
			'priority'      => 2.0,
			'openWorldHint' => false,
		];
	}

	/**
	 * Kind of operation this ability performs.
	 *
	 * Falls back to `write` for any ability not annotated readonly, so a
	 * state-changing ability is never classed as a read by omission.
	 *
	 * @since 2.14.7
	 * @return string
	 */
	public function get_tool_type() {
		if ( '' !== $this->tool_type ) {
			return $this->tool_type;
		}

		$annotations = $this->get_annotations();

		return ! empty( $annotations['readonly'] ) ? 'read' : 'write';
	}

	/**
	 * Natural-language requests this ability answers, for AI tool search.
	 *
	 * @since 2.14.7
	 * @return array<int,string>
	 */
	public function get_examples() {
		return [];
	}

	/**
	 * Data the ability operates on.
	 *
	 * @since 2.14.7
	 * @return string
	 */
	public function get_resource() {
		return $this->resource;
	}

	/**
	 * Admin screen ids where this ability is most relevant.
	 *
	 * @since 2.14.7
	 * @return array<int,string>
	 */
	public function get_boost_screens() {
		return self::BOOST_SCREENS[ $this->resource ] ?? [];
	}

	/**
	 * Execution wrapper with pre/post hooks.
	 *
	 * @param array<string,mixed> $input Validated input data.
	 * @since 2.5.2
	 * @return array<string,mixed>|\WP_Error
	 */
	public function execute_wrapper( $input ) {
		/**
		 * Fires before an ability is executed.
		 *
		 * @param string              $id    Ability ID.
		 * @param array<string,mixed> $input Input data.
		 * @since 2.5.2
		 */
		do_action( 'srfm_before_ability_execute', $this->id, $input );

		$output = $this->execute( $input );

		if ( ! is_wp_error( $output ) ) {
			/**
			 * Filters a successful ability result.
			 *
			 * Runs after execute() has made its changes, so the result can be
			 * extended or follow-up writes made. Not applied to errors. Return a
			 * WP_Error to report a failed follow-up write; execute()'s own
			 * changes are already saved by then. Any other non-array return
			 * keeps the original output. Keys added here must also be
			 * declared through srfm_ability_output_schema.
			 *
			 * @param array<string,mixed> $output Output data.
			 * @param string              $id     Ability ID.
			 * @param array<string,mixed> $input  Input data.
			 * @since 2.14.7
			 */
			$filtered = apply_filters( 'srfm_ability_output', $output, $this->id, $input );
			// @phpstan-ignore-next-line -- a filter may return anything, not only the array it was given.
			if ( is_array( $filtered ) || is_wp_error( $filtered ) ) {
				$output = $filtered;
			}
		}

		/**
		 * Fires after an ability is executed.
		 *
		 * @param string                        $id     Ability ID.
		 * @param array<string,mixed>           $input  Input data.
		 * @param array<string,mixed>|\WP_Error $output Output data.
		 * @since 2.5.2
		 */
		do_action( 'srfm_after_ability_execute', $this->id, $input, $output );

		return $output;
	}

	/**
	 * Register this ability with the WordPress Abilities API.
	 *
	 * @since 2.5.2
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$meta = [
			'show_in_rest'            => true,
			'annotations'             => $this->get_annotations(),
			'mcp'                     => [
				'public' => false,
			],
			'tool_type'               => $this->get_tool_type(),
			'resource'                => $this->get_resource(),
			'examples'                => $this->get_examples(),
			'boost_screens'           => $this->get_boost_screens(),
			'version'                 => '1.0.0',
			'required_plugin'         => 'sureforms',
			'required_plugin_version' => SRFM_VER,
		];

		/**
		 * Filters the meta an ability registers with.
		 *
		 * For adding keys such as examples. `tool_type` and `annotations`, which
		 * AI clients read to decide whether to ask the user before running the
		 * ability, and `mcp` and `show_in_rest`, which decide where it is
		 * published, are reset to the ability's own values afterwards.
		 *
		 * @param array<string,mixed> $meta    Ability meta.
		 * @param string              $id      Ability ID.
		 * @param Abstract_Ability    $ability Ability instance.
		 * @since 2.14.7
		 */
		$filtered_meta = apply_filters( 'srfm_ability_meta', $meta, $this->id, $this );
		$filtered_meta = is_array( $filtered_meta ) ? $filtered_meta : $meta;

		foreach ( [ 'tool_type', 'annotations', 'mcp', 'show_in_rest' ] as $key ) {
			$filtered_meta[ $key ] = $meta[ $key ];
		}

		/**
		 * Filters an ability's input schema.
		 *
		 * @param array<string,mixed> $schema Input JSON schema.
		 * @param string              $id     Ability ID.
		 * @since 2.14.7
		 */
		$input_schema = apply_filters( 'srfm_ability_input_schema', $this->get_input_schema(), $this->id );

		/**
		 * Filters an ability's output schema.
		 *
		 * @param array<string,mixed> $schema Output JSON schema.
		 * @param string              $id     Ability ID.
		 * @since 2.14.7
		 */
		$output_schema = apply_filters( 'srfm_ability_output_schema', $this->get_output_schema(), $this->id );

		// wp_register_ability() is a WP 6.9+ Abilities API function. It is only reached
		// after the function_exists() guard above (and via the wp_abilities_api_init hook),
		// so it is inert on WP 6.4-6.8. Plugin Check's static WP-version check cannot see the
		// runtime guard, so it reports a false positive here.
		wp_register_ability(
			$this->id,
			[
				'label'               => $this->label,
				'description'         => $this->description,
				'category'            => $this->category,
				'input_schema'        => is_array( $input_schema ) ? $input_schema : $this->get_input_schema(),
				'output_schema'       => is_array( $output_schema ) ? $output_schema : $this->get_output_schema(),
				'permission_callback' => [ $this, 'permission_callback' ],
				'execute_callback'    => [ $this, 'execute_wrapper' ],
				'meta'                => $filtered_meta,
			]
		);
	}

	/**
	 * Get the ability ID.
	 *
	 * @since 2.5.2
	 * @return string
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Check that the Delete Abilities switch allows removing data.
	 *
	 * Moving forms or entries to trash is a removal, so it follows the
	 * srfm_abilities_api_delete switch even inside an ability gated on Edit.
	 * Only a truthy stored value allows it; an absent or falsy option denies,
	 * matching how the settings page displays the switch.
	 *
	 * @since 2.14.7
	 * @return \WP_Error|null Error when removal is not allowed, null otherwise.
	 */
	protected function get_removal_gate_error() {
		if ( get_option( 'srfm_abilities_api_delete', false ) ) {
			return null;
		}

		return new \WP_Error(
			'srfm_delete_abilities_disabled',
			__( 'Moving items to trash requires Delete Abilities to be enabled in SureForms settings.', 'sureforms' ),
			[ 'status' => 403 ]
		);
	}
}
