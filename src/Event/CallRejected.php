<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

use Zeusi\Bulkhead\Strategy\StrategyInterface;

/**
 * The bulkhead rejected a call.
 */
final readonly class CallRejected implements EventInterface
{
    /**
     * @param StrategyInterface $strategy strategy whose decision rejected the call
     */
    public function __construct(
        public string $resource,
        public StrategyInterface $strategy,
    ) {}
}
