# Geocodificación de empresas de HubSpot con Nominatim

Obtiene latitud y longitud de las empresas con `ejercicio_geo_seed = true` y las guarda en
propiedades `geo_[nombre]_*`. No modifica ningún dato existente.

## Requisitos

- PHP 8.2 o superior (`curl`, `json`, `mbstring`) y Composer.
- Token de una Private App de HubSpot con: `crm.objects.companies.read`, `crm.objects.companies.write`,
  `crm.schemas.companies.read`, `crm.schemas.companies.write`.

## Instalación

    composer install
    cp .env.example .env    # y rellenar token, nombre y email de contacto

## Uso

    php bin/geocode --dry-run    # simulación: no escribe en HubSpot
    php bin/geocode              # nuevas, ERROR_TEMPORAL o con dirección cambiada
    php bin/geocode --force      # reprocesa todas
    php bin/geocode --limit=10

El grupo y las propiedades se crean en la primera ejecución real.
Códigos de salida: 0 correcto, 1 con problemas, 2 error de configuración o de uso.
Para automatizarlo basta programar `php bin/geocode` (cron o Programador de tareas).

## Arquitectura

| Carpeta | Responsabilidad |
|---|---|
| `src/HubSpot` | Cliente HTTP, propiedades, lectura de empresas y escritura de resultados |
| `src/Address` | Limpieza y validación de direcciones |
| `src/Nominatim` | Cliente, caché, límite de peticiones y variantes de búsqueda |
| `src/Classification` | Decisión del estado |
| `src/Service` | Orquestación y resumen |

## Tests

    composer test

No hacen llamadas reales a HubSpot ni a Nominatim.