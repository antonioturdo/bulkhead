<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

use Zeusi\Bulkhead\Permit\PermitInterface;

/**
 * Decision of a strategy on a call: admitted with a permit, rejected, or abstained.
 *
 * It names the strategy that decided, and carries the failures of the strategies that could not decide, whoever decided
 * in their place, and the rejections that were only reported.
 */
final readonly class Decision
{
    /**
     * @param StrategyInterface       $strategy          strategy that decided: the one admitting, rejecting or abstaining
     * @param PermitInterface|null    $permit            present only for an admitted call
     * @param list<StrategyFailure>   $failures          failures met while deciding, in order
     * @param list<StrategyInterface> $skippedRejections strategies whose rejection was skipped, in order
     */
    private function __construct(
        public DecisionOutcome $outcome,
        public StrategyInterface $strategy,
        public ?PermitInterface $permit = null,
        public array $failures = [],
        public array $skippedRejections = [],
    ) {}

    public static function createAdmitted(StrategyInterface $strategy, PermitInterface $permit): self
    {
        return new self(DecisionOutcome::Admitted, $strategy, $permit);
    }

    /**
     * @param self $rejection rejection skipped by the strategy admitting the call
     */
    public static function createAdmittedDespiteRejection(StrategyInterface $strategy, PermitInterface $permit, self $rejection): self
    {
        return new self(
            DecisionOutcome::Admitted,
            $strategy,
            $permit,
            $rejection->failures,
            [...$rejection->skippedRejections, $rejection->strategy],
        );
    }

    public static function createRejected(StrategyInterface $strategy): self
    {
        return new self(DecisionOutcome::Rejected, $strategy);
    }

    /**
     * @param \Throwable|null $exception what prevented the strategy from deciding, null when what it reads is not available in this runtime
     */
    public static function createAbstained(StrategyInterface $strategy, ?\Throwable $exception = null): self
    {
        $failures = $exception === null ? [] : [new StrategyFailure($strategy, $exception)];

        return new self(DecisionOutcome::Abstained, $strategy, failures: $failures);
    }

    /**
     * Creates the same decision carrying the failures and the skipped rejections of the given ones.
     *
     * @param list<self> $decisions in place of what this decision carries
     */
    public function createWithReportsOf(array $decisions): self
    {
        $failures = [];
        $skippedRejections = [];
        foreach ($decisions as $decision) {
            $failures = [...$failures, ...$decision->failures];
            $skippedRejections = [...$skippedRejections, ...$decision->skippedRejections];
        }

        return new self($this->outcome, $this->strategy, $this->permit, $failures, $skippedRejections);
    }
}
