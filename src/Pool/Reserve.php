<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Pool;

use Zeusi\Bulkhead\Exception\InvalidArgumentException;

/**
 * Free workers to keep in the pool: a number of workers, or a percentage of the pool with a minimum.
 *
 * A percentage follows the size of the pool and its unit (PHP-FPM workers, Swoole coroutines), so the same
 * configuration fits pools of different sizes; a number of workers fits when the workers needed by the rest of the
 * application are known.
 */
final readonly class Reserve
{
    private function __construct(
        private int $percent,
        private int $minimumWorkers,
    ) {}

    public static function createFromWorkers(int $workers): self
    {
        if ($workers < 1) {
            throw new InvalidArgumentException(\sprintf('A reserve must be at least 1 worker, %d given', $workers));
        }

        return new self(percent: 0, minimumWorkers: $workers);
    }

    /**
     * @param int $percent        percentage of the pool, rounded up
     * @param int $minimumWorkers workers kept whatever the size of the pool, so that a small pool keeps a reserve
     */
    public static function createFromPercent(int $percent, int $minimumWorkers = 1): self
    {
        if ($percent < 1 || $percent > 99) {
            throw new InvalidArgumentException(\sprintf('A reserve must be between 1%% and 99%% of the pool, %d%% given', $percent));
        }

        if ($minimumWorkers < 1) {
            throw new InvalidArgumentException(\sprintf('The minimum of a reserve must be at least 1 worker, %d given', $minimumWorkers));
        }

        return new self($percent, $minimumWorkers);
    }

    /**
     * Counts the free workers to keep in a pool of the given size.
     */
    public function countWorkers(int $poolSize): int
    {
        // rounded up with integers, avoiding the errors of floats
        $workersFromPercent = intdiv($poolSize * $this->percent + 99, 100);

        return max($this->minimumWorkers, $workersFromPercent);
    }
}
