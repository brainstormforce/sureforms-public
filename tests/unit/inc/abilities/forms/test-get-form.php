<?php
/**
 * Tests for Get_Form ability.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Abilities\Forms\Get_Form;

/**
 * Test_Get_Form class.
 */
class Test_Get_Form extends TestCase {

	/**
	 * Ability instance.
	 *
	 * @var Get_Form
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
				'post_title'   => 'Test Get Form',
				'post_type'    => 'sureforms_form',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/input {"slug":"srfm-input-1","label":"Name","required":true} /-->',
			]
		);
	}

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ability = new Get_Form();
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
		$this->assertEquals( 'sureforms/get-form', $this->ability->get_id() );
	}

	/**
	 * Test annotations indicate readonly and idempotent.
	 */
	public function test_annotations() {
		$annotations = $this->ability->get_annotations();
		$this->assertTrue( $annotations['readonly'] );
		$this->assertFalse( $annotations['destructive'] );
		$this->assertTrue( $annotations['idempotent'] );
		$this->assertEquals( 1.0, $annotations['priority'] );
		$this->assertFalse( $annotations['openWorldHint'] );
	}

	/**
	 * Test input schema requires form_id.
	 */
	public function test_input_schema() {
		$schema = $this->ability->get_input_schema();
		$this->assertEquals( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'form_id', $schema['properties'] );
		$this->assertContains( 'form_id', $schema['required'] );
		$this->assertFalse( $schema['additionalProperties'] );
	}

	/**
	 * Test output schema structure.
	 */
	public function test_output_schema() {
		$schema = $this->ability->get_output_schema();
		$this->assertArrayHasKey( 'form_id', $schema['properties'] );
		$this->assertArrayHasKey( 'title', $schema['properties'] );
		$this->assertArrayHasKey( 'fields', $schema['properties'] );
		$this->assertArrayHasKey( 'settings', $schema['properties'] );
		$this->assertArrayHasKey( 'shortcode', $schema['properties'] );
	}

	/**
	 * Test get_annotations returns array with annotation keys.
	 */
	public function test_get_annotations() {
		$annotations = $this->ability->get_annotations();
		$this->assertIsArray( $annotations );
		$this->assertArrayHasKey( 'readonly', $annotations );
	}

	/**
	 * Test get_input_schema returns valid schema.
	 */
	public function test_get_input_schema() {
		$schema = $this->ability->get_input_schema();
		$this->assertIsArray( $schema );
		$this->assertArrayHasKey( 'type', $schema );
	}

	/**
	 * Test get_output_schema returns valid schema.
	 */
	public function test_get_output_schema() {
		$schema = $this->ability->get_output_schema();
		$this->assertIsArray( $schema );
		$this->assertArrayHasKey( 'properties', $schema );
	}

	/**
	 * Test execute with non-existent form returns WP_Error.
	 */
	public function test_execute_nonexistent_form() {
		$result = $this->ability->execute( [ 'form_id' => 999999 ] );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'srfm_form_not_found', $result->get_error_code() );
	}

	/**
	 * Test execute with zero form_id returns WP_Error.
	 */
	public function test_execute_zero_form_id() {
		$result = $this->ability->execute( [ 'form_id' => 0 ] );
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Test execute with valid form returns expected keys.
	 */
	public function test_execute_valid_form() {
		$result = $this->ability->execute( [ 'form_id' => self::$form_id ] );
		$this->assertIsArray( $result );
		$this->assertEquals( self::$form_id, $result['form_id'] );
		$this->assertEquals( 'Test Get Form', $result['title'] );
		$this->assertEquals( 'publish', $result['status'] );
		$this->assertIsArray( $result['fields'] );
		$this->assertIsArray( $result['settings'] );
		$this->assertStringContainsString( (string) self::$form_id, $result['shortcode'] );
	}

	/**
	 * Test execute with non-form post type returns WP_Error.
	 */
	public function test_execute_wrong_post_type() {
		$page_id = wp_insert_post(
			[
				'post_title' => 'Not a form',
				'post_type'  => 'page',
			]
		);
		$result = $this->ability->execute( [ 'form_id' => $page_id ] );
		$this->assertInstanceOf( WP_Error::class, $result );
		wp_delete_post( $page_id, true );
	}



	/**
	 * The ability describes itself for AI tool search.
	 */
	public function test_get_examples() {
		$ability  = new \SRFM\Inc\Abilities\Forms\Get_Form();
		$examples = $ability->get_examples();

		$this->assertGreaterThanOrEqual( 3, count( $examples ) );
		$this->assertContainsOnly( 'string', $examples );
		$this->assertSame( 'read', $ability->get_tool_type() );
		$this->assertSame( 'forms', $ability->get_resource() );
	}

	/**
	 * Test execute returns every form setting under formMetaData, including all email notifications with their ids.
	 */
	public function test_execute_returns_form_metadata() {
		update_post_meta(
			self::$form_id,
			'_srfm_email_notification',
			[
				[
					'id'       => 1,
					'status'   => true,
					'name'     => 'Admin',
					'email_to' => '{admin_email}',
				],
				[
					'id'       => 2,
					'status'   => false,
					'name'     => 'Customer',
					'email_to' => 'customer@example.com',
				],
			]
		);

		$result = $this->ability->execute( [ 'form_id' => self::$form_id ] );

		$this->assertSame( [ 1, 2 ], array_column( $result['formMetaData']['emailNotifications'], 'id' ) );
		$this->assertSame( 'customer@example.com', $result['formMetaData']['emailNotifications'][1]['emailTo'] );
		$this->assertFalse( $result['formMetaData']['emailNotifications'][1]['status'] );
		foreach ( [ 'general', 'formConfirmation', 'compliance', 'instantForm', 'styling', 'formStyling', 'formRestriction', 'formCustomCss' ] as $key ) {
			$this->assertArrayHasKey( $key, $result['formMetaData'] );
		}
		$this->assertArrayHasKey( 'formMetaData', $this->ability->get_output_schema()['properties'] );
	}

	/**
	 * Each field carries the settings create-form and update-form accept, so it can be sent back.
	 */
	public function test_fields_carry_their_settings() {
		$blocks  = [
			'multi-choice' => [
				'slug'            => 'colour',
				'label'           => 'Colour',
				'help'            => 'Pick one',
				'singleSelection' => true,
				'options'         => [ [ 'optionTitle' => 'Red', 'icon' => '' ] ],
				'block_id'        => 'abc12345',
			],
			'textarea'     => [
				'slug'       => 'notes',
				'label'      => 'Notes',
				'textLength' => '',
				'fieldWidth' => 50,
				'block_id'   => 'def12345',
			],
		];
		$content = '';
		foreach ( $blocks as $type => $attrs ) {
			$content .= '<!-- wp:srfm/' . $type . ' ' . wp_json_encode( $attrs ) . ' /-->';
		}
		$form_id = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Settings',
				'post_content' => wp_slash( $content ),
			]
		);

		$fields = ( new Get_Form() )->execute( [ 'form_id' => $form_id ] )['fields'];
		wp_delete_post( $form_id, true );

		$this->assertTrue( $fields[0]['singleSelection'] );
		$this->assertSame( 'Pick one', $fields[0]['helpText'] );
		$this->assertSame( 'Red', $fields[0]['fieldOptions'][0]['optionTitle'] );
		$this->assertArrayNotHasKey( 'block_id', $fields[0] );
		// A value the input would reject, and an attribute it does not know, are left out.
		$this->assertSame( [ 'type', 'label', 'slug', 'required', 'fieldWidth' ], array_keys( $fields[1] ) );
	}

	/**
	 * Field settings that create-form accepts are saved, returned, and survive being sent back.
	 */
	public function test_field_settings_round_trip() {
		$fields  = [
			[
				'label'        => 'Code',
				'fieldType'    => 'input',
				'slug'         => 'code',
				'isUnique'     => true,
				'textLength'   => 8,
				'defaultValue' => 'A "b"',
			],
			[
				'label'      => 'Phone',
				'fieldType'  => 'phone',
				'slug'       => 'phone',
				'isUnique'   => true,
				'textLength' => 9,
			],
			[
				'label'      => 'Notes',
				'fieldType'  => 'textarea',
				'slug'       => 'notes',
				'textLength' => 200,
			],
		];
		$form_id = ( new \SRFM\Inc\Abilities\Forms\Create_Form() )->execute(
			[
				'formTitle'  => 'Round trip',
				'formFields' => $fields,
			]
		)['form_id'];
		$content = get_post( $form_id )->post_content;
		$first   = ( new Get_Form() )->execute( [ 'form_id' => $form_id ] )['fields'];
		( new \SRFM\Inc\Abilities\Forms\Update_Form() )->execute(
			[
				'form_id'    => $form_id,
				'formFields' => array_map( static fn( $field ) => [ 'fieldType' => $field['type'] ] + $field, $first ),
			]
		);
		$second = ( new Get_Form() )->execute( [ 'form_id' => $form_id ] )['fields'];
		wp_delete_post( $form_id, true );

		$this->assertSame( [ true, 8, 'A "b"' ], [ $first[0]['isUnique'] ?? null, $first[0]['textLength'] ?? null, $first[0]['defaultValue'] ?? null ] );
		// A phone field has no length limit.
		$this->assertSame( [ true, null ], [ $first[1]['isUnique'] ?? null, $first[1]['textLength'] ?? null ] );
		$this->assertSame( 200, $first[2]['textLength'] ?? null );
		$this->assertStringContainsString( '"maxLength":200', $content );
		// The order of a field's properties carries no meaning.
		$this->assertEquals( $first, $second );
		$this->assertFalse( has_filter( 'srfm_ai_form_builder_modify_merged_attributes' ) );
	}

	/**
	 * File rules and date limits come back under their input names.
	 */
	public function test_file_and_date_limits_use_input_names() {
		add_filter( 'srfm_ability_form_field_properties', [ $this, 'add_limit_properties' ] );
		$form_id = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_title'   => 'Limits',
				'post_content' => wp_slash(
					'<!-- wp:srfm/upload {"block_id":"up123456","label":"CV","slug":"cv","allowedFormats":[{"value":"pdf","label":"pdf"},{"value":"doc","label":"doc"}],"fileSizeLimit":5,"multiple":true,"maxFiles":3} /-->'
					. '<!-- wp:srfm/date-picker {"block_id":"da123456","label":"Day","slug":"day","min":"2026-01-01","max":""} /-->'
				),
			]
		);

		$fields = ( new Get_Form() )->execute( [ 'form_id' => $form_id ] )['fields'];
		wp_delete_post( $form_id, true );
		remove_filter( 'srfm_ability_form_field_properties', [ $this, 'add_limit_properties' ] );

		$base = [ 'required' => false ];
		$this->assertEquals( $base + [ 'type' => 'upload', 'label' => 'CV', 'slug' => 'cv', 'allowedTypes' => 'pdf,doc', 'uploadSize' => 5, 'multiUpload' => true, 'multiFilesNumber' => 3 ], $fields[0] );
		$this->assertEquals( $base + [ 'type' => 'date-picker', 'label' => 'Day', 'slug' => 'day', 'minDate' => '2026-01-01' ], $fields[1] );
	}

	/**
	 * The upload and date properties SureForms Pro adds.
	 *
	 * @param array<string,mixed> $properties Field properties.
	 * @return array<string,mixed>
	 */
	public function add_limit_properties( $properties ) {
		return $properties + [
			'allowedTypes'     => [ 'type' => 'string' ],
			'uploadSize'       => [ 'type' => 'integer' ],
			'multiUpload'      => [ 'type' => 'boolean' ],
			'multiFilesNumber' => [ 'type' => 'integer' ],
			'minDate'          => [ 'type' => 'string' ],
			'maxDate'          => [ 'type' => 'string' ],
		];
	}

	/**
	 * Fields left at their defaults are read with them, and can be sent back.
	 */
	public function test_default_settings_round_trip() {
		$form_id = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/email {"block_id":"em000001","slug":"email"} /--><!-- wp:srfm/multi-choice {"block_id":"mc000001","slug":"choice"} /-->',
			]
		);
		$first   = ( new Get_Form() )->execute( [ 'form_id' => $form_id ] )['fields'];
		$input   = array_map( static fn( $field ) => [ 'fieldType' => $field['type'] ] + $field, $first );
		unset( $input[1]['fieldOptions'] );
		$update = ( new \SRFM\Inc\Abilities\Forms\Update_Form() )->execute( [ 'form_id' => $form_id, 'formFields' => $input ] );
		$second = ( new Get_Form() )->execute( [ 'form_id' => $form_id ] )['fields'];
		wp_delete_post( $form_id, true );

		$this->assertSame( 'Email', $first[0]['label'] );
		$this->assertNotEmpty( $first[1]['fieldOptions'] );
		$this->assertIsArray( $update );
		$this->assertSame( $first, $second );
	}
}
