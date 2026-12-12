<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use Zeusi\Bulkhead\Permit\PermitInterface;

final class InMemoryPermit implements PermitInterface
{
    private bool $isReleased = false;

    /**
     * @param \Closure(): void $releaseSlot
     */
    public function __construct(
        private readonly \Closure $releaseSlot,
    ) {}

    public function release(): void
    {
        if ($this->isReleased) {
            return;
        }

        $this->isReleased = true;
        ($this->releaseSlot)();
    }

    public function __destruct()
    {
        $this->release();
    }
}
