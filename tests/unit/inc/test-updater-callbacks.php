<?php
/**
 * Class Test_Updater_Callbacks
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Updater_Callbacks;

class Test_Updater_Callbacks extends TestCase {

	protected function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'SRFM\Inc\Updater_Callbacks' ) ) {
			$this->markTestSkipped( 'Updater_Callbacks class not available.' );
		}
	}

	/**
	 * manage_empty_global_dynamic_options() must always leave a populated dynamic-block
	 * options array — seeding the defaults when the option is absent, and preserving
	 * existing values (only filling missing keys) when it already exists.
	 */
	public function test_manage_empty_global_dynamic_options() {
		// Absent option → defaults are seeded.
		delete_option( 'srfm_default_dynamic_block_option' );
		Updater_Callbacks::manage_empty_global_dynamic_options();
		$seeded = get_option( 'srfm_default_dynamic_block_option' );
		$this->assertIsArray( $seeded );
		$this->assertNotEmpty( $seeded, 'Defaults must be seeded when the option is absent.' );

		// Existing option → a custom value is preserved (missing keys only are filled).
		update_option( 'srfm_default_dynamic_block_option', [ 'srfm_custom_key' => 'keep-me' ] );
		Updater_Callbacks::manage_empty_global_dynamic_options();
		$merged = get_option( 'srfm_default_dynamic_block_option' );
		$this->assertIsArray( $merged );
		$this->assertSame( 'keep-me', $merged['srfm_custom_key'], 'Existing values must be preserved.' );

		delete_option( 'srfm_default_dynamic_block_option' );
	}

	/**
	 * When Elementor is not active the callback must be a safe no-op — no fatal from
	 * touching Elementor APIs, and it must not error when there is nothing to clear.
	 */
	public function test_clear_elementor_page_assets_cache_noops_without_elementor() {
		if ( class_exists( '\Elementor\Plugin' ) ) {
			$this->markTestSkipped( 'Elementor is active; no-op-without-Elementor path is not exercised.' );
		}

		// Should simply return without error.
		Updater_Callbacks::clear_elementor_page_assets_cache();
		$this->assertFalse( class_exists( '\Elementor\Plugin' ) );
	}

	/**
	 * When Elementor is active the callback must drop every `_elementor_page_assets`
	 * meta row so Elementor regenerates it (with the new stylesheet dependency) on the
	 * next render.
	 */
	public function test_clear_elementor_page_assets_cache_clears_meta() {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			$this->markTestSkipped( 'Elementor is not active in this test environment.' );
		}

		$post_id = wp_insert_post(
			[
				'post_title'  => 'Elementor Assets Page',
				'post_status' => 'publish',
			]
		);
		update_post_meta( $post_id, '_elementor_page_assets', [ 'styles' => [ 'x' ] ] );
		$this->assertNotEmpty( get_post_meta( $post_id, '_elementor_page_assets', true ) );

		Updater_Callbacks::clear_elementor_page_assets_cache();

		$this->assertEmpty(
			get_post_meta( $post_id, '_elementor_page_assets', true ),
			'_elementor_page_assets must be cleared so Elementor regenerates it.'
		);

		wp_delete_post( $post_id, true );
	}

	/**
	 * The ended 2026 sale bar's stored counts and per-user flags are deleted on
	 * upgrade, for every user, and nothing else is touched.
	 */
	public function test_remove_bfcm_2026_sale_bar_data() {
		$keys  = [ 'srfm_dismissed_promotion', 'srfm_bfcm_2026_banner_seen', 'srfm_bfcm_2026_banner_clicked' ];
		$users = [
			wp_create_user( 'srfm_bfcm_cleanup_a', wp_generate_password(), 'srfm-bfcm-a@example.com' ),
			wp_create_user( 'srfm_bfcm_cleanup_b', wp_generate_password(), 'srfm-bfcm-b@example.com' ),
		];
		update_option( 'srfm_bfcm_2026_banner_stats', [ 'click' => [ 'black-friday' => 3 ] ], false );
		foreach ( $users as $user_id ) {
			foreach ( $keys as $key ) {
				update_user_meta( $user_id, $key, 'black-friday' );
			}
			update_user_meta( $user_id, 'srfm_unrelated_meta', 'keep' );
		}

		try {
			// Fill the meta cache, so a delete that skips the cache clear fails.
			foreach ( $users as $user_id ) {
				get_user_meta( $user_id );
			}

			Updater_Callbacks::remove_bfcm_2026_sale_bar_data();
			Updater_Callbacks::remove_bfcm_2026_sale_bar_data(); // A rerun is harmless.

			$this->assertFalse( get_option( 'srfm_bfcm_2026_banner_stats' ), 'Stats option must be deleted.' );
			foreach ( $users as $user_id ) {
				foreach ( $keys as $key ) {
					$this->assertSame( [], get_user_meta( $user_id, $key ), "{$key} must be deleted for user {$user_id}." );
				}
				$this->assertSame( 'keep', get_user_meta( $user_id, 'srfm_unrelated_meta', true ) );
			}
		} finally {
			delete_option( 'srfm_bfcm_2026_banner_stats' );
			require_once ABSPATH . 'wp-admin/includes/user.php';
			foreach ( $users as $user_id ) {
				wp_delete_user( $user_id );
			}
		}
	}
}
