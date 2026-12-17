<?php

declare(strict_types=1);

namespace Vexco\Geocoding\HubSpot;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\Domain\Classification;

/**
 * Guarda el resultado en la propia empresa.
 *
 * Solo escribe las propiedades geo_[nombre]_*: nunca toca ninguna propiedad original.
 * Las propiedades sin valor se envían vacías para limpiar restos de una ejecución anterior
 * (por ejemplo, coordenadas antiguas de una empresa que ahora es NO_ENCONTRADA).
 */
final class HubSpotResultWriter implements ResultWriter
{
    private const COMPANY_PATH = '/crm/v3/objects/companies/';
    private const MAX_REASON_LENGTH = 2000;

    /** @var Closure(): DateTimeImmutable */
    private readonly Closure $clock;

    /**
     * @param (callable(): DateTimeImmutable)|null $clock inyectable para tests
     */
    public function __construct(
        private readonly HubSpotClient $client,
        private readonly Config $config,
        ?callable $clock = null,
    ) {
        $this->clock = $clock !== null
            ? Closure::fromCallable($clock)
            : static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function write(string $companyId, Classification $classification): void
    {
        $this->client->patch(
            self::COMPANY_PATH . rawurlencode($companyId),
            ['properties' => $this->properties($classification)]
        );
    }

    /**
     * @return array<string, string>
     */
    private function properties(Classification $classification): array
    {
        $properties = [
            $this->config->propertyName('estado') => $classification->status->value,
            $this->config->propertyName('latitud') => $this->coordinate($classification->lat),
            $this->config->propertyName('longitud') => $this->coordinate($classification->lon),
            $this->config->propertyName('motivo') => $classification->reason !== null
                ? mb_substr($classification->reason, 0, self::MAX_REASON_LENGTH)
                : '',
            $this->config->propertyName('fecha') => ($this->clock)()
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z'),
        ];
        if ($classification->fingerprint !== null) {
            $properties[$this->config->propertyName('huella')] = $classification->fingerprint;
        }

        return $properties;
    }

    private function coordinate(?float $value): string
    {
        return $value === null ? '' : number_format($value, 6, '.', '');
    }
}