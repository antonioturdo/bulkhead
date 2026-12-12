<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Execution;

use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Exception\BulkheadFullException;
use Zeusi\Bulkhead\Execution\BulkheadExecutor;
use Zeusi\Bulkhead\Tests\Fixtures\InMemoryBulkhead;

final class BulkheadExecutorTest extends TestCase
{
    private InMemoryBulkhead $bulkhead;
    private BulkheadExecutor $executor;

    protected function setUp(): void
    {
        $this->bulkhead = new InMemoryBulkhead('payments', maxConcurrentCalls: 1);
        $this->executor = new BulkheadExecutor($this->bulkhead);
    }

    public function testRunsCallInsideSlotAndReleasesIt(): void
    {
        $receipt = new \ArrayObject(['status' => 'paid']);
        $inFlightCallsDuringCall = null;

        $result = $this->executor->execute(function () use ($receipt, &$inFlightCallsDuringCall): \ArrayObject {
            $inFlightCallsDuringCall = $this->bulkhead->countInFlightCalls();

            return $receipt;
        });

        self::assertSame($receipt, $result);
        self::assertSame(1, $inFlightCallsDuringCall);
        self::assertSame(0, $this->bulkhead->countInFlightCalls());
    }

    public function testReleasesSlotWhenCallThrows(): void
    {
        $exception = new \RuntimeException('Connection timed out');
        $caughtException = null;

        try {
            $this->executor->execute(static fn() => throw $exception);
        } catch (\RuntimeException $caughtException) {
        }

        self::assertSame($exception, $caughtException);
        self::assertSame(0, $this->bulkhead->countInFlightCalls());
    }

    public function testRejectsCallWithoutRunningIt(): void
    {
        // held until the end of the test, filling the only slot
        $permit = $this->bulkhead->tryAcquire();

        $this->expectException(BulkheadFullException::class);

        $this->executor->execute(static fn() => self::fail('The rejected call ran'));
    }
}
