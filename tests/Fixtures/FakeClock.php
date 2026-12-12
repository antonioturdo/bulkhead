<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use Zeusi\Bulkhead\Clock\ClockInterface;

final class FakeClock implements ClockInterface
{
    public function __construct(
        private int $currentTime = 1_765_540_000_000,
    ) {}

    public function getCurrentTime(): int
    {
        return $this->currentTime;
    }

    public function advance(int $milliseconds): void
    {
        $this->currentTime += $milliseconds;
    }
}
