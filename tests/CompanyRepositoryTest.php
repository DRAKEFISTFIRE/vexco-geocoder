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
use Vexco\Geocoding\HubSpot\CompanyRepository;
use Vexco\Geocoding\HubSpot\HubSpotClient;

final class CompanyRepositoryTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    /** @param list<Response> $responses */
    private function repository(array $responses): CompanyRepository
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $http = new Client(['handler' => $stack, 'http_errors' => false]);
        $client = new HubSpotClient($http, static function (float $seconds): void {
        });

        $config = Config::fromArray([
            'HUBSPOT_TOKEN' => 'pat-eu1-real-token',
            'GEO_OWNER_SLUG' => 'maria',
            'GEO_OWNER_NAME' => 'María',
            'NOMINATIM_USER_AGENT' => 'VexcoGeocodingTest/1.0 (maria@example.com)',
        ]);

        return new CompanyRepository($client, $config);
    }

    /** @return array<string, mixed> */
    private function sentBody(int $index): array
    {
        return json_decode((string) $this->history[$index]['request']->getBody(), true);
    }

    public function testFollowsPaginationUntilThereIsNoNextPage(): void
    {
        $page1 = json_encode([
            'results' => [
                ['id' => '1', 'properties' => ['name' => 'A', 'city' => 'Badalona']],
                ['id' => '2', 'properties' => ['name' => 'B']],
            ],
            'paging' => ['next' => ['after' => '2']],
        ], JSON_THROW_ON_ERROR);
        $page2 = json_encode([
            'results' => [['id' => '3', 'properties' => ['name' => 'C']]],
        ], JSON_THROW_ON_ERROR);

        $companies = $this->repository([new Response(200, [], $page1), new Response(200, [], $page2)])->findAll();

        $this->assertCount(3, $companies);
        $this->assertSame(['1', '2', '3'], array_map(static fn ($c) => $c->id, $companies));
        $this->assertCount(2, $this->history);
        $this->assertArrayNotHasKey('after', $this->sentBody(0));
        $this->assertSame('2', $this->sentBody(1)['after']);
    }

    public function testPendingSearchUsesTwoFilterGroups(): void
    {
        $this->repository([new Response(200, [], '{"results":[]}')])->findPending();

        $groups = $this->sentBody(0)['filterGroups'];
        $this->assertCount(2, $groups);

        $this->assertSame('NOT_HAS_PROPERTY', $groups[0]['filters'][1]['operator']);
        $this->assertSame('geo_maria_estado', $groups[0]['filters'][1]['propertyName']);

        $this->assertSame('EQ', $groups[1]['filters'][1]['operator']);
        $this->assertSame('ERROR_TEMPORAL', $groups[1]['filters'][1]['value']);

        foreach ($groups as $group) {
            $this->assertSame('ejercicio_geo_seed', $group['filters'][0]['propertyName']);
            $this->assertSame('true', $group['filters'][0]['value']);
        }
    }

    public function testBlankValuesBecomeNull(): void
    {
        $body = json_encode(['results' => [[
            'id' => '7',
            'properties' => [
                'name' => '  Empresa  ',
                'address' => '   ',
                'city' => '',
                'country' => null,
                'geo_maria_estado' => 'ERROR_TEMPORAL',
            ],
        ]]], JSON_THROW_ON_ERROR);

        $companies = $this->repository([new Response(200, [], $body)])->findAll();

        $this->assertSame('Empresa', $companies[0]->name);
        $this->assertNull($companies[0]->address);
        $this->assertNull($companies[0]->city);
        $this->assertNull($companies[0]->country);
        $this->assertSame('ERROR_TEMPORAL', $companies[0]->geoStatus);
    }
}
