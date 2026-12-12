<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Unit\Pool;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Zeusi\Bulkhead\Exception\InvalidArgumentException;
use Zeusi\Bulkhead\Pool\Reserve;

final class ReserveTest extends TestCase
{
    #[DataProvider('provideReserves')]
    public function testCountsWorkersForPoolSize(Reserve $reserve, int $poolSize, int $expectedWorkers): void
    {
        self::assertSame($expectedWorkers, $reserve->countWorkers($poolSize));
    }

    /**
     * @return iterable<string, array{Reserve, int, int}>
     */
    public static function provideReserves(): iterable
    {
        yield 'workers, whatever the pool' => [Reserve::createFromWorkers(8), 200, 8];
        yield 'percent of the pool' => [Reserve::createFromPercent(15), 100, 15];
        yield 'percent rounded up' => [Reserve::createFromPercent(15), 50, 8];
        yield 'percent of a small pool, kept at 1 worker' => [Reserve::createFromPercent(10), 6, 1];
        yield 'percent below its minimum' => [Reserve::createFromPercent(15, minimumWorkers: 3), 10, 3];
        yield 'percent above its minimum' => [Reserve::createFromPercent(15, minimumWorkers: 3), 100, 15];
    }

    #[DataProvider('provideInvalidReserves')]
    public function testRejectsInvalidReserves(\Closure $createReserve): void
    {
        $this->expectException(InvalidArgumentException::class);

        $createReserve();
    }

    /**
     * @return iterable<string, array{\Closure(): Reserve}>
     */
    public static function provideInvalidReserves(): iterable
    {
        yield 'zero workers' => [static fn(): Reserve => Reserve::createFromWorkers(0)];
        yield 'zero percent' => [static fn(): Reserve => Reserve::createFromPercent(0)];
        yield 'whole pool' => [static fn(): Reserve => Reserve::createFromPercent(100)];
        yield 'zero minimum workers' => [static fn(): Reserve => Reserve::createFromPercent(15, minimumWorkers: 0)];
    }
}
