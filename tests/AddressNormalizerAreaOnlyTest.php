<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Address\AddressNormalizer;
use Vexco\Geocoding\Address\NormalizationResult;
use Vexco\Geocoding\Domain\Company;

final class AddressNormalizerAreaOnlyTest extends TestCase
{
    /** @param array<string, ?string> $fields */
    private function normalize(array $fields, bool $allowAreaOnly): NormalizationResult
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

        return (new AddressNormalizer('es', $allowAreaOnly))->normalize($company);
    }

    public function testWithoutStreetIsSkippedByDefault(): void
    {
        $result = $this->normalize(['city' => 'Barcelona', 'zip' => '08007'], false);

        $this->assertTrue($result->isSkipped());
        $this->assertStringContainsString('no tiene dirección', $result->skipReason);
    }

    public function testWithoutStreetButWithCityIsReadyWhenAreaFallbackIsEnabled(): void
    {
        $result = $this->normalize(['city' => 'Barcelona', 'zip' => '08007'], true);

        $this->assertFalse($result->isSkipped());
        $this->assertTrue($result->address->isAreaOnly());
        $this->assertSame('08007 Barcelona', $result->address->toQuery());
        $this->assertSame('es', $result->address->countryCode);
        $this->assertFalse($result->address->hasHouseNumber());
    }

    public function testPostalCodeWithoutCityIsNotEnoughForAreaFallback(): void
    {
        $result = $this->normalize(['zip' => '08007'], true);

        $this->assertTrue($result->isSkipped());
    }

    public function testNothingAtAllIsStillSkippedWithAreaFallback(): void
    {
        $this->assertTrue($this->normalize([], true)->isSkipped());
    }

    public function testFourDigitPostalCodeGetsItsLeadingZeroInAreaMode(): void
    {
        $result = $this->normalize(['city' => 'Badalona', 'zip' => '8911'], true);

        $this->assertSame('08911 Badalona', $result->address->toQuery());
    }

    public function testPostalCodeInsideCityFieldIsExtractedInAreaMode(): void
    {
        $result = $this->normalize(['city' => '08911 Badalona'], true);

        $this->assertSame('08911 Badalona', $result->address->toQuery());
    }

    public function testUnknownCountryIsStillSkippedInAreaMode(): void
    {
        $result = $this->normalize(['city' => 'Barcelona', 'country' => 'Narnia'], true);

        $this->assertTrue($result->isSkipped());
        $this->assertStringContainsString('País no reconocido', $result->skipReason);
    }

    public function testAreaFallbackDoesNotChangeCompaniesThatHaveAStreet(): void
    {
        $with = $this->normalize(['address' => 'Carrer de Balmes 22', 'city' => 'Barcelona'], true);
        $without = $this->normalize(['address' => 'Carrer de Balmes 22', 'city' => 'Barcelona'], false);

        $this->assertSame($without->address->toQuery(), $with->address->toQuery());
        $this->assertFalse($with->address->isAreaOnly());
    }

    public function testPlaceholderStreetCountsAsMissingStreet(): void
    {
        $result = $this->normalize(['address' => 'N/A', 'city' => 'Barcelona'], true);

        $this->assertTrue($result->address->isAreaOnly());
    }
}