<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim;

use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Exception\NominatimException;

/**
 * Cliente de Nominatim (OpenStreetMap) siguiendo su política de uso:
 * User-Agent identificable, máximo 1 petición por segundo, sin repetir consultas (caché).
 */
final class NominatimClient implements Geocoder
{
    private const MAX_ATTEMPTS = 3;
    private const MAX_WAIT_SECONDS = 60.0;
    private const MIN_INTERVAL_SECONDS = 1.1; // margen sobre el 1 req/s oficial

    /** @var Closure(float): void */
    private readonly Closure $sleeper;

    /**
     * @param (callable(float): void)|null $sleeper inyectable para que los tests no esperen de verdad
     */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly RateLimiter $limiter,
        private readonly ?FileCache $cache = null,
        ?callable $sleeper = null,
    ) {
        $this->sleeper = $sleeper !== null
            ? Closure::fromCallable($sleeper)
            : static function (float $seconds): void {
                usleep((int) ($seconds * 1_000_000));
            };
    }

    public static function fromConfig(Config $config, string $cacheDirectory): self
    {
        $http = new Client([
            'base_uri' => $config->nominatimBaseUrl . '/',
            'timeout' => 15,
            'connect_timeout' => 10,
            'http_errors' => false,
            'headers' => [
                'User-Agent' => $config->nominatimUserAgent,
                'Accept' => 'application/json',
            ],
        ]);

        return new self($http, new RateLimiter(self::MIN_INTERVAL_SECONDS), new FileCache($cacheDirectory));
    }

    /**
     * @return GeocodeHit|null null si Nominatim no encuentra nada
     * @throws NominatimException si la API falla de forma que conviene reintentar más tarde
     */
    public function search(Address $address): ?GeocodeHit
    {
        $query = $address->toQuery();
        $key = sha1($address->countryCode . '|' . $query);

        $cached = $this->cache?->get($key);
        if ($cached !== null) {
            $raw = $cached['result'] ?? null;

            return is_array($raw) ? GeocodeHit::fromNominatim($raw) : null;
        }

        $results = $this->fetch($query, $address->countryCode);
        $raw = isset($results[0]) && is_array($results[0]) ? $results[0] : null;
        $hit = $raw !== null ? GeocodeHit::fromNominatim($raw) : null;

        // Solo se cachean respuestas válidas (incluida "no encontrada"), nunca los errores.
        $this->cache?->set($key, ['result' => $raw]);

        return $hit;
    }

    /**
     * @return array<int, mixed>
     */
    private function fetch(string $query, string $countryCode): array
    {
        $params = [
            'q' => $query,
            'format' => 'jsonv2',
            'addressdetails' => 1,
            'limit' => 1,
            'accept-language' => 'es',
        ];
        if ($countryCode !== '') {
            $params['countrycodes'] = $countryCode;
        }

        for ($attempt = 1; ; $attempt++) {
            $this->limiter->wait();

            try {
                $response = $this->http->request('GET', 'search', ['query' => $params]);
            } catch (GuzzleException $e) {
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw new NominatimException('Fallo de red con Nominatim: ' . $e->getMessage(), 0, $e);
                }
                ($this->sleeper)($this->backoff($attempt));
                continue;
            }

            $status = $response->getStatusCode();

            if ($status === 200) {
                $data = json_decode((string) $response->getBody(), true);
                if (is_array($data)) {
                    return $data;
                }
                $retryable = true; // p. ej. una página HTML de error con código 200
                $error = 'respuesta que no es JSON';
            } else {
                $retryable = $status === 429 || $status >= 500;
                $error = 'HTTP ' . $status;
            }

            if (!$retryable || $attempt >= self::MAX_ATTEMPTS) {
                throw new NominatimException('Nominatim falló: ' . $error, $status);
            }

            $retryAfter = $response->getHeaderLine('Retry-After');
            ($this->sleeper)(
                is_numeric($retryAfter)
                    ? min((float) $retryAfter, self::MAX_WAIT_SECONDS)
                    : $this->backoff($attempt)
            );
        }
    }

    /** 2s, 4s... */
    private function backoff(int $attempt): float
    {
        return min(2 ** $attempt, self::MAX_WAIT_SECONDS);
    }
}