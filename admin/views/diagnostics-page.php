<?php
/**
 * Diagnostics page view.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'Permiso denegado.', 'f-country-redirect' ) );
}

// Test form (read-only: nothing is cached or stored).
$fcr_test       = null;
$fcr_test_error = '';
$fcr_test_ip    = '';
$fcr_test_cc    = '';
if ( isset( $_POST['fcr_diag'] ) ) {
	check_admin_referer( FCR_Diagnostics::TEST_NONCE );
	$fcr_test_ip = isset( $_POST['fcr_test_ip'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['fcr_test_ip'] ) ) ) : '';
	$fcr_test_cc = isset( $_POST['fcr_test_country'] ) ? strtoupper( trim( sanitize_text_field( wp_unslash( $_POST['fcr_test_country'] ) ) ) ) : '';

	if ( '' !== $fcr_test_cc ) {
		if ( FCR_Countries::is_valid( $fcr_test_cc ) ) {
			$fcr_test = array(
				/* translators: 1: country code, 2: country name. */
				'title'   => sprintf( __( 'País %1$s (%2$s)', 'f-country-redirect' ), $fcr_test_cc, FCR_Countries::name( $fcr_test_cc ) ),
				'country' => $fcr_test_cc,
			);
		} else {
			/* translators: %s: invalid code. */
			$fcr_test_error = sprintf( __( '%s no es un código de país ISO 3166-1 válido.', 'f-country-redirect' ), $fcr_test_cc );
		}
	} elseif ( '' !== $fcr_test_ip ) {
		$fcr_ip = FCR_Geolocation::normalize_ip( $fcr_test_ip );
		if ( ! $fcr_ip ) {
			/* translators: %s: invalid IP. */
			$fcr_test_error = sprintf( __( '%s no es una IP válida.', 'f-country-redirect' ), $fcr_test_ip );
		} elseif ( ! FCR_Geolocation::ip_provider_key() ) {
			$fcr_test_error = __( 'La fuente “País provisto por el servidor / CDN” no tiene fuente de respaldo: no puede resolver una IP. Probá con un país.', 'f-country-redirect' );
		} else {
			$fcr_lookup = FCR_Diagnostics::lookup_ip( $fcr_ip );
			$fcr_test   = array(
				/* translators: 1: IP, 2: country or "sin país", 3: provider, 4: milliseconds. */
				'title'   => sprintf( __( 'IP %1$s → %2$s (%3$s, %4$s ms, sin caché)', 'f-country-redirect' ), $fcr_ip, $fcr_lookup['country'] ? $fcr_lookup['country'] : __( 'sin país', 'f-country-redirect' ), FCR_Diagnostics::provider_label( $fcr_lookup['provider'] ), number_format_i18n( $fcr_lookup['ms'], 2 ) ),
				'country' => $fcr_lookup['country'],
			);
		}
	} else {
		$fcr_test_error = __( 'Ingresá una IP o un código de país.', 'f-country-redirect' );
	}
}

$fcr_conn  = FCR_Diagnostics::connection();
$fcr_stats = array();
if ( FCR_Stats::enabled() ) {
	FCR_Stats::flush(); // Include counts still buffered in the object cache.
	$fcr_stats = FCR_Stats::summary( 30 );
}
$fcr_rule_names = array();
foreach ( FCR_Rules::all() as $fcr_rule ) {
	$fcr_rule_names[ $fcr_rule['id'] ] = '' !== (string) $fcr_rule['name'] ? $fcr_rule['name'] : FCR_Admin::page_label( (int) $fcr_rule['source_id'] );
}
$fcr_actions = array(
	'redirect'    => __( 'Redirige', 'f-country-redirect' ),
	'stay'        => __( 'Permanece en la página origen', 'f-country-redirect' ),
	'none'        => __( 'Sin redirección (no hay destino para este país)', 'f-country-redirect' ),
	'unavailable' => __( 'Sin redirección: el destino no está publicado o no existe', 'f-country-redirect' ),
);
?>
<div class="wrap fcr-wrap">
	<h1><?php esc_html_e( 'F Country Redirect · Diagnóstico', 'f-country-redirect' ); ?></h1>
	<?php FCR_Admin::maybe_notice(); ?>

	<h2><?php esc_html_e( 'Tu conexión', 'f-country-redirect' ); ?></h2>
	<table class="widefat striped fcr-diag-table">
		<tbody>
			<tr><th><?php esc_html_e( 'IP detectada', 'f-country-redirect' ); ?></th><td><code><?php echo esc_html( $fcr_conn['ip'] ? $fcr_conn['ip'] : '—' ); ?></code></td></tr>
			<tr><th>REMOTE_ADDR</th><td><code><?php echo esc_html( $fcr_conn['remote'] ? $fcr_conn['remote'] : '—' ); ?></code></td></tr>
			<?php foreach ( $fcr_conn['headers'] as $fcr_header ) : ?>
				<tr><th><?php echo esc_html( $fcr_header['name'] ); ?></th><td><code><?php echo esc_html( $fcr_header['value'] ); ?></code> — <?php echo esc_html( $fcr_header['note'] ); ?></td></tr>
			<?php endforeach; ?>
			<?php if ( ! $fcr_conn['headers'] ) : ?>
				<tr><th><?php esc_html_e( 'Cabeceras de proxy / país', 'f-country-redirect' ); ?></th><td><?php esc_html_e( 'Ninguna (CF-Connecting-IP, X-Forwarded-For, X-Real-IP, CF-IPCountry).', 'f-country-redirect' ); ?></td></tr>
			<?php endif; ?>
			<tr><th><?php esc_html_e( 'Fuente', 'f-country-redirect' ); ?></th><td>
				<?php
				echo esc_html( FCR_Diagnostics::provider_label( $fcr_conn['provider'] ) );
				if ( 'server_header' === $fcr_conn['provider'] ) {
					/* translators: %s: fallback provider. */
					echo esc_html( ' ' . sprintf( __( '(respaldo: %s)', 'f-country-redirect' ), FCR_Diagnostics::provider_label( $fcr_conn['fallback'] ) ) );
				}
				?>
			</td></tr>
			<tr><th><?php esc_html_e( 'País resuelto', 'f-country-redirect' ); ?></th><td>
				<strong><?php echo esc_html( $fcr_conn['country'] ? $fcr_conn['country'] . ' (' . FCR_Countries::name( $fcr_conn['country'] ) . ')' : __( 'sin país', 'f-country-redirect' ) ); ?></strong>
				<?php
				/* translators: 1: source, 2: milliseconds. */
				echo esc_html( ' — ' . sprintf( __( 'vía %1$s, %2$s ms, sin caché', 'f-country-redirect' ), $fcr_conn['source'] ? $fcr_conn['source'] : '—', number_format_i18n( $fcr_conn['ms'], 2 ) ) );
				?>
			</td></tr>
		</tbody>
	</table>
	<p class="description"><?php esc_html_e( 'Es lo que el plugin ve en esta misma request del panel, que pasa por el mismo CDN / proxy que tus visitantes. Las exclusiones (usuarios que pueden editar la página, bots) no se aplican acá.', 'f-country-redirect' ); ?></p>

	<h2><?php esc_html_e( 'Probar una IP o un país', 'f-country-redirect' ); ?></h2>
	<form method="post" action="">
		<?php wp_nonce_field( FCR_Diagnostics::TEST_NONCE ); ?>
		<input type="hidden" name="fcr_diag" value="1" />
		<label for="fcr_test_ip"><?php esc_html_e( 'IP', 'f-country-redirect' ); ?></label>
		<input type="text" id="fcr_test_ip" name="fcr_test_ip" value="<?php echo esc_attr( $fcr_test_ip ); ?>" placeholder="8.8.8.8" class="regular-text code" />
		<label for="fcr_test_country"><?php esc_html_e( 'o país', 'f-country-redirect' ); ?></label>
		<input type="text" id="fcr_test_country" name="fcr_test_country" value="<?php echo esc_attr( $fcr_test_cc ); ?>" placeholder="AR" class="small-text code" maxlength="2" />
		<?php submit_button( __( 'Probar', 'f-country-redirect' ), 'secondary', 'submit', false ); ?>
		<p class="description"><?php esc_html_e( 'La IP se resuelve con la fuente activa (o su respaldo) sin leer ni escribir la caché. Si cargás un país, se usa ese país directamente.', 'f-country-redirect' ); ?></p>
	</form>

	<?php if ( '' !== $fcr_test_error ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $fcr_test_error ); ?></p></div>
	<?php elseif ( $fcr_test ) : ?>
		<h3 class="fcr-test-title"><?php echo esc_html( $fcr_test['title'] ); ?></h3>
		<?php $fcr_rows = FCR_Diagnostics::rules_for_country( $fcr_test['country'] ); ?>
		<?php if ( ! $fcr_rows ) : ?>
			<p><?php esc_html_e( 'Todavía no hay reglas.', 'f-country-redirect' ); ?></p>
		<?php else : ?>
			<table class="widefat striped fcr-diag-rules">
				<thead><tr>
					<th><?php esc_html_e( 'Regla', 'f-country-redirect' ); ?></th>
					<th><?php esc_html_e( 'Origen', 'f-country-redirect' ); ?></th>
					<th><?php esc_html_e( 'Resultado', 'f-country-redirect' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $fcr_rows as $fcr_row ) : ?>
						<tr>
							<td><?php echo esc_html( '' !== (string) $fcr_row['rule']['name'] ? $fcr_row['rule']['name'] : '—' ); ?></td>
							<td><?php echo esc_html( $fcr_row['source_label'] ); ?></td>
							<td class="fcr-diag-result">
								<?php
								if ( 'inactive' === $fcr_row['state'] ) {
									esc_html_e( 'Regla inactiva.', 'f-country-redirect' );
								} elseif ( 'shadowed' === $fcr_row['state'] ) {
									esc_html_e( 'Sin efecto: otra regla activa anterior usa el mismo origen.', 'f-country-redirect' );
								} else {
									echo esc_html( $fcr_actions[ $fcr_row['action'] ] );
									if ( 'redirect' === $fcr_row['action'] ) {
										echo ' → <a href="' . esc_url( $fcr_row['url'] ) . '">' . esc_html( $fcr_row['url'] ) . '</a>';
									} elseif ( 'unavailable' === $fcr_row['action'] ) {
										echo esc_html( ' (' . FCR_Admin::page_label( (int) $fcr_row['destination'] ) . ')' );
									}
								}
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Con el plugin desactivado, o para usuarios excluidos (editores, bots), no se redirige aunque la tabla lo indique.', 'f-country-redirect' ); ?></p>
			<?php $fcr_locks = FCR_Diagnostics::locks_for_country( $fcr_test['country'] ); ?>
			<?php if ( $fcr_locks ) : ?>
				<h4><?php esc_html_e( 'Bloqueo de mercado: páginas destino', 'f-country-redirect' ); ?></h4>
				<table class="widefat striped fcr-diag-locks">
					<thead><tr>
						<th><?php esc_html_e( 'Página bloqueada', 'f-country-redirect' ); ?></th>
						<th><?php esc_html_e( 'Reglas', 'f-country-redirect' ); ?></th>
						<th><?php esc_html_e( 'Si la abre directamente', 'f-country-redirect' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $fcr_locks as $fcr_lock ) : ?>
							<tr>
								<td><?php echo esc_html( $fcr_lock['page_label'] ); ?></td>
								<td><?php echo esc_html( implode( ', ', $fcr_lock['rules'] ) ); ?></td>
								<td class="fcr-diag-result">
									<?php
									if ( 'redirect' === $fcr_lock['action'] ) {
										echo esc_html__( 'Redirige', 'f-country-redirect' ) . ' → <a href="' . esc_url( $fcr_lock['url'] ) . '">' . esc_html( $fcr_lock['url'] ) . '</a>';
									} elseif ( 'unavailable' === $fcr_lock['action'] ) {
										esc_html_e( 'Puede ver la página: no hay a dónde redirigir (la página origen o el destino no están publicados).', 'f-country-redirect' );
									} elseif ( 'loop' === $fcr_lock['action'] ) {
										esc_html_e( 'Puede ver la página: redirigir formaría un ciclo entre reglas (revisá las reglas).', 'f-country-redirect' );
									} else {
										esc_html_e( 'Puede ver la página', 'f-country-redirect' );
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Si la página bloqueada es también origen de una regla, primero se aplica esa regla. Las exclusiones (editores, bots) también valen para el bloqueo.', 'f-country-redirect' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Estado', 'f-country-redirect' ); ?></h2>
	<table class="widefat striped fcr-diag-table">
		<tbody>
			<?php foreach ( FCR_Diagnostics::health() as $fcr_label => $fcr_item ) : ?>
				<tr class="fcr-health-<?php echo esc_attr( $fcr_item[1] ); ?>">
					<th><?php echo esc_html( $fcr_label ); ?></th>
					<td><?php echo esc_html( $fcr_item[0] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Estadísticas (últimos 30 días)', 'f-country-redirect' ); ?></h2>
	<?php if ( ! FCR_Stats::enabled() ) : ?>
		<p>
			<?php
			printf(
				/* translators: %s: settings page URL. */
				wp_kses_post( __( 'Las estadísticas están desactivadas. Activalas en <a href="%s">Ajustes</a> para contar las redirecciones por regla, país y día (sin guardar IPs).', 'f-country-redirect' ) ),
				esc_url( admin_url( 'admin.php?page=fcr-settings' ) )
			);
			?>
		</p>
	<?php else : ?>
		<?php if ( ! $fcr_stats ) : ?>
			<p><?php esc_html_e( 'Todavía no hay redirecciones registradas.', 'f-country-redirect' ); ?></p>
		<?php else : ?>
			<table class="widefat striped fcr-diag-stats">
				<thead><tr>
					<th><?php esc_html_e( 'Regla', 'f-country-redirect' ); ?></th>
					<th><?php esc_html_e( 'País', 'f-country-redirect' ); ?></th>
					<th><?php esc_html_e( 'Redirecciones', 'f-country-redirect' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $fcr_stats as $fcr_stat ) : ?>
						<tr>
							<td><?php echo esc_html( isset( $fcr_rule_names[ $fcr_stat['rule_id'] ] ) ? $fcr_rule_names[ $fcr_stat['rule_id'] ] : sprintf( '#%s', $fcr_stat['rule_id'] ) ); ?></td>
							<td><?php echo esc_html( FCR_Stats::NO_COUNTRY === $fcr_stat['country'] ? __( 'sin país', 'f-country-redirect' ) : $fcr_stat['country'] ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $fcr_stat['count'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<form method="post" action="" onsubmit="return confirm('<?php echo esc_js( __( '¿Borrar todas las estadísticas?', 'f-country-redirect' ) ); ?>');">
			<input type="hidden" name="fcr_action" value="reset_stats" />
			<?php wp_nonce_field( FCR_Diagnostics::RESET_NONCE ); ?>
			<?php submit_button( __( 'Reiniciar estadísticas', 'f-country-redirect' ), 'delete', 'submit', false ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'Se cuentan las redirecciones emitidas (no las visitas simuladas con ?fcr_country). Se guardan 90 días.', 'f-country-redirect' ); ?></p>
	<?php endif; ?>
</div>
