<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Pool;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;

final class WorkerPoolSnapshotTest extends TestCase
{
    #[DataProvider('provideSnapshots')]
    public function testCountsFreeWorkers(int $poolSize, int $active, int $expectedFreeWorkers): void
    {
        $snapshot = new WorkerPoolSnapshot(active: $active);

        self::assertSame($expectedFreeWorkers, $snapshot->countFreeWorkers($poolSize));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function provideSnapshots(): iterable
    {
        yield 'idle pool' => [50, 0, 50];
        yield 'partially busy pool' => [50, 38, 12];
        yield 'saturated pool' => [50, 50, 0];
        yield 'more active workers than the configured size' => [50, 52, 0];
    }
}
