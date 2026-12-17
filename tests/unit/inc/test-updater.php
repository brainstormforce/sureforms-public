<?php
/**
 * Class Test_Updater
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Updater;

class Test_Updater extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'SRFM\Inc\Updater' ) ) {
			$this->markTestSkipped( 'Updater class not available.' );
		}
	}

	/**
	 * A version change notes whether the site already had forms, for the
	 * dashboard's Get started list, and saves the new version.
	 */
	public function test_init() {
		$version = get_option( 'srfm-version' );
		$saved   = \SRFM\Inc\Helper::get_srfm_option( \SRFM\Inc\Get_Started::OPTION_KEY, [] );
		// After the last updater callback, so none of them runs here.
		update_option( 'srfm-version', '2.12.3' );
		\SRFM\Inc\Helper::update_srfm_option( \SRFM\Inc\Get_Started::OPTION_KEY, [] );

		$updater = new Updater();
		$updater->init();

		$this->assertSame( SRFM_VER, get_option( 'srfm-version' ) );
		$this->assertArrayHasKey( 'existing_site', \SRFM\Inc\Helper::get_srfm_option( \SRFM\Inc\Get_Started::OPTION_KEY, [] ) );

		update_option( 'srfm-version', $version );
		\SRFM\Inc\Helper::update_srfm_option( \SRFM\Inc\Get_Started::OPTION_KEY, $saved );
	}

	/**
	 * The updater-callback map must be version-keyed arrays of callables, and must
	 * include the 2.12.3 entry that clears Elementor's cached page assets so pre-existing
	 * pages pick up the Payment History stylesheet dependency after upgrade.
	 */
	public function test_get_updater_callbacks() {
		$callbacks = Updater::get_instance()->get_updater_callbacks();

		$this->assertIsArray( $callbacks );
		$this->assertArrayHasKey( '2.12.3', $callbacks );
		$this->assertContains(
			'SRFM\Inc\Updater_Callbacks::clear_elementor_page_assets_cache',
			$callbacks['2.12.3'],
			'The 2.12.3 upgrade must clear Elementor page-assets cache.'
		);
		$this->assertContains(
			'SRFM\Inc\Updater_Callbacks::remove_bfcm_2026_sale_bar_data',
			$callbacks['2.14.5'] ?? [],
			'The 2.14.5 upgrade must delete the ended sale bar data.'
		);

		// Every entry is a version key mapping to an array of callables.
		foreach ( $callbacks as $version => $fns ) {
			$this->assertIsString( $version );
			$this->assertIsArray( $fns );
			foreach ( $fns as $fn ) {
				$this->assertIsCallable( $fn, "Updater callback for {$version} must be callable." );
			}
		}
	}

	/**
	 * Upgrading from a version that showed the 2026 sale bar runs its cleanup
	 * through init(), and an install already past the key does not.
	 */
	public function test_init_removes_bfcm_2026_sale_bar_data_on_upgrade() {
		$saved = get_option( 'srfm-version' );

		try {
			update_option( 'srfm_bfcm_2026_banner_stats', [ 'click' => [ 'black-friday' => 1 ] ], false );
			update_option( 'srfm-version', '2.14.5' );
			( new Updater() )->init();
			$this->assertNotFalse( get_option( 'srfm_bfcm_2026_banner_stats' ), 'Not run once the saved version is at the key.' );

			update_option( 'srfm-version', '2.14.3' );
			( new Updater() )->init();
			$this->assertFalse( get_option( 'srfm_bfcm_2026_banner_stats' ), 'Run when upgrading from 2.14.3.' );
		} finally {
			delete_option( 'srfm_bfcm_2026_banner_stats' );
			update_option( 'srfm-version', $saved );
		}
	}
}
