<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

use Zeusi\Bulkhead\Exception\PoolStatusUnavailableException;
use Zeusi\Bulkhead\Permit\UntrackedPermit;
use Zeusi\Bulkhead\Pool\Reserve;
use Zeusi\Bulkhead\Pool\WorkerPoolProbeInterface;

/**
 * Admits a call while the worker pool keeps a reserve of free workers, whatever the calls in flight to the resource.
 *
 * Calls are not tracked, so no store is needed and no slot can leak.
 *
 * The strategy abstains when the pool cannot be measured: outside the runtime of the probe (a command line process with
 * a PHP-FPM probe), or when its status cannot be read.
 */
final readonly class PoolReserveStrategy implements StrategyInterface
{
    /**
     * @param Reserve $reserve free workers to keep
     */
    public function __construct(
        private WorkerPoolProbeInterface $probe,
        private Reserve $reserve,
    ) {}

    public function decide(string $resource, int $poolSize): Decision
    {
        try {
            $snapshot = $this->probe->tryTakeSnapshot();
        } catch (PoolStatusUnavailableException $exception) {
            return Decision::createAbstained($this, $exception);
        }

        if ($snapshot === null) {
            return Decision::createAbstained($this);
        }

        if ($snapshot->countFreeWorkers($poolSize) < $this->reserve->countWorkers($poolSize)) {
            return Decision::createRejected($this);
        }

        return Decision::createAdmitted($this, new UntrackedPermit());
    }
}
