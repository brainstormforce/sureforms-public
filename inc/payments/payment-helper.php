<?php
/**
 * Global Payment Helper functions for SureForms Payments.
 *
 * This class handles payment settings and operations that are common across
 * all payment gateways (Stripe, PayPal, etc.). Gateway-specific logic should
 * be in their respective helper classes.
 *
 * @package sureforms
 * @since 2.0.0
 */

namespace SRFM\Inc\Payments;

use SRFM\Inc\Database\Tables\Entries;
use SRFM\Inc\Field_Rules;
use SRFM\Inc\Field_Validation;
use SRFM\Inc\Helper;
use SRFM\Inc\Payments\Stripe\Stripe_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Global Payment Helper class for multi-gateway support.
 *
 * @since 2.0.0
 */
class Payment_Helper {
	/**
	 * Amount types the server-side validators implement.
	 *
	 * The single source of truth shared by the amount validators and the writers
	 * that persist a payment block's amount type (Field_Validation::process_payment_block
	 * and the AI form builder). Any value outside this list has no server-side amount
	 * check, so it must be normalised to 'fixed' on store and rejected at validation.
	 *
	 * @since 2.13.1
	 */
	public const SUPPORTED_AMOUNT_TYPES = [ 'fixed', 'variable' ];

	/**
	 * Default subscription interval for a payment block whose plan was left at the
	 * editor default. Gutenberg omits an attribute equal to its block.json default,
	 * so a default-plan form stores no cadence; the server falls back to this value
	 * instead of trusting the submitted interval.
	 *
	 * @since 2.14.0
	 */
	public const DEFAULT_SUBSCRIPTION_INTERVAL = 'month';

	/**
	 * Default subscription billing cycles ('ongoing' = no end) for a default-plan block.
	 *
	 * @since 2.14.0
	 */
	public const DEFAULT_SUBSCRIPTION_BILLING_CYCLES = 'ongoing';

	/**
	 * Throttle unauthenticated payment-object creation per IP + form, so one scraped
	 * submit token cannot drive unbounded Stripe/PayPal object creation on the
	 * merchant account. Returns true when the caller is over the limit.
	 *
	 * The limit (default 30 per minute) is filterable via
	 * `srfm_payment_rate_limit_per_minute`; a value <= 0 disables throttling. It fails
	 * open when the client IP cannot be determined.
	 *
	 * Bucket: the connection's REMOTE_ADDR (filterable via `srfm_payment_client_ip`; a
	 * filtered value that is not a valid IP is ignored), with an IPv6 address reduced to
	 * its /64 prefix. Every visitor that reaches the
	 * site from the same address shares one bucket, so behind a reverse proxy or CDN
	 * that does not restore the client address, all of them share one allowance.
	 *
	 * @param int    $form_id Form id.
	 * @param string $context Short bucket key (e.g. 'stripe-intent', 'paypal-order').
	 * @since 2.14.0
	 * @since 2.14.3 IPv6 is bucketed per /64; client IP is filterable; counted through
	 *              Helper::hit_rate_counter() in a window fixed from the first request.
	 * @return bool True when the request should be rejected.
	 */
	public static function is_payment_rate_limited( $form_id, $context = 'payment' ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- validated as an IP below.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the client IP that payment rate limits are bucketed on.
		 *
		 * Defaults to REMOTE_ADDR, the one value the client cannot set. Behind a reverse
		 * proxy or CDN that does not restore the client address, REMOTE_ADDR is the
		 * proxy's address and every visitor shares one bucket. Such a site can return the
		 * real client address here, but only from a header its own proxy sets and
		 * overwrites: a value the client can choose gives each request its own bucket.
		 * A return value that is not a valid IP is ignored and REMOTE_ADDR is used.
		 *
		 * @since 2.14.3
		 * @param string $ip      The connection's REMOTE_ADDR.
		 * @param int    $form_id Form id.
		 * @param string $context Bucket key.
		 */
		$filtered = apply_filters( 'srfm_payment_client_ip', $ip, (int) $form_id, $context );

		// A filter that returns no valid IP leaves the bucket on REMOTE_ADDR, not unthrottled.
		if ( is_string( $filtered ) && filter_var( $filtered, FILTER_VALIDATE_IP ) ) {
			$ip = $filtered;
		} elseif ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		// One IPv6 subscriber is normally given a whole /64, so key on that prefix rather
		// than the address; otherwise each address in it would get its own allowance.
		// An IPv4-mapped address (::ffff:a.b.c.d) is one IPv4 client and keeps its full
		// address, or every IPv4 visitor on a dual-stack listener would share ::/64.
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( false !== $packed && 0 !== strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
				$ip = (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) );
			}
		}

		$limit = Helper::get_integer_value( apply_filters( 'srfm_payment_rate_limit_per_minute', 30, (int) $form_id, $context ) );
		if ( $limit <= 0 ) {
			return false;
		}

		// Counted atomically in a window fixed from the first request, so parallel
		// requests cannot each read the same count and all pass.
		return Helper::hit_rate_counter( 'srfm_pay_rl_' . sanitize_key( (string) $context ) . '_', $ip . '_' . (int) $form_id ) > $limit;
	}

	/**
	 * Atomically claim a provider payment reference (transaction or subscription id)
	 * so that concurrent or duplicate submissions of the same completed payment cannot
	 * each create a paid entry. The first caller wins the claim; later callers get
	 * false. An empty reference is never blocked.
	 *
	 * The claim is a single INSERT IGNORE on the unique wp_options.option_name key, and
	 * only the caller whose insert affected one row wins. add_option() is not used: it
	 * decides existence from a cached read and then upserts (ON DUPLICATE KEY UPDATE),
	 * so a second concurrent caller can also get true.
	 *
	 * @param string $reference Provider transaction_id or subscription_id.
	 * @since 2.14.0
	 * @return bool True if this caller won the claim, false if it was already claimed.
	 */
	public static function claim_payment_reference( $reference ) {
		global $wpdb;

		$reference = is_string( $reference ) ? $reference : '';
		if ( '' === $reference ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The unique key is the lock; a cached read cannot decide it.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				'srfm_pay_claim_' . md5( $reference ),
				(string) time()
			)
		);

		return 1 === $inserted;
	}

	/**
	 * Release a payment reference claimed by claim_payment_reference(), so a legitimate
	 * retry is not blocked when the paid row could not be created.
	 *
	 * @param string $reference Provider transaction_id or subscription_id.
	 * @since 2.14.0
	 * @return void
	 */
	public static function release_payment_reference( $reference ) {
		$reference = is_string( $reference ) ? $reference : '';
		if ( '' === $reference ) {
			return;
		}
		delete_option( 'srfm_pay_claim_' . md5( $reference ) );
	}

	/**
	 * Accept a client-supplied Stripe customer id only when it has Stripe's own
	 * format (cus_ followed by letters and digits). Payment history attributes rows
	 * to a user by customer_id, compared in SQL under the table's collation (usually
	 * case- and accent-insensitive), so a value in the reserved internal
	 * ownership-key format (wp_user_{id} / guest_{...}) in any spelling MySQL folds
	 * onto it must never be stored on a Stripe row. Anything that is not a Stripe
	 * customer id is dropped, so the allowlist covers every such spelling.
	 *
	 * @param mixed $customer_id Client-supplied customer id.
	 * @since 2.14.0
	 * @return string The customer id, or '' if it is not a Stripe customer id.
	 */
	public static function sanitize_stripe_customer_id( $customer_id ) {
		// The format below allows only letters, digits and one underscore, so nothing is left to sanitize.
		$customer_id = is_string( $customer_id ) ? trim( $customer_id ) : '';
		// Case-sensitive on purpose: Stripe issues the prefix lowercase, and a denylist
		// of reserved prefixes misses the variants a *_ci collation treats as equal.
		if ( 1 !== preg_match( '/^cus_[A-Za-z0-9]+\z/', $customer_id ) ) {
			return '';
		}
		return $customer_id;
	}

	/**
	 * Resolve a subscription payment block's cadence (interval + billing cycles) from
	 * its stored config, falling back to the block.json defaults when the admin left
	 * the plan unchanged. The submitted/client cadence is never used, so a tampered
	 * interval or billing-cycles value cannot redirect the gateway to a different
	 * billing cadence. An explicitly stored cadence is returned unchanged.
	 *
	 * @param array<string, mixed> $block_config One block's stored config from _srfm_block_config.
	 * @since 2.14.0
	 * @return array{interval: string, billing_cycles: int|string}
	 */
	public static function resolve_stored_subscription_cadence( $block_config ) {
		$block_config = is_array( $block_config ) ? $block_config : [];

		$interval = isset( $block_config['subscription_interval'] ) && is_string( $block_config['subscription_interval'] ) && '' !== $block_config['subscription_interval']
			? $block_config['subscription_interval']
			: self::DEFAULT_SUBSCRIPTION_INTERVAL;

		$raw_cycles = $block_config['subscription_billing_cycles'] ?? '';
		if ( is_int( $raw_cycles ) ) {
			$billing_cycles = $raw_cycles;
		} elseif ( is_string( $raw_cycles ) && '' !== $raw_cycles ) {
			$billing_cycles = $raw_cycles;
		} else {
			$billing_cycles = self::DEFAULT_SUBSCRIPTION_BILLING_CYCLES;
		}

		return [
			'interval'       => $interval,
			'billing_cycles' => $billing_cycles,
		];
	}

	/**
	 * A payment block's amount type, or 'fixed' when it is not one the
	 * server-side validators implement.
	 *
	 * The one normaliser for every reader of a block's amountType: the stored
	 * block config (Field_Validation::process_payment_block()) and the rendered
	 * payment field (Payment_Markup), so the browser and the server always
	 * agree on the type. 'fixed' is also what the editor shows for any other
	 * value.
	 *
	 * @param mixed $raw amountType, oneTimeAmountType or subscriptionAmountType attribute.
	 * @since 2.13.1
	 * @return string One of SUPPORTED_AMOUNT_TYPES.
	 */
	public static function get_supported_amount_type( $raw ) {
		return is_string( $raw ) && in_array( $raw, self::SUPPORTED_AMOUNT_TYPES, true ) ? $raw : 'fixed';
	}

	/**
	 * Get all payment settings (global settings + all gateways).
	 *
	 * Retrieves the complete payment settings structure:
	 * payment_settings -> [currency, payment_mode, stripe, paypal, etc]
	 *
	 * @since 2.0.0
	 * @return array<string, mixed> The complete payment settings array.
	 */
	public static function get_all_payment_settings() {
		$payment_settings = Helper::get_srfm_option( 'payment_settings', [] );

		if ( ! is_array( $payment_settings ) || empty( $payment_settings ) ) {
			return self::get_default_payment_settings();
		}

		// Ensure required keys exist.
		if ( ! isset( $payment_settings['currency'] ) ) {
			$payment_settings['currency'] = 'USD';
		}

		if ( ! isset( $payment_settings['payment_mode'] ) ) {
			$payment_settings['payment_mode'] = 'test';
		}

		if ( ! isset( $payment_settings['stripe'] ) ) {
			$payment_settings['stripe'] = Stripe_Helper::get_default_stripe_settings();
		}

		return $payment_settings;
	}

	/**
	 * Update all payment settings.
	 *
	 * Stores the complete payment settings array in:
	 * srfm_options -> payment_settings
	 *
	 * @param array<string, mixed> $settings The complete payment settings array.
	 * @since 2.0.0
	 * @return bool True on success, false on failure.
	 */
	public static function update_payment_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			return false;
		}

		Helper::update_srfm_option( 'payment_settings', $settings );
		return true;
	}

	/**
	 * Get settings for a specific payment gateway.
	 *
	 * @param string $gateway Gateway identifier (e.g., 'stripe', 'paypal').
	 * @since 2.0.0
	 * @return array<string, mixed> Gateway settings array, or empty array if not found.
	 */
	public static function get_gateway_settings( $gateway ) {
		if ( ! is_string( $gateway ) || empty( $gateway ) ) {
			return [];
		}

		$payment_settings = self::get_all_payment_settings();

		return isset( $payment_settings[ $gateway ] ) && is_array( $payment_settings[ $gateway ] )
			? $payment_settings[ $gateway ]
			: [];
	}

	/**
	 * Update settings for a specific payment gateway.
	 *
	 * @param string               $gateway  Gateway identifier (e.g., 'stripe', 'paypal').
	 * @param array<string, mixed> $settings Gateway settings to save.
	 * @since 2.0.0
	 * @return bool True on success, false on failure.
	 */
	public static function update_gateway_settings( $gateway, $settings ) {
		if ( ! is_string( $gateway ) || empty( $gateway ) || ! is_array( $settings ) ) {
			return false;
		}

		$payment_settings             = self::get_all_payment_settings();
		$payment_settings[ $gateway ] = $settings;

		return self::update_payment_settings( $payment_settings );
	}

	/**
	 * Get a global payment setting (currency or payment_mode).
	 *
	 * @param string $key     Setting key (e.g., 'currency', 'payment_mode').
	 * @param mixed  $default Default value if setting not found.
	 * @since 2.0.0
	 * @return mixed Setting value or default.
	 */
	public static function get_global_setting( $key, $default = '' ) {
		if ( ! is_string( $key ) || empty( $key ) ) {
			return $default;
		}

		$payment_settings = self::get_all_payment_settings();

		return $payment_settings[ $key ] ?? $default;
	}

	/**
	 * Update a global payment setting (currency or payment_mode).
	 *
	 * @param string $key   Setting key to update.
	 * @param mixed  $value Value to set.
	 * @since 2.0.0
	 * @return bool True on success, false on failure.
	 */
	public static function update_global_setting( $key, $value ) {
		if ( ! is_string( $key ) || empty( $key ) ) {
			return false;
		}

		$payment_settings         = self::get_all_payment_settings();
		$payment_settings[ $key ] = $value;

		return self::update_payment_settings( $payment_settings );
	}

	/**
	 * Get the default currency.
	 *
	 * @since 2.0.0
	 * @return string The currency code (e.g., 'USD').
	 */
	public static function get_currency() {
		$response = self::get_global_setting( 'currency', 'USD' );
		return ! empty( $response ) && is_string( $response ) ? $response : 'USD';
	}

	/**
	 * Get the current payment mode (test or live).
	 *
	 * @since 2.0.0
	 * @return string The current payment mode ('test' or 'live').
	 */
	public static function get_payment_mode() {
		$response = self::get_global_setting( 'payment_mode', 'test' );
		return ! empty( $response ) && is_string( $response ) ? $response : 'test';
	}

	/**
	 * Get comprehensive currency data for all supported currencies.
	 *
	 * This is the single source of truth for all currency-related data.
	 * Contains currency name, symbol, and decimal places.
	 *
	 * @since 2.0.0
	 * @return array<string, array<string, mixed>> Array of currency data keyed by currency code.
	 */
	public static function get_all_currencies_data() {
		return [
			'USD' => [
				'name'           => __( 'US Dollar', 'sureforms' ),
				'symbol'         => '$',
				'decimal_places' => 2,
			],
			'EUR' => [
				'name'           => __( 'Euro', 'sureforms' ),
				'symbol'         => '€',
				'decimal_places' => 2,
			],
			'GBP' => [
				'name'           => __( 'British Pound', 'sureforms' ),
				'symbol'         => '£',
				'decimal_places' => 2,
			],
			'JPY' => [
				'name'           => __( 'Japanese Yen', 'sureforms' ),
				'symbol'         => '¥',
				'decimal_places' => 0,
			],
			'AUD' => [
				'name'           => __( 'Australian Dollar', 'sureforms' ),
				'symbol'         => 'A$',
				'decimal_places' => 2,
			],
			'CAD' => [
				'name'           => __( 'Canadian Dollar', 'sureforms' ),
				'symbol'         => 'C$',
				'decimal_places' => 2,
			],
			'CHF' => [
				'name'           => __( 'Swiss Franc', 'sureforms' ),
				'symbol'         => 'CHF',
				'decimal_places' => 2,
			],
			'CNY' => [
				'name'           => __( 'Chinese Yuan', 'sureforms' ),
				'symbol'         => '¥',
				'decimal_places' => 2,
			],
			'SEK' => [
				'name'           => __( 'Swedish Krona', 'sureforms' ),
				'symbol'         => 'kr',
				'decimal_places' => 2,
			],
			'NZD' => [
				'name'           => __( 'New Zealand Dollar', 'sureforms' ),
				'symbol'         => 'NZ$',
				'decimal_places' => 2,
			],
			'MXN' => [
				'name'           => __( 'Mexican Peso', 'sureforms' ),
				'symbol'         => 'MX$',
				'decimal_places' => 2,
			],
			'SGD' => [
				'name'           => __( 'Singapore Dollar', 'sureforms' ),
				'symbol'         => 'S$',
				'decimal_places' => 2,
			],
			'HKD' => [
				'name'           => __( 'Hong Kong Dollar', 'sureforms' ),
				'symbol'         => 'HK$',
				'decimal_places' => 2,
			],
			'NOK' => [
				'name'           => __( 'Norwegian Krone', 'sureforms' ),
				'symbol'         => 'kr',
				'decimal_places' => 2,
			],
			'PLN' => [
				'name'           => __( 'Polish Złoty', 'sureforms' ),
				'symbol'         => 'zł',
				'decimal_places' => 2,
			],
			'KRW' => [
				'name'           => __( 'South Korean Won', 'sureforms' ),
				'symbol'         => '₩',
				'decimal_places' => 0,
			],
			'TRY' => [
				'name'           => __( 'Turkish Lira', 'sureforms' ),
				'symbol'         => '₺',
				'decimal_places' => 2,
			],
			'RUB' => [
				'name'           => __( 'Russian Ruble', 'sureforms' ),
				'symbol'         => '₽',
				'decimal_places' => 2,
			],
			'INR' => [
				'name'           => __( 'Indian Rupee', 'sureforms' ),
				'symbol'         => '₹',
				'decimal_places' => 2,
			],
			'BRL' => [
				'name'           => __( 'Brazilian Real', 'sureforms' ),
				'symbol'         => 'R$',
				'decimal_places' => 2,
			],
			'ZAR' => [
				'name'           => __( 'South African Rand', 'sureforms' ),
				'symbol'         => 'R',
				'decimal_places' => 2,
			],
			'AED' => [
				'name'           => __( 'UAE Dirham', 'sureforms' ),
				'symbol'         => 'د.إ',
				'decimal_places' => 2,
			],
			'PHP' => [
				'name'           => __( 'Philippine Peso', 'sureforms' ),
				'symbol'         => '₱',
				'decimal_places' => 2,
			],
			'IDR' => [
				'name'           => __( 'Indonesian Rupiah', 'sureforms' ),
				'symbol'         => 'Rp',
				'decimal_places' => 2,
			],
			'MYR' => [
				'name'           => __( 'Malaysian Ringgit', 'sureforms' ),
				'symbol'         => 'RM',
				'decimal_places' => 2,
			],
			'THB' => [
				'name'           => __( 'Thai Baht', 'sureforms' ),
				'symbol'         => '฿',
				'decimal_places' => 2,
			],
			'BIF' => [
				'name'           => __( 'Burundian Franc', 'sureforms' ),
				'symbol'         => 'FBu',
				'decimal_places' => 0,
			],
			'CLP' => [
				'name'           => __( 'Chilean Peso', 'sureforms' ),
				'symbol'         => '$',
				'decimal_places' => 0,
			],
			'DJF' => [
				'name'           => __( 'Djiboutian Franc', 'sureforms' ),
				'symbol'         => 'Fdj',
				'decimal_places' => 0,
			],
			'GNF' => [
				'name'           => __( 'Guinean Franc', 'sureforms' ),
				'symbol'         => 'FG',
				'decimal_places' => 0,
			],
			'KMF' => [
				'name'           => __( 'Comorian Franc', 'sureforms' ),
				'symbol'         => 'CF',
				'decimal_places' => 0,
			],
			'MGA' => [
				'name'           => __( 'Malagasy Ariary', 'sureforms' ),
				'symbol'         => 'Ar',
				'decimal_places' => 0,
			],
			'PYG' => [
				'name'           => __( 'Paraguayan Guaraní', 'sureforms' ),
				'symbol'         => '₲',
				'decimal_places' => 0,
			],
			'RWF' => [
				'name'           => __( 'Rwandan Franc', 'sureforms' ),
				'symbol'         => 'FRw',
				'decimal_places' => 0,
			],
			'UGX' => [
				'name'           => __( 'Ugandan Shilling', 'sureforms' ),
				'symbol'         => 'USh',
				'decimal_places' => 0,
			],
			'VND' => [
				'name'           => __( 'Vietnamese Đồng', 'sureforms' ),
				'symbol'         => '₫',
				'decimal_places' => 0,
			],
			'VUV' => [
				'name'           => __( 'Vanuatu Vatu', 'sureforms' ),
				'symbol'         => 'VT',
				'decimal_places' => 0,
			],
			'XAF' => [
				'name'           => __( 'Central African CFA Franc', 'sureforms' ),
				'symbol'         => 'FCFA',
				'decimal_places' => 0,
			],
			'XOF' => [
				'name'           => __( 'West African CFA Franc', 'sureforms' ),
				'symbol'         => 'CFA',
				'decimal_places' => 0,
			],
			'XPF' => [
				'name'           => __( 'CFP Franc', 'sureforms' ),
				'symbol'         => '₣',
				'decimal_places' => 0,
			],
		];
	}

	/**
	 * Get currency names for all supported currencies.
	 *
	 * @since 2.0.0
	 * @return array<string, mixed> Array of currency names keyed by currency code.
	 */
	public static function get_currency_names() {
		$currencies = self::get_all_currencies_data();
		$names      = [];

		foreach ( $currencies as $code => $data ) {
			$names[ $code ] = $data['name'];
		}

		return $names;
	}

	/**
	 * Get currency symbol.
	 *
	 * @param string $currency Currency code.
	 * @since 2.0.0
	 * @return string Currency symbol or empty string.
	 */
	public static function get_currency_symbol( $currency ) {
		if ( empty( $currency ) || ! is_string( $currency ) ) {
			return '';
		}

		$currency      = strtoupper( $currency );
		$currencies    = self::get_all_currencies_data();
		$currency_data = $currencies[ $currency ] ?? null;

		$symbol = ! empty( $currency_data ) ? $currency_data['symbol'] : '';
		return is_string( $symbol ) ? $symbol : '';
	}

	/**
	 * Get list of zero-decimal currencies.
	 *
	 * Zero-decimal currencies don't use decimal points in payment APIs.
	 * For these currencies, amounts are passed as-is without multiplying/dividing by 100.
	 *
	 * @since 2.0.0
	 * @return array<string> Array of zero-decimal currency codes.
	 */
	public static function get_zero_decimal_currencies() {
		$currencies         = self::get_all_currencies_data();
		$zero_decimal_codes = [];

		foreach ( $currencies as $code => $data ) {
			if ( 0 === $data['decimal_places'] ) {
				$zero_decimal_codes[] = $code;
			}
		}

		return $zero_decimal_codes;
	}

	/**
	 * Check if currency is zero-decimal.
	 *
	 * @param string $currency Currency code.
	 * @since 2.0.0
	 * @return bool True if zero-decimal currency.
	 */
	public static function is_zero_decimal_currency( $currency ) {
		if ( empty( $currency ) || ! is_string( $currency ) ) {
			return false;
		}

		$currency      = strtoupper( $currency );
		$currencies    = self::get_all_currencies_data();
		$currency_data = $currencies[ $currency ] ?? null;

		return $currency_data && 0 === $currency_data['decimal_places'];
	}

	/**
	 * Get all payment-related translatable strings for frontend use.
	 *
	 * This is the single source of truth for all payment UI strings.
	 * Each string has a unique key (slug) for easy reference in JavaScript.
	 *
	 * @since 2.0.0
	 * @return array<string, string> Array of translatable strings keyed by slug.
	 */
	public static function get_payment_strings() {
		return [
			'unknown_error'                     => __( 'An unknown error occurred. Please try again or contact the site administrator.', 'sureforms' ),
			// Payment validation messages.
			'payment_unavailable'               => __( 'Payment is currently unavailable. Please contact the site administrator.', 'sureforms' ),
			'payment_amount_not_configured'     => __( 'Payment is currently unavailable. Please contact the site administrator to configure the payment amount.', 'sureforms' ),
			'invalid_variable_amount'           => __( 'Invalid payment amount', 'sureforms' ),
			'amount_below_minimum'              => __( 'Payment amount must be at least {symbol}{amount}.', 'sureforms' ),
			'payment_required'                  => __( 'This form requires a payment. Please complete the payment and submit again.', 'sureforms' ),

			// Field mapping validation.
			'payment_name_not_mapped'           => __( 'Payment is currently unavailable. Please contact the site administrator to configure the customer name field.', 'sureforms' ),
			'payment_email_not_mapped'          => __( 'Payment is currently unavailable. Please contact the site administrator to configure the customer email field.', 'sureforms' ),
			'payment_name_required'             => __( 'Please enter your name.', 'sureforms' ),
			'payment_email_required'            => __( 'Please enter your email.', 'sureforms' ),

			// Payment processing messages.
			'payment_failed'                    => __( 'Payment failed', 'sureforms' ),
			'payment_successful'                => __( 'Payment successful', 'sureforms' ),
			'payment_could_not_be_completed'    => __( 'Unable to complete payment. Please try again or contact support.', 'sureforms' ),

			// Stripe decline codes - Card declined errors.
			'generic_decline'                   => __( 'Your card was declined. Please try a different payment method or contact your bank.', 'sureforms' ),
			'card_declined'                     => __( 'Your card was declined. Please try a different payment method or contact your bank.', 'sureforms' ),
			'insufficient_funds'                => __( 'Your card has insufficient funds. Please use a different payment method.', 'sureforms' ),
			'lost_card'                         => __( 'Your card was declined because it has been reported as lost. Please contact your bank.', 'sureforms' ),
			'stolen_card'                       => __( 'Your card was declined because it has been reported as stolen. Please contact your bank.', 'sureforms' ),
			'expired_card'                      => __( 'Your card has expired. Please use a different payment method.', 'sureforms' ),
			'pickup_card'                       => __( 'Your card was declined. Please contact your bank for more information.', 'sureforms' ),
			'restricted_card'                   => __( 'Your card was declined due to restrictions. Please contact your bank.', 'sureforms' ),
			'security_violation'                => __( 'Your card was declined due to a security violation. Please contact your bank.', 'sureforms' ),
			'service_not_allowed'               => __( 'Your card does not support this type of purchase. Please use a different payment method.', 'sureforms' ),
			'stop_payment_order'                => __( 'A stop payment order has been placed on this card. Please contact your bank.', 'sureforms' ),
			'testmode_decline'                  => __( 'A test card was used in a live environment. Please use a real card.', 'sureforms' ),
			'withdrawal_count_limit_exceeded'   => __( 'Your card has exceeded its withdrawal limit. Please contact your bank.', 'sureforms' ),
			'incorrect_cvc'                     => __( 'Your card\'s security code is incorrect. Please check and try again.', 'sureforms' ),
			'incorrect_number'                  => __( 'Your card number is incorrect. Please check and try again.', 'sureforms' ),
			'invalid_cvc'                       => __( 'Your card\'s security code is invalid. Please check and try again.', 'sureforms' ),
			'invalid_expiry_month'              => __( 'Your card\'s expiration month is invalid. Please check and try again.', 'sureforms' ),
			'invalid_expiry_year'               => __( 'Your card\'s expiration year is invalid. Please check and try again.', 'sureforms' ),
			'invalid_number'                    => __( 'Your card number is invalid. Please check and try again.', 'sureforms' ),
			'processing_error'                  => __( 'Unable to process card. Please try again.', 'sureforms' ),
			'reenter_transaction'               => __( 'Unable to process transaction. Please try again.', 'sureforms' ),
			'card_not_supported'                => __( 'Your card is not supported for this transaction. Please use a different payment method.', 'sureforms' ),
			'currency_not_supported'            => __( 'Your card does not support the currency used for this transaction. Please use a different payment method.', 'sureforms' ),
			'duplicate_transaction'             => __( 'A transaction with identical details was submitted recently. Please wait a moment and try again.', 'sureforms' ),
			'invalid_account'                   => __( 'The account associated with your card is invalid. Please contact your bank.', 'sureforms' ),
			'invalid_amount'                    => __( 'The payment amount is invalid. Please contact the site administrator.', 'sureforms' ),
			'issuer_not_available'              => __( 'Unable to reach card issuer. Please try again later.', 'sureforms' ),
			'merchant_blacklist'                => __( 'Your card was declined. Please contact your bank for more information.', 'sureforms' ),
			'new_account_information_available' => __( 'Your card information needs to be updated. Please contact your bank.', 'sureforms' ),
			'no_action_taken'                   => __( 'The card cannot be used for this transaction. Please contact your bank.', 'sureforms' ),
			'not_permitted'                     => __( 'The transaction is not permitted. Please contact your bank.', 'sureforms' ),
			'offline_pin_required'              => __( 'Your card requires offline PIN authentication. Please try again.', 'sureforms' ),
			'online_or_offline_pin_required'    => __( 'Your card requires PIN authentication. Please try again.', 'sureforms' ),
			'pin_try_exceeded'                  => __( 'You have exceeded the maximum number of PIN attempts. Please contact your bank.', 'sureforms' ),
			'revocation_of_all_authorizations'  => __( 'All authorizations for this card have been revoked. Please contact your bank.', 'sureforms' ),
			'revocation_of_authorization'       => __( 'The authorization for this transaction has been revoked. Please try again.', 'sureforms' ),
			'transaction_not_allowed'           => __( 'This transaction is not allowed. Please contact your bank.', 'sureforms' ),
			'try_again_later'                   => __( 'Unable to process transaction. Please try again later.', 'sureforms' ),
			'live_mode_test_card'               => __( 'Your card was declined. Your request was in live mode, but used a known test card.', 'sureforms' ),
			'test_mode_live_card'               => __( 'Your card was declined. Your request was in test mode, but used a non test card. For a list of valid test cards, visit: https://stripe.com/docs/testing.', 'sureforms' ),

			// Default values and placeholders.
			'sureforms_subscription'            => __( 'SureForms Subscription', 'sureforms' ),
			'sureforms_payment'                 => __( 'SureForms Payment', 'sureforms' ),
			'subscription_plan'                 => __( 'Subscription Plan', 'sureforms' ),
			'sureforms_customer'                => __( 'SureForms Customer', 'sureforms' ),
			'customer_example_email'            => 'customer@example.com', // Not translatable - example email.
			'amount_placeholder'                => __( 'Complete the form to view the amount.', 'sureforms' ),
			'failed_to_create_payment'          => __( 'Unable to create payment. Please contact support.', 'sureforms' ),
		];
	}

	/**
	 * Retrieve a user-friendly payment error message by error key.
	 *
	 * @param string $key Error key received from payment processing/Stripe.
	 *
	 * @since 2.0.0
	 * @return string Localized error message or a generic "Unknown error" message if not found.
	 */
	public static function get_error_message_by_key( $key ) {
		$messages = self::get_payment_strings();
		if ( isset( $messages[ $key ] ) ) {
			return $messages[ $key ];
		}
		return __( 'Unknown error', 'sureforms' );
	}

	/**
	 * Validate payment amount against stored form configuration.
	 *
	 * This function verifies that the payment amount and currency submitted
	 * match the configured values in the form's payment block settings.
	 * It handles both fixed and minimum amount validations for single and subscription payments.
	 *
	 * @since 2.2.2
	 * @param int|float $amount   Amount in smallest currency unit (e.g., cents for USD).
	 * @param string    $currency Currency code (e.g., 'usd', 'eur').
	 * @param int       $form_id  WordPress post ID of the form.
	 * @param string    $block_id    Block identifier for the payment block.
	 * @param string    $active_type Optional. 'one-time' or 'subscription' for "both" mode resolution.
	 * @return array {
	 *     Validation result.
	 *
	 *     @type bool   $valid   Whether the validation passed.
	 *     @type string $message Error message if validation failed, empty if valid.
	 * }
	 */
	public static function validate_payment_amount( $amount, $currency, $form_id, $block_id, $active_type = '' ) {
		// Retrieve block configuration from post meta.
		$block_config = Field_Validation::get_or_migrate_block_config_for_legacy_form( $form_id );

		// Check if block config exists.
		if ( empty( $block_config ) || ! is_array( $block_config ) ) {
			return [
				'valid'   => false,
				'message' => __( 'Invalid form configuration.', 'sureforms' ),
			];
		}

		// Check if payment block exists in configuration.
		if ( ! isset( $block_config[ $block_id ] ) || ! is_array( $block_config[ $block_id ] ) ) {
			return [
				'valid'   => false,
				'message' => __( 'Payment configuration not found for this form.', 'sureforms' ),
			];
		}

		$payment_config     = $block_config[ $block_id ];
		$global_currency    = strtolower( self::get_currency() );
		$submitted_currency = strtolower( $currency );
		if ( $global_currency !== $submitted_currency ) {
			return [
				'valid'   => false,
				/* translators: 1: expected currency, 2: received currency */
				'message' => sprintf( __( 'Currency mismatch: expected %1$s, received %2$s.', 'sureforms' ), strtoupper( $global_currency ), strtoupper( $submitted_currency ) ),
			];
		}

		// Reject when the requested flow (one-time vs subscription) is not allowed by
		// the form's stored payment_type. "both" mode allows either flow; pure modes
		// allow only their matching flow. Without this guard, an attacker could call
		// the wrong intent-creation route on a pure-subscription form and pay once for
		// what should be a recurring charge (or vice versa).
		$payment_type = isset( $payment_config['payment_type'] ) && is_string( $payment_config['payment_type'] ) ? $payment_config['payment_type'] : 'one-time';
		if ( ! empty( $active_type ) && 'both' !== $payment_type && $active_type !== $payment_type ) {
			return [
				'valid'   => false,
				'message' => __( 'Payment type does not match the form configuration.', 'sureforms' ),
			];
		}

		// BOTH MODE: when payment_type is 'both', resolve the correct per-type
		// config (amount_type, fixed_amount, minimum_amount, variable_amount_field)
		// based on which flow the user actually chose (one-time vs subscription).
		$resolved_config = self::resolve_payment_config_for_active_type( $payment_config, $active_type );

		// Get amount type (fixed or minimum).
		$amount_type = $resolved_config['amount_type'] ?? 'fixed';

		// Fail closed on any amount type the validators do not implement. Only 'fixed'
		// and 'variable' have a server-side amount check; without this guard an
		// unrecognised stored amount_type falls through to the "validation passed"
		// return below and accepts any submitted amount.
		if ( ! in_array( $amount_type, self::SUPPORTED_AMOUNT_TYPES, true ) ) {
			return [
				'valid'   => false,
				'message' => __( 'Unsupported payment amount type.', 'sureforms' ),
			];
		}

		// Validate based on amount type.
		if ( 'fixed' === $amount_type ) {
			// Fixed amount validation - must match exactly.
			$configured_amount = isset( $resolved_config['fixed_amount'] ) ? floatval( $resolved_config['fixed_amount'] ) : 10.00;

			// Allow small floating point difference (0.01) due to rounding.
			if ( abs( $amount - $configured_amount ) > 0.01 ) {
				return [
					'valid'   => false,
					/* translators: 1: expected amount with currency */
					'message' => sprintf( __( 'Payment amount must be exactly %1$s.', 'sureforms' ), $configured_amount . ' ' . strtoupper( $currency ) ),
				];
			}
		} elseif ( 'variable' === $amount_type ) {
			// Minimum amount validation - must be >= minimum.
			$minimum_amount = isset( $resolved_config['minimum_amount'] ) ? floatval( $resolved_config['minimum_amount'] ) : 0;

			if ( $amount < $minimum_amount ) {
				return [
					'valid'   => false,
					/* translators: 1: minimum amount with currency */
					'message' => sprintf( __( 'Payment amount must be at least %1$s.', 'sureforms' ), $minimum_amount . ' ' . strtoupper( $currency ) ),
				];
			}

			// Validate dynamic amount from dropdown/multi-choice field.
			$dynamic_amount_validation = self::validate_dynamic_amount_field(
				$resolved_config,
				$block_config,
				$amount,
				$currency
			);

			if ( null !== $dynamic_amount_validation ) {
				return $dynamic_amount_validation;
			}
		}

		// Validation passed.
		return [
			'valid'   => true,
			'message' => '',
		];
	}

	/**
	 * Store payment intent metadata in transient for verification.
	 *
	 * Stores payment intent details temporarily to verify that the payment intent
	 * was created through our system and hasn't been tampered with.
	 *
	 * @since 2.2.2
	 * @param string               $block_id          Block identifier.
	 * @param string               $payment_intent_id Payment intent ID from Stripe.
	 * @param array<string, mixed> $metadata          Payment metadata to store.
	 * @return bool True on success, false on failure.
	 */
	public static function store_payment_intent_metadata( $block_id, $payment_intent_id, $metadata ) {
		if ( empty( $block_id ) || empty( $payment_intent_id ) ) {
			return false;
		}

		// Create transient key: srfm_pi_{block_id}_{payment_intent_id}.
		$transient_key = 'srfm_pi_' . sanitize_key( $block_id ) . '_' . sanitize_key( $payment_intent_id );

		// Add timestamp to metadata.
		$metadata['created_at'] = time();

		// Store for 1 hour (3600 seconds).
		return set_transient( $transient_key, $metadata, 3600 );
	}

	/**
	 * Verify payment intent and validate amount.
	 *
	 * Verifies that the payment intent was created through our system and validates
	 * the payment amount matches the expected amount based on form configuration.
	 *
	 * @since 2.3.0
	 * @param string               $block_id          Block identifier.
	 * @param string               $payment_intent_id Payment intent ID from Stripe.
	 * @param array<string, mixed> $form_data         Submitted form data.
	 * @param string               $active_type       Optional. 'one-time' or 'subscription' for "both" mode resolution.
	 * @return array {
	 *     Verification result.
	 *
	 *     @type bool   $valid   Whether verification passed.
	 *     @type string $message Error message if verification failed, empty if valid.
	 * }
	 */
	public static function verify_payment_intent( $block_id, $payment_intent_id, $form_data, $active_type = '' ) {
		// Get form ID from form data for verification.
		$form_id = isset( $form_data['form-id'] ) && ! empty( $form_data['form-id'] ) && is_numeric( $form_data['form-id'] ) ? intval( $form_data['form-id'] ) : 0;

		// Validate required parameters.
		if ( empty( $block_id ) || empty( $payment_intent_id ) || empty( $form_id ) ) {
			return [
				'valid'   => false,
				'message' => __( 'Invalid payment verification parameters.', 'sureforms' ),
			];
		}

		// Verify payment intent was created through our system.
		$transient_key = 'srfm_pi_' . sanitize_key( $block_id ) . '_' . sanitize_key( $payment_intent_id );
		$metadata      = get_transient( $transient_key );

		if ( empty( $metadata ) || ! is_array( $metadata ) ) {
			return [
				'valid'   => false,
				'message' => __( 'Payment verification failed. Invalid payment intent.', 'sureforms' ),
			];
		}

		// An intent is valid only on the form and block it was created for: duplicated
		// forms share payment block IDs, so the transient key alone does not identify
		// the form. Metadata without this binding cannot be trusted and needs a new intent.
		// The block ID is compared through sanitize_key(), the normalisation the key uses.
		$stored_form_id  = isset( $metadata['form_id'] ) && is_numeric( $metadata['form_id'] ) ? intval( $metadata['form_id'] ) : 0;
		$stored_block_id = isset( $metadata['block_id'] ) && is_string( $metadata['block_id'] ) ? sanitize_key( $metadata['block_id'] ) : '';
		$request_block   = sanitize_key( $block_id );
		if ( $stored_form_id <= 0 || $stored_form_id !== $form_id || '' === $stored_block_id || $request_block !== $stored_block_id ) {
			return [
				'valid'   => false,
				'message' => __( 'Payment verification failed. Invalid payment intent.', 'sureforms' ),
			];
		}

		// The submit path must name its flow (one-time vs subscription), and that flow must
		// be the one validated at intent-creation time. Metadata written without an
		// active_type (SureForms Pro 2.12.2 and earlier PayPal) has no stored flow to compare;
		// it is still bound by the form/block check above and the payment_type check below.
		$stored_active_type = isset( $metadata['active_type'] ) && is_string( $metadata['active_type'] ) ? $metadata['active_type'] : '';
		if ( empty( $active_type ) || ( '' !== $stored_active_type && $active_type !== $stored_active_type ) ) {
			return [
				'valid'   => false,
				'message' => __( 'Payment verification failed. Payment type mismatch.', 'sureforms' ),
			];
		}

		// The form's current payment_type must still permit that flow ("both" permits
		// either), mirroring validate_payment_amount(). A block missing from the config
		// is rejected by validate_payment_intent_amount() below.
		$block_config = Field_Validation::get_or_migrate_block_config_for_legacy_form( $form_id );
		if ( is_array( $block_config ) && isset( $block_config[ $block_id ] ) && is_array( $block_config[ $block_id ] ) ) {
			$payment_type = isset( $block_config[ $block_id ]['payment_type'] ) && is_string( $block_config[ $block_id ]['payment_type'] ) ? $block_config[ $block_id ]['payment_type'] : 'one-time';
			if ( 'both' !== $payment_type && $active_type !== $payment_type ) {
				return [
					'valid'   => false,
					'message' => __( 'Payment type does not match the form configuration.', 'sureforms' ),
				];
			}
		}

		$payment_amount = isset( $metadata['amount'] ) && ! empty( $metadata['amount'] ) && is_numeric( $metadata['amount'] ) ? floatval( $metadata['amount'] ) : 0;

		// Validate payment amount matches configuration.
		$amount_validation = self::validate_payment_intent_amount( $block_id, $form_id, $form_data, $payment_amount, $active_type );

		if ( false === $amount_validation['valid'] ) {
			return $amount_validation;
		}

		// Verification passed.
		return [
			'valid'   => true,
			'message' => '',
		];
	}

	/**
	 * Validate an arbitrary amount against the form's server-side payment configuration.
	 *
	 * Public wrapper around the amount validator so the submission flow can re-check the amount
	 * Stripe actually charged (defense-in-depth) — not only the amount recorded when the intent was
	 * created.
	 *
	 * @param string               $block_id    Block identifier.
	 * @param int                  $form_id     Form post ID.
	 * @param array<string, mixed> $form_data   Submitted form data.
	 * @param float                $amount      Amount to validate (decimal, in the form currency).
	 * @param string               $active_type Optional. 'one-time' or 'subscription' for "both" mode resolution.
	 * @since 2.11.1
	 * @return array<string, mixed> Validation result with 'valid' (bool) and 'message' (string) keys.
	 */
	public static function validate_amount_against_config( $block_id, $form_id, $form_data, $amount, $active_type = '' ) {
		return self::validate_payment_intent_amount( $block_id, $form_id, $form_data, $amount, $active_type );
	}

	/**
	 * Delete payment intent metadata from transient.
	 *
	 * Cleans up stored metadata after successful payment verification.
	 *
	 * @since 2.2.2
	 * @param string $block_id          Block identifier.
	 * @param string $payment_intent_id Payment intent ID from Stripe.
	 * @return bool True on success, false on failure.
	 */
	public static function delete_payment_intent_metadata( $block_id, $payment_intent_id ) {
		if ( empty( $block_id ) || empty( $payment_intent_id ) ) {
			return false;
		}

		// Create transient key: srfm_pi_{block_id}_{payment_intent_id}.
		$transient_key = 'srfm_pi_' . sanitize_key( $block_id ) . '_' . sanitize_key( $payment_intent_id );

		return delete_transient( $transient_key );
	}

	/**
	 * Get currency sign position.
	 *
	 * @since 2.5.1
	 * @return string Currency sign position ('left', 'right', 'left_space', 'right_space').
	 */
	public static function get_currency_sign_position() {
		$result = self::get_global_setting( 'currency_sign_position', 'left' );

		return ! empty( $result ) && is_string( $result ) ? $result : 'left';
	}

	/**
	 * Get a submitted form value by field slug.
	 *
	 * Matches the slug of the SureForms field-name convention `{block}-{block_id}-lbl-{label}-{slug}`
	 * exactly, regardless of block type. Used to resolve `{form:slug}` tokens when recomputing a
	 * calculation server-side. Returns null unless exactly one submitted key carries the slug.
	 *
	 * @param string       $slug      The field slug to look up.
	 * @param array<mixed> $form_data Submitted form data.
	 * @since 2.11.1
	 * @return mixed|null The submitted value, or null when not found or ambiguous.
	 */
	public static function get_submitted_value_by_slug( $slug, $form_data ) {
		if ( empty( $slug ) || ! is_string( $slug ) || ! is_array( $form_data ) ) {
			return null;
		}

		$submitted_value = null;
		$matches         = 0;
		foreach ( $form_data as $field_key => $field_value ) {
			if ( Field_Validation::get_slug_from_key( $field_key ) === $slug ) {
				$submitted_value = $field_value;
				++$matches;
			}
		}

		return 1 === $matches ? $submitted_value : null;
	}

	/**
	 * Get the payment methods a payment block can actually offer.
	 *
	 * The block's enabled methods intersected with the methods that are registered
	 * and connected. Shared with Payment_Markup so the renderer and the submission
	 * guard can never disagree about whether a payment field is usable.
	 *
	 * @param array<mixed> $attrs Payment block attributes.
	 *
	 * @since 2.12.3
	 * @return array<string, mixed> Usable payment methods, keyed by method ID.
	 */
	public static function get_registered_payment_methods( $attrs ) {
		$methods         = [];
		$attrs           = is_array( $attrs ) ? $attrs : [];
		$enabled_methods = isset( $attrs['paymentMethods'] ) && is_array( $attrs['paymentMethods'] ) ? $attrs['paymentMethods'] : [ 'stripe' ];

		// Filter to get method configurations - start with Stripe as default.
		$available_methods = apply_filters(
			'srfm_payment_methods_registry',
			[
				'stripe' => [
					'id'              => 'stripe',
					'label'           => __( 'Stripe', 'sureforms' ),
					'description'     => __( 'Pay with credit or debit card', 'sureforms' ),
					'icon'            => 'credit-card',
					'enabled'         => Stripe_Helper::is_stripe_connected(),
					'container_class' => 'srfm-stripe-payment-element',
				],
			]
		);

		// Filter enabled methods.
		foreach ( $enabled_methods as $method_id ) {
			// Registry keys are method-id strings; any other element is skipped.
			if ( is_string( $method_id ) && is_array( $available_methods ) && isset( $available_methods[ $method_id ] ) && ! empty( $available_methods[ $method_id ]['enabled'] ) ) {
				$methods[ $method_id ] = $available_methods[ $method_id ];
			}
		}

		return $methods;
	}

	/**
	 * Whether any registered payment method is connected on this site.
	 *
	 * @since 2.14.6
	 * @return bool
	 */
	public static function has_connected_payment_method() {
		$methods = apply_filters( 'srfm_payment_methods_registry', [] );
		$keys    = array_merge( [ 'stripe' ], is_array( $methods ) ? array_keys( $methods ) : [] );

		return ! empty( self::get_registered_payment_methods( [ 'paymentMethods' => $keys ] ) );
	}

	/**
	 * Whether a payment block of a form offers no connected payment method.
	 *
	 * @param int    $form_id  Form ID.
	 * @param string $block_id Payment block ID.
	 *
	 * @since 2.14.6
	 * @return bool
	 */
	public static function is_payment_block_unavailable( $form_id, $block_id ) {
		$form   = get_post( absint( $form_id ) );
		$fields = $form instanceof \WP_Post ? self::collect_conditional_fields( parse_blocks( $form->post_content ) ) : [];

		return isset( $fields[ $block_id ] ) && empty( self::get_registered_payment_methods( $fields[ $block_id ]['attrs'] ) );
	}

	/**
	 * Whether a payment block must be satisfied before its form can be submitted.
	 *
	 * Mirrors Payment_Markup::markup(). A block with no connected payment method
	 * renders a notice and blocks the form, whatever its field mappings are. A block
	 * whose customer field mappings are missing renders nothing, so it cannot be
	 * required on submit.
	 *
	 * @param array<mixed> $attrs Payment block attributes.
	 *
	 * @since 2.12.3
	 * @since 2.14.6 True for a block with no connected payment method.
	 * @return bool True when the block renders a payment field or the unavailable notice.
	 */
	public static function is_payment_field_active( $attrs ) {
		if ( ! is_array( $attrs ) ) {
			return false;
		}

		// No payment can be taken, so the form must not be accepted without one.
		if ( empty( self::get_registered_payment_methods( $attrs ) ) ) {
			return true;
		}

		// Customer field mappings, including the legacy subscriptionPlan fallbacks.
		$subscription_plan = isset( $attrs['subscriptionPlan'] ) && is_array( $attrs['subscriptionPlan'] ) ? $attrs['subscriptionPlan'] : [];
		$email_field       = ! empty( $attrs['customerEmailField'] ) ? $attrs['customerEmailField'] : ( $subscription_plan['customer_email'] ?? '' );

		if ( empty( $email_field ) ) {
			return false;
		}

		$payment_type = ! empty( $attrs['paymentType'] ) && is_string( $attrs['paymentType'] ) ? $attrs['paymentType'] : 'one-time';

		// A subscription path also needs the customer name mapping.
		if ( in_array( $payment_type, [ 'subscription', 'both' ], true ) ) {
			$name_field = ! empty( $attrs['customerNameField'] ) ? $attrs['customerNameField'] : ( $subscription_plan['customer_name'] ?? '' );

			if ( empty( $name_field ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get the block IDs of payment fields a submission of this form must pay for.
	 *
	 * Derived from the stored form, never from what the client submitted. Blocks that
	 * render nothing (see is_payment_field_active()) are excluded. A block under
	 * conditional logic is excluded only when its stored rules, evaluated against
	 * $form_data, hide it — a hidden payment field submits no payment value. A rule
	 * that cannot be evaluated here keeps the block required, and so does every
	 * conditional block when no $form_data is given.
	 *
	 * @param int               $form_id   Form ID.
	 * @param array<mixed>|null $form_data Submitted form data the rules are evaluated against.
	 *
	 * @since 2.12.3
	 * @since 2.14.3 Added the `$form_data` parameter.
	 * @return array<string> Block IDs that require a verified payment.
	 */
	public static function get_required_payment_block_ids( $form_id, $form_data = null ) {
		// absint(), matching Submit_Token::verify()'s normalisation in
		// Form_Submit::submit_form_permissions_check(). get_integer_value() would keep a
		// negative id and bail below, so the guard would resolve a different form from
		// the one the submit token authorised.
		$form_id = absint( $form_id );
		$form    = $form_id > 0 ? get_post( $form_id ) : null;

		if ( ! $form instanceof \WP_Post || '' === $form->post_content ) {
			return [];
		}

		$blocks    = parse_blocks( $form->post_content );
		$block_ids = self::collect_active_payment_block_ids( $blocks );

		if ( empty( $block_ids ) ) {
			return [];
		}

		// Drop blocks that conditional logic hides for this submission.
		$rules_by_block = is_array( $form_data ) ? self::get_conditional_logic_rules( $form_id ) : [];
		if ( is_array( $form_data ) && ! empty( $rules_by_block ) ) {
			$fields = self::collect_conditional_fields( $blocks );

			foreach ( $rules_by_block as $conditional_id => $rules ) {
				if ( self::is_hidden_by_conditional_rules( $rules, $form_data, $fields ) ) {
					unset( $block_ids[ $conditional_id ] );
				}
			}
		}

		/**
		 * Filters the payment block IDs that require a verified payment on submit.
		 *
		 * Lets add-ons that can evaluate their own visibility rules server-side add or
		 * remove blocks — e.g. re-adding a conditionally shown payment field once the
		 * rule is known to have matched.
		 *
		 * @since 2.12.3
		 * @since 2.14.3 Added the `$form_data` parameter.
		 *
		 * @param array<string>     $block_ids Block IDs requiring a verified payment.
		 * @param int               $form_id   Form ID.
		 * @param array<mixed>|null $form_data Submitted form data, null when none was given.
		 */
		$block_ids = apply_filters( 'srfm_required_payment_block_ids', array_keys( $block_ids ), $form_id, $form_data );

		return is_array( $block_ids ) ? $block_ids : [];
	}

	/**
	 * Resolve the WordPress user associated with a payment record.
	 *
	 * Resolution order:
	 *  1. The linked entry's `user_id` (set when a logged-in user submitted the form).
	 *  2. A user matching the payment's `customer_email`.
	 *  3. `0` for guest checkouts where no WordPress user can be resolved.
	 *
	 * @param array<string, mixed> $payment Payment record (a `sureforms_payments` row).
	 * @return int Resolved WordPress user ID, or 0 when none can be determined.
	 * @since 2.12.0
	 */
	public static function resolve_payment_user( $payment ) {
		if ( ! is_array( $payment ) ) {
			return 0;
		}

		// 1. Prefer the user_id stored on the linked entry.
		$entry_id = ! empty( $payment['entry_id'] ) && is_numeric( $payment['entry_id'] ) ? intval( $payment['entry_id'] ) : 0;
		if ( $entry_id > 0 ) {
			$entry = Entries::get( $entry_id );
			if ( is_array( $entry ) && ! empty( $entry['user_id'] ) && is_numeric( $entry['user_id'] ) ) {
				$user_id = intval( $entry['user_id'] );
				if ( $user_id > 0 ) {
					return $user_id;
				}
			}
		}

		// 2. Fall back to a user matching the customer email.
		//
		// The customer email comes from the submitted payment data and is not a
		// verified identity claim, so matching a guest payment to the account that
		// owns that email attributes the payment to a user who may not have made it.
		// This match defaults to true to preserve existing behaviour; a site whose
		// payment-lifecycle hook consumers (membership, LMS, etc.) grant or revoke
		// access by the context user_id should return false here so guest payments
		// resolve to 0, as the hook contract documents.
		//
		// @since 2.14.0
		// @param bool                 $match_by_email Whether to resolve a guest payment to the account owning customer_email.
		// @param array<string, mixed> $payment        The payment record.
		$match_by_email = (bool) apply_filters( 'srfm_resolve_guest_payment_user_by_email', true, $payment );
		$customer_email = $match_by_email && ! empty( $payment['customer_email'] ) && is_string( $payment['customer_email'] ) ? sanitize_email( $payment['customer_email'] ) : '';
		if ( ! empty( $customer_email ) ) {
			$user = get_user_by( 'email', $customer_email );
			if ( $user instanceof \WP_User ) {
				return intval( $user->ID );
			}
		}

		// 3. Guest checkout — no resolvable WordPress user.
		return 0;
	}

	/**
	 * Build the standard context array passed alongside payment-lifecycle actions.
	 *
	 * Gives consumers (membership, LMS and other plugins) a consistent, resolved
	 * snapshot of who paid and through which form/gateway, without each consumer
	 * having to re-derive it from the raw payment row.
	 *
	 * @param array<string, mixed> $payment Payment record (a `sureforms_payments` row).
	 * @return array{form_id:int, entry_id:int, user_id:int, customer_email:string, type:string, gateway:string, mode:string} Resolved payment context.
	 * @since 2.12.0
	 */
	public static function build_payment_context( $payment ) {
		$payment = is_array( $payment ) ? $payment : [];

		return [
			'form_id'        => ! empty( $payment['form_id'] ) && is_numeric( $payment['form_id'] ) ? intval( $payment['form_id'] ) : 0,
			'entry_id'       => ! empty( $payment['entry_id'] ) && is_numeric( $payment['entry_id'] ) ? intval( $payment['entry_id'] ) : 0,
			'user_id'        => self::resolve_payment_user( $payment ),
			'customer_email' => ! empty( $payment['customer_email'] ) && is_string( $payment['customer_email'] ) ? sanitize_email( $payment['customer_email'] ) : '',
			'type'           => ! empty( $payment['type'] ) && is_string( $payment['type'] ) ? sanitize_text_field( $payment['type'] ) : '',
			'gateway'        => ! empty( $payment['gateway'] ) && is_string( $payment['gateway'] ) ? sanitize_text_field( $payment['gateway'] ) : '',
			'mode'           => ! empty( $payment['mode'] ) && is_string( $payment['mode'] ) ? sanitize_text_field( $payment['mode'] ) : '',
		];
	}

	/**
	 * Validate dynamic amount field from dropdown or multi-choice.
	 *
	 * @param array<string, mixed> $payment_config Payment block configuration.
	 * @param array<string, mixed> $block_config  All block configurations.
	 * @param float                $submitted_amount_decimal Submitted amount in decimal.
	 * @param string               $currency Currency code.
	 * @return array|null Validation result array or null if validation passes.
	 * @since 2.3.0
	 */
	/**
	 * Recursively collect the block IDs of payment blocks a submission must satisfy.
	 *
	 * Recurses into innerBlocks and expands core/block reusable/synced patterns, so a
	 * payment block that renders from inside a pattern is still required. The payment
	 * block sets "reusable": false, so reaching that state needs imported or
	 * hand-authored post_content rather than the editor — but a payment field that
	 * renders and is not required is exactly the hole this guard exists to close.
	 *
	 * @param array<mixed>     $blocks       Parsed blocks from parse_blocks().
	 * @param array<int, true> $visited_refs Reusable-block post IDs already expanded,
	 *                                       keyed by ID — guards against reference cycles.
	 *
	 * @since 2.12.3
	 * @return array<string,true> Active payment block IDs, keyed by block ID.
	 */
	private static function collect_active_payment_block_ids( $blocks, &$visited_refs = [] ) {
		$block_ids = [];

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];

			// Core renders nothing for a hidden block (WordPress 6.9+). Only the payment
			// block's own setting counts: Pro's conversational forms still render a
			// payment block inside a hidden wrapper, so that one stays required.
			if ( 'srfm/payment' === ( $block['blockName'] ?? '' )
				&& false === ( $attrs['metadata']['blockVisibility'] ?? null )
				&& false !== has_filter( 'render_block', 'wp_render_block_visibility_support' )
			) {
				continue;
			}

			if ( 'srfm/payment' === ( $block['blockName'] ?? '' )
				&& ! empty( $attrs['block_id'] )
				&& is_scalar( $attrs['block_id'] )
				&& self::is_payment_field_active( $attrs )
			) {
				$block_ids[ Helper::get_string_value( $attrs['block_id'] ) ] = true;
			}

			if ( isset( $block['blockName'] ) && 'core/block' === $block['blockName'] && ! empty( $attrs['ref'] ) && is_scalar( $attrs['ref'] ) ) {
				$ref = absint( $attrs['ref'] );

				if ( $ref && ! isset( $visited_refs[ $ref ] ) ) {
					$visited_refs[ $ref ] = true;
					$ref_post             = get_post( $ref );

					if ( $ref_post instanceof \WP_Post && 'wp_block' === $ref_post->post_type && '' !== $ref_post->post_content ) {
						$block_ids += self::collect_active_payment_block_ids( parse_blocks( $ref_post->post_content ), $visited_refs );
					}
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block_ids += self::collect_active_payment_block_ids( $block['innerBlocks'], $visited_refs );
			}
		}

		return $block_ids;
	}

	/**
	 * Get the actionable conditional logic rules of a form, grouped by block ID.
	 *
	 * Field visibility rules live in the `_srfm_conditional_logic` post meta, keyed by
	 * block ID. A payment field under such a rule may legitimately be hidden at submit
	 * time.
	 *
	 * @param int $form_id Form ID.
	 *
	 * @since 2.12.3
	 * @since 2.14.3 Returns the rules, keyed by block ID, instead of the block IDs.
	 * @return array<string, array<int, array<mixed>>> Actionable rules, keyed by block ID.
	 */
	private static function get_conditional_logic_rules( $form_id ) {
		// Only exempt when conditional logic can actually hide anything. The rules are
		// applied in the browser by the add-on that registers this meta; without it
		// nothing hides, so a stale rule (e.g. written by a form importer on a site that
		// never had the add-on) must not buy a payment block an exemption.
		if ( ! registered_meta_key_exists( 'post', '_srfm_conditional_logic', SRFM_FORMS_POST_TYPE ) ) {
			return [];
		}

		$conditional_logic = get_post_meta( $form_id, '_srfm_conditional_logic', true );

		if ( ! is_array( $conditional_logic ) ) {
			return [];
		}

		$rules = [];

		foreach ( $conditional_logic as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			foreach ( $item as $block_id => $rule ) {
				// Not an is_string() check: PHP casts an all-digit array key to int.
				$block_id = (string) $block_id;

				if ( '' === $block_id ) {
					continue;
				}

				// An actionable rule only — a rule with no conditions can never match, so
				// the field's visibility is never altered and payment stays required.
				if ( self::has_actionable_conditional_rule( $rule ) ) {
					$rules[ $block_id ][] = $rule;
				}
			}
		}

		return $rules;
	}

	/**
	 * Whether a stored conditional-logic rule can actually change a field's visibility.
	 *
	 * Both `show` and `hide` actions can leave the field hidden for a given submission
	 * (show = hidden until the conditions match, hide = visible until they match), so the
	 * action itself is not the discriminator — the presence of at least one real condition
	 * is. Empty or malformed rules are left behind by editor cleanup and must not exempt
	 * a payment block.
	 *
	 * @param mixed $rule Stored rule for a single block.
	 *
	 * @since 2.12.3
	 * @return bool True when the rule carries at least one condition.
	 */
	private static function has_actionable_conditional_rule( $rule ) {
		if ( ! is_array( $rule ) || empty( $rule['action'] ) || empty( $rule['logic'] ) || ! is_array( $rule['logic'] ) ) {
			return false;
		}

		foreach ( $rule['logic'] as $conditions ) {
			if ( ! is_array( $conditions ) ) {
				continue;
			}

			foreach ( $conditions as $condition ) {
				if ( is_array( $condition ) && ! empty( $condition['field'] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a block's conditional-logic rules hide it for the submitted values.
	 *
	 * Every rule stored for the block must resolve to hidden. A rule whose outcome
	 * cannot be determined server-side counts as visible, so the block stays required.
	 *
	 * @param array<int, array<mixed>>                                $rules     Actionable rules stored for one block.
	 * @param array<mixed>                                            $form_data Submitted form data.
	 * @param array<string, array{name: string, attrs: array<mixed>}> $fields    The form's blocks, keyed by block ID.
	 *
	 * @since 2.14.3
	 * @return bool True only when every rule resolves to hidden.
	 */
	private static function is_hidden_by_conditional_rules( $rules, $form_data, $fields ) {
		foreach ( $rules as $rule ) {
			$matched = is_array( $rule['logic'] ) ? self::evaluate_conditional_logic( $rule['logic'], $form_data, $fields ) : null;

			if ( null === $matched ) {
				return false;
			}

			// `show` hides the block until the conditions match; `hide` hides it once they do.
			$hidden = 'show' === $rule['action'] ? ! $matched : ( 'hide' === $rule['action'] && $matched );

			if ( ! $hidden ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Evaluate a rule's condition groups the way SureForms Pro does in the browser.
	 *
	 * Groups are OR'ed and the conditions inside a group are AND'ed. A condition that
	 * cannot be evaluated leaves the outcome unknown unless another condition settles it.
	 *
	 * @param array<mixed>                                            $logic     Condition groups.
	 * @param array<mixed>                                            $form_data Submitted form data.
	 * @param array<string, array{name: string, attrs: array<mixed>}> $fields    The form's blocks, keyed by block ID.
	 *
	 * @since 2.14.3
	 * @return bool|null Whether the conditions match, null when that cannot be determined.
	 */
	private static function evaluate_conditional_logic( $logic, $form_data, $fields ) {
		$result = false;

		foreach ( $logic as $group ) {
			if ( ! is_array( $group ) ) {
				return null;
			}

			$group_result = true;

			foreach ( $group as $condition ) {
				$matched = self::evaluate_conditional_condition( $condition, $form_data, $fields );

				if ( false === $matched ) {
					$group_result = false;
					break;
				}

				if ( null === $matched ) {
					$group_result = null;
				}
			}

			if ( true === $group_result ) {
				return true;
			}

			if ( null === $group_result ) {
				$result = null;
			}
		}

		return $result;
	}

	/**
	 * Evaluate one stored condition against the submitted value of its field.
	 *
	 * The field's value is read the way the browser reads it (see
	 * get_conditional_field_value()). When that reading has several candidates and they
	 * disagree, or an operator or value cannot be evaluated, the result is null, so it
	 * never exempts a payment block.
	 *
	 * @param mixed                                                   $condition Stored condition.
	 * @param array<mixed>                                            $form_data Submitted form data.
	 * @param array<string, array{name: string, attrs: array<mixed>}> $fields    The form's blocks, keyed by block ID.
	 *
	 * @since 2.14.3
	 * @return bool|null Whether the condition holds, null when it cannot be evaluated.
	 */
	private static function evaluate_conditional_condition( $condition, $form_data, $fields ) {
		if ( ! is_array( $condition ) || empty( $condition['field'] ) || ! is_string( $condition['field'] ) || ! isset( $condition['operator'] ) || ! is_string( $condition['operator'] ) ) {
			return null;
		}

		$readings = self::get_conditional_field_value( $condition['field'], $form_data, $fields );

		if ( null === $readings ) {
			return null;
		}

		$result = null;

		foreach ( $readings as $index => $field ) {
			$matched = self::match_conditional_value( $condition['operator'], $condition['value'] ?? '', $field, $fields[ $condition['field'] ] ?? null );

			if ( null === $matched || ( 0 !== $index && $matched !== $result ) ) {
				return null;
			}

			$result = $matched;
		}

		return $result;
	}

	/**
	 * Apply one operator of SureForms Pro's browser evaluator (conditional-logic.js
	 * `evaluateCondition()`) to a field value.
	 *
	 * @param string                                        $operator Stored operator.
	 * @param mixed                                         $value    Stored condition value.
	 * @param string                                        $field    The field's value as the browser reads it.
	 * @param array{name: string, attrs: array<mixed>}|null $block    The field's block, null when the form has none.
	 *
	 * @since 2.14.3
	 * @return bool|null Whether the condition holds, null when it cannot be evaluated.
	 */
	private static function match_conditional_value( $operator, $value, $field, $block ) {
		// Multi-choice and dropdown fields submit several answers joined by " | ".
		$answers = false !== strpos( $field, ' | ' ) ? array_map( 'trim', explode( ' | ', $field ) ) : [ trim( $field ) ];

		if ( 'in' === $operator || '!in' === $operator ) {
			if ( ! is_array( $value ) && ! is_string( $value ) ) {
				return null;
			}

			$found = false;
			foreach ( $answers as $answer ) {
				if ( is_array( $value ) ? in_array( $answer, $value, true ) : ( '' === $answer || false !== strpos( $value, $answer ) ) ) {
					$found = true;
					break;
				}
			}

			return 'in' === $operator ? $found : ! $found;
		}

		if ( ! is_scalar( $value ) ) {
			return null;
		}

		$value = (string) $value;

		switch ( $operator ) {
			case '==':
				return $field === $value || ( count( $answers ) > 1 && in_array( $value, $answers, true ) );
			case '!=':
				return $field !== $value && ! ( count( $answers ) > 1 && in_array( $value, $answers, true ) );
			case 'null':
				return '' === $field;
			case '!null':
				return '' !== $field;
			case 'includes':
				return '' === $value || false !== strpos( $field, $value );
			case '!includes':
				return '' !== $value && false === strpos( $field, $value );
			case 'startWith':
				return 0 === strncmp( $field, $value, strlen( $value ) );
			case 'endWith':
				return '' === $value || substr( $field, -strlen( $value ) ) === $value;
			case 'isChecked':
				// A checkbox or GDPR field reads as "true" or "false".
				return 'true' === $field;
			case '!isChecked':
				return 'false' === $field;
			case 'isSelected':
				return '' !== trim( $field );
			case '!isSelected':
				return '' === trim( $field );
			case 'matchesPattern':
			case 'doesNotMatchPattern':
				$matched = self::match_conditional_pattern( $value, $field );

				return null === $matched ? null : ( 'matchesPattern' === $operator ) === $matched;
			case 'datePickerIs':
			case 'timePickerIs':
			case 'isBefore':
			case 'isAfter':
			case 'isOnOrBefore':
			case 'isOnOrAfter':
				return self::match_conditional_datetime( $operator, $value, $field, $block );
			case '>':
			case '>=':
			case '<':
			case '<=':
				$left  = self::to_conditional_number( $field );
				$right = self::to_conditional_number( $value );

				if ( null === $left || null === $right ) {
					return null;
				}

				if ( '>' === $operator ) {
					return $left > $right;
				}
				if ( '>=' === $operator ) {
					return $left >= $right;
				}

				return '<' === $operator ? $left < $right : $left <= $right;
			case 'between':
				$range = array_map( 'trim', explode( ',', $value ) );
				$left  = self::to_conditional_number( $field );
				$min   = self::to_conditional_number( $range[0] );
				$max   = isset( $range[1] ) ? self::to_conditional_number( $range[1] ) : null;

				if ( 2 !== count( $range ) || null === $left || null === $min || null === $max ) {
					return null;
				}

				return $left >= $min && $left <= $max;
		}

		return null;
	}

	/**
	 * Test a value against a stored pattern, as `new RegExp( pattern ).test( value )` does.
	 *
	 * `(*UTF)` reads the value as UTF-8 without `u`'s Unicode properties, so `\d` and `\w`
	 * stay ASCII as in JavaScript, and `D` keeps `$` at the very end of the value. A
	 * pattern with group syntax JavaScript rejects, a pattern PCRE cannot compile, or a
	 * match it gives up on, is unknown.
	 *
	 * @param string $pattern Stored pattern, without delimiters or flags.
	 * @param string $field   Field value.
	 *
	 * @since 2.14.3
	 * @return bool|null Whether the value matches, null when that cannot be determined.
	 */
	private static function match_conditional_pattern( $pattern, $field ) {
		if ( false !== strpos( $pattern, "\x01" ) || self::has_non_javascript_group( $pattern ) ) {
			return null;
		}

		// An uncompilable stored pattern warns and returns false, which reads as unknown below.
		set_error_handler( '__return_true' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- scoped to this one call.
		$matched = preg_match( "\x01(*UTF)" . $pattern . "\x01D", $field );
		restore_error_handler();

		return false === $matched ? null : 1 === $matched;
	}

	/**
	 * Whether a pattern opens a group `new RegExp()` cannot compile but PCRE can.
	 *
	 * Outside an escape or a character class, `(*` and any `(?` other than `(?:`, `(?=`,
	 * `(?!`, `(?<=`, `(?<!` and `(?<name>` (inline options, atomic groups, comments,
	 * verbs) count, so they never reach PCRE.
	 *
	 * @param string $pattern Stored pattern, without delimiters or flags.
	 *
	 * @since 2.14.3
	 * @return bool
	 */
	private static function has_non_javascript_group( $pattern ) {
		$length   = strlen( $pattern );
		$in_class = false;

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $pattern[ $i ];

			if ( '\\' === $char ) {
				++$i;
			} elseif ( $in_class ) {
				$in_class = ']' !== $char;
			} elseif ( '[' === $char ) {
				$in_class = true;
			} elseif ( '(' === $char && ( '*' === substr( $pattern, $i + 1, 1 ) || ( '?' === substr( $pattern, $i + 1, 1 ) && 1 !== preg_match( '/\G\?(?:[:=!]|<[=!]|<[A-Za-z_$])/', $pattern, $match, 0, $i + 1 ) ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Compare a date or time field with a stored date or time, as the browser's
	 * `parseDateTime()` comparisons do.
	 *
	 * An empty or unreadable value compares as JavaScript's `undefined` / `NaN` do. A
	 * time compared with a date is unknown.
	 *
	 * @param string                                        $operator Date or time operator.
	 * @param string                                        $value    Stored date (YYYY-MM-DD) or time.
	 * @param string                                        $field    Field value.
	 * @param array{name: string, attrs: array<mixed>}|null $block    The field's block.
	 *
	 * @since 2.14.3
	 * @return bool|null Whether the condition holds, null when it cannot be evaluated.
	 */
	private static function match_conditional_datetime( $operator, $value, $field, $block ) {
		// The browser reads a date in the format of the date picker it finds for the field.
		$format = '';
		if ( null !== $block && 'srfm/date-picker' === $block['name'] ) {
			$format = ! empty( $block['attrs']['dateFormat'] ) && is_string( $block['attrs']['dateFormat'] ) ? $block['attrs']['dateFormat'] : 'dd/mm/yyyy';
		}

		$left  = self::parse_conditional_datetime( $field, $format );
		$right = self::parse_conditional_datetime( $value, 'yyyy-mm-dd' );
		$kinds = [ $left['kind'] ?? '', $right['kind'] ?? '' ];

		if ( 'timePickerIs' === $operator ) {
			// `.getTime()` on a date (a number in the browser) throws.
			if ( in_array( 'date', $kinds, true ) ) {
				return null;
			}

			return null === $left || null === $right ? $left === $right : $left['value'] === $right['value'];
		}

		if ( 'datePickerIs' === $operator ) {
			// Two parsed times are distinct Date objects, never `===`.
			if ( null === $left || null === $right || in_array( 'time', $kinds, true ) ) {
				return $left === $right;
			}

			return $left['value'] === $right['value'];
		}

		if ( null === $left || null === $right ) {
			return false;
		}

		if ( $left['kind'] !== $right['kind'] ) {
			return null;
		}

		switch ( $operator ) {
			case 'isBefore':
				return $left['value'] < $right['value'];
			case 'isAfter':
				return $left['value'] > $right['value'];
			case 'isOnOrBefore':
				return $left['value'] <= $right['value'];
			default:
				return $left['value'] >= $right['value'];
		}
	}

	/**
	 * Read a date or time the way the browser's `parseDateTime()` does.
	 *
	 * A value with a colon is a time, in minutes after midnight. Anything else is a date
	 * in $format, as a day number. A part that is not a whole number gives NAN, which
	 * compares false as JavaScript's NaN does.
	 *
	 * @param string $input  Value to read.
	 * @param string $format yyyy-mm-dd, dd/mm/yyyy, mm/dd/yyyy or yyyy/mm/dd; anything else reads no date.
	 *
	 * @since 2.14.3
	 * @return array{kind: string, value: float}|null Null where the browser gets `undefined`.
	 */
	private static function parse_conditional_datetime( $input, $format ) {
		if ( '' === $input ) {
			return null;
		}

		if ( false !== strpos( $input, ':' ) ) {
			$parts   = explode( ':', $input );
			$hours   = self::to_conditional_integer( $parts[0] );
			$minutes = self::to_conditional_integer( $parts[1] );

			if ( null === $hours || null === $minutes ) {
				return [
					'kind'  => 'time',
					'value' => NAN,
				];
			}

			if ( false !== strpos( $input, 'PM' ) && $hours < 12 ) {
				$hours += 12;
			} elseif ( false !== strpos( $input, 'AM' ) && 12 === $hours ) {
				$hours = 0;
			}

			return [
				'kind'  => 'time',
				'value' => (float) ( $hours * 60 + $minutes ),
			];
		}

		$orders = [
			'yyyy-mm-dd' => [ '-', 0, 1, 2 ],
			'yyyy/mm/dd' => [ '/', 0, 1, 2 ],
			'mm/dd/yyyy' => [ '/', 2, 0, 1 ],
			'dd/mm/yyyy' => [ '/', 2, 1, 0 ],
		];
		if ( ! isset( $orders[ $format ] ) ) {
			return null;
		}

		[ $separator, $year_at, $month_at, $day_at ] = $orders[ $format ];

		$parts = explode( $separator, $input );
		$year  = self::to_conditional_integer( $parts[ $year_at ] ?? '' );
		$month = self::to_conditional_integer( $parts[ $month_at ] ?? '' );
		$day   = self::to_conditional_integer( $parts[ $day_at ] ?? '' );
		$time  = null === $year || null === $month || null === $day ? false : gmmktime( 0, 0, 0, $month, $day, $year >= 0 && $year <= 99 ? $year + 1900 : $year );

		return [
			'kind'  => 'date',
			'value' => false === $time ? NAN : $time / DAY_IN_SECONDS,
		];
	}

	/**
	 * Read the leading whole number of a value, as JavaScript's parseInt() does.
	 *
	 * @param string $value Value.
	 *
	 * @since 2.14.3
	 * @return int|null The number, null where parseInt() gives NaN.
	 */
	private static function to_conditional_integer( $value ) {
		return 1 === preg_match( '/^\s*([+-]?\d+)/', $value, $match ) ? (int) $match[1] : null;
	}

	/**
	 * The field's value as the browser's field-value.js reads it, located by block ID.
	 *
	 * The form's stored block, never the submitted key, decides how the value is read:
	 * - a field the form does not have reads as empty, as the browser finds no element;
	 * - an absent field reads as empty (an unticked checkbox is never submitted);
	 * - a checkbox or GDPR field reads as "true" or "false";
	 * - a number field drops the thousands separator of its format, and an EU-format
	 *   decimal comma becomes a point;
	 * - a phone field drops spaces and hyphens. The browser reads the number without its
	 *   dial code, which the submitted international number carries; as the dial code
	 *   is one to three digits, each of those readings is a candidate;
	 * - a rich-text textarea reads as its text.
	 * Two submitted fields for one block ID, or a structured value, make the value unknown.
	 *
	 * @param string                                                  $block_id  Block ID the condition reads.
	 * @param array<mixed>                                            $form_data Submitted form data.
	 * @param array<string, array{name: string, attrs: array<mixed>}> $fields    The form's blocks, keyed by block ID.
	 *
	 * @since 2.14.3
	 * @return array<int, string>|null Candidate readings, null when the value cannot be determined.
	 */
	private static function get_conditional_field_value( $block_id, $form_data, $fields ) {
		$found = null;

		foreach ( $form_data as $key => $value ) {
			if ( ! is_string( $key ) || 0 !== strpos( $key, 'srfm-' ) || false === strpos( $key, '-lbl-' ) || Helper::get_block_id_from_key( $key ) !== $block_id ) {
				continue;
			}

			if ( null !== $found || ! is_scalar( $value ) ) {
				return null;
			}

			$found = (string) $value;
		}

		if ( ! isset( $fields[ $block_id ] ) ) {
			return [ '' ];
		}

		$value = $found ?? '';
		$attrs = $fields[ $block_id ]['attrs'];

		switch ( $fields[ $block_id ]['name'] ) {
			case 'srfm/checkbox':
			case 'srfm/gdpr':
				return [ '' !== $value ? 'true' : 'false' ];
			case 'srfm/number':
				$format = isset( $attrs['formatType'] ) && is_string( $attrs['formatType'] ) && '' !== $attrs['formatType'] ? $attrs['formatType'] : 'us-style';
				if ( 'eu-style' === $format ) {
					$value = str_replace( ',', '.', str_replace( '.', '', $value ) );
				} elseif ( 'us-style' === $format ) {
					$value = str_replace( ',', '', $value );
				}

				return [ $value ];
			case 'srfm/phone':
				$value = str_replace( [ ' ', '-' ], '', $value );
				if ( 0 !== strpos( $value, '+' ) ) {
					return [ $value ];
				}

				return array_values( array_unique( [ substr( $value, 2 ), substr( $value, 3 ), substr( $value, 4 ) ] ) );
			case 'srfm/textarea':
				return [ empty( $attrs['isRichText'] ) ? $value : html_entity_decode( wp_strip_all_tags( $value, false ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ];
		}

		return [ $value ];
	}

	/**
	 * The blocks of a form, keyed by block ID, with the attributes they render with.
	 *
	 * Recurses into inner blocks and expands reusable blocks, with a cycle guard. The
	 * first block with an ID wins, as the browser's `[data-block-id]` lookup does.
	 *
	 * @param array<mixed>     $blocks       Parsed blocks.
	 * @param array<int, true> $visited_refs Reusable-block post IDs already expanded.
	 *
	 * @since 2.14.3
	 * @return array<string, array{name: string, attrs: array<mixed>}>
	 */
	private static function collect_conditional_fields( $blocks, &$visited_refs = [] ) {
		$fields = [];

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name  = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : '';
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];

			if ( isset( $attrs['block_id'] ) && is_string( $attrs['block_id'] ) && '' !== $attrs['block_id'] && ! isset( $fields[ $attrs['block_id'] ] ) ) {
				$block_type                   = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
				$fields[ $attrs['block_id'] ] = [
					'name'  => $name,
					'attrs' => $block_type ? $block_type->prepare_attributes_for_render( $attrs ) : $attrs,
				];
			}

			if ( 'core/block' === $name && ! empty( $attrs['ref'] ) && is_scalar( $attrs['ref'] ) ) {
				$ref = absint( $attrs['ref'] );

				if ( $ref && ! isset( $visited_refs[ $ref ] ) ) {
					$visited_refs[ $ref ] = true;
					$ref_post             = get_post( $ref );

					if ( $ref_post instanceof \WP_Post && 'wp_block' === $ref_post->post_type && '' !== $ref_post->post_content ) {
						$fields += self::collect_conditional_fields( parse_blocks( $ref_post->post_content ), $visited_refs );
					}
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$fields += self::collect_conditional_fields( $block['innerBlocks'], $visited_refs );
			}
		}

		return $fields;
	}

	/**
	 * Read a condition operand as a number, as the browser's Number() does for plain input.
	 *
	 * @param string $value Operand.
	 *
	 * @since 2.14.3
	 * @return float|null The number (empty reads as 0), null when the operand is not numeric.
	 */
	private static function to_conditional_number( $value ) {
		$value = trim( $value );

		if ( '' === $value ) {
			return 0.0;
		}

		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * BOTH MODE: resolve the correct amount config keys from the payment block
	 * config based on which flow (one-time or subscription) the user chose.
	 *
	 * For pure one-time / subscription blocks, the config already has the correct
	 * scalar keys (amount_type, fixed_amount, minimum_amount, etc.) so this method
	 * returns them unchanged. For "both" blocks, it remaps the per-type keys
	 * (one_time_* or subscription_*) into the scalar positions the validation
	 * functions expect.
	 *
	 * @param array<mixed> $payment_config Full block config from _srfm_block_config.
	 * @param string       $active_type    'one-time' or 'subscription' — which flow is active.
	 * @return array<mixed> Config array with amount_type, fixed_amount, minimum_amount,
	 *                      variable_amount_field, variable_amount_field_block_name resolved
	 *                      for the active type.
	 * @since 2.8.2
	 */
	private static function resolve_payment_config_for_active_type( $payment_config, $active_type ) {
		// Only remap when the block is in "both" mode and the caller told us the active type.
		if ( 'both' !== ( $payment_config['payment_type'] ?? '' ) || empty( $active_type ) ) {
			return $payment_config;
		}

		$prefix = 'subscription' === $active_type ? 'subscription_' : 'one_time_';

		$resolved = $payment_config; // Keep all original keys as fallback.

		if ( isset( $payment_config[ $prefix . 'amount_type' ] ) ) {
			$resolved['amount_type'] = $payment_config[ $prefix . 'amount_type' ];
		}
		if ( isset( $payment_config[ $prefix . 'fixed_amount' ] ) ) {
			$resolved['fixed_amount'] = (float) $payment_config[ $prefix . 'fixed_amount' ];
		}
		if ( isset( $payment_config[ $prefix . 'minimum_amount' ] ) ) {
			$resolved['minimum_amount'] = (float) $payment_config[ $prefix . 'minimum_amount' ];
		}
		if ( isset( $payment_config[ $prefix . 'variable_amount_field' ] ) ) {
			$resolved['variable_amount_field'] = $payment_config[ $prefix . 'variable_amount_field' ];
		}
		if ( isset( $payment_config[ $prefix . 'variable_amount_field_block_name' ] ) ) {
			$resolved['variable_amount_field_block_name'] = $payment_config[ $prefix . 'variable_amount_field_block_name' ];
		}

		return $resolved;
	}

	/**
	 * Validate that a submitted dynamic amount matches one of the options configured
	 * on a linked dropdown/multi-choice block (when single-selection is enabled).
	 *
	 * @since 2.8.2
	 * @param array<string, mixed> $payment_config           Resolved payment block config (active for current mode).
	 * @param array<string, mixed> $block_config             All form block configs keyed by block_id.
	 * @param float                $submitted_amount_decimal Submitted amount as a decimal (not smallest unit).
	 * @param string               $currency                 ISO currency code.
	 * @return array<string, mixed>|null Validation result array with 'valid' + 'message', or null when no validation is required.
	 */
	private static function validate_dynamic_amount_field( $payment_config, $block_config, $submitted_amount_decimal, $currency ) {
		// Check if variable amount field is from dropdown or multi-choice block.
		$dynamic_amount_field_block_name = $payment_config['variable_amount_field_block_name'] ?? '';

		if ( empty( $dynamic_amount_field_block_name ) ) {
			// Return null because it can be old form configuration.
			return null;
		}

		if ( 'srfm/dropdown' !== $dynamic_amount_field_block_name && 'srfm/multi-choice' !== $dynamic_amount_field_block_name ) {
			return null; // Not a dropdown/multi-choice, skip validation.
		}

		// Get the slug of the variable amount field.
		$variable_amount_field_slug = ! empty( $payment_config['variable_amount_field'] ) && is_string( $payment_config['variable_amount_field'] ) ? $payment_config['variable_amount_field'] : '';

		// Find the block config for the variable amount field by matching slug and block name.
		$variable_amount_block_config = self::get_block_config_by_name_and_slug( $block_config, $dynamic_amount_field_block_name, $variable_amount_field_slug );

		// Verify the variable amount block config was found.
		if ( empty( $variable_amount_block_config ) || ! is_array( $variable_amount_block_config ) ) {
			return [
				'valid'   => false,
				'message' => __( 'Variable amount field configuration not found.', 'sureforms' ),
			];
		}

		// Check if single selection is enabled (only validate for single selection).
		$is_single_selection = false;
		if ( 'srfm/dropdown' === $dynamic_amount_field_block_name ) {
			// For dropdown, check if multi_select is disabled (single selection).
			$is_single_selection = empty( $variable_amount_block_config['multi_select'] );
		} elseif ( 'srfm/multi-choice' === $dynamic_amount_field_block_name ) {
			// For multi-choice, check if single_selection is enabled.
			$is_single_selection = ! empty( $variable_amount_block_config['single_selection'] );
		}

		// Only validate amount matches options if single selection is enabled.
		if ( $is_single_selection ) {
			// Validate that submitted amount matches one of the allowed option values.
			$allowed_options = $variable_amount_block_config['options'] ?? [];
			if ( empty( $allowed_options ) || ! is_array( $allowed_options ) ) {
				return [
					'valid'   => false,
					'message' => __( 'No payment options are configured for this field.', 'sureforms' ),
				];
			}

			// Extract allowed values from options.
			$allowed_values = [];
			foreach ( $allowed_options as $option ) {
				if ( isset( $option['value'] ) && ! empty( $option['value'] ) ) {
					$allowed_values[] = floatval( $option['value'] );
				}
			}

			// Check if submitted amount matches any allowed value.
			$amount_is_valid = false;
			foreach ( $allowed_values as $allowed_value ) {
				// Allow small floating point difference (0.01) due to rounding.
				if ( abs( $submitted_amount_decimal - $allowed_value ) <= 0.01 ) {
					$amount_is_valid = true;
					break;
				}
			}

			if ( ! $amount_is_valid ) {
				return [
					'valid'   => false,
					/* translators: %s: currency code */
					'message' => sprintf( __( 'Invalid payment amount. Please select a valid amount from the available options.', 'sureforms' ), strtoupper( $currency ) ),
				];
			}
		}

		// Validation passed for dynamic amount field.
		return null;
	}

	/**
	 * Validate payment intent amount matches form configuration.
	 *
	 * Validates that the payment amount from Stripe matches the expected amount
	 * based on form configuration, including dynamic amounts from dropdown/multi-choice fields.
	 *
	 * @since 2.3.0
	 * @param string               $block_id       Block identifier.
	 * @param int                  $form_id        Form post ID.
	 * @param array<string, mixed> $form_data      Submitted form data.
	 * @param int|float            $payment_amount Payment amount from Stripe (in smallest currency unit).
	 * @param string               $active_type    Optional. 'one-time' or 'subscription' for "both" mode resolution.
	 * @return array {
	 *     Validation result.
	 *
	 *     @type bool   $valid   Whether validation passed.
	 *     @type string $message Error message if validation failed, empty if valid.
	 * }
	 */
	private static function validate_payment_intent_amount( $block_id, $form_id, $form_data, $payment_amount, $active_type = '' ) {
		// Get block configuration.
		$block_config = Field_Validation::get_or_migrate_block_config_for_legacy_form( $form_id );

		if ( empty( $block_config ) || ! isset( $block_config[ $block_id ] ) ) {
			return [
				'valid'   => false,
				/* translators: %1$s: expected amount, %2$s: payment amount */
				'message' => __( 'Payment configuration not found.', 'sureforms' ),
			];
		}

		$payment_config  = $block_config[ $block_id ];
		$resolved_config = self::resolve_payment_config_for_active_type( $payment_config, $active_type );
		$amount_type     = $resolved_config['amount_type'] ?? 'fixed';

		// Fail closed on any amount type the validators do not implement, matching
		// validate_payment_amount(). This is the post-charge gate, so without it the
		// charged amount is accepted for an unrecognised amount_type.
		if ( ! in_array( $amount_type, self::SUPPORTED_AMOUNT_TYPES, true ) ) {
			return [
				'valid'   => false,
				'message' => __( 'Unsupported payment amount type.', 'sureforms' ),
			];
		}

		// For fixed amounts, validate against configured amount.
		if ( 'fixed' === $amount_type ) {
			$configured_amount = isset( $resolved_config['fixed_amount'] ) ? floatval( $resolved_config['fixed_amount'] ) : 0;

			// Allow small floating point difference (0.01) due to rounding.
			if ( abs( $payment_amount - $configured_amount ) > 0.01 ) {
				return [
					'valid'   => false,
					/* translators: %1$s: expected amount, %2$s: payment amount */
					'message' => sprintf( __( 'Payment amount mismatch. Expected %1$s, received %2$s.', 'sureforms' ), $configured_amount, $payment_amount ),
				];
			}

			return [
				'valid'   => true,
				'message' => '',
			];
		}

		// For variable amounts, validate based on source field.
		if ( 'variable' === $amount_type ) {
			// Check if variable amount comes from dropdown/multi-choice.
			$dynamic_amount_field_block_name = $resolved_config['variable_amount_field_block_name'] ?? '';
			$variable_amount_field_slug      = $resolved_config['variable_amount_field'] ?? '';

			// "Variant B": legacy/stale config may not have recorded the amount-source field
			// (empty source reference). Without it we cannot derive a server-side expected
			// amount. First try to recover it by refreshing the block config from the form's
			// current content — forms saved with current code record the source — which
			// self-heals legacy forms whose source field still exists.
			if ( empty( $dynamic_amount_field_block_name ) || empty( $variable_amount_field_slug ) ) {
				$refreshed_config = self::refresh_block_config( $form_id );
				if ( is_array( $refreshed_config ) && isset( $refreshed_config[ $block_id ] ) && is_array( $refreshed_config[ $block_id ] ) ) {
					$block_config                    = $refreshed_config;
					$resolved_config                 = self::resolve_payment_config_for_active_type( $block_config[ $block_id ], $active_type );
					$dynamic_amount_field_block_name = $resolved_config['variable_amount_field_block_name'] ?? '';
					$variable_amount_field_slug      = $resolved_config['variable_amount_field'] ?? '';
				}
			}

			// The source still cannot be identified (e.g. the amount-source field was deleted from
			// the form while the payment amount type is still "variable", so there is no field-level
			// config left to derive an expected amount from).
			//
			// Security: this branch previously returned a valid result unconditionally for such
			// forms, which allowed an unauthenticated attacker to pay any amount (down to 1 cent
			// when the form had no minimum-amount floor).
			//
			// If the admin configured a positive minimum amount we enforce it as the authoritative
			// lower bound — the only server-side guarantee available for such a form — instead of
			// rejecting outright. This keeps legacy forms (whose source field still has a floor)
			// working without requiring a re-save. With no positive floor there is nothing safe to
			// validate against, so we MUST fail safe and reject to avoid reopening the bypass.
			if ( empty( $dynamic_amount_field_block_name ) || empty( $variable_amount_field_slug ) ) {
				$minimum_amount = isset( $resolved_config['minimum_amount'] ) ? floatval( $resolved_config['minimum_amount'] ) : 0;

				if ( $minimum_amount > 0 ) {
					if ( $payment_amount < $minimum_amount ) {
						return [
							'valid'   => false,
							/* translators: %1$s: minimum amount, %2$s: payment amount */
							'message' => sprintf( __( 'Payment amount below minimum. Minimum: %1$s, received %2$s.', 'sureforms' ), $minimum_amount, $payment_amount ),
						];
					}

					return [
						'valid'   => true,
						'message' => '',
					];
				}

				return [
					'valid'   => false,
					'message' => __( 'Payment amount could not be verified for this form. Please edit and re-save the form, then try again.', 'sureforms' ),
				];
			}

			// The amount source is identified: validate the charged amount against the
			// server-derived expected amount for that source. The configured minimum-amount
			// floor below is always enforced as an additional lower bound.
			$submitted_field_value = self::get_form_submitted_value_by_slug_and_block_name( $variable_amount_field_slug, $dynamic_amount_field_block_name, $form_data );

			if ( empty( $submitted_field_value ) ) {
				return [
					'valid'   => false,
					'message' => __( 'Variable amount field value is required.', 'sureforms' ),
				];
			}

			if ( 'srfm/dropdown' === $dynamic_amount_field_block_name || 'srfm/multi-choice' === $dynamic_amount_field_block_name ) {
				// Get the block config for the variable amount field by matching slug and block name.
				$variable_amount_block_config = self::get_block_config_by_name_and_slug( $block_config, $dynamic_amount_field_block_name, $variable_amount_field_slug );

				if ( empty( $variable_amount_block_config ) || ! is_string( $submitted_field_value ) ) {
					return [
						'valid'   => false,
						'message' => __( 'Variable amount field configuration not found.', 'sureforms' ),
					];
				}

				// The expected amount is read from the server-side option config keyed by the
				// submitted selection — the attacker chooses the option, never its price.
				$get_expected_amount = self::get_amount_by_the_config_options( $submitted_field_value, $variable_amount_block_config );

				// Fail safe when the submitted selection doesn't map to a configured
				// option value: get_amount_by_the_config_options() returns null, and
				// abs( $payment_amount - null ) would coerce null to 0 — reject explicitly
				// so the comparison can never be silently weakened by that coercion. The
				// selection is the visitor's, so the message asks them to change it.
				if ( ! is_numeric( $get_expected_amount ) ) {
					return [
						'valid'   => false,
						'message' => __( 'One or more selected options are not valid. Please check your selection and try again.', 'sureforms' ),
					];
				}

				// Validate payment amount matches expected amount.
				if ( abs( $payment_amount - $get_expected_amount ) > 0.01 ) {
					return [
						'valid'   => false,
						/* translators: %1$s: expected amount, %2$s: payment amount */
						'message' => sprintf( __( 'Payment amount mismatch. Expected %1$s, received %2$s.', 'sureforms' ), $get_expected_amount, $payment_amount ),
					];
				}
			} else {
				// Number and hidden fields. Their value may be server-determined — a
				// configured default value, or a calculation computed from other fields.
				// In those cases the expected amount MUST be derived server-side and the
				// value submitted with the request must never be trusted as the price.
				$variable_amount_block_config = self::get_block_config_by_name_and_slug( $block_config, $dynamic_amount_field_block_name, $variable_amount_field_slug );

				if ( empty( $variable_amount_block_config ) ) {
					return [
						'valid'   => false,
						'message' => __( 'Variable amount field configuration not found.', 'sureforms' ),
					];
				}

				$expected_amount = self::resolve_server_side_variable_amount( $variable_amount_block_config, $block_config, $form_data );

				if ( null !== $expected_amount ) {
					// Authoritative server-side amount (static default value or a
					// server-recomputed calculation). Reject any mismatch.
					if ( abs( $payment_amount - floatval( $expected_amount ) ) > 0.01 ) {
						return [
							'valid'   => false,
							/* translators: %1$s: expected amount, %2$s: payment amount */
							'message' => sprintf( __( 'Payment amount mismatch. Expected %1$s, received %2$s.', 'sureforms' ), floatval( $expected_amount ), $payment_amount ),
						];
					}
				} elseif (
					! empty( $variable_amount_block_config['enableCalculation'] )
					&& ( 'srfm/number' === $dynamic_amount_field_block_name || ( isset( $variable_amount_block_config['calculationFormula'] ) && is_string( $variable_amount_block_config['calculationFormula'] ) && '' !== $variable_amount_block_config['calculationFormula'] ) )
				) {
					// Calculation-driven source: a null server amount means the formula could not
					// be recomputed server-side. The formula sets the price, so neither the
					// submitted value nor the minimum-amount floor can stand in for it. Reject.
					// A hidden source with calculation on but no formula has no formula to
					// recompute, so it is treated like any other hidden source below.
					return [
						'valid'   => false,
						'message' => __( 'Payment amount could not be verified for this form. Please edit and re-save the form, then try again.', 'sureforms' ),
					];
				} elseif ( 'srfm/number' === $dynamic_amount_field_block_name ) {
					// Plain user-entered number ("name your price"): the amount is the
					// customer's own choice, so confirm the charge matches what they entered.
					// The minimum-amount floor below guards the lower bound.
					$number_format_type       = isset( $variable_amount_block_config['format_type'] ) && ! empty( $variable_amount_block_config['format_type'] ) ? $variable_amount_block_config['format_type'] : 'us-style';
					$submitted_field_value    = Helper::get_string_value( $submitted_field_value );
					$converted_payment_amount = self::normalize_amount_by_format( $submitted_field_value, $number_format_type );

					if ( ! is_numeric( $converted_payment_amount ) || $converted_payment_amount <= 0 ) {
						return [
							'valid'   => false,
							'message' => __( 'Variable amount field value is required.', 'sureforms' ),
						];
					}

					if ( abs( $payment_amount - $converted_payment_amount ) > 0.01 ) {
						return [
							'valid'   => false,
							/* translators: %1$s: expected amount, %2$s: payment amount */
							'message' => sprintf( __( 'Payment amount mismatch. Expected %1$s, received %2$s.', 'sureforms' ), $converted_payment_amount, $payment_amount ),
						];
					}
				} else {
					// Unresolved hidden / dynamic source: resolve_server_side_variable_amount()
					// returned null (e.g. a hidden field whose default is a smart tag like
					// {get_input:amount}, stored raw and therefore non-numeric), so the submitted
					// value cannot be trusted as the price and there is no server-authoritative
					// amount to compare against. The configured minimum-amount floor is then the
					// ONLY server-side guarantee, so it must be a positive authoritative value.
					//
					// This mirrors the "amount source not identified" handling above: with a
					// positive minimum we fall through to the floor check below (the documented
					// dynamic-prefill case keeps working); with no positive minimum there is
					// nothing safe to validate against, so we MUST fail safe and reject rather than
					// letting the floor default to 0 and accept any amount down to the gateway cent
					// floor — which would reopen the unauthenticated underpayment bypass. Merchants
					// doing custom JS-driven dynamic pricing must supply a server-authoritative
					// amount via the `srfm_server_side_variable_amount` filter or a
					// calculation-enabled field rather than relying on the submitted value.
					$unresolved_minimum = isset( $resolved_config['minimum_amount'] ) ? floatval( $resolved_config['minimum_amount'] ) : 0;

					if ( $unresolved_minimum <= 0 ) {
						return [
							'valid'   => false,
							'message' => __( 'Payment amount could not be verified for this form. Please edit and re-save the form, then try again.', 'sureforms' ),
						];
					}
				}
			}

			// All variable amount sources are subject to the configured minimum amount floor.
			// Use resolved_config so 'both'-mode forms read the active type's per-type minimum
			// (oneTimeMinimumAmount / subscriptionMinimumAmount) instead of the unset legacy scalar.
			$minimum_amount = isset( $resolved_config['minimum_amount'] ) ? floatval( $resolved_config['minimum_amount'] ) : 0;

			if ( $payment_amount < $minimum_amount ) {
				return [
					'valid'   => false,
					/* translators: %1$s: minimum amount, %2$s: payment amount */
					'message' => sprintf( __( 'Payment amount below minimum. Minimum: %1$s, received %2$s.', 'sureforms' ), $minimum_amount, $payment_amount ),
				];
			}
		}

		// Validation passed.
		return [
			'valid'   => true,
			'message' => '',
		];
	}

	/**
	 * Force a refresh of the form's stored block configuration from its current content.
	 *
	 * Recovers the amount-source field reference for legacy forms whose cached
	 * _srfm_block_config predates server-side source tracking (an empty
	 * variable_amount_field_block_name). Re-parses the form blocks and rebuilds the config —
	 * forms saved with current code record the source — then returns the refreshed config.
	 *
	 * @param int $form_id Form post ID.
	 * @since 2.11.1
	 * @return array<mixed>|null Refreshed block configuration, or null if it cannot be rebuilt.
	 */
	private static function refresh_block_config( $form_id ) {
		if ( ! is_int( $form_id ) || $form_id <= 0 ) {
			return null;
		}

		$post = get_post( $form_id );
		if ( ! ( $post instanceof \WP_Post ) || empty( $post->post_content ) || ! function_exists( 'parse_blocks' ) ) {
			return null;
		}

		$blocks = parse_blocks( $post->post_content );
		if ( is_array( $blocks ) && ! empty( $blocks ) ) {
			Field_Validation::add_block_config( $blocks, $form_id );
		}

		return Field_Validation::get_or_migrate_block_config_for_legacy_form( $form_id );
	}

	/**
	 * Resolve the authoritative server-side expected amount for a variable amount source.
	 *
	 * The expected amount is ALWAYS derived from server-side configuration — the field's
	 * configured default value, or (for calculation-enabled fields) a value recomputed by
	 * SureForms Pro from the submitted inputs. It is NEVER taken from the value submitted with
	 * the request. Returns null when no authoritative amount can be determined server-side. The
	 * caller then rejects a calculation source, and checks any other source against the
	 * configured minimum-amount floor.
	 *
	 * @param array<mixed> $source_config The amount-source field block config (block_name, slug, enableCalculation, defaultValue, calculationFormula, ...).
	 * @param array<mixed> $block_config  All block configurations for the form.
	 * @param array<mixed> $form_data     Submitted form data.
	 * @since 2.11.1
	 * @return float|null Expected amount, or null if it cannot be determined server-side.
	 */
	private static function resolve_server_side_variable_amount( $source_config, $block_config, $form_data ) {
		if ( empty( $source_config ) || ! is_array( $source_config ) ) {
			return null;
		}

		/**
		 * Compute the authoritative server-side amount for a variable payment source.
		 *
		 * SureForms Pro hooks this to recompute a field's calculation formula from the
		 * submitted field values. Handlers MUST return a numeric value derived only from
		 * server-side configuration and other submitted inputs — never the raw value of the
		 * amount field submitted with the request — or null if it cannot be computed.
		 *
		 * @since 2.11.1
		 * @param float|null           $amount  The resolved amount. Default null.
		 * @param array<string, mixed> $context Context: source_config, block_config, form_data.
		 */
		$expected = apply_filters(
			'srfm_server_side_variable_amount',
			null,
			[
				'source_config' => $source_config,
				'block_config'  => $block_config,
				'form_data'     => $form_data,
			]
		);

		if ( is_numeric( $expected ) ) {
			return floatval( $expected );
		}

		// Static hidden field: a *literal numeric* configured default value is the server-side
		// source of truth and is authoritative. A non-numeric default (e.g. a smart tag such as
		// {get_input:amount} stored raw, resolved to a runtime value only at render time) is NOT
		// treated as authoritative here — it returns null below so the caller validates this
		// non-calculation source against the minimum-amount floor, preserving the documented
		// dynamic-prefill behavior.
		$block_name = $source_config['block_name'] ?? ( $source_config['blockName'] ?? '' );
		if ( 'srfm/hidden' === $block_name && empty( $source_config['enableCalculation'] ) && isset( $source_config['defaultValue'] ) && is_numeric( $source_config['defaultValue'] ) ) {
			return floatval( $source_config['defaultValue'] );
		}

		return null;
	}

	/**
	 * Get amount by matching submitted value with config options.
	 *
	 * @param string       $submitted_field_value The submitted value (string, can be "value1 | value2" for multi-select).
	 * @param array<mixed> $block_config          Block configuration containing options.
	 * @return float|null Expected amount if found, null otherwise.
	 * @since 2.3.0
	 */
	private static function get_amount_by_the_config_options( $submitted_field_value, $block_config ) {
		if ( empty( $submitted_field_value ) || ! is_string( $submitted_field_value ) ) {
			return null;
		}

		// Applies the sanitizing limit to the whole value, before its choices are sanitized one by one.
		if ( Helper::is_request_too_costly( [ html_entity_decode( $submitted_field_value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ] ) ) {
			return null;
		}

		// Get options from block config.
		$options = $block_config['options'] ?? [];

		if ( empty( $options ) || ! is_array( $options ) ) {
			return null;
		}

		// Check if multi-select is enabled.
		$is_multi_select = false;
		$block_name      = $block_config['block_name'] ?? '';

		if ( 'srfm/dropdown' === $block_name ) {
			$is_multi_select = ! empty( $block_config['multi_select'] );
		} elseif ( 'srfm/multi-choice' === $block_name ) {
			// For multi-choice, multi-select is when single_selection is disabled.
			$is_multi_select = empty( $block_config['single_selection'] );
		}

		// Price each option under the label check_choices() accepts it by, so the
		// recompute and the option-membership check agree on what was selected. Two
		// options sharing a label at different prices make any selection of it
		// unpriceable.
		$prices = [];
		foreach ( $options as $option ) {
			$label = is_array( $option ) && isset( $option['label'] ) && is_scalar( $option['label'] ) ? Field_Rules::comparable( (string) $option['label'] ) : '';
			$price = is_array( $option ) && isset( $option['value'] ) && is_scalar( $option['value'] ) ? floatval( $option['value'] ) : 0.0;
			if ( '' === $label ) {
				continue;
			}
			if ( isset( $prices[ $label ] ) && $prices[ $label ] !== $price ) {
				return null;
			}
			$prices[ $label ] = $price;
		}

		// Single select: the whole value is one choice. Multi-select: "value1 | value2".
		$submitted_values = $is_multi_select && false !== strpos( $submitted_field_value, ' | ' ) ? explode( ' | ', $submitted_field_value ) : [ $submitted_field_value ];

		// Every choice must be exactly one configured option, each at most once;
		// anything else leaves the amount undeterminable (null), which the caller rejects.
		$selected = [];
		foreach ( $submitted_values as $submitted_value ) {
			$label = Field_Rules::comparable( $submitted_value );
			if ( ! isset( $prices[ $label ] ) || isset( $selected[ $label ] ) ) {
				return null;
			}
			$selected[ $label ] = $prices[ $label ];
		}

		return (float) array_sum( $selected );
	}

	/**
	 * Get block configuration by block name and slug.
	 *
	 * @param array<mixed> $block_config All block configurations.
	 * @param string       $block_name   Block name to search for.
	 * @param string       $slug         Slug to match.
	 * @return array|null Block configuration if found, null otherwise.
	 * @since 2.3.0
	 */
	private static function get_block_config_by_name_and_slug( $block_config, $block_name, $slug ) {
		foreach ( $block_config as $config ) {
			if ( empty( $config ) || ! is_array( $config ) ) {
				continue;
			}

			// Core blocks store the block name under 'block_name'; Pro blocks (e.g. the hidden
			// field, registered via the srfm_block_config filter) store it under 'blockName'.
			// Accept either so Pro-sourced amount fields resolve correctly.
			$config_block_name = $config['block_name'] ?? ( $config['blockName'] ?? '' );

			if ( isset( $config['slug'] ) && $config['slug'] === $slug && $config_block_name === $block_name ) {
				return $config;
			}
		}
		return null;
	}

	/**
	 * Normalize amount based on number format type (EU-style or US-style).
	 *
	 * @param string|float $amount      The amount to normalize.
	 * @param string       $format_type The format type: 'eu-style' or 'us-style'.
	 * @return float The normalized amount as a float.
	 * @since 2.4.0
	 */
	private static function normalize_amount_by_format( $amount, $format_type = 'us-style' ) {
		// If already a number, return it.
		if ( is_numeric( $amount ) && ! is_string( $amount ) ) {
			return floatval( $amount );
		}

		// Convert to string and trim.
		$amount_str = trim( strval( $amount ) );

		if ( 'eu-style' === $format_type ) {
			// EU-style: 1.234,56 (period = thousands, comma = decimal).
			// Remove periods (thousands separator) and replace comma with period (decimal).
			$amount_str = str_replace( '.', '', $amount_str );
			$amount_str = str_replace( ',', '.', $amount_str );
		} else {
			// US-style (default): 1,234.56 (comma = thousands, period = decimal).
			// Remove commas (thousands separator).
			$amount_str = str_replace( ',', '', $amount_str );
		}

		return floatval( $amount_str );
	}

	/**
	 * Get form submitted value for a specific field by slug and block name.
	 *
	 * @param string       $variable_amount_field_slug    Slug of the field to find.
	 * @param string       $dynamic_amount_field_block_name Block name of the field.
	 * @param array<mixed> $form_data                     Form submission data.
	 * @return mixed|null The submitted value, or null when not found or ambiguous.
	 * @since 2.3.0
	 */
	private static function get_form_submitted_value_by_slug_and_block_name( $variable_amount_field_slug, $dynamic_amount_field_block_name, $form_data ) {
		$block_name = null;
		if ( 'srfm/dropdown' === $dynamic_amount_field_block_name ) {
			$block_name = 'srfm-dropdown';
		} elseif ( 'srfm/multi-choice' === $dynamic_amount_field_block_name ) {
			$block_name = 'srfm-input-multi-choice';
		} elseif ( 'srfm/number' === $dynamic_amount_field_block_name ) {
			$block_name = 'srfm-number';
		} elseif ( 'srfm/hidden' === $dynamic_amount_field_block_name ) {
			$block_name = 'srfm-hidden';
		}

		// Now we need to get the submitted value.
		// Here is the structure of the form data name.
		// srfm-input-multi-choice-398dbcfe-lbl-UGxlYXNlIGNob29zZSBvcHRpb24-multi-choice
		// {block_name}-{block_id}-lbl-{combined-id}-{slug}.
		// The amount source must resolve to exactly one submitted key. With more than one
		// there is no single value to price against, so return null and let the caller reject.
		$submitted_field_value = null;
		$matches               = 0;
		foreach ( $form_data as $field_key => $field_value ) {
			// The key must start with block_name- and carry exactly this slug.
			$is_start_with_block_name = strpos( $field_key, $block_name . '-' ) === 0;

			if ( $is_start_with_block_name && Field_Validation::get_slug_from_key( $field_key ) === $variable_amount_field_slug ) {
				$submitted_field_value = $field_value;
				++$matches;
			}
		}

		return 1 === $matches ? $submitted_field_value : null;
	}

	/**
	 * Get default payment settings (global + all gateways).
	 *
	 * @since 2.0.0
	 * @return array<string, mixed> Default payment settings structure.
	 */
	private static function get_default_payment_settings() {
		return [
			'currency'               => 'USD',
			'payment_mode'           => 'test',
			'currency_sign_position' => 'left',
			'stripe'                 => Stripe_Helper::get_default_stripe_settings(),
		];
	}
}
