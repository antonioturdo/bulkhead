<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Pool;

/**
 * Saturation of the worker pool at a given moment.
 */
final readonly class WorkerPoolSnapshot
{
    /**
     * @param int $active workers serving a request
     */
    public function __construct(
        public int $active,
    ) {}

    /**
     * Counts the workers without a request in a pool of the given size, spawned or not yet.
     */
    public function countFreeWorkers(int $poolSize): int
    {
        return max(0, $poolSize - $this->active);
    }
}
