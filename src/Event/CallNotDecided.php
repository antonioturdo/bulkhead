<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

/**
 * No strategy decided on a call, which was admitted without protection.
 */
final readonly class CallNotDecided implements EventInterface
{
    public function __construct(
        public string $resource,
    ) {}
}
