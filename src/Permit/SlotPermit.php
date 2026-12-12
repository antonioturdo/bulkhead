<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Permit;

use Zeusi\Bulkhead\Exception\StorageException;
use Zeusi\Bulkhead\Storage\SlotLease;
use Zeusi\Bulkhead\Storage\SlotStoreInterface;

/**
 * Permit holding a slot of a store, released once, explicitly or when the permit is destroyed.
 */
final class SlotPermit implements PermitInterface
{
    private bool $isReleased = false;

    public function __construct(
        private readonly SlotStoreInterface $store,
        private readonly SlotLease $lease,
    ) {}

    public function release(): void
    {
        if ($this->isReleased) {
            return;
        }

        $this->isReleased = true;

        try {
            $this->store->release($this->lease);
        } catch (StorageException) {
            // the slot frees itself when its lease expires; a release must not hide the outcome of the call
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
