# F Country Redirect

![Versión](https://img.shields.io/badge/versión-1.15.0-blue)
![WordPress](https://img.shields.io/badge/WordPress-5.6%2B-21759b)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
![Licencia](https://img.shields.io/badge/licencia-MIT-green)

Plugin de WordPress que **detecta el país de cada visitante por su IP y lo redirige a la versión del contenido pensada para su mercado**.

Está pensado para sitios con secciones que tienen versiones levemente distintas por país. El sitio mantiene su **versión por defecto** y el plugin redirige **solo cuando detecta el país y existe un destino** configurado por el webmaster. El visitante no puede elegir ni forzar su mercado.

---

## Características

**Reglas de redirección**
- Una regla por origen: una página, entrada o contenido de cualquier tipo público, o una **ruta de URL** (exacta, prefijo `/tienda/*` o expresión regular).
- Un **destino por defecto** más grupos de países que apuntan cada uno a su propio destino.
- Los destinos pueden ser **páginas del sitio** (solo publicadas) o **URLs externas** (otro dominio por país, por ejemplo).
- Además de códigos ISO (`AR, UY, MX`), los grupos aceptan **regiones**: `@EU`, `@SA`, `@NA`, `@AF`, `@AS`, `@OC`, `@AN`, `@EU27` (Unión Europea) y `@LATAM`.
- Si el destino es la misma página origen, el visitante se queda en ella. Sirve para excluir países.
- **Bloqueo de mercado** (opcional, por regla): las páginas destino de la regla solo se muestran a los países de su grupo. Si alguien abre directamente la página de otro mercado (un enlace compartido, un buscador), se lo redirige a la que le corresponde o a la página origen.
- Validación al guardar: códigos ISO inválidos (con sugerencias como `UK` → `GB`), grupos incompletos, reglas duplicadas y **ciclos de redirección** entre reglas.

**Fuentes de geolocalización**
- **ipinfo.io API** en tiempo real, con timeout corto, *circuit breaker* y aviso de errores en el admin.
- **Base local MMDB** de ipinfo o de **MaxMind GeoLite2**, leída directamente del disco. No se importa a MySQL y usa menos de 1 MB de memoria por consulta.
- **País provisto por el servidor o CDN**: Cloudflare `CF-IPCountry`, nginx `geoip2` o Apache `mod_maxminddb`, sin costo de consulta y con fuente de respaldo.
- **Actualización automática** de la base local con WP-Cron (semanal o diaria).
- Soporte de IPv4 e IPv6.

**Compatibilidad con caché**
- **Modo Servidor**: redirección en PHP con 302 (por defecto), 307 o 301 (avanzado).
- **Modo Cliente** (JavaScript + REST), para sitios con plugins de caché de página. Usa un script inline en el `<head>` con anti-parpadeo y un endpoint que nunca se cachea.
- Conserva los parámetros de la URL al redirigir (`utm_*`, `gclid`, `fbclid`…).

**SEO y contenido**
- **hreflang automático** entre las variantes de cada regla (opcional).
- No redirige a bots ni a crawlers, así cada versión se indexa normalmente.
- **Contenido condicional por país** con shortcode `[fcr_country]` o con el bloque **Contenido por país**, resuelto siempre en el servidor.

**Administración**
- Pantalla de **Diagnóstico**: muestra la IP y las cabeceras detectadas, permite probar cualquier IP o país contra todas las reglas e informa el estado de la fuente y de la base.
- **Estadísticas** opcionales de redirecciones por regla, país y día, sin guardar IPs.
- **Exportar e importar** reglas en JSON, con remapeo de páginas entre sitios y sin exportar credenciales.
- Comandos **WP-CLI** (`wp fcr …`).
- **Modo de prueba** para simular un país con `?fcr_country=XX`.

---

## Requisitos

- WordPress **5.6** o superior (probado hasta 7.1).
- PHP **7.4** o superior.
- Para MaxMind: extensión **Phar** de PHP (para extraer el `.tar.gz`). Para bases `.gz`: extensión **zlib**.
- Una de estas fuentes de datos:
  - un token de [ipinfo.io](https://ipinfo.io/) (API o base local);
  - una license key gratuita de [MaxMind GeoLite2](https://www.maxmind.com/);
  - un CDN o servidor que informe el país.

## Instalación

1. Copiá la carpeta `f-country-redirect` en `wp-content/plugins/`, o subí el `.zip` desde **Plugins → Añadir nuevo → Subir plugin**.
2. Activá **F Country Redirect** en **Plugins**.
3. El plugin se instala **desactivado**: no redirige nada hasta que lo actives en **Ajustes**.

## Inicio rápido

1. **F Country Redirect → Ajustes**
   - Elegí la **Fuente de datos** y cargá el token o la license key que corresponda.
   - Elegí el **Modo de caché**: *Servidor*, o *Cliente* si usás un plugin de caché de página.
   - Activá **Modo de prueba** mientras configurás.
2. **F Country Redirect → Base de datos** (solo si usás una base local): hacé clic en **Descargar base**.
3. **F Country Redirect → Reglas**: creá una regla con su página origen, un destino por defecto y los grupos de países.
4. Probá desde el navegador: `https://tusitio.com/pagina-origen/?fcr_country=AR`.
5. Cuando todo funcione, **desactivá el Modo de prueba** y activá el redireccionamiento en **Ajustes**.

## Uso

### Ejemplo de regla

Página origen **Precios** (versión por defecto, para todo el mundo):

| Grupo | Destino |
| --- | --- |
| Destino por defecto | *Precios* (la misma página: el visitante se queda) |
| `AR, UY` | Página *Precios Rioplatense* |
| `@EU27` | `https://eu.midominio.com/precios/` |
| `MX, @NA` | Página *Precios Norteamérica* |

Resultado:
- Un visitante de Argentina va a *Precios Rioplatense*.
- Uno de Francia va al sitio europeo.
- Uno de México va a *Precios Norteamérica*: `MX` está en ese grupo y además un país explícito siempre gana sobre una región.
- El resto se queda en la versión por defecto.
- Si no se puede detectar el país, también se queda en la versión por defecto.
- Con **bloqueo de mercado**, un visitante de Estados Unidos que abre directamente *Precios Rioplatense* va a *Precios Norteamérica*, y uno de Japón vuelve a *Precios*.

### Modo Servidor o Cliente

| | Servidor | Cliente |
| --- | --- | --- |
| Cómo redirige | PHP, antes de enviar la página | JS inline en el `<head>` consulta el endpoint REST |
| Caché de página | Hay que excluir las páginas origen (y las bloqueadas) o variar la caché por país | Compatible: el HTML cacheado es igual para todos |
| Se puede evitar | No | Desactivando JavaScript |

> Si ningún visitante debe poder ver el contenido de otro mercado, activá el **bloqueo de mercado** en la regla y usá el modo **Servidor**. Sin el bloqueo solo se redirige desde la página origen; en modo Cliente el bloqueo se puede evitar desactivando JavaScript.

### Contenido por país

Para diferencias menores sin duplicar páginas:

```
[fcr_country include="AR,UY,@LATAM" exclude="MX"]Promo exclusiva para Latinoamérica[/fcr_country]
```

También podés usar el bloque **Contenido por país** del editor. El contenido de otros mercados nunca llega al HTML, y esas páginas se marcan como no cacheables (`DONOTCACHEPAGE`).

### WP-CLI

```bash
wp fcr rules list
wp fcr rules export --file=reglas.json
wp fcr rules import reglas.json --mode=append --dry-run
wp fcr db update
wp fcr lookup 200.45.0.1
wp fcr resolve 42 AR
```

---

## Seguridad y privacidad

- Las cabeceras de proxy (`X-Forwarded-For`, `CF-Connecting-IP`) solo se aceptan si la conexión viene de un **proxy de confianza**: Cloudflare, redes privadas o una lista propia.
- La base MMDB se guarda con **nombre aleatorio** y con `.htaccess`. Opcionalmente puede ir **fuera del docroot** (`FCR_DATA_DIR`). En **Nginx** hay que agregar una regla `deny` (ver la guía completa).
- Las descargas verifican SSL siempre.
- Las credenciales nunca aparecen en mensajes de error ni en las exportaciones.
- El país del visitante **no se guarda en cookies**: no puede elegir su mercado.
- Las estadísticas son agregadas y no guardan IPs.
- Recordá **desactivar el Modo de prueba en producción**.

## Constantes y filtros

| Nombre | Uso |
| --- | --- |
| `FCR_DATA_DIR` | Directorio de la base MMDB (por ejemplo, fuera del docroot). |
| `FCR_ALLOW_INSECURE_DOWNLOAD` | Permite descargar sin verificar SSL fuera de entornos `local` (no recomendado). |
| `fcr_skip_visitor` | Filtro para excluir visitantes de la redirección. |
| `fcr_cloudflare_ranges` | Filtro de los rangos IP de Cloudflare. |
| `fcr_ipinfo_timeout` | Filtro del timeout de la API de ipinfo (2 s por defecto). |

## Documentación

- **[Guía completa](docs/README.md)**: todos los ajustes, la base local, la configuración de Cloudflare, nginx y Apache, hreflang, la caché, el endpoint REST y la estructura del código.
- **[CHANGELOG](CHANGELOG.md)**: historial de versiones.

## Licencia

[MIT](https://opensource.org/licenses/MIT) © [Fabio Baccaglioni](https://www.fabio.com.ar)
