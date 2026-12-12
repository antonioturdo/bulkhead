<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

use Zeusi\Bulkhead\Strategy\StrategyInterface;

/**
 * A strategy rejected a call, and the rejection was only reported.
 */
final readonly class RejectionSkipped implements EventInterface
{
    /**
     * @param StrategyInterface $strategy strategy that rejected the call
     */
    public function __construct(
        public string $resource,
        public StrategyInterface $strategy,
    ) {}
}
