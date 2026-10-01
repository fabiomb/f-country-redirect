<?php
/**
 * Database management page view.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

$fcr_source    = FCR_Local_Db::active_source();
$fcr_token     = $fcr_source ? FCR_Local_Db::source_token( $fcr_source ) : '';
$fcr_last      = get_option( 'fcr_last_import', 0 );
$fcr_info      = FCR_Local_Db::info();

$fcr_source_labels = array(
	'ipinfo'  => __( 'ipinfo.io (MMDB)', 'f-country-redirect' ),
	'maxmind' => __( 'MaxMind GeoLite2 (MMDB)', 'f-country-redirect' ),
);
$fcr_can_download = ( $fcr_source && '' !== trim( (string) $fcr_token ) );
?>
<div class="wrap fcr-wrap">
	<h1><?php esc_html_e( 'F Country Redirect · Base de datos', 'f-country-redirect' ); ?></h1>
	<?php FCR_Admin::maybe_notice(); ?>

	<?php if ( ! $fcr_source ) : ?>
		<div class="notice notice-info"><p>
			<?php
			printf(
				/* translators: %s: settings page URL. */
				wp_kses_post( __( 'La fuente actual no usa base local. Para descargar un archivo MMDB, elegí una opción “local” (o una fuente de respaldo local para “País provisto por el servidor / CDN”) en <a href="%s">Ajustes</a>.', 'f-country-redirect' ) ),
				esc_url( admin_url( 'admin.php?page=fcr-settings' ) )
			);
			?>
		</p></div>
	<?php endif; ?>

	<p><?php esc_html_e( 'Descargá el archivo MMDB de la fuente elegida. Se guarda en disco y se consulta directamente (no se importa a la base de datos de WordPress).', 'f-country-redirect' ); ?></p>

	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Fuente activa', 'f-country-redirect' ); ?></th>
			<td><strong><?php echo esc_html( $fcr_source ? $fcr_source_labels[ $fcr_source ] : __( 'Ninguna (la fuente elegida no usa base local)', 'f-country-redirect' ) ); ?></strong></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Archivo local', 'f-country-redirect' ); ?></th>
			<td>
				<?php if ( $fcr_info['present'] ) : ?>
					<span class="fcr-badge fcr-on"><?php esc_html_e( 'Presente', 'f-country-redirect' ); ?></span>
					<span class="description">
						<?php echo esc_html( size_format( $fcr_info['size'] ) ); ?>
						<?php if ( $fcr_info['type'] ) : ?> · <?php echo esc_html( $fcr_info['type'] ); ?><?php endif; ?>
					</span>
				<?php else : ?>
					<span class="fcr-badge fcr-off"><?php esc_html_e( 'Sin descargar', 'f-country-redirect' ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Compilada (build)', 'f-country-redirect' ); ?></th>
			<td><?php echo $fcr_info['build_epoch'] ? esc_html( wp_date( 'Y-m-d', $fcr_info['build_epoch'] ) ) : esc_html__( '—', 'f-country-redirect' ); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Última descarga', 'f-country-redirect' ); ?></th>
			<td><?php echo $fcr_last ? esc_html( wp_date( 'Y-m-d H:i', $fcr_last ) ) : esc_html__( 'Nunca', 'f-country-redirect' ); ?></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Actualización automática', 'f-country-redirect' ); ?></th>
			<td>
				<?php
				$fcr_intervals = array(
					'weekly' => __( 'Semanal', 'f-country-redirect' ),
					'daily'  => __( 'Diaria', 'f-country-redirect' ),
					'off'    => __( 'Desactivada', 'f-country-redirect' ),
				);
				$fcr_next      = wp_next_scheduled( FCR_Auto_Update::HOOK );
				$fcr_auto_last = FCR_Auto_Update::last_result();
				echo esc_html( $fcr_intervals[ FCR_Auto_Update::interval() ] );
				if ( $fcr_next ) {
					/* translators: %s: date and time of the next run. */
					echo ' · ' . esc_html( sprintf( __( 'próxima: %s', 'f-country-redirect' ), wp_date( 'Y-m-d H:i', $fcr_next ) ) );
				} elseif ( 'off' !== FCR_Auto_Update::interval() ) {
					echo ' · ' . esc_html__( 'no programada (falta una fuente local o su credencial)', 'f-country-redirect' );
				}
				?>
				— <a href="<?php echo esc_url( admin_url( 'admin.php?page=fcr-settings' ) ); ?>"><?php esc_html_e( 'cambiar en Ajustes', 'f-country-redirect' ); ?></a>
				<?php if ( $fcr_auto_last ) : ?>
					<br /><span class="description">
						<?php
						if ( true === $fcr_auto_last['success'] ) {
							$fcr_auto_state = __( 'correcta', 'f-country-redirect' );
						} elseif ( false === $fcr_auto_last['success'] ) {
							$fcr_auto_state = __( 'falló', 'f-country-redirect' );
						} else {
							$fcr_auto_state = __( 'omitida', 'f-country-redirect' );
						}
						/* translators: 1: date and time, 2: result (correcta / falló / omitida), 3: message. */
						echo esc_html( sprintf( __( 'Última automática: %1$s, %2$s. %3$s', 'f-country-redirect' ), wp_date( 'Y-m-d H:i', (int) $fcr_auto_last['time'] ), $fcr_auto_state, $fcr_auto_last['message'] ) );
						?>
					</span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Credencial', 'f-country-redirect' ); ?></th>
			<td>
				<?php if ( ! $fcr_source ) : ?>
					<span class="description"><?php esc_html_e( 'No aplica (sin base local).', 'f-country-redirect' ); ?></span>
				<?php elseif ( $fcr_token ) : ?>
					<span class="fcr-badge fcr-on"><?php esc_html_e( 'Configurada', 'f-country-redirect' ); ?></span>
				<?php else : ?>
					<span class="fcr-badge fcr-off"><?php esc_html_e( 'Falta', 'f-country-redirect' ); ?></span>
					— <a href="<?php echo esc_url( admin_url( 'admin.php?page=fcr-settings' ) ); ?>"><?php esc_html_e( 'configuralo en Ajustes', 'f-country-redirect' ); ?></a>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<p>
		<button type="button" class="button button-primary" id="fcr-db-start" <?php disabled( ! $fcr_can_download ); ?>><?php echo $fcr_info['present'] ? esc_html__( 'Actualizar base ahora', 'f-country-redirect' ) : esc_html__( 'Descargar base', 'f-country-redirect' ); ?></button>
		<button type="button" class="button" id="fcr-db-clear" <?php disabled( ! $fcr_info['present'] ); ?>><?php esc_html_e( 'Borrar base local', 'f-country-redirect' ); ?></button>
	</p>

	<div id="fcr-db-progress" class="fcr-progress" style="display:none;" aria-busy="false">
		<div class="fcr-progress-bar" role="progressbar" aria-label="<?php esc_attr_e( 'Estado de la descarga', 'f-country-redirect' ); ?>"><span></span></div>
		<p class="fcr-progress-text" role="status" aria-live="polite"></p>
	</div>

	<hr />
	<h2><?php esc_html_e( 'Notas', 'f-country-redirect' ); ?></h2>
	<ul class="fcr-notes">
		<li><?php esc_html_e( 'El archivo MMDB se consulta directamente en disco: no infla la base de datos de WordPress.', 'f-country-redirect' ); ?></li>
		<li><?php esc_html_e( 'Usá “Actualizar base ahora” cuando quieras refrescar los datos (ipinfo y GeoLite2 se actualizan seguido). Reemplaza el archivo anterior.', 'f-country-redirect' ); ?></li>
		<li><?php esc_html_e( 'ipinfo requiere token; MaxMind requiere una license key gratuita (GeoLite2). Ambas cubren IPv4 e IPv6.', 'f-country-redirect' ); ?></li>
		<li><?php esc_html_e( 'MaxMind se descarga como .tar.gz y requiere la extensión Phar de PHP para extraer el .mmdb.', 'f-country-redirect' ); ?></li>
	</ul>
</div>
