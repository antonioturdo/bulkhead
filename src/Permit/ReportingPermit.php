<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Permit;

use Zeusi\Bulkhead\Clock\ClockInterface;
use Zeusi\Bulkhead\Event\EventDispatcher;
use Zeusi\Bulkhead\Event\PermitReleased;
use Zeusi\Bulkhead\Strategy\StrategyInterface;

/**
 * Permit reporting its release, with the time it was held, to the listener of the bulkhead.
 *
 * @internal
 */
final class ReportingPermit implements PermitInterface
{
    private bool $isReleased = false;

    /**
     * @param PermitInterface   $permit     permit of the strategy that admitted the call
     * @param StrategyInterface $strategy   strategy that admitted the call
     * @param int               $acquiredAt milliseconds, from the clock, of the admission
     */
    public function __construct(
        private readonly PermitInterface $permit,
        private readonly string $resource,
        private readonly StrategyInterface $strategy,
        private readonly EventDispatcher $dispatcher,
        private readonly ClockInterface $clock,
        private readonly int $acquiredAt,
    ) {}

    public function release(): void
    {
        if ($this->isReleased) {
            return;
        }

        $this->isReleased = true;
        // the slot first: a slow listener must not hold it
        $this->permit->release();
        $this->dispatcher->dispatch(new PermitReleased(
            $this->resource,
            $this->strategy,
            ($this->clock->getCurrentTime() - $this->acquiredAt) / 1000,
        ));
    }

    public function __destruct()
    {
        $this->release();
    }
}
