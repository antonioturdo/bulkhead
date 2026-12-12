<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Storage;

use Zeusi\Bulkhead\Exception\StorageException;

/**
 * Takes and releases the slots of the resources, each held under a lease.
 *
 * A slot not released is free again once its lease expires, or before, when the store can tell that the process
 * holding it is gone.
 */
interface SlotStoreInterface
{
    /**
     * Takes one of the slots of the resource, or returns null when they are all held.
     *
     * @param positive-int $slots    number of slots of the resource
     * @param positive-int $leaseMs  milliseconds after which a slot not released is free again, at the latest
     *
     * @throws StorageException
     */
    public function tryAcquire(string $resource, int $slots, int $leaseMs): ?SlotLease;

    /**
     * Frees the slot of the lease, unless its lease expired and another call took it.
     *
     * @throws StorageException
     */
    public function release(SlotLease $lease): void;
}
