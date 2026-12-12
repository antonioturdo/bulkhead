<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Pool;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Pool\Quota;

final class QuotaTest extends TestCase
{
    #[DataProvider('provideQuotas')]
    public function testCountsSlotsForPoolSize(Quota $quota, int $poolSize, int $expectedSlots): void
    {
        self::assertSame($expectedSlots, $quota->countSlots($poolSize));
    }

    /**
     * @return iterable<string, array{Quota, int, int}>
     */
    public static function provideQuotas(): iterable
    {
        yield 'slots, whatever the pool' => [Quota::createFromSlots(10), 200, 10];
        yield 'percent of the pool' => [Quota::createFromPercent(20), 50, 10];
        yield 'percent rounded down' => [Quota::createFromPercent(15), 50, 7];
        yield 'percent of a small pool, kept at 1 slot' => [Quota::createFromPercent(10), 6, 1];
        yield 'percent below its minimum' => [Quota::createFromPercent(15, minimumSlots: 3), 10, 3];
        yield 'whole pool' => [Quota::createFromPercent(100), 50, 50];
    }

    #[DataProvider('provideInvalidQuotas')]
    public function testRejectsInvalidQuotas(\Closure $createQuota): void
    {
        $this->expectException(InvalidArgumentException::class);

        $createQuota();
    }

    /**
     * @return iterable<string, array{\Closure(): Quota}>
     */
    public static function provideInvalidQuotas(): iterable
    {
        yield 'zero slots' => [static fn(): Quota => Quota::createFromSlots(0)];
        yield 'zero percent' => [static fn(): Quota => Quota::createFromPercent(0)];
        yield 'more than the pool' => [static fn(): Quota => Quota::createFromPercent(101)];
        yield 'zero minimum slots' => [static fn(): Quota => Quota::createFromPercent(15, minimumSlots: 0)];
    }
}
