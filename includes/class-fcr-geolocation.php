<?php
/**
 * Geolocation layer: client IP detection, provider selection and caching.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the visitor IP to a country code using the configured provider.
 */
class FCR_Geolocation {

	/**
	 * Build the provider selected in settings.
	 *
	 * @return FCR_Provider
	 */
	public static function provider() {
		$provider = FCR_Settings::get( 'provider', 'ipinfo_api' );

		switch ( $provider ) {
			case 'ipinfo_local':
			case 'maxmind_local':
				return new FCR_Provider_Local();
			case 'ipinfo_api':
			default:
				return new FCR_Provider_Ipinfo_Api( FCR_Settings::get( 'ipinfo_token' ) );
		}
	}

	/**
	 * Detect the visitor IP, honouring proxy headers when trusted.
	 *
	 * @return string|null
	 */
	public static function get_client_ip() {
		$candidates = array();

		if ( FCR_Settings::get( 'trust_proxy', false ) ) {
			if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
				$candidates[] = wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] );
			}
			if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
				$parts        = explode( ',', wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
				$candidates[] = trim( $parts[0] );
			}
			if ( ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
				$candidates[] = wp_unslash( $_SERVER['HTTP_X_REAL_IP'] );
			}
		}

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$candidates[] = wp_unslash( $_SERVER['REMOTE_ADDR'] );
		}

		foreach ( $candidates as $ip ) {
			$ip = trim( sanitize_text_field( $ip ) );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}

		return null;
	}

	/**
	 * Country forced through the fcr_country URL param when test mode is on.
	 *
	 * @return string|null Uppercase ISO code or null.
	 */
	public static function simulated_country() {
		if ( ! FCR_Settings::get( 'test_mode', false ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['fcr_country'] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = strtoupper( sanitize_text_field( wp_unslash( $_GET['fcr_country'] ) ) );
		return preg_match( '/^[A-Z]{2}$/', $code ) ? $code : null;
	}

	/**
	 * Resolve a country code for the current visitor (or a given IP), with caching.
	 *
	 * @param string|null $ip Optional IP; defaults to the detected client IP.
	 * @return string|null Uppercase ISO code or null.
	 */
	public static function resolve_country( $ip = null ) {
		$simulated = self::simulated_country();
		if ( $simulated ) {
			return $simulated; // Bypass IP lookup and caching while testing.
		}

		if ( null === $ip ) {
			$ip = self::get_client_ip();
		}
		if ( ! $ip ) {
			return null;
		}

		$ttl       = (int) FCR_Settings::get( 'cache_ttl', 3600 );
		$cache_key = 'fcr_geo_' . md5( FCR_Settings::get( 'provider' ) . '|' . $ip );

		if ( $ttl > 0 ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return '' === $cached ? null : $cached;
			}
		}

		$country = self::provider()->lookup( $ip );

		if ( $ttl > 0 ) {
			// Cache negatives as empty string to avoid hammering the provider.
			set_transient( $cache_key, null === $country ? '' : $country, $ttl );
		}

		return $country;
	}
}
