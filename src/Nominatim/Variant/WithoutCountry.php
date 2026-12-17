<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim\Variant;

use Vexco\Geocoding\Domain\Address;

/**
 * Busca sin filtro de país, por si el país guardado es erróneo. El resultado se clasifica
 * contra la dirección original, por lo que un país distinto acaba en REVISAR.
 */
final class WithoutCountry implements AddressVariant
{
    public function apply(Address $address): ?Address
    {
        // Si el país lo pusimos nosotros por defecto, no hay un dato de la empresa que contrastar.
        if ($address->countryAssumed) {
            return null;
        }

        return new Address(
            street: $address->street,
            city: $address->city,
            state: $address->state,
            postalCode: $address->postalCode,
            countryCode: '',
            countryAssumed: false,
            notes: $address->notes,
        );
    }
}