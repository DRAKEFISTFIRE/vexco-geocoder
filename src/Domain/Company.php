<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Domain;

/**
 * Datos de una empresa de HubSpot relevantes para geocodificar. Inmutable.
 * Los valores vacíos o con solo espacios se guardan como null.
 */
final class Company
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $name,
        public readonly ?string $domain,
        public readonly ?string $address,
        public readonly ?string $address2,
        public readonly ?string $city,
        public readonly ?string $state,
        public readonly ?string $zip,
        public readonly ?string $country,
        public readonly ?string $geoStatus,
        public readonly ?string $geoFingerprint = null,
    ) {
    }

    /**
     * @param array<string, mixed> $item elemento de "results" de la API de HubSpot
     */
    public static function fromApi(array $item, string $statusProperty, ?string $fingerprintProperty = null): self
    {
        $props = is_array($item['properties'] ?? null) ? $item['properties'] : [];

        return new self(
            id: (string) ($item['id'] ?? ''),
            name: self::clean($props['name'] ?? null),
            domain: self::clean($props['domain'] ?? null),
            address: self::clean($props['address'] ?? null),
            address2: self::clean($props['address2'] ?? null),
            city: self::clean($props['city'] ?? null),
            state: self::clean($props['state'] ?? null),
            zip: self::clean($props['zip'] ?? null),
            country: self::clean($props['country'] ?? null),
            geoStatus: self::clean($props[$statusProperty] ?? null),
            geoFingerprint: $fingerprintProperty === null ? null : self::clean($props[$fingerprintProperty] ?? null),
        );
    }

    private static function clean(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}