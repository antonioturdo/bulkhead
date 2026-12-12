<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Pool;

use Zeusi\Bulkhead\Exception\PoolStatusUnavailableException;

/**
 * Reads the saturation of the PHP-FPM pool serving the current request, through fpm_get_status().
 *
 * Outside PHP-FPM, no snapshot is returned.
 *
 * The worker running the current request is among the active ones. The idle ones are not reported, as they are not all
 * the free workers: with pm = dynamic or ondemand, PHP-FPM can still spawn processes up to pm.max_children.
 *
 * Active workers are counted from the state of each process, not from active-processes: until PHP-FPM corrects it,
 * about once per second, that counter is too low after new processes are spawned, as in a burst of requests.
 */
final class FpmStatusProbe implements WorkerPoolProbeInterface
{
    /** States of the processes without a request: waiting for one, or just spawned. */
    private const array FREE_STATES = ['Idle', 'Creating'];

    public function tryTakeSnapshot(): ?WorkerPoolSnapshot
    {
        if (!\function_exists('fpm_get_status')) {
            return null;
        }

        $status = fpm_get_status();
        if ($status === false) {
            throw new PoolStatusUnavailableException('The PHP-FPM status cannot be read');
        }

        return new WorkerPoolSnapshot(active: $this->countActiveProcesses($status));
    }

    /**
     * @param array<mixed> $status
     */
    private function countActiveProcesses(array $status): int
    {
        $processes = $status['procs'] ?? null;
        if (!\is_array($processes)) {
            throw new PoolStatusUnavailableException('The PHP-FPM status has no valid "procs"');
        }

        $activeProcesses = 0;
        foreach ($processes as $process) {
            $state = \is_array($process) ? $process['state'] ?? null : null;
            if (!\is_string($state)) {
                throw new PoolStatusUnavailableException('The PHP-FPM status has a process without a valid "state"');
            }

            if (!\in_array($state, self::FREE_STATES, true)) {
                ++$activeProcesses;
            }
        }

        return $activeProcesses;
    }
}
