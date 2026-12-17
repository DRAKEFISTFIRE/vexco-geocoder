<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim;

use Closure;

/**
 * Garantiza un intervalo mínimo entre peticiones (la política de Nominatim: máx. 1 por segundo).
 */
final class RateLimiter
{
    private ?float $lastCall = null;

    /** @var Closure(): float */
    private readonly Closure $clock;

    /** @var Closure(float): void */
    private readonly Closure $sleeper;

    /**
     * @param (callable(): float)|null      $clock   inyectable para tests
     * @param (callable(float): void)|null  $sleeper inyectable para tests
     */
    public function __construct(
        private readonly float $minIntervalSeconds,
        ?callable $clock = null,
        ?callable $sleeper = null,
    ) {
        $this->clock = $clock !== null
            ? Closure::fromCallable($clock)
            : static fn (): float => microtime(true);

        $this->sleeper = $sleeper !== null
            ? Closure::fromCallable($sleeper)
            : static function (float $seconds): void {
                usleep((int) ($seconds * 1_000_000));
            };
    }

    /** Bloquea lo necesario para respetar el intervalo y registra la llamada. */
    public function wait(): void
    {
        $now = ($this->clock)();

        if ($this->lastCall !== null) {
            $remaining = $this->minIntervalSeconds - ($now - $this->lastCall);
            if ($remaining > 0) {
                ($this->sleeper)($remaining);
                $now = ($this->clock)();
            }
        }

        $this->lastCall = $now;
    }
}
