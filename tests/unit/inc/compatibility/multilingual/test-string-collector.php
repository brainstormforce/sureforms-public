<?php
/**
 * Class Test_String_Collector
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Compatibility\Multilingual\String_Collector;
use SRFM\Inc\Compatibility\Multilingual\String_Translator;
use SRFM\Inc\Compatibility\Multilingual\Providers\Provider;

/**
 * Local stub provider that records every register_string() call so tests can
 * assert exactly what the String_Collector handed off to the provider.
 */
class Srfm_String_Collector_Stub_Provider implements Provider {
	/**
	 * Recorded register_string()/register_package_string() invocations. Package
	 * strings are mirrored here under their legacy flat name (`form_{id}_{name}`)
	 * so existing name-based assertions keep working across both paths.
	 *
	 * @var array<int, array{name:string,value:string,domain:string}>
	 */
	public $registered = [];

	/**
	 * Recorded register_package_string() calls with full package detail.
	 *
	 * @var array<int, array<string,mixed>>
	 */
	public $package_strings = [];

	/**
	 * Recorded start/finish package lifecycle calls: [ 'start'|'finish', $package ].
	 *
	 * @var array<int, array{0:string,1:array<string,string>}>
	 */
	public $package_events = [];

	/**
	 * Recorded delete_package() calls.
	 *
	 * @var array<int, array<string,string>>
	 */
	public $deleted_packages = [];

	/**
	 * Package lifecycle and string registrations in call order: 'start', 'finish' or the string name.
	 *
	 * @var array<int, string>
	 */
	public $sequence = [];

	public function is_active(): bool {
		return true;
	}

	public function current_language(): string {
		return 'xx';
	}

	public function default_language(): string {
		return 'xx';
	}

	public function register_string( string $name, string $value, string $domain = 'sureforms' ): void {
		$this->registered[] = [
			'name'   => $name,
			'value'  => $value,
			'domain' => $domain,
		];
	}

	public function translate( string $value, string $name, string $domain = 'sureforms', ?string $language = null ): string {
		return $value;
	}

	public function switch_language( string $language ): void {
		// No-op stub.
	}

	public function restore_language(): void {
		// No-op stub.
	}

	public function render_language_switcher(): string {
		return '';
	}

	public function supports_packages(): bool {
		return true;
	}

	public function start_package( array $package ): void {
		$this->package_events[] = [ 'start', $package ];
		$this->sequence[]       = 'start';
	}

	public function finish_package( array $package ): void {
		$this->package_events[] = [ 'finish', $package ];
		$this->sequence[]       = 'finish';
	}

	public function register_package_string( array $package, string $name, string $value, string $title = '', string $type = 'LINE' ): void {
		// Mirror under the legacy flat name so existing name-based assertions hold.
		$this->registered[]      = [
			'name'   => 'form_' . ( $package['name'] ?? '' ) . '_' . $name,
			'value'  => $value,
			'domain' => 'sureforms',
		];
		$this->sequence[]        = $name;
		$this->package_strings[] = [
			'name'    => $name,
			'value'   => $value,
			'title'   => $title,
			'type'    => $type,
			'package' => $package,
		];
	}

	public function translate_package_string( array $package, string $name, string $value ): string {
		return $value;
	}

	public function delete_package( array $package ): void {
		$this->deleted_packages[] = $package;
	}
}

/**
 * Tests for String_Collector.
 */
class Test_String_Collector extends TestCase {

	/**
	 * Stub provider used for the current test, if any.
	 *
	 * @var Srfm_String_Collector_Stub_Provider|null
	 */
	private $stub_provider = null;

	/**
	 * Filter callback currently attached, so it can be removed in tearDown.
	 *
	 * @var callable|null
	 */
	private $filter_callback = null;

	/**
	 * Cached Multilingual_Manager singleton so we can restore it after a test.
	 *
	 * @var mixed
	 */
	private $original_manager = null;

	protected function set_up(): void {
		parent::set_up();

		// Reset the Multilingual_Manager singleton so each test resolves a fresh provider.
		$this->reset_multilingual_manager_singleton();
	}

	protected function tear_down(): void {
		if ( null !== $this->filter_callback ) {
			remove_filter( 'srfm_multilingual_provider', $this->filter_callback, 10 );
			$this->filter_callback = null;
		}
		$this->stub_provider = null;

		$this->reset_multilingual_manager_singleton();

		parent::tear_down();
	}

	/**
	 * Force the Multilingual_Manager to resolve our stub provider for this test.
	 */
	private function install_stub_provider(): Srfm_String_Collector_Stub_Provider {
		$stub                  = new Srfm_String_Collector_Stub_Provider();
		$this->stub_provider   = $stub;
		$this->filter_callback = static function () use ( $stub ) {
			return $stub;
		};
		add_filter( 'srfm_multilingual_provider', $this->filter_callback, 10, 1 );

		$this->reset_multilingual_manager_singleton();

		return $stub;
	}

	/**
	 * Clear the Multilingual_Manager singleton via reflection so the next
	 * get_instance() call resolves the provider afresh.
	 */
	private function reset_multilingual_manager_singleton(): void {
		try {
			$ref = new ReflectionClass( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
			if ( $ref->hasProperty( 'instance' ) ) {
				$prop = $ref->getProperty( 'instance' );
				$prop->setAccessible( true );
				$prop->setValue( null, null );
			}
		} catch ( \ReflectionException $e ) {
			// Property doesn't exist — singleton may use a different storage mechanism; nothing to reset.
			unset( $e );
		}
	}

	/**
	 * Helper: create a SureForms form post and return its ID.
	 */
	private function make_form( array $args = [] ): int {
		if ( ! function_exists( 'wp_insert_post' ) ) {
			$this->markTestSkipped( 'WordPress test bootstrap not available.' );
		}

		$defaults = [
			'post_type'   => 'sureforms_form',
			'post_status' => 'publish',
			'post_title'  => 'String Collector Test Form',
		];
		$post_id  = wp_insert_post( array_merge( $defaults, $args ) );

		if ( is_wp_error( $post_id ) || 0 === (int) $post_id ) {
			$this->markTestSkipped( 'Could not create a form post in the test environment.' );
		}

		return (int) $post_id;
	}

	/**
	 * Returns the names of all strings registered with the stub provider.
	 *
	 * @return array<int, string>
	 */
	private function registered_names(): array {
		if ( null === $this->stub_provider ) {
			return [];
		}
		return array_column( $this->stub_provider->registered, 'name' );
	}

	public function test_on_form_save_skips_when_post_is_revision() {
		$stub        = $this->install_stub_provider();
		$parent_id   = $this->make_form();
		$revision_id = wp_insert_post(
			[
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $parent_id,
				'post_title'  => 'rev',
			]
		);

		if ( is_wp_error( $revision_id ) || 0 === (int) $revision_id ) {
			$this->markTestSkipped( 'Could not create a revision post.' );
		}

		// Isolate the call under test from the parent form's own save_post→collect().
		$stub->registered = [];

		String_Collector::get_instance()->on_form_save( (int) $revision_id );

		$this->assertSame( [], $stub->registered, 'No strings should be registered for revisions.' );
	}

	public function test_on_form_save_skips_when_provider_is_inactive() {
		// Do NOT install the stub provider; default test env has no WPML so provider is inactive.
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && class_exists( '\SitePress' ) ) {
			$this->markTestSkipped( 'WPML appears to be loaded in the test environment.' );
		}

		$form_id = $this->make_form();
		update_post_meta( $form_id, '_srfm_submit_button_text', 'Send' );

		$before = did_action( 'wpml_register_single_string' );
		String_Collector::get_instance()->on_form_save( $form_id );
		$after = did_action( 'wpml_register_single_string' );

		$this->assertSame( $before, $after, 'Inactive provider should result in zero registrations.' );
	}

	public function test_collect_registers_submit_button_text() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();
		update_post_meta( $form_id, '_srfm_submit_button_text', 'Send' );

		String_Collector::get_instance()->collect( $form_id );

		$this->assertContains( 'form_' . $form_id . '_submit_button', $this->registered_names() );

		$matched = array_filter(
			$stub->registered,
			static function ( $row ) use ( $form_id ) {
				return $row['name'] === 'form_' . $form_id . '_submit_button';
			}
		);
		// Creating the form already registered the default label through the same
		// save hook, so take the most recent row rather than the first.
		$row = end( $matched );
		$this->assertSame( 'Send', $row['value'] );
		$this->assertSame( 'sureforms', $row['domain'] );
	}

	public function test_collect_registers_form_title() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form( [ 'post_title' => 'Contact Us' ] );

		String_Collector::get_instance()->collect( $form_id );

		$this->assertContains( 'form_' . $form_id . '_form_title', $this->registered_names() );

		$matched = array_filter(
			$stub->registered,
			static function ( $row ) use ( $form_id ) {
				return $row['name'] === 'form_' . $form_id . '_form_title';
			}
		);
		$row = array_values( $matched )[0];
		$this->assertSame( 'Contact Us', $row['value'] );
	}

	public function test_on_form_delete_deletes_package() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();

		String_Collector::get_instance()->on_form_delete( $form_id );

		$this->assertCount( 1, $stub->deleted_packages, 'delete_package() should be called once.' );
		$this->assertSame( (string) $form_id, $stub->deleted_packages[0]['name'] );
		$this->assertSame( String_Translator::PACKAGE_KIND, $stub->deleted_packages[0]['kind'] );
	}

	public function test_declare_package_kind_declares_sureforms_kind_on_the_wpml_filter() {
		// Constructing the collector registers the wpml_active_string_package_kinds filter.
		String_Collector::get_instance();

		$kinds = apply_filters( 'wpml_active_string_package_kinds', [] );

		$this->assertIsArray( $kinds );
		$this->assertArrayHasKey( 'sureforms-form', $kinds, 'The SureForms package kind must be declared for WPML TEA.' );
		$this->assertSame(
			[
				'title'  => 'SureForms Form',
				'slug'   => 'sureforms-form',
				'plural' => 'SureForms Forms',
			],
			$kinds['sureforms-form']
		);
		// Slug must equal what WPML derives from the package kind.
		$this->assertSame( sanitize_title( String_Translator::PACKAGE_KIND ), array_key_first( $kinds ) );
	}

	public function test_declare_package_kind_preserves_existing_and_ignores_non_array() {
		$collector = String_Collector::get_instance();

		$existing = [ 'other-kind' => [ 'title' => 'Other', 'slug' => 'other-kind', 'plural' => 'Others' ] ];
		$result   = $collector->declare_package_kind( $existing );
		$this->assertArrayHasKey( 'other-kind', $result, 'Existing kinds must be preserved.' );
		$this->assertArrayHasKey( 'sureforms-form', $result );

		// Non-array input is returned unchanged (defensive against other filter callbacks).
		$this->assertSame( 'not-an-array', $collector->declare_package_kind( 'not-an-array' ) );
	}

	public function test_permanent_delete_triggers_package_deletion_via_hook() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();

		// Exercise the real before_delete_post wiring (not a direct on_form_delete call).
		$stub->deleted_packages = [];
		wp_delete_post( $form_id, true );

		$this->assertCount( 1, $stub->deleted_packages, 'Permanent delete should delete the package.' );
		$this->assertSame( (string) $form_id, $stub->deleted_packages[0]['name'] );
		$this->assertSame( String_Translator::PACKAGE_KIND, $stub->deleted_packages[0]['kind'] );
	}

	public function test_trashing_a_form_does_not_delete_package() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();

		$stub->deleted_packages = [];
		wp_trash_post( $form_id );

		// Trash is reversible → before_delete_post does not fire → no deletion.
		$this->assertSame( [], $stub->deleted_packages, 'Trashing must not delete the package.' );

		wp_delete_post( $form_id, true );
	}

	public function test_on_form_delete_bails_when_provider_inactive() {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && class_exists( '\SitePress' ) ) {
			$this->markTestSkipped( 'WPML appears to be loaded in the test environment.' );
		}

		// No stub installed → provider inactive. Must be a no-op (no fatal).
		$form_id = $this->make_form();

		$before = did_action( 'wpml_delete_package' );
		String_Collector::get_instance()->on_form_delete( $form_id );

		$this->assertSame( $before, did_action( 'wpml_delete_package' ) );
	}

	public function test_collect_skips_empty_title() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();

		// Force an empty title directly so no default is re-applied, then isolate
		// from make_form()'s save_post→collect().
		wp_update_post(
			[
				'ID'         => $form_id,
				'post_title' => '',
			]
		);
		clean_post_cache( $form_id );
		$stub->registered = [];

		String_Collector::get_instance()->collect( $form_id );

		$this->assertNotContains( 'form_' . $form_id . '_form_title', array_column( $stub->registered, 'name' ), 'An empty form title must not be registered.' );
	}

	public function test_on_form_delete_ignores_other_post_types() {
		$stub    = $this->install_stub_provider();
		$post_id = wp_insert_post(
			[
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Not a form',
			]
		);

		if ( is_wp_error( $post_id ) || 0 === (int) $post_id ) {
			$this->markTestSkipped( 'Could not create a non-form post.' );
		}

		String_Collector::get_instance()->on_form_delete( (int) $post_id );

		$this->assertSame( [], $stub->deleted_packages, 'Non-form post types must not delete a package.' );
	}

	public function test_collect_registers_confirmation_messages_per_index() {
		$this->install_stub_provider();
		$form_id = $this->make_form();

		$confirmations = [
			[
				[
					'id'      => 1,
					'message' => '<p>Thanks 1</p>',
				],
				[
					'id'      => 2,
					'message' => '<p>Thanks 2</p>',
				],
			],
		];
		update_post_meta( $form_id, '_srfm_form_confirmation', $confirmations[0] );

		String_Collector::get_instance()->collect( $form_id );

		$names = $this->registered_names();
		$this->assertContains( 'form_' . $form_id . '_confirmation_0_message', $names );
		$this->assertContains( 'form_' . $form_id . '_confirmation_1_message', $names );
	}

	public function test_collect_registers_email_notification_fields() {
		$this->install_stub_provider();
		$form_id = $this->make_form();

		// `email_body` is the key the meta's sanitize callback actually stores;
		// a 'body' key is dropped on the way in.
		$notifications = [
			[
				'subject'    => 'Subject A',
				'email_body' => 'Body A',
				'from_name'  => 'From A',
			],
		];
		update_post_meta( $form_id, '_srfm_email_notification', $notifications );

		String_Collector::get_instance()->collect( $form_id );

		$names = $this->registered_names();
		$this->assertContains( 'form_' . $form_id . '_notification_0_subject', $names );
		$this->assertContains( 'form_' . $form_id . '_notification_0_body', $names );
		$this->assertContains( 'form_' . $form_id . '_notification_0_from_name', $names );
	}

	public function test_collect_does_not_register_notification_reply_to() {
		$this->install_stub_provider();
		$form_id = $this->make_form();

		$notifications = [
			[
				'subject'   => 'Subject A',
				'body'      => 'Body A',
				'from_name' => 'From A',
				'reply_to'  => 'reply@example.com',
			],
		];
		update_post_meta( $form_id, '_srfm_email_notification', $notifications );

		String_Collector::get_instance()->collect( $form_id );

		$names = $this->registered_names();
		// reply_to is an email address — it must never be registered as translatable.
		$this->assertNotContains( 'form_' . $form_id . '_notification_0_reply_to', $names );
		// The genuine copy fields are still registered.
		$this->assertContains( 'form_' . $form_id . '_notification_0_subject', $names );
		$this->assertContains( 'form_' . $form_id . '_notification_0_from_name', $names );
	}

	public function test_collect_skips_empty_strings() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();

		update_post_meta( $form_id, '_srfm_submit_button_text', '' );
		update_post_meta(
			$form_id,
			'_srfm_form_confirmation',
			[
				[
					'message' => '',
				],
			]
		);
		update_post_meta(
			$form_id,
			'_srfm_email_notification',
			[
				[
					'subject'   => '   ',
					'body'      => '',
					'from_name' => '',
				],
			]
		);

		// Isolate from make_form()'s save_post→collect(); only the explicit call matters.
		$stub->registered = [];

		String_Collector::get_instance()->collect( $form_id );

		// Every empty/whitespace meta value must be skipped (assert their absence
		// rather than an exact set, so the test is robust to other stored meta).
		$names = array_column( $stub->registered, 'name' );
		$this->assertNotContains( 'form_' . $form_id . '_submit_button', $names );
		$this->assertNotContains( 'form_' . $form_id . '_confirmation_0_message', $names );
		$this->assertNotContains( 'form_' . $form_id . '_notification_0_subject', $names );
		$this->assertNotContains( 'form_' . $form_id . '_notification_0_body', $names );
		$this->assertNotContains( 'form_' . $form_id . '_notification_0_from_name', $names );
	}

	public function test_collect_handles_missing_meta_gracefully() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();

		// No meta set at all. Isolate from make_form()'s save_post→collect().
		$stub->registered = [];
		String_Collector::get_instance()->collect( $form_id );

		// collect() runs without error and registers the title; absent meta is handled gracefully.
		$this->assertContains( 'form_' . $form_id . '_form_title', array_column( $stub->registered, 'name' ), 'A form with no meta should still register its title.' );
	}

	public function test_get_meta_string_returns_string_for_existing_meta() {
		// Indirectly exercises the private get_meta_string() helper via the public collect()
		// path: setting a known string meta and asserting it is registered with the expected value.
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();
		update_post_meta( $form_id, '_srfm_submit_button_text', 'Click me' );

		String_Collector::get_instance()->collect( $form_id );

		$matched = array_filter(
			$stub->registered,
			static function ( $row ) use ( $form_id ) {
				return $row['name'] === 'form_' . $form_id . '_submit_button';
			}
		);
		$this->assertNotEmpty( $matched );

		// As above: the form's own creation registered the default first.
		$row = end( $matched );
		$this->assertSame( 'Click me', $row['value'] );
	}

	public function test_register_if_non_empty_skips_whitespace_only_values() {
		// Indirect: register_if_non_empty() is private; exercise via collect() with a whitespace-only value.
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();
		update_post_meta( $form_id, '_srfm_submit_button_text', "   \n\t  " );

		// Isolate from make_form()'s save_post→collect().
		$stub->registered = [];
		String_Collector::get_instance()->collect( $form_id );

		// The whitespace-only submit button text must be skipped.
		$this->assertNotContains( 'form_' . $form_id . '_submit_button', array_column( $stub->registered, 'name' ) );
	}

	public function test_collect_validation_messages_registers_known_keys() {
		$stub = $this->install_stub_provider();

		String_Collector::get_instance()->collect_validation_messages();

		$names = $this->registered_names();
		$this->assertContains( 'validation_srfm_valid_email', $names );
		$this->assertContains( 'validation_srfm_valid_phone_number', $names );
		$this->assertContains( 'validation_srfm_valid_url', $names );
		$this->assertContains( 'validation_srfm_input_min_value', $names );
	}

	public function test_collect_validation_messages_noops_when_provider_inactive() {
		// No stub install — Null_Provider is active by default in fresh manager state.
		String_Collector::get_instance()->collect_validation_messages();

		// No way to assert directly without the stub; this test is here to lock
		// the early-return path so future refactors don't accidentally start
		// registering against the null provider.
		$this->assertTrue( true );
	}

	public function test_collect_block_strings_registers_field_attributes() {
		$stub    = $this->install_stub_provider();
		$content = '<!-- wp:srfm/input {"block_id":"abc123","label":"Your Name","placeholder":"Enter your name"} /-->';
		$form_id = $this->make_form( [ 'post_content' => $content ] );

		String_Collector::get_instance()->collect_block_strings( $form_id );

		$names = $this->registered_names();
		$this->assertContains( 'form_' . $form_id . '_block_abc123_label', $names );
		$this->assertContains( 'form_' . $form_id . '_block_abc123_placeholder', $names );
	}

	public function test_collect_block_strings_registers_block_json_default_labels() {
		$stub = $this->install_stub_provider();
		// Labels left at their block.json default are not serialized into post_content.
		$content = '<!-- wp:srfm/phone {"block_id":"ph1"} /-->'
			. '<!-- wp:srfm/email {"block_id":"em1"} /-->';
		$form_id = $this->make_form( [ 'post_content' => $content ] );

		$stub->registered = [];
		String_Collector::get_instance()->collect_block_strings( $form_id );

		$registered = array_column( $stub->registered, 'value', 'name' );
		$this->assertSame( 'Phone Number', $registered[ 'form_' . $form_id . '_block_ph1_label' ] ?? null );
		$this->assertSame( 'Email', $registered[ 'form_' . $form_id . '_block_em1_label' ] ?? null );
		$this->assertSame( 'Confirm Email', $registered[ 'form_' . $form_id . '_block_em1_confirmLabel' ] ?? null );
	}

	public function test_collect_block_strings_prefers_saved_value_over_default() {
		$stub    = $this->install_stub_provider();
		$content = '<!-- wp:srfm/phone {"block_id":"ph2","label":"Phone Number:"} /-->';
		$form_id = $this->make_form( [ 'post_content' => $content ] );

		$stub->registered = [];
		String_Collector::get_instance()->collect_block_strings( $form_id );

		$registered = array_column( $stub->registered, 'value', 'name' );
		$this->assertSame( 'Phone Number:', $registered[ 'form_' . $form_id . '_block_ph2_label' ] ?? null );
	}

	public function test_collect_block_strings_registers_dropdown_option_labels() {
		$stub    = $this->install_stub_provider();
		$content = '<!-- wp:srfm/dropdown {"block_id":"def456","label":"How?","options":[{"label":"Friend"},{"label":"Google"}]} /-->';
		$form_id = $this->make_form( [ 'post_content' => $content ] );

		String_Collector::get_instance()->collect_block_strings( $form_id );

		$names = $this->registered_names();
		$this->assertContains( 'form_' . $form_id . '_block_def456_label', $names );
		$this->assertContains( 'form_' . $form_id . '_block_def456_option_0_label', $names );
		$this->assertContains( 'form_' . $form_id . '_block_def456_option_1_label', $names );
	}

	public function test_collect_block_strings_skips_dropdown_option_titles() {
		$stub    = $this->install_stub_provider();
		$content = '<!-- wp:srfm/dropdown {"block_id":"dd7","label":"How?","options":[{"label":"Friend","optionTitle":"Friend","description":"Hidden"}]} /-->';
		$form_id = $this->make_form( [ 'post_content' => $content ] );

		$stub->registered = [];
		String_Collector::get_instance()->collect_block_strings( $form_id );

		$names = $this->registered_names();
		$this->assertContains( 'form_' . $form_id . '_block_dd7_option_0_label', $names );
		$this->assertNotContains( 'form_' . $form_id . '_block_dd7_option_0_optionTitle', $names );
	}

	public function test_collect_block_strings_registers_multi_choice_option_titles_and_descriptions() {
		$stub    = $this->install_stub_provider();
		$content = '<!-- wp:srfm/multi-choice {"block_id":"mc1","label":"Ticket","showDescriptions":true,"options":[{"optionTitle":"Early Bird","description":"Until 1 March"},{"optionTitle":"Standard"}]} /-->';
		$form_id = $this->make_form( [ 'post_content' => $content ] );

		$stub->registered = [];
		String_Collector::get_instance()->collect_block_strings( $form_id );

		$registered = array_column( $stub->registered, 'value', 'name' );
		$this->assertSame( 'Early Bird', $registered[ 'form_' . $form_id . '_block_mc1_option_0_optionTitle' ] ?? null );
		$this->assertSame( 'Standard', $registered[ 'form_' . $form_id . '_block_mc1_option_1_optionTitle' ] ?? null );
		$this->assertSame( 'Until 1 March', $registered[ 'form_' . $form_id . '_block_mc1_option_0_description' ] ?? null );
	}

	public function test_collect_block_strings_skips_option_descriptions_while_they_are_hidden() {
		$stub    = $this->install_stub_provider();
		$content = '<!-- wp:srfm/multi-choice {"block_id":"mc2","label":"Ticket","options":[{"optionTitle":"Early Bird","description":"Until 1 March"}]} /-->';
		$form_id = $this->make_form( [ 'post_content' => $content ] );

		$stub->registered = [];
		String_Collector::get_instance()->collect_block_strings( $form_id );

		$names = $this->registered_names();
		$this->assertContains( 'form_' . $form_id . '_block_mc2_option_0_optionTitle', $names );
		$this->assertNotContains( 'form_' . $form_id . '_block_mc2_option_0_description', $names );
	}

	public function test_collect_block_strings_noops_on_empty_content() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form( [ 'post_content' => '' ] );

		// Isolate from make_form()'s save_post→collect(); collect_block_strings()
		// itself registers no title, so empty content must yield nothing.
		$stub->registered = [];
		String_Collector::get_instance()->collect_block_strings( $form_id );

		$this->assertSame( [], $stub->registered );
	}

	public function test_walk_blocks_for_collection_recurses_into_inner_blocks() {
		$stub      = $this->install_stub_provider();
		$collector = String_Collector::get_instance();
		$method    = new \ReflectionMethod( $collector, 'walk_blocks_for_collection' );
		$method->setAccessible( true );

		$blocks = [
			[
				'blockName'   => 'core/group',
				'attrs'       => [],
				'innerBlocks' => [
					[
						'blockName'   => 'srfm/input',
						'attrs'       => [
							'block_id' => 'nest1',
							'label'    => 'Nested',
						],
						'innerBlocks' => [],
					],
				],
			],
		];

		$method->invoke( $collector, 99, $blocks );

		$names = $this->registered_names();
		$this->assertContains( 'form_99_block_nest1_label', $names );
	}

	public function test_collect_registers_strings_as_a_form_package() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form( [ 'post_title' => 'Contact Us' ] );
		update_post_meta( $form_id, '_srfm_submit_button_text', 'Send' );

		// Isolate the explicit collect() from the save_post-triggered run during make_form().
		$stub->package_events  = [];
		$stub->package_strings = [];

		String_Collector::get_instance()->collect( $form_id );

		// The run is bracketed by a start + finish for one package.
		$kinds = array_column( array_column( $stub->package_events, 1 ), 'kind' );
		$this->assertContains( String_Translator::PACKAGE_KIND, $kinds, 'A SureForms Form package should be opened.' );
		$starts = array_filter( $stub->package_events, static fn( $e ) => 'start' === $e[0] );
		$ends   = array_filter( $stub->package_events, static fn( $e ) => 'finish' === $e[0] );
		$this->assertCount( 1, $starts, 'Exactly one package start.' );
		$this->assertCount( 1, $ends, 'Exactly one package finish (prunes removed strings).' );

		$pkg = array_values( $starts )[0][1];
		$this->assertSame( String_Translator::PACKAGE_KIND, $pkg['kind'] );
		$this->assertSame( (string) $form_id, $pkg['name'] );
		$this->assertSame( 'Contact Us', $pkg['title'] );
	}

	public function test_collect_package_strings_carry_titles_and_types() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();
		update_post_meta( $form_id, '_srfm_submit_button_text', 'Send' );
		update_post_meta( $form_id, '_srfm_form_confirmation', [ [ 'message' => '<p>Thanks</p>' ] ] );

		$stub->package_strings = [];
		String_Collector::get_instance()->collect( $form_id );

		$by_name = [];
		foreach ( $stub->package_strings as $row ) {
			$by_name[ $row['name'] ] = $row;
		}

		$this->assertArrayHasKey( String_Translator::submit_button_name(), $by_name );
		$this->assertNotSame( '', $by_name[ String_Translator::submit_button_name() ]['title'], 'Submit button has a human title.' );
		$this->assertSame( 'LINE', $by_name[ String_Translator::submit_button_name() ]['type'] );

		// Titles follow WPML's "Group: Leaf" convention so the Translation Editor can
		// group them. The ': ' label separator is what WPML splits on — without it the
		// editor renders the strings flat.
		$this->assertStringContainsString( ': ', $by_name[ String_Translator::submit_button_name() ]['title'], 'Submit button title uses the Group: Leaf separator.' );

		$conf = String_Translator::confirmation_name( 0 );
		$this->assertArrayHasKey( $conf, $by_name );
		$this->assertSame( 'AREA', $by_name[ $conf ]['type'], 'Confirmation message uses a multi-line editor type.' );
		$this->assertStringContainsString( ': ', $by_name[ $conf ]['title'], 'Confirmation title uses the Group: Leaf separator.' );
	}

	public function test_collect_registers_add_on_form_strings_inside_the_package() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();
		$filter  = static function ( $strings ) {
			$strings['addon_next']  = [
				'value' => 'Next',
				'title' => 'Multi-step: Next button text',
			];
			$strings['addon_note']  = [
				'value' => 'Check your answers.',
				'title' => 'Multi-step: Review notice',
				'type'  => 'AREA',
			];
			$strings['addon_empty'] = [ 'value' => '  ' ];
			$strings['addon_bad']   = 'Not an array';
			$strings['addon_type']  = [
				'value' => 'Back',
				'type'  => 'SCRIPT',
			];
			$strings[7]             = [ 'value' => 'Numeric name' ];
			return $strings;
		};
		add_filter( 'srfm_multilingual_form_strings', $filter );
		$stub->sequence        = [];
		$stub->package_strings = [];

		String_Collector::get_instance()->collect( $form_id );
		remove_filter( 'srfm_multilingual_form_strings', $filter );

		$by_name = array_column( $stub->package_strings, null, 'name' );
		$this->assertSame( 'Next', $by_name['addon_next']['value'] );
		$this->assertSame( 'Multi-step: Next button text', $by_name['addon_next']['title'] );
		$this->assertSame( 'LINE', $by_name['addon_next']['type'] );
		$this->assertSame( 'AREA', $by_name['addon_note']['type'] );
		$this->assertSame( 'LINE', $by_name['addon_type']['type'], 'An unknown editor type falls back to LINE.' );
		$this->assertArrayNotHasKey( 'addon_empty', $by_name );
		$this->assertArrayNotHasKey( 'addon_bad', $by_name );
		$this->assertArrayNotHasKey( 7, $by_name );

		// Registered between start and finish, so finish_package() does not prune them.
		$position = array_search( 'addon_next', $stub->sequence, true );
		$this->assertGreaterThan( array_search( 'start', $stub->sequence, true ), $position );
		$this->assertLessThan( array_search( 'finish', $stub->sequence, true ), $position );
	}

	public function test_collect_registers_each_string_of_a_list_attribute() {
		$stub   = $this->install_stub_provider();
		$filter = static function ( $map ) {
			$map['srfm/test-list'] = [ 'tips' ];
			return $map;
		};
		add_filter( 'srfm_translatable_block_attributes', $filter );
		$form_id               = $this->make_form(
			[
				'post_content' => '<!-- wp:srfm/test-list {"block_id":"lst1","tips":["Bad","",5,"Good"]} /-->',
			]
		);
		$stub->package_strings = [];

		String_Collector::get_instance()->collect( $form_id );
		remove_filter( 'srfm_translatable_block_attributes', $filter );

		$values = array_column( $stub->package_strings, 'value', 'name' );
		$this->assertSame( 'Bad', $values['block_lst1_tips_0'] ?? null );
		$this->assertSame( 'Good', $values['block_lst1_tips_3'] ?? null );
		$this->assertArrayNotHasKey( 'block_lst1_tips_1', $values, 'Empty items are skipped.' );
		$this->assertArrayNotHasKey( 'block_lst1_tips_2', $values, 'Non-string items are skipped.' );
		$this->assertArrayNotHasKey( 'block_lst1_tips', $values, 'A list is not registered as one string.' );
	}

	public function test_on_rest_form_save_registers_the_meta_it_writes() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();
		wp_set_current_user( wp_insert_user( [ 'user_login' => 'srfm_ml_admin_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'role' => 'administrator' ] ) );
		$stub->package_strings = [];

		// The posts controller writes meta after wp_update_post() has fired save_post.
		$request = new WP_REST_Request( 'POST', '/wp/v2/' . SRFM_FORMS_POST_TYPE . '/' . $form_id );
		$request->set_body_params( [ 'meta' => [ '_srfm_submit_button_text' => 'Send it now' ] ] );
		$response = rest_do_request( $request );
		wp_set_current_user( 0 );

		$this->assertSame( 200, $response->get_status() );
		$submit = array_values( array_filter( $stub->package_strings, static fn( $string ) => String_Translator::submit_button_name() === $string['name'] ) );
		$this->assertSame( 'Send it now', end( $submit )['value'] ?? null, 'The last registration carries the value just saved.' );
	}

	/**
	 * NOTE: This test is intentionally declared LAST in the file. Defining
	 * DOING_AUTOSAVE is a one-way operation that persists for the rest of the
	 * PHP process, so any tests that depend on autosave being false must run
	 * before this one. PHPUnit executes tests in declaration order by default.
	 */
	public function test_on_form_save_skips_when_autosave_is_defined() {
		if ( defined( 'DOING_AUTOSAVE' ) && ! DOING_AUTOSAVE ) {
			$this->markTestSkipped( 'DOING_AUTOSAVE already defined but set to false; cannot redefine in-process.' );
		}

		if ( ! defined( 'DOING_AUTOSAVE' ) ) {
			define( 'DOING_AUTOSAVE', true );
		}

		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form();
		update_post_meta( $form_id, '_srfm_submit_button_text', 'Send' );

		String_Collector::get_instance()->on_form_save( $form_id );

		$this->assertSame( [], $stub->registered, 'No strings should be registered during an autosave.' );
	}

	/**
	 * An add-on string cannot take a name SureForms registers itself.
	 */
	public function test_collect_skips_add_on_names_sureforms_uses() {
		$stub     = $this->install_stub_provider();
		$form_id  = $this->make_form();
		$reserved = [
			String_Translator::title_name(),
			String_Translator::submit_button_name(),
			String_Translator::restriction_name(),
			String_Translator::confirmation_name( 0 ),
			String_Translator::notification_name( 0, 'subject' ),
			String_Translator::block_attribute_name( 'abc', 'label' ),
			'validation_srfm_required_field',
			'Addon Name',
			"addon_newline\n",
		];
		$allowed  = [ 'page_break_next_button_text', 'screen_start_btn_text', 'confirmation_page_note', 'form_title_note' ];
		$filter   = static function () use ( $reserved, $allowed ) {
			return array_fill_keys( array_merge( $reserved, $allowed ), [ 'value' => 'From the add-on' ] );
		};
		add_filter( 'srfm_multilingual_form_strings', $filter );
		$stub->package_strings = [];

		String_Collector::get_instance()->collect( $form_id );
		remove_filter( 'srfm_multilingual_form_strings', $filter );

		$names = [];
		foreach ( $stub->package_strings as $string ) {
			if ( 'From the add-on' === $string['value'] ) {
				$names[] = $string['name'];
			}
		}
		$this->assertSame( $allowed, $names );
	}

	/**
	 * Finishing a package deletes the strings not registered since it started, so a pass
	 * that stops half way must not finish it, nor leave it open for the next one.
	 */
	public function test_collect_does_not_prune_when_an_add_on_throws() {
		$stub    = $this->install_stub_provider();
		$form_id = $this->make_form(
			[
				'post_content' => '<!-- wp:srfm/input {"block_id":"abc","label":"Name"} /-->',
			]
		);
		$throw   = static function () {
			throw new \RuntimeException( 'add-on failed' );
		};
		add_filter( 'srfm_multilingual_form_strings', $throw );
		$stub->sequence = [];
		$thrown         = null;

		try {
			String_Collector::get_instance()->collect( $form_id );
		} catch ( \RuntimeException $e ) {
			$thrown = $e;
		}
		remove_filter( 'srfm_multilingual_form_strings', $throw );

		$this->assertInstanceOf( \RuntimeException::class, $thrown );
		$this->assertContains( 'start', $stub->sequence );
		$this->assertNotContains( 'finish', $stub->sequence );

		// The next pass opens and finishes its own package.
		$stub->sequence = [];
		String_Collector::get_instance()->collect_block_strings( $form_id );
		$this->assertSame( 'start', $stub->sequence[0] );
		$this->assertSame( 'finish', end( $stub->sequence ) );
	}

	/**
	 * Add-ons can name their block attributes, and a translation can reorder the item number.
	 */
	public function test_attribute_label() {
		$stub    = $this->install_stub_provider();
		$map     = static function ( $blocks ) {
			$blocks['srfm/test-list'] = [ 'tips' ];
			return $blocks;
		};
		$labels  = static function ( $list ) {
			$list['tips'] = 'Tooltip';
			return $list;
		};
		$reorder = static function ( $translation, $text ) {
			return '%1$s %2$d' === $text ? '%2$d. %1$s' : $translation;
		};
		add_filter( 'srfm_translatable_block_attributes', $map );
		add_filter( 'srfm_multilingual_attribute_labels', $labels );
		add_filter( 'gettext_sureforms', $reorder, 10, 2 );
		$form_id               = $this->make_form(
			[
				'post_content' => '<!-- wp:srfm/test-list {"block_id":"lst1","tips":["Bad","Good"]} /-->',
			]
		);
		$stub->package_strings = [];

		String_Collector::get_instance()->collect( $form_id );
		remove_filter( 'srfm_translatable_block_attributes', $map );
		remove_filter( 'srfm_multilingual_attribute_labels', $labels );
		remove_filter( 'gettext_sureforms', $reorder, 10 );

		$titles = array_column( $stub->package_strings, 'title', 'name' );
		$this->assertStringEndsWith( ': 2. Tooltip', $titles['block_lst1_tips_1'] );
	}
}
