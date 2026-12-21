<?php
/**
 * Tests for Form_Metadata trait.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Abilities\Forms\Create_Form;

/**
 * Test_Form_Metadata class.
 *
 * Uses Create_Form as a concrete class that uses the Form_Metadata trait.
 */
class Test_Form_Metadata extends TestCase {

	/**
	 * Ability instance that uses the trait.
	 *
	 * @var Create_Form
	 */
	protected $ability;

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ability = new Create_Form();
	}

	/**
	 * Test apply_metadata_overrides processes metadata.
	 */
	public function test_apply_metadata_overrides() {
		$reflection = new \ReflectionMethod( $this->ability, 'apply_metadata_overrides' );
		$reflection->setAccessible( true );
		$this->assertTrue( $reflection->isProtected() );

		$post_metas = $reflection->invoke(
			$this->ability,
			[],
			[ 'formConfirmation' => [ 'confirmationMessage' => '<p>Thanks</p><svg><path d="M0 0"></svg><p>See you soon</p>' ] ]
		);
		$message    = $post_metas['_srfm_form_confirmation'][0]['message'];

		$this->assertStringContainsString( '<p>See you soon</p>', $message );
		$this->assertStringNotContainsString( '<svg', $message );

		$css = $reflection->invoke(
			$this->ability,
			[],
			[ 'formCustomCss' => "a{background:url(\"data:image/svg+xml;utf8,<svg><path d='M0'></svg>\")}\n.after-rule{color:red}" ]
		)['_srfm_form_custom_css'];
		$this->assertStringContainsString( '.after-rule{color:red}', $css );
		$this->assertStringNotContainsString( '<', $css );
	}

	/**
	 * Test formStyling.disableDefaultStyles maps to the _srfm_forms_styling meta flag.
	 */
	public function test_form_styling_disable_default_styles_maps_to_meta() {
		$reflection = new \ReflectionMethod( $this->ability, 'apply_metadata_overrides' );
		$reflection->setAccessible( true );

		// Enable it, and confirm it merges into existing styling data.
		$result = $reflection->invoke(
			$this->ability,
			[ '_srfm_forms_styling' => [ 'primary_color' => '#111C44' ] ],
			[ 'formStyling' => [ 'disableDefaultStyles' => true ] ]
		);
		$this->assertTrue( $result['_srfm_forms_styling']['disable_default_styles'] );
		$this->assertSame( '#111C44', $result['_srfm_forms_styling']['primary_color'] );

		// Explicit false is respected (not dropped like empty values).
		$result = $reflection->invoke(
			$this->ability,
			[],
			[ 'formStyling' => [ 'disableDefaultStyles' => false ] ]
		);
		$this->assertFalse( $result['_srfm_forms_styling']['disable_default_styles'] );
	}

	/**
	 * styling.submitAlignment and the formStyling object map independently in
	 * one apply_metadata_overrides() call — guards the documented split.
	 */
	public function test_styling_and_form_styling_map_independently() {
		$reflection = new \ReflectionMethod( $this->ability, 'apply_metadata_overrides' );
		$reflection->setAccessible( true );

		$result = $reflection->invoke(
			$this->ability,
			[],
			[
				'styling'     => [ 'submitAlignment' => 'center' ],
				'formStyling' => [
					'primaryColor'         => '#123456',
					'disableDefaultStyles' => true,
				],
			]
		);

		$this->assertSame( 'center', $result['_srfm_submit_alignment'] );
		$this->assertSame( '#123456', $result['_srfm_forms_styling']['primary_color'] );
		$this->assertTrue( $result['_srfm_forms_styling']['disable_default_styles'] );
	}

	/**
	 * Call a protected trait method on the ability.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	private function call( $method, ...$args ) {
		$reflection = new \ReflectionMethod( $this->ability, $method );
		$reflection->setAccessible( true );
		return $reflection->invoke( $this->ability, ...$args );
	}

	/**
	 * Test get_form_metadata_schema declares confirmation redirects and the notification list, and both form abilities use it.
	 */
	public function test_get_form_metadata_schema() {
		$schema = $this->call( 'get_form_metadata_schema' );

		$this->assertSame( [ 'same page', 'different page', 'custom url' ], $schema['formConfirmation']['properties']['confirmationType']['enum'] );
		$this->assertSame( [ 'hide form', 'reset form' ], $schema['formConfirmation']['properties']['submissionAction']['enum'] );
		$this->assertArrayHasKey( 'customUrl', $schema['formConfirmation']['properties'] );
		$this->assertSame( 'array', $schema['emailNotifications']['type'] );
		$this->assertArrayHasKey( 'id', $schema['emailNotifications']['items']['properties'] );
		$this->assertArrayHasKey( 'delete', $schema['emailNotifications']['items']['properties'] );
		$this->assertArrayHasKey( 'emailBody', $schema['emailNotifications']['items']['properties'] );

		$update = ( new \SRFM\Inc\Abilities\Forms\Update_Form() )->get_input_schema();
		$create = $this->ability->get_input_schema();
		$this->assertSame( $schema, $update['properties']['formMetaData']['properties'] );
		$this->assertSame( $schema, $create['properties']['formMetaData']['properties'] );
	}

	/**
	 * Test default_notification uses SureForms' defaults with the given id.
	 */
	public function test_default_notification() {
		$notification = $this->call( 'default_notification', 7 );

		$this->assertSame( 7, $notification['id'] );
		$this->assertTrue( $notification['status'] );
		$this->assertSame( '{admin_email}', $notification['email_to'] );
		$this->assertSame( '{all_data}', $notification['email_body'] );
	}

	/**
	 * Test notification_field_map maps every input key to a stored key.
	 */
	public function test_notification_field_map() {
		$map = $this->call( 'notification_field_map' );

		$this->assertSame( 'email_to', $map['emailTo'] );
		$this->assertSame( 'email_body', $map['emailBody'] );
		$this->assertCount( 10, $map );
	}

	/**
	 * Test merge_notification sanitizes like the stored meta: HTML body kept, scripts and header injection dropped.
	 */
	public function test_merge_notification() {
		$merged = $this->call(
			'merge_notification',
			$this->call( 'default_notification', 1 ),
			[
				'status'    => 0,
				'subject'   => "Hi\r\nBcc: x@example.com",
				'emailBody' => '<p>Hello {all_data}</p><script>alert(1)</script>',
				'unknown'   => 'ignored',
			]
		);

		$this->assertFalse( $merged['status'] );
		$this->assertStringNotContainsString( "\n", $merged['subject'] );
		$this->assertStringContainsString( '<p>Hello {all_data}</p>', $merged['email_body'] );
		$this->assertStringNotContainsString( '<script', $merged['email_body'] );
		$this->assertArrayNotHasKey( 'unknown', $merged );
		$this->assertSame( '{admin_email}', $merged['email_to'] );
	}

	/**
	 * Test emailNotifications edits, deletes, and adds notifications by id.
	 */
	public function test_apply_metadata_overrides_edits_deletes_and_adds_notifications() {
		$existing = [
			'_srfm_email_notification' => [
				array_merge( $this->call( 'default_notification', 1 ), [ 'name' => 'Admin' ] ),
				array_merge( $this->call( 'default_notification', 2 ), [ 'name' => 'User' ] ),
			],
		];

		$result = $this->call(
			'apply_metadata_overrides',
			$existing,
			[
				'emailNotifications' => [
					[
						'id'      => 2,
						'subject' => 'Thanks',
					],
					[
						'id'     => 1,
						'delete' => true,
					],
					[
						'id'     => 99,
						'delete' => true,
					],
					[
						'name'    => 'Sales',
						'emailTo' => 'sales@example.com',
					],
				],
			]
		);

		$notifications = $result['_srfm_email_notification'];
		$this->assertSame( [ 2, 3 ], array_column( $notifications, 'id' ) );
		$this->assertSame( 'User', $notifications[0]['name'] );
		$this->assertSame( 'Thanks', $notifications[0]['subject'] );
		$this->assertSame( 'Sales', $notifications[1]['name'] );
		$this->assertSame( 'sales@example.com', $notifications[1]['email_to'] );
		$this->assertSame( '{all_data}', $notifications[1]['email_body'] );
	}

	/**
	 * Test formConfirmation sets the type, redirect URLs and submission action, rejecting unknown values.
	 */
	public function test_apply_metadata_overrides_sets_confirmation_redirect() {
		$existing = [
			'_srfm_form_confirmation' => [
				[
					'id'                => 1,
					'confirmation_type' => 'same page',
					'page_url'          => '',
					'custom_url'        => '',
					'message'           => 'Kept',
					'submission_action' => 'hide form',
				],
			],
		];

		$result = $this->call(
			'apply_metadata_overrides',
			$existing,
			[
				'formConfirmation' => [
					'confirmationType' => 'custom url',
					'customUrl'        => 'https://example.com/thanks',
					'pageUrl'          => 'javascript:alert(1)',
					'submissionAction' => 'reset form',
				],
			]
		);

		$item = $result['_srfm_form_confirmation'][0];
		$this->assertSame( 'custom url', $item['confirmation_type'] );
		$this->assertSame( 'https://example.com/thanks', $item['custom_url'] );
		$this->assertSame( '', $item['page_url'] );
		$this->assertSame( 'reset form', $item['submission_action'] );
		$this->assertSame( 'Kept', $item['message'] );

		$result = $this->call( 'apply_metadata_overrides', $existing, [ 'formConfirmation' => [ 'confirmationType' => 'elsewhere' ] ] );
		$this->assertSame( 'same page', $result['_srfm_form_confirmation'][0]['confirmation_type'] );
	}

	/**
	 * Test settings read from get-form can be turned off and cleared: compliance flags, confirmation message, custom CSS, multi-line restriction messages.
	 */
	public function test_apply_metadata_overrides_turns_off_and_clears() {
		$existing = [
			'_srfm_compliance'        => [
				[
					'id'                   => 'gdpr',
					'gdpr'                 => true,
					'do_not_store_entries' => true,
					'auto_delete_entries'  => false,
					'auto_delete_days'     => '',
				],
			],
			'_srfm_form_confirmation' => [ [ 'message' => 'Thanks' ] ],
			'_srfm_form_custom_css'   => '.srfm-form { color: red; }',
		];

		$result = $this->call(
			'apply_metadata_overrides',
			$existing,
			[
				'compliance'       => [
					'enableCompliance'  => false,
					'neverStoreEntries' => false,
				],
				'formConfirmation' => [ 'confirmationMessage' => '' ],
				'formCustomCss'    => '',
				'formRestriction'  => [ 'message' => "Closed.\nTry again later." ],
			]
		);

		$this->assertFalse( $result['_srfm_compliance'][0]['gdpr'] );
		$this->assertFalse( $result['_srfm_compliance'][0]['do_not_store_entries'] );
		$this->assertSame( '', $result['_srfm_form_confirmation'][0]['message'] );
		$this->assertSame( '', $result['_srfm_form_custom_css'] );
		$this->assertSame( "Closed.\nTry again later.", json_decode( $result['_srfm_form_restriction'], true )['message'] );

		$result = $this->call(
			'apply_metadata_overrides',
			[],
			[
				'compliance' => [
					'enableCompliance'  => true,
					'neverStoreEntries' => true,
					'autoDeleteEntries' => true,
				],
			]
		);
		$this->assertTrue( $result['_srfm_compliance'][0]['do_not_store_entries'] );
		$this->assertFalse( $result['_srfm_compliance'][0]['auto_delete_entries'] );
	}

	/**
	 * Test a redirect confirmation type is not set without the URL it redirects to.
	 */
	public function test_apply_metadata_overrides_needs_url_for_redirect() {
		$result = $this->call( 'apply_metadata_overrides', [], [ 'formConfirmation' => [ 'confirmationType' => 'custom url' ] ] );
		$this->assertSame( 'same page', $result['_srfm_form_confirmation'][0]['confirmation_type'] );

		$result = $this->call(
			'apply_metadata_overrides',
			[],
			[
				'formConfirmation' => [
					'confirmationType' => 'different page',
					'pageUrl'          => 'https://elsewhere.example/thanks',
				],
			]
		);
		$this->assertSame( 'same page', $result['_srfm_form_confirmation'][0]['confirmation_type'] );
	}

	/**
	 * Test formConfirmation keeps pageUrl on this site and ignores any other host.
	 */
	public function test_apply_metadata_overrides_keeps_page_url_on_site() {
		$on_site = home_url( '/thank-you/' );

		$result = $this->call( 'apply_metadata_overrides', [], [ 'formConfirmation' => [ 'pageUrl' => $on_site ] ] );
		$this->assertSame( $on_site, $result['_srfm_form_confirmation'][0]['page_url'] );

		$existing = $result;
		$result   = $this->call( 'apply_metadata_overrides', $existing, [ 'formConfirmation' => [ 'pageUrl' => 'https://elsewhere.example/thanks' ] ] );
		$this->assertSame( $on_site, $result['_srfm_form_confirmation'][0]['page_url'] );
	}

	/**
	 * Test max_notifications is the add cap the emailNotifications schema describes, and the schema does
	 * not limit how many items are sent, so a form that already has more can be read and sent back.
	 */
	public function test_max_notifications() {
		$schema = $this->call( 'get_form_metadata_schema' )['emailNotifications'];
		$this->assertSame( 20, $this->call( 'max_notifications' ) );
		$this->assertStringContainsString( 'up to 20 per form', $schema['description'] );
		$this->assertArrayNotHasKey( 'maxItems', $schema );
	}

	/**
	 * Test emailNotifications adds no notification past the cap, but still edits existing ones.
	 */
	public function test_apply_metadata_overrides_caps_notifications() {
		$max      = $this->call( 'max_notifications' );
		$existing = [ '_srfm_email_notification' => [] ];
		for ( $i = 1; $i < $max; $i++ ) {
			$existing['_srfm_email_notification'][] = $this->call( 'default_notification', $i );
		}

		$result = $this->call(
			'apply_metadata_overrides',
			$existing,
			[
				'emailNotifications' => [
					[ 'emailTo' => 'one@example.com' ],
					[ 'emailTo' => 'two@example.com' ],
					[
						'id'      => 1,
						'subject' => 'Edited',
					],
				],
			]
		);

		$notifications = $result['_srfm_email_notification'];
		$this->assertCount( $max, $notifications );
		$this->assertSame( 'one@example.com', $notifications[ $max - 1 ]['email_to'] );
		$this->assertNotContains( 'two@example.com', array_column( $notifications, 'email_to' ) );
		$this->assertSame( 'Edited', $notifications[0]['subject'] );
	}

	/**
	 * Test delivery_settings lists every notification recipient and the redirect target.
	 */
	public function test_delivery_settings() {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'draft',
				'post_title'  => 'Delivery',
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[ array_merge( $this->call( 'default_notification', 1 ), [ 'email_to' => 'a@example.com', 'email_bcc' => 'b@example.com' ] ) ]
		);
		update_post_meta(
			$form_id,
			'_srfm_form_confirmation',
			[
				[
					'confirmation_type' => 'custom url',
					'custom_url'        => 'https://example.com/next',
				],
			]
		);

		$settings = $this->call( 'delivery_settings', $form_id );
		wp_delete_post( $form_id, true );

		$this->assertSame( 'a@example.com', $settings['emailNotifications'][0]['emailTo'] );
		$this->assertSame( 'b@example.com', $settings['emailNotifications'][0]['emailBcc'] );
		$this->assertArrayNotHasKey( 'emailBody', $settings['emailNotifications'][0] );
		$this->assertSame( 'custom url', $settings['confirmation']['confirmationType'] );
		$this->assertSame( 'https://example.com/next', $settings['confirmation']['customUrl'] );
	}

	/**
	 * Test read_form_metadata returns stored settings in the input shape, and feeding it back changes nothing.
	 */
	public function test_read_form_metadata() {
		$form_id = wp_insert_post(
			[
				'post_title'  => 'Settings form',
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
			]
		);
		$notifications = [
			array_merge( $this->call( 'default_notification', 1 ), [ 'name' => 'Admin' ] ),
			array_merge( $this->call( 'default_notification', 4 ), [ 'email_to' => 'ops@example.com' ] ),
		];
		update_post_meta( $form_id, '_srfm_email_notification', $notifications );
		update_post_meta(
			$form_id,
			'_srfm_form_confirmation',
			[
				[
					'id'                => 1,
					'confirmation_type' => 'different page',
					'page_url'          => 'https://example.com/done',
					'custom_url'        => '',
					'message'           => 'Thanks',
					'submission_action' => 'hide form',
				],
			]
		);
		update_post_meta( $form_id, '_srfm_form_restriction', wp_json_encode( [ 'status' => true, 'maxEntries' => 5 ] ) );

		$meta = $this->call( 'read_form_metadata', $form_id );

		$this->assertSame( [ 1, 4 ], array_column( $meta['emailNotifications'], 'id' ) );
		$this->assertSame( 'ops@example.com', $meta['emailNotifications'][1]['emailTo'] );
		$this->assertSame( 'different page', $meta['formConfirmation']['confirmationType'] );
		$this->assertSame( 'https://example.com/done', $meta['formConfirmation']['pageUrl'] );
		$this->assertTrue( $meta['formRestriction']['status'] );
		$this->assertSame( 5, $meta['formRestriction']['maxEntries'] );
		$this->assertArrayHasKey( 'compliance', $meta );
		$this->assertArrayHasKey( 'formStyling', $meta );

		$current = [
			'_srfm_email_notification' => get_post_meta( $form_id, '_srfm_email_notification', true ),
			'_srfm_form_confirmation'  => get_post_meta( $form_id, '_srfm_form_confirmation', true ),
		];
		$result  = $this->call( 'apply_metadata_overrides', $current, [ 'emailNotifications' => $meta['emailNotifications'], 'formConfirmation' => $meta['formConfirmation'] ] );
		$this->assertSame( $current['_srfm_email_notification'], $result['_srfm_email_notification'] );
		$this->assertSame( $current['_srfm_form_confirmation'], $result['_srfm_form_confirmation'] );

		wp_delete_post( $form_id, true );
	}

	/**
	 * Test read_form_metadata gives imported notifications (stored with id 0) the ids update-form matches on,
	 * and returns only values the input schema's enums accept.
	 */
	public function test_read_form_metadata_numbers_imported_notifications_and_keeps_enums_valid() {
		$form_id = wp_insert_post(
			[
				'post_title'  => 'Imported form',
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
			]
		);
		// The WPForms and Gravity importers store notifications without an id.
		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[ 'email_to' => 'a@example.com' ],
				[ 'email_to' => 'b@example.com' ],
			]
		);
		update_post_meta( $form_id, '_srfm_form_confirmation', [ [ 'message' => 'Thanks' ] ] );
		update_post_meta( $form_id, '_srfm_forms_styling', [ 'field_spacing' => '' ] );

		$meta = $this->call( 'read_form_metadata', $form_id );
		wp_delete_post( $form_id, true );

		$this->assertSame( [ 1, 2 ], array_column( $meta['emailNotifications'], 'id' ) );
		$this->assertSame( 'same page', $meta['formConfirmation']['confirmationType'] );
		$this->assertSame( 'hide form', $meta['formConfirmation']['submissionAction'] );
		$this->assertArrayNotHasKey( 'fieldSpacing', $meta['formStyling'] );
	}

	/**
	 * Test imported notifications (stored with id 0) can be edited and deleted by the id get-form returns.
	 */
	public function test_apply_metadata_overrides_edits_and_deletes_imported_notifications() {
		$existing = [
			'_srfm_email_notification' => [
				[
					'id'       => 0,
					'email_to' => 'old@example.com',
				],
				[
					'id'       => 0,
					'email_to' => 'other@example.com',
				],
			],
		];

		$result = $this->call(
			'apply_metadata_overrides',
			$existing,
			[
				'emailNotifications' => [
					[
						'id'      => 1,
						'emailTo' => 'new@example.com',
					],
				],
			]
		);
		$this->assertSame( [ 'new@example.com', 'other@example.com' ], array_column( $result['_srfm_email_notification'], 'email_to' ) );
		$this->assertSame( [ 1, 2 ], array_column( $result['_srfm_email_notification'], 'id' ) );

		$result = $this->call(
			'apply_metadata_overrides',
			$existing,
			[
				'emailNotifications' => [
					[
						'id'     => 2,
						'delete' => true,
					],
				],
			]
		);
		$this->assertSame( [ 'old@example.com' ], array_column( $result['_srfm_email_notification'], 'email_to' ) );
	}

	/**
	 * Test merge_notification only overwrites the keys the input carries.
	 */
	public function test_merge_notification_keeps_keys_not_in_input() {
		$item = $this->call(
			'merge_notification',
			[
				'email_to' => 'keep@example.com',
				'subject'  => 'Old',
			],
			[ 'subject' => 'New' ]
		);
		$this->assertSame( 'keep@example.com', $item['email_to'] );
		$this->assertSame( 'New', $item['subject'] );
	}

	/**
	 * Test sanitize_color accepts hex with alpha and rgb()/rgba(), and keeps the stored colour for anything else.
	 */
	public function test_sanitize_color() {
		$this->assertSame( '#11223380', $this->call( 'sanitize_color', '#11223380', '' ) );
		$this->assertSame( '#abc', $this->call( 'sanitize_color', '#abc', '' ) );
		$this->assertSame( 'rgba(0, 0, 0, 0.5)', $this->call( 'sanitize_color', 'rgba(0, 0, 0, 0.5)', '' ) );
		$this->assertSame( '#111C44', $this->call( 'sanitize_color', 'red;}body{display:none', '#111C44' ) );
		$this->assertSame( '#111C44', $this->call( 'sanitize_color', 'url(https://evil.example/x)', '#111C44' ) );
	}

	/**
	 * Test with_notification_ids numbers id-less items after the highest stored id, keeps stored ids, and drops non-arrays.
	 */
	public function test_with_notification_ids() {
		$result = $this->call(
			'with_notification_ids',
			[
				[ 'email_to' => 'a@example.com' ],
				'not a notification',
				[
					'id'       => 5,
					'email_to' => 'b@example.com',
				],
				[
					'id'       => 0,
					'email_to' => 'c@example.com',
				],
			]
		);

		$this->assertSame( [ 6, 5, 7 ], array_column( $result, 'id' ) );
		$this->assertSame( [ 'a@example.com', 'b@example.com', 'c@example.com' ], array_column( $result, 'email_to' ) );
		$this->assertSame( [], $this->call( 'with_notification_ids', [] ) );
	}

	/**
	 * Test an alpha colour sent to formStyling or instantForm is stored, not wiped.
	 */
	public function test_apply_metadata_overrides_keeps_alpha_colours() {
		$result = $this->call(
			'apply_metadata_overrides',
			[ '_srfm_forms_styling' => [ 'text_color' => '#000000' ] ],
			[
				'formStyling' => [
					'primaryColor' => '#11223380',
					'textColor'    => 'not a colour',
				],
				'instantForm' => [ 'formBackgroundColor' => '#FFFFFF75' ],
			]
		);

		$this->assertSame( '#11223380', $result['_srfm_forms_styling']['primary_color'] );
		$this->assertSame( '#000000', $result['_srfm_forms_styling']['text_color'], 'an invalid colour keeps the stored one' );
		$this->assertSame( '#FFFFFF75', $result['_srfm_instant_form_settings']['bg_color'] );
	}

	/**
	 * Test clearing pageUrl on a "different page" redirect falls back to "same page", not a redirect with no URL.
	 */
	public function test_apply_metadata_overrides_clearing_page_url_falls_back_to_same_page() {
		$existing = [
			'_srfm_form_confirmation' => [
				[
					'confirmation_type' => 'different page',
					'page_url'          => home_url( '/thanks/' ),
				],
			],
		];

		$result = $this->call( 'apply_metadata_overrides', $existing, [ 'formConfirmation' => [ 'pageUrl' => '' ] ] );
		$this->assertSame( 'same page', $result['_srfm_form_confirmation'][0]['confirmation_type'] );
	}

	/**
	 * Test delivery_settings reports notifications that were not added because the form reached the cap.
	 */
	public function test_delivery_settings_reports_notifications_not_added() {
		$max      = $this->call( 'max_notifications' );
		$existing = [ '_srfm_email_notification' => [] ];
		for ( $i = 1; $i <= $max; $i++ ) {
			$existing['_srfm_email_notification'][] = $this->call( 'default_notification', $i );
		}
		$this->call(
			'apply_metadata_overrides',
			$existing,
			[
				'emailNotifications' => [
					[ 'emailTo' => 'x@example.com' ],
					[ 'emailTo' => 'y@example.com' ],
				],
			]
		);

		$form_id  = wp_insert_post(
			[
				'post_title'  => 'Capped form',
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
			]
		);
		$settings = $this->call( 'delivery_settings', $form_id );
		$this->assertSame( 2, $settings['notificationsNotAdded'] ?? null );

		// A call that adds nothing past the cap reports nothing.
		$this->call( 'apply_metadata_overrides', [], [ 'emailNotifications' => [ [ 'emailTo' => 'z@example.com' ] ] ] );
		$this->assertArrayNotHasKey( 'notificationsNotAdded', $this->call( 'delivery_settings', $form_id ) );
		wp_delete_post( $form_id, true );
	}

	/**
	 * The text "false" is off, as core reads booleans, so it neither deletes a notification nor enables one.
	 */
	public function test_to_bool() {
		$metas = $this->overrides(
			[ '_srfm_email_notification' => [ [ 'id' => 2, 'status' => true, 'name' => 'Admin' ] ] ],
			[ 'emailNotifications' => [ [ 'id' => 2, 'delete' => 'false', 'status' => 'false' ] ] ]
		);

		$this->assertCount( 1, $metas['_srfm_email_notification'] );
		$this->assertFalse( $metas['_srfm_email_notification'][0]['status'] );
	}

	/**
	 * Redirect query parameters stay for the same host and are switched off for a new one.
	 */
	public function test_query_params_are_not_passed_to_a_new_host() {
		$stored = [ '_srfm_form_confirmation' => [ [ 'id' => 1, 'confirmation_type' => 'custom url', 'custom_url' => 'https://example.com/a', 'enable_query_params' => true, 'query_params' => [ [ 'email' => '{form:email}' ] ] ] ] ];
		$enabled = function ( $url ) use ( $stored ) {
			return $this->overrides( $stored, [ 'formConfirmation' => [ 'customUrl' => $url ] ] )['_srfm_form_confirmation'][0]['enable_query_params'];
		};

		$this->assertTrue( $enabled( 'https://example.com/b' ) );
		$this->assertFalse( $enabled( 'https://example.org/b' ) );
	}

	/**
	 * Call the trait's apply_metadata_overrides().
	 *
	 * @param array<string,mixed> $post_metas Stored metas.
	 * @param array<string,mixed> $meta_data  Input.
	 * @return array<string,mixed>
	 */
	private function overrides( $post_metas, $meta_data ) {
		$method = new \ReflectionMethod( $this->ability, 'apply_metadata_overrides' );
		$method->setAccessible( true );
		return $method->invoke( $this->ability, $post_metas, $meta_data );
	}

	/**
	 * A notification added in the same call as a delete does not take the deleted one's id.
	 */
	public function test_deleted_notification_id_is_not_reused() {
		$metas = $this->overrides(
			[ '_srfm_email_notification' => [ [ 'id' => 1 ], [ 'id' => 2 ] ] ],
			[ 'emailNotifications' => [ [ 'id' => 2, 'delete' => true ], [ 'name' => 'Receipt' ] ] ]
		);

		$this->assertSame( [ 1, 3 ], array_column( $metas['_srfm_email_notification'], 'id' ) );
	}

	/**
	 * Auto-delete is not switched on without a number of days.
	 */
	public function test_auto_delete_needs_days() {
		$auto_delete = fn( $days ) => $this->overrides( [], [ 'compliance' => [ 'autoDeleteEntries' => true ] + $days ] )['_srfm_compliance'][0]['auto_delete_entries'];

		$this->assertFalse( $auto_delete( [] ) );
		$this->assertFalse( $auto_delete( [ 'autoDeleteEntriesDays' => '0' ] ) );
		$this->assertTrue( $auto_delete( [ 'autoDeleteEntriesDays' => '30' ] ) );
	}

	/**
	 * Spam protection is turned on only with both of its keys, and can always be turned off.
	 */
	public function test_spam_protection_types() {
		foreach ( $this->call( 'spam_protection_types' ) as $name => [ $type, $version, $prefix ] ) {
			$form_id = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_status' => 'publish' ] );
			$keys    = [ $prefix . 'site_key' => 'site', $prefix . 'secret_key' => 'secret' ];
			foreach ( [ [], [ $prefix . 'site_key' => 'site' ], [ $prefix . 'secret_key' => 'secret' ], [ $prefix . 'secret_key' => ' ' ] + $keys ] as $missing ) {
				update_option( 'srfm_security_settings_options', $missing );
				$this->assertSame( [], $this->overrides( [], [ 'spamProtection' => $name ] ), $name );
				$this->assertStringContainsString( $name, $this->call( 'delivery_settings', $form_id )['spamProtectionNotChanged'] );
			}

			update_option( 'srfm_security_settings_options', $keys );
			$metas = $this->overrides( [], [ 'spamProtection' => $name ] );
			$this->assertSame( [ $type, $version ], [ $metas['_srfm_captcha_security_type'], $metas['_srfm_form_recaptcha'] ] );
			$this->assertArrayNotHasKey( 'spamProtectionNotChanged', $this->call( 'delivery_settings', $form_id ) );

			foreach ( $metas as $key => $value ) {
				update_post_meta( $form_id, $key, $value );
			}
			$this->assertSame( $name, $this->call( 'read_form_metadata', $form_id )['spamProtection'] );
			$this->assertSame( $name, $this->call( 'delivery_settings', $form_id )['spamProtection'] );
		}

		delete_option( 'srfm_security_settings_options' );
		$this->assertSame( 'none', $this->overrides( [], [ 'spamProtection' => 'none' ] )['_srfm_captcha_security_type'] );
		$this->assertSame( [], $this->overrides( [], [ 'spamProtection' => 'unknown' ] ) );
		$this->assertSame( 'none', $this->call( 'read_form_metadata', wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE ] ) )['spamProtection'] );
	}
}
