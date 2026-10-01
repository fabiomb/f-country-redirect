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
	 * Whether the current request context allows redirection (plugin on, front-end page view).
	 *
	 * Does not depend on who the visitor is, so it is safe to use for cacheable HTML.
	 *
	 * @return bool
	 */
	private function is_request_eligible() {
		if ( ! FCR_Settings::is_enabled() ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() || is_trackback() ) {
			return false;
		}
		// Editors previewing a draft or using the Customizer must see the page itself.
		if ( is_preview() || is_customize_preview() ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether the current visitor must be left alone (users who can edit the page, bots).
	 *
	 * Shared by the server redirect and the REST endpoint so both apply the same rules.
	 *
	 * @param int $page_id Source page id.
	 * @return bool
	 */
	public static function is_excluded_visitor( $page_id ) {
		// While simulating, bypass the audience guards so the tester sees the redirect.
		if ( FCR_Geolocation::simulated_country() ) {
			return false;
		}

		$skip = ( FCR_Settings::get( 'skip_logged_in', true ) && self::visitor_can_edit( $page_id ) )
			|| ( FCR_Settings::get( 'skip_bots', true ) && FCR_Plugin::is_bot() );

		/**
		 * Filter whether the current visitor is excluded from the redirect.
		 *
		 * @param bool $skip    Whether to skip the redirect.
		 * @param int  $page_id Source page id.
		 */
		return (bool) apply_filters( 'fcr_skip_visitor', $skip, (int) $page_id );
	}

	/**
	 * Whether the visitor can edit the source page (editors, administrators, its author).
	 *
	 * REST requests without a nonce run as user 0, so fall back to the logged_in cookie.
	 *
	 * @param int $page_id Source page id.
	 * @return bool
	 */
	private static function visitor_can_edit( $page_id ) {
		if ( is_user_logged_in() ) {
			return current_user_can( 'edit_post', (int) $page_id );
		}

		$user_id = wp_validate_auth_cookie( '', 'logged_in' );
		return $user_id && user_can( $user_id, 'edit_post', (int) $page_id );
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
		if ( ! $this->is_request_eligible() ) {
			return;
		}

		$page_id = FCR_Plugin::current_page_id();
		if ( ! FCR_Rules::find_by_source( $page_id ) || self::is_excluded_visitor( $page_id ) ) {
			return;
		}

		$country = FCR_Geolocation::resolve_country();
		$target  = FCR_Redirect_Engine::resolve( $page_id, $country );

		if ( $target ) {
			if ( FCR_Settings::get( 'preserve_query', true ) && ! empty( $_SERVER['QUERY_STRING'] ) ) {
				// Raw on purpose: with_query() keeps the original encoding and escapes the result.
				$query  = wp_unslash( $_SERVER['QUERY_STRING'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$target = FCR_Redirect_Engine::with_query( $target, $query, self::routing_query_vars() );
			}
			$status = 301 === (int) FCR_Settings::get( 'redirect_status', 302 ) ? 301 : 302;
			nocache_headers();
			wp_redirect( $target, $status ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}
	}

	/**
	 * Enqueue the client-side resolver when in client cache mode.
	 *
	 * The HTML may be stored by a page cache, so the script is printed on every
	 * source page regardless of the visitor; audience checks run in the REST endpoint.
	 *
	 * @return void
	 */
	public function maybe_enqueue_client() {
		if ( 'client' !== FCR_Settings::get( 'cache_mode', 'server' ) ) {
			return;
		}
		if ( ! $this->is_request_eligible() ) {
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
				'endpoint'      => esc_url_raw( rest_url( 'f-country-redirect/v1/resolve' ) ),
				'pageId'        => $page_id,
				'preserveQuery' => (bool) FCR_Settings::get( 'preserve_query', true ),
				'dropParams'    => self::routing_query_vars(),
			)
		);
	}

	/**
	 * Query vars WordPress used to route this request (e.g. page_id with plain
	 * permalinks): they belong to the source page and must not be forwarded.
	 *
	 * @return string[]
	 */
	private static function routing_query_vars() {
		global $wp;
		return ( $wp instanceof WP && is_array( $wp->query_vars ) ) ? array_keys( $wp->query_vars ) : array();
	}
}
