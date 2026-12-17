<?php

declare(strict_types=1);

namespace Vexco\Geocoding;

use Dotenv\Dotenv;
use Vexco\Geocoding\Exception\ConfigurationException;

/**
 * Configuración inmutable de la aplicación.
 * Única clase que sabe de variables de entorno; el resto recibe un Config.
 */
final class Config
{
    public function __construct(
        public readonly string $hubspotToken,
        public readonly string $ownerSlug,
        public readonly string $ownerName,
        public readonly string $nominatimBaseUrl,
        public readonly string $nominatimUserAgent,
        public readonly string $defaultCountry,
    ) {
    }

    public static function fromEnvironment(string $basePath): self
    {
        Dotenv::createImmutable($basePath)->safeLoad();

        return self::fromArray($_ENV);
    }

    /**
     * @param array<string, mixed> $env
     */
    public static function fromArray(array $env): self
    {
        $token = self::required($env, 'HUBSPOT_TOKEN');
        if (str_contains($token, 'xxxxxxxx')) {
            throw new ConfigurationException('HUBSPOT_TOKEN contiene el valor de ejemplo.');
        }

        $slug = self::required($env, 'GEO_OWNER_SLUG');
        if (!preg_match('/^[a-z0-9]+$/', $slug)) {
            throw new ConfigurationException(
                'GEO_OWNER_SLUG debe ir en minúsculas, sin tildes, espacios ni símbolos.'
            );
        }

        $userAgent = self::required($env, 'NOMINATIM_USER_AGENT');
        if (str_contains($userAgent, 'tu@email.com')) {
            throw new ConfigurationException(
                'NOMINATIM_USER_AGENT debe incluir un contacto real (política de uso de OSM).'
            );
        }

        $country = strtolower(self::optional($env, 'NOMINATIM_DEFAULT_COUNTRY', 'es'));
        if (!preg_match('/^[a-z]{2}$/', $country)) {
            throw new ConfigurationException('NOMINATIM_DEFAULT_COUNTRY debe ser un código ISO de 2 letras.');
        }

        return new self(
            hubspotToken: $token,
            ownerSlug: $slug,
            ownerName: self::required($env, 'GEO_OWNER_NAME'),
            nominatimBaseUrl: rtrim(
                self::optional($env, 'NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'),
                '/'
            ),
            nominatimUserAgent: $userAgent,
            defaultCountry: $country,
        );
    }

    /** Nombre interno de una propiedad: geo_[nombre]_[sufijo]. */
    public function propertyName(string $suffix): string
    {
        return sprintf('geo_%s_%s', $this->ownerSlug, $suffix);
    }

    /** Nombre interno del grupo (HubSpot solo admite minúsculas, dígitos y _). */
    public function groupName(): string
    {
        return 'ejercicio_vexco_' . $this->ownerSlug;
    }

    /** Etiqueta visible: «Ejercicio Vexco – [Nombre]». */
    public function groupLabel(): string
    {
        return 'Ejercicio Vexco – ' . $this->ownerName;
    }

    /** @param array<string, mixed> $env */
    private static function required(array $env, string $key): string
    {
        $value = trim((string) ($env[$key] ?? ''));
        if ($value === '') {
            throw new ConfigurationException(sprintf('Falta la variable de entorno %s.', $key));
        }

        return $value;
    }

    /** @param array<string, mixed> $env */
    private static function optional(array $env, string $key, string $default): string
    {
        $value = trim((string) ($env[$key] ?? ''));

        return $value === '' ? $default : $value;
    }
}
