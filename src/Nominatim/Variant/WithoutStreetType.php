<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim\Variant;

use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Nominatim\GeocodeHit;

/**
 * «Calle Mallorca, 401» -> «Mallorca 401». En OSM la vía puede llamarse «Carrer de Mallorca»
 * y el tipo en otro idioma impide encontrarla.
 */
final class WithoutStreetType implements AddressVariant
{
    private const STREET_TYPE = '/^(?:calle|carrer)\s+/iu';

    public function apply(Address $address): ?Address
    {
        if (!$address->hasHouseNumber() || preg_match(self::STREET_TYPE, $address->street) !== 1) {
            return null;
        }

        $street = (string) preg_replace([self::STREET_TYPE, '/\s*,\s*(?=\d)/u'], ['', ' '], $address->street);

        return new Address(
            street: $street,
            city: $address->city,
            state: $address->state,
            postalCode: $address->postalCode,
            countryCode: $address->countryCode,
            countryAssumed: $address->countryAssumed,
            notes: $address->notes,
        );
    }

    public function accepts(Address $original, GeocodeHit $hit): bool
    {
        return true; // el clasificador ya contrasta calle, ciudad y número
    }
}