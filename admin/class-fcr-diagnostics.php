<?php
/**
 * Diagnostics screen data: connection details, IP / country tests, health and stats.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read-only helpers for the "Diagnóstico" screen. Nothing here writes caches.
 */
class FCR_Diagnostics {

	/** Nonce action of the test form. */
	const TEST_NONCE = 'fcr_diagnostics';

	/** Nonce action of the stats reset. */
	const RESET_NONCE = 'fcr_stats_reset';

	/**
	 * Human label of a provider key.
	 *
	 * @param string|null $key Provider key.
	 * @return string
	 */
	public static function provider_label( $key ) {
		$labels = array(
			'ipinfo_api'    => __( 'ipinfo.io (API)', 'f-country-redirect' ),
			'ipinfo_local'  => __( 'ipinfo.io (base local MMDB)', 'f-country-redirect' ),
			'maxmind_local' => __( 'MaxMind GeoLite2 (base local MMDB)', 'f-country-redirect' ),
			'server_header' => __( 'País provisto por el servidor / CDN', 'f-country-redirect' ),
		);
		return isset( $labels[ $key ] ) ? $labels[ $key ] : __( 'Ninguna', 'f-country-redirect' );
	}

	/**
	 * Resolve an IP with the provider that handles IPs (the selected one, or the fallback
	 * of the server / CDN provider), bypassing every cache (nothing is read or written).
	 *
	 * @param string $ip IP address.
	 * @return array { country: string|null, provider: string|null, ms: float }
	 */
	public static function lookup_ip( $ip ) {
		$key   = FCR_Geolocation::ip_provider_key();
		$start = microtime( true );
		$cc    = $key ? FCR_Geolocation::provider( $key )->lookup( $ip ) : null;
		return array(
			'country'  => $cc,
			'provider' => $key,
			'ms'       => ( microtime( true ) - $start ) * 1000,
		);
	}

	/**
	 * Details of the current admin request: IPs, proxy / country headers and the
	 * country the plugin would resolve (without caches).
	 *
	 * @return array
	 */
	public static function connection() {
		$remote  = isset( $_SERVER['REMOTE_ADDR'] ) ? FCR_Geolocation::normalize_ip( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : null;
		$trusted = $remote && FCR_Settings::get( 'trust_proxy', false ) && FCR_Geolocation::is_trusted_proxy( $remote );
		$is_cf   = $remote && FCR_Geolocation::ip_in_ranges( $remote, FCR_Geolocation::cloudflare_ranges() );

		if ( ! FCR_Settings::get( 'trust_proxy', false ) ) {
			$proxy_note = __( 'se ignora: “Confiar en cabeceras de proxy” está desactivado', 'f-country-redirect' );
		} elseif ( ! $trusted ) {
			$proxy_note = __( 'se ignora: REMOTE_ADDR no es un proxy de confianza', 'f-country-redirect' );
		} else {
			$proxy_note = __( 'se tiene en cuenta', 'f-country-redirect' );
		}

		$headers = array();
		$add     = function ( $key, $label, $note ) use ( &$headers ) {
			if ( isset( $_SERVER[ $key ] ) && '' !== $_SERVER[ $key ] ) {
				$headers[] = array(
					'name'  => $label,
					'value' => sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ),
					'note'  => $note,
				);
			}
		};
		$cf_ip_note = $trusted && FCR_Settings::get( 'trust_cloudflare', true ) && $is_cf
			? __( 'se tiene en cuenta', 'f-country-redirect' )
			: ( $trusted ? __( 'se ignora: la conexión no viene de Cloudflare', 'f-country-redirect' ) : $proxy_note );
		$add( 'HTTP_CF_CONNECTING_IP', 'CF-Connecting-IP', $cf_ip_note );
		$add( 'HTTP_X_FORWARDED_FOR', 'X-Forwarded-For', $proxy_note );
		$add( 'HTTP_X_REAL_IP', 'X-Real-IP', $proxy_note );

		$server_header = 'server_header' === FCR_Settings::get( 'provider', 'ipinfo_api' );
		$detected      = FCR_Provider_Server_Header::detect();
		$country_note  = function ( $key ) use ( $detected, $server_header ) {
			if ( ! $server_header ) {
				return __( 'no se usa (la fuente no es servidor / CDN)', 'f-country-redirect' );
			}
			if ( $detected['source'] === $key ) {
				return __( 'se usa', 'f-country-redirect' );
			}
			if ( isset( $detected['ignored'][ $key ] ) ) {
				return 'untrusted' === $detected['ignored'][ $key ]
					? __( 'se ignora: la conexión no viene de Cloudflare ni de un proxy de confianza', 'f-country-redirect' )
					: __( 'se ignora: no es un país válido', 'f-country-redirect' );
			}
			return __( 'no se usa (ya hay otro valor)', 'f-country-redirect' );
		};
		$add( FCR_Provider_Server_Header::CF_HEADER, 'CF-IPCountry', $country_note( FCR_Provider_Server_Header::CF_HEADER ) );
		if ( $server_header ) {
			$var = FCR_Provider_Server_Header::server_var();
			$add( $var, $var, $country_note( $var ) );
			$add( 'REDIRECT_' . $var, 'REDIRECT_' . $var, $country_note( 'REDIRECT_' . $var ) );
		}

		$ip     = FCR_Geolocation::get_client_ip();
		$result = array(
			'remote'   => $remote,
			'ip'       => $ip,
			'headers'  => $headers,
			'provider' => FCR_Settings::get( 'provider', 'ipinfo_api' ),
			'fallback' => $server_header ? FCR_Provider_Server_Header::fallback_key() : null,
			'country'  => null,
			'source'   => '',
			'ms'       => 0.0,
		);

		$start = microtime( true );
		if ( $server_header && $detected['country'] ) {
			$result['country'] = $detected['country'];
			$result['source']  = $detected['source'];
		} elseif ( $ip ) {
			$lookup             = self::lookup_ip( $ip );
			$result['country']  = $lookup['country'];
			$result['source']   = self::provider_label( $lookup['provider'] );
		}
		$result['ms'] = ( microtime( true ) - $start ) * 1000;
		return $result;
	}

	/**
	 * What every rule would do for a country.
	 *
	 * @param string|null $country Country code or null (no country detected).
	 * @return array[] Rows { rule, source_label, state, action, url, destination }.
	 */
	public static function rules_for_country( $country ) {
		$rows      = array();
		$effective = array();
		foreach ( FCR_Rules::all() as $rule ) {
			$source = FCR_Rules::source_key( $rule );
			$row    = array(
				'rule'         => $rule,
				'source_label' => FCR_Rules::source_label( $rule, array( 'FCR_Admin', 'page_label' ) ),
				'state'        => 'active',
				'action'       => '',
				'url'          => null,
				'destination'  => '',
			);
			if ( empty( $rule['enabled'] ) ) {
				$row['state'] = 'inactive';
			} elseif ( isset( $effective[ $source ] ) ) {
				$row['state'] = 'shadowed'; // An earlier active rule uses the same source (page or path).
			} else {
				$effective[ $source ] = true;
				$outcome              = FCR_Redirect_Engine::explain( $rule, $country );
				$row['action']        = $outcome['action'];
				$row['url']           = $outcome['url'];
				$row['destination']   = $outcome['destination'];
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Market lock (#26): what happens on each locked destination page for a country.
	 *
	 * @param string|null $country Country code or null (no country detected).
	 * @return array[] Rows { page, page_label, rules: string[] names, action, url, rule }.
	 */
	public static function locks_for_country( $country ) {
		$pages = array(); // Page id => locking rule names (effective rules only, list order).
		$seen  = array();
		foreach ( FCR_Rules::all() as $rule ) {
			$key = FCR_Rules::source_key( $rule );
			if ( empty( $rule['enabled'] ) || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			if ( ! FCR_Rules::has_market_lock( $rule ) ) {
				continue;
			}
			foreach ( FCR_Rules::internal_destinations( $rule ) as $page ) {
				$pages[ $page ][] = '' !== trim( (string) ( isset( $rule['name'] ) ? $rule['name'] : '' ) ) ? $rule['name'] : FCR_Admin::page_label( (int) $rule['source_id'] );
			}
		}

		$rows = array();
		foreach ( $pages as $page => $names ) {
			$lock   = FCR_Redirect_Engine::explain_lock( $page, $country );
			$rows[] = array(
				'page'       => $page,
				'page_label' => FCR_Admin::page_label( $page ),
				'rules'      => $names,
				'action'     => $lock['action'],
				'url'        => $lock['url'],
				'rule'       => $lock['rule'],
			);
		}
		return $rows;
	}

	/**
	 * Health summary: label => array( text, level ) with level ok | warning | error.
	 *
	 * @return array[]
	 */
	public static function health() {
		$yes    = __( 'activado', 'f-country-redirect' );
		$no     = __( 'desactivado', 'f-country-redirect' );
		$items  = array();
		$plugin = FCR_Settings::is_enabled();

		$items[ __( 'Redirección', 'f-country-redirect' ) ] = array( $plugin ? $yes : $no, $plugin ? 'ok' : 'warning' );

		$provider = FCR_Geolocation::provider();
		$items[ __( 'Fuente de datos', 'f-country-redirect' ) ] = array(
			self::provider_label( FCR_Settings::get( 'provider', 'ipinfo_api' ) ) . ' — ' . $provider->status_message(),
			$provider->is_ready() ? 'ok' : 'error',
		);

		$api_error = FCR_Admin::provider_error_text();
		$items[ __( 'Último error de la API', 'f-country-redirect' ) ] = '' !== $api_error ? array( $api_error, 'error' ) : array( __( 'Sin errores registrados.', 'f-country-redirect' ), 'ok' );

		if ( FCR_Local_Db::active_source() ) {
			$info = FCR_Local_Db::info();
			if ( ! $info['present'] ) {
				$items[ __( 'Base local', 'f-country-redirect' ) ] = array( __( 'No descargada.', 'f-country-redirect' ), 'error' );
			} else {
				$days = $info['build_epoch'] ? (int) floor( ( time() - $info['build_epoch'] ) / DAY_IN_SECONDS ) : null;
				$items[ __( 'Base local', 'f-country-redirect' ) ] = array(
					/* translators: 1: database type, 2: size, 3: build date, 4: age in days. */
					sprintf( __( '%1$s, %2$s, compilada el %3$s (%4$s días).', 'f-country-redirect' ), $info['type'], size_format( $info['size'] ), $info['build_epoch'] ? wp_date( 'Y-m-d', $info['build_epoch'] ) : '—', null === $days ? '?' : $days ),
					( null !== $days && $days > FCR_Auto_Update::MAX_AGE_DAYS ) ? 'warning' : 'ok',
				);
			}
			$next = wp_next_scheduled( FCR_Auto_Update::HOOK );
			$last = FCR_Auto_Update::last_result();
			$text = 'off' === FCR_Auto_Update::interval()
				? __( 'Desactivada.', 'f-country-redirect' )
				/* translators: 1: interval, 2: next run. */
				: sprintf( __( '%1$s; próxima: %2$s.', 'f-country-redirect' ), 'daily' === FCR_Auto_Update::interval() ? __( 'Diaria', 'f-country-redirect' ) : __( 'Semanal', 'f-country-redirect' ), $next ? wp_date( 'Y-m-d H:i', $next ) : __( 'no programada', 'f-country-redirect' ) );
			if ( $last ) {
				/* translators: 1: date, 2: message. */
				$text .= ' ' . sprintf( __( 'Última automática (%1$s): %2$s', 'f-country-redirect' ), wp_date( 'Y-m-d H:i', (int) $last['time'] ), $last['message'] );
			}
			$items[ __( 'Actualización automática', 'f-country-redirect' ) ] = array( $text, ( $last && false === $last['success'] ) || 'off' === FCR_Auto_Update::interval() ? 'warning' : 'ok' );
		}

		$client = 'client' === FCR_Settings::get( 'cache_mode', 'server' );
		$items[ __( 'Modo de caché', 'f-country-redirect' ) ] = array(
			$client
				/* translators: %s: anti-flicker state. */
				? sprintf( __( 'Cliente (JavaScript + REST), anti-parpadeo %s. Un visitante sin JavaScript no es redirigido.', 'f-country-redirect' ), FCR_Settings::get( 'anti_flicker', true ) ? $yes : $no )
				: __( 'Servidor (redirección PHP).', 'f-country-redirect' ),
			'ok',
		);
		$status = FCR_Frontend::redirect_status();
		$items[ __( 'Código de redirección', 'f-country-redirect' ) ] = array( (string) $status, 301 === $status ? 'warning' : 'ok' );

		$test = (bool) FCR_Settings::get( 'test_mode', false );
		$items[ __( 'Modo de prueba', 'f-country-redirect' ) ] = $test
			? array( __( 'ACTIVADO: cualquiera puede forzar el país con ?fcr_country=XX. Desactivalo en producción.', 'f-country-redirect' ), 'error' )
			: array( $no, 'ok' );
		$items[ __( 'Conservar parámetros de la URL', 'f-country-redirect' ) ] = array( FCR_Settings::get( 'preserve_query', true ) ? $yes : $no, 'ok' );

		$custom = count( FCR_Geolocation::parse_ip_list( FCR_Settings::get( 'trusted_proxies', '' ) ) );
		$items[ __( 'Proxies', 'f-country-redirect' ) ] = array(
			FCR_Settings::get( 'trust_proxy', false )
				/* translators: 1: Cloudflare yes/no, 2: private networks yes/no, 3: number of custom entries. */
				? sprintf( __( 'Confiar en cabeceras de proxy: activado (Cloudflare: %1$s; redes privadas: %2$s; lista propia: %3$d entradas).', 'f-country-redirect' ), FCR_Settings::get( 'trust_cloudflare', true ) ? $yes : $no, FCR_Settings::get( 'trust_private_proxies', true ) ? $yes : $no, $custom )
				: __( 'Confiar en cabeceras de proxy: desactivado (se usa REMOTE_ADDR).', 'f-country-redirect' ),
			'ok',
		);
		$items[ __( 'Estadísticas', 'f-country-redirect' ) ] = array( FCR_Stats::enabled() ? $yes : $no, 'ok' );

		return $items;
	}
}
