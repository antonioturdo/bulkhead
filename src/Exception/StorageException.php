<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Exception;

/**
 * The slot store failed.
 */
final class StorageException extends \RuntimeException implements ExceptionInterface {}
