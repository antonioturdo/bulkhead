<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Permit;

/**
 * Slot held by a call to a resource, until released.
 *
 * Implementations also release the slot when the permit is destroyed, so that a permit no longer referenced does not
 * hold its slot: keep the permit as long as the call runs, for example with the object representing the call.
 */
interface PermitInterface
{
    /**
     * Gives the slot back; calling it again has no effect.
     */
    public function release(): void;
}
