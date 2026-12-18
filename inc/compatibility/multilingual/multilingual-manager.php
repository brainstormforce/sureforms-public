<?php
/**
 * Multilingual Manager.
 *
 * Resolves the active multilingual provider (WPML for v1). Returns Null_Provider when
 * no supported multilingual plugin is active, so call sites can stay free of conditionals.
 *
 * @package sureforms.
 * @since 2.11.0
 */

namespace SRFM\Inc\Compatibility\Multilingual;

use SRFM\Inc\Compatibility\Multilingual\Providers\Null_Provider;
use SRFM\Inc\Compatibility\Multilingual\Providers\Provider;
use SRFM\Inc\Compatibility\Multilingual\Providers\WPML_Provider;
use SRFM\Inc\Traits\Get_Instance;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Multilingual_Manager.
 *
 * Resolves the active multilingual provider (WPML for v1). Returns Null_Provider when
 * no supported multilingual plugin is active.
 *
 * @since 2.11.0
 */
class Multilingual_Manager {
	use Get_Instance;

	/**
	 * Resolved provider instance.
	 *
	 * @since 2.11.0
	 * @var Provider
	 */
	private $provider;

	/**
	 * Constructor. Resolves and caches the active multilingual provider.
	 *
	 * @since 2.11.0
	 */
	public function __construct() {
		$this->provider = $this->resolve_provider();
	}

	/**
	 * Get the resolved multilingual provider.
	 *
	 * @since 2.11.0
	 * @return Provider Active provider instance, or Null_Provider when none is available.
	 */
	public function provider(): Provider {
		return $this->provider;
	}

	/**
	 * Whether the site has a language: its default or current one, or one the multilingual
	 * plugin lists as active.
	 *
	 * @param Provider $provider Active multilingual provider.
	 * @param string   $language Language code.
	 * @since 2.14.7
	 * @return bool
	 */
	public static function is_known_language( Provider $provider, string $language ): bool {
		if ( '' === $language ) {
			return false;
		}

		if ( $language === $provider->default_language() || $language === $provider->current_language() ) {
			return true;
		}

		// Polylang implements the same filter for compatibility.
		$active = apply_filters( 'wpml_active_languages', null, 'skip_missing=0' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter; the name must match WPML/Polylang exactly to integrate.

		return is_array( $active ) && array_key_exists( $language, $active );
	}

	/**
	 * Run a callback with the provider switched to a language, then switch back, also when
	 * the callback throws. Without an active provider or a language, only runs the callback.
	 *
	 * @param string        $language Language code.
	 * @param callable(): T $callback Callback to run.
	 * @template T
	 * @since 2.14.7
	 * @return T The callback's return value.
	 */
	public function run_in_language( string $language, callable $callback ) {
		if ( '' === $language || ! $this->provider->is_active() ) {
			return $callback();
		}

		$this->provider->switch_language( $language );
		try {
			return $callback();
		} finally {
			$this->provider->restore_language();
		}
	}

	/**
	 * Resolve which provider to use based on the active multilingual plugin.
	 *
	 * Resolution order:
	 *  1. WPML_Provider when WPML 4.5+ is active.
	 *  2. Null_Provider otherwise.
	 *  3. The `srfm_multilingual_provider` filter may override the default with any
	 *     {@see Provider} implementation; non-conforming values are ignored.
	 *
	 * @since 2.11.0
	 * @return Provider Resolved provider instance.
	 */
	protected function resolve_provider(): Provider {
		$wpml = new WPML_Provider();

		$provider = $wpml->is_active() ? $wpml : new Null_Provider();

		/**
		 * Filter the resolved multilingual provider.
		 *
		 * Third parties can return their own {@see Provider} implementation to
		 * replace SureForms' default resolution. Non-conforming return values are ignored.
		 *
		 * @since 2.11.0
		 * @param Provider $provider The resolved provider instance.
		 */
		$filtered = apply_filters( 'srfm_multilingual_provider', $provider );

		if ( $filtered instanceof Provider ) {
			return $filtered;
		}

		return $provider;
	}
}
