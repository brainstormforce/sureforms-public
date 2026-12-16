<?php
/**
 * Get started list and first-form feedback.
 *
 * The one-screen setup sends owners straight to building a form, so the steps
 * that used to sit in the setup wizard (test the form, make sure emails
 * arrive, connect AI) live here instead: a checklist on the SureForms
 * dashboard, plus two one-tap questions, one after the first form is published
 * and one after its first real entry.
 *
 * @package sureforms
 * @since 2.14.5
 */

namespace SRFM\Inc;

use SRFM\Admin\Analytics;
use SRFM\Inc\AI_Form_Builder\AI_Helper;
use SRFM\Inc\Email_Delivery\Status as Email_Delivery_Status;
use SRFM\Inc\Migrator\Bootstrap as Migrator_Bootstrap;
use SRFM\Inc\Payments\Payment_Helper;
use SRFM\Inc\Payments\Stripe\Stripe_Helper;
use SRFM\Inc\Traits\Get_Instance;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get started list and first-form feedback.
 *
 * @since 2.14.5
 */
class Get_Started {
	use Get_Instance;

	/**
	 * Option (inside srfm_options) holding the list's own state.
	 *
	 * @since 2.14.5
	 */
	public const OPTION_KEY = 'get_started';

	/**
	 * Option holding what is kept per form: the answer to "How was building
	 * this form?" and the notification check. Its own row, not autoloaded,
	 * so it does not grow the srfm_options row read on every request.
	 *
	 * @since 2.14.5
	 */
	public const FORMS_OPTION = 'srfm_get_started_forms';

	/**
	 * Answers to "How was building this form?" after the first publish.
	 *
	 * @since 2.14.5
	 */
	public const MOODS = [ 'easy', 'okay', 'hard' ];

	/**
	 * What the owner did in the popup that thanks an "Easy" answer.
	 *
	 * @since 2.14.5
	 */
	public const PRAISE_ACTIONS = [ 'review', 'upgrade' ];

	/**
	 * Answers to "Is this form working for you?" after the first real entry:
	 * thumbs up or down.
	 *
	 * @since 2.14.5
	 */
	public const ENTRY_ANSWERS = [ 'up', 'down' ];

	/**
	 * Email delivery fixes the setup's email screen handles: installing or
	 * activating SureMail, and connecting it (SureContact in one click).
	 *
	 * @since 2.14.5
	 */
	public const EMAIL_SETUP_ACTIONS = [ 'install_activate', 'activate', 'open_suremail' ];

	/**
	 * Items the owner ticks off themselves, because nothing on the site can
	 * tell that they are done (excluding SureForms pages from a cache).
	 *
	 * @since 2.14.5
	 */
	public const CONFIRMABLE_ITEMS = [ 'cache', 'mail' ];

	/**
	 * A test-only notification recipient: transient name prefix, cookie name
	 * and how long it lasts.
	 *
	 * @since 2.14.5
	 */
	public const TEST_RECIPIENT_PREFIX = 'srfm_test_recipient_';
	public const TEST_RECIPIENT_COOKIE = 'srfm_test_recipient';
	public const TEST_RECIPIENT_TTL    = 30 * MINUTE_IN_SECONDS;

	/**
	 * Ways an owner shares a form once it is published, and where they did it
	 * (Analytics::track_share_action). Adding to a page is recorded by its own
	 * route, so it is not sent from the browser.
	 *
	 * @since 2.14.5
	 */
	public const SHARE_ACTIONS  = [ 'opened', 'instant_on', 'instant_off', 'link_copied', 'live_viewed', 'shortcode_copied' ];
	public const SHARE_SURFACES = [ 'editor', 'dashboard' ];

	/**
	 * Query parameter that has the block editor add a form to the page it
	 * opens (src/blocks/add-form-from-url.js).
	 *
	 * @since 2.14.5
	 */
	public const ADD_FORM_PARAM = 'srfm_add_form';

	/**
	 * Posts read per query when looking for pages that still show an
	 * imported form; the scan reads batch after batch until none are left.
	 *
	 * @since 2.14.5
	 */
	private const IMPORTED_SOURCE_SCAN_BATCH = 500;

	/**
	 * Transient caching the pages that still embed an imported form's original,
	 * cleared whenever a post is saved or deleted.
	 *
	 * @since 2.14.5
	 */
	private const SWAP_PAGES_TRANSIENT = 'srfm_get_started_swap_pages';

	/**
	 * Email delivery states where notification emails are expected to arrive.
	 *
	 * @since 2.14.5
	 */
	private const MAIL_OK_STATES = [ 'ready', 'other_mailer' ];

	/**
	 * Constructor.
	 *
	 * @since 2.14.5
	 */
	public function __construct() {
		add_action( 'srfm_submission_accepted', [ $this, 'record_entry' ], 10, 2 );
		add_filter( 'srfm_rest_api_endpoints', [ $this, 'register_routes' ] );
		add_action( 'init', [ $this, 'popup_view' ] );
		add_filter( 'srfm_email_notification', [ $this, 'use_test_recipient' ], 10, 4 );
		add_action( 'srfm_form_submit', [ $this, 'clear_used_test_recipient' ] );
		add_action( 'deleted_post', [ $this, 'forget_form' ] );
		add_action( 'save_post', [ self::class, 'forget_swap_pages' ] );
		add_action( 'deleted_post', [ self::class, 'forget_swap_pages' ] );
	}

	/**
	 * Whether this page is open in the editor's after-publish popup.
	 *
	 * @since 2.14.5
	 * @return bool
	 */
	public static function is_popup_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: it hides chrome for an admin, nothing is saved.
		$popup = isset( $_GET['srfm_popup'] ) ? sanitize_key( wp_unslash( $_GET['srfm_popup'] ) ) : '';
		return '' !== $popup && '0' !== $popup && current_user_can( 'manage_options' );
	}

	/**
	 * Pages the editor's after-publish panel opens in its popup (`srfm_popup`):
	 * the live form, or an email delivery screen. The block editor runs
	 * isolated (Document-Isolation-Policy), so it cannot reach into the frame;
	 * the page tidies itself and reports a submission with postMessage.
	 *
	 * @since 2.14.5
	 * @return void
	 */
	public function popup_view() {
		if ( ! self::is_popup_view() ) {
			return;
		}

		// A test with its own recipient (set from the editor's test popup):
		// keep its token in a cookie, so the form's submission from this
		// browser carries it. Real visitors never have it.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is checked against a stored transient before use.
		$token = isset( $_GET['srfm_test'] ) ? sanitize_key( wp_unslash( $_GET['srfm_test'] ) ) : '';
		if ( '' !== $token && get_transient( self::TEST_RECIPIENT_PREFIX . $token ) && ! headers_sent() ) {
			setcookie( self::TEST_RECIPIENT_COOKIE, $token, time() + self::TEST_RECIPIENT_TTL, defined( 'COOKIEPATH' ) ? constant( 'COOKIEPATH' ) : '/', defined( 'COOKIE_DOMAIN' ) ? constant( 'COOKIE_DOMAIN' ) : '', is_ssl(), true );
			$_COOKIE[ self::TEST_RECIPIENT_COOKIE ] = $token;
		}

		add_filter( 'show_admin_bar', '__return_false' );
		add_action( 'admin_head', [ $this, 'print_popup_admin_styles' ] );
		add_action( 'admin_bar_menu', [ $this, 'remove_popup_account_menu' ], 999 );
		add_action( 'admin_footer', [ $this, 'print_popup_ready_script' ] );
		add_action( 'wp_footer', [ $this, 'print_popup_ready_script' ] );
		add_action( 'wp_footer', [ $this, 'print_popup_form_script' ] );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( 'suremail' === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) ) {
			add_action( 'admin_footer', [ $this, 'print_popup_suremail_script' ] );
		}
	}

	/**
	 * SureMail's screens inside the editor's email popup: a bar back to the
	 * email setup, and a watch on the delivery status that closes the popup as
	 * soon as email is going out, so the whole setup stays in the popup.
	 *
	 * @since 2.14.5
	 * @return void
	 */
	public function print_popup_suremail_script() {
		$config = [
			'statusUrl' => rest_url( 'sureforms/v1/email-delivery/status' ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'okStates'  => self::MAIL_OK_STATES,
			'backUrl'   => add_query_arg( 'srfm_popup', '1', self::email_setup_url() ),
			'backLabel' => __( 'Back to email setup', 'sureforms' ),
			'doneLabel' => __( 'Email delivery is set up. Closing…', 'sureforms' ),
			'signLabel' => __( 'Finish signing in in the window that opened. This closes by itself once you are connected.', 'sureforms' ),
			'openLabel' => __( 'Your browser blocked the sign-in window. Open it here', 'sureforms' ),
		];
		?>
		<style id="srfm-popup-suremail">#srfm-popup-bar{position:sticky;top:0;z-index:100000;display:flex;align-items:center;gap:12px;padding:10px 20px;background:#fff;border-bottom:1px solid #e5e7eb;font:500 13px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}#srfm-popup-bar a{color:#111827;text-decoration:none}#srfm-popup-bar a:hover{text-decoration:underline}#srfm-popup-bar [role=status]{margin-left:auto;color:#15803d}</style>
		<script id="srfm-popup-suremail">
		( function ( c ) {
			if ( window.parent === window ) {
				return;
			}
			var bar = document.createElement( 'div' );
			bar.id = 'srfm-popup-bar';
			var back = document.createElement( 'a' );
			back.href = c.backUrl;
			back.textContent = '\u2190 ' + c.backLabel;
			var note = document.createElement( 'span' );
			note.setAttribute( 'role', 'status' );
			bar.appendChild( back );
			bar.appendChild( note );
			( document.getElementById( 'wpbody-content' ) || document.body ).prepend( bar );

			// Sign-in pages on other sites (SureContact, Google, Microsoft) refuse
			// to load inside a frame, which left a "refused to connect" page in
			// the popup. Open them in a window of their own instead; the watch
			// below closes it and the popup once SureMail has the connection.
			var signIn = null;
			if ( window.navigation && window.navigation.addEventListener ) {
				window.navigation.addEventListener( 'navigate', function ( event ) {
					var dest;
					try {
						dest = new URL( event.destination.url );
					} catch ( e ) {
						return;
					}
					if ( dest.origin === window.location.origin || ! event.cancelable ) {
						return;
					}
					event.preventDefault();
					signIn = window.open( dest.href, 'srfm-suremail-signin', 'popup,width=560,height=760' );
					note.style.color = '#374151';
					if ( signIn ) {
						note.textContent = c.signLabel;
						return;
					}
					// Blocked: a link the owner clicks opens it.
					note.textContent = '';
					var link = document.createElement( 'a' );
					link.href = dest.href;
					link.target = '_blank';
					link.rel = 'noopener';
					link.textContent = c.openLabel;
					note.appendChild( link );
				} );
			}

			var done = false;
			var check = function () {
				// Keeps checking while a sign-in window covers this one.
				if ( done || ( document.hidden && ! signIn ) ) {
					return;
				}
				fetch( c.statusUrl, { credentials: 'same-origin', headers: { 'X-WP-Nonce': c.nonce } } )
					.then( function ( r ) { return r.ok ? r.json() : null; } )
					.then( function ( s ) {
						if ( done || ! s || c.okStates.indexOf( s.state ) < 0 ) {
							return;
						}
						done = true;
						note.style.color = '';
						note.textContent = c.doneLabel;
						if ( signIn && ! signIn.closed ) {
							signIn.close();
						}
						setTimeout( function () {
							window.parent.postMessage( { type: 'srfm-mail-done', action: 'suremail_connected' }, window.location.origin );
						}, 1200 );
					} )
					.catch( function () {} );
			};
			setInterval( check, 3000 );
		} )( <?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ); ?> );
		</script>
		<?php
	}

	/**
	 * The hidden admin bar's account menu loads Gravatar images. In the isolated
	 * editor's frame those cross-site images never finish, so the page never
	 * fires `load`; the popup has no use for the menu.
	 *
	 * @since 2.14.5
	 * @param \WP_Admin_Bar $bar Admin bar.
	 * @return void
	 */
	public function remove_popup_account_menu( $bar ) {
		$bar->remove_node( 'my-account' );
	}

	/**
	 * Tells the editor the page in its popup is ready to show, once the DOM is
	 * built. The popup's `load` event is not enough: it waits for every image
	 * and font, and a cross-site one can hold it back for good.
	 *
	 * @since 2.14.5
	 * @return void
	 */
	public function print_popup_ready_script() {
		wp_print_inline_script_tag(
			"(function(){function r(){window.parent.postMessage({type:'srfm-popup-ready'},window.location.origin);}if('loading'===document.readyState){document.addEventListener('DOMContentLoaded',r);}else{r();}})();",
			[ 'id' => 'srfm-popup-ready' ]
		);
	}

	/**
	 * Admin screens in the popup: just the screen, no menu, bar or notices.
	 *
	 * @since 2.14.5
	 * @return void
	 */
	public function print_popup_admin_styles() {
		echo '<style id="srfm-popup-view">#wpadminbar,#adminmenumain,#adminmenuback,#wpfooter,.notice,.update-nag,.updated,.error{display:none!important}html.wp-toolbar{padding-top:0!important}#wpcontent,#wpbody{margin-left:0!important;padding-left:0!important}</style>';
	}

	/**
	 * The form in the popup tells the editor once a submission succeeds:
	 * before a redirect confirmation can take the page away, so the test is
	 * seen even with Entries off.
	 *
	 * @since 2.14.5
	 * @return void
	 */
	public function print_popup_form_script() {
		wp_print_inline_script_tag(
			"document.addEventListener('srfm_form_submission_success',function(){window.parent.postMessage({type:'srfm-test-submitted'},window.location.origin);});",
			[ 'id' => 'srfm-popup-form' ]
		);
	}

	/**
	 * Remember the first entry sent by a site admin (a test) and the first one
	 * sent by anyone else (a real entry).
	 *
	 * The submit request carries no REST nonce, so the logged-in cookie is read
	 * directly. It only labels the entry; it never grants anything.
	 *
	 * @param int $entry_id Entry ID, 0 when entries are not stored.
	 * @param int $form_id  Form ID.
	 * @since 2.14.5
	 * @return void
	 */
	public function record_entry( $entry_id, $form_id ) {
		unset( $entry_id );
		$user_id = wp_validate_auth_cookie( '', 'logged_in' );
		$is_test = $user_id && user_can( $user_id, 'manage_options' );
		$key     = $is_test ? 'test_entry_at' : 'real_entry_at';

		// A payment form with no connected payment method (Stripe, or PayPal
		// with Premium) saves the entry but takes no money, so it is not the
		// form working yet: no "first real entry" for it.
		if ( ! $is_test && $this->form_has_payment( absint( $form_id ) ) && ! $this->can_take_payments( absint( $form_id ) ) ) {
			return;
		}

		$saved = $this->get_saved();

		if ( ! empty( $saved[ $key ] ) ) {
			return;
		}

		$saved[ $key ] = time();
		if ( ! $is_test ) {
			$saved['real_entry_form'] = absint( $form_id );
		}
		Helper::update_srfm_option( self::OPTION_KEY, $saved );
	}

	/**
	 * Add the list's REST routes to the SureForms registry.
	 *
	 * @param array<string,array<string,mixed>> $endpoints Existing routes.
	 * @since 2.14.5
	 * @return array<string,array<string,mixed>>
	 */
	public function register_routes( $endpoints ) {
		$endpoints = is_array( $endpoints ) ? $endpoints : [];

		$endpoints['get-started/editor']         = [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_editor_data' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
		];
		$endpoints['get-started/test-recipient'] = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_test_recipient' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'form_id' => [
					'required' => true,
					'type'     => 'integer',
				],
				// Needed unless `clear` is set.
				'email'   => [
					'type'   => 'string',
					'format' => 'email',
				],
				// Drop this form's test recipient (the test popup closed).
				'clear'   => [
					'type'    => 'boolean',
					'default' => false,
				],
			],
		];
		$endpoints['get-started/state']         = [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_state' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
		];
		$endpoints['get-started/hide']          = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_hide' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
		];
		$endpoints['get-started/minimize']      = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_minimize' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'minimized' => [
					'required' => true,
					'type'     => 'boolean',
				],
			],
		];
		$endpoints['get-started/show']          = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_show' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
		];
		$endpoints['get-started/ready-dismiss'] = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_ready_dismiss' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
		];
		$endpoints['get-started/confirm']       = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_confirm' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'item'    => [
					'required' => true,
					'type'     => 'string',
					'enum'     => self::CONFIRMABLE_ITEMS,
				],
				// The form whose test notification arrived, for `mail`.
				'form_id' => [
					'type'              => 'integer',
					'sanitize_callback' => 'absint',
				],
			],
		];
		$endpoints['get-started/mood']           = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_mood' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'mood'    => [
					'required' => true,
					'type'     => 'string',
					'enum'     => self::MOODS,
				],
				'form_id' => [
					'required' => true,
					'type'     => 'integer',
				],
			],
		];
		$endpoints['get-started/praise']         = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_praise' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'praise'  => [
					'required' => true,
					'type'     => 'string',
					'enum'     => self::PRAISE_ACTIONS,
				],
				'form_id' => [
					'required' => true,
					'type'     => 'integer',
				],
			],
		];
		$endpoints['get-started/entry-feedback'] = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_entry_feedback' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'answer' => [
					'required' => true,
					'type'     => 'string',
					'enum'     => self::ENTRY_ANSWERS,
				],
			],
		];

		$endpoints['get-started/share']        = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_share' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'share'   => [
					'required' => true,
					'type'     => 'string',
					'enum'     => self::SHARE_ACTIONS,
				],
				'surface' => [
					'required' => true,
					'type'     => 'string',
					'enum'     => self::SHARE_SURFACES,
				],
			],
		];
		$endpoints['get-started/instant-form'] = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_instant_form' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'form_id' => [
					'required' => true,
					'type'     => 'integer',
				],
				'enabled' => [
					'required' => true,
					'type'     => 'boolean',
				],
				'surface' => [
					'type'    => 'string',
					'enum'    => self::SHARE_SURFACES,
					'default' => 'dashboard',
				],
			],
		];
		$endpoints['get-started/pages']        = [
			'methods'             => 'GET',
			'callback'            => [ $this, 'rest_pages' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'form_id' => [
					'required' => true,
					'type'     => 'integer',
				],
				'search'  => [
					'type'    => 'string',
					'default' => '',
				],
			],
		];
		$endpoints['get-started/add-to-page']  = [
			'methods'             => 'POST',
			'callback'            => [ $this, 'rest_add_to_page' ],
			'permission_callback' => [ Helper::class, 'get_items_permissions_check' ],
			'args'                => [
				'form_id' => [
					'required' => true,
					'type'     => 'integer',
				],
				// An existing page, or 0 for a new one called `title`.
				'page_id' => [
					'type'    => 'integer',
					'default' => 0,
				],
				'title'   => [
					'type'    => 'string',
					'default' => '',
				],
				'surface' => [
					'type'    => 'string',
					'enum'    => self::SHARE_SURFACES,
					'default' => 'editor',
				],
			],
		];

		return $endpoints;
	}

	/**
	 * Whether the owner kept the Get started list on the dashboard. While its
	 * email step is open, that step is where email delivery gets set up.
	 * Sites that had forms before the list arrived never get it.
	 *
	 * @since 2.14.5
	 * @return bool
	 */
	public function is_list_kept() {
		$saved = $this->get_saved();
		return empty( $saved['hidden'] ) && empty( $saved['existing_site'] );
	}

	/**
	 * REST: hide the list for good.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_hide( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$saved           = $this->get_saved();
		$saved['hidden'] = true;
		Helper::update_srfm_option( self::OPTION_KEY, $saved );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * REST: send the next test's notification to another address, for this
	 * test only. The form's own settings stay as they are. With `clear`, drop
	 * that address again.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_test_recipient( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$form_id = Helper::get_integer_value( $request->get_param( 'form_id' ) );
		if ( rest_sanitize_boolean( $request->get_param( 'clear' ) ) ) {
			$this->clear_test_recipient( $form_id );
			return new WP_REST_Response( [ 'success' => true ], 200 );
		}

		$email = sanitize_email( Helper::get_string_value( $request->get_param( 'email' ) ) );
		if ( $form_id <= 0 || ! is_email( $email ) || SRFM_FORMS_POST_TYPE !== get_post_type( $form_id ) ) {
			return new WP_Error( 'srfm_invalid_test_recipient', __( 'Enter a valid email address.', 'sureforms' ), [ 'status' => 400 ] );
		}

		$token = strtolower( wp_generate_password( 24, false ) );
		set_transient(
			self::TEST_RECIPIENT_PREFIX . $token,
			[
				'form_id' => $form_id,
				'email'   => $email,
			],
			self::TEST_RECIPIENT_TTL
		);

		return new WP_REST_Response( [ 'token' => $token ], 200 );
	}

	/**
	 * A test from the editor's popup with its own recipient: the owner's
	 * notifications go there instead, for that form only. The visitor's copy
	 * (sent to a {form:…} address) is left alone.
	 *
	 * @param array<string,mixed> $parsed          Email about to be sent: to, subject, message, headers.
	 * @param array<mixed>        $submission_data Submission data.
	 * @param array<string,mixed> $item            The notification's settings.
	 * @param array<mixed>        $form_data       The submitted form's data.
	 * @since 2.14.5
	 * @return array<string,mixed>
	 */
	public function use_test_recipient( $parsed, $submission_data, $item, $form_data ) {
		unset( $submission_data );
		$token = isset( $_COOKIE[ self::TEST_RECIPIENT_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::TEST_RECIPIENT_COOKIE ] ) ) : '';
		if ( '' === $token || ! is_array( $parsed ) ) {
			return $parsed;
		}

		$test = get_transient( self::TEST_RECIPIENT_PREFIX . $token );
		if ( ! is_array( $test ) || empty( $test['email'] ) ) {
			return $parsed;
		}

		$form_id = Helper::get_integer_value( is_array( $form_data ) ? ( $form_data['form-id'] ?? 0 ) : 0 );
		$to      = Helper::get_string_value( is_array( $item ) ? ( $item['email_to'] ?? '' ) : '' );
		if ( Helper::get_integer_value( $test['form_id'] ?? 0 ) !== $form_id || false !== strpos( $to, '{form:' ) ) {
			return $parsed;
		}

		$parsed['to'] = Helper::get_string_value( $test['email'] );
		// Only the test address: the form's CC and BCC recipients are real
		// people too.
		if ( isset( $parsed['headers'] ) && is_string( $parsed['headers'] ) ) {
			$parsed['headers'] = Helper::get_string_value( preg_replace( '/^(?:Cc|Bcc):[^\r\n]*(?:\r\n|\n)?/mi', '', $parsed['headers'] ) );
		}
		return $parsed;
	}

	/**
	 * Once a test's notifications are sent, its recipient is done with: later
	 * submissions from this browser go to the form's own recipients again.
	 * Runs on srfm_form_submit, after the emails; srfm_submission_accepted
	 * (record_entry) fires before them, too early to drop it.
	 *
	 * @param array<string,mixed> $response The submission's result.
	 * @since 2.14.5
	 * @return void
	 */
	public function clear_used_test_recipient( $response ) {
		$form_id = Helper::get_integer_value( is_array( $response ) ? ( $response['form_id'] ?? 0 ) : 0 );
		if ( $form_id > 0 ) {
			$this->clear_test_recipient( $form_id );
		}
	}

	/**
	 * REST: the list as the dashboard shows it, read again when the owner
	 * comes back from a step opened in another tab.
	 *
	 * @since 2.14.5
	 * @return WP_REST_Response
	 */
	public function rest_state() {
		return new WP_REST_Response( $this->get_state(), 200 );
	}

	/**
	 * REST: fold the list to one line, or open it again. Kept per site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_minimize( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$saved = $this->get_saved();
		if ( rest_sanitize_boolean( $request->get_param( 'minimized' ) ) ) {
			$saved['minimized'] = true;
		} else {
			unset( $saved['minimized'] );
		}
		Helper::update_srfm_option( self::OPTION_KEY, $saved );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * REST: bring a hidden list back. Lists are minimized now rather than
	 * hidden; this is for those hidden before.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_show( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$saved = $this->get_saved();
		unset( $saved['hidden'] );
		Helper::update_srfm_option( self::OPTION_KEY, $saved );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * REST: the owner closed the "You're all set" banner. Kept per site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_ready_dismiss( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$saved                       = $this->get_saved();
		$saved['ready_dismissed_at'] = time();
		Helper::update_srfm_option( self::OPTION_KEY, $saved );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * REST: the owner says an item they can only check by hand is done.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_confirm( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$item  = Helper::get_string_value( $request->get_param( 'item' ) );
		$saved = $this->get_saved();

		$saved[ $item . '_confirmed_at' ] = time();

		// The notification check is also kept per form: one form's test does
		// not vouch for another form's recipients, and a form checked once
		// is not asked again.
		$form_id = absint( $request->get_param( 'form_id' ) );
		if ( 'mail' === $item && $form_id && SRFM_FORMS_POST_TYPE === get_post_type( $form_id ) && current_user_can( 'edit_post', $form_id ) ) {
			$this->update_form_data( $form_id, [ 'mail_confirmed' => time() ] );
		}

		Helper::update_srfm_option( self::OPTION_KEY, $saved );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * The editor panel's data, read again after a popup closes (the AI
	 * sign-in window can lose its link back to the editor on the way).
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response
	 */
	public function rest_editor_data( $request ) {
		// With a form, its own state too: the page it is on may have changed.
		$form_id = absint( $request->get_param( 'form_id' ) );
		return new WP_REST_Response( $this->get_editor_data( $form_id && current_user_can( 'edit_post', $form_id ) ? $form_id : 0 ), 200 );
	}

	/**
	 * REST: answer to "How was building this form?". Asked once per form, so
	 * each new form gets its own answer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_mood( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$mood    = Helper::get_string_value( $request->get_param( 'mood' ) );
		$form_id = absint( $request->get_param( 'form_id' ) );
		$denied  = $this->check_form( $form_id );
		if ( $denied ) {
			return $denied;
		}

		$answer = $this->get_form_mood( $form_id );

		if ( ! empty( $answer['mood'] ) ) {
			return new WP_REST_Response( [ 'success' => true ], 200 );
		}

		$answer['mood'] = $mood;
		$this->save_form_mood( $form_id, $answer );

		$created_via = Helper::get_string_value( get_post_meta( $form_id, '_srfm_created_via', true ) );

		// The site's first answer, as before.
		Analytics::events()->track(
			'publish_mood',
			$mood,
			[
				'created_via' => $created_via,
				'goal'        => $this->get_goal(),
			]
		);
		$this->track_mood_totals( $mood, $created_via );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * REST: the owner opened the review page or the Premium page from the
	 * popup that thanks an "Easy" answer. Each counts once per form.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_praise( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$action  = Helper::get_string_value( $request->get_param( 'praise' ) );
		$form_id = absint( $request->get_param( 'form_id' ) );
		$denied  = $this->check_form( $form_id );
		if ( $denied ) {
			return $denied;
		}

		$answer = $this->get_form_mood( $form_id );
		$done   = Helper::get_array_value( $answer['praise'] ?? [] );
		if ( ! in_array( $action, self::PRAISE_ACTIONS, true ) || 'easy' !== ( $answer['mood'] ?? '' ) || ! empty( $done[ $action ] ) ) {
			return new WP_REST_Response( [ 'success' => true ], 200 );
		}

		$done[ $action ]  = true;
		$answer['praise'] = $done;
		$this->save_form_mood( $form_id, $answer );

		$counts            = $this->count_moods( 'praise' );
		$counts[ $action ] = absint( $counts[ $action ] ?? 0 ) + 1;
		Helper::update_srfm_option( 'publish_praise_counts', $counts );

		// $force = true: the latest totals replace any queued copy.
		Analytics::events()->track(
			'publish_praise',
			(string) array_sum( $counts ),
			array_merge(
				array_map( 'strval', $counts ),
				[ 'has_pro' => Helper::has_pro() ? 'yes' : 'no' ]
			),
			true
		);

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * Drop a deleted form's answers, so the option only holds live forms.
	 *
	 * @param int $post_id Deleted post ID.
	 * @since 2.14.5
	 * @return void
	 */
	public function forget_form( $post_id ) {
		$forms = get_option( self::FORMS_OPTION, [] );
		if ( ! is_array( $forms ) || ! isset( $forms[ $post_id ] ) ) {
			return;
		}
		unset( $forms[ $post_id ] );
		update_option( self::FORMS_OPTION, $forms, false );
	}

	/**
	 * REST: answer to "Is this form working for you?". Asked once per site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_entry_feedback( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$answer = Helper::get_string_value( $request->get_param( 'answer' ) );
		$saved  = $this->get_saved();

		if ( ! empty( $saved['entry_feedback'] ) ) {
			return new WP_REST_Response( [ 'success' => true ], 200 );
		}

		$saved['entry_feedback'] = $answer;
		Helper::update_srfm_option( self::OPTION_KEY, $saved );

		Analytics::events()->track( 'first_entry_feedback', $answer, [ 'goal' => $this->get_goal() ] );

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * Everything the dashboard needs to draw the list and the feedback card.
	 *
	 * @since 2.14.5
	 * @return array<string,mixed>
	 */
	public function get_state() {
		$saved     = $this->get_saved();
		$first     = $this->get_first_form();
		$published = $this->get_first_form( 'publish' );
		// Forms brought in from another plugin, used when none was built here.
		$imported    = $first ? [] : $this->get_imported_forms();
		$import_mode = ! empty( $imported );
		if ( $import_mode ) {
			$published = $this->first_imported( $imported, 'publish' );
		}
		$mail      = Email_Delivery_Status::get_status();
		$mail_ok   = in_array( $mail['state'] ?? '', self::MAIL_OK_STATES, true );
		$test_done = ! empty( $saved['test_entry_at'] );
		$real_done = ! empty( $saved['real_entry_at'] );
		$ai_done   = AI_Helper::has_working_connection();

		// Shown on the done rows: "<title> created".
		$first_title = $first ? Helper::plain_title( $first ) : '';

		// The list never shows while hidden or on a site that had forms before
		// it, so the import steps' page scan is skipped then.
		$listed = empty( $saved['hidden'] ) && empty( $saved['existing_site'] );
		$items  = $import_mode ? $this->get_import_items( $imported, $published, $saved, $listed ) : [
			[
				'id'    => 'build',
				'done'  => (bool) $first,
				'url'   => admin_url( 'admin.php?page=sureforms_menu&srfm-activation-redirect=1#/onboarding/goal' ),
				'title' => $first_title,
			],
			[
				'id'    => 'publish',
				'done'  => (bool) $published,
				'url'   => $first ? get_edit_post_link( $first, 'raw' ) : '',
				'title' => $first_title,
			],
		];

		$items = array_merge(
			$items,
			[
				[
					'id'   => 'test',
					'done' => $test_done,
					'url'  => $published ? get_permalink( $published ) : '',
				],
				[
					'id'      => 'mail',
					'done'    => $mail_ok,
					'url'     => $this->get_mail_url( $mail ),
					'failed'  => 'attention' === ( $mail['state'] ?? '' ),
					// SureMail can be installed and set up from the list itself.
					'install' => in_array( Helper::get_array_value( $mail['action'] ?? [] )['type'] ?? '', [ 'install_activate', 'activate' ], true ),
				],
			]
		);

		// Visitors can reach the form: it is on a published page, or its own
		// Instant Form page is on. An imported form's swap step covers this.
		if ( ! $import_mode ) {
			$placement = $published ? Form_Placement::find( $published ) : null;
			$items[]   = [
				'id'         => 'site',
				'done'       => $published && ( $placement || self::is_instant_form( $published ) ),
				'url'        => $published ? get_permalink( $published ) : '',
				'form_id'    => $published,
				'title'      => $published ? Helper::plain_title( $published ) : '',
				'instant'    => $published && self::is_instant_form( $published ),
				'placed_on'  => $placement ? $placement['title'] : '',
				// The page's link, for sharing it once the form is on it.
				'placed_url' => $placement ? $placement['url'] : '',
			];
		}

		// Only when a caching plugin is active: a cached page serves an old
		// security token and submissions fail, so the form pages need excluding.
		$caching_plugin = Helper::get_active_caching_plugin();
		if ( '' !== $caching_plugin ) {
			$items[] = [
				'id'      => 'cache',
				'done'    => ! empty( $saved['cache_confirmed_at'] ),
				'url'     => Helper::get_caching_plugin_doc_url( 'get_started' ),
				'plugin'  => $caching_plugin,
				'confirm' => true,
			];
		}

		// Only when the owner is building a payment form: it can't take money
		// until a payment method is connected.
		if ( $this->wants_payments( $first ) ) {
			$items[] = [
				'id'   => 'stripe',
				'done' => $this->can_take_payments( $first ),
				'url'  => Stripe_Helper::get_stripe_settings_url(),
			];
		}

		$items = array_merge(
			$items,
			[
				[
					'id'      => 'entry',
					'done'    => $real_done,
					'url'     => $published ? get_permalink( $published ) : '',
					// What the dashboard needs to share the form: its link only
					// works for visitors while Instant Form is on.
					'form_id' => $published ? $published : 0,
					'title'   => $published ? Helper::plain_title( $published ) : '',
					'instant' => $published && self::is_instant_form( $published ),
				],
				[
					'id'       => 'ai',
					'done'     => $ai_done,
					'url'      => admin_url( 'admin.php?page=add-new-form&view=ai' ),
					'optional' => true,
				],
			]
		);

		// The test is never required: it keeps its place but does not hold
		// the list open (the dashboard and editor count the same way).
		$required_open = array_filter(
			$items,
			static function ( $item ) {
				return empty( $item['optional'] ) && 'test' !== $item['id'] && ! $item['done'];
			}
		);

		// Sites that had forms before this list existed don't get it: its
		// counts only see forms and entries made from this version on.
		$show = empty( $saved['hidden'] ) && empty( $saved['existing_site'] ) && ! empty( $required_open );

		return [
			'show'            => $show,
			// Folded to one line by the owner.
			'minimized'       => ! empty( $saved['minimized'] ),
			// Hidden (before lists could be minimized) with work left: Quick
			// Access offers to bring it back.
			'can_restore'     => ! empty( $saved['hidden'] ) && empty( $saved['existing_site'] ) && ! empty( $required_open ),
			'items'           => $items,
			'goal'            => $this->get_goal(),
			// The question waits for a real entry and goes once answered.
			'ask_feedback'    => $real_done && empty( $saved['entry_feedback'] ),
			'feedback'        => Helper::get_string_value( $saved['entry_feedback'] ?? '' ),
			'feedback_form'   => $real_done ? Helper::plain_title( Helper::get_integer_value( $saved['real_entry_form'] ?? 0 ) ) : '',
			// The owner closed the "You're all set" banner.
			'ready_dismissed' => ! empty( $saved['ready_dismissed_at'] ),
			// Forms already in another plugin that the migrator can bring over.
			// Only read when the list shows: the dashboard leaves it out otherwise.
			'import'          => $import_mode || ! $show ? null : $this->get_import_offer( $first ),
		];
	}

	/**
	 * What the editor's after-publish panel needs.
	 *
	 * The editor prints it on every load, before anything is published, so
	 * that copy leaves out the parts that cost queries (email delivery status,
	 * the page the form is on): the panel reads them from the
	 * get-started/editor route when it opens.
	 *
	 * @param int  $form_id The form being edited, 0 when not known.
	 * @param bool $full    False for the page-load copy without the queried parts.
	 * @since 2.14.5
	 * @return array<string,mixed>
	 */
	public function get_editor_data( $form_id = 0, $full = true ) {
		$saved = $this->get_saved();
		$lead  = Helper::get_array_value( Helper::get_srfm_option( 'onboarding_user_details', [] ) );
		$user  = wp_get_current_user();

		$queried = [];
		if ( $full ) {
			$mail     = Email_Delivery_Status::get_status();
			$embedded = $form_id ? Form_Placement::find( Helper::get_integer_value( $form_id ) ) : null;
			$queried  = [
				// Email delivery and AI moved here from the setup screens.
				'mail_ok'     => in_array( $mail['state'] ?? '', self::MAIL_OK_STATES, true ),
				'mail_failed' => 'attention' === ( $mail['state'] ?? '' ),
				'mail_url'    => $this->get_mail_url( $mail ),
				// The first published page or post the form is on, for its status line.
				'embedded_on' => $embedded,
				// A page made for the form but not published yet ("Publish it").
				'draft_page'  => $form_id && ! $embedded ? Form_Placement::find_draft( Helper::get_integer_value( $form_id ) ) : null,
				// A payment form takes no money until Stripe is connected.
				'stripe'      => $this->form_has_payment( Helper::get_integer_value( $form_id ) ) ? [
					'connected' => $this->can_take_payments( Helper::get_integer_value( $form_id ) ),
					'url'       => Stripe_Helper::get_stripe_settings_url(),
				] : null,
			];
		}

		return $queried + [
			'mail_setup'          => self::email_setup_url(),
			'ai_connected'        => AI_Helper::has_working_connection(),
			// Connecting adds 10 AI generations on the free plan.
			'ai_bonus'            => ! Helper::has_pro(),
			'dashboard_url'       => admin_url( 'admin.php?page=sureforms_menu' ),
			// Empty while Entries is off: responses are not stored and the page is gone.
			'entries_url'         => Features::is_enabled( 'entries' ) ? admin_url( 'admin.php?page=sureforms_entries' ) : '',
			// {admin_email} in a notification's recipients, shown as the address.
			'admin_email'         => Helper::get_string_value( get_option( 'admin_email' ) ),
			// The owner said the test's notification email arrived: on any
			// form, and on this one.
			'mail_confirmed'      => ! empty( $saved['mail_confirmed_at'] ),
			'mail_confirmed_form' => $form_id && ! empty( $this->get_form_data( Helper::get_integer_value( $form_id ) )['mail_confirmed'] ),
			// Asked once per form.
			'ask_mood'            => $form_id && empty( $this->get_form_mood( Helper::get_integer_value( $form_id ) )['mood'] ),
			// For the popup after an "Easy" answer. Premium is offered only
			// while it is not installed, active or not.
			'review_url'          => 'https://wordpress.org/support/plugin/sureforms/reviews/?rate=5#new-post',
			'has_pro'             => Helper::has_pro() || file_exists( WP_PLUGIN_DIR . '/sureforms-pro/sureforms-pro.php' ),
			'pricing_url'         => esc_url_raw( html_entity_decode( Helper::get_sureforms_website_url( 'pricing', [ 'utm_medium' => 'publish-praise' ] ), ENT_QUOTES ) ),
			// Asked once; a lead stored by the old setup counts too.
			'ask_tips'            => empty( $lead['lead'] ) && empty( $lead['email'] ),
			'lead'                => [
				'first_name' => $user->first_name,
				'email'      => $user->user_email,
			],
			// Tips go to SureForms, so its policy applies, not the site's.
			'privacy_url'         => Helper::get_sureforms_website_url( 'privacy-policy/' ),
		];
	}

	/**
	 * The setup's email step on its own: install SureMail, then a free
	 * SureContact account in one click (dashboard route #/email-setup).
	 *
	 * @since 2.14.5
	 * @return string
	 */
	public static function email_setup_url() {
		return admin_url( 'admin.php?page=sureforms_menu#/email-setup' );
	}

	/**
	 * Drop the cached pages that still embed an imported form's original: a
	 * saved post may have swapped it.
	 *
	 * @since 2.14.5
	 * @return void
	 */
	public static function forget_swap_pages() {
		delete_transient( self::SWAP_PAGES_TRANSIENT );
	}

	/**
	 * Note, once, whether the site already had forms when this list arrived:
	 * the list is for new owners, and its counts only see forms and entries
	 * made from this version on. Called when the plugin's version changes;
	 * on a fresh install there are no forms yet, so the list shows.
	 *
	 * @since 2.14.5
	 * @return void
	 */
	public static function note_existing_site() {
		$saved = Helper::get_array_value( Helper::get_srfm_option( self::OPTION_KEY, [] ) );
		if ( isset( $saved['existing_site'] ) ) {
			return;
		}

		$saved['existing_site'] = ! empty(
			get_posts(
				[
					'post_type'      => SRFM_FORMS_POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				]
			)
		);
		Helper::update_srfm_option( self::OPTION_KEY, $saved );
	}

	/**
	 * REST: the owner shared a form one of the ways the browser sees: copied
	 * its link or shortcode, opened the live form, or switched Instant Form
	 * from the editor (which saves it there).
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_share( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		Analytics::track_share_action(
			Helper::get_string_value( $request->get_param( 'share' ) ),
			Helper::get_string_value( $request->get_param( 'surface' ) )
		);

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	/**
	 * REST: switch a form's Instant Form page on or off from the dashboard.
	 * The editor saves the form itself instead, so its own state stays right.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_instant_form( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$form_id = absint( $request->get_param( 'form_id' ) );
		$enabled = (bool) $request->get_param( 'enabled' );
		$denied  = $this->check_form( $form_id );
		if ( $denied ) {
			return $denied;
		}

		$settings                        = Helper::get_array_value( get_post_meta( $form_id, '_srfm_instant_form_settings', true ) );
		$settings['enable_instant_form'] = $enabled;
		update_post_meta( $form_id, '_srfm_instant_form_settings', $settings );

		Analytics::track_share_action( $enabled ? 'instant_on' : 'instant_off', Helper::get_string_value( $request->get_param( 'surface' ) ) );

		return new WP_REST_Response(
			[
				'success' => true,
				'enabled' => $enabled,
				'url'     => Helper::get_string_value( get_permalink( $form_id ) ),
			],
			200
		);
	}

	/**
	 * REST: pages to add a form to, newest first, with how each is built and
	 * whether it already shows the form.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_pages( $request ) {
		$form_id = absint( $request->get_param( 'form_id' ) );
		$denied  = $this->check_form( $form_id );
		if ( $denied ) {
			return $denied;
		}

		$query = new \WP_Query(
			[
				'post_type'      => 'page',
				'post_status'    => [ 'publish', 'draft', 'pending', 'private', 'future' ],
				's'              => sanitize_text_field( Helper::get_string_value( $request->get_param( 'search' ) ) ),
				'posts_per_page' => 20,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			]
		);

		$pages = [];
		foreach ( $query->posts as $page ) {
			if ( ! $page instanceof \WP_Post || ! current_user_can( 'edit_post', $page->ID ) ) {
				continue;
			}
			$pages[] = [
				'id'       => $page->ID,
				'title'    => Helper::plain_title( $page ),
				'status'   => $page->post_status,
				'builder'  => Form_Placement::page_builder( $page->ID ),
				'has_form' => Form_Placement::page_has_form( $page->ID, $form_id ),
			];
		}

		return new WP_REST_Response( $pages, 200 );
	}

	/**
	 * REST: put a form on a page. A new page is made as a draft with the form
	 * in it; an existing page is only opened with the form added in the editor
	 * (ADD_FORM_PARAM), so nothing changes on a live page until the owner
	 * updates it. Either way the page opens in the block editor.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_add_to_page( $request ) {
		$denied = $this->verify_nonce( $request );
		if ( $denied ) {
			return $denied;
		}

		$form_id = absint( $request->get_param( 'form_id' ) );
		$page_id = absint( $request->get_param( 'page_id' ) );
		$surface = Helper::get_string_value( $request->get_param( 'surface' ) );
		$denied  = $this->check_form( $form_id );
		if ( $denied ) {
			return $denied;
		}

		if ( $page_id ) {
			$page = get_post( $page_id );
			if ( ! $page || 'page' !== $page->post_type || 'trash' === $page->post_status || ! current_user_can( 'edit_post', $page_id ) ) {
				return new WP_Error( 'srfm_invalid_page', __( 'That page could not be opened.', 'sureforms' ), [ 'status' => 404 ] );
			}

			Analytics::track_share_action( 'page_existing', $surface );

			// A page builder keeps its own layout: there the owner adds the form with
			// its SureForms widget. The block editor adds it itself.
			$builder = Form_Placement::page_builder( $page_id );

			return new WP_REST_Response(
				[
					'success'  => true,
					'page_id'  => $page_id,
					'builder'  => $builder,
					'edit_url' => '' === $builder ? add_query_arg( self::ADD_FORM_PARAM, $form_id, Form_Placement::edit_url( $page_id ) ) : Form_Placement::edit_url( $page_id ),
				],
				200
			);
		}

		if ( ! current_user_can( 'edit_pages' ) ) {
			return new WP_Error( 'srfm_cannot_create_page', __( 'You cannot create pages on this site.', 'sureforms' ), [ 'status' => 403 ] );
		}

		$title   = sanitize_text_field( Helper::get_string_value( $request->get_param( 'title' ) ) );
		$page_id = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => '' !== $title ? $title : Helper::get_string_value( get_post_field( 'post_title', $form_id, 'raw' ) ),
				'post_content' => self::form_block( $form_id ),
			],
			true
		);
		if ( is_wp_error( $page_id ) ) {
			return new WP_Error( 'srfm_page_not_created', __( 'The page could not be created. Please try again.', 'sureforms' ), [ 'status' => 500 ] );
		}

		Analytics::track_share_action( 'page_new', $surface );

		return new WP_REST_Response(
			[
				'success'  => true,
				'page_id'  => $page_id,
				'edit_url' => Helper::get_string_value( get_edit_post_link( $page_id, 'raw' ) ),
			],
			200
		);
	}

	/**
	 * The block that shows a form on a page.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return string Block markup.
	 */
	public static function form_block( $form_id ) {
		return '<!-- wp:srfm/form ' . wp_json_encode( [ 'id' => absint( $form_id ) ] ) . ' /-->';
	}

	/**
	 * Whether a form's own page (its link) is open to visitors. When it is
	 * off, visitors who open the link are sent to the home page.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return bool
	 */
	public static function is_instant_form( $form_id ) {
		$settings = Helper::get_array_value( get_post_meta( absint( $form_id ), '_srfm_instant_form_settings', true ) );
		return ! empty( $settings['enable_instant_form'] );
	}

	/**
	 * Drop the test recipient this browser carries for a form: its transient
	 * and its cookie. One set for another form is left alone.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return void
	 */
	private function clear_test_recipient( $form_id ) {
		$token = isset( $_COOKIE[ self::TEST_RECIPIENT_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::TEST_RECIPIENT_COOKIE ] ) ) : '';
		if ( '' === $token ) {
			return;
		}

		$test = get_transient( self::TEST_RECIPIENT_PREFIX . $token );
		if ( is_array( $test ) && Helper::get_integer_value( $test['form_id'] ?? 0 ) !== $form_id ) {
			return;
		}

		// Gone or expired: the cookie is dropped all the same.
		delete_transient( self::TEST_RECIPIENT_PREFIX . $token );
		unset( $_COOKIE[ self::TEST_RECIPIENT_COOKIE ] );
		if ( ! headers_sent() ) {
			setcookie( self::TEST_RECIPIENT_COOKIE, '', time() - HOUR_IN_SECONDS, defined( 'COOKIEPATH' ) ? constant( 'COOKIEPATH' ) : '/', defined( 'COOKIE_DOMAIN' ) ? constant( 'COOKIE_DOMAIN' ) : '', is_ssl(), true );
		}
	}

	/**
	 * One form's answer to "How was building this form?".
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return array<string,mixed> mood and praise, each when given.
	 */
	private function get_form_mood( $form_id ) {
		return Helper::get_array_value( $this->get_form_data( $form_id )['mood'] ?? [] );
	}

	/**
	 * Save one form's answer. Kept by form ID in FORMS_OPTION, not in the
	 * form's meta, so a duplicated form is asked again.
	 *
	 * @param int                 $form_id Form ID.
	 * @param array<string,mixed> $answer  The answer.
	 * @since 2.14.5
	 * @return void
	 */
	private function save_form_mood( $form_id, $answer ) {
		$this->update_form_data( $form_id, [ 'mood' => $answer ] );
	}

	/**
	 * What is kept for one form (see FORMS_OPTION).
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return array<string,mixed>
	 */
	private function get_form_data( $form_id ) {
		$forms = get_option( self::FORMS_OPTION, [] );
		return is_array( $forms ) ? Helper::get_array_value( $forms[ $form_id ] ?? [] ) : [];
	}

	/**
	 * Merge values into what is kept for one form. Read fresh just before the
	 * write, so another form's answer saved meanwhile is kept.
	 *
	 * @param int                 $form_id Form ID.
	 * @param array<string,mixed> $values  Values to set.
	 * @since 2.14.5
	 * @return void
	 */
	private function update_form_data( $form_id, $values ) {
		wp_cache_delete( self::FORMS_OPTION, 'options' );
		$forms = get_option( self::FORMS_OPTION, [] );
		$forms = is_array( $forms ) ? $forms : [];

		$forms[ $form_id ] = array_merge( Helper::get_array_value( $forms[ $form_id ] ?? [] ), $values );

		// autoload = false: read only by the editor panel and these routes.
		update_option( self::FORMS_OPTION, $forms, false );
	}

	/**
	 * Saved totals: answers per mood, or praise clicks.
	 *
	 * @param string $which mood or praise.
	 * @since 2.14.5
	 * @return array<string,int>
	 */
	private function count_moods( $which ) {
		$counts = Helper::get_srfm_option( 'praise' === $which ? 'publish_praise_counts' : 'publish_mood_counts', [] );
		return is_array( $counts ) ? array_map( 'absint', $counts ) : [];
	}

	/**
	 * Add one answer to the site's totals and send them. The one-time
	 * publish_mood event only holds the first answer.
	 *
	 * @param string $key         easy, okay or hard.
	 * @param string $created_via How the form was started.
	 * @since 2.14.5
	 * @return void
	 */
	private function track_mood_totals( $key, $created_via ) {
		$counts         = $this->count_moods( 'mood' );
		$counts[ $key ] = absint( $counts[ $key ] ?? 0 ) + 1;
		if ( '' !== $created_via ) {
			$counts[ $key . '_' . $created_via ] = absint( $counts[ $key . '_' . $created_via ] ?? 0 ) + 1;
		}
		Helper::update_srfm_option( 'publish_mood_counts', $counts );

		$answers = 0;
		foreach ( self::MOODS as $mood ) {
			$answers += $counts[ $mood ] ?? 0;
		}

		// $force = true: the latest totals replace any queued copy.
		Analytics::events()->track( 'publish_moods', (string) $answers, array_map( 'strval', $counts ), true );
	}

	/**
	 * Where to fix or check email delivery: the setup's email screen when
	 * SureMail needs installing or connecting, else the status's own action,
	 * then its setup link, then the SureForms email settings.
	 *
	 * @param array<string,mixed> $mail Email delivery status.
	 * @since 2.14.5
	 * @return string
	 */
	private function get_mail_url( $mail ) {
		$action = Helper::get_array_value( $mail['action'] ?? [] );
		$links  = Helper::get_array_value( $mail['links'] ?? [] );

		// Install SureMail and connect a free SureContact account on the setup's
		// email screen, not SureMail's or SureForms' settings.
		if ( in_array( $action['type'] ?? '', self::EMAIL_SETUP_ACTIONS, true ) ) {
			return self::email_setup_url();
		}

		foreach ( [ $action['url'] ?? '', $links['setup'] ?? '' ] as $url ) {
			$url = Helper::get_string_value( $url );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return admin_url( 'admin.php?page=sureforms_form_settings&tab=general-settings&subpage=email-delivery' );
	}

	/**
	 * The list's saved state.
	 *
	 * @since 2.14.5
	 * @return array<string,mixed>
	 */
	private function get_saved() {
		$saved = Helper::get_srfm_option( self::OPTION_KEY, [] );
		return is_array( $saved ) ? $saved : [];
	}

	/**
	 * Forms brought in by the migrator that still exist, oldest first.
	 *
	 * @since 2.14.5
	 * @return array<int,array{id:int,status:string,source_key:string,source_id:string}>
	 */
	private function get_imported_forms() {
		$map   = get_option( 'srfm_imported_forms_map', [] );
		$forms = [];
		if ( ! is_array( $map ) ) {
			return $forms;
		}
		foreach ( $map as $srfm_id => $entry ) {
			$post = get_post( absint( $srfm_id ) );
			if ( ! is_array( $entry ) || ! $post || SRFM_FORMS_POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
				continue;
			}
			$forms[] = [
				'id'         => (int) $post->ID,
				'status'     => (string) $post->post_status,
				'source_key' => Helper::get_string_value( $entry['source_key'] ?? '' ),
				'source_id'  => is_scalar( $entry['source_id'] ?? '' ) ? (string) $entry['source_id'] : '',
			];
		}
		usort(
			$forms,
			static function ( $a, $b ) {
				return $a['id'] - $b['id'];
			}
		);
		return $forms;
	}

	/**
	 * The "Already collecting responses elsewhere?" offer: form plugins on the
	 * site that the migrator imports from, and its screen. Null when there are
	 * none, or forms were imported already.
	 *
	 * @param int $first The owner's first built form, 0 when there is none.
	 * @since 2.14.5
	 * @return array{from:array<int,string>,url:string}|null
	 */
	private function get_import_offer( $first ) {
		// The plugin probes first: they are cheap (Fluent: one table lookup,
		// when the plugin is inactive), and most sites have none of them.
		$from = [];
		foreach ( Migrator_Bootstrap::get_instance()->get_importers() as $importer ) {
			// exist() checks for the plugin only (Fluent: its table and one row).
			if ( $importer->exist() ) {
				$from[] = $importer->get_title();
			}
		}
		if ( empty( $from ) ) {
			return null;
		}

		// Forms were imported already. get_state() only reads the imported
		// forms when none was built here, so with a built form look for one.
		if ( $first && $this->has_live_imported_form() ) {
			return null;
		}

		return [
			'from' => $from,
			'url'  => admin_url( 'admin.php?page=sureforms_form_settings&tab=migration-settings' ),
		];
	}

	/**
	 * Whether any form the migrator brought in still exists. Stops at the
	 * first one found.
	 *
	 * @since 2.14.5
	 * @return bool
	 */
	private function has_live_imported_form() {
		$map = get_option( 'srfm_imported_forms_map', [] );
		if ( ! is_array( $map ) ) {
			return false;
		}
		foreach ( $map as $srfm_id => $entry ) {
			$post = get_post( absint( $srfm_id ) );
			if ( is_array( $entry ) && $post && SRFM_FORMS_POST_TYPE === $post->post_type && 'trash' !== $post->post_status ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A migrator source's plugin name.
	 *
	 * @param string $key Source key.
	 * @since 2.14.5
	 * @return string '' for an unknown source.
	 */
	private function get_importer_title( $key ) {
		$importer = Migrator_Bootstrap::get_instance()->get_importer( $key );
		return $importer ? $importer->get_title() : '';
	}

	/**
	 * The first imported form, optionally with a given status.
	 *
	 * @param array<int,array<string,mixed>> $imported Imported forms.
	 * @param string                         $status   Post status, or '' for any.
	 * @since 2.14.5
	 * @return int Form ID, 0 when none.
	 */
	private function first_imported( array $imported, $status = '' ) {
		foreach ( $imported as $form ) {
			if ( '' === $status || $status === $form['status'] ) {
				return Helper::get_integer_value( $form['id'] );
			}
		}
		return 0;
	}

	/**
	 * The list's first items when the forms came from another plugin: what was
	 * imported, publishing them, and swapping the old form out on live pages.
	 *
	 * @param array<int,array<string,mixed>> $imported  Imported forms.
	 * @param int                            $published First published imported form.
	 * @param array<string,mixed>            $saved     Saved Get started data.
	 * @param bool                           $listed    Whether the list can show; the page scan is skipped when not.
	 * @since 2.14.5
	 * @return array<int,array<string,mixed>>
	 */
	private function get_import_items( array $imported, $published, array $saved, $listed = true ) {
		$keys   = array_unique( array_column( $imported, 'source_key' ) );
		$name   = 1 === count( $keys ) ? $this->get_importer_title( Helper::get_string_value( reset( $keys ) ) ) : '';
		$source = '' !== $name ? $name : __( 'another plugin', 'sureforms' );
		$draft  = $this->first_imported( $imported, 'draft' );
		$review = $published ? $published : ( $draft ? $draft : $this->first_imported( $imported ) );

		$items = [
			[
				'id'     => 'imported',
				'done'   => true,
				'url'    => '',
				'count'  => count( $imported ),
				'source' => $source,
			],
			[
				'id'    => 'publish_import',
				'done'  => (bool) $published,
				'url'   => get_edit_post_link( $draft ? $draft : $review, 'raw' ),
				'title' => Helper::plain_title( $review ),
			],
		];

		// Live pages still showing a form that now has a SureForms copy. Shown
		// once any were found, then ticked off when none are left.
		$pages = $listed ? $this->get_pages_with_imported_sources( $imported ) : [];
		if ( ! empty( $pages ) && empty( $saved['swap_seen'] ) ) {
			$saved['swap_seen'] = true;
			Helper::update_srfm_option( self::OPTION_KEY, $saved );
		}
		if ( ! empty( $pages ) || ! empty( $saved['swap_seen'] ) ) {
			$items[] = [
				'id'     => 'swap',
				'done'   => empty( $pages ),
				'url'    => ! empty( $pages ) ? $pages[0]['edit_url'] : '',
				'pages'  => $pages,
				'source' => $source,
			];
		}

		return $items;
	}

	/**
	 * Published pages and posts that still embed an original form (shortcode or
	 * block) which has been imported.
	 *
	 * @param array<int,array<string,mixed>> $imported Imported forms.
	 * @since 2.14.5
	 * @return array<int,array{title:string,edit_url:string}>
	 */
	private function get_pages_with_imported_sources( array $imported ) {
		global $wpdb;

		$patterns = [];
		foreach ( $imported as $form ) {
			$id = preg_quote( Helper::get_string_value( $form['source_id'] ), '/' );
			if ( '' === $id ) {
				continue;
			}
			switch ( $form['source_key'] ) {
				case 'cf7':
					$hash       = substr( Helper::get_string_value( get_post_meta( Helper::get_integer_value( $form['source_id'] ), '_hash', true ) ), 0, 7 );
					$ids        = '' !== $hash ? '(?:' . $id . '|' . preg_quote( $hash, '/' ) . ')' : $id;
					$patterns[] = '\[contact-form-7[^\]]*\bid=["\']?' . $ids . '["\'\s\]]';
					$patterns[] = 'wp:contact-form-7\/contact-form-selector \{[^}]*"(?:id|hash)":"?' . $ids . '"?[,}]';
					break;
				case 'wpforms':
					$patterns[] = '\[wpforms[^\]]*\bid=["\']?' . $id . '["\'\s\]]';
					$patterns[] = 'wp:wpforms\/form-selector \{[^}]*"formId":"?' . $id . '"?[,}]';
					break;
				case 'gravity':
					$patterns[] = '\[gravityforms?[^\]]*\bid=["\']?' . $id . '["\'\s\]]';
					$patterns[] = 'wp:gravityforms\/form \{[^}]*"formId":"?' . $id . '"?[,}]';
					break;
				case 'ninja':
					$patterns[] = '\[ninja_forms?[^\]]*\bid=["\']?' . $id . '["\'\s\]]';
					$patterns[] = 'wp:ninja-forms\/form \{[^}]*"formID":"?' . $id . '"?[,}]';
					break;
			}
		}
		if ( empty( $patterns ) ) {
			return [];
		}
		$regex = '/' . implode( '|', $patterns ) . '/i';

		// Read from the cache while no post has been saved since: the scan
		// reads full post bodies.
		$cached = get_transient( self::SWAP_PAGES_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['regex'], $cached['pages'] ) && $regex === $cached['regex'] && is_array( $cached['pages'] ) ) {
			return $cached['pages'];
		}

		// Narrowed to the content that holds one of the plugin's embeds (its
		// shortcode or block) first. Matched in post_content only: posts that
		// merely mention the plugin are left out.
		$markers = [
			'cf7'     => [ '[contact-form-7', 'wp:contact-form-7/' ],
			'wpforms' => [ '[wpforms', 'wp:wpforms/' ],
			'gravity' => [ '[gravityform', 'wp:gravityforms/' ],
			'ninja'   => [ '[ninja_form', 'wp:ninja-forms/' ],
		];
		$pages   = [];
		$seen    = [];
		foreach ( array_unique( array_column( $imported, 'source_key' ) ) as $key ) {
			if ( ! isset( $markers[ $key ] ) ) {
				continue;
			}
			// Read in batches by ID until none are left, so a page past the
			// first batch still counts and only one batch of bodies is held.
			$after = 0;
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dashboard checklist only, for sites with imported forms; cached above.
				$found = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT ID, post_content FROM {$wpdb->posts}
						WHERE post_status = 'publish'
						AND post_type IN ( 'page', 'post' )
						AND ID > %d
						AND ( post_content LIKE %s OR post_content LIKE %s )
						ORDER BY ID ASC LIMIT %d",
						$after,
						'%' . $wpdb->esc_like( $markers[ $key ][0] ) . '%',
						'%' . $wpdb->esc_like( $markers[ $key ][1] ) . '%',
						self::IMPORTED_SOURCE_SCAN_BATCH
					)
				);
				$found = is_array( $found ) ? $found : [];
				$read  = count( $found );
				foreach ( $found as $row ) {
					$post_id = absint( $row->ID );
					$after   = max( $after, $post_id );
					if ( isset( $seen[ $post_id ] ) || ! preg_match( $regex, Helper::get_string_value( $row->post_content ) ) ) {
						continue;
					}
					$seen[ $post_id ] = true;
					$pages[]          = [
						'title'    => Helper::plain_title( $post_id ),
						'edit_url' => Helper::get_string_value( get_edit_post_link( $post_id, 'raw' ) ),
					];
				}
			} while ( self::IMPORTED_SOURCE_SCAN_BATCH === $read );
		}
		set_transient(
			self::SWAP_PAGES_TRANSIENT,
			[
				'regex' => $regex,
				'pages' => $pages,
			],
			HOUR_IN_SECONDS
		);
		return $pages;
	}

	/**
	 * The oldest form the owner built themselves (AI, template or scratch).
	 *
	 * Starter Templates forms (no marker) and migrated forms (`import`) are
	 * left out, so a site that arrived with forms still starts the list at
	 * "Build"; migrated forms have their own import steps.
	 *
	 * @param string $status Post status to look for; any non-trashed one by default.
	 * @since 2.14.5
	 * @return int Form ID, 0 when there is none.
	 */
	private function get_first_form( $status = '' ) {
		$ids = get_posts(
			[
				'post_type'      => SRFM_FORMS_POST_TYPE,
				'post_status'    => $status ? $status : [ 'publish', 'draft', 'pending', 'private', 'future' ],
				'posts_per_page' => 1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One small lookup, dashboard only.
				'meta_query'     => [
					[
						'key'     => '_srfm_created_via',
						'value'   => Analytics::USER_BUILT_SOURCES,
						'compare' => 'IN',
					],
				],
			]
		);

		return ! empty( $ids ) ? absint( $ids[0] ) : 0;
	}

	/**
	 * Whether the owner is building a payment form: they picked payments in
	 * setup, or their first form has a payment field.
	 *
	 * @param int $form_id The owner's first form, 0 when there is none.
	 * @since 2.14.5
	 * @return bool
	 */
	private function wants_payments( $form_id ) {
		if ( ! Features::is_enabled( 'payments' ) ) {
			return false;
		}
		if ( 'payments' === $this->get_goal() ) {
			return true;
		}
		return $this->form_has_payment( $form_id );
	}

	/**
	 * Whether a form has a payment field.
	 *
	 * @param int $form_id Form ID, 0 for none.
	 * @since 2.14.5
	 * @return bool
	 */
	private function form_has_payment( $form_id ) {
		// With Payments switched off the field takes nothing, so the form is
		// an ordinary one.
		return $form_id && Features::is_enabled( 'payments' ) && has_block( 'srfm/payment', Helper::get_string_value( get_post_field( 'post_content', $form_id ) ) );
	}

	/**
	 * Whether a form can take money: one of its payment fields offers a
	 * method that is connected (Stripe, or PayPal with Premium). Without a
	 * form, whether any payment method is connected.
	 *
	 * @param int $form_id Form ID, 0 for none.
	 * @since 2.14.5
	 * @return bool
	 */
	private function can_take_payments( $form_id ) {
		if ( ! $this->form_has_payment( $form_id ) ) {
			$methods = apply_filters( 'srfm_payment_methods_registry', [] );
			$keys    = array_merge( [ 'stripe' ], is_array( $methods ) ? array_keys( $methods ) : [] );
			return ! empty( Payment_Helper::get_registered_payment_methods( [ 'paymentMethods' => $keys ] ) );
		}

		$blocks = parse_blocks( Helper::get_string_value( get_post_field( 'post_content', $form_id ) ) );
		while ( ! empty( $blocks ) ) {
			$block = array_shift( $blocks );
			if ( ! is_array( $block ) ) {
				continue;
			}
			if ( 'srfm/payment' === ( $block['blockName'] ?? '' ) && ! empty( Payment_Helper::get_registered_payment_methods( $block['attrs'] ?? [] ) ) ) {
				return true;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$blocks = array_merge( $blocks, $block['innerBlocks'] );
			}
		}
		return false;
	}

	/**
	 * The goal picked in setup, if any.
	 *
	 * @since 2.14.5
	 * @return string
	 */
	private function get_goal() {
		$blob = Helper::get_srfm_option( 'onboarding_analytics', [] );
		return is_array( $blob ) && ! empty( $blob['goal'] ) && is_scalar( $blob['goal'] ) ? sanitize_key( (string) $blob['goal'] ) : '';
	}

	/**
	 * Refuse a form that is not a SureForms form the user can edit.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return WP_Error|null
	 */
	private function check_form( $form_id ) {
		$form = $form_id ? get_post( $form_id ) : null;
		if ( $form && SRFM_FORMS_POST_TYPE === $form->post_type && current_user_can( 'edit_post', $form_id ) ) {
			return null;
		}
		return new WP_Error( 'srfm_invalid_form', __( 'That form could not be found.', 'sureforms' ), [ 'status' => 404 ] );
	}

	/**
	 * Refuse a request without a valid REST nonce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @since 2.14.5
	 * @return WP_Error|null
	 */
	private function verify_nonce( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( is_string( $nonce ) && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return null;
		}
		return new WP_Error(
			'srfm_invalid_nonce',
			__( 'Invalid or missing security token.', 'sureforms' ),
			[ 'status' => 403 ]
		);
	}
}
