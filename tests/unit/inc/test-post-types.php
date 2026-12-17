<?php
/**
 * Class Test_Post_Types
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Post_Types;

class Test_Post_Types extends TestCase {

	/**
	 * Meta sanitize filters removed for the duration of a test.
	 *
	 * @var array<string, mixed>
	 */
	private $meta_filter_backup = [];

	protected function setUp(): void {
		parent::setUp();

		/*
		 * register_post_meta() appends a sanitize filter every time it runs, and
		 * filters chain - so with the plugin's own registration already in place,
		 * a test that calls register_post_metas() again sanitizes twice, the second
		 * pass receiving the first pass's output. That turns a rejected non-array
		 * into the defaults array. Production registers once, so clear first and
		 * put the originals back afterwards.
		 */
		foreach ( array_keys( $GLOBALS['wp_filter'] ) as $hook ) {
			if ( 0 === strpos( (string) $hook, 'sanitize_post_meta__srfm' ) ) {
				$this->meta_filter_backup[ $hook ] = $GLOBALS['wp_filter'][ $hook ];
				unset( $GLOBALS['wp_filter'][ $hook ] );
			}
		}
	}

	protected function tearDown(): void {
		foreach ( $this->meta_filter_backup as $hook => $callbacks ) {
			$GLOBALS['wp_filter'][ $hook ] = $callbacks;
		}

		$this->meta_filter_backup = [];

		parent::tearDown();
	}

	/**
	 * Test register_post_metas is callable.
	 */
	public function test_register_post_metas_callable() {
		$post_types = new Post_Types();
		$post_types->register_post_metas();
		$this->assertTrue( true );
	}

	/**
	 * Test sanitize_form_restriction_data sanitizes meta value.
	 */
	public function test_sanitize_form_restriction_data() {
		$post_types = new Post_Types();
		$result = $post_types->sanitize_form_restriction_data( '' );
		$this->assertIsString( $result );
	}

	/**
	 * Test sureforms_normalize_meta_for_rest normalizes confirmation meta.
	 */
	public function test_sureforms_normalize_meta_for_rest() {
		$post_types = new Post_Types();

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Normalize Meta Test',
			]
		);

		// Store confirmation meta with missing boolean fields.
		$confirmation = [
			[
				'id'                => 1,
				'confirmation_type' => 'same page',
				'message'           => '<p>Thank you</p>',
			],
		];
		update_post_meta( $form_id, '_srfm_form_confirmation', $confirmation );

		$post     = get_post( $form_id );
		$response = new WP_REST_Response( [ 'meta' => [ '_srfm_form_confirmation' => [] ] ] );

		$result = $post_types->sureforms_normalize_meta_for_rest( $response, $post );

		$data = $result->get_data();
		$this->assertIsArray( $data['meta']['_srfm_form_confirmation'] );

		/*
		 * hide_copy and hide_download_all are normalized only when an extension
		 * (SureForms Pro) has declared them in the REST schema - adding keys the
		 * schema does not know about makes REST PUT reject the whole object. The
		 * free plugin declares neither, so the item must come back untouched.
		 */
		$this->assertArrayNotHasKey( 'hide_copy', $data['meta']['_srfm_form_confirmation'][0] );
		$this->assertArrayNotHasKey( 'hide_download_all', $data['meta']['_srfm_form_confirmation'][0] );

		// With the properties declared, the same call fills the missing booleans in.
		$registered_backup = $GLOBALS['wp_meta_keys']['post']['sureforms_form']['_srfm_form_confirmation'];

		$GLOBALS['wp_meta_keys']['post']['sureforms_form']['_srfm_form_confirmation']['show_in_rest'] = [
			'schema' => [
				'type'  => 'array',
				'items' => [
					'type'       => 'object',
					'properties' => [
						'hide_copy'         => [ 'type' => 'boolean' ],
						'hide_download_all' => [ 'type' => 'boolean' ],
					],
				],
			],
		];

		try {
			$declared = $post_types->sureforms_normalize_meta_for_rest( new WP_REST_Response( [ 'meta' => [ '_srfm_form_confirmation' => [] ] ] ), $post )->get_data();

			$this->assertFalse( $declared['meta']['_srfm_form_confirmation'][0]['hide_copy'] );
			$this->assertFalse( $declared['meta']['_srfm_form_confirmation'][0]['hide_download_all'] );
		} finally {
			$GLOBALS['wp_meta_keys']['post']['sureforms_form']['_srfm_form_confirmation'] = $registered_backup;
		}

		wp_delete_post( $form_id, true );
	}

	/**
	 * Test sureforms_normalize_meta_for_rest fixes broken SVG data URIs.
	 */
	public function test_sureforms_normalize_meta_for_rest_fixes_svg_data_uri() {
		$post_types = new Post_Types();

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'SVG URI Test',
			]
		);

		// Simulate DOMDocument stripping 'data:' prefix.
		$confirmation = [
			[
				'id'      => 1,
				'message' => '<img src="image/svg+xml;base64,abc123" />',
			],
		];
		update_post_meta( $form_id, '_srfm_form_confirmation', $confirmation );

		$post     = get_post( $form_id );
		$response = new WP_REST_Response( [ 'meta' => [ '_srfm_form_confirmation' => [] ] ] );

		$result = $post_types->sureforms_normalize_meta_for_rest( $response, $post );

		$data = $result->get_data();
		$this->assertStringContainsString( 'data:image/svg+xml;base64', $data['meta']['_srfm_form_confirmation'][0]['message'] );

		wp_delete_post( $form_id, true );
	}

	public function test_register_post_types() {
		if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
			$this->markTestSkipped( 'SRFM_FORMS_POST_TYPE not defined' );
		}

		$post_types = new Post_Types();
		$post_types->register_post_types();

		$this->assertTrue( post_type_exists( SRFM_FORMS_POST_TYPE ) );

		$post_type_obj = get_post_type_object( SRFM_FORMS_POST_TYPE );
		$this->assertTrue( $post_type_obj->public );
		$this->assertTrue( $post_type_obj->show_in_rest );
		$this->assertTrue( post_type_supports( SRFM_FORMS_POST_TYPE, 'title' ) );
		$this->assertTrue( post_type_supports( SRFM_FORMS_POST_TYPE, 'editor' ) );
		$this->assertTrue( post_type_supports( SRFM_FORMS_POST_TYPE, 'custom-fields' ) );
	}

	public function test_register_post_metas() {
		if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
			$this->markTestSkipped( 'SRFM_FORMS_POST_TYPE not defined' );
		}

		$post_types = new Post_Types();
		$post_types->register_post_metas();

		// Verify scalar metas are registered with correct types.
		$expected_metas = [
			'_srfm_use_label_as_placeholder' => 'boolean',
			'_srfm_submit_button_text'       => 'string',
			'_srfm_is_inline_button'         => 'boolean',
			'_srfm_submit_width_backend'     => 'string',
			'_srfm_button_border_radius'     => 'integer',
			'_srfm_submit_alignment'         => 'string',
			'_srfm_submit_alignment_backend' => 'string',
			'_srfm_submit_width'             => 'string',
			'_srfm_inherit_theme_button'     => 'boolean',
			'_srfm_additional_classes'       => 'string',
			'_srfm_submit_type'              => 'string',
			'_srfm_captcha_security_type'    => 'string',
			'_srfm_form_recaptcha'           => 'string',
			'_srfm_is_ai_generated'          => 'boolean',
		];

		foreach ( $expected_metas as $meta_key => $expected_type ) {
			$registered = registered_meta_key_exists( 'post', $meta_key, SRFM_FORMS_POST_TYPE );
			$this->assertTrue( $registered, "Meta key {$meta_key} should be registered." );
		}

		// Verify object metas are registered.
		$this->assertTrue( registered_meta_key_exists( 'post', '_srfm_form_custom_css', SRFM_FORMS_POST_TYPE ), '_srfm_form_custom_css should be registered.' );
		$this->assertTrue( registered_meta_key_exists( 'post', '_srfm_instant_form_settings', SRFM_FORMS_POST_TYPE ), '_srfm_instant_form_settings should be registered.' );
		$this->assertTrue( registered_meta_key_exists( 'post', '_srfm_forms_styling', SRFM_FORMS_POST_TYPE ), '_srfm_forms_styling should be registered.' );
	}

	public function test_register_post_metas_sanitize_callback_for_custom_css() {
		if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
			$this->markTestSkipped( 'SRFM_FORMS_POST_TYPE not defined' );
		}

		$post_types = new Post_Types();
		$post_types->register_post_metas();

		// Custom CSS should strip script tags but preserve safe CSS-related HTML.
		$result = sanitize_meta( '_srfm_form_custom_css', '<style>.test{color:red}</style><script>alert(1)</script>', 'post', SRFM_FORMS_POST_TYPE );
		$this->assertStringNotContainsString( '<script>', $result );

		// An SVG data URI does not take the rules after it, and child combinators stay intact.
		$css    = ".srfm-dropdown{background:url(\"data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg'><path d='M0 0'></svg>\")}\n.after-rule > span{color:red}";
		$result = sanitize_meta( '_srfm_form_custom_css', $css, 'post', SRFM_FORMS_POST_TYPE );
		$this->assertStringContainsString( '.after-rule > span{color:red}', $result );
		$this->assertStringNotContainsString( '<', $result );
		$this->assertStringNotContainsString( '</style', sanitize_meta( '_srfm_form_custom_css', 'a{}</style><script>x</script>', 'post', SRFM_FORMS_POST_TYPE ) );
	}

	public function test_register_post_metas_sanitize_callback_for_instant_form() {
		if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
			$this->markTestSkipped( 'SRFM_FORMS_POST_TYPE not defined' );
		}

		$post_types = new Post_Types();
		$post_types->register_post_metas();

		$input = [
			'site_logo'              => 'https://example.com/logo.png',
			'site_logo_id'           => 42,
			'cover_type'             => 'image',
			'cover_color'            => '#111C44',
			'cover_image'            => 'https://example.com/cover.jpg',
			'cover_image_id'         => 10,
			'bg_type'                => 'color',
			'bg_color'               => '#ffffff',
			'bg_image'               => 'https://example.com/bg.jpg',
			'bg_image_id'            => 5,
			'enable_instant_form'    => true,
			'form_container_width'   => 800,
			'single_page_form_title' => false,
			'use_banner_as_page_background' => true,
		];

		$result = sanitize_meta( '_srfm_instant_form_settings', $input, 'post', SRFM_FORMS_POST_TYPE );

		$this->assertSame( 'https://example.com/logo.png', $result['site_logo'] );
		$this->assertSame( 42, $result['site_logo_id'] );
		$this->assertSame( 'image', $result['cover_type'] );
		$this->assertTrue( $result['enable_instant_form'] );
		$this->assertSame( 800, $result['form_container_width'] );
		$this->assertFalse( $result['single_page_form_title'] );
		$this->assertTrue( $result['use_banner_as_page_background'] );
	}

	public function test_register_post_metas_instant_form_rejects_invalid_url() {
		if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
			$this->markTestSkipped( 'SRFM_FORMS_POST_TYPE not defined' );
		}

		$post_types = new Post_Types();
		$post_types->register_post_metas();

		$input = [
			'site_logo'  => 'javascript:alert(1)',
			'cover_image' => '<script>xss</script>',
		];

		$result = sanitize_meta( '_srfm_instant_form_settings', $input, 'post', SRFM_FORMS_POST_TYPE );

		// esc_url_raw() drops a disallowed scheme outright...
		$this->assertSame( '', $result['site_logo'] );

		// ...but for markup it strips the tags and prepends a scheme rather than
		// returning empty. Assert the whole value so any future change to what
		// survives has to be made deliberately.
		$this->assertSame( 'http://scriptxss/script', $result['cover_image'] );
		$this->assertStringNotContainsString( '<', $result['cover_image'] );
	}

	public function test_register_post_metas_instant_form_returns_empty_for_non_array() {
		if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
			$this->markTestSkipped( 'SRFM_FORMS_POST_TYPE not defined' );
		}

		$post_types = new Post_Types();
		$post_types->register_post_metas();

		$result = sanitize_meta( '_srfm_instant_form_settings', 'not-an-array', 'post', SRFM_FORMS_POST_TYPE );

		$this->assertSame( [], $result );
	}

	/**
	 * Runs srfm_instant_form_redirect() as the main query for $post_id and reports
	 * where it redirected to, or null when it let the request through.
	 *
	 * wp_redirect() is short-circuited with an exception so the `exit` that
	 * follows a redirect never runs inside the test process.
	 *
	 * @param int                  $post_id Post to make the queried object.
	 * @param array<string, mixed> $get     Query string for the request.
	 * @return string|null Redirect location, or null when not redirected.
	 */
	private function run_instant_form_redirect( $post_id, array $get = [] ) {
		global $wp_query, $wp_the_query, $post;

		$original_query     = $wp_query;
		$original_the_query = $wp_the_query;
		$original_post      = $post;
		$original_get       = $_GET;

		$wp_query     = new WP_Query(
			[
				'p'         => $post_id,
				'post_type' => get_post_type( $post_id ),
			]
		);
		$wp_the_query = $wp_query;
		$wp_query->the_post();
		$_GET = $get;

		$throw = static function ( $location ) {
			throw new RuntimeException( (string) $location );
		};
		add_filter( 'wp_redirect', $throw );

		$location = null;
		try {
			Post_Types::get_instance()->srfm_instant_form_redirect();
		} catch ( RuntimeException $e ) {
			$location = $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $throw );
			$_GET         = $original_get;
			$wp_query     = $original_query;
			$wp_the_query = $original_the_query;
			$post         = $original_post;
		}

		return $location;
	}

	/**
	 * Creates a published form, optionally with Instant Form enabled.
	 *
	 * @param bool $instant_form Whether the standalone page is enabled.
	 * @return int Form ID.
	 */
	private function create_instant_form_test_form( $instant_form = false ) {
		$form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Instant form gate',
			]
		);
		if ( $instant_form ) {
			update_post_meta( $form_id, '_srfm_instant_form_settings', [ 'enable_instant_form' => true ] );
		}
		return (int) $form_id;
	}

	/**
	 * Visitor-supplied ?preview values for the disabled-Instant-Form gate.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public function provide_instant_form_preview_queries() {
		return [
			'no query'      => [ [] ],
			'preview=1'     => [ [ 'preview' => '1' ] ],
			'preview=true'  => [ [ 'preview' => 'true' ] ],
			'preview=on'    => [ [ 'preview' => 'on' ] ],
			'preview=yes'   => [ [ 'preview' => 'yes' ] ],
			'block preview' => [
				[
					'preview_id'   => '1',
					'preview'      => 'true',
					'form_preview' => 'true',
				],
			],
		];
	}

	/**
	 * With Instant Form disabled, a visitor without the form capability is
	 * redirected whatever ?preview says.
	 *
	 * @dataProvider provide_instant_form_preview_queries
	 * @param array<string, string> $get Query string.
	 */
	public function test_srfm_instant_form_redirect_redirects_visitor_when_disabled( $get ) {
		wp_set_current_user( 0 );
		$form_id = $this->create_instant_form_test_form();

		$location = $this->run_instant_form_redirect( $form_id, $get );

		wp_delete_post( $form_id, true );
		$this->assertSame( home_url(), $location );
	}

	/**
	 * A logged-in editor (no manage_options) gets no preview bypass either.
	 */
	public function test_srfm_instant_form_redirect_redirects_editor_preview() {
		$user = wp_insert_user(
			[
				'user_login' => 'srfm_if_ed_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_if_ed_' . wp_rand() . '@example.com',
				'role'       => 'editor',
			]
		);
		wp_set_current_user( is_wp_error( $user ) ? 0 : (int) $user );
		$form_id = $this->create_instant_form_test_form();

		$location = $this->run_instant_form_redirect( $form_id, [ 'preview' => 'true' ] );

		wp_delete_post( $form_id, true );
		wp_set_current_user( 0 );
		if ( function_exists( 'wp_delete_user' ) && ! is_wp_error( $user ) ) {
			wp_delete_user( (int) $user );
		}
		$this->assertSame( home_url(), $location );
	}

	/**
	 * Users who can edit the form keep the editor preview of a disabled form.
	 */
	public function test_srfm_instant_form_redirect_allows_admin_preview() {
		$admin = wp_insert_user(
			[
				'user_login' => 'srfm_if_admin_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_if_admin_' . wp_rand() . '@example.com',
				'role'       => 'administrator',
			]
		);
		wp_set_current_user( is_wp_error( $admin ) ? 0 : (int) $admin );
		$form_id = $this->create_instant_form_test_form();

		$preview  = $this->run_instant_form_redirect(
			$form_id,
			[
				'preview'      => 'true',
				'form_preview' => 'true',
			]
		);
		$no_query = $this->run_instant_form_redirect( $form_id );

		wp_delete_post( $form_id, true );
		wp_set_current_user( 0 );
		if ( function_exists( 'wp_delete_user' ) && ! is_wp_error( $admin ) ) {
			wp_delete_user( (int) $admin );
		}
		$this->assertNull( $preview );
		$this->assertNull( $no_query );
	}

	/**
	 * An enabled Instant Form page is public, and non-form pages are untouched.
	 */
	public function test_srfm_instant_form_redirect_ignores_enabled_forms_and_other_posts() {
		wp_set_current_user( 0 );
		$form_id = $this->create_instant_form_test_form( true );
		$page_id = (int) wp_insert_post(
			[
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Not a form',
			]
		);

		$enabled = $this->run_instant_form_redirect( $form_id );
		$other   = $this->run_instant_form_redirect( $page_id );

		wp_delete_post( $form_id, true );
		wp_delete_post( $page_id, true );
		$this->assertNull( $enabled );
		$this->assertNull( $other );
	}

	/**
	 * The admin bar "+ New" menu gets a Form node for users who can create forms (#3026).
	 */
	public function test_add_new_form_to_admin_bar_menu_adds_node() {
		if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
			$this->markTestSkipped( 'SRFM_FORMS_POST_TYPE not defined' );
		}
		if ( ! class_exists( 'WP_Admin_Bar' ) ) {
			require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		}

		$post_types = Post_Types::get_instance();
		$post_types->register_post_types();
		add_filter( 'show_admin_bar', '__return_true' );

		// An admin can create forms (the CPT maps create_posts to manage_options).
		$admin = wp_insert_user(
			[
				'user_login' => 'srfm_bar_admin_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_bar_admin_' . wp_rand() . '@example.com',
				'role'       => 'administrator',
			]
		);
		wp_set_current_user( is_wp_error( $admin ) ? 0 : (int) $admin );

		$bar = new WP_Admin_Bar();
		$post_types->add_new_form_to_admin_bar_menu( $bar );

		$node = $bar->get_node( 'new-' . SRFM_FORMS_POST_TYPE );
		$this->assertNotNull( $node, 'Admin should get a Form node under "+ New".' );
		$this->assertSame( 'new-content', $node->parent );
		$this->assertSame( 'Form', (string) $node->title, 'Node uses the admin-bar label.' );
		$this->assertStringContainsString( 'post-new.php?post_type=' . SRFM_FORMS_POST_TYPE, (string) $node->href );

		// A user without the create capability gets no node.
		$subscriber = wp_insert_user(
			[
				'user_login' => 'srfm_bar_sub_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_bar_sub_' . wp_rand() . '@example.com',
				'role'       => 'subscriber',
			]
		);
		wp_set_current_user( is_wp_error( $subscriber ) ? 0 : (int) $subscriber );

		$bar_sub = new WP_Admin_Bar();
		$post_types->add_new_form_to_admin_bar_menu( $bar_sub );
		$this->assertNull( $bar_sub->get_node( 'new-' . SRFM_FORMS_POST_TYPE ), 'A non-privileged user must not get the Form node.' );

		remove_filter( 'show_admin_bar', '__return_true' );
		unset( $GLOBALS['show_admin_bar'] );
		wp_set_current_user( 0 );
		if ( function_exists( 'wp_delete_user' ) ) {
			if ( ! is_wp_error( $admin ) ) {
				wp_delete_user( (int) $admin );
			}
			if ( ! is_wp_error( $subscriber ) ) {
				wp_delete_user( (int) $subscriber );
			}
		}
	}

	/**
	 * The admin bar gets an "Edit Form" node only while viewing a form (#3026 sibling).
	 */
	public function test_add_edit_form_to_admin_bar_menu() {
		if ( ! defined( 'SRFM_FORMS_POST_TYPE' ) ) {
			$this->markTestSkipped( 'SRFM_FORMS_POST_TYPE not defined' );
		}
		if ( ! class_exists( 'WP_Admin_Bar' ) ) {
			require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		}

		$post_types = Post_Types::get_instance();
		$post_types->register_post_types();
		add_filter( 'show_admin_bar', '__return_true' );
		// A form editor screen left by an earlier test would show "View Form" instead.
		set_current_screen( 'front' );

		$admin = wp_insert_user(
			[
				'user_login' => 'srfm_edit_bar_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_edit_bar_' . wp_rand() . '@example.com',
				'role'       => 'administrator',
			]
		);
		wp_set_current_user( is_wp_error( $admin ) ? 0 : (int) $admin );

		global $post;
		$original_post = $post;

		// Viewing a form → an "Edit Form" node is added.
		$form_id = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Bar edit form' ] );
		$post    = get_post( $form_id );

		$bar = new WP_Admin_Bar();
		$post_types->add_edit_form_to_admin_bar_menu( $bar );

		$node = $bar->get_node( 'edit-form' );
		$this->assertNotNull( $node, 'Viewing a form should add an Edit Form node.' );
		$this->assertStringContainsString( 'Edit Form', (string) $node->title );

		// Viewing a non-form post → no node.
		$page_id = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Not a form' ] );
		$post    = get_post( $page_id );

		$bar_other = new WP_Admin_Bar();
		$post_types->add_edit_form_to_admin_bar_menu( $bar_other );
		$this->assertNull( $bar_other->get_node( 'edit-form' ), 'A non-form post must not add the Edit Form node.' );

		$post = $original_post;
		remove_filter( 'show_admin_bar', '__return_true' );
		unset( $GLOBALS['show_admin_bar'] );
		wp_delete_post( $form_id, true );
		wp_delete_post( $page_id, true );
		wp_set_current_user( 0 );
		if ( function_exists( 'wp_delete_user' ) && ! is_wp_error( $admin ) ) {
			wp_delete_user( (int) $admin );
		}
	}

	/**
	 * The filter must not add confirmation meta that core left out of the prepared
	 * response (view context, restricted _fields, or no edit access).
	 */
	public function test_sureforms_normalize_meta_for_rest_skips_meta_absent_from_response() {
		$post_types = new Post_Types();

		$form_id = wp_insert_post(
			[
				'post_type'   => 'sureforms_form',
				'post_status' => 'publish',
				'post_title'  => 'Absent Meta Test',
			]
		);
		update_post_meta( $form_id, '_srfm_form_confirmation', [ [ 'id' => 1, 'message' => '<p>Thanks</p>' ] ] );

		$post = get_post( $form_id );

		try {
			$no_meta = $post_types->sureforms_normalize_meta_for_rest( new WP_REST_Response( [ 'id' => $form_id ] ), $post )->get_data();
			$this->assertArrayNotHasKey( 'meta', $no_meta );

			$other_meta = $post_types->sureforms_normalize_meta_for_rest( new WP_REST_Response( [ 'meta' => [ '_srfm_form_class_name' => '' ] ] ), $post )->get_data();
			$this->assertArrayNotHasKey( '_srfm_form_confirmation', $other_meta['meta'] );
		} finally {
			wp_delete_post( $form_id, true );
		}
	}

	/**
	 * Forms are kept out of AIOSEO's public post types only when AIOSEO is
	 * installed, and not on AIOSEO's own admin pages.
	 */
	public function test_restrict_in_aioseo_plugin() {
		$post_types  = Post_Types::get_instance();
		$callback    = [ $post_types, 'unset_sureforms_post_type' ];
		$request_uri = $_SERVER['REQUEST_URI'] ?? null;

		remove_filter( 'aioseo_public_post_types', $callback );

		try {
			if ( ! defined( 'AIOSEO_DIR' ) ) {
				$post_types->restrict_in_aioseo_plugin();
				$this->assertFalse( has_filter( 'aioseo_public_post_types', $callback ), 'No filter without AIOSEO.' );
				define( 'AIOSEO_DIR', __DIR__ );
			}

			$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=aioseo-settings';
			$_GET['page']           = 'aioseo-settings';
			$post_types->restrict_in_aioseo_plugin();
			$this->assertFalse( has_filter( 'aioseo_public_post_types', $callback ), 'AIOSEO keeps forms on its own pages.' );

			$_SERVER['REQUEST_URI'] = '/sample-page/';
			unset( $_GET['page'] );
			$post_types->restrict_in_aioseo_plugin();
			$this->assertNotFalse( has_filter( 'aioseo_public_post_types', $callback ) );
			$this->assertSame( [ 'post' => 'post' ], apply_filters( 'aioseo_public_post_types', [ 'post' => 'post', SRFM_FORMS_POST_TYPE => SRFM_FORMS_POST_TYPE ] ) );
		} finally {
			remove_filter( 'aioseo_public_post_types', $callback );
			unset( $_GET['page'] );
			if ( null === $request_uri ) {
				unset( $_SERVER['REQUEST_URI'] );
			} else {
				$_SERVER['REQUEST_URI'] = $request_uri;
			}
		}
	}

	/**
	 * End to end through the REST server: an anonymous view-context request for a
	 * published (or password-protected) form carries no confirmation meta, while an
	 * administrator's edit-context request still gets the normalized value.
	 */
	public function test_sureforms_normalize_meta_for_rest_respects_rest_context() {
		$original_user = get_current_user_id();
		$admin_id      = wp_insert_user(
			[
				'user_login' => 'srfm_rest_ctx_admin_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			]
		);

		$form_ids = [];
		foreach ( [ '', 'secret' ] as $password ) {
			$form_id = wp_insert_post(
				[
					'post_type'     => 'sureforms_form',
					'post_status'   => 'publish',
					'post_title'    => 'REST Context Test',
					'post_password' => $password,
				]
			);
			update_post_meta(
				$form_id,
				'_srfm_form_confirmation',
				[
					[
						'id'      => 1,
						'message' => '<img src="image/svg+xml;base64,abc123" />',
					],
				]
			);
			$form_ids[] = $form_id;
		}

		try {
			wp_set_current_user( 0 );
			foreach ( $form_ids as $form_id ) {
				$data = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/sureforms_form/' . $form_id ) )->get_data();
				$this->assertArrayNotHasKey( '_srfm_form_confirmation', $data['meta'] ?? [], 'Anonymous single-item response exposed confirmation meta.' );
			}

			$collection = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/sureforms_form' ) )->get_data();
			$this->assertIsArray( $collection );
			foreach ( $collection as $item ) {
				$this->assertArrayNotHasKey( '_srfm_form_confirmation', $item['meta'] ?? [], 'Anonymous collection response exposed confirmation meta.' );
			}

			wp_set_current_user( $admin_id );
			$request = new WP_REST_Request( 'GET', '/wp/v2/sureforms_form/' . $form_ids[0] );
			$request->set_param( 'context', 'edit' );
			$data = rest_get_server()->dispatch( $request )->get_data();

			$this->assertStringContainsString( 'data:image/svg+xml;base64', $data['meta']['_srfm_form_confirmation'][0]['message'] );

			// Legacy forms hold a serialized string, which core reports as null; the editor still gets the array.
			update_post_meta( $form_ids[0], '_srfm_form_confirmation', serialize( [ [ 'id' => 2, 'message' => '<p>Legacy</p>' ] ] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Reproduces the legacy stored shape.
			$data = rest_get_server()->dispatch( $request )->get_data();

			$this->assertSame( '<p>Legacy</p>', $data['meta']['_srfm_form_confirmation'][0]['message'] );
		} finally {
			wp_set_current_user( $original_user );
			foreach ( $form_ids as $form_id ) {
				wp_delete_post( $form_id, true );
			}
			if ( ! function_exists( 'wp_delete_user' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
			}
			wp_delete_user( $admin_id );
		}
	}

	/**
	 * In the form editor the admin bar offers "View Form" instead of a link back to
	 * the screen the user is already on (#3676). The front end keeps "Edit Form".
	 */
	public function test_admin_bar_shows_view_form_in_form_editor() {
		if ( ! class_exists( 'WP_Admin_Bar' ) ) {
			require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		}

		$post_types = Post_Types::get_instance();
		$post_types->register_post_types();
		add_filter( 'show_admin_bar', '__return_true' );

		$admin = wp_insert_user(
			[
				'user_login' => 'srfm_view_bar_' . wp_rand(),
				'user_pass'  => 'password',
				'user_email' => 'srfm_view_bar_' . wp_rand() . '@example.com',
				'role'       => 'administrator',
			]
		);
		wp_set_current_user( is_wp_error( $admin ) ? 0 : (int) $admin );

		global $post;
		$original_post = $post;
		$published_id  = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Bar view form' ] );
		$draft_id      = wp_insert_post( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_status' => 'draft', 'post_title' => 'Bar draft form' ] );

		$render = static function ( $form_id, $action = '' ) use ( $post_types ) {
			$GLOBALS['post'] = get_post( $form_id );
			$screen          = WP_Screen::get( SRFM_FORMS_POST_TYPE );
			$screen->action  = $action;
			set_current_screen( $screen );

			$bar = new WP_Admin_Bar();
			$post_types->add_edit_form_to_admin_bar_menu( $bar );
			return $bar;
		};

		try {
			// Published form in the editor → "View Form" to its permalink, no "Edit Form".
			$bar  = $render( $published_id );
			$node = $bar->get_node( 'view' );
			$this->assertTrue( is_admin(), 'The editor screen must count as wp-admin.' );
			$this->assertSame( 'post', get_current_screen()->base );
			$this->assertNull( $bar->get_node( 'edit-form' ), 'The form editor must not link to itself as "Edit Form".' );
			$this->assertNotNull( $node, 'The form editor should offer a "View Form" node.' );
			$this->assertStringContainsString( 'View Form', (string) $node->title );
			$this->assertSame( esc_url( get_permalink( $published_id ) ), $node->href );
			$this->assertSame( 'wp-preview-' . $published_id, $node->meta['target'] );

			// Draft in the editor → the preview link, which an unpublished form needs.
			$node = $render( $draft_id )->get_node( 'view' );
			$this->assertNotNull( $node );
			$this->assertSame( esc_url( get_preview_post_link( $draft_id ) ), $node->href );

			// New-form screen → nothing to view yet, and nothing to edit.
			$bar = $render( $draft_id, 'add' );
			$this->assertNull( $bar->get_node( 'view' ) );
			$this->assertNull( $bar->get_node( 'edit-form' ) );

			// Other wp-admin screens that leave a form in $post → unchanged "Edit Form".
			$GLOBALS['post'] = get_post( $published_id );
			set_current_screen( 'dashboard' );
			$bar = new WP_Admin_Bar();
			$post_types->add_edit_form_to_admin_bar_menu( $bar );
			$this->assertNull( $bar->get_node( 'view' ) );
			$this->assertNotNull( $bar->get_node( 'edit-form' ) );

			// Front end → unchanged "Edit Form".
			$GLOBALS['current_screen'] = null;
			$GLOBALS['post']           = get_post( $published_id );
			$bar                       = new WP_Admin_Bar();
			$post_types->add_edit_form_to_admin_bar_menu( $bar );
			$this->assertFalse( is_admin() );
			$this->assertNotNull( $bar->get_node( 'edit-form' ) );
			$this->assertNull( $bar->get_node( 'view' ) );
		} finally {
			$GLOBALS['current_screen'] = null;
			$post                      = $original_post;
			remove_filter( 'show_admin_bar', '__return_true' );
			unset( $GLOBALS['show_admin_bar'] );
			wp_delete_post( $published_id, true );
			wp_delete_post( $draft_id, true );
			wp_set_current_user( 0 );
			if ( function_exists( 'wp_delete_user' ) && ! is_wp_error( $admin ) ) {
				wp_delete_user( (int) $admin );
			}
		}
	}

	/**
	 * The block editor turns template mode off for forms only.
	 *
	 * With template mode on, block themes show the theme's template (preview,
	 * Edit, Create new) in the form sidebar from WordPress 7.2.
	 */
	public function test_disable_template_mode_for_forms() {
		$form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => 'Template mode form',
			]
		);
		$post_id = wp_insert_post(
			[
				'post_type'   => 'post',
				'post_status' => 'draft',
				'post_title'  => 'Template mode post',
			]
		);

		$on         = [ 'supportsTemplateMode' => true ];
		$post_types = Post_Types::get_instance();

		$form_settings = $post_types->disable_template_mode_for_forms( $on, new WP_Block_Editor_Context( [ 'post' => get_post( $form_id ) ] ) );
		$post_settings = $post_types->disable_template_mode_for_forms( $on, new WP_Block_Editor_Context( [ 'post' => get_post( $post_id ) ] ) );
		$site_settings = $post_types->disable_template_mode_for_forms( $on, new WP_Block_Editor_Context( [ 'name' => 'core/edit-site' ] ) );

		wp_delete_post( $form_id, true );
		wp_delete_post( $post_id, true );

		$this->assertSame( 10, has_filter( 'block_editor_settings_all', [ $post_types, 'disable_template_mode_for_forms' ] ) );
		$this->assertFalse( $form_settings['supportsTemplateMode'] );
		$this->assertTrue( $post_settings['supportsTemplateMode'] );
		$this->assertTrue( $site_settings['supportsTemplateMode'] );
	}

	/**
	 * A caller that applies block_editor_settings_all with the settings only
	 * gets them back unchanged.
	 */
	public function test_disable_template_mode_for_forms_without_context() {
		$on = [ 'supportsTemplateMode' => true ];

		$this->assertSame( $on, Post_Types::get_instance()->disable_template_mode_for_forms( $on ) );
	}

	/**
	 * Forms are kept out of the WordPress 7.2 /random/ redirect.
	 */
	public function test_forms_are_not_randomable() {
		$post_type = get_post_type_object( SRFM_FORMS_POST_TYPE );

		$this->assertNotNull( $post_type );
		$this->assertFalse( $post_type->randomable ?? null );
	}
}
