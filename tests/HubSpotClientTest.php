<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Exception\HubSpotApiException;
use Vexco\Geocoding\HubSpot\HubSpotClient;

final class HubSpotClientTest extends TestCase
{
    /** @var list<float> */
    private array $sleeps = [];

    /** @param list<Response> $responses */
    private function client(array $responses): HubSpotClient
    {
        $this->sleeps = [];
        $http = new Client([
            'handler' => HandlerStack::create(new MockHandler($responses)),
            'http_errors' => false,
        ]);

        return new HubSpotClient($http, function (float $s): void {
            $this->sleeps[] = $s;
        });
    }

    public function testReturnsDecodedBodyOnSuccess(): void
    {
        $client = $this->client([new Response(200, [], '{"ok":true}')]);

        $this->assertSame(['ok' => true], $client->get('/x'));
        $this->assertSame([], $this->sleeps);
    }

    public function testRetriesOnServerErrorThenSucceeds(): void
    {
        $client = $this->client([
            new Response(503),
            new Response(502),
            new Response(200, [], '{"ok":true}'),
        ]);

        $this->assertSame(['ok' => true], $client->get('/x'));
        $this->assertCount(2, $this->sleeps);
    }

    public function testHonoursRetryAfterOn429(): void
    {
        $client = $this->client([
            new Response(429, ['Retry-After' => '3']),
            new Response(200, [], '{}'),
        ]);

        $client->get('/x');

        $this->assertSame([3.0], $this->sleeps);
    }

    public function testDoesNotRetryClientErrors(): void
    {
        $client = $this->client([new Response(401, [], '{"message":"bad token"}')]);

        try {
            $client->get('/x');
            $this->fail('Debía lanzar excepción');
        } catch (HubSpotApiException $e) {
            $this->assertSame(401, $e->statusCode);
            $this->assertFalse($e->isTransient());
            $this->assertSame([], $this->sleeps);
        }
    }

    public function testGivesUpAfterMaxAttempts(): void
    {
        $client = $this->client(array_fill(0, 5, new Response(500)));

        try {
            $client->get('/x');
            $this->fail('Debía lanzar excepción');
        } catch (HubSpotApiException $e) {
            $this->assertTrue($e->isTransient());
            $this->assertCount(4, $this->sleeps);
        }
    }
}
