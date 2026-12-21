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
		// Adding a notification is not safe to repeat.
		$this->assertFalse( $annotations['idempotent'] );
		$this->assertEquals( 2.0, $annotations['priority'] );
		$this->assertTrue( $annotations['openWorldHint'] );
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
	 * Test execute reports the recipients and redirect in force after a metadata change.
	 */
	public function test_execute_reports_delivery_settings() {
		$result = $this->ability->execute(
			[
				'form_id'      => self::$form_id,
				'formMetaData' => [
					'emailNotifications' => [ [ 'emailTo' => 'sales@example.com' ] ],
				],
			]
		);

		$this->assertIsArray( $result );
		$this->assertContains( 'sales@example.com', array_column( $result['deliverySettings']['emailNotifications'], 'emailTo' ) );
		$this->assertArrayHasKey( 'deliverySettings', $this->ability->get_output_schema()['properties'] );

		$result = $this->ability->execute(
			[
				'form_id' => self::$form_id,
				'title'   => 'No metadata',
			]
		);
		$this->assertArrayNotHasKey( 'deliverySettings', $result );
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

	/**
	 * The ability describes itself for AI tool search.
	 */
	public function test_get_examples() {
		$ability  = new \SRFM\Inc\Abilities\Forms\Update_Form();
		$examples = $ability->get_examples();

		$this->assertGreaterThanOrEqual( 3, count( $examples ) );
		$this->assertContainsOnly( 'string', $examples );
		$this->assertSame( 'write', $ability->get_tool_type() );
		$this->assertSame( 'forms', $ability->get_resource() );
	}

	/**
	 * Changing one field keeps the settings the input has no property for, on that field and the others.
	 */
	public function test_update_keeps_settings_without_an_input() {
		$form_id = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:group --><!-- wp:srfm/email {"block_id":"em000001","slug":"email","label":"Email","fieldWidth":50,"readOnly":true,"defaultValue":"a@b.co"} /--><!-- /wp:group -->'
					. '<!-- wp:srfm/phone {"block_id":"ph000001","slug":"phone","label":"Phone","autoCountry":false} /-->'
					. '<!-- wp:srfm/dropdown {"block_id":"dd000001","slug":"size","label":"Size","multiSelect":true,"preselectedOptions":[1],"options":[{"label":"S"},{"label":"M"}]} /-->'
					. '<!-- wp:srfm/address {"block_id":"ad000001","slug":"home","label":"Home"} --><!-- wp:srfm/input {"block_id":"st000001","slug":"street","label":"Street","fieldWidth":100} /--><!-- /wp:srfm/address -->',
			]
		);
		$update  = function ( $options, $address = [] ) use ( $form_id ) {
			$this->ability->execute(
				[
					'form_id'    => $form_id,
					'formFields' => [
						[ 'label' => 'Work email', 'fieldType' => 'email', 'slug' => 'email', 'required' => true ],
						[ 'label' => 'Phone', 'fieldType' => 'phone', 'slug' => 'phone' ],
						[ 'label' => 'Size', 'fieldType' => 'dropdown', 'slug' => 'size', 'fieldOptions' => $options ],
						[ 'label' => 'Home', 'fieldType' => 'address', 'slug' => 'home' ] + $address,
					],
				]
			);
			return array_values( array_filter( parse_blocks( get_post( $form_id )->post_content ), static fn( $block ) => null !== $block['blockName'] ) );
		};

		[ $email, $phone, $size, $home ] = $update( [ [ 'label' => 'S' ], [ 'label' => 'M' ] ] );

		$this->assertSame( [ 'Work email', true, 50, true ], [ $email['attrs']['label'], $email['attrs']['required'], $email['attrs']['fieldWidth'] ?? null, $email['attrs']['readOnly'] ?? null ] );
		// A setting the input does have is replaced, not kept.
		$this->assertArrayNotHasKey( 'defaultValue', $email['attrs'] );
		$this->assertFalse( $phone['attrs']['autoCountry'] );
		$this->assertSame( [ true, [ 1 ] ], [ $size['attrs']['multiSelect'] ?? null, $size['attrs']['preselectedOptions'] ?? null ] );
		$this->assertSame( [ 'Street' ], array_column( array_column( $home['innerBlocks'], 'attrs' ), 'label' ) );

		[ , , $size, $home ] = $update( [ [ 'label' => 'L' ], [ 'label' => 'XL' ] ], [ 'required' => true ] );
		$this->assertTrue( $size['attrs']['multiSelect'] );
		$this->assertArrayNotHasKey( 'preselectedOptions', $size['attrs'] );
		$this->assertTrue( $home['innerBlocks'][0]['attrs']['required'] );
	}

	/**
	 * Fields that cannot be built leave the title as it was.
	 */
	public function test_fields_that_cannot_be_built_change_nothing() {
		$form_id = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_title' => 'Before', 'post_status' => 'publish' ] );

		$result = $this->ability->execute( [ 'form_id' => $form_id, 'title' => 'After', 'formFields' => [ [] ] ] );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'Before', get_post( $form_id )->post_title );
	}

	/**
	 * A new title keeps its backslashes.
	 */
	public function test_title_keeps_backslashes() {
		$form_id = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_title' => 'Before', 'post_status' => 'publish' ] );
		$this->ability->execute( [ 'form_id' => $form_id, 'title' => 'C:\\forms' ] );

		$this->assertSame( 'C:\\forms', get_post( $form_id )->post_title );
	}

	/**
	 * A form with a heading, a column holding a field, a dropdown and an address.
	 *
	 * @return int
	 */
	private function form_to_change() {
		global $wpdb;

		$form_id = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Change me',
				'post_content' => '<!-- wp:heading --><h2>Details</h2><!-- /wp:heading -->'
					. '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:srfm/email {"block_id":"em000001","slug":"email","label":"Email","readOnly":true,"isConditionalLogic":true} /--></div><!-- /wp:column --></div><!-- /wp:columns -->'
					. '<!-- wp:srfm/dropdown {"block_id":"dd000001","slug":"size","label":"Size","preselectedOptions":[1],"options":[{"label":"S"},{"label":"M"}]} /-->'
					. '<!-- wp:srfm/address {"block_id":"ad000001","slug":"home","label":"Home"} --><!-- wp:srfm/input {"block_id":"st000001","slug":"street","label":"Street","fieldWidth":100} /--><!-- /wp:srfm/address -->'
					. '<!-- wp:srfm/input {"block_id":"tw000001","slug":"twin","label":"One"} /--><!-- wp:srfm/input {"block_id":"tw000002","slug":"other","label":"Two"} /-->',
			]
		);

		// Saving a form renames a repeated slug, so it is written past the save.
		$content = str_replace( '"slug":"other"', '"slug":"twin"', get_post( $form_id )->post_content );
		$wpdb->update( $wpdb->posts, [ 'post_content' => $content ], [ 'ID' => $form_id ] );
		clean_post_cache( $form_id );

		return $form_id;
	}

	/**
	 * Changing a field touches only what was sent, and leaves the rest of the form alone.
	 */
	public function test_change_fields() {
		$form_id = $this->form_to_change();
		$before  = get_post( $form_id )->post_content;
		$result  = $this->ability->execute(
			[
				'form_id'      => $form_id,
				'updateFields' => [
					[ 'slug' => 'email', 'required' => true, 'fieldWidth' => 50 ],
					[ 'slug' => 'size', 'label' => 'Shirt size' ],
				],
			]
		);

		$this->assertIsArray( $result );
		$after = get_post( $form_id )->post_content;
		$email = parse_blocks( $after )[1]['innerBlocks'][0]['innerBlocks'][0]['attrs'];
		unset( $email['formId'] );
		ksort( $email );
		$this->assertSame(
			[ 'block_id' => 'em000001', 'fieldWidth' => 50, 'isConditionalLogic' => true, 'label' => 'Email', 'readOnly' => true, 'required' => true, 'slug' => 'email' ],
			$email
		);
		$size = parse_blocks( $after )[2]['attrs'];
		$this->assertSame( [ 'dd000001', 'size', 'Shirt size', [ 1 ] ], [ $size['block_id'], $size['slug'], $size['label'], $size['preselectedOptions'] ?? null ] );
		// The address, and everything before the email field, is as it was.
		$address = static fn( $content ) => serialize_block( parse_blocks( preg_replace( '/,?"formId":\d+/', '', $content ) )[3] );
		$this->assertSame( $address( $before ), $address( $after ) );
		$this->assertSame( strstr( $before, '<!-- wp:srfm/email', true ), strstr( $after, '<!-- wp:srfm/email', true ) );
	}

	/**
	 * Changing the options drops preselected positions; changing an address keeps its sub-fields and their ids.
	 */
	public function test_change_block() {
		$form_id = $this->form_to_change();
		$this->ability->execute(
			[
				'form_id'      => $form_id,
				'updateFields' => [
					[ 'slug' => 'size', 'fieldOptions' => [ [ 'label' => 'L' ], [ 'label' => 'XL' ] ] ],
					[ 'slug' => 'home', 'required' => true ],
				],
			]
		);

		$blocks = parse_blocks( get_post( $form_id )->post_content );
		$this->assertSame( [ 'L', 'XL' ], array_column( $blocks[2]['attrs']['options'], 'label' ) );
		$this->assertArrayNotHasKey( 'preselectedOptions', $blocks[2]['attrs'] );
		$this->assertCount( 1, $blocks[3]['innerBlocks'] );
		$street = $blocks[3]['innerBlocks'][0]['attrs'];
		$this->assertSame( [ 'st000001', 'Street', true ], [ $street['block_id'], $street['label'], $street['required'] ?? false ] );
	}

	/**
	 * A change that cannot be made is refused, and nothing of the request is saved.
	 *
	 * @dataProvider refused_changes
	 *
	 * @param array<string,mixed> $input Input besides the form and title.
	 * @param string              $says  Part of the message.
	 */
	public function test_refused_field_changes_save_nothing( $input, $says ) {
		$form_id = $this->form_to_change();
		$before  = get_post( $form_id )->post_content;
		$result  = $this->ability->execute( [ 'form_id' => $form_id, 'title' => 'New title' ] + $input );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertStringContainsString( $says, $result->get_error_message() );
		$this->assertSame( [ 'Change me', $before ], [ get_post( $form_id )->post_title, get_post( $form_id )->post_content ] );
	}

	/**
	 * Changes update-form refuses.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public static function refused_changes() {
		$ok = [ 'slug' => 'email', 'required' => true ];
		return [
			'unknown slug'     => [ [ 'updateFields' => [ $ok, [ 'slug' => 'nope', 'required' => true ] ] ], 'email, size, home' ],
			'no slug'          => [ [ 'updateFields' => [ [ 'required' => true ] ] ], 'no field with the slug' ],
			'shared slug'      => [ [ 'updateFields' => [ [ 'slug' => 'twin', 'required' => true ] ] ], 'More than one field' ],
			'listed twice'     => [ [ 'updateFields' => [ $ok, [ 'slug' => 'email', 'required' => false ] ] ], 'more than once' ],
			'no options'       => [ [ 'updateFields' => [ [ 'slug' => 'size', 'fieldOptions' => [] ] ] ], 'needs options' ],
			'unnamed option'   => [ [ 'updateFields' => [ [ 'slug' => 'size', 'fieldOptions' => [ [ 'description' => 'x' ] ] ] ] ], 'needs options' ],
			'slug with spaces' => [ [ 'updateFields' => [ [ 'slug' => ' email ', 'required' => true ] ] ], 'no field with the slug' ],
			'other type'       => [ [ 'updateFields' => [ [ 'slug' => 'email', 'fieldType' => 'input' ] ] ], 'type of "email"' ],
			'unknown property' => [ [ 'updateFields' => [ [ 'slug' => 'email', 'colour' => 'red' ] ] ], 'colour' ],
			'wrong value'      => [ [ 'updateFields' => [ [ 'slug' => 'email', 'fieldWidth' => 40 ] ] ], 'fieldWidth' ],
			'not an object'    => [ [ 'updateFields' => [ 'email' ] ], 'no field with the slug' ],
			'with formFields'  => [ [ 'updateFields' => [ $ok ], 'formFields' => [ [ 'label' => 'A', 'fieldType' => 'input' ] ] ], 'not both' ],
		];
	}

	/**
	 * A width set through formFields is stored and read back; one left out stays.
	 */
	public function test_field_width_is_set_kept_and_read() {
		$form_id = $this->form_to_change();
		$width   = function ( $field ) use ( $form_id ) {
			$this->ability->execute( [ 'form_id' => $form_id, 'formFields' => [ [ 'label' => 'Email', 'fieldType' => 'email', 'slug' => 'email' ] + $field ] ] );
			return ( new \SRFM\Inc\Abilities\Forms\Get_Form() )->execute( [ 'form_id' => $form_id ] )['fields'][0]['fieldWidth'] ?? null;
		};

		$this->assertSame( 33.33, $width( [ 'fieldWidth' => 33.33 ] ) );
		$this->assertSame( 33.33, $width( [] ) );
		$this->assertSame( 50, $width( [ 'fieldWidth' => 50 ] ) );
	}

	/**
	 * Options that keep their text keep their picture and stay preselected.
	 */
	public function test_keep_option_images() {
		$form_id = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/multi-choice {"block_id":"mc000001","slug":"pet","label":"Pet","preselectedOptions":[1],"options":[{"optionTitle":"Cat","image":"https://example.com/cat.png"},{"optionTitle":"Dog","icon":"dog"}]} /-->',
			]
		);
		$change  = function ( $options ) use ( $form_id ) {
			$result = $this->ability->execute( [ 'form_id' => $form_id, 'updateFields' => [ [ 'slug' => 'pet', 'fieldOptions' => $options ] ] ] );
			$this->assertIsArray( $result );
			return parse_blocks( get_post( $form_id )->post_content )[0]['attrs'];
		};

		$attrs = $change( [ [ 'optionTitle' => 'Cat', 'description' => 'Purrs' ], [ 'optionTitle' => 'Dog' ] ] );
		$this->assertSame( [ [ 1 ], 'Purrs' ], [ $attrs['preselectedOptions'], $attrs['options'][0]['description'] ] );

		$attrs = $change( [ [ 'optionTitle' => 'Bird' ], [ 'optionTitle' => 'Dog' ], [ 'optionTitle' => 'Cat' ] ] );
		$this->assertArrayNotHasKey( 'preselectedOptions', $attrs );
		$this->assertSame( [ 'dog', 'https://example.com/cat.png' ], [ $attrs['options'][1]['icon'] ?? null, $attrs['options'][2]['image'] ?? null ] );
		$this->assertEmpty( $attrs['options'][0]['icon'] ?? '' );
	}

	/**
	 * An inner field keeps the stored settings whose properties were not sent.
	 */
	public function test_keep_unsent_settings() {
		$method = new \ReflectionMethod( $this->ability, 'keep_unsent_settings' );
		$method->setAccessible( true );
		$stored = [ 'block_id' => 'in000001', 'label' => 'Old', 'help' => 'Hint', 'defaultValue' => 'A', 'isUnique' => true, 'required' => true ];
		$attrs  = $method->invoke( $this->ability, 'srfm/input', [ 'label' => 'New', 'help' => '', 'required' => false ], $stored, [ 'label' => 'New', 'required' => false ] );

		$this->assertEquals( [ 'label' => 'New', 'help' => 'Hint', 'defaultValue' => 'A', 'isUnique' => true, 'required' => false ], $attrs );
	}
}
