<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Domain;

/**
 * Veredicto final de una geocodificación: estado, coordenadas (si las hay) y motivo.
 */
final class Classification
{
    public function __construct(
        public readonly GeocodeStatus $status,
        public readonly ?float $lat,
        public readonly ?float $lon,
        public readonly ?string $reason,
        public readonly ?string $fingerprint = null,
    ) {
    }

    public function withFingerprint(string $fingerprint): self
    {
        return new self($this->status, $this->lat, $this->lon, $this->reason, $fingerprint);
    }
}