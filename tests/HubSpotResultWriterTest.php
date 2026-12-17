<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\Domain\Classification;
use Vexco\Geocoding\Domain\GeocodeStatus;
use Vexco\Geocoding\HubSpot\HubSpotClient;
use Vexco\Geocoding\HubSpot\HubSpotResultWriter;

final class HubSpotResultWriterTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    private function writer(): HubSpotResultWriter
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{}')]));
        $stack->push(Middleware::history($this->history));
        $client = new HubSpotClient(new Client(['handler' => $stack, 'http_errors' => false]), static function (float $s): void {
        });

        $config = Config::fromArray([
            'HUBSPOT_TOKEN' => 'pat-eu1-real-token',
            'GEO_OWNER_SLUG' => 'maria',
            'GEO_OWNER_NAME' => 'María',
            'NOMINATIM_USER_AGENT' => 'VexcoGeocodingTest/1.0 (maria@example.com)',
        ]);

        return new HubSpotResultWriter(
            $client,
            $config,
            static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-18 10:30:00', new DateTimeZone('Europe/Madrid'))
        );
    }

    /** @return array<string, mixed> */
    private function sentProperties(): array
    {
        return json_decode((string) $this->history[0]['request']->getBody(), true)['properties'];
    }

    public function testWritesOkResultToTheCompany(): void
    {
        $this->writer()->write('123', new Classification(GeocodeStatus::Ok, 41.38740012, 2.1686, null));

        $request = $this->history[0]['request'];
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame('/crm/v3/objects/companies/123', $request->getUri()->getPath());

        $this->assertSame([
            'geo_maria_estado' => 'OK',
            'geo_maria_latitud' => '41.387400',
            'geo_maria_longitud' => '2.168600',
            'geo_maria_motivo' => '',
            'geo_maria_fecha' => '2026-12-18T09:30:00Z',
        ], $this->sentProperties());
    }

    public function testOnlyOwnPropertiesAreEverWritten(): void
    {
        $this->writer()->write('123', new Classification(GeocodeStatus::Review, 1.0, 2.0, 'motivo'));

        foreach (array_keys($this->sentProperties()) as $name) {
            $this->assertStringStartsWith('geo_maria_', $name);
        }
    }

    public function testResultsWithoutCoordinatesClearPreviousOnes(): void
    {
        $this->writer()->write('9', new Classification(GeocodeStatus::NotFound, null, null, 'No encontrada'));

        $properties = $this->sentProperties();
        $this->assertSame('NO_ENCONTRADA', $properties['geo_maria_estado']);
        $this->assertSame('', $properties['geo_maria_latitud']);
        $this->assertSame('', $properties['geo_maria_longitud']);
        $this->assertSame('No encontrada', $properties['geo_maria_motivo']);
    }

    public function testVeryLongReasonIsTruncated(): void
    {
        $this->writer()->write('9', new Classification(GeocodeStatus::Review, 1.0, 2.0, str_repeat('á', 5000)));

        $this->assertSame(2000, mb_strlen($this->sentProperties()['geo_maria_motivo']));
    }
}
