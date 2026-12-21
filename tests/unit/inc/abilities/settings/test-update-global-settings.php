<?php
/**
 * Tests for Update_Global_Settings ability.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Abilities\Settings\Update_Global_Settings;

/**
 * Test_Update_Global_Settings class.
 */
class Test_Update_Global_Settings extends TestCase {

	/**
	 * Ability instance.
	 *
	 * @var Update_Global_Settings
	 */
	protected $ability;

	/**
	 * Set up test fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->ability = new Update_Global_Settings();
	}

	/**
	 * Test constructor sets correct properties.
	 */
	public function test_constructor() {
		$this->assertEquals( 'sureforms/update-global-settings', $this->ability->get_id() );
	}

	/**
	 * Test annotations indicate write, destructive, and idempotent.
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
	 * Test input schema requires category and settings.
	 */
	public function test_get_input_schema() {
		$schema = $this->ability->get_input_schema();
		$this->assertArrayHasKey( 'category', $schema['properties'] );
		$this->assertArrayHasKey( 'settings', $schema['properties'] );
		$this->assertContains( 'category', $schema['required'] );
		$this->assertContains( 'settings', $schema['required'] );
		$this->assertFalse( $schema['additionalProperties'] );
	}

	/**
	 * Test output schema has expected keys.
	 */
	public function test_get_output_schema() {
		$schema = $this->ability->get_output_schema();
		$this->assertArrayHasKey( 'saved', $schema['properties'] );
		$this->assertArrayHasKey( 'category', $schema['properties'] );
	}

	/**
	 * Test that gated property is set to srfm_abilities_api_edit.
	 */
	public function test_gated_property() {
		$reflection = new \ReflectionProperty( $this->ability, 'gated' );
		$reflection->setAccessible( true );
		$this->assertEquals( 'srfm_abilities_api_edit', $reflection->getValue( $this->ability ) );
	}

	/**
	 * Test execute with missing category returns WP_Error.
	 */
	public function test_execute_missing_category() {
		$result = $this->ability->execute(
			[
				'settings' => [ 'srfm_ip_log' => true ],
			]
		);
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Test execute with missing settings returns WP_Error.
	 */
	public function test_execute_missing_settings() {
		$result = $this->ability->execute(
			[
				'category' => 'general',
			]
		);
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Test execute with invalid category returns WP_Error.
	 */
	public function test_execute_invalid_category() {
		$result = $this->ability->execute(
			[
				'category' => 'nonexistent',
				'settings' => [ 'key' => 'value' ],
			]
		);
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * The security category accepts the reCAPTCHA v3 threshold and stores it clamped.
	 */
	public function test_execute_security_saves_v3_score_threshold() {
		$result = $this->ability->execute(
			[
				'category' => 'security',
				'settings' => [ 'srfm_v3_score_threshold' => '3' ],
			]
		);
		$saved = get_option( 'srfm_security_settings_options' );
		delete_option( 'srfm_security_settings_options' );

		$this->assertIsArray( $result );
		$this->assertTrue( $result['saved'] );
		$this->assertSame( 1.0, $saved['srfm_v3_score_threshold'] );
	}

	/**
	 * The ability describes itself for AI tool search.
	 */
	public function test_get_examples() {
		$ability  = new \SRFM\Inc\Abilities\Settings\Update_Global_Settings();
		$examples = $ability->get_examples();

		$this->assertGreaterThanOrEqual( 3, count( $examples ) );
		$this->assertContainsOnly( 'string', $examples );
		$this->assertSame( 'write', $ability->get_tool_type() );
		$this->assertSame( 'settings', $ability->get_resource() );
	}

	/**
	 * A security update keeps every stored key the caller did not send, and still
	 * writes the keys it did send, including an explicit empty value.
	 */
	public function test_execute_security_partial_update_keeps_unsent_keys() {
		update_option(
			'srfm_security_settings_options',
			[
				'srfm_v3_site_key'       => 'site-key',
				'srfm_v3_secret_key'     => 'secret-key',
				'srfm_hcaptcha_site_key' => 'h-site-key',
				'srfm_honeypot'          => true,
				'srfm_v3_score_threshold' => 0.3,
			]
		);

		$result = $this->ability->execute(
			[
				'category' => 'security',
				'settings' => [
					'srfm_v3_score_threshold' => 0.7,
					'srfm_hcaptcha_site_key'  => '',
				],
			]
		);
		$saved = get_option( 'srfm_security_settings_options' );
		delete_option( 'srfm_security_settings_options' );

		$this->assertIsArray( $result );
		$this->assertTrue( $result['saved'] );
		$this->assertSame( 0.7, $saved['srfm_v3_score_threshold'] );
		$this->assertSame( 'site-key', $saved['srfm_v3_site_key'] );
		$this->assertSame( 'secret-key', $saved['srfm_v3_secret_key'] );
		$this->assertTrue( $saved['srfm_honeypot'] );
		$this->assertSame( '', $saved['srfm_hcaptcha_site_key'] );
	}

	/**
	 * A partial update keeps the settings the caller did not send.
	 *
	 * @dataProvider partial_update_provider
	 *
	 * @param string              $category Settings category.
	 * @param string              $option   Option the category is stored in.
	 * @param array<string,mixed> $stored   Stored settings.
	 * @param array<string,mixed> $change   Settings the caller sends.
	 */
	public function test_execute_partial_update_keeps_unsent_keys( $category, $option, $stored, $change ) {
		update_option( $option, $stored );

		$this->ability->execute(
			[
				'category' => $category,
				'settings' => $change,
			]
		);

		$this->assertEquals( array_merge( $stored, $change ), get_option( $option ) );
		delete_option( $option );
	}

	/**
	 * Partial updates by category.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public function partial_update_provider() {
		return [
			'general'             => [
				'general',
				'srfm_general_settings_options',
				[
					'srfm_ip_log'              => true,
					'srfm_form_analytics'      => true,
					'srfm_admin_notification'  => false,
					'srfm_form_views_tracking' => true,
					'srfm_enable_logs'         => false,
				],
				[ 'srfm_form_views_tracking' => false ],
			],
			'validation messages' => [
				'validation-messages',
				'srfm_default_dynamic_block_option',
				[
					'srfm_valid_url'   => 'Bad link',
					'srfm_valid_email' => 'Bad email',
				],
				[ 'srfm_valid_url' => 'Check the link' ],
			],
			'email summary'       => [
				'email-summary',
				'srfm_email_summary_settings_options',
				[
					'srfm_email_summary'   => false,
					'srfm_email_sent_to'   => 'reports@example.com',
					'srfm_schedule_report' => 'Friday',
				],
				[ 'srfm_schedule_report' => 'Tuesday' ],
			],
		];
	}

	/**
	 * A general settings update that does not mention usage tracking leaves it on.
	 */
	public function test_execute_general_update_keeps_usage_tracking() {
		update_option( 'sureforms_usage_optin', 'yes' );

		$this->ability->execute(
			[
				'category' => 'general',
				'settings' => [ 'srfm_ip_log' => true ],
			]
		);

		$this->assertSame( 'yes', get_option( 'sureforms_usage_optin' ) );
		delete_option( 'sureforms_usage_optin' );
		delete_option( 'srfm_general_settings_options' );
	}
}
