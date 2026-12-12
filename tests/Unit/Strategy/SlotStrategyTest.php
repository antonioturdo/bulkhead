<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Strategy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Exception\StorageException;
use Zeusi\Bulkhead\Pool\Quota;
use Zeusi\Bulkhead\Storage\InMemorySlotStore;
use Zeusi\Bulkhead\Strategy\DecisionOutcome;
use Zeusi\Bulkhead\Strategy\SlotStrategy;
use Zeusi\Bulkhead\Strategy\StrategyFailure;
use Zeusi\Bulkhead\Tests\Fixtures\FailingSlotStore;
use Zeusi\Bulkhead\Tests\Fixtures\FakeClock;

final class SlotStrategyTest extends TestCase
{
    private FakeClock $clock;
    private SlotStrategy $strategy;

    protected function setUp(): void
    {
        $this->clock = new FakeClock();
        $this->strategy = new SlotStrategy(new InMemorySlotStore($this->clock), Quota::createFromSlots(2));
    }

    public function testAdmitsCallsWhileSlotsOfResourceAreFree(): void
    {
        $firstDecision = $this->strategy->decide('payments', poolSize: 50);
        $secondDecision = $this->strategy->decide('payments', poolSize: 50);
        $thirdDecision = $this->strategy->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Admitted, $firstDecision->outcome);
        self::assertSame($this->strategy, $firstDecision->strategy);
        self::assertSame(DecisionOutcome::Admitted, $secondDecision->outcome);
        self::assertSame(DecisionOutcome::Rejected, $thirdDecision->outcome);
        self::assertSame(DecisionOutcome::Admitted, $this->strategy->decide('catalog', poolSize: 50)->outcome);

        $firstDecision->permit?->release();
        $firstDecision->permit?->release();

        self::assertSame(DecisionOutcome::Admitted, $this->strategy->decide('payments', poolSize: 50)->outcome);
    }

    public function testTakesPercentageOfPoolAsSlots(): void
    {
        $strategy = new SlotStrategy(new InMemorySlotStore(), Quota::createFromPercent(20));

        $firstDecision = $strategy->decide('payments', poolSize: 10);
        $secondDecision = $strategy->decide('payments', poolSize: 10);

        self::assertSame(DecisionOutcome::Admitted, $firstDecision->outcome);
        self::assertSame(DecisionOutcome::Admitted, $secondDecision->outcome);
        self::assertSame(DecisionOutcome::Rejected, $strategy->decide('payments', poolSize: 10)->outcome);
    }

    public function testFreesSlotWhenPermitIsDestroyed(): void
    {
        $decision = $this->strategy->decide('payments', poolSize: 50);
        $otherDecision = $this->strategy->decide('payments', poolSize: 50);
        self::assertSame(DecisionOutcome::Admitted, $otherDecision->outcome);

        unset($decision);

        self::assertSame(DecisionOutcome::Admitted, $this->strategy->decide('payments', poolSize: 50)->outcome);
    }

    /**
     * @param array{leaseDuration?: float} $leaseArguments
     */
    #[DataProvider('provideLeases')]
    public function testFreesSlotOfKilledCallOnceLeaseExpires(array $leaseArguments, float $leaseDuration): void
    {
        $strategy = new SlotStrategy(new InMemorySlotStore($this->clock), Quota::createFromSlots(1), ...$leaseArguments);
        self::assertSame($leaseDuration, $strategy->getLeaseDuration());

        // a permit never released nor destroyed, as in a worker killed in the middle of the call
        $heldDecision = $strategy->decide('payments', poolSize: 50);

        $this->clock->advance((int) ($leaseDuration * 1000) - 1);
        $decisionBeforeExpiry = $strategy->decide('payments', poolSize: 50);
        self::assertSame(DecisionOutcome::Rejected, $decisionBeforeExpiry->outcome);

        $this->clock->advance(1);
        $decisionAfterExpiry = $strategy->decide('payments', poolSize: 50);
        self::assertSame(DecisionOutcome::Admitted, $decisionAfterExpiry->outcome);
        unset($heldDecision);
    }

    /**
     * @return iterable<string, array{array{leaseDuration?: float}, float}>
     */
    public static function provideLeases(): iterable
    {
        yield 'a minute by default' => [[], 60.0];
        yield 'given, with decimals' => [['leaseDuration' => 1.5], 1.5];
    }

    public function testAbstainsWhenStoreFails(): void
    {
        $strategy = new SlotStrategy(new FailingSlotStore(), Quota::createFromSlots(1));

        $decision = $strategy->decide('payments', poolSize: 50);

        self::assertSame(DecisionOutcome::Abstained, $decision->outcome);
        self::assertEquals([new StrategyFailure($strategy, new StorageException('The slot store is unreachable'))], $decision->failures);
    }

    #[DataProvider('provideInvalidLeaseDurations')]
    public function testRejectsInvalidLeaseDuration(float $leaseDuration): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SlotStrategy(new InMemorySlotStore(), Quota::createFromSlots(1), $leaseDuration);
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function provideInvalidLeaseDurations(): iterable
    {
        yield 'zero' => [0.0];
        yield 'less than 1 millisecond' => [0.0004];
        yield 'milliseconds given as seconds' => [5000.0];
        yield 'infinite' => [\INF];
        yield 'not a number' => [\NAN];
    }
}
