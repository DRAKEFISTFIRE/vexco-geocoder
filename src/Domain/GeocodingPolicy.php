<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Domain;

/**
 * Decide si una empresa necesita geocodificarse.
 */
final class GeocodingPolicy
{
    public function isPending(Company $company): bool
    {
        return $company->geoStatus === null
            || $company->geoStatus === GeocodeStatus::TemporaryError->value
            || $company->geoFingerprint !== AddressFingerprint::of($company);
    }
}