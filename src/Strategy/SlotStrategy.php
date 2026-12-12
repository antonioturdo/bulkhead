<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Exception\StorageException;
use Zeusi\Bulkhead\Permit\SlotPermit;
use Zeusi\Bulkhead\Pool\Quota;
use Zeusi\Bulkhead\Storage\SlotStoreInterface;

/**
 * Admits a call while one of the slots of the quota of its resource is free.
 *
 * When the store fails, the strategy abstains.
 *
 * A slot not released, by a worker killed in the middle of a call, is free again once its lease expires, or
 * before if the store can tell. The slot of a call lasting longer than the lease can be taken by another call too,
 * exceeding the quota.
 */
final readonly class SlotStrategy implements StrategyInterface
{
    // a longer lease loses the slot of a killed worker for too long, and is more likely milliseconds given as seconds
    private const float MAX_LEASE_DURATION = 3600.0;

    /** @var positive-int */
    private int $leaseMs;

    /**
     * @param float $leaseDuration seconds after which a slot not released is free again at the latest, from 1 millisecond to 1 hour
     */
    public function __construct(
        private SlotStoreInterface $store,
        private Quota $quota,
        private float $leaseDuration = 60.0,
    ) {
        $leaseMs = is_finite($leaseDuration) ? (int) round($leaseDuration * 1000) : 0;
        if ($leaseMs < 1 || $leaseDuration > self::MAX_LEASE_DURATION) {
            // %g, as PHP 8.5 warns when NAN is converted to a string with %s
            throw new InvalidArgumentException(\sprintf('The lease duration must be from 0.001 to %d seconds, %g given', self::MAX_LEASE_DURATION, $leaseDuration));
        }

        $this->leaseMs = $leaseMs;
    }

    /**
     * Returns the seconds after which a slot not released is free again.
     */
    public function getLeaseDuration(): float
    {
        return $this->leaseDuration;
    }

    public function decide(string $resource, int $poolSize): Decision
    {
        try {
            $lease = $this->store->tryAcquire($resource, $this->quota->countSlots($poolSize), $this->leaseMs);
        } catch (StorageException $exception) {
            return Decision::createAbstained($this, $exception);
        }

        return $lease === null ? Decision::createRejected($this) : Decision::createAdmitted($this, new SlotPermit($this->store, $lease));
    }
}
