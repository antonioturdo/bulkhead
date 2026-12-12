<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

use Zeusi\Bulkhead\Strategy\StrategyInterface;

/**
 * The permit of an admitted call was released.
 */
final readonly class PermitReleased implements EventInterface
{
    /**
     * @param StrategyInterface $strategy strategy that admitted the call
     * @param float             $heldFor  seconds between the admission and the release
     */
    public function __construct(
        public string $resource,
        public StrategyInterface $strategy,
        public float $heldFor,
    ) {}
}
