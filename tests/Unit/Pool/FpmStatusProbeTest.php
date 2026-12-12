<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Pool;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Exception\PoolStatusUnavailableException;
use Zeusi\Bulkhead\Pool\FpmStatusProbe;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;
use Zeusi\Bulkhead\Tests\Fixtures\FpmStatus;

final class FpmStatusProbeTest extends TestCase
{
    public function testTakesNoSnapshotOutsidePhpFpm(): void
    {
        $probe = new FpmStatusProbe();

        self::assertNull($probe->tryTakeSnapshot());
    }

    #[RunInSeparateProcess]
    public function testCountsWorkersServingRequestsFromProcessStates(): void
    {
        require __DIR__ . '/../../Fixtures/fpm_get_status.php';
        // as after new processes are spawned: active-processes has not caught up yet
        FpmStatus::$status = [
            'active-processes' => 1,
            'procs' => [
                ['pid' => 9, 'state' => 'Running'],
                ['pid' => 10, 'state' => 'Reading headers'],
                ['pid' => 11, 'state' => 'Finishing'],
                ['pid' => 12, 'state' => 'Idle'],
                ['pid' => 13, 'state' => 'Creating'],
            ],
        ];

        $snapshot = new FpmStatusProbe()->tryTakeSnapshot();

        self::assertEquals(new WorkerPoolSnapshot(active: 3), $snapshot);
    }

    /**
     * @param array<string, mixed>|false $status
     */
    #[RunInSeparateProcess]
    #[DataProvider('provideUnreadableStatuses')]
    public function testReportsUnreadableStatus(array|false $status): void
    {
        require __DIR__ . '/../../Fixtures/fpm_get_status.php';
        FpmStatus::$status = $status;

        $this->expectException(PoolStatusUnavailableException::class);

        new FpmStatusProbe()->tryTakeSnapshot();
    }

    /**
     * @return iterable<string, array{array<string, mixed>|false}>
     */
    public static function provideUnreadableStatuses(): iterable
    {
        yield 'status not read' => [false];
        yield 'no processes' => [['active-processes' => 0]];
        yield 'process without a state' => [['active-processes' => 1, 'procs' => [['pid' => 9]]]];
    }
}
