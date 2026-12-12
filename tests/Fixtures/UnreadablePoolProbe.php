<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use Zeusi\Bulkhead\Exception\PoolStatusUnavailableException;
use Zeusi\Bulkhead\Pool\WorkerPoolProbeInterface;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;

/**
 * Probe inside its runtime failing to read the pool status, as fpm_get_status() under lock contention.
 */
final class UnreadablePoolProbe implements WorkerPoolProbeInterface
{
    public function tryTakeSnapshot(): ?WorkerPoolSnapshot
    {
        throw new PoolStatusUnavailableException('The PHP-FPM status cannot be read');
    }
}
