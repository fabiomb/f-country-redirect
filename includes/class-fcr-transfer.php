<?php
/**
 * Export / import of rules (and optionally settings, never credentials) as JSON.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and applies the JSON used to copy configurations between sites.
 *
 * Payload: { plugin, version, exported_at, site_url, rules: [...], settings?: {...} }.
 * Every internal page reference carries a "_ref" with its slug, path and post type, so
 * the importer can map it to the right post on another site.
 */
class FCR_Transfer {

	/** Value of the "plugin" key. */
	const PLUGIN = 'f-country-redirect';

	/** Settings never exported nor imported. */
	const SECRETS = array( 'ipinfo_token', 'maxmind_license_key' );

	/** Max size of an imported file (bytes). */
	const MAX_BYTES = 1048576;

	/**
	 * Build the export payload.
	 *
	 * @param bool $with_settings Include the settings (without credentials).
	 * @return array
	 */
	public static function export( $with_settings = false ) {
		$rules = array();
		foreach ( FCR_Rules::all() as $rule ) {
			$rule = FCR_Rules::normalize_lock( $rule ); // market_lock / lock_unknown always present (#26).
			if ( 'id' === FCR_Rules::source_type( $rule ) && ! empty( $rule['source_id'] ) ) {
				$rule['source_ref'] = self::ref( (int) $rule['source_id'] );
			}
			$default = isset( $rule['default_destination'] ) ? trim( (string) $rule['default_destination'] ) : '';
			if ( ctype_digit( $default ) ) {
				$rule['default_destination_ref'] = self::ref( (int) $default );
			}
			foreach ( (array) ( isset( $rule['countries'] ) ? $rule['countries'] : array() ) as $i => $group ) {
				$dest = isset( $group['destination'] ) ? trim( (string) $group['destination'] ) : '';
				if ( ctype_digit( $dest ) ) {
					$rule['countries'][ $i ]['destination_ref'] = self::ref( (int) $dest );
				}
			}
			$rules[] = $rule;
		}

		$payload = array(
			'plugin'      => self::PLUGIN,
			'version'     => FCR_VERSION,
			'exported_at' => gmdate( 'c' ),
			'site_url'    => home_url( '/' ),
			'rules'       => $rules,
		);
		if ( $with_settings ) {
			$settings = FCR_Settings::all();
			foreach ( self::SECRETS as $secret ) {
				unset( $settings[ $secret ] );
			}
			$payload['settings'] = $settings;
		}
		return $payload;
	}

	/**
	 * Export payload as pretty JSON.
	 *
	 * @param bool $with_settings Include settings.
	 * @return string
	 */
	public static function export_json( $with_settings = false ) {
		return (string) wp_json_encode( self::export( $with_settings ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Reference to a post: id, slug, path (relative to the home path) and post type.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	private static function ref( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array( 'id' => $post_id );
		}
		$link = get_permalink( $post );
		return array(
			'id'        => (int) $post->ID,
			'slug'      => (string) $post->post_name,
			'path'      => $link ? FCR_Rules::relative_path( $link ) : '',
			'post_type' => (string) $post->post_type,
		);
	}

	/**
	 * Find the local post for a reference: same id with the same slug, else by path,
	 * else by slug (and post type).
	 *
	 * @param array $ref Reference.
	 * @return int Post id, or 0 when it cannot be mapped.
	 */
	public static function map_ref( array $ref ) {
		$id   = isset( $ref['id'] ) ? (int) $ref['id'] : 0;
		$slug = isset( $ref['slug'] ) ? sanitize_title( (string) $ref['slug'] ) : '';
		$type = isset( $ref['post_type'] ) ? sanitize_key( (string) $ref['post_type'] ) : '';
		$path = isset( $ref['path'] ) ? (string) $ref['path'] : '';

		$post = $id ? get_post( $id ) : null;
		if ( $post && 'trash' !== $post->post_status && ( '' === $slug || $post->post_name === $slug ) && ( '' === $type || $post->post_type === $type ) ) {
			return (int) $post->ID;
		}
		if ( '' !== $path && '/' === $path[0] ) {
			$found = url_to_postid( home_url( $path ) );
			if ( $found && ( '' === $type || get_post_type( $found ) === $type ) ) {
				return (int) $found;
			}
		}
		if ( '' !== $slug ) {
			$found = get_posts(
				array(
					'name'        => $slug,
					'post_type'   => '' !== $type ? $type : 'any',
					'post_status' => array( 'publish', 'future', 'private', 'draft', 'pending' ),
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			if ( $found ) {
				return (int) $found[0];
			}
		}
		return 0;
	}

	/**
	 * Import a JSON payload.
	 *
	 * @param string $json          JSON text.
	 * @param string $mode          'replace' (default) or 'append'.
	 * @param bool   $dry_run       Only report, do not save.
	 * @param bool   $with_settings Also import the settings in the file (credentials are never touched).
	 * @return array|WP_Error Report { imported, disabled, skipped, settings, messages: string[] }.
	 */
	public static function import( $json, $mode = 'replace', $dry_run = false, $with_settings = false ) {
		if ( strlen( (string) $json ) > self::MAX_BYTES ) {
			return new WP_Error( 'fcr_import_size', __( 'El archivo es demasiado grande (máximo 1 MB).', 'f-country-redirect' ) );
		}
		$data = json_decode( (string) $json, true );
		if ( ! is_array( $data ) ) {
			/* translators: %s: JSON error. */
			return new WP_Error( 'fcr_import_json', sprintf( __( 'El archivo no es un JSON válido (%s).', 'f-country-redirect' ), json_last_error_msg() ) );
		}
		if ( ! isset( $data['plugin'] ) || self::PLUGIN !== $data['plugin'] || ! isset( $data['rules'] ) || ! is_array( $data['rules'] ) ) {
			return new WP_Error( 'fcr_import_format', __( 'El archivo no es una exportación de F Country Redirect (faltan "plugin" o "rules").', 'f-country-redirect' ) );
		}
		$mode = 'append' === $mode ? 'append' : 'replace';

		$report = array(
			'imported' => 0,
			'disabled' => 0,
			'skipped'  => 0,
			'settings' => false,
			'messages' => array(),
		);
		$result = 'append' === $mode ? FCR_Rules::all() : array();
		$ids    = array_flip( array_map( 'strval', wp_list_pluck( $result, 'id' ) ) );

		foreach ( array_values( $data['rules'] ) as $index => $raw ) {
			$number = $index + 1;
			if ( ! is_array( $raw ) ) {
				++$report['skipped'];
				/* translators: %d: rule number in the file. */
				$report['messages'][] = sprintf( __( 'Regla %d: formato inválido, se omitió.', 'f-country-redirect' ), $number );
				continue;
			}
			$unmapped = array();
			$rule     = self::clean_rule( $raw, $unmapped );
			$label    = '' !== $rule['name'] ? $rule['name'] : '#' . $number;

			// Ids: keep the original one when replacing (if unique), always new when appending.
			if ( 'append' === $mode || '' === $rule['id'] || isset( $ids[ $rule['id'] ] ) ) {
				$rule['id'] = uniqid( 'fcr_', false );
			}

			$check = FCR_Rules::validate( $rule, $result, array( __CLASS__, 'page_label' ) );
			if ( $check['errors'] ) {
				++$report['skipped'];
				/* translators: 1: rule name, 2: errors. */
				$report['messages'][] = sprintf( __( 'Regla «%1$s»: no se importó (%2$s).', 'f-country-redirect' ), $label, implode( ' ', $check['errors'] ) );
				continue;
			}
			if ( $unmapped ) {
				$rule['enabled'] = false;
				++$report['disabled'];
				/* translators: 1: rule name, 2: references not found. */
				$report['messages'][] = sprintf( __( 'Regla «%1$s»: se importó desactivada porque no se encontraron en este sitio: %2$s. Revisala y activala.', 'f-country-redirect' ), $label, implode( ', ', $unmapped ) );
			} else {
				foreach ( $check['warnings'] as $warning ) {
					/* translators: 1: rule name, 2: warning. */
					$report['messages'][] = sprintf( __( 'Regla «%1$s»: %2$s', 'f-country-redirect' ), $label, $warning );
				}
			}
			$rule               = FCR_Rules::normalize_lock( $rule );
			$ids[ $rule['id'] ] = true;
			$result[]           = $rule;
			++$report['imported'];
		}

		if ( $with_settings && isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$settings           = self::clean_settings( $data['settings'] );
			$report['settings'] = (bool) $settings;
			if ( ! $dry_run && $settings ) {
				FCR_Settings::update( $settings );
			}
		}
		if ( ! $dry_run ) {
			FCR_Rules::replace_all( $result );
		}
		return $report;
	}

	/**
	 * Whitelist and sanitize an imported rule, remapping internal references.
	 *
	 * @param array $raw      Rule from the file.
	 * @param array $unmapped References that could not be mapped (by reference).
	 * @return array
	 */
	private static function clean_rule( array $raw, array &$unmapped ) {
		$map = function ( $value, $ref ) use ( &$unmapped ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return '';
			}
			if ( ! ctype_digit( $value ) ) {
				$url = esc_url_raw( $value );
				return preg_match( '#^https?://#i', $url ) ? $url : '';
			}
			$id = self::map_ref( is_array( $ref ) ? $ref + array( 'id' => (int) $value ) : array( 'id' => (int) $value ) );
			if ( ! $id ) {
				$unmapped[] = is_array( $ref ) && ! empty( $ref['path'] ) ? (string) $ref['path'] : '#' . $value;
				return $value; // Kept so the admin sees what it pointed to; the rule is disabled.
			}
			return (string) $id;
		};

		$type = isset( $raw['source_type'] ) && 'path' === $raw['source_type'] ? 'path' : 'id';
		$rule = array(
			'id'                  => isset( $raw['id'] ) ? sanitize_text_field( (string) $raw['id'] ) : '',
			'enabled'             => ! empty( $raw['enabled'] ),
			'name'                => isset( $raw['name'] ) ? sanitize_text_field( (string) $raw['name'] ) : '',
			'source_type'         => $type,
			'source_id'           => 0,
			'source_path'         => 'path' === $type && isset( $raw['source_path'] ) ? trim( preg_replace( '/[\x00-\x1F\x7F]/', '', wp_strip_all_tags( (string) $raw['source_path'] ) ) ) : '',
			'default_destination' => $map( isset( $raw['default_destination'] ) ? $raw['default_destination'] : '', isset( $raw['default_destination_ref'] ) ? $raw['default_destination_ref'] : null ),
			'countries'           => array(),
			// Market lock (#26): absent in older exports (off). Path rules lose it after validation.
			'market_lock'         => isset( $raw['market_lock'] ) && ! is_array( $raw['market_lock'] ) && filter_var( $raw['market_lock'], FILTER_VALIDATE_BOOLEAN ),
			'lock_unknown'        => isset( $raw['lock_unknown'] ) && 'allow' === $raw['lock_unknown'] ? 'allow' : 'source',
		);
		if ( 'id' === $type ) {
			$rule['source_id'] = (int) $map( isset( $raw['source_id'] ) ? $raw['source_id'] : '', isset( $raw['source_ref'] ) ? $raw['source_ref'] : null );
		}
		foreach ( (array) ( isset( $raw['countries'] ) ? $raw['countries'] : array() ) as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$codes = array();
			foreach ( (array) ( isset( $group['codes'] ) ? $group['codes'] : array() ) as $code ) {
				$code = strtoupper( sanitize_text_field( (string) $code ) );
				if ( '' !== $code ) {
					$codes[] = $code;
				}
			}
			$rule['countries'][] = array(
				'codes'       => array_values( array_unique( $codes ) ),
				'destination' => $map( isset( $group['destination'] ) ? $group['destination'] : '', isset( $group['destination_ref'] ) ? $group['destination_ref'] : null ),
				'hreflang'    => FCR_Hreflang::normalize_tag( isset( $group['hreflang'] ) ? sanitize_text_field( (string) $group['hreflang'] ) : '' ),
			);
		}
		return $rule;
	}

	/**
	 * Imported settings: only known keys (no credentials), coerced to the default's type,
	 * with enumerations validated. Invalid values are dropped (the current one stays).
	 *
	 * @param array $raw Settings from the file.
	 * @return array
	 */
	private static function clean_settings( array $raw ) {
		$enums = array(
			'provider'               => array( 'ipinfo_api', 'ipinfo_local', 'maxmind_local', 'server_header' ),
			'server_header_fallback' => array( 'none', 'ipinfo_api', 'ipinfo_local', 'maxmind_local' ),
			'cache_mode'             => array( 'server', 'client' ),
			'redirect_status'        => array( 301, 302, 307 ),
			'auto_update'            => array( 'off', 'weekly', 'daily' ),
		);
		$clean = array();
		foreach ( FCR_Settings::defaults() as $key => $default ) {
			if ( in_array( $key, self::SECRETS, true ) || ! array_key_exists( $key, $raw ) || is_array( $raw[ $key ] ) ) {
				continue;
			}
			$value = $raw[ $key ];
			if ( is_bool( $default ) ) {
				$value = (bool) $value;
			} elseif ( is_int( $default ) ) {
				$value = (int) $value;
			} else {
				$value = 'trusted_proxies' === $key ? implode( "\n", FCR_Geolocation::parse_ip_list( (string) $value ) ) : sanitize_text_field( (string) $value );
			}
			if ( isset( $enums[ $key ] ) && ! in_array( $value, $enums[ $key ], true ) ) {
				continue;
			}
			if ( 'server_country_var' === $key && ! FCR_Provider_Server_Header::is_valid_var( $value ) ) {
				continue;
			}
			if ( 'hreflang_default_language' === $key && '' !== $value && ! preg_match( '/^[a-z]{2,3}$/', $value ) ) {
				continue;
			}
			if ( 'anti_flicker_timeout' === $key ) {
				$value = max( 300, min( 5000, $value ) );
			}
			$clean[ $key ] = $value;
		}
		return $clean;
	}

	/**
	 * Page label for messages: "Title (#id)" or "#id" (no admin classes needed, e.g. WP-CLI).
	 *
	 * @param int $page_id Page id.
	 * @return string
	 */
	public static function page_label( $page_id ) {
		$title = get_the_title( (int) $page_id );
		return '' !== $title ? sprintf( '%s (#%d)', $title, (int) $page_id ) : '#' . (int) $page_id;
	}
}
