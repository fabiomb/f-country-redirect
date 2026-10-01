<?php
/**
 * Automatic update of the local MMDB database through WP-Cron.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Schedules and runs the periodic database download (ipinfo updates daily, GeoLite2
 * twice a week, and the GeoLite2 EULA requires not using data older than 30 days).
 */
class FCR_Auto_Update {

	/** WP-Cron event. */
	const HOOK = 'fcr_db_auto_update';

	/** Option with the last automatic result (not autoloaded): time, success, message. */
	const RESULT_OPTION = 'fcr_db_auto_update_last';

	/** Allowed intervals ('off' disables the event). */
	const INTERVALS = array( 'off', 'weekly', 'daily' );

	/** Age in days after which the database is reported as outdated. */
	const MAX_AGE_DAYS = 30;

	/** Delay of the first run when there is no previous download. */
	const FIRST_RUN_DELAY = 600;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		// Upgrades do not run the activation hook: create the event if it is missing.
		add_action( 'admin_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Add a 'weekly' schedule when core does not provide one (WordPress < 5.4).
	 *
	 * @param array $schedules Cron schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Una vez por semana', 'f-country-redirect' ),
			);
		}
		return $schedules;
	}

	/**
	 * Configured interval.
	 *
	 * @return string 'off' | 'weekly' | 'daily'.
	 */
	public static function interval() {
		$interval = (string) FCR_Settings::get( 'auto_update', 'weekly' );
		return in_array( $interval, self::INTERVALS, true ) ? $interval : 'weekly';
	}

	/**
	 * Whether automatic updates apply: interval on, a local source in use (directly or
	 * as fallback of the server / CDN provider) and its credential configured.
	 *
	 * @return bool
	 */
	public static function applies() {
		if ( 'off' === self::interval() ) {
			return false;
		}
		$source = FCR_Local_Db::active_source();
		return $source && '' !== trim( FCR_Local_Db::source_token( $source ) );
	}

	/**
	 * (Re)schedule the event from the current settings: next run one interval after the
	 * last download (or in 10 minutes when there is none or it is overdue).
	 *
	 * @return void
	 */
	public static function schedule() {
		wp_clear_scheduled_hook( self::HOOK );
		if ( ! self::applies() ) {
			return;
		}
		$interval = self::interval();
		$seconds  = 'daily' === $interval ? DAY_IN_SECONDS : WEEK_IN_SECONDS;
		$last     = (int) get_option( 'fcr_last_import', 0 );
		$next     = $last > 0 ? $last + $seconds : 0;
		if ( $next < time() + self::FIRST_RUN_DELAY ) {
			$next = time() + self::FIRST_RUN_DELAY;
		}
		wp_schedule_event( $next, $interval, self::HOOK );
	}

	/**
	 * Remove the event (deactivation and uninstall).
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Keep the event in sync with the settings (admin requests only, cheap: the cron
	 * array is autoloaded).
	 *
	 * @return void
	 */
	public static function ensure_scheduled() {
		$scheduled = wp_next_scheduled( self::HOOK );
		if ( self::applies() ) {
			$current = $scheduled ? wp_get_schedule( self::HOOK ) : false;
			if ( ! $scheduled || self::interval() !== $current ) {
				self::schedule();
			}
		} elseif ( $scheduled ) {
			self::unschedule();
		}
	}

	/**
	 * Cron job: download the database under the shared lock. On failure the previous
	 * file stays in place (update() only replaces it after validating the new one).
	 *
	 * @return array|null Recorded result, or null when it does not apply.
	 */
	public static function run() {
		if ( ! self::applies() ) {
			return null;
		}

		$result = FCR_Local_Db::update_with_lock();
		if ( is_wp_error( $result ) && 'fcr_locked' === $result->get_error_code() ) {
			$record = array(
				'time'    => time(),
				'success' => null, // Skipped: a manual update was running.
				'message' => $result->get_error_message(),
			);
		} elseif ( is_wp_error( $result ) ) {
			$record = array(
				'time'    => time(),
				'success' => false,
				'message' => $result->get_error_message(),
			);
		} else {
			$record = array(
				'time'    => time(),
				'success' => true,
				'message' => $result['build_epoch']
					/* translators: %s: database build date. */
					? sprintf( __( 'Base actualizada (compilada el %s).', 'f-country-redirect' ), wp_date( 'Y-m-d', (int) $result['build_epoch'] ) )
					: __( 'Base actualizada.', 'f-country-redirect' ),
			);
		}
		update_option( self::RESULT_OPTION, $record, false );
		return $record;
	}

	/**
	 * Last automatic result.
	 *
	 * @return array|null { time: int, success: bool|null, message: string }
	 */
	public static function last_result() {
		$result = get_option( self::RESULT_OPTION, false );
		return ( is_array( $result ) && isset( $result['time'] ) ) ? $result + array( 'success' => null, 'message' => '' ) : null;
	}

	/**
	 * Warnings for the plugin screens: outdated database or failed automatic update.
	 *
	 * @return string[]
	 */
	public static function warnings() {
		if ( ! FCR_Local_Db::active_source() ) {
			return array();
		}
		$warnings = array();

		$info = FCR_Local_Db::info();
		if ( $info['present'] && $info['build_epoch'] > 0 ) {
			$days = (int) floor( ( time() - (int) $info['build_epoch'] ) / DAY_IN_SECONDS );
			if ( $days > self::MAX_AGE_DAYS ) {
				$warnings[] = sprintf(
					/* translators: 1: age in days, 2: build date. */
					__( 'La base local tiene %1$d días (compilada el %2$s). ipinfo y GeoLite2 se actualizan seguido y la licencia de GeoLite2 exige no usar datos de más de 30 días: actualizala en Base de datos o activá la actualización automática.', 'f-country-redirect' ),
					$days,
					wp_date( 'Y-m-d', (int) $info['build_epoch'] )
				);
			}
		}

		$last = self::last_result();
		if ( $last && false === $last['success'] ) {
			$warnings[] = sprintf(
				/* translators: 1: date and time, 2: error message. */
				__( 'La actualización automática de la base local falló el %1$s: %2$s Se sigue usando la base anterior.', 'f-country-redirect' ),
				wp_date( get_option( 'date_format' ) . ' H:i', (int) $last['time'] ),
				$last['message']
			);
		}
		return $warnings;
	}
}
