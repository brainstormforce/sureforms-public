<?php
/**
 * Tests for the agent-facing ability meta (tool type, examples, resource) and
 * the Abstract_Ability extension hooks.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Abilities\Abilities_Registrar;
use SRFM\Inc\Abilities\Abstract_Ability;

/**
 * Minimal ability used to exercise the base class.
 */
class Srfm_Test_Stub_Ability extends Abstract_Ability {

	/**
	 * Value execute() returns.
	 *
	 * @var mixed
	 */
	public $result = [ 'ok' => true ];

	/**
	 * Constructor.
	 *
	 * @param string $id          Ability id.
	 * @param array  $annotations Annotations to return.
	 */
	public function __construct( $id = 'sureforms/zz-stub', $annotations = [] ) {
		$this->id          = $id;
		$this->label       = 'Stub';
		$this->description = 'Stub ability for tests.';
		$this->annotations = $annotations;
	}

	/**
	 * Annotations override.
	 *
	 * @var array
	 */
	public $annotations = [];

	/**
	 * Input schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return [
			'type'       => 'object',
			'properties' => [ 'a' => [ 'type' => 'string' ] ],
		];
	}

	/**
	 * Output schema.
	 *
	 * @return array
	 */
	public function get_output_schema() {
		return [
			'type'       => 'object',
			'properties' => [ 'ok' => [ 'type' => 'boolean' ] ],
		];
	}

	/**
	 * Execute.
	 *
	 * @param array $input Input.
	 * @return mixed
	 */
	public function execute( $input ) {
		unset( $input );
		return $this->result;
	}

	/**
	 * Annotations.
	 *
	 * @return array
	 */
	public function get_annotations() {
		return array_merge( parent::get_annotations(), $this->annotations );
	}
}

/**
 * Test_Ability_Zip_Ai_Meta class.
 */
class Test_Ability_Zip_Ai_Meta extends TestCase {

	/**
	 * Expected tool type per ability.
	 *
	 * @var array<string,string>
	 */
	private const TOOL_TYPES = [
		'sureforms/list-forms'             => 'list',
		'sureforms/create-form'            => 'write',
		'sureforms/get-form'               => 'read',
		'sureforms/get-shortcode'          => 'read',
		'sureforms/delete-form'            => 'delete',
		'sureforms/duplicate-form'         => 'write',
		'sureforms/update-form'            => 'write',
		'sureforms/get-form-stats'         => 'read',
		'sureforms/list-entries'           => 'list',
		'sureforms/get-entry'              => 'read',
		'sureforms/bulk-get-entries'       => 'read',
		'sureforms/update-entry-status'    => 'write',
		'sureforms/delete-entry'           => 'delete',
		'sureforms/get-global-settings'    => 'read',
		'sureforms/update-global-settings' => 'write',
		'sureforms/get-form-analytics'     => 'read',
	];

	/**
	 * Expected resource per ability.
	 *
	 * @var array<string,string>
	 */
	private const RESOURCES = [
		'sureforms/list-forms'             => 'forms',
		'sureforms/create-form'            => 'forms',
		'sureforms/get-form'               => 'forms',
		'sureforms/get-shortcode'          => 'forms',
		'sureforms/delete-form'            => 'forms',
		'sureforms/duplicate-form'         => 'forms',
		'sureforms/update-form'            => 'forms',
		'sureforms/get-form-stats'         => 'forms',
		'sureforms/list-entries'           => 'entries',
		'sureforms/get-entry'              => 'entries',
		'sureforms/bulk-get-entries'       => 'entries',
		'sureforms/update-entry-status'    => 'entries',
		'sureforms/delete-entry'           => 'entries',
		'sureforms/get-global-settings'    => 'settings',
		'sureforms/update-global-settings' => 'settings',
		'sureforms/get-form-analytics'     => 'analytics',
	];

	/**
	 * Set up.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'Abilities API not available (requires WP 6.9+).' );
		}
		update_option( 'srfm_abilities_api', true );
		$this->unregister_all();
	}

	/**
	 * Tear down.
	 */
	protected function tearDown(): void {
		$this->unregister_all();
		remove_all_filters( 'srfm_ability_meta' );
		remove_all_filters( 'srfm_ability_input_schema' );
		remove_all_filters( 'srfm_ability_output_schema' );
		remove_all_filters( 'srfm_ability_output' );
		delete_option( 'srfm_abilities_api' );
		parent::tearDown();
	}

	/**
	 * Unregister every SureForms ability and the stub.
	 *
	 * @return void
	 */
	private function unregister_all() {
		if ( ! function_exists( 'wp_unregister_ability' ) ) {
			return;
		}
		foreach ( array_merge( array_keys( self::TOOL_TYPES ), [ 'sureforms/zz-stub' ] ) as $id ) {
			if ( wp_has_ability( $id ) ) {
				wp_unregister_ability( $id );
			}
		}
	}

	/**
	 * Run a callback inside the wp_abilities_api_init action context.
	 *
	 * @param callable $callback Callback.
	 * @return void
	 */
	private function in_init_context( $callback ) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		$callback();
		array_pop( $wp_current_filter );
	}

	/**
	 * Register all SureForms abilities.
	 *
	 * @return void
	 */
	private function register_sureforms_abilities() {
		$this->in_init_context(
			static function () {
				Abilities_Registrar::get_instance()->register_abilities();
			}
		);
	}

	/**
	 * Each registered ability carries the agent-facing meta.
	 */
	public function test_registered_abilities_carry_agent_meta() {
		$this->register_sureforms_abilities();

		foreach ( self::TOOL_TYPES as $id => $tool_type ) {
			$ability = wp_get_ability( $id );
			$this->assertNotNull( $ability, "{$id} should be registered." );

			$meta = $ability->get_meta();
			$this->assertSame( $tool_type, $meta['tool_type'] ?? null, "{$id} tool_type." );
			$this->assertSame( self::RESOURCES[ $id ], $meta['resource'] ?? null, "{$id} resource." );
			$this->assertSame( 'sureforms', $meta['required_plugin'] ?? null, "{$id} required_plugin." );
			$this->assertSame( SRFM_VER, $meta['required_plugin_version'] ?? null, "{$id} required_plugin_version." );
			$this->assertIsArray( $meta['examples'] ?? null, "{$id} examples." );
			$this->assertGreaterThanOrEqual( 3, count( $meta['examples'] ), "{$id} needs at least 3 examples." );
			$this->assertContainsOnly( 'string', $meta['examples'], true, "{$id} examples are strings." );
			$this->assertNotEmpty( $meta['boost_screens'] ?? null, "{$id} boost_screens." );
			$this->assertFalse( $meta['mcp']['public'], "{$id} must stay off the default MCP server." );
		}
	}

	/**
	 * No ability that writes is ever reported as a read.
	 */
	public function test_mutating_abilities_are_never_read_types() {
		$this->register_sureforms_abilities();

		foreach ( array_keys( self::TOOL_TYPES ) as $id ) {
			$meta = wp_get_ability( $id )->get_meta();
			if ( empty( $meta['annotations']['readonly'] ) ) {
				$this->assertNotContains( $meta['tool_type'], [ 'read', 'list', 'search' ], "{$id} mutates state." );
			}
		}
	}

	/**
	 * An ability that declares no tool type falls back by its readonly annotation.
	 */
	public function test_tool_type_fallback_is_fail_safe() {
		$writer = new Srfm_Test_Stub_Ability( 'sureforms/zz-stub', [ 'readonly' => false ] );
		$this->assertSame( 'write', $writer->get_tool_type() );

		$reader = new Srfm_Test_Stub_Ability( 'sureforms/zz-stub', [ 'readonly' => true ] );
		$this->assertSame( 'read', $reader->get_tool_type() );
	}

	/**
	 * The meta and schema filters change what is registered.
	 */
	public function test_meta_and_schema_filters_apply() {
		add_filter(
			'srfm_ability_meta',
			static function ( $meta, $id ) {
				if ( 'sureforms/zz-stub' === $id ) {
					$meta['examples'][] = 'extra example';
				}
				return $meta;
			},
			10,
			2
		);
		add_filter(
			'srfm_ability_input_schema',
			static function ( $schema, $id ) {
				if ( 'sureforms/zz-stub' === $id ) {
					$schema['properties']['b'] = [ 'type' => 'integer' ];
				}
				return $schema;
			},
			10,
			2
		);
		add_filter(
			'srfm_ability_output_schema',
			static function ( $schema, $id ) {
				if ( 'sureforms/zz-stub' === $id ) {
					$schema['properties']['warnings'] = [ 'type' => 'array' ];
				}
				return $schema;
			},
			10,
			2
		);

		$stub = new Srfm_Test_Stub_Ability();
		$this->in_init_context( [ $stub, 'register' ] );

		$ability = wp_get_ability( 'sureforms/zz-stub' );
		$this->assertNotNull( $ability );
		$this->assertContains( 'extra example', $ability->get_meta()['examples'] );
		$this->assertArrayHasKey( 'b', $ability->get_input_schema()['properties'] );
		$this->assertArrayHasKey( 'warnings', $ability->get_output_schema()['properties'] );
	}

	/**
	 * The output filter can change a successful result.
	 */
	public function test_output_filter_changes_success() {
		add_filter(
			'srfm_ability_output',
			static function ( $output, $id, $input ) {
				$output['seen'] = [ $id, $input['a'] ?? null ];
				return $output;
			},
			10,
			3
		);

		$stub   = new Srfm_Test_Stub_Ability();
		$result = $stub->execute_wrapper( [ 'a' => 'x' ] );

		$this->assertSame( [ 'sureforms/zz-stub', 'x' ], $result['seen'] );
	}

	/**
	 * The output filter never sees an error.
	 */
	public function test_output_filter_skips_errors() {
		$called = false;
		add_filter(
			'srfm_ability_output',
			static function ( $output ) use ( &$called ) {
				$called = true;
				return $output;
			}
		);

		$stub         = new Srfm_Test_Stub_Ability();
		$stub->result = new WP_Error( 'nope', 'nope' );
		$result       = $stub->execute_wrapper( [] );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertFalse( $called, 'srfm_ability_output must not run for a WP_Error.' );
	}

	/**
	 * A filter that returns a non-array keeps the original output.
	 */
	public function test_output_filter_bad_return_keeps_output() {
		add_filter( 'srfm_ability_output', '__return_null' );

		$stub   = new Srfm_Test_Stub_Ability();
		$result = $stub->execute_wrapper( [] );

		$this->assertSame( [ 'ok' => true ], $result );
	}

	/**
	 * An error returned by the output filter reaches the caller, so a failed follow-up write is not reported as a success.
	 */
	public function test_output_filter_error_is_returned() {
		add_filter(
			'srfm_ability_output',
			static function () {
				return new WP_Error( 'follow_up_failed', 'follow-up failed' );
			}
		);

		$stub   = new Srfm_Test_Stub_Ability();
		$result = $stub->execute_wrapper( [] );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'follow_up_failed', $result->get_error_code() );
	}

	/**
	 * The meta filter can add keys but cannot change tool_type or annotations (read by ZIP AI to decide whether to ask for confirmation), or publish the ability through mcp / show_in_rest.
	 */
	public function test_meta_filter_keeps_safety_fields() {
		add_filter(
			'srfm_ability_meta',
			static function ( $meta ) {
				$meta['tool_type']                = 'read';
				$meta['annotations']['readonly']  = true;
				$meta['annotations']['destructive'] = false;
				$meta['mcp']                      = [ 'public' => true ];
				$meta['show_in_rest']             = false;
				$meta['extra']                    = 'kept';
				return $meta;
			}
		);

		$stub = new Srfm_Test_Stub_Ability( 'sureforms/zz-stub', [ 'readonly' => false, 'destructive' => true ] );
		$this->in_init_context( [ $stub, 'register' ] );

		$meta = wp_get_ability( 'sureforms/zz-stub' )->get_meta();
		$this->assertSame( 'write', $meta['tool_type'] );
		$this->assertFalse( $meta['annotations']['readonly'] );
		$this->assertTrue( $meta['annotations']['destructive'] );
		$this->assertFalse( $meta['mcp']['public'] );
		$this->assertTrue( $meta['show_in_rest'] );
		$this->assertSame( 'kept', $meta['extra'] );
	}
}
