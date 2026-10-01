<?php
/**
 * Plugin settings storage and defaults.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin configuration option.
 */
class FCR_Settings {

	const OPTION = 'fcr_settings';

	/**
	 * Default configuration values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'                   => false,
			'provider'                  => 'ipinfo_api', // ipinfo_api | ipinfo_local | maxmind_local | server_header.
			'server_country_var'        => 'GEOIP_COUNTRY_CODE', // server_header: $_SERVER variable read after CF-IPCountry.
			'server_header_fallback'    => 'none',       // server_header: none | ipinfo_api | ipinfo_local | maxmind_local.
			'ipinfo_token'              => '',
			'ipinfo_file'               => 'country_asn.mmdb', // ipinfo free MMDB filename.
			'maxmind_license_key'       => '',
			'maxmind_edition'           => 'GeoLite2-Country', // MaxMind edition id.
			'auto_update'               => 'weekly',      // Local DB auto update: off | weekly | daily (WP-Cron).
			'cache_mode'                => 'server',      // server | client.
			'anti_flicker'              => true,          // Client mode: hide the page until the redirect answer arrives.
			'anti_flicker_timeout'      => 1500,          // Client mode: anti-flicker safety timeout (ms, 300-5000).
			'cache_ttl'                 => 3600,          // Seconds to cache an IP->country result.
			'trust_proxy'               => false,         // Trust proxy headers (Cloudflare / X-Forwarded-For).
			'trusted_proxies'           => '',            // Extra proxy IPs/CIDRs, one per line or comma-separated.
			'trust_private_proxies'     => true,          // Private/loopback peers count as trusted proxies.
			'trust_cloudflare'          => true,          // Cloudflare edge ranges count as trusted proxies.
			'skip_logged_in'            => true,          // Do not redirect users who can manage options.
			'skip_bots'                 => true,          // Do not redirect known crawlers.
			'redirect_status'           => 302,           // 302 | 307 | 301 (advanced, discouraged).
			'preserve_query'            => true,          // Forward the visitor's query args (utm_*, gclid…) to the target.
			'hreflang'                  => false,         // Print hreflang alternates for each rule's pages (off: avoid duplicating SEO plugins).
			'hreflang_default_language' => '',            // Language for single-country groups without their own hreflang (e.g. es => es-AR).
			'stats_enabled'             => false,         // Opt-in aggregated redirect counters (rule x country x day, no IPs).
			'test_mode'                 => false,         // Allow simulating the country via the fcr_country URL param.
		);
	}

	/**
	 * Get the full settings array merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Persist a partial set of settings (merged over current values).
	 *
	 * @param array $data Values to update.
	 * @return void
	 */
	public static function update( array $data ) {
		$current = self::all();
		$merged  = array_merge( $current, $data );
		update_option( self::OPTION, $merged );
	}

	/**
	 * Whether redirection is globally enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) self::get( 'enabled', false );
	}
}
