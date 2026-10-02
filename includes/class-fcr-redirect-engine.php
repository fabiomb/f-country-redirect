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
	 * Market lock (#26): what happens to a visitor viewing a page that is an internal
	 * destination of one or more rules with the market lock on.
	 *
	 * Each locking rule is asked where it would send this visitor from its source page: if
	 * any of them sends the visitor to this page, it is allowed; otherwise the first locking
	 * rule (list order) with a published target decides: its destination for the country, or
	 * its source page on "stay" / no destination. Without a detected country, 'allow' lets the
	 * visitor stay and 'source' treats them like a country without a group. A redirect that
	 * would bring the visitor back to this page (directly or through other rules) is dropped.
	 *
	 * @param int         $page_id Page being viewed.
	 * @param string|null $country ISO country code (uppercase) or null.
	 * @return array {
	 *     @type string      $action 'none' (the page is not locked) | 'allow' | 'redirect' |
	 *                               'unavailable' (no published page to send the visitor to) |
	 *                               'loop' (redirecting would bounce back here: the visitor stays).
	 *     @type string|null $url    Target URL for 'redirect'.
	 *     @type int         $page   Target page id for 'redirect' to an internal page, else 0.
	 *     @type array|null  $rule   Locking rule that decided (null for 'none').
	 * }
	 */
	public static function explain_lock( $page_id, $country ) {
		$page_id  = (int) $page_id;
		$decision = self::lock_decision( $page_id, $country );
		if ( 'redirect' === $decision['action'] && $decision['page'] > 0 && self::lock_returns( $page_id, $decision['page'], $country ) ) {
			$decision['action'] = 'loop';
			$decision['url']    = null;
		}
		return $decision;
	}

	/**
	 * Market lock decision for a page, without the loop guard.
	 *
	 * @param int         $page_id Page being viewed.
	 * @param string|null $country Country code or null.
	 * @return array See explain_lock().
	 */
	private static function lock_decision( $page_id, $country ) {
		$result = array(
			'action' => 'none',
			'url'    => null,
			'page'   => 0,
			'rule'   => null,
		);
		$rules  = FCR_Rules::locking_rules( $page_id );
		if ( ! $rules ) {
			return $result;
		}

		$fallback = null;
		foreach ( $rules as $rule ) {
			$step = self::lock_step( $rule, $page_id, $country );
			if ( 'allow' === $step['action'] ) {
				return array_merge( $result, $step, array( 'rule' => $rule ) ); // Any locking rule allows.
			}
			if ( null === $fallback && 'redirect' === $step['action'] ) {
				$fallback = array_merge( $result, $step, array( 'rule' => $rule ) );
			}
		}
		if ( $fallback ) {
			return $fallback;
		}
		$result['action'] = 'unavailable';
		$result['rule']   = $rules[0];
		return $result;
	}

	/**
	 * What one locking rule does with a visitor on one of its destination pages.
	 *
	 * @param array       $rule    Locking (ID) rule.
	 * @param int         $page_id Page being viewed.
	 * @param string|null $country Country code or null.
	 * @return array { action: 'allow' | 'redirect' | 'unavailable', url: string|null, page: int }
	 */
	private static function lock_step( array $rule, $page_id, $country ) {
		$allow = array(
			'action' => 'allow',
			'url'    => null,
			'page'   => 0,
		);
		if ( ! $country && 'allow' === FCR_Rules::lock_unknown( $rule ) ) {
			return $allow;
		}

		$outcome = self::explain( $rule, $country ? $country : null );
		if ( 'redirect' === $outcome['action'] ) {
			$url  = $outcome['url'];
			$page = ctype_digit( $outcome['destination'] ) ? (int) $outcome['destination'] : 0;
		} else {
			// "Stay", no destination or an unpublished one: this visitor belongs on the source page.
			$page = (int) $rule['source_id'];
			$url  = self::destination_url( (string) $page );
		}

		if ( $page === (int) $page_id || ( $url && self::same_location( $url, $page_id ) ) ) {
			return $allow; // The rule sends this visitor here.
		}
		if ( ! $url ) {
			return array(
				'action' => 'unavailable',
				'url'    => null,
				'page'   => 0,
			);
		}
		return array(
			'action' => 'redirect',
			'url'    => $url,
			'page'   => $page,
		);
	}

	/**
	 * Whether a visitor sent from a locked page to another page would end up back on it,
	 * following what each page does at runtime (its own rule first, then the market lock).
	 *
	 * @param int         $start   Locked page the visitor is on.
	 * @param int         $first   Page the lock would send them to.
	 * @param string|null $country Country code or null.
	 * @return bool
	 */
	private static function lock_returns( $start, $first, $country ) {
		$seen = array();
		$page = (int) $first;
		for ( $hop = 0; $hop < 20; $hop++ ) {
			if ( $page === $start ) {
				return true;
			}
			if ( isset( $seen[ $page ] ) ) {
				return false; // A cycle elsewhere: the guard of one of its pages stops it.
			}
			$seen[ $page ] = true;

			$next  = 0;
			$link  = get_permalink( $page );
			$path  = $link ? FCR_Rules::relative_path( $link ) : null;
			$match = FCR_Rules::find_for_request( $page, $path );
			if ( $match ) {
				$outcome = self::explain(
					$match['rule'],
					$country,
					array(
						'page_id' => $page,
						'path'    => (string) $path,
					)
				);
				if ( 'redirect' === $outcome['action'] ) {
					$next = ctype_digit( $outcome['destination'] ) ? (int) $outcome['destination'] : 0;
					if ( ! $next ) {
						return false; // External (or internal URL) target: not followed.
					}
				}
			}
			if ( ! $next ) {
				$lock = self::lock_decision( $page, $country );
				$next = 'redirect' === $lock['action'] ? (int) $lock['page'] : 0;
			}
			if ( $next <= 0 ) {
				return false;
			}
			$page = $next;
		}
		return true; // Too long a chain: do not start it.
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
