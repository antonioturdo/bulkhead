<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Pool;

use Zeusi\Bulkhead\Exception\InvalidArgumentException;

/**
 * Slots given to the calls to a resource: a number of slots, or a percentage of the pool with a minimum.
 *
 * A percentage follows the size of the pool, which usually grows with the traffic; a number of slots fits when the
 * workers needed by the resource are known, or the pool changes for other reasons.
 */
final readonly class Quota
{
    /**
     * @param positive-int $minimumSlots
     */
    private function __construct(
        private int $percent,
        private int $minimumSlots,
    ) {}

    public static function createFromSlots(int $slots): self
    {
        if ($slots < 1) {
            throw new InvalidArgumentException(\sprintf('A quota must be at least 1 slot, %d given', $slots));
        }

        return new self(percent: 0, minimumSlots: $slots);
    }

    /**
     * @param int $percent      percentage of the pool, rounded down
     * @param int $minimumSlots slots given whatever the size of the pool, so that a small pool keeps a quota
     */
    public static function createFromPercent(int $percent, int $minimumSlots = 1): self
    {
        if ($percent < 1 || $percent > 100) {
            throw new InvalidArgumentException(\sprintf('A quota must be between 1%% and 100%% of the pool, %d%% given', $percent));
        }

        if ($minimumSlots < 1) {
            throw new InvalidArgumentException(\sprintf('The minimum of a quota must be at least 1 slot, %d given', $minimumSlots));
        }

        return new self($percent, $minimumSlots);
    }

    /**
     * Counts the slots in a pool of the given size.
     *
     * @return positive-int
     */
    public function countSlots(int $poolSize): int
    {
        return max($this->minimumSlots, intdiv($poolSize * $this->percent, 100));
    }
}
