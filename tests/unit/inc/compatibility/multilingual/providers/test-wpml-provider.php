<?php
/**
 * Class Test_Wpml_Provider
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Compatibility\Multilingual\Providers\WPML_Provider;

/**
 * Test double that forces is_active() to return true so we can exercise the
 * WPML branch without booting a real WPML install in the test environment.
 */
class Srfm_Active_Wpml_Provider extends WPML_Provider {
	/**
	 * Always reports active.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return true;
	}
}

/**
 * Tests for the WPML multilingual provider.
 */
class Test_Wpml_Provider extends TestCase {

	/**
	 * Restoring hands the translation controller back to the restored locale, so
	 * text domains loaded only in that locale translate again straight away.
	 */
	public function test_restore_language_resets_the_translation_controller_locale() {
		if ( ! class_exists( 'WP_Translation_Controller' ) ) {
			$this->markTestSkipped( 'WP_Translation_Controller needs WordPress 6.5+.' );
		}
		$language = '';
		$track    = static function ( $code ) use ( &$language ) {
			$language = (string) $code;
		};
		$locale   = static function ( $value ) use ( &$language ) {
			return 'de' === $language ? 'de_DE' : $value;
		};
		add_action( 'wpml_switch_language', $track );
		add_filter( 'locale', $locale );
		add_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );

		$controller = WP_Translation_Controller::get_instance();
		$before     = determine_locale();
		$controller->set_locale( $before );
		$provider = new Srfm_Active_Wpml_Provider();

		$provider->switch_language( 'de' );
		$during = $controller->get_locale();
		// A text domain loaded while switched moves the controller to that locale.
		$controller->set_locale( 'de_DE' );
		$provider->restore_language();
		$after = $controller->get_locale();

		remove_action( 'wpml_switch_language', $track );
		remove_filter( 'locale', $locale );
		remove_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );
		$controller->set_locale( $before );

		$this->assertSame( 'de_DE', $during, 'The controller follows the switched locale.' );
		$this->assertSame( $before, $after, 'The controller returns to the restored locale.' );
	}

	/**
	 * Provider under test (default inactive state).
	 *
	 * @var WPML_Provider
	 */
	protected $provider;

	public function set_up(): void {
		parent::set_up();
		$this->provider = new WPML_Provider();
	}

	public function test_is_active_returns_false_when_wpml_constants_undefined() {
		// The default test environment does not load WPML; constant should be missing.
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && class_exists( '\SitePress' ) ) {
			$this->markTestSkipped( 'WPML appears to be loaded in the test environment.' );
		}

		$this->assertFalse( $this->provider->is_active() );
	}

	public function test_current_language_returns_empty_string_when_inactive() {
		$this->assertSame( '', $this->provider->current_language() );
	}

	public function test_default_language_returns_empty_string_when_inactive() {
		$this->assertSame( '', $this->provider->default_language() );
	}

	public function test_register_string_does_nothing_when_inactive() {
		$before = did_action( 'wpml_register_single_string' );

		$this->provider->register_string( 'test_name', 'test_value' );

		$after = did_action( 'wpml_register_single_string' );

		$this->assertSame( $before, $after );
	}

	public function test_translate_returns_original_when_inactive() {
		$this->assertSame( 'Hello', $this->provider->translate( 'Hello', 'x' ) );
	}

	public function test_switch_language_does_nothing_when_inactive() {
		$before = did_action( 'wpml_switch_language' );

		$this->provider->switch_language( 'de' );

		$after = did_action( 'wpml_switch_language' );

		$this->assertSame( $before, $after );
	}

	public function test_restore_language_does_nothing_when_inactive() {
		$before = did_action( 'wpml_switch_language' );

		$this->provider->restore_language();

		$after = did_action( 'wpml_switch_language' );

		$this->assertSame( $before, $after );
	}

	public function test_register_string_fires_wpml_action_when_active() {
		$captured = [];
		$spy      = static function ( $domain, $name, $value ) use ( &$captured ) {
			$captured[] = [ $domain, $name, $value ];
		};
		add_action( 'wpml_register_single_string', $spy, 10, 3 );

		$provider = new Srfm_Active_Wpml_Provider();
		$provider->register_string( 'test_name', 'test_value' );

		remove_action( 'wpml_register_single_string', $spy, 10 );

		$this->assertCount( 1, $captured );
		$this->assertSame( [ 'sureforms', 'test_name', 'test_value' ], $captured[0] );
	}

	public function test_translate_applies_wpml_filter_when_active() {
		$filter = static function ( $value ) {
			return is_string( $value ) ? strtoupper( $value ) : $value;
		};
		add_filter( 'wpml_translate_single_string', $filter, 10, 1 );

		$provider = new Srfm_Active_Wpml_Provider();
		$result   = $provider->translate( 'hello', 'x' );

		remove_filter( 'wpml_translate_single_string', $filter, 10 );

		$this->assertSame( 'HELLO', $result );
	}

	public function test_switch_and_restore_language_maintain_stack() {
		$captured = [];
		$spy      = static function ( $language ) use ( &$captured ) {
			$captured[] = $language;
		};
		add_action( 'wpml_switch_language', $spy, 10, 1 );
		add_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );

		$provider = new Srfm_Active_Wpml_Provider();

		$provider->switch_language( 'de' );
		$provider->switch_language( 'fr' );
		$provider->restore_language();
		$provider->restore_language();

		remove_action( 'wpml_switch_language', $spy, 10 );
		remove_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );

		// Two switches followed by two restores -> four total action firings.
		$this->assertCount( 4, $captured );

		// First two should be the languages we switched to, in order.
		$this->assertSame( 'de', $captured[0] );
		$this->assertSame( 'fr', $captured[1] );

		// Restores should pop in LIFO order: first restore returns to whatever was
		// current when 'fr' was pushed, second restore returns to whatever was current
		// when 'de' was pushed. With no real WPML those are empty strings.
		$this->assertSame( '', $captured[2] );
		$this->assertSame( '', $captured[3] );
	}

	public function test_render_language_switcher_returns_empty_when_inactive() {
		$result = $this->provider->render_language_switcher();
		$this->assertSame( '', $result );
	}

	public function test_render_language_switcher_builds_list_from_wpml_active_languages() {
		$active = new Srfm_Active_Wpml_Provider();

		$listener = static function () {
			return [
				'en' => [
					'language_code' => 'en',
					'native_name'   => 'English',
					'url'           => 'https://example.test/',
					'active'        => 1,
				],
				'hi' => [
					'language_code' => 'hi',
					'native_name'   => 'हिन्दी',
					'url'           => 'https://example.test/?lang=hi',
					'active'        => 0,
				],
			];
		};
		add_filter( 'wpml_active_languages', $listener );

		$html = $active->render_language_switcher();

		remove_filter( 'wpml_active_languages', $listener );

		$this->assertStringContainsString( 'srfm-lang-switcher-list', $html );
		$this->assertStringContainsString( 'srfm-lang-item-current', $html );
		$this->assertStringContainsString( 'href="https://example.test/?lang=hi"', $html );
		$this->assertStringContainsString( 'English', $html );
		$this->assertStringContainsString( 'हिन्दी', $html );
	}

	public function test_render_language_switcher_returns_empty_with_fewer_than_two_languages() {
		$active = new Srfm_Active_Wpml_Provider();

		$listener = static function () {
			return [
				'en' => [
					'language_code' => 'en',
					'native_name'   => 'English',
					'url'           => 'https://example.test/',
					'active'        => 1,
				],
			];
		};
		add_filter( 'wpml_active_languages', $listener );

		$html = $active->render_language_switcher();

		remove_filter( 'wpml_active_languages', $listener );

		$this->assertSame( '', $html );
	}

	public function test_get_active_languages() {
		$active = new Srfm_Active_Wpml_Provider();
		$method = new \ReflectionMethod( $active, 'get_active_languages' );
		$method->setAccessible( true );

		// Prefer the WPML filter when it returns data.
		$listener = static function () {
			return [
				'en' => [
					'language_code' => 'en',
					'native_name'   => 'English',
					'url'           => 'https://example.test/',
					'active'        => 1,
				],
			];
		};
		add_filter( 'wpml_active_languages', $listener );

		$languages = $method->invoke( $active );

		remove_filter( 'wpml_active_languages', $listener );

		$this->assertIsArray( $languages );
		$this->assertArrayHasKey( 'en', $languages );
		$this->assertSame( 'English', $languages['en']['native_name'] );

		// When the WPML filter returns empty AND no SitePress is available, fall
		// back to an empty array gracefully.
		$empty = $method->invoke( $active );
		$this->assertIsArray( $empty );
	}

	public function test_supports_packages() {
		// Inactive provider never supports packages.
		$this->assertFalse( $this->provider->supports_packages() );

		$active = new Srfm_Active_Wpml_Provider();

		// Active but without the WPML String Package action -> no package support.
		$this->assertFalse( $active->supports_packages() );

		// Active AND the package action present -> supports packages.
		$noop = static function () {};
		add_action( 'wpml_register_string', $noop );
		$this->assertTrue( $active->supports_packages() );
		remove_action( 'wpml_register_string', $noop );
	}

	public function test_start_package() {
		$noop = static function () {};
		add_action( 'wpml_register_string', $noop );

		$captured = [];
		$spy      = static function ( $package ) use ( &$captured ) {
			$captured[] = $package;
		};
		add_action( 'wpml_start_string_package_registration', $spy, 10, 1 );

		$provider = new Srfm_Active_Wpml_Provider();
		$package  = [
			'kind' => 'SureForms Form',
			'name' => '7',
		];
		$provider->start_package( $package );

		remove_action( 'wpml_start_string_package_registration', $spy, 10 );
		remove_action( 'wpml_register_string', $noop );

		$this->assertCount( 1, $captured );
		$this->assertSame( $package, $captured[0] );
	}

	public function test_finish_package() {
		$noop = static function () {};
		add_action( 'wpml_register_string', $noop );

		$captured = [];
		$spy      = static function ( $package ) use ( &$captured ) {
			$captured[] = $package;
		};
		add_action( 'wpml_delete_unused_package_strings', $spy, 10, 1 );

		$provider = new Srfm_Active_Wpml_Provider();
		$package  = [
			'kind' => 'SureForms Form',
			'name' => '7',
		];
		$provider->finish_package( $package );

		remove_action( 'wpml_delete_unused_package_strings', $spy, 10 );
		remove_action( 'wpml_register_string', $noop );

		$this->assertCount( 1, $captured );
		$this->assertSame( $package, $captured[0] );
	}

	public function test_register_package_string() {
		$captured = [];
		$spy      = static function ( $value, $name, $package, $title, $type ) use ( &$captured ) {
			$captured[] = [ $value, $name, $package, $title, $type ];
		};
		add_action( 'wpml_register_string', $spy, 10, 5 );

		$provider = new Srfm_Active_Wpml_Provider();
		$package  = [
			'kind' => 'SureForms Form',
			'name' => '7',
		];
		$provider->register_package_string( $package, 'submit_button', 'Send' );

		remove_action( 'wpml_register_string', $spy, 10 );

		$this->assertCount( 1, $captured );
		$this->assertSame( 'Send', $captured[0][0] );
		$this->assertSame( 'submit_button', $captured[0][1] );
		$this->assertSame( $package, $captured[0][2] );
		// Title defaults to the name when not supplied.
		$this->assertSame( 'submit_button', $captured[0][3] );
		$this->assertSame( 'LINE', $captured[0][4] );
	}

	public function test_register_package_string_does_nothing_without_package_support() {
		$before = did_action( 'wpml_register_string' );

		$provider = new Srfm_Active_Wpml_Provider();
		$provider->register_package_string(
			[
				'kind' => 'SureForms Form',
				'name' => '7',
			],
			'submit_button',
			'Send'
		);

		$after = did_action( 'wpml_register_string' );

		// No package action registered -> supports_packages() is false -> no-op.
		$this->assertSame( $before, $after );
	}

	public function test_translate_package_string() {
		$noop = static function () {};
		add_action( 'wpml_register_string', $noop );

		$filter = static function ( $value ) {
			return is_string( $value ) ? strtoupper( $value ) : $value;
		};
		add_filter( 'wpml_translate_string', $filter, 10, 1 );

		$provider = new Srfm_Active_Wpml_Provider();
		$result   = $provider->translate_package_string(
			[
				'kind' => 'SureForms Form',
				'name' => '7',
			],
			'submit_button',
			'send'
		);

		remove_filter( 'wpml_translate_string', $filter, 10 );
		remove_action( 'wpml_register_string', $noop );

		$this->assertSame( 'SEND', $result );
	}

	public function test_translate_package_string_returns_original_without_package_support() {
		$provider = new Srfm_Active_Wpml_Provider();

		// No package action registered -> supports_packages() is false -> returns input.
		$this->assertSame(
			'Send',
			$provider->translate_package_string(
				[
					'kind' => 'SureForms Form',
					'name' => '7',
				],
				'submit_button',
				'Send'
			)
		);
	}

	public function test_delete_package() {
		// Package support required: an inactive/no-package provider fires nothing.
		$before = did_action( 'wpml_delete_package' );
		$this->provider->delete_package(
			[
				'kind' => 'SureForms Form',
				'name' => '7',
			]
		);
		$this->assertSame( $before, did_action( 'wpml_delete_package' ), 'No package support -> no deletion action.' );

		// Active provider with the package API present -> fires wpml_delete_package
		// with the package name + kind.
		$noop = static function () {};
		add_action( 'wpml_register_string', $noop );

		$captured = [];
		$spy      = static function ( $name, $kind ) use ( &$captured ) {
			$captured[] = [ $name, $kind ];
		};
		add_action( 'wpml_delete_package', $spy, 10, 2 );

		$provider = new Srfm_Active_Wpml_Provider();
		$provider->delete_package(
			[
				'kind' => 'SureForms Form',
				'name' => '7',
			]
		);

		// A descriptor missing name must not fire the action.
		$provider->delete_package( [ 'kind' => 'SureForms Form' ] );
		// A descriptor missing kind must not fire the action either.
		$provider->delete_package( [ 'name' => '7' ] );

		remove_action( 'wpml_delete_package', $spy, 10 );
		remove_action( 'wpml_register_string', $noop );

		$this->assertSame( [ [ '7', 'SureForms Form' ] ], $captured );
	}

	public function test_guess_current_url() {
		$active = new Srfm_Active_Wpml_Provider();
		$method = new \ReflectionMethod( $active, 'guess_current_url' );
		$method->setAccessible( true );

		$original_uri               = $_SERVER['REQUEST_URI'] ?? null;
		$_SERVER['REQUEST_URI']     = '/form/6/?lang=hi';
		$url                        = $method->invoke( $active );

		if ( null === $original_uri ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $original_uri;
		}

		$this->assertIsString( $url );
		$this->assertStringContainsString( '/form/6/', $url );
	}

	public function test_switch_and_restore_language_reload_text_domains_when_the_locale_changes() {
		global $l10n;
		$language = '';
		$track    = static function ( $code ) use ( &$language ) {
			$language = (string) $code;
		};
		// WPML reports the switched language's locale through the 'locale' filter.
		$locale  = static function ( $value ) use ( &$language ) {
			return 'de' === $language ? 'de_DE' : $value;
		};
		$domains = static function ( $list ) {
			$list['srfm_test_domain'] = 'sureforms/languages';
			return $list;
		};
		// A default locale that differs from the one WPML's switch reports.
		$languages = static function () {
			return [ 'de' => [ 'default_locale' => 'en_US' ] ];
		};
		add_action( 'wpml_switch_language', $track );
		add_filter( 'locale', $locale );
		add_filter( 'srfm_multilingual_text_domains', $domains );
		add_filter( 'wpml_active_languages', $languages );

		$provider                     = new Srfm_Active_Wpml_Provider();
		$l10n['srfm_test_domain']     = new MO();
		$l10n['srfm_unlisted_domain'] = new MO();

		$provider->switch_language( 'de' );
		$after_switch = is_textdomain_loaded( 'srfm_test_domain' );
		$unlisted     = is_textdomain_loaded( 'srfm_unlisted_domain' );
		$wpml_locale  = determine_locale();

		$l10n['srfm_test_domain'] = new MO();
		$provider->restore_language();
		$after_restore = is_textdomain_loaded( 'srfm_test_domain' );

		remove_action( 'wpml_switch_language', $track );
		remove_filter( 'locale', $locale );
		remove_filter( 'srfm_multilingual_text_domains', $domains );
		remove_filter( 'wpml_active_languages', $languages );
		unset( $l10n['srfm_test_domain'], $l10n['srfm_unlisted_domain'] );

		$this->assertSame( 'de_DE', $wpml_locale, 'The locale WPML switched to is kept.' );
		$this->assertFalse( $after_switch, 'Translations loaded for the old locale are dropped on switch.' );
		$this->assertFalse( $unlisted, 'A text domain outside the filter is reloaded too.' );
		$this->assertFalse( $after_restore, 'Translations loaded for the switched locale are dropped on restore.' );
	}

	public function test_switch_language_keeps_text_domains_when_the_locale_is_unchanged() {
		global $l10n;
		$domains = static function ( $list ) {
			$list['srfm_test_domain'] = 'sureforms/languages';
			return $list;
		};
		add_filter( 'srfm_multilingual_text_domains', $domains );
		add_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );

		$provider                 = new Srfm_Active_Wpml_Provider();
		$l10n['srfm_test_domain'] = new MO();

		$provider->switch_language( 'de' );
		$loaded = is_textdomain_loaded( 'srfm_test_domain' );
		$provider->restore_language();

		remove_filter( 'srfm_multilingual_text_domains', $domains );
		remove_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );
		unset( $l10n['srfm_test_domain'] );

		$this->assertTrue( $loaded );
	}

	public function test_switch_language_switches_the_wordpress_locale_when_wpml_does_not() {
		global $l10n;
		// The user's own locale, which WPML's switch does not change.
		$user_locale = static function () {
			return 'de_DE';
		};
		$languages   = static function () {
			return [ 'en' => [ 'default_locale' => 'en_US' ] ];
		};
		$domains     = static function ( $list ) {
			$list['srfm_test_domain'] = 'sureforms/languages';
			return $list;
		};
		add_filter( 'locale', $user_locale, 1 );
		add_filter( 'wpml_active_languages', $languages );
		add_filter( 'srfm_multilingual_text_domains', $domains );

		$provider                 = new Srfm_Active_Wpml_Provider();
		$l10n['srfm_test_domain'] = new MO();

		$provider->switch_language( 'en' );
		$switched = determine_locale();
		$reloaded = ! is_textdomain_loaded( 'srfm_test_domain' );
		$provider->restore_language();
		$restored = determine_locale();

		remove_filter( 'locale', $user_locale, 1 );
		remove_filter( 'wpml_active_languages', $languages );
		remove_filter( 'srfm_multilingual_text_domains', $domains );
		unset( $l10n['srfm_test_domain'] );

		$this->assertSame( 'en_US', $switched );
		$this->assertTrue( $reloaded, 'Translations are reloaded for the switched locale.' );
		$this->assertSame( 'de_DE', $restored );
	}

	/**
	 * Languages the test site has, without a locale so only WPML's own switch applies.
	 *
	 * @return array<string,array<string,string>>
	 */
	public function active_languages() {
		return [
			'de' => [ 'language_code' => 'de' ],
			'fr' => [ 'language_code' => 'fr' ],
		];
	}

	/**
	 * WordPress' own strings and those of a plugin SureForms knows nothing about are
	 * translated in the switched language, and in the request's language again afterwards.
	 */
	public function test_switch_language_translates_every_text_domain() {
		if ( ! class_exists( 'WP_Translation_Controller' ) ) {
			$this->markTestSkipped( 'PHP translation files need WordPress 6.5+.' );
		}
		global $wp_textdomain_registry;

		$dir   = trailingslashit( get_temp_dir() ) . 'srfm-l10n-' . wp_generate_password( 8, false );
		$files = [];
		wp_mkdir_p( $dir );
		foreach ( [ 'fr_FR' => 'Bonjour', 'de_DE' => 'Hallo' ] as $code => $word ) {
			foreach ( [ "$code", "srfm-other-plugin-$code" ] as $name ) {
				$files[] = "$dir/$name.l10n.php";
				file_put_contents( "$dir/$name.l10n.php", "<?php return [ 'messages' => [ 'srfm hello' => '$word' ] ];" );
			}
		}

		$language = 'fr';
		$track    = static function ( $code ) use ( &$language ) {
			$language = '' === (string) $code ? 'fr' : (string) $code;
		};
		$current  = static function () use ( &$language ) {
			return $language;
		};
		$locale   = static function () use ( &$language ) {
			return 'de' === $language ? 'de_DE' : 'fr_FR';
		};
		$core     = static function ( $file, $domain ) use ( $dir ) {
			return 'default' === $domain ? $dir . '/' . basename( $file ) : $file;
		};
		add_action( 'wpml_switch_language', $track );
		add_filter( 'wpml_current_language', $current );
		add_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );
		add_filter( 'locale', $locale );
		add_filter( 'load_textdomain_mofile', $core, 10, 2 );
		$wp_textdomain_registry->set_custom_path( 'srfm-other-plugin', $dir );
		load_default_textdomain();

		$read   = static function () {
			return [ __( 'srfm hello' ), __( 'srfm hello', 'srfm-other-plugin' ) ];
		};
		$before = $read();

		$provider = new Srfm_Active_Wpml_Provider();
		$provider->switch_language( 'de' );
		$during = $read();
		$provider->restore_language();
		$after = $read();

		remove_action( 'wpml_switch_language', $track );
		remove_filter( 'wpml_current_language', $current );
		remove_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );
		remove_filter( 'locale', $locale );
		remove_filter( 'load_textdomain_mofile', $core, 10 );
		unload_textdomain( 'srfm-other-plugin' );
		unload_textdomain( 'default' );
		load_default_textdomain();
		WP_Translation_Controller::get_instance()->set_locale( determine_locale() );
		array_map( 'unlink', $files );
		rmdir( $dir );

		$this->assertSame( [ 'Bonjour', 'Bonjour' ], $before );
		$this->assertSame( [ 'Hallo', 'Hallo' ], $during );
		$this->assertSame( [ 'Bonjour', 'Bonjour' ], $after );
	}

	/**
	 * The WordPress locale is restored before WPML's language, so a callback on the locale
	 * change cannot override the restored language.
	 */
	public function test_restore_language_undoes_the_switch_in_reverse_order() {
		$order       = [];
		$user_locale = static function () {
			return 'de_DE';
		};
		$languages   = static function () {
			return [ 'en' => [ 'default_locale' => 'en_US' ] ];
		};
		$language    = static function () use ( &$order ) {
			$order[] = 'language';
		};
		$locale      = static function () use ( &$order ) {
			$order[] = 'locale';
		};
		add_filter( 'locale', $user_locale, 1 );
		add_filter( 'wpml_active_languages', $languages );
		add_action( 'wpml_switch_language', $language );
		add_action( 'switch_locale', $locale );
		add_action( 'restore_previous_locale', $locale );

		$provider = new Srfm_Active_Wpml_Provider();
		$provider->switch_language( 'en' );
		$provider->restore_language();

		remove_filter( 'locale', $user_locale, 1 );
		remove_filter( 'wpml_active_languages', $languages );
		remove_action( 'wpml_switch_language', $language );
		remove_action( 'switch_locale', $locale );
		remove_action( 'restore_previous_locale', $locale );

		$this->assertSame( [ 'language', 'locale', 'locale', 'language' ], $order );
	}

	/**
	 * A language the site does not have switches nothing, and its restore does not undo
	 * the switch around it.
	 */
	public function test_switch_language_ignores_a_language_the_site_does_not_have() {
		$captured = [];
		$spy      = static function ( $language ) use ( &$captured ) {
			$captured[] = $language;
		};
		add_action( 'wpml_switch_language', $spy );
		add_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );

		$provider = new Srfm_Active_Wpml_Provider();
		$provider->switch_language( 'de' );
		foreach ( [ 'xx', '', "de\n" ] as $unknown ) {
			$provider->switch_language( $unknown );
			$provider->restore_language();
		}
		$inside = $captured;
		$provider->restore_language();

		remove_action( 'wpml_switch_language', $spy );
		remove_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );

		$this->assertSame( [ 'de' ], $inside );
		$this->assertSame( [ 'de', '' ], $captured );
	}

	/**
	 * The reload reads SureForms' translations from the folder `srfm_languages_directory` sets.
	 *
	 * @dataProvider languages_directory_provider
	 * @param string $directory Filtered folder.
	 * @param string $expected  Folder relative to the plugins folder; '' for SureForms' own.
	 */
	public function test_languages_folder( $directory, $expected ) {
		$filter   = static function () use ( $directory ) {
			return $directory;
		};
		$language = '';
		$track    = static function ( $code ) use ( &$language ) {
			$language = (string) $code;
		};
		$locale   = static function ( $value ) use ( &$language ) {
			return 'de' === $language ? 'de_DE' : $value;
		};
		$folder   = '';
		$capture  = static function ( $domains ) use ( &$folder ) {
			$folder = $domains['sureforms'];
			return $domains;
		};
		add_filter( 'srfm_languages_directory', $filter );
		add_action( 'wpml_switch_language', $track );
		add_filter( 'locale', $locale );
		add_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );
		add_filter( 'srfm_multilingual_text_domains', $capture );

		$provider = new Srfm_Active_Wpml_Provider();
		$provider->switch_language( 'de' );
		$provider->restore_language();

		remove_filter( 'srfm_languages_directory', $filter );
		remove_action( 'wpml_switch_language', $track );
		remove_filter( 'locale', $locale );
		remove_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );
		remove_filter( 'srfm_multilingual_text_domains', $capture );

		$this->assertSame( '' !== $expected ? $expected : dirname( plugin_basename( SRFM_FILE ) ) . '/languages', $folder );
	}

	/**
	 * Folders inside the plugins folder, inside wp-content, and outside both.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function languages_directory_provider() {
		return [
			'plugins folder'     => [ WP_PLUGIN_DIR . '/my-site/languages/', 'my-site/languages' ],
			'wp-content'         => [ dirname( WP_PLUGIN_DIR ) . '/languages/custom/', '../languages/custom' ],
			'outside wp-content' => [ '/srv/translations/', '' ],
		];
	}

	/**
	 * WPML String Translation swaps in its own loaders for the new language while it
	 * switches. They know translation files WordPress does not look for, so they are kept.
	 */
	public function test_switch_language_keeps_translations_wpml_replaced() {
		global $l10n;
		$language = '';
		$loaders  = [
			'default'            => new MO(),
			'srfm_wpml_domain'   => new MO(),
		];
		$original = $l10n;
		$track    = static function ( $code ) use ( &$language, $loaders ) {
			global $l10n;
			$language = (string) $code;
			$l10n     = array_merge( $l10n, $loaders );
		};
		$locale   = static function ( $value ) use ( &$language ) {
			return 'de' === $language ? 'de_DE' : $value;
		};
		$l10n['srfm_wpml_domain']  = new MO();
		$l10n['srfm_stale_domain'] = new MO();
		add_action( 'wpml_switch_language', $track );
		add_filter( 'locale', $locale );
		add_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );

		$provider = new Srfm_Active_Wpml_Provider();
		$provider->switch_language( 'de' );
		$during = $l10n;
		$provider->restore_language();

		remove_action( 'wpml_switch_language', $track );
		remove_filter( 'locale', $locale );
		remove_filter( 'wpml_active_languages', [ $this, 'active_languages' ] );
		$l10n = $original;

		$this->assertSame( $loaders['default'], $during['default'] ?? null );
		$this->assertSame( $loaders['srfm_wpml_domain'], $during['srfm_wpml_domain'] ?? null );
		$this->assertArrayNotHasKey( 'srfm_stale_domain', $during, 'A domain the switch left alone is reloaded.' );
	}
}
