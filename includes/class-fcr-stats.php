<?php
/**
 * Opt-in aggregated redirect statistics (rule x country x day, no IPs).
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Counts issued redirects per rule, country and day in the option 'fcr_stats'.
 *
 * Storage: array( 'Y-m-d' => array( rule_id => array( 'CC' => count ) ) ), not autoloaded,
 * keeping STATS_DAYS days. Cost: without a persistent object cache every redirect reads
 * and rewrites that option (one SELECT + one UPDATE); with one, counts are buffered in
 * the object cache and written at most every FLUSH_INTERVAL seconds (concurrent
 * requests may lose a few counts, and an evicted buffer loses its counts: the numbers
 * are approximate).
 */
class FCR_Stats {

	/** Option with the counters (not autoloaded). */
	const OPTION = 'fcr_stats';

	/** Days kept. */
	const STATS_DAYS = 90;

	/** Object cache group and key of the write buffer. */
	const CACHE_GROUP = 'fcr_stats';
	const BUFFER_KEY  = 'buffer';

	/** Seconds between buffer flushes to the option. */
	const FLUSH_INTERVAL = 300;

	/** Country key used when the redirect happened without a detected country. */
	const NO_COUNTRY = '--';

	/**
	 * Whether statistics are enabled.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) FCR_Settings::get( 'stats_enabled', false );
	}

	/**
	 * Count an issued redirect. Simulated visits (test mode) are not counted.
	 *
	 * @param string      $rule_id Rule id.
	 * @param string|null $country Country code or null.
	 * @return void
	 */
	public static function record( $rule_id, $country ) {
		if ( ! self::enabled() || '' === (string) $rule_id || FCR_Geolocation::simulated_country() ) {
			return;
		}
		$day     = wp_date( 'Y-m-d' );
		$country = $country ? strtoupper( (string) $country ) : self::NO_COUNTRY;

		if ( ! wp_using_ext_object_cache() ) {
			$stats = self::stored();
			self::add( $stats, $day, (string) $rule_id, $country, 1 );
			self::save( $stats );
			return;
		}

		$buffer = wp_cache_get( self::BUFFER_KEY, self::CACHE_GROUP );
		if ( ! is_array( $buffer ) || ! isset( $buffer['since'], $buffer['counts'] ) ) {
			$buffer = array(
				'since'  => time(),
				'counts' => array(),
			);
		}
		self::add( $buffer['counts'], $day, (string) $rule_id, $country, 1 );
		if ( time() - (int) $buffer['since'] >= self::FLUSH_INTERVAL ) {
			self::merge_and_save( $buffer['counts'] );
			wp_cache_delete( self::BUFFER_KEY, self::CACHE_GROUP );
		} else {
			wp_cache_set( self::BUFFER_KEY, $buffer, self::CACHE_GROUP );
		}
	}

	/**
	 * Write the object cache buffer (if any) to the option.
	 *
	 * @return void
	 */
	public static function flush() {
		if ( ! wp_using_ext_object_cache() ) {
			return;
		}
		$buffer = wp_cache_get( self::BUFFER_KEY, self::CACHE_GROUP );
		if ( is_array( $buffer ) && ! empty( $buffer['counts'] ) ) {
			self::merge_and_save( $buffer['counts'] );
		}
		wp_cache_delete( self::BUFFER_KEY, self::CACHE_GROUP );
	}

	/**
	 * Delete every counter.
	 *
	 * @return void
	 */
	public static function reset() {
		delete_option( self::OPTION );
		wp_cache_delete( self::BUFFER_KEY, self::CACHE_GROUP );
	}

	/**
	 * Stored counters.
	 *
	 * @return array
	 */
	public static function stored() {
		$stats = get_option( self::OPTION, array() );
		return is_array( $stats ) ? $stats : array();
	}

	/**
	 * Totals per rule and country over the last $days days, highest first.
	 *
	 * @param int $days Days (today included).
	 * @return array[] Rows { rule_id, country, count }.
	 */
	public static function summary( $days = 30 ) {
		$since  = wp_date( 'Y-m-d', time() - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
		$totals = array();
		foreach ( self::stored() as $day => $rules ) {
			if ( strcmp( (string) $day, $since ) < 0 || ! is_array( $rules ) ) {
				continue;
			}
			foreach ( $rules as $rule_id => $countries ) {
				foreach ( (array) $countries as $country => $count ) {
					$key = $rule_id . '|' . $country;
					if ( ! isset( $totals[ $key ] ) ) {
						$totals[ $key ] = array(
							'rule_id' => (string) $rule_id,
							'country' => (string) $country,
							'count'   => 0,
						);
					}
					$totals[ $key ]['count'] += (int) $count;
				}
			}
		}
		$rows = array_values( $totals );
		usort(
			$rows,
			static function ( $a, $b ) {
				return $b['count'] - $a['count'];
			}
		);
		return $rows;
	}

	/**
	 * Merge buffered counts into the stored option and save it.
	 *
	 * @param array $counts Counts with the stored shape.
	 * @return void
	 */
	private static function merge_and_save( array $counts ) {
		$stats = self::stored();
		foreach ( $counts as $day => $rules ) {
			foreach ( (array) $rules as $rule_id => $countries ) {
				foreach ( (array) $countries as $country => $count ) {
					self::add( $stats, (string) $day, (string) $rule_id, (string) $country, (int) $count );
				}
			}
		}
		self::save( $stats );
	}

	/**
	 * Add to a counter.
	 *
	 * @param array  $stats   Counters (by reference).
	 * @param string $day     Y-m-d.
	 * @param string $rule_id Rule id.
	 * @param string $country Country key.
	 * @param int    $count   Amount.
	 * @return void
	 */
	private static function add( array &$stats, $day, $rule_id, $country, $count ) {
		if ( ! isset( $stats[ $day ][ $rule_id ][ $country ] ) ) {
			$stats[ $day ][ $rule_id ][ $country ] = 0;
		}
		$stats[ $day ][ $rule_id ][ $country ] += $count;
	}

	/**
	 * Drop days older than STATS_DAYS and save (not autoloaded).
	 *
	 * @param array $stats Counters.
	 * @return void
	 */
	private static function save( array $stats ) {
		$oldest = wp_date( 'Y-m-d', time() - ( self::STATS_DAYS - 1 ) * DAY_IN_SECONDS );
		foreach ( array_keys( $stats ) as $day ) {
			if ( strcmp( (string) $day, $oldest ) < 0 ) {
				unset( $stats[ $day ] );
			}
		}
		ksort( $stats );
		update_option( self::OPTION, $stats, false );
	}
}
