<?php
/**
 * Admin UI: menus, form handling and database AJAX endpoints.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers admin screens and handles their actions.
 */
class FCR_Admin {

	/** Transient that marks a local database download in progress. */
	const UPDATE_LOCK = FCR_Local_Db::LOCK;

	/** Nonce action of the page search endpoint. */
	const SEARCH_NONCE = 'fcr_pages';

	/** Max results of the page search. */
	const SEARCH_LIMIT = 20;

	/** Post types the destination selector searches (sources accept any public type, see search_post_types()). */
	const DESTINATION_POST_TYPES = array( 'page' );

	/** Post statuses offered by the page selector (shown with their label when not published). */
	const SEARCH_STATUSES = array( 'publish', 'future', 'private', 'draft', 'pending' );

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'provider_error_notice' ) );
		add_filter( 'plugin_action_links_' . FCR_BASENAME, array( $this, 'action_links' ) );

		add_action( 'wp_ajax_fcr_db_update', array( $this, 'ajax_update' ) );
		add_action( 'wp_ajax_fcr_db_clear', array( $this, 'ajax_clear' ) );
		add_action( 'wp_ajax_fcr_search_pages', array( $this, 'ajax_search_pages' ) );
	}

	/**
	 * Register menu and submenus.
	 *
	 * @return void
	 */
	public function menu() {
		add_menu_page(
			__( 'F Country Redirect', 'f-country-redirect' ),
			__( 'F Country Redirect', 'f-country-redirect' ),
			'manage_options',
			'fcr-rules',
			array( $this, 'render_rules' ),
			'dashicons-admin-site-alt3',
			58
		);
		add_submenu_page( 'fcr-rules', __( 'Reglas', 'f-country-redirect' ), __( 'Reglas', 'f-country-redirect' ), 'manage_options', 'fcr-rules', array( $this, 'render_rules' ) );
		add_submenu_page( 'fcr-rules', __( 'Ajustes', 'f-country-redirect' ), __( 'Ajustes', 'f-country-redirect' ), 'manage_options', 'fcr-settings', array( $this, 'render_settings' ) );
		add_submenu_page( 'fcr-rules', __( 'Base de datos', 'f-country-redirect' ), __( 'Base de datos', 'f-country-redirect' ), 'manage_options', 'fcr-database', array( $this, 'render_database' ) );
		add_submenu_page( 'fcr-rules', __( 'Diagnóstico', 'f-country-redirect' ), __( 'Diagnóstico', 'f-country-redirect' ), 'manage_options', 'fcr-diagnostics', array( $this, 'render_diagnostics' ) );
	}

	/**
	 * Add a settings shortcut on the plugins list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=fcr-settings' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Ajustes', 'f-country-redirect' ) . '</a>' );
		return $links;
	}

	/**
	 * Enqueue admin assets on plugin screens only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( false === strpos( $hook, 'fcr-' ) ) {
			return;
		}
		wp_enqueue_style( 'fcr-admin', FCR_URL . 'admin/assets/admin.css', array(), FCR_VERSION );
		wp_enqueue_script( 'fcr-admin', FCR_URL . 'admin/assets/admin.js', array(), FCR_VERSION, true );
		wp_localize_script(
			'fcr-admin',
			'FCRAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'fcr_db' ),
				'pagesNonce' => wp_create_nonce( self::SEARCH_NONCE ),
				'i18n'       => array(
					'working'   => __( 'Descargando e instalando base…', 'f-country-redirect' ),
					'done'      => __( 'Listo.', 'f-country-redirect' ),
					'error'     => __( 'Ocurrió un error.', 'f-country-redirect' ),
					'confirm'   => __( '¿Seguro que querés borrar la base local?', 'f-country-redirect' ),
					'searching' => __( 'Buscando…', 'f-country-redirect' ),
					'noResults' => __( 'No se encontraron páginas.', 'f-country-redirect' ),
					/* translators: %d: number of results. */
					'results'   => __( '%d resultados. Usá las flechas para elegir.', 'f-country-redirect' ),
				),
			)
		);
	}

	/**
	 * Route non-AJAX POST actions (settings and rules).
	 *
	 * @return void
	 */
	public function handle_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( empty( $_POST['fcr_action'] ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['fcr_action'] ) );

		if ( 'save_settings' === $action ) {
			$this->save_settings();
		} elseif ( 'save_rule' === $action ) {
			$this->save_rule();
		} elseif ( 'delete_rule' === $action ) {
			$this->delete_rule();
		} elseif ( 'reset_stats' === $action ) {
			check_admin_referer( FCR_Diagnostics::RESET_NONCE );
			FCR_Stats::reset();
			$this->redirect_with_notice( 'fcr-diagnostics', 'stats_reset' );
		} elseif ( 'export_rules' === $action ) {
			$this->export_rules();
		} elseif ( 'import_rules' === $action ) {
			$this->import_rules();
		}
	}

	/**
	 * Download the rules (and optionally the settings, without credentials) as JSON.
	 *
	 * @return void
	 */
	private function export_rules() {
		check_admin_referer( 'fcr_export' );
		$json = FCR_Transfer::export_json( ! empty( $_POST['with_settings'] ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="f-country-redirect-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}

	/**
	 * Import an uploaded JSON file and come back with a summary.
	 *
	 * @return void
	 */
	private function import_rules() {
		check_admin_referer( 'fcr_import' );
		$file = isset( $_FILES['fcr_import_file'] ) ? $_FILES['fcr_import_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the tmp file is read.
		if ( ! $file || ! isset( $file['error'], $file['tmp_name'], $file['size'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$report = new WP_Error( 'fcr_import_upload', __( 'No se recibió ningún archivo.', 'f-country-redirect' ) );
		} elseif ( (int) $file['size'] > FCR_Transfer::MAX_BYTES ) {
			$report = new WP_Error( 'fcr_import_size', __( 'El archivo es demasiado grande (máximo 1 MB).', 'f-country-redirect' ) );
		} else {
			$report = FCR_Transfer::import(
				(string) file_get_contents( $file['tmp_name'] ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				isset( $_POST['import_mode'] ) && 'append' === $_POST['import_mode'] ? 'append' : 'replace',
				false,
				! empty( $_POST['with_settings'] )
			);
		}
		set_transient( 'fcr_import_report_' . get_current_user_id(), is_wp_error( $report ) ? array( 'error' => $report->get_error_message() ) : $report, 5 * MINUTE_IN_SECONDS );
		$this->redirect_with_notice( 'fcr-rules', 'imported' );
	}

	/**
	 * Persist the settings form.
	 *
	 * @return void
	 */
	private function save_settings() {
		check_admin_referer( 'fcr_settings' );

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'ipinfo_api';
		if ( ! in_array( $provider, array( 'ipinfo_api', 'ipinfo_local', 'maxmind_local', 'server_header' ), true ) ) {
			$provider = 'ipinfo_api';
		}

		// hreflang default language: a bare language code (es, pt, fil) or nothing.
		$hreflang_language = isset( $_POST['hreflang_default_language'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $_POST['hreflang_default_language'] ) ) ) ) : '';
		if ( ! preg_match( '/^[a-z]{2,3}$/', $hreflang_language ) ) {
			$hreflang_language = '';
		}

		// Server / CDN provider: an invalid variable name is rejected (the previous one is kept).
		$notice     = 'saved';
		$server_var = isset( $_POST['server_country_var'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['server_country_var'] ) ) ) : '';
		if ( '' === $server_var ) {
			$server_var = FCR_Provider_Server_Header::DEFAULT_VAR;
		} elseif ( ! FCR_Provider_Server_Header::is_valid_var( $server_var ) ) {
			$server_var = FCR_Provider_Server_Header::server_var();
			$notice     = 'invalid_server_var';
		}
		$fallback = isset( $_POST['server_header_fallback'] ) ? sanitize_key( wp_unslash( $_POST['server_header_fallback'] ) ) : 'none';
		if ( ! in_array( $fallback, FCR_Provider_Server_Header::FALLBACKS, true ) ) {
			$fallback = 'none';
		}

		// Trusted proxies: keep only valid IPs/CIDRs, one per line.
		$proxies = isset( $_POST['trusted_proxies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['trusted_proxies'] ) ) : '';
		$proxies = implode( "\n", FCR_Geolocation::parse_ip_list( $proxies ) );

		$data = array(
			'enabled'                   => ! empty( $_POST['enabled'] ),
			'provider'                  => $provider,
			'server_country_var'        => $server_var,
			'server_header_fallback'    => $fallback,
			'ipinfo_token'              => isset( $_POST['ipinfo_token'] ) ? sanitize_text_field( wp_unslash( $_POST['ipinfo_token'] ) ) : '',
			'ipinfo_file'               => isset( $_POST['ipinfo_file'] ) ? sanitize_text_field( wp_unslash( $_POST['ipinfo_file'] ) ) : 'country_asn.mmdb',
			'maxmind_license_key'       => isset( $_POST['maxmind_license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['maxmind_license_key'] ) ) : '',
			'maxmind_edition'           => isset( $_POST['maxmind_edition'] ) ? sanitize_text_field( wp_unslash( $_POST['maxmind_edition'] ) ) : 'GeoLite2-Country',
			'auto_update'               => isset( $_POST['auto_update'] ) && in_array( $_POST['auto_update'], FCR_Auto_Update::INTERVALS, true ) ? sanitize_key( $_POST['auto_update'] ) : 'weekly',
			'cache_mode'                => isset( $_POST['cache_mode'] ) && 'client' === $_POST['cache_mode'] ? 'client' : 'server',
			'anti_flicker'              => ! empty( $_POST['anti_flicker'] ),
			'anti_flicker_timeout'      => isset( $_POST['anti_flicker_timeout'] ) ? max( 300, min( 5000, absint( $_POST['anti_flicker_timeout'] ) ) ) : 1500,
			'cache_ttl'                 => isset( $_POST['cache_ttl'] ) ? max( 0, absint( $_POST['cache_ttl'] ) ) : 3600,
			'trust_proxy'               => ! empty( $_POST['trust_proxy'] ),
			'trusted_proxies'           => $proxies,
			'trust_private_proxies'     => ! empty( $_POST['trust_private_proxies'] ),
			'trust_cloudflare'          => ! empty( $_POST['trust_cloudflare'] ),
			'skip_logged_in'            => ! empty( $_POST['skip_logged_in'] ),
			'skip_bots'                 => ! empty( $_POST['skip_bots'] ),
			'redirect_status'           => isset( $_POST['redirect_status'] ) && in_array( absint( $_POST['redirect_status'] ), array( 301, 302, 307 ), true ) ? absint( $_POST['redirect_status'] ) : 302,
			'preserve_query'            => ! empty( $_POST['preserve_query'] ),
			'hreflang'                  => ! empty( $_POST['hreflang'] ),
			'hreflang_default_language' => $hreflang_language,
			'stats_enabled'             => ! empty( $_POST['stats_enabled'] ),
			'test_mode'                 => ! empty( $_POST['test_mode'] ),
		);

		$previous_provider = FCR_Settings::get( 'provider', 'ipinfo_api' );
		FCR_Settings::update( $data );
		if ( $previous_provider !== $provider ) {
			FCR_Geolocation::bump_cache_generation(); // Cached answers came from the old source.
		}
		FCR_Auto_Update::schedule(); // Interval, source or credentials may have changed.
		$this->redirect_with_notice( 'fcr-settings', $notice );
	}

	/**
	 * Persist a rule from the form.
	 *
	 * @return void
	 */
	private function save_rule() {
		check_admin_referer( 'fcr_rule' );

		$id     = isset( $_POST['rule_id'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_id'] ) ) : '';
		$codes  = isset( $_POST['fcr_codes'] ) ? (array) wp_unslash( $_POST['fcr_codes'] ) : array();
		$pages  = isset( $_POST['fcr_page'] ) ? (array) wp_unslash( $_POST['fcr_page'] ) : array();
		$urls   = isset( $_POST['fcr_url'] ) ? (array) wp_unslash( $_POST['fcr_url'] ) : array();
		$langs  = isset( $_POST['fcr_hreflang'] ) ? (array) wp_unslash( $_POST['fcr_hreflang'] ) : array();

		$countries = array();
		foreach ( $codes as $index => $raw_codes ) {
			$dest = $this->resolve_destination(
				isset( $urls[ $index ] ) ? $urls[ $index ] : '',
				isset( $pages[ $index ] ) ? $pages[ $index ] : 0
			);
			// Keep every token (even invalid ones) so validation can report them.
			$list = preg_split( '/[\s,;]+/', strtoupper( sanitize_text_field( $raw_codes ) ), -1, PREG_SPLIT_NO_EMPTY );
			if ( ! $list && '' === $dest ) {
				continue; // Empty row.
			}
			$countries[] = array(
				'codes'       => array_values( array_unique( $list ) ),
				'destination' => $dest,
				'hreflang'    => FCR_Hreflang::normalize_tag( sanitize_text_field( isset( $langs[ $index ] ) ? $langs[ $index ] : '' ) ),
			);
		}

		$by_path = isset( $_POST['source_type'] ) && 'path' === $_POST['source_type'];
		$rule    = array(
			'id'                  => $id,
			'enabled'             => ! empty( $_POST['enabled'] ),
			'name'                => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'source_type'         => $by_path ? 'path' : 'id',
			'source_id'           => ! $by_path && isset( $_POST['source_id'] ) ? absint( $_POST['source_id'] ) : 0,
			// Raw-ish on purpose: sanitize_text_field() would remove %xx octets from patterns.
			'source_path'         => $by_path && isset( $_POST['source_path'] ) ? trim( preg_replace( '/[\x00-\x1F\x7F]/', '', wp_strip_all_tags( wp_unslash( $_POST['source_path'] ) ) ) ) : '',
			'default_destination' => $this->resolve_destination(
				isset( $_POST['default_url'] ) ? wp_unslash( $_POST['default_url'] ) : '',
				isset( $_POST['default_page'] ) ? $_POST['default_page'] : 0
			),
			'countries'           => $countries,
			// Market lock (#26). Path rules cannot use it: validate() warns and normalize_lock() strips it.
			'market_lock'         => ! empty( $_POST['market_lock'] ),
			'lock_unknown'        => isset( $_POST['lock_unknown'] ) && 'allow' === $_POST['lock_unknown'] ? 'allow' : 'source',
		);

		$result = FCR_Rules::validate( $rule, FCR_Rules::all(), array( __CLASS__, 'page_label' ) );
		$rule   = FCR_Rules::normalize_lock( $rule );
		$user   = get_current_user_id();

		if ( $result['errors'] ) {
			// Post/Redirect/Get: keep the submitted values and errors for the re-rendered form.
			set_transient(
				'fcr_rule_form_' . $user,
				array(
					'rule'   => $rule,
					'errors' => $result['errors'],
				),
				5 * MINUTE_IN_SECONDS
			);
			$args = array( 'fcr_notice' => 'invalid' );
			if ( '' !== $id ) {
				$args['edit'] = $id;
			}
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=fcr-rules' ) ) );
			exit;
		}

		FCR_Rules::save( $rule );
		if ( $result['warnings'] ) {
			set_transient( 'fcr_rule_warnings_' . $user, $result['warnings'], 5 * MINUTE_IN_SECONDS );
		}
		$this->redirect_with_notice( 'fcr-rules', 'saved' );
	}

	/**
	 * Label for a page in validation messages: "Title (#id)".
	 *
	 * @param int $page_id Page id.
	 * @return string
	 */
	public static function page_label( $page_id ) {
		$title = get_the_title( (int) $page_id );
		return '' !== $title ? sprintf( '%s (#%d)', $title, (int) $page_id ) : '#' . (int) $page_id;
	}

	/**
	 * Resolve a destination from a URL field (wins when set) or a page id field.
	 *
	 * @param string $url_raw  Raw URL input.
	 * @param mixed  $page_raw Raw page id input.
	 * @return string Absolute URL, page id as string, or empty string.
	 */
	private function resolve_destination( $url_raw, $page_raw ) {
		$url = trim( (string) $url_raw );
		if ( '' !== $url ) {
			$clean = esc_url_raw( $url );
			return $clean ? $clean : '';
		}
		$page = (int) $page_raw;
		return $page > 0 ? (string) $page : '';
	}

	/**
	 * Delete a rule.
	 *
	 * @return void
	 */
	private function delete_rule() {
		check_admin_referer( 'fcr_delete_rule' );
		$id = isset( $_POST['rule_id'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_id'] ) ) : '';
		if ( $id ) {
			FCR_Rules::delete( $id );
		}
		$this->redirect_with_notice( 'fcr-rules', 'deleted' );
	}

	/**
	 * Redirect back to an admin page with a notice flag.
	 *
	 * @param string $page   Menu slug.
	 * @param string $notice Notice key.
	 * @return void
	 */
	private function redirect_with_notice( $page, $notice ) {
		wp_safe_redirect( add_query_arg( array( 'fcr_notice' => $notice ), admin_url( 'admin.php?page=' . $page ) ) );
		exit;
	}

	/**
	 * AJAX: download and install the local MMDB database.
	 *
	 * @return void
	 */
	public function ajax_update() {
		$this->verify_ajax();
		$this->refuse_while_updating();

		// Locked so a double click, a second tab or the automatic update do not run in parallel.
		$result = FCR_Local_Db::update_with_lock();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 'fcr_locked' === $result->get_error_code() ? 409 : null );
		}
		$message = __( 'Base local actualizada.', 'f-country-redirect' );
		if ( ! empty( $result['insecure'] ) ) {
			$message .= ' ' . __( '(descargada sin verificar SSL)', 'f-country-redirect' );
		}
		wp_send_json_success(
			array(
				'message'  => $message,
				'insecure' => ! empty( $result['insecure'] ),
			)
		);
	}

	/**
	 * AJAX: clear the local database.
	 *
	 * @return void
	 */
	public function ajax_clear() {
		$this->verify_ajax();
		$this->refuse_while_updating();
		FCR_Local_Db::delete();
		wp_send_json_success( array( 'message' => __( 'Base local eliminada.', 'f-country-redirect' ) ) );
	}

	/**
	 * AJAX: search pages by title (or ID) for the page selector of the rules screen.
	 *
	 * GET/POST params: nonce, q (text or numeric ID), post_type (default 'page': a public
	 * post type, or 'any' for every public type the user can edit), context ('source'
	 * default, or 'destination': only published pages, since visitors cannot see the
	 * others). Requires each type's edit capability (edit_pages for pages). Returns up to
	 * SEARCH_LIMIT items: id, title, type, type_label, status, status_label, permalink.
	 *
	 * @return void
	 */
	public function ajax_search_pages() {
		check_ajax_referer( self::SEARCH_NONCE, 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
		$context  = isset( $_REQUEST['context'] ) ? sanitize_key( wp_unslash( $_REQUEST['context'] ) ) : 'source';
		$statuses = 'destination' === $context ? array( 'publish' ) : self::SEARCH_STATUSES;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
		$post_type = isset( $_REQUEST['post_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['post_type'] ) ) : 'page';
		$allowed   = 'destination' === $context ? self::DESTINATION_POST_TYPES : array_keys( self::search_post_types() );
		if ( 'any' === $post_type && 'destination' !== $context ) {
			$types = $allowed;
		} elseif ( in_array( $post_type, $allowed, true ) && get_post_type_object( $post_type ) ) {
			$types = array( $post_type );
		} else {
			wp_send_json_error( array( 'message' => __( 'Tipo de contenido no válido.', 'f-country-redirect' ) ), 400 );
		}
		// Only the types this user can edit.
		$types = array_values(
			array_filter(
				$types,
				static function ( $name ) {
					return current_user_can( get_post_type_object( $name )->cap->edit_posts );
				}
			)
		);
		if ( ! $types ) {
			wp_send_json_error( array( 'message' => __( 'Permiso denegado.', 'f-country-redirect' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
		$search = isset( $_REQUEST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_REQUEST['q'] ) ) ) : '';
		$found  = array();

		// A numeric query also matches the ID (listed first).
		$search_id = ltrim( $search, '#' );
		if ( '' !== $search_id && ctype_digit( $search_id ) ) {
			$post = get_post( (int) $search_id );
			if ( $post && in_array( $post->post_type, $types, true ) && in_array( $post->post_status, $statuses, true ) ) {
				$found[ $post->ID ] = $post;
			}
		}

		$args = array(
			'post_type'              => $types,
			'post_status'            => $statuses,
			'posts_per_page'         => self::SEARCH_LIMIT,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'orderby'                => 'title',
			'order'                  => 'ASC',
		);
		if ( '' !== $search ) {
			$args['s']              = $search;
			$args['search_columns'] = array( 'post_title' ); // WP 6.2+; older versions also search the content.
		} else {
			$args['orderby'] = 'modified'; // No text yet: most recently edited first.
			$args['order']   = 'DESC';
		}
		$query = new WP_Query( $args );
		foreach ( $query->posts as $post ) {
			$found[ $post->ID ] = $post;
		}

		$items = array();
		foreach ( array_slice( $found, 0, self::SEARCH_LIMIT, true ) as $post ) {
			$status  = get_post_status_object( $post->post_status );
			$ptype   = get_post_type_object( $post->post_type );
			$items[] = array(
				'id'           => (int) $post->ID,
				'title'        => self::plain_title( $post ),
				'type'         => $post->post_type,
				'type_label'   => $ptype ? $ptype->labels->singular_name : $post->post_type,
				'status'       => $post->post_status,
				'status_label' => $status ? $status->label : $post->post_status,
				'permalink'    => (string) get_permalink( $post ),
			);
		}
		wp_send_json_success( $items );
	}

	/**
	 * Public post types a rule source can be (attachments excluded): name => label.
	 *
	 * @return string[]
	 */
	public static function search_post_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $object ) {
			if ( 'attachment' !== $name ) {
				$types[ $name ] = $object->labels->singular_name;
			}
		}
		return $types;
	}

	/**
	 * Post title as plain text (entities decoded, tags removed) for the selector.
	 *
	 * @param WP_Post|int $post Post.
	 * @return string
	 */
	private static function plain_title( $post ) {
		$title = trim( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ) );
		return '' !== $title ? $title : __( '(sin título)', 'f-country-redirect' );
	}

	/**
	 * Render the searchable page selector (combobox): a text input to search by title or
	 * ID, a hidden input with the page ID under the original field name and the
	 * currently selected page's label rendered server-side. admin.js drives it.
	 *
	 * @param string $name     Field name for the page ID (e.g. 'source_id', 'fcr_page[]').
	 * @param int    $selected Selected page ID (0 for none).
	 * @param string $input_id Optional id for the visible input (for a <label for>).
	 * @param string $context  'source' (any status, any public post type) or 'destination'
	 *                         (published pages only).
	 * @return void
	 */
	public static function page_picker( $name, $selected = 0, $input_id = '', $context = 'source' ) {
		$post_type = 'destination' === $context ? 'page' : 'any';
		$selected = (int) $selected;
		$label    = '';
		if ( $selected > 0 ) {
			$post  = get_post( $selected );
			$label = $post ? sprintf( '%s (#%d)', self::plain_title( $post ), $selected ) : sprintf( '#%d', $selected );
		}
		?>
		<span class="fcr-page-picker" data-post-type="<?php echo esc_attr( $post_type ); ?>" data-context="<?php echo 'destination' === $context ? 'destination' : 'source'; ?>">
			<input type="hidden" class="fcr-page-id" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $selected > 0 ? $selected : '' ); ?>" />
			<input type="text" class="fcr-page-search"<?php echo '' !== $input_id ? ' id="' . esc_attr( $input_id ) . '"' : ' aria-label="' . esc_attr__( 'Página del sitio', 'f-country-redirect' ) . '"'; ?> value="<?php echo esc_attr( $label ); ?>" data-label="<?php echo esc_attr( $label ); ?>" placeholder="<?php echo esc_attr( 'any' === $post_type ? __( 'Buscá por título o ID (páginas, entradas…)', 'f-country-redirect' ) : __( 'Buscá una página por título o ID…', 'f-country-redirect' ) ); ?>" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" />
			<?php // Mouse shortcut only: from the keyboard, emptying the field removes the selection. ?>
			<button type="button" class="fcr-page-clear" tabindex="-1" aria-label="<?php esc_attr_e( 'Quitar la página elegida', 'f-country-redirect' ); ?>"<?php echo $selected > 0 ? '' : ' hidden'; ?>>&times;</button>
			<ul class="fcr-page-results" role="listbox" hidden></ul>
			<span class="screen-reader-text fcr-page-status" aria-live="polite"></span>
		</span>
		<?php
	}

	/**
	 * Stop with an error while a database download holds the lock.
	 *
	 * @return void
	 */
	private function refuse_while_updating() {
		if ( FCR_Local_Db::is_locked() ) {
			wp_send_json_error( array( 'message' => __( 'Ya hay una actualización en curso. Esperá a que termine.', 'f-country-redirect' ) ), 409 );
		}
	}

	/**
	 * Shared AJAX guard.
	 *
	 * @return void
	 */
	private function verify_ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permiso denegado.', 'f-country-redirect' ) ), 403 );
		}
		check_ajax_referer( 'fcr_db', 'nonce' );
	}

	/**
	 * Render the rules page.
	 *
	 * @return void
	 */
	public function render_rules() {
		require FCR_PATH . 'admin/views/rules-page.php';
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_settings() {
		require FCR_PATH . 'admin/views/settings-page.php';
	}

	/**
	 * Render the diagnostics page.
	 *
	 * @return void
	 */
	public function render_diagnostics() {
		require FCR_PATH . 'admin/views/diagnostics-page.php';
	}

	/**
	 * Render the database page.
	 *
	 * @return void
	 */
	public function render_database() {
		FCR_Local_Db::protect(); // Restore the web-access protection files if they were removed.
		require FCR_PATH . 'admin/views/database-page.php';
	}

	/**
	 * Warn about the last ipinfo API error, only on the plugin's own screens.
	 *
	 * @return void
	 */
	public function provider_error_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'fcr-' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$text = self::provider_error_text();
		if ( '' !== $text ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $text ) . '</p></div>';
		}
		foreach ( FCR_Auto_Update::warnings() as $warning ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $warning ) . '</p></div>';
		}
		if ( 301 === FCR_Frontend::redirect_status() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( self::permanent_redirect_warning() ) . ' '
				. '<a href="' . esc_url( admin_url( 'admin.php?page=fcr-settings' ) ) . '">' . esc_html__( 'Recomendamos usar 302 en Ajustes.', 'f-country-redirect' ) . '</a></p></div>';
		}
	}

	/**
	 * Why a 301 is a bad fit for redirects that depend on the visitor's country.
	 *
	 * @return string
	 */
	public static function permanent_redirect_warning() {
		return __( 'La redirección por país usa 301 (permanente): los navegadores y CDNs pueden cachear un 301 y aplicarlo a visitantes de otros países, y los buscadores entienden que la página origen dejó de existir.', 'f-country-redirect' );
	}

	/**
	 * Human readable summary of the last ipinfo API error (empty when there is none
	 * or the API is not the active source).
	 *
	 * @return string
	 */
	public static function provider_error_text() {
		if ( 'ipinfo_api' !== FCR_Geolocation::ip_provider_key() ) {
			return '';
		}
		$error = FCR_Provider_Ipinfo_Api::stored_error();
		if ( ! $error ) {
			return '';
		}

		$code = is_numeric( $error['code'] ) ? 'HTTP ' . (int) $error['code'] : (string) $error['code'];
		$text = sprintf(
			/* translators: 1: date and time, 2: HTTP status or error code. */
			__( 'La API de ipinfo falló por última vez el %1$s (%2$s). Mientras falle, no se redirige por país.', 'f-country-redirect' ),
			wp_date( get_option( 'date_format' ) . ' H:i', (int) $error['time'] ),
			$code
		);
		$status = (int) $error['code'];
		if ( 401 === $status || 403 === $status ) {
			$text .= ' ' . __( 'Revisá el token de ipinfo.io en Ajustes.', 'f-country-redirect' );
		} elseif ( 429 === $status ) {
			$text .= ' ' . __( 'Se agotó la cuota de la API: esperá a que se renueve, ampliá tu plan o usá una base local.', 'f-country-redirect' );
		}
		if ( FCR_Provider_Ipinfo_Api::breaker_open() ) {
			$text .= ' ' . __( 'Las consultas están pausadas unos minutos por errores repetidos.', 'f-country-redirect' );
		}
		return $text;
	}

	/**
	 * Print a notice based on the fcr_notice query flag.
	 *
	 * @return void
	 */
	public static function maybe_notice() {
		if ( empty( $_GET['fcr_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$notice = sanitize_key( wp_unslash( $_GET['fcr_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map    = array(
			'saved'       => __( 'Cambios guardados.', 'f-country-redirect' ),
			'deleted'     => __( 'Regla eliminada.', 'f-country-redirect' ),
			'stats_reset' => __( 'Estadísticas reiniciadas.', 'f-country-redirect' ),
		);
		if ( isset( $map[ $notice ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $notice ] ) . '</p></div>';
		} elseif ( 'invalid_server_var' === $notice ) {
			$text = sprintf(
				/* translators: %s: server variable name kept. */
				__( 'Los demás cambios se guardaron, pero la variable del servidor no es válida: usá solo mayúsculas, números y guion bajo (por ejemplo MM_COUNTRY_CODE o HTTP_X_COUNTRY_CODE). Se mantuvo %s.', 'f-country-redirect' ),
				FCR_Provider_Server_Header::server_var()
			);
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
	}
}
