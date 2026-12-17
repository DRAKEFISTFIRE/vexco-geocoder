<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim\Variant;

use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Nominatim\GeocodeHit;

/**
 * Reformulación de una dirección para reintentar una búsqueda sin resultados.
 */
interface AddressVariant
{
    /** @return Address|null null si la variante no es aplicable a esta dirección */
    public function apply(Address $address): ?Address;

    /** @return bool false si el resultado de la variante no es creíble para la dirección original */
    public function accepts(Address $original, GeocodeHit $hit): bool;
}