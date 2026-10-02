<?php
/**
 * WP-CLI commands: wp fcr rules|db|lookup|resolve.
 *
 * Loaded only when WP_CLI is running.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

/**
 * Command handlers (static, registered with explicit synopses).
 */
class FCR_CLI {

	/**
	 * Register the commands.
	 *
	 * @return void
	 */
	public static function register() {
		$format = array(
			'type'     => 'assoc',
			'name'     => 'format',
			'optional' => true,
			'default'  => 'table',
			'options'  => array( 'table', 'json', 'csv', 'yaml' ),
		);
		WP_CLI::add_command(
			'fcr rules list',
			array( __CLASS__, 'rules_list' ),
			array(
				'shortdesc' => 'Lista las reglas.',
				'synopsis'  => array( $format ),
			)
		);
		WP_CLI::add_command(
			'fcr rules export',
			array( __CLASS__, 'rules_export' ),
			array(
				'shortdesc' => 'Exporta las reglas (y opcionalmente los ajustes, sin credenciales) en JSON.',
				'synopsis'  => array(
					array(
						'type'     => 'assoc',
						'name'     => 'file',
						'optional' => true,
					),
					array(
						'type'     => 'flag',
						'name'     => 'settings',
						'optional' => true,
					),
				),
			)
		);
		WP_CLI::add_command(
			'fcr rules import',
			array( __CLASS__, 'rules_import' ),
			array(
				'shortdesc' => 'Importa reglas desde un JSON exportado.',
				'synopsis'  => array(
					array(
						'type' => 'positional',
						'name' => 'file',
					),
					array(
						'type'     => 'assoc',
						'name'     => 'mode',
						'optional' => true,
						'default'  => 'replace',
						'options'  => array( 'replace', 'append' ),
					),
					array(
						'type'     => 'flag',
						'name'     => 'dry-run',
						'optional' => true,
					),
					array(
						'type'     => 'flag',
						'name'     => 'settings',
						'optional' => true,
					),
				),
			)
		);
		WP_CLI::add_command(
			'fcr db update',
			array( __CLASS__, 'db_update' ),
			array( 'shortdesc' => 'Descarga e instala la base local de la fuente activa.' )
		);
		WP_CLI::add_command(
			'fcr db info',
			array( __CLASS__, 'db_info' ),
			array(
				'shortdesc' => 'Muestra el estado de la base local.',
				'synopsis'  => array( $format ),
			)
		);
		WP_CLI::add_command(
			'fcr lookup',
			array( __CLASS__, 'lookup' ),
			array(
				'shortdesc' => 'Resuelve el país de una IP con la fuente activa (sin caché).',
				'synopsis'  => array(
					array(
						'type' => 'positional',
						'name' => 'ip',
					),
				),
			)
		);
		WP_CLI::add_command(
			'fcr resolve',
			array( __CLASS__, 'resolve' ),
			array(
				'shortdesc' => 'Muestra qué haría la regla de un contenido para un país (y el bloqueo de mercado si es una página destino bloqueada).',
				'synopsis'  => array(
					array(
						'type' => 'positional',
						'name' => 'page_id',
					),
					array(
						'type' => 'positional',
						'name' => 'country',
					),
				),
			)
		);
	}

	/**
	 * Wp fcr rules list [--format=<format>].
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Assoc args.
	 * @return void
	 */
	public static function rules_list( $args, $assoc_args ) {
		$items = array();
		foreach ( FCR_Rules::all() as $rule ) {
			$groups = array();
			foreach ( (array) ( isset( $rule['countries'] ) ? $rule['countries'] : array() ) as $group ) {
				$groups[] = implode( ',', (array) $group['codes'] ) . ' => ' . $group['destination'];
			}
			$items[] = array(
				'id'      => $rule['id'],
				'name'    => isset( $rule['name'] ) ? $rule['name'] : '',
				'enabled' => ! empty( $rule['enabled'] ) ? 'yes' : 'no',
				'source'  => FCR_Rules::source_label( $rule, array( 'FCR_Transfer', 'page_label' ) ),
				'default' => isset( $rule['default_destination'] ) ? (string) $rule['default_destination'] : '',
				'groups'  => implode( '; ', $groups ),
				'lock'    => FCR_Rules::has_market_lock( $rule ) ? 'yes (' . FCR_Rules::lock_unknown( $rule ) . ')' : 'no',
			);
		}
		\WP_CLI\Utils\format_items( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table', $items, array( 'id', 'name', 'enabled', 'source', 'default', 'groups', 'lock' ) );
	}

	/**
	 * Wp fcr rules export [--file=<file>] [--settings].
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Assoc args.
	 * @return void
	 */
	public static function rules_export( $args, $assoc_args ) {
		$json = FCR_Transfer::export_json( ! empty( $assoc_args['settings'] ) );
		if ( empty( $assoc_args['file'] ) ) {
			WP_CLI::line( $json );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $assoc_args['file'], $json ) ) {
			WP_CLI::error( 'No se pudo escribir ' . $assoc_args['file'] );
		}
		WP_CLI::success( sprintf( '%d reglas exportadas a %s.', count( FCR_Rules::all() ), $assoc_args['file'] ) );
	}

	/**
	 * Wp fcr rules import <file> [--mode=<mode>] [--dry-run] [--settings].
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Assoc args.
	 * @return void
	 */
	public static function rules_import( $args, $assoc_args ) {
		$file = isset( $args[0] ) ? $args[0] : '';
		if ( '' === $file || ! is_readable( $file ) ) {
			WP_CLI::error( 'No se puede leer el archivo ' . $file );
		}
		$dry    = ! empty( $assoc_args['dry-run'] );
		$report = FCR_Transfer::import(
			(string) file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			isset( $assoc_args['mode'] ) ? $assoc_args['mode'] : 'replace',
			$dry,
			! empty( $assoc_args['settings'] )
		);
		if ( is_wp_error( $report ) ) {
			WP_CLI::error( $report->get_error_message() );
		}
		foreach ( $report['messages'] as $message ) {
			WP_CLI::log( $message );
		}
		WP_CLI::success(
			sprintf(
				'%s%d reglas importadas (%d desactivadas por referencias sin mapear), %d omitidas%s.',
				$dry ? '[dry-run] ' : '',
				$report['imported'],
				$report['disabled'],
				$report['skipped'],
				$report['settings'] ? ', ajustes importados' : ''
			)
		);
	}

	/**
	 * Wp fcr db update.
	 *
	 * @return void
	 */
	public static function db_update() {
		if ( ! FCR_Local_Db::active_source() ) {
			WP_CLI::error( 'La fuente activa no usa base local.' );
		}
		$result = FCR_Local_Db::update_with_lock();
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( sprintf( 'Base actualizada: %s, compilada el %s.', $result['type'], $result['build_epoch'] ? wp_date( 'Y-m-d', $result['build_epoch'] ) : '?' ) );
	}

	/**
	 * Wp fcr db info [--format=<format>].
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Assoc args.
	 * @return void
	 */
	public static function db_info( $args, $assoc_args ) {
		$info  = FCR_Local_Db::info();
		$next  = wp_next_scheduled( FCR_Auto_Update::HOOK );
		$last  = (int) get_option( 'fcr_last_import', 0 );
		$items = array(
			array(
				'key'   => 'active_source',
				'value' => (string) FCR_Local_Db::active_source(),
			),
			array(
				'key'   => 'present',
				'value' => $info['present'] ? 'yes' : 'no',
			),
			array(
				'key'   => 'type',
				'value' => $info['type'],
			),
			array(
				'key'   => 'size',
				'value' => (string) $info['size'],
			),
			array(
				'key'   => 'build',
				'value' => $info['build_epoch'] ? wp_date( 'Y-m-d', $info['build_epoch'] ) : '',
			),
			array(
				'key'   => 'last_download',
				'value' => $last ? wp_date( 'Y-m-d H:i', $last ) : '',
			),
			array(
				'key'   => 'auto_update',
				'value' => FCR_Auto_Update::interval() . ( $next ? ' (next ' . wp_date( 'Y-m-d H:i', $next ) . ')' : '' ),
			),
		);
		\WP_CLI\Utils\format_items( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table', $items, array( 'key', 'value' ) );
	}

	/**
	 * Wp fcr lookup <ip>.
	 *
	 * @param array $args Positional args.
	 * @return void
	 */
	public static function lookup( $args ) {
		$ip = FCR_Geolocation::normalize_ip( isset( $args[0] ) ? $args[0] : '' );
		if ( ! $ip ) {
			WP_CLI::error( 'IP inválida.' );
		}
		$key = FCR_Geolocation::ip_provider_key();
		if ( ! $key ) {
			WP_CLI::error( 'La fuente activa (servidor / CDN sin respaldo) no resuelve IPs.' );
		}
		$start   = microtime( true );
		$country = FCR_Geolocation::provider( $key )->lookup( $ip );
		WP_CLI::line( sprintf( '%s => %s (%s, %.2f ms, sin caché)', $ip, $country ? $country : 'sin país', $key, ( microtime( true ) - $start ) * 1000 ) );
	}

	/**
	 * Wp fcr resolve <page_id> <country>.
	 *
	 * @param array $args Positional args.
	 * @return void
	 */
	public static function resolve( $args ) {
		$page_id = isset( $args[0] ) ? absint( $args[0] ) : 0;
		$country = isset( $args[1] ) ? strtoupper( trim( (string) $args[1] ) ) : '';
		if ( ! FCR_Countries::is_valid( $country ) ) {
			WP_CLI::error( 'Código de país inválido: ' . $country );
		}
		$rule   = FCR_Rules::find_by_source( $page_id );
		$locked = (bool) FCR_Rules::locking_rules( $page_id );
		if ( ! $rule && ! $locked ) {
			WP_CLI::error( sprintf( 'No hay una regla activa ni un bloqueo de mercado para el contenido #%d.', $page_id ) );
		}
		if ( $rule ) {
			$outcome = FCR_Redirect_Engine::explain( $rule, $country );
			WP_CLI::line( sprintf( '%s / %s => %s%s', FCR_Transfer::page_label( $page_id ), $country, $outcome['action'], $outcome['url'] ? ' ' . $outcome['url'] : '' ) );
			if ( 'redirect' === $outcome['action'] ) {
				return; // The page's own rule runs first: the market lock does not apply.
			}
		}
		if ( $locked ) {
			// Market lock (#26): allow | redirect <url> | unavailable | loop.
			$lock = FCR_Redirect_Engine::explain_lock( $page_id, $country );
			$name = '' !== trim( (string) $lock['rule']['name'] ) ? $lock['rule']['name'] : '#' . $lock['rule']['id'];
			WP_CLI::line( sprintf( '%s / %s => lock %s%s (regla «%s»)', FCR_Transfer::page_label( $page_id ), $country, $lock['action'], $lock['url'] ? ' ' . $lock['url'] : '', $name ) );
		}
	}
}
