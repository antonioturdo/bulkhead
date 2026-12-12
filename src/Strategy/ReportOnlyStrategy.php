<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

use Zeusi\Bulkhead\Permit\UntrackedPermit;

/**
 * Admits the calls another strategy rejects, only reporting the rejections.
 *
 * A shadow mode, or dry run, to size quotas and reserves on real traffic before enforcing them. The other decisions of
 * the strategy are passed on as they are: an admitted call holds its slot.
 */
final readonly class ReportOnlyStrategy implements StrategyInterface
{
    public function __construct(
        private StrategyInterface $strategy,
    ) {}

    public function decide(string $resource, int $poolSize): Decision
    {
        $decision = $this->strategy->decide($resource, $poolSize);
        if ($decision->outcome !== DecisionOutcome::Rejected) {
            return $decision;
        }

        return Decision::createAdmittedDespiteRejection($this, new UntrackedPermit(), $decision);
    }
}
