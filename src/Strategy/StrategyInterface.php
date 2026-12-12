<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

/**
 * Decides whether a call to a resource is admitted, taking what an admitted call holds (a slot) in its permit.
 *
 * A strategy abstains when it cannot decide: what it reads (a store, the status of the pool) failed, or is not
 * available in this runtime.
 */
interface StrategyInterface
{
    /**
     * @param int $poolSize most workers the pool can have, for the limits that depend on it
     */
    public function decide(string $resource, int $poolSize): Decision;
}
