<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Address;

use Vexco\Geocoding\Domain\Address;

/**
 * O bien una dirección lista para geocodificar, o bien el motivo por el que se omite.
 */
final class NormalizationResult
{
    private function __construct(
        public readonly ?Address $address,
        public readonly ?string $skipReason,
    ) {
    }

    public static function ready(Address $address): self
    {
        return new self($address, null);
    }

    public static function skipped(string $reason): self
    {
        return new self(null, $reason);
    }

    public function isSkipped(): bool
    {
        return $this->address === null;
    }
}
