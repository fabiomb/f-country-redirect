# Changelog

Todos los cambios relevantes de este proyecto se documentan en este archivo.

El formato está basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y este proyecto adhiere a [Semantic Versioning](https://semver.org/lang/es/).

## [1.1.1] - 2026-10-01

### Corregido

- La prevención de loops ahora compara el destino contra la URL canónica de la página origen (host, ruta y query string normalizados, ignorando scheme, puertos por defecto, barra final, fragmento y `fcr_country`) en lugar de solo la ruta de la URL actual. Ya no se bloquean redirecciones legítimas a otro dominio con la misma ruta (por ejemplo, home → `https://example.com.ar/`), las redirecciones entre páginas funcionan con permalinks planos (`?page_id=N`) y en modo cliente un destino que apunta a la misma página origen ya no provoca un loop infinito de `location.replace` ([#1](https://github.com/fabiomb/f-country-redirect/issues/1)).

## [1.1.0] - 2026-08-10

- Versión base: fuentes ipinfo API, ipinfo MMDB local y MaxMind GeoLite2 MMDB local; modos servidor y cliente; modo de prueba.

## [1.0.0]

- Versión inicial.
