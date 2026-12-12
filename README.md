# Bulkhead

[![Packagist Version](https://img.shields.io/packagist/v/zeusi/bulkhead.svg)](https://packagist.org/packages/zeusi/bulkhead)
[![PHP](https://img.shields.io/badge/php-%3E%3D8.4.15-777bb4.svg)](https://www.php.net/)
[![CI](https://github.com/antonioturdo/bulkhead/actions/workflows/ci.yml/badge.svg)](https://github.com/antonioturdo/bulkhead/actions/workflows/ci.yml)
[![PHPStan](https://img.shields.io/badge/phpstan-level%208-brightgreen.svg)](https://phpstan.org/)
[![Coverage](https://codecov.io/gh/antonioturdo/bulkhead/graph/badge.svg)](https://codecov.io/gh/antonioturdo/bulkhead)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

> A bulkhead for PHP with support for multiple strategies: slots per resource, a reserve of workers kept free in the pool, or any combination of them.

This library implements the [bulkhead pattern](https://learn.microsoft.com/en-us/azure/architecture/patterns/bulkhead), which isolates the parts of a system so that the failure of one does not bring down the others. It is named after the partitions dividing the hull of a ship into watertight compartments: a leak floods one of them, not the whole ship.

In a PHP application, what the parts share is the pool of workers. When a service answers slowly, every call to it holds a worker for longer, until none is left for the requests that do not even call it. A bulkhead limits the workers those calls can hold, and rejects the ones in excess.

- **Combinable strategies**: together, slots and reserve give each resource a guaranteed quota with bursts beyond it, or a ceiling. You can add rules of your own.
- **Aware of the pool**: calls can be admitted as long as enough workers are free, so that idle workers are used rather than set aside. PHP-FPM is supported out of the box, other runtimes through an interface.
- **Fail fast**: a call in excess is rejected at once, so that your code can fall back and free the worker.
- **No leaked slots**: a slot is released even when a fatal error stops the request, and the slot of a killed worker goes to the next call that needs it.

## Installation

```bash
composer require zeusi/bulkhead
```

Sharing slots between workers requires the `apcu` extension. The `posix` extension is recommended, to recover the slots of killed workers at once.

Composer checks only the PHP that runs it: make sure that PHP-FPM runs a supported version too, because on earlier ones a [PHP bug](https://github.com/php/php-src/issues/19974) can crash the workers.

## Usage

Under PHP-FPM, start from a guaranteed quota, with bursts beyond it while the pool keeps a reserve of free workers:

```php
use Zeusi\Bulkhead\Bulkhead;
use Zeusi\Bulkhead\Exception\BulkheadFullException;
use Zeusi\Bulkhead\Execution\BulkheadExecutor;
use Zeusi\Bulkhead\Pool\FpmStatusProbe;
use Zeusi\Bulkhead\Pool\Quota;
use Zeusi\Bulkhead\Pool\Reserve;
use Zeusi\Bulkhead\Storage\ApcuSlotStore;
use Zeusi\Bulkhead\Strategy\FirstAdmittingStrategy;
use Zeusi\Bulkhead\Strategy\PoolReserveStrategy;
use Zeusi\Bulkhead\Strategy\SlotStrategy;

$strategy = new FirstAdmittingStrategy([
    // the guaranteed quota
    new SlotStrategy(
        new ApcuSlotStore(prefix: 'shop:'), // separates applications and pools sharing the same APCu
        Quota::createFromPercent(20),
    ),
    // the bursts
    new PoolReserveStrategy(new FpmStatusProbe(), Reserve::createFromPercent(15)),
]);

$bulkhead = new Bulkhead('payments', poolSize: 50, strategy: $strategy); // pm.max_children is 50
$executor = new BulkheadExecutor($bulkhead);

try {
    $charge = $executor->execute(
        // toArray() waits for the response: without it, the permit would be released too early
        fn () => $httpClient->request('POST', '/charges', ['json' => $order])->toArray(),
    );
} catch (BulkheadFullException) {
    return ChargeResult::deferred(); // rejected: fall back without calling the service
}
```

The executor acquires a permit from the bulkhead, runs the call, and releases the permit whatever happens. The call must complete inside the callable: the responses of Symfony HttpClient, like promises, are returned before they complete, so wait for them there, or [hold the permit yourself](#low-level-api).

Do not retry a rejected call right away: retries add load when the pool has none to spare.

A bulkhead limits the calls to one resource, identified by its name: an external service, usually, or anything slow enough to hold workers. Create one for each resource, with the same pool size. Bulkheads with the same name share their slots, so give them the same configuration.

### Settings to get right

- **`poolSize` must match `pm.max_children`**: PHP-FPM does not report it in its status. Feed both from the same environment variable, if you can.
- **The quotas must fit in the pool**: the sum of those of all the bulkheads should not exceed the workers left by the largest reserve. With 50 workers and a reserve of 8, at most 42; with percentages, quotas and largest reserve should not exceed 100%.

### Sizing quotas and reserves

The workers held by a resource are its calls per second multiplied by their duration: 60 calls per second hold 6 workers when they take 100 ms, and 60 workers when they take 1 second.

For the configuration above, start from:

- **Quota**: the workers the resource holds on a normal day, at its peak.
- **Reserve**: the workers needed by the requests that do not call a resource with a bulkhead.

Both are a percentage of the pool or a number of workers:

```php
Quota::createFromPercent(20);                      // rounded down: 10 slots in a pool of 50
Quota::createFromPercent(20, minimumSlots: 3);     // 3 slots in a pool of 10, instead of 2
Quota::createFromSlots(10);

Reserve::createFromPercent(15);                    // rounded up: 8 workers in a pool of 50
Reserve::createFromPercent(15, minimumWorkers: 3); // 3 workers in a pool of 10, instead of 2
Reserve::createFromWorkers(8);
```

Then [try them on real traffic](#going-to-production) before rejecting any call.

## Running calls

### Several calls in a request

A request holds one worker, even when it makes several calls in parallel. Run them in a single `execute()`, so that they take one slot instead of one each:

```php
$products = $executor->execute(function () use ($httpClient, $ids) {
    // the requests run in parallel, and are all awaited before returning
    $responses = array_map(fn ($id) => $httpClient->request('GET', "/products/$id"), $ids);

    return array_map(fn ($response) => $response->toArray(), $responses);
});
```

This also suits calls in sequence that make up one operation, such as authorizing and capturing a payment: run separately, the second could be rejected after the first succeeded.

### With a circuit breaker

A circuit breaker stops calling a service that does not work, a bulkhead contains one that works slowly. Put the bulkhead inside, so that an open circuit takes no slot. With [zeusi/circuit-breaker](https://github.com/antonioturdo/circuit-breaker):

```php
$charge = $circuitBreakerExecutor->execute(
    fn () => $bulkheadExecutor->execute(fn () => $paymentGateway->charge($order)),
);
```

**The circuit breaker must ignore `BulkheadFullException`**: the service was not even called, so counting a failure could open the circuit of a service that works. In zeusi/circuit-breaker, make your `OutcomeClassifierInterface` return `null` for this exception, so that nothing is registered.

### Low-level API

The executor is built on `tryAcquire()`, the primitive of the bulkhead. Use it directly where a call completes after the code starting it has returned, as in a decorator of an asynchronous HTTP client:

```php
$permit = $bulkhead->tryAcquire();
if ($permit === null) {
    throw new BulkheadFullException($bulkhead->getResource());
}

// start the call, keep the permit with it, and when it completes or fails:
$permit->release();
```

Keep the permit in an object that lives as long as the call, and no longer, such as its response: a permit no longer referenced releases its slot.

## How it works

With the configuration of [Usage](#usage), where the quota is 10 slots and the reserve 8 workers, in a pool of 50:

| Slots taken | Free workers | Call |
|---|---|---|
| 4 of 10 | 0 | admitted within the quota |
| 10 of 10 | 20 | admitted as a burst |
| 10 of 10 | 5 | rejected |

Bursts do not count towards the quota: with 10 calls within the quota and 30 bursts running, the next call is admitted as soon as one of those 10 ends, even when the reserve is used up.

Free workers are `pm.max_children` minus the ones serving a request, including the processes PHP-FPM has not spawned yet.

### Strategies

| Strategy | Admits a call |
|---|---|
| `SlotStrategy` | while one of the slots of the resource is free |
| `PoolReserveStrategy` | while the pool keeps the reserve of free workers |
| `FirstAdmittingStrategy` | when one of its strategies admits it, asked in order |
| `AllAdmittingStrategy` | when none of its strategies rejects it |
| `ReportOnlyStrategy` | even when its strategy rejects it, [only reporting the rejection](#going-to-production) |

Quota and reserve together, in a `FirstAdmittingStrategy` as in [Usage](#usage), are the best choice when several resources share the pool. Each covers the weak point of the other:

- **The reserve alone** protects the pool, but when one resource slows down, the bulkheads of the healthy ones reject most calls too.
- **The quota alone** protects the pool and the calls to the healthy resources, but rejects calls even when the pool is half empty.
- **Together**, they guarantee each resource its quota, and let it use the free workers as long as enough are left.

The other combinations fit particular cases:

- **`PoolReserveStrategy` alone**: a single resource has a bulkhead. It needs no store.
- **`SlotStrategy` alone**: you only need to limit the calls to the resource running at once, or the free workers cannot be read.
- **Both in an `AllAdmittingStrategy`**: the requests that call no resource with a bulkhead come first. Calls to healthy resources can be rejected.

Giving bulkheads different reserves sets their priority: the lower the reserve, the later the calls are rejected.

Implement `StrategyInterface` for rules of your own.

### When a strategy cannot decide

A strategy that cannot decide on a call abstains, and the others decide without it:

- **`SlotStrategy`**, when the store fails.
- **`PoolReserveStrategy`**, when the pool status cannot be read, or the process is not served by PHP-FPM, such as a CLI command.

If they all abstain, the call is admitted: the bulkhead never becomes the cause of an outage. Errors are not thrown, but reported by [events](#events).

### Stores and runtimes

| Store | Slots shared by |
|---|---|
| `ApcuSlotStore` | the workers of one PHP-FPM master |
| `InMemorySlotStore` | the current process: for tests and long-running processes |

Workers belong to one server, and so do quotas: each server protects its own pool, with no network round trip. PHP-FPM pools of the same master share APCu: give each its own `prefix`, or they share the slots too.

A call holds its slot for at most the `leaseDuration` of the `SlotStrategy`, 60 seconds by default. Raise it for the resources with longer calls, or they can exceed the quota.

Implement `SlotStoreInterface` for other backends, and `WorkerPoolProbeInterface` to read the free workers of other runtimes.

## Events

Pass an event listener to observe the bulkhead, for metrics or alerting:

```php
use Zeusi\Bulkhead\Event\EventInterface;
use Zeusi\Bulkhead\Event\EventListenerInterface;

final readonly class BulkheadMetrics implements EventListenerInterface
{
    public function __construct(private Metrics $metrics) {}

    public function handleEvent(EventInterface $event): void
    {
        $this->metrics->increment($event::class, $event->resource);
    }
}

$bulkhead = new Bulkhead('payments', 50, $strategy, new BulkheadMetrics($metrics));
```

| Event | When |
|---|---|
| `CallAdmitted` | a call was admitted |
| `CallRejected` | a call was rejected |
| `CallNotDecided` | a call was admitted because every strategy abstained |
| `StrategyFailed` | a strategy abstained because of an error, in `exception` |
| `RejectionSkipped` | a `ReportOnlyStrategy` admitted a call that its strategy rejected |
| `PermitReleased` | an admitted call ended, after `heldFor` seconds |

Every call emits events: count them rather than logging them. Exceptions thrown by the listener are ignored.

Two signs are worth an alert: a `StrategyFailed`, because part of the protection is missing, and a `heldFor` beyond the `leaseDuration`, because calls may exceed the quota.

## Going to production

Wrong quotas reject calls that would have succeeded, so let each new bulkhead report before it rejects. A `ReportOnlyStrategy` (a shadow mode, or dry run) admits the calls its strategy rejects, and emits a `RejectionSkipped` for each. It is of no use without a listener:

```php
use Zeusi\Bulkhead\Strategy\ReportOnlyStrategy;

// wrap the whole strategy, not those inside it
$bulkhead = new Bulkhead('payments', 50, new ReportOnlyStrategy($strategy), new BulkheadMetrics($metrics));
```

| What you see | What it means |
|---|---|
| `RejectionSkipped` only while the service is slow | the bulkhead does its job: remove the `ReportOnlyStrategy` |
| `RejectionSkipped` on normal days too | the quota is too low, the reserve too high, or the pool too small |
| no `RejectionSkipped` at all | nothing yet: the service may just not have slowed down. Slow it down in a staging environment |
| many `CallAdmitted` whose `strategy` is the `PoolReserveStrategy`, on normal days | the quota is too low: those calls are bursts, with no guarantee |

## Testing

In unit tests, build a real `BulkheadExecutor` on a test double of `BulkheadInterface`: the call is rejected when its `tryAcquire()` returns `null`. To run a real bulkhead in tests, use `InMemorySlotStore` and a `WorkerPoolProbeInterface` implementation returning the `WorkerPoolSnapshot` you need. To control time, pass a `ClockInterface` implementation to both the store and the bulkhead.

## License

MIT, see [LICENSE](LICENSE).
