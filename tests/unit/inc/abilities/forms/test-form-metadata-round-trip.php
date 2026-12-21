<?php
/**
 * Round-trip of form settings through the registered get-form and update-form abilities.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Abilities\Abilities_Registrar;

/**
 * Test_Form_Metadata_Round_Trip class.
 *
 * Runs through core's WP_Ability::execute(), so the update-form input schema
 * validates what get-form returned, as it does for an MCP client.
 */
class Test_Form_Metadata_Round_Trip extends TestCase {

	/**
	 * Abilities this test registers.
	 */
	const ABILITIES = [ 'sureforms/get-form', 'sureforms/update-form' ];

	/**
	 * Form under test.
	 *
	 * @var int
	 */
	private $form_id = 0;

	/**
	 * User before the test.
	 *
	 * @var int
	 */
	private $previous_user = 0;

	/**
	 * Set up.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'Abilities API not available (requires WP 6.9+).' );
		}
		update_option( 'srfm_abilities_api', true );
		$this->unregister();

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		Abilities_Registrar::get_instance()->register_abilities();
		array_pop( $wp_current_filter );

		$this->previous_user = get_current_user_id();
		// The WP test install's first user is the site administrator.
		wp_set_current_user( 1 );
		$this->assertTrue( current_user_can( 'manage_options' ) );

		$this->form_id = wp_insert_post(
			[
				'post_title'  => 'Round trip',
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
			]
		);
	}

	/**
	 * Tear down.
	 */
	protected function tearDown(): void {
		if ( $this->form_id ) {
			wp_delete_post( $this->form_id, true );
		}
		wp_set_current_user( $this->previous_user );
		$this->unregister();
		delete_option( 'srfm_abilities_api' );
		parent::tearDown();
	}

	/**
	 * Unregister the abilities this test registers.
	 *
	 * @return void
	 */
	private function unregister() {
		foreach ( self::ABILITIES as $id ) {
			if ( wp_has_ability( $id ) ) {
				wp_unregister_ability( $id );
			}
		}
	}

	/**
	 * Settings the sanitizers store with empty enum values, alpha colours and an
	 * imported notification without an id are read by get-form and sent back to
	 * update-form unchanged: core accepts the input and the stored settings keep
	 * their values.
	 */
	public function test_get_form_output_is_accepted_by_update_form_and_changes_nothing() {
		// What the registered sanitizers store for an imported, partly configured form.
		update_post_meta( $this->form_id, '_srfm_form_confirmation', [ [ 'message' => 'Thanks' ] ] );
		update_post_meta(
			$this->form_id,
			'_srfm_forms_styling',
			[
				'primary_color' => '#11223380',
				'text_color'    => 'rgba(0, 0, 0, 0.5)',
				'field_spacing' => '',
			]
		);
		update_post_meta( $this->form_id, '_srfm_instant_form_settings', [ 'bg_color' => '#FFFFFF75' ] );
		update_post_meta(
			$this->form_id,
			'_srfm_email_notification',
			[
				[
					'status'   => true,
					'email_to' => 'imported@example.com',
					'subject'  => 'New entry',
				],
			]
		);

		$form = wp_get_ability( 'sureforms/get-form' )->execute( [ 'form_id' => $this->form_id ] );
		$this->assertFalse( is_wp_error( $form ), is_wp_error( $form ) ? $form->get_error_message() : '' );

		$result = wp_get_ability( 'sureforms/update-form' )->execute(
			[
				'form_id'      => $this->form_id,
				'formMetaData' => $form['formMetaData'],
			]
		);
		$this->assertFalse( is_wp_error( $result ), is_wp_error( $result ) ? $result->get_error_message() : '' );

		$styling = get_post_meta( $this->form_id, '_srfm_forms_styling', true );
		$this->assertSame( '#11223380', $styling['primary_color'] );
		$this->assertSame( 'rgba(0, 0, 0, 0.5)', $styling['text_color'] );
		$this->assertSame( '#FFFFFF75', get_post_meta( $this->form_id, '_srfm_instant_form_settings', true )['bg_color'] );

		$notifications = get_post_meta( $this->form_id, '_srfm_email_notification', true );
		$this->assertCount( 1, $notifications, 'sending an imported notification back must not add a second one' );
		$this->assertSame( 'imported@example.com', $notifications[0]['email_to'] );
	}

	/**
	 * A form with more notifications than update-form adds can still be read and sent back.
	 */
	public function test_form_with_more_than_the_notification_cap_round_trips() {
		$notifications = [];
		for ( $i = 1; $i <= 22; $i++ ) {
			$notifications[] = [
				'id'       => $i,
				'status'   => true,
				'email_to' => "n{$i}@example.com",
			];
		}
		update_post_meta( $this->form_id, '_srfm_email_notification', $notifications );

		$form   = wp_get_ability( 'sureforms/get-form' )->execute( [ 'form_id' => $this->form_id ] );
		$result = wp_get_ability( 'sureforms/update-form' )->execute(
			[
				'form_id'      => $this->form_id,
				'formMetaData' => $form['formMetaData'],
			]
		);

		$this->assertFalse( is_wp_error( $result ), is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertCount( 22, get_post_meta( $this->form_id, '_srfm_email_notification', true ) );
	}
}
