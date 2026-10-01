# Changelog

Todos los cambios relevantes de este proyecto se documentan en este archivo.

El formato está basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y este proyecto adhiere a [Semantic Versioning](https://semver.org/lang/es/).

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
