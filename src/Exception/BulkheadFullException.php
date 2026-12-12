<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Exception;

/**
 * The bulkhead rejected the call, which then does not run.
 */
final class BulkheadFullException extends \RuntimeException implements ExceptionInterface
{
    public function __construct(
        public readonly string $resource,
    ) {
        parent::__construct(\sprintf('The bulkhead of "%s" rejected the call', $resource));
    }
}
