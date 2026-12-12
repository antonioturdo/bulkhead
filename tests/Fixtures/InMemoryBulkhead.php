<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use Zeusi\Bulkhead\BulkheadInterface;
use Zeusi\Bulkhead\Permit\PermitInterface;

/**
 * Bulkhead admitting a fixed number of concurrent calls, counted in memory.
 */
final class InMemoryBulkhead implements BulkheadInterface
{
    private int $inFlightCalls = 0;

    public function __construct(
        private readonly string $resource,
        private readonly int $maxConcurrentCalls,
    ) {}

    public function getResource(): string
    {
        return $this->resource;
    }

    public function tryAcquire(): ?PermitInterface
    {
        if ($this->inFlightCalls >= $this->maxConcurrentCalls) {
            return null;
        }

        ++$this->inFlightCalls;

        return new InMemoryPermit(function (): void {
            --$this->inFlightCalls;
        });
    }

    public function countInFlightCalls(): int
    {
        return $this->inFlightCalls;
    }
}
