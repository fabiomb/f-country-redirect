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
	 * Detect the visitor IP.
	 *
	 * Proxy headers are only honoured when trust_proxy is on AND the direct peer
	 * (REMOTE_ADDR) is a trusted proxy; otherwise anyone could spoof them.
	 *
	 * @return string|null
	 */
	public static function get_client_ip() {
		$remote = self::server_ip( 'REMOTE_ADDR' );

		if ( ! $remote || ! FCR_Settings::get( 'trust_proxy', false ) || ! self::is_trusted_proxy( $remote ) ) {
			return $remote;
		}

		if ( FCR_Settings::get( 'trust_cloudflare', true ) && self::ip_in_ranges( $remote, self::cloudflare_ranges() ) ) {
			$cf = self::server_ip( 'HTTP_CF_CONNECTING_IP' );
			if ( $cf ) {
				return $cf;
			}
		}

		// X-Forwarded-For: the rightmost entries were added by our proxies; the first
		// non-trusted one walking right-to-left is the client. Left entries are spoofable.
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$chain = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			foreach ( array_reverse( $chain ) as $entry ) {
				$ip = self::normalize_ip( $entry );
				if ( $ip && ! self::is_trusted_proxy( $ip ) ) {
					return $ip;
				}
			}
		}

		$real = self::server_ip( 'HTTP_X_REAL_IP' );
		return $real ? $real : $remote;
	}

	/**
	 * Read and validate an IP from a $_SERVER key.
	 *
	 * @param string $key $_SERVER key.
	 * @return string|null
	 */
	private static function server_ip( $key ) {
		if ( empty( $_SERVER[ $key ] ) ) {
			return null;
		}
		return self::normalize_ip( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
	}

	/**
	 * Validate an IP, stripping brackets/ports and unwrapping IPv4-mapped IPv6.
	 *
	 * @param string $ip Raw value (e.g. '1.2.3.4', '1.2.3.4:80', '[2001:db8::1]:443').
	 * @return string|null
	 */
	public static function normalize_ip( $ip ) {
		$ip = trim( (string) $ip );
		if ( preg_match( '/^\[([^\]]+)\](?::\d+)?$/', $ip, $m ) ) {
			$ip = $m[1];
		} elseif ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m ) ) {
			$ip = $m[1];
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		if ( preg_match( '/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m ) ) {
			$ip = $m[1];
		}
		return $ip;
	}

	/**
	 * Whether an IP belongs to a proxy we trust to set forwarding headers.
	 *
	 * @param string $ip Valid IP.
	 * @return bool
	 */
	public static function is_trusted_proxy( $ip ) {
		if ( FCR_Settings::get( 'trust_private_proxies', true ) && self::ip_in_ranges( $ip, self::private_ranges() ) ) {
			return true;
		}
		if ( FCR_Settings::get( 'trust_cloudflare', true ) && self::ip_in_ranges( $ip, self::cloudflare_ranges() ) ) {
			return true;
		}
		return self::ip_in_ranges( $ip, self::parse_ip_list( FCR_Settings::get( 'trusted_proxies', '' ) ) );
	}

	/**
	 * Split a list of IPs/CIDRs (one per line or comma-separated), keeping valid entries.
	 *
	 * @param string $text Raw list.
	 * @return string[]
	 */
	public static function parse_ip_list( $text ) {
		$items = preg_split( '/[\s,]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_filter( $items, array( __CLASS__, 'is_valid_cidr' ) ) );
	}

	/**
	 * Private, loopback and link-local ranges (typical load balancers / reverse proxies).
	 *
	 * @return string[]
	 */
	public static function private_ranges() {
		return array( '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.0/8', '::1/128', 'fc00::/7', 'fe80::/10' );
	}

	/**
	 * Cloudflare edge ranges (https://www.cloudflare.com/ips/).
	 *
	 * @return string[]
	 */
	public static function cloudflare_ranges() {
		$ranges = array(
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		);

		/**
		 * Filter the Cloudflare IP ranges trusted for CF-Connecting-IP.
		 *
		 * @param string[] $ranges CIDR ranges.
		 */
		return (array) apply_filters( 'fcr_cloudflare_ranges', $ranges );
	}

	/**
	 * Whether an IP matches any of the given IPs/CIDRs.
	 *
	 * @param string   $ip     IP address.
	 * @param string[] $ranges IPs or CIDRs.
	 * @return bool
	 */
	public static function ip_in_ranges( $ip, array $ranges ) {
		foreach ( $ranges as $range ) {
			if ( self::cidr_match( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a string is a valid IP or CIDR (IPv4 or IPv6).
	 *
	 * @param string $cidr Candidate.
	 * @return bool
	 */
	public static function is_valid_cidr( $cidr ) {
		$parts = explode( '/', trim( (string) $cidr ), 2 );
		if ( ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( ! isset( $parts[1] ) ) {
			return true;
		}
		$max = false !== strpos( $parts[0], ':' ) ? 128 : 32;
		return ctype_digit( $parts[1] ) && (int) $parts[1] <= $max;
	}

	/**
	 * Match an IP against an IP or CIDR (IPv4 and IPv6). Invalid CIDRs never match.
	 *
	 * @param string $ip   IP address.
	 * @param string $cidr IP or CIDR (e.g. '10.0.0.0/8', '2606:4700::/32').
	 * @return bool
	 */
	public static function cidr_match( $ip, $cidr ) {
		if ( ! self::is_valid_cidr( $cidr ) || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$parts   = explode( '/', trim( (string) $cidr ), 2 );
		$ip_bin  = inet_pton( $ip );
		$net_bin = inet_pton( $parts[0] );
		if ( false === $ip_bin || false === $net_bin || strlen( $ip_bin ) !== strlen( $net_bin ) ) {
			return false; // Different families never match.
		}

		$bits  = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net_bin ) * 8;
		$bytes = intdiv( $bits, 8 );
		$rest  = $bits % 8;

		if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $net_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $rest > 0 ) {
			$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
			return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $net_bin[ $bytes ] ) & $mask );
		}
		return true;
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

		$provider = self::provider();
		$country  = $provider->lookup( $ip );
		$failed   = $provider instanceof FCR_Provider_Error_Aware && null !== $provider->last_error();

		if ( $ttl > 0 ) {
			// Cache negatives as empty string to avoid hammering the provider; a failed
			// lookup (not a real "no country") is cached briefly so it is retried soon.
			set_transient( $cache_key, null === $country ? '' : $country, $failed ? min( 60, $ttl ) : $ttl );
		}

		return $country;
	}
}
