<?php
/**
 * Tests for Update_Entry_Status ability.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Abilities\Entries\Update_Entry_Status;

/**
 * Test_Update_Entry_Status class.
 */
class Test_Update_Entry_Status extends TestCase {

	/**
	 * Ability instance.
	 *
	 * @var Update_Entry_Status
	 */
	protected $ability;

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ability = new Update_Entry_Status();
	}

	/**
	 * Test constructor sets correct properties.
	 */
	public function test_constructor() {
		$this->assertEquals( 'sureforms/update-entry-status', $this->ability->get_id() );
	}

	/**
	 * Test annotations indicate write and idempotent.
	 */
	public function test_get_annotations() {
		$annotations = $this->ability->get_annotations();
		$this->assertFalse( $annotations['readonly'] );
		$this->assertTrue( $annotations['destructive'] );
		$this->assertTrue( $annotations['idempotent'] );
		$this->assertEquals( 2.0, $annotations['priority'] );
		$this->assertFalse( $annotations['openWorldHint'] );
	}

	/**
	 * Test input schema requires entry_ids and status.
	 */
	public function test_get_input_schema() {
		$schema = $this->ability->get_input_schema();
		$this->assertArrayHasKey( 'entry_ids', $schema['properties'] );
		$this->assertArrayHasKey( 'status', $schema['properties'] );
		$this->assertContains( 'entry_ids', $schema['required'] );
		$this->assertContains( 'status', $schema['required'] );
		$this->assertFalse( $schema['additionalProperties'] );
	}

	/**
	 * Test status enum values.
	 */
	public function test_status_enum() {
		$schema = $this->ability->get_input_schema();
		$enum   = $schema['properties']['status']['enum'];
		$this->assertContains( 'read', $enum );
		$this->assertContains( 'unread', $enum );
		$this->assertContains( 'trash', $enum );
		$this->assertContains( 'restore', $enum );
	}

	/**
	 * Test output schema has expected keys.
	 */
	public function test_get_output_schema() {
		$schema = $this->ability->get_output_schema();
		$this->assertArrayHasKey( 'success', $schema['properties'] );
		$this->assertArrayHasKey( 'updated', $schema['properties'] );
		$this->assertArrayHasKey( 'errors', $schema['properties'] );
	}

	/**
	 * Test execute with missing entry_ids returns WP_Error.
	 */
	public function test_execute_missing_entry_ids() {
		$result = $this->ability->execute( [ 'status' => 'read' ] );
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Test execute with missing status returns WP_Error.
	 */
	public function test_execute_missing_status() {
		$result = $this->ability->execute( [ 'entry_ids' => [ 1 ] ] );
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Test execute with empty entry_ids returns WP_Error.
	 */
	public function test_execute_empty_entry_ids() {
		$result = $this->ability->execute(
			[
				'entry_ids' => [],
				'status'    => 'read',
			]
		);
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Test that MAX_ENTRIES constant is defined.
	 */
	public function test_max_entries_constant() {
		$this->assertEquals( 50, Update_Entry_Status::MAX_ENTRIES );
	}

	/**
	 * Test execute with more than MAX_ENTRIES IDs returns WP_Error.
	 */
	public function test_execute_too_many_ids() {
		$ids    = range( 1, 51 );
		$result = $this->ability->execute(
			[
				'entry_ids' => $ids,
				'status'    => 'read',
			]
		);
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'srfm_too_many_entry_ids', $result->get_error_code() );
	}

	/**
	 * Test execute with exactly MAX_ENTRIES IDs does not return limit error.
	 */
	public function test_execute_at_max_entries_limit() {
		$ids    = range( 1, 50 );
		$result = $this->ability->execute(
			[
				'entry_ids' => $ids,
				'status'    => 'read',
			]
		);
		// Should not be the "too many" error — may be other errors since entries don't exist.
		if ( $result instanceof WP_Error ) {
			$this->assertNotEquals( 'srfm_too_many_entry_ids', $result->get_error_code() );
		} else {
			$this->assertIsArray( $result );
		}
	}

	/**
	 * Test that capability is set to manage_options.
	 */
	public function test_capability_is_manage_options() {
		$reflection = new \ReflectionProperty( $this->ability, 'capability' );
		$reflection->setAccessible( true );
		$this->assertEquals( 'manage_options', $reflection->getValue( $this->ability ) );
	}

	/**
	 * Trashing entries follows the Delete Abilities switch; read/unread/restore stay edits.
	 */
	public function test_execute_trash_requires_delete_abilities() {
		$form_id  = wp_insert_post(
			[
				'post_title'  => 'Entry Trash Gate',
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
			]
		);
		$entry_id = \SRFM\Inc\Database\Tables\Entries::add(
			[
				'form_id'   => $form_id,
				'form_data' => [ 'srfm-input-aa000001-lbl-TmFtZQ-name' => 'Jane' ],
				'status'    => 'unread',
			]
		);

		try {
			foreach ( [ 'absent', false, '0', '' ] as $stored ) {
				if ( 'absent' === $stored ) {
					delete_option( 'srfm_abilities_api_delete' );
				} else {
					update_option( 'srfm_abilities_api_delete', $stored );
				}

				$result = $this->ability->execute(
					[
						'entry_ids' => [ $entry_id ],
						'status'    => 'trash',
					]
				);

				$label = var_export( $stored, true );
				$this->assertInstanceOf( WP_Error::class, $result, "Delete gate {$label} must refuse trash." );
				$this->assertSame( 'srfm_delete_abilities_disabled', $result->get_error_code() );
				$this->assertSame( 'unread', \SRFM\Inc\Database\Tables\Entries::get( $entry_id )['status'] );
			}

			$result = $this->ability->execute(
				[
					'entry_ids' => [ $entry_id ],
					'status'    => 'read',
				]
			);
			$this->assertIsArray( $result );
			$this->assertSame( 'read', \SRFM\Inc\Database\Tables\Entries::get( $entry_id )['status'] );

			update_option( 'srfm_abilities_api_delete', true );
			$result = $this->ability->execute(
				[
					'entry_ids' => [ $entry_id ],
					'status'    => 'trash',
				]
			);
			$this->assertIsArray( $result );
			$this->assertSame( 'trash', \SRFM\Inc\Database\Tables\Entries::get( $entry_id )['status'] );

			// Marking unread is not a restore: the entry stays in trash.
			$result = $this->ability->execute(
				[
					'entry_ids' => [ $entry_id ],
					'status'    => 'unread',
				]
			);
			$this->assertSame( [ $entry_id ], $result['skipped'] );
			$this->assertArrayHasKey( 'skipped', $this->ability->get_output_schema()['properties'] );
			$this->assertSame( 'trash', \SRFM\Inc\Database\Tables\Entries::get( $entry_id )['status'] );

			// Restoring is an edit, so it works with the Delete switch off.
			update_option( 'srfm_abilities_api_delete', false );
			$result = $this->ability->execute(
				[
					'entry_ids' => [ $entry_id ],
					'status'    => 'restore',
				]
			);
			$this->assertIsArray( $result );
			$this->assertSame( 'unread', \SRFM\Inc\Database\Tables\Entries::get( $entry_id )['status'] );
		} finally {
			delete_option( 'srfm_abilities_api_delete' );
			\SRFM\Inc\Database\Tables\Entries::delete( $entry_id );
			wp_delete_post( $form_id, true );
		}
	}

	/**
	 * The ability describes itself for AI tool search.
	 */
	public function test_get_examples() {
		$ability  = new \SRFM\Inc\Abilities\Entries\Update_Entry_Status();
		$examples = $ability->get_examples();

		$this->assertGreaterThanOrEqual( 3, count( $examples ) );
		$this->assertContainsOnly( 'string', $examples );
		$this->assertSame( 'write', $ability->get_tool_type() );
		$this->assertSame( 'entries', $ability->get_resource() );
	}
}
