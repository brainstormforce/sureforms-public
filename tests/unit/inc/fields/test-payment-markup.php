<?php
/**
 * Tests for the Payment_Markup field class.
 *
 * @package sureforms
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;
use SRFM\Inc\Fields\Payment_Markup;

class Test_Payment_Markup extends TestCase {

	/**
	 * Form ID and user ID to delete after the test.
	 *
	 * @var array<int,int>
	 */
	private $fixtures = [];

	protected function tear_down() {
		remove_filter( 'srfm_payment_methods_registry', [ $this, 'disconnect_stripe' ] );
		remove_filter( 'srfm_payment_methods_registry', [ $this, 'connect_stripe' ] );
		wp_set_current_user( 0 );
		if ( $this->fixtures ) {
			wp_delete_post( $this->fixtures[0], true );
			wp_delete_user( $this->fixtures[1] );
			$this->fixtures = [];
		}
		parent::tear_down();
	}

	/**
	 * @param array<string,mixed> $methods Registered methods.
	 * @return array<string,mixed>
	 */
	public function disconnect_stripe( $methods ) {
		$methods['stripe']['enabled'] = false;
		return $methods;
	}

	/**
	 * @param array<string,mixed> $methods Registered methods.
	 * @return array<string,mixed>
	 */
	public function connect_stripe( $methods ) {
		$methods['stripe']['enabled'] = true;
		return $methods;
	}

	/**
	 * Test validate_payment_requirements returns false when customer email field is empty.
	 */
	public function test_validate_payment_requirements_fails_without_email() {
		$attributes = [
			'required'           => false,
			'fieldWidth'         => '',
			'label'              => 'Payment',
			'help'               => '',
			'block_id'           => 'pay001',
			'formId'             => '1',
			'slug'               => 'payment',
			'placeholder'        => '',
			'defaultValue'       => '',
			'checked'            => '',
			'isUnique'           => false,
			'amount'             => 25,
			'currency'           => 'USD',
			'paymentType'        => 'one-time',
			'subscriptionPlan'   => [],
			'amountType'         => 'fixed',
			'fixedAmount'        => 25,
			'minimumAmount'      => 0,
			'customerNameField'  => 'name-field',
			'customerEmailField' => '',
			'variableAmountField' => '',
			'paymentMethods'     => [ 'stripe' ],
			'errorMsg'           => '',
		];

		$payment = new Payment_Markup( $attributes );

		$result = $this->call_private_method( $payment, 'validate_payment_requirements' );
		$this->assertFalse( $result );
	}

	/**
	 * Test validate_payment_requirements returns false for subscription without customer name.
	 */
	public function test_validate_payment_requirements_fails_subscription_without_name() {
		$attributes = [
			'required'           => false,
			'fieldWidth'         => '',
			'label'              => 'Payment',
			'help'               => '',
			'block_id'           => 'pay002',
			'formId'             => '1',
			'slug'               => 'payment',
			'placeholder'        => '',
			'defaultValue'       => '',
			'checked'            => '',
			'isUnique'           => false,
			'amount'             => 50,
			'currency'           => 'USD',
			'paymentType'        => 'subscription',
			'subscriptionPlan'   => [
				'name'          => 'Monthly Plan',
				'interval'      => 'month',
				'billingCycles' => 12,
			],
			'amountType'         => 'fixed',
			'fixedAmount'        => 50,
			'minimumAmount'      => 0,
			'customerNameField'  => '',
			'customerEmailField' => 'email-field',
			'variableAmountField' => '',
			'paymentMethods'     => [ 'stripe' ],
			'errorMsg'           => '',
		];

		$payment = new Payment_Markup( $attributes );

		$result = $this->call_private_method( $payment, 'validate_payment_requirements' );
		$this->assertFalse( $result );
	}

	/**
	 * With no connected payment method the block renders a notice, not a payment field.
	 */
	public function test_markup() {
		$attributes = [
			'required'            => true,
			'fieldWidth'          => '',
			'label'               => 'Payment',
			'help'                => '',
			'block_id'            => 'pay003',
			'formId'              => '1',
			'slug'                => 'payment',
			'placeholder'         => '',
			'defaultValue'        => '',
			'checked'             => '',
			'isUnique'            => false,
			'amount'              => 10,
			'currency'            => 'USD',
			'paymentType'         => 'one-time',
			'subscriptionPlan'    => [],
			'amountType'          => 'fixed',
			'fixedAmount'         => 10,
			'minimumAmount'       => 0,
			'customerNameField'   => '',
			'customerEmailField'  => 'email-field',
			'variableAmountField' => '',
			'paymentMethods'      => [ 'stripe' ],
			'paymentDescription'  => 'Annual Membership',
			'errorMsg'            => '',
		];

		add_filter( 'srfm_payment_methods_registry', [ $this, 'disconnect_stripe' ] );
		$markup = ( new Payment_Markup( $attributes ) )->markup();

		$this->assertStringContainsString( 'data-payment-available="0"', $markup );
		$this->assertStringContainsString( 'data-block-id="pay003"', $markup );
		$this->assertStringContainsString( 'srfm-payment-unavailable', $markup );
		$this->assertStringContainsString( 'id="srfm-payment-notice-pay003"', $markup );
		$this->assertStringContainsString( 'Payment gateways are not configured. Please contact the site administrator.', $markup );

		// Gateway scripts look up `srfm-payment-block` and read its input.
		$this->assertDoesNotMatchRegularExpression( '/[" ]srfm-payment-block[" ]/', $markup );
		$this->assertStringNotContainsString( 'srfm-payment-input', $markup );

		// validation.js reads the first input of every `srfm-block-single`.
		$this->assertStringContainsString( '<input type="hidden">', $markup );

		// Visitors are never sent to wp-admin.
		$this->assertStringNotContainsString( '<a ', $markup );
	}

	/**
	 * Admins get a link to whichever place fixes the form: payment settings when the
	 * site has no connected method, the form editor when this block just lacks one.
	 */
	public function test_markup_unavailable_notice_links_admin_to_the_fix() {
		$form_id = wp_insert_post(
			[
				'post_title'  => 'Payment Form',
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
			]
		);
		$admin   = wp_insert_user(
			[
				'user_login' => 'srfm_pay_admin',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			]
		);
		$this->fixtures = [ $form_id, $admin ];
		wp_set_current_user( $admin );

		$attributes = [
			'block_id'           => 'pay004',
			'formId'             => (string) $form_id,
			'customerEmailField' => 'email-field',
			'paymentMethods'     => [ 'not-connected' ],
		];

		add_filter( 'srfm_payment_methods_registry', [ $this, 'disconnect_stripe' ] );
		$markup = ( new Payment_Markup( $attributes ) )->markup();
		remove_filter( 'srfm_payment_methods_registry', [ $this, 'disconnect_stripe' ] );
		$this->assertStringContainsString( 'Configure payment gateway', $markup );
		$this->assertStringNotContainsString( 'Please contact the site administrator', $markup );
		$this->assertStringContainsString( 'tab=payments-settings', $markup );

		add_filter( 'srfm_payment_methods_registry', [ $this, 'connect_stripe' ] );
		$markup = ( new Payment_Markup( $attributes ) )->markup();
		// A block that was never saved in the editor carries form ID 0.
		$unsaved = ( new Payment_Markup( array_merge( $attributes, [ 'formId' => '0' ] ) ) )->markup();

		$this->assertStringContainsString( 'tab=payments-settings', $unsaved );
		$this->assertStringNotContainsString( 'post.php', $unsaved );

		$this->assertStringContainsString( 'post.php?post=' . $form_id, $markup );
		$this->assertStringNotContainsString( 'tab=payments-settings', $markup );

	}

	/**
	 * Test paymentDescription attribute is stored on the payment_description property.
	 */
	public function test_markup_payment_description_stored() {
		$attributes = [
			'required'            => false,
			'fieldWidth'          => '',
			'label'               => 'Payment',
			'help'                => '',
			'block_id'            => 'pay004',
			'formId'              => '1',
			'slug'                => 'payment',
			'placeholder'         => '',
			'defaultValue'        => '',
			'checked'             => '',
			'isUnique'            => false,
			'amount'              => 25,
			'currency'            => 'USD',
			'paymentType'         => 'one-time',
			'subscriptionPlan'    => [],
			'amountType'          => 'fixed',
			'fixedAmount'         => 25,
			'minimumAmount'       => 0,
			'customerNameField'   => '',
			'customerEmailField'  => 'email-field',
			'variableAmountField' => '',
			'paymentMethods'      => [ 'stripe' ],
			'paymentDescription'  => 'Annual Membership',
			'errorMsg'            => '',
		];

		$payment    = new Payment_Markup( $attributes );
		$reflection = new \ReflectionClass( $payment );
		$prop       = $reflection->getProperty( 'payment_description' );
		$prop->setAccessible( true );

		$this->assertSame( 'Annual Membership', $prop->getValue( $payment ) );
	}

	/**
	 * Test payment_description defaults to empty string when attribute is absent.
	 */
	public function test_markup_payment_description_defaults_to_empty() {
		$attributes = [
			'required'            => false,
			'fieldWidth'          => '',
			'label'               => 'Payment',
			'help'                => '',
			'block_id'            => 'pay005',
			'formId'              => '1',
			'slug'                => 'payment',
			'placeholder'         => '',
			'defaultValue'        => '',
			'checked'             => '',
			'isUnique'            => false,
			'amount'              => 10,
			'currency'            => 'USD',
			'paymentType'         => 'one-time',
			'subscriptionPlan'    => [],
			'amountType'          => 'fixed',
			'fixedAmount'         => 10,
			'minimumAmount'       => 0,
			'customerNameField'   => '',
			'customerEmailField'  => 'email-field',
			'variableAmountField' => '',
			'paymentMethods'      => [ 'stripe' ],
			'errorMsg'            => '',
		];

		$payment    = new Payment_Markup( $attributes );
		$reflection = new \ReflectionClass( $payment );
		$prop       = $reflection->getProperty( 'payment_description' );
		$prop->setAccessible( true );

		$this->assertSame( '', $prop->getValue( $payment ) );
	}

	/**
	 * A block saved with an amount type the validators refuse renders as
	 * 'fixed', the type the stored config is rebuilt to, so the browser does
	 * not compute an amount the server will not accept.
	 */
	public function test_markup_normalizes_unsupported_amount_type() {
		$property = static function ( $object, $name ) {
			$reflection = new \ReflectionProperty( $object, $name );
			$reflection->setAccessible( true );
			return $reflection->getValue( $object );
		};

		$one_time = new Payment_Markup(
			[
				'block_id'    => 'pay004',
				'slug'        => 'payment',
				'paymentType' => 'one-time',
				'amountType'  => 'user-choice',
				'fixedAmount' => 25,
			]
		);
		$this->assertSame( 'fixed', $property( $one_time, 'amount_type' ), 'data-amount-type is rendered from this property.' );

		$both = new Payment_Markup(
			[
				'block_id'               => 'pay005',
				'slug'                   => 'payment',
				'paymentType'            => 'both',
				'oneTimeAmountType'      => 'user-choice',
				'subscriptionAmountType' => 'variable',
				'defaultPaymentChoice'   => 'one-time',
			]
		);
		$this->assertSame( 'fixed', $property( $both, 'one_time_config' )['amount_type'] );
		$this->assertSame( 'variable', $property( $both, 'subscription_config' )['amount_type'], 'A supported type is kept.' );
		$this->assertSame( 'fixed', $property( $both, 'amount_type' ), 'The active (default) choice renders as fixed.' );
	}

	/**
	 * The variable-amount message template only ever carries a known interval
	 * label and an integer cycle count, whatever the block attributes hold.
	 *
	 * @dataProvider provide_subscription_plans_for_message_format
	 *
	 * @param array  $plan     subscriptionPlan block attribute.
	 * @param string $expected Expected data-message-format value (decoded).
	 */
	public function test_render_amount_display_message_format_is_built_from_known_values( $plan, $expected ) {
		$payment = new Payment_Markup(
			[
				'block_id'         => 'pay006',
				'slug'             => 'payment',
				'paymentType'      => 'subscription',
				'amountType'       => 'variable',
				'subscriptionPlan' => $plan,
			]
		);

		$html = $this->call_private_method( $payment, 'render_amount_display', [ 'subscription', 'variable', 0, 0 ] );

		$this->assertSame( 1, preg_match( '/data-message-format="([^"]*)"/', $html, $match ) );
		$this->assertSame( $expected, html_entity_decode( $match[1], ENT_QUOTES ) );
	}

	/**
	 * Subscription plans for the message-format test.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public function provide_subscription_plans_for_message_format() {
		return [
			'known interval, ongoing'           => [ [ 'interval' => 'week', 'billingCycles' => 'ongoing' ], '{amount} per week (until cancelled)' ],
			'editor yearly slug'                => [ [ 'interval' => 'year', 'billingCycles' => 'ongoing' ], '{amount} per year (until cancelled)' ],
			'legacy yearly slug'                => [ [ 'interval' => 'yearly', 'billingCycles' => 3 ], '{amount} per year (3 payments)' ],
			'numeric string cycles'             => [ [ 'interval' => 'month', 'billingCycles' => '12' ], '{amount} per month (12 payments)' ],
			'unknown interval, entity markup'   => [ [ 'interval' => '&lt;img src=x onerror=alert(1)&gt;', 'billingCycles' => 'ongoing' ], '{amount} per month (until cancelled)' ],
			'unknown interval, raw markup'      => [ [ 'interval' => '<b>x</b>', 'billingCycles' => 0 ], '{amount} per month' ],
			'non-string interval'               => [ [ 'interval' => [ 'month' ], 'billingCycles' => 'ongoing' ], '{amount} per month (until cancelled)' ],
			'non-numeric cycles with markup'    => [ [ 'interval' => 'day', 'billingCycles' => '2 &lt;img src=x onerror=alert(1)&gt;' ], '{amount} per day' ],
			'array cycles'                      => [ [ 'interval' => 'day', 'billingCycles' => [ 5 ] ], '{amount} per day' ],
			'negative cycles'                   => [ [ 'interval' => 'day', 'billingCycles' => '-3' ], '{amount} per day' ],
			'empty custom cycles'               => [ [ 'interval' => 'day', 'billingCycles' => '' ], '{amount} per day' ],
			'absent plan keys'                  => [ [ 'name' => 'Plan' ], '{amount} per month' ],
		];
	}

	private function call_private_method( $object, $method_name, $parameters = [] ) {
		$reflection = new \ReflectionClass( get_class( $object ) );
		$method     = $reflection->getMethod( $method_name );
		$method->setAccessible( true );
		return $method->invokeArgs( $object, $parameters );
	}
}
