<?php
/**
 * ipinfo.io API geolocation provider (real time, token required).
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves country codes through the ipinfo.io HTTP API.
 */
class FCR_Provider_Ipinfo_Api implements FCR_Provider {

	/**
	 * API token.
	 *
	 * @var string
	 */
	private $token;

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
		if ( ! $this->is_ready() ) {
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
				'timeout' => 5,
				'headers' => array( 'Accept' => 'text/plain' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = trim( wp_remote_retrieve_body( $response ) );
		if ( preg_match( '/^[A-Za-z]{2}$/', $body ) ) {
			return strtoupper( $body );
		}

		return null;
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
