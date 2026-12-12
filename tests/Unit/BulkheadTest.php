<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Bulkhead;
use Zeusi\Bulkhead\Event\CallAdmitted;
use Zeusi\Bulkhead\Event\CallNotDecided;
use Zeusi\Bulkhead\Event\CallRejected;
use Zeusi\Bulkhead\Event\PermitReleased;
use Zeusi\Bulkhead\Event\RejectionSkipped;
use Zeusi\Bulkhead\Event\StrategyFailed;
use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Exception\StorageException;
use Zeusi\Bulkhead\Permit\UntrackedPermit;
use Zeusi\Bulkhead\Pool\Quota;
use Zeusi\Bulkhead\Pool\Reserve;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;
use Zeusi\Bulkhead\Storage\InMemorySlotStore;
use Zeusi\Bulkhead\Strategy\FirstAdmittingStrategy;
use Zeusi\Bulkhead\Strategy\PoolReserveStrategy;
use Zeusi\Bulkhead\Strategy\ReportOnlyStrategy;
use Zeusi\Bulkhead\Strategy\SlotStrategy;
use Zeusi\Bulkhead\Tests\Fixtures\FailingEventListener;
use Zeusi\Bulkhead\Tests\Fixtures\FailingSlotStore;
use Zeusi\Bulkhead\Tests\Fixtures\FakeClock;
use Zeusi\Bulkhead\Tests\Fixtures\FixedPoolProbe;
use Zeusi\Bulkhead\Tests\Fixtures\RecordingEventListener;

final class BulkheadTest extends TestCase
{
    public function testTurnsDecisionsIntoPermitsAndEvents(): void
    {
        $listener = new RecordingEventListener();
        $strategy = new SlotStrategy(new InMemorySlotStore(), Quota::createFromSlots(1));
        $bulkhead = new Bulkhead('payments', 50, $strategy, $listener);

        $admittedPermit = $bulkhead->tryAcquire();
        $rejectedPermit = $bulkhead->tryAcquire();
        $permitOfOtherResource = new Bulkhead('catalog', 50, $strategy, $listener)->tryAcquire();

        self::assertNotNull($admittedPermit);
        self::assertNull($rejectedPermit);
        self::assertNotNull($permitOfOtherResource);
        self::assertEquals([
            new CallAdmitted('payments', $strategy),
            new CallRejected('payments', $strategy),
            new CallAdmitted('catalog', $strategy),
        ], $listener->flush());
    }

    public function testReportsReleaseOfAdmittedCallsWithTimeHeld(): void
    {
        $clock = new FakeClock();
        $listener = new RecordingEventListener();
        $strategy = new SlotStrategy(new InMemorySlotStore($clock), Quota::createFromSlots(2));
        $bulkhead = new Bulkhead('payments', 50, $strategy, $listener, $clock);

        $releasedPermit = $bulkhead->tryAcquire();
        $destroyedPermit = $bulkhead->tryAcquire();
        $listener->flush();

        $clock->advance(1200);
        $releasedPermit?->release();
        $releasedPermit?->release();
        $clock->advance(300);
        unset($destroyedPermit);

        self::assertEquals([
            new PermitReleased('payments', $strategy, 1.2),
            new PermitReleased('payments', $strategy, 1.5),
        ], $listener->flush());
        // the slots are free again
        self::assertNotNull($bulkhead->tryAcquire());
        self::assertNotNull($bulkhead->tryAcquire());
    }

    public function testAdmitsCallsWhenStrategyCannotDecide(): void
    {
        $listener = new RecordingEventListener();
        $strategy = new SlotStrategy(new FailingSlotStore(), Quota::createFromSlots(1));

        $permit = new Bulkhead('payments', 50, $strategy, $listener)->tryAcquire();

        self::assertInstanceOf(UntrackedPermit::class, $permit);
        self::assertEquals([
            new StrategyFailed('payments', $strategy, new StorageException('The slot store is unreachable')),
            new CallNotDecided('payments'),
        ], $listener->flush());
    }

    public function testReportsFailedStrategyWhenAnotherOneDecides(): void
    {
        $listener = new RecordingEventListener();
        $quota = new SlotStrategy(new FailingSlotStore(), Quota::createFromSlots(1));
        $reserve = new PoolReserveStrategy(
            new FixedPoolProbe(new WorkerPoolSnapshot(active: 30)),
            Reserve::createFromWorkers(8),
        );
        $bulkhead = new Bulkhead('payments', 50, new FirstAdmittingStrategy([$quota, $reserve]), $listener);

        $permit = $bulkhead->tryAcquire();

        self::assertNotNull($permit);
        self::assertEquals([
            new StrategyFailed('payments', $quota, new StorageException('The slot store is unreachable')),
            new CallAdmitted('payments', $reserve),
        ], $listener->flush());
    }

    public function testReportsSkippedRejections(): void
    {
        $listener = new RecordingEventListener();
        $reserve = new PoolReserveStrategy(
            new FixedPoolProbe(new WorkerPoolSnapshot(active: 45)),
            Reserve::createFromWorkers(8),
        );
        $reportOnly = new ReportOnlyStrategy($reserve);

        $permit = new Bulkhead('payments', 50, $reportOnly, $listener)->tryAcquire();

        self::assertNotNull($permit);
        self::assertEquals([
            new RejectionSkipped('payments', $reserve),
            new CallAdmitted('payments', $reportOnly),
        ], $listener->flush());
    }

    public function testIgnoresFailingListener(): void
    {
        $bulkhead = new Bulkhead(
            'payments',
            50,
            new SlotStrategy(new InMemorySlotStore(), Quota::createFromSlots(1)),
            new FailingEventListener(),
        );

        $admittedPermit = $bulkhead->tryAcquire();
        $rejectedPermit = $bulkhead->tryAcquire();
        self::assertNotNull($admittedPermit);
        self::assertNull($rejectedPermit);

        $admittedPermit->release();

        self::assertNotNull($bulkhead->tryAcquire());
    }

    public function testRejectsPoolWithoutWorkers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Bulkhead('payments', 0, new PoolReserveStrategy(new FixedPoolProbe(null), Reserve::createFromWorkers(8)));
    }
}
