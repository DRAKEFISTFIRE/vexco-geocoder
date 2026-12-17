<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\HubSpot\HubSpotClient;
use Vexco\Geocoding\HubSpot\PropertyProvisioner;

final class PropertyProvisionerTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    private function config(): Config
    {
        return Config::fromArray([
            'HUBSPOT_TOKEN' => 'pat-eu1-real-token',
            'GEO_OWNER_SLUG' => 'maria',
            'GEO_OWNER_NAME' => 'María',
            'NOMINATIM_USER_AGENT' => 'VexcoGeocodingTest/1.0 (maria@example.com)',
        ]);
    }

    /** @param list<Response> $responses */
    private function provisioner(array $responses): PropertyProvisioner
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $http = new Client(['handler' => $stack, 'http_errors' => false]);
        $client = new HubSpotClient($http, static function (float $seconds): void {
        });

        return new PropertyProvisioner($client, $this->config());
    }

    public function testCreatesGroupAndAllMissingProperties(): void
    {
        $responses = [
            new Response(200, [], '{"results":[]}'),                                      // GET grupos
            new Response(201, [], '{}'),                                                  // POST grupo
            new Response(200, [], '{"results":[{"name":"name"},{"name":"domain"}]}'),     // GET propiedades
        ];
        for ($i = 0; $i < 6; $i++) {
            $responses[] = new Response(201, [], '{}');                                   // POST propiedades
        }

        $created = $this->provisioner($responses)->provision();

        $this->assertSame([
            'geo_maria_estado',
            'geo_maria_latitud',
            'geo_maria_longitud',
            'geo_maria_motivo',
            'geo_maria_fecha',
            'geo_maria_huella',
        ], $created);

        // 2 lecturas + 1 grupo + 6 propiedades
        $this->assertCount(9, $this->history);

        $this->assertSame('GET', $this->history[0]['request']->getMethod());

        $groupRequest = $this->history[1]['request'];
        $this->assertSame('POST', $groupRequest->getMethod());
        $body = json_decode((string) $groupRequest->getBody(), true);
        $this->assertSame('ejercicio_vexco_maria', $body['name']);
        $this->assertSame('Ejercicio Vexco – María', $body['label']);

        $this->assertSame('GET', $this->history[2]['request']->getMethod());
    }

    public function testDoesNothingWhenEverythingExists(): void
    {
        $responses = [
            new Response(200, [], '{"results":[{"name":"ejercicio_vexco_maria"}]}'),
            new Response(200, [], json_encode(['results' => [
                ['name' => 'geo_maria_estado'],
                ['name' => 'geo_maria_latitud'],
                ['name' => 'geo_maria_longitud'],
                ['name' => 'geo_maria_motivo'],
                ['name' => 'geo_maria_fecha'],
                ['name' => 'geo_maria_huella'],
            ]], JSON_THROW_ON_ERROR)),
        ];

        $created = $this->provisioner($responses)->provision();

        $this->assertSame([], $created);
        $this->assertCount(2, $this->history); // solo lecturas, ninguna escritura
        foreach ($this->history as $entry) {
            $this->assertSame('GET', $entry['request']->getMethod());
        }
    }

    public function testConflictOnGroupCreationIsIgnored(): void
    {
        $responses = [
            new Response(200, [], '{"results":[]}'),
            new Response(409, [], '{"message":"already exists"}'),
            new Response(200, [], json_encode(['results' => [
                ['name' => 'geo_maria_estado'],
                ['name' => 'geo_maria_latitud'],
                ['name' => 'geo_maria_longitud'],
                ['name' => 'geo_maria_motivo'],
                ['name' => 'geo_maria_fecha'],
                ['name' => 'geo_maria_huella'],
            ]], JSON_THROW_ON_ERROR)),
        ];

        $created = $this->provisioner($responses)->provision();

        $this->assertSame([], $created);
        $this->assertCount(3, $this->history);
    }
}