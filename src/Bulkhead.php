<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead;

use Zeusi\Bulkhead\Clock\ClockInterface;
use Zeusi\Bulkhead\Clock\SystemClock;
use Zeusi\Bulkhead\Event\CallAdmitted;
use Zeusi\Bulkhead\Event\CallNotDecided;
use Zeusi\Bulkhead\Event\CallRejected;
use Zeusi\Bulkhead\Event\EventDispatcher;
use Zeusi\Bulkhead\Event\EventInterface;
use Zeusi\Bulkhead\Event\EventListenerInterface;
use Zeusi\Bulkhead\Event\RejectionSkipped;
use Zeusi\Bulkhead\Event\StrategyFailed;
use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Permit\PermitInterface;
use Zeusi\Bulkhead\Permit\ReportingPermit;
use Zeusi\Bulkhead\Permit\UntrackedPermit;
use Zeusi\Bulkhead\Strategy\Decision;
use Zeusi\Bulkhead\Strategy\DecisionOutcome;
use Zeusi\Bulkhead\Strategy\StrategyInterface;

/**
 * Bulkhead of a resource deciding with a strategy.
 *
 * A call no strategy decided on (a failed store or pool status) is admitted without a slot: the bulkhead never becomes
 * the cause of an outage. The listener, if any, is told every decision, the strategies that failed whoever decided in
 * their place, the rejections that were only reported, and the release of the permit of an admitted call, with the time
 * it was held.
 */
final readonly class Bulkhead implements BulkheadInterface
{
    private EventDispatcher $dispatcher;

    /**
     * @param string         $resource name of the resource: bulkheads with the same name share their slots
     * @param int            $poolSize most workers the pool can have (for PHP-FPM, pm.max_children)
     * @param ClockInterface $clock    measures the time a permit is held
     */
    public function __construct(
        private string $resource,
        private int $poolSize,
        private StrategyInterface $strategy,
        ?EventListenerInterface $listener = null,
        private ClockInterface $clock = new SystemClock(),
    ) {
        if ($poolSize < 1) {
            throw new InvalidArgumentException(\sprintf('The pool must have at least 1 worker, %d given', $poolSize));
        }

        $this->dispatcher = new EventDispatcher($listener);
    }

    public function getResource(): string
    {
        return $this->resource;
    }

    #[\NoDiscard('the permit releases its slot as soon as it is discarded')]
    public function tryAcquire(): ?PermitInterface
    {
        $decision = $this->strategy->decide($this->resource, $this->poolSize);
        foreach ($decision->failures as $failure) {
            $this->dispatcher->dispatch(new StrategyFailed($this->resource, $failure->strategy, $failure->exception));
        }
        foreach ($decision->skippedRejections as $strategy) {
            $this->dispatcher->dispatch(new RejectionSkipped($this->resource, $strategy));
        }
        $this->dispatcher->dispatch($this->createEvent($decision));

        return match ($decision->outcome) {
            DecisionOutcome::Admitted => $this->createAdmittedPermit($decision),
            DecisionOutcome::Rejected => null,
            DecisionOutcome::Abstained => new UntrackedPermit(),
        };
    }

    private function createEvent(Decision $decision): EventInterface
    {
        return match ($decision->outcome) {
            DecisionOutcome::Admitted => new CallAdmitted($this->resource, $decision->strategy),
            DecisionOutcome::Rejected => new CallRejected($this->resource, $decision->strategy),
            DecisionOutcome::Abstained => new CallNotDecided($this->resource),
        };
    }

    /**
     * Wraps the permit of an admitted call so that its release is reported, when there is a listener to report to.
     */
    private function createAdmittedPermit(Decision $decision): ?PermitInterface
    {
        if ($decision->permit === null || !$this->dispatcher->hasListener()) {
            return $decision->permit;
        }

        return new ReportingPermit(
            $decision->permit,
            $this->resource,
            $decision->strategy,
            $this->dispatcher,
            $this->clock,
            $this->clock->getCurrentTime(),
        );
    }
}
