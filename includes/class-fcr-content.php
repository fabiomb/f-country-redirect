<?php
/**
 * Content by country: [fcr_country] shortcode and "Contenido por país" block.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows or hides content depending on the visitor's country, on the server: content
 * for other markets never reaches the HTML. Pages that use it are marked as not
 * cacheable (DONOTCACHEPAGE + no-cache headers), since the output varies by visitor.
 */
class FCR_Content {

	/** Block name. */
	const BLOCK = 'f-country-redirect/country-content';

	/** Editor script handle (declared in block.json). */
	const EDITOR_HANDLE = 'fcr-country-content-editor';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'fcr_country', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		// After the main query, before any output: headers can still be sent.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_disable_cache' ), 0 );
	}

	/**
	 * Register the dynamic block (block.json, no build step: plain JS on wp.* globals).
	 *
	 * @return void
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			self::EDITOR_HANDLE,
			FCR_URL . 'blocks/country-content/editor.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-i18n' ),
			FCR_VERSION,
			true
		);
		register_block_type(
			FCR_PATH . 'blocks/country-content',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/**
	 * [fcr_country include="AR,UY,@LATAM" exclude="MX" unknown="hide|show"]…[/fcr_country]
	 *
	 * The same shortcode cannot be nested inside itself (WordPress limitation); other
	 * shortcodes inside are processed. Use blocks to nest.
	 *
	 * @param array|string $atts    Attributes.
	 * @param string|null  $content Enclosed content.
	 * @return string
	 */
	public static function shortcode( $atts, $content = null ) {
		$atts = shortcode_atts(
			array(
				'include' => '',
				'exclude' => '',
				'unknown' => 'hide',
			),
			(array) $atts,
			'fcr_country'
		);
		return self::render( $atts, (string) $content, true );
	}

	/**
	 * Block render callback.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content    Rendered inner blocks.
	 * @return string
	 */
	public static function render_block( $attributes, $content ) {
		return self::render( (array) $attributes, (string) $content, false );
	}

	/**
	 * Shared logic of the shortcode and the block.
	 *
	 * @param array  $atts       include, exclude, unknown.
	 * @param string $content    Content.
	 * @param bool   $shortcodes Run do_shortcode() on the content (shortcode only: block
	 *                           content goes through the_content later anyway).
	 * @return string
	 */
	public static function render( array $atts, $content, $shortcodes ) {
		self::no_cache(); // Output varies by visitor, wherever it is used (widgets too).
		$show = self::visible(
			isset( $atts['include'] ) ? (string) $atts['include'] : '',
			isset( $atts['exclude'] ) ? (string) $atts['exclude'] : '',
			isset( $atts['unknown'] ) ? (string) $atts['unknown'] : 'hide',
			FCR_Geolocation::resolve_country()
		);
		if ( ! $show ) {
			return '';
		}
		return $shortcodes ? do_shortcode( $content ) : $content;
	}

	/**
	 * Whether content is visible for a country.
	 *
	 * Rules: without a country, "unknown" decides (hide by default). With a country,
	 * it must match "include" (when set) and must not match "exclude". Tokens are ISO
	 * codes or regions (@EU, @LATAM…, see FCR_Countries).
	 *
	 * @param string      $include Comma/space separated tokens.
	 * @param string      $exclude Comma/space separated tokens.
	 * @param string      $unknown 'show' or 'hide'.
	 * @param string|null $country Country code or null.
	 * @return bool
	 */
	public static function visible( $include, $exclude, $unknown, $country ) {
		if ( ! $country ) {
			return 'show' === strtolower( trim( $unknown ) );
		}
		$include = self::tokens( $include );
		if ( $include && ! self::matches( $country, $include ) ) {
			return false;
		}
		return ! self::matches( $country, self::tokens( $exclude ) );
	}

	/**
	 * Split a list of tokens.
	 *
	 * @param string $list Tokens.
	 * @return string[]
	 */
	private static function tokens( $list ) {
		return array_map( 'strtoupper', preg_split( '/[\s,;]+/', trim( (string) $list ), -1, PREG_SPLIT_NO_EMPTY ) );
	}

	/**
	 * Whether a country matches any token.
	 *
	 * @param string   $country Country code.
	 * @param string[] $tokens  Tokens.
	 * @return bool
	 */
	private static function matches( $country, array $tokens ) {
		$country = strtoupper( $country );
		foreach ( $tokens as $token ) {
			if ( FCR_Countries::is_region_token( $token ) ? FCR_Countries::in_region( $country, $token ) : $token === $country ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * On singular views whose content uses the shortcode or the block, mark the page
	 * as not cacheable before any output.
	 *
	 * @return void
	 */
	public static function maybe_disable_cache() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( has_shortcode( $post->post_content, 'fcr_country' ) || ( function_exists( 'has_block' ) && has_block( self::BLOCK, $post ) ) ) {
			self::no_cache();
		}
	}

	/**
	 * DONOTCACHEPAGE (WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed…) and
	 * WordPress no-cache headers when they can still be sent.
	 *
	 * @return void
	 */
	private static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}
}
