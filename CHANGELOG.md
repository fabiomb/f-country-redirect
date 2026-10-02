# Changelog

Todos los cambios relevantes de este proyecto se documentan en este archivo.

El formato está basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y este proyecto adhiere a [Semantic Versioning](https://semver.org/lang/es/).

## [1.15.0] - 2026-10-01

### Agregado

- **Bloqueo de mercado** por regla (`market_lock`, desactivado por defecto): cada página destino del sitio de una regla por ID con el bloqueo activo se muestra solo a los visitantes que la regla manda ahí. A los demás se los redirige a donde los mandaría la página origen: su destino para ese país (otra variante o una URL externa) o la propia página origen cuando corresponde “permanecer” o no hay destino. Antes, quien abría directamente una página destino (enlace compartido, buscador, historial) la veía aunque fuera de otro mercado ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).
- Opción `lock_unknown` para visitantes sin país detectado: `source` (por defecto, se los trata como a un país sin grupo: vuelven a la página origen o van al destino por defecto) o `allow` (ven la página). Las reglas existentes, sin estas claves, funcionan igual que antes ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).
- Una página bloqueada por varias reglas se muestra si **alguna** de ellas manda al visitante ahí; si no, decide la primera de la lista. Si la página es también origen de una regla, esa regla se aplica primero y el bloqueo solo si no redirige ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).
- Modo Servidor (en `template_redirect`, con el código de redirección configurado, `X-Redirect-By`, encabezados no-cache y conservando los parámetros) y modo Cliente (el script inline se imprime también en las páginas bloqueadas y el endpoint `resolve` devuelve el destino del bloqueo para ese `page_id`, misma respuesta `{redirect}` sin caché). Mismas exclusiones que la redirección de origen (bots, usuarios que pueden editar la página bloqueada, vistas previas, filtro `fcr_skip_visitor` con el ID de la página bloqueada) y mismo modo de prueba; las redirecciones se cuentan en las estadísticas de la regla ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).
- Pantalla Reglas: casilla “Bloqueo de mercado”, selector “País no detectado”, ayuda con un ejemplo, aviso en modo Cliente (se puede evitar desactivando JavaScript) e insignia en la lista. No disponible para reglas por ruta ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).
- Validación: avisos cuando el bloqueo no tiene páginas destino del sitio, cuando una página destino también está bloqueada por otra regla y cuando el bloqueo puede formar un ciclo entre reglas (por país, también sin país detectado). En reglas por ruta el bloqueo se quita con un aviso ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).
- Diagnóstico → “Probar una IP o un país”: para cada página bloqueada, si ese país puede verla o a dónde se lo redirige. `wp fcr resolve <page_id> <país>` informa el resultado del bloqueo (`lock allow` / `lock redirect <url>`) y `wp fcr rules list` agrega la columna `lock` ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).
- Exportar / importar incluye `market_lock` y `lock_unknown` (saneados al importar; las exportaciones anteriores se importan sin bloqueo) ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).

### Seguridad

- Requisito estricto de mercados: con el bloqueo en modo Servidor, un visitante no puede ver las páginas de otro mercado abriéndolas directamente. Nunca se redirige a la misma página ni a páginas no publicadas, y una redirección del bloqueo que devolvería al visitante a la misma página (ciclo entre reglas) no se emite ([#26](https://github.com/fabiomb/f-country-redirect/issues/26)).

## [1.14.0] - 2026-10-01

### Agregado

- Shortcode `[fcr_country include="AR,UY,@LATAM" exclude="MX" unknown="hide|show"]…[/fcr_country]`: muestra el contenido solo a visitantes de esos países o regiones (`exclude` gana sobre `include`; `unknown` decide cuando no se detecta el país, por defecto oculta). El contenido pasa por `do_shortcode()` ([#24](https://github.com/fabiomb/f-country-redirect/issues/24)).
- Bloque dinámico **Contenido por país** (`f-country-redirect/country-content`) con bloques internos y los campos incluir / excluir / país desconocido en la barra lateral, registrado con `block.json` y JS plano (sin paso de compilación). El servidor decide con la misma función que el shortcode (`FCR_Content::render()`) ([#24](https://github.com/fabiomb/f-country-redirect/issues/24)).

### Seguridad

- El contenido de otros mercados nunca llega al HTML: se decide en el servidor con el país del visitante (modo de prueba incluido) ([#24](https://github.com/fabiomb/f-country-redirect/issues/24)).

### Cambiado

- Las páginas cuyo contenido usa el shortcode o el bloque (detectado en `template_redirect`, y también al renderizar) definen `DONOTCACHEPAGE` y envían encabezados no-cache, porque su salida varía por visitante ([#24](https://github.com/fabiomb/f-country-redirect/issues/24)).

## [1.13.0] - 2026-10-01

### Agregado

- **Exportar / importar** reglas en JSON desde **Reglas → Herramientas** (`manage_options` + nonce): `{ plugin, version, exported_at, site_url, rules, settings? }`. Cada referencia interna lleva `slug`, `path` y tipo para encontrarla en otro sitio; los ajustes opcionales nunca incluyen el token de ipinfo ni la license key de MaxMind ([#23](https://github.com/fabiomb/f-country-redirect/issues/23)).
- Importación (hasta 1 MB) en modo reemplazar o agregar: remapeo por ID + slug, ruta o slug; reglas con referencias sin encontrar se importan desactivadas con aviso; cada regla pasa por `FCR_Rules::validate()` y las que tienen errores se omiten; ids nuevos al agregar; resumen al terminar. Ajustes opcionales: solo claves conocidas, saneadas y sin credenciales ([#23](https://github.com/fabiomb/f-country-redirect/issues/23)).
- Comandos **WP-CLI** (solo con WP-CLI): `wp fcr rules list|export|import` (con `--dry-run`), `wp fcr db update|info`, `wp fcr lookup <ip>` y `wp fcr resolve <page_id> <país>` ([#23](https://github.com/fabiomb/f-country-redirect/issues/23)).
- `FCR_Transfer` (export/import/remapeo) y `FCR_Rules::replace_all()` ([#23](https://github.com/fabiomb/f-country-redirect/issues/23)).

## [1.12.0] - 2026-10-01

### Agregado

- Orígenes más allá de las páginas: una regla puede tener como origen **cualquier contenido público** por ID (páginas, entradas, productos y otros CPT con `public => true`) o una **ruta de URL** relativa al inicio del sitio: exacta (`/promo/`, sin importar la barra final), prefijo (`/tienda/*`) o, avanzado, una expresión regular (`#^/lp-\d+/$#`) validada al guardar. Funciona en instalaciones en subdirectorio ([#22](https://github.com/fabiomb/f-country-redirect/issues/22)).
- Prioridad cuando varias reglas coinciden: contenido por ID > ruta exacta > prefijo más largo > expresión regular (la primera de la lista). Nuevo `FCR_Rules::find_for_request()` con un índice por request; `find_by_source()` sigue disponible ([#22](https://github.com/fabiomb/f-country-redirect/issues/22)).
- Campos de regla `source_type` (`id` por defecto | `path`) y `source_path`; las reglas existentes (sin `source_type`) siguen funcionando sin migración ([#22](https://github.com/fabiomb/f-country-redirect/issues/22)).
- Modo cliente: para reglas por ruta el script envía `path` (`location.pathname`) al endpoint REST, que lo valida (solo rutas absolutas sin dominio, sin query ni fragmento). `page_id` deja de ser obligatorio ([#22](https://github.com/fabiomb/f-country-redirect/issues/22)).
- El buscador de origen busca en todos los tipos de contenido públicos que el usuario puede editar (`post_type=any`) y muestra el tipo de cada resultado; los destinos siguen siendo páginas ([#22](https://github.com/fabiomb/f-country-redirect/issues/22)).

### Cambiado

- Anti-loop de reglas por ruta: un destino del sitio con la misma ruta que el pedido se considera “permanecer” (por ejemplo `/tienda/*` → `/tienda/ar/`) ([#22](https://github.com/fabiomb/f-country-redirect/issues/22)).
- Los avisos de origen duplicado, Diagnóstico y la lista de reglas usan el origen (página o ruta); el hreflang automático y la detección de ciclos siguen considerando solo las reglas por ID ([#22](https://github.com/fabiomb/f-country-redirect/issues/22)).

### Corregido

- En archivos (categorías, etiquetas, autores) el ID del objeto consultado ya no se toma como ID de contenido: antes un término o usuario con el mismo número que una página origen podía disparar su regla ([#22](https://github.com/fabiomb/f-country-redirect/issues/22)).

## [1.11.0] - 2026-10-01

### Agregado

- hreflang automático (ajuste `hreflang`, desactivado por defecto para no duplicar WPML / Polylang / Yoast): en la página origen y en cada página destino interna de una regla se imprime el mismo conjunto de `<link rel="alternate" hreflang>` (recíproco y con auto-referencia), con `x-default` apuntando a la página origen. Los destinos con URL externa se incluyen como alternativas; las páginas no publicadas, las reglas inactivas y los grupos sin idioma se omiten ([#18](https://github.com/fabiomb/f-country-redirect/issues/18)).
- Campo **hreflang** opcional por grupo (por ejemplo `es-AR`; se normaliza `ES_ar` → `es-AR`) y ajuste **Idioma por defecto** (`hreflang_default_language`): un grupo de un solo país sin hreflang usa idioma + país (`es` + `AR` = `es-AR`); los grupos de varios países o regiones necesitan un valor explícito ([#18](https://github.com/fabiomb/f-country-redirect/issues/18)).
- Validación al guardar: el hreflang de un grupo debe ser `idioma` o `idioma-PAÍS` (`^[a-z]{2,3}(-[A-Z]{2})?$`) y no puede ser `x-default` ([#18](https://github.com/fabiomb/f-country-redirect/issues/18)).

## [1.10.0] - 2026-10-01

### Agregado

- Grupos por continente o región: además de códigos de país, un grupo acepta `@EU`, `@SA`, `@NA`, `@AF`, `@AS`, `@OC`, `@AN` (continentes) y las regiones predefinidas `@EU27` (los 27 países de la Unión Europea) y `@LATAM` (países de habla hispana y portuguesa de América, incluido el Caribe hispano), con las listas documentadas ([#19](https://github.com/fabiomb/f-country-redirect/issues/19)).
- Tabla fija país → continente en `FCR_Countries` (convención de GeoNames: Chipre en Europa, Turquía y el Cáucaso en Asia, Centroamérica y el Caribe en Norteamérica), así las regiones funcionan con todas las fuentes, incluidas la API y el país provisto por el servidor ([#19](https://github.com/fabiomb/f-country-redirect/issues/19)).
- `FCR_Rules::match_group()`: un país explícito en cualquier grupo gana sobre las regiones; entre regiones gana el primer grupo que coincide. El motor de redirección y la detección de ciclos usan la misma lógica ([#19](https://github.com/fabiomb/f-country-redirect/issues/19)).
- Ayuda en la pantalla Reglas con las regiones disponibles y sus países ([#19](https://github.com/fabiomb/f-country-redirect/issues/19)).

### Cambiado

- Validación: un token de región desconocido o la misma región en dos grupos son errores; un país que también está dentro de una región de otro grupo es válido. La detección de ciclos expande las regiones a sus países ([#19](https://github.com/fabiomb/f-country-redirect/issues/19)).

## [1.9.0] - 2026-10-01

### Agregado

- Pantalla **Diagnóstico** (`manage_options`): “Tu conexión” (IP detectada, `REMOTE_ADDR`, cabeceras de proxy y de país con si se tienen en cuenta o por qué se ignoran, fuente y respaldo, país resuelto y tiempo, sin usar la caché), “Probar una IP o un país” (resolución sin leer ni escribir la caché y, para cada regla, si redirige, permanece, no tiene destino o el destino no está publicado) y “Estado” (fuente, último error de la API, base local y su antigüedad, actualización automática, modo de caché, código de redirección, modo de prueba, parámetros, proxies, estadísticas) ([#21](https://github.com/fabiomb/f-country-redirect/issues/21)).
- Estadísticas opcionales (ajuste `stats_enabled`, desactivado por defecto): redirecciones emitidas por regla × país × día, sin IPs, en la opción `fcr_stats` (sin autoload) con 90 días de historia; se cuentan en modo Servidor y en el endpoint REST cuando devuelve un destino, nunca las visitas simuladas. Con object cache persistente se acumulan y se escriben como máximo cada 5 minutos. Tabla de los últimos 30 días y botón “Reiniciar estadísticas” ([#21](https://github.com/fabiomb/f-country-redirect/issues/21)).
- `FCR_Redirect_Engine::explain()`: qué hace una regla para un país (`redirect`, `stay`, `none`, `unavailable`) sin depender de la request; `resolve()` lo usa ([#21](https://github.com/fabiomb/f-country-redirect/issues/21)).

### Cambiado

- La desinstalación borra también `fcr_stats` y el grupo `fcr_stats` del object cache ([#21](https://github.com/fabiomb/f-country-redirect/issues/21)).

## [1.8.0] - 2026-10-01

### Agregado

- Actualización automática de la base local con WP-Cron (evento `fcr_db_auto_update`): ajuste **Actualización automática de la base local** (`auto_update`: `weekly` por defecto, `daily` u `off`). Solo actúa con una fuente local (o una fuente de respaldo local del proveedor servidor / CDN) y su credencial cargada. La próxima ejecución es un intervalo después de la última descarga; el evento se reprograma al guardar Ajustes, al activar el plugin y después de cada descarga, y se borra al desactivar o desinstalar ([#20](https://github.com/fabiomb/f-country-redirect/issues/20)).
- El resultado de la última ejecución automática se guarda en `fcr_db_auto_update_last` (sin autoload) y la pantalla Base de datos muestra el intervalo, la próxima ejecución y ese resultado ([#20](https://github.com/fabiomb/f-country-redirect/issues/20)).
- Avisos en las pantallas del plugin cuando la última actualización automática falló o la base tiene más de 30 días (licencia de GeoLite2) ([#20](https://github.com/fabiomb/f-country-redirect/issues/20)).
- Programación `weekly` propia si WordPress no la trae (anterior a 5.4) ([#20](https://github.com/fabiomb/f-country-redirect/issues/20)).

### Cambiado

- La descarga manual y la automática comparten el bloqueo `fcr_db_updating` (`FCR_Local_Db::update_with_lock()`): una automática con una descarga en curso se omite, y si falla se conserva la base anterior ([#20](https://github.com/fabiomb/f-country-redirect/issues/20)).
- La desinstalación borra también `fcr_db_auto_update_last` y el evento de WP-Cron ([#20](https://github.com/fabiomb/f-country-redirect/issues/20)).

## [1.7.0] - 2026-10-01

### Agregado

- Código de redirección `307` (temporal, conserva el método HTTP), además de `302` (por defecto) ([#25](https://github.com/fabiomb/f-country-redirect/issues/25)).
- Las redirecciones del modo Servidor envían `X-Redirect-By: F Country Redirect` (parámetro `x_redirect_by` de `wp_redirect()`), para identificarlas en logs y herramientas de depuración ([#25](https://github.com/fabiomb/f-country-redirect/issues/25)).

### Cambiado

- `301` queda como opción **avanzada, no recomendada**, con una advertencia visible en Ajustes: los navegadores y CDNs pueden cachear un 301 y aplicarlo a visitantes de otros países, y los buscadores entienden que la página origen dejó de existir. Las instalaciones que ya lo usaban lo conservan, pero ven un aviso en las pantallas del plugin que recomienda 302 ([#25](https://github.com/fabiomb/f-country-redirect/issues/25)).
- Un valor guardado que no sea 301, 302 o 307 se trata como 302 ([#25](https://github.com/fabiomb/f-country-redirect/issues/25)).

## [1.6.1] - 2026-10-01

### Corregido

- Los selectores de página **destino** (destino por defecto y grupos) solo ofrecen páginas publicadas; el de página origen sigue ofreciendo todos los estados. Redirigir al público a un borrador, una página programada o privada daba un 404 o exponía su URL. El endpoint `fcr_search_pages` acepta `context=destination` (seguimiento de [#17](https://github.com/fabiomb/f-country-redirect/issues/17)).
- En ejecución, un destino que es una página no publicada (o que ya no existe) no redirige: el visitante se queda en la página origen. Cubre páginas que se despublican después de guardar la regla (seguimiento de [#17](https://github.com/fabiomb/f-country-redirect/issues/17)).

### Agregado

- Aviso al guardar una regla cuando una página destino no está publicada o no existe (seguimiento de [#17](https://github.com/fabiomb/f-country-redirect/issues/17)).

## [1.6.0] - 2026-10-01

### Rendimiento

- La pantalla Reglas ya no genera una lista completa de páginas (`wp_dropdown_pages()`) por cada campo (origen, destino por defecto, cada grupo y la plantilla de grupo nuevo): en sitios con miles de páginas eran varios MB de HTML y una consulta por lista. Ahora cada campo es un buscador liviano y solo se carga el título de la página elegida ([#17](https://github.com/fabiomb/f-country-redirect/issues/17)).

### Agregado

- Selector de páginas con búsqueda (combobox accesible, JavaScript sin jQuery): buscá por título o ID (también `#ID`), hasta 20 resultados con estado si no está publicada, espera de 250 ms entre teclas, manejo con teclado (flechas, Enter, Escape) y lector de pantalla (`aria-activedescendant`, región `aria-live`). Funciona en los grupos agregados desde la plantilla. Los campos ocultos conservan los nombres de siempre (`source_id`, `default_page`, `fcr_page[]`), así el guardado de reglas no cambia ([#17](https://github.com/fabiomb/f-country-redirect/issues/17)).
- Endpoint `admin-ajax.php?action=fcr_search_pages` (`q`, `post_type` —por ahora solo `page`, preparado para otros tipos—, `nonce`), que requiere el permiso de edición del tipo de contenido (`edit_pages`) y devuelve `id`, `title`, `status`, `status_label` y `permalink` ([#17](https://github.com/fabiomb/f-country-redirect/issues/17)).

## [1.5.0] - 2026-10-01

### Agregado

- Nueva fuente de datos **País provisto por el servidor / CDN (Cloudflare, GeoIP)** (`server_header`): usa el país que ya resolvió la infraestructura, sin API, sin base local y sin caché. Lee `CF-IPCountry` y después una variable de `$_SERVER` configurable (también con el prefijo `REDIRECT_` que agrega Apache tras reescribir a `index.php`) ([#16](https://github.com/fabiomb/f-country-redirect/issues/16)).
- Ajuste **Variable del servidor** (`server_country_var`, por defecto `GEOIP_COUNTRY_CODE`; ejemplos `MM_COUNTRY_CODE`, `HTTP_X_COUNTRY_CODE`). Solo acepta `[A-Z0-9_]`: un nombre inválido se rechaza al guardar, se mantiene el anterior y se muestra un aviso ([#16](https://github.com/fabiomb/f-country-redirect/issues/16)).
- Ajuste **Fuente de respaldo** (`server_header_fallback`: ninguna, ipinfo API, base local ipinfo o MaxMind) para cuando el servidor no informa un país válido; usa la caché normal. Con una base local de respaldo, la pantalla Base de datos permite descargarla ([#16](https://github.com/fabiomb/f-country-redirect/issues/16)).
- “Estado de la fuente” muestra qué país y variable recibió la página de administración, o por qué se ignoró una cabecera, y la fuente de respaldo ([#16](https://github.com/fabiomb/f-country-redirect/issues/16)).
- Documentación: cómo activar IP Geolocation en Cloudflare y ejemplos de nginx `geoip2` y Apache `mod_maxminddb` ([#16](https://github.com/fabiomb/f-country-redirect/issues/16)).

### Seguridad

- Las cabeceras HTTP de país (`CF-IPCountry` y variables `HTTP_*`) solo se aceptan si la conexión viene de un rango de Cloudflare o, con “Confiar en cabeceras de proxy” activo, de un proxy de confianza; las variables que define el servidor web (`GEOIP_*`, `MM_*`) no las puede enviar el visitante. Se ignoran `XX`, `T1` (Tor) y otros pseudo-códigos ([#16](https://github.com/fabiomb/f-country-redirect/issues/16)).

### Cambiado

- La pantalla Base de datos y el aviso de errores de la API siguen a la fuente de respaldo cuando la fuente es el servidor / CDN; los textos ya no asumen que la única fuente sin base local es la API ([#16](https://github.com/fabiomb/f-country-redirect/issues/16)).

## [1.4.0] - 2026-10-01

### Rendimiento

- Modo cliente: el script de redirección se imprime **inline al principio del `<head>`** (`wp_head`, prioridad 1, `<script id="f-country-redirect-js">`) en lugar de encolarse como archivo en el footer, así la consulta al endpoint REST arranca antes de cargar los estilos y scripts del tema y sin una descarga extra. `public/assets/f-country-redirect.js` sigue siendo la única fuente: se lee y se imprime precedido de la configuración ([#15](https://github.com/fabiomb/f-country-redirect/issues/15)).
- La consulta al endpoint usa `fetch` con `cache: 'no-store'` y `credentials: 'same-origin'` ([#15](https://github.com/fabiomb/f-country-redirect/issues/15)).

### Agregado

- Ajuste **Anti-parpadeo (modo Cliente)**, activado por defecto: oculta la página (`html.fcr-pending { visibility: hidden }`) hasta que llega la respuesta; si hay destino sigue oculta mientras navega, y se muestra si no hay destino, ante cualquier error (red, respuesta inválida, error de JavaScript), al volver desde el back/forward cache o tras el tiempo máximo. El estilo lo agrega el script, así sin JavaScript nunca se oculta ([#15](https://github.com/fabiomb/f-country-redirect/issues/15)).
- Ajuste **Mostrarla igual después de** (`anti_flicker_timeout`): tiempo máximo del anti-parpadeo en milisegundos, 1500 por defecto, limitado a 300-5000 ([#15](https://github.com/fabiomb/f-country-redirect/issues/15)).

### Cambiado

- La pantalla Ajustes y la documentación aclaran que el modo Cliente depende de JavaScript y que, para el requisito estricto de que ningún visitante vea el contenido de otro mercado, el modo Servidor es el único que no se puede evitar. La documentación explica cómo excluir el script de los plugins que retrasan JavaScript ([#15](https://github.com/fabiomb/f-country-redirect/issues/15)).

## [1.3.0] - 2026-10-01

### Rendimiento

- Con base local (ipinfo o MaxMind) el resultado IP → país ya no se guarda en transients: sin object cache persistente cada consulta lee el archivo MMDB (más barato que las 2 filas de `wp_options` por visitante nuevo) y no se escribe nada en la base de datos; con object cache persistente se usa `wp_cache_set()` en el grupo `fcr_geo` con el TTL configurado ([#14](https://github.com/fabiomb/f-country-redirect/issues/14)).
- Con la API de ipinfo se usa el object cache persistente cuando existe y, si no, transients como antes (los errores se siguen cacheando como máximo 60 segundos) ([#14](https://github.com/fabiomb/f-country-redirect/issues/14)).
- Caché estática por request: varias consultas de la misma IP en una request no repiten el lookup ([#14](https://github.com/fabiomb/f-country-redirect/issues/14)).

### Agregado

- Generación de caché (opción `fcr_cache_gen`, autoload) incluida en las claves `fcr_geo_<gen>_<md5>`: se incrementa al cambiar la fuente de datos y después de actualizar o borrar la base local, así las respuestas anteriores se ignoran ([#14](https://github.com/fabiomb/f-country-redirect/issues/14)).
- Descripción del ajuste “Caché de IP → País” explicando dónde se guarda según la fuente ([#14](https://github.com/fabiomb/f-country-redirect/issues/14)).

### Cambiado

- La desinstalación borra también `fcr_cache_gen` y vacía el grupo `fcr_geo` del object cache cuando este lo permite ([#14](https://github.com/fabiomb/f-country-redirect/issues/14)).

## [1.2.0] - 2026-10-01

### Rendimiento

- El lector MMDB (`FCR_Mmdb_Reader`) ya no carga el archivo completo en memoria: mantiene el archivo abierto y lee bajo demanda (`fseek`/`fread`) los nodos del árbol y los datos de cada consulta, con una caché de bloques de 4 KB (máximo 128 KB). Con la base `country_asn.mmdb` (24 MB), abrir y resolver una IP pasa de ~9 ms y +24 MB de memoria a ~1 ms y +0,3 MB; el lookup en sí sigue en ~0,05 ms ([#13](https://github.com/fabiomb/f-country-redirect/issues/13)).
- Los metadatos se buscan solo en los últimos 128 KB del archivo, así las pantallas Ajustes y Base de datos ya no leen la base entera para mostrar tipo y fecha ([#13](https://github.com/fabiomb/f-country-redirect/issues/13)).
- El nodo de inicio de IPv4 dentro de un árbol IPv6 se calcula una sola vez por lector ([#13](https://github.com/fabiomb/f-country-redirect/issues/13)).

### Corregido

- Robustez ante archivos dañados: lecturas fuera del archivo, punteros en bucle o anidación excesiva, mapas o cadenas con tamaños imposibles y claves que no son texto devuelven “sin país” en lugar de colgarse o dar un error fatal ([#13](https://github.com/fabiomb/f-country-redirect/issues/13)).
- Una consulta IPv6 sobre una base solo IPv4 devuelve “sin país” en lugar de recorrer el árbol con bits de más ([#13](https://github.com/fabiomb/f-country-redirect/issues/13)).
- Los enteros `uint64`/`uint128` se devuelven como texto decimal, sin desbordar el entero de PHP ([#13](https://github.com/fabiomb/f-country-redirect/issues/13)).
- La validación de la base descargada también hace una consulta de prueba (`8.8.8.8` debe devolver un país): un archivo que se puede leer pero no tiene países (dañado o solo ASN) se rechaza y se conserva la base anterior ([#13](https://github.com/fabiomb/f-country-redirect/issues/13)).
- Al reemplazar o borrar la base se cierra antes el archivo abierto y, en Windows, el reemplazo se reintenta unos 2 segundos si otra request todavía lo tiene abierto ([#13](https://github.com/fabiomb/f-country-redirect/issues/13)).

## [1.1.12] - 2026-10-01

### Cambiado

- Documentación actualizada: archivo MMDB por defecto de ipinfo (`country_asn.mmdb`; `country.mmdb` ya no está disponible para cuentas nuevas), nota de rendimiento corregida (la base por defecto pesa ~24 MB y se carga entera en memoria, en revisión en #13), ajustes nuevos (proxies de confianza, conservar parámetros, exclusión de usuarios que pueden editar la página), detalle del endpoint REST, resumen de seguridad y tabla de constantes y filtros ([#12](https://github.com/fabiomb/f-country-redirect/issues/12)).
- `readme.txt`: “Tested up to: 7.1” y versión sincronizada en el encabezado del plugin, `FCR_VERSION`, `Stable tag` y la documentación ([#12](https://github.com/fabiomb/f-country-redirect/issues/12)).
- Comentario corregido sobre el tamaño de la base en `FCR_Mmdb_Reader` ([#12](https://github.com/fabiomb/f-country-redirect/issues/12)).

### Agregado

- Carpeta `languages/` para las traducciones del text domain `f-country-redirect` (declarada en `Domain Path`); todavía sin archivo `.pot` ([#12](https://github.com/fabiomb/f-country-redirect/issues/12)).

## [1.1.11] - 2026-10-01

### Corregido

- Pantalla Base de datos: el botón “Borrar base local” ahora muestra el error (respuesta fallida o problema de red) y se vuelve a habilitar, en lugar de recargar la página sin avisar ([#11](https://github.com/fabiomb/f-country-redirect/issues/11)).
- La descarga de la base usa un bloqueo (`fcr_db_updating`, 10 minutos) para que no corran dos descargas a la vez ni se borre la base durante una descarga; el bloqueo se libera siempre al terminar, con éxito o con error ([#11](https://github.com/fabiomb/f-country-redirect/issues/11)).
- La descarga intenta quitar el límite de tiempo de PHP y sube el límite de memoria al de administración (`wp_raise_memory_limit( 'admin' )`) ([#11](https://github.com/fabiomb/f-country-redirect/issues/11)).

### Cambiado

- La barra de progreso falsa (fija en 50 %) se reemplazó por una barra indeterminada animada con el estado en texto (`aria-live`), que respeta `prefers-reduced-motion` ([#11](https://github.com/fabiomb/f-country-redirect/issues/11)).

## [1.1.10] - 2026-10-01

### Corregido

- Las reglas se validan al guardar en lugar de descartar en silencio los códigos o grupos inválidos. Errores que impiden guardar (el formulario vuelve con los valores cargados): falta la página origen, códigos de país que no son ISO 3166-1 (con sugerencias como `UK` → `GB` y `EL` → `GR`), grupos con países sin destino o con destino sin países, y el mismo país en dos grupos ([#10](https://github.com/fabiomb/f-country-redirect/issues/10)).

### Agregado

- Avisos al guardar: otra regla activa con la misma página origen (indica cuál se aplica) y posibles ciclos de redirección entre reglas con destinos internos, por país. Un destino igual a la página origen sigue siendo válido y significa “permanecer” ([#10](https://github.com/fabiomb/f-country-redirect/issues/10)).
- Clase `FCR_Countries` con la lista ISO 3166-1 alfa-2 completa (nombres en español, más `XK` para Kosovo), validación y sugerencias ([#10](https://github.com/fabiomb/f-country-redirect/issues/10)).

## [1.1.9] - 2026-10-01

### Corregido

- Con “Tu página de inicio muestra: tus últimas entradas”, la portada ya no se toma como la página guardada en `page_on_front` (un valor viejo de cuando había una portada estática), así no se aplica por error la regla de esa página en la home ([#9](https://github.com/fabiomb/f-country-redirect/issues/9)).

## [1.1.8] - 2026-10-01

### Corregido

- Las vistas previas y el Personalizador ya no redirigen (modo servidor) ni encolan el script (modo cliente), así los editores pueden previsualizar la página origen ([#8](https://github.com/fabiomb/f-country-redirect/issues/8)).

### Cambiado

- La exclusión “No redirigir a administradores” ahora excluye a cualquier usuario que pueda editar la página origen (`edit_post`): editores, administradores y su autor. Se mantiene la clave de ajuste `skip_logged_in` y se renombró la etiqueta ([#8](https://github.com/fabiomb/f-country-redirect/issues/8)).

### Agregado

- Filtro `fcr_skip_visitor` (`bool $skip`, `int $page_id`) para ajustar la exclusión de visitantes ([#8](https://github.com/fabiomb/f-country-redirect/issues/8)).

## [1.1.7] - 2026-10-01

### Corregido

- Los errores de la API de ipinfo (fallo de conexión, timeout o HTTP distinto de 200, por ejemplo `429`) ya no se cachean como “sin país” durante todo el TTL: se cachean como máximo 60 segundos. Una respuesta `200` sin país (IP privada o desconocida) sigue usando el TTL normal ([#7](https://github.com/fabiomb/f-country-redirect/issues/7)).

### Rendimiento

- Timeout de la API reducido de 5 a 2 segundos (filtrable con `fcr_ipinfo_timeout`) ([#7](https://github.com/fabiomb/f-country-redirect/issues/7)).
- Circuit breaker: tras 5 errores consecutivos no se llama a la API durante 5 minutos; una consulta exitosa reinicia el contador ([#7](https://github.com/fabiomb/f-country-redirect/issues/7)).

### Agregado

- El último error de la API se guarda en la opción `fcr_provider_error` (código, mensaje sin token ni query string, fecha) y se muestra en “Estado de la fuente” y como aviso en las pantallas del plugin, con pistas para `401`/`403` (token) y `429` (cuota) ([#7](https://github.com/fabiomb/f-country-redirect/issues/7)).
- Interfaz opcional `FCR_Provider_Error_Aware` (`last_error()`) para que una fuente distinga “sin país” de un error, sin romper la interfaz `FCR_Provider` ([#7](https://github.com/fabiomb/f-country-redirect/issues/7)).

## [1.1.6] - 2026-10-01

### Corregido

- La redirección ya no pierde los parámetros de la URL del visitante (`utm_*`, `gclid`, etc.). En modo servidor se agregan al destino a partir del query string crudo (se preserva la codificación original y las claves tipo `a[]` se comparan por su clave base); en modo cliente el script los combina con `URLSearchParams` y conserva el `#hash`. Se omiten `fcr_country`, las variables de ruteo de WordPress (por ejemplo `page_id` con permalinks planos) y las claves que el destino ya tiene ([#6](https://github.com/fabiomb/f-country-redirect/issues/6)).

### Agregado

- Ajuste “Conservar parámetros de la URL (utm_*, gclid…) al redirigir”, activado por defecto, y helper `FCR_Redirect_Engine::with_query()` ([#6](https://github.com/fabiomb/f-country-redirect/issues/6)).

## [1.1.5] - 2026-10-01

### Seguridad

- Con “Confiar en proxy” activo, las cabeceras de proxy solo se usan si `REMOTE_ADDR` es un proxy de confianza; si no, se ignoran y se usa la IP de la conexión. Antes cualquier visitante podía falsear su país enviando `X-Forwarded-For` o `CF-Connecting-IP` ([#5](https://github.com/fabiomb/f-country-redirect/issues/5)).
- `CF-Connecting-IP` solo se acepta cuando la conexión viene de un rango de Cloudflare, y `X-Forwarded-For` se recorre de derecha a izquierda devolviendo la primera IP que no sea un proxy de confianza ([#5](https://github.com/fabiomb/f-country-redirect/issues/5)).

### Agregado

- Ajustes “Proxies de confianza”: rangos de Cloudflare (filtrables con `fcr_cloudflare_ranges`), redes privadas/locales y una lista propia de IPs o rangos CIDR IPv4/IPv6; las entradas inválidas se descartan al guardar ([#5](https://github.com/fabiomb/f-country-redirect/issues/5)).
- Helper `FCR_Geolocation::cidr_match()` / `ip_in_ranges()` para comparar IPs contra rangos CIDR IPv4 e IPv6 ([#5](https://github.com/fabiomb/f-country-redirect/issues/5)).

## [1.1.4] - 2026-10-01

### Seguridad

- La descarga de la base local ya no reintenta automáticamente con `sslverify=false` ante un error de certificado. Solo lo hace si `wp_get_environment_type()` es `local` o si se define `FCR_ALLOW_INSECURE_DOWNLOAD`; en cualquier otro caso devuelve el error SSL con la sugerencia de actualizar el CA bundle (`curl.cainfo` / `openssl.cafile`) ([#4](https://github.com/fabiomb/f-country-redirect/issues/4)).

### Agregado

- Cuando la base se descarga sin verificar SSL, el mensaje de éxito lo indica: “(descargada sin verificar SSL)”, y la pantalla Base de datos muestra el mensaje antes de recargar ([#4](https://github.com/fabiomb/f-country-redirect/issues/4)).

## [1.1.3] - 2026-10-01

### Seguridad

- La base MMDB descargada ya no se puede bajar desde la web: el directorio de datos incluye un `.htaccess` que deniega todo acceso (Apache 2.2 y 2.4) y un `index.php`, que se recrean si faltan al descargar la base o al abrir la pestaña Base de datos ([#3](https://github.com/fabiomb/f-country-redirect/issues/3)).
- El archivo se guarda con un nombre no adivinable (`db-<aleatorio>.mmdb`, opción `fcr_db_filename`); el `db.mmdb` de versiones anteriores se renombra automáticamente. Los archivos temporales usan el mismo prefijo aleatorio ([#3](https://github.com/fabiomb/f-country-redirect/issues/3)).

### Agregado

- Constante `FCR_DATA_DIR` para guardar la base en un directorio propio (por ejemplo, fuera del docroot) y snippet de Nginx en la documentación ([#3](https://github.com/fabiomb/f-country-redirect/issues/3)).

### Corregido

- La desinstalación borra también los archivos ocultos (`.htaccess`) para poder eliminar el directorio, borra la opción `fcr_db_filename` y respeta `FCR_DATA_DIR` (ahí solo borra los archivos propios del plugin) ([#3](https://github.com/fabiomb/f-country-redirect/issues/3)).

## [1.1.2] - 2026-10-01

### Corregido

- Modo cliente: el script de redirección se encola en todas las páginas origen de una regla sin importar quién genere el HTML cacheado. Antes, si un bot o un administrador generaba la caché, la página quedaba sin script y ningún visitante era redirigido ([#2](https://github.com/fabiomb/f-country-redirect/issues/2)).
- Modo cliente: el país simulado (`fcr_country`) ya no se inyecta en el HTML; el script lo lee de la URL del navegador y lo reenvía al endpoint REST ([#2](https://github.com/fabiomb/f-country-redirect/issues/2)).
- El endpoint REST aplica las mismas exclusiones que el modo servidor (bots y administradores, salvo con país simulado); los administradores se detectan por la cookie de sesión aunque la llamada no lleve nonce ([#2](https://github.com/fabiomb/f-country-redirect/issues/2)).
- Todas las respuestas del endpoint REST, incluidas las tempranas, se envían con `Cache-Control: no-store, max-age=0` y los encabezados no-cache de WordPress, para que ningún CDN guarde un `{"redirect":null}` ([#2](https://github.com/fabiomb/f-country-redirect/issues/2)).

## [1.1.1] - 2026-10-01

### Corregido

- La prevención de loops ahora compara el destino contra la URL canónica de la página origen (host, ruta y query string normalizados, ignorando scheme, puertos por defecto, barra final, fragmento y `fcr_country`) en lugar de solo la ruta de la URL actual. Ya no se bloquean redirecciones legítimas a otro dominio con la misma ruta (por ejemplo, home → `https://example.com.ar/`), las redirecciones entre páginas funcionan con permalinks planos (`?page_id=N`) y en modo cliente un destino que apunta a la misma página origen ya no provoca un loop infinito de `location.replace` ([#1](https://github.com/fabiomb/f-country-redirect/issues/1)).

## [1.1.0] - 2026-08-10

- Versión base: fuentes ipinfo API, ipinfo MMDB local y MaxMind GeoLite2 MMDB local; modos servidor y cliente; modo de prueba.

## [1.0.0]

- Versión inicial.
