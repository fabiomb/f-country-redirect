=== F Country Redirect ===
Contributors: fabiomb
Tags: geolocation, redirect, country, mmdb, ipinfo
Requires at least: 5.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.15.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Redirecciona a tus visitantes segun el pais detectado por su IP, con reglas configurables por pagina y soporte para plugins de cache.

== Description ==

F Country Redirect detecta el pais de origen de un visitante a partir de su direccion IP y lo redirige a una pagina destino definida para ese pais.

Caracteristicas:

* Reglas por pagina: pagina origen, destino por defecto y destinos por grupo de paises (N paises a un destino).
* Bloqueo de mercado opcional: las paginas destino de una regla solo se muestran a los paises de su grupo.
* Fuentes de geolocalizacion:
  * ipinfo.io API (tiempo real con token).
  * Base local MMDB en disco (ipinfo o MaxMind GeoLite2), leida directamente sin importar a MySQL.
  * Pais provisto por el servidor / CDN (Cloudflare CF-IPCountry, GeoIP de nginx o Apache), con fuente de respaldo opcional.
* Modo de cache: redireccion en el servidor (PHP) o en el cliente (JavaScript + REST) para convivir con plugins de cache de paginas.
* Prevencion de loops, exclusion de bots y de usuarios que pueden editar la pagina, y cache de resultados IP -> pais.

== Installation ==

1. Copia la carpeta `f-country-redirect` en `/wp-content/plugins/`.
2. Activa el plugin desde el menu Plugins.
3. Entra en "F Country Redirect > Ajustes", elegi la fuente de datos y activa el redireccionamiento.
4. Para base local, carga el token de ipinfo o la license key de MaxMind en Ajustes y descarga el archivo MMDB en "Base de datos".
5. Crea tus reglas en "F Country Redirect > Reglas".

== Frequently Asked Questions ==

= Funciona con plugins de cache? =

Si. Activa el modo de cache "Cliente (JavaScript + REST)" en Ajustes. La decision de pais se resuelve por IP en el servidor a traves de un endpoint REST no cacheable; un script inline en el head redirige y, opcionalmente, oculta la pagina hasta tener la respuesta (anti-parpadeo). El modo Cliente depende de JavaScript: si ningun visitante debe poder ver el contenido de otro mercado, usa el modo Servidor.

= Soporta IPv6? =

Si. Tanto ipinfo.io (API) como las bases locales MMDB (ipinfo y MaxMind GeoLite2) cubren IPv4 e IPv6.

== Changelog ==

= 1.15.0 =
* Bloqueo de mercado por regla: las paginas destino del sitio solo se muestran a los paises que la regla manda ahi; los demas van a donde los mandaria la pagina origen (modo Servidor y Cliente, diagnostico, WP-CLI, exportar/importar).

= 1.14.0 =
* Contenido por pais: shortcode [fcr_country include="AR,@LATAM" exclude="MX"] y bloque "Contenido por pais", decididos en el servidor; las paginas que los usan no se cachean.

Historial completo en CHANGELOG.md.
