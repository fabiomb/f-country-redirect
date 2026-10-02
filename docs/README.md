# F Country Redirect

Redirección de visitantes por país detectado a partir de su IP, con reglas por página y compatibilidad con plugins de caché.

- **Autor:** Fabio Baccaglioni · https://www.fabio.com.ar · fabiomb@gmail.com
- **Versión:** 1.15.0
- **Licencia:** MIT

---

## 1. Instalación

1. La carpeta del plugin debe estar en `wp-content/plugins/f-country-redirect`.
2. En el panel de WordPress, entrá en **Plugins** y activá **F Country Redirect**.
3. Al activarse se cargan los ajustes por defecto (el plugin queda **desactivado** hasta que lo actives en Ajustes). No se crea ninguna tabla en la base de datos.

## 2. Configuración

Menú lateral **F Country Redirect**, con cuatro pestañas (Reglas, Ajustes, Base de datos y Diagnóstico):

### 2.1 Ajustes

| Opción | Descripción |
| --- | --- |
| **Activación** | Interruptor general del redireccionamiento. |
| **Fuente de datos** | `ipinfo.io (API)`, `ipinfo.io (base local MMDB)`, `MaxMind GeoLite2 (base local MMDB)` o `País provisto por el servidor / CDN (Cloudflare, GeoIP)` (ver 2.4). |
| **Variable del servidor** | Solo para “País provisto por el servidor / CDN”: variable de `$_SERVER` que se lee después de `CF-IPCountry`. Por defecto `GEOIP_COUNTRY_CODE`; ejemplos `MM_COUNTRY_CODE`, `HTTP_X_COUNTRY_CODE`. Solo mayúsculas, números y `_`: un nombre inválido se rechaza al guardar y se mantiene el anterior. |
| **Fuente de respaldo** | Solo para “País provisto por el servidor / CDN”: `Ninguna` (por defecto: sin país del servidor no se redirige), `ipinfo.io (API)`, `ipinfo.io (base local MMDB)` o `MaxMind GeoLite2 (base local MMDB)`. |
| **Token ipinfo.io** | Token de ipinfo. Sirve para el modo API **y** para descargar el MMDB de ipinfo. Se obtiene en `ipinfo.io/account`. |
| **Archivo MMDB de ipinfo.io** | Archivo MMDB descargable. Por defecto `country_asn.mmdb` (base gratuita vigente, ~24 MB, incluye ASN). `country.mmdb` ya no está disponible para cuentas nuevas; también se admite `ipinfo_lite.mmdb`. Solo se aceptan archivos `.mmdb` (un valor viejo `.csv` se reemplaza por `country_asn.mmdb`). |
| **MaxMind License Key** | License key gratuita de tu cuenta MaxMind (GeoLite2). Se obtiene en `account.maxmind.com`. |
| **Edición MaxMind** | Edition ID a descargar. Por defecto `GeoLite2-Country`. |
| **Actualización automática de la base local** | `Semanal` (por defecto), `Diaria` o `Desactivada`. Vuelve a descargar la base con WP-Cron (ver 2.2). |
| **Modo de caché** | `Servidor` (redirección PHP) o `Cliente` (JS + REST, para plugins de caché; ver sección 4). Solo el modo Servidor no se puede evitar desactivando JavaScript. |
| **Anti-parpadeo (modo Cliente)** | Activado por defecto. Oculta la página origen hasta saber si hay que redirigir; se muestra igual si no hay destino, ante cualquier error o tras el tiempo máximo (1500 ms por defecto, entre 300 y 5000). Ver sección 4. |
| **Caché de IP → País** | Segundos que se cachea el resultado de una IP. Dónde se guarda depende de la fuente (ver “Caché IP → País” en la sección 3). Los errores de la API se cachean como máximo 60 segundos. `0` desactiva la caché persistente. |
| **Código de redirección** | `302` (temporal, por defecto y recomendado), `307` (temporal, conserva el método HTTP) o `301` (permanente, **avanzado**). Una redirección que depende del país del visitante no es permanente: los navegadores y CDNs pueden cachear un `301` y aplicarlo a visitantes de otros países, y los buscadores entienden que la página origen dejó de existir. Las instalaciones que ya usaban `301` lo conservan, pero ven un aviso en las pantallas del plugin. Toda redirección del modo Servidor se envía con los encabezados no-cache de WordPress y `X-Redirect-By: F Country Redirect`. |
| **Confiar en proxy** | Usa cabeceras `CF-Connecting-IP` / `X-Forwarded-For` / `X-Real-IP` (activá solo detrás de Cloudflare o proxy propio). Las cabeceras solo se aceptan si la conexión viene de un **proxy de confianza**. |
| **Proxies de confianza** | Qué se considera proxy de confianza: rangos de **Cloudflare** (activado por defecto, filtrable con `fcr_cloudflare_ranges`), redes **privadas/locales** (10/8, 172.16/12, 192.168/16, 127/8, ::1, fc00::/7, fe80::/10; activado por defecto) y una lista propia de IPs o rangos CIDR (IPv4/IPv6, uno por línea o separados por coma). |
| **No redirigir a usuarios que pueden editar la página** | Los usuarios que pueden editar la página origen (editores, administradores, su autor) la navegan sin ser redirigidos. Las vistas previas y el Personalizador nunca redirigen. Filtro `fcr_skip_visitor` (`bool $skip`, `int $page_id`) para ajustar la exclusión. |
| **No redirigir a bots** | Evita redirigir crawlers (SEO / previews). |
| **Conservar parámetros de la URL** | Activado por defecto. Al redirigir se agregan al destino los parámetros de la URL del visitante (`utm_*`, `gclid`, etc.), salvo `fcr_country`, las variables de ruteo de WordPress (por ejemplo `page_id` con permalinks planos) y los que el destino ya tenga (gana el valor del destino). En modo Cliente lo hace el script en el navegador y también conserva el `#hash`. |
| **hreflang automático** | Desactivado por defecto. Imprime enlaces `hreflang` entre la página origen y sus destinos, con **Idioma por defecto** opcional (ver 2.6). |
| **Estadísticas** | Desactivado por defecto. Cuenta las redirecciones emitidas por regla, país y día, sin IPs (ver 2.5). |
| **Modo de prueba** | Permite simular el país con `?fcr_country=XX` en la URL (ver sección 3.1). |

> **Seguridad:** activá "Confiar en proxy" únicamente si tu sitio está realmente detrás de un proxy confiable. Aun activado, si la conexión (`REMOTE_ADDR`) no viene de un proxy de confianza se ignoran todas las cabeceras, así nadie puede falsear su país enviándolas directamente. `CF-Connecting-IP` solo se acepta desde IPs de Cloudflare; en `X-Forwarded-For` se toma la primera IP no confiable recorriendo la lista **de derecha a izquierda** (las entradas de la izquierda las puede inventar el cliente).

### 2.2 Base de datos (fuentes locales)

Aplica cuando la **Fuente de datos** es `ipinfo.io (base local MMDB)` o `MaxMind GeoLite2 (base local MMDB)`, o cuando es `País provisto por el servidor / CDN` con una de ellas como **fuente de respaldo**.

1. Cargá la credencial correspondiente en Ajustes (token de ipinfo o license key de MaxMind).
2. En **Base de datos**, hacé clic en **Descargar base**.
3. El plugin descarga el archivo (`.mmdb` de ipinfo o `.tar.gz` de MaxMind), lo prepara y lo **guarda en disco** (`wp-content/uploads/f-country-redirect/db-<aleatorio>.mmdb`, ver “Protección del archivo” más abajo). **No se importa nada a MySQL**: las consultas se hacen leyendo el archivo directamente.
4. Podés ver la fuente activa, el tamaño y la fecha de compilación de la base, o **Borrar base local**.

Mientras se descarga, la pantalla muestra una barra animada (la descarga no informa porcentaje) y el resultado al terminar. Solo puede haber **una descarga a la vez**: si se inicia otra (doble clic u otra pestaña), o se intenta borrar la base durante la descarga, se rechaza con el mensaje “Ya hay una actualización en curso”. El bloqueo se libera al terminar, con éxito o con error (y expira solo a los 10 minutos si el proceso se corta).

**Actualizar la base:** usá el botón **Actualizar base ahora** cuando quieras refrescar los datos (ipinfo y GeoLite2 se actualizan seguido). Vuelve a descargar y reemplaza el archivo anterior de forma atómica.

**Actualización automática (WP-Cron):** con **Ajustes → Actualización automática de la base local** en `Semanal` (por defecto) o `Diaria`, el evento `fcr_db_auto_update` vuelve a descargar la base. Solo actúa si la fuente activa es local (o es “País provisto por el servidor / CDN” con una fuente de respaldo local) y su token / license key está cargado; si no, no se programa.

- La próxima ejecución es un intervalo después de la última descarga (o a los 10 minutos si nunca se descargó o está vencida). Se reprograma al guardar Ajustes, al activar el plugin y después de cada descarga, manual o automática; se borra al desactivar o desinstalar el plugin.
- Usa el mismo bloqueo que el botón (`fcr_db_updating`): si hay una descarga en curso, la automática se omite. Si falla, **se sigue usando la base anterior** (el archivo solo se reemplaza después de validar el nuevo).
- El resultado de la última ejecución automática (fecha, éxito u omisión y mensaje) se guarda en la opción `fcr_db_auto_update_last` (sin autoload) y se muestra en **Base de datos**, junto con la próxima ejecución.
- Las pantallas del plugin muestran un aviso si la última automática falló o si la base tiene **más de 30 días** (la licencia de GeoLite2 exige no usar datos más viejos).
- WP-Cron depende de las visitas: en sitios con poco tráfico o con `DISABLE_WP_CRON`, configurá un cron real del sistema que llame a `wp-cron.php`.
- Si borrás la base con la actualización automática activa, se vuelve a descargar en la próxima ejecución: desactivala si no querés que pase.

> **Rendimiento:** la base por defecto de ipinfo (`country_asn.mmdb`) pesa **~24 MB** porque incluye ASN; `GeoLite2-Country.mmdb` de MaxMind es solo de país (~5-10 MB). El tamaño no afecta a las visitas: el lector abre el archivo y lee **bajo demanda** (`fseek`/`fread`) solo los nodos del árbol y los datos de la IP consultada, con una pequeña caché de bloques de 4 KB (máximo 128 KB). Los metadatos se buscan solo en los últimos 128 KB del archivo. Abrir la base y resolver una IP cuesta del orden de 1 ms y menos de 1 MB de memoria (antes: el archivo entero en memoria, ~24 MB y ~10-16 ms por request).

> **Validación al descargar:** además de comprobar que el archivo sea un MMDB válido, se verifica que resuelva el país de `8.8.8.8`. Si no lo hace (archivo dañado o una base sin país, por ejemplo solo ASN), la descarga se rechaza y se conserva la base anterior. En Windows, si otra request tiene la base abierta justo al reemplazarla, el reemplazo se reintenta durante unos 2 segundos.

> **SSL:** la descarga verifica siempre el certificado del servidor. Si falla (típico en XAMPP o servidores sin CA bundle actualizado), el plugin muestra el error con la sugerencia de actualizar el CA bundle o configurar `curl.cainfo` / `openssl.cafile` en `php.ini`. Solo reintenta **sin verificar SSL** cuando el entorno es `local` (`wp_get_environment_type()`) o si definís `define( 'FCR_ALLOW_INSECURE_DOWNLOAD', true );` en `wp-config.php`, bajo tu responsabilidad; en ese caso el mensaje de éxito avisa “(descargada sin verificar SSL)”.

> **MaxMind** se entrega como `.tar.gz` y requiere la extensión **Phar** de PHP para extraer el `.mmdb`. Ambas fuentes cubren **IPv4 e IPv6**.

El modo **ipinfo.io (API)** no requiere descargar base: consulta en tiempo real. La base local conviene cuando querés **muchos más hits sin impactar el uso de API**.

#### Errores de la API de ipinfo

- Cada consulta tiene un timeout de **2 segundos** (filtrable con `fcr_ipinfo_timeout`).
- Una respuesta `200` sin país (IP privada o desconocida) se cachea el tiempo normal. Un **error** (sin conexión, timeout o HTTP distinto de 200, por ejemplo `429` por cuota) se cachea solo **60 segundos** (o el TTL configurado si es menor), para reintentar pronto.
- Tras **5 errores seguidos** se abre un *circuit breaker*: durante **5 minutos** no se llama a la API y no se redirige por país. Una consulta exitosa reinicia el contador.
- El último error (código y mensaje, nunca el token) se guarda en la opción `fcr_provider_error` y se muestra en **Ajustes → Estado de la fuente** y como aviso en las pantallas del plugin, con una pista si es `401`/`403` (token) o `429` (cuota). Se borra solo con la siguiente consulta exitosa.

#### Protección del archivo

La base descargada (~5-25 MB) no debe poder bajarse desde la web:

- El archivo se guarda con un **nombre no adivinable** (`db-<12 caracteres aleatorios>.mmdb`, guardado en la opción `fcr_db_filename`). Al actualizar desde una versión anterior, el viejo `db.mmdb` se renombra automáticamente.
- El directorio incluye un **`.htaccess`** que deniega todo acceso (Apache 2.2 y 2.4) y un `index.php` vacío. Se recrean si faltan al descargar la base o al abrir la pestaña **Base de datos**.
- **Nginx** no lee `.htaccess`: agregá en el bloque `server` de tu sitio:

  ```nginx
  location ^~ /wp-content/uploads/f-country-redirect/ { deny all; }
  ```

- **Directorio propio:** podés guardar la base fuera del docroot definiendo en `wp-config.php` una ruta absoluta:

  ```php
  define( 'FCR_DATA_DIR', '/home/usuario/fcr-data' );
  ```

  El directorio se crea si no existe y tiene que tener permisos de escritura para PHP. Si cambiás esta constante, volvé a descargar la base.

### 2.3 Reglas

Cada regla define el comportamiento de un **origen**:

- **Nombre:** etiqueta interna.
- **Activa:** habilita o deshabilita la regla.
- **Origen:** cuando un visitante lo abre, se evalúa la redirección. Puede ser:
  - **Una página, entrada o contenido** (por ID): cualquier tipo de contenido público (páginas, entradas, productos, otros CPT con `public => true`). El buscador muestra el tipo de cada resultado. Las reglas creadas antes de 1.12 son de este tipo y siguen funcionando sin cambios.
  - **Una ruta de URL**, relativa al inicio del sitio (en una instalación en un subdirectorio como `/wordpress/`, la ruta `/promo/` corresponde a `/wordpress/promo/`), sin dominio ni query string:
    - **exacta:** `/promo/` (la barra final no importa; distingue mayúsculas y minúsculas);
    - **prefijo:** `/tienda/*` abarca `/tienda/` y todo lo que está debajo (`/tienda/zapatos/…`), pero no `/tiendas/`; `/*` abarca todo el sitio;
    - **expresión regular** (avanzado): entre `#`, por ejemplo `#^/lp-\d+/$#`; se compara con la ruta decodificada tal como llega (con su barra final). Se valida al guardar y una expresión inválida no se acepta.
  - **Prioridad** cuando varias reglas coinciden: contenido por ID > ruta exacta > prefijo más largo > expresión regular (la primera de la lista). Entre reglas con el mismo origen se aplica la primera activa.
  - Las reglas por ruta funcionan también en archivos, categorías o URLs que no son un contenido. En ese caso la exclusión de usuarios que pueden editar se aplica a quien tenga `edit_posts`.
  - Las reglas por ruta **no participan del hreflang automático** (2.6) ni de la detección de ciclos (no tienen una página a la que volver).
- **Destino por defecto:** para cualquier país sin destino específico (dejalo vacío para no redirigir por defecto).
- **Destinos por país:** grupos de códigos ISO de 2 letras (`US, CA, MX`) y/o **regiones** (`@EU`, `@LATAM`…) que apuntan a un destino.
- **Bloqueo de mercado** (opcional, solo reglas por ID) y **País no detectado**: ver “Bloqueo de mercado” más abajo.

**Regiones:** en un grupo podés usar, además de países:

| Token | Región |
| --- | --- |
| `@EU` | Europa (incluye Rusia, Ucrania, los Balcanes y Chipre) |
| `@SA` | Sudamérica |
| `@NA` | Norteamérica, Centroamérica y el Caribe |
| `@AF` | África |
| `@AS` | Asia (incluye Turquía, el Cáucaso y Medio Oriente) |
| `@OC` | Oceanía |
| `@AN` | Antártida |
| `@EU27` | Unión Europea: AT, BE, BG, CY, CZ, DE, DK, EE, ES, FI, FR, GR, HR, HU, IE, IT, LT, LU, LV, MT, NL, PL, PT, RO, SE, SI, SK |
| `@LATAM` | Latinoamérica (países de habla hispana y portuguesa de América, incluido el Caribe hispano): AR, BO, BR, CL, CO, CR, CU, DO, EC, GT, HN, MX, NI, PA, PE, PR, PY, SV, UY, VE |

- La pertenencia a cada continente es una **tabla fija** del plugin (`FCR_Countries`, convención de GeoNames), no depende del registro de la base: funciona igual con la API, las bases locales y el país provisto por el servidor / CDN.
- **Precedencia:** un país escrito **explícitamente** en cualquier grupo gana sobre las regiones (por ejemplo `@EU` → A y `ES` → B: España va a B aunque el grupo de `@EU` esté antes). Entre grupos con regiones gana el **primero** de la lista que contenga al país (por ejemplo `@EU` antes que `@EU27`). Si ninguno aplica, se usa el destino por defecto.
- **Validación:** un token desconocido (`@XX`) es un error, y la misma región o el mismo país escrito en dos grupos también; un país que además está dentro de una región de otro grupo es válido (gana el explícito). La detección de ciclos expande las regiones a sus países.

Un **destino** puede ser:
- un **ID de página** de WordPress (ej. `42`), o
- una **URL completa** (ej. `https://tienda.midominio.com/us`).

**Selector de páginas:** la página origen y las páginas destino se eligen con un buscador: escribí parte del título o el ID (también `#42`) y elegí de la lista (hasta 20 resultados). El selector de **página origen** ofrece también páginas no publicadas (con su estado: borrador, pendiente, programada o privada); los de **destino** solo ofrecen páginas **publicadas**, porque los visitantes no pueden ver las demás. Sin texto muestra las páginas editadas más recientemente. Se maneja con el teclado (flechas, Enter para elegir, Escape para cerrar o cancelar); si salís del campo sin elegir, vuelve a la página que estaba elegida, y vaciar el campo (o la ✕) quita la selección. La pantalla ya no carga la lista completa de páginas en cada campo, así que se mantiene liviana aunque el sitio tenga miles de páginas.

La búsqueda usa `admin-ajax.php?action=fcr_search_pages` (parámetros `q`, `post_type` —por ahora solo `page`—, `context` —`source` o `destination`, solo publicadas— y `nonce`), requiere el permiso de edición del tipo de contenido (`edit_pages`) y devuelve `id`, `title`, `status`, `status_label` y `permalink`.

**Permanecer en la página:** si el destino (por defecto o de un grupo) es la **misma página origen**, el visitante se queda en ella. Sirve para que ciertos países no sean redirigidos (por ejemplo: destino por defecto = la propia página y solo `AR` → otra página).

**Validación al guardar:**

- **Errores** (la regla no se guarda y el formulario vuelve con lo que cargaste): falta la página origen; códigos que no son ISO 3166-1 válidos (con sugerencia para errores comunes, por ejemplo `UK` → `GB`, `EL` → `GR`; se acepta `XK` para Kosovo); grupo con países pero sin destino; grupo con destino pero sin países; el mismo país en dos grupos de la misma regla.
- **Avisos** (la regla se guarda): una página destino **no publicada** o que ya no existe (mientras tanto esos visitantes no se redirigen); otra regla activa usa el mismo origen (misma página o misma ruta; solo se aplica la primera de la lista); posible **ciclo de redirección** entre reglas con destinos a páginas del sitio (A → B → A, o cadenas más largas), indicando para qué países ocurre. Las auto-referencias (permanecer) no cuentan como ciclo; los destinos con URL no se siguen. Con **bloqueo de mercado**: el bloqueo no tiene páginas destino del sitio (no hace nada), una página destino también está bloqueada por otra regla, el bloqueo puede formar un ciclo entre reglas (también para visitantes sin país detectado) o la regla es por ruta (el bloqueo se quita al guardar).

#### Bloqueo de mercado

Sin bloqueo, el plugin solo actúa en la **página origen**: alguien que abre directamente una página destino (un enlace compartido, un resultado de búsqueda, el historial) la ve aunque sea de otro mercado. Con **Bloqueo de mercado: las páginas destino de esta regla solo se muestran a los países de su grupo** (`market_lock`, desactivado por defecto), cada **página destino del sitio** de la regla (destino por defecto o de un grupo, distinta de la página origen) queda “bloqueada”: cuando alguien la abre, se calcula a dónde lo mandaría la regla desde la página origen.

- Si la regla lo manda **a esta misma página**, la ve normalmente.
- Si lo manda a **otra página o a una URL externa**, se lo redirige ahí.
- Si para su país corresponde **permanecer** en la página origen o **no hay destino**, se lo redirige a la **página origen**.
- **País no detectado** (`lock_unknown`): *enviar a la página origen (recomendado)* lo trata como a un país sin grupo (va adonde lo mandaría la página origen: el destino por defecto, o la propia página origen si es “permanecer” o está vacío); *permitir* le muestra la página.

Ejemplo: origen *Precios* con destino por defecto *Precios* (permanecer), `AR` → *Precios Argentina* y `US` → *Precios USA*. Un visitante de Estados Unidos que abre *Precios Argentina* va a *Precios USA*; uno de Japón vuelve a *Precios*; uno de Argentina la ve.

- **Varias reglas con bloqueo sobre la misma página:** se muestra si **alguna** de ellas manda al visitante ahí; si no, decide la primera regla de la lista (con un destino publicado). Al guardar se avisa que la página es destino de otra regla con bloqueo.
- **Página origen y bloqueada a la vez:** primero se aplica la regla de la que es origen (como siempre); si esa regla no redirige (permanecer o sin destino), se aplica el bloqueo.
- **Sin ciclos:** el destino del bloqueo sale de la propia regla, así que al llegar a esa página el visitante ya está donde le corresponde. Si por la combinación con otras reglas la redirección lo devolvería a la misma página (por ejemplo dos reglas con bloqueo cuyos orígenes son destinos de la otra), no se redirige: el visitante se queda y la validación avisa el posible ciclo.
- **Nunca** se redirige a la misma página ni a páginas no publicadas: si no hay a dónde mandarlo (por ejemplo, la página origen no está publicada), el visitante ve la página.
- **Exclusiones:** las mismas que en la página origen: bots, usuarios que pueden editar **la página bloqueada**, vistas previas y el Personalizador; el filtro `fcr_skip_visitor` recibe el ID de la página bloqueada. El modo de prueba (`?fcr_country=XX`) las saltea, como siempre. Se conservan los parámetros de la URL (según **Conservar parámetros de la URL**), se usa el **Código de redirección** configurado y la redirección se cuenta en las **estadísticas** de la regla.
- **Reglas por ruta:** no admiten el bloqueo (no tienen una página origen a la que volver). En la pantalla la opción se oculta; si llega igual (formulario o importación) se quita con un aviso, y nunca se aplica.
- Los destinos con **URL externa** no se bloquean (no son páginas de este sitio).
- **Modo de caché:** el bloqueo funciona en ambos modos. En modo **Servidor** no se puede evitar, pero las páginas bloqueadas, igual que las páginas origen, tienen que quedar **fuera de la caché de página** (o la caché tiene que variar por país). En modo **Cliente** el script también se imprime en las páginas bloqueadas y la caché no es problema, pero un visitante que desactive JavaScript ve la página: para este requisito usá el modo Servidor (la pantalla de reglas lo recuerda junto a la casilla).
- El hreflang automático (2.6) no cambia: los bots no se redirigen y ven el conjunto completo de variantes.

### 2.4 País provisto por el servidor / CDN

Si tu sitio ya está detrás de Cloudflare, o el servidor web resuelve el país (nginx `geoip2`, Apache `mod_maxminddb`, otro CDN), elegí **Fuente de datos → País provisto por el servidor / CDN (Cloudflare, GeoIP)**: el plugin usa ese país sin consultar API ni base local, **sin costo y sin caché** (el valor viene en cada request).

Orden de lectura (gana el primer valor válido):

1. `CF-IPCountry` (`$_SERVER['HTTP_CF_IPCOUNTRY']`, Cloudflare).
2. La **variable del servidor** configurada (por defecto `GEOIP_COUNTRY_CODE`). Si no empieza con `HTTP_`, también se busca con el prefijo `REDIRECT_` (Apache lo agrega a las variables de entorno tras la reescritura de permalinks a `index.php`).
3. Si no hay valor válido: la **fuente de respaldo** (por la IP, con la caché normal) o, con `Ninguna`, no se redirige.

Se ignoran los valores vacíos, los que no son dos letras y los pseudo-códigos `XX` (desconocido), `T1` (Tor), `A1`, `A2`, `O1`, `AP`, `EU` y `ZZ`. El modo de prueba (`?fcr_country=XX`) sigue teniendo prioridad.

**Confianza** (para que nadie pueda elegir su mercado enviando una cabecera):

- Las **cabeceras HTTP** (`CF-IPCountry` y cualquier variable que empiece con `HTTP_`, como `HTTP_X_COUNTRY_CODE`) las puede enviar cualquier visitante. Solo se aceptan si la conexión (`REMOTE_ADDR`) viene de un **rango de Cloudflare** (`fcr_cloudflare_ranges`), o si **Confiar en cabeceras de proxy** está activo y `REMOTE_ADDR` es un **proxy de confianza** (ver 2.1; por ejemplo un nginx local detrás de Cloudflare). Sin “Confiar en proxy” no se acepta ninguna cabecera desde redes privadas: en Docker o detrás de un NAT todas las conexiones pueden llegar desde la misma IP privada.
- Las **variables que define el servidor web** (`GEOIP_COUNTRY_CODE`, `MM_COUNTRY_CODE`…) no las puede enviar el visitante (toda cabecera llega a PHP con el prefijo `HTTP_`), así que se aceptan siempre.
- Si tu servidor también acepta conexiones directas que no pasan por Cloudflare, restringí el origen a Cloudflare (firewall o *Authenticated Origin Pulls*), igual que para `CF-Connecting-IP`.

**Ajustes → Estado de la fuente** muestra qué recibió la propia página de administración (que pasa por el mismo CDN/servidor): el país y la variable, o por qué se ignoró una cabecera, y la fuente de respaldo.

**Cloudflare:** en el panel de tu dominio activá **Network → IP Geolocation** (en algunos planes figura en *Rules → Settings* / *Managed Transforms*). Cloudflare agrega `CF-IPCountry` a cada request hacia tu servidor.

**nginx con el módulo `geoip2`** (el servidor debe ver la IP real del visitante, por ejemplo con `real_ip_header` si hay un proxy delante):

```nginx
http {
    geoip2 /usr/share/GeoIP/GeoLite2-Country.mmdb {
        $geoip2_country_code country iso_code;
    }
}
server {
    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param GEOIP_COUNTRY_CODE $geoip2_country_code;
        # ...
    }
}
```

Variable del servidor: `GEOIP_COUNTRY_CODE` (la de por defecto). Si nginx es un proxy delante de otro servidor, mandala como cabecera (`proxy_set_header X-Country-Code $geoip2_country_code;`), usá `HTTP_X_COUNTRY_CODE` y activá “Confiar en proxy” con la IP de ese nginx como proxy de confianza.

**Apache con `mod_maxminddb`:**

```apache
<IfModule mod_maxminddb.c>
    MaxMindDBEnable On
    MaxMindDBFile COUNTRY_DB /usr/share/GeoIP/GeoLite2-Country.mmdb
    MaxMindDBEnv MM_COUNTRY_CODE COUNTRY_DB/country/iso_code
</IfModule>
```

Variable del servidor: `MM_COUNTRY_CODE` (también se encuentra como `REDIRECT_MM_COUNTRY_CODE`).

### 2.5 Diagnóstico

Pestaña **Diagnóstico** (requiere `manage_options`):

- **Tu conexión:** IP detectada, `REMOTE_ADDR`, las cabeceras presentes (`CF-Connecting-IP`, `X-Forwarded-For`, `X-Real-IP`, `CF-IPCountry` y, con la fuente servidor / CDN, la variable configurada) indicando si se tienen en cuenta o por qué se ignoran, la fuente (y su respaldo), el país resuelto y el tiempo que tardó. Es la request del propio panel, que pasa por el mismo CDN / proxy que los visitantes; no lee ni escribe la caché IP → País (con la API de ipinfo hace una consulta real).
- **Probar una IP o un país:** resuelve una IP con la fuente activa (o su respaldo) **sin caché**, o usa directamente un código de país, y muestra para **cada regla** qué pasaría: redirige (con la URL), permanece en la página origen, sin redirección (no hay destino) o destino no publicado; las reglas inactivas o sin efecto (otra regla anterior con la misma página origen) se marcan como tales. Si hay reglas con **bloqueo de mercado**, una segunda tabla muestra para cada página bloqueada si ese país **puede verla** o a dónde se lo **redirige** (o por qué no se redirige: no hay a dónde, o formaría un ciclo). No depende de la URL actual.
- **Estado:** fuente y su estado, último error de la API, base local (tipo, tamaño, fecha y antigüedad), actualización automática (próxima y última), modo de caché, código de redirección, modo de prueba (alerta si está activo), conservar parámetros, configuración de proxies y estadísticas.
- **Estadísticas** (opcional, ajuste **Estadísticas**, desactivado por defecto): contadores agregados por regla × país × día, **sin IPs**, en la opción `fcr_stats` (sin autoload), con los últimos **90 días** (lo más viejo se borra al escribir). Se cuenta cada redirección emitida: en modo Servidor al redirigir y en modo Cliente cuando el endpoint REST devuelve un destino; las visitas simuladas con `?fcr_country` no cuentan. La pantalla muestra el total de los últimos 30 días por regla y país y permite **Reiniciar estadísticas**.
  - **Costo:** sin object cache persistente, cada redirección lee y reescribe `fcr_stats` (una lectura y una escritura en la base de datos). Con object cache persistente (Redis, Memcached) los conteos se acumulan en el object cache y se escriben como máximo cada 5 minutos (o al abrir Diagnóstico); con mucha concurrencia o si el object cache descarta el buffer se pueden perder algunos conteos, así que los números son aproximados.

### 2.6 hreflang automático

Con **Ajustes → hreflang automático** activo (desactivado por defecto, para no duplicar lo que generan WPML, Polylang, Yoast u otros plugins de idiomas o SEO), cada regla activa forma un conjunto de variantes y se imprime en el `<head>`:

```html
<link rel="alternate" hreflang="es-AR" href="https://midominio.com/argentina/" />
<link rel="alternate" hreflang="es-MX" href="https://midominio.com/mexico/" />
<link rel="alternate" hreflang="x-default" href="https://midominio.com/" />
```

- **Idioma de cada grupo:** el campo **hreflang** del grupo (por ejemplo `es-AR`; formato `idioma` o `idioma-PAÍS`, se normaliza `ES_ar` → `es-AR`). Si está vacío y el grupo tiene **un solo país** (no una región), se usa **Idioma por defecto** + el país (`es` + `AR` = `es-AR`). Los demás grupos (varios países o regiones sin hreflang) se omiten, porque hreflang necesita un idioma. `x-default` no se puede usar en un grupo: siempre apunta a la **página origen**. Si dos grupos usan el mismo hreflang, vale el primero.
- **Dónde se imprime:** en la página origen y en cada página **destino del sitio** que forma parte del conjunto, con el mismo listado en todas (enlaces recíprocos y auto-referencia, como pide Google). Los destinos con URL externa se incluyen como alternativas, pero obviamente solo se imprimen en tus páginas. Un grupo cuyo destino es la propia página origen (“permanecer”) usa la URL de la página origen.
- Se omiten las páginas no publicadas, las reglas inactivas o sin efecto y, si el plugin está desactivado, no se imprime nada.

### 2.7 Exportar e importar (y WP-CLI)

En **Reglas → Herramientas** (requiere `manage_options`):

- **Exportar** descarga un JSON `{ plugin, version, exported_at, site_url, rules: [...], settings? }`. Cada regla incluye `market_lock` y `lock_unknown`; al importar se sanean y, si faltan (exportaciones anteriores a 1.15), la regla queda sin bloqueo. Cada referencia a una página o entrada del sitio lleva también su `slug`, `path` (relativo al inicio) y tipo (`source_ref`, `default_destination_ref`, `destination_ref`), para poder encontrarla en otro sitio. Con la opción de ajustes se incluyen los ajustes, **nunca** el token de ipinfo ni la license key de MaxMind.
- **Importar** (JSON de hasta 1 MB) en modo **Reemplazar** o **Agregar** (las reglas agregadas reciben ids nuevos). Cada referencia se busca por ID con el mismo slug, después por ruta y por último por slug. Una regla con páginas que no se encuentran se importa **desactivada** con un aviso; cada regla pasa por la misma validación que el formulario y las que tienen errores se omiten. Al terminar se muestra un resumen. Opcionalmente se importan los ajustes del archivo: solo claves conocidas, con tipos y valores válidos, y sin tocar las credenciales.

**WP-CLI** (solo se carga cuando corre WP-CLI):

| Comando | Uso |
| --- | --- |
| `wp fcr rules list [--format=table\|json\|csv\|yaml]` | Lista las reglas (la columna `lock` indica el bloqueo de mercado). |
| `wp fcr rules export [--file=<archivo>] [--settings]` | Exporta el JSON (a un archivo o a la salida). |
| `wp fcr rules import <archivo> [--mode=replace\|append] [--dry-run] [--settings]` | Importa; con `--dry-run` solo informa. |
| `wp fcr db update` | Descarga e instala la base local de la fuente activa (mismo bloqueo que el botón). |
| `wp fcr db info [--format=…]` | Estado de la base local y de la actualización automática. |
| `wp fcr lookup <ip>` | País de una IP con la fuente activa, sin caché. |
| `wp fcr resolve <page_id> <país>` | Qué haría la regla de ese contenido para un país (`redirect`, `stay`, `none`, `unavailable`). Si es una página bloqueada (y su propia regla, si tiene, no redirige), también el resultado del bloqueo: `lock allow`, `lock redirect <url>`, `lock unavailable` o `lock loop`. |

### 2.8 Contenido por país (shortcode y bloque)

Para diferencias menores entre mercados sin duplicar páginas:

```
[fcr_country include="AR,UY,@LATAM" exclude="MX" unknown="hide"]Promo solo para estos países[/fcr_country]
```

- `include`: códigos ISO o regiones (`@EU`, `@LATAM`… ver 2.3) separados por coma; vacío = todos los países.
- `exclude`: países o regiones donde **no** se muestra (gana sobre `include`).
- `unknown`: `hide` (por defecto) o `show`, para cuando no se pudo detectar el país.
- El contenido pasa por `do_shortcode()`. El mismo shortcode no se puede anidar dentro de sí mismo (limitación de WordPress); para anidar usá el bloque.
- **Bloque “Contenido por país”** (`f-country-redirect/country-content`, categoría Diseño): contenedor con bloques internos y los mismos campos en la barra lateral. Es dinámico: el editor guarda los bloques internos y el servidor decide en cada visita (la misma función PHP que el shortcode, `FCR_Content::render()`). Sin paso de compilación (JS plano sobre `wp.blocks` / `wp.blockEditor`).
- La decisión se toma **en el servidor** con `FCR_Geolocation::resolve_country()` (el país del visitante, cacheado por request): el contenido de otros mercados **nunca llega al HTML**. El modo de prueba (`?fcr_country=XX`) aplica. No hay excepciones para administradores ni bots: ven según su país real.
- **Caché de páginas:** como la salida cambia según el visitante, en una página o entrada cuyo contenido usa el shortcode o el bloque el plugin define `DONOTCACHEPAGE` y envía los encabezados no-cache antes de la salida (en `template_redirect`); también lo hace al renderizar (por ejemplo en un widget). WP Super Cache, W3 Total Cache, WP Rocket y LiteSpeed Cache respetan `DONOTCACHEPAGE`. Un CDN o un caché que no lo lea (Varnish, Cloudflare con “Cache Everything”) debe excluir esas URLs; si no, todos los visitantes verían la versión del primero. En sitios con mucho tráfico preferí páginas distintas por mercado con una regla de redirección.

## 3. Cómo funciona

```
Visitante abre la página origen (o una página destino con bloqueo de mercado)
        │
        ├─ Modo Servidor:  PHP resuelve país por IP → regla de la página → si no redirige, bloqueo → redirige (302/307/301)
        │
        └─ Modo Cliente:   JS inline en el <head> llama al endpoint REST → si hay destino, redirige en el navegador
```

- **Bloqueo de mercado** (2.3): en una página destino bloqueada se calcula a dónde mandaría la regla al visitante desde la página origen; si no es esta página, se lo redirige ahí (o a la página origen).

- El país se resuelve **siempre en el servidor** (por IP). El modo Cliente solo cambia *dónde* se dispara la redirección, para no romper la caché de página.
- **Solo páginas publicadas:** si una página destino deja de estar publicada (borrador, programada, privada, papelera), no se redirige a ella: el visitante se queda en la página origen en lugar de recibir un 404.
- **Prevención de loops:** nunca se redirige una página hacia sí misma (comparación por ID y por URL canónica de la página origen: host, ruta y query string normalizados). Que el destino sea la misma página origen significa "quedarse".
- **Endpoint REST** (lo usa el modo Cliente): `GET /wp-json/f-country-redirect/v1/resolve?page_id=ID[&path=/ruta/]` → `{ "redirect": "https://…" | null }`.
  - Si `page_id` es una página destino con **bloqueo de mercado**, y su propia regla (si es origen de una) no redirige, devuelve el destino del bloqueo para ese visitante, o `null` si puede verla. La forma de la respuesta no cambia.
  - Parámetros: `page_id` (el contenido que se está viendo, `0` si no es uno), `path` (solo para reglas por ruta: el script manda `location.pathname`; se acepta únicamente una ruta absoluta sin dominio, se recortan query y fragmento) y `fcr_country` (opcional, solo con Modo de prueba activo).
  - **Anti-loop de reglas por ruta:** si el destino es una URL del sitio cuya ruta es la misma que la del pedido (por ejemplo `/tienda/*` → `/tienda/ar/` visto desde `/tienda/ar/`), se considera “permanecer”.
  - Aplica las mismas exclusiones que el modo Servidor: bots y usuarios que pueden editar la página (la origen o la bloqueada; detectados por la cookie de sesión, sin nonce).
  - **Todas** las respuestas, incluso `{"redirect":null}`, se envían con `Cache-Control: no-store, max-age=0` y los encabezados no-cache de WordPress, para que ningún CDN las guarde.
  - El destino no incluye los parámetros de la página: el script los agrega en el navegador si **Conservar parámetros de la URL** está activo.

#### Caché IP → País

| Fuente | Sin object cache persistente | Con object cache persistente (Redis, Memcached…) |
| --- | --- | --- |
| Base local (ipinfo / MaxMind) | Sin caché: cada consulta lee el archivo MMDB (~0,05 ms), más barato que ir a `wp_options`. No escribe nada en la base de datos. | `wp_cache_set()` en el grupo `fcr_geo` con el TTL configurado. |
| ipinfo.io (API) | Transient (`fcr_geo_*`), como antes. | `wp_cache_set()` en el grupo `fcr_geo`. |
| País provisto por el servidor / CDN | Sin caché: el país viene en cada request. Si no hay valor, la fuente de respaldo usa su fila de esta tabla. | Ídem. |

- En todos los casos el resultado se recuerda además **durante la request** (memoria estática), así varias consultas de la misma IP no repiten el lookup.
- Las claves incluyen una **generación** (opción `fcr_cache_gen`, autoload) que se incrementa al **cambiar la fuente de datos** en Ajustes y después de **actualizar o borrar la base local**: las entradas anteriores se ignoran y expiran solas.
- El país nunca se guarda en una cookie del visitante: no puede elegir ni forzar su mercado.

### 3.1 Modo de prueba (simular el país)

Para probar reglas sin depender de tu IP real:

1. Activá **Modo de prueba** en **Ajustes**.
2. Abrí una página origen agregando el parámetro `?fcr_country=XX` con el código ISO de 2 letras. Ejemplos:
   - `https://midominio.com/landing/?fcr_country=US`
   - `https://midominio.com/landing/?fcr_country=AR`
3. El plugin actúa como si el visitante viniera de ese país: **ignora la IP** y también las exclusiones de editores/bots, así ves la redirección real.

Funciona en ambos modos de caché: en modo Cliente, el script lee el parámetro de la URL del navegador y lo reenvía automáticamente al endpoint REST (no queda guardado en el HTML cacheado).

> **Importante:** desactivá el Modo de prueba en producción. Mientras esté activo, cualquiera que conozca el parámetro puede forzar el país simulado.

### 3.2 Seguridad

- **Base MMDB protegida:** nombre aleatorio, `.htaccess` + `index.php` y opción de guardarla fuera del docroot con `FCR_DATA_DIR` (ver 2.2, “Protección del archivo”; en Nginx agregá la regla `deny`).
- **IP del visitante:** las cabeceras de proxy solo se aceptan si la conexión viene de un proxy de confianza (ver 2.1).
- **País del servidor / CDN:** `CF-IPCountry` y las cabeceras `HTTP_*` solo se aceptan desde Cloudflare o, con “Confiar en proxy”, desde un proxy de confianza (ver 2.4).
- **Descargas:** siempre con verificación SSL; el reintento inseguro solo existe en entornos `local` o con `FCR_ALLOW_INSECURE_DOWNLOAD`.
- **Token de ipinfo:** nunca se guarda en mensajes de error (se quitan los query strings y el token).
- **Modo de prueba:** desactivalo en producción (ver 3.1).

## 4. Compatibilidad con plugins de caché

Si usás WP Super Cache, W3 Total Cache, LiteSpeed, etc., la redirección PHP puede quedar "congelada" en el HTML cacheado. Para evitarlo:

1. En **Ajustes → Modo de caché**, elegí **Cliente (JavaScript + REST)**.
2. Un script pequeño se imprime **inline al principio del `<head>`** (`<script id="f-country-redirect-js">`, antes de los estilos y scripts del tema) en **todas** las páginas que son origen de una regla o destino con **bloqueo de mercado**, sin importar quién genere la caché (visitante, bot o editor). Consulta el endpoint REST, que no se cachea (`fetch` con `cache: 'no-store'`), y si hay destino redirige con `location.replace`. No hay archivo `.js` aparte que descargar: el contenido se lee de `public/assets/f-country-redirect.js`.
3. Las exclusiones de bots y de usuarios que pueden editar la página se aplican **en el endpoint REST**, por visitante. Esos usuarios se detectan por la cookie de sesión de WordPress aunque la llamada no lleve nonce. El script no se imprime en vistas previas ni en el Personalizador.
4. **Anti-parpadeo** (activado por defecto): el script oculta la página (`html.fcr-pending { visibility: hidden }`) hasta que llega la respuesta, así el visitante que va a ser redirigido no ve la página origen un instante. Si no hay que redirigir, si la consulta falla (red, error del servidor, respuesta inválida, error de JavaScript) o si pasa el **tiempo máximo** (`Mostrarla igual después de`, 1500 ms por defecto, entre 300 y 5000), la página se muestra. Si hay destino, sigue oculta mientras el navegador navega (con el mismo tiempo máximo como resguardo). El estilo lo agrega el propio script: sin JavaScript nunca se oculta nada.
5. Si usás un plugin de optimización que **difiere o retrasa JavaScript** (WP Rocket “Delay JavaScript execution”, LiteSpeed “JS Delayed”, Autoptimize, etc.), excluí el script `f-country-redirect-js` (o el texto `FCountryRedirect`): si se retrasa hasta la primera interacción, la redirección llega tarde y el anti-parpadeo solo se resuelve por tiempo máximo.

> **Requisito estricto de mercados:** activá el **bloqueo de mercado** en las reglas (2.3): sin él, quien abre directamente una página destino la ve aunque sea de otro mercado. Además, el modo Cliente depende de JavaScript: un visitante que lo desactive, o un bot, ve la página sin redirección. Si ningún visitante debe poder ver el contenido de otro mercado, usá el modo **Servidor**: es el único que no se puede evitar desde el navegador (y combinalo con una caché de página que varíe por país, o excluí de la caché las páginas origen y las páginas bloqueadas).

## 5. Fuentes de datos

- **ipinfo.io:** https://ipinfo.io/ (API con token, y MMDB descargable `country_asn.mmdb` por defecto, o `ipinfo_lite.mmdb`).
- **MaxMind GeoLite2:** https://www.maxmind.com/ (MMDB `GeoLite2-Country`, gratuito con cuenta y license key).
- **Servidor / CDN:** Cloudflare IP Geolocation (`CF-IPCountry`), nginx `geoip2`, Apache `mod_maxminddb` u otro CDN que informe el país en una variable o cabecera (ver 2.4).

> Las bases locales se leen **directamente del archivo MMDB en disco** mediante un lector MMDB puro en PHP (`FCR_Mmdb_Reader`) con acceso aleatorio: no carga el archivo en memoria. **No se importan a MySQL**, por lo que no inflan la base de datos de WordPress. Cubren IPv4 e IPv6 (en una base solo IPv4, las consultas IPv6 no devuelven país).

## 6. Desinstalación

Al eliminar el plugin desde WordPress se borran los ajustes, las reglas, las opciones internas (`fcr_db_filename`, `fcr_db_source`, `fcr_last_import`, `fcr_provider_error`, `fcr_cache_gen`, `fcr_db_auto_update_last`, `fcr_stats`), el evento de WP-Cron `fcr_db_auto_update`, el archivo MMDB descargado y su directorio (incluido el `.htaccess`; con `FCR_DATA_DIR` solo se borran los archivos propios del plugin), los transients (caché IP → País, contador y *circuit breaker* de la API, formularios de reglas), los grupos `fcr_geo` y `fcr_stats` del object cache (si el object cache permite vaciar grupos) y cualquier tabla heredada de versiones anteriores.

## 7. Estructura del código

```
f-country-redirect/
├─ f-country-redirect.php            Bootstrap y constantes
├─ uninstall.php                     Limpieza al desinstalar
├─ includes/
│  ├─ class-fcr-plugin.php           Orquestador (singleton)
│  ├─ class-fcr-settings.php         Ajustes y defaults
│  ├─ class-fcr-rules.php            Repositorio y validación de reglas
│  ├─ class-fcr-countries.php        Lista ISO 3166-1 (nombres en español) y validación de códigos
│  ├─ class-fcr-geolocation.php      Detección de IP, factory de provider, caché
│  ├─ class-fcr-redirect-engine.php  Decisión de destino + anti-loop
│  ├─ class-fcr-mmdb-reader.php      Lector MMDB puro en PHP (acceso aleatorio al archivo en disco)
│  ├─ class-fcr-local-db.php         Descarga/actualiza y consulta el archivo MMDB
│  ├─ class-fcr-auto-update.php      Actualización automática de la base (WP-Cron)
│  ├─ class-fcr-stats.php            Estadísticas agregadas opcionales
│  ├─ class-fcr-hreflang.php         hreflang automático (opcional)
│  ├─ class-fcr-transfer.php         Exportar / importar JSON
│  ├─ class-fcr-cli.php              Comandos WP-CLI (wp fcr …)
│  ├─ class-fcr-content.php          Shortcode [fcr_country] y bloque “Contenido por país”
│  ├─ class-fcr-frontend.php         Redirección server-side y script inline del modo cliente
│  ├─ class-fcr-rest.php             Endpoint REST /resolve
│  └─ providers/
│     ├─ interface-fcr-provider.php
│     ├─ interface-fcr-provider-errors.php  Contrato opcional: last_error()
│     ├─ class-fcr-provider-ipinfo-api.php  API con circuit breaker y registro de errores
│     ├─ class-fcr-provider-local.php  Lookup contra el archivo MMDB
│     └─ class-fcr-provider-server-header.php  País del servidor / CDN (CF-IPCountry, GEOIP_*) con respaldo
├─ admin/                            UI de administración (incluye class-fcr-diagnostics.php)
├─ blocks/country-content/          block.json y editor.js del bloque (sin compilación)
├─ languages/                        Traducciones (text domain f-country-redirect)
└─ public/assets/f-country-redirect.js  Cliente del modo caché (se imprime inline en el <head>)
```

## 8. Constantes y filtros

| Nombre | Tipo | Uso |
| --- | --- | --- |
| `FCR_DATA_DIR` | Constante | Ruta absoluta del directorio de la base MMDB (por ejemplo, fuera del docroot). |
| `FCR_ALLOW_INSECURE_DOWNLOAD` | Constante | `true` permite reintentar la descarga sin verificar SSL fuera de entornos `local`. Bajo tu responsabilidad. |
| `fcr_skip_visitor` | Filtro | `( bool $skip, int $page_id )`: decide si el visitante actual queda excluido de la redirección (`$page_id` es la página que se está viendo: la origen o la bloqueada por el bloqueo de mercado). |
| `fcr_cloudflare_ranges` | Filtro | `( string[] $ranges )`: rangos CIDR de Cloudflare aceptados para `CF-Connecting-IP`. |
| `fcr_ipinfo_timeout` | Filtro | `( float $timeout )`: timeout en segundos de la API de ipinfo (por defecto 2). |
