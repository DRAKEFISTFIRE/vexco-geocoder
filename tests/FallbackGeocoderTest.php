<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Nominatim\FallbackGeocoder;
use Vexco\Geocoding\Nominatim\GeocodeHit;
use Vexco\Geocoding\Nominatim\Geocoder;
use Vexco\Geocoding\Nominatim\Variant\WithoutCountry;
use Vexco\Geocoding\Nominatim\Variant\WithoutStreetType;

final class FallbackGeocoderTest extends TestCase
{
    public function testRetriesWithoutStreetTypeWhenNothingIsFound(): void
    {
        $hit = new GeocodeHit(41.4, 2.17, '', '', '', '', 30, []);
        $inner = $this->createMock(Geocoder::class);
        $inner->expects(self::exactly(2))->method('search')->willReturnCallback(
            static fn (Address $a): ?GeocodeHit => $a->street === 'Mallorca 401' ? $hit : null
        );

        $geocoder = new FallbackGeocoder($inner, [new WithoutStreetType()]);

        self::assertSame($hit, $geocoder->search($this->address('Calle Mallorca, 401', false)));
    }

    public function testCountryIsOnlyRelaxedWhenTheCompanyProvidedIt(): void
    {
        $variant = new WithoutCountry();

        self::assertNull($variant->apply($this->address('Calle Mayor 1', true)));
        self::assertSame('', $variant->apply($this->address('Calle Mayor 1', false))?->countryCode);
    }

    private function address(string $street, bool $countryAssumed): Address
    {
        return new Address($street, 'Madrid', null, null, 'es', $countryAssumed);
    }
}