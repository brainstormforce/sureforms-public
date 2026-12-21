<?php
/**
 * Class Test_String_Translator
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Compatibility\Multilingual\String_Translator;

/**
 * Stub provider that records every translate() call so tests can assert on
 * the name/value/domain passed in by the translator.
 */
class Srfm_String_Translator_Stub_Provider implements \SRFM\Inc\Compatibility\Multilingual\Providers\Provider {
	/**
	 * Recorded calls to translate().
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $calls = [];

	/**
	 * Value to return from translate(). When empty, translate() returns the original value.
	 *
	 * @var string
	 */
	public string $translate_returns = '';

	/**
	 * Whether this stub advertises String Package support. Defaults to false so the
	 * translator uses the flat translate() fallback (and existing assertions hold);
	 * flip to true in a test to exercise the package path.
	 *
	 * @var bool
	 */
	public bool $supports_packages = false;

	/**
	 * Recorded calls to translate_package_string().
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $package_calls = [];

	/**
	 * Whether this stub reports an active multilingual plugin.
	 *
	 * @var bool
	 */
	public bool $active = true;

	public function is_active(): bool {
		return $this->active;
	}

	public function current_language(): string {
		return 'de';
	}

	public function default_language(): string {
		return 'en';
	}

	public function register_string( string $name, string $value, string $domain = 'sureforms' ): void {
		// No-op.
		unset( $name, $value, $domain );
	}

	public function translate( string $value, string $name, string $domain = 'sureforms', ?string $language = null ): string {
		$this->calls[] = compact( 'value', 'name', 'domain', 'language' );
		return '' !== $this->translate_returns ? $this->translate_returns : $value;
	}

	public function switch_language( string $language ): void {
		unset( $language );
	}

	public function restore_language(): void {
		// No-op.
	}

	public function render_language_switcher(): string {
		return '';
	}

	public function supports_packages(): bool {
		return $this->supports_packages;
	}

	public function start_package( array $package ): void {
		unset( $package );
	}

	public function finish_package( array $package ): void {
		unset( $package );
	}

	public function register_package_string( array $package, string $name, string $value, string $title = '', string $type = 'LINE' ): void {
		unset( $package, $name, $value, $title, $type );
	}

	public function translate_package_string( array $package, string $name, string $value ): string {
		$this->package_calls[] = compact( 'package', 'name', 'value' );
		return '' !== $this->translate_returns ? $this->translate_returns : $value;
	}

	public function delete_package( array $package ): void {
		unset( $package );
	}
}

/**
 * Stub provider that returns "DE:" prefixed values, used to make translation
 * substitution visible in tests that round-trip block content through
 * parse_blocks/serialize_blocks.
 */
class Srfm_String_Translator_Translating_Stub implements \SRFM\Inc\Compatibility\Multilingual\Providers\Provider {
	public function is_active(): bool {
		return true;
	}

	public function current_language(): string {
		return 'de';
	}

	public function default_language(): string {
		return 'en';
	}

	public function register_string( string $name, string $value, string $domain = 'sureforms' ): void {
		unset( $name, $value, $domain );
	}

	public function translate( string $value, string $name, string $domain = 'sureforms', ?string $language = null ): string {
		unset( $name, $domain, $language );
		return 'DE:' . $value;
	}

	public function switch_language( string $language ): void {
		unset( $language );
	}

	public function restore_language(): void {
		// No-op.
	}

	public function render_language_switcher(): string {
		return '';
	}

	public function supports_packages(): bool {
		// Use the flat translate() path so the "DE:" prefix substitution stays visible.
		return false;
	}

	public function start_package( array $package ): void {
		unset( $package );
	}

	public function finish_package( array $package ): void {
		unset( $package );
	}

	public function register_package_string( array $package, string $name, string $value, string $title = '', string $type = 'LINE' ): void {
		unset( $package, $name, $value, $title, $type );
	}

	public function translate_package_string( array $package, string $name, string $value ): string {
		unset( $package, $name );
		return 'DE:' . $value;
	}

	public function delete_package( array $package ): void {
		unset( $package );
	}
}

/**
 * Tests for String_Translator.
 */
class Test_String_Translator extends TestCase {

	/**
	 * Stub provider injected via the srfm_multilingual_provider filter.
	 *
	 * @var Srfm_String_Translator_Stub_Provider
	 */
	private $stub;

	/**
	 * Filter callback used to inject the stub. Stored so tearDown() can remove it.
	 *
	 * @var callable|null
	 */
	private $filter;

	protected function setUp(): void {
		parent::setUp();

		// Reset singleton caches so the filter applies to a fresh manager instance.
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		$this->stub   = new Srfm_String_Translator_Stub_Provider();
		$stub         = $this->stub;
		$this->filter = static function () use ( $stub ) {
			return $stub;
		};
		add_filter( 'srfm_multilingual_provider', $this->filter, 10, 1 );
	}

	protected function tearDown(): void {
		if ( null !== $this->filter ) {
			remove_filter( 'srfm_multilingual_provider', $this->filter, 10 );
			$this->filter = null;
		}

		// Clear singleton caches so we don't leak the stub into other tests.
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		parent::tearDown();
	}

	/**
	 * Reset a singleton's cached instance via reflection.
	 *
	 * @param string $fqcn Fully qualified class name using the Get_Instance trait.
	 */
	private function reset_singleton( string $fqcn ): void {
		if ( ! class_exists( $fqcn ) ) {
			return;
		}

		$ref = new \ReflectionClass( $fqcn );
		if ( $ref->hasProperty( 'instance' ) ) {
			$prop = $ref->getProperty( 'instance' );
			$prop->setAccessible( true );
			$prop->setValue( null, null );
		}
	}

	public function test_translate_submit_button_uses_correct_name() {
		$result = String_Translator::get_instance()->translate_submit_button( 42, 'Send' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_submit_button', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Send', $this->stub->calls[0]['value'] );
		$this->assertSame( 'sureforms', $this->stub->calls[0]['domain'] );
		$this->assertSame( 'Send', $result );
	}

	public function test_translate_submit_button_returns_original_when_empty() {
		$result = String_Translator::get_instance()->translate_submit_button( 42, '' );

		$this->assertCount( 0, $this->stub->calls );
		$this->assertSame( '', $result );
	}

	public function test_title_name() {
		$this->assertSame( 'form_title', String_Translator::title_name() );
	}

	public function test_translate_form_title_uses_correct_name() {
		$result = String_Translator::get_instance()->translate_form_title( 42, 'Contact Us' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_form_title', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Contact Us', $this->stub->calls[0]['value'] );
		$this->assertSame( 'Contact Us', $result );
	}

	public function test_translate_form_title_returns_original_when_empty() {
		$result = String_Translator::get_instance()->translate_form_title( 42, '' );

		$this->assertCount( 0, $this->stub->calls );
		$this->assertSame( '', $result );
	}

	public function test_form_package_includes_post_id_for_ate_detection() {
		$package = String_Translator::form_package( 42 );

		$this->assertSame( '42', $package['name'] );
		$this->assertSame( String_Translator::PACKAGE_KIND, $package['kind'] );
		$this->assertArrayHasKey( 'post_id', $package );
		$this->assertSame( '42', $package['post_id'] );
	}

	public function test_translate_confirmation_message_includes_index() {
		$result = String_Translator::get_instance()->translate_confirmation_message( 42, 1, 'Thanks' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_confirmation_1_message', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Thanks', $this->stub->calls[0]['value'] );
		$this->assertSame( 'sureforms', $this->stub->calls[0]['domain'] );
		$this->assertSame( 'Thanks', $result );
	}

	/**
	 * A translated confirmation message is held to the same wp_kses_post allowlist
	 * as the stored message, on both the package and the flat-string path.
	 */
	public function test_translate_confirmation_message_applies_kses_to_translation() {
		$this->stub->translate_returns = '<p>Merci</p><iframe srcdoc="x"></iframe><a href="javascript:void(0)">l</a><script>x</script>';

		$flat = String_Translator::get_instance()->translate_confirmation_message( 42, 0, '<p>Thanks</p>' );

		$this->stub->supports_packages = true;
		$package                       = String_Translator::get_instance()->translate_confirmation_message( 42, 0, '<p>Thanks</p>' );

		// What kses removes, not its exact output, which differs between WordPress versions.
		foreach ( [ $flat, $package ] as $result ) {
			$this->assertStringStartsWith( '<p>Merci</p>', $result );
			$this->assertStringContainsString( '>l</a>', $result );
			foreach ( [ '<iframe', 'srcdoc', 'javascript:', '<script' ] as $removed ) {
				$this->assertStringNotContainsString( $removed, $result );
			}
		}
	}

	/**
	 * A translation with an inline SVG keeps the text after it.
	 */
	public function test_translate_confirmation_message_keeps_content_after_svg() {
		$this->stub->translate_returns = '<p>Merci</p><svg><path d="M0 0"></svg><p>A bientot</p>';

		$result = String_Translator::get_instance()->translate_confirmation_message( 42, 0, '<p>Thanks</p>' );

		$this->assertStringContainsString( '<p>A bientot</p>', $result );
		$this->assertStringNotContainsString( '<svg', $result );
	}

	/**
	 * With no translation the caller's value comes back byte-for-byte, so markup
	 * appended upstream (e.g. by srfm_form_confirmation_data) is not re-filtered.
	 */
	public function test_translate_confirmation_message_untranslated_value_is_unchanged() {
		$value = '<p>Thanks</p><svg viewBox="0 0 1 1"><circle r="1"></circle></svg>';

		$this->assertSame( $value, String_Translator::get_instance()->translate_confirmation_message( 42, 0, $value ) );
	}

	public function test_translate_notification_subject_uses_correct_name() {
		String_Translator::get_instance()->translate_notification_subject( 42, 0, 'Subject line' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_notification_0_subject', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Subject line', $this->stub->calls[0]['value'] );
		$this->assertSame( 'sureforms', $this->stub->calls[0]['domain'] );
	}

	public function test_translate_notification_body_uses_correct_name() {
		String_Translator::get_instance()->translate_notification_body( 42, 0, 'Email body' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_notification_0_body', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Email body', $this->stub->calls[0]['value'] );
		$this->assertSame( 'sureforms', $this->stub->calls[0]['domain'] );
	}

	public function test_translate_notification_from_name_uses_correct_name() {
		String_Translator::get_instance()->translate_notification_from_name( 42, 0, 'Admin' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_notification_0_from_name', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Admin', $this->stub->calls[0]['value'] );
		$this->assertSame( 'sureforms', $this->stub->calls[0]['domain'] );
	}

	public function test_translate_restriction_message_uses_correct_name() {
		String_Translator::get_instance()->translate_restriction_message( 42, 'Form closed' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_restriction_message', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Form closed', $this->stub->calls[0]['value'] );
		$this->assertSame( 'sureforms', $this->stub->calls[0]['domain'] );
	}

	public function test_translate_returns_provider_result() {
		$this->stub->translate_returns = 'DE-Send';

		$result = String_Translator::get_instance()->translate_submit_button( 42, 'Send' );

		$this->assertSame( 'DE-Send', $result );
		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'Send', $this->stub->calls[0]['value'] );
	}

	public function test_get_instance_returns_singleton() {
		$a = String_Translator::get_instance();
		$b = String_Translator::get_instance();

		$this->assertSame( $a, $b );
		$this->assertInstanceOf( String_Translator::class, $a );
	}

	public function test_translate_validation_message_uses_validation_prefix_in_name() {
		$result = String_Translator::get_instance()->translate_validation_message( 'srfm_valid_email', 'Enter a valid email address.' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'validation_srfm_valid_email', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Enter a valid email address.', $this->stub->calls[0]['value'] );
		$this->assertSame( 'sureforms', $this->stub->calls[0]['domain'] );
		$this->assertSame( 'Enter a valid email address.', $result );
	}

	public function test_translate_validation_message_returns_input_when_key_or_value_empty() {
		$translator = String_Translator::get_instance();

		$this->assertSame( 'fallback', $translator->translate_validation_message( '', 'fallback' ) );
		$this->assertSame( '', $translator->translate_validation_message( 'k', '' ) );
		$this->assertCount( 0, $this->stub->calls );
	}

	public function test_translate_validation_messages_preserves_keys_and_translates_each() {
		$input  = [
			'srfm_valid_email' => 'Enter a valid email address.',
			'srfm_valid_url'   => 'Enter a valid URL.',
		];
		$result = String_Translator::get_instance()->translate_validation_messages( $input );

		$this->assertSame( array_keys( $input ), array_keys( $result ) );
		$this->assertCount( 2, $this->stub->calls );
		$this->assertSame( 'validation_srfm_valid_email', $this->stub->calls[0]['name'] );
		$this->assertSame( 'validation_srfm_valid_url', $this->stub->calls[1]['name'] );
	}

	public function test_translate_validation_messages_passes_through_non_string_values() {
		$input  = [
			'ok'   => 'Hello',
			'bad'  => 12345, // non-string — should be left alone.
			0      => 'numeric-key', // numeric key — should still be processed (key is_string check passes via type juggling on cast).
		];
		$result = String_Translator::get_instance()->translate_validation_messages( $input );

		$this->assertSame( 12345, $result['bad'] );
		$this->assertArrayHasKey( 'ok', $result );
	}

	public function test_translatable_block_attributes_covers_known_field_blocks() {
		$map = String_Translator::translatable_block_attributes();

		// Spot-check a few representative blocks; the map must declare scalar
		// attrs for at least input, dropdown, multi-choice, and inline-button.
		$this->assertArrayHasKey( 'srfm/input', $map );
		$this->assertContains( 'label', $map['srfm/input'] );
		$this->assertContains( 'placeholder', $map['srfm/input'] );
		$this->assertArrayHasKey( 'srfm/dropdown', $map );
		$this->assertContains( 'label', $map['srfm/dropdown'] );
		$this->assertArrayHasKey( 'srfm/multi-choice', $map );
		$this->assertArrayHasKey( 'srfm/inline-button', $map );
		$this->assertContains( 'buttonText', $map['srfm/inline-button'] );
	}

	public function test_translatable_option_blocks_lists_dropdown_and_multi_choice() {
		$blocks = String_Translator::translatable_option_blocks();

		$this->assertContains( 'srfm/dropdown', $blocks );
		$this->assertContains( 'srfm/multi-choice', $blocks );
	}

	public function test_translate_block_attribute_uses_correct_name() {
		$result = String_Translator::get_instance()->translate_block_attribute( 42, 'abc123', 'label', 'Your Name' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_block_abc123_label', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Your Name', $this->stub->calls[0]['value'] );
		$this->assertSame( 'sureforms', $this->stub->calls[0]['domain'] );
		$this->assertSame( 'Your Name', $result );
	}

	public function test_translate_block_attribute_returns_original_when_inputs_missing() {
		$translator = String_Translator::get_instance();

		$this->assertSame( '', $translator->translate_block_attribute( 1, 'b', 'label', '' ) );
		$this->assertSame( 'x', $translator->translate_block_attribute( 1, '', 'label', 'x' ) );
		$this->assertSame( 'x', $translator->translate_block_attribute( 1, 'b', '', 'x' ) );
		$this->assertCount( 0, $this->stub->calls );
	}

	public function test_translate_block_option_label_uses_correct_name() {
		$result = String_Translator::get_instance()->translate_block_option_label( 42, 'abc123', 2, 'Friend' );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_block_abc123_option_2_label', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Friend', $this->stub->calls[0]['value'] );
		$this->assertSame( 'Friend', $result );
	}

	public function test_translate_block_option_label_returns_original_when_inputs_missing() {
		$translator = String_Translator::get_instance();

		$this->assertSame( '', $translator->translate_block_option_label( 1, 'b', 0, '' ) );
		$this->assertSame( 'Friend', $translator->translate_block_option_label( 1, '', 0, 'Friend' ) );
		$this->assertCount( 0, $this->stub->calls );
	}

	public function test_translate_block_option_field_uses_a_field_specific_name() {
		$this->stub->translate_returns = 'Frühbucher';

		$out = String_Translator::get_instance()->translate_block_option_field( 42, 'mc1', 2, 'optionTitle', 'Early Bird' );

		$this->assertSame( 'Frühbucher', $out );
		$this->assertSame( 'form_42_block_mc1_option_2_optionTitle', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Early Bird', $this->stub->calls[0]['value'] );
		// The dropdown label name is unchanged, so existing translations still match.
		$this->assertSame( 'block_mc1_option_2_label', String_Translator::block_option_name( 'mc1', 2 ) );
	}

	public function test_translate_block_option_field_returns_original_when_inputs_missing() {
		$translator = String_Translator::get_instance();

		$this->assertSame( '', $translator->translate_block_option_field( 1, 'b', 0, 'description', '' ) );
		$this->assertSame( 'Early Bird', $translator->translate_block_option_field( 1, '', 0, 'optionTitle', 'Early Bird' ) );
		$this->assertSame( 'Early Bird', $translator->translate_block_option_field( 1, 'b', 0, '', 'Early Bird' ) );
		$this->assertCount( 0, $this->stub->calls );
	}

	public function test_translate_form_content_translates_label_and_option_labels() {
		// Stub returns "DE:<original>" so substitution is visible in the output.
		$this->stub->translate_returns = '';
		$translating_stub              = new Srfm_String_Translator_Translating_Stub();
		add_filter(
			'srfm_multilingual_provider',
			static function () use ( $translating_stub ) {
				return $translating_stub;
			},
			20
		);
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		$content = '<!-- wp:srfm/input {"block_id":"abc123","label":"Your Name","placeholder":"Enter"} /-->'
			. '<!-- wp:srfm/dropdown {"block_id":"def456","label":"Hear","options":[{"label":"Friend"},{"label":"Google"}]} /-->';

		$out = String_Translator::get_instance()->translate_form_content( 42, $content );

		$this->assertStringContainsString( '"label":"DE:Your Name"', $out );
		$this->assertStringContainsString( '"placeholder":"DE:Enter"', $out );
		$this->assertStringContainsString( '"label":"DE:Friend"', $out );
		$this->assertStringContainsString( '"label":"DE:Google"', $out );

		remove_all_filters( 'srfm_multilingual_provider' );
	}

	public function test_translate_form_content_translates_block_json_default_label() {
		$translating_stub = new Srfm_String_Translator_Translating_Stub();
		add_filter(
			'srfm_multilingual_provider',
			static function () use ( $translating_stub ) {
				return $translating_stub;
			},
			20
		);
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		// No "label" attribute: the field renders its block.json default ("Phone Number").
		$content = '<!-- wp:srfm/phone {"block_id":"phdef1"} /-->';

		$out = String_Translator::get_instance()->translate_form_content( 4244, $content );

		$this->assertStringContainsString( '"label":"DE:Phone Number"', $out );

		remove_all_filters( 'srfm_multilingual_provider' );
	}

	public function test_translate_form_content_translates_multi_choice_display_text_but_not_the_value() {
		$translating_stub = new Srfm_String_Translator_Translating_Stub();
		add_filter(
			'srfm_multilingual_provider',
			static function () use ( $translating_stub ) {
				return $translating_stub;
			},
			20
		);
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		$content = '<!-- wp:srfm/multi-choice {"block_id":"mcxl1","label":"Ticket","showDescriptions":true,"options":[{"optionTitle":"Early Bird","description":"Until 1 March"}]} /-->';

		$out = String_Translator::get_instance()->translate_form_content( 4245, $content );

		// The title is the submitted value and conditional-logic key, so it stays as entered.
		$this->assertStringContainsString( '"optionTitle":"Early Bird"', $out );
		$this->assertStringContainsString( '"translatedTitle":"DE:Early Bird"', $out );
		$this->assertStringContainsString( '"description":"DE:Until 1 March"', $out );

		remove_all_filters( 'srfm_multilingual_provider' );
	}

	public function test_translate_form_content_drops_a_stored_translated_title() {
		// The stub translates every string to itself, so there is nothing to show.
		$content = '<!-- wp:srfm/multi-choice {"block_id":"mcxl2","options":[{"optionTitle":"Early Bird","translatedTitle":"Stored"}]} /-->';

		$out = String_Translator::get_instance()->translate_form_content( 4246, $content );

		$this->assertStringContainsString( '"optionTitle":"Early Bird"', $out );
		$this->assertStringNotContainsString( 'translatedTitle', $out );
	}

	public function test_translate_form_content_leaves_dropdown_option_titles_alone() {
		$translating_stub = new Srfm_String_Translator_Translating_Stub();
		add_filter(
			'srfm_multilingual_provider',
			static function () use ( $translating_stub ) {
				return $translating_stub;
			},
			20
		);
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		// AI- and Abilities-built dropdowns can carry optionTitle next to label.
		$content = '<!-- wp:srfm/dropdown {"block_id":"ddxl1","options":[{"label":"Friend","optionTitle":"Friend"}]} /-->';

		$out = String_Translator::get_instance()->translate_form_content( 4247, $content );

		$this->assertStringContainsString( '"label":"DE:Friend"', $out );
		$this->assertStringNotContainsString( 'translatedTitle', $out );

		remove_all_filters( 'srfm_multilingual_provider' );
	}

	public function test_translate_form_content_noops_when_provider_inactive() {
		// Replace stub with an inactive provider.
		remove_filter( 'srfm_multilingual_provider', $this->filter, 10 );
		$this->filter = null;
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		$content = '<!-- wp:srfm/input {"block_id":"abc","label":"X"} /-->';
		$out     = String_Translator::get_instance()->translate_form_content( 42, $content );

		$this->assertSame( $content, $out );
	}

	public function test_translate_form_content_with_blocks_returns_markup_and_parsed_blocks() {
		$translating_stub = new Srfm_String_Translator_Translating_Stub();
		add_filter(
			'srfm_multilingual_provider',
			static function () use ( $translating_stub ) {
				return $translating_stub;
			},
			20
		);
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		// Two top-level blocks. Unique content keeps the per-content cache key isolated.
		$content = '<!-- wp:srfm/input {"block_id":"wb1","label":"With Blocks A"} /-->'
			. '<!-- wp:srfm/input {"block_id":"wb2","label":"With Blocks B"} /-->';

		[ $markup, $blocks ] = String_Translator::get_instance()->translate_form_content_with_blocks( 4242, $content );

		$this->assertStringContainsString( '"label":"DE:With Blocks A"', $markup );
		$this->assertIsArray( $blocks );
		// Top-level block count is returned for the render path to reuse (no re-parse).
		$this->assertCount( 2, $blocks );

		remove_all_filters( 'srfm_multilingual_provider' );
	}

	public function test_translate_form_content_with_blocks_passthrough_when_inactive() {
		// Remove the active stub so the resolved provider is inactive.
		remove_filter( 'srfm_multilingual_provider', $this->filter, 10 );
		$this->filter = null;
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );
		$this->reset_singleton( String_Translator::class );

		$content = '<!-- wp:srfm/input {"block_id":"pt1","label":"X"} /-->';

		[ $markup, $blocks ] = String_Translator::get_instance()->translate_form_content_with_blocks( 4243, $content );

		// Pure pass-through: markup unchanged and no parsed blocks returned (render path parses once itself).
		$this->assertSame( $content, $markup );
		$this->assertSame( [], $blocks );
	}

	public function test_block_attribute_value_prefers_saved_string() {
		$this->assertSame(
			'Phone Number:',
			String_Translator::block_attribute_value( 'srfm/phone', [ 'label' => 'Phone Number:' ], 'label' )
		);
	}

	public function test_block_attribute_value_falls_back_to_block_json_default() {
		$this->assertSame( 'Phone Number', String_Translator::block_attribute_value( 'srfm/phone', [], 'label' ) );
		$this->assertSame( 'Confirm Email', String_Translator::block_attribute_value( 'srfm/email', [], 'confirmLabel' ) );
	}

	public function test_block_attribute_value_keeps_explicitly_saved_empty_or_non_string() {
		// A label the site owner deliberately cleared must not be replaced by the default.
		$this->assertSame( '', String_Translator::block_attribute_value( 'srfm/phone', [ 'label' => '' ], 'label' ) );
		$this->assertSame( '', String_Translator::block_attribute_value( 'srfm/phone', [ 'label' => [ 'x' ] ], 'label' ) );
	}

	public function test_block_attribute_value_returns_empty_without_a_string_default() {
		$this->assertSame( '', String_Translator::block_attribute_value( 'srfm/not-registered', [], 'label' ) );
		$this->assertSame( '', String_Translator::block_attribute_value( 'srfm/phone', [], 'help' ) );
	}

	public function test_translatable_block_attributes_filter_extends_and_falls_back() {
		// Filter can add a Pro block to the map.
		add_filter(
			'srfm_translatable_block_attributes',
			static function ( $map ) {
				$map['srfm/pro-field'] = [ 'label', 'help' ];
				return $map;
			}
		);
		$map = String_Translator::translatable_block_attributes();
		$this->assertArrayHasKey( 'srfm/pro-field', $map );
		$this->assertArrayHasKey( 'srfm/input', $map, 'Core entries remain.' );
		remove_all_filters( 'srfm_translatable_block_attributes' );

		// A non-array filter return falls back to the core map (no fatal).
		add_filter( 'srfm_translatable_block_attributes', '__return_false' );
		$fallback = String_Translator::translatable_block_attributes();
		$this->assertIsArray( $fallback );
		$this->assertArrayHasKey( 'srfm/input', $fallback );
		remove_all_filters( 'srfm_translatable_block_attributes' );
	}

	public function test_translatable_option_blocks_filter_extends_and_falls_back() {
		add_filter(
			'srfm_translatable_option_blocks',
			static function ( $blocks ) {
				$blocks[] = 'srfm/pro-rating';
				return $blocks;
			}
		);
		$blocks = String_Translator::translatable_option_blocks();
		$this->assertContains( 'srfm/pro-rating', $blocks );
		$this->assertContains( 'srfm/dropdown', $blocks, 'Core entries remain.' );
		remove_all_filters( 'srfm_translatable_option_blocks' );

		add_filter( 'srfm_translatable_option_blocks', '__return_null' );
		$fallback = String_Translator::translatable_option_blocks();
		$this->assertIsArray( $fallback );
		$this->assertContains( 'srfm/dropdown', $fallback );
		remove_all_filters( 'srfm_translatable_option_blocks' );
	}

	public function test_translatable_maps_stay_consistent() {
		$attribute_map = String_Translator::translatable_block_attributes();
		$option_blocks = String_Translator::translatable_option_blocks();

		// Every block name in either map must be a SureForms (`srfm/`) block.
		foreach ( array_keys( $attribute_map ) as $block_name ) {
			$this->assertStringStartsWith( 'srfm/', $block_name );
		}

		// Drift guard: any block that declares translatable option labels must also
		// appear in the attribute map, so the collector and translator never disagree
		// about which blocks they walk. Catches a new option block added to one map
		// but forgotten in the other.
		foreach ( $option_blocks as $block_name ) {
			$this->assertArrayHasKey(
				$block_name,
				$attribute_map,
				"Option block {$block_name} must also be present in translatable_block_attributes()."
			);
		}
	}

	public function test_translate_blocks_recursive_walks_inner_blocks() {
		$translator = String_Translator::get_instance();
		$reflection = new \ReflectionMethod( $translator, 'translate_blocks_recursive' );
		$reflection->setAccessible( true );

		$blocks = [
			[
				'blockName'   => 'core/group',
				'attrs'       => [],
				'innerBlocks' => [
					[
						'blockName'   => 'srfm/input',
						'attrs'       => [
							'block_id' => 'inner1',
							'label'    => 'Nested Label',
						],
						'innerBlocks' => [],
					],
				],
			],
		];

		$result = $reflection->invoke( $translator, 42, $blocks );

		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'form_42_block_inner1_label', $this->stub->calls[0]['name'] );
		$this->assertSame( 'Nested Label', $this->stub->calls[0]['value'] );
		// Returned structure shape preserved.
		$this->assertSame( 'core/group', $result[0]['blockName'] );
		$this->assertSame( 'Nested Label', $result[0]['innerBlocks'][0]['attrs']['label'] );
	}

	/**
	 * When the provider supports packages, per-form strings route through the
	 * form's String Package (unscoped name + form package descriptor) rather than
	 * the flat translate() path.
	 */
	public function test_per_form_strings_route_through_package_when_supported() {
		$this->stub->supports_packages = true;

		$result = String_Translator::get_instance()->translate_submit_button( 42, 'Send' );

		$this->assertCount( 0, $this->stub->calls, 'Flat translate() must not be used on the package path.' );
		$this->assertCount( 1, $this->stub->package_calls );

		$call = $this->stub->package_calls[0];
		$this->assertSame( String_Translator::submit_button_name(), $call['name'] );
		$this->assertSame( 'Send', $call['value'] );
		$this->assertSame( String_Translator::PACKAGE_KIND, $call['package']['kind'] );
		$this->assertSame( '42', $call['package']['name'] );
		$this->assertSame( 'Send', $result );
	}

	/**
	 * A block attribute also routes through the package with its unscoped name.
	 */
	public function test_block_attribute_routes_through_package_when_supported() {
		$this->stub->supports_packages = true;

		String_Translator::get_instance()->translate_block_attribute( 42, 'abc123', 'label', 'Name' );

		$this->assertCount( 1, $this->stub->package_calls );
		$this->assertSame( String_Translator::block_attribute_name( 'abc123', 'label' ), $this->stub->package_calls[0]['name'] );
		$this->assertSame( '42', $this->stub->package_calls[0]['package']['name'] );
	}

	/**
	 * Assert that no smart tag or shortcode in `$text` can run: every `{` and `[`
	 * is followed by a word joiner, after the text goes through kses as content
	 * and as an attribute value (both decode character references on some
	 * WordPress versions).
	 *
	 * @param string $text Translated value.
	 * @return void
	 */
	private function assert_no_live_tokens( string $text ): void {
		foreach ( [ $text, wp_kses_post( $text ), wp_kses_post( '<span title="' . esc_attr( $text ) . '">x</span>' ) ] as $sink ) {
			$this->assertDoesNotMatchRegularExpression( '/[{\[](?!\x{2060})/u', $sink );
		}
	}

	/**
	 * A package translation can only carry the smart tags and shortcodes the
	 * original string already has; any other `{` or `[` is followed by a word
	 * joiner, so neither the smart-tag pass nor do_shortcode() reads it.
	 */
	public function test_dispatch_package_neutralizes_tokens_missing_from_the_original() {
		$this->stub->supports_packages = true;
		$this->stub->translate_returns = 'Nom {admin_email} [srfm_show_entries id=5 public=true]';

		$result = String_Translator::get_instance()->translate_block_attribute( 42, 'abc123', 'label', 'Name' );

		$this->assertSame( "Nom {\u{2060}admin_email} [\u{2060}srfm_show_entries id=5 public=true]", $result );
		$this->assert_no_live_tokens( $result );
	}

	/**
	 * Character references to `{` and `[` in a translation are neutralized too:
	 * kses decodes them, which would otherwise bring the token back.
	 */
	public function test_dispatch_package_neutralizes_tokens_written_as_references() {
		$this->stub->supports_packages = true;
		$this->stub->translate_returns = 'Nom &#123;admin_email&#125; &#x5B;srfm_show_entries id=5] &lbrace;site_title} &#91srfm_x] &amp;';

		$result = String_Translator::get_instance()->translate_block_attribute( 42, 'abc123', 'label', 'Name' );

		$this->assertStringContainsString( '&amp;', $result, 'References to other characters are left as they are.' );
		$this->assert_no_live_tokens( $result );
	}

	/**
	 * Tokens that appear verbatim in the original survive; added ones and stray
	 * delimiters are neutralized.
	 */
	public function test_dispatch_package_keeps_tokens_present_in_the_original() {
		$this->stub->supports_packages = true;
		$this->stub->translate_returns = 'Merci {form:name} [b]ok[/b] {admin_email} [b x=1] { ] [y {form:name}]';

		$result = String_Translator::get_instance()->translate_confirmation_message( 42, 0, 'Thanks {form:name} [b]ok[/b]' );

		$this->assertSame(
			"Merci {form:name} [b]ok[/b] {\u{2060}admin_email} [\u{2060}b x=1] {\u{2060} ] [\u{2060}y {form:name}]",
			$result
		);
	}

	/**
	 * The flat-string fallback (provider without package support) applies the same rule.
	 */
	public function test_dispatch_package_flat_fallback_neutralizes_added_tokens() {
		$this->stub->translate_returns = 'Envoyer {admin_email}';

		$this->assertSame( "Envoyer {\u{2060}admin_email}", String_Translator::get_instance()->translate_submit_button( 42, 'Send' ) );
	}

	/**
	 * Global validation messages render in the form markup too, so their
	 * translations get the same rule as per-form strings.
	 */
	public function test_translate_validation_message_neutralizes_added_tokens() {
		$this->stub->translate_returns = 'Ungültig {admin_email} &#91;srfm_show_entries id=5]';

		$result = String_Translator::get_instance()->translate_validation_message( 'srfm_valid_email', 'Enter a valid email address.' );

		$this->assertStringStartsWith( "Ungültig {\u{2060}admin_email}", $result );
		$this->assert_no_live_tokens( $result );
	}

	/**
	 * Translated block attributes written into the form content carry the neutralized value.
	 */
	public function test_translate_form_content_neutralizes_tokens_added_by_the_translation() {
		$this->stub->supports_packages = true;
		$this->stub->translate_returns = 'Nom {site_title} [srfm_show_entries id=5]';

		[ , $blocks ] = String_Translator::get_instance()->translate_form_content_with_blocks(
			42,
			'<!-- wp:srfm/input {"block_id":"tok3504","label":"Name"} /-->'
		);

		$this->assertSame( "Nom {\u{2060}site_title} [\u{2060}srfm_show_entries id=5]", $blocks[0]['attrs']['label'] );
	}

	/**
	 * Markup cached under the key of a version that did not neutralize translations is not served.
	 */
	public function test_translate_form_content_with_blocks_ignores_markup_cached_by_older_versions() {
		$content = '<!-- wp:srfm/input {"block_id":"tok3504c","label":"Name"} /-->';
		wp_cache_set( 'srfm_xl_form_42_' . md5( 'de||' . md5( $content ) ), 'stale {admin_email}', 'srfm_multilingual' );

		[ $markup ] = String_Translator::get_instance()->translate_form_content_with_blocks( 42, $content );

		$this->assertStringNotContainsString( 'stale', $markup );
	}

	public function test_block_type_label() {
		// Curated label from the built-in map.
		$this->assertSame( 'Email', String_Translator::block_type_label( 'srfm/email' ) );

		// Unknown block derives a Title-Cased label from the slug.
		$this->assertSame( 'Date Time Picker', String_Translator::block_type_label( 'srfm/date-time-picker' ) );
	}

	public function test_form_package() {
		$package = String_Translator::form_package( 99 );

		$this->assertArrayHasKey( 'kind', $package );
		$this->assertArrayHasKey( 'name', $package );
		$this->assertArrayHasKey( 'title', $package );
		$this->assertSame( 'SureForms Form', $package['kind'] );
		$this->assertSame( String_Translator::PACKAGE_KIND, $package['kind'] );
		$this->assertSame( '99', $package['name'] );
	}

	public function test_submit_button_name() {
		$this->assertSame( 'submit_button', String_Translator::submit_button_name() );
	}

	public function test_confirmation_name() {
		$this->assertSame( 'confirmation_0_message', String_Translator::confirmation_name( 0 ) );
		$this->assertSame( 'confirmation_3_message', String_Translator::confirmation_name( 3 ) );
	}

	public function test_notification_name() {
		$this->assertSame( 'notification_0_subject', String_Translator::notification_name( 0, 'subject' ) );
		$this->assertSame( 'notification_2_body', String_Translator::notification_name( 2, 'body' ) );
	}

	public function test_restriction_name() {
		$this->assertSame( 'restriction_message', String_Translator::restriction_name() );
	}

	public function test_block_attribute_name() {
		$this->assertSame( 'block_abc123_label', String_Translator::block_attribute_name( 'abc123', 'label' ) );
		$this->assertSame( 'block_def456_placeholder', String_Translator::block_attribute_name( 'def456', 'placeholder' ) );
	}

	public function test_block_option_name() {
		$this->assertSame( 'block_abc123_option_0_label', String_Translator::block_option_name( 'abc123', 0 ) );
		$this->assertSame( 'block_def456_option_2_label', String_Translator::block_option_name( 'def456', 2 ) );
	}

	/**
	 * A stored page URL is resolved to its translation in the current language.
	 *
	 * The third wpml_permalink argument asks WPML to resolve the object behind the
	 * URL; without it WPML only rewrites the language part and keeps the
	 * default-language slug, which 404s or lands on the untranslated page.
	 */
	public function test_translate_page_url_resolves_the_translated_object() {
		$seen   = [];
		$filter = static function ( $url, $lang = null, $absolute = false ) use ( &$seen ) {
			$seen[] = [ $url, $lang, $absolute ];
			return 'https://example.com/de/danke/';
		};
		add_filter( 'wpml_permalink', $filter, 10, 3 );

		$result = String_Translator::get_instance()->translate_page_url( 'https://example.com/thank-you/' );

		remove_filter( 'wpml_permalink', $filter, 10 );

		$this->assertSame( 'https://example.com/de/danke/', $result );
		$this->assertSame( [ [ 'https://example.com/thank-you/', 'de', true ] ], $seen );
	}

	public function test_translate_page_url_keeps_the_url_when_nothing_resolves_it() {
		$this->assertSame( 'https://example.com/thank-you/', String_Translator::get_instance()->translate_page_url( 'https://example.com/thank-you/' ) );

		foreach ( [ '', null, 42, [] ] as $unusable ) {
			$filter = static function () use ( $unusable ) {
				return $unusable;
			};
			add_filter( 'wpml_permalink', $filter );
			$result = String_Translator::get_instance()->translate_page_url( 'https://example.com/thank-you/' );
			remove_filter( 'wpml_permalink', $filter );

			$this->assertSame( 'https://example.com/thank-you/', $result );
		}
	}

	public function test_translate_page_url_skips_an_empty_url() {
		$called = false;
		$filter = static function ( $url ) use ( &$called ) {
			$called = true;
			return $url;
		};
		add_filter( 'wpml_permalink', $filter );

		$result = String_Translator::get_instance()->translate_page_url( '' );

		remove_filter( 'wpml_permalink', $filter );

		$this->assertSame( '', $result );
		$this->assertFalse( $called );
	}

	public function test_translate_page_url_skips_an_inactive_provider() {
		$this->stub->active = false;
		$called             = false;
		$filter             = static function ( $url ) use ( &$called ) {
			$called = true;
			return 'https://example.com/de/danke/';
		};
		add_filter( 'wpml_permalink', $filter );

		$result = String_Translator::get_instance()->translate_page_url( 'https://example.com/thank-you/' );

		remove_filter( 'wpml_permalink', $filter );

		$this->assertSame( 'https://example.com/thank-you/', $result );
		$this->assertFalse( $called );
	}

	public function test_translate_form_string_uses_the_form_package() {
		$this->stub->supports_packages = true;
		$this->stub->translate_returns = 'Weiter';

		$result = String_Translator::get_instance()->translate_form_string( 42, 'page_break_next_button_text', 'Next' );

		$this->assertSame( 'Weiter', $result );
		$this->assertSame( 'page_break_next_button_text', $this->stub->package_calls[0]['name'] );
		$this->assertSame( '42', $this->stub->package_calls[0]['package']['name'] );
	}

	public function test_translate_form_string_neutralizes_tokens_the_original_lacks() {
		$this->stub->supports_packages = true;
		$this->stub->translate_returns = 'Weiter {admin_email}';

		$result = String_Translator::get_instance()->translate_form_string( 42, 'page_break_next_button_text', 'Next' );

		$this->assertStringNotContainsString( '{admin_email}', $result );
	}

	public function test_translate_form_string_returns_original_when_name_or_value_empty() {
		$this->stub->translate_returns = 'Weiter';

		$this->assertSame( 'Next', String_Translator::get_instance()->translate_form_string( 42, '', 'Next' ) );
		$this->assertSame( '', String_Translator::get_instance()->translate_form_string( 42, 'page_break_next_button_text', '' ) );
		$this->assertSame( [], $this->stub->calls );
		$this->assertSame( [], $this->stub->package_calls );
	}

	public function test_translate_form_content_translates_each_string_of_a_list_attribute() {
		$translating_stub = new Srfm_String_Translator_Translating_Stub();
		$provider         = static function () use ( $translating_stub ) {
			return $translating_stub;
		};
		$map              = static function ( $attributes ) {
			$attributes['srfm/test-list'] = [ 'tips' ];
			return $attributes;
		};
		add_filter( 'srfm_multilingual_provider', $provider, 20 );
		add_filter( 'srfm_translatable_block_attributes', $map );
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );

		$out = String_Translator::get_instance()->translate_form_content( 4245, '<!-- wp:srfm/test-list {"block_id":"lst1","tips":["Bad","",5,"Good"]} /-->' );

		remove_filter( 'srfm_multilingual_provider', $provider, 20 );
		remove_filter( 'srfm_translatable_block_attributes', $map );

		$this->assertStringContainsString( '"tips":["DE:Bad","",5,"DE:Good"]', $out );
	}

	public function test_translate_form_content_keeps_conversational_step_markers() {
		$translating_stub = new Srfm_String_Translator_Translating_Stub();
		$provider         = static function () use ( $translating_stub ) {
			return $translating_stub;
		};
		add_filter( 'srfm_multilingual_provider', $provider, 20 );
		$this->reset_singleton( \SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager::class );

		// Markers injected the way Pro's conversational renderer does, before translation.
		$content = '<!-- wp:srfm/input {"block_id":"q1","label":"Name"} /-->' . "\n\n"
			. '<!-- wp:srfm/address {"block_id":"ad1","label":"Address"} --><div class="srfm-address">'
			. '<!-- wp:srfm/input {"block_id":"q2","label":"City"} /--></div><!-- /wp:srfm/address -->'
			. '<!-- wp:srfm/email {"block_id":"q3","label":"Email"} /-->';
		$marked  = (string) preg_replace( '/(-->\s*)/', '$1<!-- wp:srfm/cf-break /-->', $content );

		$out = String_Translator::get_instance()->translate_form_content( 4246, $marked );

		remove_filter( 'srfm_multilingual_provider', $provider, 20 );

		$before = explode( '<!-- wp:srfm/cf-break /-->', $marked );
		$after  = explode( '<!-- wp:srfm/cf-break /-->', $out );
		$this->assertCount( count( $before ), $after, 'Every step marker survives.' );
		$names = static function ( $step ) {
			return wp_json_encode( array_column( parse_blocks( $step ), 'blockName' ) );
		};
		foreach ( $before as $index => $step ) {
			$this->assertSame( $names( $step ), $names( $after[ $index ] ), 'Step ' . $index . ' holds the same blocks.' );
		}
		$this->assertStringContainsString( '"label":"DE:City"', $out, 'Fields inside a wrapper are translated.' );
		$this->assertStringContainsString( '"label":"DE:Email"', $out );
	}
}
