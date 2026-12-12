<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Permit;

/**
 * Permits taken together, released together in reverse order.
 */
final class CompositePermit implements PermitInterface
{
    private bool $isReleased = false;

    /**
     * @param list<PermitInterface> $permits
     */
    public function __construct(
        private readonly array $permits,
    ) {}

    public function release(): void
    {
        if ($this->isReleased) {
            return;
        }

        $this->isReleased = true;

        foreach (array_reverse($this->permits) as $permit) {
            $permit->release();
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
