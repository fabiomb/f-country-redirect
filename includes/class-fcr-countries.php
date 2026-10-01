<?php
/**
 * ISO 3166-1 alpha-2 country list (Spanish names).
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Country codes accepted in rules, with validation helpers.
 */
class FCR_Countries {

	/**
	 * Common non-ISO codes and the ISO code they usually mean.
	 *
	 * @var array
	 */
	private static $suggestions = array(
		'UK' => 'GB', // United Kingdom: ISO uses GB.
		'EL' => 'GR', // Greece: EU code, ISO uses GR.
	);

	/**
	 * All codes (uppercase) => Spanish name.
	 *
	 * Includes XK (Kosovo): not assigned by ISO but returned by ipinfo and MaxMind.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			'AD' => __( 'Andorra', 'f-country-redirect' ),
			'AE' => __( 'Emiratos Árabes Unidos', 'f-country-redirect' ),
			'AF' => __( 'Afganistán', 'f-country-redirect' ),
			'AG' => __( 'Antigua y Barbuda', 'f-country-redirect' ),
			'AI' => __( 'Anguila', 'f-country-redirect' ),
			'AL' => __( 'Albania', 'f-country-redirect' ),
			'AM' => __( 'Armenia', 'f-country-redirect' ),
			'AO' => __( 'Angola', 'f-country-redirect' ),
			'AQ' => __( 'Antártida', 'f-country-redirect' ),
			'AR' => __( 'Argentina', 'f-country-redirect' ),
			'AS' => __( 'Samoa Americana', 'f-country-redirect' ),
			'AT' => __( 'Austria', 'f-country-redirect' ),
			'AU' => __( 'Australia', 'f-country-redirect' ),
			'AW' => __( 'Aruba', 'f-country-redirect' ),
			'AX' => __( 'Islas Åland', 'f-country-redirect' ),
			'AZ' => __( 'Azerbaiyán', 'f-country-redirect' ),
			'BA' => __( 'Bosnia y Herzegovina', 'f-country-redirect' ),
			'BB' => __( 'Barbados', 'f-country-redirect' ),
			'BD' => __( 'Bangladés', 'f-country-redirect' ),
			'BE' => __( 'Bélgica', 'f-country-redirect' ),
			'BF' => __( 'Burkina Faso', 'f-country-redirect' ),
			'BG' => __( 'Bulgaria', 'f-country-redirect' ),
			'BH' => __( 'Baréin', 'f-country-redirect' ),
			'BI' => __( 'Burundi', 'f-country-redirect' ),
			'BJ' => __( 'Benín', 'f-country-redirect' ),
			'BL' => __( 'San Bartolomé', 'f-country-redirect' ),
			'BM' => __( 'Bermudas', 'f-country-redirect' ),
			'BN' => __( 'Brunéi', 'f-country-redirect' ),
			'BO' => __( 'Bolivia', 'f-country-redirect' ),
			'BQ' => __( 'Caribe Neerlandés', 'f-country-redirect' ),
			'BR' => __( 'Brasil', 'f-country-redirect' ),
			'BS' => __( 'Bahamas', 'f-country-redirect' ),
			'BT' => __( 'Bután', 'f-country-redirect' ),
			'BV' => __( 'Isla Bouvet', 'f-country-redirect' ),
			'BW' => __( 'Botsuana', 'f-country-redirect' ),
			'BY' => __( 'Bielorrusia', 'f-country-redirect' ),
			'BZ' => __( 'Belice', 'f-country-redirect' ),
			'CA' => __( 'Canadá', 'f-country-redirect' ),
			'CC' => __( 'Islas Cocos', 'f-country-redirect' ),
			'CD' => __( 'República Democrática del Congo', 'f-country-redirect' ),
			'CF' => __( 'República Centroafricana', 'f-country-redirect' ),
			'CG' => __( 'Congo', 'f-country-redirect' ),
			'CH' => __( 'Suiza', 'f-country-redirect' ),
			'CI' => __( 'Costa de Marfil', 'f-country-redirect' ),
			'CK' => __( 'Islas Cook', 'f-country-redirect' ),
			'CL' => __( 'Chile', 'f-country-redirect' ),
			'CM' => __( 'Camerún', 'f-country-redirect' ),
			'CN' => __( 'China', 'f-country-redirect' ),
			'CO' => __( 'Colombia', 'f-country-redirect' ),
			'CR' => __( 'Costa Rica', 'f-country-redirect' ),
			'CU' => __( 'Cuba', 'f-country-redirect' ),
			'CV' => __( 'Cabo Verde', 'f-country-redirect' ),
			'CW' => __( 'Curazao', 'f-country-redirect' ),
			'CX' => __( 'Isla de Navidad', 'f-country-redirect' ),
			'CY' => __( 'Chipre', 'f-country-redirect' ),
			'CZ' => __( 'Chequia', 'f-country-redirect' ),
			'DE' => __( 'Alemania', 'f-country-redirect' ),
			'DJ' => __( 'Yibuti', 'f-country-redirect' ),
			'DK' => __( 'Dinamarca', 'f-country-redirect' ),
			'DM' => __( 'Dominica', 'f-country-redirect' ),
			'DO' => __( 'República Dominicana', 'f-country-redirect' ),
			'DZ' => __( 'Argelia', 'f-country-redirect' ),
			'EC' => __( 'Ecuador', 'f-country-redirect' ),
			'EE' => __( 'Estonia', 'f-country-redirect' ),
			'EG' => __( 'Egipto', 'f-country-redirect' ),
			'EH' => __( 'Sahara Occidental', 'f-country-redirect' ),
			'ER' => __( 'Eritrea', 'f-country-redirect' ),
			'ES' => __( 'España', 'f-country-redirect' ),
			'ET' => __( 'Etiopía', 'f-country-redirect' ),
			'FI' => __( 'Finlandia', 'f-country-redirect' ),
			'FJ' => __( 'Fiyi', 'f-country-redirect' ),
			'FK' => __( 'Islas Malvinas', 'f-country-redirect' ),
			'FM' => __( 'Micronesia', 'f-country-redirect' ),
			'FO' => __( 'Islas Feroe', 'f-country-redirect' ),
			'FR' => __( 'Francia', 'f-country-redirect' ),
			'GA' => __( 'Gabón', 'f-country-redirect' ),
			'GB' => __( 'Reino Unido', 'f-country-redirect' ),
			'GD' => __( 'Granada', 'f-country-redirect' ),
			'GE' => __( 'Georgia', 'f-country-redirect' ),
			'GF' => __( 'Guayana Francesa', 'f-country-redirect' ),
			'GG' => __( 'Guernsey', 'f-country-redirect' ),
			'GH' => __( 'Ghana', 'f-country-redirect' ),
			'GI' => __( 'Gibraltar', 'f-country-redirect' ),
			'GL' => __( 'Groenlandia', 'f-country-redirect' ),
			'GM' => __( 'Gambia', 'f-country-redirect' ),
			'GN' => __( 'Guinea', 'f-country-redirect' ),
			'GP' => __( 'Guadalupe', 'f-country-redirect' ),
			'GQ' => __( 'Guinea Ecuatorial', 'f-country-redirect' ),
			'GR' => __( 'Grecia', 'f-country-redirect' ),
			'GS' => __( 'Islas Georgias del Sur y Sandwich del Sur', 'f-country-redirect' ),
			'GT' => __( 'Guatemala', 'f-country-redirect' ),
			'GU' => __( 'Guam', 'f-country-redirect' ),
			'GW' => __( 'Guinea-Bisáu', 'f-country-redirect' ),
			'GY' => __( 'Guyana', 'f-country-redirect' ),
			'HK' => __( 'Hong Kong', 'f-country-redirect' ),
			'HM' => __( 'Islas Heard y McDonald', 'f-country-redirect' ),
			'HN' => __( 'Honduras', 'f-country-redirect' ),
			'HR' => __( 'Croacia', 'f-country-redirect' ),
			'HT' => __( 'Haití', 'f-country-redirect' ),
			'HU' => __( 'Hungría', 'f-country-redirect' ),
			'ID' => __( 'Indonesia', 'f-country-redirect' ),
			'IE' => __( 'Irlanda', 'f-country-redirect' ),
			'IL' => __( 'Israel', 'f-country-redirect' ),
			'IM' => __( 'Isla de Man', 'f-country-redirect' ),
			'IN' => __( 'India', 'f-country-redirect' ),
			'IO' => __( 'Territorio Británico del Océano Índico', 'f-country-redirect' ),
			'IQ' => __( 'Irak', 'f-country-redirect' ),
			'IR' => __( 'Irán', 'f-country-redirect' ),
			'IS' => __( 'Islandia', 'f-country-redirect' ),
			'IT' => __( 'Italia', 'f-country-redirect' ),
			'JE' => __( 'Jersey', 'f-country-redirect' ),
			'JM' => __( 'Jamaica', 'f-country-redirect' ),
			'JO' => __( 'Jordania', 'f-country-redirect' ),
			'JP' => __( 'Japón', 'f-country-redirect' ),
			'KE' => __( 'Kenia', 'f-country-redirect' ),
			'KG' => __( 'Kirguistán', 'f-country-redirect' ),
			'KH' => __( 'Camboya', 'f-country-redirect' ),
			'KI' => __( 'Kiribati', 'f-country-redirect' ),
			'KM' => __( 'Comoras', 'f-country-redirect' ),
			'KN' => __( 'San Cristóbal y Nieves', 'f-country-redirect' ),
			'KP' => __( 'Corea del Norte', 'f-country-redirect' ),
			'KR' => __( 'Corea del Sur', 'f-country-redirect' ),
			'KW' => __( 'Kuwait', 'f-country-redirect' ),
			'KY' => __( 'Islas Caimán', 'f-country-redirect' ),
			'KZ' => __( 'Kazajistán', 'f-country-redirect' ),
			'LA' => __( 'Laos', 'f-country-redirect' ),
			'LB' => __( 'Líbano', 'f-country-redirect' ),
			'LC' => __( 'Santa Lucía', 'f-country-redirect' ),
			'LI' => __( 'Liechtenstein', 'f-country-redirect' ),
			'LK' => __( 'Sri Lanka', 'f-country-redirect' ),
			'LR' => __( 'Liberia', 'f-country-redirect' ),
			'LS' => __( 'Lesoto', 'f-country-redirect' ),
			'LT' => __( 'Lituania', 'f-country-redirect' ),
			'LU' => __( 'Luxemburgo', 'f-country-redirect' ),
			'LV' => __( 'Letonia', 'f-country-redirect' ),
			'LY' => __( 'Libia', 'f-country-redirect' ),
			'MA' => __( 'Marruecos', 'f-country-redirect' ),
			'MC' => __( 'Mónaco', 'f-country-redirect' ),
			'MD' => __( 'Moldavia', 'f-country-redirect' ),
			'ME' => __( 'Montenegro', 'f-country-redirect' ),
			'MF' => __( 'San Martín (parte francesa)', 'f-country-redirect' ),
			'MG' => __( 'Madagascar', 'f-country-redirect' ),
			'MH' => __( 'Islas Marshall', 'f-country-redirect' ),
			'MK' => __( 'Macedonia del Norte', 'f-country-redirect' ),
			'ML' => __( 'Malí', 'f-country-redirect' ),
			'MM' => __( 'Myanmar', 'f-country-redirect' ),
			'MN' => __( 'Mongolia', 'f-country-redirect' ),
			'MO' => __( 'Macao', 'f-country-redirect' ),
			'MP' => __( 'Islas Marianas del Norte', 'f-country-redirect' ),
			'MQ' => __( 'Martinica', 'f-country-redirect' ),
			'MR' => __( 'Mauritania', 'f-country-redirect' ),
			'MS' => __( 'Montserrat', 'f-country-redirect' ),
			'MT' => __( 'Malta', 'f-country-redirect' ),
			'MU' => __( 'Mauricio', 'f-country-redirect' ),
			'MV' => __( 'Maldivas', 'f-country-redirect' ),
			'MW' => __( 'Malaui', 'f-country-redirect' ),
			'MX' => __( 'México', 'f-country-redirect' ),
			'MY' => __( 'Malasia', 'f-country-redirect' ),
			'MZ' => __( 'Mozambique', 'f-country-redirect' ),
			'NA' => __( 'Namibia', 'f-country-redirect' ),
			'NC' => __( 'Nueva Caledonia', 'f-country-redirect' ),
			'NE' => __( 'Níger', 'f-country-redirect' ),
			'NF' => __( 'Isla Norfolk', 'f-country-redirect' ),
			'NG' => __( 'Nigeria', 'f-country-redirect' ),
			'NI' => __( 'Nicaragua', 'f-country-redirect' ),
			'NL' => __( 'Países Bajos', 'f-country-redirect' ),
			'NO' => __( 'Noruega', 'f-country-redirect' ),
			'NP' => __( 'Nepal', 'f-country-redirect' ),
			'NR' => __( 'Nauru', 'f-country-redirect' ),
			'NU' => __( 'Niue', 'f-country-redirect' ),
			'NZ' => __( 'Nueva Zelanda', 'f-country-redirect' ),
			'OM' => __( 'Omán', 'f-country-redirect' ),
			'PA' => __( 'Panamá', 'f-country-redirect' ),
			'PE' => __( 'Perú', 'f-country-redirect' ),
			'PF' => __( 'Polinesia Francesa', 'f-country-redirect' ),
			'PG' => __( 'Papúa Nueva Guinea', 'f-country-redirect' ),
			'PH' => __( 'Filipinas', 'f-country-redirect' ),
			'PK' => __( 'Pakistán', 'f-country-redirect' ),
			'PL' => __( 'Polonia', 'f-country-redirect' ),
			'PM' => __( 'San Pedro y Miquelón', 'f-country-redirect' ),
			'PN' => __( 'Islas Pitcairn', 'f-country-redirect' ),
			'PR' => __( 'Puerto Rico', 'f-country-redirect' ),
			'PS' => __( 'Palestina', 'f-country-redirect' ),
			'PT' => __( 'Portugal', 'f-country-redirect' ),
			'PW' => __( 'Palaos', 'f-country-redirect' ),
			'PY' => __( 'Paraguay', 'f-country-redirect' ),
			'QA' => __( 'Catar', 'f-country-redirect' ),
			'RE' => __( 'Reunión', 'f-country-redirect' ),
			'RO' => __( 'Rumania', 'f-country-redirect' ),
			'RS' => __( 'Serbia', 'f-country-redirect' ),
			'RU' => __( 'Rusia', 'f-country-redirect' ),
			'RW' => __( 'Ruanda', 'f-country-redirect' ),
			'SA' => __( 'Arabia Saudita', 'f-country-redirect' ),
			'SB' => __( 'Islas Salomón', 'f-country-redirect' ),
			'SC' => __( 'Seychelles', 'f-country-redirect' ),
			'SD' => __( 'Sudán', 'f-country-redirect' ),
			'SE' => __( 'Suecia', 'f-country-redirect' ),
			'SG' => __( 'Singapur', 'f-country-redirect' ),
			'SH' => __( 'Santa Elena, Ascensión y Tristán de Acuña', 'f-country-redirect' ),
			'SI' => __( 'Eslovenia', 'f-country-redirect' ),
			'SJ' => __( 'Svalbard y Jan Mayen', 'f-country-redirect' ),
			'SK' => __( 'Eslovaquia', 'f-country-redirect' ),
			'SL' => __( 'Sierra Leona', 'f-country-redirect' ),
			'SM' => __( 'San Marino', 'f-country-redirect' ),
			'SN' => __( 'Senegal', 'f-country-redirect' ),
			'SO' => __( 'Somalia', 'f-country-redirect' ),
			'SR' => __( 'Surinam', 'f-country-redirect' ),
			'SS' => __( 'Sudán del Sur', 'f-country-redirect' ),
			'ST' => __( 'Santo Tomé y Príncipe', 'f-country-redirect' ),
			'SV' => __( 'El Salvador', 'f-country-redirect' ),
			'SX' => __( 'San Martín (parte neerlandesa)', 'f-country-redirect' ),
			'SY' => __( 'Siria', 'f-country-redirect' ),
			'SZ' => __( 'Esuatini', 'f-country-redirect' ),
			'TC' => __( 'Islas Turcas y Caicos', 'f-country-redirect' ),
			'TD' => __( 'Chad', 'f-country-redirect' ),
			'TF' => __( 'Territorios Australes Franceses', 'f-country-redirect' ),
			'TG' => __( 'Togo', 'f-country-redirect' ),
			'TH' => __( 'Tailandia', 'f-country-redirect' ),
			'TJ' => __( 'Tayikistán', 'f-country-redirect' ),
			'TK' => __( 'Tokelau', 'f-country-redirect' ),
			'TL' => __( 'Timor Oriental', 'f-country-redirect' ),
			'TM' => __( 'Turkmenistán', 'f-country-redirect' ),
			'TN' => __( 'Túnez', 'f-country-redirect' ),
			'TO' => __( 'Tonga', 'f-country-redirect' ),
			'TR' => __( 'Turquía', 'f-country-redirect' ),
			'TT' => __( 'Trinidad y Tobago', 'f-country-redirect' ),
			'TV' => __( 'Tuvalu', 'f-country-redirect' ),
			'TW' => __( 'Taiwán', 'f-country-redirect' ),
			'TZ' => __( 'Tanzania', 'f-country-redirect' ),
			'UA' => __( 'Ucrania', 'f-country-redirect' ),
			'UG' => __( 'Uganda', 'f-country-redirect' ),
			'UM' => __( 'Islas Ultramarinas Menores de los Estados Unidos', 'f-country-redirect' ),
			'US' => __( 'Estados Unidos', 'f-country-redirect' ),
			'UY' => __( 'Uruguay', 'f-country-redirect' ),
			'UZ' => __( 'Uzbekistán', 'f-country-redirect' ),
			'VA' => __( 'Ciudad del Vaticano', 'f-country-redirect' ),
			'VC' => __( 'San Vicente y las Granadinas', 'f-country-redirect' ),
			'VE' => __( 'Venezuela', 'f-country-redirect' ),
			'VG' => __( 'Islas Vírgenes Británicas', 'f-country-redirect' ),
			'VI' => __( 'Islas Vírgenes de los Estados Unidos', 'f-country-redirect' ),
			'VN' => __( 'Vietnam', 'f-country-redirect' ),
			'VU' => __( 'Vanuatu', 'f-country-redirect' ),
			'WF' => __( 'Wallis y Futuna', 'f-country-redirect' ),
			'WS' => __( 'Samoa', 'f-country-redirect' ),
			'XK' => __( 'Kosovo', 'f-country-redirect' ),
			'YE' => __( 'Yemen', 'f-country-redirect' ),
			'YT' => __( 'Mayotte', 'f-country-redirect' ),
			'ZA' => __( 'Sudáfrica', 'f-country-redirect' ),
			'ZM' => __( 'Zambia', 'f-country-redirect' ),
			'ZW' => __( 'Zimbabue', 'f-country-redirect' ),
		);
	}

	/**
	 * Countries per continent (static, GeoNames convention), so region groups work with
	 * every provider (API, local databases, server header) without the DB record.
	 * Notes: Cyprus counts as Europe, Turkey / Caucasus as Asia, Russia as Europe,
	 * Central America and the Caribbean as North America.
	 *
	 * @var string[] Continent code => space-separated country codes.
	 */
	private static $continents = array(
		'AF' => 'AO BF BI BJ BW CD CF CG CI CM CV DJ DZ EG EH ER ET GA GH GM GN GQ GW KE KM LR LS LY MA MG ML MR MU MW MZ NA NE NG RE RW SC SD SH SL SN SO SS ST SZ TD TG TN TZ UG YT ZA ZM ZW',
		'AN' => 'AQ BV GS HM TF',
		'AS' => 'AE AF AM AZ BD BH BN BT CC CN CX GE HK ID IL IN IO IQ IR JO JP KG KH KP KR KW KZ LA LB LK MM MN MO MV MY NP OM PH PK PS QA SA SG SY TH TJ TL TM TR TW UZ VN YE',
		'EU' => 'AD AL AT AX BA BE BG BY CH CY CZ DE DK EE ES FI FO FR GB GG GI GR HR HU IE IM IS IT JE LI LT LU LV MC MD ME MK MT NL NO PL PT RO RS RU SE SI SJ SK SM UA VA XK',
		'NA' => 'AG AI AW BB BL BM BQ BS BZ CA CR CU CW DM DO GD GL GP GT HN HT JM KN KY LC MF MQ MS MX NI PA PM PR SV SX TC TT US VC VG VI',
		'OC' => 'AS AU CK FJ FM GU KI MH MP NC NF NR NU NZ PF PG PN PW SB TK TO TV UM VU WF WS',
		'SA' => 'AR BO BR CL CO EC FK GF GY PE PY SR UY VE',
	);

	/**
	 * Predefined regions that are not continents.
	 *
	 * @var string[] Token (without @) => space-separated country codes.
	 */
	private static $regions = array(
		// European Union member states (27 since 2020).
		'EU27'  => 'AT BE BG CY CZ DE DK EE ES FI FR GR HR HU IE IT LT LU LV MT NL PL PT RO SE SI SK',
		// Latin America: Spanish- and Portuguese-speaking countries of the Americas, incl. the
		// Spanish-speaking Caribbean (Cuba, Dominican Republic, Puerto Rico).
		'LATAM' => 'AR BO BR CL CO CR CU DO EC GT HN MX NI PA PE PR PY SV UY VE',
	);

	/**
	 * Region tokens usable in rule groups (with @) => Spanish label.
	 *
	 * @return array
	 */
	public static function region_tokens() {
		return array(
			'@EU'    => __( 'Europa', 'f-country-redirect' ),
			'@SA'    => __( 'Sudamérica', 'f-country-redirect' ),
			'@NA'    => __( 'Norteamérica, Centroamérica y Caribe', 'f-country-redirect' ),
			'@AF'    => __( 'África', 'f-country-redirect' ),
			'@AS'    => __( 'Asia', 'f-country-redirect' ),
			'@OC'    => __( 'Oceanía', 'f-country-redirect' ),
			'@AN'    => __( 'Antártida', 'f-country-redirect' ),
			'@EU27'  => __( 'Unión Europea (27 países)', 'f-country-redirect' ),
			'@LATAM' => __( 'Latinoamérica', 'f-country-redirect' ),
		);
	}

	/**
	 * Whether a token is a region (starts with @, any case).
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function is_region_token( $token ) {
		return 0 === strpos( trim( (string) $token ), '@' );
	}

	/**
	 * Whether a region token is known.
	 *
	 * @param string $token Token with @ (any case).
	 * @return bool
	 */
	public static function is_valid_region( $token ) {
		return array_key_exists( strtoupper( trim( (string) $token ) ), self::region_tokens() );
	}

	/**
	 * Country codes of a region token (empty for unknown tokens).
	 *
	 * @param string $token Token with @ (any case).
	 * @return string[]
	 */
	public static function region_codes( $token ) {
		$key = substr( strtoupper( trim( (string) $token ) ), 1 );
		if ( isset( self::$regions[ $key ] ) ) {
			return explode( ' ', self::$regions[ $key ] );
		}
		return isset( self::$continents[ $key ] ) ? explode( ' ', self::$continents[ $key ] ) : array();
	}

	/**
	 * Whether a country belongs to a region token.
	 *
	 * @param string $country Country code.
	 * @param string $token   Region token with @.
	 * @return bool
	 */
	public static function in_region( $country, $token ) {
		$country = strtoupper( trim( (string) $country ) );
		return 2 === strlen( $country ) && in_array( $country, self::region_codes( $token ), true );
	}

	/**
	 * Continent code of a country (AF, AN, AS, EU, NA, OC, SA) or null.
	 *
	 * @param string $country Country code.
	 * @return string|null
	 */
	public static function continent( $country ) {
		$country = strtoupper( trim( (string) $country ) );
		foreach ( self::$continents as $continent => $codes ) {
			if ( 2 === strlen( $country ) && in_array( $country, explode( ' ', $codes ), true ) ) {
				return $continent;
			}
		}
		return null;
	}

	/**
	 * Whether a code is a known country code.
	 *
	 * @param string $code Two-letter code (any case).
	 * @return bool
	 */
	public static function is_valid( $code ) {
		$code = strtoupper( trim( (string) $code ) );
		return 2 === strlen( $code ) && array_key_exists( $code, self::all() );
	}

	/**
	 * Spanish name of a code, or the code itself when unknown.
	 *
	 * @param string $code Two-letter code.
	 * @return string
	 */
	public static function name( $code ) {
		$code = strtoupper( trim( (string) $code ) );
		$all  = self::all();
		return isset( $all[ $code ] ) ? $all[ $code ] : $code;
	}

	/**
	 * Valid code usually meant by a common mistake (UK => GB, EL => GR).
	 *
	 * @param string $code Invalid code.
	 * @return string|null
	 */
	public static function suggestion( $code ) {
		$code = strtoupper( trim( (string) $code ) );
		return isset( self::$suggestions[ $code ] ) ? self::$suggestions[ $code ] : null;
	}
}
