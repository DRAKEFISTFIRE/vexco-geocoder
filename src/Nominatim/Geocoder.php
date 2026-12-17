<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim;

use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Exception\NominatimException;

/**
 * Contrato de un geocodificador. Permite sustituir Nominatim por un doble en los tests.
 */
interface Geocoder
{
    /**
     * @return GeocodeHit|null null si no encuentra nada
     * @throws NominatimException si el servicio falla de forma reintentable
     */
    public function search(Address $address): ?GeocodeHit;
}
