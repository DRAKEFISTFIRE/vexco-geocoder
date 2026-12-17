<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim;

use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Nominatim\Variant\AddressVariant;

/**
 * Decorador: si la búsqueda no devuelve nada, prueba variantes de la dirección en orden.
 * La caché y el límite de 1 petición/segundo siguen aplicando a cada intento.
 */
final class FallbackGeocoder implements Geocoder
{
    /** @param list<AddressVariant> $variants */
    public function __construct(
        private readonly Geocoder $inner,
        private readonly array $variants,
    ) {
    }

    public function search(Address $address): ?GeocodeHit
    {
        $hit = $this->inner->search($address);

        foreach ($this->variants as $variant) {
            if ($hit !== null) {
                break;
            }

            $alternative = $variant->apply($address);
            if ($alternative !== null) {
                $candidate = $this->inner->search($alternative);
                if ($candidate !== null && $variant->accepts($address, $candidate)) {
                    $hit = $candidate;
                }
            }
        }

        return $hit;
    }
}