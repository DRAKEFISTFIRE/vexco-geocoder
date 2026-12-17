<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim;

use Vexco\Geocoding\Exception\NominatimException;

/**
 * Primer resultado devuelto por Nominatim (formato jsonv2). Inmutable.
 */
final class GeocodeHit
{
    /**
     * @param array<string, string> $address desglose de la dirección (addressdetails=1)
     */
    public function __construct(
        public readonly float $lat,
        public readonly float $lon,
        public readonly string $displayName,
        public readonly string $category,
        public readonly string $type,
        public readonly string $addressType,
        public readonly int $placeRank,
        public readonly array $address,
    ) {
    }

    /**
     * @param array<string, mixed> $raw elemento del array JSON de Nominatim
     * @throws NominatimException si faltan las coordenadas o están fuera de rango
     */
    public static function fromNominatim(array $raw): self
    {
        $lat = $raw['lat'] ?? null;
        $lon = $raw['lon'] ?? null;

        if (!is_numeric($lat) || !is_numeric($lon)
            || abs((float) $lat) > 90 || abs((float) $lon) > 180) {
            throw new NominatimException('Nominatim devolvió coordenadas no válidas.', 200);
        }

        $address = [];
        foreach ((array) ($raw['address'] ?? []) as $key => $value) {
            if (is_scalar($value)) {
                $address[(string) $key] = (string) $value;
            }
        }

        return new self(
            lat: (float) $lat,
            lon: (float) $lon,
            displayName: (string) ($raw['display_name'] ?? ''),
            category: (string) ($raw['category'] ?? ''),
            type: (string) ($raw['type'] ?? ''),
            addressType: (string) ($raw['addresstype'] ?? ''),
            placeRank: (int) ($raw['place_rank'] ?? 0),
            address: $address,
        );
    }

    public function hasHouseNumber(): bool
    {
        return isset($this->address['house_number']);
    }

    public function road(): ?string
    {
        return $this->address['road'] ?? $this->address['pedestrian'] ?? null;
    }

    public function postcode(): ?string
    {
        return $this->address['postcode'] ?? null;
    }

    public function countryCode(): ?string
    {
        return isset($this->address['country_code']) ? strtolower($this->address['country_code']) : null;
    }

    /** Ciudad, pueblo o municipio, lo que haya. */
    public function locality(): ?string
    {
        foreach (['city', 'town', 'village', 'municipality', 'hamlet'] as $key) {
            if (isset($this->address[$key])) {
                return $this->address[$key];
            }
        }

        return null;
    }
}
