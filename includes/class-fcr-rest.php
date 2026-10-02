<?php
/**
 * REST endpoint used by the client (cache) mode to resolve redirects.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exposes a public route that returns the target URL for the current visitor.
 */
class FCR_Rest {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the resolve route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'f-country-redirect/v1',
			'/resolve',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( $this, 'resolve' ),
				'args'                => array(
					'page_id' => array(
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					// location.pathname of the page, for path rules (#22).
					'path'    => array(
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'sanitize_path' ),
					),
				),
			)
		);
	}

	/**
	 * Resolve the redirect target for a page id using the visitor IP: the page's own rule
	 * first, then the market lock (#26) when the page is a locked destination.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function resolve( WP_REST_Request $request ) {
		$response = array( 'redirect' => null );

		if ( ! FCR_Settings::is_enabled() ) {
			return $this->respond( $response );
		}

		$page_id = (int) $request->get_param( 'page_id' );
		$raw     = (string) $request->get_param( 'path' );
		$path    = '' !== $raw ? FCR_Rules::relative_path( $raw ) : null;
		$match   = FCR_Rules::find_for_request( $page_id, $path );
		$locked  = (bool) FCR_Rules::locking_rules( $page_id ); // Market lock (#26).
		if ( ! $match && ! $locked ) {
			return $this->respond( $response );
		}

		// Same audience rules as server mode (admins, bots), evaluated per visitor.
		if ( FCR_Frontend::is_excluded_visitor( $page_id ) ) {
			return $this->respond( $response );
		}

		$country  = FCR_Geolocation::resolve_country();
		$redirect = $match ? FCR_Redirect_Engine::resolve_request( $page_id, $path, $country ) : null;
		if ( $redirect ) {
			$response['redirect'] = $redirect['url'];
			FCR_Stats::record( $redirect['rule']['id'], $country );
		} elseif ( $locked ) {
			// The page's own rule did not redirect: apply the lock, like server mode.
			$lock = FCR_Redirect_Engine::explain_lock( $page_id, $country );
			if ( 'redirect' === $lock['action'] ) {
				$response['redirect'] = $lock['url'];
				FCR_Stats::record( $lock['rule']['id'], $country );
			}
		}

		return $this->respond( $response );
	}

	/**
	 * Sanitize the path parameter: an absolute path (no scheme/host), without query or
	 * fragment, without control characters, at most 2048 characters.
	 *
	 * @param mixed $value Raw value.
	 * @return string Path, or '' when invalid.
	 */
	public static function sanitize_path( $value ) {
		$value = (string) $value;
		if ( '' === $value || strlen( $value ) > 2048 || '/' !== $value[0] || 0 === strpos( $value, '//' ) || preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return '';
		}
		return (string) strtok( $value, '?#' );
	}

	/**
	 * Build a non-cacheable REST response, so no CDN or proxy stores a per-visitor answer.
	 *
	 * @param array $data Response body.
	 * @return WP_REST_Response
	 */
	private function respond( array $data ) {
		$rest = rest_ensure_response( $data );

		foreach ( wp_get_nocache_headers() as $name => $value ) {
			if ( false !== $value && '' !== $value ) {
				$rest->header( $name, $value );
			}
		}
		$rest->header( 'Cache-Control', 'no-store, max-age=0' );

		return $rest;
	}
}
