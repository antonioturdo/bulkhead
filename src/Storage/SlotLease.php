<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Storage;

/**
 * Slot taken in a store, identifying it for the release.
 */
final readonly class SlotLease
{
    /**
     * @param int $slot  position of the slot among the slots of the resource
     * @param int $token value written by the owner, so that a release frees the slot only while it is still its own
     */
    public function __construct(
        public string $resource,
        public int $slot,
        public int $token,
    ) {}
}
