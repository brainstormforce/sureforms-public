<?php
/**
 * Class Test_Front_End_Payment_Completed
 *
 * `srfm_payment_completed` fires when a paid payment row is linked to its form
 * entry: a succeeded one-time payment, or a Stripe subscription whose first
 * invoice was verified as paid. Subscription rows another gateway stores before
 * collecting the first payment must not fire it at link time.
 * All Stripe HTTP calls are stubbed so no network request is made.
 *
 * @package sureforms
 */

use SRFM\Inc\Database\Tables\Payments;
use SRFM\Inc\Payments\Front_End;
use SRFM\Inc\Helper;

class Test_Front_End_Payment_Completed extends SRFM_Unit_Test_Case {

	private $form_id;
	private $block = 'subpc1';
	private $sub_id;
	private $http_stub;
	private $calls = [];
	private $listener;
	private $settings_backup;

	public function set_up() {
		parent::set_up();

		$this->sub_id          = 'sub_pc_' . wp_generate_password( 8, false );
		$this->settings_backup = Helper::get_srfm_option( 'payment_settings' );

		Helper::update_srfm_option(
			'payment_settings',
			[
				'payment_mode' => 'test',
				'currency'     => 'USD',
				'stripe'       => [
					'stripe_connected'            => true,
					'stripe_test_secret_key'      => 'sk_test_dummy',
					'stripe_test_publishable_key' => 'pk_test_dummy',
				],
			]
		);

		$this->form_id = self::factory()->post->create( [ 'post_type' => 'sureforms_form' ] );
		update_post_meta(
			$this->form_id,
			'_srfm_block_config',
			[
				$this->block => [
					'payment_type'          => 'subscription',
					'amount_type'           => 'fixed',
					'fixed_amount'          => 10.00,
					'subscription_interval' => 'month',
				],
			]
		);
		set_transient(
			'srfm_pi_' . sanitize_key( $this->block ) . '_' . sanitize_key( 'seti_pc' ),
			[
				'amount'          => 10.00,
				'active_type'     => 'subscription',
				'subscription_id' => $this->sub_id,
				'form_id'         => $this->form_id,
				'block_id'        => $this->block,
			],
			HOUR_IN_SECONDS
		);

		$sub_id          = $this->sub_id;
		$this->http_stub = static function ( $pre, $args, $url ) use ( $sub_id ) {
			$json = static function ( $data ) {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode( $data ),
				];
			};
			if ( false !== strpos( $url, '/setup_intents/' ) ) {
				return $json( [ 'id' => 'seti_pc', 'payment_method' => 'pm_pc', 'customer' => 'cus_pc', 'status' => 'succeeded' ] );
			}
			if ( false !== strpos( $url, '/subscriptions/' ) ) {
				return $json( [ 'id' => $sub_id, 'latest_invoice' => 'in_pc', 'status' => 'active' ] );
			}
			if ( false !== strpos( $url, '/invoices/' ) ) {
				return $json( [ 'id' => 'in_pc', 'payment_intent' => 'pi_pc', 'auto_advance' => true, 'status' => 'paid' ] );
			}
			if ( false !== strpos( $url, '/payment_intents/' ) ) {
				return $json( [ 'id' => 'pi_pc', 'status' => 'succeeded', 'amount' => 1000, 'currency' => 'usd', 'latest_charge' => 'ch_' . $sub_id ] );
			}
			return new WP_Error( 'blocked', 'blocked outbound ' . $url );
		};
		add_filter( 'pre_http_request', $this->http_stub, 10, 3 );

		$this->calls    = [];
		$this->listener = function ( $payment, $context ) {
			$this->calls[] = [ $payment, $context ];
		};
		add_action( 'srfm_payment_completed', $this->listener, 10, 2 );

		$this->reset_link_queue();
	}

	/**
	 * SRFM_Unit_Test_Case has no rollback, so undo everything set_up() and the
	 * tests changed; otherwise later classes see Stripe as connected.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', $this->http_stub, 10 );
		remove_action( 'srfm_payment_completed', $this->listener, 10 );
		$this->reset_link_queue();
		Helper::update_srfm_option( 'payment_settings', $this->settings_backup );
		delete_transient( 'srfm_pi_' . sanitize_key( $this->block ) . '_' . sanitize_key( 'seti_pc' ) );
		foreach ( Payments::get_all_payment_ids_for_form( $this->form_id ) as $id ) {
			Payments::delete( $id );
		}
		wp_delete_post( $this->form_id, true );
		parent::tear_down();
	}

	/**
	 * Assert the row was linked to the entry, so a test that expects no hook
	 * proves the paid gate stopped it rather than a failed lookup.
	 */
	private function assert_linked( $row_id, $entry_id ) {
		$row = Payments::get( $row_id );
		$this->assertIsArray( $row );
		$this->assertSame( $entry_id, (int) $row['entry_id'], 'the row is linked to the entry' );
	}

	/**
	 * Front_End is a singleton, so clear the in-memory link queue between tests.
	 */
	private function reset_link_queue() {
		$property = new ReflectionProperty( Front_End::class, 'stripe_payment_entries' );
		$property->setAccessible( true );
		$property->setValue( Front_End::get_instance(), [] );
	}

	private function link_entry( $entry_id ) {
		Front_End::get_instance()->update_payment_entry_id_form_submit(
			[
				'entry_id' => $entry_id,
				'form_id'  => $this->form_id,
			]
		);
	}

	private function add_row( $data ) {
		return Payments::add(
			array_merge(
				[
					'form_id'        => $this->form_id,
					'block_id'       => $this->block,
					'total_amount'   => 10.00,
					'currency'       => 'usd',
					'entry_id'       => 0,
					'mode'           => 'test',
					'customer_email' => 'buyer@example.test',
				],
				$data
			)
		);
	}

	public function test_paid_stripe_subscription_fires_payment_completed_once_on_link() {
		$result = Front_End::get_instance()->verify_stripe_subscription_intent_and_save(
			[
				'subscriptionId' => $this->sub_id,
				'customerId'     => 'cus_pc',
				'setupIntent'    => 'seti_pc',
				'email'          => 'buyer@example.test',
				'name'           => 'Buyer',
			],
			$this->block,
			[ 'form-id' => $this->form_id ]
		);
		$this->assertArrayHasKey( 'payment_id', $result, 'the paid subscription row is saved' );

		$this->link_entry( 4242 );

		$this->assertCount( 1, $this->calls, 'srfm_payment_completed fires once for the first charge of a Stripe subscription' );
		list( $payment, $context ) = $this->calls[0];
		$this->assertSame( 'subscription', $payment['type'] );
		$this->assertSame( 'stripe', $payment['gateway'] );
		$this->assertSame( $this->sub_id, $payment['subscription_id'] );
		$this->assertSame( 'ch_' . $this->sub_id, $payment['transaction_id'], 'linked through the charge id, as in production' );
		$this->assertSame( 4242, $context['entry_id'] );
		$this->assertSame( $this->form_id, $context['form_id'] );
	}

	public function test_unpaid_paypal_subscription_does_not_fire_on_link() {
		// PayPal stores the subscription as active before the first payment is
		// collected; its webhook fires srfm_payment_completed once it is paid.
		$row_id = $this->add_row(
			[
				'gateway'         => 'paypal',
				'type'            => 'subscription',
				'status'          => 'active',
				'subscription_id' => 'I-' . $this->sub_id,
			]
		);
		Front_End::get_instance()->add_payment_entry_for_linking(
			[
				'subscription_id' => 'I-' . $this->sub_id,
				'block_id'        => $this->block,
				'form_id'         => $this->form_id,
			]
		);

		$this->link_entry( 4243 );

		$this->assert_linked( $row_id, 4243 );
		$this->assertCount( 0, $this->calls );
	}

	public function test_stripe_subscription_in_other_status_does_not_fire_on_link() {
		$row_id = $this->add_row(
			[
				'gateway'         => 'stripe',
				'type'            => 'subscription',
				'status'          => 'failed',
				'subscription_id' => $this->sub_id,
			]
		);
		Front_End::get_instance()->add_payment_entry_for_linking(
			[
				'subscription_id' => $this->sub_id,
				'block_id'        => $this->block,
				'form_id'         => $this->form_id,
			]
		);

		$this->link_entry( 4244 );

		$this->assert_linked( $row_id, 4244 );
		$this->assertCount( 0, $this->calls );
	}

	public function test_succeeded_one_time_payment_fires_on_link() {
		$transaction_id = 'pi_one_' . $this->sub_id;
		$this->add_row(
			[
				'gateway'        => 'stripe',
				'type'           => 'payment',
				'status'         => 'succeeded',
				'transaction_id' => $transaction_id,
			]
		);
		Front_End::get_instance()->add_payment_entry_for_linking(
			[
				'payment_id' => $transaction_id,
				'block_id'   => $this->block,
				'form_id'    => $this->form_id,
			]
		);

		$this->link_entry( 4245 );

		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'payment', $this->calls[0][0]['type'] );
	}

	public function test_one_time_payment_requiring_capture_does_not_fire_on_link() {
		$transaction_id = 'pi_cap_' . $this->sub_id;
		$row_id         = $this->add_row(
			[
				'gateway'        => 'stripe',
				'type'           => 'payment',
				'status'         => 'requires_capture',
				'transaction_id' => $transaction_id,
			]
		);
		Front_End::get_instance()->add_payment_entry_for_linking(
			[
				'payment_id' => $transaction_id,
				'block_id'   => $this->block,
				'form_id'    => $this->form_id,
			]
		);

		$this->link_entry( 4246 );

		$this->assert_linked( $row_id, 4246 );
		$this->assertCount( 0, $this->calls );
	}

	public function test_stripe_one_time_row_stored_as_active_does_not_fire_on_link() {
		// Only a Stripe *subscription* row counts as paid while `active`.
		$transaction_id = 'pi_act_' . $this->sub_id;
		$row_id         = $this->add_row(
			[
				'gateway'        => 'stripe',
				'type'           => 'payment',
				'status'         => 'active',
				'transaction_id' => $transaction_id,
			]
		);
		Front_End::get_instance()->add_payment_entry_for_linking(
			[
				'payment_id' => $transaction_id,
				'block_id'   => $this->block,
				'form_id'    => $this->form_id,
			]
		);

		$this->link_entry( 4247 );

		$this->assert_linked( $row_id, 4247 );
		$this->assertCount( 0, $this->calls );
	}
}
