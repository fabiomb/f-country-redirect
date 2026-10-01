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
		$outcome = self::explain( $rule, $country );
		return 'redirect' === $outcome['action'] ? $outcome['url'] : null;
	}

	/**
	 * What a rule does for a country, without depending on the current request.
	 *
	 * @param array       $rule    Rule data.
	 * @param string|null $country ISO country code (uppercase) or null.
	 * @param array       $context Request context for path rules: page_id (post being viewed, 0
	 *                             if none) and path (relative to the home path), used by the loop guard.
	 * @return array {
	 *     @type string      $action      'redirect' | 'stay' (destination is the source page) |
	 *                                    'none' (no destination) | 'unavailable' (page not
	 *                                    published / missing, or invalid URL).
	 *     @type string|null $url         Target URL for 'redirect'.
	 *     @type string      $destination Matched destination value (page id or URL).
	 * }
	 */
	public static function explain( array $rule, $country, array $context = array() ) {
		// ID rules: the source page. Path rules: the page being viewed (if any) and the
		// request path, so a destination that matches the same path rule is "stay".
		$is_path     = 'path' === FCR_Rules::source_type( $rule );
		$page_id     = $is_path ? (int) ( isset( $context['page_id'] ) ? $context['page_id'] : 0 ) : (int) ( isset( $rule['source_id'] ) ? $rule['source_id'] : 0 );
		$path        = isset( $context['path'] ) ? (string) $context['path'] : '';
		$destination = trim( (string) self::match_destination( $rule, $country ) );
		$outcome     = array(
			'action'      => 'none',
			'url'         => null,
			'destination' => $destination,
		);
		if ( '' === $destination ) {
			return $outcome;
		}

		// Loop guard: never redirect a page to itself (destination equal to the source means "stay").
		if ( is_numeric( $destination ) && $page_id > 0 && (int) $destination === $page_id ) {
			$outcome['action'] = 'stay';
			return $outcome;
		}

		$target = self::destination_url( $destination );
		if ( ! $target ) {
			$outcome['action'] = 'unavailable';
			return $outcome;
		}
		if ( self::same_location( $target, $page_id ) || ( '' !== $path && self::same_path( $target, $path ) ) ) {
			$outcome['action'] = 'stay';
			return $outcome;
		}

		$outcome['action'] = 'redirect';
		$outcome['url']    = $target;
		return $outcome;
	}

	/**
	 * Pick the destination value (page id or URL) for a country.
	 *
	 * @param array       $rule    Rule data.
	 * @param string|null $country ISO code.
	 * @return string|null
	 */
	private static function match_destination( array $rule, $country ) {
		// Explicit countries beat region groups (@EU, @LATAM…), see FCR_Rules::match_group().
		$group = $country ? FCR_Rules::match_group( $rule, $country ) : null;
		if ( null !== $group ) {
			return isset( $group['destination'] ) ? (string) $group['destination'] : null;
		}

		return isset( $rule['default_destination'] ) ? (string) $rule['default_destination'] : null;
	}

	/**
	 * Turn a destination value (page id or URL) into an absolute URL.
	 *
	 * A page id only resolves while the page is published: a draft, scheduled,
	 * private or trashed page would give visitors a 404 (or leak its URL).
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
			if ( 'publish' !== get_post_status( (int) $destination ) ) {
				return null;
			}
			$url = get_permalink( (int) $destination );
			return $url ? $url : null;
		}

		if ( preg_match( '#^https?://#i', $destination ) ) {
			return esc_url_raw( $destination );
		}

		return null;
	}

	/**
	 * Append the current request's query args (utm_*, gclid…) to a target URL.
	 *
	 * Works on the raw query string so the original encoding is preserved. Skips
	 * fcr_country, any excluded key and any key the target already has (the target
	 * wins); array-style keys (a[]=1) are compared by their base key.
	 *
	 * @param string   $target       Absolute target URL.
	 * @param string   $query_string Raw query string of the current request.
	 * @param string[] $exclude      Extra keys to drop (e.g. WordPress routing vars).
	 * @return string
	 */
	public static function with_query( $target, $query_string, array $exclude = array() ) {
		$fragment = '';
		$hash     = strpos( $target, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $target, $hash );
			$target   = substr( $target, 0, $hash );
		}

		$skip = array_fill_keys( array_merge( array( 'fcr_country' ), $exclude ), true );
		foreach ( explode( '&', (string) wp_parse_url( $target, PHP_URL_QUERY ) ) as $pair ) {
			if ( '' !== $pair ) {
				$skip[ self::query_key( $pair ) ] = true;
			}
		}

		$extra = array();
		foreach ( explode( '&', ltrim( (string) $query_string, '?' ) ) as $pair ) {
			$key = self::query_key( $pair );
			if ( '' !== $key && ! isset( $skip[ $key ] ) ) {
				$extra[] = $pair;
			}
		}

		if ( $extra ) {
			if ( false === strpos( $target, '?' ) ) {
				$target .= '?';
			} elseif ( '?' !== substr( $target, -1 ) && '&' !== substr( $target, -1 ) ) {
				$target .= '&';
			}
			$target .= implode( '&', $extra );
		}

		return esc_url_raw( $target . $fragment );
	}

	/**
	 * Decoded base key of a raw query pair ('a%5B%5D=1' and 'a[]=1' => 'a').
	 *
	 * @param string $pair Raw "key=value" pair.
	 * @return string
	 */
	private static function query_key( $pair ) {
		$parts   = explode( '=', $pair, 2 );
		$key     = rawurldecode( str_replace( '+', ' ', $parts[0] ) );
		$bracket = strpos( $key, '[' );
		return false === $bracket ? $key : substr( $key, 0, $bracket );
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
	 * Whether a target URL on this site points to the given request path (relative to
	 * the home path, trailing-slash-insensitive).
	 *
	 * @param string $target Absolute URL.
	 * @param string $path   Request path relative to the home path.
	 * @return bool
	 */
	private static function same_path( $target, $path ) {
		$home_host   = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$target_host = strtolower( (string) wp_parse_url( $target, PHP_URL_HOST ) );
		if ( '' === $home_host || $home_host !== $target_host ) {
			return false;
		}
		return FCR_Rules::normalize_path( FCR_Rules::relative_path( $target ) ) === FCR_Rules::normalize_path( $path );
	}

	/**
	 * Redirect target for the current request (or a page id + relative path).
	 *
	 * @param int         $page_id Current post id (0 when not singular).
	 * @param string|null $path    Request path relative to the home path.
	 * @param string|null $country Country code.
	 * @return array|null { rule: array, url: string } when a redirect applies.
	 */
	public static function resolve_request( $page_id, $path, $country ) {
		$match = FCR_Rules::find_for_request( $page_id, $path );
		if ( ! $match ) {
			return null;
		}
		$outcome = self::explain(
			$match['rule'],
			$country,
			array(
				'page_id' => (int) $page_id,
				'path'    => (string) $path,
			)
		);
		return 'redirect' === $outcome['action'] ? array(
			'rule' => $match['rule'],
			'url'  => $outcome['url'],
		) : null;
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
