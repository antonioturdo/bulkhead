<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Pool;

use Zeusi\Bulkhead\Exception\PoolStatusUnavailableException;

/**
 * Reads the saturation of the worker pool of a runtime.
 */
interface WorkerPoolProbeInterface
{
    /**
     * Takes a snapshot of the pool serving the current request.
     *
     * Returns null when the request is not served by the runtime of the probe, as a command line process with a PHP-FPM
     * probe.
     *
     * @throws PoolStatusUnavailableException when the request is served by the runtime but its status cannot be read
     */
    public function tryTakeSnapshot(): ?WorkerPoolSnapshot;
}
