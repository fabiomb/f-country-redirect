=== F Country Redirect ===
Contributors: fabiomb
Tags: geolocation, redirect, country, mmdb, ipinfo
Requires at least: 5.6
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.1.7
License: MIT
License URI: https://opensource.org/licenses/MIT

Redirecciona a tus visitantes segun el pais detectado por su IP, con reglas configurables por pagina y soporte para plugins de cache.

== Description ==

F Country Redirect detecta el pais de origen de un visitante a partir de su direccion IP y lo redirige a una pagina destino definida para ese pais.

Caracteristicas:

* Reglas por pagina: pagina origen, destino por defecto y destinos por grupo de paises (N paises a un destino).
* Fuentes de geolocalizacion:
  * ipinfo.io API (tiempo real con token).
  * Base local MMDB en disco (ipinfo o MaxMind GeoLite2), leida directamente sin importar a MySQL.
* Modo de cache: redireccion en el servidor (PHP) o en el cliente (JavaScript + REST) para convivir con plugins de cache de paginas.
* Prevencion de loops, exclusion de bots y de administradores, y cache de resultados IP -> pais.

== Installation ==

1. Copia la carpeta `f-country-redirect` en `/wp-content/plugins/`.
2. Activa el plugin desde el menu Plugins.
3. Entra en "F Country Redirect > Ajustes", elegi la fuente de datos y activa el redireccionamiento.
4. Para base local, carga el token de ipinfo o la license key de MaxMind en Ajustes y descarga el archivo MMDB en "Base de datos".
5. Crea tus reglas en "F Country Redirect > Reglas".

== Frequently Asked Questions ==

= Funciona con plugins de cache? =

Si. Activa el modo de cache "Cliente (JavaScript + REST)" en Ajustes. La decision de pais se resuelve por IP en el servidor a traves de un endpoint REST no cacheable.

= Soporta IPv6? =

Si. Tanto ipinfo.io (API) como las bases locales MMDB (ipinfo y MaxMind GeoLite2) cubren IPv4 e IPv6.

== Changelog ==

= 1.1.7 =
* Corregido: un error de la API de ipinfo (timeout, 429, etc.) ya no se cachea como "sin pais" durante todo el TTL; se cachea 60 segundos y se muestra en Ajustes y en las pantallas del plugin.
* Rendimiento: timeout de 2 s y circuit breaker de 5 minutos tras 5 errores seguidos.

Historial completo en CHANGELOG.md.
