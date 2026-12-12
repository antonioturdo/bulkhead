<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use Zeusi\Bulkhead\Event\EventInterface;
use Zeusi\Bulkhead\Event\EventListenerInterface;

final class FailingEventListener implements EventListenerInterface
{
    public function handleEvent(EventInterface $event): void
    {
        throw new \RuntimeException('The listener failed');
    }
}
