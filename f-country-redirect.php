<?php
/**
 * Plugin Name:       F Country Redirect
 * Plugin URI:        https://www.fabio.com.ar
 * Description:       Detecta el país de origen del visitante por su IP y redirecciona a una página destino configurada por país.
 * Version:           1.15.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Fabio Baccaglioni
 * Author URI:        https://www.fabio.com.ar
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       f-country-redirect
 * Domain Path:       /languages
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

define( 'FCR_VERSION', '1.15.0' );
define( 'FCR_FILE', __FILE__ );
define( 'FCR_PATH', plugin_dir_path( __FILE__ ) );
define( 'FCR_URL', plugin_dir_url( __FILE__ ) );
define( 'FCR_BASENAME', plugin_basename( __FILE__ ) );

require_once FCR_PATH . 'includes/class-fcr-settings.php';
require_once FCR_PATH . 'includes/class-fcr-rules.php';
require_once FCR_PATH . 'includes/class-fcr-countries.php';
require_once FCR_PATH . 'includes/class-fcr-mmdb-reader.php';
require_once FCR_PATH . 'includes/class-fcr-local-db.php';
require_once FCR_PATH . 'includes/class-fcr-auto-update.php';
require_once FCR_PATH . 'includes/class-fcr-stats.php';
require_once FCR_PATH . 'includes/class-fcr-hreflang.php';
require_once FCR_PATH . 'includes/class-fcr-transfer.php';
require_once FCR_PATH . 'includes/class-fcr-content.php';
require_once FCR_PATH . 'includes/providers/interface-fcr-provider.php';
require_once FCR_PATH . 'includes/providers/interface-fcr-provider-errors.php';
require_once FCR_PATH . 'includes/providers/class-fcr-provider-ipinfo-api.php';
require_once FCR_PATH . 'includes/providers/class-fcr-provider-local.php';
require_once FCR_PATH . 'includes/providers/class-fcr-provider-server-header.php';
require_once FCR_PATH . 'includes/class-fcr-geolocation.php';
require_once FCR_PATH . 'includes/class-fcr-redirect-engine.php';
require_once FCR_PATH . 'includes/class-fcr-frontend.php';
require_once FCR_PATH . 'includes/class-fcr-rest.php';
require_once FCR_PATH . 'includes/class-fcr-plugin.php';

// WP-CLI commands (wp fcr …).
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once FCR_PATH . 'includes/class-fcr-cli.php';
	FCR_CLI::register();
}

if ( is_admin() ) {
	require_once FCR_PATH . 'admin/class-fcr-admin.php';
	require_once FCR_PATH . 'admin/class-fcr-diagnostics.php';
}

register_activation_hook( __FILE__, array( 'FCR_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FCR_Plugin', 'deactivate' ) );

/**
 * Boot the plugin.
 *
 * @return FCR_Plugin
 */
function f_country_redirect() {
	return FCR_Plugin::instance();
}

f_country_redirect();
