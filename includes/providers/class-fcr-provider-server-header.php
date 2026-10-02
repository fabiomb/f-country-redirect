<?php
/**
 * Country supplied by the web server or CDN (Cloudflare CF-IPCountry, nginx geoip2,
 * Apache mod_maxminddb...), with an optional fallback provider.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the visitor country that the infrastructure already resolved, at zero cost.
 *
 * Trust model:
 * - Variables set by the web server itself (GEOIP_COUNTRY_CODE, MM_COUNTRY_CODE...) cannot be
 *   sent by the visitor: every request header reaches PHP prefixed with HTTP_. Trusted.
 * - HTTP headers (CF-IPCountry, or a custom HTTP_* variable such as HTTP_X_COUNTRY_CODE) can be
 *   forged by any client. They are only trusted when the connection (REMOTE_ADDR) comes from a
 *   Cloudflare edge, or, with "Confiar en proxy" on, from a trusted proxy (see #5).
 * - Unknown / pseudo codes (XX, T1 Tor, A1/A2/O1, EU/AP...) are ignored.
 */
class FCR_Provider_Server_Header implements FCR_Provider {

	/** Cloudflare country header ($_SERVER key). */
	const CF_HEADER = 'HTTP_CF_IPCOUNTRY';

	/** Default custom variable (nginx geoip2 / mod_geoip convention). */
	const DEFAULT_VAR = 'GEOIP_COUNTRY_CODE';

	/** Allowed fallback provider keys. */
	const FALLBACKS = array( 'none', 'ipinfo_api', 'ipinfo_local', 'maxmind_local' );

	/** Two-letter values that are not countries (unknown, Tor, legacy GeoIP pseudo codes). */
	const IGNORED = array( 'XX', 'T1', 'A1', 'A2', 'O1', 'AP', 'EU', 'ZZ' );

	/**
	 * {@inheritDoc}
	 *
	 * The server value does not depend on the IP argument (it describes the current
	 * request); without a value the fallback provider resolves the IP.
	 *
	 * @param string $ip IP address (only used by the fallback).
	 * @return string|null
	 */
	public function lookup( $ip ) {
		$detected = self::detect();
		if ( $detected['country'] ) {
			return $detected['country'];
		}
		$fallback = self::fallback_provider();
		return $fallback ? $fallback->lookup( $ip ) : null;
	}

	/**
	 * Country of the current request from the server variables, or null.
	 *
	 * @return string|null
	 */
	public static function country() {
		$detected = self::detect();
		return $detected['country'];
	}

	/**
	 * Inspect the server variables of the current request.
	 *
	 * @return array {
	 *     @type string|null $country Accepted country code.
	 *     @type string      $source  $_SERVER key it came from ('' when none).
	 *     @type string[]    $ignored Keys present but ignored, with the reason.
	 * }
	 */
	public static function detect() {
		$result = array(
			'country' => null,
			'source'  => '',
			'ignored' => array(),
		);

		$custom = self::server_var();
		$keys   = array( self::CF_HEADER, $custom );
		if ( 0 !== strpos( $custom, 'HTTP_' ) ) {
			// Apache prefixes environment variables with REDIRECT_ after an internal
			// rewrite (WordPress permalinks to index.php).
			$keys[] = 'REDIRECT_' . $custom;
		}

		foreach ( array_unique( $keys ) as $key ) {
			if ( ! isset( $_SERVER[ $key ] ) || '' === $_SERVER[ $key ] ) {
				continue;
			}
			if ( 0 === strpos( $key, 'HTTP_' ) && ! self::peer_trusted() ) {
				$result['ignored'][ $key ] = 'untrusted';
				continue;
			}
			$code = self::normalize( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
			if ( null === $code ) {
				$result['ignored'][ $key ] = 'invalid';
				continue;
			}
			$result['country'] = $code;
			$result['source']  = $key;
			break;
		}

		return $result;
	}

	/**
	 * Whether the direct peer may set country headers: a Cloudflare edge, or a trusted
	 * proxy when "Confiar en proxy" is on.
	 *
	 * @return bool
	 */
	public static function peer_trusted() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? FCR_Geolocation::normalize_ip( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : null;
		if ( ! $remote ) {
			return false;
		}
		if ( FCR_Geolocation::ip_in_ranges( $remote, FCR_Geolocation::cloudflare_ranges() ) ) {
			return true;
		}
		return FCR_Settings::get( 'trust_proxy', false ) && FCR_Geolocation::is_trusted_proxy( $remote );
	}

	/**
	 * Validate a raw value as a country code.
	 *
	 * @param string $value Raw value.
	 * @return string|null Uppercase code or null for empty / invalid / pseudo codes.
	 */
	public static function normalize( $value ) {
		$code = strtoupper( trim( (string) $value ) );
		if ( ! preg_match( '/^[A-Z]{2}$/', $code ) || in_array( $code, self::IGNORED, true ) ) {
			return null;
		}
		return $code;
	}

	/**
	 * Whether a custom server variable name is valid.
	 *
	 * @param string $name Variable name.
	 * @return bool
	 */
	public static function is_valid_var( $name ) {
		return (bool) preg_match( '/^[A-Z0-9_]+$/', (string) $name );
	}

	/**
	 * Configured custom server variable.
	 *
	 * @return string
	 */
	public static function server_var() {
		$name = (string) FCR_Settings::get( 'server_country_var', self::DEFAULT_VAR );
		return self::is_valid_var( $name ) ? $name : self::DEFAULT_VAR;
	}

	/**
	 * Configured fallback provider key, or null for none.
	 *
	 * @return string|null
	 */
	public static function fallback_key() {
		$key = (string) FCR_Settings::get( 'server_header_fallback', 'none' );
		return ( 'none' !== $key && in_array( $key, self::FALLBACKS, true ) ) ? $key : null;
	}

	/**
	 * Fallback provider instance, or null.
	 *
	 * @return FCR_Provider|null
	 */
	public static function fallback_provider() {
		$key = self::fallback_key();
		return $key ? FCR_Geolocation::provider( $key ) : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Always usable: without a server value it simply does not redirect (or uses the fallback).
	 *
	 * @return bool
	 */
	public function is_ready() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Describes what the current (admin) request received, which goes through the same
	 * CDN / web server as the visitors.
	 *
	 * @return string
	 */
	public function status_message() {
		$detected = self::detect();
		if ( $detected['country'] ) {
			/* translators: 1: country code, 2: server variable name. */
			$text = sprintf( __( 'País provisto por el servidor: esta página recibió %1$s en %2$s.', 'f-country-redirect' ), $detected['country'], $detected['source'] );
		} else {
			/* translators: 1: Cloudflare variable, 2: custom variable. */
			$text = sprintf( __( 'Esta página no recibió un país válido del servidor (%1$s o %2$s).', 'f-country-redirect' ), self::CF_HEADER, self::server_var() );
			foreach ( $detected['ignored'] as $key => $reason ) {
				$text .= ' ' . ( 'untrusted' === $reason
					/* translators: %s: server variable name. */
					? sprintf( __( '%s se ignoró porque la conexión no viene de Cloudflare ni de un proxy de confianza.', 'f-country-redirect' ), $key )
					/* translators: %s: server variable name. */
					: sprintf( __( '%s tiene un valor que no es un país (por ejemplo XX o T1).', 'f-country-redirect' ), $key ) );
			}
		}

		$fallback = self::fallback_provider();
		if ( $fallback ) {
			/* translators: %s: fallback provider status. */
			$text .= ' ' . sprintf( __( 'Sin país del servidor se usa la fuente de respaldo: %s', 'f-country-redirect' ), $fallback->status_message() );
		} else {
			$text .= ' ' . __( 'Sin país del servidor no se redirige (sin fuente de respaldo).', 'f-country-redirect' );
		}
		return $text;
	}
}
