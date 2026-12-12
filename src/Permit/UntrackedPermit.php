<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Permit;

/**
 * Permit holding no slot: releasing it has no effect.
 */
final class UntrackedPermit implements PermitInterface
{
    public function release(): void {}
}
