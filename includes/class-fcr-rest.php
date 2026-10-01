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
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Resolve the redirect target for a page id using the visitor IP.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function resolve( WP_REST_Request $request ) {
		$response = array( 'redirect' => null );

		if ( ! FCR_Settings::is_enabled() ) {
			return rest_ensure_response( $response );
		}

		$page_id = (int) $request->get_param( 'page_id' );
		if ( ! FCR_Rules::find_by_source( $page_id ) ) {
			return rest_ensure_response( $response );
		}

		if ( ! FCR_Geolocation::simulated_country() && FCR_Settings::get( 'skip_bots', true ) && FCR_Plugin::is_bot() ) {
			return rest_ensure_response( $response );
		}

		$country            = FCR_Geolocation::resolve_country();
		$response['redirect'] = FCR_Redirect_Engine::resolve( $page_id, $country );

		$rest = rest_ensure_response( $response );
		$rest->header( 'Cache-Control', 'no-store, max-age=0' );
		return $rest;
	}
}
