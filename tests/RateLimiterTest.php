<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Nominatim\RateLimiter;

final class RateLimiterTest extends TestCase
{
    private float $now = 100.0;

    /** @var list<float> */
    private array $sleeps = [];

    private function limiter(): RateLimiter
    {
        $this->now = 100.0;
        $this->sleeps = [];

        return new RateLimiter(
            1.0,
            fn (): float => $this->now,
            function (float $seconds): void {
                $this->sleeps[] = $seconds;
                $this->now += $seconds;
            }
        );
    }

    public function testFirstCallDoesNotWait(): void
    {
        $this->limiter()->wait();

        $this->assertSame([], $this->sleeps);
    }

    public function testSecondImmediateCallWaitsTheFullInterval(): void
    {
        $limiter = $this->limiter();
        $limiter->wait();
        $limiter->wait();

        $this->assertEqualsWithDelta([1.0], $this->sleeps, 0.0001);
    }

    public function testOnlyWaitsForTheRemainingTime(): void
    {
        $limiter = $this->limiter();
        $limiter->wait();
        $this->now += 0.4;
        $limiter->wait();

        $this->assertEqualsWithDelta([0.6], $this->sleeps, 0.0001);
    }

    public function testDoesNotWaitIfEnoughTimeHasPassed(): void
    {
        $limiter = $this->limiter();
        $limiter->wait();
        $this->now += 5.0;
        $limiter->wait();

        $this->assertSame([], $this->sleeps);
    }
}
