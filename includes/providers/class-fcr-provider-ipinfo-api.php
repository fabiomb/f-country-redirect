<?php
/**
 * ipinfo.io API geolocation provider (real time, token required).
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves country codes through the ipinfo.io HTTP API.
 *
 * Tells "no country" (200 without a code) apart from errors (transport / non-200),
 * persists the last error for the admin screens and opens a circuit breaker after
 * repeated consecutive errors so a failing API does not slow every request down.
 */
class FCR_Provider_Ipinfo_Api implements FCR_Provider, FCR_Provider_Error_Aware {

	/** Option with the last API error (code, message, time). Not autoloaded. */
	const ERROR_OPTION = 'fcr_provider_error';

	/** Transient counting consecutive errors. */
	const ERRORS_TRANSIENT = 'fcr_api_errors';

	/** Transient that blocks HTTP calls while the breaker is open. */
	const BREAKER_TRANSIENT = 'fcr_api_breaker';

	/** Consecutive errors that open the breaker. */
	const BREAKER_THRESHOLD = 5;

	/** Seconds the breaker stays open. */
	const BREAKER_SECONDS = 300;

	/**
	 * API token.
	 *
	 * @var string
	 */
	private $token;

	/**
	 * Error of the last lookup, or null.
	 *
	 * @var array|null
	 */
	private $last_error = null;

	/**
	 * Constructor.
	 *
	 * @param string $token ipinfo.io API token.
	 */
	public function __construct( $token ) {
		$this->token = trim( (string) $token );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $ip IP address.
	 * @return string|null
	 */
	public function lookup( $ip ) {
		$this->last_error = null;

		if ( ! $this->is_ready() ) {
			return null;
		}

		if ( false !== get_transient( self::BREAKER_TRANSIENT ) ) {
			$this->last_error = array(
				'code'    => 'fcr_breaker',
				'message' => __( 'Consultas a la API pausadas por errores repetidos.', 'f-country-redirect' ),
			);
			return null;
		}

		$url = sprintf(
			'https://ipinfo.io/%s/country?token=%s',
			rawurlencode( $ip ),
			rawurlencode( $this->token )
		);

		$response = wp_remote_get(
			$url,
			array(
				/**
				 * Filter the ipinfo.io API timeout in seconds.
				 *
				 * @param float $timeout Timeout (default 2).
				 */
				'timeout' => (float) apply_filters( 'fcr_ipinfo_timeout', 2 ),
				'headers' => array( 'Accept' => 'text/plain' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $this->fail( $response->get_error_code(), $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$detail = trim( wp_remote_retrieve_response_message( $response ) . ' ' . substr( wp_strip_all_tags( wp_remote_retrieve_body( $response ) ), 0, 160 ) );
			return $this->fail( $code, $detail );
		}

		$this->succeed();

		$body = trim( wp_remote_retrieve_body( $response ) );
		if ( preg_match( '/^[A-Za-z]{2}$/', $body ) ) {
			return strtoupper( $body );
		}

		return null; // Valid answer without a country (bogon, unknown range).
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array|null
	 */
	public function last_error() {
		return $this->last_error;
	}

	/**
	 * Record a failed lookup: last error, persisted error, consecutive counter and breaker.
	 *
	 * @param int|string $code    HTTP status or WP_Error code.
	 * @param string     $message Error detail.
	 * @return null
	 */
	private function fail( $code, $message ) {
		$this->last_error = array(
			'code'    => $code,
			'message' => $this->redact( $message ),
		);

		update_option( self::ERROR_OPTION, $this->last_error + array( 'time' => time() ), false );

		$count = (int) get_transient( self::ERRORS_TRANSIENT ) + 1;
		set_transient( self::ERRORS_TRANSIENT, $count, HOUR_IN_SECONDS );
		// The counter is not reset when the breaker opens: after it expires, one more
		// failed probe opens it again right away.
		if ( $count >= self::BREAKER_THRESHOLD ) {
			set_transient( self::BREAKER_TRANSIENT, time(), self::BREAKER_SECONDS );
		}

		return null;
	}

	/**
	 * Reset the error state after a successful call, writing only when there is state.
	 *
	 * @return void
	 */
	private function succeed() {
		if ( false !== get_transient( self::ERRORS_TRANSIENT ) ) {
			delete_transient( self::ERRORS_TRANSIENT );
		}
		if ( false !== get_option( self::ERROR_OPTION, false ) ) {
			delete_option( self::ERROR_OPTION );
		}
	}

	/**
	 * Remove the token and URL query strings from an error message.
	 *
	 * @param string $message Raw message.
	 * @return string
	 */
	private function redact( $message ) {
		$message = preg_replace( '#(https?://[^\s?\'"<>]+)\?[^\s\'"<>]*#i', '$1', (string) $message );
		if ( '' !== $this->token ) {
			$message = str_replace( array( $this->token, rawurlencode( $this->token ) ), '***', $message );
		}
		return sanitize_text_field( $message );
	}

	/**
	 * Last persisted API error.
	 *
	 * @return array|null { code, message, time }
	 */
	public static function stored_error() {
		$error = get_option( self::ERROR_OPTION, false );
		return ( is_array( $error ) && isset( $error['code'], $error['time'] ) ) ? $error + array( 'message' => '' ) : null;
	}

	/**
	 * Whether the circuit breaker is currently open.
	 *
	 * @return bool
	 */
	public static function breaker_open() {
		return false !== get_transient( self::BREAKER_TRANSIENT );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return bool
	 */
	public function is_ready() {
		return '' !== $this->token;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function status_message() {
		if ( ! $this->is_ready() ) {
			return __( 'Falta el token de ipinfo.io.', 'f-country-redirect' );
		}
		return __( 'ipinfo.io API configurada.', 'f-country-redirect' );
	}
}
