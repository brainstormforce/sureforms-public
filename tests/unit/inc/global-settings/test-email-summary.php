<?php
/**
 * Class Test_Email_Summary
 *
 * The weekly summary is scheduled from, and delivered to, the settings that are
 * actually stored — never a copy captured when the action was queued.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Database\Tables\Entries;
use SRFM\Inc\Global_Settings\Email_Summary;
use SRFM\Inc\Global_Settings\Global_Settings;

class Test_Email_Summary extends TestCase {

	const HOOK = 'srfm_weekly_scheduled_events';

	/**
	 * Recipients passed to wp_mail() during the test.
	 *
	 * @var array<int,mixed>
	 */
	private $sent_to = [];

	/**
	 * Form created for the test.
	 *
	 * @var int
	 */
	private $form_id = 0;

	protected function set_up() {
		parent::set_up();
		as_unschedule_all_actions( self::HOOK );
		delete_option( 'srfm_email_summary_settings_options' );
		$this->sent_to = [];
		add_filter( 'pre_wp_mail', [ $this, 'capture_mail' ], 10, 2 );
	}

	protected function tear_down() {
		remove_filter( 'pre_wp_mail', [ $this, 'capture_mail' ], 10 );
		as_unschedule_all_actions( self::HOOK );
		delete_option( 'srfm_email_summary_settings_options' );
		if ( $this->form_id ) {
			wp_delete_post( $this->form_id, true );
		}
		parent::tear_down();
	}

	/**
	 * Short-circuits wp_mail() and records the recipient.
	 *
	 * @param null|bool $return Short-circuit value.
	 * @param array     $atts   wp_mail() arguments.
	 * @return bool
	 */
	public function capture_mail( $return, $atts ) {
		$this->sent_to[] = $atts['to'];
		return true;
	}

	/**
	 * Gives the summary something to report so it is not skipped as empty.
	 */
	private function seed_recent_entry() {
		$this->form_id = (int) wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Summary schedule form',
			]
		);
		Entries::add(
			[
				'form_id'   => $this->form_id,
				'form_data' => [],
			]
		);
	}

	private function save( $enabled, $to, $day ) {
		return Global_Settings::srfm_save_email_summary_settings(
			[
				'srfm_email_summary'   => $enabled,
				'srfm_email_sent_to'   => $to,
				'srfm_schedule_report' => $day,
			]
		);
	}

	/**
	 * Pending actions for the summary hook.
	 *
	 * @return array<int,\ActionScheduler_Action>
	 */
	private function pending_actions() {
		return array_values(
			as_get_scheduled_actions(
				[
					'hook'     => self::HOOK,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => -1,
				]
			)
		);
	}

	public function test_srfm_save_email_summary_settings_schedules_from_the_new_settings() {
		$this->save( true, 'old-recipient@example.com', 'Monday' );
		$this->save( true, 'new-recipient@example.com', 'Friday' );

		$actions = $this->pending_actions();
		$this->assertCount( 1, $actions );

		$next = $actions[0]->get_schedule()->get_date();
		$this->assertInstanceOf( \DateTime::class, $next );
		$this->assertSame( 'Friday', gmdate( 'l', $next->getTimestamp() ) );
		$this->assertStringNotContainsString( 'old-recipient@example.com', wp_json_encode( $actions[0]->get_args() ) );
	}

	public function test_srfm_save_email_summary_settings_unchanged_save_keeps_one_action() {
		$this->save( true, 'same@example.com', 'Tuesday' );
		$this->save( true, 'same@example.com', 'Tuesday' );

		$this->assertCount( 1, $this->pending_actions() );
	}

	public function test_srfm_save_email_summary_settings_failed_save_keeps_the_existing_schedule() {
		$this->save( true, 'kept@example.com', 'Monday' );
		$before = $this->pending_actions();
		$this->assertCount( 1, $before );

		// Make the write a no-op so the stored value stays as it was.
		$block = static function ( $value, $old_value ) {
			return $old_value;
		};
		add_filter( 'pre_update_option_srfm_email_summary_settings_options', $block, 10, 2 );
		$result = $this->save( false, 'other@example.com', 'Friday' );
		remove_filter( 'pre_update_option_srfm_email_summary_settings_options', $block, 10 );

		$this->assertFalse( $result );
		$after = $this->pending_actions();
		$this->assertCount( 1, $after );
		$this->assertSame( $before[0]->get_schedule()->get_date()->getTimestamp(), $after[0]->get_schedule()->get_date()->getTimestamp() );
	}

	public function test_srfm_save_email_summary_settings_disable_cancels_delivery() {
		$this->save( true, 'someone@example.com', 'Monday' );
		$this->save( false, 'someone@example.com', 'Monday' );

		$this->assertCount( 0, $this->pending_actions() );
	}

	public function test_send_scheduled_summary_uses_the_stored_recipient_not_the_queued_args() {
		$this->seed_recent_entry();
		$this->save( true, 'new-recipient@example.com', 'Friday' );

		// An action queued before the change still carries the previous recipient in its args;
		// Action Scheduler fires it as do_action_ref_array( hook, array_values( args ) ).
		Email_Summary::get_instance();
		do_action_ref_array(
			self::HOOK,
			[ [ 'srfm_email_sent_to' => 'old-recipient@example.com' ] ]
		);

		$this->assertSame( [ [ 'new-recipient@example.com' ] ], $this->sent_to );
	}

	public function test_send_scheduled_summary_sends_nothing_when_disabled() {
		$this->seed_recent_entry();
		update_option(
			'srfm_email_summary_settings_options',
			[
				'srfm_email_summary'   => false,
				'srfm_email_sent_to'   => 'someone@example.com',
				'srfm_schedule_report' => 'Monday',
			]
		);

		Email_Summary::get_instance()->send_scheduled_summary(
			[ 'srfm_email_summary' => true, 'srfm_email_sent_to' => 'old-recipient@example.com' ]
		);
		Email_Summary::get_instance()->send_scheduled_summary();

		$this->assertSame( [], $this->sent_to );
	}

	public function test_send_scheduled_summary_is_the_weekly_hook_callback() {
		$this->assertNotFalse( has_action( self::HOOK, [ Email_Summary::get_instance(), 'send_scheduled_summary' ] ) );
		$this->assertFalse( has_action( self::HOOK, [ Email_Summary::get_instance(), 'send_entries_to_admin' ] ) );
	}

	public function test_send_test_email_still_goes_to_the_requested_address() {
		$this->seed_recent_entry();
		$this->save( true, 'stored@example.com', 'Monday' );

		$request = new WP_REST_Request( 'POST', '/sureforms/v1/send-test-email-summary' );
		$request->set_body( wp_json_encode( [ 'srfm_email_sent_to' => 'tester@example.com' ] ) );
		Email_Summary::get_instance()->send_test_email( $request );

		$this->assertSame( [ [ 'tester@example.com' ] ], $this->sent_to );
	}

	public function test_get_promo_banners_returns_array() {
		$result = Email_Summary::get_promo_banners();
		$this->assertIsArray( $result );
		$this->assertNotEmpty( $result );
		$this->assertArrayHasKey( 'ottokit', $result );
		$this->assertArrayHasKey( 'surerank', $result );
		$this->assertArrayHasKey( 'suremail', $result );
		$this->assertArrayHasKey( 'surecart', $result );
		$this->assertArrayHasKey( 'suredash', $result );

		foreach ( $result as $key => $banner ) {
			$this->assertArrayHasKey( 'logo', $banner );
			$this->assertArrayHasKey( 'title', $banner );
			$this->assertArrayHasKey( 'description', $banner );
			$this->assertArrayHasKey( 'link', $banner );
			$this->assertArrayHasKey( 'link_text', $banner );
			$this->assertArrayHasKey( 'plugin_path', $banner );
		}
	}

	public function test_get_total_entries_for_week_with_empty_data() {
		$result = Email_Summary::get_total_entries_for_week( [] );
		$this->assertIsString( $result );
		$this->assertStringContainsString( '<html', $result );
		$this->assertStringContainsString( 'Weekly Summary', $result );
	}

	public function test_send_entries_to_admin_mails_the_recipients_it_is_given() {
		$this->seed_recent_entry();

		Email_Summary::send_entries_to_admin( [ 'srfm_email_sent_to' => 'first@example.com,second@example.com' ] );

		$this->assertSame( [ [ 'first@example.com', 'second@example.com' ] ], $this->sent_to );
	}

	public function test_schedule_weekly_entries_email_queues_the_action_without_settings() {
		update_option(
			'srfm_email_summary_settings_options',
			[
				'srfm_email_summary'   => true,
				'srfm_email_sent_to'   => 'stored@example.com',
				'srfm_schedule_report' => 'Friday',
			]
		);

		Email_Summary::schedule_weekly_entries_email();

		$actions = $this->pending_actions();
		$this->assertCount( 1, $actions );
		$this->assertSame( [], $actions[0]->get_args() );
		$this->assertSame( 'Friday', gmdate( 'l', $actions[0]->get_schedule()->get_date()->getTimestamp() ) );
	}
}
