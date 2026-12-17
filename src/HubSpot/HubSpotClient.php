<?php

declare(strict_types=1);

namespace Vexco\Geocoding\HubSpot;

use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\Exception\HubSpotApiException;

/**
 * Cliente HTTP mínimo de HubSpot con reintentos.
 * Reintenta fallos de red, 429 y 5xx; el resto de errores se lanzan de inmediato.
 */
final class HubSpotClient
{
    private const BASE_URI = 'https://api.hubapi.com';
    private const MAX_ATTEMPTS = 5;
    private const MAX_WAIT_SECONDS = 30.0;

    /** @var Closure(float): void */
    private readonly Closure $sleeper;

    /**
     * @param (callable(float): void)|null $sleeper inyectable para que los tests no esperen de verdad
     */
    public function __construct(
        private readonly ClientInterface $http,
        ?callable $sleeper = null,
    ) {
        $this->sleeper = $sleeper !== null
            ? Closure::fromCallable($sleeper)
            : static function (float $seconds): void {
                usleep((int) ($seconds * 1_000_000));
            };
    }

    public static function fromConfig(Config $config): self
    {
        return new self(new Client([
            'base_uri' => self::BASE_URI,
            'timeout' => 20,
            'connect_timeout' => 10,
            'http_errors' => false, // los códigos de estado los gestionamos nosotros
            'headers' => [
                'Authorization' => 'Bearer ' . $config->hubspotToken,
                'Accept' => 'application/json',
            ],
        ]));
    }

    /**
     * @param array<string, scalar> $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, ['query' => $query]);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function post(string $path, array $body): array
    {
        return $this->request('POST', $path, ['json' => $body]);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function patch(string $path, array $body): array
    {
        return $this->request('PATCH', $path, ['json' => $body]);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $options): array
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $response = $this->http->request($method, $path, $options);
            } catch (GuzzleException $e) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw new HubSpotApiException(
                        sprintf('Fallo de red en %s %s: %s', $method, $path, $e->getMessage()),
                        0,
                        null,
                        $e
                    );
                }
                ($this->sleeper)($this->backoff($attempt));
                continue;
            }

            $status = $response->getStatusCode();

            if ($status >= 200 && $status < 300) {
                return $this->decode($response) ?? [];
            }

            $retryable = $status === 429 || $status >= 500;
            if ($retryable && $attempt < self::MAX_ATTEMPTS) {
                ($this->sleeper)($this->waitTime($response, $attempt));
                continue;
            }

            $body = $this->decode($response);
            throw new HubSpotApiException(
                sprintf(
                    'HubSpot %s %s respondió %d: %s',
                    $method,
                    $path,
                    $status,
                    (string) ($body['message'] ?? 'sin detalle')
                ),
                $status,
                $body
            );
        }
    }

    private function waitTime(ResponseInterface $response, int $attempt): float
    {
        $retryAfter = $response->getHeaderLine('Retry-After');
        if ($retryAfter !== '' && is_numeric($retryAfter)) {
            return min((float) $retryAfter, self::MAX_WAIT_SECONDS);
        }

        return $this->backoff($attempt);
    }

    /** Backoff exponencial con jitter: 1s, 2s, 4s... (máx. 30s). */
    private function backoff(int $attempt): float
    {
        $base = min(2 ** ($attempt - 1), self::MAX_WAIT_SECONDS);

        return $base + (random_int(0, 250) / 1000);
    }

    /** @return array<string, mixed>|null */
    private function decode(ResponseInterface $response): ?array
    {
        $raw = (string) $response->getBody();
        if ($raw === '') {
            return null;
        }

        $data = json_decode($raw, true);

        return is_array($data) ? $data : null;
    }
}
