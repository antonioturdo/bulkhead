<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Permit\CompositePermit;
use Zeusi\Bulkhead\Permit\PermitInterface;

/**
 * Admits a call when every strategy having a say admits it, asking them in order.
 *
 * Abstentions are skipped: the strategy abstains only when all of them did. A rejection releases the permits already
 * taken and passes on the decision of the rejecting strategy; an admitted call is admitted by this strategy, with a
 * permit holding those of every admitting strategy. Either way the decision carries what all the strategies asked
 * report.
 */
final readonly class AllAdmittingStrategy implements StrategyInterface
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
        /** @var list<PermitInterface> $permits */
        $permits = [];
        $decisions = [];

        try {
            foreach ($this->strategies as $strategy) {
                $decision = $strategy->decide($resource, $poolSize);
                $decisions[] = $decision;

                if ($decision->outcome === DecisionOutcome::Rejected) {
                    new CompositePermit($permits)->release();

                    return $decision->createWithReportsOf($decisions);
                }

                if ($decision->permit !== null) {
                    $permits[] = $decision->permit;
                }
            }
        } catch (\Throwable $exception) {
            new CompositePermit($permits)->release();

            throw $exception;
        }

        // without a permit, every strategy abstained
        $decision = $permits === []
            ? Decision::createAbstained($this)
            : Decision::createAdmitted($this, new CompositePermit($permits));

        return $decision->createWithReportsOf($decisions);
    }
}
