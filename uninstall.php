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
$fcr_db_filename = get_option( 'fcr_db_filename', '' );
delete_option( 'fcr_db_filename' );
delete_option( 'fcr_provider_error' );
delete_option( 'fcr_cache_gen' );
delete_option( 'fcr_db_auto_update_last' );
delete_option( 'fcr_stats' );
wp_clear_scheduled_hook( 'fcr_db_auto_update' );
delete_transient( 'fcr_api_errors' );
delete_transient( 'fcr_api_breaker' );

// IP -> country entries in a persistent object cache (they also expire on their own).
if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
	wp_cache_flush_group( 'fcr_geo' );
	wp_cache_flush_group( 'fcr_stats' );
}

$table = $wpdb->prefix . 'fcr_ip2location';
// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

// Remove cached IP->country transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_fcr_geo_%' OR option_name LIKE '_transient_timeout_fcr_geo_%' OR option_name LIKE '_transient_fcr_rule_%' OR option_name LIKE '_transient_timeout_fcr_rule_%'" );

// Remove downloaded working files (including dotfiles such as .htaccess, which glob('*') skips).
$dir    = '';
$custom = defined( 'FCR_DATA_DIR' ) && '' !== (string) FCR_DATA_DIR;
if ( $custom ) {
	$dir = untrailingslashit( (string) FCR_DATA_DIR );
} else {
	$uploads = wp_upload_dir();
	if ( ! empty( $uploads['basedir'] ) ) {
		$dir = trailingslashit( $uploads['basedir'] ) . 'f-country-redirect';
	}
}
if ( '' !== $dir && is_dir( $dir ) ) {
	$prefix = is_string( $fcr_db_filename ) ? substr( $fcr_db_filename, 0, -5 ) : '';
	foreach ( (array) scandir( $dir ) as $name ) {
		if ( '.' === $name || '..' === $name || ! is_file( $dir . '/' . $name ) ) {
			continue;
		}
		// A custom FCR_DATA_DIR may be shared: only remove the plugin's own files there.
		$own = in_array( $name, array( 'db.mmdb', 'db.mmdb.new', 'download.tmp', 'maxmind-download.tar.gz' ), true )
			|| ( '' !== $prefix && 0 === strpos( $name, $prefix ) );
		if ( '.htaccess' === $name || 'index.php' === $name ) {
			$body = (string) file_get_contents( $dir . '/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$own  = false !== strpos( $body, 'F Country Redirect' ) || "<?php // Silence is golden.\n" === $body;
		}
		if ( ! $custom || $own ) {
			wp_delete_file( $dir . '/' . $name );
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
}
