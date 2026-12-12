<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Execution;

use Zeusi\Bulkhead\BulkheadInterface;
use Zeusi\Bulkhead\Exception\BulkheadFullException;

/**
 * Runs calls inside a permit of a bulkhead, released when the call returns or throws.
 *
 * The call must complete inside it: a promise or a lazy response it returns would go on with no permit.
 */
final readonly class BulkheadExecutor
{
    public function __construct(
        private BulkheadInterface $bulkhead,
    ) {}

    /**
     * Runs the call when the bulkhead admits it.
     *
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     *
     * @throws BulkheadFullException when the bulkhead rejects the call, which then does not run
     */
    public function execute(callable $call): mixed
    {
        $permit = $this->bulkhead->tryAcquire();
        if ($permit === null) {
            throw new BulkheadFullException($this->bulkhead->getResource());
        }

        try {
            return $call();
        } finally {
            $permit->release();
        }
    }
}
