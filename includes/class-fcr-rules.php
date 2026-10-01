<?php
/**
 * Redirect rules repository (per source page).
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores and queries redirect rules.
 *
 * A rule maps a source page to a default destination plus N country groups,
 * where each group points several country codes to one destination.
 *
 * Rule shape:
 * array(
 *   'id'                  => (string) unique id,
 *   'enabled'             => (bool),
 *   'name'                => (string) label,
 *   'source_id'           => (int) source page/post id,
 *   'default_destination' => (string) page id or absolute URL,
 *   'countries'           => array(
 *       array( 'codes' => array( 'US', 'CA' ), 'destination' => (string) page id or URL, 'hreflang' => (string) optional, e.g. es-AR ),
 *       (codes may also hold region tokens such as '@EU' or '@LATAM', see FCR_Countries)
 *   ),
 * )
 */
class FCR_Rules {

	const OPTION = 'fcr_rules';

	/**
	 * Get all stored rules.
	 *
	 * @return array
	 */
	public static function all() {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Get a single rule by id.
	 *
	 * @param string $id Rule id.
	 * @return array|null
	 */
	public static function get( $id ) {
		foreach ( self::all() as $rule ) {
			if ( isset( $rule['id'] ) && (string) $rule['id'] === (string) $id ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * Insert or update a rule.
	 *
	 * @param array $rule Rule data.
	 * @return string Rule id.
	 */
	public static function save( array $rule ) {
		$rules = self::all();

		if ( empty( $rule['id'] ) ) {
			$rule['id'] = uniqid( 'fcr_', false );
			$rules[]    = $rule;
		} else {
			$found = false;
			foreach ( $rules as $index => $existing ) {
				if ( (string) $existing['id'] === (string) $rule['id'] ) {
					$rules[ $index ] = $rule;
					$found           = true;
					break;
				}
			}
			if ( ! $found ) {
				$rules[] = $rule;
			}
		}

		update_option( self::OPTION, array_values( $rules ) );
		return $rule['id'];
	}

	/**
	 * Delete a rule by id.
	 *
	 * @param string $id Rule id.
	 * @return void
	 */
	public static function delete( $id ) {
		$rules = array_filter(
			self::all(),
			static function ( $rule ) use ( $id ) {
				return (string) $rule['id'] !== (string) $id;
			}
		);
		update_option( self::OPTION, array_values( $rules ) );
	}

	/**
	 * Validate a submitted rule against the stored ones.
	 *
	 * Errors block saving; warnings are informative. A destination equal to the
	 * source page means "stay" and is always valid.
	 *
	 * @param array         $rule       Submitted rule (groups with 'codes' already split and uppercased).
	 * @param array         $rules      Stored rules.
	 * @param callable|null $page_label Optional callback ( int $page_id ) => string for messages.
	 * @return array { errors: string[], warnings: string[] }
	 */
	public static function validate( array $rule, array $rules, $page_label = null ) {
		$errors = array();
		$label  = is_callable( $page_label ) ? $page_label : static function ( $page_id ) {
			return '#' . (int) $page_id;
		};

		$source = isset( $rule['source_id'] ) ? (int) $rule['source_id'] : 0;
		if ( $source <= 0 ) {
			$errors[] = __( 'Elegí una página origen.', 'f-country-redirect' );
		}

		$seen   = array(); // Code => group number.
		$groups = ( isset( $rule['countries'] ) && is_array( $rule['countries'] ) ) ? array_values( $rule['countries'] ) : array();
		foreach ( $groups as $index => $group ) {
			$number = $index + 1;
			$codes  = isset( $group['codes'] ) ? array_values( array_unique( (array) $group['codes'] ) ) : array();
			$dest   = isset( $group['destination'] ) ? trim( (string) $group['destination'] ) : '';

			$tag = isset( $group['hreflang'] ) ? trim( (string) $group['hreflang'] ) : '';
			if ( '' !== $tag ) {
				if ( 'x-default' === strtolower( $tag ) ) {
					/* translators: %d: group number. */
					$errors[] = sprintf( __( 'El grupo %d no puede usar x-default como hreflang: el plugin lo asigna a la página origen.', 'f-country-redirect' ), $number );
				} elseif ( ! FCR_Hreflang::is_valid_tag( $tag ) ) {
					/* translators: 1: group number, 2: invalid tag. */
					$errors[] = sprintf( __( 'El hreflang del grupo %1$d (%2$s) no es válido: usá un idioma o idioma-país, por ejemplo es o es-AR.', 'f-country-redirect' ), $number, $tag );
				}
			}

			if ( $codes && '' === $dest ) {
				/* translators: 1: group number, 2: country codes. */
				$errors[] = sprintf( __( 'El grupo %1$d (%2$s) no tiene destino: elegí una página o ingresá una URL.', 'f-country-redirect' ), $number, implode( ', ', $codes ) );
			} elseif ( ! $codes && '' !== $dest ) {
				/* translators: %d: group number. */
				$errors[] = sprintf( __( 'El grupo %d tiene destino pero ningún código de país.', 'f-country-redirect' ), $number );
			}

			foreach ( $codes as $code ) {
				if ( FCR_Countries::is_region_token( $code ) ) {
					// Regions (@EU, @LATAM…) may overlap with countries or other regions: an
					// explicit country wins, then the first group with a matching region.
					if ( ! FCR_Countries::is_valid_region( $code ) ) {
						/* translators: 1: invalid token, 2: list of valid tokens. */
						$errors[] = sprintf( __( '%1$s no es una región conocida. Usá %2$s.', 'f-country-redirect' ), $code, implode( ', ', array_keys( FCR_Countries::region_tokens() ) ) );
					} elseif ( isset( $seen[ $code ] ) ) {
						/* translators: 1: region token, 2: first group number, 3: second group number. */
						$errors[] = sprintf( __( '%1$s está en más de un grupo (grupos %2$d y %3$d). Cada región puede estar en un solo grupo.', 'f-country-redirect' ), $code, $seen[ $code ], $number );
					} else {
						$seen[ $code ] = $number;
					}
					continue;
				}
				if ( ! FCR_Countries::is_valid( $code ) ) {
					$suggestion = FCR_Countries::suggestion( $code );
					$errors[]   = $suggestion
						/* translators: 1: invalid code, 2: suggested ISO code. */
						? sprintf( __( '%1$s no es un código ISO válido (¿quisiste decir %2$s?).', 'f-country-redirect' ), $code, $suggestion )
						/* translators: %s: invalid code. */
						: sprintf( __( '%s no es un código ISO válido.', 'f-country-redirect' ), $code );
				} elseif ( isset( $seen[ $code ] ) ) {
					/* translators: 1: country code, 2: first group number, 3: second group number. */
					$errors[] = sprintf( __( '%1$s está en más de un grupo (grupos %2$d y %3$d). Cada país puede estar en un solo grupo.', 'f-country-redirect' ), $code, $seen[ $code ], $number );
				} else {
					$seen[ $code ] = $number;
				}
			}
		}

		$errors = array_values( array_unique( $errors ) );
		return array(
			'errors'   => $errors,
			'warnings' => $errors ? array() : array_merge( self::unpublished_warnings( $rule, $label ), self::warnings( $rule, $rules, $label ) ),
		);
	}

	/**
	 * Internal destinations that are not published (or no longer exist): visitors
	 * are not redirected there until the page is published.
	 *
	 * @param array    $rule  Submitted rule.
	 * @param callable $label Page label callback.
	 * @return string[]
	 */
	private static function unpublished_warnings( array $rule, $label ) {
		$source = isset( $rule['source_id'] ) ? (int) $rule['source_id'] : 0;
		$dests  = array( isset( $rule['default_destination'] ) ? $rule['default_destination'] : '' );
		foreach ( (array) ( isset( $rule['countries'] ) ? $rule['countries'] : array() ) as $group ) {
			$dests[] = isset( $group['destination'] ) ? $group['destination'] : '';
		}

		$warnings = array();
		foreach ( array_unique( array_map( 'trim', array_map( 'strval', $dests ) ) ) as $dest ) {
			if ( '' === $dest || ! ctype_digit( $dest ) || (int) $dest === $source ) {
				continue; // URL, empty or "stay".
			}
			$status = get_post_status( (int) $dest );
			if ( 'publish' === $status ) {
				continue;
			}
			$warnings[] = false === $status
				/* translators: %s: page label. */
				? sprintf( __( 'La página destino %s no existe: los visitantes de ese destino no se redirigen.', 'f-country-redirect' ), call_user_func( $label, (int) $dest ) )
				/* translators: 1: page label, 2: post status label. */
				: sprintf( __( 'La página destino %1$s no está publicada (%2$s): los visitantes de ese destino no se redirigen hasta que se publique.', 'f-country-redirect' ), call_user_func( $label, (int) $dest ), self::status_label( $status ) );
		}
		return $warnings;
	}

	/**
	 * Human label of a post status.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	private static function status_label( $status ) {
		$object = get_post_status_object( $status );
		return $object ? $object->label : $status;
	}

	/**
	 * Non-blocking issues: shadowed source pages and redirect cycles between rules.
	 *
	 * @param array    $rule  Submitted (valid) rule.
	 * @param array    $rules Stored rules.
	 * @param callable $label Page label callback.
	 * @return string[]
	 */
	private static function warnings( array $rule, array $rules, $label ) {
		if ( empty( $rule['enabled'] ) ) {
			return array(); // An inactive rule never applies.
		}

		// Rules as they would be stored: the submitted one replaces itself or goes last.
		$merged     = array();
		$rule_index = null;
		foreach ( $rules as $stored ) {
			if ( ! empty( $rule['id'] ) && isset( $stored['id'] ) && (string) $stored['id'] === (string) $rule['id'] ) {
				$rule_index = count( $merged );
				$merged[]   = $rule;
			} else {
				$merged[] = $stored;
			}
		}
		if ( null === $rule_index ) {
			$rule_index = count( $merged );
			$merged[]   = $rule;
		}

		// Effective rule per source page: the first active one (see find_by_source()).
		$effective = array();
		$position  = null;
		$others    = array();
		$source    = (int) $rule['source_id'];
		foreach ( $merged as $index => $item ) {
			if ( empty( $item['enabled'] ) ) {
				continue;
			}
			$item_source = (int) $item['source_id'];
			if ( ! isset( $effective[ $item_source ] ) ) {
				$effective[ $item_source ] = $item;
			}
			if ( $item_source === $source ) {
				if ( $index === $rule_index ) {
					$position = count( $others );
				} else {
					$others[] = '' !== trim( (string) ( isset( $item['name'] ) ? $item['name'] : '' ) ) ? $item['name'] : sprintf( '#%s', isset( $item['id'] ) ? $item['id'] : '' );
				}
			}
		}

		$warnings = array();
		if ( $others ) {
			$warnings[] = 0 === $position
				/* translators: %s: names of the other rules. */
				? sprintf( __( 'Otra regla activa usa la misma página origen (%s): solo se aplica esta, porque está primero; la otra no tiene efecto.', 'f-country-redirect' ), '«' . implode( '», «', $others ) . '»' )
				/* translators: %s: name of the rule that applies. */
				: sprintf( __( 'La regla activa «%s» ya usa esta página origen y se aplica primero: esta regla no va a tener efecto mientras esa siga activa.', 'f-country-redirect' ), $others[0] );
			if ( 0 !== $position ) {
				return $warnings; // Shadowed: its destinations cannot create cycles.
			}
		}

		return array_merge( $warnings, self::cycle_warnings( $source, $effective, $label ) );
	}

	/**
	 * Detect redirect cycles reachable from a source page, per visitor country.
	 *
	 * Only internal page destinations (ids) are followed; a destination equal to its
	 * own source means "stay" and ends the chain.
	 *
	 * @param int      $source    Source page id.
	 * @param array    $effective Effective rule per source page id.
	 * @param callable $label     Page label callback.
	 * @return string[]
	 */
	private static function cycle_warnings( $source, array $effective, $label ) {
		$countries = array( '*' => true ); // '*' = any country without a specific group.
		foreach ( $effective as $item ) {
			foreach ( (array) ( isset( $item['countries'] ) ? $item['countries'] : array() ) as $group ) {
				foreach ( (array) ( isset( $group['codes'] ) ? $group['codes'] : array() ) as $code ) {
					// Regions are expanded so cycles are checked for each of their countries.
					$list = FCR_Countries::is_region_token( $code ) ? FCR_Countries::region_codes( $code ) : array( $code );
					foreach ( $list as $country ) {
						$countries[ strtoupper( (string) $country ) ] = true;
					}
				}
			}
		}

		$cycles = array(); // Path label => country codes.
		foreach ( array_keys( $countries ) as $country ) {
			$path = array( $source );
			$page = $source;
			while ( true ) {
				$next = isset( $effective[ $page ] ) ? self::page_destination( $effective[ $page ], (string) $country ) : 0;
				if ( $next <= 0 || $next === $page ) {
					break;
				}
				$path[] = $next;
				if ( in_array( $next, array_slice( $path, 0, -1 ), true ) ) {
					$key              = implode( ' → ', array_map( $label, $path ) );
					$cycles[ $key ][] = $country;
					break;
				}
				$page = $next;
			}
		}

		$warnings = array();
		foreach ( $cycles as $path_label => $codes ) {
			$named = array();
			foreach ( $codes as $code ) {
				$named[] = '*' === $code ? __( 'el resto de los países', 'f-country-redirect' ) : $code;
			}
			/* translators: 1: countries, 2: chain of pages. */
			$warnings[] = sprintf( __( 'Posible ciclo de redirección para %1$s: %2$s. Esos visitantes quedarían rebotando entre páginas.', 'f-country-redirect' ), implode( ', ', $named ), $path_label );
		}
		return $warnings;
	}

	/**
	 * Internal page id a rule sends a country to (0 for URLs or no redirect).
	 *
	 * @param array  $rule    Rule.
	 * @param string $country ISO code or '*'.
	 * @return int
	 */
	private static function page_destination( array $rule, $country ) {
		$dest  = isset( $rule['default_destination'] ) ? (string) $rule['default_destination'] : '';
		$group = '*' !== $country ? self::match_group( $rule, $country ) : null;
		if ( null !== $group ) {
			$dest = isset( $group['destination'] ) ? (string) $group['destination'] : '';
		}
		$dest = trim( $dest );
		return ( '' !== $dest && ctype_digit( $dest ) ) ? (int) $dest : 0;
	}

	/**
	 * Group of a rule that applies to a country.
	 *
	 * Precedence: a group listing the country explicitly (in any position) wins over
	 * region groups (@EU, @LATAM…); among region groups the first matching one wins.
	 *
	 * @param array       $rule    Rule.
	 * @param string|null $country ISO code.
	 * @return array|null Group, or null when none applies (use the default destination).
	 */
	public static function match_group( array $rule, $country ) {
		$country = strtoupper( trim( (string) $country ) );
		if ( '' === $country || empty( $rule['countries'] ) || ! is_array( $rule['countries'] ) ) {
			return null;
		}

		$region_match = null;
		foreach ( $rule['countries'] as $group ) {
			if ( empty( $group['codes'] ) || ! is_array( $group['codes'] ) ) {
				continue;
			}
			foreach ( $group['codes'] as $code ) {
				$code = strtoupper( trim( (string) $code ) );
				if ( $code === $country ) {
					return $group; // Explicit country: always wins.
				}
				if ( null === $region_match && FCR_Countries::is_region_token( $code ) && FCR_Countries::in_region( $country, $code ) ) {
					$region_match = $group;
				}
			}
		}
		return $region_match;
	}

	/**
	 * Find the first enabled rule whose source matches a page id.
	 *
	 * @param int $page_id Page/post id.
	 * @return array|null
	 */
	public static function find_by_source( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 ) {
			return null;
		}
		foreach ( self::all() as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			if ( (int) $rule['source_id'] === $page_id ) {
				return $rule;
			}
		}
		return null;
	}
}
