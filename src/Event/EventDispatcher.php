<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

/**
 * Passes events to the listener, if any, ignoring its exceptions.
 *
 * @internal
 */
final readonly class EventDispatcher
{
    public function __construct(
        private ?EventListenerInterface $listener,
    ) {}

    public function hasListener(): bool
    {
        return $this->listener !== null;
    }

    public function dispatch(EventInterface $event): void
    {
        try {
            $this->listener?->handleEvent($event);
        } catch (\Throwable) {
            // a failing listener never makes the call fail nor leaks a permit
        }
    }
}
