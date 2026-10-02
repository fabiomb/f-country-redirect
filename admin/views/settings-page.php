<?php
/**
 * Settings page view.
 *
 * @package FCountryRedirect
 */

defined( 'ABSPATH' ) || exit;

$cr = FCR_Settings::all();
?>
<div class="wrap fcr-wrap">
	<h1><?php esc_html_e( 'F Country Redirect · Ajustes', 'f-country-redirect' ); ?></h1>
	<?php FCR_Admin::maybe_notice(); ?>

	<form method="post" action="">
		<input type="hidden" name="fcr_action" value="save_settings" />
		<?php wp_nonce_field( 'fcr_settings' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Activación', 'f-country-redirect' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="enabled" value="1" <?php checked( $cr['enabled'] ); ?> />
						<?php esc_html_e( 'Activar el redireccionamiento por país', 'f-country-redirect' ); ?>
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Fuente de datos', 'f-country-redirect' ); ?></th>
				<td>
					<select name="provider">
						<option value="ipinfo_api" <?php selected( $cr['provider'], 'ipinfo_api' ); ?>><?php esc_html_e( 'ipinfo.io (API en tiempo real)', 'f-country-redirect' ); ?></option>
						<option value="ipinfo_local" <?php selected( $cr['provider'], 'ipinfo_local' ); ?>><?php esc_html_e( 'ipinfo.io (base local MMDB)', 'f-country-redirect' ); ?></option>
						<option value="maxmind_local" <?php selected( $cr['provider'], 'maxmind_local' ); ?>><?php esc_html_e( 'MaxMind GeoLite2 (base local MMDB)', 'f-country-redirect' ); ?></option>
						<option value="server_header" <?php selected( $cr['provider'], 'server_header' ); ?>><?php esc_html_e( 'País provisto por el servidor / CDN (Cloudflare, GeoIP)', 'f-country-redirect' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Las bases locales usan un archivo MMDB en disco (no se importa a MySQL) y no consumen API en cada visita. El modo API de ipinfo consulta en tiempo real. “País provisto por el servidor / CDN” usa el país que ya resolvió Cloudflare o el servidor web, sin costo.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_server_var"><?php esc_html_e( 'Variable del servidor (servidor / CDN)', 'f-country-redirect' ); ?></label></th>
				<td>
					<input type="text" id="fcr_server_var" class="regular-text code" name="server_country_var" value="<?php echo esc_attr( FCR_Provider_Server_Header::server_var() ); ?>" pattern="[A-Z0-9_]+" />
					<p class="description"><?php esc_html_e( 'Primero se lee CF-IPCountry (Cloudflare) y después esta variable de $_SERVER. Por defecto GEOIP_COUNTRY_CODE; otros ejemplos: MM_COUNTRY_CODE (Apache mod_maxminddb) o HTTP_X_COUNTRY_CODE (cabecera X-Country-Code de un proxy). Solo mayúsculas, números y guion bajo.', 'f-country-redirect' ); ?></p>
					<p class="description"><?php esc_html_e( 'Las cabeceras HTTP (CF-IPCountry y las variables que empiezan con HTTP_) solo se aceptan si la conexión viene de Cloudflare o, con “Confiar en cabeceras de proxy” activo, de un proxy de confianza: cualquier visitante puede enviarlas. Las variables que define el servidor web (GEOIP_*, MM_*) no las puede enviar el visitante. Se ignoran XX (desconocido) y T1 (Tor).', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_server_fallback"><?php esc_html_e( 'Fuente de respaldo (servidor / CDN)', 'f-country-redirect' ); ?></label></th>
				<td>
					<select id="fcr_server_fallback" name="server_header_fallback">
						<option value="none" <?php selected( $cr['server_header_fallback'], 'none' ); ?>><?php esc_html_e( 'Ninguna (sin país del servidor no se redirige)', 'f-country-redirect' ); ?></option>
						<option value="ipinfo_api" <?php selected( $cr['server_header_fallback'], 'ipinfo_api' ); ?>><?php esc_html_e( 'ipinfo.io (API en tiempo real)', 'f-country-redirect' ); ?></option>
						<option value="ipinfo_local" <?php selected( $cr['server_header_fallback'], 'ipinfo_local' ); ?>><?php esc_html_e( 'ipinfo.io (base local MMDB)', 'f-country-redirect' ); ?></option>
						<option value="maxmind_local" <?php selected( $cr['server_header_fallback'], 'maxmind_local' ); ?>><?php esc_html_e( 'MaxMind GeoLite2 (base local MMDB)', 'f-country-redirect' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Solo con “País provisto por el servidor / CDN”: qué fuente consulta la IP cuando el servidor no informa un país válido. Las bases locales se descargan en la pestaña Base de datos.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_ipinfo_token"><?php esc_html_e( 'Token ipinfo.io', 'f-country-redirect' ); ?></label></th>
				<td>
					<input type="text" id="fcr_ipinfo_token" class="regular-text" name="ipinfo_token" value="<?php echo esc_attr( $cr['ipinfo_token'] ); ?>" autocomplete="off" />
					<p class="description"><?php esc_html_e( 'Se usa para el modo API y para descargar la base local de ipinfo. Se obtiene en ipinfo.io/account.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_ipinfo_file"><?php esc_html_e( 'Archivo MMDB de ipinfo.io', 'f-country-redirect' ); ?></label></th>
				<td>
					<input type="text" id="fcr_ipinfo_file" class="regular-text" name="ipinfo_file" value="<?php echo esc_attr( $cr['ipinfo_file'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Nombre del archivo MMDB descargable. Por defecto country_asn.mmdb (base gratuita vigente). El antiguo country.mmdb ya no está disponible para cuentas nuevas.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_mm_key"><?php esc_html_e( 'MaxMind License Key', 'f-country-redirect' ); ?></label></th>
				<td>
					<input type="text" id="fcr_mm_key" class="regular-text" name="maxmind_license_key" value="<?php echo esc_attr( $cr['maxmind_license_key'] ); ?>" autocomplete="off" />
					<p class="description"><?php esc_html_e( 'License key gratuita de tu cuenta MaxMind (GeoLite2). Se obtiene en account.maxmind.com.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_mm_edition"><?php esc_html_e( 'Edición MaxMind', 'f-country-redirect' ); ?></label></th>
				<td>
					<input type="text" id="fcr_mm_edition" class="regular-text" name="maxmind_edition" value="<?php echo esc_attr( $cr['maxmind_edition'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Edition ID a descargar. Por defecto GeoLite2-Country (IPv4 + IPv6).', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_auto_update"><?php esc_html_e( 'Actualización automática de la base local', 'f-country-redirect' ); ?></label></th>
				<td>
					<select id="fcr_auto_update" name="auto_update">
						<option value="weekly" <?php selected( FCR_Auto_Update::interval(), 'weekly' ); ?>><?php esc_html_e( 'Semanal (recomendado)', 'f-country-redirect' ); ?></option>
						<option value="daily" <?php selected( FCR_Auto_Update::interval(), 'daily' ); ?>><?php esc_html_e( 'Diaria', 'f-country-redirect' ); ?></option>
						<option value="off" <?php selected( FCR_Auto_Update::interval(), 'off' ); ?>><?php esc_html_e( 'Desactivada (solo manual)', 'f-country-redirect' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Vuelve a descargar la base local con WP-Cron. Solo actúa con una fuente local (o una fuente de respaldo local) y su token / license key cargado. Si la descarga falla, se sigue usando la base anterior. La licencia de GeoLite2 exige no usar datos de más de 30 días.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Modo de caché', 'f-country-redirect' ); ?></th>
				<td>
					<select name="cache_mode">
						<option value="server" <?php selected( $cr['cache_mode'], 'server' ); ?>><?php esc_html_e( 'Servidor (redirección PHP)', 'f-country-redirect' ); ?></option>
						<option value="client" <?php selected( $cr['cache_mode'], 'client' ); ?>><?php esc_html_e( 'Cliente (JavaScript + REST) — compatible con plugins de caché', 'f-country-redirect' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Si usás un plugin de caché de páginas, elegí el modo Cliente para decidir la redirección desde el navegador.', 'f-country-redirect' ); ?></p>
					<p class="description"><?php esc_html_e( 'Importante: el modo Cliente depende de JavaScript. Un visitante que lo desactive (o un bot) ve la página origen sin redirección. Si ningún visitante debe poder ver el contenido de otro mercado, usá el modo Servidor, que es el único que no se puede evitar.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Anti-parpadeo (modo Cliente)', 'f-country-redirect' ); ?></th>
				<td>
					<label><input type="checkbox" name="anti_flicker" value="1" <?php checked( $cr['anti_flicker'] ); ?> /> <?php esc_html_e( 'Ocultar la página origen hasta saber si hay que redirigir', 'f-country-redirect' ); ?></label>
					<p>
						<label for="fcr_af_timeout"><?php esc_html_e( 'Mostrarla igual después de', 'f-country-redirect' ); ?></label>
						<input type="number" min="300" max="5000" step="100" id="fcr_af_timeout" name="anti_flicker_timeout" value="<?php echo esc_attr( FCR_Frontend::anti_flicker_timeout() ); ?>" class="small-text" />
						<?php esc_html_e( 'ms', 'f-country-redirect' ); ?>
					</p>
					<p class="description"><?php esc_html_e( 'Evita que el visitante vea un instante la página origen antes de la redirección. Si no hay que redirigir, si falla la consulta o si pasa el tiempo máximo (300 a 5000 ms), la página se muestra igual. Sin JavaScript nunca se oculta.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_ttl"><?php esc_html_e( 'Caché de IP → País (segundos)', 'f-country-redirect' ); ?></label></th>
				<td>
					<input type="number" min="0" step="60" id="fcr_ttl" name="cache_ttl" value="<?php echo esc_attr( $cr['cache_ttl'] ); ?>" class="small-text" />
					<p class="description"><?php esc_html_e( 'Con la API de ipinfo se usa el object cache persistente (Redis, Memcached) si hay uno y, si no, transients. Con base local solo se usa el object cache persistente: sin él, consultar el archivo MMDB es más rápido que la base de datos. 0 desactiva esta caché.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Código de redirección', 'f-country-redirect' ); ?></th>
				<td>
					<?php $fcr_status = FCR_Frontend::redirect_status(); ?>
					<select name="redirect_status" id="fcr_redirect_status">
						<option value="302" <?php selected( $fcr_status, 302 ); ?>>302 (<?php esc_html_e( 'temporal, recomendado', 'f-country-redirect' ); ?>)</option>
						<option value="307" <?php selected( $fcr_status, 307 ); ?>>307 (<?php esc_html_e( 'temporal, conserva el método HTTP', 'f-country-redirect' ); ?>)</option>
						<option value="301" <?php selected( $fcr_status, 301 ); ?>>301 (<?php esc_html_e( 'permanente — avanzado, no recomendado', 'f-country-redirect' ); ?>)</option>
					</select>
					<p class="description"><?php esc_html_e( 'Una redirección que depende del país del visitante no es permanente: usá 302 (o 307). Las redirecciones se envían sin caché y con la cabecera X-Redirect-By: F Country Redirect.', 'f-country-redirect' ); ?></p>
					<p class="description fcr-warning"><strong><?php esc_html_e( 'Sobre el 301:', 'f-country-redirect' ); ?></strong> <?php esc_html_e( 'los navegadores y CDNs pueden cachear un 301 y aplicarlo a visitantes de otros países, y los buscadores entienden que la página origen dejó de existir. Usalo solo si sabés que ningún caché intermedio lo guarda.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Opciones', 'f-country-redirect' ); ?></th>
				<td>
					<label><input type="checkbox" name="trust_proxy" value="1" <?php checked( $cr['trust_proxy'] ); ?> /> <?php esc_html_e( 'Confiar en cabeceras de proxy (Cloudflare / X-Forwarded-For)', 'f-country-redirect' ); ?></label><br />
					<label><input type="checkbox" name="skip_logged_in" value="1" <?php checked( $cr['skip_logged_in'] ); ?> /> <?php esc_html_e( 'No redirigir a usuarios que pueden editar la página (editores y administradores)', 'f-country-redirect' ); ?></label><br />
					<label><input type="checkbox" name="skip_bots" value="1" <?php checked( $cr['skip_bots'] ); ?> /> <?php esc_html_e( 'No redirigir a bots / crawlers', 'f-country-redirect' ); ?></label><br />
					<label><input type="checkbox" name="preserve_query" value="1" <?php checked( $cr['preserve_query'] ); ?> /> <?php esc_html_e( 'Conservar parámetros de la URL (utm_*, gclid…) al redirigir', 'f-country-redirect' ); ?></label><br />
					<label><input type="checkbox" name="stats_enabled" value="1" <?php checked( ! empty( $cr['stats_enabled'] ) ); ?> /> <?php esc_html_e( 'Registrar estadísticas de redirecciones por regla, país y día (sin IPs; se ven en Diagnóstico)', 'f-country-redirect' ); ?></label>
				</td>
			</tr>

			<tr>
				<th scope="row"><label for="fcr_trusted_proxies"><?php esc_html_e( 'Proxies de confianza', 'f-country-redirect' ); ?></label></th>
				<td>
					<p class="description"><?php esc_html_e( 'Solo aplica con “Confiar en cabeceras de proxy” activo. Las cabeceras se usan únicamente si la conexión llega desde un proxy de confianza; si no, se usa la IP de la conexión y se ignoran las cabeceras.', 'f-country-redirect' ); ?></p>
					<label><input type="checkbox" name="trust_cloudflare" value="1" <?php checked( $cr['trust_cloudflare'] ); ?> /> <?php esc_html_e( 'Confiar en los rangos de IP de Cloudflare (usa CF-Connecting-IP)', 'f-country-redirect' ); ?></label><br />
					<label><input type="checkbox" name="trust_private_proxies" value="1" <?php checked( $cr['trust_private_proxies'] ); ?> /> <?php esc_html_e( 'Confiar en proxies de red privada o local (10/8, 172.16/12, 192.168/16, 127/8, ::1, fc00::/7, fe80::/10)', 'f-country-redirect' ); ?></label>
					<p>
						<textarea id="fcr_trusted_proxies" name="trusted_proxies" rows="4" cols="40" class="code" placeholder="203.0.113.10&#10;198.51.100.0/24"><?php echo esc_textarea( $cr['trusted_proxies'] ); ?></textarea>
					</p>
					<p class="description"><?php esc_html_e( 'Otras IPs o rangos CIDR de tus proxies o balanceadores (IPv4 o IPv6), uno por línea o separados por coma. Las entradas inválidas se descartan al guardar.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'hreflang automático', 'f-country-redirect' ); ?></th>
				<td>
					<label><input type="checkbox" name="hreflang" value="1" <?php checked( ! empty( $cr['hreflang'] ) ); ?> /> <?php esc_html_e( 'Agregar enlaces hreflang entre la página origen y sus destinos por país', 'f-country-redirect' ); ?></label>
					<p>
						<label for="fcr_hreflang_lang"><?php esc_html_e( 'Idioma por defecto', 'f-country-redirect' ); ?></label>
						<input type="text" id="fcr_hreflang_lang" name="hreflang_default_language" value="<?php echo esc_attr( $cr['hreflang_default_language'] ); ?>" class="small-text code" placeholder="es" maxlength="3" />
					</p>
					<p class="description"><?php esc_html_e( 'Imprime <link rel="alternate" hreflang> en la página origen (como x-default) y en cada página destino del sitio. Cada grupo usa su campo hreflang (por ejemplo es-AR); si está vacío y el grupo tiene un solo país, se usa el idioma por defecto + el país (es + AR = es-AR); los demás grupos se omiten. Desactivado por defecto: activalo solo si tu plugin de idiomas o de SEO (WPML, Polylang, Yoast…) no genera hreflang para estas páginas.', 'f-country-redirect' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Modo de prueba', 'f-country-redirect' ); ?></th>
				<td>
					<label><input type="checkbox" name="test_mode" value="1" <?php checked( $cr['test_mode'] ); ?> /> <?php esc_html_e( 'Permitir simular el país con el parámetro de URL ?fcr_country=XX', 'f-country-redirect' ); ?></label>
					<p class="description">
						<?php esc_html_e( 'Con esto activo, agregar ?fcr_country=US a una página origen fuerza la redirección como si el visitante fuera de ese país (ignora la IP y las exclusiones de editores/bots). Desactivalo en producción.', 'f-country-redirect' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Guardar ajustes', 'f-country-redirect' ) ); ?>
	</form>

	<hr />
	<h2><?php esc_html_e( 'Estado de la fuente', 'f-country-redirect' ); ?></h2>
	<p><strong><?php echo esc_html( FCR_Geolocation::provider()->status_message() ); ?></strong></p>
	<?php
	$fcr_api_error = FCR_Admin::provider_error_text();
	if ( '' !== $fcr_api_error ) :
		$fcr_api_stored = FCR_Provider_Ipinfo_Api::stored_error();
		?>
		<p class="fcr-provider-error"><?php echo esc_html( $fcr_api_error ); ?></p>
		<?php if ( '' !== (string) $fcr_api_stored['message'] ) : ?>
			<p class="description">
				<?php
				/* translators: %s: error detail returned by the API or the connection. */
				echo esc_html( sprintf( __( 'Detalle: %s', 'f-country-redirect' ), $fcr_api_stored['message'] ) );
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</div>
