<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Strategy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Pool\Quota;
use Zeusi\Bulkhead\Pool\Reserve;
use Zeusi\Bulkhead\Pool\WorkerPoolProbeInterface;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;
use Zeusi\Bulkhead\Storage\InMemorySlotStore;
use Zeusi\Bulkhead\Storage\SlotStoreInterface;
use Zeusi\Bulkhead\Strategy\AllAdmittingStrategy;
use Zeusi\Bulkhead\Strategy\DecisionOutcome;
use Zeusi\Bulkhead\Strategy\FirstAdmittingStrategy;
use Zeusi\Bulkhead\Strategy\PoolReserveStrategy;
use Zeusi\Bulkhead\Strategy\SlotStrategy;
use Zeusi\Bulkhead\Strategy\StrategyFailure;
use Zeusi\Bulkhead\Tests\Fixtures\FailingSlotStore;
use Zeusi\Bulkhead\Tests\Fixtures\FixedPoolProbe;
use Zeusi\Bulkhead\Tests\Fixtures\UnreadablePoolProbe;

final class AllAdmittingStrategyTest extends TestCase
{
    private SlotStrategy $ceiling;

    protected function setUp(): void
    {
        $this->ceiling = new SlotStrategy(new InMemorySlotStore(), Quota::createFromSlots(1));
    }

    public function testAdmitsWithinCeilingAndReleasesAllPermitsTogether(): void
    {
        $strategy = $this->createStrategy(self::createProbe(activeWorkers: 30));

        $admittedDecision = $strategy->decide('payments', poolSize: 50);
        $decisionAboveCeiling = $strategy->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Admitted, $admittedDecision->outcome);
        self::assertSame($strategy, $admittedDecision->strategy);
        self::assertSame(DecisionOutcome::Rejected, $decisionAboveCeiling->outcome);
        self::assertSame($this->ceiling, $decisionAboveCeiling->strategy);

        $admittedDecision->permit?->release();

        self::assertSame(DecisionOutcome::Admitted, $strategy->decide('payments', poolSize: 50)->outcome);
    }

    public function testReleasesPermitsAlreadyTakenWhenOneStrategyRejects(): void
    {
        $exhaustedReserve = new PoolReserveStrategy(self::createProbe(activeWorkers: 45), Reserve::createFromWorkers(8));
        $decision = new AllAdmittingStrategy([$this->ceiling, $exhaustedReserve])->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Rejected, $decision->outcome);
        self::assertSame($exhaustedReserve, $decision->strategy);
        // the slot taken before the rejection of the reserve was given back
        self::assertSame(DecisionOutcome::Admitted, $this->ceiling->decide('payments', poolSize: 50)->outcome);
    }

    public function testDecidesWithCeilingAloneWhenReserveAbstains(): void
    {
        $strategy = $this->createStrategy(new FixedPoolProbe(null));

        $decisionWithinCeiling = $strategy->decide('payments', poolSize: 50);
        $decisionAboveCeiling = $strategy->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Admitted, $decisionWithinCeiling->outcome);
        self::assertSame(DecisionOutcome::Rejected, $decisionAboveCeiling->outcome);
    }

    /**
     * @param list<string> $expectedFailedStrategies
     */
    #[DataProvider('provideFailures')]
    public function testCarriesFailuresOfNestedStrategiesWhoeverDecides(
        SlotStoreInterface $ceilingStore,
        WorkerPoolProbeInterface $probe,
        DecisionOutcome $expectedOutcome,
        array $expectedFailedStrategies,
    ): void {
        $strategy = new AllAdmittingStrategy([
            new FirstAdmittingStrategy([
                new SlotStrategy(new FailingSlotStore(), Quota::createFromSlots(1)),
                new PoolReserveStrategy($probe, Reserve::createFromWorkers(8)),
            ]),
            new SlotStrategy($ceilingStore, Quota::createFromSlots(1)),
        ]);

        $decision = $strategy->decide('payments', poolSize: 50);

        self::assertSame($expectedOutcome, $decision->outcome);
        self::assertSame($expectedFailedStrategies, array_map(
            static fn(StrategyFailure $failure): string => $failure->strategy::class,
            $decision->failures,
        ));
    }

    /**
     * @return iterable<string, array{SlotStoreInterface, WorkerPoolProbeInterface, DecisionOutcome, list<string>}>
     */
    public static function provideFailures(): iterable
    {
        yield 'admitted by the others' => [new InMemorySlotStore(), self::createProbe(activeWorkers: 30), DecisionOutcome::Admitted, [SlotStrategy::class]];
        yield 'rejected by another' => [new InMemorySlotStore(), self::createProbe(activeWorkers: 45), DecisionOutcome::Rejected, [SlotStrategy::class]];
        yield 'all failed' => [new FailingSlotStore(), new UnreadablePoolProbe(), DecisionOutcome::Abstained, [SlotStrategy::class, PoolReserveStrategy::class, SlotStrategy::class]];
    }

    public function testRejectsEmptyStrategies(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AllAdmittingStrategy([]);
    }

    private function createStrategy(WorkerPoolProbeInterface $probe): AllAdmittingStrategy
    {
        return new AllAdmittingStrategy([
            $this->ceiling,
            new PoolReserveStrategy($probe, Reserve::createFromWorkers(8)),
        ]);
    }

    private static function createProbe(int $activeWorkers): FixedPoolProbe
    {
        return new FixedPoolProbe(new WorkerPoolSnapshot(active: $activeWorkers));
    }
}
