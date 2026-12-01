<?php
/**
 * Tests for Update_Form ability.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Abilities\Forms\Update_Form;

/**
 * Test_Update_Form class.
 */
class Test_Update_Form extends TestCase {

	/**
	 * Ability instance.
	 *
	 * @var Update_Form
	 */
	protected $ability;

	/**
	 * Test form ID.
	 *
	 * @var int
	 */
	protected static $form_id;

	/**
	 * Set up class fixtures.
	 */
	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		self::$form_id = wp_insert_post(
			[
				'post_title'  => 'Original Title',
				'post_type'   => 'sureforms_form',
				'post_status' => 'draft',
			]
		);
	}

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ability = new Update_Form();
	}

	/**
	 * Clean up class fixtures.
	 */
	public static function tear_down_after_class(): void {
		if ( self::$form_id ) {
			wp_delete_post( self::$form_id, true );
		}
		parent::tear_down_after_class();
	}

	/**
	 * Test constructor sets correct properties.
	 */
	public function test_constructor() {
		$this->assertEquals( 'sureforms/update-form', $this->ability->get_id() );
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
	 * Test input schema requires form_id.
	 */
	public function test_get_input_schema() {
		$schema = $this->ability->get_input_schema();
		$this->assertArrayHasKey( 'form_id', $schema['properties'] );
		$this->assertArrayHasKey( 'title', $schema['properties'] );
		$this->assertArrayHasKey( 'status', $schema['properties'] );
		$this->assertContains( 'form_id', $schema['required'] );
		$this->assertFalse( $schema['additionalProperties'] );
	}

	/**
	 * Test output schema has expected keys.
	 */
	public function test_get_output_schema() {
		$schema = $this->ability->get_output_schema();
		$this->assertArrayHasKey( 'form_id', $schema['properties'] );
		$this->assertArrayHasKey( 'title', $schema['properties'] );
		$this->assertArrayHasKey( 'status', $schema['properties'] );
		$this->assertArrayHasKey( 'updated_fields', $schema['properties'] );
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
	 * Test that field_types filter uses the renamed filter hook.
	 */
	public function test_field_types_filter() {
		$filter_called = false;
		add_filter(
			'srfm_ability_form_field_types',
			function ( $types ) use ( &$filter_called ) {
				$filter_called = true;
				return $types;
			}
		);
		$this->ability->get_input_schema();
		$this->assertTrue( $filter_called );
	}

	/**
	 * Test that field_properties filter uses the renamed filter hook.
	 */
	public function test_field_properties_filter() {
		$filter_called = false;
		add_filter(
			'srfm_ability_form_field_properties',
			function ( $props ) use ( &$filter_called ) {
				$filter_called = true;
				return $props;
			}
		);
		$this->ability->get_input_schema();
		$this->assertTrue( $filter_called );
	}

	/**
	 * Test that formMetaData schema excludes unprocessed fields.
	 */
	public function test_schema_excludes_unprocessed_fields() {
		$schema     = $this->ability->get_input_schema();
		$meta_props = $schema['properties']['formMetaData']['properties'];

		// emailConfirmation should be removed entirely.
		$this->assertArrayNotHasKey( 'emailConfirmation', $meta_props );

		// styling should only have submitAlignment.
		$styling_props = $meta_props['styling']['properties'];
		$this->assertArrayHasKey( 'submitAlignment', $styling_props );
		$this->assertArrayNotHasKey( 'primaryColor', $styling_props );
		$this->assertArrayNotHasKey( 'textColor', $styling_props );
		$this->assertArrayNotHasKey( 'textColorOnPrimary', $styling_props );
		$this->assertArrayNotHasKey( 'fieldSpacing', $styling_props );

		// instantForm should not have bannerColor, useBannerColorAsBackground, formSlug.
		$instant_props = $meta_props['instantForm']['properties'];
		$this->assertArrayNotHasKey( 'bannerColor', $instant_props );
		$this->assertArrayNotHasKey( 'useBannerColorAsBackground', $instant_props );
		$this->assertArrayNotHasKey( 'formSlug', $instant_props );
	}

	/**
	 * Test execute with non-existent form returns WP_Error.
	 */
	public function test_execute_nonexistent_form() {
		$result = $this->ability->execute(
			[
				'form_id' => 999999,
				'title'   => 'New Title',
			]
		);
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Test execute updates title.
	 */
	public function test_execute_updates_title() {
		$result = $this->ability->execute(
			[
				'form_id' => self::$form_id,
				'title'   => 'Updated Title',
			]
		);

		if ( $result instanceof WP_Error ) {
			$this->fail( 'Expected array, got WP_Error: ' . $result->get_error_message() );
		}

		$this->assertIsArray( $result );
		$this->assertEquals( 'Updated Title', $result['title'] );
		$this->assertContains( 'title', $result['updated_fields'] );
	}

	/**
	 * Test execute updates status.
	 */
	public function test_execute_updates_status() {
		$result = $this->ability->execute(
			[
				'form_id' => self::$form_id,
				'status'  => 'publish',
			]
		);

		if ( $result instanceof WP_Error ) {
			$this->fail( 'Expected array, got WP_Error: ' . $result->get_error_message() );
		}

		$this->assertEquals( 'publish', $result['status'] );
		$this->assertContains( 'status', $result['updated_fields'] );
	}

	/**
	 * Test execute with no changes.
	 */
	public function test_execute_no_changes() {
		// Re-fetch current title to pass it unchanged.
		$post   = get_post( self::$form_id );
		$result = $this->ability->execute(
			[
				'form_id' => self::$form_id,
				'title'   => $post->post_title,
			]
		);

		if ( $result instanceof WP_Error ) {
			$this->fail( 'Expected array, got WP_Error: ' . $result->get_error_message() );
		}

		$this->assertNotContains( 'title', $result['updated_fields'] );
	}

	/**
	 * Trashing a form through update-form follows the Delete Abilities switch:
	 * refused while it is off or never saved, and no other field in the same call is written.
	 */
	public function test_execute_trash_requires_delete_abilities() {
		$form_id = wp_insert_post(
			[
				'post_title'  => 'Trash Gate',
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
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
						'form_id' => $form_id,
						'status'  => 'trash',
						'title'   => 'Renamed',
					]
				);

				$label = var_export( $stored, true );
				$this->assertInstanceOf( WP_Error::class, $result, "Delete gate {$label} must refuse trash." );
				$this->assertSame( 'srfm_delete_abilities_disabled', $result->get_error_code() );
				$this->assertSame( 403, $result->get_error_data()['status'] );
				$this->assertSame( 'publish', get_post_status( $form_id ) );
				$this->assertSame( 'Trash Gate', get_post( $form_id )->post_title, 'A refused call writes nothing.' );
			}

			// The guard reads the same trimmed value the status branch acts on.
			$result = $this->ability->execute(
				[
					'form_id' => $form_id,
					'status'  => " trash\n",
				]
			);
			$this->assertInstanceOf( WP_Error::class, $result, 'Padded "trash" must be refused too.' );
			$this->assertSame( 'publish', get_post_status( $form_id ) );

			update_option( 'srfm_abilities_api_delete', true );
			$result = $this->ability->execute(
				[
					'form_id' => $form_id,
					'status'  => 'trash',
				]
			);
			$this->assertIsArray( $result );
			$this->assertSame( 'trash', get_post_status( $form_id ) );

			// Restoring is an edit, so it works with the Delete switch off.
			update_option( 'srfm_abilities_api_delete', false );
			$result = $this->ability->execute(
				[
					'form_id' => $form_id,
					'status'  => 'draft',
				]
			);
			$this->assertIsArray( $result );
			$this->assertSame( 'draft', get_post_status( $form_id ) );
		} finally {
			delete_option( 'srfm_abilities_api_delete' );
			wp_delete_post( $form_id, true );
		}
	}
}
