<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Strategy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Exception\PoolStatusUnavailableException;
use Zeusi\Bulkhead\Pool\Reserve;
use Zeusi\Bulkhead\Pool\WorkerPoolProbeInterface;
use Zeusi\Bulkhead\Pool\WorkerPoolSnapshot;
use Zeusi\Bulkhead\Strategy\DecisionOutcome;
use Zeusi\Bulkhead\Strategy\PoolReserveStrategy;
use Zeusi\Bulkhead\Tests\Fixtures\FixedPoolProbe;
use Zeusi\Bulkhead\Tests\Fixtures\UnreadablePoolProbe;

final class PoolReserveStrategyTest extends TestCase
{
    #[DataProvider('provideDecisions')]
    public function testAdmitsWhileReserveIsIntact(WorkerPoolProbeInterface $probe, DecisionOutcome $expectedOutcome): void
    {
        // keeps 8 free workers out of 50
        $strategy = new PoolReserveStrategy($probe, Reserve::createFromPercent(16));

        self::assertSame($expectedOutcome, $strategy->decide('payments', poolSize: 50)->outcome);
    }

    /**
     * @return iterable<string, array{WorkerPoolProbeInterface, DecisionOutcome}>
     */
    public static function provideDecisions(): iterable
    {
        $createProbe = static fn(int $activeWorkers): FixedPoolProbe => new FixedPoolProbe(
            new WorkerPoolSnapshot(active: $activeWorkers),
        );

        yield 'idle pool' => [$createProbe(1), DecisionOutcome::Admitted];
        yield 'free workers equal to the reserve' => [$createProbe(42), DecisionOutcome::Admitted];
        yield 'free workers below the reserve' => [$createProbe(43), DecisionOutcome::Rejected];
        yield 'saturated pool' => [$createProbe(50), DecisionOutcome::Rejected];
        yield 'outside the runtime of the probe' => [new FixedPoolProbe(null), DecisionOutcome::Abstained];
        yield 'unreadable pool status' => [new UnreadablePoolProbe(), DecisionOutcome::Abstained];
    }

    public function testReportsFailureOfUnreadablePoolStatus(): void
    {
        $strategy = new PoolReserveStrategy(new UnreadablePoolProbe(), Reserve::createFromWorkers(8));

        $failures = $strategy->decide('catalog', poolSize: 50)->failures;

        self::assertCount(1, $failures);
        self::assertSame($strategy, $failures[0]->strategy);
        self::assertInstanceOf(PoolStatusUnavailableException::class, $failures[0]->exception);
    }
}
