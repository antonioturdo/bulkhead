<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Clock;

/**
 * Source of the current time, replaceable in tests.
 */
interface ClockInterface
{
    /**
     * @return int Unix timestamp in milliseconds
     */
    public function getCurrentTime(): int;
}
