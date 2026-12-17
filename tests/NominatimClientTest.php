<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Exception\NominatimException;
use Vexco\Geocoding\Nominatim\FileCache;
use Vexco\Geocoding\Nominatim\NominatimClient;
use Vexco\Geocoding\Nominatim\RateLimiter;

final class NominatimClientTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    /** @var list<float> */
    private array $sleeps = [];

    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/nominatim-test-' . uniqid('', true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->cacheDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->cacheDir)) {
            rmdir($this->cacheDir);
        }
    }

    /** @param list<Response> $responses */
    private function client(array $responses, bool $withCache = false): NominatimClient
    {
        $this->history = [];
        $this->sleeps = [];

        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $http = new Client(['handler' => $stack, 'http_errors' => false]);

        return new NominatimClient(
            $http,
            new RateLimiter(0.0),
            $withCache ? new FileCache($this->cacheDir) : null,
            function (float $seconds): void {
                $this->sleeps[] = $seconds;
            }
        );
    }

    private function address(): Address
    {
        return new Address('Carrer de Balmes 22', 'Barcelona', null, '08007', 'es', false);
    }

    private function hitJson(): string
    {
        return json_encode([[
            'lat' => '41.3874',
            'lon' => '2.1686',
            'display_name' => '22, Carrer de Balmes, Barcelona',
            'category' => 'building',
            'type' => 'yes',
            'addresstype' => 'building',
            'place_rank' => 30,
            'address' => [
                'house_number' => '22',
                'road' => 'Carrer de Balmes',
                'city' => 'Barcelona',
                'postcode' => '08007',
                'country_code' => 'es',
            ],
        ]], JSON_THROW_ON_ERROR);
    }

    public function testReturnsParsedHitAndSendsExpectedParameters(): void
    {
        $client = $this->client([new Response(200, [], $this->hitJson())]);

        $hit = $client->search($this->address());

        $this->assertNotNull($hit);
        $this->assertEqualsWithDelta(41.3874, $hit->lat, 0.00001);
        $this->assertEqualsWithDelta(2.1686, $hit->lon, 0.00001);
        $this->assertTrue($hit->hasHouseNumber());
        $this->assertSame('Barcelona', $hit->locality());
        $this->assertSame('08007', $hit->postcode());
        $this->assertSame('es', $hit->countryCode());

        parse_str($this->history[0]['request']->getUri()->getQuery(), $query);
        $this->assertSame('Carrer de Balmes 22, 08007 Barcelona', $query['q']);
        $this->assertSame('es', $query['countrycodes']);
        $this->assertSame('jsonv2', $query['format']);
        $this->assertSame('1', $query['limit']);
    }

    public function testEmptyResultIsNull(): void
    {
        $client = $this->client([new Response(200, [], '[]')]);

        $this->assertNull($client->search($this->address()));
    }

    public function testSecondIdenticalSearchIsServedFromCache(): void
    {
        $client = $this->client([new Response(200, [], $this->hitJson())], true);

        $first = $client->search($this->address());
        $second = $client->search($this->address());

        $this->assertCount(1, $this->history);
        $this->assertEquals($first, $second);
    }

    public function testNotFoundIsAlsoCached(): void
    {
        $client = $this->client([new Response(200, [], '[]')], true);

        $this->assertNull($client->search($this->address()));
        $this->assertNull($client->search($this->address()));
        $this->assertCount(1, $this->history);
    }

    public function testRetriesServerErrorsThenSucceeds(): void
    {
        $client = $this->client([
            new Response(503),
            new Response(502),
            new Response(200, [], $this->hitJson()),
        ]);

        $this->assertNotNull($client->search($this->address()));
        $this->assertSame([2.0, 4.0], $this->sleeps);
    }

    public function testHonoursRetryAfterOn429(): void
    {
        $client = $this->client([
            new Response(429, ['Retry-After' => '7']),
            new Response(200, [], $this->hitJson()),
        ]);

        $client->search($this->address());

        $this->assertSame([7.0], $this->sleeps);
    }

    public function testGivesUpAfterThreeAttemptsAndDoesNotCacheTheFailure(): void
    {
        $client = $this->client(array_fill(0, 3, new Response(500)), true);

        try {
            $client->search($this->address());
            $this->fail('Debía lanzar excepción');
        } catch (NominatimException $e) {
            $this->assertSame(500, $e->statusCode);
        }

        $this->assertCount(3, $this->history);
        $this->assertSame([], glob($this->cacheDir . '/*.json') ?: []);
    }

    public function testDoesNotRetryClientErrors(): void
    {
        $client = $this->client([new Response(403)]);

        try {
            $client->search($this->address());
            $this->fail('Debía lanzar excepción');
        } catch (NominatimException $e) {
            $this->assertSame(403, $e->statusCode);
        }

        $this->assertCount(1, $this->history);
        $this->assertSame([], $this->sleeps);
    }

    public function testNonJsonBodyWithStatus200IsRetried(): void
    {
        $client = $this->client([
            new Response(200, [], '<html>Bad gateway</html>'),
            new Response(200, [], $this->hitJson()),
        ]);

        $this->assertNotNull($client->search($this->address()));
        $this->assertCount(2, $this->history);
    }

    public function testInvalidCoordinatesAreRejected(): void
    {
        $client = $this->client([new Response(200, [], '[{"lat":"999","lon":"2.1"}]')]);

        $this->expectException(NominatimException::class);
        $client->search($this->address());
    }
}
