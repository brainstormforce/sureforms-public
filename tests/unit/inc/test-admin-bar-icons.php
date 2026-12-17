<?php
/**
 * Admin bar nodes use core's SVG icons when WordPress has them (7.2+).
 *
 * @package sureforms
 */

use SRFM\Inc\Generate_Form_Markup;
use SRFM\Inc\Helper;
use SRFM\Inc\Post_Types;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class Test_Admin_Bar_Icons extends TestCase {

	/**
	 * @var int[]
	 */
	private $cleanup = [];

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		add_filter( 'show_admin_bar', '__return_true' );
		wp_set_current_user( (int) self::factory_admin() );
	}

	public function tear_down() {
		foreach ( $this->cleanup as $id ) {
			wp_delete_post( $id, true );
		}
		remove_filter( 'show_admin_bar', '__return_true' );
		unset( $GLOBALS['show_admin_bar'], $GLOBALS['post'] );
		parent::tear_down();
	}

	public function test_fallback_is_the_dashicon_when_the_icon_is_not_registered() {
		$icon = Helper::admin_bar_icon( 'srfm-test/not-registered', 'dashicons-edit' );

		$this->assertFalse( $icon['icon'] );
		$this->assertStringContainsString( 'ab-icon dashicons dashicons-edit', $icon['prefix'] );
	}

	public function test_edit_form_node_uses_the_core_pencil_icon() {
		$this->require_icon( 'core-admin/pencil' );

		$form_id          = $this->form();
		$GLOBALS['post'] = get_post( $form_id );
		// A form editor screen left by an earlier test would show "View Form" instead.
		set_current_screen( 'front' );
		$bar = new WP_Admin_Bar();
		Post_Types::get_instance()->add_edit_form_to_admin_bar_menu( $bar );
		$node = $bar->get_node( 'edit-form' );

		$this->assertNotNull( $node );
		$this->assertSame( 'core-admin/pencil', $node->icon ?? null );
		$this->assertStringNotContainsString( 'dashicons', (string) $node->title );
		$this->assertStringContainsString( 'Edit Form', (string) $node->title );
	}

	public function test_entries_node_uses_the_core_table_icon() {
		$this->require_icon( 'core-admin/table' );

		$registry = new ReflectionProperty( Generate_Form_Markup::class, 'rendered_form_ids' );
		$registry->setAccessible( true );
		$previous = $registry->getValue();
		$registry->setValue( null, [ $this->form() => true ] );

		$bar = new WP_Admin_Bar();
		Generate_Form_Markup::get_instance()->add_entries_admin_bar_node( $bar );
		$registry->setValue( null, $previous );
		$node = $bar->get_node( 'srfm-entries' );

		$this->assertNotNull( $node );
		$this->assertSame( 'core-admin/table', $node->icon ?? null );
		$this->assertStringNotContainsString( 'dashicons', (string) $node->title );
	}

	/**
	 * @param string $name Icon name.
	 */
	private function require_icon( $name ) {
		if ( ! class_exists( 'WP_Icons_Registry' ) || ! WP_Icons_Registry::get_instance()->is_registered( $name ) ) {
			$this->markTestSkipped( "{$name} is not registered on this WordPress version." );
		}
	}

	/**
	 * @return int
	 */
	private function form() {
		$id              = (int) wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Admin bar form',
			]
		);
		$this->cleanup[] = $id;
		return $id;
	}

	/**
	 * @return int
	 */
	private static function factory_admin() {
		$existing = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
		return $existing ? (int) $existing[0] : (int) wp_insert_user(
			[
				'user_login' => 'srfm_icons_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_icons_' . wp_rand() . '@example.com',
				'role'       => 'administrator',
			]
		);
	}
}
