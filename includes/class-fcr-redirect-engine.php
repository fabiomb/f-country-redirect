<?php
/**
 * Redirect decision engine: turns (page, country) into a target URL.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Applies rules to decide whether and where to redirect.
 */
class FCR_Redirect_Engine {

	/**
	 * Resolve a destination URL for a source page and country code.
	 *
	 * @param int         $page_id Current source page id.
	 * @param string|null $country ISO country code (uppercase) or null.
	 * @return string|null Absolute target URL, or null when no redirect applies.
	 */
	public static function resolve( $page_id, $country ) {
		$rule = FCR_Rules::find_by_source( $page_id );
		if ( ! $rule ) {
			return null;
		}

		$destination = self::match_destination( $rule, $country );
		if ( '' === $destination || null === $destination ) {
			return null;
		}

		$target = self::destination_url( $destination );
		if ( ! $target ) {
			return null;
		}

		// Loop guard: never redirect a page to itself (destination equal to the source means "stay").
		if ( is_numeric( $destination ) && (int) $destination === (int) $page_id ) {
			return null;
		}
		if ( self::same_location( $target, $page_id ) ) {
			return null;
		}

		return $target;
	}

	/**
	 * Pick the destination value (page id or URL) for a country.
	 *
	 * @param array       $rule    Rule data.
	 * @param string|null $country ISO code.
	 * @return string|null
	 */
	private static function match_destination( array $rule, $country ) {
		if ( $country && ! empty( $rule['countries'] ) && is_array( $rule['countries'] ) ) {
			$country = strtoupper( $country );
			foreach ( $rule['countries'] as $group ) {
				if ( empty( $group['codes'] ) || ! is_array( $group['codes'] ) ) {
					continue;
				}
				$codes = array_map( 'strtoupper', $group['codes'] );
				if ( in_array( $country, $codes, true ) ) {
					return isset( $group['destination'] ) ? (string) $group['destination'] : null;
				}
			}
		}

		return isset( $rule['default_destination'] ) ? (string) $rule['default_destination'] : null;
	}

	/**
	 * Turn a destination value (page id or URL) into an absolute URL.
	 *
	 * @param string $destination Page id or absolute URL.
	 * @return string|null
	 */
	public static function destination_url( $destination ) {
		$destination = trim( (string) $destination );
		if ( '' === $destination ) {
			return null;
		}

		if ( is_numeric( $destination ) ) {
			$url = get_permalink( (int) $destination );
			return $url ? $url : null;
		}

		if ( preg_match( '#^https?://#i', $destination ) ) {
			return esc_url_raw( $destination );
		}

		return null;
	}

	/**
	 * Whether a target URL points to the source page itself.
	 *
	 * Compares against the canonical URL of the source page (not the current
	 * request), so server mode and the REST endpoint behave the same.
	 *
	 * @param string $target  Absolute URL.
	 * @param int    $page_id Source page id.
	 * @return bool
	 */
	private static function same_location( $target, $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 ) {
			return false;
		}

		$target_key = self::normalize_url( $target );
		if ( null === $target_key ) {
			return false;
		}

		$source     = get_permalink( $page_id );
		$source_key = $source ? self::normalize_url( $source ) : null;
		if ( null !== $source_key && $source_key === $target_key ) {
			return true;
		}

		// Internal URL: resolve it to a post id and compare with the source.
		$home_host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$target_host = strtolower( (string) wp_parse_url( $target, PHP_URL_HOST ) );
		if ( '' !== $home_host && $home_host === $target_host ) {
			return url_to_postid( $target ) === $page_id;
		}

		return false;
	}

	/**
	 * Normalize a URL into a comparable key: host, path and query.
	 *
	 * Ignores scheme, default ports, fragment, trailing slash and the
	 * fcr_country test param; query args are compared as a sorted set.
	 *
	 * @param string $url Absolute URL.
	 * @return string|null Comparable key, or null when the URL has no host.
	 */
	private static function normalize_url( $url ) {
		$parts = wp_parse_url( trim( (string) $url ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}

		$host = strtolower( $parts['host'] );
		if ( isset( $parts['port'] ) && ! in_array( (int) $parts['port'], array( 80, 443 ), true ) ) {
			$host .= ':' . (int) $parts['port'];
		}

		$path = isset( $parts['path'] ) ? untrailingslashit( rawurldecode( $parts['path'] ) ) : '';

		$args = array();
		if ( ! empty( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $args );
		}
		unset( $args['fcr_country'] );
		ksort( $args );

		return $host . $path . '?' . http_build_query( $args );
	}
}
