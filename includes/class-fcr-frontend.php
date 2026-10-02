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
		// Priority 1: before the theme's styles (8) and scripts (9), so the redirect starts
		// (and the anti-flicker class is set) before anything heavy loads or paints.
		add_action( 'wp_head', array( $this, 'maybe_print_client' ), 1 );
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
	 * @param int $page_id Page being viewed (source page or market-locked destination).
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
		 * @param int  $page_id Page being viewed (source or market-locked page).
		 */
		return (bool) apply_filters( 'fcr_skip_visitor', $skip, (int) $page_id );
	}

	/**
	 * Whether the visitor can edit the source page (editors, administrators, its author).
	 *
	 * REST requests without a nonce run as user 0, so fall back to the logged_in cookie.
	 *
	 * @param int $page_id Page being viewed.
	 * @return bool
	 */
	private static function visitor_can_edit( $page_id ) {
		// Path rules outside a single post (archives…): anyone who can edit content.
		$cap  = $page_id > 0 ? 'edit_post' : 'edit_posts';
		$args = $page_id > 0 ? array( (int) $page_id ) : array();
		if ( is_user_logged_in() ) {
			return current_user_can( $cap, ...$args );
		}

		$user_id = wp_validate_auth_cookie( '', 'logged_in' );
		return $user_id && user_can( $user_id, $cap, ...$args );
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
		$path    = FCR_Rules::current_path();
		$match   = FCR_Rules::find_for_request( $page_id, $path );
		$locked  = (bool) FCR_Rules::locking_rules( $page_id ); // Market lock (#26): a locked destination page.
		if ( ( ! $match && ! $locked ) || self::is_excluded_visitor( $page_id ) ) {
			return;
		}

		$country = FCR_Geolocation::resolve_country();

		// The page's own rule runs first; the lock applies when it does not redirect (stay / none).
		$redirect = $match ? FCR_Redirect_Engine::resolve_request( $page_id, $path, $country ) : null;
		if ( $redirect ) {
			$this->redirect( $redirect['url'], $redirect['rule']['id'], $country );
		}

		if ( $locked ) {
			$lock = FCR_Redirect_Engine::explain_lock( $page_id, $country );
			if ( 'redirect' === $lock['action'] ) {
				$this->redirect( $lock['url'], $lock['rule']['id'], $country );
			}
		}
	}

	/**
	 * Count and send a redirect (configured status, X-Redirect-By, no-cache) and stop.
	 *
	 * @param string      $target  Absolute target URL.
	 * @param string      $rule_id Rule that decided.
	 * @param string|null $country Visitor country.
	 * @return void
	 */
	private function redirect( $target, $rule_id, $country ) {
		FCR_Stats::record( $rule_id, $country );
		if ( FCR_Settings::get( 'preserve_query', true ) && ! empty( $_SERVER['QUERY_STRING'] ) ) {
			// Raw on purpose: with_query() keeps the original encoding and escapes the result.
			$query  = wp_unslash( $_SERVER['QUERY_STRING'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$target = FCR_Redirect_Engine::with_query( $target, $query, self::routing_query_vars() );
		}
		// The answer depends on the visitor: never cacheable (nocache_headers() before redirecting).
		nocache_headers();
		wp_redirect( $target, self::redirect_status(), 'F Country Redirect' ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	/**
	 * Configured redirect status: 302 (default), 307 or 301 (advanced, discouraged).
	 *
	 * @return int
	 */
	public static function redirect_status() {
		$status = (int) FCR_Settings::get( 'redirect_status', 302 );
		return in_array( $status, array( 301, 302, 307 ), true ) ? $status : 302;
	}

	/**
	 * Print the client-side resolver inline at the top of <head> in client cache mode.
	 *
	 * The HTML may be stored by a page cache, so the script is printed on every
	 * source page and every market-locked destination page (#26) regardless of the
	 * visitor; audience checks run in the REST endpoint.
	 * public/assets/f-country-redirect.js is the single source: it is read and inlined
	 * (no extra request, runs before the page paints).
	 *
	 * @return void
	 */
	public function maybe_print_client() {
		if ( 'client' !== FCR_Settings::get( 'cache_mode', 'server' ) ) {
			return;
		}
		if ( ! $this->is_request_eligible() ) {
			return;
		}

		$page_id = FCR_Plugin::current_page_id();
		$match   = FCR_Rules::find_for_request( $page_id, FCR_Rules::current_path() );
		if ( ! $match && ! FCR_Rules::locking_rules( $page_id ) ) {
			return;
		}

		$source = self::client_script_source();
		if ( '' === $source ) {
			return;
		}

		$config = array(
			'endpoint'      => esc_url_raw( rest_url( 'f-country-redirect/v1/resolve' ) ),
			'pageId'        => $page_id,
			'byPath'        => $match && 0 === strpos( $match['key'], 'path:' ), // Path rule: the script sends location.pathname.
			'preserveQuery' => (bool) FCR_Settings::get( 'preserve_query', true ),
			'dropParams'    => self::routing_query_vars(),
			'antiFlicker'   => (bool) FCR_Settings::get( 'anti_flicker', true ),
			'timeout'       => self::anti_flicker_timeout(),
		);
		// JSON_HEX_TAG keeps "</script>" out of the inline code whatever the values contain.
		$code = 'var FCountryRedirect = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ";\n" . $source;

		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag( $code, array( 'id' => 'f-country-redirect-js' ) );
		} else { // WordPress < 5.7.
			echo "<script id=\"f-country-redirect-js\">\n" . $code . "\n</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Contents of the client script (read once per request).
	 *
	 * @return string
	 */
	private static function client_script_source() {
		static $source = null;
		if ( null === $source ) {
			$file = FCR_PATH . 'public/assets/f-country-redirect.js';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$source = is_readable( $file ) ? trim( (string) file_get_contents( $file ) ) : '';
		}
		return $source;
	}

	/**
	 * Anti-flicker safety timeout in milliseconds, clamped to 300-5000.
	 *
	 * @return int
	 */
	public static function anti_flicker_timeout() {
		return max( 300, min( 5000, (int) FCR_Settings::get( 'anti_flicker_timeout', 1500 ) ) );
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
