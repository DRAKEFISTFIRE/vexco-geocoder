# Geocodificación de empresas de HubSpot con Nominatim

Obtiene latitud y longitud de las empresas con `ejercicio_geo_seed = true` y las guarda en
propiedades `geo_[nombre]_*`. No modifica ningún dato existente.

## Requisitos

- PHP 8.2 o superior (`curl`, `json`, `mbstring`) y Composer.
- Token de una Private App de HubSpot con: `crm.objects.companies.read`, `crm.objects.companies.write`,
  `crm.schemas.companies.read`, `crm.schemas.companies.write`.

## Instalación

    composer install
    cp .env.example .env    # (PowerShell: Copy-Item .env.example .env)

Variables de `.env`:

| Variable | Obligatoria | Descripción |
|---|---|---|
| `HUBSPOT_TOKEN` | sí | Token de la Private App |
| `GEO_OWNER_SLUG` | sí | Tu nombre en minúsculas, sin tildes ni espacios |
| `GEO_OWNER_NAME` | sí | Nombre para la etiqueta del grupo |
| `NOMINATIM_USER_AGENT` | sí | Incluye un email de contacto real |
| `NOMINATIM_DEFAULT_COUNTRY` | no | País asumido si falta (por defecto `es`) |
| `NOMINATIM_BASE_URL` | no | Instancia propia de Nominatim |

## Uso

    php bin/geocode --dry-run    # simulación: no escribe en HubSpot
    php bin/geocode              # nuevas, ERROR_TEMPORAL o con dirección cambiada
    php bin/geocode --force      # reprocesa todas
    php bin/geocode --limit=10
    php bin/geocode --area-fallback --dry-run   # empresas sin calle pero con ciudad: se sitúa la zona

Sin `--area-fallback`, una empresa sin calle se omite (`OMITIDO`). Con él, si tiene ciudad, se
geocodifica por zona y queda como `APROXIMADA`, nunca como `OK`. Las ya omitidas solo se reprocesan
con `--force`, porque su dirección no ha cambiado.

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
| `src/Web`, `public/` | Aplicación web de consulta (HTML + JSON) |

## Aplicación web (solo lectura)

    php -S localhost:8080 -t public

Abre http://localhost:8080. Muestra las empresas seed con su estado guardado, y permite:

- Filtrar por texto, estado, y si tiene ciudad, calle, CP o número de portal.
- Mostrar u ocultar columnas (se recuerdan en el navegador) y exportar a CSV las filas visibles.
- Probar una dirección escrita a mano con las mismas reglas, sin guardar nada en HubSpot.
- Ver datos de ejemplo sin token (botón «Ver datos de ejemplo»).

Pensada para uso local: no tiene login, no la expongas en internet.

## Tests

    composer test
    node tests/js/filters.test.js    # lógica de filtros de la app web (requiere Node)

No hacen llamadas reales a HubSpot ni a Nominatim.

## Estados

`OK`, `APROXIMADA`, `REVISAR`, `NO_ENCONTRADA`, `ERROR_TEMPORAL` y `OMITIDO`. Los criterios están en `docs/documentacion.pdf`.

Los comandos de `docs/` están escritos para PowerShell.