<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

use Zeusi\Bulkhead\Exception\InvalidArgumentException;

/**
 * Admits a call when one of the strategies admits it, asking them in order: the permit is the one of the first admitting.
 *
 * Abstentions are skipped: the call is rejected when a strategy rejected it and none admitted it, and the strategy
 * abstains when all of them did. The decision passed on is the one of the strategy that settled the call, the first
 * admitting or otherwise the last rejecting, with what all the strategies asked report.
 */
final readonly class FirstAdmittingStrategy implements StrategyInterface
{
    /** @var non-empty-list<StrategyInterface> */
    private array $strategies;

    /**
     * @param list<StrategyInterface> $strategies
     */
    public function __construct(array $strategies)
    {
        if ($strategies === []) {
            throw new InvalidArgumentException('At least one strategy is required');
        }

        $this->strategies = $strategies;
    }

    public function decide(string $resource, int $poolSize): Decision
    {
        $rejection = null;
        $decisions = [];

        foreach ($this->strategies as $strategy) {
            $decision = $strategy->decide($resource, $poolSize);
            $decisions[] = $decision;

            if ($decision->outcome === DecisionOutcome::Admitted) {
                return $decision->createWithReportsOf($decisions);
            }

            if ($decision->outcome === DecisionOutcome::Rejected) {
                // the last rejection names the strategy that had the last word
                $rejection = $decision;
            }
        }

        // without a rejection, every strategy abstained
        return ($rejection ?? Decision::createAbstained($this))->createWithReportsOf($decisions);
    }
}
