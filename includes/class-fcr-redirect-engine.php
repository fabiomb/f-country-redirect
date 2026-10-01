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

		// Loop guard: never redirect a page to itself.
		if ( is_numeric( $destination ) && (int) $destination === (int) $page_id ) {
			return null;
		}
		if ( self::same_location( $target ) ) {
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
	 * Whether a target URL points to the current request (path comparison).
	 *
	 * @param string $target Absolute URL.
	 * @return bool
	 */
	private static function same_location( $target ) {
		$current_path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
		$target_path  = wp_parse_url( $target, PHP_URL_PATH );

		if ( ! $current_path || ! $target_path ) {
			return false;
		}

		return untrailingslashit( $current_path ) === untrailingslashit( $target_path );
	}
}
