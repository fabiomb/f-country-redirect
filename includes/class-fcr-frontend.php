<?php
/**
 * Front-end behaviour: server-side redirect and client (cache) mode assets.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the redirect logic into the front-end request.
 */
class FCR_Frontend {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_client' ) );
	}

	/**
	 * Whether the current request is eligible for redirection.
	 *
	 * @return bool
	 */
	private function is_eligible() {
		if ( ! FCR_Settings::is_enabled() ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() || is_trackback() ) {
			return false;
		}

		// While simulating, bypass the audience guards so the tester sees the redirect.
		if ( FCR_Geolocation::simulated_country() ) {
			return true;
		}

		if ( FCR_Settings::get( 'skip_logged_in', true ) && current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( FCR_Settings::get( 'skip_bots', true ) && FCR_Plugin::is_bot() ) {
			return false;
		}
		return true;
	}

	/**
	 * Perform the server-side redirect when in server cache mode.
	 *
	 * @return void
	 */
	public function maybe_redirect() {
		if ( 'server' !== FCR_Settings::get( 'cache_mode', 'server' ) ) {
			return;
		}
		if ( ! $this->is_eligible() ) {
			return;
		}

		$page_id = FCR_Plugin::current_page_id();
		if ( ! FCR_Rules::find_by_source( $page_id ) ) {
			return;
		}

		$country = FCR_Geolocation::resolve_country();
		$target  = FCR_Redirect_Engine::resolve( $page_id, $country );

		if ( $target ) {
			$status = 301 === (int) FCR_Settings::get( 'redirect_status', 302 ) ? 301 : 302;
			nocache_headers();
			wp_redirect( $target, $status ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}
	}

	/**
	 * Enqueue the client-side resolver when in client cache mode.
	 *
	 * @return void
	 */
	public function maybe_enqueue_client() {
		if ( 'client' !== FCR_Settings::get( 'cache_mode', 'server' ) ) {
			return;
		}
		if ( ! $this->is_eligible() ) {
			return;
		}

		$page_id = FCR_Plugin::current_page_id();
		if ( ! FCR_Rules::find_by_source( $page_id ) ) {
			return;
		}

		wp_enqueue_script(
			'f-country-redirect',
			FCR_URL . 'public/assets/f-country-redirect.js',
			array(),
			FCR_VERSION,
			true
		);

		wp_localize_script(
			'f-country-redirect',
			'FCountryRedirect',
			array(
				'endpoint'    => esc_url_raw( rest_url( 'f-country-redirect/v1/resolve' ) ),
				'pageId'      => $page_id,
				'testCountry' => (string) FCR_Geolocation::simulated_country(),
			)
		);
	}
}
