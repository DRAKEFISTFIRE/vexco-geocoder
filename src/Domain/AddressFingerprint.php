<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Domain;

/**
 * Huella de la dirección de una empresa. Si cambia, hay que volver a geocodificarla.
 * Ignora mayúsculas y espacios sobrantes, que no cambian la ubicación.
 */
final class AddressFingerprint
{
    public static function of(Company $company): string
    {
        $parts = [
            $company->address, $company->address2, $company->city,
            $company->state, $company->zip, $company->country,
        ];

        $normalized = array_map(
            static fn (?string $part): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $part))),
            $parts
        );

        return sha1(implode('|', $normalized));
    }
}