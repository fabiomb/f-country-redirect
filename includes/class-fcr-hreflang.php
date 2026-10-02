<?php
/**
 * Automatic hreflang alternates for the pages of each rule (optional).
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints <link rel="alternate" hreflang> on the source page of a rule and on every
 * internal destination page that is one of its variants, so search engines see the
 * market variants as a reciprocal set (with self-reference) and the source page as
 * x-default. Off by default so it does not duplicate WPML / Polylang / Yoast output.
 */
class FCR_Hreflang {

	/**
	 * Clusters per request: list of array( 'source' => int, 'links' => tag => url, 'pages' => int[] ).
	 *
	 * @var array|null
	 */
	private static $clusters = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_head', array( __CLASS__, 'print_links' ), 5 );
	}

	/**
	 * Whether automatic hreflang is enabled.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return FCR_Settings::is_enabled() && (bool) FCR_Settings::get( 'hreflang', false );
	}

	/**
	 * Normalize a language tag: 'ES_ar' => 'es-AR', 'ES' => 'es'. Not validated.
	 *
	 * @param string $tag Raw tag.
	 * @return string
	 */
	public static function normalize_tag( $tag ) {
		$parts = preg_split( '/[-_]/', trim( (string) $tag ) );
		if ( ! $parts || '' === $parts[0] ) {
			return '';
		}
		$out = strtolower( $parts[0] );
		if ( isset( $parts[1] ) ) {
			$out .= '-' . strtoupper( $parts[1] );
		}
		return count( $parts ) > 2 ? trim( (string) $tag ) : $out;
	}

	/**
	 * Whether a (normalized) group tag is valid: language, or language-REGION
	 * (es, es-AR, fil-PH). x-default is reserved for the source page.
	 *
	 * @param string $tag Tag.
	 * @return bool
	 */
	public static function is_valid_tag( $tag ) {
		return (bool) preg_match( '/^[a-z]{2,3}(-[A-Z]{2})?$/', (string) $tag );
	}

	/**
	 * Alternates of a rule: language tag => URL, plus x-default => source URL.
	 *
	 * A group gets its own tag, or "<default language>-<CC>" when it has exactly one
	 * explicit country and a default language is configured; other groups are skipped.
	 * Destinations that are not published (or invalid) are skipped. The first group
	 * wins when two use the same tag.
	 *
	 * @param array $rule Rule.
	 * @return array { links: string[] tag => url, pages: int[] internal page ids in the set }
	 */
	public static function variants( array $rule ) {
		$source     = isset( $rule['source_id'] ) ? (int) $rule['source_id'] : 0;
		$source_url = $source ? FCR_Redirect_Engine::destination_url( (string) $source ) : null;
		$result     = array(
			'links' => array(),
			'pages' => array(),
		);
		if ( ! $source_url ) {
			return $result; // Source not published.
		}

		$language = (string) FCR_Settings::get( 'hreflang_default_language', '' );
		foreach ( (array) ( isset( $rule['countries'] ) ? $rule['countries'] : array() ) as $group ) {
			$codes = isset( $group['codes'] ) ? array_values( (array) $group['codes'] ) : array();
			$tag   = self::normalize_tag( isset( $group['hreflang'] ) ? $group['hreflang'] : '' );
			if ( '' === $tag && '' !== $language && 1 === count( $codes ) && ! FCR_Countries::is_region_token( $codes[0] ) ) {
				$tag = $language . '-' . strtoupper( $codes[0] );
			}
			if ( ! self::is_valid_tag( $tag ) || isset( $result['links'][ $tag ] ) ) {
				continue;
			}

			$dest = isset( $group['destination'] ) ? trim( (string) $group['destination'] ) : '';
			if ( ctype_digit( $dest ) && (int) $dest === $source ) {
				$url  = $source_url; // "Stay": the source page is this market's variant.
				$page = $source;
			} else {
				$url  = FCR_Redirect_Engine::destination_url( $dest );
				$page = ctype_digit( $dest ) ? (int) $dest : 0;
			}
			if ( ! $url ) {
				continue;
			}
			$result['links'][ $tag ] = $url;
			if ( $page ) {
				$result['pages'][] = $page;
			}
		}

		if ( ! $result['links'] ) {
			return $result; // A lone x-default says nothing.
		}
		$result['links']['x-default'] = $source_url;
		$result['pages'][]            = $source;
		$result['pages']              = array_values( array_unique( $result['pages'] ) );
		return $result;
	}

	/**
	 * Alternates to print on a page: those of the rule whose source it is, otherwise of
	 * the first rule that has it as a tagged destination.
	 *
	 * @param int $page_id Page id.
	 * @return string[] tag => url (empty when the page is not part of any set).
	 */
	public static function links_for_page( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id <= 0 || ! self::enabled() ) {
			return array();
		}
		if ( null === self::$clusters ) {
			self::$clusters = array();
			$seen           = array();
			foreach ( FCR_Rules::all() as $rule ) {
				$source = isset( $rule['source_id'] ) ? (int) $rule['source_id'] : 0;
				if ( empty( $rule['enabled'] ) || isset( $seen[ $source ] ) ) {
					continue; // Only the effective (first active) rule of each source page.
				}
				$seen[ $source ]  = true;
				$variants         = self::variants( $rule );
				self::$clusters[] = array( 'source' => $source ) + $variants;
			}
		}

		foreach ( self::$clusters as $cluster ) {
			if ( $cluster['source'] === $page_id && $cluster['links'] ) {
				return $cluster['links'];
			}
		}
		foreach ( self::$clusters as $cluster ) {
			if ( in_array( $page_id, $cluster['pages'], true ) ) {
				return $cluster['links'];
			}
		}
		return array();
	}

	/**
	 * Print the alternates of the current page (wp_head).
	 *
	 * @return void
	 */
	public static function print_links() {
		if ( ! self::enabled() || ! ( is_page() || is_front_page() ) || is_preview() ) {
			return;
		}
		foreach ( self::links_for_page( FCR_Plugin::current_page_id() ) as $tag => $url ) {
			printf( '<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr( $tag ), esc_url( $url ) );
		}
	}

	/**
	 * Forget the per-request clusters (rules changed in this request, tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$clusters = null;
	}
}
