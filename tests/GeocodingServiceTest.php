<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Address\AddressNormalizer;
use Vexco\Geocoding\Classification\ResultClassifier;
use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Domain\Classification;
use Vexco\Geocoding\Domain\Company;
use Vexco\Geocoding\Domain\GeocodeStatus;
use Vexco\Geocoding\Exception\HubSpotApiException;
use Vexco\Geocoding\Exception\NominatimException;
use Vexco\Geocoding\HubSpot\ResultWriter;
use Vexco\Geocoding\Nominatim\GeocodeHit;
use Vexco\Geocoding\Nominatim\Geocoder;
use Vexco\Geocoding\Service\GeocodingService;

final class GeocodingServiceTest extends TestCase
{
    private function company(string $id = '1', ?string $address = 'Carrer de Balmes 22'): Company
    {
        return new Company(
            id: $id,
            name: 'Empresa ' . $id,
            domain: null,
            address: $address,
            address2: null,
            city: 'Barcelona',
            state: null,
            zip: '08007',
            country: 'España',
            geoStatus: null,
        );
    }

    private function buildingHit(): GeocodeHit
    {
        return new GeocodeHit(41.3874, 2.1686, 'Balmes 22, Barcelona', 'building', 'yes', 'building', 30, [
            'house_number' => '22',
            'road' => 'Carrer de Balmes',
            'city' => 'Barcelona',
            'postcode' => '08007',
            'country_code' => 'es',
        ]);
    }

    /** @param list<GeocodeHit|NominatimException|null> $queue */
    private function geocoder(array $queue): object
    {
        return new class ($queue) implements Geocoder {
            public int $calls = 0;

            /** @param list<GeocodeHit|NominatimException|null> $queue */
            public function __construct(private array $queue)
            {
            }

            public function search(Address $address): ?GeocodeHit
            {
                $this->calls++;
                $next = array_shift($this->queue);
                if ($next instanceof NominatimException) {
                    throw $next;
                }

                return $next;
            }
        };
    }

    /** @param list<HubSpotApiException|null> $failures un elemento por escritura; null = correcta */
    private function writer(array $failures = []): object
    {
        return new class ($failures) implements ResultWriter {
            /** @var list<array{string, GeocodeStatus}> */
            public array $written = [];

            /** @param list<HubSpotApiException|null> $failures */
            public function __construct(private array $failures)
            {
            }

            public function write(string $companyId, Classification $classification): void
            {
                $failure = array_shift($this->failures);
                if ($failure !== null) {
                    throw $failure;
                }
                $this->written[] = [$companyId, $classification->status];
            }
        };
    }

    private function service(object $geocoder, ?object $writer): GeocodingService
    {
        return new GeocodingService(new AddressNormalizer('es'), $geocoder, new ResultClassifier(), $writer);
    }

    public function testGeocodesClassifiesAndWritesEachCompany(): void
    {
        $writer = $this->writer();
        $summary = $this->service($this->geocoder([$this->buildingHit(), null]), $writer)
            ->run([$this->company('1'), $this->company('2')]);

        $this->assertSame([['1', GeocodeStatus::Ok], ['2', GeocodeStatus::NotFound]], $writer->written);
        $this->assertSame(1, $summary->count(GeocodeStatus::Ok));
        $this->assertSame(1, $summary->count(GeocodeStatus::NotFound));
        $this->assertSame(2, $summary->total());
        $this->assertFalse($summary->hasProblems());
    }

    public function testUnusableAddressIsSkippedWithoutCallingNominatim(): void
    {
        $geocoder = $this->geocoder([]);
        $writer = $this->writer();

        $summary = $this->service($geocoder, $writer)->run([$this->company('1', 'N/A')]);

        $this->assertSame(0, $geocoder->calls);
        $this->assertSame([['1', GeocodeStatus::Skipped]], $writer->written);
        $this->assertSame(1, $summary->count(GeocodeStatus::Skipped));
    }

    public function testNominatimFailureBecomesRetryableTemporaryError(): void
    {
        $writer = $this->writer();
        $summary = $this->service(
            $this->geocoder([new NominatimException('HTTP 503', 503), $this->buildingHit()]),
            $writer
        )->run([$this->company('1'), $this->company('2')]);

        $this->assertSame([['1', GeocodeStatus::TemporaryError], ['2', GeocodeStatus::Ok]], $writer->written);
        $this->assertTrue(GeocodeStatus::TemporaryError->isRetryable());
        $this->assertFalse($summary->isAborted());
    }

    public function testStopsAfterFiveConsecutiveNominatimFailures(): void
    {
        $failures = array_fill(0, 7, new NominatimException('HTTP 429', 429));
        $geocoder = $this->geocoder($failures);
        $writer = $this->writer();
        $companies = array_map(fn (int $i): Company => $this->company((string) $i), range(1, 7));

        $summary = $this->service($geocoder, $writer)->run($companies);

        $this->assertTrue($summary->isAborted());
        $this->assertSame(5, $geocoder->calls);
        $this->assertCount(5, $writer->written); // las 2 restantes quedan sin tocar (pendientes)
    }

    public function testASuccessResetsTheFailureCounter(): void
    {
        $fail = new NominatimException('HTTP 503', 503);
        $queue = [$fail, $fail, $fail, $fail, $this->buildingHit(), $fail, $fail, $fail, $fail];
        $companies = array_map(fn (int $i): Company => $this->company((string) $i), range(1, 9));

        $summary = $this->service($this->geocoder($queue), $this->writer())->run($companies);

        $this->assertFalse($summary->isAborted());
        $this->assertSame(9, $summary->total());
    }

    public function testDryRunClassifiesButWritesNothing(): void
    {
        $summary = $this->service($this->geocoder([$this->buildingHit()]), null)->run([$this->company()]);

        $this->assertSame(1, $summary->count(GeocodeStatus::Ok));
    }

    public function testTransientWriteFailureIsRecordedAndTheRunContinues(): void
    {
        $writer = $this->writer([new HubSpotApiException('HubSpot 500', 500), null]);

        $summary = $this->service($this->geocoder([$this->buildingHit(), $this->buildingHit()]), $writer)
            ->run([$this->company('1'), $this->company('2')]);

        $this->assertSame([['2', GeocodeStatus::Ok]], $writer->written);
        $this->assertCount(1, $summary->writeErrors());
        $this->assertStringContainsString('Empresa 1', $summary->writeErrors()[0]);
        $this->assertTrue($summary->hasProblems());
    }

    public function testInvalidHubSpotCredentialsAbortImmediately(): void
    {
        $writer = $this->writer([new HubSpotApiException('Unauthorized', 401)]);

        $this->expectException(HubSpotApiException::class);
        $this->service($this->geocoder([$this->buildingHit()]), $writer)->run([$this->company()]);
    }

    public function testReportsProgressForEveryCompany(): void
    {
        $seen = [];
        $this->service($this->geocoder([$this->buildingHit(), null]), null)->run(
            [$this->company('1'), $this->company('2')],
            function (int $position, int $total, Company $company, Classification $result) use (&$seen): void {
                $seen[] = [$position, $total, $company->id, $result->status];
            }
        );

        $this->assertSame([[1, 2, '1', GeocodeStatus::Ok], [2, 2, '2', GeocodeStatus::NotFound]], $seen);
    }
}
