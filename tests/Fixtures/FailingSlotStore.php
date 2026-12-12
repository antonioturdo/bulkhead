<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use Zeusi\Bulkhead\Exception\StorageException;
use Zeusi\Bulkhead\Storage\SlotLease;
use Zeusi\Bulkhead\Storage\SlotStoreInterface;

/**
 * Store whose backend is unreachable.
 */
final class FailingSlotStore implements SlotStoreInterface
{
    public function tryAcquire(string $resource, int $slots, int $leaseMs): ?SlotLease
    {
        throw new StorageException('The slot store is unreachable');
    }

    public function release(SlotLease $lease): void
    {
        throw new StorageException('The slot store is unreachable');
    }
}
