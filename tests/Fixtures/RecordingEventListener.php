<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures;

use Zeusi\Bulkhead\Event\EventInterface;
use Zeusi\Bulkhead\Event\EventListenerInterface;

final class RecordingEventListener implements EventListenerInterface
{
    /**
     * @var list<EventInterface>
     */
    private array $events = [];

    public function handleEvent(EventInterface $event): void
    {
        $this->events[] = $event;
    }

    /**
     * Returns the events received since the last call.
     *
     * @return list<EventInterface>
     */
    public function flush(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }
}
