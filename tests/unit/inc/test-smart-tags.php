<?php
/**
 * Class Test_Smart_Tags
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Generate_Form_Markup;
use SRFM\Inc\Helper;
use SRFM\Inc\Smart_Tags;

class Test_Smart_Tags extends TestCase {

	protected $smart_tags;

	/**
	 * Posts created by a test, deleted in tearDown().
	 *
	 * @var int[]
	 */
	private $post_ids = [];

	/**
	 * Request state the request-tag tests change, restored in tearDown().
	 *
	 * @var array<string, mixed>
	 */
	private $saved_request = [];

	protected function setUp(): void {
		$this->smart_tags    = new Smart_Tags();
		$this->saved_request = [
			'query_string' => $_SERVER['QUERY_STRING'] ?? null,
			'request_uri'  => $_SERVER['REQUEST_URI'] ?? null,
			'request'      => $_REQUEST,
			'cookie'       => $_COOKIE,
			'post'         => $GLOBALS['post'] ?? null,
		];
	}

	protected function tearDown(): void {
		if ( null === $this->saved_request['query_string'] ) {
			unset( $_SERVER['QUERY_STRING'] );
		} else {
			$_SERVER['QUERY_STRING'] = $this->saved_request['query_string'];
		}
		if ( null === $this->saved_request['request_uri'] ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->saved_request['request_uri'];
		}
		$_REQUEST        = $this->saved_request['request'];
		$_COOKIE         = $this->saved_request['cookie'];
		$GLOBALS['post'] = $this->saved_request['post'];
		$this->set_rendering_form_id( 0 );
		global $wp_query;
		$wp_query->is_singular       = false;
		$wp_query->is_single         = false;
		$wp_query->queried_object    = null;
		$wp_query->queried_object_id = 0;
		foreach ( $this->post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}
		/*
		 * This class is a plain TestCase, so nothing ends the transaction that
		 * WP_UnitTestCase leaves open on the shared connection (autocommit = 0).
		 * Rows this test wrote, srfm_options among them, would stay locked, and
		 * the @runInSeparateProcess children below, which write srfm_options
		 * while the plugin boots, would wait out innodb_lock_wait_timeout.
		 */
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		wp_cache_flush();
		parent::tearDown();
	}

	public function test_smart_tag_list_returns_array() {
		$result = Smart_Tags::smart_tag_list();
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( '{site_url}', $result );
		$this->assertArrayHasKey( '{admin_email}', $result );
		$this->assertArrayHasKey( '{site_title}', $result );
		$this->assertArrayHasKey( '{form_title}', $result );
		$this->assertArrayHasKey( '{ip}', $result );
		$this->assertArrayHasKey( '{date_mdy}', $result );
		$this->assertArrayHasKey( '{date_dmy}', $result );
		$this->assertArrayHasKey( '{user_email}', $result );
	}

	public function test_email_smart_tag_list_returns_expected() {
		$result = Smart_Tags::email_smart_tag_list();
		$this->assertIsArray( $result );
		$this->assertCount( 2, $result );
		$this->assertArrayHasKey( '{admin_email}', $result );
		$this->assertArrayHasKey( '{user_email}', $result );
	}

	public function test_smart_tags_callback_site_url() {
		$result = Smart_Tags::smart_tags_callback( '{site_url}' );
		$this->assertEquals( site_url(), $result );
	}

	public function test_smart_tags_callback_admin_email() {
		$result = Smart_Tags::smart_tags_callback( '{admin_email}' );
		$this->assertEquals( get_option( 'admin_email' ), $result );
	}

	public function test_smart_tags_callback_site_title() {
		$result = Smart_Tags::smart_tags_callback( '{site_title}' );
		$this->assertEquals( get_option( 'blogname' ), $result );
	}

	public function test_smart_tags_callback_date_mdy() {
		$result = Smart_Tags::smart_tags_callback( '{date_mdy}' );
		$this->assertIsString( $result );
		$this->assertMatchesRegularExpression( '/^\d{2}\/\d{2}\/\d{4}$/', $result );
	}

	public function test_smart_tags_callback_date_dmy() {
		$result = Smart_Tags::smart_tags_callback( '{date_dmy}' );
		$this->assertIsString( $result );
		$this->assertMatchesRegularExpression( '/^\d{2}\/\d{2}\/\d{4}$/', $result );
	}

	public function test_process_smart_tags_no_tags() {
		$content = 'Hello World, no tags here';
		$result = $this->smart_tags->process_smart_tags( $content );
		$this->assertEquals( $content, $result );
	}

	public function test_process_smart_tags_empty_content() {
		$result = $this->smart_tags->process_smart_tags( '' );
		$this->assertEmpty( $result );
	}

	public function test_get_the_user_ip_remote_addr() {
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		unset( $_SERVER['HTTP_CLIENT_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_FORWARDED'], $_SERVER['HTTP_FORWARDED_FOR'], $_SERVER['HTTP_FORWARDED'] );
		$result = Smart_Tags::get_the_user_ip();
		$this->assertEquals( '127.0.0.1', $result );
	}

	/**
	 * {ip} resolves through Helper::get_visitor_ip(): forwarded headers are
	 * ignored unless listed in srfm_trusted_proxy_headers.
	 */
	public function test_get_the_user_ip_ignores_forwarded_headers_without_opt_in() {
		$saved                           = $_SERVER['REMOTE_ADDR'] ?? null;
		$_SERVER['REMOTE_ADDR']          = '203.0.113.45';
		$_SERVER['HTTP_CLIENT_IP']       = '198.51.100.10';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.11';

		try {
			$this->assertSame( '203.0.113.45', Smart_Tags::get_the_user_ip() );
			$this->assertSame( '203.0.113.45', Smart_Tags::smart_tags_callback( '{ip}' ) );

			$trust = static function () {
				return [ 'HTTP_X_FORWARDED_FOR' ];
			};
			add_filter( 'srfm_trusted_proxy_headers', $trust );
			$this->assertSame( '198.51.100.11', Smart_Tags::get_the_user_ip() );
		} finally {
			remove_all_filters( 'srfm_trusted_proxy_headers' );
			unset( $_SERVER['HTTP_CLIENT_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
			if ( null === $saved ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $saved;
			}
		}
	}

	/**
	 * With no resolvable IP the {ip} tag keeps its 'UNKNOWN' placeholder.
	 */
	public function test_get_the_user_ip_unknown_when_unavailable() {
		$saved = $_SERVER['REMOTE_ADDR'] ?? null;
		unset( $_SERVER['REMOTE_ADDR'] );

		try {
			$this->assertSame( 'UNKNOWN', Smart_Tags::get_the_user_ip() );
		} finally {
			if ( null !== $saved ) {
				$_SERVER['REMOTE_ADDR'] = $saved;
			}
		}
	}

	public function test_check_form_by_id_invalid() {
		$result = $this->smart_tags->check_form_by_id( 0 );
		$this->assertFalse( $result );
	}

	/**
	 * Test parse_form_input returns value when no submission data.
	 */
	public function test_parse_form_input_no_data() {
		$result = Smart_Tags::parse_form_input( '{form:name}' );
		$this->assertEquals( '{form:name}', $result );
	}

	/**
	 * Test parse_form_input returns value when no form tag match.
	 */
	public function test_parse_form_input_no_tag() {
		$result = Smart_Tags::parse_form_input( 'plain text', [ 'key' => 'val' ] );
		$this->assertEquals( 'plain text', $result );
	}

	/**
	 * Test parse_form_input resolves a text field smart tag.
	 */
	public function test_parse_form_input_text_field() {
		$submission_data = [
			'srfm-input-abc123-lbl-input-name' => 'John Doe',
		];
		$result = Smart_Tags::parse_form_input( '{form:name}', $submission_data );
		$this->assertStringContainsString( 'John Doe', $result );
	}

	/**
	 * Test parse_form_input decodes rawurlencode'd upload URLs.
	 */
	public function test_parse_form_input_upload_decodes_urls() {
		$submission_data = [
			'srfm-upload-abc123-lbl-upload-resume' => [
				rawurlencode( 'https://example.com/uploads/my file.pdf' ),
				rawurlencode( 'https://example.com/uploads/doc (2).pdf' ),
			],
		];
		// With raw format type, should return comma-separated decoded URLs.
		$form_data = [ 'upload_format_type' => 'raw' ];
		$result    = Smart_Tags::parse_form_input( '{form:resume}', $submission_data, $form_data );
		$this->assertStringContainsString( 'https://example.com/uploads/my file.pdf', $result );
		$this->assertStringContainsString( 'https://example.com/uploads/doc (2).pdf', $result );
		$this->assertStringNotContainsString( '%20', $result );
	}

	/**
	 * Test parse_form_input with single upload file returns anchor tag with decoded URL.
	 */
	public function test_parse_form_input_single_upload_returns_link() {
		$submission_data = [
			'srfm-upload-abc123-lbl-upload-resume' => [
				rawurlencode( 'https://example.com/uploads/my file.pdf' ),
			],
		];
		$result = Smart_Tags::parse_form_input( '{form:resume}', $submission_data );
		$this->assertStringContainsString( '<a ', $result );
		$this->assertStringContainsString( 'my file.pdf', $result );
	}

	public function test_parse_payment_smart_tag_no_submission_data() {
		$result = Smart_Tags::parse_payment_smart_tag( '{form-payment:slug:amount}', null );
		$this->assertEquals( '', $result );
	}

	public function test_parse_payment_smart_tag_invalid_property() {
		$result = Smart_Tags::parse_payment_smart_tag( '{form-payment:slug:invalid}', [ 'test' => 'data' ] );
		$this->assertEquals( '', $result );
	}

	/**
	 * Create a post of the given type and make it the global post.
	 *
	 * @param string $post_type Post type.
	 * @return int Post ID.
	 */
	private function make_current_post( $post_type ) {
		$post_id          = wp_insert_post(
			[
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'post_title'  => 'Smart tag scope ' . $post_type,
			]
		);
		$this->post_ids[] = $post_id;
		$GLOBALS['post']  = get_post( $post_id );
		return $post_id;
	}

	/**
	 * Make $post_id the queried object of the main query, as a singular request does.
	 *
	 * @param int $post_id Post ID.
	 */
	private function make_queried_singular( $post_id ) {
		global $wp_query;
		$wp_query->is_singular        = true;
		$wp_query->is_single          = true;
		$wp_query->queried_object     = get_post( $post_id );
		$wp_query->queried_object_id  = $post_id;
	}

	/**
	 * Set the form id that Generate_Form_Markup is rendering.
	 *
	 * @param int $form_id Form ID, or 0 for none.
	 */
	private function set_rendering_form_id( $form_id ) {
		$property = new ReflectionProperty( Generate_Form_Markup::class, 'rendering_form_id' );
		$property->setAccessible( true );
		$property->setValue( null, $form_id );
	}

	/**
	 * A core paragraph from ordinary post content, as render_block passes it.
	 *
	 * @param string $html Block HTML.
	 * @return array<string, mixed>
	 */
	private function paragraph_block( $html ) {
		return [
			'blockName'    => 'core/paragraph',
			'attrs'        => [],
			'innerHTML'    => $html,
			'innerContent' => [ $html ],
			'innerBlocks'  => [],
		];
	}

	public function test_check_form_by_id_false_for_ordinary_post() {
		$post_id = $this->make_current_post( 'post' );
		$this->assertFalse( $this->smart_tags->check_form_by_id( $post_id ) );
	}

	public function test_check_form_by_id_true_for_form_post() {
		$form_id = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$this->assertTrue( $this->smart_tags->check_form_by_id( $form_id ) );
	}

	/**
	 * Smart tags belong to SureForms forms. Content of an ordinary post is returned as stored.
	 */
	public function test_render_form_leaves_ordinary_post_content_alone() {
		$this->make_current_post( 'post' );
		$_SERVER['QUERY_STRING'] = 'u=hello';
		$html                    = '<p>See <a href="{get_input:u}">docs</a> {site_title}</p>';

		$this->assertSame( $html, $this->smart_tags->render_form( $html, $this->paragraph_block( $html ) ) );
	}

	public function test_render_form_resolves_tags_on_form_post() {
		$form_id = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$this->make_queried_singular( $form_id );
		$_SERVER['QUERY_STRING'] = 'u=hello';
		$html                    = '<p>{get_input:u}</p>';

		$this->assertSame( '<p>hello</p>', $this->smart_tags->render_form( $html, $this->paragraph_block( $html ) ) );
	}

	/**
	 * Static blocks of a form embedded in a page (shortcode, Elementor, Bricks) still resolve,
	 * and {form_title} uses the form being rendered, not the host page.
	 */
	public function test_render_form_resolves_tags_while_a_form_renders_in_a_page() {
		$form_id = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$this->make_current_post( 'page' );
		$this->set_rendering_form_id( $form_id );
		$html = '<h2>{form_title}</h2>';

		$this->assertSame(
			'<h2>' . get_the_title( $form_id ) . '</h2>',
			$this->smart_tags->render_form( $html, $this->paragraph_block( $html ) )
		);
	}

	/**
	 * get_form_markup() marks its content as form content while it renders, and clears the mark after.
	 */
	public function test_get_form_markup_resolves_tags_in_form_content_on_a_page() {
		$form_id = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Scoped Form Title',
				'post_content' => "<!-- wp:paragraph -->\n<p>Title: {form_title}</p>\n<!-- /wp:paragraph -->",
			]
		);
		$this->post_ids[] = $form_id;
		$this->make_current_post( 'page' );

		$markup = Helper::get_string_value( Generate_Form_Markup::get_form_markup( $form_id ) );

		$this->assertStringContainsString( 'Title: Scoped Form Title', $markup );
		$this->assertSame( 0, Generate_Form_Markup::get_rendering_form_id() );
	}

	/**
	 * Blocks rendered from a hook inside get_form_markup(), as Pro's page break and
	 * conversational forms do, are form content too.
	 */
	public function test_get_form_markup_resolves_tags_in_blocks_rendered_from_hooks() {
		$form_id = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Hooked Form Title',
				'post_content' => "<!-- wp:paragraph -->\n<p>Body</p>\n<!-- /wp:paragraph -->",
			]
		);
		$this->post_ids[] = $form_id;
		$this->make_current_post( 'page' );
		$render_from_hook = static function () {
			echo do_blocks( "<!-- wp:paragraph -->\n<p>Hook: {form_title}</p>\n<!-- /wp:paragraph -->" ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		};
		add_action( 'srfm_after_field_content', $render_from_hook );

		try {
			$markup = Helper::get_string_value( Generate_Form_Markup::get_form_markup( $form_id ) );
		} finally {
			remove_action( 'srfm_after_field_content', $render_from_hook );
		}

		$this->assertStringContainsString( 'Hook: Hooked Form Title', $markup );
	}

	/**
	 * get_form_markup() for a post that is not a form neither renders its content
	 * nor resolves smart tags in it.
	 */
	public function test_get_form_markup_ignores_non_form_post() {
		$post_id = wp_insert_post(
			[
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_content' => "<!-- wp:paragraph -->\n<p>{site_title}</p>\n<!-- /wp:paragraph -->",
			]
		);
		$this->post_ids[] = $post_id;
		$this->make_current_post( 'page' );

		$markup = Helper::get_string_value( Generate_Form_Markup::get_form_markup( $post_id ) );

		$this->assertSame( 'This form has been deleted or is unavailable.', $markup );
		$this->assertStringNotContainsString( get_bloginfo( 'name' ), $markup );
	}

	/**
	 * A SureForms field block placed directly in ordinary post content is not form content.
	 */
	public function test_render_form_ignores_field_block_outside_a_form() {
		$form_id = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$this->make_current_post( 'post' );
		$_SERVER['QUERY_STRING'] = 'u=hello';
		$html                    = '<div class="srfm-block"><a href="{get_input:u}">x</a></div>';
		$block                   = [
			'blockName' => 'srfm/input',
			'attrs'     => [ 'formId' => $form_id ],
		];

		$this->assertSame( $html, $this->smart_tags->render_form( $html, $block ) );
	}

	/**
	 * Ordinary post content renders through do_blocks() exactly as stored, whatever the request carries.
	 *
	 * @dataProvider stored_link_provider
	 *
	 * @param string $href Stored link target.
	 */
	public function test_do_blocks_keeps_ordinary_post_links_as_stored( $href ) {
		$this->make_current_post( 'post' );
		$_SERVER['QUERY_STRING'] = 'u=javascript:void(0)';
		$html                    = '<p>See <a href="' . $href . '">docs</a></p>';

		$this->assertStringContainsString(
			'href="' . $href . '"',
			do_blocks( "<!-- wp:paragraph -->\n" . $html . "\n<!-- /wp:paragraph -->" )
		);
	}

	public function stored_link_provider() {
		return [
			'exact tag'    => [ '{get_input:u}' ],
			'prefixed tag' => [ '{x/?get_input:u}' ],
		];
	}

	/**
	 * Only {get_input:name} and {get_cookie:name} are request tags, matched in full.
	 *
	 * @dataProvider loose_request_tag_provider
	 *
	 * @param string $tag Brace-wrapped string that is not a request tag.
	 */
	public function test_process_smart_tags_ignores_loose_request_tags( $tag ) {
		$_SERVER['QUERY_STRING'] = 'u=hello';
		$_COOKIE['u']            = 'hello';
		$content                 = '<a href="' . $tag . '">x</a>';

		$this->assertSame( $content, $this->smart_tags->process_smart_tags( $content ) );
	}

	public function loose_request_tag_provider() {
		return [
			'prefixed input'   => [ '{x/?get_input:u}' ],
			'prefixed cookie'  => [ '{x/?get_cookie:u}' ],
			'leading space'    => [ '{ get_input:u}' ],
			'nested scheme'    => [ '{https://a/?get_input:u}' ],
			'trailing garbage' => [ '{get_input:u x}' ],
		];
	}

	public function test_process_smart_tags_resolves_exact_request_tags() {
		$_SERVER['QUERY_STRING'] = 'utm_source=news-letter';
		$_COOKIE['srfm-ref']     = 'partner_1';

		$this->assertSame(
			'news-letter partner_1',
			$this->smart_tags->process_smart_tags( '{get_input:utm_source} {get_cookie:srfm-ref}' )
		);
	}

	/**
	 * A request value that a browser would run as script is dropped.
	 *
	 * @dataProvider script_scheme_provider
	 *
	 * @param string $raw_query Raw query string.
	 */
	public function test_parse_request_param_drops_script_schemes( $raw_query ) {
		$_SERVER['QUERY_STRING'] = $raw_query;

		$this->assertSame( '', Smart_Tags::parse_request_param( '{get_input:u}' ) );
	}

	public function script_scheme_provider() {
		return [
			'javascript'        => [ 'u=javascript:alert(1)' ],
			'mixed case'        => [ 'u=JaVaScRiPt:alert(1)' ],
			'leading space'     => [ 'u=%20javascript:alert(1)' ],
			'entity colon'      => [ 'u=javascript%26%2358%3Balert(1)' ],
			'hex entity colon'  => [ 'u=javascript%26%23x3a%3Balert(1)' ],
			'cr reference'      => [ 'u=java%26%2313%3Bscript:alert(1)' ],
			'cr hex reference'  => [ 'u=java%26%23x0D%3Bscript:alert(1)' ],
			'leading cr'        => [ 'u=%26%2313%3Bjavascript:alert(1)' ],
			'padded tab ref'    => [ 'u=java%26%230000009%3Bscript:alert(1)' ],
			'vbscript'          => [ 'u=vbscript:msgbox(1)' ],
			'data'              => [ 'u=data:text/html,x' ],
		];
	}

	/**
	 * An entity esc_attr() does not know is escaped, so a browser decodes it to text, not a colon.
	 */
	public function test_parse_request_param_unknown_entity_decodes_to_text() {
		$_SERVER['QUERY_STRING'] = 'u=javascript%26colon%3Balert(1)';
		$result                  = Smart_Tags::parse_request_param( '{get_input:u}' );

		$this->assertSame( 'javascript&colon;alert(1)', html_entity_decode( $result, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	public function test_parse_request_param_drops_script_scheme_from_cookie() {
		$_COOKIE['u'] = 'javascript:alert(1)';

		$this->assertSame( '', Smart_Tags::parse_request_param( '{get_cookie:u}' ) );
	}

	/**
	 * Ordinary values, including URLs and text with a colon, are kept.
	 *
	 * @dataProvider safe_value_provider
	 *
	 * @param string $raw_query Raw query string.
	 * @param string $expected  Expected value.
	 */
	public function test_parse_request_param_keeps_safe_values( $raw_query, $expected ) {
		$_SERVER['QUERY_STRING'] = $raw_query;

		$this->assertSame( $expected, Smart_Tags::parse_request_param( '{get_input:u}' ) );
	}

	public function safe_value_provider() {
		return [
			'https url'      => [ 'u=https://example.com/docs', 'https://example.com/docs' ],
			'text with time' => [ 'u=Meet%20at%2010:30', 'Meet at 10:30' ],
			'plain word'     => [ 'u=hello', 'hello' ],
		];
	}

	/**
	 * A resolved request value is inert to later smart tag passes (nested blocks, the form block's own pass).
	 */
	public function test_request_value_cannot_inject_a_tag_for_a_later_pass() {
		$_SERVER['QUERY_STRING'] = 'a=java{get_input:b}&b=script:alert(1)';
		$first                   = $this->smart_tags->process_smart_tags( '<a href="{get_input:a}">x</a>' );

		$this->assertSame( $first, $this->smart_tags->process_smart_tags( $first ) );
		$this->assertStringNotContainsString( '{', $first );
	}

	public function test_request_value_braces_render_as_braces() {
		$_SERVER['QUERY_STRING'] = 'u=a%7Bb%7D';

		$this->assertSame( 'a{b}', html_entity_decode( Smart_Tags::parse_request_param( '{get_input:u}' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	public function test_process_smart_tags_resolves_unicode_param_name() {
		$_SERVER['QUERY_STRING'] = 'pr%C3%A9nom=Ana';

		$this->assertSame( 'Ana', $this->smart_tags->process_smart_tags( '{get_input:prénom}' ) );
	}

	public function test_parse_request_param_rejects_loose_tag() {
		$_SERVER['QUERY_STRING'] = 'u=hello';

		$this->assertSame( '', Smart_Tags::parse_request_param( '{x/?get_input:u}' ) );
	}

	/**
	 * A loop can make any viewable post the global post while another post is being
	 * rendered. The form must not lend its scope to the post hosting that loop, or a
	 * Contributor's own block would resolve tags, including the viewer's cookies.
	 */
	public function test_render_form_ignores_a_form_the_global_post_points_at_inside_another_post() {
		$host_id = $this->make_current_post( 'post' );
		$this->make_queried_singular( $host_id );

		// What a query loop over forms does while the host post renders.
		$form_id         = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$GLOBALS['post'] = get_post( $form_id );

		$_COOKIE['wordpress_logged_in_probe'] = 'session-value';
		$_SERVER['QUERY_STRING']              = 'u=hello';
		$html                                 = '<p><img src="https://example.test/?c={get_cookie:wordpress_logged_in_probe}&amp;u={get_input:u}" /></p>';

		$this->assertSame( $html, $this->smart_tags->render_form( $html, $this->paragraph_block( $html ) ) );
	}

	/**
	 * Defence in depth: even inside form content, WordPress' own cookies are not readable.
	 */
	public function test_parse_request_param_refuses_wordpress_cookies() {
		$_COOKIE['wordpress_logged_in_probe'] = 'session-value';
		$_COOKIE['wp-settings-1']             = 'editor';
		$_COOKIE['comment_author_probe']      = 'Someone';
		$_COOKIE['srfm_campaign']             = 'spring';

		$this->assertSame( '', Smart_Tags::parse_request_param( '{get_cookie:wordpress_logged_in_probe}' ) );
		$this->assertSame( '', Smart_Tags::parse_request_param( '{get_cookie:wp-settings-1}' ) );
		$this->assertSame( '', Smart_Tags::parse_request_param( '{get_cookie:comment_author_probe}' ) );
		$this->assertSame( 'spring', Smart_Tags::parse_request_param( '{get_cookie:srfm_campaign}' ), 'Control: an ordinary cookie still resolves.' );
	}

	/**
	 * The embedding post's title reaches a field default that was escaped while it was
	 * still the literal tag, so it has to carry its own escaping.
	 */
	public function test_embed_post_title_is_escaped() {
		$post_id              = $this->make_current_post( 'post' );
		$GLOBALS['post']      = get_post( $post_id );
		$GLOBALS['post']->post_title = 'x" autofocus data-probe="1';

		$resolved = Helper::get_string_value( $this->smart_tags->process_smart_tags( '{embed_post_title}' ) );

		$this->assertStringNotContainsString( '"', $resolved );
		$this->assertStringContainsString( '&quot;', $resolved );
	}

	/**
	 * Only leading whitespace and tab/CR/LF inside a scheme are ignored by a browser.
	 * A space elsewhere makes the value a relative URL, so the value is ordinary text.
	 */
	public function test_request_value_keeps_interior_spaces() {
		$_SERVER['QUERY_STRING'] = 'talk=Java%20Script%3A%20intro&tabbed=java%09script:alert(1)';

		$this->assertSame( 'Java Script: intro', Smart_Tags::parse_request_param( '{get_input:talk}' ) );

		// sanitize_text_field() collapses the tab to a space before the scheme check runs,
		// and a space cannot sit inside a scheme, so this is a relative URL to a browser.
		$this->assertSame( 'java script:alert(1)', Smart_Tags::parse_request_param( '{get_input:tabbed}' ) );
	}

	public function test_request_tag_allows_combining_marks() {
		$_SERVER['QUERY_STRING'] = '%E0%A4%A8%E0%A4%BE%E0%A4%AE=Asha';

		$this->assertSame( 'Asha', Smart_Tags::parse_request_param( '{get_input:नाम}' ) );
	}

	/**
	 * Visitor-controlled smart tags that resolve while a form renders.
	 *
	 * Each case sets the request state the tag reads, with a shortcode in it.
	 * {current_page_url} is percent-encoded by esc_url() today; it is kept here so
	 * the guarantee does not rest on that alone.
	 *
	 * @return array<string, array{0: string, 1: callable}>
	 */
	public function visitor_controlled_tag_provider() {
		return [
			'get_input'        => [
				'{get_input:msg}',
				static function () {
					$_SERVER['QUERY_STRING'] = 'msg=AA[srfm_probe]BB';
				},
			],
			'get_cookie'       => [
				'{get_cookie:msg}',
				static function () {
					$_COOKIE['msg'] = 'AA[srfm_probe]BB';
				},
			],
			'current_page_url' => [
				'{current_page_url}',
				static function () {
					$_SERVER['REQUEST_URI'] = '/contact/?x=[srfm_probe]';
				},
			],
			'http_referer'     => [
				'{http_referer}',
				static function () {
					$_SERVER['REQUEST_URI']       = '/contact/';
					$_REQUEST['_wp_http_referer'] = '/elsewhere/?x=[srfm_probe]';
				},
			],
		];
	}

	/**
	 * A shortcode carried in by the visitor is never run by the page render.
	 *
	 * Form content renders inside the_content, which runs do_shortcode() after
	 * the blocks, so a resolved value has to reach it with its brackets encoded.
	 *
	 * @dataProvider visitor_controlled_tag_provider
	 *
	 * @param string   $tag       Smart tag.
	 * @param callable $set_state Sets the request state the tag reads.
	 */
	public function test_render_form_does_not_let_a_visitor_value_run_a_shortcode( $tag, $set_state ) {
		$form_id = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$this->make_current_post( 'page' );
		$this->set_rendering_form_id( $form_id );
		$set_state();
		add_shortcode( 'srfm_probe', static fn() => 'EXECUTED' );

		$html     = '<p>' . $tag . '</p>';
		$rendered = $this->smart_tags->render_form( $html, $this->paragraph_block( $html ) );
		$output   = do_shortcode( $rendered );
		remove_shortcode( 'srfm_probe' );

		$this->assertStringNotContainsString( '[srfm_probe]', $rendered, 'the resolved value carries no shortcode brackets' );
		$this->assertStringNotContainsString( 'EXECUTED', $output );
	}

	/**
	 * End to end: a form embedded on a page with a {get_input:*} field default.
	 *
	 * The page's the_content renders the srfm/form block and then runs
	 * do_shortcode() over the whole page, form markup included.
	 */
	public function test_embedded_form_does_not_run_a_shortcode_from_the_query_string() {
		$form_id          = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Prefill',
				'post_content' => '<!-- wp:srfm/textarea {"block_id":"ta123456","slug":"message","label":"Message","defaultValue":"{get_input:msg}"} /-->',
			]
		);
		$this->post_ids[] = $form_id;
		$this->make_current_post( 'page' );
		$_SERVER['QUERY_STRING'] = 'msg=AA[srfm_probe]BB';
		add_shortcode( 'srfm_probe', static fn() => 'EXECUTED' );

		$output = apply_filters( 'the_content', '<!-- wp:srfm/form {"id":' . $form_id . '} /-->' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		remove_shortcode( 'srfm_probe' );

		$this->assertStringContainsString( 'AA&#091;srfm_probe&#093;BB', $output, 'the prefilled value still renders' );
		$this->assertStringNotContainsString( 'EXECUTED', $output );
	}

	/**
	 * Request values and page wrappers for the nested-pass test.
	 *
	 * @return array<string, array{0: string, 1: callable, 2: string, 3: bool}>
	 */
	public function nested_pass_provider() {
		$textarea = '<!-- wp:srfm/textarea {"block_id":"ta654321","slug":"message","label":"Message","defaultValue":"%s"} /-->';
		$input    = '<!-- wp:srfm/input {"block_id":"in654321","slug":"name","label":"Name","defaultValue":"%s"} /-->';

		return [
			'get_input, builder element'                => [
				sprintf( $textarea, '{get_input:msg}' ),
				static function () {
					$_SERVER['QUERY_STRING'] = 'msg=AA[srfm_probe]BB';
				},
				'builder',
				false,
			],
			'get_input, [sureforms] shortcode'          => [
				sprintf( $textarea, '{get_input:msg}' ),
				static function () {
					$_SERVER['QUERY_STRING'] = 'msg=AA[srfm_probe]BB';
				},
				'shortcode',
				false,
			],
			'get_input, input value attribute'          => [
				sprintf( $input, '{get_input:msg}' ),
				static function () {
					$_SERVER['QUERY_STRING'] = 'msg=AA[srfm_probe]BB';
				},
				'builder',
				true,
			],
			'http_referer carrying &#91; references'    => [
				sprintf( $textarea, '{http_referer}' ),
				static function () {
					$_SERVER['REQUEST_URI']       = '/contact/';
					$_REQUEST['_wp_http_referer'] = '/?a=&#91;srfm_probe&#93;';
				},
				'builder',
				false,
			],
			'http_referer, input value attribute'       => [
				sprintf( $input, '{http_referer}' ),
				static function () {
					$_SERVER['REQUEST_URI']       = '/contact/';
					$_REQUEST['_wp_http_referer'] = '/?a=&#91;srfm_probe&#93;';
				},
				'builder',
				true,
			],
		];
	}

	/**
	 * A form rendered inside a shortcode callback, with another shortcode pass over
	 * the result, never runs a shortcode carried in by the visitor.
	 *
	 * Page builders do this: Elementor's element cache renders each widget in its
	 * own [elementor-element] shortcode and the page's the_content then runs
	 * do_shortcode() again. The [sureforms] shortcode renders inside a callback
	 * too. Core's unescape_invalid_shortcodes() turns &#91; and &#93; back into
	 * brackets at the end of every pass that runs a shortcode, so the encoding has
	 * to survive one, including &#91; references already in the value.
	 *
	 * @dataProvider nested_pass_provider
	 *
	 * @param string   $field_block   Field block markup.
	 * @param callable $set_state     Sets the request state the tag reads.
	 * @param string   $wrapper       `builder` (a shortcode callback rendering the block) or `shortcode` ([sureforms]).
	 * @param bool     $allow_input   Let kses keep an <input> value attribute, as some sites' filters do.
	 */
	public function test_form_rendered_inside_a_shortcode_does_not_run_a_visitor_shortcode( $field_block, $set_state, $wrapper, $allow_input ) {
		$form_id          = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Prefill',
				'post_content' => $field_block,
			]
		);
		$this->post_ids[] = $form_id;
		$this->make_current_post( 'page' );
		$set_state();
		$allow = static function ( $tags, $context ) {
			if ( 'post' === $context ) {
				$tags['input'] = [ 'value' => true ];
			}
			return $tags;
		};
		if ( $allow_input ) {
			add_filter( 'wp_kses_allowed_html', $allow, 10, 2 );
		}
		add_shortcode( 'srfm_probe', static fn() => 'EXECUTED' );
		add_shortcode( 'srfm_builder_element', static fn() => do_blocks( '<!-- wp:srfm/form {"id":' . $form_id . '} /-->' ) );

		$page   = 'shortcode' === $wrapper ? '[sureforms id="' . $form_id . '"]' : '[srfm_builder_element]';
		$output = do_shortcode( do_shortcode( $page ) );
		remove_shortcode( 'srfm_probe' );
		remove_shortcode( 'srfm_builder_element' );
		remove_filter( 'wp_kses_allowed_html', $allow, 10 );

		$this->assertStringNotContainsString( 'EXECUTED', $output );
		$this->assertStringContainsString( '&#091;srfm_probe&#093;', $output, 'the prefilled value still renders' );
	}

	/**
	 * Shortcodes the site owner wrote into the form are untouched: only resolved
	 * values are encoded.
	 */
	public function test_render_form_keeps_shortcodes_written_into_the_form() {
		$form_id = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$this->set_rendering_form_id( $form_id );
		$_SERVER['QUERY_STRING'] = 'msg=hello';
		add_shortcode( 'srfm_probe', static fn() => 'EXECUTED' );

		$html   = '<p>[srfm_probe] {get_input:msg}</p>';
		$output = do_shortcode( $this->smart_tags->render_form( $html, $this->paragraph_block( $html ) ) );
		remove_shortcode( 'srfm_probe' );

		$this->assertSame( '<p>EXECUTED hello</p>', $output );
	}

	/**
	 * Outside the form render (emails, confirmations) values keep their brackets:
	 * no shortcode pass runs over them, and a visitor's "[1]" stays readable.
	 */
	public function test_process_smart_tags_keeps_brackets_outside_the_form_render() {
		$_SERVER['QUERY_STRING'] = 'msg=see+[1]';

		$this->assertSame( 'see [1]', $this->smart_tags->process_smart_tags( '{get_input:msg}', null, [] ) );
	}

	/**
	 * Tags that resolve from the visitor's own request or session mark the page as
	 * not cacheable, so a shared page cache never serves one visitor's value to another.
	 *
	 * @dataProvider per_visitor_tag_provider
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $tag Smart tag.
	 */
	public function test_smart_tags_callback_marks_page_uncacheable_for_per_visitor_tag( $tag ) {
		$this->assertFalse( defined( 'DONOTCACHEPAGE' ), 'Precondition: a fresh process has no cache opt-out.' );

		Smart_Tags::smart_tags_callback( $tag );

		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE, "{$tag} must opt the page out of page caching." );
	}

	/**
	 * Per-visitor smart tags.
	 *
	 * @return array<string, array<string>>
	 */
	public function per_visitor_tag_provider() {
		return [
			'ip'                => [ '{ip}' ],
			'http_referer'      => [ '{http_referer}' ],
			'get_cookie'        => [ '{get_cookie:ref}' ],
			'browser_name'      => [ '{browser_name}' ],
			'browser_platform'  => [ '{browser_platform}' ],
			'user_id'           => [ '{user_id}' ],
			'user_display_name' => [ '{user_display_name}' ],
			'user_first_name'   => [ '{user_first_name}' ],
			'user_last_name'    => [ '{user_last_name}' ],
			'user_email'        => [ '{user_email}' ],
			'user_login'        => [ '{user_login}' ],
		];
	}

	/**
	 * The opt-out holds on the front-end render path, where the value is written
	 * into the form markup, and when a filter supplies the value.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_render_form_marks_page_uncacheable_for_cookie_tag_even_when_filtered() {
		$form_id = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$this->set_rendering_form_id( $form_id );
		$_COOKIE['ref'] = 'campaign';
		add_filter( 'srfm_parse_smart_tags', static fn() => 'filtered' );

		$html = '<input value="{get_cookie:ref}" />';
		$this->assertSame( '<input value="filtered" />', $this->smart_tags->render_form( $html, $this->paragraph_block( $html ) ) );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
	}

	/**
	 * Tags whose value is the same for every visitor of a URL keep the page cacheable.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_smart_tags_callback_keeps_page_cacheable_for_shared_tags() {
		$_SERVER['QUERY_STRING'] = 'u=hello';

		foreach ( [ '{site_url}', '{site_title}', '{form_title}', '{date_mdy}', '{embed_post_id}', '{get_input:u}', '{current_page_url}' ] as $tag ) {
			Smart_Tags::smart_tags_callback( $tag );
		}

		$this->assertFalse( defined( 'DONOTCACHEPAGE' ) );
	}

	/**
	 * A value resolved while a form renders is inert to every later smart tag pass
	 * (nested blocks, then the srfm/form block's own render_block pass), and still
	 * reads as the original text once the browser decodes it.
	 */
	public function test_render_form_resolved_value_is_not_resolved_again() {
		$form_id = $this->make_current_post( SRFM_FORMS_POST_TYPE );
		$this->make_current_post( 'page' );
		$GLOBALS['post']->post_title = 'Hi {admin_email} [x]';
		$this->set_rendering_form_id( $form_id );

		$html  = '<p>{embed_post_title}</p>';
		$first = $this->smart_tags->render_form( $html, $this->paragraph_block( $html ) );

		$this->set_rendering_form_id( 0 );
		$form_block = [
			'blockName' => 'srfm/form',
			'attrs'     => [ 'id' => $form_id ],
		];
		$second     = $this->smart_tags->render_form( $first, $form_block );

		$this->assertSame( $first, $second );
		$this->assertStringNotContainsString( '{', $second );
		$this->assertStringNotContainsString( get_option( 'admin_email' ), $second );
		$this->assertSame( '<p>Hi {admin_email} [x]</p>', html_entity_decode( $second, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * End to end: a form embedded on a page whose field default is {embed_post_title}.
	 * The page title reaches the field as text, never as another smart tag.
	 */
	public function test_embedded_form_does_not_resolve_a_tag_from_the_post_title() {
		$form_id          = wp_insert_post(
			[
				'post_type'    => SRFM_FORMS_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Prefill',
				'post_content' => '<!-- wp:srfm/textarea {"block_id":"ta654321","slug":"message","label":"Message","defaultValue":"{embed_post_title}"} /-->',
			]
		);
		$this->post_ids[] = $form_id;
		$this->make_current_post( 'page' );
		$GLOBALS['post']->post_title = 'T {admin_email}';

		$output = apply_filters( 'the_content', '<!-- wp:srfm/form {"id":' . $form_id . '} /-->' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.

		$this->assertStringContainsString( 'T &#123;admin_email&#125;', $output, 'the title still renders as text' );
		$this->assertStringNotContainsString( get_option( 'admin_email' ), $output );
	}

	/**
	 * The textarea tag decodes the answer, so it makes comment starts text again: the email body
	 * is sanitized after the tags are filled in, and no block delimiter may reach kses there.
	 */
	public function test_process_smart_tags_keeps_comment_starts_of_a_textarea_answer_as_text() {
		$submission = [ 'srfm-textarea-a1b2c3d4-lbl-Tm90ZQ-note' => '&lt;!-- wp:a --&gt;&lt;&lt;svg&gt;!-- wp:b --&gt;x' ];
		$seen       = [];
		$spy        = static function ( $content ) use ( &$seen ) {
			$seen[] = $content;
			return $content;
		};

		$body = $this->smart_tags->process_smart_tags( '{form:note}', $submission );
		add_filter( 'pre_kses', $spy, 1 );
		Helper::kses_post( $body );
		remove_filter( 'pre_kses', $spy, 1 );

		$this->assertNotEmpty( $seen );
		foreach ( array_merge( $seen, [ $body ] ) as $content ) {
			$this->assertDoesNotMatchRegularExpression( '#<!--\s*+/?wp:#i', $content );
		}
		$this->assertStringContainsString( 'x', $body );
	}

	/**
	 * A tag inside a resolved value stays text: a submitted value that contains a tag the
	 * template also uses is not expanded, whatever order the tags appear in.
	 */
	public function test_process_smart_tags_does_not_expand_tags_inside_resolved_values() {
		$submission = [ 'srfm-textarea-a1b2c3d4-lbl-Tm90ZQ-note' => '{site_title}{admin_email}' ];

		$value_first = $this->smart_tags->process_smart_tags( 'Note: {form:note} | {site_title} {admin_email}', $submission );
		$this->assertSame(
			'Note: {site_title}{admin_email} | ' . get_option( 'blogname' ) . ' ' . get_option( 'admin_email' ),
			$value_first
		);

		$tag_first = $this->smart_tags->process_smart_tags( '{site_title} | {form:note}', $submission );
		$this->assertSame( get_option( 'blogname' ) . ' | {site_title}{admin_email}', $tag_first );

		// The same tag written twice in the template still resolves everywhere.
		$this->assertSame(
			get_option( 'blogname' ) . ' ' . get_option( 'blogname' ),
			$this->smart_tags->process_smart_tags( '{site_title} {site_title}' )
		);
	}

	/**
	 * Site layouts a page-URL smart tag has to resolve against.
	 *
	 * The request path (REQUEST_URI, _wp_http_referer) is absolute from the
	 * host root, so the result is the home URL's scheme + host + that path —
	 * neither siteurl (adds the core directory) nor home (repeats its subpath).
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public function page_url_layout_provider() {
		return [
			'root install'            => [ 'https://host.test', 'https://host.test', '/contact/?a=1', 'https://host.test/contact/?a=1' ],
			'core in a subdirectory'  => [ 'https://host.test', 'https://host.test/wp', '/contact/?a=1', 'https://host.test/contact/?a=1' ],
			'home in a subdirectory'  => [ 'https://host.test/blog', 'https://host.test/blog/wp', '/blog/contact/', 'https://host.test/blog/contact/' ],
			'home on a non-default port' => [ 'http://host.test:8080', 'http://host.test:8080', '/contact/', 'http://host.test:8080/contact/' ],
		];
	}

	/**
	 * Run $callback with the home and siteurl options overridden.
	 *
	 * @param string   $home     Home URL.
	 * @param string   $siteurl  Site (core) URL.
	 * @param callable $callback Code to run.
	 * @return mixed What $callback returns.
	 */
	private function with_site_urls( $home, $siteurl, $callback ) {
		$home_filter    = static fn() => $home;
		$siteurl_filter = static fn() => $siteurl;
		add_filter( 'pre_option_home', $home_filter );
		add_filter( 'pre_option_siteurl', $siteurl_filter );
		try {
			return $callback();
		} finally {
			remove_filter( 'pre_option_home', $home_filter );
			remove_filter( 'pre_option_siteurl', $siteurl_filter );
		}
	}

	/**
	 * {current_page_url} from the submitted _wp_http_referer is the page's real URL.
	 *
	 * @dataProvider page_url_layout_provider
	 *
	 * @param string $home     Home URL.
	 * @param string $siteurl  Site (core) URL.
	 * @param string $path     Request path from the host root.
	 * @param string $expected Expected URL.
	 */
	public function test_current_page_url_from_referer_field_matches_the_front_end_url( $home, $siteurl, $path, $expected ) {
		$result = $this->with_site_urls(
			$home,
			$siteurl,
			static fn() => Smart_Tags::smart_tags_callback( '{current_page_url}', null, [ '_wp_http_referer' => $path ] )
		);
		$this->assertSame( $expected, $result );
	}

	/**
	 * {current_page_url} from REQUEST_URI is the page's real URL.
	 *
	 * @dataProvider page_url_layout_provider
	 *
	 * @param string $home     Home URL.
	 * @param string $siteurl  Site (core) URL.
	 * @param string $path     Request path from the host root.
	 * @param string $expected Expected URL.
	 */
	public function test_current_page_url_from_request_uri_matches_the_front_end_url( $home, $siteurl, $path, $expected ) {
		$_SERVER['REQUEST_URI'] = $path;
		$result                 = $this->with_site_urls(
			$home,
			$siteurl,
			static fn() => Smart_Tags::smart_tags_callback( '{current_page_url}' )
		);
		$this->assertSame( $expected, $result );
	}

	/**
	 * {embed_post_url} is the page's real URL.
	 *
	 * @dataProvider page_url_layout_provider
	 *
	 * @param string $home     Home URL.
	 * @param string $siteurl  Site (core) URL.
	 * @param string $path     Request path from the host root.
	 * @param string $expected Expected URL.
	 */
	public function test_embed_post_url_matches_the_front_end_url( $home, $siteurl, $path, $expected ) {
		$this->make_current_post( 'page' );
		$_SERVER['REQUEST_URI'] = $path;
		$result                 = $this->with_site_urls(
			$home,
			$siteurl,
			static fn() => Smart_Tags::smart_tags_callback( '{embed_post_url}' )
		);
		$this->assertSame( $expected, $result );
	}

	/**
	 * A submitted referer path can only ever produce a URL on the site's own host.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function off_host_path_provider() {
		return [
			'userinfo'           => [ '@evil.test/x' ],
			'protocol-relative'  => [ '//evil.test/x' ],
			'backslash'          => [ '/\\evil.test/x' ],
			'absolute url'       => [ 'https://evil.test/x' ],
			'no leading slash'   => [ 'evil.test/x' ],
		];
	}

	/**
	 * @dataProvider off_host_path_provider
	 *
	 * @param string $path Submitted _wp_http_referer value.
	 */
	public function test_current_page_url_stays_on_the_home_host( $path ) {
		$result = $this->with_site_urls(
			'https://host.test',
			'https://host.test/wp',
			static fn() => Smart_Tags::smart_tags_callback( '{current_page_url}', null, [ '_wp_http_referer' => $path ] )
		);
		$this->assertStringStartsWith( 'https://host.test/', $result );
		$this->assertSame( 'host.test', wp_parse_url( $result, PHP_URL_HOST ) );
	}
}
