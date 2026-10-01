<?php
/**
 * File-based local IP->country database (MMDB on disk, no MySQL import).
 *
 * Downloads and stores a single .mmdb file, then resolves lookups by reading the
 * file directly through FCR_Mmdb_Reader. Sources: ipinfo.io and MaxMind GeoLite2.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages the downloaded MMDB file and country lookups against it.
 */
class FCR_Local_Db {

	/** Filename used up to 1.1.2 (guessable, migrated to a random name). */
	const LEGACY_FILENAME = 'db.mmdb';

	/** Option holding the random database filename. */
	const FILENAME_OPTION = 'fcr_db_filename';

	/** Well-known IP that every country database must resolve (validation). */
	const SANITY_IP = '8.8.8.8';

	/** Transient that marks a database download in progress (10 minutes max). */
	const LOCK = 'fcr_db_updating';

	/** @var FCR_Mmdb_Reader|null Cached reader for the current request. */
	private static $reader = null;

	/** @var bool Whether opening the reader already failed this request. */
	private static $failed = false;

	/** @var bool Whether the last download had to skip SSL verification. */
	private static $insecure_download = false;

	/**
	 * Data directory: FCR_DATA_DIR when defined, otherwise inside uploads.
	 *
	 * @return string
	 */
	public static function data_dir() {
		if ( defined( 'FCR_DATA_DIR' ) && '' !== (string) FCR_DATA_DIR ) {
			$dir = untrailingslashit( (string) FCR_DATA_DIR );
		} else {
			$uploads = wp_upload_dir();
			$dir     = trailingslashit( $uploads['basedir'] ) . 'f-country-redirect';
		}
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
			self::protect( $dir );
		}
		return trailingslashit( $dir );
	}

	/**
	 * Write the files that block web access to the data directory when missing.
	 *
	 * Called on directory creation, on update() and on the admin database screen,
	 * never on front-end lookups.
	 *
	 * @param string|null $dir Directory; defaults to data_dir().
	 * @return void
	 */
	public static function protect( $dir = null ) {
		$dir = trailingslashit( null === $dir ? self::data_dir() : $dir );
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$files = array(
			'.htaccess' => "# F Country Redirect: deny web access to the local database.\n"
				. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n",
			'index.php' => "<?php // Silence is golden.\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . $name ) ) {
				@file_put_contents( $dir . $name, $content ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	/**
	 * Non-guessable database filename (db-<random>.mmdb), stored in an option.
	 *
	 * Migrates the legacy db.mmdb by renaming it the first time.
	 *
	 * @return string
	 */
	public static function db_filename() {
		$name = get_option( self::FILENAME_OPTION, '' );
		if ( is_string( $name ) && preg_match( '/^db-[A-Za-z0-9]{12}\.mmdb$/', $name ) ) {
			return $name;
		}

		$dir = self::data_dir();
		self::protect( $dir ); // One-time on upgrade: existing directories had no protection files.

		$name   = 'db-' . wp_generate_password( 12, false ) . '.mmdb';
		$legacy = $dir . self::LEGACY_FILENAME;
		if ( is_file( $legacy ) ) {
			// Only the request that moves the file stores the name, so a concurrent
			// migration cannot leave the option pointing to a missing file.
			if ( ! @rename( $legacy, $dir . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return self::LEGACY_FILENAME;
			}
		}
		update_option( self::FILENAME_OPTION, $name, true );
		return $name;
	}

	/**
	 * Absolute path to the active database file.
	 *
	 * @return string
	 */
	public static function db_path() {
		return self::data_dir() . self::db_filename();
	}

	/**
	 * Path for a temporary working file, sharing the random prefix of the database.
	 *
	 * @param string $suffix File suffix (e.g. 'download.tmp').
	 * @return string
	 */
	private static function work_path( $suffix ) {
		return self::data_dir() . substr( self::db_filename(), 0, -5 ) . '-' . $suffix;
	}

	/**
	 * Whether a local database file is present.
	 *
	 * @return bool
	 */
	public static function available() {
		return is_file( self::db_path() );
	}

	/**
	 * Active local source implied by the selected provider (or the fallback of the
	 * server / CDN provider).
	 *
	 * @return string|null 'ipinfo' | 'maxmind' | null (no local database).
	 */
	public static function active_source() {
		switch ( FCR_Geolocation::ip_provider_key() ) {
			case 'ipinfo_local':
				return 'ipinfo';
			case 'maxmind_local':
				return 'maxmind';
			default:
				return null;
		}
	}

	/**
	 * Get (and cache) the reader for the stored file.
	 *
	 * @return FCR_Mmdb_Reader|null
	 */
	public static function reader() {
		if ( self::$failed ) {
			return null;
		}
		if ( null !== self::$reader ) {
			return self::$reader;
		}
		if ( ! self::available() ) {
			self::$failed = true;
			return null;
		}
		try {
			require_once FCR_PATH . 'includes/class-fcr-mmdb-reader.php';
			self::$reader = new FCR_Mmdb_Reader( self::db_path() );
		} catch ( Exception $e ) {
			self::$failed = true;
			return null;
		}
		return self::$reader;
	}

	/**
	 * Close the cached reader (releasing its file handle) and clear the failure flag.
	 *
	 * @return void
	 */
	private static function reset_reader() {
		if ( null !== self::$reader ) {
			self::$reader->close();
		}
		self::$reader = null;
		self::$failed = false;
	}

	/**
	 * Resolve an IP to an ISO country code using the local file.
	 *
	 * @param string $ip IP address.
	 * @return string|null
	 */
	public static function lookup( $ip ) {
		$reader = self::reader();
		if ( ! $reader ) {
			return null;
		}
		$record = $reader->lookup( $ip );
		return self::extract_country( $record );
	}

	/**
	 * Extract an ISO 3166-1 alpha-2 code from an MMDB record.
	 *
	 * Handles ipinfo (flat: country / country_code) and MaxMind (nested:
	 * country.iso_code) layouts.
	 *
	 * @param mixed $record Decoded record.
	 * @return string|null
	 */
	private static function extract_country( $record ) {
		if ( ! is_array( $record ) ) {
			return null;
		}

		$candidates = array();
		if ( isset( $record['country_code'] ) && is_string( $record['country_code'] ) ) {
			$candidates[] = $record['country_code']; // ipinfo Lite.
		}
		if ( isset( $record['country'] ) && is_string( $record['country'] ) ) {
			$candidates[] = $record['country']; // ipinfo country.
		}
		if ( isset( $record['country']['iso_code'] ) ) {
			$candidates[] = $record['country']['iso_code']; // MaxMind.
		}
		if ( isset( $record['registered_country']['iso_code'] ) ) {
			$candidates[] = $record['registered_country']['iso_code'];
		}

		foreach ( $candidates as $code ) {
			$code = strtoupper( trim( (string) $code ) );
			if ( preg_match( '/^[A-Z]{2}$/', $code ) ) {
				return $code;
			}
		}
		return null;
	}

	/**
	 * Info about the stored database for the admin screen.
	 *
	 * @return array { present, size, build_epoch, type, source }
	 */
	public static function info() {
		$info = array(
			'present'     => false,
			'size'        => 0,
			'build_epoch' => 0,
			'type'        => '',
			'source'      => get_option( 'fcr_db_source', '' ),
		);
		if ( ! self::available() ) {
			return $info;
		}
		$info['present'] = true;
		$info['size']    = (int) filesize( self::db_path() );
		$reader          = self::reader();
		if ( $reader ) {
			$info['build_epoch'] = $reader->build_epoch();
			$info['type']        = $reader->database_type();
		}
		return $info;
	}

	/**
	 * Token / credential configured for a source.
	 *
	 * @param string $source Source key.
	 * @return string
	 */
	public static function source_token( $source ) {
		return 'maxmind' === $source
			? (string) FCR_Settings::get( 'maxmind_license_key' )
			: (string) FCR_Settings::get( 'ipinfo_token' );
	}

	/**
	 * Build the download URL for a source.
	 *
	 * @param string $source Source key.
	 * @return string
	 */
	public static function download_url( $source ) {
		if ( 'maxmind' === $source ) {
			$edition = FCR_Settings::get( 'maxmind_edition', 'GeoLite2-Country' );
			return add_query_arg(
				array(
					'edition_id'  => rawurlencode( $edition ),
					'license_key' => rawurlencode( self::source_token( 'maxmind' ) ),
					'suffix'      => 'tar.gz',
				),
				'https://download.maxmind.com/app/geoip_download'
			);
		}

		$file = self::ipinfo_file();
		return add_query_arg(
			array( 'token' => rawurlencode( self::source_token( 'ipinfo' ) ) ),
			'https://ipinfo.io/data/free/' . $file
		);
	}

	/**
	 * Configured ipinfo filename, coerced to an MMDB file.
	 *
	 * The local DB only supports MMDB; any legacy CSV value falls back to the
	 * current free file (country_asn.mmdb).
	 *
	 * @return string
	 */
	public static function ipinfo_file() {
		$file = ltrim( (string) FCR_Settings::get( 'ipinfo_file', 'country_asn.mmdb' ), '/' );
		if ( '.mmdb' !== strtolower( substr( $file, -5 ) ) ) {
			$file = 'country_asn.mmdb';
		}
		return $file;
	}

	/**
	 * Download the active source and install it as the local database.
	 *
	 * @return array|WP_Error info() plus 'insecure' (bool) on success.
	 */
	public static function update() {
		$source = self::active_source();
		if ( ! $source ) {
			return new WP_Error( 'fcr_no_source', __( 'La fuente seleccionada no usa base local. Elegí ipinfo o MaxMind (base local) en Ajustes.', 'f-country-redirect' ) );
		}
		$token = self::source_token( $source );
		if ( '' === trim( $token ) ) {
			return new WP_Error( 'fcr_no_token', __( 'Configurá el token / license key de la fuente seleccionada.', 'f-country-redirect' ) );
		}

		// Heal a legacy CSV value so the settings field reflects the MMDB file actually used.
		if ( 'ipinfo' === $source ) {
			$effective = self::ipinfo_file();
			if ( $effective !== FCR_Settings::get( 'ipinfo_file' ) ) {
				FCR_Settings::update( array( 'ipinfo_file' => $effective ) );
			}
		}

		self::protect();
		$tmp = self::work_path( 'download.tmp' );
		self::safe_unlink( $tmp );

		// ipinfo also accepts the token via Authorization header (the query token can be
		// dropped on the CDN redirect); MaxMind authenticates via the license_key query arg.
		$bearer   = ( 'ipinfo' === $source ) ? $token : '';
		$download = self::http_download( self::download_url( $source ), $tmp, $bearer );
		if ( is_wp_error( $download ) ) {
			return $download;
		}

		$staged = self::db_path() . '.new';
		self::safe_unlink( $staged );
		$prepared = ( 'maxmind' === $source )
			? self::extract_maxmind( $tmp, $staged )
			: self::extract_ipinfo( $tmp, $staged, self::download_url( $source ) );
		self::safe_unlink( $tmp );

		if ( is_wp_error( $prepared ) ) {
			self::safe_unlink( $staged );
			return $prepared;
		}

		$valid = self::validate_mmdb( $staged );
		if ( is_wp_error( $valid ) ) {
			self::safe_unlink( $staged );
			return $valid;
		}

		// Atomically replace the previous file. Readers keep the file open while a
		// request runs: close ours, and on Windows (which cannot replace an open file)
		// retry briefly while other requests finish.
		self::reset_reader();
		$installed = false;
		for ( $attempt = 0; $attempt < 10 && ! $installed; $attempt++ ) {
			if ( $attempt > 0 ) {
				usleep( 200000 );
			}
			$installed = @rename( $staged, self::db_path() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( ! $installed ) {
			self::safe_unlink( $staged );
			return new WP_Error( 'fcr_install', __( 'No se pudo instalar la base descargada.', 'f-country-redirect' ) );
		}

		update_option( 'fcr_db_source', $source );
		update_option( 'fcr_last_import', time() );
		FCR_Geolocation::bump_cache_generation(); // Answers from the previous file are stale.
		FCR_Auto_Update::schedule();              // Next automatic run: one interval from now.

		$info             = self::info();
		$info['insecure'] = self::$insecure_download; // Downloaded without SSL verification.
		return $info;
	}

	/**
	 * update() under the shared lock, so the admin button and the automatic update
	 * (WP-Cron) never run two downloads at once. The lock is always released.
	 *
	 * @return array|WP_Error update() result, or WP_Error 'fcr_locked' while another
	 *                        update holds the lock.
	 */
	public static function update_with_lock() {
		if ( self::is_locked() ) {
			return new WP_Error( 'fcr_locked', __( 'Ya hay una actualización en curso. Esperá a que termine.', 'f-country-redirect' ) );
		}
		set_transient( self::LOCK, time(), 10 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		wp_raise_memory_limit( 'admin' );

		try {
			return self::update();
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Whether a database update holds the lock.
	 *
	 * @return bool
	 */
	public static function is_locked() {
		return false !== get_transient( self::LOCK );
	}

	/**
	 * Whether a download may be retried without SSL verification.
	 *
	 * Only on 'local' environments or when FCR_ALLOW_INSECURE_DOWNLOAD is defined as true.
	 *
	 * @return bool
	 */
	private static function allow_insecure_download() {
		if ( 'local' === wp_get_environment_type() ) {
			return true;
		}
		return defined( 'FCR_ALLOW_INSECURE_DOWNLOAD' ) && FCR_ALLOW_INSECURE_DOWNLOAD;
	}

	/**
	 * Download a URL to a file (streamed), with optional Bearer auth. Retries without
	 * SSL verification only when allow_insecure_download() permits it.
	 * Reports the HTTP status and a text snippet on failure.
	 *
	 * @param string $url    Source URL.
	 * @param string $dest   Destination path.
	 * @param string $bearer Optional bearer token.
	 * @return true|WP_Error
	 */
	private static function http_download( $url, $dest, $bearer = '' ) {
		$args = array(
			'timeout'     => 300,
			'redirection' => 5,
			'stream'      => true,
			'filename'    => $dest,
			'sslverify'   => true,
			'headers'     => array(),
		);
		if ( '' !== $bearer ) {
			$args['headers']['Authorization'] = 'Bearer ' . $bearer;
		}

		self::$insecure_download = false;
		$res                     = wp_remote_get( $url, $args );

		if ( is_wp_error( $res ) ) {
			$msg = $res->get_error_message();
			if ( false !== stripos( $msg, 'SSL' ) || false !== stripos( $msg, 'certificate' ) ) {
				self::safe_unlink( $dest );
				if ( ! self::allow_insecure_download() ) {
					return new WP_Error(
						'fcr_ssl',
						/* translators: %s: SSL error message. */
						sprintf( __( 'No se pudo verificar el certificado SSL del servidor de descarga: %s. Actualizá el CA bundle del servidor (o configurá curl.cainfo / openssl.cafile en php.ini). Si no podés, definí FCR_ALLOW_INSECURE_DOWNLOAD en wp-config.php bajo tu responsabilidad.', 'f-country-redirect' ), $msg )
					);
				}
				// Local XAMPP without a CA bundle, or explicit opt-in.
				$args['sslverify']       = false;
				$res                     = wp_remote_get( $url, $args );
				self::$insecure_download = ! is_wp_error( $res );
			}
		}

		if ( is_wp_error( $res ) ) {
			self::safe_unlink( $dest );
			/* translators: %s: connection error. */
			return new WP_Error( 'fcr_conn', sprintf( __( 'Error de conexión al descargar: %s', 'f-country-redirect' ), $res->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			$snippet = self::file_head_text( $dest );
			self::safe_unlink( $dest );
			/* translators: 1: HTTP status code, 2: server message snippet. */
			return new WP_Error( 'fcr_http', trim( sprintf( __( 'La descarga devolvió HTTP %1$d. %2$s', 'f-country-redirect' ), $code, $snippet ) ) );
		}

		if ( ! is_file( $dest ) || filesize( $dest ) < 256 ) {
			$snippet = self::file_head_text( $dest );
			self::safe_unlink( $dest );
			/* translators: %s: server message snippet. */
			return new WP_Error( 'fcr_empty', trim( sprintf( __( 'El archivo descargado está vacío o es demasiado pequeño. %s', 'f-country-redirect' ), $snippet ) ) );
		}

		return true;
	}

	/**
	 * Return a short readable snippet from the head of a file when it looks like text
	 * (e.g. a JSON/HTML error page), or empty when the content is binary.
	 *
	 * @param string $path File path.
	 * @return string
	 */
	private static function file_head_text( $path ) {
		if ( ! is_file( $path ) ) {
			return '';
		}
		$fh = fopen( $path, 'rb' );
		if ( ! $fh ) {
			return '';
		}
		$data = (string) fread( $fh, 300 );
		fclose( $fh );
		if ( '' === $data ) {
			return '';
		}
		$printable = preg_replace( '/[^\x20-\x7E]/', '', $data );
		if ( strlen( $printable ) < ( strlen( $data ) * 0.7 ) ) {
			return ''; // Binary content (likely a real MMDB): nothing useful to show.
		}
		/* translators: %s: text captured from the server response. */
		return sprintf( __( 'Respuesta del servidor: %s', 'f-country-redirect' ), '“' . trim( substr( $printable, 0, 180 ) ) . '”' );
	}

	/**
	 * Prepare an ipinfo download (direct .mmdb or .gz) into the staged path.
	 *
	 * @param string $tmp    Downloaded file.
	 * @param string $staged Destination path.
	 * @param string $url    Source URL (to detect .gz).
	 * @return true|WP_Error
	 */
	private static function extract_ipinfo( $tmp, $staged, $url ) {
		$is_gz = ( false !== stripos( $url, '.gz' ) ) || self::is_gzip( $tmp );
		if ( $is_gz ) {
			return self::gunzip_to( $tmp, $staged );
		}
		if ( ! @copy( $tmp, $staged ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return new WP_Error( 'fcr_copy', __( 'No se pudo guardar el archivo descargado.', 'f-country-redirect' ) );
		}
		return true;
	}

	/**
	 * Extract the .mmdb from a MaxMind tar.gz into the staged path.
	 *
	 * @param string $tmp    Downloaded tar.gz.
	 * @param string $staged Destination path.
	 * @return true|WP_Error
	 */
	private static function extract_maxmind( $tmp, $staged ) {
		if ( ! class_exists( 'PharData' ) ) {
			return new WP_Error( 'fcr_no_phar', __( 'La extensión Phar de PHP es necesaria para extraer la base de MaxMind (.tar.gz).', 'f-country-redirect' ) );
		}

		$targz = self::work_path( 'maxmind-download.tar.gz' );
		self::safe_unlink( $targz );
		if ( ! @copy( $tmp, $targz ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return new WP_Error( 'fcr_copy', __( 'No se pudo guardar el paquete de MaxMind.', 'f-country-redirect' ) );
		}

		$found = null;
		try {
			$phar = new PharData( $targz );
			foreach ( new RecursiveIteratorIterator( $phar ) as $file ) {
				if ( '.mmdb' === strtolower( substr( $file->getFilename(), -5 ) ) ) {
					$found = $file->getPathname();
					break;
				}
			}
		} catch ( Exception $e ) {
			self::safe_unlink( $targz );
			return new WP_Error( 'fcr_targz', __( 'El paquete de MaxMind no se pudo abrir. Verificá la license key y el edition_id.', 'f-country-redirect' ) );
		}

		if ( ! $found ) {
			self::safe_unlink( $targz );
			return new WP_Error( 'fcr_no_mmdb', __( 'No se encontró un archivo .mmdb dentro del paquete de MaxMind.', 'f-country-redirect' ) );
		}

		$ok = @copy( $found, $staged ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		self::safe_unlink( $targz );
		if ( ! $ok ) {
			return new WP_Error( 'fcr_extract', __( 'No se pudo extraer la base .mmdb de MaxMind.', 'f-country-redirect' ) );
		}
		return true;
	}

	/**
	 * Confirm a staged file is a parseable MMDB.
	 *
	 * @param string $path File path.
	 * @return true|WP_Error
	 */
	private static function validate_mmdb( $path ) {
		try {
			require_once FCR_PATH . 'includes/class-fcr-mmdb-reader.php';
			$reader = new FCR_Mmdb_Reader( $path );
		} catch ( Exception $e ) {
			$snippet = self::file_head_text( $path );
			/* translators: 1: reader error, 2: server message snippet. */
			return new WP_Error( 'fcr_invalid', trim( sprintf( __( 'El archivo descargado no es un MMDB válido (%1$s). %2$s', 'f-country-redirect' ), $e->getMessage(), $snippet ) ) );
		}

		// Sanity lookup: a file that parses but cannot place a well-known IP (corrupt
		// data, or an ASN-only database) would silently never redirect anyone.
		$country = self::extract_country( $reader->lookup( self::SANITY_IP ) );
		$reader->close(); // Release the handle before the file is renamed (Windows).
		unset( $reader );
		if ( null === $country ) {
			return new WP_Error(
				'fcr_invalid',
				/* translators: %s: IP address used for the check. */
				sprintf( __( 'El archivo descargado se puede leer, pero no devuelve un país para %s: no es una base de países válida o está dañada.', 'f-country-redirect' ), self::SANITY_IP )
			);
		}
		return true;
	}

	/**
	 * Stream-decompress a gzip file.
	 *
	 * @param string $gz_path  Source .gz.
	 * @param string $out_path Destination.
	 * @return true|WP_Error
	 */
	private static function gunzip_to( $gz_path, $out_path ) {
		if ( ! function_exists( 'gzopen' ) ) {
			return new WP_Error( 'fcr_no_zlib', __( 'La extensión zlib de PHP no está disponible para descomprimir el archivo.', 'f-country-redirect' ) );
		}
		$in = gzopen( $gz_path, 'rb' );
		if ( ! $in ) {
			return new WP_Error( 'fcr_gz_open', __( 'No se pudo abrir el archivo .gz descargado.', 'f-country-redirect' ) );
		}
		$out = fopen( $out_path, 'wb' );
		if ( ! $out ) {
			gzclose( $in );
			return new WP_Error( 'fcr_out_open', __( 'No se pudo escribir el archivo descomprimido.', 'f-country-redirect' ) );
		}
		while ( ! gzeof( $in ) ) {
			$chunk = gzread( $in, 262144 );
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			fwrite( $out, $chunk );
		}
		gzclose( $in );
		fclose( $out );
		return true;
	}

	/**
	 * Detect a gzip file by magic bytes.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	private static function is_gzip( $path ) {
		$fh = fopen( $path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$magic = fread( $fh, 2 );
		fclose( $fh );
		return "\x1f\x8b" === $magic;
	}

	/**
	 * Delete the local database and reset state.
	 *
	 * @return void
	 */
	public static function delete() {
		self::reset_reader();
		self::safe_unlink( self::db_path() );
		delete_option( 'fcr_db_source' );
		delete_option( 'fcr_last_import' );
		FCR_Geolocation::bump_cache_generation();
	}

	/**
	 * Delete a file if it exists.
	 *
	 * @param string $path File path.
	 * @return void
	 */
	private static function safe_unlink( $path ) {
		if ( $path && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}
}
