<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead;

use Zeusi\Bulkhead\Permit\PermitInterface;

/**
 * Bulkhead limiting the concurrent calls to a single resource, so that they cannot hold all the workers of the pool.
 */
interface BulkheadInterface
{
    public function getResource(): string;

    /**
     * Acquires the permit for a call to the resource, or returns null when the call must be rejected.
     *
     * The permit must be released once the call ends: for an asynchronous call, when it completes, not when it starts.
     */
    #[\NoDiscard('the permit releases its slot as soon as it is discarded')]
    public function tryAcquire(): ?PermitInterface;
}
