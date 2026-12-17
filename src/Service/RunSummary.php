<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Service;

use Vexco\Geocoding\Domain\GeocodeStatus;

/**
 * Resumen de una ejecución.
 */
final class RunSummary
{
    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<string> */
    private array $writeErrors = [];

    private ?string $abortReason = null;

    public function record(GeocodeStatus $status): void
    {
        $this->counts[$status->value] = ($this->counts[$status->value] ?? 0) + 1;
    }

    public function count(GeocodeStatus $status): int
    {
        return $this->counts[$status->value] ?? 0;
    }

    public function total(): int
    {
        return array_sum($this->counts);
    }

    public function recordWriteError(string $companyId, string $message): void
    {
        $this->writeErrors[] = sprintf('Empresa %s: %s', $companyId, $message);
    }

    /** @return list<string> */
    public function writeErrors(): array
    {
        return $this->writeErrors;
    }

    public function abort(string $reason): void
    {
        $this->abortReason = $reason;
    }

    public function isAborted(): bool
    {
        return $this->abortReason !== null;
    }

    public function abortReason(): ?string
    {
        return $this->abortReason;
    }

    public function hasProblems(): bool
    {
        return $this->isAborted() || $this->writeErrors !== [];
    }
}
