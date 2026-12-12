<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

use Zeusi\Bulkhead\Strategy\StrategyInterface;

/**
 * A strategy could not decide on a call because of an error.
 */
final readonly class StrategyFailed implements EventInterface
{
    public function __construct(
        public string $resource,
        public StrategyInterface $strategy,
        public \Throwable $exception,
    ) {}
}
