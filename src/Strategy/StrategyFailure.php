<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

/**
 * Error that prevented a strategy from deciding on a call: what it reads (a store, the status of the pool) failed.
 */
final readonly class StrategyFailure
{
    public function __construct(
        public StrategyInterface $strategy,
        public \Throwable $exception,
    ) {}
}
