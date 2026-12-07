<?php
/**
 * Class Test_Analytics
 *
 * Tests for embed styling analytics and MCP analytics boolean_values and state-based events.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Admin\Analytics;
use SRFM\Inc\Admin\Promotion;
use SRFM\Inc\Features;
use SRFM\Inc\Helper;
use SRFM\Inc\Onboarding;

/**
 * Tests for embed styling and MCP analytics tracking.
 */
class Test_Analytics extends TestCase {

	/**
	 * Clean up options and analytics state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// Reset MCP settings.
		delete_option( 'srfm_mcp_settings_options' );

		// Reset analytics events dedup state.
		Helper::update_srfm_option( 'usage_events_pushed', [] );
		Helper::update_srfm_option( 'usage_events_pending', [] );

		/*
		 * did_action( 'shutdown' ) is process-global, and Analytics deliberately
		 * tracks plugin_activated immediately once it is non-zero. The tests below
		 * fire shutdown by hand, so without this reset the first of them changes
		 * the behaviour under test for every later one - the event gets recorded
		 * at construction, before the test has set up the state it is asserting on.
		 * Leaked callbacks from a previous instance are dropped for the same reason.
		 */
		remove_all_actions( 'shutdown' );
		unset( $GLOBALS['wp_actions']['shutdown'] );
	}

	/**
	 * Clean up after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		// Clear object cache.
		wp_cache_flush();

		// Reset the AI starter counters so they don't leak into other tests.
		Helper::update_srfm_option( 'ai_starter_usage', [] );

		// Delete template forms here too, so a failing test can't leak them
		// into the published / with-entries counts of the next one.
		$this->delete_template_forms();

		// Clean up any test posts.
		$posts = get_posts(
			[
				'post_type'   => 'any',
				'post_status' => 'any',
				'numberposts' => -1,
				'meta_key'    => '_srfm_test_post',
			]
		);
		foreach ( $posts as $post ) {
			wp_delete_post( $post->ID, true );
		}

		// Reset analytics events — clear both pending queue and pushed dedup.
		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();

		// Reset MCP settings and options.
		delete_option( 'srfm_mcp_settings_options' );
		Helper::update_srfm_option( 'usage_events_pushed', [] );
		Helper::update_srfm_option( 'usage_events_pending', [] );

		delete_option( Features::OPTION );
		Features::reset();

		// Only the onboarding_completed tests touch these, and this class has no
		// DB rollback, so put back exactly what was there rather than blanketing
		// every test in the class with a write.
		if ( null !== $this->onboarding_options_backup ) {
			foreach ( $this->onboarding_options_backup as $key => $value ) {
				Helper::update_srfm_option( $key, $value );
			}
			$this->onboarding_options_backup = null;
		}

		parent::tearDown();
	}

	// ─── onboarding_completed (state event) ───────────────────────

	/**
	 * Onboarding options as they were before a test overwrote them, or null
	 * when the running test never touched them.
	 *
	 * @var array<string,mixed>|null
	 */
	private $onboarding_options_backup = null;

	/**
	 * Store an onboarding analytics blob, run state detection, and return the
	 * properties the onboarding_completed event was tracked with.
	 *
	 * @param array<string,mixed> $blob The onboarding_analytics option value.
	 * @return array<string,mixed>
	 */
	private function detect_onboarding_completed_props( array $blob ) {
		$this->onboarding_options_backup = [
			'onboarding_completed'       => Helper::get_srfm_option( 'onboarding_completed', 'no' ),
			'onboarding_analytics'       => Helper::get_srfm_option( 'onboarding_analytics', [] ),
			'onboarding_event_v2_flushed' => Helper::get_srfm_option( 'onboarding_event_v2_flushed', false ),
		];

		Onboarding::get_instance()->set_onboarding_status( 'yes' );
		Helper::update_srfm_option( 'onboarding_event_v2_flushed', true );
		Helper::update_srfm_option( 'onboarding_analytics', $blob );

		// Invoke the detector on the existing singleton rather than constructing
		// a second Analytics. The constructor registers four callbacks, and a new
		// object identity means add_action cannot dedupe them -- they would
		// survive this test and fire on every later test's save_post.
		$detect = new \ReflectionMethod( Analytics::class, 'detect_state_events' );
		$detect->setAccessible( true );
		$detect->invoke( Analytics::get_instance() );

		$pending = get_option( 'srfm_options', [] )['usage_events_pending'] ?? [];
		foreach ( $pending as $event ) {
			if ( 'onboarding_completed' === ( $event['event_name'] ?? '' ) ) {
				return $event['properties'] ?? [];
			}
		}

		$this->fail( 'onboarding_completed was not tracked.' );
	}

	/**
	 * The add-ons step reports the tabs the user opened and whether they clicked
	 * Upgrade; the cache step reports whether the warning was acknowledged.
	 */
	public function test_onboarding_completed_maps_viewed_tabs_upgrade_and_cache_ack() {
		$props = $this->detect_onboarding_completed_props(
			[
				'skippedSteps'             => [ 'connect' ],
				'premiumFeatures'          => [
					'viewedTabs'     => [ 'multistep', 'conditional' ],
					'upgradeClicked' => true,
					// Present on purpose. The assertions below claim the old
					// mapping is gone, and without this key in the blob they pass
					// against the old code too.
					'selectedFeatures' => [ 'multistep', 'calculations' ],
				],
				'cacheConflictAcknowledged' => true,
				'completed'                => true,
			]
		);

		$this->assertSame( 'connect', $props['skipped_steps'] );
		$this->assertSame( 'multistep,conditional', $props['viewed_premium_tabs'] );
		$this->assertSame( 'yes', $props['premium_upgrade_clicked'] );
		$this->assertSame( 'yes', $props['cache_conflict_acknowledged'] );
		$this->assertArrayNotHasKey( 'selected_premium_features', $props );
		$this->assertArrayNotHasKey( 'premium_features_count', $props );
	}

	/**
	 * A blob written by an older wizard (no tab / cache keys) must not emit the
	 * new properties, so dashboards can tell "not tracked" from "no".
	 */
	public function test_onboarding_completed_omits_new_props_when_absent() {
		$props = $this->detect_onboarding_completed_props(
			[
				'skippedSteps' => [ 'emailDelivery' ],
				'completed'    => true,
			]
		);

		$this->assertSame( 'emailDelivery', $props['skipped_steps'] );
		$this->assertArrayNotHasKey( 'viewed_premium_tabs', $props );
		$this->assertArrayNotHasKey( 'premium_upgrade_clicked', $props );
		$this->assertArrayNotHasKey( 'cache_conflict_acknowledged', $props );
	}

	/**
	 * A null flag means "this step never rendered" and must emit nothing.
	 *
	 * Distinct from the absent-key case above: that one passes because the key is
	 * missing, this one because the value is null, and they are different paths
	 * through isset(). Both are needed -- a refactor to array_key_exists() would
	 * invert the meaning of both properties and leave the absent-key test green.
	 */
	public function test_onboarding_completed_omits_new_props_when_null() {
		$props = $this->detect_onboarding_completed_props(
			[
				'skippedSteps'              => [ 'connect' ],
				'premiumFeatures'           => [ 'upgradeClicked' => null ],
				'cacheConflictAcknowledged' => null,
				'completed'                 => true,
			]
		);

		$this->assertArrayNotHasKey( 'premium_upgrade_clicked', $props );
		$this->assertArrayNotHasKey( 'cache_conflict_acknowledged', $props );
	}

	/**
	 * false is a real answer and must be reported, not swallowed with null.
	 */
	public function test_onboarding_completed_reports_false_flags_as_no() {
		$props = $this->detect_onboarding_completed_props(
			[
				'premiumFeatures'           => [ 'upgradeClicked' => false ],
				'cacheConflictAcknowledged' => false,
				'completed'                 => true,
			]
		);

		$this->assertSame( 'no', $props['premium_upgrade_clicked'] );
		$this->assertSame( 'no', $props['cache_conflict_acknowledged'] );
	}

	/**
	 * viewedTabs is whatever the wizard POSTed, so only known slugs get through.
	 *
	 * The tabs are a closed set of four. Intersecting against it drops arrays,
	 * nulls and booleans that would otherwise stringify into the property, and
	 * caps its length at the same time.
	 */
	public function test_onboarding_completed_keeps_only_known_premium_tabs() {
		$props = $this->detect_onboarding_completed_props(
			[
				'premiumFeatures' => [
					'viewedTabs' => [
						'multistep',
						[ 'x' ],
						null,
						true,
						'not-a-tab',
						'conversational',
					],
				],
				'completed'       => true,
			]
		);

		$this->assertSame(
			'multistep,conversational',
			$props['viewed_premium_tabs']
		);
	}

	/**
	 * Which wizard produced the blob. Every onboarding_completed event must carry
	 * it, so old and new onboarding can be split with one filter instead of
	 * inferred from which properties happen to be present -- a v2 run on a Pro
	 * install with no caching plugin emits none of the new properties and would
	 * otherwise be indistinguishable from a v1 run.
	 *
	 * Three tests rather than three calls in one: track() dedupes per event name
	 * and only setUp() resets that, so a second detect in the same test would
	 * hand back the first call's properties.
	 */
	public function test_onboarding_completed_reports_onboarding_v2_yes() {
		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2' => true,
				'completed'    => true,
			]
		);

		$this->assertSame( 'yes', $props['onboarding_v2'] );
	}

	/**
	 * A blob from the old wizard has no onboardingV2 key. Deliberately not the
	 * isset() shape the other flags use: absence IS the legacy case, so it has to
	 * produce a value rather than nothing.
	 */
	public function test_onboarding_completed_reports_onboarding_v2_no_for_a_legacy_blob() {
		$props = $this->detect_onboarding_completed_props(
			[
				'premiumFeatures' => [ 'selectedFeatures' => [ 'multistep' ] ],
				'completed'       => true,
			]
		);

		$this->assertSame( 'no', $props['onboarding_v2'] );
	}

	/**
	 * No blob at all: onboarding was completed before analytics were captured.
	 * The other properties are all inside the non-empty guard; this one must not be.
	 */
	public function test_onboarding_completed_reports_onboarding_v2_no_without_a_blob() {
		$props = $this->detect_onboarding_completed_props( [] );

		$this->assertSame( 'no', $props['onboarding_v2'] );
	}

	/**
	 * The email delivery step reports the delivery state on arrival and on
	 * leaving, what the owner did, and whether SureMail was opened.
	 */
	public function test_onboarding_completed_maps_the_email_delivery_step() {
		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2'  => true,
				'emailDelivery' => [
					'stateAtStep'    => 'not_configured',
					'finalState'     => 'suremail_no_connection',
					'action'         => 'skip',
					'suremailOpened' => true,
					'consented'      => true,
					'provision'      => 'already_registered',
					'option'         => 'surecontact',
				],
			]
		);

		$this->assertSame( 'not_configured', $props['email_delivery_state_at_step'] );
		$this->assertSame( 'suremail_no_connection', $props['email_delivery_state_at_exit'] );
		$this->assertSame( 'skip', $props['email_delivery_action'] );
		$this->assertSame( 'yes', $props['email_delivery_suremail_opened'] );
		$this->assertSame( 'yes', $props['email_delivery_consented'] );
		$this->assertSame( 'already_registered', $props['email_delivery_provision'] );
		$this->assertSame( 'surecontact', $props['email_delivery_option'] );
	}

	/**
	 * Choosing another provider installs SureMail and moves on, which is its
	 * own action.
	 */
	public function test_onboarding_completed_maps_the_other_smtp_choice() {
		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2'  => true,
				'emailDelivery' => [
					'action' => 'install_other_smtp',
					'option' => 'other_smtp',
				],
			]
		);

		$this->assertSame( 'install_other_smtp', $props['email_delivery_action'] );
		$this->assertSame( 'other_smtp', $props['email_delivery_option'] );
	}

	/**
	 * The blob is whatever the wizard POSTed: unknown states and actions are
	 * dropped rather than forwarded.
	 */
	public function test_onboarding_completed_drops_unknown_email_delivery_values() {
		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2'  => true,
				'emailDelivery' => [
					'stateAtStep' => 'delivered<script>',
					'finalState'  => [ 'ready' ],
					'action'      => 'drop table',
					'provision'   => 'pwned',
					'option'      => 'mailchimp',
				],
			]
		);

		$this->assertArrayNotHasKey( 'email_delivery_state_at_step', $props );
		$this->assertArrayNotHasKey( 'email_delivery_state_at_exit', $props );
		$this->assertArrayNotHasKey( 'email_delivery_action', $props );
		$this->assertArrayNotHasKey( 'email_delivery_suremail_opened', $props );
		$this->assertArrayNotHasKey( 'email_delivery_consented', $props );
		$this->assertArrayNotHasKey( 'email_delivery_provision', $props );
		$this->assertArrayNotHasKey( 'email_delivery_option', $props );
	}

	/**
	 * Run the email delivery check and return the tracked event, if any.
	 *
	 * @return array<string,mixed>|null
	 */
	private function detect_email_delivery_event() {
		\SRFM\Inc\Email_Delivery\Status::reset();

		Analytics::get_instance()->track_email_delivery_status();

		$pending = get_option( 'srfm_options', [] )['usage_events_pending'] ?? [];
		foreach ( $pending as $event ) {
			if ( 'email_delivery_status' === ( $event['event_name'] ?? '' ) ) {
				return $event;
			}
		}
		return null;
	}

	/**
	 * The site's email delivery state is sent when it changes, not on every
	 * admin page load, and at most once a day.
	 */
	public function test_email_delivery_status_is_tracked_when_it_changes() {
		$tracked_backup = Helper::get_srfm_option( 'email_delivery_state_tracked', '' );
		Helper::update_srfm_option( 'email_delivery_state_tracked', '' );
		delete_transient( 'srfm_email_delivery_state_checked' );
		add_filter(
			'pre_option_active_plugins',
			static function () {
				return [];
			}
		);

		$first = $this->detect_email_delivery_event();
		$this->assertNotNull( $first );
		$this->assertSame( 'not_configured', $first['event_value'] );
		$this->assertSame( 'none', $first['properties']['mailer'] );
		$this->assertSame( 'no', $first['properties']['surecontact'] );

		// Same state again, even past the daily check: nothing new to send.
		Analytics::events()->flush_pending();
		delete_transient( 'srfm_email_delivery_state_checked' );
		$this->assertNull( $this->detect_email_delivery_event() );

		// A change inside the day waits for the next check.
		remove_all_filters( 'pre_option_active_plugins' );
		add_filter(
			'pre_option_active_plugins',
			static function () {
				return [ 'fluent-smtp/fluent-smtp.php' ];
			}
		);
		$this->assertNull( $this->detect_email_delivery_event(), 'Checked at most once a day.' );

		delete_transient( 'srfm_email_delivery_state_checked' );
		$changed = $this->detect_email_delivery_event();
		$this->assertNotNull( $changed );
		$this->assertSame( 'other_mailer', $changed['event_value'] );
		$this->assertSame( 'FluentSMTP', $changed['properties']['mailer_plugin'] );

		remove_all_filters( 'pre_option_active_plugins' );
		delete_transient( 'srfm_email_delivery_state_checked' );
		Helper::update_srfm_option( 'email_delivery_state_tracked', $tracked_backup );
		\SRFM\Inc\Email_Delivery\Status::reset();
	}

	// ─── form templates ───────────────────────────────────────────

	/**
	 * The pending copy of an event, or null when it was not tracked.
	 *
	 * @param string $name Event name.
	 * @return array<string,mixed>|null
	 */
	private function pending_event( $name ) {
		foreach ( get_option( 'srfm_options', [] )['usage_events_pending'] ?? [] as $event ) {
			if ( $name === ( $event['event_name'] ?? '' ) ) {
				return $event;
			}
		}
		return null;
	}

	/**
	 * Template usage is counted and queued only while the site shares usage data.
	 */
	public function test_track_form_template_usage_needs_usage_sharing() {
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [], false );

		add_filter( 'sureforms_tracking_enabled', '__return_false' );
		Analytics::track_form_template_usage( 'contact-us', 'create' );
		remove_filter( 'sureforms_tracking_enabled', '__return_false' );

		$this->assertEmpty( get_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [] ) );
		$this->assertNull( $this->pending_event( 'form_template_usage' ) );

		add_filter( 'sureforms_tracking_enabled', '__return_true' );
		Analytics::track_form_template_usage( 'contact-us', 'create' );
		Analytics::track_form_template_usage( 'contact-us', 'swap' );
		Analytics::track_form_template_usage( 'Bad Id!', 'create' );
		remove_filter( 'sureforms_tracking_enabled', '__return_true' );

		$event = $this->pending_event( 'form_template_usage' );
		$this->assertNotNull( $event );
		$this->assertSame( '2', $event['properties']['created'] );
		$this->assertSame( '1', $event['properties']['swaps'] );
		$this->assertSame( '2', $event['properties']['template_contact-us'] );
		$this->assertSame( '1', $event['properties']['template_badid'], 'Ids are cleaned before they become keys.' );

		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [], false );
	}

	/**
	 * The template counters live in their own options: a count rewrites its whole
	 * value, so it never rewrites the settings in srfm_options.
	 */
	public function test_track_form_template_usage_keeps_its_counts_out_of_srfm_options() {
		add_filter( 'sureforms_tracking_enabled', '__return_true' );
		Analytics::track_form_template_usage( 'contact-us', 'create' );
		Analytics::track_form_template_action( 'view', 'contact-us' );
		Analytics::track_form_template_demand( 'wedding rsvp', 'request' );
		remove_filter( 'sureforms_tracking_enabled', '__return_true' );

		$options = get_option( 'srfm_options', [] );
		$this->assertArrayNotHasKey( 'form_template_usage', is_array( $options ) ? $options : [] );
		$this->assertArrayNotHasKey( 'form_template_demand', is_array( $options ) ? $options : [] );
		$this->assertSame( 1, get_option( Analytics::FORM_TEMPLATE_USAGE_OPTION )['templates']['contact-us'] ?? null );
		$this->assertNotEmpty( get_option( Analytics::FORM_TEMPLATE_DEMAND_OPTION ) );

		delete_option( Analytics::FORM_TEMPLATE_USAGE_OPTION );
		delete_option( Analytics::FORM_TEMPLATE_DEMAND_OPTION );
	}

	/**
	 * Requests carry their (cleaned) text; searches with no results are only
	 * counted; nothing is kept without usage sharing.
	 */
	public function test_track_form_template_demand_counts_searches_without_text() {
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_DEMAND_OPTION, [], false );

		add_filter( 'sureforms_tracking_enabled', '__return_false' );
		Analytics::track_form_template_demand( 'gym membership', 'request' );
		Analytics::track_form_template_demand( '', 'search' );
		remove_filter( 'sureforms_tracking_enabled', '__return_false' );

		$this->assertEmpty( get_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_DEMAND_OPTION, [] ) );
		$this->assertNull( $this->pending_event( 'form_template_demand' ) );

		add_filter( 'sureforms_tracking_enabled', '__return_true' );
		Analytics::track_form_template_demand( 'gym membership', 'request' );
		Analytics::track_form_template_demand( 'pet adoption', 'search' );
		Analytics::track_form_template_demand( '', 'search' );
		Analytics::track_form_template_demand( '', 'request' );
		remove_filter( 'sureforms_tracking_enabled', '__return_true' );

		$event = $this->pending_event( 'form_template_demand' );
		$this->assertNotNull( $event );
		$this->assertSame( '1', $event['properties']['requests'] );
		$this->assertSame( '1', $event['properties']['request_gym_membership'] );
		$this->assertSame( '2', $event['properties']['searches'] );
		$this->assertStringNotContainsString( 'pet', wp_json_encode( $event ) );
		$this->assertStringNotContainsString( 'pet', wp_json_encode( get_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_DEMAND_OPTION, [] ) ) );

		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_DEMAND_OPTION, [], false );
	}

	// ─── embed_styling_gutenberg_count ────────────────────────────

	/**
	 * Test returns 0 when no posts have embed styling.
	 */
	public function test_embed_styling_gutenberg_count_returns_zero_when_no_embeds() {
		$count = Analytics::embed_styling_gutenberg_count( 'default' );
		$this->assertSame( 0, $count );
	}

	/**
	 * Test counts a single embed block with 'default' formTheme.
	 */
	public function test_embed_styling_gutenberg_count_single_default() {
		$this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"default"} /-->'
		);

		$count = Analytics::embed_styling_gutenberg_count( 'default' );
		$this->assertSame( 1, $count );
	}

	/**
	 * Test counts a single embed block with 'custom' formTheme.
	 */
	public function test_embed_styling_gutenberg_count_single_custom() {
		$this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"custom"} /-->'
		);

		$count = Analytics::embed_styling_gutenberg_count( 'custom' );
		$this->assertSame( 1, $count );
	}

	/**
	 * Test 'default' count does not include 'custom' embeds.
	 */
	public function test_embed_styling_gutenberg_count_default_excludes_custom() {
		$this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"custom"} /-->'
		);

		$count = Analytics::embed_styling_gutenberg_count( 'default' );
		$this->assertSame( 0, $count );
	}

	/**
	 * Test multiple embed blocks on a single page are counted individually.
	 */
	public function test_embed_styling_gutenberg_count_multiple_on_same_page() {
		$this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"default"} /-->' .
			'<!-- wp:srfm/form {"id":2,"formTheme":"default"} /-->' .
			'<!-- wp:srfm/form {"id":3,"formTheme":"custom"} /-->'
		);

		$default_count = Analytics::embed_styling_gutenberg_count( 'default' );
		$custom_count  = Analytics::embed_styling_gutenberg_count( 'custom' );

		$this->assertSame( 2, $default_count );
		$this->assertSame( 1, $custom_count );
	}

	/**
	 * Test embeds across multiple pages are counted.
	 */
	public function test_embed_styling_gutenberg_count_across_pages() {
		$this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"default"} /-->'
		);
		$this->create_post_with_content(
			'<!-- wp:srfm/form {"id":2,"formTheme":"default"} /-->',
			'page'
		);

		$count = Analytics::embed_styling_gutenberg_count( 'default' );
		$this->assertSame( 2, $count );
	}

	/**
	 * Test inherit theme is not counted (WordPress strips default attributes).
	 */
	public function test_embed_styling_gutenberg_count_excludes_inherit() {
		$this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"inherit"} /-->'
		);

		$count = Analytics::embed_styling_gutenberg_count( 'inherit' );
		// Even if explicitly searched for 'inherit', the SQL LIKE matches it.
		// But in practice, WordPress strips default values so this won't appear.
		$this->assertSame( 1, $count );
	}

	/**
	 * Test draft posts are not counted.
	 */
	public function test_embed_styling_gutenberg_count_excludes_drafts() {
		$this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"default"} /-->',
			'post',
			'draft'
		);

		$count = Analytics::embed_styling_gutenberg_count( 'default' );
		$this->assertSame( 0, $count );
	}

	/**
	 * Test posts without srfm/form blocks are not counted.
	 */
	public function test_embed_styling_gutenberg_count_ignores_non_form_blocks() {
		$this->create_post_with_content(
			'<!-- wp:paragraph -->Some text with formTheme default<!-- /wp:paragraph -->'
		);

		$count = Analytics::embed_styling_gutenberg_count( 'default' );
		$this->assertSame( 0, $count );
	}

	// ─── track_embed_styling_configured ───────────────────────────

	/**
	 * Test event is tracked when a post with styled embed blocks is saved.
	 */
	public function test_track_embed_styling_configured_fires_event() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"default"} /-->'
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$this->assertTrue( Analytics::events()->is_tracked( 'embed_styling_configured' ) );
	}

	/**
	 * Test event properties contain correct theme and block count.
	 */
	public function test_track_embed_styling_configured_event_properties() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"default"} /-->' .
			'<!-- wp:srfm/form {"id":2,"formTheme":"default"} /-->' .
			'<!-- wp:srfm/form {"id":3,"formTheme":"custom"} /-->'
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		// Verify the event is pending with correct data.
		$pending = get_option( 'srfm_options', [] );
		$events  = $pending['usage_events_pending'] ?? [];
		$event   = end( $events );

		$this->assertSame( 'embed_styling_configured', $event['event_name'] );
		$this->assertSame( (string) $post_id, $event['event_value'] );
		$this->assertSame( 3, $event['properties']['block_count'] );
		$this->assertSame( 'gutenberg', $event['properties']['source'] );
		$this->assertArrayHasKey( 'default', $event['properties']['themes'] );
		$this->assertArrayHasKey( 'custom', $event['properties']['themes'] );
		$this->assertSame( 2, $event['properties']['themes']['default'] );
		$this->assertSame( 1, $event['properties']['themes']['custom'] );
	}

	/**
	 * Test event is not tracked for draft posts.
	 */
	public function test_track_embed_styling_configured_skips_drafts() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"default"} /-->',
			'post',
			'draft'
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$this->assertFalse( Analytics::events()->is_tracked( 'embed_styling_configured' ) );
	}

	/**
	 * Test event is not tracked when no styled embed blocks exist.
	 */
	public function test_track_embed_styling_configured_skips_inherit_only() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1} /-->'
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$this->assertFalse( Analytics::events()->is_tracked( 'embed_styling_configured' ) );
	}

	/**
	 * Test event re-tracks on subsequent saves (flush_pushed).
	 */
	public function test_track_embed_styling_configured_retracks_on_save() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_content(
			'<!-- wp:srfm/form {"id":1,"formTheme":"default"} /-->'
		);

		$post = get_post( $post_id );

		// First save.
		$analytics->track_embed_styling_configured( $post_id, $post );
		$this->assertTrue( Analytics::events()->is_tracked( 'embed_styling_configured' ) );

		// Simulate analytics flush (event sent).
		Analytics::events()->flush_pending();

		// Second save should re-track because method calls flush_pushed.
		$analytics->track_embed_styling_configured( $post_id, $post );
		$this->assertTrue( Analytics::events()->is_tracked( 'embed_styling_configured' ) );
	}

	// ─── embed_styling_elementor_count ────────────────────────────

	/**
	 * Test returns 0 when no Elementor pages have embed styling.
	 */
	public function test_embed_styling_elementor_count_returns_zero_when_no_widgets() {
		$count = Analytics::embed_styling_elementor_count( 'default' );
		$this->assertSame( 0, $count );
	}

	/**
	 * Test counts a single Elementor widget with 'default' formTheme.
	 */
	public function test_embed_styling_elementor_count_single_default() {
		$this->create_post_with_elementor_data(
			$this->build_elementor_json( [ [ 'formTheme' => 'default' ] ] )
		);

		$count = Analytics::embed_styling_elementor_count( 'default' );
		$this->assertSame( 1, $count );
	}

	/**
	 * Test counts a single Elementor widget with 'custom' formTheme.
	 */
	public function test_embed_styling_elementor_count_single_custom() {
		$this->create_post_with_elementor_data(
			$this->build_elementor_json( [ [ 'formTheme' => 'custom' ] ] )
		);

		$count = Analytics::embed_styling_elementor_count( 'custom' );
		$this->assertSame( 1, $count );
	}

	/**
	 * Test 'default' count does not include 'custom' Elementor widgets.
	 */
	public function test_embed_styling_elementor_count_default_excludes_custom() {
		$this->create_post_with_elementor_data(
			$this->build_elementor_json( [ [ 'formTheme' => 'custom' ] ] )
		);

		$count = Analytics::embed_styling_elementor_count( 'default' );
		$this->assertSame( 0, $count );
	}

	/**
	 * Test multiple Elementor widgets on a single page are counted individually.
	 */
	public function test_embed_styling_elementor_count_multiple_on_same_page() {
		$this->create_post_with_elementor_data(
			$this->build_elementor_json(
				[
					[ 'formTheme' => 'default' ],
					[ 'formTheme' => 'default' ],
					[ 'formTheme' => 'custom' ],
				]
			)
		);

		$default_count = Analytics::embed_styling_elementor_count( 'default' );
		$custom_count  = Analytics::embed_styling_elementor_count( 'custom' );

		$this->assertSame( 2, $default_count );
		$this->assertSame( 1, $custom_count );
	}

	/**
	 * Test Elementor widgets across multiple pages are counted.
	 */
	public function test_embed_styling_elementor_count_across_pages() {
		$this->create_post_with_elementor_data(
			$this->build_elementor_json( [ [ 'formTheme' => 'default' ] ] )
		);
		$this->create_post_with_elementor_data(
			$this->build_elementor_json( [ [ 'formTheme' => 'default' ] ] ),
			'page'
		);

		$count = Analytics::embed_styling_elementor_count( 'default' );
		$this->assertSame( 2, $count );
	}

	/**
	 * Test draft Elementor pages are not counted.
	 */
	public function test_embed_styling_elementor_count_excludes_drafts() {
		$this->create_post_with_elementor_data(
			$this->build_elementor_json( [ [ 'formTheme' => 'default' ] ] ),
			'post',
			'draft'
		);

		$count = Analytics::embed_styling_elementor_count( 'default' );
		$this->assertSame( 0, $count );
	}

	// ─── track_embed_styling_configured (Elementor) ───────────────

	/**
	 * Test event is tracked for Elementor pages with styled widgets.
	 */
	public function test_track_embed_styling_configured_elementor_fires_event() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_elementor_data(
			$this->build_elementor_json( [ [ 'formTheme' => 'default' ] ] )
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$this->assertTrue( Analytics::events()->is_tracked( 'embed_styling_configured' ) );
	}

	/**
	 * Test event properties contain 'elementor' source for Elementor pages.
	 */
	public function test_track_embed_styling_configured_elementor_source() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_elementor_data(
			$this->build_elementor_json(
				[
					[ 'formTheme' => 'default' ],
					[ 'formTheme' => 'custom' ],
				]
			)
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$pending = get_option( 'srfm_options', [] );
		$events  = $pending['usage_events_pending'] ?? [];
		$event   = end( $events );

		$this->assertSame( 'embed_styling_configured', $event['event_name'] );
		$this->assertSame( 'elementor', $event['properties']['source'] );
		$this->assertSame( 2, $event['properties']['block_count'] );
		$this->assertArrayHasKey( 'default', $event['properties']['themes'] );
		$this->assertArrayHasKey( 'custom', $event['properties']['themes'] );
	}

	/**
	 * Test Elementor event is not tracked when formTheme is inherit.
	 */
	public function test_track_embed_styling_configured_elementor_skips_inherit() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_elementor_data(
			$this->build_elementor_json( [ [ 'formTheme' => 'inherit' ] ] )
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$this->assertFalse( Analytics::events()->is_tracked( 'embed_styling_configured' ) );
	}

	// ─── embed_styling_bricks_count ───────────────────────────────

	/**
	 * Test returns 0 when no Bricks pages have embed styling.
	 */
	public function test_embed_styling_bricks_count_returns_zero_when_no_elements() {
		$count = Analytics::embed_styling_bricks_count( 'default' );
		$this->assertSame( 0, $count );
	}

	/**
	 * Test counts a single Bricks element with 'default' formTheme.
	 */
	public function test_embed_styling_bricks_count_single_default() {
		$this->create_post_with_bricks_data(
			[ $this->build_bricks_element( 'default' ) ]
		);

		$count = Analytics::embed_styling_bricks_count( 'default' );
		$this->assertSame( 1, $count );
	}

	/**
	 * Test counts a single Bricks element with 'custom' formTheme.
	 */
	public function test_embed_styling_bricks_count_single_custom() {
		$this->create_post_with_bricks_data(
			[ $this->build_bricks_element( 'custom' ) ]
		);

		$count = Analytics::embed_styling_bricks_count( 'custom' );
		$this->assertSame( 1, $count );
	}

	/**
	 * Test 'default' count does not include 'custom' Bricks elements.
	 */
	public function test_embed_styling_bricks_count_default_excludes_custom() {
		$this->create_post_with_bricks_data(
			[ $this->build_bricks_element( 'custom' ) ]
		);

		$count = Analytics::embed_styling_bricks_count( 'default' );
		$this->assertSame( 0, $count );
	}

	/**
	 * Test multiple Bricks elements on a single page are counted individually.
	 */
	public function test_embed_styling_bricks_count_multiple_on_same_page() {
		$this->create_post_with_bricks_data(
			[
				$this->build_bricks_element( 'default' ),
				$this->build_bricks_element( 'default' ),
				$this->build_bricks_element( 'custom' ),
			]
		);

		$default_count = Analytics::embed_styling_bricks_count( 'default' );
		$custom_count  = Analytics::embed_styling_bricks_count( 'custom' );

		$this->assertSame( 2, $default_count );
		$this->assertSame( 1, $custom_count );
	}

	/**
	 * Test draft Bricks pages are not counted.
	 */
	public function test_embed_styling_bricks_count_excludes_drafts() {
		$this->create_post_with_bricks_data(
			[ $this->build_bricks_element( 'default' ) ],
			'post',
			'draft'
		);

		$count = Analytics::embed_styling_bricks_count( 'default' );
		$this->assertSame( 0, $count );
	}

	// ─── track_embed_styling_configured (Bricks) ──────────────────

	/**
	 * Test event is tracked for Bricks pages with styled elements.
	 */
	public function test_track_embed_styling_configured_bricks_fires_event() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_bricks_data(
			[ $this->build_bricks_element( 'default' ) ]
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$this->assertTrue( Analytics::events()->is_tracked( 'embed_styling_configured' ) );
	}

	/**
	 * Test event properties contain 'bricks' source for Bricks pages.
	 */
	public function test_track_embed_styling_configured_bricks_source() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_bricks_data(
			[
				$this->build_bricks_element( 'default' ),
				$this->build_bricks_element( 'custom' ),
			]
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$pending = get_option( 'srfm_options', [] );
		$events  = $pending['usage_events_pending'] ?? [];
		$event   = end( $events );

		$this->assertSame( 'embed_styling_configured', $event['event_name'] );
		$this->assertSame( 'bricks', $event['properties']['source'] );
		$this->assertSame( 2, $event['properties']['block_count'] );
		$this->assertArrayHasKey( 'default', $event['properties']['themes'] );
		$this->assertArrayHasKey( 'custom', $event['properties']['themes'] );
	}

	/**
	 * Test Bricks event is not tracked when formTheme is inherit.
	 */
	public function test_track_embed_styling_configured_bricks_skips_inherit() {
		$analytics = Analytics::get_instance();
		$post_id   = $this->create_post_with_bricks_data(
			[ $this->build_bricks_element( 'inherit' ) ]
		);

		$analytics->track_embed_styling_configured( $post_id, get_post( $post_id ) );

		$this->assertFalse( Analytics::events()->is_tracked( 'embed_styling_configured' ) );
	}

	// ─── flush_pushed ─────────────────────────────────────────────

	/**
	 * Test flush_pushed removes specific event names.
	 */
	public function test_flush_pushed_removes_specific_events() {
		Analytics::events()->track( 'event_a' );
		Analytics::events()->track( 'event_b' );
		Analytics::events()->flush_pending();

		// Both should be in pushed list.
		$this->assertTrue( Analytics::events()->is_tracked( 'event_a' ) );
		$this->assertTrue( Analytics::events()->is_tracked( 'event_b' ) );

		// Flush only event_a.
		Analytics::events()->flush_pushed( [ 'event_a' ] );

		$this->assertFalse( Analytics::events()->is_tracked( 'event_a' ) );
		$this->assertTrue( Analytics::events()->is_tracked( 'event_b' ) );
	}

	/**
	 * Test flush_pushed with empty array clears all.
	 */
	public function test_flush_pushed_clears_all_when_empty() {
		Analytics::events()->track( 'event_a' );
		Analytics::events()->track( 'event_b' );
		Analytics::events()->flush_pending();

		Analytics::events()->flush_pushed();

		$this->assertFalse( Analytics::events()->is_tracked( 'event_a' ) );
		$this->assertFalse( Analytics::events()->is_tracked( 'event_b' ) );
	}

	// ─── MCP state events ────────────────────────────────────────

	/**
	 * Test detect_state_events tracks MCP events when toggles are enabled.
	 *
	 * @return void
	 */
	public function test_detect_state_events_tracks_mcp_events_when_enabled() {
		update_option(
			'srfm_mcp_settings_options',
			[
				'srfm_abilities_api'        => true,
				'srfm_abilities_api_edit'   => true,
				'srfm_abilities_api_delete' => true,
				'srfm_mcp_server'           => true,
			]
		);

		// Instantiate Analytics which calls detect_state_events in constructor.
		new Analytics();

		$this->assertTrue( Analytics::events()->is_tracked( 'abilities_api_enabled' ) );
		$this->assertTrue( Analytics::events()->is_tracked( 'mcp_server_enabled' ) );
	}

	/**
	 * Test detect_state_events does not track MCP events when toggles are disabled.
	 *
	 * @return void
	 */
	public function test_detect_state_events_skips_mcp_events_when_disabled() {
		// No MCP settings — all disabled.
		new Analytics();

		$this->assertFalse( Analytics::events()->is_tracked( 'abilities_api_enabled' ) );
		$this->assertFalse( Analytics::events()->is_tracked( 'mcp_server_enabled' ) );
	}

	/**
	 * Test detect_state_events only tracks enabled MCP toggles.
	 *
	 * @return void
	 */
	public function test_detect_state_events_tracks_only_enabled_mcp_toggles() {
		update_option(
			'srfm_mcp_settings_options',
			[
				'srfm_abilities_api' => true,
				'srfm_mcp_server'    => false,
			]
		);

		new Analytics();

		$this->assertTrue( Analytics::events()->is_tracked( 'abilities_api_enabled' ) );
		$this->assertFalse( Analytics::events()->is_tracked( 'mcp_server_enabled' ) );
	}

	/**
	 * Test MCP events are deduped — second instantiation does not double-track.
	 *
	 * @return void
	 */
	public function test_mcp_events_dedup() {
		update_option(
			'srfm_mcp_settings_options',
			[
				'srfm_abilities_api' => true,
				'srfm_mcp_server'    => true,
			]
		);

		new Analytics();

		// Get pending events count.
		$pending_before = Helper::get_srfm_option( 'usage_events_pending', [] );
		$mcp_count_before = count(
			array_filter(
				$pending_before,
				static function ( $e ) {
					return in_array( $e['event_name'], [ 'abilities_api_enabled', 'mcp_server_enabled' ], true );
				}
			)
		);

		// Second instantiation — should not add duplicate events.
		new Analytics();

		$pending_after = Helper::get_srfm_option( 'usage_events_pending', [] );
		$mcp_count_after = count(
			array_filter(
				$pending_after,
				static function ( $e ) {
					return in_array( $e['event_name'], [ 'abilities_api_enabled', 'mcp_server_enabled' ], true );
				}
			)
		);

		$this->assertSame( $mcp_count_before, $mcp_count_after, 'MCP events should not be duplicated on second instantiation.' );
	}

	// ─── plugin_activated referer race (shutdown deferral) ────────

	/**
	 * Test track_plugin_activated_event is deferred to 'shutdown' rather
	 * than firing immediately when Analytics boots.
	 *
	 * @return void
	 */
	public function test_track_plugin_activated_event_defers_to_shutdown() {
		delete_option( 'bsf_product_referers' );

		new Analytics();

		$this->assertFalse( Analytics::events()->is_tracked( 'plugin_activated' ), 'plugin_activated should not be tracked until shutdown fires.' );

		do_action( 'shutdown' );

		$this->assertTrue( Analytics::events()->is_tracked( 'plugin_activated' ), 'plugin_activated should be tracked once shutdown fires.' );
	}

	/**
	 * Regression test: a referrer plugin/theme that writes bsf_product_referers
	 * AFTER SureForms has already booted (but before the request ends) must
	 * still be picked up as the source, because the read is deferred to
	 * 'shutdown' rather than happening synchronously at boot.
	 *
	 * @return void
	 */
	public function test_track_plugin_activated_event_reads_referer_set_after_boot() {
		delete_option( 'bsf_product_referers' );

		// SureForms boots — e.g. mid-request, while another plugin is
		// silently activating it via activate_plugin().
		new Analytics();

		// The referring plugin writes its stamp only now, after SureForms
		// has already booted, but still within the same request.
		update_option( 'bsf_product_referers', [ 'sureforms' => 'astra' ] );

		// End of request.
		do_action( 'shutdown' );

		$pending = Helper::get_srfm_option( 'usage_events_pending', [] );
		$event   = current(
			array_filter(
				$pending,
				static function ( $e ) {
					return 'plugin_activated' === $e['event_name'];
				}
			)
		);

		$this->assertNotFalse( $event, 'plugin_activated event should have been queued.' );
		$this->assertSame( 'astra', $event['properties']['source'] );
	}

	/**
	 * Test track_plugin_activated_event falls back to 'self' when no
	 * referrer was ever recorded.
	 *
	 * @return void
	 */
	public function test_track_plugin_activated_event_defaults_to_self_when_no_referer() {
		delete_option( 'bsf_product_referers' );

		new Analytics();
		do_action( 'shutdown' );

		$pending = Helper::get_srfm_option( 'usage_events_pending', [] );
		$event   = current(
			array_filter(
				$pending,
				static function ( $e ) {
					return 'plugin_activated' === $e['event_name'];
				}
			)
		);

		$this->assertNotFalse( $event, 'plugin_activated event should have been queued.' );
		$this->assertSame( 'self', $event['properties']['source'] );
	}

	/**
	 * Test track_first_form_published tracks event when a form transitions to publish.
	 *
	 * @return void
	 */
	public function test_track_first_form_published_tracks_event() {
		$post = $this->create_mock_post(
			[
				'post_content' => '<!-- wp:srfm/input --><!-- /wp:srfm/input --><!-- wp:srfm/email --><!-- /wp:srfm/email -->',
			]
		);

		$analytics = new Analytics();
		$analytics->track_first_form_published( 'publish', 'draft', $post );

		$this->assertTrue( Analytics::events()->is_tracked( 'first_form_published' ) );
	}

	/**
	 * Forms created by make_template_form(), deleted after each test.
	 *
	 * @var array<int, int>
	 */
	private $template_forms = [];

	/**
	 * Delete the forms make_template_form() created.
	 *
	 * @return void
	 */
	private function delete_template_forms() {
		foreach ( $this->template_forms as $id ) {
			wp_delete_post( $id, true );
		}
		$this->template_forms = [];
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [], false );
		Analytics::events()->flush_pending();
	}

	/**
	 * Create a form as a template would, with the given status.
	 *
	 * @param string $template_id Template id, or '' for a hand-made form.
	 * @param string $status      Post status.
	 * @return int Form id.
	 */
	private function make_template_form( $template_id, $status ) {
		$id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => $status,
				'post_title'  => 'Template form',
			]
		);
		$this->template_forms[] = $id;
		if ( '' !== $template_id ) {
			update_post_meta( $id, '_srfm_created_via', 'template' );
			update_post_meta( $id, '_srfm_template_id', $template_id );
		}
		return $id;
	}

	/**
	 * The queued form_template_usage properties, or null when not queued.
	 *
	 * @return array<string, string>|null
	 */
	private function queued_template_usage() {
		foreach ( get_option( 'srfm_options', [] )['usage_events_pending'] ?? [] as $event ) {
			if ( 'form_template_usage' === ( $event['event_name'] ?? '' ) ) {
				return $event['properties'] ?? [];
			}
		}
		return null;
	}

	/**
	 * Test the template usage event counts published template forms per template.
	 *
	 * @return void
	 */
	public function test_refresh_form_template_usage_counts_published_template_forms() {
		Analytics::events()->flush_pending();
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [ 'created' => 4, 'templates' => [ 'contact-us' => 3, 'quote-request' => 1 ] ], false );

		$this->make_template_form( 'contact-us', 'publish' );
		$this->make_template_form( 'contact-us', 'publish' );
		$draft = $this->make_template_form( 'contact-us', 'draft' );
		$this->make_template_form( 'quote-request', 'draft' );
		$this->make_template_form( '', 'publish' );

		Analytics::refresh_form_template_usage();
		$props = $this->queued_template_usage();

		$this->assertNotNull( $props );
		$this->assertSame( '4', $props['created'] );
		$this->assertSame( '2', $props['published'], 'Drafts and hand-made forms are not counted.' );
		$this->assertSame( '2', $props['published_contact-us'] );
		$this->assertArrayNotHasKey( 'published_quote-request', $props );
		$this->assertSame( '3', $props['template_contact-us'] );

		// Publishing later, or unpublishing, shows up on the next refresh.
		wp_update_post( [ 'ID' => $draft, 'post_status' => 'publish' ] );
		Analytics::refresh_form_template_usage();
		$this->assertSame( '3', $this->queued_template_usage()['published_contact-us'] );

		wp_update_post( [ 'ID' => $draft, 'post_status' => 'draft' ] );
		Analytics::refresh_form_template_usage();
		$this->assertSame( '2', $this->queued_template_usage()['published'] );

		$this->delete_template_forms();
	}

	/**
	 * Test sites that never used a template send no template usage event.
	 *
	 * @return void
	 */
	public function test_refresh_form_template_usage_sends_nothing_without_templates() {
		Analytics::events()->flush_pending();
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [], false );
		$this->make_template_form( '', 'publish' );

		Analytics::refresh_form_template_usage();

		$this->assertNull( $this->queued_template_usage() );

		$this->delete_template_forms();
	}

	/**
	 * Test creating a template form queues the published counts too.
	 *
	 * @return void
	 */
	public function test_track_form_template_usage_sends_published_counts() {
		Analytics::events()->flush_pending();
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [], false );
		$this->make_template_form( 'rsvp', 'publish' );

		// Template usage is only tracked while the site shares usage data.
		add_filter( 'sureforms_tracking_enabled', '__return_true' );
		Analytics::track_form_template_usage( 'rsvp' );
		remove_filter( 'sureforms_tracking_enabled', '__return_true' );
		$props = $this->queued_template_usage();

		$this->assertSame( '1', $props['created'] );
		$this->assertSame( '1', $props['template_rsvp'] );
		$this->assertSame( '1', $props['published_rsvp'] );

		$this->delete_template_forms();
	}

	/**
	 * Test library steps are counted, with locked previews and upgrade clicks per template.
	 *
	 * @return void
	 */
	public function test_track_form_template_action_counts_library_steps() {
		Analytics::events()->flush_pending();
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [], false );

		Analytics::track_form_template_action( 'library_open' );
		Analytics::track_form_template_action( 'library_open' );
		Analytics::track_form_template_action( 'preview', 'contact-us' );
		Analytics::track_form_template_action( 'preview', 'loan-emi-calculator' );
		Analytics::track_form_template_action( 'locked_preview', 'loan-emi-calculator' );
		Analytics::track_form_template_action( 'upgrade_click', 'loan-emi-calculator' );
		$props = $this->queued_template_usage();

		$this->assertSame( has_filter( 'srfm_pro_tier' ) || defined( 'SRFM_PRO_VER' ) ? 'business' : 'free', $props['plan'] );
		$this->assertSame( '2', $props['library_opens'] );
		$this->assertSame( '2', $props['previews'] );
		$this->assertSame( '1', $props['locked_previews'] );
		$this->assertSame( '1', $props['upgrade_clicks'] );
		$this->assertSame( '1', $props['locked_preview_loan-emi-calculator'] );
		$this->assertSame( '1', $props['upgrade_loan-emi-calculator'] );
		$this->assertArrayNotHasKey( 'locked_preview_contact-us', $props, 'Plain previews are only totalled.' );

		$this->delete_template_forms();
	}

	/**
	 * Test unknown actions, and template actions without a template, are ignored.
	 *
	 * @return void
	 */
	public function test_track_form_template_action_ignores_invalid_steps() {
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [], false );

		$this->assertFalse( Analytics::track_form_template_action( 'delete_everything', 'contact-us' ) );
		$this->assertFalse( Analytics::track_form_template_action( 'preview' ) );
		$this->assertTrue( Analytics::track_form_template_action( 'library_open' ) );
		$this->assertSame( 1, get_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [] )['library_opens'] );

		$this->delete_template_forms();
	}

	/**
	 * Test template forms that received an entry are counted per template.
	 *
	 * @return void
	 */
	public function test_template_forms_with_entries_are_counted() {
		Analytics::events()->flush_pending();
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_USAGE_OPTION, [ 'created' => 3 ], false );

		$with_entry = $this->make_template_form( 'rsvp', 'publish' );
		$this->make_template_form( 'rsvp', 'publish' );
		$trashed_entry = $this->make_template_form( 'contact-us', 'publish' );
		\SRFM\Inc\Database\Tables\Entries::add( [ 'form_id' => $with_entry ] );
		\SRFM\Inc\Database\Tables\Entries::add( [ 'form_id' => $with_entry ] );
		\SRFM\Inc\Database\Tables\Entries::add(
			[
				'form_id' => $trashed_entry,
				'status'  => 'trash',
			]
		);

		Analytics::refresh_form_template_usage();
		$props = $this->queued_template_usage();

		$this->assertSame( '1', $props['with_entries'] );
		$this->assertSame( '1', $props['with_entries_rsvp'] );
		$this->assertArrayNotHasKey( 'with_entries_contact-us', $props, 'Trashed entries do not count.' );
		$this->assertSame( '3', $props['published'] );

		$this->delete_template_forms();
	}

	/**
	 * Test published_template_forms() counts only published forms made from a template.
	 *
	 * @return void
	 */
	public function test_published_template_forms() {
		$this->make_template_form( 'contact-us', 'publish' );
		$this->make_template_form( 'contact-us', 'publish' );
		$this->make_template_form( 'rsvp', 'publish' );
		$this->make_template_form( 'rsvp', 'draft' );
		$this->make_template_form( 'quote-request', 'trash' );
		$this->make_template_form( '', 'publish' );

		$counts = Analytics::published_template_forms();

		$this->assertSame(
			[
				'contact-us' => 2,
				'rsvp'       => 1,
			],
			$counts,
			'Most-used first; drafts, trashed and hand-made forms are left out.'
		);

		$this->delete_template_forms();
		$this->assertSame( [], Analytics::published_template_forms() );
	}

	/**
	 * Test track_form_template_demand() counts requests per (normalised) text
	 * and searches without text, and queues the totals.
	 *
	 * @return void
	 */
	public function test_track_form_template_demand() {
		Analytics::events()->flush_pending();
		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_DEMAND_OPTION, [], false );

		add_filter( 'sureforms_tracking_enabled', '__return_true' );
		Analytics::track_form_template_demand( 'Gym Membership' );
		Analytics::track_form_template_demand( 'gym membership', 'request' );
		Analytics::track_form_template_demand( 'Pet adoption', 'search' );
		Analytics::track_form_template_demand( 'Car wash', 'anything-else' );
		Analytics::track_form_template_demand( '   ' );
		remove_filter( 'sureforms_tracking_enabled', '__return_true' );

		$this->assertSame(
			[
				'request'  => [
					'gym_membership' => 2,
					'car_wash'       => 1,
				],
				'searches' => 1,
			],
			get_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_DEMAND_OPTION, [] ),
			'Unknown types count as requests; queries are normalised to keys; searches keep no text.'
		);

		$props = $this->pending_event( 'form_template_demand' )['properties'] ?? null;
		$this->assertNotNull( $props );
		$this->assertSame( '3', $props['requests'] );
		$this->assertSame( '1', $props['searches'] );
		$this->assertSame( '2', $props['request_gym_membership'] );
		$this->assertArrayNotHasKey( 'search_pet_adoption', $props );
		$this->assertContains( $props['plan'], [ 'free', 'business' ] );

		update_option( \SRFM\Admin\Analytics::FORM_TEMPLATE_DEMAND_OPTION, [], false );
		Analytics::events()->flush_pending();
	}

	/**
	 * Test track_first_form_published skips when status is not changing to publish.
	 *
	 * @return void
	 */
	public function test_track_first_form_published_skips_non_publish() {
		$post = $this->create_mock_post();

		$analytics = new Analytics();
		$analytics->track_first_form_published( 'draft', 'draft', $post );

		$this->assertFalse( Analytics::events()->is_tracked( 'first_form_published' ) );
	}

	/**
	 * Test track_first_form_published skips when already published.
	 *
	 * @return void
	 */
	public function test_track_first_form_published_skips_already_published() {
		$post = $this->create_mock_post( [ 'post_status' => 'publish' ] );

		$analytics = new Analytics();
		$analytics->track_first_form_published( 'publish', 'publish', $post );

		$this->assertFalse( Analytics::events()->is_tracked( 'first_form_published' ) );
	}

	/**
	 * Test track_first_form_published skips for non-sureforms post type.
	 *
	 * @return void
	 */
	public function test_track_first_form_published_skips_wrong_post_type() {
		$post = $this->create_mock_post( [ 'post_type' => 'post' ] );

		$analytics = new Analytics();
		$analytics->track_first_form_published( 'publish', 'draft', $post );

		$this->assertFalse( Analytics::events()->is_tracked( 'first_form_published' ) );
	}

	// ─── first_user_form_published / first submission ─────────────

	/**
	 * Create a real form tagged with a creation source, cleaned up in tearDown().
	 *
	 * @param string $created_via `_srfm_created_via` value, '' for none.
	 * @return \WP_Post
	 */
	private function make_sourced_form( $created_via ) {
		$form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => 'Sourced form',
				'meta_input'  => [ '_srfm_test_post' => 1 ],
			]
		);
		if ( '' !== $created_via ) {
			update_post_meta( $form_id, '_srfm_created_via', $created_via );
		}

		return get_post( $form_id );
	}

	/**
	 * A form the owner built (AI, template or scratch) counts as real activation.
	 *
	 * @return void
	 */
	public function test_first_user_form_published_tracks_user_built_forms() {
		foreach ( Analytics::USER_BUILT_SOURCES as $source ) {
			Helper::update_srfm_option( 'usage_events_pending', [] );
			$post = $this->make_sourced_form( $source );

			Analytics::get_instance()->track_first_form_published( 'publish', 'draft', $post );

			$event = $this->pending_event( 'first_user_form_published' );
			$this->assertNotNull( $event, "first_user_form_published should fire for {$source} forms." );
			$this->assertSame( $source, $event['properties']['created_via'] );
		}
	}

	/**
	 * Imported (no source) and duplicated forms keep first_form_published but
	 * must not count as the owner's first real form.
	 *
	 * @return void
	 */
	public function test_first_user_form_published_skips_imported_and_duplicated_forms() {
		foreach ( [ '', 'duplicate' ] as $source ) {
			Helper::update_srfm_option( 'usage_events_pending', [] );
			$post = $this->make_sourced_form( $source );

			Analytics::get_instance()->track_first_form_published( 'publish', 'draft', $post );

			$this->assertNotNull( $this->pending_event( 'first_form_published' ) );
			$this->assertNull( $this->pending_event( 'first_user_form_published' ), "first_user_form_published must not fire for source '{$source}'." );
		}
	}

	/**
	 * A visitor's submission is the real first submission.
	 *
	 * @return void
	 */
	public function test_track_first_submission_for_a_visitor() {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$post = $this->make_sourced_form( 'template' );

		Analytics::get_instance()->track_first_submission( 12, $post->ID );

		$event = $this->pending_event( 'first_submission_received' );
		$this->assertNotNull( $event );
		$this->assertSame( (string) $post->ID, $event['event_value'] );
		$this->assertSame( 'template', $event['properties']['created_via'] );
		$this->assertSame( 'yes', $event['properties']['entry_stored'] );
		$this->assertNull( $this->pending_event( 'first_test_submission' ) );
	}

	/**
	 * How the site's forms reach visitors is sent once a day, and only when it
	 * changed since the last send.
	 *
	 * @return void
	 */
	public function test_track_form_display_is_sent_when_it_changes() {
		delete_transient( 'srfm_form_display_checked' );
		\SRFM\Inc\Helper::update_srfm_option( 'form_display_tracked', '' );
		$post = $this->make_sourced_form( 'template' );
		wp_update_post(
			[
				'ID'          => $post->ID,
				'post_status' => 'publish',
			]
		);
		update_post_meta( $post->ID, '_srfm_instant_form_settings', [ 'enable_instant_form' => true ] );

		Analytics::get_instance()->track_form_display();
		$event = $this->pending_event( 'form_display' );
		$this->assertNotNull( $event );
		$this->assertSame( '1', $event['properties']['instant'] );
		$this->assertArrayHasKey( 'elementor', $event['properties'] );

		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();
		delete_transient( 'srfm_form_display_checked' );
		Analytics::get_instance()->track_form_display();
		$this->assertNull( $this->pending_event( 'form_display' ), 'Nothing changed, so nothing is sent again.' );
		delete_transient( 'srfm_form_display_checked' );
	}

	/**
	 * The first submission says whether it came through the form's own
	 * Instant Form page or a page the form is on.
	 *
	 * @return void
	 */
	public function test_first_submission_reports_where_it_came_from() {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$post = $this->make_sourced_form( 'template' );
		wp_update_post(
			[
				'ID'          => $post->ID,
				'post_status' => 'publish',
				'post_name'   => 'quote-request',
			]
		);

		$_SERVER['HTTP_REFERER'] = home_url( '/?' . SRFM_FORMS_POST_TYPE . '=quote-request' );
		Analytics::get_instance()->track_first_submission( 3, $post->ID );
		$this->assertSame( 'instant_form', $this->pending_event( 'first_submission_received' )['properties']['source'] );

		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();
		$_SERVER['HTTP_REFERER'] = home_url( '/contact/' );
		Analytics::get_instance()->track_first_submission( 4, $post->ID );
		$this->assertSame( 'page', $this->pending_event( 'first_submission_received' )['properties']['source'] );

		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();
		unset( $_SERVER['HTTP_REFERER'] );
		Analytics::get_instance()->track_first_submission( 5, $post->ID );
		$this->assertSame( 'unknown', $this->pending_event( 'first_submission_received' )['properties']['source'] );
	}

	/**
	 * A logged-in admin submitting their own form is a test, and must not use
	 * up first_submission_received.
	 *
	 * @return void
	 */
	public function test_admin_submission_is_tracked_as_a_test() {
		$admin_id                    = $this->create_admin();
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $admin_id, time() + HOUR_IN_SECONDS, 'logged_in' );
		$post                        = $this->make_sourced_form( 'scratch' );

		Analytics::get_instance()->track_first_submission( 0, $post->ID );

		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_delete_user( $admin_id );

		$event = $this->pending_event( 'first_test_submission' );
		$this->assertNotNull( $event );
		$this->assertSame( 'no', $event['properties']['entry_stored'] );
		$this->assertNull( $this->pending_event( 'first_submission_received' ) );
	}

	/**
	 * The goal and the steps reached in the wizard are reported with
	 * onboarding_completed.
	 *
	 * @return void
	 */
	public function test_onboarding_completed_reports_goal_and_steps() {
		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2' => true,
				'goal'         => 'payments',
				'stepsViewed'  => [ 'welcome', 'goal', 'connect', '<b>bad</b>' ],
				'lastStep'     => 'connect',
			]
		);

		$this->assertSame( 'payments', $props['goal'] );
		$this->assertSame( 'welcome,goal,connect,bbadb', $props['steps_viewed'] );
		$this->assertSame( 'connect', $props['last_step'] );
	}

	/**
	 * "Something else" no longer takes a comment, but blobs saved before
	 * can still hold one: free text, so it never leaves the site; the
	 * closed-list reason still does.
	 *
	 * @return void
	 */
	public function test_onboarding_completed_never_sends_the_exit_comment() {
		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2' => true,
				'exitedEarly'  => true,
				'exitReason'   => 'other',
				'exitComment'  => 'Call me on 555-0100, jane@example.com',
			]
		);

		$this->assertSame( 'other', $props['exit_reason'] );
		$this->assertArrayNotHasKey( 'exit_comment', $props );
	}

	/**
	 * The answer picked in the Exit menu is reported; anything outside the
	 * closed list is dropped.
	 *
	 * @return void
	 */
	public function test_onboarding_completed_reports_the_exit_reason() {
		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2' => true,
				'exitedEarly'  => true,
				'exitReason'   => 'no_account',
			]
		);
		$this->assertSame( 'no_account', $props['exit_reason'] );

		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();

		foreach ( [ 'made-up', null, [ 'later' ] ] as $reason ) {
			$props = $this->detect_onboarding_completed_props(
				[
					'onboardingV2' => true,
					'exitReason'   => $reason,
				]
			);
			$this->assertArrayNotHasKey( 'exit_reason', $props );
			Analytics::events()->flush_pending();
			Analytics::events()->flush_pushed();
		}
	}

	// ─── onboarding_abandoned (state event) ───────────────────────

	/**
	 * Save setup progress, mark setup completed or not, run state detection and
	 * return the onboarding_abandoned event, or null when it was not tracked.
	 *
	 * @param array<string,mixed> $progress  The onboarding_progress option value.
	 * @param string              $completed The onboarding_completed option value.
	 * @return array<string,mixed>|null
	 */
	private function detect_onboarding_abandoned( array $progress, $completed = 'no' ) {
		$this->onboarding_options_backup = [
			'onboarding_completed'        => Helper::get_srfm_option( 'onboarding_completed', 'no' ),
			'onboarding_analytics'        => Helper::get_srfm_option( 'onboarding_analytics', [] ),
			'onboarding_event_v2_flushed' => Helper::get_srfm_option( 'onboarding_event_v2_flushed', false ),
			Onboarding::PROGRESS_KEY      => Helper::get_srfm_option( Onboarding::PROGRESS_KEY, [] ),
		];

		Onboarding::get_instance()->set_onboarding_status( $completed );
		Helper::update_srfm_option( 'onboarding_event_v2_flushed', true );
		Helper::update_srfm_option( Onboarding::PROGRESS_KEY, $progress );

		$detect = new \ReflectionMethod( Analytics::class, 'detect_state_events' );
		$detect->setAccessible( true );
		$detect->invoke( Analytics::get_instance() );

		return $this->pending_event( 'onboarding_abandoned' );
	}

	/**
	 * A setup left alone for a day reports the step the owner stopped at.
	 *
	 * @return void
	 */
	public function test_onboarding_abandoned_reports_where_setup_stopped() {
		$last_seen = time() - 2 * DAY_IN_SECONDS;
		$event     = $this->detect_onboarding_abandoned(
			[
				'steps'     => [ 'welcome', 'connect' ],
				'last_step' => 'connect',
				'started'   => $last_seen - 3 * MINUTE_IN_SECONDS - 10,
				'last_seen' => $last_seen,
			]
		);

		$this->assertNotNull( $event );
		$this->assertSame( 'connect', $event['event_value'] );
		$this->assertSame( 'welcome,connect', $event['properties']['steps_viewed'] );
		$this->assertSame( '2', $event['properties']['step_count'] );
		$this->assertSame( '3', $event['properties']['minutes_in_setup'] );
		$this->assertArrayHasKey( 'days_since_install', $event['properties'] );
	}

	/**
	 * A setup touched within the last day may still be in progress.
	 *
	 * @return void
	 */
	public function test_onboarding_abandoned_waits_a_day() {
		$this->assertNull(
			$this->detect_onboarding_abandoned(
				[
					'steps'     => [ 'welcome' ],
					'last_step' => 'welcome',
					'started'   => time() - HOUR_IN_SECONDS,
					'last_seen' => time() - HOUR_IN_SECONDS,
				]
			)
		);
	}

	/**
	 * A finished setup, or one never opened, is not abandoned.
	 *
	 * @return void
	 */
	public function test_onboarding_abandoned_skips_finished_or_unopened_setups() {
		$old = time() - 3 * DAY_IN_SECONDS;

		$this->assertNull(
			$this->detect_onboarding_abandoned(
				[
					'steps'     => [ 'welcome', 'done' ],
					'last_step' => 'done',
					'started'   => $old,
					'last_seen' => $old,
				],
				'yes'
			)
		);

		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();

		$this->assertNull( $this->detect_onboarding_abandoned( [] ) );
	}

	/**
	 * Steps keep the order they were first reached, the latest one is
	 * remembered, and unknown slugs are ignored.
	 *
	 * @return void
	 */
	public function test_onboarding_record_step() {
		$backup     = Helper::get_srfm_option( Onboarding::PROGRESS_KEY, [] );
		$onboarding = Onboarding::get_instance();
		Helper::update_srfm_option( Onboarding::PROGRESS_KEY, [] );

		$onboarding->record_step( 'welcome' );
		$onboarding->record_step( 'connect' );
		$onboarding->record_step( 'welcome' );
		$onboarding->record_step( '<script>' );

		$progress = $onboarding->get_progress();
		Helper::update_srfm_option( Onboarding::PROGRESS_KEY, $backup );

		$this->assertSame( [ 'welcome', 'connect' ], $progress['steps'] );
		$this->assertSame( 'welcome', $progress['last_step'] );
		$this->assertGreaterThan( 0, $progress['started'] );
		$this->assertGreaterThanOrEqual( $progress['started'], $progress['last_seen'] );
	}

	/**
	 * The goal picked before leaving setup is reported with onboarding_abandoned.
	 *
	 * @return void
	 */
	public function test_onboarding_abandoned_reports_the_goal() {
		$old   = time() - 2 * DAY_IN_SECONDS;
		$event = $this->detect_onboarding_abandoned(
			[
				'steps'     => [ 'welcome', 'goal' ],
				'last_step' => 'goal',
				'started'   => $old,
				'last_seen' => $old,
				'goal'      => 'booking',
			]
		);

		$this->assertNotNull( $event );
		$this->assertSame( 'booking', $event['properties']['goal'] );

		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();

		$event = $this->detect_onboarding_abandoned(
			[
				'steps'     => [ 'welcome' ],
				'last_step' => 'welcome',
				'started'   => $old,
				'last_seen' => $old,
			]
		);
		$this->assertArrayNotHasKey( 'goal', $event['properties'] );
	}

	/**
	 * record_step() saves the goal when one is sent, clears it on '', and
	 * keeps it when none is sent.
	 *
	 * @return void
	 */
	public function test_onboarding_record_step_keeps_the_goal() {
		$backup     = Helper::get_srfm_option( Onboarding::PROGRESS_KEY, [] );
		$onboarding = Onboarding::get_instance();
		Helper::update_srfm_option( Onboarding::PROGRESS_KEY, [] );

		$onboarding->record_step( 'goal', 'Contact<b>' );
		$picked = $onboarding->get_progress()['goal'];
		$onboarding->record_step( 'ready' );
		$kept = $onboarding->get_progress()['goal'];
		$onboarding->record_step( 'goal', '' );
		$cleared = $onboarding->get_progress()['goal'];

		Helper::update_srfm_option( Onboarding::PROGRESS_KEY, $backup );

		$this->assertSame( 'contactb', $picked );
		$this->assertSame( 'contactb', $kept );
		$this->assertSame( '', $cleared );
	}

	/**
	 * retrack() lets a one-time event go again, whether it was sent or is
	 * still waiting.
	 *
	 * @return void
	 */
	public function test_retrack_rearms_a_sent_or_waiting_event() {
		Analytics::events()->track( 'onboarding_completed', '', [ 'completed' => 'no' ] );
		Analytics::events()->track( 'learn', '0' );
		Analytics::retrack( 'onboarding_completed' );

		$this->assertNull( $this->pending_event( 'onboarding_completed' ) );
		$this->assertNotNull( $this->pending_event( 'learn' ), 'Other waiting events stay.' );

		Analytics::events()->track( 'onboarding_completed', '', [ 'completed' => 'no' ] );
		Analytics::events()->flush_pending();
		$this->assertTrue( Analytics::events()->is_tracked( 'onboarding_completed' ) );

		Analytics::retrack( 'onboarding_completed' );
		Analytics::events()->track( 'onboarding_completed', '', [ 'completed' => 'yes' ] );

		$this->assertSame( 'yes', $this->pending_event( 'onboarding_completed' )['properties']['completed'] );
	}

	/**
	 * Finishing setup after an Exit re-sends onboarding_completed with the
	 * real outcome, marked resumed; a first finish is not marked.
	 *
	 * @return void
	 */
	public function test_setup_finished_after_exit_is_sent_again() {
		$this->onboarding_options_backup = [
			'onboarding_completed'        => Helper::get_srfm_option( 'onboarding_completed', 'no' ),
			'onboarding_analytics'        => Helper::get_srfm_option( 'onboarding_analytics', [] ),
			'onboarding_event_v2_flushed' => Helper::get_srfm_option( 'onboarding_event_v2_flushed', false ),
		];
		Helper::update_srfm_option( 'onboarding_event_v2_flushed', true );
		Helper::update_srfm_option( 'onboarding_analytics', [] );

		$admin_id = $this->create_admin();
		wp_set_current_user( $admin_id );
		$finish = static function ( array $blob ) {
			$request = new \WP_REST_Request( 'POST', '/sureforms/v1/onboarding/set-status' );
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			$request->set_param( 'analyticsData', $blob );
			\SRFM\Inc\Rest_Api::get_instance()->set_onboarding_status( $request );
		};
		$detect = new \ReflectionMethod( Analytics::class, 'detect_state_events' );
		$detect->setAccessible( true );

		$finish( [ 'completed' => false, 'exitedEarly' => true, 'exitReason' => 'later' ] );
		$detect->invoke( Analytics::get_instance() );
		$first = $this->pending_event( 'onboarding_completed' );
		Analytics::events()->flush_pending();

		$finish( [ 'completed' => true, 'exitedEarly' => false, 'goal' => 'booking', 'setupChoice' => 'goal_template' ] );
		$detect->invoke( Analytics::get_instance() );
		$second = $this->pending_event( 'onboarding_completed' );

		wp_set_current_user( 0 );
		wp_delete_user( $admin_id );

		$this->assertSame( 'no', $first['properties']['completed'] );
		$this->assertArrayNotHasKey( 'resumed', $first['properties'] );
		$this->assertNotNull( $second, 'The real finish must be queued again.' );
		$this->assertSame( 'yes', $second['properties']['completed'] );
		$this->assertSame( 'yes', $second['properties']['resumed'] );
		$this->assertSame( 'booking', $second['properties']['goal'] );
		$this->assertSame( 'goal_template', $second['properties']['setup_choice'] );
	}

	/**
	 * A form imported as a draft counts as the owner's own once they publish
	 * it; one imported straight to published does not.
	 *
	 * @return void
	 */
	public function test_first_user_form_published_counts_imports_the_owner_publishes() {
		$post = $this->make_sourced_form( 'import' );

		Analytics::get_instance()->track_first_form_published( 'publish', 'new', $post );
		$this->assertNotNull( $this->pending_event( 'first_form_published' ) );
		$this->assertNull( $this->pending_event( 'first_user_form_published' ) );

		Helper::update_srfm_option( 'usage_events_pending', [] );
		Analytics::get_instance()->track_first_form_published( 'publish', 'draft', $post );

		$event = $this->pending_event( 'first_user_form_published' );
		$this->assertNotNull( $event );
		$this->assertSame( 'import', $event['properties']['created_via'] );
	}

	/**
	 * Payment forms are labelled on the publish and submission events, with
	 * whether a gateway can take the money.
	 *
	 * @return void
	 */
	public function test_payment_forms_are_labelled() {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$plain   = $this->make_sourced_form( 'template' );
		$payment = $this->make_sourced_form( 'template' );
		wp_update_post(
			[
				'ID'           => $payment->ID,
				'post_content' => '<!-- wp:srfm/payment {"block_id":"p1"} /-->',
			]
		);

		Analytics::get_instance()->track_first_form_published( 'publish', 'draft', $plain );
		$this->assertSame( 'no', $this->pending_event( 'first_form_published' )['properties']['has_payment'] );
		$this->assertArrayNotHasKey( 'stripe_connected', $this->pending_event( 'first_form_published' )['properties'] );

		Analytics::get_instance()->track_first_submission( 5, $payment->ID );
		$props = $this->pending_event( 'first_submission_received' )['properties'];
		$this->assertSame( 'yes', $props['has_payment'] );
		$this->assertSame( 'no', $props['stripe_connected'] );
	}

	/**
	 * first_form_published says how setup ended before it.
	 *
	 * @return void
	 */
	public function test_first_form_published_reports_setup_outcome() {
		$this->onboarding_options_backup = [
			'onboarding_completed' => Helper::get_srfm_option( 'onboarding_completed', 'no' ),
			'onboarding_analytics' => Helper::get_srfm_option( 'onboarding_analytics', [] ),
		];
		$cases = [
			[ 'no', [], 'not_finished' ],
			[ 'yes', [ 'exitedEarly' => true ], 'exited' ],
			[ 'yes', [ 'setupChoice' => 'add_new' ], 'add_new' ],
			[ 'yes', [ 'setupChoice' => 'teleport' ], 'completed' ],
		];

		foreach ( $cases as [ $status, $blob, $expected ] ) {
			Helper::update_srfm_option( 'usage_events_pending', [] );
			Onboarding::get_instance()->set_onboarding_status( $status );
			Helper::update_srfm_option( 'onboarding_analytics', $blob );

			Analytics::get_instance()->track_first_form_published( 'publish', 'draft', $this->make_sourced_form( 'scratch' ) );

			$this->assertSame( $expected, $this->pending_event( 'first_form_published' )['properties']['setup_outcome'] );
		}
	}

	/**
	 * The first import sends the source and counts, never field labels.
	 *
	 * @return void
	 */
	public function test_track_forms_imported_sends_counts() {
		Analytics::get_instance()->track_forms_imported(
			'cf7',
			[
				'imported'           => [ [ 'srfm_id' => 1 ], [ 'srfm_id' => 2 ] ],
				'failed'             => [ 'Broken form' ],
				'skipped'            => [],
				'unsupported_fields' => [ 'Secret label' ],
			]
		);

		$event = $this->pending_event( 'first_forms_imported' );
		$this->assertNotNull( $event );
		$this->assertSame( 'cf7', $event['event_value'] );
		$this->assertSame( '2', $event['properties']['imported'] );
		$this->assertSame( '1', $event['properties']['failed'] );
		$this->assertSame( '0', $event['properties']['skipped'] );
		$this->assertSame( '1', $event['properties']['unsupported_fields'] );
		$this->assertStringNotContainsString( 'Secret label', wp_json_encode( $event ) );
	}

	/**
	 * A notification outcome makes the next admin load check the email
	 * delivery status again.
	 *
	 * @return void
	 */
	public function test_recheck_email_delivery_status_runs_on_a_notification_outcome() {
		set_transient( 'srfm_email_delivery_state_checked', 1, DAY_IN_SECONDS );

		$saved = get_option( \SRFM\Inc\Email_Delivery\Status::OUTCOMES_OPTION, null );
		\SRFM\Inc\Email_Delivery\Status::record_outcome( false, 7, 'refused' );
		$checked = get_transient( 'srfm_email_delivery_state_checked' );

		null === $saved
			? delete_option( \SRFM\Inc\Email_Delivery\Status::OUTCOMES_OPTION )
			: update_option( \SRFM\Inc\Email_Delivery\Status::OUTCOMES_OPTION, $saved, false );
		delete_transient( 'srfm_email_delivery_state_checked' );

		$this->assertFalse( $checked );
	}

	/**
	 * The one-screen setup reports which way out was taken and the skip
	 * reason; values outside the closed lists are dropped.
	 *
	 * @return void
	 */
	public function test_onboarding_completed_reports_setup_choice_and_skip_reason() {
		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2' => true,
				'setupChoice'  => 'skip',
				'skipReason'   => 'too_many_steps',
			]
		);
		$this->assertSame( 'skip', $props['setup_choice'] );
		$this->assertSame( 'too_many_steps', $props['skip_reason'] );

		Analytics::events()->flush_pending();
		Analytics::events()->flush_pushed();

		$props = $this->detect_onboarding_completed_props(
			[
				'onboardingV2' => true,
				'setupChoice'  => 'teleport',
				'skipReason'   => '<b>x</b>',
			]
		);
		$this->assertArrayNotHasKey( 'setup_choice', $props );
		$this->assertArrayNotHasKey( 'skip_reason', $props );
	}

	/**
	 * Test events() returns a BSF_Analytics_Events instance.
	 *
	 * @return void
	 */
	public function test_events() {
		$events = Analytics::events();
		$this->assertInstanceOf( \BSF_Analytics_Events::class, $events );
	}

	/**
	 * Test add_srfm_analytics_data adds plugin data to stats.
	 *
	 * @return void
	 */
	public function test_add_srfm_analytics_data() {
		$analytics  = new Analytics();
		$stats_data = $analytics->add_srfm_analytics_data( [] );

		$this->assertArrayHasKey( 'plugin_data', $stats_data );
		$this->assertArrayHasKey( 'sureforms', $stats_data['plugin_data'] );
		$this->assertArrayHasKey( 'free_version', $stats_data['plugin_data']['sureforms'] );
	}

	/**
	 * Test track_first_editor_open tracks event on correct screen.
	 *
	 * @return void
	 */
	public function test_track_first_editor_open() {
		// Simulate the sureforms_form screen.
		$screen     = \WP_Screen::get( 'sureforms_form' );
		$screen->id = 'sureforms_form';
		set_current_screen( $screen );

		$analytics = new Analytics();
		$analytics->track_first_editor_open();

		$this->assertTrue( Analytics::events()->is_tracked( 'first_form_editor_opened' ) );
	}

	// ─── add_srfm_analytics_data ─────────────────────────────────

	/**
	 * Test add_srfm_analytics_data returns expected structure.
	 */
	public function test_add_srfm_analytics_data_returns_sureforms_key() {
		$analytics = Analytics::get_instance();
		$result    = $analytics->add_srfm_analytics_data( [ 'plugin_data' => [] ] );

		$this->assertArrayHasKey( 'sureforms', $result['plugin_data'] );
		$this->assertArrayHasKey( 'free_version', $result['plugin_data']['sureforms'] );
		$this->assertArrayHasKey( 'numeric_values', $result['plugin_data']['sureforms'] );
		$this->assertArrayHasKey( 'total_forms', $result['plugin_data']['sureforms']['numeric_values'] );
		$this->assertArrayHasKey( 'forms_using_custom_css', $result['plugin_data']['sureforms']['numeric_values'] );
		$this->assertArrayHasKey( 'embed_styling_gb_default', $result['plugin_data']['sureforms']['numeric_values'] );
	}

	/**
	 * Test add_srfm_analytics_data preserves existing stats data.
	 */
	public function test_add_srfm_analytics_data_preserves_existing_data() {
		$analytics  = Analytics::get_instance();
		$stats_data = [
			'plugin_data' => [
				'other_plugin' => [ 'version' => '1.0' ],
			],
		];
		$result     = $analytics->add_srfm_analytics_data( $stats_data );

		$this->assertArrayHasKey( 'other_plugin', $result['plugin_data'] );
		$this->assertArrayHasKey( 'sureforms', $result['plugin_data'] );
	}

	// ─── forms_using_custom_css ──────────────────────────────────

	/**
	 * Test forms_using_custom_css returns 0 when no forms have custom CSS.
	 */
	public function test_forms_using_custom_css_returns_zero_with_no_custom_css() {
		$analytics = Analytics::get_instance();
		$this->assertSame( 0, $analytics->forms_using_custom_css() );
	}

	/**
	 * Test forms_using_custom_css counts forms with custom CSS meta.
	 */
	public function test_forms_using_custom_css_counts_forms() {
		// Create a published form with custom CSS.
		$form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'CSS Test Form ' . wp_rand(),
			]
		);
		update_post_meta( $form_id, '_srfm_test_post', true );
		update_post_meta( $form_id, '_srfm_form_custom_css', '.my-form { color: red; }' );

		$analytics = Analytics::get_instance();
		$this->assertSame( 1, $analytics->forms_using_custom_css() );
	}

	/**
	 * Test forms_using_custom_css excludes forms with empty CSS.
	 */
	public function test_forms_using_custom_css_excludes_empty_css() {
		$form_id = wp_insert_post(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Empty CSS Form ' . wp_rand(),
			]
		);
		update_post_meta( $form_id, '_srfm_test_post', true );
		update_post_meta( $form_id, '_srfm_form_custom_css', '' );

		$analytics = Analytics::get_instance();
		$this->assertSame( 0, $analytics->forms_using_custom_css() );
	}

	// ─── Form views & conversion analytics ───────────────────────

	/**
	 * `total_form_views` sums the view meta across published forms only.
	 *
	 * Trashed and draft forms are excluded deliberately: their views would inflate
	 * the numerator while `total_entries` and `forms_with_views` no longer count
	 * them, which is how a warehouse ends up with conversion rates above 100%.
	 */
	public function test_total_form_views() {
		$analytics = Analytics::get_instance();

		$this->assertSame( 0, $analytics->total_form_views(), 'No view meta should sum to zero, not null.' );

		$form_a = $this->create_form_with_views( 7 );
		$form_b = $this->create_form_with_views( 5 );
		$draft  = $this->create_form_with_views( 100, 'draft' );

		$this->assertSame( 12, $analytics->total_form_views(), 'Published forms should be summed; the draft must not count.' );

		// Read straight through — no cache to go stale between analytics passes.
		update_post_meta( $form_a, \SRFM\Inc\Form_Views::META_KEY, 1000 );
		$this->assertSame( 1005, $analytics->total_form_views(), 'A later change should be visible immediately.' );

		wp_delete_post( $form_a, true );
		wp_delete_post( $form_b, true );
		wp_delete_post( $draft, true );
	}

	/**
	 * `forms_with_views` counts forms viewed at least once, not forms that exist.
	 *
	 * A form sitting at zero views must not count, otherwise the metric cannot
	 * distinguish "the beacon is firing" from "forms exist but are never embedded",
	 * which is the whole reason it sits alongside the raw total.
	 */
	public function test_forms_with_views() {
		$analytics = Analytics::get_instance();

		$this->assertSame( 0, $analytics->forms_with_views() );

		$viewed = $this->create_form_with_views( 3 );
		$zero   = $this->create_form_with_views( 0 );
		$draft  = $this->create_form_with_views( 9, 'draft' );

		$this->assertSame( 1, $analytics->forms_with_views(), 'Only the published form with a non-zero count should be included.' );

		wp_delete_post( $viewed, true );
		wp_delete_post( $zero, true );
		wp_delete_post( $draft, true );
	}

	/**
	 * The columns toggle reported to analytics must match what the Forms list does.
	 *
	 * The value is delegated to Form_Views rather than read from the option array,
	 * so the two can never drift — which matters precisely because the default has
	 * changed once already. This asserts the delegation, not a hardcoded default:
	 * the absent-key case is compared against `is_tracking_enabled()` itself.
	 */
	public function test_global_settings_data() {
		$analytics = Analytics::get_instance();
		$original  = get_option( 'srfm_general_settings_options' );

		// Never saved → opt-in, so reported as disabled, matching is_tracking_enabled().
		delete_option( 'srfm_general_settings_options' );
		$data = $analytics->global_settings_data();
		$this->assertFalse( $data['boolean_values']['form_views_columns_enabled'], 'An absent setting must report as disabled.' );
		$this->assertSame(
			\SRFM\Inc\Form_Views::get_instance()->is_tracking_enabled(),
			$data['boolean_values']['form_views_columns_enabled'],
			'Analytics must not diverge from the Forms list.'
		);

		// Explicitly off.
		update_option( 'srfm_general_settings_options', [ 'srfm_form_views_tracking' => false ] );
		$data = $analytics->global_settings_data();
		$this->assertFalse( $data['boolean_values']['form_views_columns_enabled'] );

		// Explicitly on.
		update_option( 'srfm_general_settings_options', [ 'srfm_form_views_tracking' => true ] );
		$data = $analytics->global_settings_data();
		$this->assertTrue( $data['boolean_values']['form_views_columns_enabled'] );

		// Enabling above fires maybe_start_tracking(), which opens the tracking
		// window. Left behind, that leaks into any sibling test that depends on the
		// never-enabled state and makes the failure order-dependent.
		delete_option( \SRFM\Inc\Form_Views::TRACKING_STARTED_OPTION );

		if ( false === $original ) {
			delete_option( 'srfm_general_settings_options' );
		} else {
			update_option( 'srfm_general_settings_options', $original );
		}
	}

	// ─── Helpers ─────────────────────────────────────────────────

	/**
	 * Create a published form carrying the given view count.
	 *
	 * @param int    $views       View count to store.
	 * @param string $post_status Post status. Default 'publish'.
	 * @return int Post ID.
	 */
	private function create_form_with_views( $views, $post_status = 'publish' ) {
		$form_id = wp_insert_post(
			[
				'post_title'  => 'Views Analytics Form',
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => $post_status,
			]
		);

		update_post_meta( $form_id, \SRFM\Inc\Form_Views::META_KEY, $views );

		return (int) $form_id;
	}

	/**
	 * Create a test post with the given content.
	 *
	 * @param string $content     Post content.
	 * @param string $post_type   Post type. Default 'post'.
	 * @param string $post_status Post status. Default 'publish'.
	 * @return int Post ID.
	 */
	private function create_post_with_content( $content, $post_type = 'post', $post_status = 'publish' ) {
		$post_id = wp_insert_post(
			[
				'post_type'    => $post_type,
				'post_status'  => $post_status,
				'post_title'   => 'Analytics Test ' . wp_rand(),
				'post_content' => $content,
			]
		);

		// Tag for cleanup.
		update_post_meta( $post_id, '_srfm_test_post', true );

		return $post_id;
	}

	/**
	 * Create a test post with Elementor data in post meta.
	 *
	 * @param string $elementor_json JSON string for _elementor_data.
	 * @param string $post_type      Post type. Default 'post'.
	 * @param string $post_status    Post status. Default 'publish'.
	 * @return int Post ID.
	 */
	private function create_post_with_elementor_data( $elementor_json, $post_type = 'post', $post_status = 'publish' ) {
		$post_id = wp_insert_post(
			[
				'post_type'    => $post_type,
				'post_status'  => $post_status,
				'post_title'   => 'Elementor Analytics Test ' . wp_rand(),
				'post_content' => '',
			]
		);

		update_post_meta( $post_id, '_elementor_data', $elementor_json );
		update_post_meta( $post_id, '_srfm_test_post', true );

		return $post_id;
	}

	/**
	 * Build Elementor JSON data with sureforms_form widgets.
	 *
	 * @param array<array<string, string>> $widgets Array of widget settings, each with 'formTheme' key.
	 * @return string JSON string mimicking _elementor_data structure.
	 */
	private function build_elementor_json( $widgets ) {
		$elements = [];
		foreach ( $widgets as $index => $settings ) {
			$elements[] = [
				'id'         => 'abc' . $index,
				'elType'     => 'widget',
				'widgetType' => 'sureforms_form',
				'settings'   => array_merge(
					[
						'srfm_form_block' => '1',
					],
					$settings
				),
			];
		}

		return wp_json_encode( $elements );
	}

	/**
	 * Create a test post with Bricks data in post meta.
	 *
	 * @param array<mixed> $elements   Bricks elements array.
	 * @param string       $post_type   Post type. Default 'post'.
	 * @param string       $post_status Post status. Default 'publish'.
	 * @return int Post ID.
	 */
	private function create_post_with_bricks_data( $elements, $post_type = 'post', $post_status = 'publish' ) {
		$post_id = wp_insert_post(
			[
				'post_type'    => $post_type,
				'post_status'  => $post_status,
				'post_title'   => 'Bricks Analytics Test ' . wp_rand(),
				'post_content' => '',
			]
		);

		update_post_meta( $post_id, '_bricks_page_content_2', $elements );
		update_post_meta( $post_id, '_srfm_test_post', true );

		return $post_id;
	}

	/**
	 * Build a single Bricks sureforms element.
	 *
	 * @param string $form_theme The formTheme value.
	 * @return array<string, mixed> Bricks element array.
	 */
	private function build_bricks_element( $form_theme ) {
		return [
			'id'       => wp_unique_id( 'brx' ),
			'name'     => 'sureforms',
			'settings' => [
				'form-id'   => '1',
				'formTheme' => $form_theme,
			],
		];
	}

	/**
	 * Create a mock WP_Post object for testing.
	 *
	 * @param array $args Post arguments.
	 * @return \WP_Post
	 */
	private function create_mock_post( $args = [] ) {
		$defaults = [
			'ID'           => 1,
			'post_type'    => SRFM_FORMS_POST_TYPE,
			'post_status'  => 'draft',
			'post_content' => '',
		];

		$args = array_merge( $defaults, $args );
		$post = new \WP_Post( (object) $args );

		return $post;
	}

	// ---------------------------------------------------------------
	// Missing entries table
	// ---------------------------------------------------------------

	/**
	 * The daily payload must carry the missing-table state. The impression event
	 * fires once per site, so without this KPI a site that stays broken for months
	 * looks identical to one that fixed itself the same day.
	 */
	public function test_analytics_payload_reports_the_entries_table_state() {
		$data = Analytics::get_instance()->add_srfm_analytics_data( [] );

		$this->assertArrayHasKey(
			'db_entries_table_missing',
			$data['plugin_data']['sureforms']['boolean_values']
		);
		$this->assertFalse( $data['plugin_data']['sureforms']['boolean_values']['db_entries_table_missing'] );
	}

	/**
	 * Every query against the entries table errors while it is missing. Before this
	 * guard the daily send tripped over get_total_entries_by_status() on exactly the
	 * sites whose breakage we most need reported.
	 */
	public function test_analytics_does_not_query_a_missing_entries_table() {
		global $wpdb;

		$table = \SRFM\Inc\Database\Tables\Entries::get_instance()->get_tablename();

		$versions            = (array) get_option( 'srfm_database_table_versions', [] );
		$versions['entries'] = 2;
		update_option( 'srfm_database_table_versions', $versions );

		$wpdb->query( "CREATE TABLE `{$table}_srfmbak` LIKE `{$table}`" ); // phpcs:ignore -- Preserving the schema across the drop under test.
		$wpdb->query( "DROP TABLE `{$table}`" ); // phpcs:ignore -- Reproducing the dropped-table state under test.
		$this->reset_table_cache();

		// Record every query the payload runs. Asserting on $wpdb->last_error would
		// pass by accident, because a later successful query clears it.
		$seen = [];
		$spy  = static function ( $query ) use ( &$seen, $table ) {
			if ( false !== strpos( (string) $query, $table ) ) {
				$seen[] = $query;
			}
			return $query;
		};

		add_filter( 'query', $spy );
		$data = Analytics::get_instance()->add_srfm_analytics_data( [] );
		remove_filter( 'query', $spy );

		$wpdb->query( "RENAME TABLE `{$table}_srfmbak` TO `{$table}`" ); // phpcs:ignore -- Restoring the table this test dropped.
		$this->reset_table_cache();

		$this->assertSame( [], $seen, 'The analytics payload must not query a missing entries table.' );
		$this->assertSame( 0, $data['plugin_data']['sureforms']['numeric_values']['total_entries'] );
		$this->assertTrue( $data['plugin_data']['sureforms']['boolean_values']['db_entries_table_missing'] );
	}

	/**
	 * Clear the per-request memo and the transient behind is_entries_table_missing().
	 *
	 * @return void
	 */
	private function reset_table_cache() {
		\SRFM\Inc\Database\Register::flush_entries_table_cache();
	}

	/**
	 * Get the pending ai_starter_usage event, if any.
	 *
	 * @return array|null
	 */
	private function get_pending_ai_starter_event() {
		$pending = Helper::get_srfm_option( 'usage_events_pending', [] );
		foreach ( (array) $pending as $event ) {
			if ( isset( $event['event_name'] ) && 'ai_starter_usage' === $event['event_name'] ) {
				return $event;
			}
		}
		return null;
	}

	public function test_track_ai_starter_usage_counts_free_text_toward_total_only() {
		Helper::update_srfm_option( 'ai_starter_usage', [] );

		Analytics::track_ai_starter_usage( '', false );

		$event = $this->get_pending_ai_starter_event();
		$this->assertNotNull( $event );
		$this->assertSame( '0', $event['event_value'] );
		$this->assertSame(
			[
				'ai_forms_created' => '1',
				'edited'           => '0',
			],
			$event['properties']
		);
	}

	public function test_track_ai_starter_usage_counts_per_card_with_edits() {
		Helper::update_srfm_option( 'ai_starter_usage', [] );

		Analytics::track_ai_starter_usage( 'contact', false );
		Analytics::track_ai_starter_usage( 'contact', true );
		Analytics::track_ai_starter_usage( 'feedback', false );
		Analytics::track_ai_starter_usage( '', false );

		$event = $this->get_pending_ai_starter_event();
		$this->assertSame( '3', $event['event_value'] );
		$this->assertSame( '4', $event['properties']['ai_forms_created'] );
		$this->assertSame( '1', $event['properties']['edited'] );
		$this->assertSame( '2', $event['properties']['starter_contact'] );
		$this->assertSame( '1', $event['properties']['starter_feedback'] );
	}

	public function test_track_ai_starter_usage_replaces_the_pending_event() {
		Helper::update_srfm_option( 'ai_starter_usage', [] );

		Analytics::track_ai_starter_usage( 'contact', false );
		Analytics::track_ai_starter_usage( 'contact', false );

		$pending = Helper::get_srfm_option( 'usage_events_pending', [] );
		$names   = array_column( (array) $pending, 'event_name' );
		$this->assertSame( 1, count( array_keys( $names, 'ai_starter_usage', true ) ) );
		$this->assertSame( '2', $this->get_pending_ai_starter_event()['event_value'] );
	}

	public function test_track_ai_starter_usage_caps_distinct_starter_keys() {
		Helper::update_srfm_option( 'ai_starter_usage', [] );

		for ( $i = 0; $i < 25; $i++ ) {
			Analytics::track_ai_starter_usage( 'starter-' . $i, false );
		}

		$usage = Helper::get_srfm_option( 'ai_starter_usage', [] );
		$this->assertCount( 20, $usage['starters'] );
		$this->assertSame( 25, $usage['ai_forms_created'] );
	}

	public function test_track_ai_starter_usage_sanitizes_the_starter_id() {
		Helper::update_srfm_option( 'ai_starter_usage', [] );

		Analytics::track_ai_starter_usage( 'Contact<script>Form', false );

		$usage = Helper::get_srfm_option( 'ai_starter_usage', [] );
		$this->assertSame( [ 'contactscriptform' => 1 ], $usage['starters'] );
	}

	/**
	 * The email delivery state is sent once a day at most, and only when it
	 * changed since the last one sent.
	 */
	public function test_track_email_delivery_status() {
		delete_transient( 'srfm_email_delivery_state_checked' );
		\SRFM\Inc\Helper::update_srfm_option( 'email_delivery_state_tracked', '' );
		add_filter( 'pre_option_active_plugins', '__return_empty_array' );
		\SRFM\Inc\Email_Delivery\Status::reset();

		$analytics = \SRFM\Admin\Analytics::get_instance();
		$analytics->track_email_delivery_status();
		$tracked = \SRFM\Inc\Helper::get_srfm_option( 'email_delivery_state_tracked', '' );
		$this->assertStringStartsWith( 'not_configured|none|', $tracked );

		// Checked again within the day: nothing new, even if the state moved.
		remove_filter( 'pre_option_active_plugins', '__return_empty_array' );
		$smtp = static function () {
			return [ 'wp-mail-smtp/wp_mail_smtp.php' ];
		};
		add_filter( 'pre_option_active_plugins', $smtp );
		\SRFM\Inc\Email_Delivery\Status::reset();
		$analytics->track_email_delivery_status();
		$this->assertSame( $tracked, \SRFM\Inc\Helper::get_srfm_option( 'email_delivery_state_tracked', '' ) );

		// A day later the change is sent.
		delete_transient( 'srfm_email_delivery_state_checked' );
		$analytics->track_email_delivery_status();
		$this->assertStringStartsWith( 'other_mailer|other|WP Mail SMTP', \SRFM\Inc\Helper::get_srfm_option( 'email_delivery_state_tracked', '' ) );

		remove_filter( 'pre_option_active_plugins', $smtp );
		delete_transient( 'srfm_email_delivery_state_checked' );
		\SRFM\Inc\Email_Delivery\Status::reset();
	}

	/**
	 * A form tagged with a start screen choice, cleaned up by tearDown().
	 *
	 * @param string $status Post status.
	 * @param string $choice Start screen choice.
	 * @return int Form ID.
	 */
	private function start_screen_form( $status, $choice ) {
		$post_id = wp_insert_post(
			[
				'post_title'  => 'Start screen form',
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => $status,
			]
		);
		update_post_meta( $post_id, '_srfm_test_post', 1 );
		update_post_meta( $post_id, \SRFM\Inc\Form_Start::START_CHOICE_META, $choice );
		return $post_id;
	}

	public function test_track_form_start_action() {
		delete_option( Analytics::FORM_START_FUNNEL_OPTION );

		// Called directly, not through the REST route: it checks the opt-in itself.
		add_filter( 'sureforms_tracking_enabled', '__return_false' );
		$this->assertFalse( Analytics::track_form_start_action( 'view' ) );
		$this->assertEmpty( get_option( Analytics::FORM_START_FUNNEL_OPTION, [] ) );
		remove_filter( 'sureforms_tracking_enabled', '__return_false' );

		add_filter( 'sureforms_tracking_enabled', '__return_true' );
		$this->assertTrue( Analytics::track_form_start_action( 'choose', 'template', '2' ) );
		$this->assertFalse( Analytics::track_form_start_action( 'choose' ), 'A choose without a choice.' );
		$this->assertFalse( Analytics::track_form_start_action( 'delete_everything', 'ai' ) );
		$funnel = get_option( Analytics::FORM_START_FUNNEL_OPTION, [] );
		$this->assertSame( 1, $funnel['choice_template_pos_2'] );
		remove_filter( 'sureforms_tracking_enabled', '__return_true' );
		delete_option( Analytics::FORM_START_FUNNEL_OPTION );
	}

	public function test_track_form_start_created() {
		delete_option( Analytics::FORM_START_FUNNEL_OPTION );
		add_filter( 'sureforms_tracking_enabled', '__return_true' );

		Analytics::track_form_start_created( 'template', 'template' );
		Analytics::track_form_start_created( 'template', 'scratch' );
		Analytics::track_form_start_created( '', 'ai' );

		$funnel = get_option( Analytics::FORM_START_FUNNEL_OPTION, [] );
		$this->assertSame( 2, $funnel['created_template'] );
		$this->assertSame( 1, $funnel['switch_template_to_scratch'] );
		$this->assertArrayNotHasKey( 'created_ai', $funnel, 'No choice, nothing to count.' );

		remove_filter( 'sureforms_tracking_enabled', '__return_true' );
		delete_option( Analytics::FORM_START_FUNNEL_OPTION );
	}

	/**
	 * A site that used the start screen while usage sharing was off has no
	 * stored totals; its forms still get counted once sharing is on.
	 */
	public function test_refresh_form_start_funnel() {
		delete_option( Analytics::FORM_START_FUNNEL_OPTION );
		add_filter( 'sureforms_tracking_enabled', '__return_true' );
		$funnel_event = static function () {
			foreach ( Analytics::events()->flush_pending() as $event ) {
				if ( 'form_start_funnel' === ( $event['event_name'] ?? '' ) ) {
					return $event;
				}
			}
			return null;
		};

		$before = Analytics::form_start_outcomes();
		Analytics::events()->flush_pending();
		Analytics::refresh_form_start_funnel();
		if ( 0 === array_sum( array_map( 'array_sum', $before ) ) ) {
			$this->assertNull( $funnel_event(), 'No totals and no tagged forms: nothing to send.' );
		}

		$this->start_screen_form( 'publish', 'ai' );
		Analytics::refresh_form_start_funnel();
		$event = $funnel_event();
		$this->assertNotNull( $event, 'Tagged forms are sent although no totals were stored.' );
		$this->assertSame( (string) ( $before['ai']['published'] + 1 ), $event['properties']['published_ai'] );
		$this->assertSame( SRFM_VER, $event['properties']['plugin_version'] );
		$this->assertSame( '1', $event['properties']['recovered'], 'Rebuilt from the forms, without views or choices.' );
		$this->assertArrayNotHasKey( 'views', $event['properties'] );

		remove_filter( 'sureforms_tracking_enabled', '__return_true' );
		add_filter( 'sureforms_tracking_enabled', '__return_false' );
		Analytics::refresh_form_start_funnel();
		$this->assertNull( $funnel_event(), 'Nothing is sent with usage sharing off.' );
		remove_filter( 'sureforms_tracking_enabled', '__return_false' );
	}

	public function test_form_start_outcomes() {
		global $wpdb;
		$entries = \SRFM\Inc\Database\Tables\Entries::get_instance()->get_tablename();
		$before  = Analytics::form_start_outcomes();

		$live    = $this->start_screen_form( 'publish', 'scratch' );
		$private = $this->start_screen_form( 'private', 'scratch' );
		$trashed = $this->start_screen_form( 'publish', 'scratch' );
		foreach ( [ [ $live, 'unread' ], [ $private, 'unread' ], [ $trashed, 'trash' ] ] as $entry ) {
			\SRFM\Inc\Database\Tables\Entries::add(
				[
					'form_id'   => $entry[0],
					'user_id'   => 0,
					'status'    => $entry[1],
					'form_data' => [ 'name' => 'Jane' ],
				]
			);
		}

		$after = Analytics::form_start_outcomes();
		$this->assertSame( 2, $after['scratch']['published'] - $before['scratch']['published'] );
		$this->assertSame( 0, $after['scratch']['draft'] - $before['scratch']['draft'], 'A private form is neither a draft nor published.' );
		// Only the published form with a live entry: not the private form (in
		// neither draft nor published) and not a form whose only entry is trashed.
		$this->assertSame( 1, $after['scratch']['with_entries'] - $before['scratch']['with_entries'] );

		// Without the entries table, forms are still counted and nothing breaks.
		$present = new ReflectionProperty( \SRFM\Inc\Database\Register::class, 'entries_table_present' );
		$present->setAccessible( true );
		$was = $present->getValue();
		$present->setValue( null, [ get_current_blog_id() => false ] );
		$missing = Analytics::form_start_outcomes();
		$present->setValue( null, $was );
		$this->assertSame( $after['scratch']['published'], $missing['scratch']['published'] );
		$this->assertSame( 0, $missing['scratch']['with_entries'] );

		foreach ( [ $live, $private, $trashed ] as $form_id ) {
			$wpdb->delete( $entries, [ 'form_id' => $form_id ] );
		}
	}

	/**
	 * Create an administrator.
	 *
	 * This class extends the polyfill TestCase rather than WP_UnitTestCase, so
	 * there is no self::factory() to reach for.
	 *
	 * @return int
	 */
	private function create_admin() {
		return (int) wp_insert_user(
			[
				'user_login' => 'srfm_uninstall_pref_' . wp_rand(),
				'user_pass'  => wp_generate_password(),
				'user_email' => 'srfm_uninstall_pref_' . wp_rand() . '@example.test',
				'role'       => 'administrator',
			]
		);
	}

	/**
	 * register_analytics_entity() hands the library a survey carrying the
	 * uninstall checkbox, for an administrator in the admin.
	 *
	 * The config is built here rather than in the constructor because
	 * current_user_can() and wp_create_nonce() both call the pluggable
	 * wp_get_current_user(), which does not exist until wp-includes/pluggable.php
	 * is loaded - after every plugin file has been required. See
	 * tests/unit/admin/test-analytics-uninstall-pref.php for the capability,
	 * nonce and stored-value cases.
	 *
	 * @return void
	 */
	public function test_register_analytics_entity() {
		$analytics = Analytics::get_instance();

		$this->assertSame(
			0,
			has_action( 'init', [ $analytics, 'register_analytics_entity' ] ),
			'it runs on init at priority 0, before the library reads its entities at 10'
		);

		$captured = [];
		$capture  = static function ( $survey ) use ( &$captured ) {
			$captured = $survey;
			return $survey;
		};

		$admin_id = $this->create_admin();
		wp_set_current_user( $admin_id );
		add_filter( 'srfm_deactivation_survey_data', $capture );
		set_current_screen( 'plugins' );

		$analytics->register_analytics_entity();

		set_current_screen( 'front' );
		remove_filter( 'srfm_deactivation_survey_data', $capture );
		wp_set_current_user( 0 );
		wp_delete_user( $admin_id );

		$this->assertSame( 'sureforms', $captured[0]['plugin_slug'] );
		$this->assertSame( SRFM_VER, $captured[0]['plugin_version'] );
		$this->assertSame(
			Analytics::UNINSTALL_PREF_KEY,
			$captured[0]['extra_options'][0]['name'],
			'the checkbox has to post the key uninstall.php reads'
		);
	}

	/**
	 * save_uninstall_preference() round-trips the checkbox into srfm_options as
	 * a real boolean, which is the only form uninstall.php accepts as consent.
	 *
	 * The rejection paths - bad nonce, no manage_options, logged out - and the
	 * full set of posted values live in
	 * tests/unit/admin/test-analytics-uninstall-pref.php.
	 *
	 * @return void
	 */
	public function test_save_uninstall_preference() {
		$analytics = Analytics::get_instance();

		$admin_id = $this->create_admin();
		wp_set_current_user( $admin_id );

		$_POST['security']    = wp_create_nonce( Analytics::UNINSTALL_PREF_ACTION );
		$_REQUEST['security'] = $_POST['security'];

		// 'no' is the one that matters: a (bool) cast in place of the strict
		// comparison reads it as consent, while '0' is falsy either way and so
		// proves nothing on its own.
		foreach ( [ '1' => true, '0' => false, 'no' => false ] as $posted => $expected ) {
			$_POST['checked'] = (string) $posted;

			ob_start();

			try {
				$analytics->save_uninstall_preference();
				ob_end_clean();
				$this->fail( 'the handler must always answer with wp_send_json_*()' );
			} catch ( \WPDieException $e ) {
				unset( $e );
				$response = (array) json_decode( (string) ob_get_clean(), true );
			}

			$this->assertTrue( $response['success'] );
			$this->assertSame( $expected, Helper::get_srfm_option( Analytics::UNINSTALL_PREF_KEY ) );
		}

		unset( $_POST['security'], $_POST['checked'], $_REQUEST['security'] );
		Helper::update_srfm_option( Analytics::UNINSTALL_PREF_KEY, false );
		wp_set_current_user( 0 );
		wp_delete_user( $admin_id );
	}

	// ─── first submission, imports, sharing, form display ─────────

	/**
	 * The first submission is sent once by track_first_submission(): a later one,
	 * waiting or already sent, leaves it as it was.
	 *
	 * @return void
	 */
	public function test_track_first_submission_is_sent_once() {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $_SERVER['HTTP_REFERER'] );
		$first  = $this->make_sourced_form( 'ai' );
		$second = $this->make_sourced_form( 'scratch' );

		Analytics::get_instance()->track_first_submission( 1, $first->ID );
		Analytics::get_instance()->track_first_submission( 2, $second->ID );

		$event = $this->pending_event( 'first_submission_received' );
		$this->assertSame( (string) $first->ID, $event['event_value'] );
		$this->assertSame( 'ai', $event['properties']['created_via'] );
		$this->assertSame( 'unknown', $event['properties']['source'] );
		$this->assertSame( 'no', $event['properties']['has_payment'] );
		$this->assertMatchesRegularExpression( '/^\d+$/', $event['properties']['days_since_install'] );

		Analytics::events()->flush_pending();
		Analytics::get_instance()->track_first_submission( 3, $second->ID );
		$this->assertNull( $this->pending_event( 'first_submission_received' ), 'Already sent: not sent again.' );
	}

	/**
	 * The first import says whether it happened during setup; track_forms_imported()
	 * sanitizes the source and counts a missing or malformed list as 0.
	 *
	 * @return void
	 */
	public function test_track_forms_imported_during_setup_with_malformed_lists() {
		$this->onboarding_options_backup = [
			'onboarding_completed' => Helper::get_srfm_option( 'onboarding_completed', 'no' ),
		];
		Onboarding::get_instance()->set_onboarding_status( 'no' );

		Analytics::get_instance()->track_forms_imported(
			'WPForms',
			[
				'imported' => [ [ 'srfm_id' => 9 ] ],
				'failed'   => 'not a list',
			]
		);

		$event = $this->pending_event( 'first_forms_imported' );
		$this->assertNotNull( $event );
		$this->assertSame( 'wpforms', $event['event_value'] );
		$this->assertSame( '1', $event['properties']['imported'] );
		$this->assertSame( '0', $event['properties']['failed'] );
		$this->assertSame( '0', $event['properties']['skipped'] );
		$this->assertSame( '0', $event['properties']['unsupported_fields'] );
		$this->assertSame( 'yes', $event['properties']['during_setup'] );

		// Only the first import is sent; a later one after setup changes nothing.
		Onboarding::get_instance()->set_onboarding_status( 'yes' );
		Analytics::get_instance()->track_forms_imported( 'cf7', [ 'imported' => [ 1, 2, 3 ] ] );
		$event = $this->pending_event( 'first_forms_imported' );
		$this->assertSame( 'wpforms', $event['event_value'] );
		$this->assertSame( 'yes', $event['properties']['during_setup'] );
	}

	/**
	 * A run that imported nothing sends nothing, and leaves the one-time
	 * event for the first import that brings forms over.
	 *
	 * @return void
	 */
	public function test_track_forms_imported_skips_empty_runs() {
		Analytics::get_instance()->track_forms_imported(
			'wpforms',
			[
				'imported' => [],
				'failed'   => [ 1, 2 ],
			]
		);
		$this->assertNull( $this->pending_event( 'first_forms_imported' ) );

		Analytics::get_instance()->track_forms_imported( 'wpforms', [ 'imported' => [ 1, 2 ] ] );
		$event = $this->pending_event( 'first_forms_imported' );
		$this->assertNotNull( $event );
		$this->assertSame( '2', $event['properties']['imported'] );
	}

	/**
	 * Sharing keeps a counter per action and surface, queues the
	 * latest totals (replacing the waiting copy) and sends first_form_shared
	 * once, for the first action that actually shares the form.
	 *
	 * @return void
	 */
	public function test_track_share_action_counts_and_reports_the_first_share() {
		$backup = Helper::get_srfm_option( 'share_actions', [] );
		Helper::update_srfm_option( 'share_actions', [] );

		Analytics::track_share_action( 'opened', 'editor' );
		Analytics::track_share_action( 'instant_off', 'editor' );
		$this->assertNull( $this->pending_event( 'first_form_shared' ), 'Opening the dialog or Instant Form off shares nothing.' );

		Analytics::track_share_action( 'link_copied', 'dashboard' );
		Analytics::track_share_action( 'opened', 'editor' );
		Analytics::track_share_action( 'page_new', 'editor' );

		$counts  = Helper::get_srfm_option( 'share_actions', [] );
		$totals  = $this->pending_event( 'form_share_actions' );
		$shared  = $this->pending_event( 'first_form_shared' );
		$pending = array_column( Helper::get_srfm_option( 'usage_events_pending', [] ), 'event_name' );
		Helper::update_srfm_option( 'share_actions', $backup );

		$this->assertSame(
			[
				'opened_editor'         => 2,
				'instant_off_editor'    => 1,
				'link_copied_dashboard' => 1,
				'page_new_editor'       => 1,
			],
			$counts
		);
		$this->assertSame( '5', $totals['event_value'] );
		$this->assertSame( '2', $totals['properties']['opened_editor'] );
		$this->assertSame( '1', $totals['properties']['page_new_editor'] );
		$this->assertCount( 1, array_keys( $pending, 'form_share_actions', true ), 'Only the latest totals wait to be sent.' );

		$this->assertSame( 'link_copied', $shared['event_value'] );
		$this->assertSame( 'dashboard', $shared['properties']['surface'] );
		$this->assertArrayHasKey( 'days_since_install', $shared['properties'] );
	}

	/**
	 * Sharing drops an unknown action or surface without
	 * counting or queuing anything.
	 *
	 * @return void
	 */
	public function test_track_share_action_ignores_unknown_values() {
		$backup = Helper::get_srfm_option( 'share_actions', [] );
		Helper::update_srfm_option( 'share_actions', [] );

		Analytics::track_share_action( 'emailed', 'editor' );
		Analytics::track_share_action( 'link_copied', 'frontend' );

		$counts = Helper::get_srfm_option( 'share_actions', [] );
		Helper::update_srfm_option( 'share_actions', $backup );

		$this->assertSame( [], $counts );
		$this->assertNull( $this->pending_event( 'form_share_actions' ) );
		$this->assertNull( $this->pending_event( 'first_form_shared' ) );
	}

	/**
	 * Rechecking the email delivery status clears the daily gate, so the next
	 * admin load reads the delivery state again; it is wired to plugin
	 * (de)activation.
	 *
	 * @return void
	 */
	public function test_recheck_email_delivery_status_clears_the_daily_check() {
		set_transient( 'srfm_email_delivery_state_checked', 1, DAY_IN_SECONDS );

		Analytics::recheck_email_delivery_status();

		$this->assertFalse( get_transient( 'srfm_email_delivery_state_checked' ) );
		$this->assertNotFalse( has_action( 'activated_plugin', [ Analytics::class, 'recheck_email_delivery_status' ] ) );
		$this->assertNotFalse( has_action( 'deactivated_plugin', [ Analytics::class, 'recheck_email_delivery_status' ] ) );
	}

	/**
	 * The form display state is read at most once a day, and sends
	 * nothing while no form is published.
	 *
	 * @return void
	 */
	public function test_track_form_display_runs_daily_and_needs_a_published_form() {
		$tracked_backup = Helper::get_srfm_option( 'form_display_tracked', '' );
		Helper::update_srfm_option( 'form_display_tracked', '' );

		// Checked earlier today: nothing is read or sent.
		set_transient( 'srfm_form_display_checked', 1, DAY_IN_SECONDS );
		Analytics::get_instance()->track_form_display();
		$this->assertNull( $this->pending_event( 'form_display' ) );

		// No published form: the day is used up, but nothing is sent.
		delete_transient( 'srfm_form_display_checked' );
		$no_forms = static function ( $posts, $query ) {
			return SRFM_FORMS_POST_TYPE === $query->get( 'post_type' ) ? [] : $posts;
		};
		add_filter( 'posts_pre_query', $no_forms, 10, 2 );
		Analytics::get_instance()->track_form_display();
		remove_filter( 'posts_pre_query', $no_forms, 10 );

		$checked = get_transient( 'srfm_form_display_checked' );
		$tracked = Helper::get_srfm_option( 'form_display_tracked', '' );
		delete_transient( 'srfm_form_display_checked' );
		Helper::update_srfm_option( 'form_display_tracked', $tracked_backup );

		$this->assertNull( $this->pending_event( 'form_display' ) );
		$this->assertNotFalse( $checked );
		$this->assertSame( '', $tracked );
	}

	// ─── manage_features ─────────────────────────────────────────

	/**
	 * A site that never saved Settings → Features sends nothing: every switch is
	 * at its default, so the event would only add a row per site saying so.
	 */
	public function test_track_manage_features_not_sent_when_tab_never_saved() {
		delete_option( Features::OPTION );
		Features::reset();

		$this->assertNull( $this->manage_features_event( Analytics::get_instance()->add_srfm_analytics_data( [] ) ) );
	}

	/**
	 * Each feature is reported as `on`/`off`, an unsaved key at its default, and the
	 * value counts the features switched off.
	 */
	public function test_track_manage_features_reports_each_switch() {
		Features::save(
			[
				'payments'   => false,
				'ai_builder' => true,
			]
		);

		$event = $this->manage_features_event( Analytics::get_instance()->add_srfm_analytics_data( [] ) );

		$this->assertNotNull( $event );
		$this->assertSame( '1', $event['event_value'] );
		$this->assertSame( 'off', $event['properties']['payments'] );
		$this->assertSame( 'on', $event['properties']['ai_builder'] );
		$this->assertSame( 'on', $event['properties']['entries'], 'A key never saved reports its default.' );
		$this->assertSame( 'on', $event['properties']['ottokit'] );
	}

	/**
	 * Rows added through `srfm_features` (how Pro registers its features) are
	 * reported by their own switch. Turning Entries off keeps a dependent feature
	 * off, but the owner did not switch that one off, so it must not be counted.
	 * Keys from the public filter go through sanitize_key().
	 */
	public function test_track_manage_features_reports_filter_rows_by_their_own_switch() {
		$register = static function ( $rows ) {
			$rows['quiz']    = [
				'group'      => 'pro',
				'depends_on' => [ 'entries' ],
			];
			$rows['Odd Key'] = [];
			return $rows;
		};
		add_filter( 'srfm_features', $register );

		try {
			Features::reset();
			Features::save( [ 'entries' => false ] );
			$this->assertFalse( Features::is_enabled( 'quiz' ), 'Fixture: quiz must resolve off while Entries is off.' );

			$event = $this->manage_features_event( Analytics::get_instance()->add_srfm_analytics_data( [] ) );
		} finally {
			remove_filter( 'srfm_features', $register );
			Features::reset();
		}

		$this->assertNotNull( $event );
		$this->assertSame( '1', $event['event_value'] );
		$this->assertSame( 'off', $event['properties']['entries'] );
		$this->assertSame( 'on', $event['properties']['quiz'] );
		$this->assertSame( 'on', $event['properties']['oddkey'] );
		$this->assertArrayNotHasKey( 'Odd Key', $event['properties'] );
	}

	/**
	 * The snapshot is re-sent every cycle, so each day shows the site's current
	 * switches rather than only the first report ever sent.
	 */
	public function test_track_manage_features_resent_every_cycle() {
		Features::save( [ 'payments' => false ] );
		$analytics = Analytics::get_instance();

		$this->assertNotNull( $this->manage_features_event( $analytics->add_srfm_analytics_data( [] ) ) );
		$this->assertNotNull( $this->manage_features_event( $analytics->add_srfm_analytics_data( [] ) ) );
	}

	// ─── bfcm_2026_banner ────────────────────────────────────────

	/**
	 * Nothing is queued while the sale bar has no counts.
	 */
	public function test_track_bfcm_banner_skips_without_counts() {
		delete_option( Promotion::STATS_OPTION );

		$this->track_bfcm_banner( strtotime( Promotion::STARTS_AT . ' UTC' ) + DAY_IN_SECONDS );

		$this->assertNull( $this->pending_event( 'bfcm_2026_banner' ) );
	}

	/**
	 * The counts are queued as one property per action and sale period, the
	 * value is the total clicks, and the event is queued again after a send.
	 */
	public function test_track_bfcm_banner_reports_counts() {
		$promotion = Promotion::get_instance();
		$friday    = strtotime( Promotion::PHASES['black-friday'] . ' UTC' );
		$cyber     = strtotime( Promotion::PHASES['cyber-monday'] . ' UTC' );
		$promotion->record( 'shown', $friday );
		$promotion->record( 'click', $friday );
		$promotion->record( 'click', $cyber );
		$promotion->record( 'dismiss', $cyber );

		try {
			$this->track_bfcm_banner( $cyber );
			$event = $this->pending_event( 'bfcm_2026_banner' );

			$this->assertNotNull( $event );
			$this->assertSame( '2', $event['event_value'] );
			$this->assertSame( 1, $event['properties']['shown_black_friday'] );
			$this->assertSame( 1, $event['properties']['click_black_friday'] );
			$this->assertSame( 1, $event['properties']['click_cyber_monday'] );
			$this->assertSame( 1, $event['properties']['dismiss_cyber_monday'] );
			$this->assertSame( 0, $event['properties']['click_final_hours'] );
			$this->assertCount( 12, $event['properties'] );

			Analytics::events()->flush_pending();
			$this->assertNull( $this->pending_event( 'bfcm_2026_banner' ), 'Sent.' );

			$this->track_bfcm_banner( $cyber );
			$this->assertNotNull( $this->pending_event( 'bfcm_2026_banner' ), 'Queued again on the next cycle.' );
		} finally {
			delete_option( Promotion::STATS_OPTION );
		}
	}

	/**
	 * Once the reporting window after the sale has closed, the frozen totals
	 * are no longer sent.
	 */
	public function test_track_bfcm_banner_stops_after_reporting_window() {
		$friday = strtotime( Promotion::PHASES['black-friday'] . ' UTC' );
		Promotion::get_instance()->record( 'click', $friday );
		$closed = strtotime( Promotion::ENDS_AT . ' UTC' ) + Promotion::REPORTING_GRACE;

		try {
			$this->track_bfcm_banner( $closed - 1 );
			$this->assertNotNull( $this->pending_event( 'bfcm_2026_banner' ), 'Still reported on the last day.' );

			Analytics::events()->flush_pending();
			$this->track_bfcm_banner( $closed );
			$this->assertNull( $this->pending_event( 'bfcm_2026_banner' ), 'Not reported once the window closed.' );
		} finally {
			delete_option( Promotion::STATS_OPTION );
		}
	}

	/**
	 * The stats filter queues the event on its own and sends it in the same
	 * payload.
	 */
	public function test_add_srfm_analytics_data_sends_bfcm_banner_while_reporting() {
		Promotion::get_instance()->record( 'click', strtotime( Promotion::PHASES['black-friday'] . ' UTC' ) );

		try {
			$sent = null;
			foreach ( Analytics::get_instance()->add_srfm_analytics_data( [] )['plugin_data']['sureforms']['events_record'] ?? [] as $event ) {
				if ( 'bfcm_2026_banner' === ( $event['event_name'] ?? '' ) ) {
					$sent = $event;
				}
			}

			if ( Promotion::get_instance()->is_reporting() ) {
				$this->assertNotNull( $sent );
			} else {
				// The window closes 2027-01-06; the pinned tests above keep
				// covering the event after that.
				$this->assertNull( $sent );
			}
		} finally {
			delete_option( Promotion::STATS_OPTION );
		}
	}

	/**
	 * Run Analytics::track_bfcm_banner() at a given time.
	 *
	 * @param int $now Unix timestamp.
	 */
	private function track_bfcm_banner( $now ) {
		$track = new \ReflectionMethod( Analytics::class, 'track_bfcm_banner' );
		$track->setAccessible( true );
		$track->invoke( Analytics::get_instance(), $now );
	}

	/**
	 * The `manage_features` entry of a stats payload's events_record, if any.
	 *
	 * @param array<mixed> $stats Stats payload.
	 * @return array<string,mixed>|null
	 */
	private function manage_features_event( $stats ) {
		foreach ( $stats['plugin_data']['sureforms']['events_record'] ?? [] as $event ) {
			if ( 'manage_features' === ( $event['event_name'] ?? '' ) ) {
				return $event;
			}
		}
		return null;
	}
}
