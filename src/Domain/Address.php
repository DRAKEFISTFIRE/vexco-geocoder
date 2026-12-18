<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Domain;

/**
 * Dirección ya limpia y lista para enviar a Nominatim. Inmutable.
 */
final class Address
{
    /**
     * @param list<string> $notes correcciones aplicadas a los datos originales (para el log y el campo motivo)
     */
    public function __construct(
        public readonly string $street,
        public readonly ?string $city,
        public readonly ?string $state,
        public readonly ?string $postalCode,
        public readonly string $countryCode,
        public readonly bool $countryAssumed,
        public readonly array $notes = [],
    ) {
    }

    /**
     * Número de portal de la calle, si lo hay. "Calle 2 de Mayo" y "s/n" no cuentan.
     */
    public function houseNumber(): ?int
    {
        return preg_match('/\b(\d{1,4})[a-z]?\b(?!\s+de\b)/iu', $this->street, $m) === 1
            ? (int) $m[1]
            : null;
    }

    public function hasHouseNumber(): bool
    {
        return $this->houseNumber() !== null;
    }

    /** Dirección sin calle: solo ciudad y/o código postal (modo --area-fallback). */
    public function isAreaOnly(): bool
    {
        return $this->street === '';
    }

    /** Texto libre para el parámetro q de Nominatim. */
    public function toQuery(): string
    {
        $parts = $this->street === '' ? [] : [$this->street];

        $locality = trim(($this->postalCode ?? '') . ' ' . ($this->city ?? ''));
        if ($locality !== '') {
            $parts[] = $locality;
        }

        if ($this->state !== null && strcasecmp($this->state, (string) $this->city) !== 0) {
            $parts[] = $this->state;
        }

        return implode(', ', $parts);
    }
}