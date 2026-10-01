<?php
/**
 * Main plugin orchestrator.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin components together.
 */
class FCR_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var FCR_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return FCR_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor: boot components.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		( new FCR_Frontend() )->register();
		( new FCR_Rest() )->register();
		( new FCR_Auto_Update() )->register();
		( new FCR_Hreflang() )->register();
		( new FCR_Content() )->register();

		if ( is_admin() ) {
			( new FCR_Admin() )->register();
		}
	}

	/**
	 * Load the translation files.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'f-country-redirect', false, dirname( FCR_BASENAME ) . '/languages' );
	}

	/**
	 * Activation hook: seed default settings.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === get_option( FCR_Settings::OPTION, false ) ) {
			update_option( FCR_Settings::OPTION, FCR_Settings::defaults() );
		}
		FCR_Auto_Update::schedule();
	}

	/**
	 * Deactivation hook.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Keep data on deactivation (cleanup happens on uninstall); only stop the cron event.
		FCR_Auto_Update::unschedule();
	}

	/**
	 * Resolve the id of the current front-end page.
	 *
	 * @return int
	 */
	public static function current_page_id() {
		// page_on_front is only meaningful when the front page shows a static page; with
		// "latest posts" it may still hold a stale id and the home would match its rule.
		if ( is_front_page() && 'page' === get_option( 'show_on_front' ) ) {
			$front = (int) get_option( 'page_on_front' );
			if ( $front ) {
				return $front;
			}
		}
		// Only a single post/page (or the posts page) is an ID source: on archives the
		// queried object is a term or a user, whose id could collide with a post id.
		if ( is_singular() || ( is_home() && (int) get_option( 'page_for_posts' ) ) ) {
			return (int) get_queried_object_id();
		}
		return 0;
	}

	/**
	 * Basic crawler detection based on the user agent.
	 *
	 * @return bool
	 */
	public static function is_bot() {
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return false;
		}
		$ua = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		return (bool) preg_match( '/bot|crawl|slurp|spider|mediapartners|facebookexternalhit|embedly|quora|pinterest|bitlybot|whatsapp|telegrambot/i', $ua );
	}
}
