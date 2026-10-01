<?php
/**
 * File-based local provider (MMDB via FCR_Local_Db).
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves country codes from the downloaded MMDB file.
 */
class FCR_Provider_Local implements FCR_Provider {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $ip IP address.
	 * @return string|null
	 */
	public function lookup( $ip ) {
		return FCR_Local_Db::lookup( $ip );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return bool
	 */
	public function is_ready() {
		return FCR_Local_Db::available();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function status_message() {
		if ( ! FCR_Local_Db::available() ) {
			return __( 'No hay base local. Descargá el archivo MMDB en la pestaña “Base de datos”.', 'f-country-redirect' );
		}
		$info = FCR_Local_Db::info();
		$type = $info['type'] ? $info['type'] : __( 'MMDB', 'f-country-redirect' );
		/* translators: %s: database type string. */
		return sprintf( __( 'Base local lista (%s).', 'f-country-redirect' ), $type );
	}
}
