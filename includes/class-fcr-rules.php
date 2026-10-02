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
 *   'market_lock'         => (bool) optional (#26): the internal destination pages are only shown
 *                            to the visitors the rule sends there (ID rules only),
 *   'lock_unknown'        => (string) optional: 'source' (default) | 'allow', for visitors without a
 *                            detected country on a locked page.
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
	 * Replace every rule (import).
	 *
	 * @param array $rules Rules.
	 * @return void
	 */
	public static function replace_all( array $rules ) {
		update_option( self::OPTION, array_values( $rules ) );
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
		if ( 'path' === self::source_type( $rule ) ) {
			$path_error = self::path_error( self::source_path( $rule ) );
			if ( null !== $path_error ) {
				$errors[] = $path_error;
			}
		} elseif ( $source <= 0 ) {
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
		if ( $errors ) {
			return array(
				'errors'   => $errors,
				'warnings' => array(),
			);
		}

		$warnings = self::unpublished_warnings( $rule, $label );
		if ( ! empty( $rule['market_lock'] ) && 'path' === self::source_type( $rule ) ) {
			// Stripped on save (see normalize_lock()): a path has no canonical page to send visitors back to.
			$warnings[] = __( 'El bloqueo de mercado no está disponible para reglas por ruta (no hay una página origen a la que enviar a los visitantes): se desactivó.', 'f-country-redirect' );
		}
		return array(
			'errors'   => array(),
			'warnings' => array_merge( $warnings, self::warnings( $rule, $rules, $label ) ),
		);
	}

	/**
	 * Whether a rule has the market lock on (#26). Only ID rules support it.
	 *
	 * @param array $rule Rule.
	 * @return bool
	 */
	public static function has_market_lock( array $rule ) {
		return ! empty( $rule['market_lock'] ) && 'id' === self::source_type( $rule ) && isset( $rule['source_id'] ) && (int) $rule['source_id'] > 0;
	}

	/**
	 * What the market lock does with visitors without a detected country: 'source' (default:
	 * treated like a country without a group of the rule) or 'allow' (they see the page).
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function lock_unknown( array $rule ) {
		return ( isset( $rule['lock_unknown'] ) && 'allow' === $rule['lock_unknown'] ) ? 'allow' : 'source';
	}

	/**
	 * Normalize the market lock keys of a rule before storing it: bool market_lock (always
	 * off for path rules) and a valid lock_unknown.
	 *
	 * @param array $rule Rule.
	 * @return array
	 */
	public static function normalize_lock( array $rule ) {
		$rule['market_lock']  = ! empty( $rule['market_lock'] ) && 'id' === self::source_type( $rule );
		$rule['lock_unknown'] = self::lock_unknown( $rule );
		return $rule;
	}

	/**
	 * Internal destination page ids of a rule (default and groups), without the source page
	 * ("stay"), URLs and duplicates. Publication is not checked.
	 *
	 * @param array $rule Rule.
	 * @return int[]
	 */
	public static function internal_destinations( array $rule ) {
		$source = 'id' === self::source_type( $rule ) && isset( $rule['source_id'] ) ? (int) $rule['source_id'] : 0;
		$dests  = array( isset( $rule['default_destination'] ) ? $rule['default_destination'] : '' );
		foreach ( (array) ( isset( $rule['countries'] ) ? $rule['countries'] : array() ) as $group ) {
			$dests[] = isset( $group['destination'] ) ? $group['destination'] : '';
		}
		$pages = array();
		foreach ( $dests as $dest ) {
			$dest = trim( (string) $dest );
			if ( '' !== $dest && ctype_digit( $dest ) && (int) $dest > 0 && (int) $dest !== $source ) {
				$pages[ (int) $dest ] = true;
			}
		}
		return array_keys( $pages );
	}

	/**
	 * Effective rules (first active of each ID source) with the market lock on that have a
	 * page among their internal destinations, in list order.
	 *
	 * @param int $page_id Page id.
	 * @return array[]
	 */
	public static function locking_rules( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 ) {
			return array();
		}
		$index = self::index();
		return isset( $index['locks'][ $page_id ] ) ? $index['locks'][ $page_id ] : array();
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
	 * Non-blocking issues: shadowed source pages, market lock (#26) and redirect cycles between rules.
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

		// Effective rule per source (page id or path): the first active one (see index()).
		// Only ID sources take part in cycle detection: a path rule has no page to land on.
		$effective = array();
		$position  = null;
		$others    = array();
		$key       = self::source_key( $rule );
		$source    = 'path' === self::source_type( $rule ) ? 0 : (int) $rule['source_id'];
		$seen      = array();
		foreach ( $merged as $index => $item ) {
			if ( empty( $item['enabled'] ) ) {
				continue;
			}
			$item_key = self::source_key( $item );
			if ( ! isset( $seen[ $item_key ] ) ) {
				$seen[ $item_key ] = true;
				if ( 'id' === self::source_type( $item ) ) {
					$effective[ (int) $item['source_id'] ] = $item;
				}
			}
			if ( $item_key === $key ) {
				if ( $index === $rule_index ) {
					$position = count( $others );
				} else {
					$others[] = self::rule_name( $item );
				}
			}
		}

		$warnings = array();
		if ( $others ) {
			$warnings[] = 0 === $position
				/* translators: %s: names of the other rules. */
				? sprintf( __( 'Otra regla activa usa el mismo origen (%s): solo se aplica esta, porque está primero; la otra no tiene efecto.', 'f-country-redirect' ), '«' . implode( '», «', $others ) . '»' )
				/* translators: %s: name of the rule that applies. */
				: sprintf( __( 'La regla activa «%s» ya usa este origen y se aplica primero: esta regla no va a tener efecto mientras esa siga activa.', 'f-country-redirect' ), $others[0] );
			if ( 0 !== $position ) {
				return $warnings; // Shadowed: its destinations cannot create cycles.
			}
		}

		if ( $source <= 0 ) {
			return $warnings;
		}
		return array_merge(
			$warnings,
			self::lock_warnings( $rule, $effective, $label ),
			self::cycle_warnings( $source, $effective, $label ),
			self::lock_cycle_warnings( $rule, $effective, $label )
		);
	}

	/**
	 * Name of a rule for messages: its name, or "#<id>".
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	private static function rule_name( array $rule ) {
		return '' !== trim( (string) ( isset( $rule['name'] ) ? $rule['name'] : '' ) ) ? (string) $rule['name'] : sprintf( '#%s', isset( $rule['id'] ) ? $rule['id'] : '' );
	}

	/**
	 * Market lock (#26) of an effective rule: without internal destinations it does nothing,
	 * and destinations shared with another locked rule follow the "any rule allows" logic.
	 *
	 * @param array    $rule      Submitted (effective) rule.
	 * @param array    $effective Effective rule per source page id.
	 * @param callable $label     Page label callback.
	 * @return string[]
	 */
	private static function lock_warnings( array $rule, array $effective, $label ) {
		if ( ! self::has_market_lock( $rule ) ) {
			return array();
		}
		$pages = self::internal_destinations( $rule );
		if ( ! $pages ) {
			return array( __( 'El bloqueo de mercado no tiene efecto: la regla no tiene páginas destino del sitio (solo URLs externas o permanecer en la página origen).', 'f-country-redirect' ) );
		}

		$warnings = array();
		foreach ( $effective as $other_source => $other ) {
			if ( (int) $other_source === (int) $rule['source_id'] || ! self::has_market_lock( $other ) ) {
				continue;
			}
			$shared = array_values( array_intersect( $pages, self::internal_destinations( $other ) ) );
			if ( $shared ) {
				/* translators: 1: other rule name, 2: shared pages. */
				$warnings[] = sprintf( __( 'La regla con bloqueo de mercado «%1$s» también tiene como destino %2$s: un visitante puede ver esas páginas si alguna de las dos reglas lo envía ahí; si no, decide la primera regla de la lista.', 'f-country-redirect' ), self::rule_name( $other ), implode( ', ', array_map( $label, $shared ) ) );
			}
		}
		return $warnings;
	}

	/**
	 * Countries worth checking for cycles: '*' (any country without a specific group) plus
	 * every explicit country of the effective rules, with regions expanded.
	 *
	 * @param array $effective Effective rule per source page id.
	 * @return array Country code => true.
	 */
	private static function cycle_countries( array $effective ) {
		$countries = array( '*' => true );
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
		return $countries;
	}

	/**
	 * Redirect cycles that involve a market lock hop (#26), starting at the rule's source and
	 * internal destinations, per visitor country (also without a detected country). Each
	 * page does what it does at runtime: its own rule first, then the lock. The runtime
	 * never follows such a cycle (see FCR_Redirect_Engine::explain_lock()).
	 *
	 * @param array    $rule      Submitted (effective) rule.
	 * @param array    $effective Effective rule per source page id.
	 * @param callable $label     Page label callback.
	 * @return string[]
	 */
	private static function lock_cycle_warnings( array $rule, array $effective, $label ) {
		$locks = array(); // Page id => locking rules, in list order.
		foreach ( $effective as $item ) {
			if ( self::has_market_lock( $item ) ) {
				foreach ( self::internal_destinations( $item ) as $page ) {
					$locks[ $page ][] = $item;
				}
			}
		}
		if ( ! $locks ) {
			return array();
		}

		$starts    = array_merge( array( (int) $rule['source_id'] ), self::internal_destinations( $rule ) );
		$countries = array_merge( array_keys( self::cycle_countries( $effective ) ), array( '' ) ); // '' = no country detected.
		$cycles    = array(); // Path label => countries.
		foreach ( $countries as $country ) {
			$country = (string) $country;
			foreach ( $starts as $start ) {
				$path      = array( $start );
				$lock_hops = array(); // Indexes in $path reached through a lock.
				$page      = $start;
				for ( $hop = 0; $hop < 50; $hop++ ) {
					$next    = 0;
					$by_lock = false;
					if ( isset( $effective[ $page ] ) ) {
						$next = self::static_step( $effective[ $page ], $country );
						if ( $next < 0 ) {
							break; // External URL.
						}
					}
					if ( 0 === $next && isset( $locks[ $page ] ) ) {
						$target = null;
						foreach ( $locks[ $page ] as $locker ) {
							$step = ( '' === $country && 'allow' === self::lock_unknown( $locker ) ) ? $page : self::static_step( $locker, $country );
							if ( $step === $page ) {
								$target = 0; // Allowed by this rule.
								break;
							}
							if ( null === $target ) {
								$target = 0 === $step ? (int) $locker['source_id'] : $step;
							}
						}
						if ( ! $target || $target < 0 ) {
							break; // Allowed, or sent to an external URL.
						}
						$next    = $target;
						$by_lock = true;
					}
					if ( $next <= 0 || $next === $page ) {
						break;
					}
					$seen = array_search( $next, $path, true );
					if ( false !== $seen ) {
						$in_cycle = $by_lock;
						foreach ( $lock_hops as $index ) {
							$in_cycle = $in_cycle || $index > $seen;
						}
						if ( $in_cycle ) { // Cycles without a lock hop are reported by cycle_warnings().
							// Same cycle from any of its pages: start at the lowest id (A → B → A once).
							$cycle   = array_slice( $path, $seen );
							$min     = array_search( min( $cycle ), $cycle, true );
							$cycle   = array_merge( array_slice( $cycle, $min ), array_slice( $cycle, 0, $min ) );
							$cycle[] = $cycle[0];
							$key     = implode( ' → ', array_map( $label, $cycle ) );
							$cycles[ $key ][ $country ] = true;
						}
						break;
					}
					if ( $by_lock ) {
						$lock_hops[] = count( $path );
					}
					$path[] = $next;
					$page   = $next;
				}
			}
		}

		$warnings = array();
		foreach ( $cycles as $path_label => $codes ) {
			$named = array();
			foreach ( array_keys( $codes ) as $code ) {
				$code    = (string) $code;
				$named[] = '*' === $code ? __( 'el resto de los países', 'f-country-redirect' ) : ( '' === $code ? __( 'visitantes sin país detectado', 'f-country-redirect' ) : $code );
			}
			/* translators: 1: countries, 2: chain of pages. */
			$warnings[] = sprintf( __( 'Posible ciclo por el bloqueo de mercado para %1$s: %2$s. El plugin no sigue el ciclo (esos visitantes se quedan en la página), pero revisá las reglas.', 'f-country-redirect' ), implode( ', ', $named ), $path_label );
		}
		return $warnings;
	}

	/**
	 * Where a rule sends a country, for static checks: internal page id, 0 for no destination
	 * or "stay", -1 for a URL.
	 *
	 * @param array  $rule    ID rule.
	 * @param string $country ISO code, '*' (no specific group) or '' (no country: default).
	 * @return int
	 */
	private static function static_step( array $rule, $country ) {
		$dest  = isset( $rule['default_destination'] ) ? (string) $rule['default_destination'] : '';
		$group = ( '' !== $country && '*' !== $country ) ? self::match_group( $rule, $country ) : null;
		if ( null !== $group ) {
			$dest = isset( $group['destination'] ) ? (string) $group['destination'] : '';
		}
		$dest = trim( $dest );
		if ( '' === $dest ) {
			return 0;
		}
		if ( ! ctype_digit( $dest ) ) {
			return -1;
		}
		return (int) $dest === (int) ( isset( $rule['source_id'] ) ? $rule['source_id'] : 0 ) ? 0 : (int) $dest;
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
		$countries = self::cycle_countries( $effective ); // '*' = any country without a specific group.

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
	 * Find the first enabled ID rule whose source matches a post id.
	 *
	 * @param int $page_id Page/post id.
	 * @return array|null
	 */
	public static function find_by_source( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 ) {
			return null;
		}
		$index = self::index();
		return isset( $index['ids'][ $page_id ] ) ? $index['ids'][ $page_id ] : null;
	}

	/**
	 * Rule that applies to the current request (or to a page id + relative path).
	 *
	 * Precedence: ID rule > exact path > longest prefix wildcard > regex (first in list).
	 *
	 * @param int         $page_id Current post id (0 when not singular).
	 * @param string|null $path    Request path relative to the home path (see relative_path()).
	 * @return array|null { rule: array, key: string 'id:<n>' | 'path:<pattern>' }
	 */
	public static function find_for_request( $page_id, $path = null ) {
		$rule = self::find_by_source( $page_id );
		if ( $rule ) {
			return array(
				'rule' => $rule,
				'key'  => self::source_key( $rule ),
			);
		}
		if ( null === $path || '' === $path ) {
			return null;
		}

		$index = self::index();
		$norm  = self::normalize_path( $path );
		$found = null;
		if ( isset( $index['exact'][ $norm ] ) ) {
			$found = $index['exact'][ $norm ];
		} else {
			foreach ( $index['prefix'] as $item ) { // Sorted longest first.
				if ( '/' === $item['base'] || $norm === $item['base'] || 0 === strpos( $norm, $item['base'] . '/' ) ) {
					$found = $item['rule'];
					break;
				}
			}
		}
		if ( ! $found ) {
			foreach ( $index['regex'] as $item ) {
				if ( 1 === @preg_match( $item['pattern'], (string) $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$found = $item['rule'];
					break;
				}
			}
		}
		return $found ? array(
			'rule' => $found,
			'key'  => self::source_key( $found ),
		) : null;
	}

	/**
	 * Lookup index of the enabled rules, rebuilt only when the rules change (per request).
	 *
	 * @return array { ids: int => rule, exact: path => rule, prefix: list, regex: list,
	 *                 locks: int page id => rules with the market lock on that page (list order) }
	 */
	private static function index() {
		static $cache = array(
			'hash'  => null,
			'index' => null,
		);
		$rules = self::all();
		$hash  = md5( serialize( $rules ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Cache key only.
		if ( $hash === $cache['hash'] ) {
			return $cache['index'];
		}

		$index = array(
			'ids'    => array(),
			'exact'  => array(),
			'prefix' => array(),
			'regex'  => array(),
			'locks'  => array(),
		);
		$seen  = array();
		foreach ( $rules as $position => $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			$key = self::source_key( $rule );
			if ( isset( $seen[ $key ] ) ) {
				continue; // Only the first active rule of a source applies.
			}
			$seen[ $key ] = true;
			if ( 'path' !== self::source_type( $rule ) ) {
				if ( (int) $rule['source_id'] > 0 ) {
					$index['ids'][ (int) $rule['source_id'] ] = $rule;
				}
				if ( self::has_market_lock( $rule ) ) {
					foreach ( self::internal_destinations( $rule ) as $page ) {
						$index['locks'][ $page ][] = $rule;
					}
				}
				continue;
			}
			$pattern = self::source_path( $rule );
			switch ( self::path_kind( $pattern ) ) {
				case 'regex':
					$index['regex'][] = array(
						'pattern' => $pattern,
						'rule'    => $rule,
					);
					break;
				case 'prefix':
					$index['prefix'][] = array(
						'base'     => self::normalize_path( substr( $pattern, 0, -1 ) ),
						'rule'     => $rule,
						'position' => $position,
					);
					break;
				case 'exact':
					$index['exact'][ self::normalize_path( $pattern ) ] = $rule;
					break;
			}
		}
		usort(
			$index['prefix'],
			static function ( $a, $b ) {
				$len = strlen( $b['base'] ) - strlen( $a['base'] );
				return 0 !== $len ? $len : $a['position'] - $b['position'];
			}
		);

		$cache = array(
			'hash'  => $hash,
			'index' => $index,
		);
		return $index;
	}

	/**
	 * Source type of a rule: 'id' (default, also for rules saved before 1.12) or 'path'.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function source_type( array $rule ) {
		return ( isset( $rule['source_type'] ) && 'path' === $rule['source_type'] ) ? 'path' : 'id';
	}

	/**
	 * Path pattern of a path rule.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function source_path( array $rule ) {
		return isset( $rule['source_path'] ) ? trim( (string) $rule['source_path'] ) : '';
	}

	/**
	 * Key identifying a rule's source: 'id:<post id>' or 'path:<pattern>'.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function source_key( array $rule ) {
		if ( 'path' === self::source_type( $rule ) ) {
			$pattern = self::source_path( $rule );
			return 'path:' . ( 'regex' === self::path_kind( $pattern ) ? $pattern : self::normalize_path( rtrim( $pattern, '*' ) ) . ( 'prefix' === self::path_kind( $pattern ) ? '/*' : '' ) );
		}
		return 'id:' . (int) ( isset( $rule['source_id'] ) ? $rule['source_id'] : 0 );
	}

	/**
	 * Human label of a rule's source.
	 *
	 * @param array         $rule       Rule.
	 * @param callable|null $page_label Optional ( int ) => string.
	 * @return string
	 */
	public static function source_label( array $rule, $page_label = null ) {
		if ( 'path' === self::source_type( $rule ) ) {
			$pattern = self::source_path( $rule );
			/* translators: 1: path pattern, 2: kind (exacta, prefijo, regex). */
			return sprintf( __( 'Ruta %1$s (%2$s)', 'f-country-redirect' ), $pattern, 'regex' === self::path_kind( $pattern ) ? __( 'regex', 'f-country-redirect' ) : ( 'prefix' === self::path_kind( $pattern ) ? __( 'prefijo', 'f-country-redirect' ) : __( 'exacta', 'f-country-redirect' ) ) );
		}
		$id = (int) ( isset( $rule['source_id'] ) ? $rule['source_id'] : 0 );
		return is_callable( $page_label ) ? (string) call_user_func( $page_label, $id ) : '#' . $id;
	}

	/**
	 * Kind of a path pattern: 'regex' (#...#flags), 'prefix' (ends with /*) or 'exact'.
	 *
	 * @param string $pattern Pattern.
	 * @return string
	 */
	public static function path_kind( $pattern ) {
		$pattern = (string) $pattern;
		if ( '' !== $pattern && '#' === $pattern[0] ) {
			return 'regex';
		}
		return '/*' === substr( $pattern, -2 ) ? 'prefix' : 'exact';
	}

	/**
	 * Validate a path pattern.
	 *
	 * @param string $pattern Pattern.
	 * @return string|null Error message, or null when valid.
	 */
	public static function path_error( $pattern ) {
		$pattern = (string) $pattern;
		if ( '' === $pattern ) {
			return __( 'Ingresá la ruta de origen (por ejemplo /promo/ o /tienda/*).', 'f-country-redirect' );
		}
		if ( strlen( $pattern ) > 255 ) {
			return __( 'La ruta de origen es demasiado larga (máximo 255 caracteres).', 'f-country-redirect' );
		}
		if ( 'regex' === self::path_kind( $pattern ) ) {
			if ( ! preg_match( '/^#.+#[imsxuU]*$/s', $pattern ) ) {
				return __( 'La expresión regular debe ir entre # y #, por ejemplo #^/lp-\d+/$#.', 'f-country-redirect' );
			}
			error_clear_last();
			if ( false === @preg_match( $pattern, '/' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$last   = error_get_last();
				$detail = $last ? preg_replace( '/^preg_match\(\): /', '', $last['message'] ) : (string) preg_last_error();
				/* translators: 1: pattern, 2: PCRE error. */
				return sprintf( __( 'La expresión regular %1$s no es válida (%2$s).', 'f-country-redirect' ), $pattern, $detail );
			}
			return null;
		}
		if ( '/' !== $pattern[0] ) {
			return __( 'La ruta de origen debe empezar con / (por ejemplo /promo/).', 'f-country-redirect' );
		}
		if ( preg_match( '/[\s?#]/', $pattern ) ) {
			return __( 'La ruta de origen no puede tener espacios, query string (?…) ni fragmento (#…).', 'f-country-redirect' );
		}
		if ( false !== strpos( substr( $pattern, 0, -2 ), '*' ) || ( '*' === substr( $pattern, -1 ) && '/*' !== substr( $pattern, -2 ) ) ) {
			return __( 'El comodín * solo puede ir al final, después de una barra: /tienda/*.', 'f-country-redirect' );
		}
		return null;
	}

	/**
	 * Normalize a path for comparisons: leading slash, no trailing slash ('/' for root).
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function normalize_path( $path ) {
		return '/' . trim( (string) $path, '/' );
	}

	/**
	 * Path of a URL or request URI relative to the home path (subdirectory installs:
	 * '/wordpress/promo/?x=1' => '/promo/'), decoded, without query or fragment.
	 *
	 * @param string $uri Request URI, path or absolute URL.
	 * @return string
	 */
	public static function relative_path( $uri ) {
		$path = (string) wp_parse_url( (string) $uri, PHP_URL_PATH );
		$path = rawurldecode( '' !== $path ? $path : '/' );
		$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( '' !== $home && ( $path === $home || 0 === strpos( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return '' === $path ? '/' : ( '/' === $path[0] ? $path : '/' . $path );
	}

	/**
	 * Path of the current request relative to the home path.
	 *
	 * @return string
	 */
	public static function current_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only parsed and compared.
		return self::relative_path( $uri );
	}
}
