<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Web;

use Vexco\Geocoding\Address\AddressNormalizer;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\Domain\Company;

/**
 * Convierte una empresa de HubSpot en una fila para la app web: datos de origen, qué le
 * falta y qué resultado tiene guardado. No llama a Nominatim, así que es instantáneo.
 */
final class CompanyReport
{
    /** Preparación: la dirección permite geocodificar, solo por zona, o se omite. */
    public const READY = 'lista';
    public const AREA = 'zona';
    public const SKIPPED = 'omitida';

    public function __construct(
        private readonly Config $config,
        private readonly AddressNormalizer $normalizer,
    ) {
    }

    /**
     * @param array<string, mixed> $item elemento de "results" de la API de HubSpot
     * @return array<string, string|bool|null>
     */
    public function row(array $item): array
    {
        $props = is_array($item['properties'] ?? null) ? $item['properties'] : [];
        $company = Company::fromApi(
            $item,
            $this->config->propertyName('estado'),
            $this->config->propertyName('huella')
        );
        $normalized = $this->normalizer->normalize($company);

        $preparation = self::READY;
        $preparationReason = null;
        if ($normalized->address === null) {
            $preparation = self::SKIPPED;
            $preparationReason = $normalized->skipReason;
        } elseif ($normalized->address->isAreaOnly()) {
            $preparation = self::AREA;
            $preparationReason = 'Sin calle: se geocodificaría solo la zona (APROXIMADA).';
        }

        return [
            'id' => $company->id,
            'name' => $company->name,
            'domain' => $company->domain,
            'address' => $company->address,
            'city' => $company->city,
            'zip' => $company->zip,
            'country' => $company->country,
            'hasStreet' => $this->normalizer->isFilled($company->address),
            'hasCity' => $this->normalizer->isFilled($company->city),
            'hasZip' => $this->normalizer->isFilled($company->zip),
            'hasPortal' => $normalized->address?->hasHouseNumber() ?? false,
            'prep' => $preparation,
            'prepReason' => $preparationReason,
            'status' => $this->stored($props, 'estado'),
            'lat' => $this->stored($props, 'latitud'),
            'lon' => $this->stored($props, 'longitud'),
            'reason' => $this->stored($props, 'motivo'),
            'date' => $this->stored($props, 'fecha'),
        ];
    }

    /** @param array<string, mixed> $props */
    private function stored(array $props, string $suffix): ?string
    {
        $value = $props[$this->config->propertyName($suffix)] ?? null;
        if (!is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}