<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use Zeusi\Bulkhead\Pool\WorkerPoolProbeInterface;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;

/**
 * Probe always taking the same snapshot, or none as outside its runtime.
 */
final class FixedPoolProbe implements WorkerPoolProbeInterface
{
    public function __construct(
        private readonly ?WorkerPoolSnapshot $snapshot,
    ) {}

    public function tryTakeSnapshot(): ?WorkerPoolSnapshot
    {
        return $this->snapshot;
    }
}
