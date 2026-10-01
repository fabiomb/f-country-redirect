<?php
/**
 * Uninstall cleanup: remove options and the lookup table.
 *
 * @package FCountryRedirect
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'fcr_settings' );
delete_option( 'fcr_rules' );
delete_option( 'fcr_import_state' );
delete_option( 'fcr_last_import' );
delete_option( 'fcr_db_source' );

$table = $wpdb->prefix . 'fcr_ip2location';
// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

// Remove cached IP->country transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_fcr_geo_%' OR option_name LIKE '_transient_timeout_fcr_geo_%'" );

// Remove downloaded working files.
$uploads = wp_upload_dir();
if ( ! empty( $uploads['basedir'] ) ) {
	$dir = trailingslashit( $uploads['basedir'] ) . 'f-country-redirect';
	if ( is_dir( $dir ) ) {
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
