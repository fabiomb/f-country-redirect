<?php
/**
 * Redirect rules repository (per source page).
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores and queries redirect rules.
 *
 * A rule maps a source page to a default destination plus N country groups,
 * where each group points several country codes to one destination.
 *
 * Rule shape:
 * array(
 *   'id'                  => (string) unique id,
 *   'enabled'             => (bool),
 *   'name'                => (string) label,
 *   'source_id'           => (int) source page/post id,
 *   'default_destination' => (string) page id or absolute URL,
 *   'countries'           => array(
 *       array( 'codes' => array( 'US', 'CA' ), 'destination' => (string) page id or URL ),
 *   ),
 * )
 */
class FCR_Rules {

	const OPTION = 'fcr_rules';

	/**
	 * Get all stored rules.
	 *
	 * @return array
	 */
	public static function all() {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Get a single rule by id.
	 *
	 * @param string $id Rule id.
	 * @return array|null
	 */
	public static function get( $id ) {
		foreach ( self::all() as $rule ) {
			if ( isset( $rule['id'] ) && (string) $rule['id'] === (string) $id ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * Insert or update a rule.
	 *
	 * @param array $rule Rule data.
	 * @return string Rule id.
	 */
	public static function save( array $rule ) {
		$rules = self::all();

		if ( empty( $rule['id'] ) ) {
			$rule['id'] = uniqid( 'fcr_', false );
			$rules[]    = $rule;
		} else {
			$found = false;
			foreach ( $rules as $index => $existing ) {
				if ( (string) $existing['id'] === (string) $rule['id'] ) {
					$rules[ $index ] = $rule;
					$found           = true;
					break;
				}
			}
			if ( ! $found ) {
				$rules[] = $rule;
			}
		}

		update_option( self::OPTION, array_values( $rules ) );
		return $rule['id'];
	}

	/**
	 * Delete a rule by id.
	 *
	 * @param string $id Rule id.
	 * @return void
	 */
	public static function delete( $id ) {
		$rules = array_filter(
			self::all(),
			static function ( $rule ) use ( $id ) {
				return (string) $rule['id'] !== (string) $id;
			}
		);
		update_option( self::OPTION, array_values( $rules ) );
	}

	/**
	 * Find the first enabled rule whose source matches a page id.
	 *
	 * @param int $page_id Page/post id.
	 * @return array|null
	 */
	public static function find_by_source( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 ) {
			return null;
		}
		foreach ( self::all() as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			if ( (int) $rule['source_id'] === $page_id ) {
				return $rule;
			}
		}
		return null;
	}
}
