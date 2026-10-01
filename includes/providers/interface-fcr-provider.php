<?php
/**
 * Geolocation provider contract.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every geolocation source implements this contract.
 */
interface FCR_Provider {

	/**
	 * Resolve an IP address to an ISO 3166-1 alpha-2 country code.
	 *
	 * @param string $ip IPv4 or IPv6 address.
	 * @return string|null Uppercase two-letter code, or null when unknown.
	 */
	public function lookup( $ip );

	/**
	 * Whether the provider is configured and usable.
	 *
	 * @return bool
	 */
	public function is_ready();

	/**
	 * Human readable status for the admin screens.
	 *
	 * @return string
	 */
	public function status_message();
}
