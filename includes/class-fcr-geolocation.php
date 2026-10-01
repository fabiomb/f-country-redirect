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

	/** Autoloaded option with the cache generation (part of every cache key). */
	const CACHE_GEN_OPTION = 'fcr_cache_gen';

	/** Object cache group for IP -> country entries. */
	const CACHE_GROUP = 'fcr_geo';

	/**
	 * Per-request results, keyed by "provider|ip" ('' = no country).
	 *
	 * @var string[]
	 */
	private static $memo = array();

	/**
	 * Build the provider selected in settings (or the given one).
	 *
	 * @param string|null $key Provider key; defaults to the 'provider' setting.
	 * @return FCR_Provider
	 */
	public static function provider( $key = null ) {
		$provider = null === $key ? FCR_Settings::get( 'provider', 'ipinfo_api' ) : $key;

		switch ( $provider ) {
			case 'ipinfo_local':
			case 'maxmind_local':
				return new FCR_Provider_Local();
			case 'server_header':
				return new FCR_Provider_Server_Header();
			case 'ipinfo_api':
			default:
				return new FCR_Provider_Ipinfo_Api( FCR_Settings::get( 'ipinfo_token' ) );
		}
	}

	/**
	 * Key of the provider that resolves IPs: the selected one or, for 'server_header',
	 * its fallback (null when it has none).
	 *
	 * @return string|null
	 */
	public static function ip_provider_key() {
		$key = (string) FCR_Settings::get( 'provider', 'ipinfo_api' );
		return 'server_header' === $key ? FCR_Provider_Server_Header::fallback_key() : $key;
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
	 * Cache layers:
	 * - Per request: static array, always.
	 * - Local providers (MMDB): a lookup is cheaper than a wp_options round trip, so they
	 *   are only cached in a persistent object cache (group 'fcr_geo') when one exists.
	 * - ipinfo API: persistent object cache when available, otherwise a transient.
	 *
	 * @param string|null $ip Optional IP; defaults to the detected client IP.
	 * @return string|null Uppercase ISO code or null.
	 */
	public static function resolve_country( $ip = null ) {
		$simulated = self::simulated_country();
		if ( $simulated ) {
			return $simulated; // Bypass IP lookup and caching while testing.
		}

		$provider_key = (string) FCR_Settings::get( 'provider', 'ipinfo_api' );
		if ( 'server_header' === $provider_key ) {
			// The web server / CDN already resolved the country of this request: free, no
			// IP and no cache. Without a value, the fallback provider resolves the IP below.
			$country = FCR_Provider_Server_Header::country();
			if ( $country ) {
				return $country;
			}
			$provider_key = FCR_Provider_Server_Header::fallback_key();
			if ( null === $provider_key ) {
				return null;
			}
		}

		if ( null === $ip ) {
			$ip = self::get_client_ip();
		}
		if ( ! $ip ) {
			return null;
		}

		$memo_key = $provider_key . '|' . $ip;
		if ( ! isset( self::$memo[ $memo_key ] ) ) {
			$country                 = self::cached_lookup( $provider_key, $ip );
			self::$memo[ $memo_key ] = null === $country ? '' : $country;
		}

		return '' === self::$memo[ $memo_key ] ? null : self::$memo[ $memo_key ];
	}

	/**
	 * Look an IP up through the persistent cache that suits the provider.
	 *
	 * @param string $provider_key Provider setting value.
	 * @param string $ip           IP address.
	 * @return string|null
	 */
	private static function cached_lookup( $provider_key, $ip ) {
		$ttl          = (int) FCR_Settings::get( 'cache_ttl', 3600 );
		$object_cache = wp_using_ext_object_cache();
		$local        = in_array( $provider_key, array( 'ipinfo_local', 'maxmind_local' ), true );

		if ( $ttl <= 0 || ( $local && ! $object_cache ) ) {
			return self::provider( $provider_key )->lookup( $ip );
		}

		$cache_key = self::cache_key( $provider_key, $ip );
		if ( $object_cache ) {
			$found  = false;
			$cached = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
		} else {
			$cached = get_transient( $cache_key );
			$found  = false !== $cached;
		}
		if ( $found && is_string( $cached ) ) {
			return '' === $cached ? null : $cached;
		}

		$provider = self::provider( $provider_key );
		$country  = $provider->lookup( $ip );
		$failed   = $provider instanceof FCR_Provider_Error_Aware && null !== $provider->last_error();

		// Cache negatives as empty string to avoid hammering the provider; a failed
		// lookup (not a real "no country") is cached briefly so it is retried soon.
		$value  = null === $country ? '' : $country;
		$expire = $failed ? min( 60, $ttl ) : $ttl;
		if ( $object_cache ) {
			wp_cache_set( $cache_key, $value, self::CACHE_GROUP, $expire );
		} else {
			set_transient( $cache_key, $value, $expire );
		}

		return $country;
	}

	/**
	 * Persistent cache key for an IP: includes the cache generation, so entries written
	 * before a provider change or a database update are ignored.
	 *
	 * @param string $provider_key Provider setting value.
	 * @param string $ip           IP address.
	 * @return string
	 */
	public static function cache_key( $provider_key, $ip ) {
		return 'fcr_geo_' . self::cache_generation() . '_' . md5( $provider_key . '|' . $ip );
	}

	/**
	 * Current cache generation (autoloaded option, created on first use).
	 *
	 * @return int
	 */
	public static function cache_generation() {
		$gen = get_option( self::CACHE_GEN_OPTION, false );
		if ( false === $gen ) {
			$gen = 1;
			add_option( self::CACHE_GEN_OPTION, $gen, '', true );
		}
		return (int) $gen;
	}

	/**
	 * Invalidate every cached IP -> country entry by moving to a new generation.
	 *
	 * Called when the provider changes and after the local database is updated or deleted.
	 *
	 * @return void
	 */
	public static function bump_cache_generation() {
		update_option( self::CACHE_GEN_OPTION, self::cache_generation() + 1, true );
		self::$memo = array();
	}
}
