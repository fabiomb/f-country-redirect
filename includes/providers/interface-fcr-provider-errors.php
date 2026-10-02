<?php
/**
 * Optional provider contract to report lookup errors.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Providers that can tell "no country" apart from a failed lookup.
 *
 * Kept separate from FCR_Provider so existing providers stay compatible.
 */
interface FCR_Provider_Error_Aware {

	/**
	 * Error of the last lookup() call, or null when it did not fail.
	 *
	 * @return array|null { code: int|string, message: string }
	 */
	public function last_error();
}
