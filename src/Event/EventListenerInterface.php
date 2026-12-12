<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Event;

/**
 * Receives the events of the bulkhead, typically for metrics, logging and alerting.
 *
 * An event is dispatched for every call, admitted ones included: a listener should aggregate them (counters, metrics)
 * rather than log each one. Exceptions thrown by the listener are caught and ignored by the bulkhead: a failing
 * listener never makes the call fail nor leaks a permit.
 */
interface EventListenerInterface
{
    public function handleEvent(EventInterface $event): void;
}
