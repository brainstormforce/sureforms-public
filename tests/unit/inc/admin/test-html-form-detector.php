<?php
/**
 * Class Test_Html_Form_Detector
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Admin\Html_Form_Detector;

/**
 * Tests for Html_Form_Detector.
 *
 * Coverage strategy: most of the detector is composed of pure
 * transforms (`shorthand_to_sides`, `scrub_html_for_ai`,
 * `build_form_metadata`, `pick_hex`, `strip_internal_hints`). Those
 * are tested directly via reflection — no WP fixtures needed. The
 * IO-heavy methods (`enqueue_scripts`, `handle_convert_html_form`,
 * `extract_fields_via_ai`) are covered with thin smoke tests that
 * verify the public contract under a controlled environment, not
 * the full integration path (which is exercised end-to-end in
 * Playwright runs).
 */
class Test_Html_Form_Detector extends SRFM_Unit_Test_Case {

	/**
	 * Detector instance under test.
	 *
	 * @var Html_Form_Detector
	 */
	protected $detector;

	/**
	 * Admin user id used across tests.
	 *
	 * @var int
	 */
	protected $admin_id;

	/**
	 * Subscriber user id used across tests.
	 *
	 * @var int
	 */
	protected $subscriber_id;

	protected function setUp(): void {
		parent::setUp();
		$this->detector      = Html_Form_Detector::get_instance();
		$this->admin_id      = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$this->subscriber_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
	}

	protected function tearDown(): void {
		wp_set_current_user( 0 );
		wp_delete_user( $this->admin_id );
		wp_delete_user( $this->subscriber_id );
		$GLOBALS['current_screen'] = null;
		parent::tearDown();
	}

	/**
	 * Invoke a protected method on the detector via reflection.
	 *
	 * Mirrors the pattern in test-editor-nudge.php — keeps the
	 * public surface of the class small while still letting us
	 * exercise the pure transforms in isolation.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Positional arguments to pass.
	 * @return mixed Method return value.
	 */
	protected function call_protected( $method, array $args = [] ) {
		$ref = new \ReflectionMethod( Html_Form_Detector::class, $method );
		$ref->setAccessible( true );
		return $ref->invokeArgs( $this->detector, $args );
	}

	/**
	 * A rejected connection is reported as such, so the user knows to reconnect.
	 */
	public function test_extract_fields_via_ai_reports_reconnect_required() {
		$filter = static function () {
			return [
				'response' => [ 'code' => 401 ],
				'body'     => '{"code":"reconnect_required"}',
				'headers'  => [],
			];
		};
		add_filter( 'pre_http_request', $filter );
		$result = $this->call_protected( 'extract_fields_via_ai', [ '<form><input type="text"/></form>' ] );
		remove_filter( 'pre_http_request', $filter );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'srfm_html_convert_reconnect', $result->get_error_code() );
	}

	/**
	 * Force a block-editor screen so allow_load() can clear its
	 * screen-related guard.
	 */
	protected function force_block_editor_screen( $post_type = 'page' ) {
		$screen            = \WP_Screen::get( $post_type );
		$screen->id        = $post_type;
		$screen->post_type = $post_type;
		$screen->is_block_editor( true );
		set_current_screen( $screen );
	}

	public function test_allow_load() {
		// Non-admin context: false.
		$this->assertFalse( $this->detector->allow_load() );

		// Admin user but non-block-editor screen: false.
		wp_set_current_user( $this->admin_id );
		set_current_screen( 'dashboard' );
		$this->assertFalse( $this->detector->allow_load() );

		// Admin + block editor on a regular post type: true.
		$this->force_block_editor_screen( 'page' );
		$this->assertTrue( $this->detector->allow_load() );

		// Admin + block editor on the SureForms CPT: false (we never
		// want to convert from inside the form editor itself).
		$this->force_block_editor_screen( SRFM_FORMS_POST_TYPE );
		$this->assertFalse( $this->detector->allow_load() );

		// Subscriber cap fails the manage_options gate.
		wp_set_current_user( $this->subscriber_id );
		$this->force_block_editor_screen( 'page' );
		$this->assertFalse( $this->detector->allow_load() );
	}

	public function test_enqueue_scripts() {
		// Without admin context, the script handle must not be enqueued.
		$this->detector->enqueue_scripts();
		$this->assertFalse( wp_script_is( SRFM_SLUG . '-html-form-detector', 'enqueued' ) );

		// With allow_load() passing, the handle should be enqueued.
		wp_set_current_user( $this->admin_id );
		$this->force_block_editor_screen( 'page' );
		$this->detector->enqueue_scripts();
		$this->assertTrue( wp_script_is( SRFM_SLUG . '-html-form-detector', 'enqueued' ) );
	}

	public function test_register_rest_endpoint() {
		$endpoints = $this->detector->register_rest_endpoint( [] );
		$this->assertArrayHasKey( 'convert-html-form', $endpoints );

		$args = $endpoints['convert-html-form']['args'];
		$this->assertSame( 'array', $args['parsed_fields']['type'] );
		$this->assertSame( 'object', $args['styling']['type'] );
		$this->assertSame( 'string', $args['html']['type'] );

		// Existing routes are preserved (additive contract).
		$existing  = [ 'foo' => [ 'methods' => 'GET' ] ];
		$endpoints = $this->detector->register_rest_endpoint( $existing );
		$this->assertArrayHasKey( 'foo', $endpoints );
		$this->assertArrayHasKey( 'convert-html-form', $endpoints );

		// Non-array input is normalised to an array (defensive contract).
		$endpoints = $this->detector->register_rest_endpoint( 'not-an-array' );
		$this->assertIsArray( $endpoints );
		$this->assertArrayHasKey( 'convert-html-form', $endpoints );
	}

	public function test_handle_convert_html_form() {
		wp_set_current_user( $this->admin_id );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/convert-html-form' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_param( 'form_title', 'Test contact form' );
		$request->set_param(
			'parsed_fields',
			[
				[ 'label' => 'Name', 'fieldType' => 'input', 'required' => true ],
				[ 'label' => 'Email', 'fieldType' => 'email', 'required' => true ],
			]
		);
		$request->set_param( 'submit_text', 'Send' );
		$request->set_param( 'styling', [ 'textColor' => '#111111' ] );
		$request->set_param( 'confidence', 'high' );

		$result = $this->detector->handle_convert_html_form( $request );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'form_id', $result );
		$this->assertArrayHasKey( 'shortcode', $result );
		$this->assertGreaterThan( 0, $result['form_id'] );
		$this->assertSame( false, $result['used_ai'] );

		// Cleanup the created form.
		wp_delete_post( (int) $result['form_id'], true );
	}

	public function test_handle_convert_html_form_rejects_missing_nonce() {
		wp_set_current_user( $this->admin_id );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/convert-html-form' );
		$request->set_param(
			'parsed_fields',
			[ [ 'label' => 'Name', 'fieldType' => 'input', 'required' => true ] ]
		);

		$result = $this->detector->handle_convert_html_form( $request );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'srfm_html_convert_nonce_failed', $result->get_error_code() );
	}

	public function test_handle_convert_html_form_rejects_subscriber_with_forbidden() {
		// Locks in the capability-before-nonce order. A subscriber
		// (who can hold a valid `wp_rest` nonce — every logged-in
		// user gets one via `apiFetch`) must be bounced on the cap
		// check, not the nonce check, so a future loosening of
		// `current_user_can` cannot promote them to a 'nonce_failed'
		// 403 that might be retried with a fresh nonce.
		wp_set_current_user( $this->subscriber_id );

		$request = new \WP_REST_Request( 'POST', '/sureforms/v1/convert-html-form' );
		$request->add_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_param(
			'parsed_fields',
			[ [ 'label' => 'Name', 'fieldType' => 'input', 'required' => true ] ]
		);

		$result = $this->detector->handle_convert_html_form( $request );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'srfm_html_convert_forbidden', $result->get_error_code() );
	}

	public function test_apply_native_card_styling() {
		$form_id = self::factory()->post->create( [ 'post_type' => SRFM_FORMS_POST_TYPE ] );

		$this->call_protected(
			'apply_native_card_styling',
			[
				$form_id,
				[
					'formBackgroundColor' => '#fff8e7',
					'formPadding'         => '24px',
					'formBorderRadius'    => '12px',
				],
			]
		);

		$styling = get_post_meta( $form_id, '_srfm_forms_styling', true );
		$this->assertSame( 'color', $styling['bg_type'] );
		$this->assertSame( '#fff8e7', $styling['bg_color'] );
		$this->assertSame( 24.0, $styling['form_padding_top'] );
		$this->assertSame( 12.0, $styling['form_border_radius_top'] );
		$this->assertSame( 'px', $styling['form_padding_unit'] );
		$this->assertTrue( $styling['form_padding_link'] );

		// Empty styling: meta stays untouched. Compare against what the form was
		// created with rather than '' - creating a form seeds its own styling meta,
		// so an empty-string assertion was really asserting the seeding was absent.
		$other_form = self::factory()->post->create( [ 'post_type' => SRFM_FORMS_POST_TYPE ] );
		$before     = get_post_meta( $other_form, '_srfm_forms_styling', true );
		$this->call_protected( 'apply_native_card_styling', [ $other_form, [] ] );
		$this->assertSame( $before, get_post_meta( $other_form, '_srfm_forms_styling', true ) );

		wp_delete_post( $form_id, true );
		wp_delete_post( $other_form, true );
	}

	public function test_shorthand_to_sides() {
		// Single value applies to all four sides + `link` is true.
		$result = $this->call_protected( 'shorthand_to_sides', [ '24px' ] );
		$this->assertSame(
			[
				'top'    => 24.0,
				'right'  => 24.0,
				'bottom' => 24.0,
				'left'   => 24.0,
				'unit'   => 'px',
				'link'   => true,
			],
			$result
		);

		// Two values → vertical / horizontal.
		$result = $this->call_protected( 'shorthand_to_sides', [ '12px 16px' ] );
		$this->assertSame( 12.0, $result['top'] );
		$this->assertSame( 16.0, $result['right'] );
		$this->assertSame( 12.0, $result['bottom'] );
		$this->assertSame( 16.0, $result['left'] );
		$this->assertFalse( $result['link'] );

		// Three values → top, horizontal, bottom.
		$result = $this->call_protected( 'shorthand_to_sides', [ '5px 10px 15px' ] );
		$this->assertSame( 5.0, $result['top'] );
		$this->assertSame( 10.0, $result['right'] );
		$this->assertSame( 15.0, $result['bottom'] );
		$this->assertSame( 10.0, $result['left'] );

		// Four values → fully specified.
		$result = $this->call_protected( 'shorthand_to_sides', [ '1rem 2rem 3rem 4rem' ] );
		$this->assertSame( 'rem', $result['unit'] );
		$this->assertSame( 1.0, $result['top'] );
		$this->assertSame( 4.0, $result['left'] );

		// Disallowed unit rejected → null.
		$this->assertNull( $this->call_protected( 'shorthand_to_sides', [ '10vh' ] ) );

		// Garbage input rejected.
		$this->assertNull( $this->call_protected( 'shorthand_to_sides', [ 'calc(100% - 20px)' ] ) );
		$this->assertNull( $this->call_protected( 'shorthand_to_sides', [ '' ] ) );
		$this->assertNull( $this->call_protected( 'shorthand_to_sides', [ null ] ) );

		// Five+ tokens are too many — bail.
		$this->assertNull( $this->call_protected( 'shorthand_to_sides', [ '1px 2px 3px 4px 5px' ] ) );
	}

	public function test_extract_fields_via_ai() {
		// When the middleware is unreachable the method must surface a
		// WP_Error rather than throwing or returning garbage. Block the
		// request here rather than relying on CI having no network access.
		$block = static function () {
			return new \WP_Error( 'http_request_failed', 'Blocked in unit tests.' );
		};
		add_filter( 'pre_http_request', $block );
		$result = $this->call_protected( 'extract_fields_via_ai', [ '<form><input type="text"/></form>' ] );
		remove_filter( 'pre_http_request', $block );

		$this->assertInstanceOf( \WP_Error::class, $result );
	}

	public function test_scrub_html_for_ai() {
		$html = '<form action="/internal/submit" method="post">'
			. '<!-- INTERNAL_API_KEY=sk-live-abc123 do-not-leak -->'
			. '<input type="hidden" name="csrf" value="secret-token-123"/>'
			. '<input type="text" name="email" value="prefilled@example.com" required/>'
			. '<textarea name="draft">half-written reply containing pii@example.com</textarea>'
			. '<script>const API_TOKEN = "leak-me-please";</script>'
			. '<button type="submit">Send</button>'
			. '</form>';

		$scrubbed = $this->call_protected( 'scrub_html_for_ai', [ $html ] );

		// Hidden input gone.
		$this->assertStringNotContainsString( 'type="hidden"', $scrubbed );
		$this->assertStringNotContainsString( 'secret-token-123', $scrubbed );

		// Pre-filled value gone, but the structural element survives.
		$this->assertStringNotContainsString( 'prefilled@example.com', $scrubbed );
		$this->assertStringContainsString( 'name="email"', $scrubbed );

		// `required` boolean attribute is preserved (no `value=` to strip).
		$this->assertStringContainsString( 'required', $scrubbed );

		// `action` attribute is gone.
		$this->assertStringNotContainsString( '/internal/submit', $scrubbed );

		// HTML comments are stripped — they routinely host staging
		// notes / build hashes / API keys that have no business going
		// to the conversion middleware.
		$this->assertStringNotContainsString( 'INTERNAL_API_KEY', $scrubbed );
		$this->assertStringNotContainsString( 'do-not-leak', $scrubbed );

		// Textarea body is emptied so pre-filled drafts (often PII,
		// CSRF tokens, or server-rendered defaults) do not leave the
		// site. The opening/closing tags survive so the model still
		// sees a `<textarea>` at this position.
		$this->assertStringNotContainsString( 'half-written reply', $scrubbed );
		$this->assertStringNotContainsString( 'pii@example.com', $scrubbed );
		$this->assertMatchesRegularExpression( '#<textarea[^>]*>\s*</textarea>#', $scrubbed );

		// `<script>` is dropped with its body — inline tokens or
		// endpoint config must not be forwarded.
		$this->assertStringNotContainsString( 'API_TOKEN', $scrubbed );
		$this->assertStringNotContainsString( 'leak-me-please', $scrubbed );
		$this->assertStringNotContainsString( '<script', $scrubbed );

		// Non-string input collapses to empty string defensively.
		$this->assertSame( '', $this->call_protected( 'scrub_html_for_ai', [ null ] ) );
	}

	/**
	 * Block mixing the target form with content the AI does not need.
	 *
	 * Every `*_FIXTURE` marker must stay on-site; the label / option /
	 * legend / button text must still reach the model.
	 *
	 * @return string
	 */
	protected function mixed_block_fixture() {
		return '<p>OUTSIDE_FIXTURE</p>'
			. '<div data-wrap="WRAP_FIXTURE">'
			. '<form data-token="ATTRIBUTE_FIXTURE" onsubmit="track(\'INLINE_FIXTURE\')" class="CLASS_FIXTURE" style="color:red">'
			. '<label for="fav">Favourite colour</label>'
			. '<input type="color" id="fav" name="fav" required data-k="DATA_FIXTURE" onclick="go(\'ONCLICK_FIXTURE\')">'
			. '<select name="plan" required><option value="VALUE_FIXTURE">Gold plan</option></select>'
			. '<fieldset><legend>Contact by</legend><label><input type="radio" name="via"> Email</label></fieldset>'
			. '<a href="https://example.com/?sig=LINK_FIXTURE">terms</a>'
			. '<img src="/img?sig=IMG_FIXTURE" alt="">'
			. '<style>.x{background:url(STYLE_FIXTURE)}</style>'
			. '<script>var t = "SCRIPT_FIXTURE";</script>'
			. '<button formaction="/handler?key=URL_FIXTURE">Send</button>'
			. '</form></div>'
			. '<p>AFTER_FIXTURE</p>'
			. '<form><input name="SECOND_FORM_FIXTURE"></form>';
	}

	/**
	 * Assert the AI payload keeps the field structure and nothing else.
	 *
	 * @param string $payload Outbound payload.
	 */
	protected function assert_minimal_ai_payload( $payload ) {
		foreach ( [ 'OUTSIDE', 'WRAP', 'ATTRIBUTE', 'INLINE', 'CLASS', 'DATA', 'ONCLICK', 'VALUE', 'LINK', 'IMG', 'STYLE', 'SCRIPT', 'URL', 'AFTER', 'SECOND_FORM' ] as $marker ) {
			$this->assertStringNotContainsString( $marker . '_FIXTURE', $payload );
		}
		foreach ( [ 'Favourite colour', 'Gold plan', 'Contact by', 'Email', 'Send', 'type="color"', 'name="fav"', 'for="fav"', 'required', '<select', '<option' ] as $kept ) {
			// `stripslashes` undoes JSON's `\"` when $payload is the request body.
			$this->assertStringContainsString( $kept, stripslashes( $payload ) );
		}
	}

	public function test_scrub_html_for_ai_keeps_only_first_form_structure() {
		$this->assert_minimal_ai_payload( $this->call_protected( 'scrub_html_for_ai', [ $this->mixed_block_fixture() ] ) );

		// Non-ASCII label text survives the DOM round trip unmangled.
		$this->assertStringContainsString( 'Prénom', $this->call_protected( 'scrub_html_for_ai', [ '<form><label>Prénom</label><input></form>' ] ) );

		// No `<form>` → nothing to send.
		$this->assertSame( '', $this->call_protected( 'scrub_html_for_ai', [ '<p>No form here, SECRET</p>' ] ) );
		$this->assertSame( '', $this->call_protected( 'scrub_html_for_ai', [ '' ] ) );
		$this->assertSame( '', $this->call_protected( 'scrub_html_for_ai', [ [ '<form><input></form>' ] ] ) );
	}

	public function test_scrub_html_for_ai_picks_first_visible_form_in_document() {
		// A stray end tag closes the parser wrapper early; the form is still found.
		$stray = $this->call_protected( 'scrub_html_for_ai', [ '<div>Intro</div></div><form><label>Full name</label><input name="full_name"></form>' ] );
		$this->assertNotSame( '', $stray );
		$this->assertStringContainsString( 'name="full_name"', $stray );

		// A form inside a non-rendered element is skipped in favour of the visible one.
		$visible = $this->call_protected( 'scrub_html_for_ai', [ '<template><form><input name="TPL"></form></template><noscript><form><input name="NOSCRIPT"></form></noscript><form><input name="real"></form>' ] );
		$this->assertStringContainsString( 'name="real"', $visible );
		$this->assertStringNotContainsString( 'TPL', $visible );
		$this->assertStringNotContainsString( 'NOSCRIPT', $visible );

		// Only non-rendered forms → nothing to send.
		$this->assertSame( '', $this->call_protected( 'scrub_html_for_ai', [ '<template><form><input name="TPL"></form></template>' ] ) );

		// Apostrophes reach the model literally, in text and in attributes.
		$quoted = $this->call_protected( 'scrub_html_for_ai', [ '<form><label>What\'s your name?</label><input name="n" placeholder="It\'s &quot;you&quot;"></form>' ] );
		$this->assertStringContainsString( "What's your name?", $quoted );
		$this->assertStringContainsString( 'placeholder="It\'s &quot;you&quot;"', $quoted );
	}

	public function test_find_first_visible_form() {
		$root = $this->call_protected( 'load_html_root', [ '<p>Intro</p></div><template><form id="tpl"></form></template><noscript><form id="ns"></form></noscript><form id="real"></form><form id="later"></form>', 'srfm-test-root' ] );
		$form = $this->call_protected( 'find_first_visible_form', [ $root ] );
		$this->assertInstanceOf( \DOMElement::class, $form );
		$this->assertSame( 'real', $form->getAttribute( 'id' ) );

		$hidden_only = $this->call_protected( 'load_html_root', [ '<template><form></form></template><p>No visible form</p>', 'srfm-test-root' ] );
		$this->assertNull( $this->call_protected( 'find_first_visible_form', [ $hidden_only ] ) );
	}

	public function test_serialize_node_for_ai() {
		$root = $this->call_protected( 'load_html_root', [ '<form action="/x"><div class="wrap" onclick="go()"><label for="e" class="c">Email &amp; <b>name</b></label></div><input type="hidden" name="t" value="secret"><input type="email" id="e" name="e" value="prefilled" data-k="v" required><textarea name="d">pii</textarea><script>leak()</script><!-- note --></form>', 'srfm-test-root' ] );
		$form = $root->getElementsByTagName( 'form' )->item( 0 );

		$this->assertSame(
			'<form><label for="e">Email &amp; name</label><input type="email" name="e" id="e" required><textarea name="d"></textarea></form>',
			$this->call_protected( 'serialize_node_for_ai', [ $form ] )
		);

		// Text is whitespace-collapsed and escaped; non-element, non-text nodes yield nothing.
		$doc = new \DOMDocument();
		$this->assertSame( 'a &lt;b&gt; c', $this->call_protected( 'serialize_node_for_ai', [ $doc->createTextNode( "a   <b>\n c" ) ] ) );
		$this->assertSame( '', $this->call_protected( 'serialize_node_for_ai', [ $doc->createComment( 'secret' ) ] ) );
		$this->assertSame( '', $this->call_protected( 'serialize_node_for_ai', [ $doc->createCDATASection( 'secret' ) ] ) );
	}

	public function test_load_html_root() {
		$root = $this->call_protected( 'load_html_root', [ '<form><label>Prénom</label><input name="n"></form>', 'srfm-test-root' ] );

		$this->assertInstanceOf( \DOMElement::class, $root );
		$this->assertSame( 'srfm-test-root', $root->getAttribute( 'id' ) );
		$this->assertSame( 1, $root->getElementsByTagName( 'form' )->length );
		$this->assertSame( 'Prénom', $root->getElementsByTagName( 'label' )->item( 0 )->textContent );

		$this->assertNull( $this->call_protected( 'load_html_root', [ '', 'srfm-test-root' ] ) );
		$this->assertNull( $this->call_protected( 'load_html_root', [ [ '<form></form>' ], 'srfm-test-root' ] ) );
		$this->assertNull( $this->call_protected( 'load_html_root', [ null, 'srfm-test-root' ] ) );
	}

	public function test_extract_fields_via_ai_outbound_request_is_minimal() {
		$sent    = [];
		$capture = static function ( $pre, $args ) use ( &$sent ) {
			$sent[] = isset( $args['body'] ) ? (string) $args['body'] : '';
			return new \WP_Error( 'http_request_failed', 'Blocked in unit tests.' );
		};
		add_filter( 'pre_http_request', $capture, 10, 2 );
		try {
			$this->call_protected( 'extract_fields_via_ai', [ $this->mixed_block_fixture() ] );
			$no_form = $this->call_protected( 'extract_fields_via_ai', [ '<p>No form here</p>' ] );
		} finally {
			remove_filter( 'pre_http_request', $capture, 10 );
		}

		$this->assertCount( 1, $sent, 'A block with no <form> must not reach the middleware.' );
		$this->assert_minimal_ai_payload( $sent[0] );
		$this->assertInstanceOf( \WP_Error::class, $no_form );
	}

	public function test_build_form_metadata() {
		$meta = $this->call_protected(
			'build_form_metadata',
			[
				'Submit Now',
				[
					'textColor'          => '#111111',
					'primaryColor'       => '#c2410c',
					'textColorOnPrimary' => '#ffffff',
				],
			]
		);

		$this->assertSame( 'Submit Now', $meta['general']['submitText'] );
		$this->assertFalse( $meta['instantForm']['showTitle'] );
		$this->assertSame( '#111111', $meta['formStyling']['textColor'] );
		$this->assertSame( '#c2410c', $meta['formStyling']['primaryColor'] );
		$this->assertSame( 'medium', $meta['formStyling']['fieldSpacing'] );

		// Empty submit text omits the general slice.
		$meta = $this->call_protected( 'build_form_metadata', [ '', [] ] );
		$this->assertArrayNotHasKey( 'general', $meta );

		// Falsy / invalid hex falls back to the safe default.
		$meta = $this->call_protected( 'build_form_metadata', [ '', [ 'textColor' => 'not-a-hex' ] ] );
		$this->assertSame( '#1E1E1E', $meta['formStyling']['textColor'] );

		// `formBackgroundColor` is intentionally NOT applied through
		// `formMetaData` — the `Form_Metadata` trait only exposes the
		// colors + field-spacing slice, so the background is routed
		// through `apply_native_card_styling` to `_srfm_forms_styling`
		// instead. Asserting it landed in `instantForm` would lock in
		// a contract the method explicitly disclaims (see the comment
		// at the bottom of `build_form_metadata`). That assertion is
		// covered by `test_apply_native_card_styling` below.
		$meta = $this->call_protected( 'build_form_metadata', [ '', [ 'formBackgroundColor' => '#abcdef' ] ] );
		$this->assertArrayNotHasKey( 'formBackgroundColor', $meta['instantForm'] );
	}

	public function test_pick_hex() {
		$this->assertSame( '#abcdef', $this->call_protected( 'pick_hex', [ '#abcdef', '#000000' ] ) );
		$this->assertSame( '#000000', $this->call_protected( 'pick_hex', [ '', '#000000' ] ) );
		$this->assertSame( '#000000', $this->call_protected( 'pick_hex', [ 'not-a-hex', '#000000' ] ) );
		$this->assertSame( '#000000', $this->call_protected( 'pick_hex', [ null, '#000000' ] ) );
	}

	public function test_strip_internal_hints() {
		$result = $this->call_protected(
			'strip_internal_hints',
			[
				[
					[
						'label'        => 'Name',
						'fieldType'    => 'input',
						'_groupName'   => 'group_a',
						'_optionValue' => 'val',
						'_groupLabel'  => 'Group A',
						'confidence'   => 'high',
					],
					'not-an-array-entry',
				],
			]
		);

		$this->assertCount( 1, $result );
		$this->assertSame( 'Name', $result[0]['label'] );
		$this->assertArrayNotHasKey( '_groupName', $result[0] );
		$this->assertArrayNotHasKey( '_optionValue', $result[0] );
		$this->assertArrayNotHasKey( '_groupLabel', $result[0] );
		$this->assertArrayNotHasKey( 'confidence', $result[0] );
	}

	public function test_strip_unsafe_html_in_fields() {
		// Simulates a sloppy `srfm_html_form_detector_refine_fields`
		// callback that re-introduces raw HTML in properties
		// `Create_Form` does not know to sanitize. The defensive sweep
		// must strip tags from every string leaf at any depth.
		$result = $this->call_protected(
			'strip_unsafe_html_in_fields',
			[
				[
					[
						'label'        => 'Name <script>alert(1)</script>',
						'fieldType'    => 'input',
						'helpText'     => 'Hint <img src=x onerror=alert(1)>',
						'fieldOptions' => [
							[
								'label' => 'Yes <iframe src=//evil>',
								'value' => 'yes',
							],
							[
								'label' => 'No',
								'value' => 'no',
							],
						],
						'allowedFormats' => [ 'jpg<script>', 'png' ],
						'required'       => true,
						'maxFiles'       => 5,
					],
					'not-an-array-entry',
				],
			]
		);

		$this->assertCount( 1, $result );

		// A <script> element is removed whole - tags and the code between them -
		// so the payload does not survive as text the way an <img>/<iframe>
		// attribute payload does.
		$this->assertSame( 'Name', $result[0]['label'] );
		// The sweep trims, so the gap left by the removed tag does not linger.
		$this->assertSame( 'Hint', $result[0]['helpText'] );
		$this->assertSame( 'Yes', $result[0]['fieldOptions'][0]['label'] );
		$this->assertSame( 'yes', $result[0]['fieldOptions'][0]['value'] );
		$this->assertSame( 'No', $result[0]['fieldOptions'][1]['label'] );
		// Scalars survive.
		$this->assertTrue( $result[0]['required'] );
		$this->assertSame( 5, $result[0]['maxFiles'] );
		// Nested array of strings — each leaf cleaned.
		$this->assertSame( [ 'jpg', 'png' ], $result[0]['allowedFormats'] );
	}

	public function test_strip_form_for_preservation_kses_for_non_unfiltered() {
		/*
		 * A user without `unfiltered_html` - `<script>` outside the form must be
		 * stripped. The role alone is not enough to express that: on single-site
		 * WordPress an editor *does* hold unfiltered_html (only multisite takes
		 * it away), so the cap has to be denied explicitly or this asserts the
		 * unfiltered branch by accident.
		 */
		$user_id = self::factory()->user->create( [ 'role' => 'editor' ] );
		wp_set_current_user( $user_id );

		$deny_unfiltered_html = static function ( $allcaps ) {
			unset( $allcaps['unfiltered_html'] );
			return $allcaps;
		};
		add_filter( 'user_has_cap', $deny_unfiltered_html );

		// Cleaned up whatever happens: a leaked cap filter would run every later
		// test without unfiltered_html.
		try {
			$html = '<div class="wrap"><h2>Free eBook</h2>'
				. '<form><input type="email" name="email" required></form>'
				. '<p>Thanks for signing up.</p>'
				. '<script>alert("xss")</script>'
				. '</div>';

			$preserved = $this->call_protected( 'strip_form_for_preservation', [ $html ] );

			$this->assertStringContainsString( '<h2>Free eBook</h2>', $preserved );
			$this->assertStringContainsString( 'Thanks for signing up', $preserved );
			$this->assertStringNotContainsString( '<form', $preserved );
			$this->assertStringNotContainsString( '<script', $preserved );

			// wp_kses_post() removes the element. Up to WordPress 7.1 it keeps the
			// text inside it, which is inert once the tags are gone; from 7.2 it drops
			// a script's contents too. Assert the whole result for both, so any other
			// change to what survives has to be made deliberately.
			$this->assertContains(
				$preserved,
				[
					'<div class="wrap"><h2>Free eBook</h2><p>Thanks for signing up.</p>alert("xss")</div>',
					'<div class="wrap"><h2>Free eBook</h2><p>Thanks for signing up.</p></div>',
				]
			);
		} finally {
			remove_filter( 'user_has_cap', $deny_unfiltered_html );
			wp_set_current_user( 0 );
			wp_delete_user( $user_id );
		}
	}

	public function test_strip_form_for_preservation_preserves_form_only_block() {
		// When the source block held only the `<form>` (no wrapper),
		// the preserved markup must be empty so the caller can fall
		// through to the historical one-block-for-one-block swap.
		wp_set_current_user( $this->admin_id );

		$html      = '<form><input type="text" name="x"></form>';
		$preserved = $this->call_protected( 'strip_form_for_preservation', [ $html ] );

		$this->assertSame( '', $preserved );
	}

	public function test_strip_form_for_preservation_removes_first_visible_form() {
		wp_set_current_user( $this->admin_id );

		$preserved = $this->call_protected( 'strip_form_for_preservation', [ '<template><form><input name="TPL"></form></template><form><input name="real"></form>' ] );

		$this->assertStringNotContainsString( 'name="real"', $preserved );
		$this->assertStringContainsString( 'TPL', $preserved );
	}

	public function test_strip_form_for_preservation_empty_input() {
		$this->assertSame( '', $this->call_protected( 'strip_form_for_preservation', [ '' ] ) );
		$this->assertSame( '', $this->call_protected( 'strip_form_for_preservation', [ null ] ) );
	}
}
