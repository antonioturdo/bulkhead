<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

interface EventInterface
{
    public string $resource { get; }
}
