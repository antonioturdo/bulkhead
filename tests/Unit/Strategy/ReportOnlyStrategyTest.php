<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Strategy;

use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Permit\SlotPermit;
use Zeusi\Bulkhead\Permit\UntrackedPermit;
use Zeusi\Bulkhead\Pool\Quota;
use Zeusi\Bulkhead\Pool\Reserve;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;
use Zeusi\Bulkhead\Storage\InMemorySlotStore;
use Zeusi\Bulkhead\Strategy\AllAdmittingStrategy;
use Zeusi\Bulkhead\Strategy\DecisionOutcome;
use Zeusi\Bulkhead\Strategy\FirstAdmittingStrategy;
use Zeusi\Bulkhead\Strategy\PoolReserveStrategy;
use Zeusi\Bulkhead\Strategy\ReportOnlyStrategy;
use Zeusi\Bulkhead\Strategy\SlotStrategy;
use Zeusi\Bulkhead\Tests\Fixtures\FailingSlotStore;
use Zeusi\Bulkhead\Tests\Fixtures\FixedPoolProbe;

final class ReportOnlyStrategyTest extends TestCase
{
    private SlotStrategy $slots;
    private PoolReserveStrategy $exhaustedReserve;

    protected function setUp(): void
    {
        $this->slots = new SlotStrategy(new InMemorySlotStore(), Quota::createFromSlots(1));
        $this->exhaustedReserve = new PoolReserveStrategy(
            new FixedPoolProbe(new WorkerPoolSnapshot(active: 45)),
            Reserve::createFromWorkers(8),
        );
    }

    public function testAdmitsRejectedCallsWithoutASlotAndLeavesOtherDecisionsAsTheyAre(): void
    {
        $strategy = new ReportOnlyStrategy($this->slots);

        $admittedDecision = $strategy->decide('payments', poolSize: 50);
        $abstainedDecision = new ReportOnlyStrategy(
            new PoolReserveStrategy(new FixedPoolProbe(null), Reserve::createFromWorkers(8)),
        )->decide('payments', poolSize: 50);
        $rejectedDecision = $strategy->decide('payments', poolSize: 50);

        self::assertInstanceOf(SlotPermit::class, $admittedDecision->permit);
        self::assertSame($this->slots, $admittedDecision->strategy);
        self::assertSame([], $admittedDecision->skippedRejections);
        self::assertSame(DecisionOutcome::Abstained, $abstainedDecision->outcome);

        self::assertInstanceOf(UntrackedPermit::class, $rejectedDecision->permit);
        self::assertSame($strategy, $rejectedDecision->strategy);
        self::assertSame([$this->slots], $rejectedDecision->skippedRejections);

        // the only slot is the one of the call admitted by the slots
        $admittedDecision->permit->release();
        self::assertInstanceOf(SlotPermit::class, $strategy->decide('payments', poolSize: 50)->permit);
    }

    public function testKeepsFailuresOfRejectedCalls(): void
    {
        $failingSlots = new SlotStrategy(new FailingSlotStore(), Quota::createFromSlots(1));
        $strategy = new ReportOnlyStrategy(new FirstAdmittingStrategy([$failingSlots, $this->exhaustedReserve]));

        $decision = $strategy->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Admitted, $decision->outcome);
        self::assertSame([$this->exhaustedReserve], $decision->skippedRejections);
        self::assertCount(1, $decision->failures);
        self::assertSame($failingSlots, $decision->failures[0]->strategy);
    }

    public function testLetsOtherStrategiesOfACompositionReject(): void
    {
        $strategy = new AllAdmittingStrategy([new ReportOnlyStrategy($this->exhaustedReserve), $this->slots]);

        $decisionWithinSlots = $strategy->decide('payments', poolSize: 50);
        $decisionBeyondSlots = $strategy->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Admitted, $decisionWithinSlots->outcome);
        self::assertSame([$this->exhaustedReserve], $decisionWithinSlots->skippedRejections);
        self::assertSame(DecisionOutcome::Rejected, $decisionBeyondSlots->outcome);
        self::assertSame($this->slots, $decisionBeyondSlots->strategy);
        self::assertSame([$this->exhaustedReserve], $decisionBeyondSlots->skippedRejections);
    }
}
