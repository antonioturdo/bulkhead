<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Strategy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Permit\SlotPermit;
use Zeusi\Bulkhead\Permit\UntrackedPermit;
use Zeusi\Bulkhead\Pool\Quota;
use Zeusi\Bulkhead\Pool\Reserve;
use Zeusi\Bulkhead\Pool\WorkerPoolProbeInterface;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;
use Zeusi\Bulkhead\Storage\InMemorySlotStore;
use Zeusi\Bulkhead\Storage\SlotStoreInterface;
use Zeusi\Bulkhead\Strategy\DecisionOutcome;
use Zeusi\Bulkhead\Strategy\FirstAdmittingStrategy;
use Zeusi\Bulkhead\Strategy\PoolReserveStrategy;
use Zeusi\Bulkhead\Strategy\SlotStrategy;
use Zeusi\Bulkhead\Strategy\StrategyFailure;
use Zeusi\Bulkhead\Tests\Fixtures\FailingSlotStore;
use Zeusi\Bulkhead\Tests\Fixtures\FixedPoolProbe;
use Zeusi\Bulkhead\Tests\Fixtures\UnreadablePoolProbe;

final class FirstAdmittingStrategyTest extends TestCase
{
    private SlotStrategy $quota;

    protected function setUp(): void
    {
        $this->quota = new SlotStrategy(new InMemorySlotStore(), Quota::createFromSlots(2));
    }

    public function testAdmitsBeyondQuotaOnlyWhileReserveIsIntact(): void
    {
        $intactReserve = new PoolReserveStrategy(self::createProbe(activeWorkers: 30), Reserve::createFromWorkers(8));
        $strategy = new FirstAdmittingStrategy([$this->quota, $intactReserve]);
        $firstQuotaDecision = $strategy->decide('payments', poolSize: 50);
        $secondQuotaDecision = $strategy->decide('payments', poolSize: 50);
        $burstDecision = $strategy->decide('payments', poolSize: 50);

        self::assertInstanceOf(SlotPermit::class, $firstQuotaDecision->permit);
        self::assertSame($this->quota, $firstQuotaDecision->strategy);
        self::assertInstanceOf(SlotPermit::class, $secondQuotaDecision->permit);
        self::assertInstanceOf(UntrackedPermit::class, $burstDecision->permit);
        self::assertSame($intactReserve, $burstDecision->strategy);

        $exhaustedReserve = new PoolReserveStrategy(self::createProbe(activeWorkers: 45), Reserve::createFromWorkers(8));
        $rejectedDecision = new FirstAdmittingStrategy([$this->quota, $exhaustedReserve])->decide('payments', poolSize: 50);
        self::assertSame(DecisionOutcome::Rejected, $rejectedDecision->outcome);
        // the reserve had the last word
        self::assertSame($exhaustedReserve, $rejectedDecision->strategy);

        // a call of the quota ends: its slot is free again, whatever the reserve
        $firstQuotaDecision->permit->release();
        $decisionAfterRelease = new FirstAdmittingStrategy([$this->quota, $exhaustedReserve])->decide('payments', poolSize: 50);
        self::assertInstanceOf(SlotPermit::class, $decisionAfterRelease->permit);
    }

    public function testRejectsBeyondQuotaWhenReserveAbstains(): void
    {
        $strategy = $this->createStrategy(new FixedPoolProbe(null));
        $quotaDecisions = [$strategy->decide('payments', poolSize: 50), $strategy->decide('payments', poolSize: 50)];

        $decisionBeyondQuota = $strategy->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Rejected, $decisionBeyondQuota->outcome);
        self::assertSame($this->quota, $decisionBeyondQuota->strategy);
        unset($quotaDecisions);
    }

    /**
     * @param list<string> $expectedFailedStrategies
     */
    #[DataProvider('provideFailures')]
    public function testCarriesFailuresOfStrategiesAskedWhoeverDecides(
        SlotStoreInterface $store,
        WorkerPoolProbeInterface $probe,
        DecisionOutcome $expectedOutcome,
        array $expectedFailedStrategies,
    ): void {
        $strategy = new FirstAdmittingStrategy([
            new SlotStrategy($store, Quota::createFromSlots(1)),
            new PoolReserveStrategy($probe, Reserve::createFromWorkers(8)),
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
        yield 'store failed, admitted by the reserve' => [new FailingSlotStore(), self::createProbe(activeWorkers: 30), DecisionOutcome::Admitted, [SlotStrategy::class]];
        yield 'store failed, rejected by the reserve' => [new FailingSlotStore(), self::createProbe(activeWorkers: 45), DecisionOutcome::Rejected, [SlotStrategy::class]];
        yield 'both failed' => [new FailingSlotStore(), new UnreadablePoolProbe(), DecisionOutcome::Abstained, [SlotStrategy::class, PoolReserveStrategy::class]];
        yield 'reserve not asked, as the quota admits' => [new InMemorySlotStore(), new UnreadablePoolProbe(), DecisionOutcome::Admitted, []];
    }

    public function testAbstainsWhenAllStrategiesAbstain(): void
    {
        $reserve = new PoolReserveStrategy(new FixedPoolProbe(null), Reserve::createFromWorkers(8));

        $decision = new FirstAdmittingStrategy([$reserve])->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Abstained, $decision->outcome);
        self::assertSame([], $decision->failures);
    }

    public function testRejectsEmptyStrategies(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FirstAdmittingStrategy([]);
    }

    private function createStrategy(WorkerPoolProbeInterface $probe): FirstAdmittingStrategy
    {
        return new FirstAdmittingStrategy([
            $this->quota,
            new PoolReserveStrategy($probe, Reserve::createFromWorkers(8)),
        ]);
    }

    private static function createProbe(int $activeWorkers): FixedPoolProbe
    {
        return new FixedPoolProbe(new WorkerPoolSnapshot(active: $activeWorkers));
    }
}
