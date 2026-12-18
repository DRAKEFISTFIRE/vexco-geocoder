<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Classification\ResultClassifier;
use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Domain\Classification;
use Vexco\Geocoding\Domain\GeocodeStatus;
use Vexco\Geocoding\Nominatim\GeocodeHit;

final class ResultClassifierTest extends TestCase
{
    private function address(
        string $street = 'Carrer de Balmes 22',
        ?string $city = 'Barcelona',
        ?string $zip = '08007',
        array $notes = [],
    ): Address {
        return new Address($street, $city, null, $zip, 'es', false, $notes);
    }

    /** @param array<string, string> $address */
    private function hit(array $address = [], int $rank = 30): GeocodeHit
    {
        return new GeocodeHit(
            lat: 41.3874,
            lon: 2.1686,
            displayName: 'Resultado de prueba, Barcelona',
            category: 'building',
            type: 'yes',
            addressType: 'building',
            placeRank: $rank,
            address: $address + [
                'house_number' => '22',
                'road' => 'Carrer de Balmes',
                'city' => 'Barcelona',
                'postcode' => '08007',
                'country_code' => 'es',
            ],
        );
    }

    private function classify(Address $address, ?GeocodeHit $hit): Classification
    {
        return (new ResultClassifier())->classify($address, $hit);
    }

    public function testExactBuildingMatchIsOk(): void
    {
        $result = $this->classify($this->address(), $this->hit());

        $this->assertSame(GeocodeStatus::Ok, $result->status);
        $this->assertNull($result->reason);
        $this->assertEqualsWithDelta(41.3874, $result->lat, 0.00001);
    }

    public function testNoResultIsNotFound(): void
    {
        $result = $this->classify($this->address(), null);

        $this->assertSame(GeocodeStatus::NotFound, $result->status);
        $this->assertNull($result->lat);
        $this->assertStringContainsString('Balmes', $result->reason);
    }

    public function testTooBroadAreaIsNotFound(): void
    {
        $result = $this->classify($this->address(), $this->hit(['road' => 'Cataluña'], 12));

        $this->assertSame(GeocodeStatus::NotFound, $result->status);
        $this->assertNull($result->lat);
    }

    public function testStreetLevelResultForAnAddressWithNumberIsApproximate(): void
    {
        $hit = new GeocodeHit(41.3874, 2.1686, 'Carrer de Balmes, Barcelona', 'highway', 'residential', 'road', 26, [
            'road' => 'Carrer de Balmes', 'city' => 'Barcelona', 'postcode' => '08007', 'country_code' => 'es',
        ]);

        $result = $this->classify($this->address(), $hit);

        $this->assertSame(GeocodeStatus::Approximate, $result->status);
        $this->assertNotNull($result->lat);
        $this->assertStringContainsString('no devuelve el número 22', $result->reason);
    }

    public function testAddressWithoutHouseNumberIsAtBestApproximate(): void
    {
        $result = $this->classify($this->address('Carrer de Balmes'), $this->hit());

        $this->assertSame(GeocodeStatus::Approximate, $result->status);
        $this->assertStringContainsString('no incluye número', $result->reason);
    }

    public function testDifferentCityNeedsReviewButKeepsCoordinates(): void
    {
        $result = $this->classify($this->address(city: 'Badalona'), $this->hit());

        $this->assertSame(GeocodeStatus::Review, $result->status);
        $this->assertNotNull($result->lat);
        $this->assertStringContainsString('Badalona', $result->reason);
    }

    public function testCityMatchIgnoresAccentsAndArticles(): void
    {
        $hit = $this->hit(['city' => "L'Hospitalet de Llobregat", 'postcode' => '08901']);
        $result = $this->classify($this->address('Carrer de Balmes 22', 'Hospitalet de Llobregat', '08901'), $hit);

        $this->assertSame(GeocodeStatus::Ok, $result->status);
    }

    public function testNeighbourhoodNameCountsAsCity(): void
    {
        $hit = $this->hit(['city' => 'Barcelona', 'suburb' => 'Poblenou']);

        $this->assertSame(GeocodeStatus::Ok, $this->classify($this->address(city: 'Poblenou'), $hit)->status);
    }

    public function testPostalCodeFromAnotherProvinceNeedsReview(): void
    {
        $result = $this->classify($this->address(zip: '28001'), $this->hit());

        $this->assertSame(GeocodeStatus::Review, $result->status);
        $this->assertStringContainsString('otra provincia', $result->reason);
    }

    public function testDifferentPostalCodeInSameProvinceIsAccepted(): void
    {
        $result = $this->classify($this->address(zip: '08011'), $this->hit());

        $this->assertSame(GeocodeStatus::Ok, $result->status);
    }

    public function testDifferentStreetNeedsReview(): void
    {
        $result = $this->classify($this->address(), $this->hit(['road' => 'Carrer de Mallorca']));

        $this->assertSame(GeocodeStatus::Review, $result->status);
        $this->assertStringContainsString('Mallorca', $result->reason);
    }

    public function testStreetTypeAndLanguageDifferencesAreIgnored(): void
    {
        $result = $this->classify($this->address('Calle Balmes 22'), $this->hit());
        $this->assertSame(GeocodeStatus::Ok, $result->status);

        $result = $this->classify(
            $this->address('Paseo de Gracia 10'),
            $this->hit(['road' => 'Passeig de Gràcia', 'house_number' => '10'])
        );
        $this->assertSame(GeocodeStatus::Ok, $result->status);
    }

    public function testDifferentHouseNumberNeedsReview(): void
    {
        $result = $this->classify($this->address(), $this->hit(['house_number' => '48']));

        $this->assertSame(GeocodeStatus::Review, $result->status);
        $this->assertStringContainsString('número', $result->reason);
    }

    public function testHouseNumberRangesAndListsAreUnderstood(): void
    {
        $this->assertSame(GeocodeStatus::Ok, $this->classify($this->address(), $this->hit(['house_number' => '20-24']))->status);
        $this->assertSame(GeocodeStatus::Ok, $this->classify($this->address(), $this->hit(['house_number' => '22;24']))->status);
        $this->assertSame(GeocodeStatus::Review, $this->classify($this->address(), $this->hit(['house_number' => '30-34']))->status);
    }

    public function testCountryMismatchNeedsReview(): void
    {
        $result = $this->classify($this->address(), $this->hit(['country_code' => 'fr']));

        $this->assertSame(GeocodeStatus::Review, $result->status);
    }

    public function testAdjustmentsAreAppendedToNonOkReasons(): void
    {
        $address = $this->address('Carrer de Balmes', notes: ['Sin país: se asume «ES».']);

        $result = $this->classify($address, $this->hit());

        $this->assertStringContainsString('Ajustes aplicados: Sin país', $result->reason);
    }

    public function testResultWithoutRoadSkipsStreetCheck(): void
    {
        $hit = new GeocodeHit(41.4, 2.2, 'Poblenou, Barcelona', 'place', 'suburb', 'suburb', 20, [
            'suburb' => 'Poblenou', 'city' => 'Barcelona', 'country_code' => 'es',
        ]);

        $result = $this->classify($this->address(), $hit);

        $this->assertSame(GeocodeStatus::Approximate, $result->status);
    }

    public function testBuildingLevelResultWithoutHouseNumberIsNotOk(): void
    {
        // Punto de interés o edificio sin número: tiene place_rank 30 pero no confirma el portal.
        $hit = new GeocodeHit(41.3874, 2.1686, 'Mercat de Balmes, Barcelona', 'amenity', 'marketplace', 'amenity', 30, [
            'road' => 'Carrer de Balmes', 'city' => 'Barcelona', 'postcode' => '08007', 'country_code' => 'es',
        ]);

        $result = $this->classify($this->address(), $hit);

        $this->assertSame(GeocodeStatus::Approximate, $result->status);
        $this->assertNotNull($result->lat);
        $this->assertStringContainsString('no devuelve el número 22', $result->reason);
    }

    public function testHouseNumberFromResultIsRequiredForOkEvenWithExactStreet(): void
    {
        $withNumber = $this->classify($this->address(), $this->hit(['house_number' => '22']));
        $withoutNumber = $this->classify($this->address(), new GeocodeHit(
            41.3874, 2.1686, 'Carrer de Balmes, Barcelona', 'building', 'yes', 'building', 30, [
                'road' => 'Carrer de Balmes', 'city' => 'Barcelona', 'postcode' => '08007', 'country_code' => 'es',
            ]
        ));

        $this->assertSame(GeocodeStatus::Ok, $withNumber->status);
        $this->assertSame(GeocodeStatus::Approximate, $withoutNumber->status);
    }

    public function testAreaOnlyAddressIsApproximateAndNeverOk(): void
    {
        $address = new Address('', 'Barcelona', null, '08007', 'es', false, ['Sin calle: solo se sitúa la zona (ciudad y código postal).']);
        $hit = new GeocodeHit(41.39, 2.16, 'Barcelona, Cataluña, España', 'boundary', 'administrative', 'city', 16, [
            'city' => 'Barcelona', 'country_code' => 'es',
        ]);

        $result = $this->classify($address, $hit);

        $this->assertSame(GeocodeStatus::Approximate, $result->status);
        $this->assertNotNull($result->lat);
        $this->assertStringContainsString('no tiene calle', $result->reason);
    }

    public function testAreaOnlyAddressInAnotherCityStillNeedsReview(): void
    {
        $address = new Address('', 'Badalona', null, null, 'es', false);
        $hit = new GeocodeHit(41.39, 2.16, 'Barcelona, Cataluña, España', 'boundary', 'administrative', 'city', 16, [
            'city' => 'Barcelona', 'country_code' => 'es',
        ]);

        $this->assertSame(GeocodeStatus::Review, $this->classify($address, $hit)->status);
    }
}