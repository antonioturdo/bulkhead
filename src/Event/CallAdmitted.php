<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

use Zeusi\Bulkhead\Strategy\StrategyInterface;

/**
 * The bulkhead admitted a call.
 */
final readonly class CallAdmitted implements EventInterface
{
    /**
     * @param StrategyInterface $strategy strategy whose decision admitted the call
     */
    public function __construct(
        public string $resource,
        public StrategyInterface $strategy,
    ) {}
}
