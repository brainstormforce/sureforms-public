<?php
/**
 * Class Test_Multilingual_Manager
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Compatibility\Multilingual\Multilingual_Manager;
use SRFM\Inc\Compatibility\Multilingual\Providers\Null_Provider;
use SRFM\Inc\Compatibility\Multilingual\Providers\Provider;

/**
 * Stub provider used to verify the srfm_multilingual_provider filter override path.
 */
class Srfm_Stub_Multilingual_Provider implements Provider {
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
		// No-op stub.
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
		return $value;
	}

	public function delete_package( array $package ): void {
		unset( $package );
	}
}

/**
 * Subclass used to obtain fresh manager instances without polluting the global singleton.
 */
class Srfm_Test_Multilingual_Manager extends Multilingual_Manager {
	// Inherits constructor; instantiated directly to bypass get_instance() caching.
}

/**
 * Tests for Multilingual_Manager.
 */
class Test_Multilingual_Manager extends TestCase {

	public function test_get_instance_returns_singleton() {
		$a = Multilingual_Manager::get_instance();
		$b = Multilingual_Manager::get_instance();

		$this->assertSame( $a, $b );
		$this->assertInstanceOf( Multilingual_Manager::class, $a );
	}

	public function test_provider_returns_null_provider_when_wpml_inactive() {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && class_exists( '\SitePress' ) ) {
			$this->markTestSkipped( 'WPML appears to be loaded in the test environment.' );
		}

		$manager = new Srfm_Test_Multilingual_Manager();
		$this->assertInstanceOf( Null_Provider::class, $manager->provider() );
	}

	public function test_srfm_multilingual_provider_filter_overrides_default() {
		$stub   = new Srfm_Stub_Multilingual_Provider();
		$filter = static function () use ( $stub ) {
			return $stub;
		};
		add_filter( 'srfm_multilingual_provider', $filter, 10, 1 );

		$manager = new Srfm_Test_Multilingual_Manager();

		remove_filter( 'srfm_multilingual_provider', $filter, 10 );

		$this->assertSame( $stub, $manager->provider() );
	}

	public function test_srfm_multilingual_provider_filter_ignores_invalid_value() {
		$filter = static function () {
			return 'not-a-provider';
		};
		add_filter( 'srfm_multilingual_provider', $filter, 10, 1 );

		$manager = new Srfm_Test_Multilingual_Manager();

		remove_filter( 'srfm_multilingual_provider', $filter, 10 );

		// Falls back to the default (Null_Provider when WPML is inactive).
		$this->assertInstanceOf( Provider::class, $manager->provider() );
		$this->assertNotSame( 'not-a-provider', $manager->provider() );
	}

	public function test_resolve_provider_returns_provider_instance() {
		// Indirectly exercise the protected resolve_provider() via the public provider()
		// surface — every instantiation routes through resolve_provider().
		$manager = new Srfm_Test_Multilingual_Manager();
		$this->assertInstanceOf( Provider::class, $manager->provider() );
	}

	/**
	 * A language is known when it is the default, the current, or an active one.
	 */
	public function test_is_known_language() {
		$provider = $this->createMock( Provider::class );
		$provider->method( 'default_language' )->willReturn( 'en' );
		$provider->method( 'current_language' )->willReturn( 'fr' );
		$known = static function ( $language ) use ( $provider ) {
			return Multilingual_Manager::is_known_language( $provider, $language );
		};

		$this->assertTrue( $known( 'en' ) );
		$this->assertTrue( $known( 'fr' ) );
		$this->assertFalse( $known( 'de' ), 'Without a language list only the default and current are known.' );

		$active = static function () {
			return [ 'de' => [] ];
		};
		add_filter( 'wpml_active_languages', $active );
		$listed   = $known( 'de' );
		$unlisted = $known( 'xx' );
		$empty    = $known( '' );
		remove_filter( 'wpml_active_languages', $active );

		$this->assertTrue( $listed );
		$this->assertFalse( $unlisted );
		$this->assertFalse( $empty );
	}

	/**
	 * The callback runs switched, its value is returned, and an exception still switches back.
	 */
	public function test_run_in_language() {
		$calls    = [];
		$provider = $this->createMock( Provider::class );
		$provider->method( 'is_active' )->willReturn( true );
		$provider->method( 'switch_language' )->willReturnCallback(
			static function ( $language ) use ( &$calls ) {
				$calls[] = $language;
			}
		);
		$provider->method( 'restore_language' )->willReturnCallback(
			static function () use ( &$calls ) {
				$calls[] = 'restore';
			}
		);
		$filter = static function () use ( $provider ) {
			return $provider;
		};
		add_filter( 'srfm_multilingual_provider', $filter );
		$manager = new Multilingual_Manager();
		remove_filter( 'srfm_multilingual_provider', $filter );

		$run = static function () use ( &$calls ) {
			$calls[] = 'run';
			return 'value';
		};
		$this->assertSame( 'value', $manager->run_in_language( 'de', $run ) );
		$this->assertSame( [ 'de', 'run', 'restore' ], $calls );

		$calls = [];
		$this->assertSame( 'value', $manager->run_in_language( '', $run ) );
		$this->assertSame( [ 'run' ], $calls );

		$calls = [];
		try {
			$manager->run_in_language(
				'de',
				static function () {
					throw new \RuntimeException( 'failed' );
				}
			);
			$this->fail( 'The exception must reach the caller.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( [ 'de', 'restore' ], $calls );
		}
	}
}
