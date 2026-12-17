<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Address\AddressNormalizer;
use Vexco\Geocoding\Address\NormalizationResult;
use Vexco\Geocoding\Domain\Company;

final class AddressNormalizerTest extends TestCase
{
    /** @param array<string, ?string> $fields */
    private function normalize(array $fields): NormalizationResult
    {
        $company = new Company(...($fields + [
            'id' => '1',
            'name' => 'Empresa',
            'domain' => null,
            'address' => null,
            'address2' => null,
            'city' => null,
            'state' => null,
            'zip' => null,
            'country' => null,
            'geoStatus' => null,
        ]));

        return (new AddressNormalizer('es'))->normalize($company);
    }

    public function testCompleteAddressIsReady(): void
    {
        $result = $this->normalize([
            'address' => 'Carrer de Balmes 22',
            'city' => 'Barcelona',
            'state' => 'Barcelona',
            'zip' => '08007',
            'country' => 'España',
        ]);

        $this->assertFalse($result->isSkipped());
        $this->assertSame('Carrer de Balmes 22, 08007 Barcelona', $result->address->toQuery());
        $this->assertSame('es', $result->address->countryCode);
        $this->assertFalse($result->address->countryAssumed);
        $this->assertTrue($result->address->hasHouseNumber());
    }

    public function testMissingStreetIsSkipped(): void
    {
        $result = $this->normalize(['city' => 'Badalona']);

        $this->assertTrue($result->isSkipped());
        $this->assertStringContainsString('no tiene dirección', $result->skipReason);
    }

    public function testPlaceholdersAreTreatedAsEmpty(): void
    {
        foreach (['N/A', '-', '  ?? ', 'xxx', 'Sin dirección'] as $value) {
            $this->assertTrue($this->normalize(['address' => $value, 'city' => 'Badalona'])->isSkipped(), $value);
        }
    }

    public function testEmailOrPhoneInsteadOfAddressIsSkipped(): void
    {
        $this->assertTrue($this->normalize(['address' => 'info@empresa.com', 'city' => 'Badalona'])->isSkipped());
        $this->assertTrue($this->normalize(['address' => '+34 933 123 456', 'city' => 'Badalona'])->isSkipped());
    }

    public function testStreetAloneWithoutCityOrZipIsSkipped(): void
    {
        $result = $this->normalize(['address' => 'Calle Mayor 5']);

        $this->assertTrue($result->isSkipped());
        $this->assertStringContainsString('ambigua', $result->skipReason);
    }

    public function testZipAloneIsEnoughAlongWithStreet(): void
    {
        $this->assertFalse($this->normalize(['address' => 'Calle Mayor 5', 'zip' => '08911'])->isSkipped());
    }

    public function testFloorAndDoorAreRemoved(): void
    {
        $a = $this->normalize(['address' => 'Carrer de Balmes 22, 3º 2ª', 'city' => 'Barcelona']);
        $b = $this->normalize(['address' => 'Passeig de Gràcia 55 Bajos', 'city' => 'Barcelona']);
        $c = $this->normalize(['address' => 'Calle Mayor 5B 2º 1ª', 'city' => 'Madrid']);

        $this->assertSame('Carrer de Balmes 22', $a->address->street);
        $this->assertSame('Passeig de Gràcia 55', $b->address->street);
        $this->assertSame('Calle Mayor 5B', $c->address->street);
    }

    public function testStreetNamesContainingUnitWordsAreKept(): void
    {
        $result = $this->normalize(['address' => 'Carrer del Portal Nou 10', 'city' => 'Badalona']);

        $this->assertSame('Carrer del Portal Nou 10', $result->address->street);
    }

    public function testAbbreviationsAreExpanded(): void
    {
        $this->assertSame('Calle Mayor 3', $this->normalize(['address' => 'C/Mayor 3', 'city' => 'X'])->address->street);
        $this->assertSame('Calle Mayor 3', $this->normalize(['address' => 'Cl Mayor 3', 'city' => 'X'])->address->street);
        $this->assertSame('Avenida Diagonal 100', $this->normalize(['address' => 'Av. Diagonal 100', 'city' => 'X'])->address->street);
        $this->assertSame('Plaza Catalunya 1', $this->normalize(['address' => 'Pl. Catalunya 1', 'city' => 'X'])->address->street);
    }

    public function testStreetsStartingLikeAnAbbreviationAreNotMangled(): void
    {
        $this->assertSame('Clot 10', $this->normalize(['address' => 'Clot 10', 'city' => 'Barcelona'])->address->street);
        $this->assertSame('Avenida Madrid 4', $this->normalize(['address' => 'Avenida Madrid 4', 'city' => 'X'])->address->street);
    }

    public function testPostalCodeAndCityAreExtractedFromAddressField(): void
    {
        $result = $this->normalize(['address' => 'Carrer Major 5, 08911 Badalona']);

        $this->assertFalse($result->isSkipped());
        $this->assertSame('Carrer Major 5', $result->address->street);
        $this->assertSame('Badalona', $result->address->city);
        $this->assertSame('08911', $result->address->postalCode);
    }

    public function testFourDigitSpanishZipGetsLeadingZero(): void
    {
        $result = $this->normalize(['address' => 'Calle Mayor 5', 'city' => 'Badalona', 'zip' => '8911']);

        $this->assertSame('08911', $result->address->postalCode);
    }

    public function testInvalidSpanishZipIsDroppedButCityKeepsItReady(): void
    {
        $result = $this->normalize(['address' => 'Calle Mayor 5', 'city' => 'Badalona', 'zip' => '99999']);

        $this->assertFalse($result->isSkipped());
        $this->assertNull($result->address->postalCode);
    }

    public function testHouseNumberCanComeFromAddress2(): void
    {
        $result = $this->normalize(['address' => 'Calle Mayor', 'address2' => '12', 'city' => 'Badalona']);

        $this->assertSame('Calle Mayor 12', $result->address->street);
    }

    public function testAddress2WithFloorInfoIsIgnored(): void
    {
        $result = $this->normalize(['address' => 'Calle Mayor 5', 'address2' => 'Planta 3', 'city' => 'Badalona']);

        $this->assertSame('Calle Mayor 5', $result->address->street);
    }

    public function testCountryHandling(): void
    {
        $missing = $this->normalize(['address' => 'Calle Mayor 5', 'city' => 'Badalona']);
        $this->assertSame('es', $missing->address->countryCode);
        $this->assertTrue($missing->address->countryAssumed);

        $france = $this->normalize(['address' => 'Rue de Rivoli 10', 'city' => 'Paris', 'country' => 'Francia']);
        $this->assertSame('fr', $france->address->countryCode);
        $this->assertFalse($france->address->countryAssumed);

        $unknown = $this->normalize(['address' => 'Calle Mayor 5', 'city' => 'Badalona', 'country' => 'Narnia']);
        $this->assertTrue($unknown->isSkipped());
    }

    public function testHouseNumberDetection(): void
    {
        $detect = fn (string $street): bool => $this->normalize(['address' => $street, 'city' => 'X'])->address->hasHouseNumber();

        $this->assertTrue($detect('Calle Mayor 5'));
        $this->assertTrue($detect('Calle Mayor 5B'));
        $this->assertFalse($detect('Calle Mayor s/n'));
        $this->assertFalse($detect('Calle 2 de Mayo'));
        $this->assertFalse($detect('Plaza Mayor'));
    }
}
