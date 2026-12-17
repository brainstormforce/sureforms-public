<?php
/**
 * Minimal stand-in for the WP Consent API's wp_has_consent().
 *
 * Mirrors the real function's contract: returns the `wp_has_consent` filter
 * result, defaulting to true (the API's own answer when no consent banner
 * plugin has set a consent type), so loading it does not change other tests.
 *
 * @package sureforms
 */

if ( ! function_exists( 'wp_has_consent' ) ) {
	/**
	 * Whether the visitor consented to a category.
	 *
	 * @param string      $category     Consent category.
	 * @param string|null $requested_by Plugin basename asking.
	 * @return bool
	 */
	function wp_has_consent( $category, $requested_by = null ) {
		return (bool) apply_filters( 'wp_has_consent', true, $category, $requested_by );
	}
}
